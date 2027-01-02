<?php
/**
 * Social-Focused Metadata Engine & Real-Time OG / Aspect-Ratio Linter
 *
 * - Outputs OpenGraph (`og:*`), Twitter Cards (`twitter:*`), and Extended Niche Metadata
 *   (Mastodon `fediverse:creator`, Pinterest Rich Pin / `article:*`, image dimensions) on singular
 *   public content ONLY when non-conflicting with Yoast / RankMath / SEOPress (zero `smo_*` DB queries).
 * - Provides real-time image aspect-ratio & resolution linting per platform
 *   (e.g. "Η εικόνα σου δεν πληροί το OG ratio για Pinterest").
 *
 * @package SMO_Social
 * @subpackage SEO
 * @license GPL-3.0-or-later
 */

namespace SMO_Social\SEO;

if (!defined('ABSPATH')) {
    exit;
}

class SocialMetadataEngine {

    /**
     * Platform image & OpenGraph aspect-ratio specifications.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function get_platform_image_specs(): array {
        return array(
            'pinterest' => array(
                'label'       => 'Pinterest',
                'ideal_label' => '2:3 (1000×1500px)',
                'ideal_ratio' => 0.667,
                'min_ratio'   => 0.45,
                'max_ratio'   => 1.05,
                'min_width'   => 600,
                'min_height'  => 900,
            ),
            'facebook' => array(
                'label'       => 'Facebook OG',
                'ideal_label' => '1.91:1 (1200×630px)',
                'ideal_ratio' => 1.91,
                'min_ratio'   => 1.45,
                'max_ratio'   => 2.20,
                'min_width'   => 600,
                'min_height'  => 315,
            ),
            'linkedin' => array(
                'label'       => 'LinkedIn OG',
                'ideal_label' => '1.91:1 (1200×627px)',
                'ideal_ratio' => 1.91,
                'min_ratio'   => 1.45,
                'max_ratio'   => 2.20,
                'min_width'   => 600,
                'min_height'  => 315,
            ),
            'twitter' => array(
                'label'       => 'X / Twitter Card',
                'ideal_label' => '1.91:1 (1200×628px) ή 1:1',
                'ideal_ratio' => 1.91,
                'min_ratio'   => 0.95,
                'max_ratio'   => 2.20,
                'min_width'   => 600,
                'min_height'  => 314,
            ),
            'instagram' => array(
                'label'       => 'Instagram',
                'ideal_label' => '1:1 (1080×1080px) ή 4:5 (1080×1350px)',
                'ideal_ratio' => 0.80,
                'min_ratio'   => 0.78,
                'max_ratio'   => 1.92,
                'min_width'   => 600,
                'min_height'  => 600,
            ),
            'tiktok' => array(
                'label'       => 'TikTok',
                'ideal_label' => '9:16 κάθετο (1080×1920px)',
                'ideal_ratio' => 0.5625,
                'min_ratio'   => 0.50,
                'max_ratio'   => 0.80,
                'min_width'   => 540,
                'min_height'  => 960,
            ),
            'youtube' => array(
                'label'       => 'YouTube',
                'ideal_label' => '16:9 (1280×720px)',
                'ideal_ratio' => 1.778,
                'min_ratio'   => 1.60,
                'max_ratio'   => 1.95,
                'min_width'   => 640,
                'min_height'  => 360,
            ),
            'youtube_communities' => array(
                'label'       => 'YouTube Posts',
                'ideal_label' => '1:1 (1080×1080px) έως 5:2',
                'ideal_ratio' => 1.0,
                'min_ratio'   => 0.40,
                'max_ratio'   => 2.50,
                'min_width'   => 400,
                'min_height'  => 400,
            ),
            'reddit' => array(
                'label'       => 'Reddit OG',
                'ideal_label' => '1.91:1 (1200×630px) ή 4:3',
                'ideal_ratio' => 1.91,
                'min_ratio'   => 0.80,
                'max_ratio'   => 2.20,
                'min_width'   => 600,
                'min_height'  => 315,
            ),
            'threads' => array(
                'label'       => 'Threads',
                'ideal_label' => '1:1 ή 4:5',
                'ideal_ratio' => 1.0,
                'min_ratio'   => 0.75,
                'max_ratio'   => 2.0,
                'min_width'   => 600,
                'min_height'  => 600,
            ),
            'bluesky' => array(
                'label'       => 'Bluesky',
                'ideal_label' => '1.91:1 ή 16:9',
                'ideal_ratio' => 1.778,
                'min_ratio'   => 0.75,
                'max_ratio'   => 2.20,
                'min_width'   => 600,
                'min_height'  => 315,
            ),
            'mastodon' => array(
                'label'       => 'Mastodon',
                'ideal_label' => '16:9 ή 1.91:1',
                'ideal_ratio' => 1.778,
                'min_ratio'   => 0.75,
                'max_ratio'   => 2.20,
                'min_width'   => 600,
                'min_height'  => 315,
            ),
        );
    }

    /**
     * Hook frontend `<head>` rendering safely (zero DB queries on homepage / non-singular views).
     */
    public static function init(): void {
        if (!function_exists('add_action')) {
            return;
        }
        add_action('wp_head', array(__CLASS__, 'maybe_render_head_tags'), 5);
    }

