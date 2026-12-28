<?php
namespace SMOSocial\Contracts;

/**
 * Interface ContentVariantInterface
 * 
 * Manages A/B testing variations for social media posts, allowing 
 * scheduling of multiple variations and tracking performance.
 */
interface ContentVariantInterface {
    
    /**
     * Registers a new variant for a given post.
     *
     * @param int $postId The primary WordPress post ID.
     * @param array $variantData The variant specific data (e.g., text, media).
     * @return int The ID of the newly created variant.
     */
    public function addVariant(int $postId, array $variantData): int;

    /**
     * Retrieves all scheduled or published variants for a post.
     *
     * @param int $postId
     * @return array List of variants.
     */
    public function getVariants(int $postId): array;
    
    /**
     * Records performance metrics for a specific variant.
     *
     * @param int $variantId
     * @param array $metrics Array of engagement metrics (likes, clicks, etc.)
     * @return void
     */
    public function recordMetrics(int $variantId, array $metrics): void;
}
