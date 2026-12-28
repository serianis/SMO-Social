<?php
declare(strict_types=1);

namespace SMOSocial\Greenfield\Adapters;

use SMOSocial\Greenfield\PlatformAdapterInterface;
use SMO_Social\Platforms\Platform;
use RuntimeException;

class LegacyPlatformAdapter implements PlatformAdapterInterface {
    private Platform $legacyDriver;
    private string $platformName;

    public function __construct(Platform $legacyDriver) {
        $this->legacyDriver = $legacyDriver;
        $this->platformName = $legacyDriver->get_slug(); // Υποθέτουμε ότι η legacy κλάση έχει μέθοδο get_slug()
    }

    public function getName(): string {
        return $this->platformName;
    }

    public function post(array $payload): bool {
        // Η legacy μέθοδος `post($content, $options)`
        $content = $payload['content'] ?? '';
        $options = $payload['options'] ?? [];
        
        // Pass hashtags, media or any other metadata to options
        if (isset($payload['hashtags'])) {
            $options['hashtags'] = $payload['hashtags'];
        }

        // Η κλήση στον legacy κώδικα (απαιτείται δίκτυο στο production)
        $response = $this->legacyDriver->post($content, $options);

        // Το legacy επιστρέφει συνήθως array με 'success' => bool
        if (is_array($response) && isset($response['success']) && $response['success'] === true) {
            return true;
        }

        $errorMsg = is_array($response) && isset($response['error']) 
            ? (is_array($response['error']) ? ($response['error']['message'] ?? json_encode($response['error'])) : $response['error'])
            : 'Unknown API error';
            
        throw new RuntimeException("Failed to post to {$this->platformName}: {$errorMsg}");
    }
}
