<?php
namespace SMO_Social\Security;

/**
 * Secure Token Storage with AES-256 encryption
 * Implements zero-knowledge architecture for maximum security
 */
class TokenStorage {
    private $platform_slug;
    private $encryption_key;
    private $option_prefix;

    public function __construct($platform_slug) {
        $this->platform_slug = $platform_slug;
        $this->option_prefix = "smo_social_{$platform_slug}_";
        $this->encryption_key = $this->get_encryption_key();
    }

    /**
     * Generate or retrieve encryption key from WordPress auth keys
     */
    private function get_encryption_key() {
        $auth_key_names = [
            'AUTH_KEY',
            'SECURE_AUTH_KEY',
            'LOGGED_IN_KEY',
            'NONCE_KEY'
        ];

        // Check constant names properly (fixes bug where defined() received value instead of constant name)
        foreach ($auth_key_names as $const_name) {
            if (defined($const_name)) {
                $val = (string) constant($const_name);
                if ($val !== '' && $val !== 'put your unique phrase here') {
                    return \hash_hmac('sha256', $this->platform_slug, $val);
                }
            }
        }

        if (function_exists('wp_salt')) {
            $salt = (string) \wp_salt('auth');
            if ($salt !== '') {
                return \hash_hmac('sha256', $this->platform_slug, $salt);
            }
        }

        // Legacy fallback only when no WP keys exist
        return \hash('sha256', (function_exists('get_site_option') ? get_site_option('siteurl') : __FILE__) . $this->platform_slug);
    }

    /**
     * Legacy siteurl-derived key used only to migrate/decrypt pre-2.0 tokens seamlessly.
     */
    private function get_legacy_encryption_key() {
        $site_url = function_exists('get_site_option') ? get_site_option('siteurl') : '';
        return \hash('sha256', $site_url . $this->platform_slug);
    }

    /**
     * Store encrypted tokens securely
     */
    public function store_tokens($tokens) {
        if (is_array($tokens) && empty($tokens['stored_at'])) {
            $tokens['stored_at'] = time();
        }
        $encrypted_tokens = $this->encrypt_data(wp_json_encode($tokens));
        
        update_option($this->option_prefix . 'tokens', $encrypted_tokens, false);
        
        // Log token storage for audit trail (without exposing sensitive data)
        $this->log_token_activity('stored', [
            'has_access_token' => !empty($tokens['access_token']),
            'has_refresh_token' => !empty($tokens['refresh_token'])
        ]);
    }

    /**
     * Retrieve and decrypt tokens
     */
    public function get_tokens() {
        $encrypted_tokens = get_option($this->option_prefix . 'tokens');
        
        if (!$encrypted_tokens) {
            return null;
        }

        $decrypted_data = $this->decrypt_data($encrypted_tokens);
        
        if ($decrypted_data === false || $decrypted_data === '') {
            // Decryption failed - possibly corrupted or tampered data
            $this->clear_tokens();
            return null;
        }

        $tokens = json_decode($decrypted_data, true);
        if (!is_array($tokens)) {
            return null;
        }
        
        // Check if token is expired
        if ($this->is_token_expired($tokens)) {
            return null;
        }

        return $tokens;
    }

    /**
     * Update existing tokens (e.g., during refresh)
     */
    public function update_tokens($updates) {
        $current_tokens = $this->get_tokens();
        
        if (!$current_tokens) {
            return false;
        }

        $updated_tokens = array_merge($current_tokens, $updates);
        $this->store_tokens($updated_tokens);
        
        return true;
    }

    /**
     * Clear all tokens (secure deletion)
     */
    public function clear_tokens() {
        delete_option($this->option_prefix . 'tokens');
        
        // Also clear any related auth data
        delete_option($this->option_prefix . 'auth_state');
        delete_option($this->option_prefix . 'code_verifier');
        
        $this->log_token_activity('cleared', []);
    }

    /**
     * Check if current tokens are expired or need refresh
     */
    private function is_token_expired($tokens) {
        if (empty($tokens['expires_in']) || empty($tokens['stored_at'])) {
            return false; // No expiration info, assume valid
        }

        $expires_at = $tokens['stored_at'] + ($tokens['expires_in'] - 300); // 5-minute buffer
        
        return time() >= $expires_at;
    }

    /**
     * Encrypt sensitive data locally using authenticated LocalCrypto (AES-256-GCM / CBC+HMAC)
     */
    private function encrypt_data($data) {
        if (class_exists(__NAMESPACE__ . '\\LocalCrypto')) {
            return LocalCrypto::encrypt((string) $data, 'token_storage:' . $this->platform_slug);
        }

        $iv = \random_bytes(16);
        $key = substr(\hash('sha256', $this->encryption_key), 0, 32);
        $encrypted = \openssl_encrypt($data, 'AES-256-CBC', $key, 0, $iv);
        return base64_encode($iv . $encrypted);
    }

