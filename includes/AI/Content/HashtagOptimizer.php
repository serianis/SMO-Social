<?php
namespace SMO_Social\AI\Content;

use SMO_Social\AI\Models\UniversalManager;
use SMO_Social\AI\CacheManager;

/**
 * AI-powered hashtag optimization for social media posts
 */
class HashtagOptimizer {
    private $ai_manager;
    private $cache_manager;

    public function __construct(UniversalManager $ai_manager, CacheManager $cache_manager) {
        $this->ai_manager = $ai_manager;
        $this->cache_manager = $cache_manager;
    }

    /**
     * Generate optimized hashtags for specific platforms
     */
    public function optimize($content, $platform, $options = []) {
        $cache_key = "hashtags_" . md5($content . $platform . serialize($options));
        
        // Check cache first
        $cached = $this->cache_manager->get($cache_key);
        if ($cached !== false) {
            return $cached;
        }

        try {
            $max_hashtags = $options['max_hashtags'] ?? $this->get_platform_limit($platform);
            $prompt = $this->build_hashtag_prompt($content, $platform, $max_hashtags);
            
            $messages = [
                ['role' => 'system', 'content' => 'You are an expert social media manager specialized in hashtags.'],
                ['role' => 'user', 'content' => $prompt]
            ];
            
            $result = $this->ai_manager->chat($messages, [
                'max_tokens' => 200,
                'temperature' => 0.6
            ]);
            
            $hashtags = $this->extract_hashtags_from_result($result);
            
            // Cache the result
            $this->cache_manager->set($cache_key, $hashtags, 3600);
            
            return $hashtags;
            
        } catch (\Exception $e) {
            error_log("SMO Social HashtagOptimizer Error: " . $e->getMessage());
            return $this->generate_fallback_hashtags($content);
        }
    }

    private function build_hashtag_prompt($content, $platform, $max_hashtags) {
        return "Generate {$max_hashtags} relevant hashtags for a {$platform} post. Content: {$content}\n\nReturn only hashtags separated by spaces:";
    }

    private function extract_hashtags_from_result($result) {
        if (isset($result['content'])) {
            $text = $result['content'];
            preg_match_all('/#[\p{L}\p{N}_]+/u', $text, $matches);
            return array_slice(array_values(array_unique($matches[0])), 0, 10);
        }
        
        if (isset($result['error'])) {
            throw new \Exception($result['error']);
        }
        
        return [];
    }

    /**
     * Anti-stuffing platform hashtag caps (never exceed 8-10 hashtags).
     */
    private function get_platform_limit($platform) {
        $limits = [
            'twitter' => 2,
            'instagram' => 8,
            'facebook' => 3,
            'linkedin' => 5,
            'tiktok' => 8,
            'pinterest' => 5,
            'youtube' => 5,
            'youtube_communities' => 5,
            'threads' => 3,
            'bluesky' => 4,
            'mastodon' => 5,
            'reddit' => 0
        ];
        
        return min(10, $limits[$platform] ?? 5);
    }

    /**
     * Generate hashtags with deterministic confidence scores (0-100%), capped at max 8-10.
     */
    public function optimize_with_confidence(string $content, string $platform = 'general', int $limit = 8): array {
        $cap = max(1, min(10, $limit));
        $candidates = $this->optimize($content, $platform, ['max_hashtags' => $cap]);
        if (class_exists('\SMO_Social\Content\UniversalPreviewSimulator')) {
            return \SMO_Social\Content\UniversalPreviewSimulator::score_and_cap_hashtags($content, (array) $candidates, [$platform], $cap);
        }
        return array_map(function ($tag) {
            return ['tag' => $tag, 'confidence' => 80, 'reason' => 'Keyword match'];
        }, array_slice((array) $candidates, 0, $cap));
    }

    private function generate_fallback_hashtags($content) {
        if (class_exists('\SMO_Social\Content\UniversalPreviewSimulator')) {
            $scored = \SMO_Social\Content\UniversalPreviewSimulator::score_and_cap_hashtags((string) $content, [], [], 8);
            return array_column($scored, 'tag');
        }
        $words = explode(' ', strtolower(preg_replace('/[^a-zA-Z0-9\s]/', '', $content)));
        $hashtags = [];
        
        foreach ($words as $word) {
            if (strlen($word) > 3 && !in_array($word, ['this', 'that', 'with', 'from', 'have', 'been'], true)) {
                $hashtags[] = '#' . ucfirst($word);
            }
        }
        
        return array_slice(array_values(array_unique($hashtags)), 0, 8);
    }
}