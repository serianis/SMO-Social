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
        // Βάσει των πραγματικών υπογραφών, η get_slug() υπάρχει.
        $this->platformName = $legacyDriver->get_slug();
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

        // Βάσει των πραγματικών υπογραφών, η post() υπάρχει.
        $response = $this->legacyDriver->post($content, $options);

        if (is_array($response) && isset($response['success']) && $response['success'] === true) {
            return true;
        }

        $errorMsg = is_array($response) && isset($response['error']) 
            ? (is_array($response['error']) ? ($response['error']['message'] ?? json_encode($response['error'])) : $response['error'])
            : 'Unknown API error';
            
        throw new RuntimeException(htmlspecialchars("Failed to post to {$this->platformName}: {$errorMsg}"));
    }
}
