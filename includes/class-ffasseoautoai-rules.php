<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FFASSEOAUTOAI_Rules {

    public static function evaluate( $context ) {
        $issues = array();

        $post_stats = isset( $context['post_stats'] ) ? $context['post_stats'] : array();
        $home = isset( $context['home_metrics'] ) ? $context['home_metrics'] : array();
        $inventory = isset( $context['inventory'] ) ? $context['inventory'] : array();
        $crawl = isset( $context['crawl'] ) ? $context['crawl'] : array();
        $security_headers = isset( $context['security_headers'] ) ? $context['security_headers'] : array();

        $missing_h1_urls = isset( $post_stats['missing_h1_urls'] ) ? $post_stats['missing_h1_urls'] : array();
        $multiple_h1_urls = isset( $post_stats['multiple_h1_urls'] ) ? $post_stats['multiple_h1_urls'] : array();
        $heading_jump_urls = isset( $post_stats['heading_sequence_urls'] ) ? $post_stats['heading_sequence_urls'] : array();
        $missing_alt_urls = isset( $post_stats['missing_alt_urls'] ) ? $post_stats['missing_alt_urls'] : array();
        $missing_size_urls = isset( $post_stats['missing_size_urls'] ) ? $post_stats['missing_size_urls'] : array();
        $empty_link_urls = isset( $post_stats['empty_link_urls'] ) ? $post_stats['empty_link_urls'] : array();
        $missing_meta_description_urls = isset( $post_stats['missing_meta_description_urls'] ) ? $post_stats['missing_meta_description_urls'] : array();

        if ( ! empty( $post_stats['missing_meta_descriptions'] ) ) {
            $issues[] = self::issue( array(
                'id'       => 'seo_missing_meta_description',
                'title'    => __( 'Pages missing a custom meta description', 'ffas-seo-auto-ai' ),
                'category' => 'seo',
                'severity' => 'warning',
                'impact'   => 'SEO',
                'effort'   => 'easy',
                /* translators: %d: number of pages. */
                'evidence' => sprintf( _n( '%d page relies on a generated fallback description.', '%d pages rely on generated fallback descriptions.', $post_stats['missing_meta_descriptions'], 'ffas-seo-auto-ai' ), $post_stats['missing_meta_descriptions'] ),
                'impacted' => $missing_meta_description_urls,
                'fix'      => __( 'Create a concise, page-specific meta description. AI Helper can prepare a proposal for your approval.', 'ffas-seo-auto-ai' ),
                'verify'   => __( 'View the page source after applying the change and confirm the description meta tag contains the approved text.', 'ffas-seo-auto-ai' ),
            ) );
        }

        if ( ! empty( $post_stats['no_h1'] ) ) {
            $issues[] = self::issue( array(
                'id'       => 'seo_missing_h1',
                'title'    => __( 'Pages missing an H1 heading', 'ffas-seo-auto-ai' ),
                'category' => 'seo',
                'severity' => 'critical',
                'impact'   => 'SEO',
                'effort'   => 'medium',
                /* translators: %d: number, %d: number. */
                'evidence' => sprintf( _n( '%d page has no H1 heading.', '%d pages have no H1 heading.', $post_stats['no_h1'], 'ffas-seo-auto-ai' ), $post_stats['no_h1'] ),
                'impacted' => $missing_h1_urls,
                'fix'      => __( 'Add one main page heading (H1) that clearly describes what the page is about. In WordPress, this is usually the big title or a main Heading block.', 'ffas-seo-auto-ai' ),
                'verify'   => __( 'Open a few of the affected pages and confirm each one has a single clear main heading.', 'ffas-seo-auto-ai' ),
            ) );
        }

        if ( ! empty( $post_stats['multiple_h1'] ) ) {
            $issues[] = self::issue( array(
                'id'       => 'seo_multiple_h1',
                'title'    => __( 'Pages with multiple H1 headings', 'ffas-seo-auto-ai' ),
                'category' => 'seo',
                'severity' => 'critical',
                'impact'   => 'SEO',
                'effort'   => 'medium',
                /* translators: %d: number, %d: number. */
                'evidence' => sprintf( _n( '%d page has multiple H1 headings.', '%d pages have multiple H1 headings.', $post_stats['multiple_h1'], 'ffas-seo-auto-ai' ), $post_stats['multiple_h1'] ),
                'impacted' => $multiple_h1_urls,
                'fix'      => __( 'Keep only one main heading (H1) on each page. Use smaller headings (H2, H3, etc.) for sections under it.', 'ffas-seo-auto-ai' ),
                'verify'   => __( 'Check the affected pages and confirm there is only one main heading.', 'ffas-seo-auto-ai' ),
            ) );
        }

        if ( ! empty( $post_stats['images_missing_alt'] ) ) {
            $issues[] = self::issue( array(
                'id'       => 'a11y_missing_alt',
                'title'    => __( 'Images missing alt text', 'ffas-seo-auto-ai' ),
                'category' => 'accessibility',
                'severity' => 'critical',
                'impact'   => 'Accessibility',
                'effort'   => 'medium',
                /* translators: %d: number, %d: number. */
                'evidence' => sprintf( _n( '%d image is missing alt text.', '%d images are missing alt text.', $post_stats['images_missing_alt'], 'ffas-seo-auto-ai' ), $post_stats['images_missing_alt'] ),
                'impacted' => $missing_alt_urls,
                'fix'      => __( 'Add concise, contextual alt text for informative images. AI Helper can prepare a proposal for images saved in page or post content; decorative images should keep an empty alt attribute.', 'ffas-seo-auto-ai' ),
                'verify'   => __( 'Run the audit again and confirm informative images have useful alt text while decorative images retain an empty alt attribute.', 'ffas-seo-auto-ai' ),
            ) );
        }

        if ( ! empty( $post_stats['heading_sequence_issues'] ) ) {
            $issues[] = self::issue( array(
                'id'       => 'a11y_heading_order',
                'title'    => __( 'Heading level jumps detected', 'ffas-seo-auto-ai' ),
                'category' => 'accessibility',
                'severity' => 'warning',
                'impact'   => 'Accessibility',
                'effort'   => 'medium',
                /* translators: %d: number, %d: number. */
                'evidence' => sprintf( _n( '%d page has heading level jumps.', '%d pages have heading level jumps.', $post_stats['heading_sequence_issues'], 'ffas-seo-auto-ai' ), $post_stats['heading_sequence_issues'] ),
                'impacted' => $heading_jump_urls,
                'fix'      => __( 'Use headings in order (H2 after H1, then H3, etc.) so the page structure is easy to follow.', 'ffas-seo-auto-ai' ),
                'verify'   => __( 'Check the page headings in the editor and make sure they move one level at a time.', 'ffas-seo-auto-ai' ),
            ) );
        }

        if ( ! empty( $post_stats['empty_links'] ) ) {
            $issues[] = self::issue( array(
                'id'       => 'a11y_empty_links',
                'title'    => __( 'Links without visible text', 'ffas-seo-auto-ai' ),
                'category' => 'accessibility',
                'severity' => 'warning',
                'impact'   => 'Accessibility',
                'effort'   => 'easy',
                /* translators: %d: number, %d: number. */
                'evidence' => sprintf( _n( '%d link has no visible text.', '%d links have no visible text.', $post_stats['empty_links'], 'ffas-seo-auto-ai' ), $post_stats['empty_links'] ),
                'impacted' => $empty_link_urls,
                'fix'      => __( 'Add readable link text so people know where the link goes.', 'ffas-seo-auto-ai' ),
                'verify'   => __( 'Open the page and make sure every link shows text or a clear label.', 'ffas-seo-auto-ai' ),
            ) );
        }

        if ( ! empty( $post_stats['images_missing_sizes'] ) ) {
            $issues[] = self::issue( array(
                'id'       => 'bp_missing_image_sizes',
                'title'    => __( 'Images missing width/height attributes', 'ffas-seo-auto-ai' ),
                'category' => 'best_practices',
                'severity' => 'warning',
                'impact'   => 'UX',
                'effort'   => 'medium',
                /* translators: %d: number, %d: number. */
                'evidence' => sprintf( _n( '%d image is missing width/height attributes.', '%d images are missing width/height attributes.', $post_stats['images_missing_sizes'], 'ffas-seo-auto-ai' ), $post_stats['images_missing_sizes'] ),
                'impacted' => $missing_size_urls,
                'fix'      => __( 'Ensure images have width and height set. Re-insert the image block or regenerate thumbnails so WordPress adds these values.', 'ffas-seo-auto-ai' ),
                'verify'   => __( 'Check the affected pages and confirm the images now reserve space on load.', 'ffas-seo-auto-ai' ),
            ) );
        }

        if ( isset( $home['response_ms'] ) && $home['response_ms'] !== null && $home['response_ms'] > 1500 ) {
            $issues[] = self::issue( array(
                'id'       => 'perf_slow_home',
                'title'    => __( 'Homepage response time is slow', 'ffas-seo-auto-ai' ),
                'category' => 'performance',
                'severity' => $home['response_ms'] > 3000 ? 'critical' : 'warning',
                'impact'   => 'Performance',
                'effort'   => 'medium',
                /* translators: %d: number. */
                'evidence' => sprintf( __( 'Homepage response time is about %d ms.', 'ffas-seo-auto-ai' ), intval( $home['response_ms'] ) ),
                'fix'      => __( 'Turn on page caching and reduce heavy content on the homepage (large images, sliders, or unused sections).', 'ffas-seo-auto-ai' ),
                'verify'   => __( 'Run the scan again and confirm the homepage responds faster.', 'ffas-seo-auto-ai' ),
            ) );
        }

        if ( isset( $home['asset_insights'] ) && is_array( $home['asset_insights'] ) ) {
            $insights = $home['asset_insights'];
            $large_assets = isset( $insights['large_assets'] ) ? $insights['large_assets'] : array();
            $unminified = isset( $insights['unminified_assets'] ) ? $insights['unminified_assets'] : array();
            $total_bytes = isset( $insights['total_bytes'] ) ? intval( $insights['total_bytes'] ) : 0;

            if ( ! empty( $large_assets ) ) {
                $large_assets = array_values( array_filter( $large_assets, array( __CLASS__, 'is_reportable_large_asset' ) ) );
            }

            if ( ! empty( $unminified ) ) {
                $issues[] = self::issue( array(
                    'id'       => 'perf_unminified_assets',
                    'title'    => __( 'Unminified CSS/JS assets detected', 'ffas-seo-auto-ai' ),
                    'category' => 'performance',
                    'severity' => 'warning',
                    'impact'   => 'Performance',
                    'effort'   => 'easy',
                    /* translators: %d: number. */
                    'evidence' => sprintf( __( '%d CSS/JS files appear to be unminified.', 'ffas-seo-auto-ai' ), count( $unminified ) ),
                    'impacted' => array_slice( $unminified, 0, 10 ),
                    'fix'      => __( 'Use the Minify Tools in this plugin or another optimization plugin to shrink CSS/JS files.', 'ffas-seo-auto-ai' ),
                    'verify'   => __( 'Check that the files now load with a .min filename or re-run the scan.', 'ffas-seo-auto-ai' ),
                ) );
            }

            if ( ! empty( $large_assets ) ) {
                $largest = $large_assets[0];
                foreach ( $large_assets as $asset ) {
                    if ( isset( $asset['size'] ) && $asset['size'] > $largest['size'] ) {
                        $largest = $asset;
                    }
                }

                $severity = isset( $largest['size'] ) && $largest['size'] >= 500000 ? 'critical' : 'warning';
                $issues[] = self::issue( array(
                    'id'       => 'perf_large_assets',
                    'title'    => __( 'Large CSS/JS assets detected', 'ffas-seo-auto-ai' ),
                    'category' => 'performance',
                    'severity' => $severity,
                    'impact'   => 'Performance',
                    'effort'   => 'medium',
                    /* translators: %d: number. */
                    'evidence' => sprintf( __( '%d assets exceed the size threshold.', 'ffas-seo-auto-ai' ), count( $large_assets ) ),
                    'impacted' => array_slice( wp_list_pluck( $large_assets, 'url' ), 0, 10 ),
                    'fix'      => __( 'Reduce large files by removing unused scripts/styles and splitting big bundles where possible.', 'ffas-seo-auto-ai' ),
                    'verify'   => __( 'Run the scan again and confirm fewer large files are listed.', 'ffas-seo-auto-ai' ),
                ) );
            }

            if ( $total_bytes > 1500000 ) {
                $issues[] = self::issue( array(
                    'id'       => 'perf_large_asset_budget',
                    'title'    => __( 'CSS/JS payload exceeds budget', 'ffas-seo-auto-ai' ),
                    'category' => 'performance',
                    'severity' => 'warning',
                    'impact'   => 'Performance',
                    'effort'   => 'medium',
                    /* translators: %d: number. */
                    'evidence' => sprintf( __( 'Total CSS/JS size is about %d KB.', 'ffas-seo-auto-ai' ), round( $total_bytes / 1024 ) ),
                    'fix'      => __( 'Remove unused plugins/scripts and load only what the page needs.', 'ffas-seo-auto-ai' ),
                    'verify'   => __( 'Run the scan again and confirm the total CSS/JS size is lower.', 'ffas-seo-auto-ai' ),
                ) );
            }
        }

        if ( isset( $home['response_size'] ) && $home['response_size'] !== null ) {
            $size = intval( $home['response_size'] );
            if ( $size > 1000000 ) {
                $issues[] = self::issue( array(
                    'id'       => 'perf_large_html_critical',
                    'title'    => __( 'Homepage HTML payload is very large', 'ffas-seo-auto-ai' ),
                    'category' => 'performance',
                    'severity' => 'critical',
                    'impact'   => 'Performance',
                    'effort'   => 'medium',
                    /* translators: %d: number. */
                    'evidence' => sprintf( __( 'Homepage HTML size is about %d bytes.', 'ffas-seo-auto-ai' ), $size ),
                    'fix'      => __( 'Simplify the homepage layout and remove unused sections or large inline scripts.', 'ffas-seo-auto-ai' ),
                    'verify'   => __( 'Run the scan again and check that the HTML size is smaller.', 'ffas-seo-auto-ai' ),
                ) );
            } elseif ( $size > 500000 ) {
                $issues[] = self::issue( array(
                    'id'       => 'perf_large_html',
                    'title'    => __( 'Homepage HTML payload is large', 'ffas-seo-auto-ai' ),
                    'category' => 'performance',
                    'severity' => 'warning',
                    'impact'   => 'Performance',
                    'effort'   => 'medium',
                    /* translators: %d: number. */
                    'evidence' => sprintf( __( 'Homepage HTML size is about %d bytes.', 'ffas-seo-auto-ai' ), $size ),
                    'fix'      => __( 'Remove unused homepage sections or heavy widgets to reduce page size.', 'ffas-seo-auto-ai' ),
                    'verify'   => __( 'Run the scan again and confirm the HTML size is smaller.', 'ffas-seo-auto-ai' ),
                ) );
            }
        }

        if ( isset( $home['blocking_scripts'] ) && intval( $home['blocking_scripts'] ) > 5 ) {
            $issues[] = self::issue( array(
                'id'       => 'perf_blocking_scripts',
                'title'    => __( 'Many blocking scripts detected', 'ffas-seo-auto-ai' ),
                'category' => 'performance',
                'severity' => 'warning',
                'impact'   => 'Performance',
                'effort'   => 'medium',
                /* translators: %d: number. */
                'evidence' => sprintf( __( '%d scripts are loaded without async or defer.', 'ffas-seo-auto-ai' ), intval( $home['blocking_scripts'] ) ),
                'fix'      => __( 'Load non-critical scripts with async or defer, or move them to the footer.', 'ffas-seo-auto-ai' ),
                'verify'   => __( 'Run the scan again and confirm fewer scripts are blocking the page.', 'ffas-seo-auto-ai' ),
            ) );
        }

        if ( isset( $home['third_party_assets']['count'] ) && intval( $home['third_party_assets']['count'] ) > 10 ) {
            $third_party_urls = isset( $home['third_party_assets']['urls'] ) ? $home['third_party_assets']['urls'] : array();
            $issues[] = self::issue( array(
                'id'       => 'perf_third_party_assets',
                'title'    => __( 'Many third-party assets detected', 'ffas-seo-auto-ai' ),
                'category' => 'performance',
                'severity' => 'warning',
                'impact'   => 'Performance',
                'effort'   => 'medium',
                /* translators: %d: number. */
                'evidence' => sprintf( __( '%d third-party assets load on the homepage.', 'ffas-seo-auto-ai' ), intval( $home['third_party_assets']['count'] ) ),
                'impacted' => array_slice( $third_party_urls, 0, 10 ),
                'fix'      => __( 'Remove unused tracking tags and load third-party scripts only where needed.', 'ffas-seo-auto-ai' ),
                'verify'   => __( 'Run the scan again and confirm fewer third-party files load.', 'ffas-seo-auto-ai' ),
            ) );
        }

        if ( isset( $home['total_requests_estimate'] ) && $home['total_requests_estimate'] > 40 ) {
            $issues[] = self::issue( array(
                'id'       => 'perf_many_requests',
                'title'    => __( 'Homepage has many requests', 'ffas-seo-auto-ai' ),
                'category' => 'performance',
                'severity' => $home['total_requests_estimate'] > 80 ? 'critical' : 'warning',
                'impact'   => 'Performance',
                'effort'   => 'medium',
                /* translators: %d: number. */
                'evidence' => sprintf( __( 'Estimated %d requests on the homepage.', 'ffas-seo-auto-ai' ), intval( $home['total_requests_estimate'] ) ),
                'fix'      => __( 'Remove unused plugins/scripts and combine small files where safe.', 'ffas-seo-auto-ai' ),
                'verify'   => __( 'Run the scan again and check that the request count drops.', 'ffas-seo-auto-ai' ),
            ) );
        }

        if ( ! empty( $home['asset_errors'] ) ) {
            $impacted = array();
            foreach ( $home['asset_errors'] as $error ) {
                if ( ! empty( $error['url'] ) ) {
                    $impacted[] = $error['url'];
                }
            }

            $issues[] = self::issue( array(
                'id'       => 'perf_asset_errors',
                'title'    => __( 'Homepage assets returning errors', 'ffas-seo-auto-ai' ),
                'category' => 'performance',
                'severity' => 'warning',
                'impact'   => 'Performance',
                'effort'   => 'medium',
                /* translators: %d: number, %d: number. */
                'evidence' => sprintf( _n( '%d homepage asset returned an error.', '%d homepage assets returned errors.', count( $home['asset_errors'] ), 'ffas-seo-auto-ai' ), count( $home['asset_errors'] ) ),
                'impacted' => $impacted,
                'fix'      => __( 'Fix or remove the broken files. This usually means updating a theme or plugin asset path.', 'ffas-seo-auto-ai' ),
                'verify'   => __( 'Reload the homepage and confirm the files load without errors.', 'ffas-seo-auto-ai' ),
            ) );
        }

        if ( ! empty( $crawl['errors'] ) ) {
            $crawl_impacted = array();
            foreach ( $crawl['errors'] as $error ) {
                if ( ! empty( $error['url'] ) ) {
                    $crawl_impacted[] = $error['url'];
                }
            }

            $issues[] = self::issue( array(
                'id'       => 'crawl_errors',
                'title'    => __( 'Crawler encountered errors', 'ffas-seo-auto-ai' ),
                'category' => 'reliability',
                'severity' => 'warning',
                'impact'   => 'Reliability',
                'effort'   => 'medium',
                /* translators: %d: number, %d: number. */
                'evidence' => sprintf( _n( '%d URL failed during crawl.', '%d URLs failed during crawl.', count( $crawl['errors'] ), 'ffas-seo-auto-ai' ), count( $crawl['errors'] ) ),
                'impacted' => $crawl_impacted,
                'fix'      => __( 'Open each listed page in your browser and fix any broken links or redirects.', 'ffas-seo-auto-ai' ),
                'verify'   => __( 'Run the scan again and confirm these pages no longer fail.', 'ffas-seo-auto-ai' ),
            ) );
        }

        $plugin_updates = array();
        if ( isset( $inventory['plugins']['updates']['items'] ) && is_array( $inventory['plugins']['updates']['items'] ) ) {
            $plugin_updates = $inventory['plugins']['updates']['items'];
        }

        if ( ! empty( $plugin_updates ) ) {
            $severity = count( $plugin_updates ) >= 5 ? 'critical' : 'warning';
            $impacted = array();
            foreach ( array_slice( $plugin_updates, 0, 10 ) as $plugin ) {
                $label = $plugin['name'];
                if ( ! empty( $plugin['current'] ) || ! empty( $plugin['new'] ) ) {
                    $label .= ' (' . $plugin['current'] . ' -> ' . $plugin['new'] . ')';
                }
                $impacted[] = $label;
            }

            $issues[] = self::issue( array(
                'id'       => 'security_plugin_updates',
                'title'    => __( 'Plugin updates available', 'ffas-seo-auto-ai' ),
                'category' => 'security',
                'severity' => $severity,
                'impact'   => 'Security',
                'effort'   => 'medium',
                /* translators: %d: number, %d: number. */
                'evidence' => sprintf( _n( '%d plugin update is available.', '%d plugin updates are available.', count( $plugin_updates ), 'ffas-seo-auto-ai' ), count( $plugin_updates ) ),
                'impacted' => $impacted,
                'fix'      => __( 'Update plugins from Dashboard → Updates. If possible, test updates on a staging site first.', 'ffas-seo-auto-ai' ),
                'verify'   => __( 'Return to the Updates screen and confirm no plugin updates are pending.', 'ffas-seo-auto-ai' ),
            ) );
        }

        $cookie_settings = get_option( 'ffasseoautoai_cookie_settings', array() );
        if ( empty( $cookie_settings['enabled'] ) ) {
            $issues[] = self::issue( array(
                'id'       => 'privacy_cookie_banner',
                'title'    => __( 'Cookie banner is disabled', 'ffas-seo-auto-ai' ),
                'category' => 'privacy',
                'severity' => 'warning',
                'impact'   => 'Privacy',
                'effort'   => 'easy',
                'evidence' => __( 'Cookie banner is not enabled in plugin settings.', 'ffas-seo-auto-ai' ),
                'fix'      => __( 'Turn on the cookie banner in the plugin settings and review the message text.', 'ffas-seo-auto-ai' ),
                'verify'   => __( 'Open the site in a private/incognito window and confirm the banner appears.', 'ffas-seo-auto-ai' ),
            ) );
        }

        return $issues;
    }

    private static function is_reportable_large_asset( $asset ) {
        if ( empty( $asset['url'] ) ) {
            return false;
        }

        $path = wp_parse_url( $asset['url'], PHP_URL_PATH );
        if ( $path && ( strpos( $path, '/wp-includes/' ) !== false || strpos( $path, '/wp-admin/' ) !== false ) ) {
            return false;
        }
        if ( $path && strpos( $path, '/ffasseoautoai-minify/' ) !== false ) {
            return false;
        }

        return true;
    }

    private static function issue( $args ) {
        return array(
            'id'       => isset( $args['id'] ) ? $args['id'] : '',
            'title'    => isset( $args['title'] ) ? $args['title'] : '',
            'category' => isset( $args['category'] ) ? $args['category'] : '',
            'severity' => isset( $args['severity'] ) ? $args['severity'] : 'warning',
            'impact'   => isset( $args['impact'] ) ? $args['impact'] : '',
            'effort'   => isset( $args['effort'] ) ? $args['effort'] : '',
            'evidence' => isset( $args['evidence'] ) ? $args['evidence'] : '',
            'impacted' => isset( $args['impacted'] ) ? $args['impacted'] : array(),
            'fix'      => isset( $args['fix'] ) ? $args['fix'] : '',
            'verify'   => isset( $args['verify'] ) ? $args['verify'] : '',
            'resources'=> isset( $args['resources'] ) ? $args['resources'] : array(),
        );
    }
}
