<?php
declare(strict_types=1);

namespace SMOSocial\Greenfield;

use Exception;
use Throwable;

interface DeduplicatorInterface {
    public function isPublished(string $postId, string $platform): bool;
    public function markPublished(string $postId, string $platform): void;
}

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

class FileDeduplicator implements DeduplicatorInterface {
    private string $stateFile;
    private array $state;

    public function __construct(string $stateFile = 'state.json') {
        $this->stateFile = $stateFile;
        $this->state = $this->loadState();
    }

    private function loadState(): array {
        if (!file_exists($this->stateFile)) {
            return [];
        }
        $content = file_get_contents($this->stateFile);
        if ($content === false) {
            return [];
        }
        $decoded = json_decode($content, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            return []; // Επαναφορά σε κενό state αντί για corrupt
        }
        return $decoded;
    }

    private function saveState(): void {
        $dir = dirname($this->stateFile);
        if (!is_dir($dir)) {
            // Χρήση 0755 αντί για 0777 για λόγους ασφαλείας
            if (!mkdir($dir, 0755, true) && !is_dir($dir)) {
                throw new \RuntimeException(sprintf('Directory "%s" was not created', htmlspecialchars($dir)));
            }
        }
        
        // Atomic write: write to temp file with flock, then rename
        $tmpFile = $this->stateFile . '.' . uniqid('tmp', true);
        $result = file_put_contents($tmpFile, json_encode($this->state, JSON_PRETTY_PRINT), LOCK_EX);
        if ($result === false) {
            throw new \RuntimeException("Failed to write temporary state file");
        }
        if (!rename($tmpFile, $this->stateFile)) {
            unlink($tmpFile);
            throw new \RuntimeException(htmlspecialchars("Failed to atomically rename temporary state file to {$this->stateFile}"));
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

interface PlatformAdapterInterface {
    public function getName(): string;
    public function post(array $payload): bool;
}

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
            throw new \RuntimeException(htmlspecialchars("5xx Server Error from {$this->name} API"));
        }
        return true;
    }
}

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
        return $postId !== 'blocked_id';
    }
}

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

            try {
                if ($this->roleChecker !== null && !$this->roleChecker->isApproved($postId)) {
                    $this->log("Item {$postId} is not approved by team. Skipping.");
                    continue;
                }

                if ($this->aiGenerator !== null) {
                    $item = $this->aiGenerator->enhancePayload($item);
                }

                if ($this->mediaHandler !== null) {
                    $item = $this->mediaHandler->processMedia($item);
                }
            } catch (Throwable $e) {
                // Εάν σπάσει το AI/Media προ-στάδιο, διακόπτουμε πριν προσπαθήσει να δημοσιεύσει
                $this->log("Pre-processing failed for {$postId}: " . $e->getMessage());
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
                            if ($this->analytics !== null) {
                                try {
                                    $this->analytics->recordSuccess($postId, $platform);
                                } catch (Throwable $e) {
                                    $this->log("Analytics hook failed after success for {$platform}: " . $e->getMessage());
                                }
                            }
                            $this->log("Success: {$postId} on {$platform}.");
                            break;
                        }
                    } catch (Throwable $e) {
                        $this->log("Attempt {$attempt} failed for {$platform}: " . $e->getMessage());
                        if ($attempt === $this->maxRetries && $this->analytics !== null) {
                            try {
                                $this->analytics->recordFailure($postId, $platform, $e->getMessage());
                            } catch (Throwable $e2) {
                                $this->log("Analytics failure hook failed for {$platform}: " . $e2->getMessage());
                            }
                        }
                    }
                }
            }
        }
    }
}
