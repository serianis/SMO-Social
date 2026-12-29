<?php
namespace SMOSocial\Admin;

defined('ABSPATH') || exit;

final class AutoShare {
    private const KEY = '_smo_share';
    private const UTM = ['source', 'medium', 'campaign', 'term', 'content'];

    public static function register() {
        add_filter('cron_schedules', static function ($schedules) {
            $schedules['every_5_minutes'] ??= ['interval' => 300, 'display' => __('Every five minutes', 'smo-social')];
            $schedules['every_minute'] ??= ['interval' => 60, 'display' => __('Every minute', 'smo-social')];
            return $schedules;
        });
        add_action('init', static function () {
            foreach (['post', 'page'] as $type) {
                register_post_meta($type, self::KEY, [
                    'type' => 'string', 'single' => true, 'show_in_rest' => ['schema' => ['type' => 'string', 'context' => ['edit']]],
                    'auth_callback' => static function ($allowed, $key, $id) {
                        return current_user_can('manage_options') && current_user_can('edit_post', $id);
                    },
                    'sanitize_callback' => [self::class, 'sanitize'],
                ]);
            }
        });
        add_action('add_meta_boxes', static function ($type) {
            if (in_array($type, ['post', 'page'], true) && current_user_can('manage_options') && !get_current_screen()->is_block_editor()) {
                add_meta_box('smo-share', __('SMO Social Auto-Share', 'smo-social'), [self::class, 'box'], $type, 'side');
            }
        });
        add_action('enqueue_block_editor_assets', static function () {
            if (!current_user_can('manage_options') || !in_array(get_current_screen()->post_type, ['post','page'], true)) {
                return;
            }
            wp_enqueue_script('smo-share', SMO_SOCIAL_PLUGIN_URL . 'assets/js/smo-share.js',
                ['wp-plugins','wp-edit-post','wp-editor','wp-components','wp-element','wp-data'], SMO_SOCIAL_VERSION, true);
            wp_localize_script('smo-share', 'smoShare', [
                'title' => __('SMO Social Auto-Share', 'smo-social'), 'labels' => self::labels(),
                'platforms' => self::available(), 'empty' => __('Connect and enable a platform first.', 'smo-social'),
            ]);
        });
        // REST has persisted the block editor meta by wp_after_insert_post.
        add_action('wp_after_insert_post', [self::class, 'save'], 20, 4);
    }

    public static function platforms($user = null) {
        global $wpdb;
        static $cache = [];
        $owner = $user ?? get_current_user_id();
        $key = $wpdb->prefix . ':' . $owner;
        return $cache[$key] ??= \SMOSocial\Core\QueryStore::on($wpdb)->columnBound(
            "SELECT DISTINCT platform_slug FROM {{id}}
             WHERE status = 'active' AND access_token <> '' AND (user_id = %d OR user_id IS NULL)
             ORDER BY platform_slug", [$wpdb->prefix . 'smo_platform_tokens'], $owner
        );
    }

    private static function available($user = null) {
        return array_values(array_intersect(self::platforms($user), (array) get_option('smo_social_enabled_platforms', [])));
    }

    private static function labels() {
        $labels = [
            'caption' => __('Caption (defaults to title)', 'smo-social'),
            'hashtags' => __('Hashtags', 'smo-social'),
            'when' => __('Share at (site time, blank for publish)', 'smo-social'),
        ];
        foreach (self::UTM as $key) {
            $labels['utm_' . $key] = 'utm_' . $key;
        }
        return $labels;
    }

