<?php
/**
 * Built-in SEO Plugin Conflict Checker (Yoast SEO, Rank Math, SEOPress, AIOSEO, TSF)
 *
 * Detects active SEO plugins that generate OpenGraph (`og:*`) and Twitter Card (`twitter:*`)
 * metadata, automatically prevents duplicate `<meta>` tag collisions on the frontend,
 * and surfaces actionable conflict diagnostics in SMO Social Settings & Tools.
 *
 * @package SMO_Social
 * @subpackage SEO
 * @license GPL-3.0-or-later
 */

namespace SMO_Social\SEO;

if (!defined('ABSPATH')) {
    exit;
}

class ConflictChecker {

    /**
     * Register AJAX diagnostics endpoint.
     */
    public static function init(): void {
        if (function_exists('add_action')) {
            add_action('wp_ajax_smo_check_seo_conflicts', array(__CLASS__, 'ajax_check_conflicts'));
        }
    }

    /**
     * Scan the active WordPress environment for SEO plugins & OpenGraph/Twitter Card collisions.
     *
     * @return array<string, mixed>
     */
    public static function scan(): array {
        $active_plugins = self::get_active_plugin_basenames();
        $detected = array();

        // 1. Yoast SEO (Free & Premium)
        $yoast_active = defined('WPSEO_VERSION')
            || class_exists('WPSEO_Options')
            || self::has_plugin($active_plugins, array('wordpress-seo/wp-seo.php', 'wordpress-seo-premium/wp-seo-premium.php'));

        if ($yoast_active) {
            $yoast_social = function_exists('get_option') ? get_option('wpseo_social', array()) : array();
            $og_on = !is_array($yoast_social) || !array_key_exists('opengraph', $yoast_social) || !empty($yoast_social['opengraph']);
            $tw_on = !is_array($yoast_social) || !array_key_exists('twitter', $yoast_social) || !empty($yoast_social['twitter']);

            $detected[] = array(
                'slug'           => 'yoast',
                'name'           => 'Yoast SEO',
                'version'        => defined('WPSEO_VERSION') ? (string) WPSEO_VERSION : 'active',
                'opengraph'      => $og_on,
                'twitter_cards'  => $tw_on,
                'conflict_level' => ($og_on || $tw_on) ? 'auto_resolved' : 'none',
                'message'        => ($og_on || $tw_on)
                    ? __('Yoast SEO outputs OpenGraph/Twitter tags. SMO Social automatically yields frontend og:*/twitter:* output to prevent duplicate meta tags.', 'smo-social')
                    : __('Yoast SEO is active with social tags disabled; SMO Social can safely render social metadata.', 'smo-social'),
            );
        }

        // 2. Rank Math SEO
        $rankmath_active = defined('RANK_MATH_VERSION')
            || class_exists('RankMath')
            || self::has_plugin($active_plugins, array('seo-by-rank-math/rank-math.php', 'seo-by-rank-math-pro/rank-math-pro.php'));

        if ($rankmath_active) {
            $detected[] = array(
                'slug'           => 'rankmath',
                'name'           => 'Rank Math SEO',
                'version'        => defined('RANK_MATH_VERSION') ? (string) RANK_MATH_VERSION : 'active',
                'opengraph'      => true,
                'twitter_cards'  => true,
                'conflict_level' => 'auto_resolved',
                'message'        => __('Rank Math manages OpenGraph & Twitter Cards in wp_head. SMO Social automatically disables duplicate frontend meta tag injection while keeping composer previews & OG ratio linting active.', 'smo-social'),
            );
        }

        // 3. SEOPress
        $seopress_active = defined('SEOPRESS_VERSION')
            || function_exists('seopress_get_service')
            || self::has_plugin($active_plugins, array('wp-seopress/seopress.php', 'wp-seopress-pro/seopress-pro.php'));

        if ($seopress_active) {
            $sp_social = function_exists('get_option') ? get_option('seopress_social_option_name', array()) : array();
            $og_on = !is_array($sp_social) || empty($sp_social) || !empty($sp_social['seopress_social_facebook_og']);
            $tw_on = !is_array($sp_social) || empty($sp_social) || !empty($sp_social['seopress_social_twitter_card']);

            $detected[] = array(
                'slug'           => 'seopress',
                'name'           => 'SEOPress',
                'version'        => defined('SEOPRESS_VERSION') ? (string) SEOPRESS_VERSION : 'active',
                'opengraph'      => $og_on,
                'twitter_cards'  => $tw_on,
                'conflict_level' => ($og_on || $tw_on) ? 'auto_resolved' : 'none',
                'message'        => ($og_on || $tw_on)
                    ? __('SEOPress social metadata is active. SMO Social automatically yields frontend og:*/twitter:* tags and adds only non-conflicting extended niche tags if enabled.', 'smo-social')
                    : __('SEOPress is active with social meta off; SMO Social metadata engine can render tags safely.', 'smo-social'),
            );
        }

        // 4. All in One SEO / The SEO Framework (bonus safety checks)
        if (defined('AIOSEO_VERSION') || self::has_plugin($active_plugins, array('all-in-one-seo-pack/all_in_one_seo_pack.php'))) {
            $detected[] = array(
                'slug'           => 'aioseo',
                'name'           => 'All in One SEO',
                'version'        => defined('AIOSEO_VERSION') ? (string) AIOSEO_VERSION : 'active',
                'opengraph'      => true,
                'twitter_cards'  => true,
                'conflict_level' => 'auto_resolved',
                'message'        => __('All in One SEO detected. SMO Social yields duplicate OpenGraph/Twitter tags automatically.', 'smo-social'),
            );
        }

        if (defined('THE_SEO_FRAMEWORK_VERSION') || self::has_plugin($active_plugins, array('autodescription/autodescription.php'))) {
            $detected[] = array(
                'slug'           => 'tsf',
                'name'           => 'The SEO Framework',
                'version'        => defined('THE_SEO_FRAMEWORK_VERSION') ? (string) THE_SEO_FRAMEWORK_VERSION : 'active',
                'opengraph'      => true,
                'twitter_cards'  => true,
                'conflict_level' => 'auto_resolved',
                'message'        => __('The SEO Framework detected. SMO Social yields duplicate OpenGraph/Twitter tags automatically.', 'smo-social'),
            );
        }

        $og_owners = array_filter($detected, function ($p) {
            return !empty($p['opengraph']) || !empty($p['twitter_cards']);
        });

        $multiple_seo_warning = count($og_owners) > 1
            ? sprintf(
                __('Warning: %d SEO plugins with active OpenGraph/Twitter output are enabled simultaneously (%s). Disable duplicate social modules in all but one SEO plugin.', 'smo-social'),
                count($og_owners),
                implode(', ', array_column($og_owners, 'name'))
            )
            : '';

        $smo_meta_enabled = function_exists('get_option') ? (bool) get_option('smo_social_enable_meta_engine', true) : true;
        $force_override   = function_exists('get_option') ? (bool) get_option('smo_social_force_meta_tags', false) : false;
        $smo_renders_og   = $smo_meta_enabled && (empty($og_owners) || $force_override);

        return array(
            'detected_plugins'      => $detected,
            'has_seo_og_owner'      => !empty($og_owners),
            'multiple_seo_conflict' => count($og_owners) > 1,
            'multiple_seo_warning'  => $multiple_seo_warning,
            'smo_meta_enabled'      => $smo_meta_enabled,
            'smo_renders_og'        => $smo_renders_og,
            'smo_renders_extended'  => $smo_meta_enabled,
            'status_summary'        => empty($detected)
                ? __('No external SEO plugin conflict detected — SMO Social Metadata Engine handles OpenGraph, Twitter Cards & Extended Niche tags cleanly.', 'smo-social')
                : ($multiple_seo_warning !== ''
                    ? $multiple_seo_warning
                    : sprintf(
                        __('Compatible with %s — SMO Social automatically avoids duplicate OpenGraph/Twitter tags.', 'smo-social'),
                        implode(', ', array_column($detected, 'name'))
                    )),
        );
    }

