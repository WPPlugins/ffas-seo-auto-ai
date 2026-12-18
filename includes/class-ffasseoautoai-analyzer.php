<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FFASSEOAUTOAI_Analyzer {

    public static function handle_manual_scan() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to do this.', 'ffas-seo-auto-ai' ) );
        }

        check_admin_referer( 'ffasseoautoai_run_scan' );

        $report = self::run_scan();
        update_option( 'ffasseoautoai_last_report', $report );

        wp_safe_redirect( admin_url( 'admin.php?page=ffas-seo-auto-ai&ffasseoautoai_scan=done' ) );
        exit;
    }

    public static function run_scan() {
        $start = microtime( true );
        $timestamp = current_time( 'mysql' );

        $post_stats   = self::scan_posts();
        $home_metrics = self::scan_homepage();
        $inventory    = class_exists( 'FFASSEOAUTOAI_Inventory' ) ? FFASSEOAUTOAI_Inventory::collect() : array();

        $audit_settings = get_option( 'ffasseoautoai_audit_settings', array() );
        $crawl = class_exists( 'FFASSEOAUTOAI_Crawler' ) ? FFASSEOAUTOAI_Crawler::crawl( $audit_settings ) : array();

        $summary = self::build_summary( $post_stats, $home_metrics );
        $pagespeed = array();
        if ( class_exists( 'FFASSEOAUTOAI_PageSpeed' ) && ! empty( $audit_settings['psi_api_key'] ) ) {
            $strategy = isset( $audit_settings['psi_strategy'] ) ? $audit_settings['psi_strategy'] : 'mobile';
            $pagespeed = FFASSEOAUTOAI_PageSpeed::fetch( home_url(), $audit_settings['psi_api_key'], $strategy );
            $use_scores = ! isset( $audit_settings['psi_use_scores'] ) || ! empty( $audit_settings['psi_use_scores'] );
            if ( ! empty( $pagespeed['scores'] ) && $use_scores ) {
                $summary['seo_score'] = isset( $pagespeed['scores']['seo'] ) ? $pagespeed['scores']['seo'] : $summary['seo_score'];
                $summary['accessibility_score'] = isset( $pagespeed['scores']['accessibility'] ) ? $pagespeed['scores']['accessibility'] : $summary['accessibility_score'];
                $summary['performance_score'] = isset( $pagespeed['scores']['performance'] ) ? $pagespeed['scores']['performance'] : $summary['performance_score'];
                $summary['best_practices_score'] = isset( $pagespeed['scores']['best-practices'] ) ? $pagespeed['scores']['best-practices'] : $summary['best_practices_score'];
                $summary['score_source'] = 'psi';
            }
            if ( ! empty( $pagespeed['scores'] ) ) {
                $summary['psi_scores'] = $pagespeed['scores'];
            }
        }
        $security_headers = array();
        $issues  = class_exists( 'FFASSEOAUTOAI_Rules' ) ? FFASSEOAUTOAI_Rules::evaluate( array(
            'post_stats'   => $post_stats,
            'home_metrics' => $home_metrics,
            'summary'      => $summary,
            'inventory'    => $inventory,
            'crawl'        => $crawl,
            'security_headers' => $security_headers,
        ) ) : array();

        $history = self::update_history( $summary, $issues, $timestamp );

        return array(
            'timestamp'     => $timestamp,
            'post_stats'    => $post_stats,
            'home_metrics'  => $home_metrics,
            'inventory'     => $inventory,
            'crawl'         => $crawl,
            'issues'        => $issues,
            'security_headers' => $security_headers,
            'pagespeed'     => $pagespeed,
            'history'       => $history,
            'summary'       => $summary,
            'duration_ms'   => round( ( microtime( true ) - $start ) * 1000 ),
        );
    }

    private static function scan_posts() {
        $post_types = get_post_types( array( 'public' => true ), 'names' );
        unset( $post_types['attachment'] );

        $limit = (int) apply_filters( 'ffasseoautoai_post_scan_limit', 200 );
        if ( defined( 'FFASSEOAUTOAI_IS_LITE' ) && FFASSEOAUTOAI_IS_LITE ) {
            $limit = min( $limit, 10 );
        }
        if ( $limit <= 0 ) {
            $limit = -1;
        }

        $args  = array(
            'post_type'      => $post_types,
            'post_status'    => 'publish',
            'posts_per_page' => $limit,
            'fields'         => 'ids',
        );
        $posts = get_posts( $args );

        $stats = array(
            'total_posts'              => count( $posts ),
            'no_h1'                    => 0,
            'multiple_h1'              => 0,
            'heading_sequence_issues'  => 0,
            'images_total'             => 0,
            'images_missing_alt'       => 0,
            'images_missing_sizes'     => 0,
            'empty_links'              => 0,
            'accessibility_flags'      => 0,
            'seo_flags'                => 0,
            'missing_meta_descriptions'=> 0,
            'missing_h1_urls'          => array(),
            'multiple_h1_urls'         => array(),
            'heading_sequence_urls'    => array(),
            'missing_alt_urls'         => array(),
            'missing_size_urls'        => array(),
            'empty_link_urls'          => array(),
            'missing_meta_description_urls' => array(),
        );

        if ( empty( $posts ) ) {
            return $stats;
        }

        $dom_available = class_exists( 'DOMDocument' );

        $impact_limit = (int) apply_filters( 'ffasseoautoai_issue_url_limit', 50 );
        if ( $impact_limit <= 0 ) {
            $impact_limit = 50;
        }

        foreach ( $posts as $post_id ) {
            if ( trim( (string) get_post_meta( $post_id, '_ffasseoautoai_meta_description', true ) ) === '' ) {
                $stats['missing_meta_descriptions']++;
                $stats['seo_flags']++;
                self::add_impacted_url( $stats['missing_meta_description_urls'], $post_id, $impact_limit );
            }

            $content = get_post_field( 'post_content', $post_id );
            $content = apply_filters( 'the_content', $content );

            /**
             * Allow a theme to add headings or other markup that its singular
             * template renders outside the saved block content.
             *
             * @param string $content Rendered post content being audited.
             * @param int    $post_id Post being audited.
             */
            $content = apply_filters( 'ffasseoautoai_audit_post_content', $content, $post_id );

            if ( empty( $content ) ) {
                continue;
            }

            if ( ! $dom_available ) {
                // Fallback: very rough regex-based checks.
                $h1_count = preg_match_all( '/<h1[^>]*>/i', $content );
                $h1_count = self::resolve_h1_count( $post_id, $h1_count );
                if ( $h1_count === 0 ) {
                    $stats['no_h1']++;
                    $stats['seo_flags']++;
                    self::add_impacted_url( $stats['missing_h1_urls'], $post_id, $impact_limit );
                } elseif ( $h1_count > 1 ) {
                    $stats['multiple_h1']++;
                    $stats['seo_flags']++;
                    self::add_impacted_url( $stats['multiple_h1_urls'], $post_id, $impact_limit );
                }
                preg_match_all( '/<img[^>]*>/i', $content, $imgs );
                $stats['images_total'] += count( $imgs[0] );
                $has_missing_alt = false;
                foreach ( $imgs[0] as $img_tag ) {
                    $has_alt = preg_match( '/\balt\s*=\s*(["\'])(.*?)\1/is', $img_tag, $alt_match ) && '' !== trim( html_entity_decode( $alt_match[2], ENT_QUOTES, 'UTF-8' ) );
                    $decorative = preg_match( '/\brole\s*=\s*(["\'])(?:presentation|none)\1/i', $img_tag ) || preg_match( '/\baria-hidden\s*=\s*(["\'])true\1/i', $img_tag );
                    if ( ! $has_alt && ! $decorative ) {
                        $stats['images_missing_alt']++;
                        $has_missing_alt = true;
                    }
                }
                if ( $has_missing_alt ) {
                    self::add_impacted_url( $stats['missing_alt_urls'], $post_id, $impact_limit );
                }
                continue;
            }

            libxml_use_internal_errors( true );
            $dom = new DOMDocument();
            $dom->loadHTML( '<?xml encoding="utf-8" ?>' . $content );
            libxml_clear_errors();

            $xpath = new DOMXPath( $dom );

            // Headings
            $headings = $xpath->query( '//h1 | //h2 | //h3 | //h4 | //h5 | //h6' );
            $levels   = array();
            $h1_count = 0;

            foreach ( $headings as $h ) {
                $tag          = strtolower( $h->nodeName );
                $level        = intval( substr( $tag, 1 ) );
                $levels[]     = $level;
                if ( $level === 1 ) {
                    $h1_count++;
                }
            }

            $h1_count = self::resolve_h1_count( $post_id, $h1_count );

            if ( $h1_count === 0 ) {
                $stats['no_h1']++;
                $stats['seo_flags']++;
                self::add_impacted_url( $stats['missing_h1_urls'], $post_id, $impact_limit );
            } elseif ( $h1_count > 1 ) {
                $stats['multiple_h1']++;
                $stats['seo_flags']++;
                self::add_impacted_url( $stats['multiple_h1_urls'], $post_id, $impact_limit );
            }

            if ( ! empty( $levels ) ) {
                $prev = $levels[0];
                $has_heading_jump = false;
                foreach ( $levels as $idx => $lvl ) {
                    if ( $idx === 0 ) {
                        continue;
                    }
                    if ( $lvl > $prev + 1 ) {
                        $stats['heading_sequence_issues']++;
                        $has_heading_jump = true;
                        break;
                    }
                    $prev = $lvl;
                }
                if ( $has_heading_jump ) {
                    self::add_impacted_url( $stats['heading_sequence_urls'], $post_id, $impact_limit );
                }
            }

            // Images
            $images = $xpath->query( '//img' );
            $has_missing_alt = false;
            $has_missing_size = false;
            foreach ( $images as $img ) {
                $stats['images_total']++;
                $alt = $img->getAttribute( 'alt' );
                $role = strtolower( $img->getAttribute( 'role' ) );
                $decorative = in_array( $role, array( 'presentation', 'none' ), true ) || 'true' === strtolower( $img->getAttribute( 'aria-hidden' ) );
                if ( $alt === '' && ! $decorative ) {
                    $stats['images_missing_alt']++;
                    $has_missing_alt = true;
                }

                $width  = $img->getAttribute( 'width' );
                $height = $img->getAttribute( 'height' );
                if ( empty( $width ) || empty( $height ) ) {
                    $stats['images_missing_sizes']++;
                    $has_missing_size = true;
                }
            }
            if ( $has_missing_alt ) {
                self::add_impacted_url( $stats['missing_alt_urls'], $post_id, $impact_limit );
            }
            if ( $has_missing_size ) {
                self::add_impacted_url( $stats['missing_size_urls'], $post_id, $impact_limit );
            }

            // Very simple accessibility checks: empty anchors
            $anchors = $xpath->query( '//a' );
            $has_empty_link = false;
            foreach ( $anchors as $a ) {
                $text = trim( $a->textContent );
                if ( $text === '' ) {
                    $stats['empty_links']++;
                    $has_empty_link = true;
                }
            }
            if ( $has_empty_link ) {
                self::add_impacted_url( $stats['empty_link_urls'], $post_id, $impact_limit );
            }
        }

        $stats['accessibility_flags'] = $stats['images_missing_alt'] + $stats['heading_sequence_issues'] + $stats['empty_links'];

        return $stats;
    }

    /**
     * Use the public page markup when the saved content has no H1.
     *
     * Themes commonly render the singular title in the template, outside
     * post_content. A successful rendered-page check is authoritative for the
     * missing-H1 rule; saved content remains the fallback if the request fails.
     *
     * @param int $post_id Audited post ID.
     * @param int $content_h1_count Number of H1 elements found in post content.
     * @return int
     */
    private static function resolve_h1_count( $post_id, $content_h1_count ) {
        $content_h1_count = max( 0, (int) $content_h1_count );
        if ( $content_h1_count > 0 ) {
            return $content_h1_count;
        }

        $rendered_h1_count = self::get_rendered_h1_count( $post_id );
        return $rendered_h1_count === null ? $content_h1_count : $rendered_h1_count;
    }

    /**
     * Count H1 elements inside the rendered page body.
     *
     * @param int $post_id Audited post ID.
     * @return int|null Count on success, or null when the page cannot be checked.
     */
    private static function get_rendered_h1_count( $post_id ) {
        $url = get_permalink( $post_id );
        if ( ! $url ) {
            return null;
        }

        $timeout = (int) apply_filters( 'ffasseoautoai_rendered_page_timeout', 5, $post_id );
        $timeout = max( 1, min( 15, $timeout ) );
        $response = wp_remote_get(
            $url,
            array(
                'timeout'     => $timeout,
                'redirection' => 3,
            )
        );

        if ( is_wp_error( $response ) ) {
            return null;
        }

        $status = (int) wp_remote_retrieve_response_code( $response );
        $html   = wp_remote_retrieve_body( $response );
        if ( $status < 200 || $status >= 400 || $html === '' ) {
            return null;
        }

        if ( class_exists( 'DOMDocument' ) ) {
            libxml_use_internal_errors( true );
            $dom = new DOMDocument();
            $dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
            libxml_clear_errors();

            $body = $dom->getElementsByTagName( 'body' )->item( 0 );
            if ( $body ) {
                return $body->getElementsByTagName( 'h1' )->length;
            }
        }

        if ( preg_match( '/<body\b[^>]*>(.*?)<\/body>/is', $html, $matches ) ) {
            $html = $matches[1];
        }

        return preg_match_all( '/<h1\b[^>]*>/i', $html );
    }

    private static function add_impacted_url( &$list, $post_id, $limit ) {
        if ( ! is_array( $list ) ) {
            $list = array();
        }
        if ( count( $list ) >= $limit ) {
            return;
        }

        $url = get_permalink( $post_id );
        if ( ! $url ) {
            return;
        }
        $title = get_the_title( $post_id );
        $label = $title ? $title . ' - ' . $url : $url;

        if ( ! in_array( $label, $list, true ) ) {
            $list[] = $label;
        }
    }

    private static function scan_homepage() {
        $metrics = array(
            'response_ms'   => null,
            'response_size' => null,
            'script_tags'   => null,
            'style_tags'    => null,
            'image_tags'    => null,
            'total_requests_estimate' => null,
            'script_urls'   => array(),
            'style_urls'    => array(),
            'image_urls'    => array(),
            'asset_errors'  => array(),
            'assets_checked'=> 0,
            'assets_total'  => 0,
            'response_headers' => array(),
            'cache_detected' => false,
            'compression_detected' => false,
            'blocking_scripts' => 0,
            'third_party_assets' => array(
                'count' => 0,
                'urls'  => array(),
            ),
            'asset_insights' => array(
                'checked'          => 0,
                'total'            => 0,
                'total_bytes'      => 0,
                'script_bytes'     => 0,
                'style_bytes'      => 0,
                'large_assets'     => array(),
                'unminified_assets'=> array(),
            ),
            'lcp_candidate' => array(),
        );

        if ( ! function_exists( 'wp_remote_get' ) ) {
            return $metrics;
        }

        $start = microtime( true );
        $res   = wp_remote_get( home_url(), array( 'timeout' => 15 ) );
        $time  = ( microtime( true ) - $start ) * 1000;

        if ( is_wp_error( $res ) ) {
            return $metrics;
        }

        $body = wp_remote_retrieve_body( $res );
        $headers = wp_remote_retrieve_headers( $res );
        $headers = self::normalize_headers( $headers );
        $metrics['response_ms']   = round( $time );
        $metrics['response_size'] = strlen( $body );
        $metrics['response_headers'] = self::pick_headers( $headers );
        $metrics['cache_detected'] = self::detect_cache( $headers );
        $metrics['compression_detected'] = self::detect_compression( $headers );

        if ( ! class_exists( 'DOMDocument' ) ) {
            return $metrics;
        }

        libxml_use_internal_errors( true );
        $dom = new DOMDocument();
        $dom->loadHTML( '<?xml encoding="utf-8" ?>' . $body );
        libxml_clear_errors();

        $scripts = $dom->getElementsByTagName( 'script' );
        $links   = $dom->getElementsByTagName( 'link' );
        $imgs    = $dom->getElementsByTagName( 'img' );

        $script_count = $scripts->length;
        $style_count  = 0;
        foreach ( $links as $link ) {
            $rel = strtolower( $link->getAttribute( 'rel' ) );
            if ( strpos( $rel, 'stylesheet' ) !== false ) {
                $style_count++;
            }
        }

        $img_count = $imgs->length;

        $assets = self::collect_asset_urls( $dom );
        $metrics['script_urls'] = self::filter_auditable_assets( $assets['script_urls'] );
        $metrics['style_urls']  = self::filter_auditable_assets( $assets['style_urls'] );
        $metrics['image_urls']  = self::filter_auditable_assets( $assets['image_urls'] );
        $metrics['blocking_scripts'] = $assets['blocking_scripts'];

        $asset_urls = array_merge( $metrics['script_urls'], $metrics['style_urls'], $metrics['image_urls'] );
        $metrics['third_party_assets'] = self::count_third_party_assets( $asset_urls );
        $metrics['asset_insights'] = self::analyze_asset_sizes( $metrics['script_urls'], $metrics['style_urls'] );
        $asset_check = self::check_asset_urls( $asset_urls );
        $metrics['asset_errors']   = $asset_check['errors'];
        $metrics['assets_checked'] = $asset_check['checked'];
        $metrics['assets_total']   = $asset_check['total'];

        if ( class_exists( 'FFASSEOAUTOAI_Image_Tools' ) ) {
            $metrics['lcp_candidate'] = FFASSEOAUTOAI_Image_Tools::get_lcp_candidate_for_report();
        }

        $metrics['script_tags']   = count( $metrics['script_urls'] );
        $metrics['style_tags']    = count( $metrics['style_urls'] );
        $metrics['image_tags']    = count( $metrics['image_urls'] );
        $metrics['total_requests_estimate'] = $metrics['script_tags'] + $metrics['style_tags'] + $metrics['image_tags'] + 1; // +1 for HTML

        return $metrics;
    }

    private static function build_summary( $post_stats, $home_metrics ) {
        $seo_score  = 100;
        $acc_score  = 100;
        $perf_score = 100;
        $best_score = 100;

        if ( $post_stats['total_posts'] > 0 ) {
            $seo_penalty = ( $post_stats['no_h1'] * 3 ) + ( $post_stats['multiple_h1'] * 3 ) + min( 20, intval( $post_stats['missing_meta_descriptions'] ) );
            $seo_penalty = min( 80, $seo_penalty );
            $seo_score   = max( 10, 100 - $seo_penalty );
        }

        $acc_penalty = $post_stats['images_missing_alt'] + $post_stats['heading_sequence_issues'] + $post_stats['empty_links'];
        $acc_penalty = min( 80, $acc_penalty );
        $acc_score   = max( 10, 100 - $acc_penalty );

        if ( $home_metrics['response_ms'] !== null ) {
            if ( $home_metrics['response_ms'] > 3000 ) {
                $perf_score -= 40;
            } elseif ( $home_metrics['response_ms'] > 1500 ) {
                $perf_score -= 20;
            }
        }

        if ( $home_metrics['total_requests_estimate'] !== null ) {
            if ( $home_metrics['total_requests_estimate'] > 80 ) {
                $perf_score -= 30;
            } elseif ( $home_metrics['total_requests_estimate'] > 40 ) {
                $perf_score -= 15;
            }
        }

        $perf_score = max( 10, $perf_score );

        // Best practices score - based on image sizing and request counts.
        $best_penalty = 0;
        $best_penalty += min( 20, $post_stats['images_missing_sizes'] * 0.5 );

        if ( $home_metrics['script_tags'] !== null && $home_metrics['style_tags'] !== null ) {
            $assets = $home_metrics['script_tags'] + $home_metrics['style_tags'];
            if ( $assets > 60 ) {
                $best_penalty += 30;
            } elseif ( $assets > 30 ) {
                $best_penalty += 15;
            }
        }

        $best_penalty   = min( 80, $best_penalty );
        $best_score     = max( 10, 100 - $best_penalty );

        return array(
            'seo_score'              => $seo_score,
            'accessibility_score'    => $acc_score,
            'performance_score'      => $perf_score,
            'best_practices_score'   => $best_score,
            'total_posts'            => $post_stats['total_posts'],
            'headings'               => array(
                'no_h1'            => $post_stats['no_h1'],
                'multiple_h1'      => $post_stats['multiple_h1'],
                'sequence_issues'  => $post_stats['heading_sequence_issues'],
            ),
            'missing_meta_descriptions' => isset( $post_stats['missing_meta_descriptions'] ) ? intval( $post_stats['missing_meta_descriptions'] ) : 0,
            'images'                 => array(
                'total'            => $post_stats['images_total'],
                'missing_alt'      => $post_stats['images_missing_alt'],
                'missing_sizes'    => $post_stats['images_missing_sizes'],
            ),
            'home'                   => $home_metrics,
            'category_issues'        => self::build_category_issues( $post_stats, $home_metrics ),
        );
    }

    private static function update_history( $summary, $issues, $timestamp ) {
        $history = get_option( 'ffasseoautoai_audit_history', array() );
        if ( ! is_array( $history ) ) {
            $history = array();
        }

        $current = array(
            'timestamp' => $timestamp,
            'scores'    => array(
                'seo'            => isset( $summary['seo_score'] ) ? intval( $summary['seo_score'] ) : 0,
                'accessibility'  => isset( $summary['accessibility_score'] ) ? intval( $summary['accessibility_score'] ) : 0,
                'performance'    => isset( $summary['performance_score'] ) ? intval( $summary['performance_score'] ) : 0,
                'best_practices' => isset( $summary['best_practices_score'] ) ? intval( $summary['best_practices_score'] ) : 0,
            ),
            'issues_count' => is_array( $issues ) ? count( $issues ) : 0,
        );

        $previous = ! empty( $history ) ? end( $history ) : null;
        $delta = array();

        if ( $previous && isset( $previous['scores'] ) ) {
            $delta = array(
                'seo'            => $current['scores']['seo'] - intval( $previous['scores']['seo'] ),
                'accessibility'  => $current['scores']['accessibility'] - intval( $previous['scores']['accessibility'] ),
                'performance'    => $current['scores']['performance'] - intval( $previous['scores']['performance'] ),
                'best_practices' => $current['scores']['best_practices'] - intval( $previous['scores']['best_practices'] ),
                'issues'         => $current['issues_count'] - intval( $previous['issues_count'] ),
            );
        }

        $history[] = $current;
        if ( count( $history ) > 10 ) {
            $history = array_slice( $history, -10 );
        }

        update_option( 'ffasseoautoai_audit_history', $history );

        return array(
            'previous' => $previous,
            'delta'    => $delta,
            'count'    => count( $history ),
        );
    }

    private static function collect_asset_urls( DOMDocument $dom ) {
        $script_urls = array();
        $style_urls  = array();
        $image_urls  = array();
        $blocking_scripts = 0;

        $scripts = $dom->getElementsByTagName( 'script' );
        foreach ( $scripts as $script ) {
            $src = $script->getAttribute( 'src' );
            $url = self::normalize_asset_url( $src );
            if ( ! empty( $url ) ) {
                if ( self::is_core_asset_url( $url ) ) {
                    continue;
                }
                $script_urls[] = $url;
                $has_async = $script->hasAttribute( 'async' );
                $has_defer = $script->hasAttribute( 'defer' );
                if ( ! $has_async && ! $has_defer ) {
                    $blocking_scripts++;
                }
            }
        }

        $links = $dom->getElementsByTagName( 'link' );
        foreach ( $links as $link ) {
            $rel = strtolower( $link->getAttribute( 'rel' ) );
            if ( strpos( $rel, 'stylesheet' ) === false ) {
                continue;
            }
            $href = $link->getAttribute( 'href' );
            $url  = self::normalize_asset_url( $href );
            if ( ! empty( $url ) ) {
                if ( self::is_core_asset_url( $url ) ) {
                    continue;
                }
                $style_urls[] = $url;
            }
        }

        $images = $dom->getElementsByTagName( 'img' );
        foreach ( $images as $img ) {
            $src = $img->getAttribute( 'src' );
            if ( empty( $src ) && $img->hasAttribute( 'data-src' ) ) {
            $src = $img->getAttribute( 'data-src' );
            }
            $url = self::normalize_asset_url( $src );
            if ( ! empty( $url ) ) {
                if ( self::is_core_asset_url( $url ) ) {
                    continue;
                }
                $image_urls[] = $url;
            }
        }

        return array(
            'script_urls' => array_values( array_unique( $script_urls ) ),
            'style_urls'  => array_values( array_unique( $style_urls ) ),
            'image_urls'  => array_values( array_unique( $image_urls ) ),
            'blocking_scripts' => $blocking_scripts,
        );
    }

    private static function normalize_asset_url( $url ) {
        $url = trim( (string) $url );
        if ( $url === '' ) {
            return '';
        }

        $lower = strtolower( $url );
        if ( strpos( $lower, 'data:' ) === 0 || strpos( $lower, 'javascript:' ) === 0 || strpos( $lower, 'mailto:' ) === 0 || strpos( $lower, 'tel:' ) === 0 ) {
            return '';
        }

        if ( strpos( $url, 'http://' ) === 0 || strpos( $url, 'https://' ) === 0 ) {
            return esc_url_raw( $url );
        }

        if ( strpos( $url, '//' ) === 0 ) {
            $scheme = wp_parse_url( home_url(), PHP_URL_SCHEME );
            if ( empty( $scheme ) ) {
                $scheme = 'https';
            }
            return esc_url_raw( $scheme . ':' . $url );
        }

        if ( strpos( $url, '/' ) === 0 ) {
            return esc_url_raw( home_url( $url ) );
        }

        return esc_url_raw( home_url( '/' . ltrim( $url, '/' ) ) );
    }

    private static function filter_auditable_assets( $urls ) {
        $filtered = array();
        foreach ( $urls as $url ) {
            if ( ! $url ) {
                continue;
            }
            if ( self::is_core_asset_url( $url ) ) {
                continue;
            }
            $filtered[] = $url;
        }

        return array_values( array_unique( $filtered ) );
    }

    private static function is_core_asset_url( $url ) {
        $path = wp_parse_url( $url, PHP_URL_PATH );
        if ( empty( $path ) ) {
            return false;
        }

        return strpos( $path, '/wp-includes/' ) !== false || strpos( $path, '/wp-admin/' ) !== false;
    }

    private static function normalize_headers( $headers ) {
        if ( is_object( $headers ) && method_exists( $headers, 'getAll' ) ) {
            $headers = $headers->getAll();
        } elseif ( is_object( $headers ) ) {
            $headers = (array) $headers;
        }

        if ( ! is_array( $headers ) ) {
            return array();
        }

        $normalized = array();
        foreach ( $headers as $key => $value ) {
            $name = strtolower( (string) $key );
            if ( is_array( $value ) ) {
                $value = implode( ', ', $value );
            }
            $normalized[ $name ] = trim( (string) $value );
        }

        return $normalized;
    }

    private static function pick_headers( $headers ) {
        $keys = array(
            'cache-control',
            'expires',
            'pragma',
            'age',
            'x-cache',
            'x-cache-hits',
            'x-cache-status',
            'cf-cache-status',
            'content-encoding',
            'content-type',
            'server',
            'strict-transport-security',
            'x-content-type-options',
            'x-frame-options',
            'content-security-policy',
            'referrer-policy',
            'permissions-policy',
        );

        $picked = array();
        foreach ( $keys as $key ) {
            if ( isset( $headers[ $key ] ) && $headers[ $key ] !== '' ) {
                $picked[ $key ] = $headers[ $key ];
            }
        }

        return $picked;
    }

    private static function detect_cache( $headers ) {
        $cache_control = isset( $headers['cache-control'] ) ? $headers['cache-control'] : '';
        if ( stripos( $cache_control, 'max-age' ) !== false || stripos( $cache_control, 's-maxage' ) !== false || stripos( $cache_control, 'public' ) !== false ) {
            return true;
        }

        $signals = array( 'x-cache', 'x-cache-hits', 'x-cache-status', 'cf-cache-status', 'age' );
        foreach ( $signals as $key ) {
            if ( ! empty( $headers[ $key ] ) ) {
                return true;
            }
        }

        return false;
    }

    private static function detect_compression( $headers ) {
        $encoding = isset( $headers['content-encoding'] ) ? strtolower( $headers['content-encoding'] ) : '';
        if ( $encoding === '' ) {
            return false;
        }

        return strpos( $encoding, 'gzip' ) !== false || strpos( $encoding, 'br' ) !== false || strpos( $encoding, 'deflate' ) !== false;
    }

    private static function count_third_party_assets( $urls ) {
        $base_host = wp_parse_url( home_url(), PHP_URL_HOST );
        $third_party = array();

        foreach ( $urls as $url ) {
            $host = wp_parse_url( $url, PHP_URL_HOST );
            if ( empty( $host ) || empty( $base_host ) ) {
                continue;
            }
            if ( strtolower( $host ) !== strtolower( $base_host ) ) {
                $third_party[] = $url;
            }
        }

        $third_party = array_values( array_unique( $third_party ) );

        return array(
            'count' => count( $third_party ),
            'urls'  => $third_party,
        );
    }

    private static function check_security_headers( $urls ) {
        $urls = array_values( array_unique( array_filter( $urls ) ) );
        $limit = (int) apply_filters( 'ffasseoautoai_security_header_limit', 20 );
        if ( $limit <= 0 ) {
            $limit = 20;
        }
        $timeout = (int) apply_filters( 'ffasseoautoai_security_header_timeout', 6 );

        $checked = 0;
        $results = array();
        $errors = array();
        $missing_counts = array(
            'x-content-type-options' => 0,
            'frame-ancestors'        => 0,
            'referrer-policy'        => 0,
            'strict-transport-security' => 0,
        );

        foreach ( $urls as $url ) {
            if ( $checked >= $limit ) {
                break;
            }

            $checked++;
            $headers = self::fetch_url_headers( $url, $timeout );
            if ( is_wp_error( $headers ) ) {
                $errors[] = array(
                    'url'     => $url,
                    'message' => $headers->get_error_message(),
                );
                continue;
            }

            $missing = array();
            $headers = array_change_key_case( $headers, CASE_LOWER );

            if ( empty( $headers['x-content-type-options'] ) ) {
                $missing[] = 'x-content-type-options';
                $missing_counts['x-content-type-options']++;
            }

            $has_frame_header = ! empty( $headers['x-frame-options'] );
            $has_csp_frame = ! empty( $headers['content-security-policy'] ) && stripos( $headers['content-security-policy'], 'frame-ancestors' ) !== false;
            if ( ! $has_frame_header && ! $has_csp_frame ) {
                $missing[] = 'frame-ancestors';
                $missing_counts['frame-ancestors']++;
            }

            if ( empty( $headers['referrer-policy'] ) ) {
                $missing[] = 'referrer-policy';
                $missing_counts['referrer-policy']++;
            }

            $scheme = wp_parse_url( $url, PHP_URL_SCHEME );
            if ( $scheme === 'https' && empty( $headers['strict-transport-security'] ) ) {
                $missing[] = 'strict-transport-security';
                $missing_counts['strict-transport-security']++;
            }

            if ( ! empty( $missing ) ) {
                $results[] = array(
                    'url'     => $url,
                    'missing' => $missing,
                );
            }
        }

        return array(
            'checked'        => $checked,
            'total'          => count( $urls ),
            'results'        => $results,
            'missing_counts' => $missing_counts,
            'errors'         => $errors,
            'limit'          => $limit,
        );
    }

    private static function fetch_url_headers( $url, $timeout ) {
        $response = wp_safe_remote_head( $url, array( 'timeout' => $timeout, 'redirection' => 3 ) );
        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $code = wp_remote_retrieve_response_code( $response );
        if ( $code === 405 ) {
            $response = wp_safe_remote_get( $url, array( 'timeout' => $timeout, 'redirection' => 3 ) );
            if ( is_wp_error( $response ) ) {
                return $response;
            }
            $code = wp_remote_retrieve_response_code( $response );
        }

        if ( $code >= 400 ) {
            return new WP_Error( 'http_error', 'HTTP ' . $code );
        }

        $headers = wp_remote_retrieve_headers( $response );
        return self::normalize_headers( $headers );
    }

    private static function analyze_asset_sizes( $script_urls, $style_urls ) {
        $assets = array();
        foreach ( $script_urls as $url ) {
            $assets[] = array(
                'url'  => $url,
                'type' => 'script',
            );
        }
        foreach ( $style_urls as $url ) {
            $assets[] = array(
                'url'  => $url,
                'type' => 'style',
            );
        }

        $limit = (int) apply_filters( 'ffasseoautoai_asset_size_limit', 30 );
        if ( $limit <= 0 ) {
            $limit = 30;
        }
        $timeout = (int) apply_filters( 'ffasseoautoai_asset_size_timeout', 6 );
        $large_threshold = (int) apply_filters( 'ffasseoautoai_large_asset_threshold', 250000 );

        $total = count( $assets );
        $checked = 0;
        $total_bytes = 0;
        $script_bytes = 0;
        $style_bytes = 0;
        $large_assets = array();
        $unminified_assets = array();

        foreach ( $assets as $asset ) {
            if ( $checked >= $limit ) {
                break;
            }

            $checked++;
            $url = $asset['url'];
            $size = self::fetch_content_length( $url, $timeout );

            if ( $size !== null ) {
                $total_bytes += $size;
                if ( $asset['type'] === 'script' ) {
                    $script_bytes += $size;
                } else {
                    $style_bytes += $size;
                }
                if ( $size >= $large_threshold ) {
                    $large_assets[] = array(
                        'url'  => $url,
                        'size' => $size,
                    );
                }
            }

            if ( self::is_unminified_asset( $url ) ) {
                $unminified_assets[] = $url;
            }
        }

        return array(
            'checked'           => $checked,
            'total'             => $total,
            'total_bytes'       => $total_bytes,
            'script_bytes'      => $script_bytes,
            'style_bytes'       => $style_bytes,
            'large_assets'      => $large_assets,
            'unminified_assets' => array_values( array_unique( $unminified_assets ) ),
        );
    }

    private static function fetch_content_length( $url, $timeout ) {
        $response = wp_safe_remote_head( $url, array( 'timeout' => $timeout, 'redirection' => 3 ) );
        if ( is_wp_error( $response ) ) {
            return null;
        }

        $headers = wp_remote_retrieve_headers( $response );
        if ( is_object( $headers ) && method_exists( $headers, 'getAll' ) ) {
            $headers = $headers->getAll();
        } elseif ( is_object( $headers ) ) {
            $headers = (array) $headers;
        }

        if ( is_array( $headers ) ) {
            foreach ( $headers as $key => $value ) {
                if ( strtolower( $key ) === 'content-length' ) {
                    return intval( $value );
                }
            }
        }

        return null;
    }

    private static function is_unminified_asset( $url ) {
        $path = wp_parse_url( $url, PHP_URL_PATH );
        if ( empty( $path ) ) {
            return false;
        }

        $lower = strtolower( $path );
        if ( substr( $lower, -3 ) !== '.js' && substr( $lower, -4 ) !== '.css' ) {
            return false;
        }

        if ( strpos( $lower, '.min.' ) !== false ) {
            return false;
        }
        if ( strpos( $lower, '/ffasseoautoai-minify/' ) !== false ) {
            return false;
        }

        $settings = get_option( 'ffasseoautoai_minify_settings', array() );
        if ( ! empty( $settings['apply_minified'] ) ) {
            $type = substr( $lower, -3 ) === '.js' ? 'js' : 'css';
            $map = get_option( 'ffasseoautoai_minify_map', array() );
            if ( ! empty( $map[ $type ] ) && is_array( $map[ $type ] ) ) {
                $normalized = self::normalize_map_url( $url );
                if ( $normalized !== '' && isset( $map[ $type ][ $normalized ] ) ) {
                    return false;
                }
                foreach ( $map[ $type ] as $original => $minified ) {
                    if ( $normalized !== '' && $normalized === self::normalize_map_url( $minified ) ) {
                        return false;
                    }
                }
            }
        }

        return true;
    }

    private static function normalize_map_url( $url ) {
        $parts = wp_parse_url( $url );
        if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
            return '';
        }

        $normalized = strtolower( $parts['scheme'] ) . '://' . strtolower( $parts['host'] );
        if ( ! empty( $parts['port'] ) ) {
            $normalized .= ':' . $parts['port'];
        }
        $normalized .= isset( $parts['path'] ) ? $parts['path'] : '/';
        return $normalized;
    }

    private static function check_asset_urls( $urls ) {
        $urls = array_values( array_unique( array_filter( $urls ) ) );
        $total = count( $urls );

        $limit   = (int) apply_filters( 'ffasseoautoai_asset_check_limit', 50 );
        $timeout = (int) apply_filters( 'ffasseoautoai_asset_check_timeout', 6 );

        $errors  = array();
        $checked = 0;

        foreach ( $urls as $url ) {
            if ( $checked >= $limit ) {
                break;
            }

            $checked++;
            $response = wp_safe_remote_head( $url, array( 'timeout' => $timeout, 'redirection' => 3 ) );

            if ( is_wp_error( $response ) ) {
                $errors[] = array(
                    'url'     => $url,
                    'status'  => 'error',
                    'message' => $response->get_error_message(),
                );
                continue;
            }

            $code = wp_remote_retrieve_response_code( $response );
            if ( $code === 405 ) {
                $response = wp_safe_remote_get( $url, array( 'timeout' => $timeout, 'redirection' => 3 ) );
                if ( is_wp_error( $response ) ) {
                    $errors[] = array(
                        'url'     => $url,
                        'status'  => 'error',
                        'message' => $response->get_error_message(),
                    );
                    continue;
                }
                $code = wp_remote_retrieve_response_code( $response );
            }

            if ( empty( $code ) || $code >= 400 ) {
                $errors[] = array(
                    'url'     => $url,
                    'status'  => $code ? $code : 'error',
                    'message' => wp_remote_retrieve_response_message( $response ),
                );
            }
        }

        return array(
            'errors'  => $errors,
            'checked' => $checked,
            'total'   => $total,
        );
    }

    private static function build_category_issues( $post_stats, $home_metrics ) {
        $issues = array(
            'seo'            => array(),
            'accessibility'  => array(),
            'performance'    => array(),
            'best_practices' => array(),
        );

        if ( $post_stats['no_h1'] > 0 ) {
            $issues['seo'][] = array(
                'severity' => 'critical',
                /* translators: %d: number of pages. */
                'issue'    => sprintf( _n( '%d page has no H1 heading.', '%d pages have no H1 heading.', $post_stats['no_h1'], 'ffas-seo-auto-ai' ), $post_stats['no_h1'] ),
                'fix'      => __( 'Add one descriptive H1 per page to describe the main topic.', 'ffas-seo-auto-ai' ),
            );
        }
        if ( $post_stats['multiple_h1'] > 0 ) {
            $issues['seo'][] = array(
                'severity' => 'critical',
                /* translators: %d: number of pages. */
                'issue'    => sprintf( _n( '%d page has multiple H1 headings.', '%d pages have multiple H1 headings.', $post_stats['multiple_h1'], 'ffas-seo-auto-ai' ), $post_stats['multiple_h1'] ),
                'fix'      => __( 'Use a single H1 per page and use H2-H6 for subsections.', 'ffas-seo-auto-ai' ),
            );
        }

        if ( $post_stats['images_missing_alt'] > 0 ) {
            $issues['accessibility'][] = array(
                'severity' => 'critical',
                /* translators: %d: number of images. */
                'issue'    => sprintf( _n( '%d image is missing alt text.', '%d images are missing alt text.', $post_stats['images_missing_alt'], 'ffas-seo-auto-ai' ), $post_stats['images_missing_alt'] ),
                'fix'      => __( 'Add concise, meaningful alt text that describes the content or purpose of each image.', 'ffas-seo-auto-ai' ),
            );
        }
        if ( $post_stats['heading_sequence_issues'] > 0 ) {
            $issues['accessibility'][] = array(
                'severity' => 'warning',
                /* translators: %d: number of pages. */
                'issue'    => sprintf( _n( '%d page has heading level jumps.', '%d pages have heading level jumps.', $post_stats['heading_sequence_issues'], 'ffas-seo-auto-ai' ), $post_stats['heading_sequence_issues'] ),
                'fix'      => __( 'Increase heading levels one step at a time so screen readers can follow structure.', 'ffas-seo-auto-ai' ),
            );
        }
        if ( $post_stats['empty_links'] > 0 ) {
            $issues['accessibility'][] = array(
                'severity' => 'warning',
                /* translators: %d: number of links. */
                'issue'    => sprintf( _n( '%d link has no visible text.', '%d links have no visible text.', $post_stats['empty_links'], 'ffas-seo-auto-ai' ), $post_stats['empty_links'] ),
                'fix'      => __( 'Ensure every link has descriptive text or an accessible label.', 'ffas-seo-auto-ai' ),
            );
        }

        if ( isset( $home_metrics['response_ms'] ) && $home_metrics['response_ms'] !== null && $home_metrics['response_ms'] > 1500 ) {
            $issues['performance'][] = array(
                'severity' => $home_metrics['response_ms'] > 3000 ? 'critical' : 'warning',
                /* translators: %d: number. */
                'issue'    => sprintf( __( 'Homepage response time is about %d ms.', 'ffas-seo-auto-ai' ), intval( $home_metrics['response_ms'] ) ),
                'fix'      => __( 'Turn on page caching and reduce heavy homepage content (large images, sliders, or unused sections).', 'ffas-seo-auto-ai' ),
            );
        }
        if ( isset( $home_metrics['total_requests_estimate'] ) && $home_metrics['total_requests_estimate'] > 40 ) {
            $issues['performance'][] = array(
                'severity' => $home_metrics['total_requests_estimate'] > 80 ? 'critical' : 'warning',
                /* translators: %d: number. */
                'issue'    => sprintf( __( 'Estimated %d requests on the homepage.', 'ffas-seo-auto-ai' ), intval( $home_metrics['total_requests_estimate'] ) ),
                'fix'      => __( 'Remove unused scripts/styles and only load what the homepage needs.', 'ffas-seo-auto-ai' ),
            );
        }
        if ( ! empty( $home_metrics['asset_errors'] ) ) {
            $issues['performance'][] = array(
                'severity' => 'warning',
                /* translators: %d: number of homepage assets. */
                'issue'    => sprintf( _n( '%d homepage asset returned an error.', '%d homepage assets returned errors.', count( $home_metrics['asset_errors'] ), 'ffas-seo-auto-ai' ), count( $home_metrics['asset_errors'] ) ),
                'fix'      => __( 'Fix or remove broken files by updating the theme or plugin that loads them.', 'ffas-seo-auto-ai' ),
            );
        }

        if ( $post_stats['images_missing_sizes'] > 0 ) {
            $issues['best_practices'][] = array(
                'severity' => 'warning',
                /* translators: %d: number of images. */
                'issue'    => sprintf( _n( '%d image is missing width/height attributes.', '%d images are missing width/height attributes.', $post_stats['images_missing_sizes'], 'ffas-seo-auto-ai' ), $post_stats['images_missing_sizes'] ),
                'fix'      => __( 'Reinsert images or regenerate thumbnails so WordPress adds width and height.', 'ffas-seo-auto-ai' ),
            );
        }

        if ( isset( $home_metrics['script_tags'] ) && isset( $home_metrics['style_tags'] ) ) {
            $assets = intval( $home_metrics['script_tags'] ) + intval( $home_metrics['style_tags'] );
            if ( $assets > 30 ) {
                $issues['best_practices'][] = array(
                    'severity' => $assets > 60 ? 'critical' : 'warning',
                    /* translators: %d: number. */
                    'issue'    => sprintf( __( 'Homepage loads %d scripts and stylesheets.', 'ffas-seo-auto-ai' ), $assets ),
                    'fix'      => __( 'Remove unused scripts/styles and load non-critical files later.', 'ffas-seo-auto-ai' ),
                );
            }
        }

        if ( ! empty( $home_metrics['lcp_candidate']['src'] ) ) {
            $issues['performance'][] = array(
                'severity' => 'warning',
                /* translators: %s: text. */
                'issue'    => sprintf( __( 'Largest contentful image appears to be: %s', 'ffas-seo-auto-ai' ), $home_metrics['lcp_candidate']['src'] ),
                'fix'      => __( 'Compress and properly size this image, preload it, and avoid lazy-loading it so it can render faster.', 'ffas-seo-auto-ai' ),
            );
        }

        return $issues;
    }

}
