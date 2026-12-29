<?php
/**
 * SMO Social Uninstall Handler
 *
 * Cleans up plugin scheduled hooks, options, transients, metadata, custom tables,
 * and upload directories when the plugin is uninstalled via WordPress.
 *
 * To preserve data across uninstall/reinstall, set the `smo_social_keep_data_on_uninstall`
 * option to a truthy value before deleting the plugin.
 *
 * @package SMO_Social
 * @license GPL-3.0-or-later
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

require_once __DIR__ . '/includes/Core/QueryStore.php';

/**
 * Clean up SMO Social data for a single site context.
 */
function smosocial_uninstall_single_site() {
    global $wpdb;

    // 1. Always clear scheduled cron hooks even if keep-data is enabled.
    $cron_hooks = array(
        'smo_social_process_queue',
        'smo_process_queue',
        'smo_cleanup_failed_posts',
        'smo_check_post_schedules',
        'smo_auto_publish_cron',
        'smo_cleanup_old_actions',
        'smo_collect_analytics_data',
        'smo_analytics_daily_cron',
        'smo_sync_demographics',
        'smo_collaboration_cleanup',
        'smo_collaboration_activity_cleanup',
        'smo_memory_alert_cleanup',
        'smo_memory_monitoring',
        'smo_pool_cleanup',
        'smo_pool_stats_collection',
        'smo_integrations_cleanup',
        'smo_realtime_cleanup',
        'smo_generate_scheduled_reports',
        'smo_cleanup_security_logs',
        'smo_websocket_process_connections',
        'smo_websocket_cleanup_connections',
        'wp_cleanup_csrf_tokens',
    );

    foreach ($cron_hooks as $hook) {
        wp_clear_scheduled_hook($hook);
    }

    // Honor optional user preference to retain data on uninstall.
    if ((bool) get_option('smo_social_keep_data_on_uninstall', false)) {
        return;
    }

    // 2. Delete plugin options and transients (`smo_social_*` and `smo_*`).
    \SMOSocial\Core\QueryStore::on($wpdb)->executeBound("DELETE FROM {{id}}
         WHERE option_name LIKE 'smo\_social\_%'
            OR option_name LIKE 'smo\_%'
            OR option_name LIKE '\_transient\_smo\_%'
            OR option_name LIKE '\_transient\_timeout\_smo\_%'", [$wpdb->options]);

    // 3. Delete plugin post meta and user meta.
    \SMOSocial\Core\QueryStore::on($wpdb)->executeBound("DELETE FROM {{id}}
         WHERE meta_key LIKE '\_smo\_%'
            OR meta_key LIKE 'smo\_%'", [$wpdb->postmeta]);
    \SMOSocial\Core\QueryStore::on($wpdb)->executeBound("DELETE FROM {{id}}
         WHERE meta_key LIKE 'smo\_%'", [$wpdb->usermeta]);

    // 4. Drop custom plugin tables (`{$wpdb->prefix}smo_*`).
    $like_pattern = $wpdb->esc_like($wpdb->prefix . 'smo_') . '%';
    $smo_tables = \SMOSocial\Core\QueryStore::on($wpdb)->columnBound('SHOW TABLES LIKE %s', [], $like_pattern);
    if (is_array($smo_tables)) {
        foreach ($smo_tables as $table) {
            // Double-check prefix before dropping.
            if (strpos($table, $wpdb->prefix . 'smo_') === 0 && preg_match('/^[A-Za-z0-9_]+$/', $table)) {
                \SMOSocial\Core\QueryStore::on($wpdb)->executeBound("DROP TABLE IF EXISTS {{id}}", [$table]);
            }
        }
    }

    // 5. Remove plugin upload subdirectories (`wp-content/uploads/smo-social/`).
    $upload_dir = wp_upload_dir();
    if (!empty($upload_dir['basedir'])) {
        $smo_dir = trailingslashit($upload_dir['basedir']) . 'smo-social';
        if (is_dir($smo_dir)) {
            smosocial_remove_directory_recursive($smo_dir);
        }
    }

    if (function_exists('wp_cache_flush')) {
        wp_cache_flush();
    }
}

/**
 * Recursively remove a directory inside uploads.
 *
 * @param string $dir Absolute directory path.
 */
function smosocial_remove_directory_recursive($dir) {
    if (!is_dir($dir) || is_link($dir)) {
        return;
    }
    $items = scandir($dir);
    if (!is_array($items)) {
        return;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path) && !is_link($path)) {
            smosocial_remove_directory_recursive($path);
        } elseif (is_file($path) || is_link($path)) {
            @wp_delete_file($path);
        }
    }
    if (!class_exists('WP_Filesystem_Direct')) {
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
    }
    (new WP_Filesystem_Direct(null))->rmdir($dir, false);
}

if (is_multisite()) {
    $smosocial_site_ids = get_sites(array('fields' => 'ids', 'number' => 0));
    foreach ($smosocial_site_ids as $smosocial_site_id) {
        switch_to_blog((int) $smosocial_site_id);
        smosocial_uninstall_single_site();
        restore_current_blog();
    }

    // Clean network-wide site options/transients if data retention wasn't set at network level.
    if (!get_site_option('smo_social_keep_data_on_uninstall', false)) {
        global $wpdb;
        \SMOSocial\Core\QueryStore::on($wpdb)->executeBound("DELETE FROM {{id}}
             WHERE meta_key LIKE 'smo\_social\_%'
                OR meta_key LIKE 'smo\_%'
                OR meta_key LIKE '\_site\_transient\_smo\_%'
                OR meta_key LIKE '\_site\_transient\_timeout\_smo\_%'", [$wpdb->sitemeta]);
    }
} else {
    smosocial_uninstall_single_site();
}
