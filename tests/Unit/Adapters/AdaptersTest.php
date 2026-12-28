<?php
declare(strict_types=1);

namespace SMOSocial\Tests\Unit\Adapters;

use PHPUnit\Framework\TestCase;
use SMOSocial\Greenfield\Adapters\LegacyAIAdapter;
use SMOSocial\Greenfield\Adapters\LegacyAnalyticsAdapter;
use SMOSocial\Greenfield\Adapters\LegacyPlatformAdapter;
use SMO_Social\AI\ContentGenerator;
use SMO_Social\Analytics\Collector;
use SMO_Social\Platforms\Platform;
use RuntimeException;

class AdaptersTest extends TestCase
{
    public function testLegacyAIAdapterEnhancesPayload(): void
    {
        $legacyMock = $this->createMock(ContentGenerator::class);
        $legacyMock->expects($this->once())
            ->method('generate_with_model')
            ->with('Test brief', 'gpt-4', $this->isArray())
            ->willReturn(['content' => 'Enhanced text', 'hashtags' => ['#test']]);

        $adapter = new LegacyAIAdapter($legacyMock);
        $payload = ['brief' => 'Test brief'];
        $result = $adapter->enhancePayload($payload);

        $this->assertEquals('Enhanced text', $result['content']);
        $this->assertEquals(['#test'], $result['hashtags']);
        $this->assertTrue($result['ai_enhanced']);
    }

    public function testLegacyAIAdapterThrowsOnLegacyError(): void
    {
        $legacyMock = $this->createMock(ContentGenerator::class);
        $legacyMock->expects($this->once())
            ->method('generate_with_model')
            ->willReturn(['error' => ['message' => 'API limit reached']]);

        $adapter = new LegacyAIAdapter($legacyMock);
        $payload = ['brief' => 'Test brief'];

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Failed to enhance payload via AI: AI Generation Error: API limit reached');

        $adapter->enhancePayload($payload);
    }

    public function testLegacyAnalyticsAdapterRecordsSuccess(): void
    {
        $legacyMock = $this->createMock(Collector::class);
        $legacyMock->expects($this->once())
            ->method('collect_post_data')
            ->with(123, ['facebook'], $this->isArray());

        $adapter = new LegacyAnalyticsAdapter($legacyMock);
        $adapter->recordSuccess('123', 'facebook');
    }

    public function testLegacyPlatformAdapterPosts(): void
    {
        $legacyMock = $this->createMock(Platform::class);
        $legacyMock->method('get_slug')->willReturn('twitter');
        $legacyMock->expects($this->once())
            ->method('post')
            ->with('Hello World', [])
            ->willReturn(['success' => true, 'id' => 'tweet123']);

        $adapter = new LegacyPlatformAdapter($legacyMock);
        $this->assertEquals('twitter', $adapter->getName());
        $result = $adapter->post(['content' => 'Hello World']);

        $this->assertTrue($result);
        
    }

    public function testLegacyPlatformAdapterThrowsOnError(): void
    {
        $legacyMock = $this->createMock(Platform::class);
        $legacyMock->method('get_slug')->willReturn('twitter');
        $legacyMock->expects($this->once())
            ->method('post')
            ->willReturn(['error' => 'Network failure']);

        $adapter = new LegacyPlatformAdapter($legacyMock);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Failed to post to twitter: Network failure');

        $adapter->post(['content' => 'Hello']);
    }
}
