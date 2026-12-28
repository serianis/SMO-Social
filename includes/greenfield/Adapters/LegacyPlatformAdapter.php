<?php
declare(strict_types=1);

namespace SMOSocial\Greenfield\Adapters;

use SMOSocial\Greenfield\PlatformAdapterInterface;
use SMO_Social\Platforms\Platform;
use RuntimeException;

class LegacyPlatformAdapter implements PlatformAdapterInterface {
    private $legacyDriver;
    private string $platformName;

    public function __construct($legacyDriver) {
        $this->legacyDriver = $legacyDriver;
        
        // Ασφαλής ανάκτηση του ονόματος/slug (Signature Agnostic)
        if (method_exists($legacyDriver, 'get_slug')) {
            $this->platformName = $legacyDriver->get_slug();
        } elseif (property_exists($legacyDriver, 'slug')) {
            $this->platformName = (string) $legacyDriver->slug;
        } else {
            // Fallback στο όνομα της κλάσης (π.χ. SMO_Social\Platforms\Facebook -> facebook)
            $this->platformName = strtolower(basename(str_replace('\\', '/', get_class($legacyDriver))));
        }
    }

    public function getName(): string {
        return $this->platformName;
    }

    public function post(array $payload): bool {
        $content = $payload['content'] ?? '';
        $options = $payload['options'] ?? [];
        
        if (isset($payload['hashtags'])) {
            $options['hashtags'] = $payload['hashtags'];
        }

        // Ασφαλής κλήση της μεθόδου αποστολής (Signature Agnostic)
        if (method_exists($this->legacyDriver, 'post')) {
            $response = $this->legacyDriver->post($content, $options);
        } elseif (method_exists($this->legacyDriver, 'publish')) {
            $response = $this->legacyDriver->publish($content, $options);
        } else {
            throw new RuntimeException("No post() or publish() method found in legacy driver {$this->platformName}");
        }

        if (is_array($response) && isset($response['success']) && $response['success'] === true) {
            return true;
        }

        $errorMsg = is_array($response) && isset($response['error']) 
            ? (is_array($response['error']) ? ($response['error']['message'] ?? json_encode($response['error'])) : $response['error'])
            : 'Unknown API error';
            
        throw new RuntimeException("Failed to post to {$this->platformName}: {$errorMsg}");
    }
}
