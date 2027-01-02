<?php
declare(strict_types=1);

namespace {
    if (!function_exists('__')) {
        function __($text, $domain = 'default') {
            return (string) $text;
        }
    }
    if (!function_exists('esc_html__')) {
        function esc_html__($text, $domain = 'default') {
            return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
        }
    }
    if (!function_exists('esc_html')) {
        function esc_html($text) {
            return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
        }
    }
    if (!function_exists('esc_attr')) {
        function esc_attr($text) {
            return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
        }
    }
    if (!function_exists('esc_url')) {
        function esc_url($url) {
            return filter_var((string) $url, FILTER_SANITIZE_URL) ?: '';
        }
    }
    if (!function_exists('esc_url_raw')) {
        function esc_url_raw($url) {
            return filter_var((string) $url, FILTER_SANITIZE_URL) ?: '';
        }
    }
    if (!function_exists('sanitize_key')) {
        function sanitize_key($key) {
            return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $key));
        }
    }
    if (!function_exists('sanitize_text_field')) {
        function sanitize_text_field($str) {
            return trim(strip_tags((string) $str));
        }
    }
    if (!function_exists('wp_strip_all_tags')) {
        function wp_strip_all_tags($str) {
            return strip_tags((string) $str);
        }
    }
    if (!function_exists('absint')) {
        function absint($maybeint) {
            return abs((int) $maybeint);
        }
    }
    if (!function_exists('wp_parse_url')) {
        function wp_parse_url($url, $component = -1) {
            return parse_url((string) $url, $component);
        }
    }
    if (!function_exists('wp_privacy_anonymize_ip')) {
        function wp_privacy_anonymize_ip($ip) {
            return preg_replace('/\.\d+$/', '.0', (string) $ip);
        }
    }
}

namespace SMOSocial\Tests\Unit {
    use PHPUnit\Framework\TestCase;
    use SMO_Social\Security\LocalCrypto;
    use SMO_Social\Security\PrivacyManager;
    use SMO_Social\Scheduling\ActionSchedulerBridge;
    use SMO_Social\Core\PreviewMetadataCache;
    use SMO_Social\Core\DriverEngine;
    use SMO_Social\SEO\ConflictChecker;
    use SMO_Social\SEO\SocialMetadataEngine;
    use SMO_Social\Content\UniversalPreviewSimulator;
    use SMO_Social\Analytics\EngagementMetricsManager;

    require_once dirname(__DIR__, 2) . '/includes/Security/LocalCrypto.php';
    require_once dirname(__DIR__, 2) . '/includes/Security/PrivacyManager.php';
    require_once dirname(__DIR__, 2) . '/includes/Scheduling/ActionSchedulerBridge.php';
    require_once dirname(__DIR__, 2) . '/includes/Core/PreviewMetadataCache.php';
    require_once dirname(__DIR__, 2) . '/includes/Core/DriverEngine.php';
    require_once dirname(__DIR__, 2) . '/includes/SEO/ConflictChecker.php';
    require_once dirname(__DIR__, 2) . '/includes/SEO/SocialMetadataEngine.php';
    require_once dirname(__DIR__, 2) . '/includes/Content/UniversalPreviewSimulator.php';
    require_once dirname(__DIR__, 2) . '/includes/Analytics/EngagementMetricsManager.php';

    class PluginImprovementsTest extends TestCase {

        protected function setUp(): void {
            global $testWpState;
            $testWpState = ['options' => [], 'meta' => [], 'mail' => []];
        }

        public function testLocalCryptoAuthenticatedEncryptionAndContextIsolation(): void {
            $secret = 'sk-live-super-secret-oauth-token-12345';
            $cipher = LocalCrypto::encrypt($secret, 'platform_token:twitter');

            $this->assertNotSame($secret, $cipher);
            $this->assertTrue(LocalCrypto::is_encrypted($cipher));

            // Idempotent: encrypting an already encrypted envelope returns same envelope
            $this->assertSame($cipher, LocalCrypto::encrypt($cipher, 'platform_token:twitter'));

            // Roundtrip decrypt succeeds with matching context
            $this->assertSame($secret, LocalCrypto::decrypt($cipher, 'platform_token:twitter'));

            // Wrong domain context must fail authenticated decryption
            $this->assertFalse(LocalCrypto::decrypt($cipher, 'ai_key'));

            // Tampered ciphertext must fail authenticated decryption
            $tampered = substr($cipher, 0, -4) . 'AAAA';
            $this->assertFalse(LocalCrypto::decrypt($tampered, 'platform_token:twitter'));
        }

        public function testGdprIpAnonymization(): void {
            global $testWpState;
            $testWpState['options']['smo_social_gdpr_anonymize_ips'] = true;
            $this->assertSame('203.0.113.0', PrivacyManager::anonymize_ip('203.0.113.42'));
            $this->assertSame('anonymized', PrivacyManager::anonymize_ip(''));
        }

