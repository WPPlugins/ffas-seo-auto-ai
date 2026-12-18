<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FFASSEOAUTOAI_Exporter {

    public static function handle_csv_export() {
        self::export( 'csv' );
    }

    public static function handle_pdf_export() {
        self::export( 'pdf' );
    }

    private static function export( $format ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to export reports.', 'ffas-seo-auto-ai' ) );
        }

        check_admin_referer( 'ffasseoautoai_export_report' );

        $report = get_option( 'ffasseoautoai_last_report', false );
        if ( ! $report || ! is_array( $report ) ) {
            wp_die( esc_html__( 'No audit report found. Run a scan first.', 'ffas-seo-auto-ai' ) );
        }

        $timestamp = isset( $report['timestamp'] ) ? $report['timestamp'] : current_time( 'mysql' );
        $safe_timestamp = preg_replace( '/[^0-9]/', '', $timestamp );
        if ( $safe_timestamp === '' ) {
            $safe_timestamp = gmdate( 'YmdHis' );
        }

        if ( $format === 'csv' ) {
            $filename = 'ffasseoautoai-report-' . $safe_timestamp . '.csv';
            self::output_csv( $report, $filename );
        } else {
            $filename = 'ffasseoautoai-report-' . $safe_timestamp . '.pdf';
            self::output_pdf( $report, $filename );
        }
    }

    private static function write_csv_row( $output, $row ) {
        foreach ( $row as &$cell ) {
            if ( is_string( $cell ) && preg_match( '/^(?:[\t\r\n]|\s*[=+@-])/', $cell ) ) {
                $cell = "'" . $cell;
            }
        }
        unset( $cell );
        fputcsv( $output, $row, ',', '"', '' );
    }

    private static function output_csv( $report, $filename ) {
        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

        $output = fopen( 'php://output', 'w' );
        self::write_csv_row( $output, array( 'Type', 'Key', 'Value', 'Details' ) );

        $summary = isset( $report['summary'] ) ? $report['summary'] : array();
        $scores = array(
            'SEO'            => isset( $summary['seo_score'] ) ? $summary['seo_score'] : '',
            'Accessibility'  => isset( $summary['accessibility_score'] ) ? $summary['accessibility_score'] : '',
            'Performance'    => isset( $summary['performance_score'] ) ? $summary['performance_score'] : '',
            'Best Practices' => isset( $summary['best_practices_score'] ) ? $summary['best_practices_score'] : '',
        );

        foreach ( $scores as $label => $value ) {
            self::write_csv_row( $output, array( 'summary', $label, $value, '' ) );
        }

        $pagespeed = isset( $report['pagespeed'] ) ? $report['pagespeed'] : array();
        if ( ! empty( $pagespeed['scores'] ) ) {
            self::write_csv_row( $output, array( 'pagespeed', 'Strategy', isset( $pagespeed['strategy'] ) ? $pagespeed['strategy'] : '', '' ) );
            foreach ( $pagespeed['scores'] as $key => $value ) {
                self::write_csv_row( $output, array( 'pagespeed', $key, $value, '' ) );
            }
        }

        $inventory = isset( $report['inventory'] ) ? $report['inventory'] : array();
        $theme = isset( $inventory['theme'] ) ? $inventory['theme'] : array();
        $theme_label = ! empty( $theme['name'] ) ? trim( $theme['name'] . ' ' . ( isset( $theme['version'] ) ? $theme['version'] : '' ) ) : '';
        self::write_csv_row( $output, array( 'inventory', 'Active theme', $theme_label, '' ) );

        $active_plugins = isset( $inventory['plugins']['active'] ) ? $inventory['plugins']['active'] : array();
        self::write_csv_row( $output, array( 'inventory', 'Active plugins', count( $active_plugins ), '' ) );
        foreach ( array_slice( $active_plugins, 0, 20 ) as $plugin ) {
            self::write_csv_row( $output, array(
                'inventory',
                'Plugin',
                isset( $plugin['name'] ) ? $plugin['name'] : '',
                isset( $plugin['version'] ) ? $plugin['version'] : '',
            ) );
        }

        $updates = isset( $inventory['plugins']['updates']['items'] ) ? $inventory['plugins']['updates']['items'] : array();
        self::write_csv_row( $output, array( 'inventory', 'Plugin updates', count( $updates ), '' ) );
        foreach ( array_slice( $updates, 0, 20 ) as $plugin ) {
            self::write_csv_row( $output, array(
                'inventory',
                'Plugin update',
                isset( $plugin['name'] ) ? $plugin['name'] : '',
                trim( ( isset( $plugin['current'] ) ? $plugin['current'] : '' ) . ' -> ' . ( isset( $plugin['new'] ) ? $plugin['new'] : '' ) ),
            ) );
        }

        $issues = isset( $report['issues'] ) ? $report['issues'] : array();
        foreach ( $issues as $issue ) {
            $details = array();
            if ( ! empty( $issue['evidence'] ) ) {
                $details[] = 'Evidence: ' . $issue['evidence'];
            }
            if ( ! empty( $issue['fix'] ) ) {
                $details[] = 'Fix: ' . $issue['fix'];
            }
            if ( ! empty( $issue['verify'] ) ) {
                $details[] = 'Verify: ' . $issue['verify'];
            }
            if ( ! empty( $issue['impacted'] ) && is_array( $issue['impacted'] ) ) {
                $details[] = 'Impacted: ' . implode( ' | ', array_slice( $issue['impacted'], 0, 10 ) );
            }

            self::write_csv_row( $output, array(
                'issue',
                isset( $issue['title'] ) ? $issue['title'] : '',
                trim( ( isset( $issue['category'] ) ? $issue['category'] : '' ) . ' ' . ( isset( $issue['severity'] ) ? $issue['severity'] : '' ) ),
                implode( ' || ', $details ),
            ) );
        }

        // phpcs:ignore
        fclose( $output );
        exit;
    }

    private static function output_pdf( $report, $filename ) {
        $lines = self::build_pdf_lines( $report );
        $pdf = self::build_pdf_document( $lines );

        nocache_headers();
        header( 'Content-Type: application/pdf' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        header( 'Content-Length: ' . strlen( $pdf ) );
        // phpcs:ignore
        echo $pdf;
        exit;
    }

    private static function build_pdf_lines( $report ) {
        $lines = array();
        $timestamp = isset( $report['timestamp'] ) ? $report['timestamp'] : current_time( 'mysql' );

        $lines[] = 'FFAS SEO Auto AI Report';
        $lines[] = 'Generated: ' . $timestamp;
        $lines[] = '';

        $summary = isset( $report['summary'] ) ? $report['summary'] : array();
        $lines[] = 'Scores';
        $lines[] = 'SEO: ' . ( isset( $summary['seo_score'] ) ? $summary['seo_score'] : '-' );
        $lines[] = 'Accessibility: ' . ( isset( $summary['accessibility_score'] ) ? $summary['accessibility_score'] : '-' );
        $lines[] = 'Performance: ' . ( isset( $summary['performance_score'] ) ? $summary['performance_score'] : '-' );
        $lines[] = 'Best Practices: ' . ( isset( $summary['best_practices_score'] ) ? $summary['best_practices_score'] : '-' );
        $lines[] = '';

        $pagespeed = isset( $report['pagespeed'] ) ? $report['pagespeed'] : array();
        if ( ! empty( $pagespeed['scores'] ) ) {
            $lines[] = 'PageSpeed Insights (' . ( isset( $pagespeed['strategy'] ) ? $pagespeed['strategy'] : '-' ) . ')';
            foreach ( $pagespeed['scores'] as $key => $value ) {
                $lines[] = ucfirst( str_replace( '-', ' ', $key ) ) . ': ' . $value;
            }
            $lines[] = '';
        }

        $issues = isset( $report['issues'] ) ? $report['issues'] : array();
        $lines[] = 'Issues';
        if ( empty( $issues ) ) {
            $lines[] = 'No issues detected.';
        } else {
            $idx = 1;
            foreach ( $issues as $issue ) {
                $lines[] = $idx . '. ' . ( isset( $issue['title'] ) ? $issue['title'] : 'Issue' );
                $lines[] = '   Category: ' . ( isset( $issue['category'] ) ? $issue['category'] : '-' ) . ' | Severity: ' . ( isset( $issue['severity'] ) ? $issue['severity'] : '-' );
                if ( ! empty( $issue['evidence'] ) ) {
                    $lines[] = '   Evidence: ' . $issue['evidence'];
                }
                if ( ! empty( $issue['fix'] ) ) {
                    $lines[] = '   Fix: ' . $issue['fix'];
                }
                if ( ! empty( $issue['verify'] ) ) {
                    $lines[] = '   Verify: ' . $issue['verify'];
                }
                if ( ! empty( $issue['impacted'] ) && is_array( $issue['impacted'] ) ) {
                    $lines[] = '   Impacted: ' . implode( ' | ', array_slice( $issue['impacted'], 0, 5 ) );
                }
                $lines[] = '';
                $idx++;
            }
        }

        $inventory = isset( $report['inventory'] ) ? $report['inventory'] : array();
        $lines[] = 'Inventory';
        $theme = isset( $inventory['theme'] ) ? $inventory['theme'] : array();
        $theme_label = ! empty( $theme['name'] ) ? trim( $theme['name'] . ' ' . ( isset( $theme['version'] ) ? $theme['version'] : '' ) ) : '-';
        $lines[] = 'Active theme: ' . $theme_label;
        $active_plugins = isset( $inventory['plugins']['active'] ) ? $inventory['plugins']['active'] : array();
        $lines[] = 'Active plugins: ' . count( $active_plugins );
        foreach ( array_slice( $active_plugins, 0, 10 ) as $plugin ) {
            $lines[] = '  - ' . ( isset( $plugin['name'] ) ? $plugin['name'] : '' ) . ' ' . ( isset( $plugin['version'] ) ? $plugin['version'] : '' );
        }
        $updates = isset( $inventory['plugins']['updates']['items'] ) ? $inventory['plugins']['updates']['items'] : array();
        $lines[] = 'Plugin updates: ' . count( $updates );
        foreach ( array_slice( $updates, 0, 10 ) as $plugin ) {
            $lines[] = '  - ' . $plugin['name'] . ' ' . $plugin['current'] . ' -> ' . $plugin['new'];
        }
        $lines[] = '';

        $crawl = isset( $report['crawl'] ) ? $report['crawl'] : array();
        $lines[] = 'Crawl Summary';
        $lines[] = 'Seeds: ' . ( isset( $crawl['seed_urls'] ) ? count( $crawl['seed_urls'] ) : 0 );
        $lines[] = 'Discovered: ' . ( isset( $crawl['discovered_urls'] ) ? count( $crawl['discovered_urls'] ) : 0 );
        $lines[] = 'Errors: ' . ( isset( $crawl['errors'] ) ? count( $crawl['errors'] ) : 0 );
        $lines[] = '';

        return self::wrap_lines( $lines, 90 );
    }

    private static function wrap_lines( $lines, $max ) {
        $wrapped = array();
        foreach ( $lines as $line ) {
            $line = rtrim( (string) $line );
            if ( $line === '' ) {
                $wrapped[] = '';
                continue;
            }
            while ( strlen( $line ) > $max ) {
                $cut = strrpos( substr( $line, 0, $max ), ' ' );
                if ( $cut === false ) {
                    $cut = $max;
                }
                $wrapped[] = substr( $line, 0, $cut );
                $line = ltrim( substr( $line, $cut ) );
            }
            $wrapped[] = $line;
        }
        return $wrapped;
    }

    private static function build_pdf_document( $lines ) {
        $lines_per_page = 45;
        $chunks = array_chunk( $lines, $lines_per_page );
        if ( empty( $chunks ) ) {
            $chunks = array( array() );
        }

        $page_count = count( $chunks );
        $font_obj = 3 + ( $page_count * 2 );

        $objects = array();
        $objects[1] = '1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj';

        $kids = array();
        $obj_index = 3;

        foreach ( $chunks as $chunk ) {
            $page_obj = $obj_index;
            $content_obj = $obj_index + 1;
            $kids[] = $page_obj . ' 0 R';

            $content = "BT\n/F1 12 Tf\n14 TL\n72 750 Td\n";
            foreach ( $chunk as $line ) {
                $content .= '(' . self::escape_pdf_text( $line ) . ") Tj\nT*\n";
            }
            $content .= "ET";

            $objects[ $page_obj ] = $page_obj . ' 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents ' . $content_obj . ' 0 R /Resources << /Font << /F1 ' . $font_obj . ' 0 R >> >> >> endobj';
            $objects[ $content_obj ] = $content_obj . ' 0 obj << /Length ' . strlen( $content ) . ' >> stream' . "\n" . $content . "\nendstream endobj";

            $obj_index += 2;
        }

        $objects[2] = '2 0 obj << /Type /Pages /Kids [' . implode( ' ', $kids ) . '] /Count ' . $page_count . ' >> endobj';
        $objects[ $font_obj ] = $font_obj . ' 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj';

        $max_id = max( array_keys( $objects ) );
        $pdf = "%PDF-1.4\n";
        $offsets = array();

        for ( $id = 1; $id <= $max_id; $id++ ) {
            if ( ! isset( $objects[ $id ] ) ) {
                $objects[ $id ] = $id . ' 0 obj << >> endobj';
            }
            $offsets[ $id ] = strlen( $pdf );
            $pdf .= $objects[ $id ] . "\n";
        }

        $xref = strlen( $pdf );
        $pdf .= "xref\n";
        $pdf .= '0 ' . ( $max_id + 1 ) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ( $id = 1; $id <= $max_id; $id++ ) {
            $pdf .= str_pad( (string) $offsets[ $id ], 10, '0', STR_PAD_LEFT ) . " 00000 n \n";
        }

        $pdf .= "trailer\n";
        $pdf .= '<< /Size ' . ( $max_id + 1 ) . ' /Root 1 0 R >>' . "\n";
        $pdf .= "startxref\n";
        $pdf .= $xref . "\n";
        $pdf .= "%%EOF";

        return $pdf;
    }

    private static function escape_pdf_text( $text ) {
        $text = (string) $text;
        $text = str_replace( '\\', '\\\\', $text );
        $text = str_replace( '(', '\\(', $text );
        $text = str_replace( ')', '\\)', $text );
        return $text;
    }
}

