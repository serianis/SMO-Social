<?php
namespace SMOSocial\Admin;

use SMOSocial\Admin\Views\Common\AppLayout;

defined('ABSPATH') || exit;

final class Workspace {
    private const VIEWS = [
        'calendar' => 'Calendar', 'content-import' => 'ContentImport',
        'templates' => 'Templates', 'reports' => 'Reports',
    ];

    public static function assets($hook) {
        if (str_ends_with($hook, 'smo-social-create')) {
            wp_enqueue_script('smo-utm', SMO_SOCIAL_PLUGIN_URL . 'assets/js/smo-utm.js', [], SMO_SOCIAL_VERSION, true);
        }
        foreach (array_keys(self::VIEWS) as $page) {
            if (str_ends_with($hook, 'smo-social-' . $page)) {
                wp_enqueue_style('smo-workspace', SMO_SOCIAL_PLUGIN_URL . 'assets/css/smo-workspace.css', [], SMO_SOCIAL_VERSION);
            }
        }
    }

    private static function authorize($page) {
        $cap = match ($page) {
            'reports' => 'view_smo_analytics',
            'content-import' => 'edit_posts',
            default => 'edit_smo_posts',
        };
        if (!isset(self::VIEWS[$page]) || !(current_user_can('manage_options') || current_user_can($cap))) {
            wp_die(esc_html__('Insufficient permissions.', 'smo-social'), '', ['response' => 403]);
        }
    }

    public static function render($page) {
        self::authorize($page);
        global $wpdb;
        $titles = [
            'calendar' => __('Calendar', 'smo-social'), 'content-import' => __('Content Import', 'smo-social'),
            'templates' => __('Templates', 'smo-social'), 'reports' => __('Reports', 'smo-social'),
        ];
        AppLayout::render_start($page, $titles[$page]);
        AppLayout::render_header(['title' => $titles[$page], 'icon' => ['calendar'=>'📅','content-import'=>'📥','templates'=>'📋','reports'=>'📊'][$page]]);
        echo '<div class="smo-workspace">';
        if (filter_input(INPUT_GET, 'saved', FILTER_VALIDATE_BOOLEAN)) {
            echo '<p role="status">' . esc_html__('Saved successfully.', 'smo-social') . '</p>';
        }
        require __DIR__ . '/Views/' . self::VIEWS[$page] . '.php';
        echo '</div>';
        AppLayout::render_end();
    }

    private static function form($operation, $id = 0) {
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="smo_workspace">
            <input type="hidden" name="operation" value="<?php echo esc_attr($operation); ?>">
            <input type="hidden" name="id" value="<?php echo absint($id); ?>">
            <?php wp_nonce_field('smo_' . $operation . '_' . $id, '_smo_nonce', false); ?>
        <?php
    }

