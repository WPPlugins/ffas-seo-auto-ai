<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Imports per-content SEO metadata from supported SEO plugins.
 */
class FFASSEOAUTOAI_Meta_Importer {

    const NONCE_ACTION       = 'ffasseoautoai-meta-import';
    const STATE_PREFIX       = 'ffasseoautoai_meta_import_';
    const ROLLBACK_PREFIX    = 'ffasseoautoai_meta_rollback_';
    const LAST_IMPORT_OPTION = 'ffasseoautoai_meta_import_last';
    const BACKUP_META_KEY    = '_ffasseoautoai_meta_import_backup';
    const BATCH_META_KEY     = '_ffasseoautoai_meta_import_batch';
    const BATCH_SIZE         = 100;

    /**
     * Supported source plugins and their identifying files/meta keys.
     *
     * @return array
     */
    public static function get_providers() {
        return array(
            'yoast' => array(
                'label'          => __( 'Yoast SEO', 'ffas-seo-auto-ai' ),
                'plugin_prefixes' => array( 'wordpress-seo/', 'wordpress-seo-premium/' ),
                'meta_keys'       => array(
                    '_yoast_wpseo_metadesc',
                    '_yoast_wpseo_meta-robots-noindex',
                    '_yoast_wpseo_meta-robots-nofollow',
                ),
            ),
            'rank_math' => array(
                'label'          => __( 'Rank Math SEO', 'ffas-seo-auto-ai' ),
                'plugin_prefixes' => array( 'seo-by-rank-math/', 'seo-by-rank-math-pro/' ),
                'meta_keys'       => array( 'rank_math_description', 'rank_math_robots' ),
            ),
            'aioseo' => array(
                'label'          => __( 'All in One SEO (AIOSEO)', 'ffas-seo-auto-ai' ),
                'plugin_prefixes' => array( 'all-in-one-seo-pack/', 'all-in-one-seo-pack-pro/' ),
                'meta_keys'       => array( '_aioseop_description', '_aioseop_noindex', '_aioseop_nofollow' ),
            ),
            'seopress' => array(
                'label'          => __( 'SEOPress', 'ffas-seo-auto-ai' ),
                'plugin_prefixes' => array( 'wp-seopress/', 'wp-seopress-pro/' ),
                'meta_keys'       => array(
                    '_seopress_titles_desc',
                    '_seopress_robots_index',
                    '_seopress_robots_follow',
                ),
            ),
        );
    }

    /**
     * Public content types supported by the importer and page-meta editor.
     *
     * @return array<string,WP_Post_Type>
     */
    public static function get_supported_post_types() {
        $objects = get_post_types(
            array(
                'public'  => true,
                'show_ui' => true,
            ),
            'objects'
        );

        unset( $objects['attachment'] );

        return $objects;
    }

    /**
     * Return supported source SEO plugins that are currently active.
     *
     * @return array Provider labels keyed by provider ID.
     */
    public static function get_active_provider_names() {
        $active = (array) get_option( 'active_plugins', array() );
        if ( is_multisite() ) {
            $network_active = (array) get_site_option( 'active_sitewide_plugins', array() );
            $active         = array_merge( $active, array_keys( $network_active ) );
        }

        $matches = array();
        foreach ( self::get_providers() as $provider_id => $provider ) {
            foreach ( $active as $plugin_file ) {
                foreach ( $provider['plugin_prefixes'] as $prefix ) {
                    if ( 0 === strpos( (string) $plugin_file, $prefix ) ) {
                        $matches[ $provider_id ] = $provider['label'];
                        break 2;
                    }
                }
            }
        }

        return $matches;
    }

    /**
     * Whether FFAS SEO Auto AI should defer metadata output to another active plugin.
     *
     * @return bool
     */
    public static function has_active_source_plugin() {
        return ! empty( self::get_active_provider_names() );
    }

    /**
     * Provider information used by the import screen.
     *
     * @return array
     */
    public static function get_provider_statuses() {
        $active     = self::get_active_provider_names();
        $post_types = array_keys( self::get_supported_post_types() );
        $statuses   = array();

        foreach ( self::get_providers() as $provider_id => $provider ) {
            $statuses[ $provider_id ] = array(
                'label'        => $provider['label'],
                'active'       => isset( $active[ $provider_id ] ),
                'data_detected' => ! empty( $post_types ) && ! empty( self::get_candidate_ids( $provider_id, $post_types, 0, 1 ) ),
            );
        }

        return $statuses;
    }

    /**
     * Render the importer panel on the Open Graph & Meta page.
     *
     * @return void
     */
    public static function render_panel() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $providers   = self::get_provider_statuses();
        $post_types  = self::get_supported_post_types();
        $active      = self::get_active_provider_names();
        $last_import = get_option( self::LAST_IMPORT_OPTION, array() );
        $pending_import = get_transient( self::STATE_PREFIX . get_current_user_id() );
        ?>
        <hr />
        <div id="ffasseoautoai-meta-importer" class="ffasseoautoai-card ffasseoautoai-tools-section">
            <h2><?php esc_html_e( 'Import SEO metadata', 'ffas-seo-auto-ai' ); ?></h2>
            <p><?php esc_html_e( 'Bulk-import per-content meta descriptions, index/noindex settings, and follow/nofollow settings from another SEO plugin.', 'ffas-seo-auto-ai' ); ?></p>

            <div class="notice notice-warning inline ffasseoautoai-import-warning">
                <p><strong><?php esc_html_e( 'Important:', 'ffas-seo-auto-ai' ); ?></strong>
                <?php esc_html_e( 'Previewing is safe, but you must deactivate the source SEO plugin before starting the import. This prevents duplicate meta descriptions, robots directives, and Open Graph tags.', 'ffas-seo-auto-ai' ); ?></p>
            </div>

