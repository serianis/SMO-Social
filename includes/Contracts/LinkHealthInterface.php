<?php
namespace SMOSocial\Contracts;

/**
 * Interface LinkHealthInterface
 * 
 * Performs pre-flight checks on URLs to ensure they are accessible,
 * not returning 404s, and have appropriate OpenGraph metadata.
 */
interface LinkHealthInterface {
    
    /**
     * Checks if the given URL is reachable and returns a 200/3xx status.
     *
     * @param string $url
     * @return bool
     */
    public function isReachable(string $url): bool;

    /**
     * Verifies if the URL has required OpenGraph tags for social sharing.
     *
     * @param string $url
     * @return array Array of missing critical tags (empty if healthy)
     */
    public function checkOpenGraphTags(string $url): array;
}