    /**
     * Whether SMO Social should output primary `og:*` and `twitter:*` tags in `wp_head`.
     */
    public static function should_render_primary_social_meta(): bool {
        $report = self::scan();
        return !empty($report['smo_renders_og']);
    }

    /**
     * AJAX endpoint: run live conflict scan.
     */
    public static function ajax_check_conflicts(): void {
        $nonce = isset($_REQUEST['nonce']) ? sanitize_text_field(wp_unslash($_REQUEST['nonce'])) : '';
        $valid = wp_verify_nonce($nonce, 'smo_social_nonce')
            || wp_verify_nonce($nonce, 'smo_content_import_enhanced');

        if (!$valid || !current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Unauthorized request.', 'smo-social')), 403);
        } else {
            wp_send_json_success(self::scan());
        }
    }

    /**
     * Retrieve active single-site and network-activated plugin basenames.
     *
     * @return string[]
     */
    private static function get_active_plugin_basenames(): array {
        if (!function_exists('get_option')) {
            return array();
        }
        $active = get_option('active_plugins', array());
        $list = is_array($active) ? $active : array();

        if (function_exists('is_multisite') && is_multisite() && function_exists('get_site_option')) {
            $network = get_site_option('active_sitewide_plugins', array());
            if (is_array($network)) {
                $list = array_merge($list, array_keys($network));
            }
        }
        return array_values(array_unique(array_map('strval', $list)));
    }

    private static function has_plugin(array $active, array $candidates): bool {
        foreach ($candidates as $candidate) {
            if (in_array($candidate, $active, true)) {
                return true;
            }
        }
        return false;
    }
}
