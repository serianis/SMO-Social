<?php
/**
 * Universal Social Preview Simulator & Hashtag Confidence Engine
 *
 * Provides deterministic, platform-accurate preview rules, formatting validation,
 * OG image ratio linting, and anti-stuffing Hashtag Confidence Scoring (max 8-10 hashtags)
 * across all 34 supported social platforms.
 *
 * @package SMO_Social
 * @subpackage Content
 * @license GPL-3.0-or-later
 */

namespace SMO_Social\Content;

use SMO_Social\Core\PreviewMetadataCache;
use SMO_Social\SEO\SocialMetadataEngine;

if (!defined('ABSPATH')) {
    exit;
}

class UniversalPreviewSimulator {

    const MAX_HASHTAGS_CAP = 10;
    const RECOMMENDED_MAX_HASHTAGS = 8;

    /**
     * Register AJAX simulator endpoints.
     */
    public static function init(): void {
        if (function_exists('add_action')) {
            add_action('wp_ajax_smo_simulate_preview', array(__CLASS__, 'ajax_simulate_preview'));
        }
    }

    /**
     * Get merged preview rules across all 34 drivers + platform-specific link/media/format constraints.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function get_all_platform_rules(): array {
        static $rules_cache = null;
        if (is_array($rules_cache)) {
            return $rules_cache;
        }

        $overrides = array(
            'twitter' => array(
                'name'                  => 'X (Twitter)',
                'max_chars'             => 280,
                'tco_url_length'        => 23,
                'max_images'            => 4,
                'requires_media'        => false,
                'requires_video'        => false,
                'allows_external_links' => true,
                'clickable_links'       => true,
                'link_format'           => 'card',
                'allows_html'           => false,
                'optimal_hashtags'      => 2,
                'max_hashtags'          => 8,
                'best_image_ratio'      => '1.91:1',
            ),
            'facebook' => array(
                'name'                  => 'Facebook',
                'max_chars'             => 63206,
                'truncate_at'           => 400,
                'max_images'            => 10,
                'requires_media'        => false,
                'allows_external_links' => true,
                'clickable_links'       => true,
                'link_format'           => 'card',
                'allows_html'           => false,
                'optimal_hashtags'      => 3,
                'max_hashtags'          => 8,
                'best_image_ratio'      => '1.91:1',
            ),
            'instagram' => array(
                'name'                  => 'Instagram',
                'max_chars'             => 2200,
                'truncate_at'           => 125,
                'max_images'            => 10,
                'requires_media'        => true,
                'allows_external_links' => false,
                'clickable_links'       => false,
                'link_format'           => 'non_clickable',
                'allows_html'           => false,
                'optimal_hashtags'      => 8,
                'max_hashtags'          => 10,
                'best_image_ratio'      => '4:5',
            ),
            'linkedin' => array(
                'name'                  => 'LinkedIn',
                'max_chars'             => 3000,
                'truncate_at'           => 210,
                'max_images'            => 9,
                'requires_media'        => false,
                'allows_external_links' => true,
                'clickable_links'       => true,
                'link_format'           => 'card',
                'allows_html'           => false,
                'optimal_hashtags'      => 4,
                'max_hashtags'          => 8,
                'best_image_ratio'      => '1.91:1',
            ),
            'tiktok' => array(
                'name'                  => 'TikTok',
                'max_chars'             => 2200,
                'truncate_at'           => 150,
                'max_images'            => 0,
                'requires_media'        => true,
                'requires_video'        => true,
                'allows_external_links' => false,
                'clickable_links'       => false,
                'link_format'           => 'non_clickable',
                'allows_html'           => false,
                'optimal_hashtags'      => 5,
                'max_hashtags'          => 8,
                'best_image_ratio'      => '9:16',
            ),
            'reddit' => array(
                'name'                  => 'Reddit',
                'max_chars'             => 40000,
                'max_title_chars'       => 300,
                'requires_title'        => true,
                'truncate_at'           => 300,
                'max_images'            => 20,
                'requires_media'        => false,
                'allows_external_links' => true,
                'clickable_links'       => true,
                'link_format'           => 'reddit_post_mode',
                'allows_html'           => false,
                'disallows_hashtags'    => true,
                'optimal_hashtags'      => 0,
                'max_hashtags'          => 0,
                'best_image_ratio'      => '1.91:1',
            ),
            'pinterest' => array(
                'name'                  => 'Pinterest',
                'max_chars'             => 500,
                'max_title_chars'       => 100,
                'truncate_at'           => 100,
                'max_images'            => 5,
                'requires_media'        => true,
                'allows_external_links' => true,
                'clickable_links'       => true,
                'link_format'           => 'destination_pin',
                'allows_html'           => false,
                'optimal_hashtags'      => 4,
                'max_hashtags'          => 8,
                'best_image_ratio'      => '2:3',
            ),
            'youtube' => array(
                'name'                  => 'YouTube',
                'max_chars'             => 5000,
                'max_title_chars'       => 100,
                'truncate_at'           => 157,
                'max_images'            => 1,
                'requires_media'        => true,
                'requires_video'        => true,
                'allows_external_links' => true,
                'clickable_links'       => true,
                'link_format'           => 'inline',
                'allows_html'           => false,
                'optimal_hashtags'      => 3,
                'max_hashtags'          => 8,
                'best_image_ratio'      => '16:9',
            ),
            'youtube_communities' => array(
                'name'                  => 'YouTube Posts (Community)',
                'max_chars'             => 10000,
                'truncate_at'           => 280,
                'max_images'            => 10,
                'allows_video'          => false,
                'requires_media'        => false,
                'allows_external_links' => true,
                'clickable_links'       => true,
                'link_format'           => 'inline',
                'allows_html'           => false,
                'partner_restricted'    => true,
                'optimal_hashtags'      => 3,
                'max_hashtags'          => 8,
                'best_image_ratio'      => '1:1',
            ),
            'threads' => array(
                'name'                  => 'Threads',
                'max_chars'             => 500,
                'truncate_at'           => 500,
                'max_images'            => 10,
                'requires_media'        => false,
                'allows_external_links' => true,
                'clickable_links'       => true,
                'link_format'           => 'card',
                'allows_html'           => false,
                'optimal_hashtags'      => 1,
                'max_hashtags'          => 5,
                'best_image_ratio'      => '4:5',
            ),
            'bluesky' => array(
                'name'                  => 'Bluesky',
                'max_chars'             => 300,
                'truncate_at'           => 300,
                'max_images'            => 4,
                'requires_media'        => false,
                'allows_external_links' => true,
                'clickable_links'       => true,
                'link_format'           => 'card',
                'allows_html'           => false,
                'optimal_hashtags'      => 3,
                'max_hashtags'          => 6,
                'best_image_ratio'      => '1.91:1',
            ),
            'mastodon' => array(
                'name'                  => 'Mastodon',
                'max_chars'             => 500,
                'truncate_at'           => 500,
                'max_images'            => 4,
                'requires_media'        => false,
                'allows_external_links' => true,
                'clickable_links'       => true,
                'link_format'           => 'card',
                'allows_html'           => false,
                'optimal_hashtags'      => 4,
                'max_hashtags'          => 8,
                'best_image_ratio'      => '16:9',
            ),
        );

        $rules = array();
        $driver_dir = defined('SMO_SOCIAL_PLUGIN_DIR') ? SMO_SOCIAL_PLUGIN_DIR . 'drivers/' : dirname(__DIR__, 2) . '/drivers/';
        $files = is_dir($driver_dir) ? glob($driver_dir . '*.json') : array();

        if (is_array($files)) {
            foreach ($files as $file) {
                $slug = basename($file, '.json');
                $json = json_decode((string) file_get_contents($file), true);
                if (!is_array($json)) {
                    continue;
                }
                $caps = $json['capabilities'] ?? array();
                $rules[$slug] = array_merge(array(
                    'slug'                  => $slug,
                    'name'                  => $json['name'] ?? ucfirst(str_replace('_', ' ', $slug)),
                    'max_chars'             => (int) ($caps['max_chars'] ?? 500),
                    'max_title_chars'       => 0,
                    'requires_title'        => false,
                    'tco_url_length'        => 0,
                    'truncate_at'           => (int) min(350, (int) ($caps['max_chars'] ?? 500)),
                    'max_images'            => (int) ($caps['max_images'] ?? 4),
                    'allows_video'          => !array_key_exists('video', $caps) || !empty($caps['video']),
                    'requires_media'        => false,
                    'requires_video'        => false,
                    'allows_external_links' => true,
                    'clickable_links'       => true,
                    'link_format'           => !empty($caps['link_preview']) ? 'card' : 'inline',
                    'allows_html'           => !empty($caps['allows_html']),
                    'disallows_hashtags'    => false,
                    'partner_restricted'    => !empty($json['partner_restricted']) || !empty($caps['partner_restricted']),
                    'optimal_hashtags'      => 3,
                    'max_hashtags'          => 8,
                    'best_image_ratio'      => (string) ($caps['best_image_ratio'] ?? '1.91:1'),
                ), $overrides[$slug] ?? array());
            }
        }

        // Ensure overrides exist even if driver dir wasn't scanned
        foreach ($overrides as $slug => $ov) {
            if (!isset($rules[$slug])) {
                $rules[$slug] = array_merge(array('slug' => $slug), $ov);
            }
        }

        $rules_cache = $rules;
        return $rules;
    }

    /**
     * Simulate post rendering, preview rules, and platform-specific warnings across target platforms.
     *
     * @param array<string, mixed> $input {
     *     @type string   $title        Post title.
     *     @type string   $content      Post body/caption.
     *     @type string   $hashtags     Space-separated hashtags.
     *     @type string[] $links        Attached external URLs.
     *     @type array    $media        Array of media objects [{url, type, width, height}].
     *     @type string[] $platforms    Target platform slugs.
     *     @type string   $post_type    Post type ('text', 'link', 'image', 'video', 'gallery').
     *     @type string   $schedule_type 'now', 'scheduled', 'best_time'.
     * }
     * @return array<string, mixed>
     */
    public static function simulate(array $input): array {
        $title         = trim((string) ($input['title'] ?? ''));
        $raw_content   = trim((string) ($input['content'] ?? ''));
        $raw_hashtags  = trim((string) ($input['hashtags'] ?? ''));
        $post_type     = sanitize_key((string) ($input['post_type'] ?? 'text'));
        $schedule_type = sanitize_key((string) ($input['schedule_type'] ?? 'now'));

        $links = array();
        if (!empty($input['links']) && is_array($input['links'])) {
            foreach ($input['links'] as $lnk) {
                $clean_lnk = trim((string) $lnk);
                if ($clean_lnk !== '') {
                    $links[] = $clean_lnk;
                }
            }
        }

        // Also detect inline URLs in content
        $combined_text = trim($raw_content . ($raw_hashtags !== '' ? ' ' . $raw_hashtags : ''));
        $inline_urls = array();
        if (preg_match_all('/https?:\/\/[^\s<>"]+/i', $combined_text, $url_matches)) {
            $inline_urls = $url_matches[0];
        }
        $all_urls = array_values(array_unique(array_merge($links, $inline_urls)));

        // Count hashtags across content + hashtags field
        $all_hashtags = array();
        if (preg_match_all('/#[\p{L}\p{N}_]+/u', $combined_text, $ht_matches)) {
            $all_hashtags = $ht_matches[0];
        }
        $hashtag_count = count($all_hashtags);

        $media_items = isset($input['media']) && is_array($input['media']) ? $input['media'] : array();
        $images = array_values(array_filter($media_items, function ($m) {
            return ($m['type'] ?? 'image') !== 'video';
        }));
        $videos = array_values(array_filter($media_items, function ($m) {
            return ($m['type'] ?? '') === 'video';
        }));
        if ($post_type === 'video' && !empty($input['video_url'])) {
            $videos[] = array('url' => (string) $input['video_url'], 'type' => 'video');
        }

        $platforms = isset($input['platforms']) && is_array($input['platforms'])
            ? array_values(array_filter(array_map('sanitize_key', $input['platforms'])))
            : array();
        if (empty($platforms)) {
            $platforms = array('facebook', 'twitter', 'linkedin', 'instagram');
        }

        // Cache lookup key for deterministic identical simulation inputs
        $cache_sig = 'sim:' . wp_json_encode(array($title, $combined_text, $all_urls, $media_items, $platforms, $post_type, $schedule_type));
        $cached = PreviewMetadataCache::get($cache_sig);
        if (is_array($cached)) {
            return $cached;
        }

        $all_rules = self::get_all_platform_rules();
        $has_html_tags = (bool) preg_match('/<[a-z][\s\S]*>/i', $raw_content);
        $has_markdown_table_or_heading = (bool) preg_match('/(^|\n)(#{1,6}\s|\|[-:]+\|)/', $raw_content);

        // Optional link card metadata from local cache if first URL is already cached
        $primary_url = $all_urls[0] ?? '';
        $link_card = null;
        if ($primary_url !== '') {
            $cached_url_meta = PreviewMetadataCache::get('url_meta:' . $primary_url);
            if (is_array($cached_url_meta)) {
                $link_card = $cached_url_meta;
            } else {
                $link_card = array(
                    'url'         => $primary_url,
                    'domain'      => (string) (wp_parse_url($primary_url, PHP_URL_HOST) ?: $primary_url),
                    'title'       => $title !== '' ? $title : (string) (wp_parse_url($primary_url, PHP_URL_HOST) ?: $primary_url),
                    'description' => mb_substr(wp_strip_all_tags($raw_content), 0, 140),
                    'image'       => $images[0]['url'] ?? '',
                );
            }
        }

        $platform_previews = array();
        $global_warnings = array();

        if ($hashtag_count > self::MAX_HASHTAGS_CAP) {
            $global_warnings[] = array(
                'platform' => 'global',
                'severity' => 'error',
                'code'     => 'hashtag_stuffing',
                'message'  => sprintf(
                    __('Εντοπίστηκαν %1$d hashtags (όριο anti-stuffing: μέγιστο 8–10 hashtags). Αφαιρέστε τα περιττά hashtags για αποφυγή spam penalty.', 'smo-social'),
                    $hashtag_count
                ),
            );
        } elseif ($hashtag_count > self::RECOMMENDED_MAX_HASHTAGS) {
            $global_warnings[] = array(
                'platform' => 'global',
                'severity' => 'warning',
                'code'     => 'hashtag_near_cap',
                'message'  => sprintf(
                    __('Χρησιμοποιείτε %1$d hashtags — προτείνεται μέγιστο 8–10 στοχευμένα hashtags με υψηλό confidence score.', 'smo-social'),
                    $hashtag_count
                ),
            );
        }

        foreach ($platforms as $slug) {
            $rule = $all_rules[$slug] ?? array(
                'slug'                  => $slug,
                'name'                  => ucfirst($slug),
                'max_chars'             => 500,
                'tco_url_length'        => 0,
                'truncate_at'           => 280,
                'max_images'            => 4,
                'allows_video'          => true,
                'requires_media'        => false,
                'requires_video'        => false,
                'allows_external_links' => true,
                'clickable_links'       => true,
                'link_format'           => 'card',
                'allows_html'           => false,
                'disallows_hashtags'    => false,
                'partner_restricted'    => false,
                'optimal_hashtags'      => 3,
                'max_hashtags'          => 8,
                'best_image_ratio'      => '1.91:1',
            );

            $warnings = array();
            $effective_length = self::calculate_effective_length($combined_text, (int) ($rule['tco_url_length'] ?? 0));
            $max_chars = (int) $rule['max_chars'];

            // 1. Character limit check
            if ($max_chars > 0 && $effective_length > $max_chars) {
                $warnings[] = array(
                    'severity' => 'error',
                    'code'     => 'max_chars_exceeded',
                    'message'  => sprintf(
                        __('Υπέρβαση ορίου κειμένου στο %1$s: %2$d / %3$d χαρακτήρες (θα κοπεί στους %3$d).', 'smo-social'),
                        $rule['name'],
                        $effective_length,
                        $max_chars
                    ),
                );
            }

            // 2. Platform-specific format & link warnings
            if ($slug === 'tiktok') {
                if (!empty($all_urls)) {
                    $warnings[] = array(
                        'severity' => 'warning',
                        'code'     => 'tiktok_no_external_links',
                        'message'  => __('Το TikTok δεν δέχεται external links: τα URLs στο caption δεν είναι clickable.', 'smo-social'),
                    );
                }
                if (empty($videos)) {
                    $warnings[] = array(
                        'severity' => 'error',
                        'code'     => 'tiktok_video_required',
                        'message'  => __('Το TikTok απαιτεί αρχείο βίντεο (κάθετο format 9:16).', 'smo-social'),
                    );
                }
            }

            if ($slug === 'instagram') {
                if (!empty($all_urls)) {
                    $warnings[] = array(
                        'severity' => 'warning',
                        'code'     => 'instagram_non_clickable_links',
                        'message'  => __('Το Instagram δεν δέχεται clickable external links στα captions (χρησιμοποιήστε Link in Bio).', 'smo-social'),
                    );
                }
                if (empty($images) && empty($videos)) {
                    $warnings[] = array(
                        'severity' => 'error',
                        'code'     => 'instagram_media_required',
                        'message'  => __('Το Instagram απαιτεί τουλάχιστον μία εικόνα ή βίντεο.', 'smo-social'),
                    );
                }
            }

            if ($slug === 'reddit') {
                if ($has_html_tags || ($hashtag_count > 0) || (!empty($all_urls) && mb_strlen($raw_content) > 300)) {
                    $warnings[] = array(
                        'severity' => 'warning',
                        'code'     => 'reddit_format_cut',
                        'message'  => __('Το Reddit κόβει αυτό το format: δεν υποστηρίζει HTML/hashtags και διαχωρίζει αυστηρά τα Link Posts από τα Text Posts.', 'smo-social'),
                    );
                }
                if ($title === '') {
                    $warnings[] = array(
                        'severity' => 'error',
                        'code'     => 'reddit_title_required',
                        'message'  => __('Το Reddit απαιτεί τίτλο ανάρτησης (έως 300 χαρακτήρες).', 'smo-social'),
                    );
                } elseif (mb_strlen($title) > 300) {
                    $warnings[] = array(
                        'severity' => 'error',
                        'code'     => 'reddit_title_too_long',
                        'message'  => sprintf(__('Το Reddit κόβει τίτλους άνω των 300 χαρακτήρων (%d/300).', 'smo-social'), mb_strlen($title)),
                    );
                }
            }

            if (!$rule['allows_html'] && $has_html_tags && $slug !== 'reddit') {
                $warnings[] = array(
                    'severity' => 'warning',
                    'code'     => 'html_stripped',
                    'message'  => sprintf(__('Το %s κόβει τα HTML tags — θα δημοσιευτεί ως απλό κείμενο.', 'smo-social'), $rule['name']),
                );
            }

            if ($has_markdown_table_or_heading && in_array($slug, array('twitter', 'instagram', 'tiktok', 'threads', 'bluesky', 'facebook', 'linkedin'), true)) {
                $warnings[] = array(
                    'severity' => 'warning',
                    'code'     => 'markdown_unsupported',
                    'message'  => sprintf(__('Το %s δεν αποδίδει Markdown επικεφαλίδες/πίνακες — θα εμφανιστούν raw σύμβολα.', 'smo-social'), $rule['name']),
                );
            }

            if ($slug === 'pinterest' && empty($images)) {
                $warnings[] = array(
                    'severity' => 'error',
                    'code'     => 'pinterest_image_required',
                    'message'  => __('Το Pinterest απαιτεί εικόνα (ιδανικό κάθετο OG ratio 2:3, π.χ. 1000×1500px).', 'smo-social'),
                );
            }

            if ($slug === 'youtube_communities' || !empty($rule['partner_restricted'])) {
                $warnings[] = array(
                    'severity' => 'info',
                    'code'     => 'youtube_posts_partner_pilot',
                    'message'  => __('Το YouTube Data API v3 /posts είναι ακόμη περιορισμένο σε εγκεκριμένους συνεργάτες Google (pilot) — μη εγκεκριμένα projects λαμβάνουν HTTP 404.', 'smo-social'),
                );
                if (!empty($videos)) {
                    $warnings[] = array(
                        'severity' => 'warning',
                        'code'     => 'youtube_posts_no_video',
                        'message'  => __('Το YouTube /posts API δέχεται μόνο κείμενο ή 1–10 εικόνες (όχι αρχείο βίντεο).', 'smo-social'),
                    );
                }
            }

            if ($slug === 'facebook_groups') {
                $warnings[] = array(
                    'severity' => 'warning',
                    'code'     => 'fb_groups_api_sunset',
                    'message'  => __('Η Meta κατάργησε το Facebook Groups API (publish_to_groups) από το Graph API v19+.', 'smo-social'),
                );
            }

            // 3. Max images check
            $max_images = (int) ($rule['max_images'] ?? 4);
            if ($max_images > 0 && count($images) > $max_images) {
                $warnings[] = array(
                    'severity' => 'warning',
                    'code'     => 'max_images_exceeded',
                    'message'  => sprintf(
                        __('Το %1$s δέχεται έως %2$d εικόνες ανά ανάρτηση (επιλέχθηκαν %3$d).', 'smo-social'),
                        $rule['name'],
                        $max_images,
                        count($images)
                    ),
                );
            }

            // 4. Real-time OG & Image Aspect-Ratio Linter
            foreach ($images as $img) {
                $w = isset($img['width']) ? (int) $img['width'] : 0;
                $h = isset($img['height']) ? (int) $img['height'] : 0;
                if ($w > 0 && $h > 0) {
                    $ratio_warnings = SocialMetadataEngine::lint_image_dimensions($w, $h, array($slug));
                    foreach ($ratio_warnings as $rw) {
                        $warnings[] = array(
                            'severity' => $rw['severity'],
                            'code'     => $rw['code'],
                            'message'  => $rw['message'],
                        );
                    }
                }
            }

            // Build formatted display text with visual truncation
            $clean_display = wp_strip_all_tags($combined_text);
            if ($primary_url !== '' && $rule['link_format'] === 'card' && strpos($clean_display, $primary_url) === false) {
                // Card displays link separately
            } elseif ($primary_url !== '' && strpos($clean_display, $primary_url) === false) {
                $clean_display = trim($clean_display . "\n" . $primary_url);
            }

            $truncated = ($max_chars > 0 && mb_strlen($clean_display) > $max_chars);
            $visible_text = $truncated ? mb_substr($clean_display, 0, max(1, $max_chars - 1)) . '…' : $clean_display;

            $platform_previews[$slug] = array(
                'slug'             => $slug,
                'name'             => $rule['name'],
                'title'            => $title,
                'display_text'     => $visible_text,
                'truncated'        => $truncated,
                'char_count'       => $effective_length,
                'max_chars'        => $max_chars,
                'link_format'      => $rule['link_format'],
                'clickable_links'  => (bool) $rule['clickable_links'],
                'link_card'        => ($rule['link_format'] === 'card' || $rule['link_format'] === 'destination_pin') ? $link_card : null,
                'primary_url'      => $primary_url,
                'images'           => $max_images > 0 ? array_slice($images, 0, $max_images) : array(),
                'videos'           => $videos,
                'best_image_ratio' => $rule['best_image_ratio'],
                'warnings'         => $warnings,
                'status'           => self::derive_preview_status($warnings),
            );
        }

        $output = array(
            'platforms'       => $platform_previews,
            'global_warnings' => $global_warnings,
            'hashtag_count'   => $hashtag_count,
            'hashtag_cap'     => self::MAX_HASHTAGS_CAP,
        );

        PreviewMetadataCache::set($cache_sig, $output, 300);
        return $output;
    }

