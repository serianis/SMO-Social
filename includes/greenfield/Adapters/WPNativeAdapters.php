<?php
declare(strict_types=1);

namespace SMOSocial\Greenfield\Adapters;

use SMOSocial\Greenfield\MediaHandlerInterface;
use SMOSocial\Contracts\SocialValidatorInterface;
use SMOSocial\Contracts\CampaignBuilderInterface;
use SMOSocial\Contracts\TokenMonitoringInterface;
use SMOSocial\Contracts\FailureAlertInterface;
use SMOSocial\Contracts\AuditLogInterface;
use SMOSocial\Contracts\ContentVariantInterface;
use SMOSocial\Contracts\OptimalSchedulingInterface;
use SMOSocial\Contracts\EvergreenRecyclingInterface;
use SMOSocial\Contracts\ApprovalReminderInterface;
use DateTimeImmutable;

class WPMediaHandlerAdapter implements MediaHandlerInterface {
    public function processMedia(array $payload): array {
        if (isset($payload['media_ids']) && is_array($payload['media_ids'])) {
            $urls = [];
            foreach ($payload['media_ids'] as $id) {
                if (function_exists('wp_get_attachment_url')) {
                    $url = wp_get_attachment_url((int)$id);
                    if ($url) {
                        $urls[] = $url;
                    }
                }
            }
            $payload['processed_media_urls'] = $urls;
        }
        return $payload;
    }
}

class WPSocialValidatorAdapter implements SocialValidatorInterface {
    public function validateTextLimit(string $platform, string $content): bool {
        $limits = ['twitter' => 280, 'linkedin' => 3000, 'facebook' => 63206];
        $limit = $limits[strtolower($platform)] ?? 2000;
        return mb_strlen($content) <= $limit;
    }

    public function validateMedia(string $platform, array $media, bool $enforceAltText = true): bool {
        if (empty($media)) return true;
        if ($enforceAltText) {
            foreach ($media as $item) {
                if (empty($item['alt'])) return false;
            }
        }
        return true;
    }
}

class WPCampaignBuilderAdapter implements CampaignBuilderInterface {
    public function appendUtmTags(string $content, array $utmParams): string {
        if (!function_exists('add_query_arg')) {
            return $content; 
        }
        return preg_replace_callback('/https?:\/\/[^\s]+/', function($matches) use ($utmParams) {
            return add_query_arg($utmParams, $matches[0]);
        }, $content);
    }

    public function generateHashtags(string $content, int $maxHashtags = 3): array {
        $settings = function_exists('get_option') ? get_option('smo_social_settings', []) : []; $tags = is_array($settings) ? ($settings['default_hashtags'] ?? $settings['hashtags'] ?? get_option('smo_default_hashtags', [])) : []; if (is_string($tags)) { $tags = preg_split('/[\s,]+/', trim($tags), -1, PREG_SPLIT_NO_EMPTY); }
        return is_array($tags) ? array_slice($tags, 0, $maxHashtags) : [];
    }
}

class WPTokenMonitoringAdapter implements TokenMonitoringInterface {
    public function isTokenHealthy(string $platform, string $accountId): bool {
        if (!function_exists('get_option')) return true;
        $settings = get_option('smo_social_settings', []); $expiry = (is_array($settings) ? ($settings["token_expiry_{$platform}_{$accountId}"] ?? null) : null) ?? get_option("smo_token_expiry_{$platform}_{$accountId}");
        if (!$expiry) return true;
        return time() < (int)$expiry;
    }

    public function getTokenExpiry(string $platform, string $accountId): ?DateTimeImmutable {
        if (!function_exists('get_option')) return null;
        $settings = get_option('smo_social_settings', []); $expiry = (is_array($settings) ? ($settings["token_expiry_{$platform}_{$accountId}"] ?? null) : null) ?? get_option("smo_token_expiry_{$platform}_{$accountId}");
        return $expiry ? (new DateTimeImmutable())->setTimestamp((int)$expiry) : null;
    }
}

class WPFailureAlertAdapter implements FailureAlertInterface {
    public function notifyFailure(int $postId, string $platform, string $errorMessage): bool {
        if (!function_exists('wp_mail')) return false;
        $adminEmail = get_option('admin_email');
        $subject = "[SMO-Social] Post Failed on {$platform}";
        $message = "Post ID {$postId} failed to publish.\nError: {$errorMessage}";
        return wp_mail($adminEmail, $subject, $message);
    }

