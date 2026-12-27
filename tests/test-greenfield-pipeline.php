<?php
// Offline tests for the new Greenfield SMO-Social Pipeline
// Can be executed directly via CLI: php tests/test-greenfield-pipeline.php

require_once dirname(__DIR__) . '/includes/greenfield/Pipeline.php';

use SMOSocial\Greenfield\FileDeduplicator;
use SMOSocial\Greenfield\MockAdapter;
use SMOSocial\Greenfield\Pipeline;

$stateFile = __DIR__ . '/test_state.json';
if (file_exists($stateFile)) {
    unlink($stateFile);
}

echo "Starting Greenfield Pipeline Offline Tests...\n";

// 1. Setup Data
$deduplicator = new FileDeduplicator($stateFile);
$facebookAdapter = new MockAdapter('facebook', false); // Succeeds
$twitterAdapter = new MockAdapter('twitter', true);    // Fails (throws Exception)
$adapters = [$facebookAdapter, $twitterAdapter];

$queue = [
    ['id' => '101', 'title' => 'Test Post 1'],
    ['id' => '102', 'title' => 'Test Post 2']
];

// 2. Test Dry-Run Mode
echo "\n--- Testing Dry-Run Mode ---\n";
$dryPipeline = new Pipeline($adapters, $deduplicator, true, 3);
$dryPipeline->processQueue($queue);

$errors = 0;
if ($deduplicator->isPublished('101', 'facebook')) {
    echo "ERROR: Dry-run should not mark items as published!\n";
    $errors++;
}
if ($facebookAdapter->callCount > 0) {
    echo "ERROR: Dry-run should not call the actual adapter post method!\n";
    $errors++;
}
if ($errors === 0) echo "Dry-Run tests passed.\n";

// 3. Test Actual Execution with Retries
echo "\n--- Testing Live Execution & Retries ---\n";
$pipeline = new Pipeline($adapters, $deduplicator, false, 3);
$pipeline->processQueue($queue);

if (!$deduplicator->isPublished('101', 'facebook') || !$deduplicator->isPublished('102', 'facebook')) {
    echo "ERROR: Facebook posts should be marked as published.\n";
    $errors++;
}

if ($deduplicator->isPublished('101', 'twitter') || $deduplicator->isPublished('102', 'twitter')) {
    echo "ERROR: Twitter posts failed and should NOT be marked as published.\n";
    $errors++;
}

// Check retries (2 items in queue * 3 retries each = 6 calls to twitter)
if ($twitterAdapter->callCount !== 6) {
    echo "ERROR: Twitter adapter should have been called exactly 6 times due to retries. Got: {$twitterAdapter->callCount}\n";
    $errors++;
}

// 4. Test Deduplication (Idempotency)
echo "\n--- Testing Deduplication ---\n";
$facebookAdapter->callCount = 0; // Reset
$pipeline->processQueue([['id' => '101', 'title' => 'Test Post 1']]);
if ($facebookAdapter->callCount > 0) {
    echo "ERROR: Adapter should not be called again for an already published post.\n";
    $errors++;
}

// Cleanup
if (file_exists($stateFile)) {
    unlink($stateFile);
}

// Final Result
echo "\n=================================\n";
if ($errors === 0) {
    echo "SUCCESS: All offline tests passed successfully!\n";
    exit(0);
} else {
    echo "FAILED: Found {$errors} errors during testing.\n";
    exit(1);
}
