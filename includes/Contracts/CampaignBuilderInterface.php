<?php
namespace SMOSocial\Contracts;

/**
 * Interface CampaignBuilderInterface
 * 
 * Handles automated generation and appending of campaign UTM tags 
 * and context-aware hashtags for analytics tracking.
 */
interface CampaignBuilderInterface {
    
    /**
     * Appends UTM parameters to all URLs within the given text.
     *
     * @param string $content
     * @param array $utmParams (e.g., ['utm_source' => 'twitter', 'utm_medium' => 'social'])
     * @return string
     */
    public function appendUtmTags(string $content, array $utmParams): string;

    /**
     * Generates context-aware hashtags based on content and predefined rules.
     *
     * @param string $content
     * @param int $maxHashtags
     * @return array List of generated hashtags (without the # symbol)
     */
    public function generateHashtags(string $content, int $maxHashtags = 3): array;
}
