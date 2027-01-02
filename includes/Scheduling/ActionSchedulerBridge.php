<?php
/**
 * Action Scheduler Queue Bridge
 *
 * Ultra-light asynchronous queue bridge that dispatches social publishing & retry jobs
 * through WordPress Action Scheduler (`as_schedule_single_action`, `as_enqueue_async_action`)
 * whenever available, and transparently falls back to `smo_queue` + `wp_schedule_single_event`
 * on standalone WordPress installs without Action Scheduler.
 *
 * @package SMO_Social
 * @subpackage Scheduling
 * @license GPL-3.0-or-later
 */

namespace SMO_Social\Scheduling;

if (!defined('ABSPATH')) {
    exit;
}

class ActionSchedulerBridge {

    const DEFAULT_GROUP = 'smo_social_group';

    /**
     * Register custom WP-Cron intervals required by SMO Social queues (`every_minute`, `every_5_minutes`, `every_15_minutes`).
     */
    public static function init(): void {
        if (function_exists('add_filter')) {
            add_filter('cron_schedules', array(__CLASS__, 'register_cron_schedules'));
        }
    }

    /**
     * Add custom recurrence intervals so `wp_schedule_event(..., 'every_5_minutes', ...)` succeeds cleanly.
     *
     * @param array<string, array<string, mixed>> $schedules Existing WP cron schedules.
     * @return array<string, array<string, mixed>>
     */
    public static function register_cron_schedules(array $schedules): array {
        if (!isset($schedules['every_minute'])) {
            $schedules['every_minute'] = array(
                'interval' => 60,
                'display'  => __('Every Minute (SMO Social)', 'smo-social'),
            );
        }
        if (!isset($schedules['every_5_minutes'])) {
            $schedules['every_5_minutes'] = array(
                'interval' => 300,
                'display'  => __('Every 5 Minutes (SMO Social)', 'smo-social'),
            );
        }
        if (!isset($schedules['every_15_minutes'])) {
            $schedules['every_15_minutes'] = array(
                'interval' => 900,
                'display'  => __('Every 15 Minutes (SMO Social)', 'smo-social'),
            );
        }
        return $schedules;
    }

    /**
     * Whether native Action Scheduler library is loaded in this WordPress environment.
     */
    public static function has_native_action_scheduler(): bool {
        return function_exists('as_schedule_single_action') && function_exists('as_get_scheduled_actions');
    }

    /**
     * Return active queue engine descriptor for diagnostics / UI.
     *
     * @return array{engine: string, label: string, async: bool}
     */
    public static function get_engine_status(): array {
        if (self::has_native_action_scheduler()) {
            return array(
                'engine' => 'action_scheduler',
                'label'  => 'Action Scheduler (Native Async Queue)',
                'async'  => true,
            );
        }
        return array(
            'engine' => 'wp_cron_smo_queue',
            'label'  => 'SMO Queue + WP-Cron Async Fallback',
            'async'  => true,
        );
    }

    /**
     * Enqueue an immediate asynchronous background action without blocking the current HTTP request.
     *
     * @param string $hook  Action hook name.
     * @param array  $args  Arguments passed to hook callbacks.
     * @param string $group Action Scheduler group.
     * @return int|bool Action ID or true on scheduled fallback.
     */
    public static function enqueue_async(string $hook, array $args = array(), string $group = self::DEFAULT_GROUP) {
        if (function_exists('as_enqueue_async_action')) {
            return as_enqueue_async_action($hook, $args, $group);
        }
        return self::schedule_single(time() + 1, $hook, $args, $group);
    }

    /**
     * Schedule a single background action at a specific UNIX timestamp.
     *
     * @param int    $timestamp UNIX timestamp.
     * @param string $hook      Action hook name.
     * @param array  $args      Arguments passed to hook callbacks.
     * @param string $group     Action Scheduler group.
     * @return int|bool Action ID or WP-Cron boolean result.
     */
    public static function schedule_single(int $timestamp, string $hook, array $args = array(), string $group = self::DEFAULT_GROUP) {
        $timestamp = max(time(), $timestamp);

        if (function_exists('as_schedule_single_action')) {
            return as_schedule_single_action($timestamp, $hook, $args, $group);
        }

        if (function_exists('wp_schedule_single_event')) {
            $positional_args = array_values($args);
            if (!wp_next_scheduled($hook, $positional_args)) {
                return wp_schedule_single_event($timestamp, $hook, $positional_args);
            }
            return true;
        }

        return false;
    }

