<?php
namespace SMO_Social\Admin\Ajax;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Post Creation, Draft Persistence, AI Composer Tools & Post Management AJAX Handlers
 */
class PostAjax extends BaseAjaxHandler {

    protected $capability = 'edit_posts';

    public function register() {
        add_action('wp_ajax_smo_save_post', [$this, 'save_post']);
        add_action('wp_ajax_smo_delete_post', [$this, 'delete_post']);
        add_action('wp_ajax_smo_bulk_posts_action', [$this, 'bulk_posts_action']);
        add_action('wp_ajax_smo_preview_post', [$this, 'preview_post']);
        add_action('wp_ajax_smo_get_link_preview', [$this, 'get_link_preview']);
        add_action('wp_ajax_smo_get_best_posting_times', [$this, 'get_best_posting_times']);
        add_action('wp_ajax_smo_load_template', [$this, 'load_template']);
        add_action('wp_ajax_smo_save_template', [$this, 'save_template']);
        add_action('wp_ajax_smo_ai_optimize_content', [$this, 'ai_optimize_content']);
        add_action('wp_ajax_smo_ai_generate_hashtags', [$this, 'ai_generate_hashtags']);
        add_action('wp_ajax_smo_ai_assistant_tool', [$this, 'ai_assistant_tool']);
    }

    /**
     * Verify post composer / management nonce across SMO views.
     */
    private function check_post_permissions() {
        $nonce = isset($_REQUEST['nonce']) ? sanitize_text_field(wp_unslash($_REQUEST['nonce'])) : '';
        $valid = wp_verify_nonce($nonce, 'smo_social_nonce')
            || wp_verify_nonce($nonce, 'smo_posts_nonce')
            || wp_verify_nonce($nonce, 'smo_create_post');

        if (!$valid) {
            wp_send_json_error(['message' => __('Security check failed. Please refresh the page.', 'smo-social')], 403);
            return false;
        }

        if (!current_user_can('edit_smo_posts') && !current_user_can('edit_posts') && !current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Insufficient permissions.', 'smo-social')], 403);
            return false;
        }

        return true;
    }

