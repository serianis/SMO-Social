<?php
declare(strict_types=1);

namespace SMOSocial\Greenfield;

/**
 * GreenfieldBootstrap
 *
 * Entry point integration with existing WordPress plugin.
 * Bound by a feature flag 'smo_enable_greenfield' (default: false).
 */
class GreenfieldBootstrap {
    /**
     * The greenfield pipeline is OFF unless the option holds an
     * explicitly truthy value. String values such as 'false', '0',
     * 'off' and 'no' (as stored by some settings screens / WP-CLI)
     * must not enable it, so do not rely on a plain (bool) cast.
     */
    public static function isEnabled(): bool {
        if (!function_exists('get_option')) {
            return false;
        }
        $value = get_option('smo_enable_greenfield', false);
        if (is_bool($value)) {
            return $value;
        }
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public static function init(): void {
        if (!self::isEnabled()) {
            return;
        }

        // Intercept legacy publishing action
        // Example: hooks into the legacy trigger 'smo_publish_post_to_social'
        add_action('smo_publish_post_to_social', [self::class, 'handlePublishingViaGreenfield'], 10, 2);
    }

    /**
     * @param int $postId
     * @param array $drivers Array of legacy platform drivers requested for this post
     */
    public static function handlePublishingViaGreenfield(int $postId, array $drivers): void {
        $pipeline = PipelineFactory::createPipeline($drivers);

        // Translate WP Post into a Greenfield Queue Item
        $queueItem = [
            'id' => (string)$postId,
            'content' => get_post_field('post_content', $postId),
            'platform' => 'general',
            'type' => 'post'
        ];

        // Process directly via new Pipeline
        $pipeline->processQueue([$queueItem]);
    }
}
