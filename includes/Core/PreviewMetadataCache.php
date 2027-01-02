<?php
/**
 * Multi-Tier Caching Layer for Previews & Social Metadata
 *
 * Ultra-light caching layer (in-request static memory -> WordPress Object Cache -> Transients)
 * for URL OpenGraph/Twitter Card metadata and simulated platform previews.
 * Privacy-first: never calls external URLs automatically; only fetches public URLs explicitly
 * requested by an editor, bounded to 64KB via `wp_safe_remote_get`.
 *
 * @package SMO_Social
 * @subpackage Core
 * @license GPL-3.0-or-later
 */

namespace SMO_Social\Core;

if (!defined('ABSPATH')) {
    exit;
}

class PreviewMetadataCache {

    const CACHE_GROUP = 'smo_preview_meta';
    const TRANSIENT_PREFIX = 'smo_prev_meta_';

    /**
     * In-request L1 memory cache.
     *
     * @var array<string, mixed>
     */
    private static array $memory_cache = array();

    /**
     * Configured cache TTL in seconds (60..86400, default 3600).
     */
    public static function get_ttl(): int {
        $ttl = function_exists('get_option') ? (int) get_option('smo_social_cache_ttl', 3600) : 3600;
        return max(60, min(86400, $ttl > 0 ? $ttl : 3600));
    }

    /**
     * Read from L1 memory -> L2 WP Object Cache -> L3 WP Transient.
     *
     * @param string $key Logical cache key.
     * @return mixed|null Cached payload or null on miss.
     */
    public static function get(string $key) {
        $hash = substr(hash('sha256', $key), 0, 20);

        if (array_key_exists($hash, self::$memory_cache)) {
            return self::$memory_cache[$hash];
        }

        if (function_exists('wp_cache_get')) {
            $found = false;
            $cached = wp_cache_get($hash, self::CACHE_GROUP, false, $found);
            if ($found && $cached !== false) {
                self::$memory_cache[$hash] = $cached;
                return $cached;
            }
        }

        if (function_exists('get_transient')) {
            $cached = get_transient(self::TRANSIENT_PREFIX . $hash);
            if ($cached !== false) {
                self::$memory_cache[$hash] = $cached;
                if (function_exists('wp_cache_set')) {
                    wp_cache_set($hash, $cached, self::CACHE_GROUP, self::get_ttl());
                }
                return $cached;
            }
        }

        return null;
    }

    /**
     * Write to L1 memory, L2 WP Object Cache, and L3 WP Transient.
     *
     * @param string   $key     Logical cache key.
     * @param mixed    $payload Value to cache.
     * @param int|null $ttl     Optional custom TTL in seconds.
     */
    public static function set(string $key, $payload, ?int $ttl = null): void {
        $hash = substr(hash('sha256', $key), 0, 20);
        $effective_ttl = $ttl !== null ? max(30, $ttl) : self::get_ttl();

        // Bound L1 memory cache to 128 items
        if (count(self::$memory_cache) >= 128) {
            array_shift(self::$memory_cache);
        }
        self::$memory_cache[$hash] = $payload;

        if (function_exists('wp_cache_set')) {
            wp_cache_set($hash, $payload, self::CACHE_GROUP, $effective_ttl);
        }

        if (function_exists('set_transient')) {
            set_transient(self::TRANSIENT_PREFIX . $hash, $payload, $effective_ttl);
        }
    }

    /**
     * Flush all cached preview & metadata entries.
     */
    public static function flush(): int {
        self::$memory_cache = array();
        $deleted = 0;

        global $wpdb;
        if (isset($wpdb) && is_object($wpdb)) {
            $deleted = (int) $wpdb->query(
                "DELETE FROM {$wpdb->options}
                 WHERE option_name LIKE '\_transient\_smo\_prev\_meta\_%'
                    OR option_name LIKE '\_transient\_timeout\_smo\_prev\_meta\_%'"
            );
        }
        return $deleted;
    }