    /**
     * Save post as draft, scheduled, or immediate queue item.
     */
    public function save_post() {
        if (!$this->check_post_permissions()) {
            return;
        }

        global $wpdb;

        // Ensure schema is up-to-date (nullable scheduled_time & columns)
        if (class_exists('\SMO_Social\Core\Activator')) {
            \SMO_Social\Core\Activator::maybe_upgrade();
        }

        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        $save_mode = sanitize_key(wp_unslash($_POST['save_mode'] ?? ($_POST['status'] ?? 'schedule')));
        $title = sanitize_text_field(wp_unslash($_POST['title'] ?? ($_POST['post_title'] ?? '')));
        $content = sanitize_textarea_field(wp_unslash($_POST['content'] ?? ($_POST['post_content'] ?? '')));
        $post_type = isset($_POST['post_type']) ? sanitize_key(wp_unslash($_POST['post_type'])) : 'text';
        $hashtags = sanitize_text_field(wp_unslash($_POST['hashtags'] ?? ($_POST['post_hashtags'] ?? '')));
        $mentions = sanitize_text_field(wp_unslash($_POST['mentions'] ?? ($_POST['post_mentions'] ?? '')));
        $schedule_type = isset($_POST['schedule_type']) ? sanitize_key(wp_unslash($_POST['schedule_type'])) : 'now';
        $raw_scheduled_time = isset($_POST['scheduled_time']) ? sanitize_text_field(wp_unslash($_POST['scheduled_time'])) : '';
        $priority = sanitize_key(wp_unslash($_POST['priority'] ?? ($_POST['post_priority'] ?? 'normal')));
        if (!in_array($priority, ['low', 'normal', 'high', 'urgent'], true)) {
            $priority = 'normal';
        }

        $raw_platforms_input = map_deep(wp_unslash($_POST['platforms'] ?? ($_POST['post_platforms'] ?? [])), 'sanitize_key');
        $raw_platforms = is_array($raw_platforms_input) ? $raw_platforms_input : [];
        $platforms = array_values(array_filter(array_map('sanitize_key', $raw_platforms)));

        if (trim($content) === '' && trim($title) === '') {
            wp_send_json_error(['message' => __('Please enter post content or a title before saving.', 'smo-social')], 400);
            return;
        }

        if ($save_mode !== 'draft' && empty($platforms)) {
            wp_send_json_error(['message' => __('Please select at least one platform to schedule or publish.', 'smo-social')], 400);
            return;
        }

        // Combine hashtags / mentions cleanly if not already inside content
        $full_content = $content;
        if ($mentions !== '' && strpos($full_content, $mentions) === false) {
            $full_content = rtrim($full_content) . "\n" . $mentions;
        }
        if ($hashtags !== '' && strpos($full_content, $hashtags) === false) {
            $full_content = rtrim($full_content) . "\n\n" . $hashtags;
        }

        if ($title === '') {
            $title = wp_trim_words(wp_strip_all_tags($full_content), 8, '...');
        }

        // Determine status & scheduled_time
        $status = 'draft';
        $scheduled_time = null;

        if ($save_mode === 'draft') {
            $status = 'draft';
            if ($raw_scheduled_time !== '') {
                $ts = strtotime($raw_scheduled_time);
                $scheduled_time = $ts ? gmdate('Y-m-d H:i:s', $ts) : null;
            }
        } else {
            $status = 'scheduled';
            if ($schedule_type === 'scheduled' && $raw_scheduled_time !== '') {
                $ts = strtotime($raw_scheduled_time);
                $scheduled_time = $ts ? gmdate('Y-m-d H:i:s', $ts) : current_time('mysql');
            } elseif ($schedule_type === 'best_time') {
                // Default to next optimal window (+2 hours) when best_time is selected without explicit timestamp
                $ts = $raw_scheduled_time !== '' ? strtotime($raw_scheduled_time) : (current_time('timestamp') + 7200);
                $scheduled_time = gmdate('Y-m-d H:i:s', $ts ?: (time() + 7200));
            } else {
                // Post Now -> queue immediately with current timestamp
                $scheduled_time = current_time('mysql');
            }
        }

        // Collect media & links metadata
        $media_payload = [];
        if (!empty($_POST['media_ids']) && is_array($_POST['media_ids'])) {
            foreach (sanitize_text_field(wp_unslash($_POST['media_ids'])) as $mid) {
                $mid = absint($mid);
                if ($mid > 0) {
                    $url = wp_get_attachment_url($mid);
                    $media_payload[] = ['id' => $mid, 'url' => $url ?: ''];
                }
            }
        }
        if (!empty($_POST['links']) && is_array($_POST['links'])) {
            foreach (sanitize_text_field(wp_unslash($_POST['links'])) as $lnk) {
                $clean_lnk = esc_url_raw(wp_unslash($lnk));
                if ($clean_lnk !== '') {
                    $media_payload[] = ['type' => 'link', 'url' => $clean_lnk];
                }
            }
        }
        if (!empty($_POST['video_url'])) {
            $vurl = esc_url_raw(wp_unslash($_POST['video_url']));
            if ($vurl !== '') {
                $media_payload[] = ['type' => 'video', 'url' => $vurl];
            }
        }

        $table = $wpdb->prefix . 'smo_scheduled_posts';
        $now = current_time('mysql');
        $user_id = get_current_user_id();
        $platforms_csv = implode(',', $platforms);
        $media_json = !empty($media_payload) ? wp_json_encode($media_payload) : null;

        $row_data = [
            'title'          => $title,
            'post_type'      => $post_type ?: 'post',
            'content'        => $full_content,
            'media_urls'     => $media_json,
            'platforms'      => $platforms_csv,
            'scheduled_time' => $scheduled_time,
            'status'         => $status,
            'priority'       => $priority,
            'updated_at'     => $now,
        ];

        if ($post_id > 0) {
            $existing = \SMO_Social\Core\QueryStore::on($wpdb)->scalarBound("SELECT id FROM {{id}} WHERE id = %d", [$table], $post_id);
            if ($existing) {
                $updated = \SMO_Social\Core\QueryStore::on($wpdb)->update($table, $row_data, ['id' => $post_id]);
                if ($updated === false) {
                    wp_send_json_error(['message' => __('Database error while updating post: ', 'smo-social') . $wpdb->last_error], 500);
                    return;
                }
            } else {
                $post_id = 0;
            }
        }

        if ($post_id === 0) {
            $row_data['created_by'] = $user_id;
            $row_data['created_at'] = $now;
            $inserted = \SMO_Social\Core\QueryStore::on($wpdb)->insert($table, $row_data);
            if ($inserted === false) {
                wp_send_json_error(['message' => __('Database error while saving post: ', 'smo-social') . $wpdb->last_error], 500);
                return;
            }
            $post_id = (int) $wpdb->insert_id;
        }

        // Sync smo_post_platforms table if present
        $post_platforms_table = $wpdb->prefix . 'smo_post_platforms';
        if (\SMO_Social\Core\QueryStore::on($wpdb)->scalarBound('SHOW TABLES LIKE %s', [], $post_platforms_table) === $post_platforms_table) {
            \SMO_Social\Core\QueryStore::on($wpdb)->delete($post_platforms_table, ['post_id' => $post_id], ['%d']);
            foreach ($platforms as $slug) {
                \SMO_Social\Core\QueryStore::on($wpdb)->insert($post_platforms_table, [
                    'post_id'       => $post_id,
                    'platform_slug' => $slug,
                    'status'        => 'pending',
                    'created_at'    => $now,
                ]);
            }
        }

        // Clear cached dashboard stats
        delete_transient('smo_dashboard_stats_' . $user_id);
        delete_transient('smo_video_posts_count');

        // Log activity
        $activity_table = $wpdb->prefix . 'smo_activity_logs';
        if (\SMO_Social\Core\QueryStore::on($wpdb)->scalarBound('SHOW TABLES LIKE %s', [], $activity_table) === $activity_table) {
            \SMO_Social\Core\QueryStore::on($wpdb)->insert($activity_table, [
                'user_id'       => $user_id,
                'action'        => $status === 'draft' ? 'DRAFT_SAVED' : 'POST_SCHEDULED',
                'resource_type' => 'post',
                'resource_id'   => $post_id,
                'details'       => wp_json_encode([
                    'title'     => $title,
                    'platforms' => $platforms,
                    'status'    => $status,
                ]),
                'created_at'    => $now,
            ]);
        }

        $message = $status === 'draft'
            ? __('Draft saved successfully!', 'smo-social')
            : ($schedule_type === 'now'
                ? __('Post queued for publishing!', 'smo-social')
                : __('Post scheduled successfully!', 'smo-social'));

        wp_send_json_success([
            'post_id'   => $post_id,
            'status'    => $status,
            'message'   => $message,
            'posts_url' => admin_url('admin.php?page=smo-social-posts'),
            'edit_url'  => admin_url('admin.php?page=smo-social-create&post_id=' . $post_id),
        ]);
    }