    /**
     * Rank and score candidate hashtags (0-100% confidence) with a strict max 8-10 anti-stuffing cap.
     *
     * @param string   $content            Post content.
     * @param string[] $candidate_hashtags Raw candidate hashtags (from AI or local keyword extractor).
     * @param string[] $platforms          Selected target platform slugs.
     * @param int      $limit              Hard limit (capped to 10, default 8).
     * @return array<int, array{tag: string, confidence: int, reason: string}>
     */
    public static function score_and_cap_hashtags(string $content, array $candidate_hashtags, array $platforms = array(), int $limit = 8): array {
        $cap = max(1, min(self::MAX_HASHTAGS_CAP, $limit));

        // Respect platform optimal caps if all selected platforms dislike hashtags (e.g. Reddit)
        if ($platforms === array('reddit')) {
            return array();
        }

        $content_lower = mb_strtolower($content);
        $words = preg_split('/[^\p{L}\p{N}]+/u', $content_lower, -1, PREG_SPLIT_NO_EMPTY);
        $freq = array();
        $stop = array(
            'the', 'and', 'for', 'with', 'this', 'that', 'from', 'your', 'have', 'will', 'are', 'our',
            'about', 'into', 'more', 'https', 'http', 'www', 'com', 'στην', 'στον', 'από', 'για', 'είναι',
            'αυτό', 'αυτή', 'ότι', 'πως', 'μια', 'ένα', 'των', 'τους', 'μας', 'σας',
        );

        foreach ((array) $words as $w) {
            if (mb_strlen($w) >= 4 && !in_array($w, $stop, true) && !is_numeric($w)) {
                $freq[$w] = ($freq[$w] ?? 0) + 1;
            }
        }

        if (empty($candidate_hashtags)) {
            arsort($freq);
            foreach (array_slice(array_keys($freq), 0, $cap) as $kw) {
                $candidate_hashtags[] = '#' . $kw;
            }
        }

        $seen = array();
        $scored = array();
        $total_words = max(1, count((array) $words));

        foreach ($candidate_hashtags as $idx => $raw_tag) {
            $clean = preg_replace('/[^\p{L}\p{N}_]/u', '', (string) $raw_tag);
            if ($clean === '' || mb_strlen($clean) < 3 || mb_strlen($clean) > 32 || is_numeric($clean)) {
                continue;
            }
            $lower = mb_strtolower($clean);
            if (isset($seen[$lower]) || in_array($lower, $stop, true)) {
                continue;
            }
            $seen[$lower] = true;

            // Deterministic relevance confidence scoring (55..98%)
            $hits = $freq[$lower] ?? (mb_strpos($content_lower, $lower) !== false ? 1 : 0);
            $density_bonus = min(22, (int) round(($hits / $total_words) * 180) + ($hits > 0 ? 12 : 0));
            $length_bonus = (mb_strlen($clean) >= 5 && mb_strlen($clean) <= 18) ? 10 : 3;
            $rank_bonus = max(0, 10 - ($idx * 2));

            $confidence = max(52, min(98, 56 + $density_bonus + $length_bonus + $rank_bonus));
            $reason = $hits > 0
                ? __('Direct keyword match in post content', 'smo-social')
                : __('Semantic topic relevance', 'smo-social');

            $scored[] = array(
                'tag'        => '#' . $clean,
                'confidence' => $confidence,
                'reason'     => $reason,
            );
        }

        usort($scored, function ($a, $b) {
            return $b['confidence'] <=> $a['confidence'];
        });

        return array_slice($scored, 0, $cap);
    }