    /**
     * Check whether a pending action with matching hook and args is already scheduled.
     *
     * @param string $hook  Action hook name.
     * @param array  $args  Action arguments.
     * @param string $group Action Scheduler group.
     * @return bool
     */
    public static function has_scheduled(string $hook, array $args = array(), string $group = self::DEFAULT_GROUP): bool {
        if (function_exists('as_has_scheduled_action')) {
            return (bool) as_has_scheduled_action($hook, $args, $group);
        }
        if (function_exists('as_get_scheduled_actions')) {
            $found = as_get_scheduled_actions(array(
                'hook'   => $hook,
                'args'   => $args,
                'status' => 'pending',
                'group'  => $group,
            ));
            return !empty($found);
        }
        if (function_exists('wp_next_scheduled')) {
            return (bool) wp_next_scheduled($hook, array_values($args));
        }
        return false;
    }

    /**
     * Unschedule all pending instances of a hook.
     *
     * @param string $hook  Action hook name.
     * @param array  $args  Optional args filter.
     * @param string $group Action Scheduler group.
     */
    public static function unschedule_all(string $hook, array $args = array(), string $group = self::DEFAULT_GROUP): void {
        if (function_exists('as_unschedule_all_actions')) {
            as_unschedule_all_actions($hook, $args, $group);
        }
        if (function_exists('wp_clear_scheduled_hook')) {
            if (!empty($args)) {
                wp_clear_scheduled_hook($hook, array_values($args));
            } else {
                wp_clear_scheduled_hook($hook);
            }
        }
    }

    /**
     * Enqueue a saved SMO scheduled post (`smo_scheduled_posts.id`) into `smo_queue`
     * and schedule asynchronous background execution via Action Scheduler / WP-Cron.
     *
     * @param int      $scheduled_post_id Row ID in `smo_scheduled_posts`.
     * @param string[] $platforms         Target platform slugs.
     * @param string   $scheduled_mysql   MySQL datetime or empty for immediate async dispatch.
     * @param string   $priority          Queue priority ('low', 'normal', 'high', 'urgent').
     * @return int Number of queued platform jobs.
     */
    public static function enqueue_post_platforms(int $scheduled_post_id, array $platforms, string $scheduled_mysql = '', string $priority = 'normal'): int {
        global $wpdb;
        if (!isset($wpdb) || $scheduled_post_id <= 0 || empty($platforms)) {
            return 0;
        }

        $queue_table = $wpdb->prefix . 'smo_queue';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $queue_table)) !== $queue_table) {
            return 0;
        }

        $valid_priorities = array('low', 'normal', 'high', 'urgent');
        if (!in_array($priority, $valid_priorities, true)) {
            $priority = 'normal';
        }

        $target_ts = time();
        if ($scheduled_mysql !== '' && $scheduled_mysql !== '0000-00-00 00:00:00') {
            $parsed = strtotime($scheduled_mysql);
            if ($parsed !== false && $parsed > $target_ts) {
                $target_ts = $parsed;
            }
        }
        $scheduled_for = gmdate('Y-m-d H:i:s', $target_ts);

        $queued = 0;
        foreach ($platforms as $raw_slug) {
            $slug = sanitize_key((string) $raw_slug);
            if ($slug === '') {
                continue;
            }

            $existing = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM `{$queue_table}` WHERE scheduled_post_id = %d AND platform_slug = %s AND status IN ('pending', 'processing', 'retry')",
                $scheduled_post_id,
                $slug
            ));

            if ($existing) {
                $wpdb->update(
                    $queue_table,
                    array(
                        'priority'      => $priority,
                        'scheduled_for' => $scheduled_for,
                    ),
                    array('id' => (int) $existing),
                    array('%s', '%s'),
                    array('%d')
                );
            } else {
                $wpdb->insert(
                    $queue_table,
                    array(
                        'scheduled_post_id' => $scheduled_post_id,
                        'platform_slug'     => $slug,
                        'priority'          => $priority,
                        'scheduled_for'     => $scheduled_for,
                        'attempts'          => 0,
                        'max_attempts'      => 3,
                        'status'            => 'pending',
                        'created_at'        => current_time('mysql'),
                    ),
                    array('%d', '%s', '%s', '%s', '%d', '%d', '%s', '%s')
                );
            }

            $queued++;
        }

        if ($queued > 0) {
            if ($target_ts <= time() + 5) {
                self::enqueue_async('smo_process_queue', array(), self::DEFAULT_GROUP);
            } else {
                self::schedule_single($target_ts, 'smo_process_queue', array(), self::DEFAULT_GROUP);
            }
        }

        return $queued;
    }
}