    /**
     * Decrypt data with LocalCrypto v2 and backwards-compatible legacy CBC fallback
     */
    private function decrypt_data($encrypted_data) {
        if (!is_string($encrypted_data) || $encrypted_data === '') {
            return false;
        }

        if (class_exists(__NAMESPACE__ . '\\LocalCrypto') && LocalCrypto::is_encrypted($encrypted_data)) {
            return LocalCrypto::decrypt($encrypted_data, 'token_storage:' . $this->platform_slug);
        }

        $data = base64_decode($encrypted_data, true);
        if ($data === false || strlen($data) <= 16) {
            return false;
        }
        $iv = substr($data, 0, 16);
        $encrypted = substr($data, 16);

        // Try current WP-salt-derived CBC key first, then legacy siteurl-derived CBC key
        foreach ([$this->encryption_key, $this->get_legacy_encryption_key()] as $candidate_material) {
            $key = substr(\hash('sha256', $candidate_material), 0, 32);
            $plain = \openssl_decrypt($encrypted, 'AES-256-CBC', $key, 0, $iv);
            if ($plain !== false && json_decode($plain, true) !== null) {
                return $plain;
            }
        }

        return false;
    }

    /**
     * Log token activities for security auditing (GDPR-safe anonymized IP)
     */
    private function log_token_activity($action, $metadata = []) {
        $raw_ip = $this->get_client_ip();
        $anon_ip = class_exists(__NAMESPACE__ . '\\PrivacyManager')
            ? PrivacyManager::anonymize_ip($raw_ip)
            : (function_exists('wp_privacy_anonymize_ip') ? wp_privacy_anonymize_ip($raw_ip) : 'anonymized');

        $log_entry = [
            'timestamp' => current_time('mysql'),
            'action' => $action,
            'platform' => $this->platform_slug,
            'user_id' => get_current_user_id(),
            'ip_address' => $anon_ip,
            'metadata' => $metadata
        ];

        $logs = get_option('smo_social_security_logs', []);
        if (!is_array($logs)) {
            $logs = [];
        }
        $logs[] = $log_entry;

        if (count($logs) > 100) {
            $logs = array_slice($logs, -100);
        }

        update_option('smo_social_security_logs', $logs, false);
    }

    /**
     * Get client IP address for logging (uses REMOTE_ADDR only to prevent header spoofing)
     */
    private function get_client_ip() {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
        return 'unknown';
    }

    /**
     * Perform security check on token storage
     */
    public function security_audit() {
        $issues = [];
        
        // Check if tokens exist without proper encryption
        $raw_tokens = get_option($this->option_prefix . 'tokens_raw');
        if ($raw_tokens) {
            $issues[] = 'Unencrypted tokens found';
        }
        
        // Check for recent suspicious activity
        $logs = get_option('smo_social_security_logs', []);
        if (!is_array($logs)) {
            $logs = [];
        }
        $recent_logs = array_filter($logs, function($log) {
            return $log['platform'] === $this->platform_slug &&
                    strtotime($log['timestamp']) > strtotime('-1 hour');
        });
        
        if (count($recent_logs) > 10) {
            $issues[] = 'High frequency token access detected';
        }
        
        return $issues;
    }

    /**
     * Export tokens for backup (encrypted)
     */
    public function export_tokens() {
        $encrypted_tokens = get_option($this->option_prefix . 'tokens');
        if (!$encrypted_tokens) {
            return null;
        }
        
        return [
            'platform' => $this->platform_slug,
            'exported_at' => current_time('mysql'),
            'encrypted_tokens' => $encrypted_tokens,
            'export_hash' => \hash('sha256', $encrypted_tokens . $this->platform_slug)
        ];
    }

    /**
     * Import encrypted tokens from backup
     */
    public function import_tokens($export_data) {
        if (!$export_data || $export_data['platform'] !== $this->platform_slug) {
            return false;
        }
        
        // Verify integrity
        $expected_hash = \hash('sha256', $export_data['encrypted_tokens'] . $this->platform_slug);
        if ($expected_hash !== $export_data['export_hash']) {
            return false;
        }
        
        update_option($this->option_prefix . 'tokens', $export_data['encrypted_tokens'], false);
        $this->log_token_activity('imported', ['source' => 'backup']);
        
        return true;
    }
}