            <?php if ( ! empty( $active ) ) : ?>
                <div class="notice notice-error inline" id="ffasseoautoai-import-active-warning">
                    <p>
                        <?php
                        printf(
                            /* translators: %s: comma-separated list of active SEO plugins. */
                            esc_html__( 'Import is currently locked because these supported SEO plugins are active: %s. Deactivate them, then reload this page.', 'ffas-seo-auto-ai' ),
                            esc_html( implode( ', ', $active ) )
                        );
                        ?>
                    </p>
                </div>
            <?php endif; ?>

            <?php if ( is_array( $pending_import ) && ! empty( $pending_import['batch_id'] ) ) : ?>
                <div class="notice notice-info inline" id="ffasseoautoai-import-pending">
                    <p>
                        <?php
                        printf(
                            /* translators: 1: processed items, 2: total items. */
                            esc_html__( 'An unfinished metadata import is available (%1$d of %2$d items processed). Resume it before starting another import.', 'ffas-seo-auto-ai' ),
                            absint( $pending_import['processed'] ),
                            absint( $pending_import['total'] )
                        );
                        ?>
                    </p>
                    <button type="button" class="button button-primary" id="ffasseoautoai-import-resume"><?php esc_html_e( 'Resume import', 'ffas-seo-auto-ai' ); ?></button>
                </div>
            <?php endif; ?>

            <fieldset class="ffasseoautoai-import-fieldset">
                <legend><strong><?php esc_html_e( '1. Choose the source plugin', 'ffas-seo-auto-ai' ); ?></strong></legend>
                <div class="ffasseoautoai-import-providers">
                    <?php foreach ( $providers as $provider_id => $provider ) : ?>
                        <label>
                            <input type="radio" name="ffasseoautoai_import_provider" value="<?php echo esc_attr( $provider_id ); ?>" <?php disabled( ! $provider['data_detected'] ); ?> />
                            <strong><?php echo esc_html( $provider['label'] ); ?></strong>
                            <?php if ( $provider['data_detected'] ) : ?>
                                <span class="ffasseoautoai-import-badge is-detected"><?php esc_html_e( 'Data detected', 'ffas-seo-auto-ai' ); ?></span>
                            <?php else : ?>
                                <span class="ffasseoautoai-import-badge"><?php esc_html_e( 'No importable data detected', 'ffas-seo-auto-ai' ); ?></span>
                            <?php endif; ?>
                            <?php if ( $provider['active'] ) : ?>
                                <span class="ffasseoautoai-import-badge is-active"><?php esc_html_e( 'Plugin active', 'ffas-seo-auto-ai' ); ?></span>
                            <?php endif; ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>

            <fieldset class="ffasseoautoai-import-fieldset">
                <legend><strong><?php esc_html_e( '2. Choose content types', 'ffas-seo-auto-ai' ); ?></strong></legend>
                <div class="ffasseoautoai-import-post-types">
                    <?php foreach ( $post_types as $post_type => $object ) : ?>
                        <label>
                            <input type="checkbox" name="ffasseoautoai_import_post_types[]" value="<?php echo esc_attr( $post_type ); ?>" checked />
                            <?php echo esc_html( $object->labels->name ); ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>

            <fieldset class="ffasseoautoai-import-fieldset">
                <legend><strong><?php esc_html_e( '3. Choose how existing FFAS SEO Auto AI values are handled', 'ffas-seo-auto-ai' ); ?></strong></legend>
                <label class="ffasseoautoai-import-mode">
                    <input type="radio" name="ffasseoautoai_import_mode" value="fill_empty" checked />
                    <strong><?php esc_html_e( 'Fill empty fields only (recommended)', 'ffas-seo-auto-ai' ); ?></strong>
                    <span><?php esc_html_e( 'Existing FFAS SEO Auto AI values are preserved.', 'ffas-seo-auto-ai' ); ?></span>
                </label>
                <label class="ffasseoautoai-import-mode">
                    <input type="radio" name="ffasseoautoai_import_mode" value="overwrite" />
                    <strong><?php esc_html_e( 'Overwrite existing values', 'ffas-seo-auto-ai' ); ?></strong>
                    <span><?php esc_html_e( 'Source values replace matching FFAS SEO Auto AI fields.', 'ffas-seo-auto-ai' ); ?></span>
                </label>
            </fieldset>

            <p class="submit">
                <button type="button" class="button button-secondary" id="ffasseoautoai-import-preview"><?php esc_html_e( 'Preview import', 'ffas-seo-auto-ai' ); ?></button>
                <button type="button" class="button button-primary" id="ffasseoautoai-import-start" disabled><?php esc_html_e( 'Start import', 'ffas-seo-auto-ai' ); ?></button>
            </p>

            <div id="ffasseoautoai-import-preview-results" class="ffasseoautoai-import-results" aria-live="polite"></div>
            <div id="ffasseoautoai-import-progress-wrap" class="ffasseoautoai-import-progress-wrap" hidden>
                <label for="ffasseoautoai-import-progress"><strong><?php esc_html_e( 'Import progress', 'ffas-seo-auto-ai' ); ?></strong></label>
                <progress id="ffasseoautoai-import-progress" max="100" value="0">0%</progress>
                <p id="ffasseoautoai-import-progress-text"></p>
            </div>