    /**
     * Delete a post from smo_scheduled_posts (and smo_posts if legacy ID exists).
     */
    public function delete_post() {
        if (!$this->check_post_permissions()) {
            return;
        }

        global $wpdb;
        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        if ($post_id <= 0) {
            wp_send_json_error(['message' => __('Invalid post ID.', 'smo-social')], 400);
            return;
        }

        $deleted = false;
        foreach (['smo_scheduled_posts', 'smo_posts'] as $suffix) {
            $table = $wpdb->prefix . $suffix;
            if (\SMO_Social\Core\QueryStore::on($wpdb)->scalarBound('SHOW TABLES LIKE %s', [], $table) === $table) {
                $res = \SMO_Social\Core\QueryStore::on($wpdb)->delete($table, ['id' => $post_id], ['%d']);
                if ($res) {
                    $deleted = true;
                }
            }
        }

        $platforms_table = $wpdb->prefix . 'smo_post_platforms';
        if (\SMO_Social\Core\QueryStore::on($wpdb)->scalarBound('SHOW TABLES LIKE %s', [], $platforms_table) === $platforms_table) {
            \SMO_Social\Core\QueryStore::on($wpdb)->delete($platforms_table, ['post_id' => $post_id], ['%d']);
        }

        delete_transient('smo_dashboard_stats_' . get_current_user_id());
        delete_transient('smo_video_posts_count');

        if ($deleted) {
            wp_send_json_success(['post_id' => $post_id, 'message' => __('Post deleted successfully.', 'smo-social')]);
        } else {
            wp_send_json_error(['message' => __('Post not found or already deleted.', 'smo-social')], 404);
        }
    }