    public static function submit() {
        global $wpdb;
        $op = sanitize_key(wp_unslash($_POST['operation'] ?? ''));
        $id = absint($_POST['id'] ?? 0);
        check_admin_referer('smo_' . $op . '_' . $id, '_smo_nonce');
        $page = match ($op) {
            'save', 'delete' => 'templates', 'move' => 'calendar',
            'import' => 'content-import', 'export' => 'reports', default => '',
        };
        self::authorize($page);
        $args = ['page' => 'smo-social-' . $page, 'saved' => 1];
        $ok = false;
        if ($op === 'export') {
            self::export(self::range($_POST), sanitize_key(wp_unslash($_POST['format'] ?? '')));
        } elseif ($op === 'import') {
            $ok = Importer::import(esc_url_raw(wp_unslash($_POST['url'] ?? ''), ['http','https']));
            if (is_wp_error($ok)) {
                wp_die(esc_html($ok->get_error_message()));
            }
            $args['imported'] = $ok;
            $ok = true;
        } elseif ($op === 'move') {
            $raw = sanitize_text_field(wp_unslash($_POST['when'] ?? ''));
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $raw, wp_timezone());
            if ($date && $date->format('Y-m-d\TH:i') === $raw && $date > current_datetime()) {
                $ok = \SMOSocial\Core\QueryStore::on($wpdb)->update($wpdb->prefix . 'smo_scheduled_posts',
                    ['scheduled_time' => $date->format('Y-m-d H:i:s')], ['id' => $id, 'status' => 'scheduled']);
                $args['month'] = $date->format('Y-m');
            }
        } else {
            $table = $wpdb->prefix . 'smo_post_templates';
            $where = ['id' => $id];
            if (!current_user_can('manage_options')) {
                $where['created_by'] = get_current_user_id();
            }
            if ($op === 'delete') {
                $ok = \SMOSocial\Core\QueryStore::on($wpdb)->delete($table, $where);
            } else {
                $name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
                $content = sanitize_textarea_field(wp_unslash($_POST['content'] ?? ''));
                if ($name !== '' && $content !== '') {
                    $row = compact('name', 'content');
                    $ok = $id ? \SMOSocial\Core\QueryStore::on($wpdb)->update($table, $row, $where) : \SMOSocial\Core\QueryStore::on($wpdb)->insert($table, $row + [
                        'created_by' => get_current_user_id(), 'user_id' => get_current_user_id(), 'category' => 'custom',
                    ]);
                }
            }
        }
        if (!$ok) {
            wp_die(esc_html__('No changes saved. Check the fields, permissions and schedule.', 'smo-social'));
        }
        wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
        exit;
    }

    public static function templates() {
        global $wpdb;
        return \SMOSocial\Core\QueryStore::on($wpdb)->rows(\SMOSocial\Core\QueryStore::on($wpdb)->bind(
            "SELECT id, name, content AS content_template, platform AS platforms, created_by
             FROM {{id}} WHERE status = 'active'
             AND (is_global = 1 OR created_by = %d OR %d = 1) ORDER BY name, id", [$wpdb->prefix . 'smo_post_templates'],
            get_current_user_id(), (int) current_user_can('manage_options')
        ), ARRAY_A);
    }

    public static function prefill($fallback) {
        if (filter_input(INPUT_GET, 'template_id', FILTER_VALIDATE_INT) && !filter_input(INPUT_GET, 'post_id', FILTER_VALIDATE_INT)) {
            foreach (self::templates() as $row) {
                if ((int) $row['id'] === absint(filter_input(INPUT_GET, 'template_id', FILTER_VALIDATE_INT))) {
                    return $row['content_template'];
                }
            }
        }
        return $fallback;
    }

    private static function range($input) {
        $now = current_datetime();
        $start = sanitize_text_field(wp_unslash($input['start_date'] ?? $now->modify('-29 days')->format('Y-m-d')));
        $end = sanitize_text_field(wp_unslash($input['end_date'] ?? $now->format('Y-m-d')));
        foreach ([$start, $end] as $day) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $day, wp_timezone());
            if (!$date || $date->format('Y-m-d') !== $day || $start > $end) {
                wp_die(esc_html__('Invalid date range.', 'smo-social'));
            }
        }
        return [$start, $end];
    }

    public static function report($start, $end) {
        global $wpdb;
        return \SMOSocial\Core\QueryStore::on($wpdb)->rows(\SMOSocial\Core\QueryStore::on($wpdb)->bind(
            "SELECT DATE(created_at) AS day, status, platforms, COUNT(*) AS posts
             FROM {{id}}
             WHERE created_at >= %s AND created_at < DATE_ADD(%s, INTERVAL 1 DAY)
             GROUP BY DATE(created_at), status, platforms ORDER BY day DESC, status, platforms", [$wpdb->prefix . 'smo_scheduled_posts'],
            $start, $end
        ), ARRAY_A);
    }

    public static function csv($stream, $rows) {
        fputcsv($stream, ['day','status','platforms','posts'], ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($stream, array_map(static function ($value) {
                return preg_match('/^[\x00-\x20]*[=+@-]/', $value) ? "'" . $value : $value;
            }, $row), ',', '"', '');
        }
    }

    private static function export(array $dates, string $format) {
        $rows = self::report(...$dates);
        $json = $format === 'json';
        nocache_headers();
        header('Content-Type: ' . ($json ? 'application/json' : 'text/csv') . '; charset=UTF-8');
        header('Content-Disposition: attachment; filename="smo-report.' . ($json ? 'json' : 'csv') . '"');
        if ($json) {
            echo wp_json_encode($rows);
        } else {
            self::csv(fopen('php://output', 'w'), $rows);
        }
        exit;
    }
}
