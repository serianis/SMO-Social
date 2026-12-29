<?php
namespace SMO_Social\Admin;

defined('ABSPATH') || exit;

final class Importer {
    public static function import($url) {
        global $wpdb;
        $response = wp_safe_remote_get($url, ['timeout' => 10, 'redirection' => 3, 'limit_response_size' => 1048576]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return new \WP_Error('fetch', __('Could not fetch the public URL.', 'smo-social'));
        }
        $items = self::parse(wp_remote_retrieve_body($response), $url);
        if (!$items) {
            return new \WP_Error('parse', __('No usable RSS items or page title found.', 'smo-social'));
        }
        $count = 0;
        $table = $wpdb->prefix . 'smo_scheduled_posts';
        foreach ($items as $link => $title) {
            $key = hash('sha256', $link);
            if (\SMO_Social\Core\QueryStore::on($wpdb)->scalarBound("SELECT id FROM {{id}} WHERE import_hash = %s LIMIT 1", [$table], $key)) {
                continue;
            }
            if (!\SMO_Social\Core\QueryStore::on($wpdb)->insert($table, [
                'import_hash' => $key, 'title' => $title, 'content' => $title . "\n" . $link, 'post_type' => 'link',
                'status' => 'draft', 'platforms' => '', 'created_by' => get_current_user_id(), 'created_at' => current_time('mysql'),
            ])) {
                return new \WP_Error('insert', __('Import stopped. Check the saved drafts.', 'smo-social'));
            }
            ++$count;
        }
        return $count;
    }

    public static function parse($body, $url) {
        if (!class_exists('DOMDocument') || str_contains($body, "\0") || stripos($body, '<!ENTITY') !== false) {
            return [];
        }
        $dom = new \DOMDocument();
        $flags = LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING;
        $items = [];
        if (preg_match('/<(rss|feed|rdf:RDF)\b/i', $body)) {
            if (!$dom->loadXML($body, $flags) || $dom->doctype) {
                return [];
            }
            $xpath = new \DOMXPath($dom);
            foreach ($xpath->query('//*[local-name()="item" or local-name()="entry"]') as $item) {
                $anchor = $item->getElementsByTagName('link')->item(0);
                if (!$anchor) {
                    continue;
                }
                $link = esc_url_raw(trim($anchor->getAttribute('href') ?: $anchor->textContent), ['http','https']);
                $title = sanitize_text_field($item->getElementsByTagName('title')->item(0)->textContent ?? '');
                if ($title !== '' && wp_parse_url($link, PHP_URL_HOST)) {
                    $items[$link] = $title;
                }
                if (count($items) >= 20) {
                    break;
                }
            }
        } elseif ($body !== '' && $dom->loadHTML('<?xml encoding="UTF-8">' . $body, $flags)) {
            $title = sanitize_text_field($dom->getElementsByTagName('title')->item(0)->textContent ?? '');
            if ($title !== '') {
                $items[$url] = $title;
            }
        }
        return $items;
    }
}
