<?php
namespace SMO_Social\Core;

if (!defined('ABSPATH')) {
    exit; // Security check
}

/**
 * SMO_Driver_Engine - The core engine that processes JSON drivers
 * 
 * This engine interprets platform-specific JSON configurations and executes
 * social media publishing operations. It's platform-agnostic and relies entirely
 * on JSON driver definitions.
 */
class DriverEngine {

    private $driver_schema;    // The JSON driver configuration
    private $user_config;      // User's API credentials
    private $post_id;          // WordPress post ID
    private $session_token;    // Platform session token
    private $validation_errors = array();
    private $warnings = array();

    /**
     * Constructor
     * 
     * @param array $driver_json   Decoded JSON driver configuration
     * @param array $user_config   User's saved credentials
     * @param int   $post_id       WordPress post ID to publish
     */
    public function __construct($driver_json, $user_config, $post_id) {
        $this->driver_schema = is_array($driver_json) ? $driver_json : array();
        if (empty($this->driver_schema['slug'])) {
            $driver_id = (string) ($this->driver_schema['driver_id'] ?? 'unknown');
            $this->driver_schema['slug'] = preg_replace('/^smo_(.+)_driver$/', '$1', $driver_id);
        }
        $this->user_config = $this->decrypt_user_config(is_array($user_config) ? $user_config : array());
        $this->post_id = (int) $post_id;
    }

    /**
     * Decrypt any LocalCrypto-encrypted user_config secrets before hydrating headers/payloads.
     */
    private function decrypt_user_config(array $config): array {
        if (!class_exists('\SMO_Social\Security\LocalCrypto')) {
            return $config;
        }
        foreach ($config as $k => $v) {
            if (is_string($v) && \SMO_Social\Security\LocalCrypto::is_encrypted($v)) {
                $dec = \SMO_Social\Security\LocalCrypto::decrypt($v, 'platform_secret');
                if ($dec === false) {
                    $dec = \SMO_Social\Security\LocalCrypto::decrypt($v, 'platform_token:' . ($this->driver_schema['slug'] ?? ''));
                }
                if ($dec !== false) {
                    $config[$k] = $dec;
                }
            }
        }
        return $config;
    }

    /**
     * Main publishing function
     * 
     * @return array|\WP_Error Results with success/error information
     */
    public function publish() {
        try {
            // Step 1: Pre-validation
            $validation_result = $this->pre_validate();
            if (!$validation_result['valid']) {
                return new \WP_Error('validation_failed', implode(', ', $validation_result['errors']));
            }

            // Step 2: Handle authentication
            $auth_result = $this->handle_authentication();
            if (is_wp_error($auth_result)) {
                return $auth_result;
            }
            $this->session_token = $auth_result;

            // Step 3: Prepare and execute the API call
            $result = $this->execute_api_call();

            // Step 4: Process response
            return $this->process_response($result);

        } catch (\Exception $e) {
            return new \WP_Error('execution_error', $e->getMessage());
        }
    }

    /**
     * Pre-validate the setup before API execution
     * 
     * @return array Validation results
     */
    private function pre_validate() {
        $errors = array();
        $valid = true;

        // Check if driver schema is valid
        if (!isset($this->driver_schema['api_interaction'])) {
            $errors[] = 'Driver schema is incomplete - missing api_interaction';
            $valid = false;
        }

        // Check required user config fields
        if (isset($this->driver_schema['config_ui'])) {
            foreach ($this->driver_schema['config_ui'] as $field) {
                if (isset($field['required']) && $field['required']) {
                    $config_key = $field['key'];
                    if (empty($this->user_config[$config_key])) {
                        // Also allow generic access_token fallback for OAuth drivers
                        if (strpos($config_key, 'access_token') !== false && !empty($this->user_config['access_token'])) {
                            $this->user_config[$config_key] = $this->user_config['access_token'];
                            continue;
                        }
                        $errors[] = "Required configuration missing: {$config_key}";
                        $valid = false;
                    }
                }
            }
        }

        // Check post exists (supports both WP post IDs and SMO scheduled posts)
        if ($this->post_id > 0 && function_exists('get_post')) {
            $post = get_post($this->post_id);
            if (!$post) {
                $errors[] = 'Post does not exist';
                $valid = false;
            }
        }

        return array('valid' => $valid, 'errors' => $errors);
    }

