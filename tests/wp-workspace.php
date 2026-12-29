<?php
use SMO_Social\Admin\{Admin, AutoShare, Importer, Workspace};

$_SERVER['HTTP_HOST'] = 'localhost';
$cron = in_array('--cron', $argv, true);
$_SERVER['REQUEST_URI'] = $cron ? '/wp-cron.php' : '/wp-admin/index.php';
define('DOING_CRON', $cron);
define('WP_ADMIN', !$cron);
require '/tmp/wp/wp-load.php';
function smo_verify($condition, $message) {
    global $wpdb;
    if (!$condition || $wpdb->last_error) {
        throw new RuntimeException($message . ' ' . $wpdb->last_error);
    }
}
// Intercept only at the HTTP boundary. Block all other traffic during the test.
$sent = [];
add_filter('pre_http_request', static function ($pre, $args, $url) use (&$sent) {
    if ($url === 'https://api.twitter.com/2/oauth2/token') {
        return ['response'=>['code'=>200], 'body'=>wp_json_encode(['access_token'=>'ci-test-only'])];
    }
    if ($url === 'https://api.twitter.com/2/tweets') {
        smo_verify($args['method'] === 'POST' && $args['headers']['Authorization'] === 'Bearer ci-test-only', 'OAuth handoff');
        $sent[] = json_decode($args['body'], true)['text'];
        return ['response'=>['code'=>201], 'body'=>'{"data":{"id":"fixture-id"}}'];
    }
    return new WP_Error('blocked', 'Unexpected external request in CI');
}, 1, 3);
if ($cron) {
    $table = $wpdb->prefix . 'smo_scheduled_posts';
    $rows = $wpdb->get_results("SELECT content FROM $table WHERE status='scheduled' AND title='Editor test'");
    smo_verify(get_current_user_id() === 0 && has_action('smo_process_queue'), 'WP-Cron registration');
    do_action('smo_process_queue');
    do_action('smo_process_queue');
    smo_verify(count($sent) === 2 && str_contains(implode(' ', $sent), 'Classic caption') && in_array($rows[0]->content, $sent, true), 'Expected two unique deliveries to intercepted endpoint');
    smo_verify((int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE status='published'") === 2, 'Published status');
    smo_verify((int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}smo_queue WHERE status='completed'") === 2, 'Queue completion');
    smo_verify((int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE status='scheduled' AND title='Scheduled REST page'") === 1, 'Future schedule must stay queued');
    echo "Classic, REST, cron queue, OAuth and intercepted HTTP payloads OK\n";
    exit;
}
wp_set_current_user(1);
smo_verify(!has_action('smo_process_queue'), 'Unrelated admin request booted the scheduler');
$admin = new Admin();
$_SESSION['oauth_state'] = 'ci-state';
$oauth = new \SMO_Social\Security\OAuthManager(['client_secret'=>'fixture-secret']);
smo_verify($oauth->handle_oauth_callback('twitter', 'test-code', 'ci-state')['success'], 'OAuth persistence');
$start = microtime(true);
$queries = get_num_queries();
for ($i = 0; $i < 100; ++$i) {
    smo_verify($admin->is_platform_connected('twitter'), 'Token lookup');
}
smo_verify(get_num_queries() - $queries <= 1, 'Repeated token queries');
$admin->get_dashboard_stats();
$cold = get_num_queries();
$admin->get_dashboard_stats();
smo_verify(get_num_queries() === $cold, 'Dashboard cache miss');
printf("Dashboard and 100 lookups: %d queries, %.2f ms\n", $cold - $queries, (microtime(true)-$start)*1000);
$meta = wp_json_encode(['platforms'=>['twitter','invalid'], 'caption'=>'Test Caption', 'hashtags'=>'#test', 'utm_campaign'=>'CI space']);
$id = wp_insert_post(['post_title'=>'Editor test','post_status'=>'draft','meta_input'=>['_smo_share'=>$meta]]);
wp_set_current_user(0);
wp_publish_post($id);
wp_set_current_user(1);
wp_update_post(['ID'=>$id,'post_title'=>'Edit']);
$table = $wpdb->prefix . 'smo_scheduled_posts';
$rows = $wpdb->get_results("SELECT * FROM $table WHERE status='scheduled'");
smo_verify(count($rows) === 1 && $rows[0]->platforms === 'twitter' && str_contains($rows[0]->content, 'utm_campaign=CI%20space') && str_contains($rows[0]->content, '#test'), 'Editor scheduling');
smo_verify(wp_next_scheduled('smo_process_queue'), 'Missing cron');
add_filter('pre_http_request', static function ($pre, $args, $url) {
    if ($url !== 'https://example.org/feed/') {
        return $pre;
    }
    return ['response'=>['code'=>200], 'body'=>'<rss><channel><item><title>News</title><link>https://example.org/news</link></item></channel></rss>'];
}, 10, 3);
smo_verify(Importer::import('https://example.org/feed/') === 1 && Importer::import('https://example.org/feed/') === 0, 'Import deduplication');
$wpdb->insert($wpdb->prefix . 'smo_post_templates', ['name'=>'CI template','content'=>'Reusable', 'created_by'=>1]);
foreach (['calendar'=>'Editor test', 'templates'=>'CI template', 'content-import'=>'News', 'reports'=>'scheduled'] as $page=>$expected) {
    ob_start();
    Workspace::render($page);
    $html = ob_get_clean();
    smo_verify(str_contains($html, $expected) && !preg_match('/(Warning:|Fatal error:|WordPress database error)/i',$html), $page);
}
$stream = fopen('php://temp', 'w+');
Workspace::csv($stream, [['day'=>'today','status'=>'draft','platforms'=>'=1+1','posts'=>1]]);
rewind($stream);
smo_verify(str_contains(stream_get_contents($stream), "'=1+1"), 'CSV formula guard');

// Gutenberg persists REST meta after wp_insert_post. Do not enqueue twice.
$request = new WP_REST_Request('POST', '/wp/v2/pages');
$request->set_body_params([
    'title' => 'Scheduled REST page', 'status' => 'publish',
    'meta' => ['_smo_share' => wp_json_encode([
        'platforms'=>['twitter'], 'when'=>current_datetime()->modify('+2 days')->format('Y-m-d\TH:i'),
    ])],
]);
$response = rest_do_request($request);
smo_verify($response->get_status() === 201, 'REST publish ' . $response->get_status());
smo_verify((int) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE status='scheduled'") === 2, 'REST schedule');
$classic = wp_insert_post(['post_title'=>'Classic','post_status'=>'draft']);
$_POST['smo_share_nonce'] = wp_create_nonce('smo_share_' . $classic);
$_POST['smo_share'] = ['platforms'=>['twitter'], 'caption'=>'Classic caption'];
wp_update_post(['ID'=>$classic,'post_status'=>'publish']);
unset($_POST['smo_share_nonce'], $_POST['smo_share']);
$other = wp_create_user('ci_author', wp_generate_password());
smo_verify(!is_wp_error($other) && !AutoShare::platforms($other), 'Cross-user token exposure');
smo_verify(!$sent, 'Editor must leave delivery to WP-Cron');

require __DIR__ . '/wp-store.php';
