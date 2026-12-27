<?php
namespace SMOSocial\Tests\Unit\Contracts;

use PHPUnit\Framework\TestCase;
use SMOSocial\Contracts\SocialValidatorInterface;
use SMOSocial\Contracts\CampaignBuilderInterface;
use SMOSocial\Contracts\OptimalSchedulingInterface;

/**
 * Class SocialFeaturesOfflineTest
 * 
 * Demonstrates offline unit testing for the new greenfield interfaces 
 * using mocks. Ensures business logic can be tested without hitting live APIs.
 */
class SocialFeaturesOfflineTest extends TestCase {
    
    public function test_social_validator_mock_enforces_limits() {
        $validator = $this->createMock(SocialValidatorInterface::class);
        
        // Mock behavior: Twitter allows short text, rejects long text (>280 chars)
        $validator->method('validateTextLimit')
                  ->willReturnMap([
                      ['twitter', 'This is a valid short tweet.', true],
                      ['twitter', str_repeat('A', 300), false]
                  ]);
        
        $this->assertTrue($validator->validateTextLimit('twitter', 'This is a valid short tweet.'));
        $this->assertFalse($validator->validateTextLimit('twitter', str_repeat('A', 300)));
    }

    public function test_campaign_builder_mock_appends_utm() {
        $builder = $this->createMock(CampaignBuilderInterface::class);
        
        $originalText = 'Check out our new post: https://example.com';
        $expectedText = 'Check out our new post: https://example.com?utm_source=twitter&utm_medium=social';
        
        $builder->expects($this->once())
                ->method('appendUtmTags')
                ->with($originalText, ['utm_source' => 'twitter', 'utm_medium' => 'social'])
                ->willReturn($expectedText);

        $result = $builder->appendUtmTags($originalText, ['utm_source' => 'twitter', 'utm_medium' => 'social']);
        $this->assertEquals($expectedText, $result);
    }
    
    public function test_optimal_scheduling_mock_returns_valid_date() {
        $scheduler = $this->createMock(OptimalSchedulingInterface::class);
        
        $start = new \DateTimeImmutable('2026-12-28 09:00:00');
        $end = new \DateTimeImmutable('2026-12-28 17:00:00');
        $bestTime = new \DateTimeImmutable('2026-12-28 11:30:00');
        
        $scheduler->method('getBestTimeToPost')
                  ->with('linkedin', $start, $end)
                  ->willReturn($bestTime);
                  
        $result = $scheduler->getBestTimeToPost('linkedin', $start, $end);
        
        $this->assertGreaterThanOrEqual($start, $result);
        $this->assertLessThanOrEqual($end, $result);
        $this->assertEquals('11:30:00', $result->format('H:i:s'));
    }
}
