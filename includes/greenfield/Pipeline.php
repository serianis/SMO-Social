<?php
namespace SMOSocial\Greenfield;

/**
 * Interface for deduplication (Idempotency)
 */
interface DeduplicatorInterface {
    public function isPublished(string $postId, string $platform): bool;
    public function markPublished(string $postId, string $platform): void;
}

/**
 * Interfaces for Feature Parity (AI, Analytics, Media, Roles)
 */
interface AIGeneratorInterface {
    public function enhancePayload(array $payload): array;
}

interface AnalyticsHookInterface {
    public function recordSuccess(string $postId, string $platform): void;
    public function recordFailure(string $postId, string $platform, string $error): void;
}

interface MediaHandlerInterface {
    public function processMedia(array $payload): array;
}

interface TeamRoleCheckInterface {
    public function isApproved(string $postId): bool;
}

/**
 * File-based Deduplicator for offline testing and scaffolding.
 */
class FileDeduplicator implements DeduplicatorInterface {
    private $stateFile;
    private $state;

    public function __construct(string $stateFile = 'state.json') {
        $this->stateFile = $stateFile;
        $this->state = $this->loadState();
    }

    private function loadState(): array {
        if (file_exists($this->stateFile)) {
            $content = file_get_contents($this->stateFile);
            return json_decode($content, true) ?: [];
        }
        return [];
    }

    private function saveState(): void {
        $dir = dirname($this->stateFile);
        if ($dir && !is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        file_put_contents($this->stateFile, json_encode($this->state, JSON_PRETTY_PRINT));
    }

    public function isPublished(string $postId, string $platform): bool {
        return isset($this->state[$postId]) && in_array($platform, $this->state[$postId]);
    }

    public function markPublished(string $postId, string $platform): void {
        if (!isset($this->state[$postId])) {
            $this->state[$postId] = [];
        }
        if (!in_array($platform, $this->state[$postId])) {
            $this->state[$postId][] = $platform;
        }
        $this->saveState();
    }
}

/**
 * Interface for Platform Adapters
 */
interface PlatformAdapterInterface {
    public function getName(): string;
    public function post(array $payload): bool;
}

/**
 * Mock Adapter for offline tests
 */
class MockAdapter implements PlatformAdapterInterface {
    private $name;
    private $shouldFail;
    public $callCount = 0;

    public function __construct(string $name, bool $shouldFail = false) {
        $this->name = $name;
        $this->shouldFail = $shouldFail;
    }

    public function getName(): string {
        return $this->name;
    }

    public function post(array $payload): bool {
        $this->callCount++;
        if ($this->shouldFail) {
            throw new \Exception("5xx Server Error from {$this->name} API");
        }
        return true;
    }
}

/**
 * Mock implementation of parity features for testing
 */
class MockParityFeatures implements AIGeneratorInterface, AnalyticsHookInterface, MediaHandlerInterface, TeamRoleCheckInterface {
    public $analyticsLog = [];

    public function enhancePayload(array $payload): array {
        $payload['ai_enhanced'] = true;
        return $payload;
    }
    public function recordSuccess(string $postId, string $platform): void {
        $this->analyticsLog[] = "Success: {$postId} on {$platform}";
    }
    public function recordFailure(string $postId, string $platform, string $error): void {
        $this->analyticsLog[] = "Fail: {$postId} on {$platform} - {$error}";
    }
    public function processMedia(array $payload): array {
        $payload['media_processed'] = true;
        return $payload;
    }
    public function isApproved(string $postId): bool {
        return $postId !== 'blocked_id'; // Mock logic
    }
}

/**
 * Core Pipeline for handling the queue
 */
class Pipeline {
    private $adapters;
    private $deduplicator;
    private $features;
    private $dryRun;
    private $maxRetries;
    public $logs = [];

    public function __construct(
        array $adapters, 
        DeduplicatorInterface $deduplicator, 
        $features = null, 
        bool $dryRun = false, 
        int $maxRetries = 3
    ) {
        $this->adapters = $adapters;
        $this->deduplicator = $deduplicator;
        $this->features = $features;
        $this->dryRun = $dryRun;
        $this->maxRetries = $maxRetries;
    }

    private function log(string $message): void {
        $this->logs[] = $message;
    }

    public function processQueue(array $queue): void {
        foreach ($queue as $item) {
            $postId = $item['id'] ?? null;
            if (!$postId) {
                $this->log("Skipping item without ID.");
                continue;
            }

            // 1. Team Approval Check
            if ($this->features instanceof TeamRoleCheckInterface && !$this->features->isApproved($postId)) {
                $this->log("Item {$postId} is not approved by team. Skipping.");
                continue;
            }

            // 2. AI Enhancement
            if ($this->features instanceof AIGeneratorInterface) {
                $item = $this->features->enhancePayload($item);
            }

            // 3. Media Processing
            if ($this->features instanceof MediaHandlerInterface) {
                $item = $this->features->processMedia($item);
            }

            foreach ($this->adapters as $adapter) {
                $platform = $adapter->getName();

                // 4. Deduplication Check
                if ($this->deduplicator->isPublished($postId, $platform)) {
                    $this->log("Skipping {$postId} for {$platform} (already published).");
                    continue;
                }

                // 5. Dry Run
                if ($this->dryRun) {
                    $this->log("[DRY-RUN] Would post {$postId} to {$platform}.");
                    continue;
                }

                // 6. Execution with Retry
                $success = false;
                for ($attempt = 1; $attempt <= $this->maxRetries; $attempt++) {
                    try {
                        $success = $adapter->post($item);
                        if ($success) {
                            $this->deduplicator->markPublished($postId, $platform);
                            if ($this->features instanceof AnalyticsHookInterface) {
                                $this->features->recordSuccess($postId, $platform);
                            }
                            $this->log("Success: {$postId} on {$platform}.");
                            break;
                        }
                    } catch (\Exception $e) {
                        $this->log("Attempt {$attempt} failed for {$platform}: " . $e->getMessage());
                        if ($attempt == $this->maxRetries && $this->features instanceof AnalyticsHookInterface) {
                            $this->features->recordFailure($postId, $platform, $e->getMessage());
                        }
                    }
                }
            }
        }
    }
}
