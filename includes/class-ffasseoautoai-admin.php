<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FFASSEOAUTOAI_Admin {

    public static function register_settings() {
        // Audit settings
        register_setting( 'ffasseoautoai_audit', 'ffasseoautoai_audit_settings', array(
            'sanitize_callback' => array( __CLASS__, 'sanitize_array_option' ),
        ) );

        add_settings_section(
            'ffasseoautoai_audit_main',
            '',
            '__return_false',
            'ffas-seo-auto-ai'
        );

        add_settings_field(
            'ffasseoautoai_audit_ignore_robots',
            __( 'Ignore robots.txt', 'ffas-seo-auto-ai' ),
            array( __CLASS__, 'field_checkbox' ),
            'ffas-seo-auto-ai',
            'ffasseoautoai_audit_main',
            array(
                'option' => 'ffasseoautoai_audit_settings',
                'key'    => 'ignore_robots',
                'label'  => __( 'Ignore robots.txt during admin-only audits', 'ffas-seo-auto-ai' ),
            )
        );

        add_settings_field(
            'ffasseoautoai_audit_crawl_limit',
            __( 'Max crawl URLs', 'ffas-seo-auto-ai' ),
            array( __CLASS__, 'field_text' ),
            'ffas-seo-auto-ai',
            'ffasseoautoai_audit_main',
            array(
                'option' => 'ffasseoautoai_audit_settings',
                'key'    => 'crawl_limit',
                'placeholder' => '50',
                'type'   => 'number',
                'min'    => 1,
                'max'    => 200,
            )
        );

        add_settings_field(
            'ffasseoautoai_audit_crawl_depth',
            __( 'Crawl depth', 'ffas-seo-auto-ai' ),
            array( __CLASS__, 'field_text' ),
            'ffas-seo-auto-ai',
            'ffasseoautoai_audit_main',
            array(
                'option' => 'ffasseoautoai_audit_settings',
                'key'    => 'crawl_depth',
                'placeholder' => '2',
                'type'   => 'number',
                'min'    => 0,
                'max'    => 10,
            )
        );

        add_settings_field(
            'ffasseoautoai_audit_crawl_timeout',
            __( 'Crawl timeout (seconds)', 'ffas-seo-auto-ai' ),
            array( __CLASS__, 'field_text' ),
            'ffas-seo-auto-ai',
            'ffasseoautoai_audit_main',
            array(
                'option' => 'ffasseoautoai_audit_settings',
                'key'    => 'crawl_timeout',
                'placeholder' => '8',
                'type'   => 'number',
                'min'    => 1,
                'max'    => 60,
            )
        );

        add_settings_field(
            'ffasseoautoai_psi_api_key',
            __( 'PageSpeed Insights API key', 'ffas-seo-auto-ai' ),
            array( __CLASS__, 'field_text' ),
            'ffas-seo-auto-ai',
            'ffasseoautoai_audit_main',
            array(
                'option' => 'ffasseoautoai_audit_settings',
                'key'    => 'psi_api_key',
                'placeholder' => __( 'Enter your Google API key', 'ffas-seo-auto-ai' ),
            )
        );

        add_settings_field(
            'ffasseoautoai_psi_strategy',
            __( 'PageSpeed strategy', 'ffas-seo-auto-ai' ),
            array( __CLASS__, 'field_select' ),
            'ffas-seo-auto-ai',
            'ffasseoautoai_audit_main',
            array(
                'option' => 'ffasseoautoai_audit_settings',
                'key'    => 'psi_strategy',
                'options' => array(
                    'mobile'  => __( 'Mobile', 'ffas-seo-auto-ai' ),
                    'desktop' => __( 'Desktop', 'ffas-seo-auto-ai' ),
                ),
            )
        );

        add_settings_field(
            'ffasseoautoai_psi_use_scores',
            __( 'Use PageSpeed scores', 'ffas-seo-auto-ai' ),
            array( __CLASS__, 'field_checkbox' ),
            'ffas-seo-auto-ai',
            'ffasseoautoai_audit_main',
            array(
                'option' => 'ffasseoautoai_audit_settings',
                'key'    => 'psi_use_scores',
                'label'  => __( 'Use PageSpeed Insights scores for the dashboard charts', 'ffas-seo-auto-ai' ),
            )
        );
    }

    // Generic field renderers

    public static function sanitize_array_option( $input ) {
        if ( ! is_array( $input ) ) {
            return array();
        }
        $clean = array();
        foreach ( array( 'crawl_limit' => array( 1, 200 ), 'crawl_depth' => array( 0, 10 ), 'crawl_timeout' => array( 1, 60 ) ) as $key => $range ) {
            if ( isset( $input[ $key ] ) && is_numeric( $input[ $key ] ) ) {
                $clean[ $key ] = min( $range[1], max( $range[0], intval( $input[ $key ] ) ) );
            }
        }
        foreach ( array( 'ignore_robots', 'psi_use_scores' ) as $key ) {
            $clean[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
        }
        $clean['psi_strategy'] = 'desktop' === ( $input['psi_strategy'] ?? '' ) ? 'desktop' : 'mobile';
        $clean['psi_api_key'] = sanitize_text_field( $input['psi_api_key'] ?? '' );
        return $clean;
    }

    public static function field_checkbox( $args ) {
        $option_name = $args['option'];
        $key         = $args['key'];
        $label       = isset( $args['label'] ) ? $args['label'] : '';

        $opts  = get_option( $option_name, array() );
        $value = ! empty( $opts[ $key ] );
        ?>
        <label>
            <input type="checkbox" name="<?php echo esc_attr( $option_name . '[' . $key . ']' ); ?>" value="1" <?php checked( $value ); ?> />
            <?php echo esc_html( $label ); ?>
        </label>
        <?php
    }

    public static function field_text( $args ) {
        $option_name = $args['option'];
        $key         = $args['key'];
        $placeholder = isset( $args['placeholder'] ) ? $args['placeholder'] : '';
        $type        = isset( $args['type'] ) && in_array( $args['type'], array( 'text', 'number', 'url', 'email' ), true ) ? $args['type'] : 'text';
        $min         = isset( $args['min'] ) ? $args['min'] : null;
        $max         = isset( $args['max'] ) ? $args['max'] : null;

        $opts  = get_option( $option_name, array() );
        $value = isset( $opts[ $key ] ) ? $opts[ $key ] : '';
        if ( self::is_sensitive_field( $key, $args ) ) {
            self::render_sensitive_input(
                $option_name . '[' . $key . ']',
                $value,
                $placeholder
            );
            return;
        }
        ?>
        <input
            type="<?php echo esc_attr( $type ); ?>"
            class="regular-text"
            name="<?php echo esc_attr( $option_name . '[' . $key . ']' ); ?>"
            value="<?php echo esc_attr( $value ); ?>"
            placeholder="<?php echo esc_attr( $placeholder ); ?>"
            autocomplete="off"
            data-form-type="other"
            data-lpignore="true"
            data-1p-ignore="true"
            <?php if ( null !== $min ) : ?>min="<?php echo esc_attr( $min ); ?>"<?php endif; ?>
            <?php if ( null !== $max ) : ?>max="<?php echo esc_attr( $max ); ?>"<?php endif; ?>
        />
        <?php
    }

    public static function render_sensitive_input( $name, $value = '', $placeholder = '', $input_id = '' ) {
        $input_id = $input_id ? $input_id : wp_unique_id( 'ffasseoautoai-sensitive-' );
        ?>
        <span class="ffasseoautoai-sensitive-field">
            <input
                type="password"
                id="<?php echo esc_attr( $input_id ); ?>"
                class="regular-text ffasseoautoai-sensitive-input"
                name="<?php echo esc_attr( $name ); ?>"
                value="<?php echo esc_attr( $value ); ?>"
                placeholder="<?php echo esc_attr( $placeholder ); ?>"
                autocomplete="new-password"
                data-form-type="other"
                data-lpignore="true"
                data-1p-ignore="true"
                data-bwignore="true"
                autocapitalize="none"
                autocorrect="off"
                spellcheck="false"
                readonly="readonly"
            />
            <button type="button" class="button ffasseoautoai-sensitive-toggle" aria-label="<?php esc_attr_e( 'Show value', 'ffas-seo-auto-ai' ); ?>" data-show-label="<?php esc_attr_e( 'Show value', 'ffas-seo-auto-ai' ); ?>" data-hide-label="<?php esc_attr_e( 'Hide value', 'ffas-seo-auto-ai' ); ?>">
                <span class="dashicons dashicons-visibility" aria-hidden="true"></span>
            </button>
        </span>
        <?php
    }

    private static function is_sensitive_field( $key, $args = array() ) {
        if ( ! empty( $args['sensitive'] ) ) {
            return true;
        }

        return in_array(
            $key,
            array(
                'psi_api_key',
                'indexnow_key',
                'recaptcha_site_key',
                'recaptcha_secret_key',
                'api_key',
                'license_key',
            ),
            true
        );
    }

    public static function field_select( $args ) {
        $option_name = $args['option'];
        $key         = $args['key'];
        $options     = isset( $args['options'] ) && is_array( $args['options'] ) ? $args['options'] : array();

        $opts  = get_option( $option_name, array() );
        $value = isset( $opts[ $key ] ) ? $opts[ $key ] : '';
        ?>
        <select name="<?php echo esc_attr( $option_name . '[' . $key . ']' ); ?>">
            <?php foreach ( $options as $opt_value => $label ) : ?>
                <option value="<?php echo esc_attr( $opt_value ); ?>" <?php selected( $value, $opt_value ); ?>><?php echo esc_html( $label ); ?></option>
            <?php endforeach; ?>
        </select>
        <?php
    }

    public static function render_dashboard_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $report = get_option( 'ffasseoautoai_last_report', false );
        ?>
        <div class="wrap ffasseoautoai-wrap">
            <div id="ffasseoautoai-scan-overlay" class="ffasseoautoai-scan-overlay" aria-hidden="true">
                <div class="ffasseoautoai-scan-spinner" role="status" aria-live="polite">
                    <span class="ffasseoautoai-spinner"></span>
                    <span class="ffasseoautoai-spinner-text"><?php esc_html_e( 'Running audit scan...', 'ffas-seo-auto-ai' ); ?></span>
                </div>
            </div>
            <h1><?php esc_html_e( 'FFAS SEO Auto AI Dashboard', 'ffas-seo-auto-ai' ); ?></h1>

            <p><?php esc_html_e( 'Run a scan to analyse SEO, accessibility and performance. The scan requests public pages and linked assets, including assets served by third-party hosts.', 'ffas-seo-auto-ai' ); ?></p>

            <form id="ffasseoautoai-scan-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ffasseoautoai-card ffasseoautoai-form-card">
                <?php wp_nonce_field( 'ffasseoautoai_run_scan' ); ?>
                <input type="hidden" name="action" value="ffasseoautoai_run_scan" />
                <?php submit_button( __( 'Run scan now', 'ffas-seo-auto-ai' ), 'primary', 'submit', false ); ?>
            </form>

            <h2><?php esc_html_e( 'Audit settings', 'ffas-seo-auto-ai' ); ?></h2>
            <form method="post" action="options.php" class="ffasseoautoai-card ffasseoautoai-form-card" autocomplete="off" data-form-type="other">
                <?php
                settings_fields( 'ffasseoautoai_audit' );
                do_settings_sections( 'ffas-seo-auto-ai' );
                submit_button( __( 'Save audit settings', 'ffas-seo-auto-ai' ) );
                ?>
            </form>

            <?php if ( $report ) : ?>
                <hr />
                <h2><?php esc_html_e( 'Latest report', 'ffas-seo-auto-ai' ); ?></h2>
                <p>
                    <?php
                    printf(
                        /* translators: %s date/time */
                        esc_html__( 'Last scan: %s', 'ffas-seo-auto-ai' ),
                        esc_html( $report['timestamp'] )
                    );
                    ?>
                </p>
                <p class="description"><?php esc_html_e( 'This audit focuses on front-end pages and files in wp-content (themes, plugins, uploads). WordPress core files are excluded.', 'ffas-seo-auto-ai' ); ?></p>
                <div class="ffasseoautoai-export-actions">
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                        <?php wp_nonce_field( 'ffasseoautoai_export_report' ); ?>
                        <input type="hidden" name="action" value="ffasseoautoai_export_csv" />
                        <?php submit_button( __( 'Export CSV', 'ffas-seo-auto-ai' ), 'secondary', 'submit', false ); ?>
                    </form>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                        <?php wp_nonce_field( 'ffasseoautoai_export_report' ); ?>
                        <input type="hidden" name="action" value="ffasseoautoai_export_pdf" />
                        <?php submit_button( __( 'Export PDF', 'ffas-seo-auto-ai' ), 'secondary', 'submit', false ); ?>
                    </form>
                </div>

                <?php
                $s = $report['summary'];
                $home = isset( $s['home'] ) && is_array( $s['home'] ) ? $s['home'] : array();
                $category_issues = isset( $s['category_issues'] ) && is_array( $s['category_issues'] ) ? $s['category_issues'] : array();
                $categories = array(
                    'seo' => array(
                        'label'     => __( 'SEO', 'ffas-seo-auto-ai' ),
                        'score_key' => 'seo_score',
                    ),
                    'accessibility' => array(
                        'label'     => __( 'Accessibility', 'ffas-seo-auto-ai' ),
                        'score_key' => 'accessibility_score',
                    ),
                    'performance' => array(
                        'label'     => __( 'Performance', 'ffas-seo-auto-ai' ),
                        'score_key' => 'performance_score',
                    ),
                    'best_practices' => array(
                        'label'     => __( 'Best Practices', 'ffas-seo-auto-ai' ),
                        'score_key' => 'best_practices_score',
                    ),
                );
                ?>

                <div class="ffasseoautoai-metrics-grid ffasseoautoai-metrics-grid-scores">
                    <div class="ffasseoautoai-card">
                        <h3><?php esc_html_e( 'SEO', 'ffas-seo-auto-ai' ); ?></h3>
                        <canvas id="ffasseoautoai-seo-chart" width="320" height="220"></canvas>
                        <div class="ffasseoautoai-score-value"><?php echo isset( $s['seo_score'] ) ? intval( $s['seo_score'] ) : 0; ?>%</div>
                    </div>
                    <div class="ffasseoautoai-card">
                        <h3><?php esc_html_e( 'Accessibility', 'ffas-seo-auto-ai' ); ?></h3>
                        <canvas id="ffasseoautoai-accessibility-chart" width="320" height="220"></canvas>
                        <div class="ffasseoautoai-score-value"><?php echo ( isset( $s['accessibility_score'] ) ? intval( $s['accessibility_score'] ) . '%' : '0%' ); ?></div>
                    </div>
                    <div class="ffasseoautoai-card">
                        <h3><?php esc_html_e( 'Performance', 'ffas-seo-auto-ai' ); ?></h3>
                        <canvas id="ffasseoautoai-performance-chart" width="320" height="220"></canvas>
                        <div class="ffasseoautoai-score-value"><?php echo ( isset( $s['performance_score'] ) ? intval( $s['performance_score'] ) . '%' : '0%' ); ?></div>
                    </div>
                    <div class="ffasseoautoai-card">
                        <h3><?php esc_html_e( 'Best Practices', 'ffas-seo-auto-ai' ); ?></h3>
                        <canvas id="ffasseoautoai-bestpractices-chart" width="320" height="220"></canvas>
                        <div class="ffasseoautoai-score-value"><?php echo ( isset( $s['best_practices_score'] ) ? intval( $s['best_practices_score'] ) . '%' : '0%' ); ?></div>
                    </div>
                </div>

                <?php
                $pagespeed = isset( $report['pagespeed'] ) && is_array( $report['pagespeed'] ) ? $report['pagespeed'] : array();
                ?>
                <?php if ( ! empty( $pagespeed ) ) : ?>
                    <div class="ffasseoautoai-card">
                        <h3><?php esc_html_e( 'PageSpeed Insights', 'ffas-seo-auto-ai' ); ?></h3>
                        <?php if ( ! empty( $pagespeed['error'] ) ) : ?>
                            <p><?php echo esc_html( $pagespeed['error'] ); ?></p>
                        <?php else : ?>
                            <?php $psi_scores = isset( $pagespeed['scores'] ) ? $pagespeed['scores'] : array(); ?>
                            <ul class="ffasseoautoai-home-metrics">
                                <li><?php esc_html_e( 'Strategy:', 'ffas-seo-auto-ai' ); ?> <strong><?php echo esc_html( isset( $pagespeed['strategy'] ) ? $pagespeed['strategy'] : '-' ); ?></strong></li>
                                <li><?php esc_html_e( 'Performance:', 'ffas-seo-auto-ai' ); ?> <strong><?php echo isset( $psi_scores['performance'] ) ? intval( $psi_scores['performance'] ) : '-'; ?></strong></li>
                                <li><?php esc_html_e( 'Accessibility:', 'ffas-seo-auto-ai' ); ?> <strong><?php echo isset( $psi_scores['accessibility'] ) ? intval( $psi_scores['accessibility'] ) : '-'; ?></strong></li>
                                <li><?php esc_html_e( 'SEO:', 'ffas-seo-auto-ai' ); ?> <strong><?php echo isset( $psi_scores['seo'] ) ? intval( $psi_scores['seo'] ) : '-'; ?></strong></li>
                                <li><?php esc_html_e( 'Best Practices:', 'ffas-seo-auto-ai' ); ?> <strong><?php echo isset( $psi_scores['best-practices'] ) ? intval( $psi_scores['best-practices'] ) : '-'; ?></strong></li>
                            </ul>
                            <p class="description"><?php esc_html_e( 'Plain-language summary:', 'ffas-seo-auto-ai' ); ?></p>
                            <ul class="ffasseoautoai-asset-list">
                                <li><strong><?php esc_html_e( 'Performance:', 'ffas-seo-auto-ai' ); ?></strong> <?php esc_html_e( 'How fast the page feels for visitors. Improve by reducing large images, removing unused scripts, and using caching.', 'ffas-seo-auto-ai' ); ?></li>
                                <li><strong><?php esc_html_e( 'Accessibility:', 'ffas-seo-auto-ai' ); ?></strong> <?php esc_html_e( 'How easy the site is to use with screen readers and keyboards. Improve by adding alt text, labels, and clear headings.', 'ffas-seo-auto-ai' ); ?></li>
                                <li><strong><?php esc_html_e( 'SEO:', 'ffas-seo-auto-ai' ); ?></strong> <?php esc_html_e( 'How easy it is for search engines to understand your pages. Improve with clear titles, headings, and metadata.', 'ffas-seo-auto-ai' ); ?></li>
                                <li><strong><?php esc_html_e( 'Best Practices:', 'ffas-seo-auto-ai' ); ?></strong> <?php esc_html_e( 'General site health like secure connections and modern standards. Improve by fixing warnings and keeping plugins updated.', 'ffas-seo-auto-ai' ); ?></li>
                            </ul>
                            <?php if ( isset( $s['score_source'] ) && $s['score_source'] === 'psi' ) : ?>
                                <p class="description"><?php esc_html_e( 'Dashboard scores are sourced from PageSpeed Insights.', 'ffas-seo-auto-ai' ); ?></p>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php
                $lcp = isset( $report['home_metrics']['lcp_candidate'] ) ? $report['home_metrics']['lcp_candidate'] : array();
                if ( ! empty( $lcp['src'] ) ) :
                ?>
                    <div class="ffasseoautoai-card">
                        <h3><?php esc_html_e( 'LCP image detected', 'ffas-seo-auto-ai' ); ?></h3>
                        <p><?php esc_html_e( 'This is the image most likely affecting Largest Contentful Paint.', 'ffas-seo-auto-ai' ); ?></p>
                        <p><code><?php echo esc_html( $lcp['src'] ); ?></code></p>
                        <div style="margin-top:10px;">
                            <img src="<?php echo esc_url( $lcp['src'] ); ?>" alt="" style="max-width:100%;height:auto;border:1px solid #e2e8f0;border-radius:8px;">
                        </div>
                    </div>
                <?php endif; ?>

                <h3><?php esc_html_e( 'What is keeping the scores from 100%', 'ffas-seo-auto-ai' ); ?></h3>
                <div class="ffasseoautoai-metrics-grid ffasseoautoai-category-grid">
                    <?php foreach ( $categories as $category_key => $category ) : ?>
                        <?php
                        $issues = isset( $category_issues[ $category_key ] ) ? $category_issues[ $category_key ] : array();
                        $score_key = $category['score_key'];
                        $score = isset( $s[ $score_key ] ) ? intval( $s[ $score_key ] ) : 0;
                        ?>
                        <div class="ffasseoautoai-card">
                            <h3><?php echo esc_html( $category['label'] ); ?> <?php echo esc_html( '(' . $score . '%)' ); ?></h3>
                            <?php if ( empty( $issues ) ) : ?>
                                <p><?php esc_html_e( 'No issues found that impact this score.', 'ffas-seo-auto-ai' ); ?></p>
                            <?php else : ?>
                                <ul class="ffasseoautoai-issues">
                                    <?php foreach ( $issues as $issue ) : ?>
                                        <?php $level = isset( $issue['severity'] ) ? $issue['severity'] : 'warning'; ?>
                                        <li class="ffasseoautoai-issue ffasseoautoai-issue-<?php echo esc_attr( $level ); ?>">
                                            <span class="ffasseoautoai-issue-badge ffasseoautoai-issue-badge-<?php echo esc_attr( $level ); ?>">
                                                <?php echo $level === 'critical' ? esc_html__( 'Critical', 'ffas-seo-auto-ai' ) : esc_html__( 'Warning', 'ffas-seo-auto-ai' ); ?>
                                            </span>
                                            <div class="ffasseoautoai-issue-text">
                                                <strong><?php echo isset( $issue['issue'] ) ? esc_html( $issue['issue'] ) : ''; ?></strong>
                                                <?php if ( ! empty( $issue['fix'] ) ) : ?>
                                                    <p class="ffasseoautoai-issue-bestpractice"><?php echo esc_html__( 'Fix:', 'ffas-seo-auto-ai' ); ?> <?php echo esc_html( $issue['fix'] ); ?></p>
                                                <?php endif; ?>
                                            </div>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php
                $issues = isset( $report['issues'] ) && is_array( $report['issues'] ) ? $report['issues'] : array();
                $inventory = isset( $report['inventory'] ) && is_array( $report['inventory'] ) ? $report['inventory'] : array();
                $crawl = isset( $report['crawl'] ) && is_array( $report['crawl'] ) ? $report['crawl'] : array();
                $history = isset( $report['history'] ) && is_array( $report['history'] ) ? $report['history'] : array();
                ?>

                <h3><?php esc_html_e( 'Audit issues', 'ffas-seo-auto-ai' ); ?></h3>
                <div class="ffasseoautoai-card">
                    <?php if ( empty( $issues ) ) : ?>
                        <p><?php esc_html_e( 'No issues detected in the latest scan.', 'ffas-seo-auto-ai' ); ?></p>
                    <?php else : ?>
                        <?php
                        $issues_by_category = array();
                        foreach ( $issues as $issue ) {
                            $cat = ! empty( $issue['category'] ) ? $issue['category'] : 'other';
                            if ( ! isset( $issues_by_category[ $cat ] ) ) {
                                $issues_by_category[ $cat ] = array();
                            }
                            $issues_by_category[ $cat ][] = $issue;
                        }
                        $category_order = array( 'seo', 'accessibility', 'performance', 'best_practices', 'security', 'privacy', 'reliability', 'other' );
                        ?>
                        <?php foreach ( $category_order as $category_key ) : ?>
                            <?php if ( empty( $issues_by_category[ $category_key ] ) ) : ?>
                                <?php continue; ?>
                            <?php endif; ?>
                            <h4><?php echo esc_html( ucwords( str_replace( '_', ' ', $category_key ) ) ); ?></h4>
                            <ul class="ffasseoautoai-issues">
                                <?php foreach ( $issues_by_category[ $category_key ] as $issue ) : ?>
                                    <?php
                                    $level = isset( $issue['severity'] ) ? $issue['severity'] : 'warning';
                                    $impacted = isset( $issue['impacted'] ) && is_array( $issue['impacted'] ) ? $issue['impacted'] : array();
                                    $resources = isset( $issue['resources'] ) && is_array( $issue['resources'] ) ? $issue['resources'] : array();
                                    ?>
                                    <li class="ffasseoautoai-issue ffasseoautoai-issue-<?php echo esc_attr( $level ); ?>">
                                        <span class="ffasseoautoai-issue-badge ffasseoautoai-issue-badge-<?php echo esc_attr( $level ); ?>">
                                            <?php echo $level === 'critical' ? esc_html__( 'Critical', 'ffas-seo-auto-ai' ) : esc_html__( 'Warning', 'ffas-seo-auto-ai' ); ?>
                                        </span>
                                        <div class="ffasseoautoai-issue-text">
                                            <strong><?php echo isset( $issue['title'] ) ? esc_html( $issue['title'] ) : ''; ?></strong>
                                            <p class="ffasseoautoai-issue-meta">
                                                <?php
                                                $meta = array();
                                                if ( ! empty( $issue['impact'] ) ) {
                                                    /* translators: %s: text. */
                                                    $meta[] = sprintf( __( 'Impact: %s', 'ffas-seo-auto-ai' ), $issue['impact'] );
                                                }
                                                if ( ! empty( $issue['effort'] ) ) {
                                                    /* translators: %s: text. */
                                                    $meta[] = sprintf( __( 'Effort: %s', 'ffas-seo-auto-ai' ), $issue['effort'] );
                                                }
                                                echo esc_html( implode( ' | ', $meta ) );
                                                ?>
                                            </p>
                                            <?php if ( ! empty( $issue['evidence'] ) ) : ?>
                                                <p class="ffasseoautoai-issue-detail"><?php echo esc_html__( 'Evidence:', 'ffas-seo-auto-ai' ); ?> <?php echo esc_html( $issue['evidence'] ); ?></p>
                                            <?php endif; ?>
                                            <?php if ( ! empty( $impacted ) ) : ?>
                                                <p class="ffasseoautoai-issue-detail"><?php esc_html_e( 'Affected pages/files:', 'ffas-seo-auto-ai' ); ?></p>
                                                <ul class="ffasseoautoai-asset-list">
                                                    <?php foreach ( array_slice( $impacted, 0, 10 ) as $url ) : ?>
                                                        <li><code><?php echo esc_html( $url ); ?></code></li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            <?php endif; ?>
                                            <?php if ( ! empty( $issue['fix'] ) ) : ?>
                                                <p class="ffasseoautoai-issue-detail"><?php echo esc_html__( 'Fix:', 'ffas-seo-auto-ai' ); ?> <?php echo esc_html( $issue['fix'] ); ?></p>
                                            <?php endif; ?>
                                            <?php if ( ! empty( $issue['verify'] ) ) : ?>
                                                <p class="ffasseoautoai-issue-detail"><?php echo esc_html__( 'Verify:', 'ffas-seo-auto-ai' ); ?> <?php echo esc_html( $issue['verify'] ); ?></p>
                                            <?php endif; ?>
                                            <?php if ( ! empty( $issue['id'] ) && class_exists( 'FFASSEOAUTOAI_AI_Helper' ) && FFASSEOAUTOAI_AI_Helper::supports_issue( $issue['id'] ) ) : ?>
                                                <p class="ffasseoautoai-issue-detail">
                                                    <a class="button button-primary" href="<?php echo esc_url( FFASSEOAUTOAI_AI_Helper::get_issue_url( $issue['id'] ) ); ?>"><?php esc_html_e( 'Open AI Helper', 'ffas-seo-auto-ai' ); ?></a>
                                                </p>
                                            <?php endif; ?>
                                            <?php if ( ! empty( $resources ) ) : ?>
                                                <p class="ffasseoautoai-issue-detail"><?php esc_html_e( 'Resources:', 'ffas-seo-auto-ai' ); ?></p>
                                                <ul class="ffasseoautoai-asset-list">
                                                    <?php foreach ( $resources as $resource ) : ?>
                                                        <li><code><?php echo esc_html( $resource ); ?></code></li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            <?php endif; ?>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <h3><?php esc_html_e( 'Theme & plugin inventory', 'ffas-seo-auto-ai' ); ?></h3>
                <div class="ffasseoautoai-metrics-grid">
                    <div class="ffasseoautoai-card">
                        <h3><?php esc_html_e( 'Themes & plugins', 'ffas-seo-auto-ai' ); ?></h3>
                        <?php
                        $theme = isset( $inventory['theme'] ) ? $inventory['theme'] : array();
                        $plugins = isset( $inventory['plugins'] ) ? $inventory['plugins'] : array();
                        $active_plugins = isset( $plugins['active'] ) ? $plugins['active'] : array();
                        $mu_plugins = isset( $plugins['must_use'] ) ? $plugins['must_use'] : array();
                        $network_plugins = isset( $plugins['network_active'] ) ? $plugins['network_active'] : array();
                        $plugin_updates = isset( $plugins['updates']['items'] ) ? $plugins['updates']['items'] : array();
                        ?>
                        <p><strong><?php esc_html_e( 'Active theme:', 'ffas-seo-auto-ai' ); ?></strong>
                            <?php echo ! empty( $theme['name'] ) ? esc_html( $theme['name'] . ' ' . $theme['version'] ) : '-'; ?>
                        </p>
                        <?php if ( ! empty( $theme['is_child'] ) && ! empty( $theme['parent'] ) ) : ?>
                            <p><strong><?php esc_html_e( 'Parent theme:', 'ffas-seo-auto-ai' ); ?></strong> <?php echo esc_html( $theme['parent'] ); ?></p>
                        <?php endif; ?>
                        <p><strong><?php esc_html_e( 'Active plugins:', 'ffas-seo-auto-ai' ); ?></strong> <?php echo esc_html( count( $active_plugins ) ); ?></p>
                        <?php if ( ! empty( $active_plugins ) ) : ?>
                            <ul class="ffasseoautoai-asset-list">
                                <?php foreach ( array_slice( $active_plugins, 0, 10 ) as $plugin ) : ?>
                                    <li><code><?php echo esc_html( $plugin['name'] . ' ' . $plugin['version'] ); ?></code></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                        <p><strong><?php esc_html_e( 'Plugin updates available:', 'ffas-seo-auto-ai' ); ?></strong> <?php echo esc_html( count( $plugin_updates ) ); ?></p>
                        <?php if ( ! empty( $plugin_updates ) ) : ?>
                            <ul class="ffasseoautoai-asset-list">
                                <?php foreach ( array_slice( $plugin_updates, 0, 10 ) as $plugin ) : ?>
                                    <li><code><?php echo esc_html( $plugin['name'] . ' ' . $plugin['current'] . ' -> ' . $plugin['new'] ); ?></code></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                        <p><strong><?php esc_html_e( 'MU plugins:', 'ffas-seo-auto-ai' ); ?></strong> <?php echo esc_html( count( $mu_plugins ) ); ?></p>
                        <p><strong><?php esc_html_e( 'Network active plugins:', 'ffas-seo-auto-ai' ); ?></strong> <?php echo esc_html( count( $network_plugins ) ); ?></p>
                    </div>
                </div>

                <h3><?php esc_html_e( 'Crawl summary', 'ffas-seo-auto-ai' ); ?></h3>
                <div class="ffasseoautoai-card">
                    <?php
                    $seed_urls = isset( $crawl['seed_urls'] ) ? $crawl['seed_urls'] : array();
                    $discovered_urls = isset( $crawl['discovered_urls'] ) ? $crawl['discovered_urls'] : array();
                    $crawl_errors = isset( $crawl['errors'] ) ? $crawl['errors'] : array();
                    ?>
                    <ul class="ffasseoautoai-home-metrics">
                        <li><?php esc_html_e( 'Seeds:', 'ffas-seo-auto-ai' ); ?> <strong><?php echo esc_html( count( $seed_urls ) ); ?></strong></li>
                        <li><?php esc_html_e( 'Discovered URLs:', 'ffas-seo-auto-ai' ); ?> <strong><?php echo esc_html( count( $discovered_urls ) ); ?></strong></li>
                        <li><?php esc_html_e( 'Crawl errors:', 'ffas-seo-auto-ai' ); ?> <strong><?php echo esc_html( count( $crawl_errors ) ); ?></strong></li>
                        <li><?php esc_html_e( 'Robots respected:', 'ffas-seo-auto-ai' ); ?> <strong><?php echo ! empty( $crawl['robots_respected'] ) ? esc_html__( 'Yes', 'ffas-seo-auto-ai' ) : esc_html__( 'No', 'ffas-seo-auto-ai' ); ?></strong></li>
                        <li><?php esc_html_e( 'Max URLs:', 'ffas-seo-auto-ai' ); ?> <strong><?php echo isset( $crawl['max_urls'] ) ? intval( $crawl['max_urls'] ) : '-'; ?></strong></li>
                        <li><?php esc_html_e( 'Max depth:', 'ffas-seo-auto-ai' ); ?> <strong><?php echo isset( $crawl['max_depth'] ) ? intval( $crawl['max_depth'] ) : '-'; ?></strong></li>
                    </ul>
                    <?php if ( ! empty( $discovered_urls ) ) : ?>
                        <p><?php esc_html_e( 'Sample URLs:', 'ffas-seo-auto-ai' ); ?></p>
                        <ul class="ffasseoautoai-asset-list">
                            <?php foreach ( array_slice( $discovered_urls, 0, 10 ) as $url ) : ?>
                                <li><code><?php echo esc_html( $url ); ?></code></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <?php if ( ! empty( $crawl_errors ) ) : ?>
                        <p><?php esc_html_e( 'Crawl errors:', 'ffas-seo-auto-ai' ); ?></p>
                        <ul class="ffasseoautoai-asset-list">
                            <?php foreach ( $crawl_errors as $error ) : ?>
                                <li><code><?php echo isset( $error['url'] ) ? esc_html( $error['url'] ) : ''; ?></code> <?php echo isset( $error['message'] ) ? esc_html( $error['message'] ) : ''; ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>

                <h3><?php esc_html_e( 'History & regression', 'ffas-seo-auto-ai' ); ?></h3>
                <div class="ffasseoautoai-card">
                    <?php if ( ! empty( $history['previous'] ) ) : ?>
                        <?php $delta = isset( $history['delta'] ) ? $history['delta'] : array(); ?>
                        <p><?php echo esc_html__( 'Previous scan:', 'ffas-seo-auto-ai' ); ?> <strong><?php echo esc_html( $history['previous']['timestamp'] ); ?></strong></p>
                        <ul class="ffasseoautoai-asset-list">
                            <li><code><?php esc_html_e( 'SEO', 'ffas-seo-auto-ai' ); ?>: <?php echo isset( $delta['seo'] ) ? intval( $delta['seo'] ) : 0; ?></code></li>
                            <li><code><?php esc_html_e( 'Accessibility', 'ffas-seo-auto-ai' ); ?>: <?php echo isset( $delta['accessibility'] ) ? intval( $delta['accessibility'] ) : 0; ?></code></li>
                            <li><code><?php esc_html_e( 'Performance', 'ffas-seo-auto-ai' ); ?>: <?php echo isset( $delta['performance'] ) ? intval( $delta['performance'] ) : 0; ?></code></li>
                            <li><code><?php esc_html_e( 'Best Practices', 'ffas-seo-auto-ai' ); ?>: <?php echo isset( $delta['best_practices'] ) ? intval( $delta['best_practices'] ) : 0; ?></code></li>
                            <li><code><?php esc_html_e( 'Issues', 'ffas-seo-auto-ai' ); ?>: <?php echo isset( $delta['issues'] ) ? intval( $delta['issues'] ) : 0; ?></code></li>
                        </ul>
                    <?php else : ?>
                        <p><?php esc_html_e( 'No previous scans recorded yet.', 'ffas-seo-auto-ai' ); ?></p>
                    <?php endif; ?>
                </div>

                <div class="ffasseoautoai-card ffasseoautoai-home-snapshot">
                    <h3><?php esc_html_e( 'Homepage performance snapshot', 'ffas-seo-auto-ai' ); ?></h3>
                    <p class="description"><?php esc_html_e( 'Only wp-content and third-party assets are listed here.', 'ffas-seo-auto-ai' ); ?></p>
                    <?php
                    $script_urls = isset( $home['script_urls'] ) && is_array( $home['script_urls'] ) ? $home['script_urls'] : array();
                    $style_urls  = isset( $home['style_urls'] ) && is_array( $home['style_urls'] ) ? $home['style_urls'] : array();
                    $image_urls  = isset( $home['image_urls'] ) && is_array( $home['image_urls'] ) ? $home['image_urls'] : array();
                    $asset_errors = isset( $home['asset_errors'] ) && is_array( $home['asset_errors'] ) ? $home['asset_errors'] : array();
                    $asset_insights = isset( $home['asset_insights'] ) && is_array( $home['asset_insights'] ) ? $home['asset_insights'] : array();
                    ?>
                    <ul class="ffasseoautoai-home-metrics">
                        <li><?php esc_html_e( 'Response time (ms):', 'ffas-seo-auto-ai' ); ?> <strong><?php echo isset( $home['response_ms'] ) ? intval( $home['response_ms'] ) : '-'; ?></strong></li>
                        <li><?php esc_html_e( 'Estimated HTML size (bytes):', 'ffas-seo-auto-ai' ); ?> <strong><?php echo isset( $home['response_size'] ) ? intval( $home['response_size'] ) : '-'; ?></strong></li>
                        <li>
                            <?php esc_html_e( 'Script tags:', 'ffas-seo-auto-ai' ); ?> <strong><?php echo isset( $home['script_tags'] ) ? intval( $home['script_tags'] ) : '-'; ?></strong>
                            <?php if ( ! empty( $script_urls ) ) : ?>
                                <ul class="ffasseoautoai-asset-list">
                                    <?php foreach ( $script_urls as $url ) : ?>
                                        <li><code><?php echo esc_html( $url ); ?></code></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </li>
                        <li>
                            <?php esc_html_e( 'Stylesheets:', 'ffas-seo-auto-ai' ); ?> <strong><?php echo isset( $home['style_tags'] ) ? intval( $home['style_tags'] ) : '-'; ?></strong>
                            <?php if ( ! empty( $style_urls ) ) : ?>
                                <ul class="ffasseoautoai-asset-list">
                                    <?php foreach ( $style_urls as $url ) : ?>
                                        <li><code><?php echo esc_html( $url ); ?></code></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </li>
                        <li>
                            <?php esc_html_e( 'Images on homepage:', 'ffas-seo-auto-ai' ); ?> <strong><?php echo isset( $home['image_tags'] ) ? intval( $home['image_tags'] ) : '-'; ?></strong>
                            <?php if ( ! empty( $image_urls ) ) : ?>
                                <ul class="ffasseoautoai-asset-list">
                                    <?php foreach ( $image_urls as $url ) : ?>
                                        <li><code><?php echo esc_html( $url ); ?></code></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </li>
                        <li><?php esc_html_e( 'Estimated total requests:', 'ffas-seo-auto-ai' ); ?> <strong><?php echo isset( $home['total_requests_estimate'] ) ? intval( $home['total_requests_estimate'] ) : '-'; ?></strong></li>
                    </ul>

                    <?php if ( ! empty( $asset_errors ) ) : ?>
                        <h4><?php esc_html_e( 'Asset errors', 'ffas-seo-auto-ai' ); ?></h4>
                        <ul class="ffasseoautoai-asset-list ffasseoautoai-asset-errors">
                            <?php foreach ( $asset_errors as $error ) : ?>
                                <?php
                                $status = isset( $error['status'] ) ? $error['status'] : 'error';
                                $message = isset( $error['message'] ) ? $error['message'] : '';
                                ?>
                                <li>
                                    <code><?php echo isset( $error['url'] ) ? esc_html( $error['url'] ) : ''; ?></code>
                                    <span><?php echo esc_html( is_numeric( $status ) ? 'HTTP ' . $status : $status ); ?></span>
                                    <?php if ( ! empty( $message ) ) : ?>
                                        <span><?php echo esc_html( '(' . $message . ')' ); ?></span>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <?php if ( ! empty( $asset_insights ) ) : ?>
                        <h4><?php esc_html_e( 'Asset size insights', 'ffas-seo-auto-ai' ); ?></h4>
                        <ul class="ffasseoautoai-asset-list">
                            <li><code><?php esc_html_e( 'Checked assets', 'ffas-seo-auto-ai' ); ?>: <?php echo isset( $asset_insights['checked'] ) ? intval( $asset_insights['checked'] ) : 0; ?></code></li>
                            <li><code><?php esc_html_e( 'Total assets', 'ffas-seo-auto-ai' ); ?>: <?php echo isset( $asset_insights['total'] ) ? intval( $asset_insights['total'] ) : 0; ?></code></li>
                            <li><code><?php esc_html_e( 'Total CSS/JS size (KB)', 'ffas-seo-auto-ai' ); ?>: <?php echo isset( $asset_insights['total_bytes'] ) ? intval( round( $asset_insights['total_bytes'] / 1024 ) ) : 0; ?></code></li>
                        </ul>
                        <?php if ( ! empty( $asset_insights['large_assets'] ) ) : ?>
                            <p><?php esc_html_e( 'Large assets:', 'ffas-seo-auto-ai' ); ?></p>
                            <ul class="ffasseoautoai-asset-list">
                                <?php foreach ( array_slice( $asset_insights['large_assets'], 0, 10 ) as $asset ) : ?>
                                    <li><code><?php echo esc_html( $asset['url'] ); ?></code> <?php echo isset( $asset['size'] ) ? esc_html( '(' . round( $asset['size'] / 1024 ) . ' KB)' ) : ''; ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                        <?php if ( ! empty( $asset_insights['unminified_assets'] ) ) : ?>
                            <p><?php esc_html_e( 'Unminified assets:', 'ffas-seo-auto-ai' ); ?></p>
                            <ul class="ffasseoautoai-asset-list">
                                <?php foreach ( array_slice( $asset_insights['unminified_assets'], 0, 10 ) as $url ) : ?>
                                    <li><code><?php echo esc_html( $url ); ?></code></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php if ( isset( $home['assets_checked'], $home['assets_total'] ) && $home['assets_total'] > $home['assets_checked'] ) : ?>
                        <p class="ffasseoautoai-asset-note">
                            <?php
                            printf(
                                /* translators: 1: checked assets, 2: total assets */
                                esc_html__( 'Checked %1$d of %2$d assets for errors.', 'ffas-seo-auto-ai' ),
                                intval( $home['assets_checked'] ),
                                intval( $home['assets_total'] )
                            );
                            ?>
                        </p>
                    <?php endif; ?>
                </div>

            <?php endif; ?>
        </div>
        <?php
    }

}