    public function triggerWebhook(string $webhookUrl, array $payload): bool {
        $scheme = wp_parse_url($webhookUrl, PHP_URL_SCHEME);
        if (!filter_var($webhookUrl, FILTER_VALIDATE_URL) || !in_array($scheme, ['https', 'http'], true)) {
            return false;
        }
        $poster = function_exists('wp_safe_remote_post') ? 'wp_safe_remote_post' : (function_exists('wp_remote_post') ? 'wp_remote_post' : null);
        if ($poster === null) return false;
        $response = $poster($webhookUrl, [
            'body' => wp_json_encode($payload),
            'headers' => ['Content-Type' => 'application/json'],
            'reject_unsafe_urls' => true,
            'timeout' => 10,
        ]);
        return !is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200;
    }
}

class WPAuditLogAdapter implements AuditLogInterface {
    public function logAction(string $action, int $userId, int $postId, array $context = []): void {
        if (!function_exists('add_post_meta')) return;
        $logEntry = [
            'action' => $action,
            'user_id' => $userId,
            'time' => current_time('mysql'),
            'context' => $context
        ];
        add_post_meta($postId, '_smo_audit_log', $logEntry);
    }

    public function getLogsForPost(int $postId): array {
        if (!function_exists('get_post_meta')) return [];
        return get_post_meta($postId, '_smo_audit_log') ?: [];
    }
}

class WPContentVariantAdapter implements ContentVariantInterface {
    public function addVariant(int $postId, array $variantData): int {
        if (!function_exists('update_post_meta')) return 1;
        $variants = get_post_meta($postId, '_smo_variants', true) ?: [];
        $variantId = count($variants) + 1;
        $variants[$variantId] = $variantData;
        update_post_meta($postId, '_smo_variants', $variants);
        return $variantId;
    }

    public function getVariants(int $postId): array {
        if (!function_exists('get_post_meta')) return [];
        return get_post_meta($postId, '_smo_variants', true) ?: [];
    }

    public function recordMetrics(int $variantId, array $metrics): void {
        if (!function_exists('update_option')) return;
        // Πραγματική αποθήκευση metrics
        update_option("_smo_variant_metrics_{$variantId}", $metrics);
    }
}

class WPOptimalSchedulingAdapter implements OptimalSchedulingInterface {
    public function getBestTimeToPost(string $platform, DateTimeImmutable $windowStart, DateTimeImmutable $windowEnd): DateTimeImmutable {
        if (!function_exists('get_option')) return $windowStart;
        $settings = get_option('smo_social_settings', []); $legacyHour = is_array($settings) ? ($settings["optimal_hour_{$platform}"] ?? ($settings['optimal_hours'][$platform] ?? null)) : null; $optimalHour = max(0, min(23, (int)($legacyHour ?? get_option("smo_optimal_hour_{$platform}", 14))));
        for ($day = $windowStart; $day <= $windowEnd; $day = $day->modify('+1 day')) { $best = $day->setTime($optimalHour, 0); if ($best >= $windowStart && $best <= $windowEnd) { return $best; } } return $windowStart;
    }
}

class WPEvergreenRecyclingAdapter implements EvergreenRecyclingInterface {
    public function getEligibleEvergreenPosts(DateTimeImmutable $slotTime, int $limit = 1): array {
        if (!class_exists('\WP_Query')) return [];
        $query = new \WP_Query([
            'post_type' => 'post',
            'meta_key' => '_smo_is_evergreen',
            'meta_value' => '1',
            'posts_per_page' => $limit,
            'fields' => 'ids'
        ]);
        return $query->posts;
    }

    public function setEvergreenStatus(int $postId, bool $isEvergreen): void {
        if (!function_exists('update_post_meta')) return;
        update_post_meta($postId, '_smo_is_evergreen', $isEvergreen ? '1' : '0');
    }
}

class WPApprovalReminderAdapter implements ApprovalReminderInterface {
    public function processPendingReminders(): int {
        if (!class_exists('\WP_Query')) return 0;
        
        $query = new \WP_Query([
            'post_type' => 'post',
            'meta_key' => '_smo_approval_status',
            'meta_value' => 'pending',
            'fields' => 'ids',
            'posts_per_page' => 50
        ]);
        
        $count = 0;
        foreach ($query->posts as $postId) {
            $authorId = (int) get_post_field('post_author', (int)$postId);
            if ($authorId && $this->sendReminder($authorId, (int)$postId)) {
                $count++;
            }
        }
        return $count;
    }

    public function sendReminder(int $userId, int $postId): bool {
        if (!function_exists('get_userdata') || !function_exists('wp_mail')) return false;
        $user = get_userdata($userId);
        if (!$user) return false;
        return wp_mail($user->user_email, "Pending Approval for Post #{$postId}", "Please review this post.");
    }
}