        public function testYouTubeCommunitiesDriverUsesOfficialV3PostsAndPartnerFlag(): void {
            $driverPath = dirname(__DIR__, 2) . '/drivers/youtube_communities.json';
            $this->assertFileExists($driverPath);

            $driver = json_decode((string) file_get_contents($driverPath), true);
            $this->assertIsArray($driver);

            // Must NOT use invalid /communityPosts endpoint
            $postUrl = $driver['api_interaction']['post_endpoint']['url'] ?? '';
            $this->assertStringNotContainsString('communityPosts', $postUrl);
            $this->assertStringContainsString('youtube.googleapis.com/youtube/v3/posts', $postUrl);

            // Official Post resource uses snippet.textDisplay, max 10000 chars, 1-10 images, no video, partner pilot
            $this->assertTrue($driver['partner_restricted'] ?? false);
            $this->assertSame(10000, $driver['capabilities']['max_chars']);
            $this->assertSame(10, $driver['capabilities']['max_images']);
            $this->assertFalse($driver['capabilities']['video']);
            $this->assertArrayHasKey('textDisplay', $driver['api_interaction']['payload_map']['snippet']);
            $this->assertSame('https://developers.google.com/youtube/data/reference/rest/v3/posts', $driver['api_docs']);

            // Verify DriverEngine translates HTTP 404 on YouTube /posts into PARTNER_ACCESS_REQUIRED
            $engine = new DriverEngine($driver, [], 0);
            $ref = new \ReflectionMethod(DriverEngine::class, 'process_response');
            if (!function_exists('wp_remote_retrieve_body')) {
                eval('namespace { function wp_remote_retrieve_body($r) { return $r["body"] ?? ""; } }');
            }
            $res = $ref->invoke($engine, [
                'response' => ['code' => 404],
                'body'     => '{"error":{"code":404,"message":"Not Found"}}',
            ]);
            $this->assertFalse($res['success']);
            $this->assertSame('PARTNER_ACCESS_REQUIRED', $res['code']);
        }

        public function testUniversalPreviewSimulatorRulesAndWarnings(): void {
            $sim = UniversalPreviewSimulator::simulate([
                'title'     => '',
                'content'   => '<b>Breaking</b> check out https://texnologia.net/post #news #wp',
                'links'     => ['https://texnologia.net/post'],
                'media'     => [
                    ['url' => 'https://texnologia.net/banner.jpg', 'type' => 'image', 'width' => 1200, 'height' => 630],
                ],
                'platforms' => ['reddit', 'tiktok', 'pinterest', 'youtube_communities'],
            ]);

            $this->assertArrayHasKey('platforms', $sim);

            // Reddit warning: cuts HTML/hashtags & requires title
            $redditCodes = array_column($sim['platforms']['reddit']['warnings'], 'code');
            $this->assertContains('reddit_format_cut', $redditCodes);
            $this->assertContains('reddit_title_required', $redditCodes);

            // TikTok warning: does not accept clickable external links + requires video
            $tiktokCodes = array_column($sim['platforms']['tiktok']['warnings'], 'code');
            $this->assertContains('tiktok_no_external_links', $tiktokCodes);
            $this->assertContains('tiktok_video_required', $tiktokCodes);

            // Pinterest OG ratio linter: 1200x630 (1.90:1) fails Pinterest vertical 2:3 OG ratio
            $pinWarnings = $sim['platforms']['pinterest']['warnings'];
            $pinMessages = implode(' | ', array_column($pinWarnings, 'message'));
            $this->assertStringContainsString('OG ratio για Pinterest', $pinMessages);

            // Valid 1000x1500 (2:3) image passes Pinterest OG ratio linter with 0 ratio warnings
            $validPin = SocialMetadataEngine::lint_image_dimensions(1000, 1500, ['pinterest']);
            $this->assertSame([], $validPin);

            // YouTube Communities partner pilot notice
            $ytCodes = array_column($sim['platforms']['youtube_communities']['warnings'], 'code');
            $this->assertContains('youtube_posts_partner_pilot', $ytCodes);
        }

        public function testHashtagAntiStuffingCapAndConfidenceScore(): void {
            $twentyCandidates = [];
            for ($i = 1; $i <= 20; $i++) {
                $twentyCandidates[] = "#socialtag{$i}";
            }
            $twentyCandidates[] = '#wordpress';

            $scored = UniversalPreviewSimulator::score_and_cap_hashtags(
                'WordPress social media scheduling and WordPress privacy automation',
                $twentyCandidates,
                ['instagram', 'linkedin'],
                15 // Even if caller asks for 15, hard anti-stuffing cap is 10
            );

            $this->assertLessThanOrEqual(10, count($scored));
            $this->assertSame('#wordpress', $scored[0]['tag']);
            $this->assertGreaterThanOrEqual(75, $scored[0]['confidence']);
        }

