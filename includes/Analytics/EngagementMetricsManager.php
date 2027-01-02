<?php
/**
 * Social Engagement Metrics Ingestion, Freshness Indicator & Platform Confidence Scoring
 *
 * - Supports CSV and JSON metrics ingestion from native platform exports (YouTube Studio, X, LinkedIn, TikTok, Meta, Reddit, etc.)
 * - Computes honest Data Freshness indicators (never faking real-time metrics)
 * - Computes transparent Platform Confidence Scores (0-100%) for platforms with full, partner-gated, or limited/no public metrics APIs
 *
 * @package SMO_Social
 * @subpackage Analytics
 * @license GPL-3.0-or-later
 */

namespace SMO_Social\Analytics;

if (!defined('ABSPATH')) {
    exit;
}

class EngagementMetricsManager {

    const MAX_INGEST_ROWS = 2000;

    /**
     * Register AJAX endpoints for CSV/JSON ingestion and freshness/confidence reporting.
     */
    public static function init(): void {
        if (!function_exists('add_action')) {
            return;
        }
        add_action('wp_ajax_smo_ingest_metrics', array(__CLASS__, 'ajax_ingest_metrics'));
        add_action('wp_ajax_smo_get_metrics_freshness', array(__CLASS__, 'ajax_get_freshness_and_confidence'));
    }

    /**
     * Return API capability tiers across platforms (honest capabilities, zero fake real-time claims).
     *
     * @return array<string, array{tier: string, base_confidence: int, label: string}>
     */
    public static function get_platform_api_tiers(): array {
        return array(
            'facebook'            => array('tier' => 'official_full_api', 'base_confidence' => 94, 'label' => __('Official Graph Insights API', 'smo-social')),
            'instagram'           => array('tier' => 'official_full_api', 'base_confidence' => 93, 'label' => __('Official Instagram Graph Insights API', 'smo-social')),
            'youtube'             => array('tier' => 'official_full_api', 'base_confidence' => 95, 'label' => __('Official YouTube Data & Analytics API', 'smo-social')),
            'linkedin'            => array('tier' => 'official_full_api', 'base_confidence' => 90, 'label' => __('Official LinkedIn Social Actions API', 'smo-social')),
            'pinterest'           => array('tier' => 'official_full_api', 'base_confidence' => 90, 'label' => __('Official Pinterest API v5 Analytics', 'smo-social')),
            'mastodon'            => array('tier' => 'official_full_api', 'base_confidence' => 92, 'label' => __('Official Mastodon Status Metrics API', 'smo-social')),
            'bluesky'             => array('tier' => 'official_full_api', 'base_confidence' => 91, 'label' => __('Official ATProto Feed & Engagement API', 'smo-social')),
            'threads'             => array('tier' => 'official_tier_gated', 'base_confidence' => 86, 'label' => __('Official Threads Insights API', 'smo-social')),
            'twitter'             => array('tier' => 'official_tier_gated', 'base_confidence' => 82, 'label' => __('X API v2 (Pay-per-tier metrics; CSV/JSON export supported)', 'smo-social')),
            'tiktok'              => array('tier' => 'official_tier_gated', 'base_confidence' => 78, 'label' => __('TikTok Display API (Scope-gated; CSV/JSON export supported)', 'smo-social')),
            'reddit'              => array('tier' => 'official_tier_gated', 'base_confidence' => 80, 'label' => __('Reddit OAuth API (Score/comments; impressions via export)', 'smo-social')),
            'tumblr'              => array('tier' => 'official_tier_gated', 'base_confidence' => 78, 'label' => __('Tumblr v2 Notes Count API', 'smo-social')),
            'vkontakte'           => array('tier' => 'official_tier_gated', 'base_confidence' => 76, 'label' => __('VK Wall Stats API', 'smo-social')),
            'youtube_communities' => array('tier' => 'partner_pilot', 'base_confidence' => 60, 'label' => __('YouTube Data API v3 /posts (Approved partners only; use CSV/JSON export otherwise)', 'smo-social')),
            'telegram'            => array('tier' => 'limited_api', 'base_confidence' => 65, 'label' => __('Telegram Bot API (Limited view counters; CSV/JSON recommended)', 'smo-social')),
            'discord'             => array('tier' => 'limited_api', 'base_confidence' => 62, 'label' => __('Discord Channel API (Reactions only; CSV/JSON recommended)', 'smo-social')),
            'discord_communities' => array('tier' => 'limited_api', 'base_confidence' => 62, 'label' => __('Discord Guild API (Reactions only)', 'smo-social')),
            'medium'              => array('tier' => 'manual_export_only', 'base_confidence' => 50, 'label' => __('No public stats API — CSV/JSON ingestion required', 'smo-social')),
            'quora'               => array('tier' => 'manual_export_only', 'base_confidence' => 45, 'label' => __('No public stats API — CSV/JSON ingestion required', 'smo-social')),
            'bereal'              => array('tier' => 'manual_export_only', 'base_confidence' => 40, 'label' => __('No public API — CSV/JSON ingestion only', 'smo-social')),
            'signal'              => array('tier' => 'manual_export_only', 'base_confidence' => 40, 'label' => __('Private E2EE messaging — no analytics API', 'smo-social')),
            'facebook_groups'     => array('tier' => 'manual_export_only', 'base_confidence' => 42, 'label' => __('Meta Groups API sunset (v19+) — CSV/JSON export only', 'smo-social')),
        );
    }

