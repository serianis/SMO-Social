<?php
use SMO_Social\Admin\{Admin, AutoShare, Importer, Workspace};

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/wp-admin/index.php';
define('WP_ADMIN', true);
require '/tmp/wp/wp-load.php';
wp_set_current_user(1);
function smo_verify($condition, $message) {
    global $wpdb;
    if (!$condition || $wpdb->last_error) {
        throw new RuntimeException($message . ' ' . $wpdb->last_error);
    }
}
$admin = new Admin();
$wpdb->insert($wpdb->prefix . 'smo_platform_tokens', ['platform_slug'=>'twitter', 'access_token'=>'fixture', 'user_id'=>1]);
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
wp_publish_post($id);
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