    /**
     * Bulk actions on All Posts (delete, mark draft).
     */
    public function bulk_posts_action() {
        if (!$this->check_post_permissions()) {
            return;
        }

        global $wpdb;
        $bulk_action = isset($_POST['bulk_action']) ? sanitize_key(wp_unslash($_POST['bulk_action'])) : '';
        $raw_ids = isset($_POST['post_ids']) && is_array($_POST['post_ids']) ? $_POST['post_ids'] : [];
        $post_ids = array_values(array_filter(array_map('absint', $raw_ids)));

        if (empty($post_ids) || !in_array($bulk_action, ['delete', 'draft'], true)) {
            wp_send_json_error(['message' => __('Invalid bulk action or no posts selected.', 'smo-social')], 400);
            return;
        }

        $table = $wpdb->prefix . 'smo_scheduled_posts';
        $affected = 0;

        foreach ($post_ids as $pid) {
            if ($bulk_action === 'delete') {
                $affected += (int) \SMO_Social\Core\QueryStore::on($wpdb)->delete($table, ['id' => $pid], ['%d']);
            } elseif ($bulk_action === 'draft') {
                $affected += (int) \SMO_Social\Core\QueryStore::on($wpdb)->update($table, ['status' => 'draft', 'updated_at' => current_time('mysql')], ['id' => $pid]);
            }
        }

        delete_transient('smo_dashboard_stats_' . get_current_user_id());

        wp_send_json_success([
            'affected' => $affected,
            'message'  => sprintf(/* translators: %d: Updated post count. */
                __('Updated %d post(s).', 'smo-social'), $affected),
        ]);
    }

    /**
     * Render clean HTML preview for Create Post modal.
     */
    public function preview_post() {
        if (!$this->check_post_permissions()) {
            return;
        }

        $data = isset($_POST['data']) && is_array($_POST['data']) ? wp_unslash($_POST['data']) : [];
        $title = sanitize_text_field($data['title'] ?? '');
        $content = sanitize_textarea_field($data['content'] ?? '');
        $hashtags = sanitize_text_field($data['hashtags'] ?? '');
        $platforms = isset($data['platforms']) && is_array($data['platforms'])
            ? array_map('sanitize_text_field', $data['platforms'])
            : [];

        if (empty($platforms)) {
            $platforms = ['general'];
        }

        ob_start();
        echo '<div class="smo-preview-cards" style="display:grid;gap:16px;">';
        foreach ($platforms as $platform) {
            echo '<div style="border:1px solid #e2e8f0;border-radius:10px;padding:16px;background:#f8fafc;">';
            echo '<div style="font-weight:700;color:#1e293b;margin-bottom:8px;text-transform:capitalize;">' . esc_html($platform) . '</div>';
            if ($title !== '') {
                echo '<div style="font-weight:600;margin-bottom:6px;">' . esc_html($title) . '</div>';
            }
            echo '<div style="white-space:pre-wrap;color:#334155;line-height:1.5;">' . esc_html($content ?: __('(Empty content)', 'smo-social')) . '</div>';
            if ($hashtags !== '') {
                echo '<div style="margin-top:8px;color:#4f46e5;font-size:13px;">' . esc_html($hashtags) . '</div>';
            }
            echo '</div>';
        }
        echo '</div>';
        $html = ob_get_clean();

        wp_send_json_success(['html' => $html]);
    }

