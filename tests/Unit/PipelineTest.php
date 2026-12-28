<?php
declare(strict_types=1);

namespace SMOSocial\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SMOSocial\Greenfield\Pipeline;
use SMOSocial\Greenfield\FileDeduplicator;
use SMOSocial\Greenfield\PlatformAdapterInterface;
use SMOSocial\Greenfield\TeamRoleCheckInterface;
use SMOSocial\Greenfield\AnalyticsHookInterface;
use SMOSocial\Greenfield\AIGeneratorInterface;
use RuntimeException;

class PipelineTest extends TestCase {
    private string $tempFile;

    protected function setUp(): void {
        // Χρήση προσωρινού αρχείου (temp dir) για αποφυγή interference μεταξύ των tests
        $this->tempFile = sys_get_temp_dir() . '/smo_test_state_' . uniqid('', true) . '.json';
    }

    protected function tearDown(): void {
        if (file_exists($this->tempFile)) {
            unlink($this->tempFile);
        }
    }

    public function testPipelineIdempotencyAndRetries(): void {
        $dedupe = new FileDeduplicator($this->tempFile);
        
        $adapter = $this->createMock(PlatformAdapterInterface::class);
        $adapter->method('getName')->willReturn('twitter');
        // Προσομοίωση αποτυχίας στην 1η προσπάθεια, επιτυχία στη 2η (Retry mechanism)
        $adapter->expects($this->exactly(2))
            ->method('post')
            ->willReturnOnConsecutiveCalls(
                $this->throwException(new RuntimeException('API rate limit')),
                true
            );

        $analytics = $this->createMock(AnalyticsHookInterface::class);
        $analytics->expects($this->once())->method('recordSuccess')->with('123', 'twitter');

        $pipeline = new Pipeline([$adapter], $dedupe, null, null, null, $analytics, false, 3);
        
        $queue = [['id' => '123', 'content' => 'Hello']];
        $pipeline->processQueue($queue);
        
        // Επιβεβαίωση ότι καταγράφηκε ως published μετά την επιτυχία
        $this->assertTrue($dedupe->isPublished('123', 'twitter'));

        // Επόμενη εκτέλεση για το ίδιο job
        $pipeline->processQueue($queue);
        
        // Log 0: Success της 1ης εκτέλεσης (μετά το catch)
        // Log 1: Success Analytics
        // Log 2: "Skipping 123 for twitter (already published)" - Idempotency
        $this->assertStringContainsString('already published', end($pipeline->logs));
    }

    public function testCorruptStateRecovery(): void {
        // Κατασκευή αλλοιωμένου JSON αρχείου
        file_put_contents($this->tempFile, '{corrupt_json:');
        
        $dedupe = new FileDeduplicator($this->tempFile);
        
        // Ο deduplicator θα πρέπει να κάνει reset σε κενό array και να μην πετάξει exception
        $this->assertFalse($dedupe->isPublished('123', 'twitter'));
        
        $dedupe->markPublished('123', 'twitter'); // Should recover and save safely
        $this->assertTrue($dedupe->isPublished('123', 'twitter'));
    }

    public function testRejectsUnapprovedPost(): void {
        $dedupe = new FileDeduplicator($this->tempFile);
        
        $roleCheck = $this->createMock(TeamRoleCheckInterface::class);
        $roleCheck->expects($this->once())->method('isApproved')->with('999')->willReturn(false);

        $adapter = $this->createMock(PlatformAdapterInterface::class);
        $adapter->expects($this->never())->method('post');

        $pipeline = new Pipeline([$adapter], $dedupe, $roleCheck);
        $pipeline->processQueue([['id' => '999']]);
        
        $this->assertStringContainsString('not approved', $pipeline->logs[0]);
    }

    public function testAiPreFlightFailureAbortsPost(): void {
        $dedupe = new FileDeduplicator($this->tempFile);
        
        $ai = $this->createMock(AIGeneratorInterface::class);
        $ai->expects($this->once())
           ->method('enhancePayload')
           ->willThrowException(new RuntimeException('AI Service Down'));

        $adapter = $this->createMock(PlatformAdapterInterface::class);
        $adapter->expects($this->never())->method('post');

        $pipeline = new Pipeline([$adapter], $dedupe, null, $ai);
        $pipeline->processQueue([['id' => '555']]);

        $this->assertFalse($dedupe->isPublished('555', 'twitter'));
        $this->assertStringContainsString('Pre-processing failed', $pipeline->logs[0]);
    }
}
