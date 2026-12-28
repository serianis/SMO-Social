<?php
namespace SMOSocial\Contracts;

/**
 * Interface AuditLogInterface
 * 
 * Provides an immutable log of system actions including scheduling, 
 * approvals, and publishing outcomes for compliance and debugging.
 */
interface AuditLogInterface {
    
    /**
     * Records an action in the audit log.
     *
     * @param string $action The action performed (e.g., 'scheduled', 'approved', 'failed')
     * @param int $userId The WordPress user ID who initiated the action (0 for system/cron)
     * @param int $postId The associated post ID
     * @param array $context Additional context (e.g., platform, payload, error message)
     * @return void
     */
    public function logAction(string $action, int $userId, int $postId, array $context = []): void;

    /**
     * Retrieves audit logs for a specific post.
     *
     * @param int $postId
     * @return array List of log entries
     */
    public function getLogsForPost(int $postId): array;
}