    /**
     * Client-side JSON configuration for 0ms live preview in CreatePost.php.
     *
     * @return array<string, mixed>
     */
    public static function get_client_config(): array {
        return array(
            'rules'        => self::get_all_platform_rules(),
            'imageSpecs'   => SocialMetadataEngine::get_platform_image_specs(),
            'maxHashtags'  => self::MAX_HASHTAGS_CAP,
            'recHashtags'  => self::RECOMMENDED_MAX_HASHTAGS,
            'i18n'         => array(
                'emptyContent'       => __('Πληκτρολογήστε κείμενο ή προσθέστε link/εικόνα για ζωντανή προεπισκόπηση...', 'smo-social'),
                'chars'              => __('χαρακτήρες', 'smo-social'),
                'truncated'          => __('Κόβεται από την πλατφόρμα', 'smo-social'),
                'nonClickableLink'   => __('Μη-clickable link', 'smo-social'),
                'partnerPilotBadge'  => __('Partner Pilot API (/posts)', 'smo-social'),
                'allRulesPassed'     => __('Όλοι οι κανόνες πλατφόρμας πληρούνται', 'smo-social'),
                'redditCut'          => __('Το Reddit κόβει αυτό το format: δεν υποστηρίζει HTML/hashtags ή ταυτόχρονο Link Post + μεγάλο κείμενο.', 'smo-social'),
                'redditTitleReq'     => __('Το Reddit απαιτεί τίτλο ανάρτησης (έως 300 χαρακτήρες).', 'smo-social'),
                'tiktokNoLinks'      => __('Το TikTok δεν δέχεται external links στα captions (μη-clickable κείμενο).', 'smo-social'),
                'tiktokVideoReq'     => __('Το TikTok απαιτεί βίντεο (ιδανικά 9:16).', 'smo-social'),
                'igNoLinks'          => __('Το Instagram δεν δέχεται clickable external links στα captions.', 'smo-social'),
                'igMediaReq'         => __('Το Instagram απαιτεί εικόνα ή βίντεο.', 'smo-social'),
                'pinImageReq'        => __('Το Pinterest απαιτεί εικόνα (ιδανικό OG ratio 2:3).', 'smo-social'),
                'pinRatioWarn'       => __('Η εικόνα σου δεν πληροί το OG ratio για Pinterest (ιδανικό κάθετο 2:3, π.χ. 1000×1500px).', 'smo-social'),
                'ogRatioWarnPrefix'  => __('Η εικόνα σου δεν πληροί το OG ratio για ', 'smo-social'),
                'ytPostsPilot'       => __('Το YouTube Posts API (/youtube/v3/posts) είναι ακόμη περιορισμένο σε εγκεκριμένους συνεργάτες Google (pilot) και δεν δέχεται βίντεο.', 'smo-social'),
                'hashtagStuffing'    => __('Αποφύγετε το auto-hashtag stuffing: μέγιστο 8–10 hashtags.', 'smo-social'),
            ),
        );
    }

