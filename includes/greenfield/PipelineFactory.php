<?php
declare(strict_types=1);

namespace SMOSocial\Greenfield;

use SMOSocial\Greenfield\Adapters\LegacyAIAdapter;
use SMOSocial\Greenfield\Adapters\LegacyAnalyticsAdapter;
use SMOSocial\Greenfield\Adapters\LegacyRoleCheckAdapter;
use SMOSocial\Greenfield\Adapters\LegacyPlatformAdapter;
use SMOSocial\Greenfield\Adapters\WPMediaHandlerAdapter;
use SMO_Social\AI\ContentGenerator;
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
        // Instantiate legacy classes. In a real environment, this might use a DI container.
        $aiGenerator = class_exists(ContentGenerator::class) ? new ContentGenerator() : null;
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
            3      // maxRetries
        );
    }
}
