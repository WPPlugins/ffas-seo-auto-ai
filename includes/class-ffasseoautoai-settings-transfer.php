<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
class FFASSEOAUTOAI_Settings_Transfer { const PLUGIN = 'ffas-seo-auto-ai'; public static function hooks() { add_action( 'admin_post_ffasseoautoai_export_settings', array( __CLASS__, 'export' ) ); add_action( 'admin_post_ffasseoautoai_import_settings', array( __CLASS__, 'import' ) ); } public static function render_page() { if ( ! current_user_can( 'manage_options' ) ) return; ?><div class="wrap"><h1><?php esc_html_e( 'Export / Import Settings', 'ffas-seo-auto-ai' ); ?></h1><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><?php wp_nonce_field( 'ffasseoautoai_export' ); ?><input type="hidden" name="action" value="ffasseoautoai_export_settings"><?php submit_button( __( 'Download settings', 'ffas-seo-auto-ai' ) ); ?></form><hr><form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><?php wp_nonce_field( 'ffasseoautoai_import' ); ?><input type="hidden" name="action" value="ffasseoautoai_import_settings"><input type="file" name="settings_file" accept=".json,application/json" required><?php submit_button( __( 'Import settings', 'ffas-seo-auto-ai' ), 'secondary' ); ?></form></div><?php }
    public static function export() {
        self::auth();
        check_admin_referer( 'ffasseoautoai_export' );
        $audit = (array) get_option( 'ffasseoautoai_audit_settings', array() );
        unset( $audit['psi_api_key'] );
        $ai = FFASSEOAUTOAI_AI_Helper::get_settings();
        $settings = array(
            'ffasseoautoai_audit_settings' => $audit,
            'ffasseoautoai_ai_helper_settings' => array_intersect_key( $ai, array_flip( array( 'tier', 'provider', 'model', 'language' ) ) ),
        );
        nocache_headers();
        header( 'Content-Type: application/json' );
        header( 'Content-Disposition: attachment; filename=ffas-seo-auto-ai-settings.json' );
        echo wp_json_encode( array( 'plugin' => self::PLUGIN, 'settings' => $settings ), JSON_PRETTY_PRINT );
        exit;
    }

    public static function import() {
        self::auth();
        check_admin_referer( 'ffasseoautoai_import' );
        $temporary_file = isset( $_FILES['settings_file']['tmp_name'] ) ? sanitize_text_field( wp_unslash( $_FILES['settings_file']['tmp_name'] ) ) : '';
        if ( ! is_uploaded_file( $temporary_file ) ) {
            wp_die( esc_html__( 'Choose a settings JSON file.', 'ffas-seo-auto-ai' ) );
        }
        $json = file_get_contents( $temporary_file, false, null, 0, 1048577 );
        $data = is_string( $json ) && strlen( $json ) <= 1048576 ? json_decode( $json, true ) : null;
        if ( ! is_array( $data ) || self::PLUGIN !== ( $data['plugin'] ?? '' ) || ! is_array( $data['settings'] ?? null ) ) {
            wp_die( esc_html__( 'Invalid settings file.', 'ffas-seo-auto-ai' ) );
        }
        $settings = $data['settings'];
        $audit = $settings['ffasseoautoai_audit_settings'] ?? null;
        if ( is_array( $audit ) ) {
            $previous = get_option( 'ffasseoautoai_audit_settings', array() );
            unset( $audit['psi_api_key'] );
            if ( isset( $previous['psi_api_key'] ) ) {
                $audit['psi_api_key'] = $previous['psi_api_key'];
            }
            update_option( 'ffasseoautoai_audit_settings', $audit );
        }
        $ai = $settings['ffasseoautoai_ai_helper_settings'] ?? null;
        if ( is_array( $ai ) ) {
            $provider = sanitize_key( $ai['provider'] ?? '' );
            if ( empty( $ai['model'] ) && isset( $ai['models'][ $provider ] ) ) {
                $ai['model'] = $ai['models'][ $provider ];
            }
            $ai = array_filter( array_intersect_key( $ai, array_flip( array( 'provider', 'tier', 'language', 'model' ) ) ), 'is_string' );
            update_option( FFASSEOAUTOAI_AI_Helper::SETTINGS_OPTION, $ai );
        }
        wp_safe_redirect( admin_url( 'admin.php?page=ffasseoautoai-settings-transfer' ) );
        exit;
    }

    private static function auth() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'ffas-seo-auto-ai' ) );
        }
    }
}
