<?php
declare(strict_types=1);

namespace SMOSocial\Greenfield\Adapters\TestStubs {
    class WP_Query {
        public $posts;
        public function __construct($args) {
            $this->posts = isset($args['meta_key']) && $args['meta_key'] === '_smo_approval_status' ? [1] : [2, 3];
        }
    }
    class WP_Error {
        public function __construct($code = '', $message = '') {}
    }
}

namespace {
    $testWpState = [];
    function wp_get_attachment_url($id) { return $id === 999 ? false : "https://example.com/media/{$id}.jpg"; }
    function get_option($option, $default = false) { global $testWpState; return $testWpState['options'][$option] ?? $default; }
    function update_option($option, $value) { global $testWpState; $testWpState['options'][$option] = $value; return true; }
    function wp_mail($to, $subject, $message) { global $testWpState; $testWpState['mail'][] = compact('to', 'subject', 'message'); return $to !== 'fail@example.com'; }
    function wp_remote_post($url, $args) { if ($url === 'https://fail.webhook') return new \SMOSocial\Greenfield\Adapters\TestStubs\WP_Error('fail', 'Network Error'); return ['response' => ['code' => 200]]; }
    function is_wp_error($thing) { return $thing instanceof \SMOSocial\Greenfield\Adapters\TestStubs\WP_Error; }
    function wp_remote_retrieve_response_code($response) { return $response['response']['code'] ?? 500; }
    function wp_json_encode($data) { return json_encode($data); }
    function current_time($type) { return '2026-12-28 12:00:00'; }
    function add_post_meta($post_id, $key, $value) { global $testWpState; $testWpState['meta'][$post_id][$key][] = $value; }
    function update_post_meta($post_id, $key, $value) { global $testWpState; $testWpState['meta'][$post_id][$key] = [$value]; }
    function get_post_meta($post_id, $key, $single = false) { global $testWpState; $vals = $testWpState['meta'][$post_id][$key] ?? []; return $single ? ($vals[0] ?? '') : $vals; }
    function get_userdata($id) { if ($id === 999) return false; $u = new \stdClass(); $u->user_email = "user{$id}@example.com"; return $u; }
    function get_post_field($field, $post_id) { if ($field === 'post_author' && $post_id === 1) return 10; return false; }
}

namespace SMOSocial\Tests\Unit\Adapters {
    use PHPUnit\Framework\TestCase;
    use SMOSocial\Greenfield\Adapters\WPMediaHandlerAdapter;
    use SMOSocial\Greenfield\Adapters\WPSocialValidatorAdapter;
    use SMOSocial\Greenfield\Adapters\WPTokenMonitoringAdapter;
    use SMOSocial\Greenfield\Adapters\WPFailureAlertAdapter;
    use SMOSocial\Greenfield\Adapters\WPAuditLogAdapter;
    use SMOSocial\Greenfield\Adapters\WPContentVariantAdapter;
    use SMOSocial\Greenfield\Adapters\WPOptimalSchedulingAdapter;
    use SMOSocial\Greenfield\Adapters\WPEvergreenRecyclingAdapter;
    use SMOSocial\Greenfield\Adapters\WPApprovalReminderAdapter;
    use SMOSocial\Greenfield\Adapters\LegacyRoleCheckAdapter;
    use SMO_Social\Team\RoleManager;

    // Use our stubs for tests
    class_alias(\SMOSocial\Greenfield\Adapters\TestStubs\WP_Query::class, 'WP_Query');
    class_alias(\SMOSocial\Greenfield\Adapters\TestStubs\WP_Error::class, 'WP_Error');

    class WPNativeAdaptersTest extends TestCase {
        protected function setUp(): void {
            global $testWpState;
            $testWpState = ['options' => [], 'meta' => [], 'mail' => []];
        }

        public function testMediaHandlerProcessesIds() {
            $adapter = new WPMediaHandlerAdapter();
            $res = $adapter->processMedia(['media_ids' => [1, 2, 999]]);
            $this->assertEquals(['https://example.com/media/1.jpg', 'https://example.com/media/2.jpg'], $res['processed_media_urls']);
        }

        public function testSocialValidatorLimits() {
            $adapter = new WPSocialValidatorAdapter();
            $this->assertTrue($adapter->validateTextLimit('twitter', str_repeat('a', 280)));
            $this->assertFalse($adapter->validateTextLimit('twitter', str_repeat('a', 281)));
        }

        public function testTokenMonitoring() {
            global $testWpState;
            $adapter = new WPTokenMonitoringAdapter();
            $testWpState['options']['smo_token_expiry_facebook_acc1'] = time() + 3600;
            $this->assertTrue($adapter->isTokenHealthy('facebook', 'acc1'));
            $testWpState['options']['smo_token_expiry_facebook_acc1'] = time() - 3600;
            $this->assertFalse($adapter->isTokenHealthy('facebook', 'acc1'));
        }

