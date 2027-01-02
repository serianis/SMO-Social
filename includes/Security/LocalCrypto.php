<?php
/**
 * Local Authenticated Cryptography Helper (GDPR & Privacy-First)
 *
 * Encrypts and decrypts OAuth tokens, client secrets, and AI API keys locally
 * using WordPress cryptographic salts/keys (AES-256-GCM with AES-256-CBC + HMAC-SHA256 fallback).
 * Never transmits keys or secrets externally and never derives keys from public URLs alone.
 *
 * @package SMO_Social
 * @subpackage Security
 * @license GPL-3.0-or-later
 */

namespace SMO_Social\Security;

if (!defined('ABSPATH')) {
    exit;
}

class LocalCrypto {

    const PREFIX_GCM = 'smo:v2:gcm:';
    const PREFIX_CBC = 'smo:v2:cbc:';

    /**
     * Check whether a string is already encrypted with LocalCrypto v2 envelope.
     *
     * @param mixed $value Value to inspect.
     * @return bool
     */
    public static function is_encrypted($value): bool {
        if (!is_string($value) || $value === '') {
            return false;
        }
        return strpos($value, self::PREFIX_GCM) === 0 || strpos($value, self::PREFIX_CBC) === 0;
    }

    /**
     * Encrypt a plaintext secret locally using authenticated encryption.
     * Idempotent: returns already-encrypted v2 payloads unchanged.
     *
     * @param string $plaintext Secret value to encrypt.
     * @param string $context   Domain separation context (e.g. "token:twitter" or "ai:openai").
     * @return string Encrypted envelope string.
     */
    public static function encrypt(string $plaintext, string $context = 'default'): string {
        if ($plaintext === '' || self::is_encrypted($plaintext)) {
            return $plaintext;
        }

        if (!function_exists('openssl_encrypt')) {
            return $plaintext;
        }

        $enc_key = self::derive_key('enc:' . $context);
        $ciphers = array_map('strtolower', openssl_get_cipher_methods());

        if (in_array('aes-256-gcm', $ciphers, true)) {
            $iv = random_bytes(12);
            $tag = '';
            $ciphertext = openssl_encrypt(
                $plaintext,
                'aes-256-gcm',
                $enc_key,
                OPENSSL_RAW_DATA,
                $iv,
                $tag,
                $context,
                16
            );
            if ($ciphertext !== false && strlen($tag) === 16) {
                return self::PREFIX_GCM . base64_encode($iv . $tag . $ciphertext);
            }
        }

        // Authenticated fallback: AES-256-CBC + HMAC-SHA256 (Encrypt-then-MAC)
        $mac_key = self::derive_key('mac:' . $context);
        $iv = random_bytes(16);
        $ciphertext = openssl_encrypt($plaintext, 'AES-256-CBC', $enc_key, OPENSSL_RAW_DATA, $iv);
        if ($ciphertext === false) {
            return '';
        }
        $mac = hash_hmac('sha256', $iv . $ciphertext . $context, $mac_key, true);
        return self::PREFIX_CBC . base64_encode($iv . $mac . $ciphertext);
    }

    /**
     * Decrypt an encrypted secret locally.
     * Supports v2 GCM, v2 CBC+HMAC, and returns legacy plaintext unchanged if not an envelope.
     *
     * @param mixed  $value   Encrypted envelope or legacy value.
     * @param string $context Domain separation context used during encryption.
     * @return string|false Decrypted string, or false on authentication/tamper failure.
     */
    public static function decrypt($value, string $context = 'default') {
        if (!is_string($value) || $value === '') {
            return '';
        }

        if (strpos($value, self::PREFIX_GCM) === 0) {
            if (!function_exists('openssl_decrypt')) {
                return false;
            }
            $raw = base64_decode(substr($value, strlen(self::PREFIX_GCM)), true);
            if ($raw === false || strlen($raw) < 28) {
                return false;
            }
            $iv = substr($raw, 0, 12);
            $tag = substr($raw, 12, 16);
            $ciphertext = substr($raw, 28);
            $enc_key = self::derive_key('enc:' . $context);

            return openssl_decrypt(
                $ciphertext,
                'aes-256-gcm',
                $enc_key,
                OPENSSL_RAW_DATA,
                $iv,
                $tag,
                $context
            );
        }

        if (strpos($value, self::PREFIX_CBC) === 0) {
            if (!function_exists('openssl_decrypt')) {
                return false;
            }
            $raw = base64_decode(substr($value, strlen(self::PREFIX_CBC)), true);
            if ($raw === false || strlen($raw) < 48) {
                return false;
            }
            $iv = substr($raw, 0, 16);
            $mac = substr($raw, 16, 32);
            $ciphertext = substr($raw, 48);

            $mac_key = self::derive_key('mac:' . $context);
            $expected_mac = hash_hmac('sha256', $iv . $ciphertext . $context, $mac_key, true);
            if (!hash_equals($expected_mac, $mac)) {
                return false;
            }

            $enc_key = self::derive_key('enc:' . $context);
            return openssl_decrypt($ciphertext, 'AES-256-CBC', $enc_key, OPENSSL_RAW_DATA, $iv);
        }

        // Not a v2 envelope (legacy plaintext option value): return as-is for backwards compatibility
        return $value;
    }

    /**
     * Derive a 32-byte binary subkey from WordPress cryptographic material.
     *
     * @param string $purpose Subkey purpose label.
     * @return string 32-byte binary key.
     */
    private static function derive_key(string $purpose): string {
        $material_parts = array();

        foreach (array('AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT') as $const_name) {
            if (defined($const_name)) {
                $val = (string) constant($const_name);
                if ($val !== '' && $val !== 'put your unique phrase here') {
                    $material_parts[] = $val;
                }
            }
        }

        if (function_exists('wp_salt')) {
            $salt = (string) wp_salt('auth');
            if ($salt !== '') {
                $material_parts[] = $salt;
            }
        }

        if (empty($material_parts)) {
            // Auto-provision a persistent local random secret if wp-config.php lacks custom salts
            $local_secret = self::get_or_create_local_master_key();
            $material_parts[] = $local_secret;
        }

        $ikm = implode('|', $material_parts);
        if (function_exists('hash_hkdf')) {
            return hash_hkdf('sha256', $ikm, 32, 'smo-social:' . $purpose);
        }

        return hash_hmac('sha256', 'smo-social:' . $purpose, $ikm, true);
    }

    /**
     * Generate and persist a 256-bit local random master secret when WordPress salts are absent.
     *
     * @return string
     */
    private static function get_or_create_local_master_key(): string {
        if (function_exists('get_option') && function_exists('update_option')) {
            $existing = (string) get_option('smo_social_local_crypto_key', '');
            if (strlen($existing) >= 64) {
                return $existing;
            }
            $generated = bin2hex(random_bytes(32));
            update_option('smo_social_local_crypto_key', $generated, false);
            return $generated;
        }
        return hash('sha256', __FILE__ . php_uname());
    }
}