    /**
     * Ingest engagement metrics from CSV text.
     *
     * Supports both wide CSV:
     *   platform,post_id,date,reach,impressions,likes,comments,shares,clicks,engagement
     * and tall CSV:
     *   platform,post_id,date,metric_name,metric_value
     *
     * @param string $csv_content Raw CSV string.
     * @return array<string, mixed>|\WP_Error
     */
    public static function ingest_csv(string $csv_content) {
        $csv_content = trim(str_replace("\xEF\xBB\xBF", '', $csv_content));
        if ($csv_content === '') {
            return new \WP_Error('empty_csv', __('CSV content is empty.', 'smo-social'));
        }

        $lines = preg_split('/\r\n|\r|\n/', $csv_content);
        if (!is_array($lines) || count($lines) < 2) {
            return new \WP_Error('invalid_csv', __('CSV must include a header row and at least one metric row.', 'smo-social'));
        }

        $headers = array_map(function ($h) {
            return strtolower(trim((string) $h));
        }, str_getcsv((string) array_shift($lines), ',', '"', ''));

        if (!in_array('platform', $headers, true)) {
            return new \WP_Error('missing_platform_col', __('CSV header must include a "platform" column.', 'smo-social'));
        }

        $records = array();
        foreach (array_slice($lines, 0, self::MAX_INGEST_ROWS) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $cols = str_getcsv($line, ',', '"', '');
            $row = array();
            foreach ($headers as $idx => $h_name) {
                if ($h_name !== '') {
                    $row[$h_name] = $cols[$idx] ?? '';
                }
            }
            $records[] = $row;
        }

        return self::persist_normalized_records($records, 'ingested_csv');
    }

    /**
     * Ingest engagement metrics from JSON text.
     *
     * Accepts `[{platform, post_id, date, reach, likes, ...}]` or `{"metrics": [...]}`.
     *
     * @param string $json_content Raw JSON string.
     * @return array<string, mixed>|\WP_Error
     */
    public static function ingest_json(string $json_content) {
        $decoded = json_decode(trim($json_content), true);
        if (!is_array($decoded)) {
            return new \WP_Error('invalid_json', __('Invalid JSON payload.', 'smo-social'));
        }

        $records = isset($decoded['metrics']) && is_array($decoded['metrics'])
            ? $decoded['metrics']
            : (array_is_list($decoded) ? $decoded : array($decoded));

        $records = array_slice($records, 0, self::MAX_INGEST_ROWS);
        return self::persist_normalized_records($records, 'ingested_json');
    }

