<?php
namespace SMOSocial\Contracts;

/**
 * Interface SocialValidatorInterface
 * 
 * Enforces per-platform constraints (character limits, media rules, accessibility)
 * prior to scheduling or publishing to prevent API rejections.
 */
interface SocialValidatorInterface {
    
    /**
     * Validates if the content text length is within platform limits.
     *
     * @param string $platform (e.g., 'twitter', 'linkedin', 'facebook')
     * @param string $content
     * @return bool
     */
    public function validateTextLimit(string $platform, string $content): bool;

    /**
     * Validates media attachments (count, size, aspect ratio) and accessibility (alt-text).
     *
     * @param string $platform
     * @param array $media Array of media metadata/paths
     * @param bool $enforceAltText Whether to strictly enforce a11y alt-text
     * @return bool
     */
    public function validateMedia(string $platform, array $media, bool $enforceAltText = true): bool;
}