    /**
     * Fetch and cache OpenGraph / Twitter Card / HTML <head> metadata for a public URL.
     * Short-circuits local WordPress posts via `url_to_postid()` without network I/O.
     *
     * @param string $url           Public HTTP(S) URL.
     * @param bool   $force_refresh Bypass cache if true.
     * @return array<string, mixed>|\WP_Error
     */
    public static function fetch_url_metadata(string $url, bool $force_refresh = false) {
        $url = trim($url);
        if ($url === '' || (function_exists('wp_http_validate_url') && !wp_http_validate_url($url))) {
            if (!filter_var($url, FILTER_VALIDATE_URL)) {
                return new \WP_Error('invalid_url', __('Please enter a valid public HTTP/HTTPS URL.', 'smo-social'));
            }
        }

        $cache_key = 'url_meta:' . $url;
        if (!$force_refresh) {
            $cached = self::get($cache_key);
            if (is_array($cached)) {
                $cached['cached'] = true;
                return $cached;
            }
        }

        // Fast local WordPress post resolution (0 external HTTP requests)
        if (function_exists('url_to_postid') && function_exists('home_url')) {
            $home_host = wp_parse_url(home_url(), PHP_URL_HOST);
            $target_host = wp_parse_url($url, PHP_URL_HOST);
            if ($home_host && $target_host && strcasecmp((string) $home_host, (string) $target_host) === 0) {
                $local_post_id = url_to_postid($url);
                if ($local_post_id > 0) {
                    $meta = self::extract_local_post_metadata($local_post_id, $url);
                    self::set($cache_key, $meta);
                    return $meta;
                }
            }
        }

        $host = (string) (wp_parse_url($url, PHP_URL_HOST) ?: '');
        $meta = array(
            'url'          => $url,
            'domain'       => $host,
            'title'        => $host,
            'description'  => '',
            'image'        => '',
            'image_width'  => 0,
            'image_height' => 0,
            'twitter_card' => 'summary_large_image',
            'og_type'      => 'website',
            'cached'       => false,
            'fetched_at'   => function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s'),
        );

        if (function_exists('wp_safe_remote_get')) {
            $response = wp_safe_remote_get($url, array(
                'timeout'             => 6,
                'redirection'         => 3,
                'limit_response_size' => 65536,
                'user-agent'          => 'SMO-Social-Preview/2.0 (+WordPress)',
            ));

            if (!is_wp_error($response) && (int) wp_remote_retrieve_response_code($response) === 200) {
                $html = substr((string) wp_remote_retrieve_body($response), 0, 65536);
                $parsed = self::parse_html_head_meta($html);
                $meta = array_merge($meta, array_filter($parsed, function ($v) {
                    return $v !== '' && $v !== 0;
                }));
            }
        }

        self::set($cache_key, $meta);
        return $meta;
    }

    /**
     * Parse OpenGraph, Twitter Card, and standard <head> meta tags from an HTML snippet.
     *
     * @param string $html HTML head fragment.
     * @return array<string, mixed>
     */
    public static function parse_html_head_meta(string $html): array {
        $result = array(
            'title'        => '',
            'description'  => '',
            'image'        => '',
            'image_width'  => 0,
            'image_height' => 0,
            'twitter_card' => '',
            'og_type'      => '',
        );

        // Extract all <meta ...> tags cleanly regardless of attribute order (property/name before or after content)
        if (preg_match_all('/<meta\b[^>]*>/i', $html, $meta_tags)) {
            $map = array();
            foreach ($meta_tags[0] as $tag) {
                $key = '';
                $content = '';
                if (preg_match('/\b(?:property|name)\s*=\s*["\']([^"\']+)["\']/i', $tag, $km)) {
                    $key = strtolower(trim($km[1]));
                }
                if (preg_match('/\bcontent\s*=\s*["\']([^"\']*)["\']/i', $tag, $cm)) {
                    $content = html_entity_decode(trim($cm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }
                if ($key !== '' && $content !== '' && !isset($map[$key])) {
                    $map[$key] = $content;
                }
            }

            $result['title']        = $map['og:title'] ?? ($map['twitter:title'] ?? '');
            $result['description']  = $map['og:description'] ?? ($map['twitter:description'] ?? ($map['description'] ?? ''));
            $result['image']        = $map['og:image'] ?? ($map['twitter:image'] ?? '');
            $result['image_width']  = isset($map['og:image:width']) ? absint($map['og:image:width']) : 0;
            $result['image_height'] = isset($map['og:image:height']) ? absint($map['og:image:height']) : 0;
            $result['twitter_card'] = $map['twitter:card'] ?? '';
            $result['og_type']      = $map['og:type'] ?? '';
        }

        if ($result['title'] === '' && preg_match('/<title[^>]*>([^<]+)<\/title>/i', $html, $tm)) {
            $result['title'] = html_entity_decode(trim($tm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        $result['title']       = sanitize_text_field($result['title']);
        $result['description'] = sanitize_text_field($result['description']);
        $result['image']       = $result['image'] !== '' ? esc_url_raw($result['image']) : '';

        return $result;
    }

    /**
     * Extract local WordPress post metadata directly without HTTP calls.
     */
    private static function extract_local_post_metadata(int $post_id, string $url): array {
        $post = get_post($post_id);
        $host = (string) (wp_parse_url($url, PHP_URL_HOST) ?: '');
        $image_url = '';
        $width = 0;
        $height = 0;

        if ($post && function_exists('get_post_thumbnail_id')) {
            $thumb_id = (int) get_post_thumbnail_id($post_id);
            if ($thumb_id > 0 && function_exists('wp_get_attachment_image_src')) {
                $src = wp_get_attachment_image_src($thumb_id, 'full');
                if (is_array($src)) {
                    $image_url = (string) $src[0];
                    $width = (int) $src[1];
                    $height = (int) $src[2];
                }
            }
        }

        $excerpt = '';
        if ($post) {
            $excerpt = $post->post_excerpt !== ''
                ? $post->post_excerpt
                : wp_trim_words(wp_strip_all_tags($post->post_content), 30);
        }

        return array(
            'url'          => $url,
            'domain'       => $host,
            'title'        => $post ? sanitize_text_field($post->post_title) : $host,
            'description'  => sanitize_text_field($excerpt),
            'image'        => $image_url,
            'image_width'  => $width,
            'image_height' => $height,
            'twitter_card' => 'summary_large_image',
            'og_type'      => 'article',
            'cached'       => false,
            'local_post'   => $post_id,
            'fetched_at'   => current_time('mysql'),
        );
    }
}