            <?php if ( ! empty( $last_import['batch_id'] ) ) : ?>
                <div class="ffasseoautoai-import-rollback">
                    <h3><?php esc_html_e( 'Undo last import', 'ffas-seo-auto-ai' ); ?></h3>
                    <p>
                        <?php
                        printf(
                            /* translators: 1: source plugin, 2: number of posts, 3: import date. */
                            esc_html__( 'The last completed import copied metadata from %1$s to %2$d content items on %3$s.', 'ffas-seo-auto-ai' ),
                            esc_html( isset( $last_import['provider_label'] ) ? $last_import['provider_label'] : '' ),
                            absint( isset( $last_import['imported_posts'] ) ? $last_import['imported_posts'] : 0 ),
                            esc_html( isset( $last_import['completed_at'] ) ? $last_import['completed_at'] : '' )
                        );
                        ?>
                    </p>
                    <button type="button" class="button" id="ffasseoautoai-import-rollback"><?php esc_html_e( 'Undo last import', 'ffas-seo-auto-ai' ); ?></button>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * AJAX wrapper for previewing an import.
     *
     * @return void
     */
    public static function ajax_preview() {
        $request = self::sanitize_request();
        $result  = self::preview_import( $request['provider'], $request['post_types'] );
        self::send_result( $result );
    }

    /**
     * AJAX wrapper for starting an import.
     *
     * @return void
     */
    public static function ajax_start() {
        $request = self::sanitize_request();
        $result  = self::start_import( $request['provider'], $request['post_types'], $request['overwrite'], get_current_user_id() );
        self::send_result( $result );
    }

    /**
     * AJAX wrapper for processing an import batch.
     *
     * @return void
     */
    public static function ajax_batch() {
        self::verify_ajax_request();
        self::send_result( self::process_import_batch( get_current_user_id() ) );
    }

    /**
     * AJAX wrapper for starting rollback.
     *
     * @return void
     */
    public static function ajax_rollback_start() {
        self::verify_ajax_request();
        self::send_result( self::start_rollback( get_current_user_id() ) );
    }

    /**
     * AJAX wrapper for processing rollback.
     *
     * @return void
     */
    public static function ajax_rollback_batch() {
        self::verify_ajax_request();
        self::send_result( self::process_rollback_batch( get_current_user_id() ) );
    }

    /**
     * Build an import preview without changing metadata.
     *
     * @param string $provider_id Provider identifier.
     * @param array  $post_types  Post types.
     * @return array|WP_Error
     */
    public static function preview_import( $provider_id, $post_types ) {
        $validated = self::validate_import_request( $provider_id, $post_types );
        if ( is_wp_error( $validated ) ) {
            return $validated;
        }

        $providers = self::get_providers();
        $total     = self::count_candidates( $provider_id, $post_types );
        $sample    = array();
        $sample_ids = self::get_candidate_ids( $provider_id, $post_types, 0, 5 );

        foreach ( $sample_ids as $post_id ) {
            $post = get_post( $post_id );
            if ( ! $post ) {
                continue;
            }
            $source = self::get_source_values( $provider_id, $post );
            $sample[] = array(
                'id'          => (int) $post->ID,
                'title'       => get_the_title( $post ),
                'post_type'   => get_post_type_object( $post->post_type ) ? get_post_type_object( $post->post_type )->labels->singular_name : $post->post_type,
                'description' => ! empty( $source['description'] ) ? wp_html_excerpt( $source['description'], 100, '...' ) : '',
                'index'       => isset( $source['index'] ) ? $source['index'] : __( 'Inherited/default', 'ffas-seo-auto-ai' ),
                'follow'      => isset( $source['follow'] ) ? $source['follow'] : __( 'Inherited/default', 'ffas-seo-auto-ai' ),
                'template_skipped' => ! empty( $source['template_skipped'] ),
            );
        }

        $active = self::get_active_provider_names();

        return array(
            'provider'       => $provider_id,
            'provider_label' => $providers[ $provider_id ]['label'],
            'total'          => $total,
            'sample'         => $sample,
            'blocked'        => ! empty( $active ),
            'active_plugins' => array_values( $active ),
        );
    }

    /**
     * Start a resumable import.
     *
     * @param string $provider_id Provider identifier.
     * @param array  $post_types  Post types.
     * @param bool   $overwrite   Whether existing fields can be overwritten.
     * @param int    $user_id     Administrator user ID.
     * @return array|WP_Error
     */
    public static function start_import( $provider_id, $post_types, $overwrite, $user_id ) {
        $validated = self::validate_import_request( $provider_id, $post_types );
        if ( is_wp_error( $validated ) ) {
            return $validated;
        }

        $active = self::get_active_provider_names();
        if ( ! empty( $active ) ) {
            return new WP_Error(
                'ffasseoautoai_source_plugin_active',
                sprintf(
                    /* translators: %s: comma-separated list of active SEO plugins. */
                    __( 'Deactivate these SEO plugins before importing: %s.', 'ffas-seo-auto-ai' ),
                    implode( ', ', $active )
                )
            );
        }

        $pending = get_transient( self::STATE_PREFIX . absint( $user_id ) );
        if ( is_array( $pending ) && ! empty( $pending['batch_id'] ) ) {
            return new WP_Error( 'ffasseoautoai_import_already_running', __( 'An unfinished metadata import already exists. Resume it before starting another import.', 'ffas-seo-auto-ai' ) );
        }

        $total = self::count_candidates( $provider_id, $post_types );
        if ( $total < 1 ) {
            return new WP_Error( 'ffasseoautoai_no_import_data', __( 'No importable metadata was found for the selected source and content types.', 'ffas-seo-auto-ai' ) );
        }

        $state = array(
            'batch_id'        => wp_generate_uuid4(),
            'provider'        => $provider_id,
            'post_types'      => array_values( $post_types ),
            'overwrite'       => (bool) $overwrite,
            'last_id'         => 0,
            'total'           => $total,
            'processed'       => 0,
            'imported_posts'  => 0,
            'fields_imported' => array(
                'description' => 0,
                'indexing'    => 0,
                'following'   => 0,
            ),
            'skipped_existing'  => 0,
            'skipped_templates' => 0,
            'errors'            => 0,
        );

        set_transient( self::STATE_PREFIX . absint( $user_id ), $state, DAY_IN_SECONDS );

        return self::public_import_state( $state, false );
    }

