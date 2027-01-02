<?php
/**
 * Privacy-First & GDPR Manager
 *
 * Enforces GDPR-by-design principles:
 * - Zero telemetry / zero unsolicited data sent to third parties
 * - Local encrypted token & API key storage audit
 * - Transparent deletion of stored tokens & logs (UI + AJAX + WP Personal Data Eraser/Exporter)
 * - IP anonymization in activity/security logs
 *
 * @package SMO_Social
 * @subpackage Security
 * @license GPL-3.0-or-later
 */

namespace SMO_Social\Security;

if (!defined('ABSPATH')) {
    exit;
}

class PrivacyManager {

    /**
     * Register WordPress GDPR hooks and AJAX handlers.
     */
    public static function init(): void {
        if (!function_exists('add_action') || !function_exists('add_filter')) {
            return;
        }

        add_action('admin_init', array(__CLASS__, 'register_privacy_policy_content'));
        add_filter('wp_privacy_personal_data_exporters', array(__CLASS__, 'register_data_exporter'));
        add_filter('wp_privacy_personal_data_erasers', array(__CLASS__, 'register_data_eraser'));

        add_action('wp_ajax_smo_privacy_status', array(__CLASS__, 'ajax_get_privacy_status'));
        add_action('wp_ajax_smo_privacy_purge_tokens', array(__CLASS__, 'ajax_purge_all_tokens'));
        add_action('wp_ajax_smo_privacy_purge_logs', array(__CLASS__, 'ajax_purge_all_logs'));
    }

    /**
     * Anonymize an IP address according to GDPR settings (default ON).
     *
     * @param string $ip Raw IP address.
     * @return string Anonymized IP or 'anonymized'.
     */
    public static function anonymize_ip(string $ip): string {
        $strict_privacy = (bool) get_option('smo_social_gdpr_anonymize_ips', true);
        if (!$strict_privacy) {
            return $ip;
        }
        if ($ip === '' || $ip === 'unknown') {
            return 'anonymized';
        }
        if (function_exists('wp_privacy_anonymize_ip')) {
            $anon = wp_privacy_anonymize_ip($ip);
            return $anon !== '' ? $anon : '0.0.0.0';
        }
        return '0.0.0.0';
    }

