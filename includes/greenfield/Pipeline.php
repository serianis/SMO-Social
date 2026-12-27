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
 * File-based Deduplicator for offline testing and scaffolding.
 * In a real WP environment, this would be a DatabaseDeduplicator.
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
 * Core Pipeline for handling the queue
 */
class Pipeline {
    private $adapters;
    private $deduplicator;
    private $dryRun;
    private $maxRetries;
    public $logs = [];

    public function __construct(array $adapters, DeduplicatorInterface $deduplicator, bool $dryRun = false, int $maxRetries = 3) {
        $this->adapters = $adapters;
        $this->deduplicator = $deduplicator;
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

            foreach ($this->adapters as $adapter) {
                $platform = $adapter->getName();

                if ($this->deduplicator->isPublished($postId, $platform)) {
                    $this->log("Skipping {$postId} for {$platform} (already published).");
                    continue;
                }

                if ($this->dryRun) {
                    $this->log("[DRY-RUN] Would post {$postId} to {$platform}.");
                    continue;
                }

                $success = false;
                for ($attempt = 1; $attempt <= $this->maxRetries; $attempt++) {
                    try {
                        $success = $adapter->post($item);
                        if ($success) {
                            $this->deduplicator->markPublished($postId, $platform);
                            $this->log("Success: {$postId} on {$platform}.");
                            break;
                        }
                    } catch (\Exception $e) {
                        $this->log("Attempt {$attempt} failed for {$platform}: " . $e->getMessage());
                        if ($attempt < $this->maxRetries) {
                            // In real environment: sleep(pow(2, $attempt));
                        } else {
                            $this->log("Failed to post {$postId} to {$platform} after {$this->maxRetries} attempts.");
                        }
                    }
                }
            }
        }
    }
}