    public static function sanitize($raw) {
        $data = json_decode((string) $raw, true);
        $clean = ['owner' => get_current_user_id(), 'platforms' => array_values(array_unique(array_filter(array_map('sanitize_key', (array) ($data['platforms'] ?? [])))))];
        foreach (self::labels() as $key => $label) {
            $clean[$key] = sanitize_textarea_field($data[$key] ?? '');
        }
        return wp_json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function box($post) {
        $data = json_decode(get_post_meta($post->ID, self::KEY, true), true);
        wp_nonce_field('smo_share_' . $post->ID, 'smo_share_nonce');
        $platforms = self::available();
        if (!$platforms) {
            esc_html_e('Connect and enable a platform first.', 'smo-social');
        }
        foreach ($platforms as $platform) {
            ?>
            <label><input type="checkbox" name="smo_share[platforms][]" value="<?php echo esc_attr($platform); ?>"
                <?php checked(in_array($platform, $data['platforms'] ?? [], true)); ?>><?php echo esc_html($platform); ?></label>
            <?php
        }
        foreach (self::labels() as $key => $label) {
            ?>
            <p><label><?php echo esc_html($label); ?><input class="widefat" type="<?php echo $key === 'when' ? 'datetime-local' : 'text'; ?>"
                name="smo_share[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($data[$key] ?? ''); ?>"></label></p>
            <?php
        }
    }

    public static function builder() {
        ?>
        <details class="smo-utm"><summary><?php esc_html_e('UTM campaign link builder', 'smo-social'); ?></summary>
            <label><?php esc_html_e('Destination URL', 'smo-social'); ?><input type="url" placeholder="https://example.com" class="widefat"></label>
            <?php foreach (self::UTM as $key) : ?>
                <label>utm_<?php echo esc_html($key); ?><input type="text" data-param="utm_<?php echo esc_attr($key); ?>"></label>
            <?php endforeach; ?>
            <button type="button" class="button"><?php esc_html_e('Insert tracked link', 'smo-social'); ?></button>
            <output aria-live="polite"></output>
        </details>
        <?php
    }

    public static function save($id, $post, $update, $before) {
        global $wpdb;
        if (!in_array($post->post_type, ['post','page'], true) || wp_is_post_autosave($id) || wp_is_post_revision($id)) {
            return;
        }
        if (isset($_POST['smo_share_nonce']) && current_user_can('manage_options') && current_user_can('edit_post', $id)
            && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['smo_share_nonce'])), 'smo_share_' . $id)) {
            update_post_meta($id, self::KEY, wp_slash(wp_json_encode(map_deep(wp_unslash($_POST['smo_share'] ?? []), 'sanitize_textarea_field'))));
        }
        if ($post->post_status !== 'publish' || ($before && $before->post_status === 'publish') || $post->post_password !== '') {
            return;
        }
        $data = json_decode(get_post_meta($id, self::KEY, true), true);
        if (empty($data['platforms']) || get_post_meta($id, '_smo_scheduled_id', true)) {
            return;
        }
        // Scheduled WP publications run without a logged-in user. Only use the
        // account that authorized the share, even when another admin publishes.
        $owner = absint($data['owner'] ?? 0);
        if (!$owner || !user_can($owner, 'manage_options') || !user_can($owner, 'edit_post', $id)) {
            return;
        }
        $platforms = array_intersect($data['platforms'], self::available($owner));
        if (!$platforms) {
            return;
        }
        $time = current_datetime();
        if (!empty($data['when'])) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $data['when'], wp_timezone());
            if (!$date || $date->format('Y-m-d\TH:i') !== $data['when']) {
                return;
            }
            $time = max($date, $time);
        }
        $params = [];
        foreach (self::UTM as $key) {
            $field = 'utm_' . $key;
            if ($data[$field] !== '') {
                $params[$field] = rawurlencode($data[$field]);
            }
        }
        $url = add_query_arg($params, get_permalink($id));
        $caption = $data['caption'] ?: wp_strip_all_tags($post->post_title);
        $body = trim($caption . "\n" . $data['hashtags']) . "\n" . $url;
        if (!add_post_meta($id, '_smo_scheduled_id', 'pending', true)) {
            return;
        }
        $ok = \SMOSocial\Core\QueryStore::on($wpdb)->insert($wpdb->prefix . 'smo_scheduled_posts', [
            'title' => $post->post_title, 'content' => $body, 'platforms' => implode(',', $platforms),
            'created_by' => $owner, 'status' => 'scheduled', 'scheduled_time' => $time->format('Y-m-d H:i:s'),
            'created_at' => current_time('mysql'),
        ]);
        if (!$ok) {
            delete_post_meta($id, '_smo_scheduled_id');
            return;
        }
        $scheduled = $wpdb->insert_id;
        update_post_meta($id, '_smo_scheduled_id', $scheduled);
        foreach ($platforms as $platform) {
            \SMOSocial\Core\QueryStore::on($wpdb)->insert($wpdb->prefix . 'smo_post_platforms', [
                'post_id' => $scheduled, 'platform_slug' => $platform, 'status' => 'pending',
                'created_at' => current_time('mysql'),
            ]);
        }
        if (!wp_next_scheduled('smo_process_queue')) {
            wp_schedule_event(time(), 'every_5_minutes', 'smo_process_queue');
        }
    }
}
