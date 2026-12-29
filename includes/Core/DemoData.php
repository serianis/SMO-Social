<?php
namespace SMO_Social\Core;

if (!defined('ABSPATH')) {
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
        return false;
    }

    /**
     * Always returns 0 in production so no synthetic numbers ever appear.
     */
    public static function rand($min, $max) {
        return 0;
    }
}