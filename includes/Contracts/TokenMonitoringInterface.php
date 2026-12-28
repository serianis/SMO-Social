<?php
namespace SMOSocial\Contracts;

/**
 * Interface TokenMonitoringInterface
 * 
 * Monitors OAuth token health and expiry, providing alerts before 
 * posting failures occur due to expired credentials.
 */
interface TokenMonitoringInterface {
    
    /**
     * Checks the health and expiration of a specific platform connection.
     *
     * @param string $platform
     * @param string $accountId
     * @return bool True if token is healthy and not expiring soon.
     */
    public function isTokenHealthy(string $platform, string $accountId): bool;

    /**
     * Gets the estimated expiry time of the token.
     *
     * @param string $platform
     * @param string $accountId
     * @return \DateTimeImmutable|null Expiry time, or null if non-expiring/unknown.
     */
    public function getTokenExpiry(string $platform, string $accountId): ?\DateTimeImmutable;
}
