<?php
namespace SMO_Social\Core;

if (!defined('ABSPATH') && !defined('SMO_SOCIAL_STANDALONE')) {
    exit;
}

/**
 * Single switch for placeholder/demo numbers.
 *
 * Production default is OFF: dashboards show real data or zeros, never invented figures.
 * Enable for screenshots/QA only, via `define('SMO_SOCIAL_DEMO_DATA', true);` in wp-config.php
 * or the `smo_social_demo_data` filter.
 */
class DemoData {
    public static function enabled() {
        $on = defined('SMO_SOCIAL_DEMO_DATA') && SMO_SOCIAL_DEMO_DATA;
        if (function_exists('apply_filters')) {
            $on = (bool) apply_filters('smo_social_demo_data', $on);
        }
        return $on;
    }

    /**
     * Random int in demo mode, 0 otherwise.
     */
    public static function rand($min, $max) {
        return self::enabled() ? random_int((int) $min, (int) $max) : 0;
    }
}