    /**
     * Handle authentication based on driver configuration
     * 
     * @return string|\WP_Error Session token or error
     */
    private function handle_authentication() {
        $auth_config = $this->driver_schema['api_interaction'];
        $auth_method = $auth_config['auth_method'] ?? 'none';

        switch ($auth_method) {
            case 'api_key':
                return $this->handle_api_key_auth();

            case 'bearer_token':
            case 'basic_auth':
                if (isset($auth_config['auth_endpoint']) && ($auth_config['auth_endpoint']['method'] ?? 'POST') === 'POST') {
                    return $this->handle_bearer_token_auth($auth_config['auth_endpoint']);
                }
                return $this->resolve_saved_oauth_token();

            case 'oauth':
            case 'oauth_2.0':
            case 'oauth2':
                return $this->resolve_saved_oauth_token();

            case 'none':
            default:
                return '';
        }
    }

    /**
     * Resolve saved OAuth access token from user_config.
     *
     * @return string|\WP_Error
     */
    private function resolve_saved_oauth_token() {
        if (!empty($this->user_config['access_token'])) {
            return (string) $this->user_config['access_token'];
        }
        foreach ($this->user_config as $k => $v) {
            if (strpos((string) $k, 'access_token') !== false && !empty($v)) {
                return (string) $v;
            }
        }
        return new \WP_Error('oauth_token_missing', 'OAuth access token is not configured for this platform.');
    }

    /**
     * Handle simple API key authentication
     * 
     * @return string|\WP_Error API key
     */
    private function handle_api_key_auth() {
        $api_key_field = null;
        foreach (($this->driver_schema['config_ui'] ?? array()) as $field) {
            if (($field['type'] ?? '') === 'password' || strpos($field['key'], 'api_key') !== false || strpos($field['key'], 'token') !== false) {
                $api_key_field = $field['key'];
                break;
            }
        }

        if ($api_key_field && !empty($this->user_config[$api_key_field])) {
            return $this->user_config[$api_key_field];
        }

        return new \WP_Error('auth_failed', 'API key not configured');
    }