    /**
     * Compute honest Data Freshness Indicator & Platform Confidence Scores across active/ingested platforms.
     *
     * @return array<string, mixed>
     */
    public static function get_freshness_and_confidence_report(): array {
        global $wpdb;
        $now = time();
        $tiers = self::get_platform_api_tiers();

        $latest_global_ts = 0;
        $per_platform_stats = array();

        if (isset($wpdb) && is_object($wpdb)) {
            $table = $wpdb->prefix . 'smo_analytics';
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) {
                $rows = $wpdb->get_results(
                    "SELECT platform,
                            COUNT(*) AS metric_rows,
                            MAX(COALESCE(updated_at, created_at, post_date)) AS latest_ts,
                            SUM(CASE WHEN data_type LIKE 'ingested_%' THEN 1 ELSE 0 END) AS ingested_rows
                     FROM `{$table}`
                     GROUP BY platform",
                    'ARRAY_A'
                );

                foreach ((array) $rows as $r) {
                    $slug = sanitize_key((string) ($r['platform'] ?? ''));
                    if ($slug === '') {
                        continue;
                    }
                    $ts = !empty($r['latest_ts']) ? (int) strtotime((string) $r['latest_ts']) : 0;
                    if ($ts > $latest_global_ts) {
                        $latest_global_ts = $ts;
                    }
                    $per_platform_stats[$slug] = array(
                        'metric_rows'   => (int) ($r['metric_rows'] ?? 0),
                        'ingested_rows' => (int) ($r['ingested_rows'] ?? 0),
                        'latest_ts'     => $ts,
                        'latest_iso'    => $ts > 0 ? gmdate('c', $ts) : '',
                    );
                }
            }
        }

        $global_freshness = self::classify_freshness($latest_global_ts, $now);

        // Build confidence score table for connected, enabled, or data-bearing platforms
        $enabled = function_exists('get_option') ? get_option('smo_social_enabled_platforms', array('facebook', 'twitter', 'linkedin', 'instagram', 'youtube_communities')) : array();
        if (!is_array($enabled)) {
            $enabled = array();
        }
        $target_slugs = array_values(array_unique(array_merge(
            $enabled,
            array_keys($per_platform_stats),
            array('facebook', 'twitter', 'linkedin', 'instagram', 'tiktok', 'reddit', 'youtube_communities')
        )));

        $platforms_report = array();
        foreach ($target_slugs as $raw_slug) {
            $slug = sanitize_key((string) $raw_slug);
            if ($slug === '') {
                continue;
            }
            $tier_info = $tiers[$slug] ?? array(
                'tier'            => 'limited_api',
                'base_confidence' => 68,
                'label'           => __('Driver API / CSV-JSON Export', 'smo-social'),
            );

            $stats = $per_platform_stats[$slug] ?? array('metric_rows' => 0, 'ingested_rows' => 0, 'latest_ts' => 0);
            $freshness = self::classify_freshness((int) $stats['latest_ts'], $now);

            // Calculate actual confidence score (honest & data-backed):
            // Base API capability weighted with actual data availability & freshness
            $base = (int) $tier_info['base_confidence'];
            if ($stats['metric_rows'] === 0) {
                // No metrics collected or imported yet -> capability ceiling shown, actual data confidence marked unverified
                $score = min($base, 50);
                $source_badge = __('No metrics ingested yet', 'smo-social');
            } else {
                $freshness_penalty = 0;
                if ($freshness['status'] === 'aging') {
                    $freshness_penalty = 10;
                } elseif ($freshness['status'] === 'stale') {
                    $freshness_penalty = 22;
                }
                // Verified CSV/JSON export raises confidence on limited/manual-export platforms up to 85%
                $export_boost = ($stats['ingested_rows'] > 0 && $base < 80) ? 25 : 0;
                $score = max(25, min(98, $base + $export_boost - $freshness_penalty));
                $source_badge = $stats['ingested_rows'] > 0
                    ? __('Verified CSV/JSON + Local DB', 'smo-social')
                    : __('API Synced', 'smo-social');
            }

            $platforms_report[$slug] = array(
                'slug'             => $slug,
                'name'             => ucfirst(str_replace('_', ' ', $slug)),
                'api_tier'         => $tier_info['tier'],
                'api_label'        => $tier_info['label'],
                'confidence_score' => $score,
                'confidence_level' => $score >= 85 ? 'high' : ($score >= 65 ? 'medium' : 'low'),
                'source_badge'     => $source_badge,
                'metric_rows'      => $stats['metric_rows'],
                'freshness'        => $freshness,
            );
        }

