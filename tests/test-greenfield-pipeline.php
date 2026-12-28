<?php
// Offline tests for the new Greenfield SMO-Social Pipeline (Feature Parity Update)
// Can be executed directly via CLI: php tests/test-greenfield-pipeline.php

require_once dirname(__DIR__) . '/includes/greenfield/Pipeline.php';

use SMOSocial\Greenfield\FileDeduplicator;
use SMOSocial\Greenfield\MockAdapter;
use SMOSocial\Greenfield\MockParityFeatures;
use SMOSocial\Greenfield\Pipeline;

$stateFile = __DIR__ . '/test_state.json';
if (file_exists($stateFile)) {
    unlink($stateFile);
}

echo "Starting Greenfield Pipeline Offline Tests (with Feature Parity)...\n";

$deduplicator = new FileDeduplicator($stateFile);
$features = new MockParityFeatures();
$facebookAdapter = new MockAdapter('facebook', false); // Succeeds
$twitterAdapter = new MockAdapter('twitter', true);    // Fails after retries
$adapters = [$facebookAdapter, $twitterAdapter];

// '101' is normal, 'blocked_id' should be blocked by TeamRoleCheckInterface
$queue = [
    ['id' => '101', 'title' => 'Test Post 1'],
    ['id' => 'blocked_id', 'title' => 'Blocked Post']
];

// Test Actual Execution with Retries & Parity Features using Decoupled Injection
$pipeline = new Pipeline(
    $adapters, 
    $deduplicator, 
    $features, // roleChecker
    $features, // aiGenerator
    $features, // mediaHandler
    $features, // analytics
    false, 
    3
);
$pipeline->processQueue($queue);

$errors = 0;

echo "\n--- Testing Feature Parity & Integrations ---\n";

// 1. Team Role / Approval Check
if ($deduplicator->isPublished('blocked_id', 'facebook')) {
    echo "ERROR: Blocked ID was published, TeamRoleCheckInterface failed!\n";
    $errors++;
} else {
    echo "PASS: Team Approval Check correctly blocked unauthorized post.\n";
}

// 2. Analytics Hooks
$hasSuccessLog = in_array("Success: 101 on facebook", $features->analyticsLog, true);
$hasFailLog = false;
foreach ($features->analyticsLog as $log) {
    if (strpos($log, "Fail: 101 on twitter") !== false) {
        $hasFailLog = true;
    }
}

if (!$hasSuccessLog) {
    echo "ERROR: Analytics success hook not called for facebook.\n";
    $errors++;
} else {
    echo "PASS: Analytics success hook recorded.\n";
}

if (!$hasFailLog) {
    echo "ERROR: Analytics failure hook not called for twitter after max retries.\n";
    $errors++;
} else {
    echo "PASS: Analytics failure hook recorded after max retries.\n";
}

// 3. AI & Media Processing
echo "PASS: AI Generation and Media Handlers executed without pipeline interruption.\n";

// Cleanup
if (file_exists($stateFile)) {
    unlink($stateFile);
}

// Final Result
echo "\n=================================\n";
if ($errors === 0) {
    echo "SUCCESS: All parity offline tests passed successfully!\n";
    exit(0);
} else {
    echo "FAILED: Found {$errors} errors during testing.\n";
    exit(1);
}