    /**
     * Handle bearer token authentication with session creation (e.g. Bluesky XRPC createSession)
     * 
     * @param array $auth_endpoint Auth configuration
     * @return string|\WP_Error Session token
     */
    private function handle_bearer_token_auth($auth_endpoint) {
        $slug = $this->driver_schema['slug'] ?? 'driver';
        $cached_token = get_transient('smo_token_' . $slug);
        if ($cached_token) {
            return $cached_token;
        }

        $hydrated_url = $this->replace_variables($auth_endpoint['url'] ?? '');
        if ($hydrated_url === '' || strpos($hydrated_url, 'http') !== 0) {
            return new \WP_Error('invalid_auth_url', 'Invalid authentication endpoint URL');
        }

        $payload = $this->hydrate_payload($auth_endpoint['payload'] ?? array());

        $response = wp_safe_remote_request($hydrated_url, array(
            'method' => $auth_endpoint['method'] ?? 'POST',
            'headers' => array('Content-Type' => 'application/json'),
            'body' => wp_json_encode($payload),
            'timeout' => 30
        ));

        if (is_wp_error($response)) {
            return $response;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        $token_path = $auth_endpoint['token_path'] ?? 'access_token';
        $token = $this->get_nested_value($body, $token_path);
        if (!$token && isset($body['accessJwt'])) {
            $token = $body['accessJwt'];
        }
        
        if (!$token) {
            return new \WP_Error('auth_failed', 'Failed to obtain session token');
        }

        $ttl = defined('HOUR_IN_SECONDS') ? HOUR_IN_SECONDS : 3600;
        set_transient('smo_token_' . $slug, $token, $ttl);

        return $token;
    }

    /**
     * Execute the main API call using hydrated payload_map / payload and hydrated endpoint URL
     * 
     * @return array|\WP_Error API response
     */
    private function execute_api_call() {
        $api_interaction = $this->driver_schema['api_interaction'];
        $api_config = $api_interaction['post_endpoint'] ?? array();
        
        // Hydrate URL variables (e.g. {{config.mastodon_instance_url}}, {{config.fb_page_id}})
        $target_url = $this->replace_variables((string) ($api_config['url'] ?? ''), (string) $this->session_token);
        if ($target_url === '' || strpos($target_url, 'http') !== 0) {
            return new \WP_Error('invalid_endpoint_url', 'Platform driver endpoint URL is invalid or requires an external HTTP gateway.');
        }

        // Handle media upload if needed
        if ($this->needs_media_upload()) {
            $media_result = $this->handle_media_upload();
            if (is_wp_error($media_result)) {
                return $media_result;
            }
            $this->inject_media_data($media_result);
        }

        // Support both api_interaction.payload_map (used across all 34 drivers/*.json) and post_endpoint.payload
        $raw_payload_schema = $api_config['payload'] ?? ($api_interaction['payload_map'] ?? array());
        $final_payload = $this->hydrate_payload($raw_payload_schema, (string) $this->session_token);

        // Prepare headers
        $headers = array();
        if (isset($api_config['headers'])) {
            $headers = $this->hydrate_payload($api_config['headers'], (string) $this->session_token);
        }

        // Set authorization header if we have a session token and placeholder wasn't already resolved
        if ($this->session_token) {
            $auth_header = $api_interaction['auth_header'] ?? 'Authorization';
            if (empty($headers[$auth_header]) || strpos($headers[$auth_header], '{{') !== false) {
                $headers[$auth_header] = 'Bearer ' . $this->session_token;
            }
        }

        return wp_safe_remote_request($target_url, array(
            'method' => $api_config['method'] ?? 'POST',
            'headers' => $headers,
            'body' => wp_json_encode($final_payload),
            'timeout' => 45,
            'blocking' => true
        ));
    }

    /**
     * Process API response and handle success/failure (including YouTube /v3/posts partner pilot 404/403 detection)
     * 
     * @param array|\WP_Error $response API response
     * @return array Results array
     */
    private function process_response($response) {
        if (is_wp_error($response)) {
            $this->log_activity('error', $response->get_error_message());
            return array(
                'success' => false,
                'error' => $response->get_error_message(),
                'code' => $response->get_error_code()
            );
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $response_data = json_decode($body, true);

        if ($status_code >= 200 && $status_code < 300) {
            $this->log_activity('success', 'Post published successfully');
            $post_id = $this->extract_post_id(is_array($response_data) ? $response_data : array());
            
            return array(
                'success' => true,
                'post_id' => $post_id,
                'response' => $response_data,
                'status_code' => $status_code
            );
        }

        $slug = $this->driver_schema['slug'] ?? '';
        $is_partner_restricted = !empty($this->driver_schema['partner_restricted'])
            || !empty($this->driver_schema['capabilities']['partner_restricted']);

        // Clear diagnostic for YouTube Data API v3 /posts partner pilot restriction (returns HTTP 404 notFound or 403 for unapproved GCP projects)
        if (($slug === 'youtube_communities' || $is_partner_restricted) && in_array((int) $status_code, array(403, 404), true)) {
            $partner_msg = __('YouTube Data API v3 /posts returned HTTP ', 'smo-social') . $status_code
                . ': ' . __('This endpoint is currently restricted by Google to approved partner Google Cloud projects (pilot phase). Verify partner approval at developers.google.com/youtube/data/reference/rest/v3/posts.', 'smo-social');
            $this->log_activity('error', $partner_msg);
            return array(
                'success' => false,
                'error' => $partner_msg,
                'code' => 'PARTNER_ACCESS_REQUIRED',
                'status_code' => $status_code,
                'response' => $response_data
            );
        }

        $error_message = $this->extract_error_message(is_array($response_data) ? $response_data : array()) ?: "HTTP {$status_code}";
        $this->log_activity('error', $error_message);
        
        return array(
            'success' => false,
            'error' => $error_message,
            'code' => $status_code,
            'response' => $response_data
        );
    }

    /**
     * Recursive function to hydrate payload with actual data
     * 
     * @param mixed $data    Data to hydrate (string, array, or object)
     * @param string $token  Session token (optional)
     * @return mixed Hydrated data
     */
    private function hydrate_payload($data, $token = '') {
        if (is_string($data)) {
            return trim($this->replace_variables($data, $token));
        }

        if (is_array($data)) {
            if (isset($data['if'])) {
                $condition = $this->replace_variables((string) $data['if'], $token);
                if (empty($condition) || $condition === 'false' || $condition === '0' || strpos($condition, '{{') !== false) {
                    return null;
                }
                if (array_key_exists('structure', $data)) {
                    return $this->hydrate_payload($data['structure'], $token);
                }
            }

            $new_data = array();
            foreach ($data as $key => $value) {
                if ($key === 'if') {
                    continue;
                }
                $processed_value = $this->hydrate_payload($value, $token);
                if ($processed_value !== null) {
                    $new_data[$key] = $processed_value;
                }
            }
            return $new_data;
        }

        return $data;
    }

    /**
     * Replace variables in strings with actual data
     * 
     * @param string $string String with variables to replace
     * @param string $token  Session token
     * @return string String with variables replaced
     */
    private function replace_variables($string, $token = '') {
        $post = ($this->post_id > 0 && function_exists('get_post')) ? get_post($this->post_id) : null;
        
        $replacements = array(
            '{{post_title}}' => $post ? $post->post_title : '',
            '{{post_content}}' => $post ? $this->get_clean_content($post) : '',
            '{{post_excerpt}}' => $post ? $post->post_excerpt : '',
            '{{post_url}}' => ($post && function_exists('get_permalink')) ? (string) get_permalink($this->post_id) : '',
            '{{post_date}}' => ($post && function_exists('get_the_date')) ? (string) get_the_date('c', $post) : gmdate('c'),
            '{{post_modified}}' => ($post && function_exists('get_the_modified_date')) ? (string) get_the_modified_date('c', $post) : gmdate('c'),
            '{{site_name}}' => function_exists('get_bloginfo') ? (string) get_bloginfo('name') : '',
            '{{site_url}}' => function_exists('home_url') ? (string) home_url() : '',
            '{{current_timestamp}}' => (string) time(),
            '{{current_timestamp_iso}}' => gmdate('c'),
            '{{session_token}}' => (string) $token,
            '{{post_hashtags}}' => ''
        );

        foreach ($this->user_config as $key => $value) {
            if (is_scalar($value)) {
                $replacements['{{config.' . $key . '}}'] = (string) $value;
            }
        }

        $replacements['{{has_images}}'] = ($post && function_exists('has_post_thumbnail') && has_post_thumbnail($this->post_id)) ? 'true' : 'false';
        $replacements['{{has_excerpt}}'] = ($post && !empty($post->post_excerpt)) ? 'true' : 'false';
        $replacements['{{content_length}}'] = $post ? (string) strlen(wp_strip_all_tags($post->post_content)) : '0';

        // Get hashtags from post tags (capped at max 8 hashtags to prevent auto-hashtag stuffing!)
        if ($post && function_exists('get_the_tags')) {
            $tags = get_the_tags($this->post_id);
            if (is_array($tags) && !empty($tags)) {
                $tags = array_slice($tags, 0, 8);
                $hashtags = array_map(function($tag) {
                    return '#' . preg_replace('/\s+/', '', $tag->name);
                }, $tags);
                $replacements['{{post_hashtags}}'] = implode(' ', $hashtags);
            }
        }

        return str_replace(array_keys($replacements), array_values($replacements), $string);
    }

    /**
     * Get clean content suitable for social media
     * 
     * @param \WP_Post $post WordPress post object
     * @return string Cleaned content
     */
    private function get_clean_content($post) {
        $content = strip_shortcodes($post->post_content);
        $content = wp_strip_all_tags($content);
        $content = preg_replace('/\s+/', ' ', $content);
        
        $max_chars = (int) ($this->driver_schema['capabilities']['max_chars'] ?? 280);
        if ($max_chars > 3 && mb_strlen($content) > $max_chars) {
            $content = mb_substr($content, 0, $max_chars - 3) . '...';
        }

        return trim($content);
    }

    /**
     * Check if media upload is required
     * 
     * @return bool Whether media upload is needed
     */
    private function needs_media_upload() {
        // Check if post has featured image and platform supports images
        if (!has_post_thumbnail($this->post_id)) {
            return false;
        }

        $capabilities = $this->driver_schema['capabilities'] ?? array();
        return isset($capabilities['image']) && $capabilities['image'] === true;
    }

    /**
     * Handle media upload to platform
     * 
     * @return array|WP_Error Upload result
     */
    private function handle_media_upload() {
        // This would handle media upload based on platform-specific requirements
        // Implementation depends on platform API requirements
        
        $featured_image = wp_get_attachment_image_src(get_post_thumbnail_id($this->post_id), 'full');
        
        if (!$featured_image) {
            return new \WP_Error('no_featured_image', 'No featured image found');
        }

        // Platform-specific media upload logic would go here
        // For now, return mock result
        return array(
            'media_id' => 'mock_media_id_' . time(),
            'media_url' => $featured_image[0]
        );
    }

    /**
     * Inject media data into payload
     * 
     * @param array $media_result Media upload result
     */
    private function inject_media_data($media_result) {
        // This would modify the payload to include media data
        // Implementation depends on platform-specific requirements
        
        // Placeholder for media injection logic
    }

    /**
     * Extract post ID from API response
     * 
     * @param array $response_data API response data
     * @return string|null Post ID if found
     */
    private function extract_post_id($response_data) {
        // Try common field names
        $possible_fields = array('id', 'post_id', 'message_id', 'data.id');
        
        foreach ($possible_fields as $field) {
            $value = $this->get_nested_value($response_data, $field);
            if ($value) {
                return $value;
            }
        }
        
        return null;
    }

    /**
     * Extract error message from API response
     * 
     * @param array $response_data API response data
     * @return string Error message
     */
    private function extract_error_message($response_data) {
        // Try common error field names
        $possible_fields = array('error', 'message', 'error.message', 'errors.0.message');
        
        foreach ($possible_fields as $field) {
            $value = $this->get_nested_value($response_data, $field);
            if ($value) {
                return $value;
            }
        }
        
        return null;
    }

    /**
     * Get nested value from array using dot notation
     * 
     * @param array  $array   Array to search
     * @param string $path    Dot-separated path
     * @return mixed Value or null
     */
    private function get_nested_value($array, $path) {
        $keys = explode('.', $path);
        $value = $array;
        
        foreach ($keys as $key) {
            if (!isset($value[$key])) {
                return null;
            }
            $value = $value[$key];
        }
        
        return $value;
    }

    /**
     * Log activity for debugging and user visibility
     * 
     * @param string $type    Log type (success, error, info)
     * @param string $message Log message
     */
    private function log_activity($type, $message) {
        $log_entry = array(
            'timestamp' => current_time('mysql'),
            'platform' => $this->driver_schema['slug'],
            'post_id' => $this->post_id,
            'type' => $type,
            'message' => $message
        );
        
        // Store in post meta for user visibility
        $logs = get_post_meta($this->post_id, '_smo_activity_logs', true);
        if (!is_array($logs)) {
            $logs = array();
        }
        
        $logs[] = $log_entry;
        
        // Keep only last 50 logs per post
        if (count($logs) > 50) {
            $logs = array_slice($logs, -50);
        }
        
        update_post_meta($this->post_id, '_smo_activity_logs', $logs);
        
        // Also log to error log for debugging
        error_log("SMO Social [{$type}]: " . $message);
    }

    /**
     * Get validation warnings for user feedback
     * 
     * @return array Validation warnings
     */
    public function get_warnings() {
        $warnings = array();
        
        // Check content length
        $post = get_post($this->post_id);
        $max_chars = $this->driver_schema['capabilities']['max_chars'] ?? 280;
        $content_length = strlen(strip_tags($post->post_content));
        
        if ($content_length > $max_chars) {
            $warnings[] = "Content length ({$content_length}) exceeds platform limit ({$max_chars})";
        }
        
        // Check if media is optimal for platform
        if (has_post_thumbnail($this->post_id)) {
            $image = wp_get_attachment_metadata(get_post_thumbnail_id($this->post_id));
            if ($image && isset($image['width']) && isset($image['height'])) {
                $aspect_ratio = $image['width'] / $image['height'];
                $optimal_ratio = $this->driver_schema['capabilities']['best_image_ratio'] ?? '16:9';
                
                // Simple ratio check (this would be more sophisticated in real implementation)
                if (abs($aspect_ratio - 1.77) > 0.3) {
                    $warnings[] = "Image aspect ratio ({$aspect_ratio}) may not be optimal for this platform";
                }
            }
        }
        
        return $warnings;
    }
}