    /**
     * Process the next import batch.
     *
     * @param int $user_id Administrator user ID.
     * @return array|WP_Error
     */
    public static function process_import_batch( $user_id ) {
        $state = get_transient( self::STATE_PREFIX . absint( $user_id ) );
        if ( ! is_array( $state ) || empty( $state['batch_id'] ) ) {
            return new WP_Error( 'ffasseoautoai_import_state_missing', __( 'The import session expired. Preview the data and start again.', 'ffas-seo-auto-ai' ) );
        }

        $active = self::get_active_provider_names();
        if ( ! empty( $active ) ) {
            return new WP_Error( 'ffasseoautoai_source_plugin_active', __( 'A supported source SEO plugin became active. Deactivate it before continuing.', 'ffas-seo-auto-ai' ) );
        }

        $ids = self::get_candidate_ids( $state['provider'], $state['post_types'], absint( $state['last_id'] ), self::BATCH_SIZE );
        if ( empty( $ids ) ) {
            return self::complete_import( $state, $user_id );
        }

        foreach ( $ids as $post_id ) {
            $post = get_post( $post_id );
            if ( ! $post ) {
                ++$state['errors'];
                continue;
            }

            $source = self::get_source_values( $state['provider'], $post );
            if ( ! empty( $source['template_skipped'] ) ) {
                ++$state['skipped_templates'];
            }
            $result = self::import_post_values( $post, $source, $state );
            if ( $result['post_imported'] ) {
                ++$state['imported_posts'];
            }
            foreach ( $result['fields_imported'] as $field => $count ) {
                $state['fields_imported'][ $field ] += $count;
            }
            $state['skipped_existing'] += $result['skipped_existing'];
            $state['errors']           += $result['errors'];
        }

        $state['last_id']   = max( array_map( 'absint', $ids ) );
        $state['processed'] += count( $ids );
        set_transient( self::STATE_PREFIX . absint( $user_id ), $state, DAY_IN_SECONDS );

        if ( count( $ids ) < self::BATCH_SIZE ) {
            return self::complete_import( $state, $user_id );
        }

        return self::public_import_state( $state, false );
    }

    /**
     * Start rollback for the last completed import.
     *
     * @param int $user_id Administrator user ID.
     * @return array|WP_Error
     */
    public static function start_rollback( $user_id ) {
        $last = get_option( self::LAST_IMPORT_OPTION, array() );
        if ( empty( $last['batch_id'] ) ) {
            return new WP_Error( 'ffasseoautoai_no_import_to_undo', __( 'There is no completed import available to undo.', 'ffas-seo-auto-ai' ) );
        }

        $total = self::count_rollback_posts( $last['batch_id'] );
        if ( $total < 1 ) {
            delete_option( self::LAST_IMPORT_OPTION );
            return new WP_Error( 'ffasseoautoai_no_import_backups', __( 'No rollback records remain for the last import.', 'ffas-seo-auto-ai' ) );
        }

        $state = array(
            'batch_id'        => $last['batch_id'],
            'last_id'         => 0,
            'total'           => $total,
            'processed'       => 0,
            'restored_posts'  => 0,
            'restored_fields' => 0,
            'skipped_modified' => 0,
            'errors'           => 0,
        );
        set_transient( self::ROLLBACK_PREFIX . absint( $user_id ), $state, DAY_IN_SECONDS );

        return self::public_rollback_state( $state, false );
    }

    /**
     * Process the next rollback batch.
     *
     * @param int $user_id Administrator user ID.
     * @return array|WP_Error
     */
    public static function process_rollback_batch( $user_id ) {
        $state = get_transient( self::ROLLBACK_PREFIX . absint( $user_id ) );
        if ( ! is_array( $state ) || empty( $state['batch_id'] ) ) {
            return new WP_Error( 'ffasseoautoai_rollback_state_missing', __( 'The rollback session expired. Start the rollback again.', 'ffas-seo-auto-ai' ) );
        }

        $ids = self::get_rollback_ids( $state['batch_id'], absint( $state['last_id'] ), self::BATCH_SIZE );
        if ( empty( $ids ) ) {
            return self::complete_rollback( $state, $user_id );
        }

        foreach ( $ids as $post_id ) {
            $backup = get_post_meta( $post_id, self::BACKUP_META_KEY, true );
            if ( ! is_array( $backup ) || empty( $backup['fields'] ) || empty( $backup['batch_id'] ) || $backup['batch_id'] !== $state['batch_id'] ) {
                ++$state['errors'];
                delete_post_meta( $post_id, self::BATCH_META_KEY, $state['batch_id'] );
                continue;
            }

            $post_restored = false;
            foreach ( $backup['fields'] as $target_key => $field ) {
                $current_exists = metadata_exists( 'post', $post_id, $target_key );
                $current_value  = $current_exists ? get_post_meta( $post_id, $target_key, true ) : '';
                $matches_import = (bool) $field['imported_exists'] === $current_exists;
                if ( $matches_import && $current_exists ) {
                    $matches_import = (string) $current_value === (string) $field['imported_value'];
                }
                if ( ! $matches_import ) {
                    ++$state['skipped_modified'];
                    continue;
                }

                if ( ! empty( $field['existed'] ) ) {
                    update_post_meta( $post_id, $target_key, $field['old_value'] );
                } else {
                    delete_post_meta( $post_id, $target_key );
                }
                ++$state['restored_fields'];
                $post_restored = true;
            }

            if ( $post_restored ) {
                ++$state['restored_posts'];
            }
            delete_post_meta( $post_id, self::BACKUP_META_KEY );
            delete_post_meta( $post_id, self::BATCH_META_KEY, $state['batch_id'] );
        }

        $state['last_id']   = max( array_map( 'absint', $ids ) );
        $state['processed'] += count( $ids );
        set_transient( self::ROLLBACK_PREFIX . absint( $user_id ), $state, DAY_IN_SECONDS );

        if ( count( $ids ) < self::BATCH_SIZE ) {
            return self::complete_rollback( $state, $user_id );
        }

        return self::public_rollback_state( $state, false );
    }