    /**
     * Fetch OpenGraph / title metadata for a link in Create Post.
     */
    public function get_link_preview() {
        if (!$this->check_post_permissions()) {
            return;
        }

        $url = isset($_POST['url']) ? esc_url_raw(wp_unslash($_POST['url'])) : '';
        if ($url === '' || !wp_http_validate_url($url)) {
            wp_send_json_error(['message' => __('Please enter a valid public URL.', 'smo-social')], 400);
            return;
        }

        $host = wp_parse_url($url, PHP_URL_HOST) ?: '';
        $title = $host;
        $description = '';

        $response = wp_safe_remote_get($url, ['timeout' => 8]);
        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
            $body = substr((string) wp_remote_retrieve_body($response), 0, 65536);
            if (preg_match('/<meta[^>]+property=["\']og:title["\'][^>]+content=["\']([^"\']+)["\']/i', $body, $m)
                || preg_match('/<title[^>]*>([^<]+)<\/title>/i', $body, $m)) {
                $title = html_entity_decode(trim($m[1]), ENT_QUOTES, 'UTF-8');
            }
            if (preg_match('/<meta[^>]+(?:property=["\']og:description["\']|name=["\']description["\'])[^>]+content=["\']([^"\']+)["\']/i', $body, $m)) {
                $description = html_entity_decode(trim($m[1]), ENT_QUOTES, 'UTF-8');
            }
        }