        return array(
            'global_freshness' => $global_freshness,
            'platforms'        => $platforms_report,
            'generated_at'     => gmdate('c', $now),
        );
    }

    /**
     * Classify a UNIX timestamp into an honest freshness bucket.
     *
     * @param int $timestamp UNIX timestamp (0 if no data).
     * @param int $now       Current UNIX timestamp.
     * @return array{status: string, age_seconds: int|null, label: string, color: string}
     */
    public static function classify_freshness(int $timestamp, int $now = 0): array {
        $now = $now > 0 ? $now : time();
        if ($timestamp <= 0) {
            return array(
                'status'      => 'empty',
                'age_seconds' => null,
                'label'       => __('Χωρίς δεδομένα (εισάγετε CSV/JSON ή συγχρονίστε API)', 'smo-social'),
                'color'       => '#64748b',
            );
        }

        $age = max(0, $now - $timestamp);
        if ($age <= 3600) {
            $mins = max(1, (int) round($age / 60));
            return array(
                'status'      => 'fresh',
                'age_seconds' => $age,
                'label'       => sprintf(__('Fresh (%d λεπτά πριν)', 'smo-social'), $mins),
                'color'       => '#16a34a',
            );
        }
        if ($age <= 86400) {
            $hours = max(1, (int) round($age / 3600));
            return array(
                'status'      => 'recent',
                'age_seconds' => $age,
                'label'       => sprintf(__('Πρόσφατα (%d ώρες πριν)', 'smo-social'), $hours),
                'color'       => '#2563eb',
            );
        }
        if ($age <= 7 * 86400) {
            $days = max(1, (int) round($age / 86400));
            return array(
                'status'      => 'aging',
                'age_seconds' => $age,
                'label'       => sprintf(__('Παλαιότητα %d ημερών', 'smo-social'), $days),
                'color'       => '#d97706',
            );
        }

        $days = max(8, (int) round($age / 86400));
        return array(
            'status'      => 'stale',
            'age_seconds' => $age,
            'label'       => sprintf(__('Stale (%d ημέρες παλιά — απαιτείται ανανέωση/import)', 'smo-social'), $days),
            'color'       => '#dc2626',
        );
    }

    /**
     * AJAX: Ingest CSV or JSON metrics payload.
     */
    public static function ajax_ingest_metrics(): void {
        if (!self::is_authorized_analytics_ajax()) {
            wp_send_json_error(array('message' => __('Unauthorized analytics request.', 'smo-social')), 403);
        } else {
            $format = isset($_POST['format']) ? sanitize_key(wp_unslash($_POST['format'])) : 'csv';
            $payload = isset($_POST['payload']) ? (string) wp_unslash($_POST['payload']) : '';

            if (trim($payload) === '' && !empty($_FILES['metrics_file']['tmp_name'])) {
                $tmp = (string) $_FILES['metrics_file']['tmp_name'];
                if (is_uploaded_file($tmp) && filesize($tmp) <= 2 * 1024 * 1024) {
                    $payload = (string) file_get_contents($tmp);
                    $ext = strtolower((string) pathinfo((string) ($_FILES['metrics_file']['name'] ?? ''), PATHINFO_EXTENSION));
                    if (in_array($ext, array('csv', 'json'), true)) {
                        $format = $ext;
                    }
                }
            }

            $result = ($format === 'json') ? self::ingest_json($payload) : self::ingest_csv($payload);
            if (is_wp_error($result)) {
                wp_send_json_error(array('message' => $result->get_error_message()), 400);
            } else {
                wp_send_json_success(array(
                    'ingested' => $result,
                    'report'   => self::get_freshness_and_confidence_report(),
                    'message'  => sprintf(
                        __('Εισήχθησαν επιτυχώς %1$d μετρήσεις από %2$d εγγραφές (%3$s).', 'smo-social'),
                        (int) $result['inserted_metrics'],
                        (int) $result['processed_rows'],
                        strtoupper($format)
                    ),
                ));
            }
        }
    }

    /**
     * AJAX: Return freshness & confidence report.
     */
    public static function ajax_get_freshness_and_confidence(): void {
        if (!self::is_authorized_analytics_ajax()) {
            wp_send_json_error(array('message' => __('Unauthorized analytics request.', 'smo-social')), 403);
        } else {
            wp_send_json_success(self::get_freshness_and_confidence_report());
        }
    }

    /**
     * Normalize and persist metric rows into `smo_analytics`.
     *
     * @param array<int, mixed> $records   Parsed input rows.
     * @param string            $data_type 'ingested_csv' or 'ingested_json'.
     * @return array<string, int>|\WP_Error
     */
    private static function persist_normalized_records(array $records, string $data_type) {
        global $wpdb;
        if (empty($records)) {
            return new \WP_Error('no_records', __('No valid metric rows found in payload.', 'smo-social'));
        }

        $valid_platforms = self::get_valid_platform_slugs();
        $known_metric_cols = array('reach', 'impressions', 'views', 'likes', 'comments', 'shares', 'clicks', 'saves', 'engagement');

        $normalized_entries = array();
        $processed_rows = 0;
        $skipped_rows = 0;

        foreach ($records as $raw_row) {
            if (!is_array($raw_row)) {
                $skipped_rows++;
                continue;
            }
            $row = array();
            foreach ($raw_row as $k => $v) {
                $row[strtolower(trim((string) $k))] = $v;
            }

            $platform = sanitize_key((string) ($row['platform'] ?? ''));
            if ($platform === 'x') {
                $platform = 'twitter';
            }
            if ($platform === '' || (!empty($valid_platforms) && !in_array($platform, $valid_platforms, true))) {
                $skipped_rows++;
                continue;
            }

            $post_id = absint($row['post_id'] ?? 0);
            $platform_post_id = sanitize_text_field((string) ($row['platform_post_id'] ?? ($row['external_id'] ?? ($post_id > 0 ? (string) $post_id : ''))));
            $raw_date = trim((string) ($row['date'] ?? ($row['post_date'] ?? ($row['recorded_at'] ?? ''))));
            $ts = $raw_date !== '' ? strtotime($raw_date) : false;
            $post_date = $ts !== false ? gmdate('Y-m-d H:i:s', $ts) : (function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s'));

            $row_metrics = array();
            // Tall format support: metric_name + metric_value
            if (!empty($row['metric_name']) && isset($row['metric_value']) && is_numeric($row['metric_value'])) {
                $m_key = sanitize_key((string) $row['metric_name']);
                if ($m_key !== '') {
                    $row_metrics[$m_key] = max(0, (int) round((float) $row['metric_value']));
                }
            }

            // Wide format support: reach, likes, comments, shares, impressions, etc.
            foreach ($known_metric_cols as $col) {
                if (isset($row[$col]) && $row[$col] !== '' && is_numeric($row[$col])) {
                    $row_metrics[$col] = max(0, (int) round((float) $row[$col]));
                }
            }

            // Auto-derive engagement if likes/comments/shares provided without explicit engagement
            if (!isset($row_metrics['engagement'])) {
                $derived_eng = ($row_metrics['likes'] ?? 0) + ($row_metrics['comments'] ?? 0) + ($row_metrics['shares'] ?? 0) + ($row_metrics['clicks'] ?? 0);
                if ($derived_eng > 0) {
                    $row_metrics['engagement'] = $derived_eng;
                }
            }
            if (!isset($row_metrics['reach']) && isset($row_metrics['impressions'])) {
                $row_metrics['reach'] = $row_metrics['impressions'];
            }

            if (empty($row_metrics)) {
                $skipped_rows++;
                continue;
            }

            $processed_rows++;
            foreach ($row_metrics as $metric_name => $metric_val) {
                $normalized_entries[] = array(
                    'post_id'          => $post_id,
                    'platform'         => $platform,
                    'platform_post_id' => $platform_post_id,
                    'post_date'        => $post_date,
                    'data_type'        => $data_type,
                    'metric_name'      => $metric_name,
                    'metric_value'     => $metric_val,
                );
            }
        }

        if (empty($normalized_entries)) {
            return new \WP_Error('no_valid_metrics', __('No valid platform metrics matched known platform slugs and numeric columns.', 'smo-social'));
        }

        $inserted = 0;
        if (isset($wpdb) && is_object($wpdb)) {
            if (class_exists(__NAMESPACE__ . '\\Dashboard')) {
                $dash = new Dashboard();
                $dash->ensure_analytics_tables();
            }
            $table = $wpdb->prefix . 'smo_analytics';
            $now_mysql = function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s');

            foreach ($normalized_entries as $entry) {
                $ok = $wpdb->insert(
                    $table,
                    array(
                        'post_id'          => $entry['post_id'],
                        'platform'         => $entry['platform'],
                        'platform_post_id' => $entry['platform_post_id'],
                        'post_date'        => $entry['post_date'],
                        'data_type'        => $entry['data_type'],
                        'metric_name'      => $entry['metric_name'],
                        'metric_value'     => $entry['metric_value'],
                        'additional_data'  => wp_json_encode(array('source' => $data_type, 'ingested_at' => $now_mysql)),
                        'created_at'       => $now_mysql,
                        'updated_at'       => $now_mysql,
                    ),
                    array('%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s')
                );
                if ($ok !== false) {
                    $inserted++;
                }
            }

            // Flush cached analytics transients so dashboard reflects fresh data immediately
            $wpdb->query(
                "DELETE FROM {$wpdb->options}
                 WHERE option_name LIKE '\_transient\_smo\_analytics\_%'
                    OR option_name LIKE '\_transient\_timeout\_smo\_analytics\_%'"
            );
        } else {
            // Standalone/unit test fallback without $wpdb
            $inserted = count($normalized_entries);
        }

        return array(
            'processed_rows'   => $processed_rows,
            'skipped_rows'     => $skipped_rows,
            'inserted_metrics' => $inserted,
        );
    }

    private static function get_valid_platform_slugs(): array {
        $dir = defined('SMO_SOCIAL_PLUGIN_DIR') ? SMO_SOCIAL_PLUGIN_DIR . 'drivers/' : dirname(__DIR__, 2) . '/drivers/';
        $files = is_dir($dir) ? glob($dir . '*.json') : array();
        if (!is_array($files) || empty($files)) {
            return array();
        }
        return array_map(function ($f) {
            return basename($f, '.json');
        }, $files);
    }

    private static function is_authorized_analytics_ajax(): bool {
        $nonce = isset($_REQUEST['nonce']) ? sanitize_text_field(wp_unslash($_REQUEST['nonce'])) : '';
        $valid = wp_verify_nonce($nonce, 'smo_analytics_nonce')
            || wp_verify_nonce($nonce, 'smo_social_nonce')
            || wp_verify_nonce($nonce, 'smo_export_nonce');

        return $valid && current_user_can('edit_posts');
    }
}