    /**
     * Validate and normalize AJAX request values.
     *
     * @return array
     */
    private static function sanitize_request() {
        check_ajax_referer( self::NONCE_ACTION, 'nonce' );
        self::require_admin();
        $provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';
        $types    = isset( $_POST['post_types'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['post_types'] ) ) : array();
        $mode     = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'fill_empty';

        return array(
            'provider'   => $provider,
            'post_types' => $types,
            'overwrite'  => 'overwrite' === $mode,
        );
    }

    /**
     * Validate provider and selected post types.
     *
     * @param string $provider_id Provider identifier.
     * @param array  $post_types  Post types.
     * @return true|WP_Error
     */
    private static function validate_import_request( $provider_id, &$post_types ) {
        $providers = self::get_providers();
        if ( ! isset( $providers[ $provider_id ] ) ) {
            return new WP_Error( 'ffasseoautoai_invalid_provider', __( 'Choose a supported source SEO plugin.', 'ffas-seo-auto-ai' ) );
        }

        $allowed    = array_keys( self::get_supported_post_types() );
        $post_types = array_values( array_intersect( array_unique( array_map( 'sanitize_key', (array) $post_types ) ), $allowed ) );
        if ( empty( $post_types ) ) {
            return new WP_Error( 'ffasseoautoai_invalid_post_types', __( 'Choose at least one public content type.', 'ffas-seo-auto-ai' ) );
        }

        return true;
    }

    /**
     * Import normalized source values into one post.
     *
     * @param WP_Post $post   Post object.
     * @param array   $source Source values.
     * @param array   $state  Import state.
     * @return array
     */
    private static function import_post_values( WP_Post $post, $source, $state ) {
        $targets = array(
            'description' => array( 'key' => '_ffasseoautoai_meta_description', 'counter' => 'description' ),
            'index'       => array( 'key' => '_ffasseoautoai_robots_index', 'counter' => 'indexing' ),
            'follow'      => array( 'key' => '_ffasseoautoai_robots_follow', 'counter' => 'following' ),
        );
        $changes = array();
        $result  = array(
            'post_imported'   => false,
            'fields_imported' => array( 'description' => 0, 'indexing' => 0, 'following' => 0 ),
            'skipped_existing' => 0,
            'errors'           => 0,
        );

        foreach ( $targets as $source_key => $target ) {
            if ( ! array_key_exists( $source_key, $source ) || null === $source[ $source_key ] ) {
                continue;
            }

            $target_value = (string) $source[ $source_key ];
            if ( 'index' === $source_key ) {
                if ( ! in_array( $target_value, array( 'index', 'noindex' ), true ) ) {
                    continue;
                }
            } elseif ( 'follow' === $source_key ) {
                if ( ! in_array( $target_value, array( 'follow', 'nofollow' ), true ) ) {
                    continue;
                }
            } else {
                $target_value = sanitize_textarea_field( $target_value );
                if ( '' === $target_value ) {
                    continue;
                }
            }

            $exists   = metadata_exists( 'post', $post->ID, $target['key'] );
            $existing = $exists ? (string) get_post_meta( $post->ID, $target['key'], true ) : '';
            if ( empty( $state['overwrite'] ) && '' !== trim( $existing ) ) {
                ++$result['skipped_existing'];
                continue;
            }
            if ( ( '' === $target_value && ! $exists ) || ( $exists && $existing === $target_value ) ) {
                continue;
            }

            $changes[ $target['key'] ] = array(
                'counter'         => $target['counter'],
                'target_value'    => $target_value,
                'existed'         => $exists,
                'old_value'       => $existing,
                'imported_exists' => '' !== $target_value,
                'imported_value'  => $target_value,
            );
        }

        if ( empty( $changes ) ) {
            return $result;
        }

        $backup_fields = array();
        foreach ( $changes as $target_key => $change ) {
            $backup_fields[ $target_key ] = array(
                'existed'         => $change['existed'],
                'old_value'       => $change['old_value'],
                'imported_exists' => $change['imported_exists'],
                'imported_value'  => $change['imported_value'],
            );
        }
        $backup_payload = array(
            'batch_id' => $state['batch_id'],
            'provider' => $state['provider'],
            'fields'   => $backup_fields,
        );
        $backup_saved = update_post_meta( $post->ID, self::BACKUP_META_KEY, $backup_payload );
        if ( false === $backup_saved && get_post_meta( $post->ID, self::BACKUP_META_KEY, true ) !== $backup_payload ) {
            $result['errors'] += count( $changes );
            return $result;
        }

        $marker_saved = update_post_meta( $post->ID, self::BATCH_META_KEY, $state['batch_id'] );
        if ( false === $marker_saved && get_post_meta( $post->ID, self::BATCH_META_KEY, true ) !== $state['batch_id'] ) {
            delete_post_meta( $post->ID, self::BACKUP_META_KEY );
            $result['errors'] += count( $changes );
            return $result;
        }

        foreach ( $changes as $target_key => $change ) {
            if ( '' === $change['target_value'] ) {
                $updated = delete_post_meta( $post->ID, $target_key );
            } else {
                $updated = update_post_meta( $post->ID, $target_key, $change['target_value'] );
            }
            if ( false === $updated ) {
                ++$result['errors'];
                continue;
            }
            ++$result['fields_imported'][ $change['counter'] ];
            $result['post_imported'] = true;
        }

        if ( ! $result['post_imported'] ) {
            delete_post_meta( $post->ID, self::BACKUP_META_KEY );
            delete_post_meta( $post->ID, self::BATCH_META_KEY, $state['batch_id'] );
        }

        return $result;
    }

