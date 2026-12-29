<?php
namespace SMO_Social\Core;

if (!defined('ABSPATH')) {
    exit;
}

class Deactivator {
    /**
     * All cron hooks registered across SMO Social subsystems.
     *
     * @return string[]
     */
    public static function get_cron_hooks() {
        return array(
            'smo_social_process_queue',
            'smo_process_queue',
            'smo_ai_cache_optimization',
            'smo_ai_cache_warming',
            'smo_ai_statistics_collection',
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
    }

    public static function deactivate() {
        if (function_exists('delete_transient')) {
            delete_transient('smo_cron_checked');
        }
        if (function_exists('wp_clear_scheduled_hook')) {
            foreach (self::get_cron_hooks() as $hook) {
                wp_clear_scheduled_hook($hook);
            }
        }

        if (function_exists('flush_rewrite_rules')) {
            flush_rewrite_rules();
        }
    }
}
