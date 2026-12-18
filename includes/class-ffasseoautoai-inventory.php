<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FFASSEOAUTOAI_Inventory {

    public static function collect() {
        global $wpdb;

        $theme = wp_get_theme();
        $theme_parent = $theme->parent();

        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        if ( ! function_exists( 'get_plugin_updates' ) ) {
            require_once ABSPATH . 'wp-admin/includes/update.php';
        }

        $active_plugin_files = (array) get_option( 'active_plugins', array() );
        $active_plugins = self::map_plugins( $active_plugin_files );
        $plugin_updates = self::map_plugin_updates();

        $network_plugins = array();
        if ( is_multisite() && function_exists( 'wp_get_active_network_plugins' ) ) {
            $network_plugins = wp_get_active_network_plugins();
        }

        $mu_plugins = function_exists( 'wp_get_mu_plugins' ) ? wp_get_mu_plugins() : array();

        return array(
            'wordpress_version'   => get_bloginfo( 'version' ),
            'php_version'         => PHP_VERSION,
            'db_version'          => isset( $wpdb ) ? $wpdb->db_version() : '',
            'server_software'      => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '',
            'os'                  => PHP_OS,
            'memory_limit'         => defined( 'WP_MEMORY_LIMIT' ) ? WP_MEMORY_LIMIT : '',
            'php_memory_limit'     => ini_get( 'memory_limit' ),
            'max_execution_time'   => ini_get( 'max_execution_time' ),
            'environment_type'     => function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : '',
            'theme'                => array(
                'name'       => $theme->get( 'Name' ),
                'version'    => $theme->get( 'Version' ),
                'template'   => get_template(),
                'stylesheet' => get_stylesheet(),
                'is_child'   => (bool) $theme_parent,
                'parent'     => $theme_parent ? $theme_parent->get( 'Name' ) : '',
            ),
            'plugins'              => array(
                'active'          => $active_plugins,
                'network_active'  => $network_plugins,
                'must_use'        => $mu_plugins,
                'updates'         => $plugin_updates,
            ),
            'config_flags'         => array(
                'wp_debug'                 => defined( 'WP_DEBUG' ) ? (bool) WP_DEBUG : false,
                'disallow_file_edit'       => defined( 'DISALLOW_FILE_EDIT' ) ? (bool) DISALLOW_FILE_EDIT : false,
                'disallow_file_mods'       => defined( 'DISALLOW_FILE_MODS' ) ? (bool) DISALLOW_FILE_MODS : false,
                'automatic_updater_disabled' => defined( 'AUTOMATIC_UPDATER_DISABLED' ) ? (bool) AUTOMATIC_UPDATER_DISABLED : false,
                'wp_auto_update_core'       => defined( 'WP_AUTO_UPDATE_CORE' ) ? WP_AUTO_UPDATE_CORE : '',
                'disable_wp_cron'           => defined( 'DISABLE_WP_CRON' ) ? (bool) DISABLE_WP_CRON : false,
                'wp_cron_lock_timeout'      => defined( 'WP_CRON_LOCK_TIMEOUT' ) ? WP_CRON_LOCK_TIMEOUT : '',
                'object_cache'              => function_exists( 'wp_using_ext_object_cache' ) ? (bool) wp_using_ext_object_cache() : false,
                'force_ssl_admin'           => defined( 'FORCE_SSL_ADMIN' ) ? (bool) FORCE_SSL_ADMIN : false,
            ),
        );
    }

    private static function map_plugins( $plugin_files ) {
        if ( empty( $plugin_files ) ) {
            return array();
        }

        $plugin_data = get_plugins();
        $mapped = array();

        foreach ( $plugin_files as $plugin_file ) {
            if ( isset( $plugin_data[ $plugin_file ] ) ) {
                $mapped[] = array(
                    'name'    => $plugin_data[ $plugin_file ]['Name'],
                    'version' => $plugin_data[ $plugin_file ]['Version'],
                    'file'    => $plugin_file,
                );
            } else {
                $mapped[] = array(
                    'name'    => $plugin_file,
                    'version' => '',
                    'file'    => $plugin_file,
                );
            }
        }

        return $mapped;
    }

    private static function map_plugin_updates() {
        if ( ! function_exists( 'get_plugin_updates' ) ) {
            return array(
                'count' => 0,
                'items' => array(),
            );
        }

        $updates = get_plugin_updates();
        if ( ! is_array( $updates ) ) {
            $updates = array();
        }

        $items = array();
        foreach ( $updates as $file => $update ) {
            $name = '';
            $current_version = '';
            $new_version = '';

            if ( is_object( $update ) ) {
                $name = isset( $update->Name ) ? $update->Name : '';
                $current_version = isset( $update->Version ) ? $update->Version : '';
                if ( isset( $update->update ) && is_object( $update->update ) ) {
                    $new_version = isset( $update->update->new_version ) ? $update->update->new_version : '';
                }
            } elseif ( is_array( $update ) ) {
                $name = isset( $update['Name'] ) ? $update['Name'] : '';
                $current_version = isset( $update['Version'] ) ? $update['Version'] : '';
                if ( isset( $update['update']['new_version'] ) ) {
                    $new_version = $update['update']['new_version'];
                }
            }

            $items[] = array(
                'name'    => $name !== '' ? $name : $file,
                'current' => $current_version,
                'new'     => $new_version,
                'file'    => $file,
            );
        }

        return array(
            'count' => count( $items ),
            'items' => $items,
        );
    }
}