        public function testPreviewMetadataCacheHtmlParserAndL1Cache(): void {
            $html = '<html><head>'
                . '<meta content="SMO Social 2.0" property="og:title">'
                . '<meta property="og:description" content="Privacy-first WordPress social plugin">'
                . '<meta property="og:image" content="https://texnologia.net/og.png">'
                . '<meta property="og:image:width" content="1200">'
                . '<meta property="og:image:height" content="630">'
                . '<meta name="twitter:card" content="summary_large_image">'
                . '</head></html>';

            $parsed = PreviewMetadataCache::parse_html_head_meta($html);
            $this->assertSame('SMO Social 2.0', $parsed['title']);
            $this->assertSame('Privacy-first WordPress social plugin', $parsed['description']);
            $this->assertSame('https://texnologia.net/og.png', $parsed['image']);
            $this->assertSame(1200, $parsed['image_width']);
            $this->assertSame(630, $parsed['image_height']);
            $this->assertSame('summary_large_image', $parsed['twitter_card']);

            PreviewMetadataCache::set('test_key', ['hello' => 'world'], 120);
            $this->assertSame(['hello' => 'world'], PreviewMetadataCache::get('test_key'));
        }

        public function testSeoConflictCheckerDetectsYoastRankMathAndSEOPress(): void {
            global $testWpState;
            $testWpState['options']['smo_social_enable_meta_engine'] = true;

            // Clean install: SMO Social renders OG tags
            $testWpState['options']['active_plugins'] = [];
            $cleanReport = ConflictChecker::scan();
            $this->assertTrue($cleanReport['smo_renders_og']);
            $this->assertEmpty($cleanReport['detected_plugins']);

            // Rank Math active: SMO Social automatically yields duplicate OG output
            $testWpState['options']['active_plugins'] = ['seo-by-rank-math/rank-math.php'];
            $rmReport = ConflictChecker::scan();
            $this->assertFalse($rmReport['smo_renders_og']);
            $this->assertSame('rankmath', $rmReport['detected_plugins'][0]['slug']);

            // Yoast + SEOPress simultaneously active: flags multi-SEO warning & yields OG output
            $testWpState['options']['active_plugins'] = ['wordpress-seo/wp-seo.php', 'wp-seopress/seopress.php'];
            $multiReport = ConflictChecker::scan();
            $this->assertTrue($multiReport['multiple_seo_conflict']);
            $this->assertFalse($multiReport['smo_renders_og']);
        }

        public function testEngagementMetricsCsvJsonIngestionFreshnessAndConfidence(): void {
            $csv = "platform,post_id,date,reach,likes,comments,shares\n"
                . "linkedin,101,2027-01-01,1500,80,15,10\n"
                . "tiktok,102,2027-01-01,4200,310,24,19\n";

            $csvRes = EngagementMetricsManager::ingest_csv($csv);
            $this->assertIsArray($csvRes);
            $this->assertSame(2, $csvRes['processed_rows']);
            // Each row has reach, likes, comments, shares + auto-derived engagement = 5 metrics * 2 rows = 10
            $this->assertSame(10, $csvRes['inserted_metrics']);

            $json = json_encode([
                ['platform' => 'reddit', 'post_id' => 205, 'date' => '2027-01-02', 'impressions' => 900, 'likes' => 45, 'comments' => 12],
            ]);
            $jsonRes = EngagementMetricsManager::ingest_json((string) $json);
            $this->assertIsArray($jsonRes);
            $this->assertSame(1, $jsonRes['processed_rows']);

            $now = 1800000000;
            $this->assertSame('fresh', EngagementMetricsManager::classify_freshness($now - 600, $now)['status']);
            $this->assertSame('recent', EngagementMetricsManager::classify_freshness($now - 7200, $now)['status']);
            $this->assertSame('aging', EngagementMetricsManager::classify_freshness($now - 3 * 86400, $now)['status']);
            $this->assertSame('stale', EngagementMetricsManager::classify_freshness($now - 15 * 86400, $now)['status']);
            $this->assertSame('empty', EngagementMetricsManager::classify_freshness(0, $now)['status']);

            $tiers = EngagementMetricsManager::get_platform_api_tiers();
            $this->assertGreaterThan($tiers['youtube_communities']['base_confidence'], $tiers['youtube']['base_confidence']);
            $this->assertGreaterThan($tiers['quora']['base_confidence'], $tiers['youtube_communities']['base_confidence']);
        }

        public function testActionSchedulerBridgeRegistersCustomCronIntervals(): void {
            $schedules = ActionSchedulerBridge::register_cron_schedules([]);
            $this->assertSame(60, $schedules['every_minute']['interval']);
            $this->assertSame(300, $schedules['every_5_minutes']['interval']);
            $this->assertSame(900, $schedules['every_15_minutes']['interval']);
        }
    }
}
