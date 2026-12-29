<?php
namespace SMO_Social\Security;

defined('ABSPATH') || exit;

/** Shared storage format for OAuth callbacks and background workers. */
final class TokenStore {
    private static function key(): string {
        return hash_hkdf('sha256', wp_salt('auth'), SODIUM_CRYPTO_SECRETBOX_KEYBYTES, 'smo-social-token-v1');
    }

    public static function seal(string $token): string {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return 'v1:' . base64_encode($nonce . sodium_crypto_secretbox($token, $nonce, self::key()));
    }

    public static function open(string $stored): string {
        $data = base64_decode(substr($stored, 3), true);
        $size = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        if (!$data || strlen($data) < $size + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            return '';
        }
        return sodium_crypto_secretbox_open(substr($data, $size), substr($data, 0, $size), self::key()) ?: '';
    }
}