    /**
     * AJAX endpoint: simulate multi-platform preview asynchronously.
     */
    public static function ajax_simulate_preview(): void {
        $nonce = isset($_REQUEST['nonce']) ? sanitize_text_field(wp_unslash($_REQUEST['nonce'])) : '';
        $valid = wp_verify_nonce($nonce, 'smo_social_nonce')
            || wp_verify_nonce($nonce, 'smo_posts_nonce')
            || wp_verify_nonce($nonce, 'smo_create_post');

        if (!$valid || (!current_user_can('edit_smo_posts') && !current_user_can('edit_posts') && !current_user_can('manage_options'))) {
            wp_send_json_error(array('message' => __('Unauthorized preview request.', 'smo-social')), 403);
        } else {
            $payload = array(
                'title'         => isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '',
                'content'       => isset($_POST['content']) ? wp_kses_post(wp_unslash($_POST['content'])) : '',
                'hashtags'      => isset($_POST['hashtags']) ? sanitize_text_field(wp_unslash($_POST['hashtags'])) : '',
                'post_type'     => isset($_POST['post_type']) ? sanitize_key(wp_unslash($_POST['post_type'])) : 'text',
                'schedule_type' => isset($_POST['schedule_type']) ? sanitize_key(wp_unslash($_POST['schedule_type'])) : 'now',
                'links'         => isset($_POST['links']) && is_array($_POST['links']) ? array_map('esc_url_raw', wp_unslash($_POST['links'])) : array(),
                'platforms'     => isset($_POST['platforms']) && is_array($_POST['platforms']) ? array_map('sanitize_key', wp_unslash($_POST['platforms'])) : array(),
                'media'         => isset($_POST['media']) && is_array($_POST['media']) ? self::sanitize_media_array(wp_unslash($_POST['media'])) : array(),
            );

            wp_send_json_success(self::simulate($payload));
        }
    }

    private static function sanitize_media_array(array $raw_media): array {
        $clean = array();
        foreach ($raw_media as $item) {
            if (!is_array($item)) {
                continue;
            }
            $clean[] = array(
                'url'    => esc_url_raw((string) ($item['url'] ?? '')),
                'type'   => sanitize_key((string) ($item['type'] ?? 'image')),
                'width'  => absint($item['width'] ?? 0),
                'height' => absint($item['height'] ?? 0),
            );
        }
        return $clean;
    }

    private static function calculate_effective_length(string $text, int $tco_url_length): int {
        if ($tco_url_length > 0) {
            $normalized = preg_replace_callback('/https?:\/\/[^\s]+/i', function () use ($tco_url_length) {
                return str_repeat('x', $tco_url_length);
            }, $text);
            return mb_strlen((string) $normalized);
        }
        return mb_strlen($text);
    }

    private static function derive_preview_status(array $warnings): string {
        foreach ($warnings as $w) {
            if (($w['severity'] ?? '') === 'error') {
                return 'error';
            }
        }
        foreach ($warnings as $w) {
            if (($w['severity'] ?? '') === 'warning') {
                return 'warning';
            }
        }
        return 'ok';
    }
}
