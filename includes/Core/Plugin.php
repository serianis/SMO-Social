<?php
namespace SMOSocial\Core;

class Plugin {
    public static function needs_services() {
        if (!function_exists('wp_doing_cron') || wp_doing_cron() || (defined('WP_CLI') && WP_CLI)) {
            return true;
        }
        // CLI integrations dispatch AJAX programmatically without an HTTP input stream.
        if (PHP_SAPI === 'cli' && wp_doing_ajax()) {
            return true;
        }
        $page = sanitize_key((string) filter_input(INPUT_GET, 'page'));
        $action = sanitize_key((string) (filter_input(INPUT_POST, 'action') ?? filter_input(INPUT_GET, 'action')));
        return strpos($page, 'smo') === 0 || strpos($action, 'smo') === 0;
    }

    public function init() {
        $is_admin_or_ajax = !function_exists('is_admin')
            || is_admin()
            || (function_exists('wp_doing_ajax') && wp_doing_ajax());

        // Initialize admin interface only in admin / AJAX contexts
        if ($is_admin_or_ajax && class_exists('\SMOSocial\Admin\Admin')) {
            try {
                new \SMOSocial\Admin\Admin();
            } catch (\Exception $e) {
                \SMOSocial\Core\Logger::error('SMO Social: Error initializing Admin class: ' . $e->getMessage());
            }
        }

        // Initialize API handlers lazily on rest_api_init (or immediately outside WP)
        if (function_exists('add_action')) {
            add_action('rest_api_init', function () {
                new \SMOSocial\API\API();
            }, 5);
        } else {
            new \SMOSocial\API\API();
        }

        // Platforms\Manager and AI\Manager::getInstance() are already lazy-loaded on demand;
        // do not instantiate them eagerly on every request.

        add_action('admin_post_smo_workspace', [\SMOSocial\Admin\Workspace::class, 'submit']);
        add_action('admin_enqueue_scripts', [\SMOSocial\Admin\Workspace::class, 'assets']);
        $page = sanitize_key((string) filter_input(INPUT_GET, 'page'));
        $ajax = function_exists('wp_doing_ajax') && wp_doing_ajax() && self::needs_services();
        $cron = function_exists('wp_doing_cron') && wp_doing_cron();
        $cli = defined('WP_CLI') && WP_CLI;

        if ($cron || $cli || $ajax || (self::needs_services() && !get_transient('smo_cron_checked'))) {
            new \SMOSocial\Scheduling\Scheduler();
        }
        if ($cron || $cli || $ajax || $page === 'smo-social-analytics') {
            new \SMOSocial\Analytics\Dashboard();
        } elseif ($is_admin_or_ajax) {
            add_action('admin_menu', [\SMOSocial\Analytics\Dashboard::class, 'add_analytics_menu']);
        }
        if ($is_admin_or_ajax) {
            if ($ajax || in_array($page, ['smo-community', 'smo-reputation'], true)) {
                new \SMOSocial\Admin\CommunityMarketplace();
            } else {
                add_action('admin_menu', [\SMOSocial\Admin\CommunityMarketplace::class, 'add_admin_menu']);
            }
            if ($ajax || $page === 'smo-social-media-library') {
                new \SMOSocial\Content\MediaLibraryManager();
            } else {
                add_action('admin_menu', [\SMOSocial\Content\MediaLibraryManager::class, 'add_media_library_menu']);
            }
        }

        // BrandingManager also supports wp-login.php custom login branding
        if (($is_admin_or_ajax || (isset($GLOBALS['pagenow']) && $GLOBALS['pagenow'] === 'wp-login.php'))
            && class_exists('\SMOSocial\WhiteLabel\BrandingManager')) {
            try {
                new \SMOSocial\WhiteLabel\BrandingManager();
            } catch (\Exception $e) {
                \SMOSocial\Core\Logger::error('SMO Social: Error initializing BrandingManager: ' . $e->getMessage());
            }
        }

        // Initialize lightweight real-time AJAX compatibility hooks
        $this->init_realtime_features();

        // Add hooks
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_frontend_scripts'));
    }

    /**
     * Initialize real-time features (lazy: do not pre-allocate legacy WebSocket connection pools on page load)
     */
    private function init_realtime_features() {
        // Add AJAX handlers for backwards-compatible WebSocket endpoints
        add_action('wp_ajax_smo_get_websocket_config', array($this, 'ajax_get_websocket_config'));
        add_action('wp_ajax_smo_get_websocket_token', array($this, 'ajax_get_websocket_token'));
    }

