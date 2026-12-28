<?php
namespace SMOSocial\Contracts;

/**
 * Interface ApprovalReminderInterface
 * 
 * Manages email or dashboard reminders for editors and administrators 
 * to approve pending social media drafts before they miss their scheduled window.
 */
interface ApprovalReminderInterface {
    
    /**
     * Checks for pending drafts approaching their scheduled time and sends reminders.
     *
     * @return int The number of reminders sent.
     */
    public function processPendingReminders(): int;

    /**
     * Sends a direct reminder to a specific user for a specific post.
     *
     * @param int $userId
     * @param int $postId
     * @return bool True if the reminder was successfully dispatched.
     */
    public function sendReminder(int $userId, int $postId): bool;
}