    /**
     * Return transparent inventory of locally stored tokens, secrets, and logs.
     *
     * @return array<string, mixed>
     */
    public static function get_privacy_inventory(): array {
        global $wpdb;

        $platform_tokens_db = 0;
        $social_accounts_db = 0;
        $activity_logs_db = 0;
        $health_logs_db = 0;

        if (isset($wpdb) && is_object($wpdb)) {
            $tokens_table = $wpdb->prefix . 'smo_platform_tokens';
            if (self::table_exists($tokens_table)) {
                $platform_tokens_db = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$tokens_table}`");
            }

            $accounts_table = $wpdb->prefix . 'smo_social_accounts';
            if (self::table_exists($accounts_table)) {
                $social_accounts_db = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$accounts_table}`");
            }

            $activity_table = $wpdb->prefix . 'smo_activity_logs';
            if (self::table_exists($activity_table)) {
                $activity_logs_db = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$activity_table}`");
            }

            $health_table = $wpdb->prefix . 'smo_health_logs';
            if (self::table_exists($health_table)) {
                $health_logs_db = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$health_table}`");
            }
        }

        // Count option-stored encrypted platform tokens
        $option_token_count = 0;
        if (isset($wpdb) && is_object($wpdb)) {
            $option_token_count = (int) $wpdb->get_var(
                "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'smo\_social\_%\_tokens'"
            );
        }

        // Count configured AI provider keys
        $ai_keys_count = 0;
        if (class_exists('\SMO_Social\AI\ProvidersConfig')) {
            foreach (\SMO_Social\AI\ProvidersConfig::get_all_providers() as $pconf) {
                if (!empty($pconf['key_option'])) {
                    $val = trim((string) get_option($pconf['key_option'], ''));
                    if ($val !== '') {
                        $ai_keys_count++;
                    }
                }
            }
        }

        // Count platform OAuth client secrets
        $platform_settings = get_option('smo_social_platform_settings', array());
        $oauth_app_secrets = 0;
        if (is_array($platform_settings)) {
            foreach ($platform_settings as $ps) {
                if (!empty($ps['client_secret'])) {
                    $oauth_app_secrets++;
                }
            }
        }

        // Count security log entries & file logs
        $security_logs = get_option('smo_social_security_logs', array());
        $security_logs_count = is_array($security_logs) ? count($security_logs) : 0;

        $postmeta_logs_count = 0;
        if (isset($wpdb) && is_object($wpdb)) {
            $postmeta_logs_count = (int) $wpdb->get_var(
                "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_smo_activity_logs'"
            );
        }

        $log_files_count = count(self::get_log_files());

        return array(
            'telemetry_enabled'   => false,
            'third_party_sharing' => false,
            'encryption_cipher'   => (function_exists('openssl_get_cipher_methods') && in_array('aes-256-gcm', array_map('strtolower', openssl_get_cipher_methods()), true))
                ? 'AES-256-GCM (Authenticated)'
                : 'AES-256-CBC + HMAC-SHA256',
            'ip_anonymization'    => (bool) get_option('smo_social_gdpr_anonymize_ips', true),
            'tokens' => array(
                'platform_tokens_db' => $platform_tokens_db,
                'social_accounts_db' => $social_accounts_db,
                'option_tokens'      => $option_token_count,
                'oauth_app_secrets'  => $oauth_app_secrets,
                'ai_provider_keys'   => $ai_keys_count,
                'total'              => $platform_tokens_db + $social_accounts_db + $option_token_count + $oauth_app_secrets + $ai_keys_count,
            ),
            'logs' => array(
                'activity_logs_db' => $activity_logs_db,
                'health_logs_db'   => $health_logs_db,
                'security_logs'    => $security_logs_count,
                'postmeta_logs'    => $postmeta_logs_count,
                'log_files'        => $log_files_count,
                'total'            => $activity_logs_db + $health_logs_db + $security_logs_count + $postmeta_logs_count + $log_files_count,
            ),
        );
    }

    /**
     * Transparently delete all stored tokens (and optionally AI keys & OAuth app secrets).
     *
     * @param bool $include_ai_and_app_secrets Also wipe AI API keys and OAuth client secrets.
     * @return array<string, int> Counts of removed items.
     */
    public static function purge_all_tokens(bool $include_ai_and_app_secrets = true): array {
        global $wpdb;
        $deleted = array(
            'platform_tokens' => 0,
            'social_accounts' => 0,
            'option_tokens'   => 0,
            'app_secrets'     => 0,
            'ai_keys'         => 0,
        );

        if (isset($wpdb) && is_object($wpdb)) {
            $tokens_table = $wpdb->prefix . 'smo_platform_tokens';
            if (self::table_exists($tokens_table)) {
                $deleted['platform_tokens'] = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$tokens_table}`");
                $wpdb->query("TRUNCATE TABLE `{$tokens_table}`");
            }

            $accounts_table = $wpdb->prefix . 'smo_social_accounts';
            if (self::table_exists($accounts_table)) {
                $deleted['social_accounts'] = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$accounts_table}`");
                $wpdb->query("TRUNCATE TABLE `{$accounts_table}`");
            }

            $deleted['option_tokens'] = (int) $wpdb->query(
                "DELETE FROM {$wpdb->options}
                 WHERE option_name LIKE 'smo\_social\_%\_tokens'
                    OR option_name LIKE 'smo\_social\_%\_auth\_state'
                    OR option_name LIKE 'smo\_social\_%\_code\_verifier'
                    OR option_name LIKE '\_transient\_smo\_token\_%'
                    OR option_name LIKE '\_transient\_timeout\_smo\_token\_%'
                    OR option_name LIKE '\_transient\_smo\_oauth\_state\_%'
                    OR option_name LIKE '\_transient\_timeout\_smo\_oauth\_state\_%'"
            );
        }

        delete_option('smo_social_credentials');

        if ($include_ai_and_app_secrets) {
            $platform_settings = get_option('smo_social_platform_settings', array());
            if (is_array($platform_settings) && !empty($platform_settings)) {
                foreach ($platform_settings as $slug => $cfg) {
                    if (!empty($cfg['client_secret'])) {
                        $deleted['app_secrets']++;
                        unset($platform_settings[$slug]['client_secret']);
                    }
                }
                update_option('smo_social_platform_settings', $platform_settings, false);
            }

            if (class_exists('\SMO_Social\AI\ProvidersConfig')) {
                foreach (\SMO_Social\AI\ProvidersConfig::get_all_providers() as $pid => $pconf) {
                    if (!empty($pconf['key_option']) && get_option($pconf['key_option'], '') !== '') {
                        delete_option($pconf['key_option']);
                        $deleted['ai_keys']++;
                    }
                    $cfg_opt = 'smo_social_' . $pid . '_config';
                    $prov_cfg = get_option($cfg_opt, null);
                    if (is_array($prov_cfg) && !empty($prov_cfg['api_key'])) {
                        unset($prov_cfg['api_key']);
                        update_option($cfg_opt, $prov_cfg, false);
                    }
                }
            }

            if (isset($wpdb) && is_object($wpdb)) {
                $ai_table = $wpdb->prefix . 'smo_ai_providers';
                if (self::table_exists($ai_table)) {
                    $wpdb->query("UPDATE `{$ai_table}` SET api_key = ''");
                }
                $shortener_table = $wpdb->prefix . 'smo_url_shorteners';
                if (self::table_exists($shortener_table)) {
                    $wpdb->query("UPDATE `{$shortener_table}` SET api_key = ''");
                }
            }
        }

        return $deleted;
    }

    /**
     * Transparently delete all activity logs, security logs, health logs, and log files.
     *
     * @return array<string, int> Counts of removed items.
     */
    public static function purge_all_logs(): array {
        global $wpdb;
        $deleted = array(
            'activity_logs' => 0,
            'health_logs'   => 0,
            'security_logs' => 0,
            'postmeta_logs' => 0,
            'log_files'     => 0,
        );

        if (isset($wpdb) && is_object($wpdb)) {
            $activity_table = $wpdb->prefix . 'smo_activity_logs';
            if (self::table_exists($activity_table)) {
                $deleted['activity_logs'] = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$activity_table}`");
                $wpdb->query("TRUNCATE TABLE `{$activity_table}`");
            }

            $health_table = $wpdb->prefix . 'smo_health_logs';
            if (self::table_exists($health_table)) {
                $deleted['health_logs'] = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$health_table}`");
                $wpdb->query("TRUNCATE TABLE `{$health_table}`");
            }

            $sec_table = $wpdb->prefix . 'smo_security_logs';
            if (self::table_exists($sec_table)) {
                $wpdb->query("TRUNCATE TABLE `{$sec_table}`");
            }

            $deleted['postmeta_logs'] = (int) $wpdb->query(
                "DELETE FROM {$wpdb->postmeta} WHERE meta_key = '_smo_activity_logs'"
            );
        }

        $security_logs = get_option('smo_social_security_logs', array());
        $deleted['security_logs'] = is_array($security_logs) ? count($security_logs) : 0;
        delete_option('smo_social_security_logs');

        foreach (self::get_log_files() as $file) {
            if (@unlink($file)) {
                $deleted['log_files']++;
            }
        }

        return $deleted;
    }

    /**
     * Register privacy policy guidance in WordPress Settings -> Privacy -> Policy Guide.
     */
    public static function register_privacy_policy_content(): void {
        if (!function_exists('wp_add_privacy_policy_content')) {
            return;
        }

        $content = '<p>' . esc_html__(
            'SMO Social is privacy-first by design: it sends zero telemetry, usage analytics, or personal data to third-party servers owned by the plugin author.',
            'smo-social'
        ) . '</p>'
        . '<p>' . esc_html__(
            'Social media OAuth tokens and AI provider API keys configured by site administrators are encrypted locally in your WordPress database using authenticated AES-256 encryption derived from your site cryptographic keys. Data is transmitted externally only to the social networks or AI providers you explicitly connect and trigger.',
            'smo-social'
        ) . '</p>'
        . '<p>' . esc_html__(
            'Administrators can inspect and permanently purge all stored tokens and activity/security logs at any time under SMO Social -> Settings -> Privacy & GDPR, or via WordPress Personal Data Erasure tools.',
            'smo-social'
        ) . '</p>';

        wp_add_privacy_policy_content('SMO Social', wp_kses_post($content));
    }

    /**
     * Register WordPress GDPR Personal Data Exporter.
     *
     * @param array $exporters Registered exporters.
     * @return array
     */
    public static function register_data_exporter(array $exporters): array {
        $exporters['smo-social'] = array(
            'exporter_friendly_name' => __('SMO Social Posts & Activity Logs', 'smo-social'),
            'callback'               => array(__CLASS__, 'export_personal_data'),
        );
        return $exporters;
    }

    /**
     * Register WordPress GDPR Personal Data Eraser.
     *
     * @param array $erasers Registered erasers.
     * @return array
     */
    public static function register_data_eraser(array $erasers): array {
        $erasers['smo-social'] = array(
            'eraser_friendly_name' => __('SMO Social Tokens & Activity Logs', 'smo-social'),
            'callback'             => array(__CLASS__, 'erase_personal_data'),
        );
        return $erasers;
    }

    /**
     * Export user-associated SMO Social records for GDPR requests.
     *
     * @param string $email_address User email.
     * @param int    $page          Batch page.
     * @return array
     */
    public static function export_personal_data(string $email_address, int $page = 1): array {
        $export_items = array();
        $user = get_user_by('email', $email_address);
        if (!$user) {
            return array('data' => array(), 'done' => true);
        }

        global $wpdb;
        $activity_table = $wpdb->prefix . 'smo_activity_logs';
        if (self::table_exists($activity_table)) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT id, action, resource_type, created_at FROM `{$activity_table}` WHERE user_id = %d ORDER BY id DESC LIMIT 200",
                (int) $user->ID
            ), 'ARRAY_A');

            foreach ((array) $rows as $row) {
                $export_items[] = array(
                    'group_id'    => 'smo-social-activity',
                    'group_label' => __('SMO Social Activity Logs', 'smo-social'),
                    'item_id'     => 'smo-activity-' . $row['id'],
                    'data'        => array(
                        array('name' => __('Action', 'smo-social'), 'value' => (string) $row['action']),
                        array('name' => __('Resource', 'smo-social'), 'value' => (string) ($row['resource_type'] ?? '')),
                        array('name' => __('Timestamp', 'smo-social'), 'value' => (string) $row['created_at']),
                    ),
                );
            }
        }

        return array(
            'data' => $export_items,
            'done' => true,
        );
    }

    /**
     * Erase user-associated SMO Social tokens and logs for GDPR Right-to-Erasure requests.
     *
     * @param string $email_address User email.
     * @param int    $page          Batch page.
     * @return array
     */
    public static function erase_personal_data(string $email_address, int $page = 1): array {
        $user = get_user_by('email', $email_address);
        if (!$user) {
            return array('items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true);
        }

        global $wpdb;
        $removed = 0;

        $tokens_table = $wpdb->prefix . 'smo_platform_tokens';
        if (self::table_exists($tokens_table)) {
            $removed += (int) $wpdb->delete($tokens_table, array('user_id' => (int) $user->ID), array('%d'));
        }

        $activity_table = $wpdb->prefix . 'smo_activity_logs';
        if (self::table_exists($activity_table)) {
            $removed += (int) $wpdb->delete($activity_table, array('user_id' => (int) $user->ID), array('%d'));
        }

        $removed += (int) $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key LIKE %s",
            (int) $user->ID,
            $wpdb->esc_like('smo_') . '%'
        ));

        return array(
            'items_removed'  => $removed > 0,
            'items_retained' => false,
            'messages'       => array(),
            'done'           => true,
        );
    }

    /**
     * AJAX: Get privacy inventory status.
     */
    public static function ajax_get_privacy_status(): void {
        $error = self::check_admin_ajax_error();
        if ($error !== null) {
            wp_send_json_error(array('message' => $error), 403);
        } else {
            wp_send_json_success(self::get_privacy_inventory());
        }
    }

    /**
     * AJAX: Transparently purge all stored tokens & secrets.
     */
    public static function ajax_purge_all_tokens(): void {
        $error = self::check_admin_ajax_error();
        if ($error !== null) {
            wp_send_json_error(array('message' => $error), 403);
        } else {
            $include_all = !isset($_POST['include_ai']) || filter_var(wp_unslash($_POST['include_ai']), FILTER_VALIDATE_BOOLEAN);
            $deleted = self::purge_all_tokens($include_all);

            wp_send_json_success(array(
                'deleted'   => $deleted,
                'inventory' => self::get_privacy_inventory(),
                'message'   => __('All stored platform tokens and encrypted API credentials have been permanently deleted.', 'smo-social'),
            ));
        }
    }

    /**
     * AJAX: Transparently purge all activity & security logs.
     */
    public static function ajax_purge_all_logs(): void {
        $error = self::check_admin_ajax_error();
        if ($error !== null) {
            wp_send_json_error(array('message' => $error), 403);
        } else {
            $deleted = self::purge_all_logs();

            wp_send_json_success(array(
                'deleted'   => $deleted,
                'inventory' => self::get_privacy_inventory(),
                'message'   => __('All activity, health, and security logs have been permanently deleted.', 'smo-social'),
            ));
        }
    }

    /**
     * Verify nonce and manage_options capability for privacy actions.
     *
     * @return string|null Null when authorized, error message otherwise.
     */
    private static function check_admin_ajax_error(): ?string {
        $nonce = isset($_REQUEST['nonce']) ? sanitize_text_field(wp_unslash($_REQUEST['nonce'])) : '';
        $valid = wp_verify_nonce($nonce, 'smo_social_nonce')
            || wp_verify_nonce($nonce, 'smo_content_import_enhanced')
            || wp_verify_nonce($nonce, 'smo_privacy_nonce');

        if (!$valid) {
            return __('Security check failed.', 'smo-social');
        }
        if (!current_user_can('manage_options')) {
            return __('Insufficient permissions.', 'smo-social');
        }
        return null;
    }

    private static function table_exists(string $table): bool {
        global $wpdb;
        return isset($wpdb) && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
    }

    /**
     * List plugin log files in uploads/smo-social/logs.
     *
     * @return string[]
     */
    private static function get_log_files(): array {
        if (!function_exists('wp_upload_dir')) {
            return array();
        }
        $upload = wp_upload_dir();
        if (empty($upload['basedir'])) {
            return array();
        }
        $logs_dir = trailingslashit($upload['basedir']) . 'smo-social/logs';
        if (!is_dir($logs_dir)) {
            return array();
        }
        $files = glob($logs_dir . '/*.log');
        return is_array($files) ? $files : array();
    }
}
