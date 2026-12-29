<?php
namespace SMO_Social\Core;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Unified Logger Class
 * 
 * Provides a centralized way to log messages with context and consistent formatting.
 * Only logs when WP_DEBUG is enabled to avoid production clutter.
 * 
 * @package SMO_Social
 * @subpackage Core
 * @since 1.0.0
 */
class Logger {
    public static function debug($message, $context = []) {
        self::emit('debug', $message, $context);
    }

    public static function info($message, $context = []) {
        self::emit('info', $message, $context);
    }

    public static function warning($message, $context = []) {
        self::emit('warning', $message, $context);
    }

    public static function error($message, $context = []) {
        self::emit('error', $message, $context);
    }

    /** Dispatch to the site's logger once per message per request. Never dump credentials. */
    private static function emit($level, $message, $context) {
        static $seen = [];
        if (!function_exists('has_action') || !has_action('smo_social_log')) {
            return;
        }
        if (in_array($level, ['debug', 'info'], true) &&
            (!defined('SMO_SOCIAL_DEBUG') || !SMO_SOCIAL_DEBUG || !defined('WP_DEBUG') || !WP_DEBUG)) {
            return;
        }
        $message = sanitize_text_field((string) $message);
        if (preg_match('/password|secret|authorization|access.token|api.key|nonce|bearer /i', $message)) {
            $message = 'Sensitive diagnostic omitted';
        }
        $key = $level . ':' . $message;
        if (isset($seen[$key]) || count($seen) >= 100) {
            return;
        }
        $seen[$key] = true;
        $safe = array_intersect_key((array) $context, array_flip(['platform','post_id','status','code','count']));
        do_action('smo_social_log', $level, $message, array_filter($safe, 'is_scalar'));
    }
}
