<?php
declare(strict_types=1);

namespace SMOSocial\Greenfield\Adapters;

use SMOSocial\Greenfield\AIGeneratorInterface;
use SMOSocial\AI\ContentGenerator;
use Throwable;

class LegacyAIAdapter implements AIGeneratorInterface {
    private ContentGenerator $generator;

    public function __construct(ContentGenerator $generator) {
        $this->generator = $generator;
    }

    public function enhancePayload(array $payload): array {
        // Αν το job έχει ήδη pre-generated content, δεν χρειάζεται AI processing
        if (!empty($payload['content'])) {
            return $payload;
        }

        $brief = $payload['brief'] ?? '';
        $platform = $payload['platform'] ?? 'general';

        if (empty($brief)) {
            // Δεν υπάρχει brief για να γίνει generate. Επιστρέφουμε το payload ως έχει (ή ίσως πετάμε exception)
            return $payload;
        }

        try {
            $options = [
                'platform' => $platform,
                'content_type' => $payload['type'] ?? 'post',
                'tone' => $payload['tone'] ?? 'professional',
                'length' => $payload['length'] ?? 'medium'
            ];

            // Κλήση του legacy ContentGenerator
            $result = $this->generator->generate_with_model($brief, 'gpt-4', $options);
            
            // Το legacy result είναι JSON response (string) ή array. Το κάνουμε decode αν χρειάζεται.
            if (is_string($result)) {
                $decoded = json_decode($result, true);
                if (json_last_error() === JSON_ERROR_NONE && isset($decoded['content'])) {
                    $payload['content'] = $decoded['content'];
                    if (isset($decoded['hashtags'])) {
                        $payload['hashtags'] = $decoded['hashtags'];
                    }
                } else {
                    $payload['content'] = $result; // Fallback to raw text
                }
            } elseif (is_array($result) && isset($result['error'])) {
                $failure = AdapterFailure::fromProvider("AI Generation Error: " . ($result['error']['message'] ?? 'Unknown'));
                throw $failure;
            } elseif (is_array($result) && isset($result['content'])) {
                $payload['content'] = $result['content'];
                if (isset($result['hashtags'])) {
                    $payload['hashtags'] = $result['hashtags'];
                }
            }

            $payload['ai_enhanced'] = true;
            return $payload;

        } catch (Throwable $e) {
            $failure = AdapterFailure::fromProvider("Failed to enhance payload via AI: " . $e->getMessage(), $e);
            throw $failure;
        }
    }
}
