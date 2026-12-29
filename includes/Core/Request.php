<?php
namespace SMOSocial\Core;

defined('ABSPATH') || exit;

final class Request {
    /** Read original HTTP bytes after the caller has verified the action nonce.
     * Decode before HTML sanitization so that JSON escapes and scalar types survive.
     */
    public static function json(string $field): ?array {
        $body = filter_input(INPUT_POST, $field, FILTER_UNSAFE_RAW, FILTER_REQUIRE_SCALAR);
        if (!is_string($body)) {
            return null;
        }
        $data = json_decode($body, true, 64);
        if (!is_array($data)) {
            return null;
        }
        return map_deep($data, static fn($value) => is_string($value) ? wp_kses_post($value) : $value);
    }
}
