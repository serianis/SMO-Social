<?php
namespace SMOSocial\Contracts;

/**
 * Interface EvergreenRecyclingInterface
 * 
 * Handles automatic requeuing of successful past content during 
 * empty schedule slots to maximize evergreen content reach.
 */
interface EvergreenRecyclingInterface {
    
    /**
     * Identifies eligible evergreen posts for a given timeslot.
     *
     * @param \DateTimeImmutable $slotTime
     * @param int $limit Max number of items to suggest
     * @return array List of WordPress post IDs eligible for recycling
     */
    public function getEligibleEvergreenPosts(\DateTimeImmutable $slotTime, int $limit = 1): array;

    /**
     * Marks a post as evergreen or removes the evergreen status.
     *
     * @param int $postId
     * @param bool $isEvergreen
     * @return void
     */
    public function setEvergreenStatus(int $postId, bool $isEvergreen): void;
}