    public function enqueue_scripts($hook) {
        if (strpos($hook, 'smo-social') === false) {
            return;
        }

        wp_enqueue_script('smo-social-admin', SMO_SOCIAL_PLUGIN_URL . 'assets/js/admin.js', array('wp-element'), SMO_SOCIAL_VERSION, true);
        wp_enqueue_style('smo-social-admin', SMO_SOCIAL_PLUGIN_URL . 'assets/css/admin.css', array(), SMO_SOCIAL_VERSION);

        // Enqueue real-time features
        wp_enqueue_script('smo-realtime', SMO_SOCIAL_PLUGIN_URL . 'assets/js/smo-realtime.js', array('jquery'), SMO_SOCIAL_VERSION, true);

        // Localize script with AJAX data and WebSocket token
        wp_localize_script('smo-realtime', 'smo_ajax_object', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('smo_social_nonce'),
            'websocket_token' => $this->get_websocket_token_for_current_user()
        ));
    }

    public function enqueue_frontend_scripts() {
        // Opt-in only: avoids a script + token query on every public page.
        if (!apply_filters('smosocial_enable_frontend_realtime', false)) {
            return;
        }
        // Enqueue real-time features on frontend if user is logged in
        if (is_user_logged_in()) {
            wp_enqueue_script('smo-realtime', SMO_SOCIAL_PLUGIN_URL . 'assets/js/smo-realtime.js', array('jquery'), SMO_SOCIAL_VERSION, true);

            wp_localize_script('smo-realtime', 'smo_ajax_object', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('smo_social_nonce'),
                'websocket_token' => $this->get_websocket_token_for_current_user()
            ));
        }
    }

    /**
     * Get WebSocket token for current user
     */
    private function get_websocket_token_for_current_user() {
        $user_id = get_current_user_id();
        if (!$user_id) {
            return null;
        }

        // Try to get from RealTimeCollaboration
        if (class_exists('\SMOSocial\Collaboration\RealTimeCollaboration')) {
            $collaboration = new \SMOSocial\Collaboration\RealTimeCollaboration();
            if (method_exists($collaboration, 'get_websocket_token')) {
                return $collaboration->get_websocket_token($user_id);
            }
        }

        // Generate a simple token for testing
        return 'test_token_' . md5($user_id . '_smo_social_' . time());
    }

    /**
     * AJAX handler for WebSocket configuration
     */
    public function ajax_get_websocket_config() {
        // Enhanced nonce validation with multiple fallback strategies
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        $ajax_nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        
        // Try different nonce validation strategies
        $nonce_valid = false;
        
        // Strategy 1: Check if it's a REST API nonce
        if (!$nonce_valid && function_exists('wp_verify_nonce') && function_exists('wp_create_nonce')) {
            $rest_nonce = wp_create_nonce('wp_rest');
            if (wp_verify_nonce($nonce, 'wp_rest') || wp_verify_nonce($ajax_nonce, 'wp_rest')) {
                $nonce_valid = true;
            }
        }
        
        // Strategy 2: Check if it's a standard AJAX nonce
        if (!$nonce_valid && function_exists('check_ajax_referer')) {
            try {
                check_ajax_referer('smo_social_nonce', 'nonce');
                $nonce_valid = true;
            } catch (\Exception $e) {
            }
        }
        
        // Strategy 3: Check if it's a general WordPress nonce
        if (!$nonce_valid && function_exists('wp_verify_nonce')) {
            if (wp_verify_nonce($nonce, 'smo_social_nonce') || wp_verify_nonce($ajax_nonce, 'smo_social_nonce')) {
                $nonce_valid = true;
            }
        }
        
        if (!$nonce_valid) {
            wp_send_json(array(
                'success' => false,
                'message' => 'Nonce validation failed',
                'url' => null
            ));
            return;
        }

        if (!is_user_logged_in()) {
            wp_die(esc_html__('Unauthorized', 'smo-social'));
        }

        // Enhanced logging for debugging
        
        // Try multiple fallback options with logging
        $config = array('url' => null);
        $attempts = array();

        // Attempt 1: Try local WebSocket server (WordPress-based)
        try {
            if (class_exists('\SMOSocial\WebSocket\WebSocketServerManager')) {
                $ws_manager = new \SMOSocial\WebSocket\WebSocketServerManager();
                $status = $ws_manager->get_status();
                
                if (!empty($status['config']['port']) && $status['running']) {
                    $protocol = !empty($status['config']['ssl']) ? 'wss' : 'ws';
                    $host = sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'] ?? 'localhost'));
                    $port = $status['config']['port'];
                    
                    // Remove default ports from host if present
                    $host = preg_replace('/:\d+$/', '', $host);
                    
                    $local_url = "{$protocol}://{$host}:{$port}";
                    $config['url'] = $local_url;
                    $attempts[] = "WordPress server: {$local_url}";
                }
            }
        } catch (\Exception $e) {
            \SMOSocial\Core\Logger::error('SMO WebSocket: WordPress server error: ' . $e->getMessage());
            $attempts[] = "WordPress server failed: " . $e->getMessage();
        }

        // Attempt 2: Check for alternative WebSocket configurations
        if (!$config['url']) {
            try {
                // Check for custom WebSocket server configurations
                $custom_ws_config = get_option('smo_custom_websocket_config', []);
                if (!empty($custom_ws_config) && !empty($custom_ws_config['url'])) {
                    $config['url'] = $custom_ws_config['url'];
                    $attempts[] = "Custom WebSocket: " . $custom_ws_config['url'];
                }
            } catch (\Exception $e) {
                $attempts[] = "Custom WebSocket check failed: " . $e->getMessage();
            }
        }

        // Attempt 3: Check WordPress option fallback
        if (!$config['url']) {
            try {
                $ws_config = get_option('smo_websocket_config');
                if (!empty($ws_config) && !empty($ws_config['port'])) {
                    $protocol = !empty($ws_config['ssl_key_file']) && !empty($ws_config['ssl_cert_file']) ? 'wss' : 'ws';
                    $host = sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'] ?? 'localhost'));
                    $port = $ws_config['port'];
                    
                    // Remove default ports from host if present
                    $host = preg_replace('/:\d+$/', '', $host);

                    $option_url = "{$protocol}://{$host}:{$port}";
                    $config['url'] = $option_url;
                    $attempts[] = "WP option: {$option_url}";
                }
            } catch (\Exception $e) {
                \SMOSocial\Core\Logger::error('SMO WebSocket: WP option error: ' . $e->getMessage());
                $attempts[] = "WP option failed: " . $e->getMessage();
            }
        }

        // Final fallback to working public WebSocket
        if (!$config['url']) {
            // Public fallback removed to prevent connection errors to unreliable services
            // The client will handle null URL by disabling real-time features gracefully
            $config['url'] = null;
        }

        // Log all attempted URLs for debugging

        // Return success response with proper structure
        $config['success'] = true;
        $config['message'] = 'WebSocket configuration retrieved successfully';

        /*
        $config = array('url' => null);

        // Try to get WebSocket manager configuration first
        try {
            if (class_exists('\SMOSocial\WebSocket\WebSocketServerManager')) {
                $ws_manager = new \SMOSocial\WebSocket\WebSocketServerManager();
                $status = $ws_manager->get_status();
                
                if (!empty($status['config']['port'])) {
                    $protocol = !empty($status['config']['ssl']) ? 'wss' : 'ws';
                    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
                    $port = $status['config']['port'];
                    
                    // Remove default ports from host if present
                    $host = preg_replace('/:\d+$/', '', $host);
                    
                    $config['url'] = "{$protocol}://{$host}:{$port}";
                }
            }
        } catch (\Exception $e) {
            Logger::error('SMO Social: WebSocket config error: ' . $e->getMessage());
        }

        // Fallback to direct option check if WebSocket manager failed
        if (!$config['url']) {
            $ws_config = get_option('smo_websocket_config');
            if (!empty($ws_config) && !empty($ws_config['port'])) {
                $protocol = !empty($ws_config['ssl_key_file']) && !empty($ws_config['ssl_cert_file']) ? 'wss' : 'ws';
                $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
                $port = $ws_config['port'];
                
                // Remove default ports from host if present
                $host = preg_replace('/:\d+$/', '', $host);

                $config['url'] = "{$protocol}://{$host}:{$port}";
            }
        }

        // Final fallback to a public WebSocket for testing if no local server is configured
        if (!$config['url']) {
            $config['url'] = 'wss://socketsbay.com/wss/v2/1/demo/';
        }
        */
        
        wp_send_json($config);
    }

    /**
     * Get WebSocket manager instance
     */
    private function get_websocket_manager() {
        // Try to get from global scope first
        if (isset($GLOBALS['smosocial_websocket_manager'])) {
            return $GLOBALS['smosocial_websocket_manager'];
        }

        // Create new instance and store in global scope
        try {
            $ws_manager = new \SMOSocial\WebSocket\WebSocketServerManager();
            $GLOBALS['smosocial_websocket_manager'] = $ws_manager;
            return $ws_manager;
        } catch (\Exception $e) {
            \SMOSocial\Core\Logger::error('SMO Social: Failed to create WebSocket manager: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * AJAX handler for WebSocket token
     */
    public function ajax_get_websocket_token() {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_die(esc_html__('Unauthorized', 'smo-social'));
        }

        $token = $this->get_websocket_token_for_current_user();

        wp_send_json(array(
            'token' => $token,
            'user_id' => get_current_user_id()
        ));
    }
}