    /**
     * Read and normalize source metadata for a post.
     *
     * @param string  $provider_id Provider identifier.
     * @param WP_Post $post        Post object.
     * @return array
     */
    private static function get_source_values( $provider_id, WP_Post $post ) {
        $values = array(
            'description'      => null,
            'index'            => null,
            'follow'           => null,
            'template_skipped' => false,
        );

        if ( 'yoast' === $provider_id ) {
            $values['description'] = get_post_meta( $post->ID, '_yoast_wpseo_metadesc', true );
            $noindex = (string) get_post_meta( $post->ID, '_yoast_wpseo_meta-robots-noindex', true );
            $nofollow = (string) get_post_meta( $post->ID, '_yoast_wpseo_meta-robots-nofollow', true );
            if ( '1' === $noindex ) {
                $values['index'] = 'noindex';
            } elseif ( '2' === $noindex ) {
                $values['index'] = 'index';
            }
            if ( '1' === $nofollow ) {
                $values['follow'] = 'nofollow';
            }
        } elseif ( 'rank_math' === $provider_id ) {
            $values['description'] = get_post_meta( $post->ID, 'rank_math_description', true );
            $robots = (array) get_post_meta( $post->ID, 'rank_math_robots', true );
            if ( in_array( 'noindex', $robots, true ) ) {
                $values['index'] = 'noindex';
            } elseif ( in_array( 'index', $robots, true ) ) {
                $values['index'] = 'index';
            }
            if ( in_array( 'nofollow', $robots, true ) ) {
                $values['follow'] = 'nofollow';
            } elseif ( in_array( 'follow', $robots, true ) ) {
                $values['follow'] = 'follow';
            }
        } elseif ( 'seopress' === $provider_id ) {
            $values['description'] = get_post_meta( $post->ID, '_seopress_titles_desc', true );
            if ( '' !== (string) get_post_meta( $post->ID, '_seopress_robots_index', true ) ) {
                $values['index'] = 'noindex';
            }
            if ( '' !== (string) get_post_meta( $post->ID, '_seopress_robots_follow', true ) ) {
                $values['follow'] = 'nofollow';
            }
        } elseif ( 'aioseo' === $provider_id ) {
            $values = self::get_aioseo_values( $post, $values );
        }

        if ( is_string( $values['description'] ) && '' !== trim( $values['description'] ) ) {
            $resolved = self::resolve_description_templates( $values['description'], $post );
            if ( is_wp_error( $resolved ) ) {
                $values['description']      = null;
                $values['template_skipped'] = true;
            } else {
                $values['description'] = $resolved;
            }
        } else {
            $values['description'] = null;
        }

        return $values;
    }

    /**
     * Read current and legacy AIOSEO values without requiring AIOSEO to be active.
     *
     * @param WP_Post $post   Post object.
     * @param array   $values Default values.
     * @return array
     */
    private static function get_aioseo_values( WP_Post $post, $values ) {
        global $wpdb;

        $table = $wpdb->prefix . 'aioseo_posts';
        if ( self::table_exists( $table ) ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared - table name is the validated WordPress prefix plus a fixed suffix.
            $row = $wpdb->get_row( $wpdb->prepare( "SELECT description, robots_default, robots_noindex, robots_nofollow FROM {$wpdb->prefix}aioseo_posts WHERE post_id = %d ORDER BY id DESC LIMIT 1", $post->ID ), ARRAY_A );
            if ( is_array( $row ) ) {
                if ( ! empty( $row['description'] ) ) {
                    $values['description'] = $row['description'];
                }
                if ( empty( $row['robots_default'] ) ) {
                    $values['index']  = ! empty( $row['robots_noindex'] ) ? 'noindex' : 'index';
                    $values['follow'] = ! empty( $row['robots_nofollow'] ) ? 'nofollow' : 'follow';
                }
            }
        }

        if ( empty( $values['description'] ) ) {
            $values['description'] = get_post_meta( $post->ID, '_aioseop_description', true );
        }
        $legacy_noindex  = (string) get_post_meta( $post->ID, '_aioseop_noindex', true );
        $legacy_nofollow = (string) get_post_meta( $post->ID, '_aioseop_nofollow', true );
        if ( null === $values['index'] && in_array( $legacy_noindex, array( 'on', 'off' ), true ) ) {
            $values['index'] = 'on' === $legacy_noindex ? 'noindex' : 'index';
        }
        if ( null === $values['follow'] && in_array( $legacy_nofollow, array( 'on', 'off' ), true ) ) {
            $values['follow'] = 'on' === $legacy_nofollow ? 'nofollow' : 'follow';
        }

        return $values;
    }