        public function testFailureAlerts() {
            global $testWpState;
            $testWpState['options']['admin_email'] = 'admin@example.com';
            $adapter = new WPFailureAlertAdapter();
            
            $this->assertTrue($adapter->notifyFailure(123, 'twitter', 'Error'));
            $this->assertCount(1, $testWpState['mail']);
            
            $this->assertTrue($adapter->triggerWebhook('https://good.webhook', ['test' => 1]));
            $this->assertFalse($adapter->triggerWebhook('https://fail.webhook', ['test' => 1]));
        }

        public function testAuditLog() {
            global $testWpState;
            $adapter = new WPAuditLogAdapter();
            $adapter->logAction('test_action', 1, 100, ['data' => 'val']);
            $this->assertEquals('test_action', $testWpState['meta'][100]['_smo_audit_log'][0]['action']);
            
            $logs = $adapter->getLogsForPost(100);
            $this->assertCount(1, $logs);
        }

        public function testContentVariant() {
            global $testWpState;
            $adapter = new WPContentVariantAdapter();
            $id = $adapter->addVariant(50, ['text' => 'Variant 1']);
            $this->assertEquals(1, $id);
            
            $adapter->recordMetrics(1, ['clicks' => 5]);
            $this->assertEquals(['clicks' => 5], $testWpState['options']['_smo_variant_metrics_1']);
        }

        public function testOptimalScheduling() {
            global $testWpState;
            $adapter = new WPOptimalSchedulingAdapter();
            $testWpState['options']['smo_optimal_hour_linkedin'] = 16;
            $start = new \DateTimeImmutable('2026-12-28 10:00:00');
            $end = new \DateTimeImmutable('2026-12-28 20:00:00');
            $best = $adapter->getBestTimeToPost('linkedin', $start, $end);
            $this->assertEquals('16:00:00', $best->format('H:i:s'));
        }

        public function testEvergreenRecycling() {
            global $testWpState;
            $adapter = new WPEvergreenRecyclingAdapter();
            $adapter->setEvergreenStatus(70, true);
            $this->assertEquals(['1'], $testWpState['meta'][70]['_smo_is_evergreen']);
        }

        public function testApprovalReminder() {
            global $testWpState;
            $adapter = new WPApprovalReminderAdapter();
            $count = $adapter->processPendingReminders();
            $this->assertEquals(1, $count);
            $this->assertCount(1, $testWpState['mail']);
            $this->assertEquals('user10@example.com', $testWpState['mail'][0]['to']);
        }

        public function testLegacyRoleCheck() {
            $legacyMock = $this->createStub(RoleManager::class);
            $legacyMock->method('user_has_permission')->willReturnMap([
                [10, 'manage_content', true],
                [99, 'manage_content', false]
            ]);
            $adapter = new LegacyRoleCheckAdapter($legacyMock);
            
            $this->assertTrue($adapter->isApproved('1'));
            $this->assertFalse($adapter->isApproved('2')); } public function testGreenfieldOffByDefaultAndForStringFalse() { global $testWpState; $this->assertFalse(\SMOSocial\Greenfield\GreenfieldBootstrap::isEnabled()); foreach (['false', 'off', '0', 'no', ''] as $value) { $testWpState['options']['smo_enable_greenfield'] = $value; $this->assertFalse(\SMOSocial\Greenfield\GreenfieldBootstrap::isEnabled(), $value); } $testWpState['options']['smo_enable_greenfield'] = 'true'; $this->assertTrue(\SMOSocial\Greenfield\GreenfieldBootstrap::isEnabled()); } public function testOptimalSchedulingLegacyOptionRollover() { global $testWpState; $testWpState['options']['smo_social_settings'] = ['optimal_hours' => ['linkedin' => 9]]; $adapter = new WPOptimalSchedulingAdapter(); $best = $adapter->getBestTimeToPost('linkedin', new \DateTimeImmutable('2026-12-28 10:00:00'), new \DateTimeImmutable('2026-12-29 20:00:00')); $this->assertEquals('2026-12-29 09:00:00', $best->format('Y-m-d H:i:s')); } public function testHashtagsLegacySettingsString() { global $testWpState; $testWpState['options']['smo_social_settings'] = ['hashtags' => '#legacy, #parity']; $adapter = new \SMOSocial\Greenfield\Adapters\WPCampaignBuilderAdapter(); $tags = $adapter->generateHashtags('hello'); $this->assertContains('#legacy', $tags); $this->assertContains('#parity', $tags); } } }