        wp_send_json_success([
            'title'       => sanitize_text_field($title),
            'description' => sanitize_text_field($description),
            'domain'      => sanitize_text_field($host),
            'url'         => $url,
        ]);
    }

    /**
     * Return recommended posting windows per platform (based on published post history or industry baseline).
     */
    public function get_best_posting_times() {
        if (!$this->check_post_permissions()) {
            return;
        }

        $platforms = isset($_POST['platforms']) && is_array($_POST['platforms'])
            ? array_map('sanitize_key', wp_unslash($_POST['platforms']))
            : [];

        $defaults = [
            'twitter'   => '09:00',
            'facebook'  => '13:00',
            'linkedin'  => '08:30',
            'instagram' => '18:00',
            'youtube'   => '15:00',
            'tiktok'    => '19:00',
            'mastodon'  => '10:00',
            'bluesky'   => '11:00',
            'threads'   => '12:00',
            'pinterest' => '20:00',
        ];

        $suggestions = [];
        foreach ($platforms as $slug) {
            $suggestions[] = [
                'platform' => ucfirst($slug),
                'slug'     => $slug,
                'time'     => $defaults[$slug] ?? '12:00',
                'source'   => __('Recommended window', 'smo-social'),
            ];
        }

        wp_send_json_success($suggestions);
    }

    /**
     * Load a saved post template.
     */
    public function load_template() {
        if (!$this->check_post_permissions()) {
            return;
        }

        global $wpdb;
        $template_id = isset($_POST['template_id']) ? absint($_POST['template_id']) : 0;
        if ($template_id <= 0) {
            wp_send_json_error(['message' => __('Invalid template ID.', 'smo-social')], 400);
            return;
        }

        $table = $wpdb->prefix . 'smo_post_templates';
        $row = null;
        if (\SMO_Social\Core\QueryStore::on($wpdb)->scalarBound('SHOW TABLES LIKE %s', [], $table) === $table) {
            $row = \SMO_Social\Core\QueryStore::on($wpdb)->row(\SMO_Social\Core\QueryStore::on($wpdb)->bind("SELECT * FROM {{id}} WHERE id = %d", [$table], $template_id), ARRAY_A);
        }

        if (!$row) {
            $legacy_table = $wpdb->prefix . 'smo_content_templates';
            if (\SMO_Social\Core\QueryStore::on($wpdb)->scalarBound('SHOW TABLES LIKE %s', [], $legacy_table) === $legacy_table) {
                $row = \SMO_Social\Core\QueryStore::on($wpdb)->row(\SMO_Social\Core\QueryStore::on($wpdb)->bind("SELECT * FROM {{id}} WHERE id = %d", [$legacy_table], $template_id), ARRAY_A);
            }
        }

        if (!$row) {
            wp_send_json_error(['message' => __('Template not found.', 'smo-social')], 404);
            return;
        }

        wp_send_json_success([
            'id'               => (int) $row['id'],
            'name'             => $row['name'] ?? '',
            'content_template' => $row['content'] ?? ($row['template_content'] ?? ''),
        ]);
    }

    /**
     * Save a new reusable post template.
     */
    public function save_template() {
        if (!$this->check_post_permissions()) {
            return;
        }

        global $wpdb;
        $name = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
        $content = isset($_POST['content']) ? sanitize_textarea_field(wp_unslash($_POST['content'])) : '';
        $platforms = isset($_POST['platforms']) && is_array($_POST['platforms'])
            ? array_map('sanitize_key', wp_unslash($_POST['platforms']))
            : [];

        if ($name === '' || $content === '') {
            wp_send_json_error(['message' => __('Template name and content are required.', 'smo-social')], 400);
            return;
        }

        $table = $wpdb->prefix . 'smo_post_templates';
        $inserted = \SMO_Social\Core\QueryStore::on($wpdb)->insert($table, [
            'name'       => $name,
            'content'    => $content,
            'platform'   => implode(',', $platforms),
            'category'   => 'custom',
            'user_id'    => get_current_user_id(),
            'created_by' => get_current_user_id(),
            'is_global'  => 1,
            'status'     => 'active',
            'created_at' => current_time('mysql'),
        ]);

        if ($inserted === false) {
            wp_send_json_error(['message' => __('Failed to save template.', 'smo-social')], 500);
            return;
        }

        wp_send_json_success([
            'template_id' => (int) $wpdb->insert_id,
            'name'        => $name,
            'message'     => __('Template saved successfully!', 'smo-social'),
        ]);
    }

    /**
     * Optimize post content using the configured AI provider (with smart local fallback if unconfigured).
     */
    public function ai_optimize_content() {
        if (!$this->check_post_permissions()) {
            return;
        }

        $content = isset($_POST['content']) ? sanitize_textarea_field(wp_unslash($_POST['content'])) : '';
        $platforms = isset($_POST['platforms']) && is_array($_POST['platforms'])
            ? array_map('sanitize_key', wp_unslash($_POST['platforms']))
            : [];

        if (trim($content) === '') {
            wp_send_json_error(['message' => __('Please enter content to optimize.', 'smo-social')], 400);
            return;
        }

        $target_desc = !empty($platforms) ? implode(', ', $platforms) : 'social media';
        $prompt = "Optimize and polish the following social media post for {$target_desc}. Keep the core message, improve hook and readability, and return ONLY the optimized post text without quotes or commentary:\n\n{$content}";

        $ai_reply = $this->run_configured_ai_prompt($prompt);
        if ($ai_reply !== null) {
            wp_send_json_success([
                'optimized_content' => $ai_reply,
                'source'            => 'ai_provider',
            ]);
            return;
        }

        // Clean deterministic fallback if no AI API key is configured yet
        $polished = preg_replace('/[ \t]+/', ' ', trim($content));
        $polished = preg_replace("/\n{3,}/", "\n\n", $polished);
        if (in_array('twitter', $platforms, true) && mb_strlen($polished) > 280) {
            $polished = mb_substr($polished, 0, 277) . '...';
        }

        wp_send_json_success([
            'optimized_content' => $polished,
            'source'            => 'local_formatter',
            'notice'            => __('Formatted locally. Configure an AI provider API key in Settings -> AI Providers for full AI rewriting.', 'smo-social'),
        ]);
    }

    /**
     * Generate relevant hashtags from post content.
     */
    public function ai_generate_hashtags() {
        if (!$this->check_post_permissions()) {
            return;
        }

        $content = isset($_POST['content']) ? sanitize_textarea_field(wp_unslash($_POST['content'])) : '';
        if (trim($content) === '') {
            wp_send_json_error(['message' => __('Please enter content first.', 'smo-social')], 400);
            return;
        }

        $prompt = "Generate 6 relevant, high-engagement hashtags for the following social media post. Return ONLY space-separated hashtags starting with # (no numbering or extra text):\n\n{$content}";
        $ai_reply = $this->run_configured_ai_prompt($prompt);
        if ($ai_reply !== null && preg_match_all('/#[\p{L}\p{N}_]+/u', $ai_reply, $matches) && !empty($matches[0])) {
            wp_send_json_success([
                'hashtags' => array_slice(array_values(array_unique($matches[0])), 0, 10),
                'source'   => 'ai_provider',
            ]);
            return;
        }

        // Deterministic keyword-extraction fallback
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($content), -1, PREG_SPLIT_NO_EMPTY);
        $stop = ['the', 'and', 'for', 'with', 'this', 'that', 'from', 'your', 'have', 'will', 'are', 'our', 'about', 'into', 'more', 'https', 'http', 'www', 'com'];
        $freq = [];
        foreach ($words as $w) {
            if (mb_strlen($w) >= 4 && !in_array($w, $stop, true) && !is_numeric($w)) {
                $freq[$w] = ($freq[$w] ?? 0) + 1;
            }
        }
        arsort($freq);
        $top = array_slice(array_keys($freq), 0, 6);
        $hashtags = array_map(function ($w) {
            return '#' . $w;
        }, $top);

        wp_send_json_success([
            'hashtags' => $hashtags,
            'source'   => 'keyword_extractor',
        ]);
    }

    /**
     * AI Assistant quick tools (Generate Content, Improve Content, Translate).
     */
    public function ai_assistant_tool() {
        if (!$this->check_post_permissions()) {
            return;
        }

        $tool = isset($_POST['tool']) ? sanitize_key(wp_unslash($_POST['tool'])) : 'improve';
        $content = isset($_POST['content']) ? sanitize_textarea_field(wp_unslash($_POST['content'])) : '';
        $topic = isset($_POST['topic']) ? sanitize_text_field(wp_unslash($_POST['topic'])) : '';
        $language = isset($_POST['language']) ? sanitize_text_field(wp_unslash($_POST['language'])) : 'English';

        if ($tool === 'generate') {
            $seed = $topic !== '' ? $topic : $content;
            if (trim($seed) === '') {
                wp_send_json_error(['message' => __('Please provide a topic or draft idea.', 'smo-social')], 400);
                return;
            }
            $prompt = "Write an engaging, ready-to-publish social media post about: {$seed}. Return ONLY the post content.";
        } elseif ($tool === 'translate') {
            if (trim($content) === '') {
                wp_send_json_error(['message' => __('Please enter content to translate.', 'smo-social')], 400);
                return;
            }
            $prompt = "Translate the following social media post naturally into {$language}, preserving emojis and hashtags. Return ONLY the translated text:\n\n{$content}";
        } else {
            if (trim($content) === '') {
                wp_send_json_error(['message' => __('Please enter content to improve.', 'smo-social')], 400);
                return;
            }
            $prompt = "Improve the clarity, engagement, and call-to-action of this social media post. Return ONLY the improved post text:\n\n{$content}";
        }

        $ai_reply = $this->run_configured_ai_prompt($prompt);
        if ($ai_reply === null) {
            wp_send_json_error([
                'message' => __('No AI provider is configured yet. Go to SMO Social -> Settings -> AI Providers to add your API key (OpenAI, Gemini, Claude, Groq, OpenRouter, Mistral, DeepSeek, Ollama, etc.).', 'smo-social'),
            ], 400);
            return;
        }

        wp_send_json_success([
            'content' => $ai_reply,
        ]);
    }

    /**
     * Execute a prompt using the active UniversalManager if configured.
     */
    private function run_configured_ai_prompt($prompt) {
        try {
            $provider_id = get_option('smo_social_primary_provider', 'huggingface');
            $manager = new \SMO_Social\AI\Models\UniversalManager($provider_id);
            if (!$manager->is_configured()) {
                return null;
            }
            $res = $manager->chat([
                ['role' => 'user', 'content' => $prompt]
            ], [
                'max_tokens'  => 600,
                'temperature' => 0.7,
            ]);
            $text = trim((string) ($res['content'] ?? ''));
            return $text !== '' ? $text : null;
        } catch (\Exception $e) {
            \SMO_Social\Core\Logger::error('SMO Social PostAjax AI call error: ' . $e->getMessage());
            return null;
        }
    }
}
