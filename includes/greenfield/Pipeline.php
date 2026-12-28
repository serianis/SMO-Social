<?php
declare(strict_types=1);

namespace SMOSocial\Greenfield;

use Exception;
use Throwable;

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
    private string $stateFile;
    private array $state;

    public function __construct(string $stateFile = 'state.json') {
        $this->stateFile = $stateFile;
        $this->state = $this->loadState();
    }

    private function loadState(): array {
        if (file_exists($this->stateFile)) {
            $content = file_get_contents($this->stateFile);
            if ($content !== false) {
                $decoded = json_decode($content, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    return $decoded;
                }
            }
        }
        return [];
    }

    private function saveState(): void {
        $dir = dirname($this->stateFile);
        if ($dir && !is_dir($dir)) {
            if (!mkdir($dir, 0777, true) && !is_dir($dir)) {
                throw new \RuntimeException(sprintf('Directory "%s" was not created', $dir));
            }
        }
        $result = file_put_contents($this->stateFile, json_encode($this->state, JSON_PRETTY_PRINT));
        if ($result === false) {
            throw new \RuntimeException("Failed to write state to file: {$this->stateFile}");
        }
    }

    public function isPublished(string $postId, string $platform): bool {
        return isset($this->state[$postId]) && in_array($platform, $this->state[$postId], true);
    }

    public function markPublished(string $postId, string $platform): void {
        if (!isset($this->state[$postId])) {
            $this->state[$postId] = [];
        }
        if (!in_array($platform, $this->state[$postId], true)) {
            $this->state[$postId][] = $platform;
            $this->saveState();
        }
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
    private string $name;
    private bool $shouldFail;
    public int $callCount = 0;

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
            throw new \RuntimeException("5xx Server Error from {$this->name} API");
        }
        return true;
    }
}

/**
 * Mock implementation of parity features for testing
 */
class MockParityFeatures implements AIGeneratorInterface, AnalyticsHookInterface, MediaHandlerInterface, TeamRoleCheckInterface {
    public array $analyticsLog = [];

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
    /** @var PlatformAdapterInterface[] */
    private array $adapters;
    private DeduplicatorInterface $deduplicator;
    private ?TeamRoleCheckInterface $roleChecker;
    private ?AIGeneratorInterface $aiGenerator;
    private ?MediaHandlerInterface $mediaHandler;
    private ?AnalyticsHookInterface $analytics;
    private bool $dryRun;
    private int $maxRetries;
    public array $logs = [];

    public function __construct(
        array $adapters, 
        DeduplicatorInterface $deduplicator, 
        ?TeamRoleCheckInterface $roleChecker = null,
        ?AIGeneratorInterface $aiGenerator = null,
        ?MediaHandlerInterface $mediaHandler = null,
        ?AnalyticsHookInterface $analytics = null,
        bool $dryRun = false, 
        int $maxRetries = 3
    ) {
        $this->adapters = [];
        foreach ($adapters as $adapter) {
            if ($adapter instanceof PlatformAdapterInterface) {
                $this->adapters[] = $adapter;
            } else {
                throw new \InvalidArgumentException("All adapters must implement PlatformAdapterInterface");
            }
        }
        $this->deduplicator = $deduplicator;
        $this->roleChecker = $roleChecker;
        $this->aiGenerator = $aiGenerator;
        $this->mediaHandler = $mediaHandler;
        $this->analytics = $analytics;
        $this->dryRun = $dryRun;
        $this->maxRetries = max(1, $maxRetries);
    }

    private function log(string $message): void {
        $this->logs[] = $message;
    }

    public function processQueue(array $queue): void {
        foreach ($queue as $item) {
            $postId = (string)($item['id'] ?? '');
            if ($postId === '') {
                $this->log("Skipping item without ID.");
                continue;
            }

            // 1. Team Approval Check
            if ($this->roleChecker !== null && !$this->roleChecker->isApproved($postId)) {
                $this->log("Item {$postId} is not approved by team. Skipping.");
                continue;
            }

            // 2. AI Enhancement
            if ($this->aiGenerator !== null) {
                $item = $this->aiGenerator->enhancePayload($item);
            }

            // 3. Media Processing
            if ($this->mediaHandler !== null) {
                $item = $this->mediaHandler->processMedia($item);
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
                            if ($this->analytics !== null) {
                                $this->analytics->recordSuccess($postId, $platform);
                            }
                            $this->log("Success: {$postId} on {$platform}.");
                            break;
                        }
                    } catch (Throwable $e) {
                        $this->log("Attempt {$attempt} failed for {$platform}: " . $e->getMessage());
                        if ($attempt === $this->maxRetries && $this->analytics !== null) {
                            $this->analytics->recordFailure($postId, $platform, $e->getMessage());
                        }
                    }
                }
            }
        }
    }
}
