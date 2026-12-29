<?php
declare(strict_types=1);

namespace SMOSocial\Greenfield\Adapters;

use SMOSocial\Greenfield\AnalyticsHookInterface;
use SMO_Social\Analytics\Collector;
use RuntimeException;
use Throwable;

class LegacyAnalyticsAdapter implements AnalyticsHookInterface {
    private Collector $collector;

    public function __construct(Collector $collector) {
        $this->collector = $collector;
    }

    public function recordSuccess(string $postId, string $platform): void {
        try {
            // Το legacy Collector αναμένει ($post_id, $platforms, $platform_results)
            $platform_results = [
                $platform => [
                    'success' => true,
                    'platform_data' => []
                ]
            ];
            
            $this->collector->collect_post_data((int)$postId, [$platform], $platform_results);
        } catch (Throwable $e) {
            throw new RuntimeException("Analytics success hook failed: " . htmlspecialchars($e->getMessage()), 0, $e);
        }
    }

    public function recordFailure(string $postId, string $platform, string $error): void {
        try {
            $platform_results = [
                $platform => [
                    'success' => false,
                    'error' => $error
                ]
            ];
            
            $this->collector->collect_post_data((int)$postId, [$platform], $platform_results);
        } catch (Throwable $e) {
            throw new RuntimeException("Analytics failure hook failed: " . htmlspecialchars($e->getMessage()), 0, $e);
        }
    }
}
