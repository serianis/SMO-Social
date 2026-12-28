<?php
declare(strict_types=1);

namespace SMOSocial\Greenfield;

use SMOSocial\Greenfield\Adapters\LegacyAIAdapter;
use SMOSocial\Greenfield\Adapters\LegacyAnalyticsAdapter;
use SMOSocial\Greenfield\Adapters\LegacyRoleCheckAdapter;
use SMOSocial\Greenfield\Adapters\LegacyPlatformAdapter;
use SMOSocial\Greenfield\Adapters\WPMediaHandlerAdapter;
use SMO_Social\AI\CacheManager;
use SMO_Social\AI\ContentGenerator;
use SMO_Social\AI\Models\UniversalManager;
use SMO_Social\Analytics\Collector;
use SMO_Social\Team\RoleManager;

/**
 * PipelineFactory
 *
 * Construct the Greenfield Pipeline using actual production adapters.
 * Dependency Injection happens here to decouple the pipeline core from WP specifics.
 */
class PipelineFactory {
    /**
     * @param array $legacyDrivers Array of SMO_Social\Platforms\Platform instances
     */
    public static function createPipeline(array $legacyDrivers = []): Pipeline {
        // ContentGenerator requires a provider manager and a cache manager.
        $aiGenerator = null;
        if (class_exists(ContentGenerator::class) && class_exists(UniversalManager::class) && class_exists(CacheManager::class)) {
            $providerId = 'openai';
            if (function_exists('get_option')) {
                $configured = get_option('smo_social_ai_provider', $providerId);
                if (is_string($configured) && $configured !== '') {
                    $providerId = $configured;
                }
            }
            if (function_exists('apply_filters')) {
                $filtered = apply_filters('smo_social_ai_provider', $providerId);
                if (is_string($filtered) && $filtered !== '') {
                    $providerId = $filtered;
                }
            }
            $aiGenerator = new ContentGenerator(new UniversalManager($providerId), new CacheManager());
        }
        $collector = class_exists(Collector::class) ? new Collector() : null;
        $roleManager = class_exists(RoleManager::class) ? new RoleManager() : null;

        $adapters = [];
        foreach ($legacyDrivers as $driver) {
            $adapters[] = new LegacyPlatformAdapter($driver);
        }

        $stateFile = defined('WP_CONTENT_DIR')
            ? WP_CONTENT_DIR . '/uploads/smo_greenfield_state.json'
            : sys_get_temp_dir() . '/smo_greenfield_state.json';
        $deduplicator = new FileDeduplicator($stateFile);

        return new Pipeline(
            $adapters,
            $deduplicator,
            $roleManager ? new LegacyRoleCheckAdapter($roleManager) : null,
            $aiGenerator ? new LegacyAIAdapter($aiGenerator) : null,
            new WPMediaHandlerAdapter(),
            $collector ? new LegacyAnalyticsAdapter($collector) : null,
            false, // dryRun (could be mapped to a setting)
            3 // maxRetries
        );
    }
}
