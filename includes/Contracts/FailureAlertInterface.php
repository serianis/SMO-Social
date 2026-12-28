<?php
namespace SMOSocial\Contracts;

/**
 * Interface FailureAlertInterface
 * 
 * Handles catching API or scheduling failures and notifying administrators
 * via email or configured webhooks (e.g., Slack, Discord).
 */
interface FailureAlertInterface {
    
    /**
     * Sends a notification about a failed publishing attempt.
     *
     * @param int $postId The local WordPress post ID of the scheduled item
     * @param string $platform The platform it failed on (e.g., 'linkedin')
     * @param string $errorMessage The API error message or reason
     * @return bool True if alert was successfully dispatched
     */
    public function notifyFailure(int $postId, string $platform, string $errorMessage): bool;

    /**
     * Triggers a remote webhook payload for critical system alerts.
     *
     * @param string $webhookUrl
     * @param array $payload
     * @return bool
     */
    public function triggerWebhook(string $webhookUrl, array $payload): bool;
}