    /**
     * Output OpenGraph, Twitter Card, and Extended Niche social metadata on singular public posts.
     * Automatically yields `og:*` & `twitter:*` when Yoast, Rank Math, or SEOPress is active.
     */
    public static function maybe_render_head_tags(): void {
        if (!function_exists('is_singular') || !is_singular()) {
            return;
        }

        // Enabled only when smo_social_enable_meta_engine is truthy (opt-in or Settings toggle; default false until configured or true with zero smo_* table queries)
        if (!filter_var(get_option('smo_social_enable_meta_engine', false), FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        $post = get_queried_object();
        if (!($post instanceof \WP_Post) || $post->post_status !== 'publish' || !empty($post->post_password)) {
            return;
        }

        $conflict_scan = ConflictChecker::scan();
        $render_primary_og = !empty($conflict_scan['smo_renders_og']);

        $meta = self::build_post_social_metadata($post);

        echo "\n<!-- SMO Social Metadata Engine -->\n";

        if ($render_primary_og) {
            self::echo_meta('property', 'og:type', $meta['og_type']);
            self::echo_meta('property', 'og:title', $meta['title']);
            self::echo_meta('property', 'og:description', $meta['description']);
            self::echo_meta('property', 'og:url', $meta['url']);
            self::echo_meta('property', 'og:site_name', $meta['site_name']);
            self::echo_meta('property', 'og:locale', $meta['locale']);

            if ($meta['image'] !== '') {
                self::echo_meta('property', 'og:image', $meta['image']);
                if ($meta['image_width'] > 0 && $meta['image_height'] > 0) {
                    self::echo_meta('property', 'og:image:width', (string) $meta['image_width']);
                    self::echo_meta('property', 'og:image:height', (string) $meta['image_height']);
                }
                if ($meta['image_alt'] !== '') {
                    self::echo_meta('property', 'og:image:alt', $meta['image_alt']);
                }
            }

            // Twitter / X Card metadata
            self::echo_meta('name', 'twitter:card', $meta['twitter_card']);
            self::echo_meta('name', 'twitter:title', $meta['title']);
            self::echo_meta('name', 'twitter:description', $meta['description']);
            if ($meta['image'] !== '') {
                self::echo_meta('name', 'twitter:image', $meta['image']);
            }
            if ($meta['twitter_site'] !== '') {
                self::echo_meta('name', 'twitter:site', $meta['twitter_site']);
            }
        }

        // Extended Niche Platform Metadata (Mastodon / Fediverse, Pinterest Rich Pin article dates)
        if ($meta['fediverse_creator'] !== '') {
            self::echo_meta('name', 'fediverse:creator', $meta['fediverse_creator']);
        }
        if ($render_primary_og && $meta['published_iso'] !== '') {
            self::echo_meta('property', 'article:published_time', $meta['published_iso']);
            self::echo_meta('property', 'article:modified_time', $meta['modified_iso']);
        }
        if ($meta['pinterest_nopin']) {
            self::echo_meta('name', 'pinterest', 'nopin');
        }

        echo "<!-- /SMO Social Metadata Engine -->\n";
    }

    /**
     * Build cached social metadata array for a WP_Post.
     *
     * @param \WP_Post $post WordPress post.
     * @return array<string, mixed>
     */
    public static function build_post_social_metadata(\WP_Post $post): array {
        $cache_key = 'post_social_meta:' . $post->ID . ':' . $post->post_modified_gmt;
        if (class_exists('\SMO_Social\Core\PreviewMetadataCache')) {
            $cached = \SMO_Social\Core\PreviewMetadataCache::get($cache_key);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $title = wp_strip_all_tags((string) get_the_title($post));
        $raw_desc = $post->post_excerpt !== '' ? $post->post_excerpt : wp_trim_words(wp_strip_all_tags(strip_shortcodes($post->post_content)), 32);
        $description = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags((string) $raw_desc)));
        $url = (string) get_permalink($post);

        $image = '';
        $width = 0;
        $height = 0;
        $alt = '';

        $thumb_id = function_exists('get_post_thumbnail_id') ? (int) get_post_thumbnail_id($post->ID) : 0;
        if ($thumb_id > 0 && function_exists('wp_get_attachment_image_src')) {
            $src = wp_get_attachment_image_src($thumb_id, 'full');
            if (is_array($src)) {
                $image = (string) $src[0];
                $width = (int) $src[1];
                $height = (int) $src[2];
            }
            $alt = (string) get_post_meta($thumb_id, '_wp_attachment_image_alt', true);
        }

        $fediverse = trim((string) get_option('smo_social_fediverse_creator', ''));
        $twitter_site = trim((string) get_option('smo_social_twitter_handle', ''));
        if ($twitter_site !== '' && strpos($twitter_site, '@') !== 0) {
            $twitter_site = '@' . $twitter_site;
        }

        $meta = array(
            'og_type'           => $post->post_type === 'page' ? 'website' : 'article',
            'title'             => $title,
            'description'       => $description,
            'url'               => $url,
            'site_name'         => (string) get_bloginfo('name'),
            'locale'            => function_exists('get_locale') ? (string) get_locale() : 'en_US',
            'image'             => $image,
            'image_width'       => $width,
            'image_height'      => $height,
            'image_alt'         => $alt !== '' ? $alt : $title,
            'twitter_card'      => $image !== '' ? 'summary_large_image' : 'summary',
            'twitter_site'      => $twitter_site,
            'fediverse_creator' => $fediverse,
            'published_iso'     => function_exists('get_the_date') ? (string) get_the_date('c', $post) : '',
            'modified_iso'      => function_exists('get_the_modified_date') ? (string) get_the_modified_date('c', $post) : '',
            'pinterest_nopin'   => false,
        );

        if (class_exists('\SMO_Social\Core\PreviewMetadataCache')) {
            \SMO_Social\Core\PreviewMetadataCache::set($cache_key, $meta);
        }

        return $meta;
    }

    /**
     * Real-time Image & OpenGraph Ratio Linter across target platforms.
     *
     * @param int      $width     Image width in pixels.
     * @param int      $height    Image height in pixels.
     * @param string[] $platforms Platform slugs to lint against.
     * @return array<int, array{platform: string, severity: string, code: string, message: string}>
     */
    public static function lint_image_dimensions(int $width, int $height, array $platforms): array {
        $warnings = array();
        if ($width <= 0 || $height <= 0 || empty($platforms)) {
            return $warnings;
        }

        $ratio = round($width / $height, 2);
        $specs = self::get_platform_image_specs();

        foreach ($platforms as $raw_slug) {
            $slug = sanitize_key((string) $raw_slug);
            if (!isset($specs[$slug])) {
                continue;
            }
            $spec = $specs[$slug];

            if ($ratio < $spec['min_ratio'] || $ratio > $spec['max_ratio']) {
                if ($slug === 'pinterest') {
                    $msg = sprintf(
                        __('Η εικόνα σου δεν πληροί το OG ratio για Pinterest (τρέχον %1$d×%2$dpx / %3$s:1 — συνιστώμενο κάθετο %4$s).', 'smo-social'),
                        $width,
                        $height,
                        number_format($ratio, 2),
                        $spec['ideal_label']
                    );
                } else {
                    $msg = sprintf(
                        __('Η εικόνα σου δεν πληροί το OG ratio για %1$s (τρέχον %2$d×%3$dpx / %4$s:1 — ιδανικό %5$s).', 'smo-social'),
                        $spec['label'],
                        $width,
                        $height,
                        number_format($ratio, 2),
                        $spec['ideal_label']
                    );
                }

                $warnings[] = array(
                    'platform' => $slug,
                    'severity' => 'warning',
                    'code'     => 'og_ratio_mismatch',
                    'message'  => $msg,
                );
            } elseif ($width < $spec['min_width'] || $height < $spec['min_height']) {
                $warnings[] = array(
                    'platform' => $slug,
                    'severity' => 'info',
                    'code'     => 'low_image_resolution',
                    'message'  => sprintf(
                        __('Χαμηλή ανάλυση εικόνας για %1$s (%2$d×%3$dpx — ελάχιστο προτεινόμενο %4$d×%5$dpx).', 'smo-social'),
                        $spec['label'],
                        $width,
                        $height,
                        $spec['min_width'],
                        $spec['min_height']
                    ),
                );
            }
        }

        return $warnings;
    }

    private static function echo_meta(string $attr_name, string $key, string $content): void {
        if ($content === '') {
            return;
        }
        $value = (strpos($key, ':url') !== false || strpos($key, ':image') !== false && strpos($key, ':width') === false && strpos($key, ':height') === false && strpos($key, ':alt') === false)
            ? esc_url($content)
            : esc_attr($content);

        if ($value === '') {
            return;
        }
        echo '<meta ' . $attr_name . '="' . esc_attr($key) . '" content="' . $value . '" />' . "\n";
    }
}
