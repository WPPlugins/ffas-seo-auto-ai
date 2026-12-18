<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FFASSEOAUTOAI_Crawler {

    public static function crawl( $settings = array() ) {
        $defaults = array(
            'crawl_limit'   => 50,
            'crawl_depth'   => 2,
            'crawl_timeout' => 8,
            'ignore_robots' => false,
        );
        $settings = wp_parse_args( $settings, $defaults );

        $max_urls = max( 1, intval( $settings['crawl_limit'] ) );
        $max_depth = max( 0, intval( $settings['crawl_depth'] ) );
        $timeout = max( 2, intval( $settings['crawl_timeout'] ) );
        $respect_robots = empty( $settings['ignore_robots'] );

        $seed_urls = self::gather_seed_urls( $timeout, $max_urls );
        $queue = array();
        $seen = array();
        $discovered = array();
        $errors = array();

        foreach ( $seed_urls as $url ) {
            $queue[] = array(
                'url'   => $url,
                'depth' => 0,
            );
        }

        $robots_rules = $respect_robots ? self::fetch_robots_rules( $timeout ) : array();
        $base_host = wp_parse_url( home_url(), PHP_URL_HOST );

        while ( ! empty( $queue ) && count( $discovered ) < $max_urls ) {
            $current = array_shift( $queue );
            $url = $current['url'];

            if ( isset( $seen[ $url ] ) ) {
                continue;
            }

            $seen[ $url ] = true;

            if ( $respect_robots && ! self::is_allowed_by_robots( $url, $robots_rules ) ) {
                continue;
            }

            $discovered[] = $url;

            if ( $current['depth'] >= $max_depth ) {
                continue;
            }

            $response = wp_safe_remote_get( $url, array( 'timeout' => $timeout, 'redirection' => 3 ) );
            if ( is_wp_error( $response ) ) {
                $errors[] = array(
                    'url'     => $url,
                    'message' => $response->get_error_message(),
                );
                continue;
            }

            $body = wp_remote_retrieve_body( $response );
            if ( empty( $body ) ) {
                continue;
            }

            $links = self::extract_links( $body );
            foreach ( $links as $link ) {
                $normalized = self::normalize_url( $link );
                if ( empty( $normalized ) ) {
                    continue;
                }

                $host = wp_parse_url( $normalized, PHP_URL_HOST );
                if ( empty( $host ) || $host !== $base_host ) {
                    continue;
                }

                if ( isset( $seen[ $normalized ] ) ) {
                    continue;
                }

                if ( count( $discovered ) + count( $queue ) >= $max_urls ) {
                    break;
                }

                $queue[] = array(
                    'url'   => $normalized,
                    'depth' => $current['depth'] + 1,
                );
            }
        }

        return array(
            'seed_urls'        => $seed_urls,
            'discovered_urls'  => $discovered,
            'errors'           => $errors,
            'robots_respected' => $respect_robots,
            'max_urls'         => $max_urls,
            'max_depth'        => $max_depth,
            'timeout'          => $timeout,
        );
    }

    private static function gather_seed_urls( $timeout, $limit ) {
        $urls = array( home_url() );

        $urls = array_merge( $urls, self::get_menu_urls() );
        $urls = array_merge( $urls, self::get_post_urls( $limit ) );
        $urls = array_merge( $urls, self::get_sitemap_urls( $timeout, $limit ) );

        $normalized = array();
        foreach ( $urls as $url ) {
            $normalized_url = self::normalize_url( $url );
            if ( ! empty( $normalized_url ) ) {
                $normalized[] = $normalized_url;
            }
        }

        return array_values( array_unique( $normalized ) );
    }

    private static function get_menu_urls() {
        $urls = array();
        $menus = wp_get_nav_menus();

        if ( empty( $menus ) ) {
            return $urls;
        }

        foreach ( $menus as $menu ) {
            $items = wp_get_nav_menu_items( $menu->term_id );
            if ( empty( $items ) ) {
                continue;
            }

            foreach ( $items as $item ) {
                if ( ! empty( $item->url ) ) {
                    $urls[] = $item->url;
                }
            }
        }

        return $urls;
    }

    private static function get_post_urls( $limit ) {
        $post_types = get_post_types( array( 'public' => true ), 'names' );
        unset( $post_types['attachment'] );

        $posts = get_posts( array(
            'post_type'      => $post_types,
            'post_status'    => 'publish',
            'posts_per_page' => min( 50, $limit ),
            'fields'         => 'ids',
        ) );

        $urls = array();
        foreach ( $posts as $post_id ) {
            $url = get_permalink( $post_id );
            if ( $url ) {
                $urls[] = $url;
            }
        }

        return $urls;
    }

    private static function get_sitemap_urls( $timeout, $limit ) {
        $urls = array();
        $sitemaps = array(
            home_url( '/sitemap_index.xml' ),
            home_url( '/sitemap.xml' ),
        );

        foreach ( $sitemaps as $sitemap_url ) {
            $response = wp_remote_get( $sitemap_url, array( 'timeout' => $timeout ) );
            if ( is_wp_error( $response ) ) {
                continue;
            }

            $body = wp_remote_retrieve_body( $response );
            if ( empty( $body ) ) {
                continue;
            }

            preg_match_all( '/<loc>([^<]+)<\\/loc>/i', $body, $matches );
            if ( empty( $matches[1] ) ) {
                continue;
            }

            foreach ( $matches[1] as $match ) {
                $urls[] = trim( $match );
                if ( count( $urls ) >= $limit ) {
                    break 2;
                }
            }
        }

        return $urls;
    }

    private static function extract_links( $html ) {
        if ( ! class_exists( 'DOMDocument' ) ) {
            return array();
        }

        libxml_use_internal_errors( true );
        $dom = new DOMDocument();
        $dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
        libxml_clear_errors();

        $links = array();
        foreach ( $dom->getElementsByTagName( 'a' ) as $link ) {
            $href = $link->getAttribute( 'href' );
            if ( ! empty( $href ) ) {
                $links[] = $href;
            }
        }

        return $links;
    }

    private static function normalize_url( $url ) {
        $url = trim( (string) $url );
        if ( $url === '' ) {
            return '';
        }

        $lower = strtolower( $url );
        if ( strpos( $lower, '#' ) === 0 || strpos( $lower, 'mailto:' ) === 0 || strpos( $lower, 'tel:' ) === 0 || strpos( $lower, 'javascript:' ) === 0 || strpos( $lower, 'data:' ) === 0 ) {
            return '';
        }

        if ( strpos( $url, '//' ) === 0 ) {
            $scheme = wp_parse_url( home_url(), PHP_URL_SCHEME );
            $url = $scheme . ':' . $url;
        } elseif ( strpos( $url, 'http://' ) !== 0 && strpos( $url, 'https://' ) !== 0 ) {
            if ( strpos( $url, '/' ) === 0 ) {
                $url = home_url( $url );
            } else {
                $url = home_url( '/' . ltrim( $url, '/' ) );
            }
        }

        $parts = wp_parse_url( $url );
        if ( empty( $parts['host'] ) ) {
            return '';
        }

        $normalized = $parts['scheme'] . '://' . $parts['host'];
        if ( isset( $parts['port'] ) ) {
            $normalized .= ':' . $parts['port'];
        }
        $normalized .= isset( $parts['path'] ) ? $parts['path'] : '/';
        if ( ! empty( $parts['query'] ) ) {
            $normalized .= '?' . $parts['query'];
        }

        return esc_url_raw( $normalized );
    }

    private static function fetch_robots_rules( $timeout ) {
        $response = wp_remote_get( home_url( '/robots.txt' ), array( 'timeout' => $timeout ) );
        if ( is_wp_error( $response ) ) {
            return array();
        }

        $body = wp_remote_retrieve_body( $response );
        if ( empty( $body ) ) {
            return array();
        }

        $lines = preg_split( '/\\r?\\n/', $body );
        $rules = array();
        $current_agent = '';

        foreach ( $lines as $line ) {
            $line = preg_replace( '/#.*/', '', $line );
            $line = trim( $line );
            if ( $line === '' ) {
                continue;
            }

            if ( stripos( $line, 'user-agent:' ) === 0 ) {
                $current_agent = trim( substr( $line, 11 ) );
                continue;
            }

            if ( stripos( $line, 'disallow:' ) === 0 ) {
                if ( $current_agent !== '*' && $current_agent !== '' ) {
                    continue;
                }
                $path = trim( substr( $line, 9 ) );
                if ( $path !== '' ) {
                    $rules[] = $path;
                }
            }
        }

        return $rules;
    }

    private static function is_allowed_by_robots( $url, $rules ) {
        if ( empty( $rules ) ) {
            return true;
        }

        $path = wp_parse_url( $url, PHP_URL_PATH );
        if ( $path === null ) {
            $path = '/';
        }

        foreach ( $rules as $rule ) {
            if ( $rule === '/' ) {
                return false;
            }
            if ( strpos( $path, $rule ) === 0 ) {
                return false;
            }
        }

        return true;
    }
}