    /**
     * Resolve common dynamic description variables into static per-post values.
     * Unsupported percent-style templates are skipped instead of being printed raw.
     *
     * @param string  $description Source description.
     * @param WP_Post $post        Post object.
     * @return string|WP_Error
     */
    private static function resolve_description_templates( $description, WP_Post $post ) {
        $excerpt = '' !== trim( (string) $post->post_excerpt ) ? $post->post_excerpt : wp_trim_words( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ), 30, '...' );
        $content = wp_trim_words( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ), 30, '...' );
        $author  = get_the_author_meta( 'display_name', $post->post_author );
        $terms   = wp_get_post_terms( $post->ID, 'category', array( 'fields' => 'names' ) );
        $category = is_wp_error( $terms ) || empty( $terms ) ? '' : implode( ', ', $terms );
        $site_name = get_bloginfo( 'name' );

        $replacements = array(
            '%%title%%'          => $post->post_title,
            '%%post_title%%'     => $post->post_title,
            '%title%'            => $post->post_title,
            '%post_title%'       => $post->post_title,
            '#post_title'        => $post->post_title,
            '%%sitename%%'       => $site_name,
            '%%sitetitle%%'      => $site_name,
            '%sitename%'         => $site_name,
            '%site_title%'       => $site_name,
            '#site_title'        => $site_name,
            '%%excerpt%%'        => $excerpt,
            '%%excerpt_only%%'   => $excerpt,
            '%%post_excerpt%%'   => $excerpt,
            '%excerpt%'          => $excerpt,
            '%post_excerpt%'     => $excerpt,
            '#post_excerpt'      => $excerpt,
            '#post_excerpt_only' => $excerpt,
            '%content%'          => $content,
            '#post_content'      => $content,
            '%%name%%'           => $author,
            '%%author%%'         => $author,
            '%name%'             => $author,
            '%author%'           => $author,
            '#author_name'       => $author,
            '%%category%%'       => $category,
            '%%primary_category%%' => $category,
            '%category%'         => $category,
            '%primary_category%' => $category,
            '#categories'        => $category,
            '%%sep%%'            => '-',
            '%sep%'              => '-',
            '#separator_sa'      => '-',
            '%%date%%'           => get_the_date( '', $post ),
            '%date%'             => get_the_date( '', $post ),
            '#post_date'         => get_the_date( '', $post ),
            '%%modified%%'       => get_the_modified_date( '', $post ),
            '%modified%'         => get_the_modified_date( '', $post ),
            '#post_modified_date' => get_the_modified_date( '', $post ),
            '%%page%%'           => '',
            '%%pagenumber%%'     => '',
            '%%pagetotal%%'      => '',
        );

        $description = strtr( html_entity_decode( (string) $description, ENT_QUOTES, get_bloginfo( 'charset' ) ), $replacements );
        if ( preg_match( '/%%[^%]+%%|%[a-z0-9_-]+(?:\([^)]*\))?%/i', $description ) ) {
            return new WP_Error( 'ffasseoautoai_unsupported_description_template', __( 'The description contains unsupported dynamic template variables.', 'ffas-seo-auto-ai' ) );
        }

        return trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $description ) ) );
    }

    /**
     * Count source content records for a provider.
     *
     * @param string $provider_id Provider identifier.
     * @param array  $post_types  Post types.
     * @return int
     */
    private static function count_candidates( $provider_id, $post_types ) {
        global $wpdb;

        $providers = self::get_providers();
        $types_sql = implode( ', ', array_fill( 0, count( $post_types ), '%s' ) );
        $args      = array_values( $post_types );

        if ( 'aioseo' === $provider_id && self::table_exists( $wpdb->prefix . 'aioseo_posts' ) ) {
            $table    = $wpdb->prefix . 'aioseo_posts';
            $keys_sql = implode( ', ', array_fill( 0, count( $providers[ $provider_id ]['meta_keys'] ), '%s' ) );
            $args     = array_merge( $providers[ $provider_id ]['meta_keys'], $args );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared - placeholders are prepared; table names come from WordPress and fixed suffixes.
            $sql = "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p LEFT JOIN {$table} ap ON ap.post_id = p.ID LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key IN ({$keys_sql}) WHERE p.post_type IN ({$types_sql}) AND p.post_status NOT IN ('trash','auto-draft','inherit') AND ((ap.post_id IS NOT NULL AND (COALESCE(ap.description, '') <> '' OR ap.robots_default = 0)) OR (pm.meta_id IS NOT NULL AND pm.meta_value <> ''))";
        } else {
            $keys_sql = implode( ', ', array_fill( 0, count( $providers[ $provider_id ]['meta_keys'] ), '%s' ) );
            $args     = array_merge( $args, $providers[ $provider_id ]['meta_keys'] );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared - placeholders are prepared and table names are WordPress-owned.
            $sql = "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID WHERE p.post_type IN ({$types_sql}) AND p.post_status NOT IN ('trash','auto-draft','inherit') AND pm.meta_key IN ({$keys_sql}) AND pm.meta_value <> ''";
        }

        // phpcs:ignore
        $prepared_sql = $wpdb->prepare( $sql, $args );
        // phpcs:ignore
        return absint( $wpdb->get_var( $prepared_sql ) );
    }

    /**
     * Fetch the next ordered source candidate IDs.
     *
     * @param string $provider_id Provider identifier.
     * @param array  $post_types  Post types.
     * @param int    $after_id    Last processed post ID.
     * @param int    $limit       Maximum records.
     * @return int[]
     */
    private static function get_candidate_ids( $provider_id, $post_types, $after_id, $limit ) {
        global $wpdb;

        $providers = self::get_providers();
        if ( ! isset( $providers[ $provider_id ] ) || empty( $post_types ) ) {
            return array();
        }

        $types_sql = implode( ', ', array_fill( 0, count( $post_types ), '%s' ) );
        $args      = array_merge( array( absint( $after_id ) ), array_values( $post_types ) );

        if ( 'aioseo' === $provider_id && self::table_exists( $wpdb->prefix . 'aioseo_posts' ) ) {
            $table    = $wpdb->prefix . 'aioseo_posts';
            $keys_sql = implode( ', ', array_fill( 0, count( $providers[ $provider_id ]['meta_keys'] ), '%s' ) );
            $args     = array_merge( $providers[ $provider_id ]['meta_keys'], $args, array( absint( $limit ) ) );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared - placeholders are prepared; table names come from WordPress and fixed suffixes.
            $sql = "SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$table} ap ON ap.post_id = p.ID LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key IN ({$keys_sql}) WHERE p.ID > %d AND p.post_type IN ({$types_sql}) AND p.post_status NOT IN ('trash','auto-draft','inherit') AND ((ap.post_id IS NOT NULL AND (COALESCE(ap.description, '') <> '' OR ap.robots_default = 0)) OR (pm.meta_id IS NOT NULL AND pm.meta_value <> '')) GROUP BY p.ID ORDER BY p.ID ASC LIMIT %d";
        } else {
            $keys_sql = implode( ', ', array_fill( 0, count( $providers[ $provider_id ]['meta_keys'] ), '%s' ) );
            $args     = array_merge( $args, $providers[ $provider_id ]['meta_keys'], array( absint( $limit ) ) );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared - placeholders are prepared and table names are WordPress-owned.
            $sql = "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID WHERE p.ID > %d AND p.post_type IN ({$types_sql}) AND p.post_status NOT IN ('trash','auto-draft','inherit') AND pm.meta_key IN ({$keys_sql}) AND pm.meta_value <> '' GROUP BY p.ID ORDER BY p.ID ASC LIMIT %d";
        }

        // phpcs:ignore
        $prepared_sql = $wpdb->prepare( $sql, $args );
        // phpcs:ignore
        return array_map( 'absint', (array) $wpdb->get_col( $prepared_sql ) );
    }

    /**
     * Check a WordPress database table exists.
     *
     * @param string $table Table name.
     * @return bool
     */
    private static function table_exists( $table ) {
        global $wpdb;
        return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
    }

    /**
     * Complete an import and expose rollback information.
     *
     * @param array $state   Import state.
     * @param int   $user_id User ID.
     * @return array
     */
    private static function complete_import( $state, $user_id ) {
        $providers = self::get_providers();
        delete_transient( self::STATE_PREFIX . absint( $user_id ) );
        if ( ! empty( $state['imported_posts'] ) ) {
            update_option(
                self::LAST_IMPORT_OPTION,
                array(
                    'batch_id'       => $state['batch_id'],
                    'provider'       => $state['provider'],
                    'provider_label' => $providers[ $state['provider'] ]['label'],
                    'imported_posts' => $state['imported_posts'],
                    'completed_at'   => current_time( 'mysql' ),
                ),
                false
            );
        }

        return self::public_import_state( $state, true );
    }

    /**
     * Return safe progress data for JavaScript.
     *
     * @param array $state Import state.
     * @param bool  $done  Completion flag.
     * @return array
     */
    private static function public_import_state( $state, $done ) {
        return array(
            'done'              => (bool) $done,
            'total'             => absint( $state['total'] ),
            'processed'         => min( absint( $state['processed'] ), absint( $state['total'] ) ),
            'percent'           => $done ? 100 : ( $state['total'] ? min( 99, round( ( $state['processed'] / $state['total'] ) * 100 ) ) : 0 ),
            'imported_posts'    => absint( $state['imported_posts'] ),
            'fields_imported'   => $state['fields_imported'],
            'skipped_existing'  => absint( $state['skipped_existing'] ),
            'skipped_templates' => absint( $state['skipped_templates'] ),
            'errors'            => absint( $state['errors'] ),
        );
    }

    /**
     * Count rollback marker rows.
     *
     * @param string $batch_id Batch UUID.
     * @return int
     */
    private static function count_rollback_posts( $batch_id ) {
        global $wpdb;
        return absint( $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s", self::BATCH_META_KEY, $batch_id ) ) );
    }

    /**
     * Fetch rollback post IDs.
     *
     * @param string $batch_id Batch UUID.
     * @param int    $after_id Last processed post ID.
     * @param int    $limit    Maximum records.
     * @return int[]
     */
    private static function get_rollback_ids( $batch_id, $after_id, $limit ) {
        global $wpdb;
        return array_map(
            'absint',
            (array) $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s AND post_id > %d ORDER BY post_id ASC LIMIT %d",
                    self::BATCH_META_KEY,
                    $batch_id,
                    absint( $after_id ),
                    absint( $limit )
                )
            )
        );
    }

    /**
     * Complete rollback.
     *
     * @param array $state   Rollback state.
     * @param int   $user_id User ID.
     * @return array
     */
    private static function complete_rollback( $state, $user_id ) {
        delete_transient( self::ROLLBACK_PREFIX . absint( $user_id ) );
        delete_option( self::LAST_IMPORT_OPTION );
        return self::public_rollback_state( $state, true );
    }

    /**
     * Return safe rollback progress data.
     *
     * @param array $state Rollback state.
     * @param bool  $done  Completion flag.
     * @return array
     */
    private static function public_rollback_state( $state, $done ) {
        return array(
            'done'             => (bool) $done,
            'total'            => absint( $state['total'] ),
            'processed'        => min( absint( $state['processed'] ), absint( $state['total'] ) ),
            'percent'          => $done ? 100 : ( $state['total'] ? min( 99, round( ( $state['processed'] / $state['total'] ) * 100 ) ) : 0 ),
            'restored_posts'   => absint( $state['restored_posts'] ),
            'restored_fields'  => absint( $state['restored_fields'] ),
            'skipped_modified' => absint( $state['skipped_modified'] ),
            'errors'           => absint( $state['errors'] ),
        );
    }

    /**
     * Verify AJAX nonce and administrator capability.
     *
     * @return void
     */
    private static function verify_ajax_request() {
        check_ajax_referer( self::NONCE_ACTION, 'nonce' );
        self::require_admin();
    }

    private static function require_admin() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'You do not have permission to import SEO metadata.', 'ffas-seo-auto-ai' ) ), 403 );
        }
    }

    /**
     * Send a service result as a WordPress AJAX response.
     *
     * @param array|WP_Error $result Service result.
     * @return void
     */
    private static function send_result( $result ) {
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
        }
        wp_send_json_success( $result );
    }
}
