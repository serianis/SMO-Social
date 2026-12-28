<?php
namespace SMOSocial\Contracts;

/**
 * Interface OptimalSchedulingInterface
 * 
 * ML/Analytics driven optimal scheduling. Calculates the best time 
 * to post based on historical audience engagement data per platform.
 */
interface OptimalSchedulingInterface {
    
    /**
     * Calculates the optimal posting time for a given platform within a specific window.
     *
     * @param string $platform The social media platform (e.g., 'facebook', 'linkedin')
     * @param \DateTimeImmutable $windowStart The start of the acceptable time window
     * @param \DateTimeImmutable $windowEnd The end of the acceptable time window
     * @return \DateTimeImmutable The calculated best time to post
     */
    public function getBestTimeToPost(string $platform, \DateTimeImmutable $windowStart, \DateTimeImmutable $windowEnd): \DateTimeImmutable;
}
