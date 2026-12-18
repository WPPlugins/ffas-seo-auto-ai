<?php
/**
 * Plugin Name: FFAS SEO Auto AI
 * Description: Audit your WordPress site and use AI-assisted proposals to fill SEO gaps.
 * Version: 1.0.1
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author: Fernando Fas
 * Author URI: https://profiles.wordpress.org/fernandofas2909/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ffas-seo-auto-ai
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
define( 'FFASSEOAUTOAI_VERSION', '1.0.1' );
define( 'FFASSEOAUTOAI_PLUGIN_FILE', __FILE__ );
define( 'FFASSEOAUTOAI_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'FFASSEOAUTOAI_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'FFASSEOAUTOAI_IS_LITE', false );
final class FFASSEOAUTOAI_Plugin {
 private static $instance;
 public static function instance() { if ( ! self::$instance ) { self::$instance = new self(); } return self::$instance; }
 private function __construct() {
	require_once FFASSEOAUTOAI_PLUGIN_DIR . 'includes/class-ffasseoautoai-inventory.php';
	require_once FFASSEOAUTOAI_PLUGIN_DIR . 'includes/class-ffasseoautoai-pagespeed.php';
	require_once FFASSEOAUTOAI_PLUGIN_DIR . 'includes/class-ffasseoautoai-crawler.php';
	require_once FFASSEOAUTOAI_PLUGIN_DIR . 'includes/class-ffasseoautoai-rules.php';
	require_once FFASSEOAUTOAI_PLUGIN_DIR . 'includes/class-ffasseoautoai-exporter.php';
	require_once FFASSEOAUTOAI_PLUGIN_DIR . 'includes/class-ffasseoautoai-analyzer.php';
	require_once FFASSEOAUTOAI_PLUGIN_DIR . 'includes/class-ffasseoautoai-ai-providers.php';
	require_once FFASSEOAUTOAI_PLUGIN_DIR . 'includes/class-ffasseoautoai-ai-helper.php';
	require_once FFASSEOAUTOAI_PLUGIN_DIR . 'includes/class-ffasseoautoai-meta-importer.php';
	require_once FFASSEOAUTOAI_PLUGIN_DIR . 'includes/class-ffasseoautoai-editor.php';
	require_once FFASSEOAUTOAI_PLUGIN_DIR . 'includes/class-ffasseoautoai-admin.php';
	require_once FFASSEOAUTOAI_PLUGIN_DIR . 'includes/class-ffasseoautoai-settings-transfer.php';
	add_action( 'admin_init', array( 'FFASSEOAUTOAI_Admin', 'register_settings' ) );
        add_action( 'admin_init', array( 'FFASSEOAUTOAI_AI_Helper', 'register_settings' ) );
        add_action( 'admin_post_ffasseoautoai_run_scan', array( 'FFASSEOAUTOAI_Analyzer', 'handle_manual_scan' ) );
        add_action( 'admin_post_ffasseoautoai_export_csv', array( 'FFASSEOAUTOAI_Exporter', 'handle_csv_export' ) );
        add_action( 'admin_post_ffasseoautoai_export_pdf', array( 'FFASSEOAUTOAI_Exporter', 'handle_pdf_export' ) );
        add_action( 'admin_post_ffasseoautoai_ai_helper_generate', array( 'FFASSEOAUTOAI_AI_Helper', 'handle_generate' ) );
        add_action( 'admin_post_ffasseoautoai_ai_helper_test', array( 'FFASSEOAUTOAI_AI_Helper', 'handle_test_connection' ) );
        add_action( 'admin_post_ffasseoautoai_ai_helper_apply', array( 'FFASSEOAUTOAI_AI_Helper', 'handle_apply' ) );
	add_action( 'admin_post_ffasseoautoai_ai_helper_discard', array( 'FFASSEOAUTOAI_AI_Helper', 'handle_discard' ) );
        add_action( 'admin_post_ffasseoautoai_ai_helper_undo', array( 'FFASSEOAUTOAI_AI_Helper', 'handle_undo' ) );
        add_action( 'wp_ajax_ffasseoautoai_ai_helper_editor_generate', array( 'FFASSEOAUTOAI_AI_Helper', 'ajax_generate_for_editor' ) );
        add_action( 'ffasseoautoai_ai_helper_reaudit', array( 'FFASSEOAUTOAI_AI_Helper', 'handle_scheduled_reaudit' ) );
	add_action( 'admin_menu', array( $this, 'admin_menu' ) );
	add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
	add_action( 'init', array( 'FFASSEOAUTOAI_Editor', 'register_post_meta' ), 99 );
	add_action( 'admin_enqueue_scripts', array( 'FFASSEOAUTOAI_Editor', 'enqueue_editor_assets' ) );
	add_action( 'add_meta_boxes', array( 'FFASSEOAUTOAI_Editor', 'add_classic_meta_box' ) );
	add_action( 'save_post', array( 'FFASSEOAUTOAI_Editor', 'save_classic_meta' ) );
	add_action( 'wp_head', array( 'FFASSEOAUTOAI_Editor', 'render_meta_tags' ), 1 );
	add_filter( 'wp_robots', array( 'FFASSEOAUTOAI_Editor', 'filter_robots' ) );
	        add_action( 'wp_ajax_ffasseoautoai_meta_import_preview', array( 'FFASSEOAUTOAI_Meta_Importer', 'ajax_preview' ) );
        add_action( 'wp_ajax_ffasseoautoai_meta_import_start', array( 'FFASSEOAUTOAI_Meta_Importer', 'ajax_start' ) );
        add_action( 'wp_ajax_ffasseoautoai_meta_import_batch', array( 'FFASSEOAUTOAI_Meta_Importer', 'ajax_batch' ) );
        add_action( 'wp_ajax_ffasseoautoai_meta_import_rollback_start', array( 'FFASSEOAUTOAI_Meta_Importer', 'ajax_rollback_start' ) );
        add_action( 'wp_ajax_ffasseoautoai_meta_import_rollback_batch', array( 'FFASSEOAUTOAI_Meta_Importer', 'ajax_rollback_batch' ) );

	FFASSEOAUTOAI_Settings_Transfer::hooks();
 }
 public function admin_menu() {
        add_menu_page( __( 'FFAS SEO Auto AI', 'ffas-seo-auto-ai' ), __( 'FFAS SEO Auto AI', 'ffas-seo-auto-ai' ), 'manage_options', 'ffas-seo-auto-ai', array( 'FFASSEOAUTOAI_Admin', 'render_dashboard_page' ), 'dashicons-admin-tools', 80 );
        add_submenu_page( 'ffas-seo-auto-ai', __( 'Import metadata', 'ffas-seo-auto-ai' ), __( 'Import metadata', 'ffas-seo-auto-ai' ), 'manage_options', 'ffasseoautoai-import-metadata', array( 'FFASSEOAUTOAI_Meta_Importer', 'render_panel' ) );
        add_submenu_page( 'ffas-seo-auto-ai', __( 'AI Helper', 'ffas-seo-auto-ai' ), __( 'AI Helper', 'ffas-seo-auto-ai' ), 'manage_options', 'ffasseoautoai-ai-helper', array( 'FFASSEOAUTOAI_AI_Helper', 'render_page' ) );
        add_submenu_page( 'ffas-seo-auto-ai', __( 'Export / Import', 'ffas-seo-auto-ai' ), __( 'Export / Import', 'ffas-seo-auto-ai' ), 'manage_options', 'ffasseoautoai-settings-transfer', array( 'FFASSEOAUTOAI_Settings_Transfer', 'render_page' ) ); }
 public function admin_assets( $hook ) {
        if ( false !== strpos( $hook, 'ffasseoautoai-import-metadata' ) ) {
                wp_enqueue_script(
                    'ffasseoautoai-meta-importer',
                    FFASSEOAUTOAI_PLUGIN_URL . 'assets/meta-importer.js',
                    array( 'jquery' ),
                    FFASSEOAUTOAI_VERSION,
                    true
                );
                wp_localize_script(
                    'ffasseoautoai-meta-importer',
                    'FFASSEOAUTOAI_META_IMPORT',
                    array(
                        'ajax_url' => admin_url( 'admin-ajax.php' ),
                        'nonce'    => wp_create_nonce( FFASSEOAUTOAI_Meta_Importer::NONCE_ACTION ),
                        'strings'  => array(
                            'choose_provider' => __( 'Choose a source plugin first.', 'ffas-seo-auto-ai' ),
                            'choose_types'    => __( 'Choose at least one content type.', 'ffas-seo-auto-ai' ),
                            'previewing'      => __( 'Checking source metadata...', 'ffas-seo-auto-ai' ),
                            'starting'        => __( 'Starting import...', 'ffas-seo-auto-ai' ),
                            'confirm_import'  => __( 'Start importing the previewed metadata now?', 'ffas-seo-auto-ai' ),
                            'confirm_rollback' => __( 'Undo the last completed metadata import?', 'ffas-seo-auto-ai' ),
                            'request_failed'  => __( 'The request failed. Please reload this page and try again.', 'ffas-seo-auto-ai' ),
                        ),
                    )
                );
            }

 if ( 'toplevel_page_ffas-seo-auto-ai' === $hook || false !== strpos( (string) $hook, 'ffasseoautoai' ) ) {
        wp_enqueue_style( 'ffasseoautoai-admin', FFASSEOAUTOAI_PLUGIN_URL . 'assets/admin.min.css', array(), FFASSEOAUTOAI_VERSION );
        wp_enqueue_script( 'ffasseoautoai-chart', FFASSEOAUTOAI_PLUGIN_URL . 'assets/chart.min.js', array(), '4.5.1', true );
        wp_enqueue_script( 'ffasseoautoai-admin', FFASSEOAUTOAI_PLUGIN_URL . 'assets/admin.js', array( 'jquery', 'ffasseoautoai-chart' ), FFASSEOAUTOAI_VERSION, true ); $report = get_option( 'ffasseoautoai_last_report', array() );
        wp_localize_script( 'ffasseoautoai-admin', 'FFASSEOAUTOAI_REPORT', array( 'summary' => $report['summary'] ?? array() ) ); } }
}
if ( ! class_exists( 'FFASSEOAUTOAI_Pro' ) ) { class_alias( 'FFASSEOAUTOAI_Plugin', 'FFASSEOAUTOAI_Pro' ); }
function ffasseoautoai_boot() {FFASSEOAUTOAI_Plugin::instance(); }
add_action( 'plugins_loaded', 'ffasseoautoai_boot', 20 );
