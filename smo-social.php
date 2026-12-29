<?php
/**
 * Plugin Name: SMO Social
 * Plugin URI: https://github.com/serianis/SMO-Social
 * Description: A comprehensive social media optimization plugin supporting 30+ platforms with AI-powered features, scheduling, analytics, and more. Free and open source under GPLv3 or later, all features included.
 * Version: 2.0.0
 * Author: Stelios Theodoridis
 * Author URI: https://texnologia.net/
 * License: GPL-3.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: smo-social
 * Requires at least: 5.9
 * Requires PHP: 8.2
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Environment detection using the new utility
// Keep third-party references to the original public namespace resolvable.
spl_autoload_register(static function (string $legacy): void {
    $prefix = 'SMO_Social\\';
    if (!str_starts_with($legacy, $prefix)) {
        return;
    }
    $canonical = 'SMOSocial\\' . substr($legacy, strlen($prefix));
    if (class_exists($canonical) || interface_exists($canonical) || trait_exists($canonical)) {
        class_alias($canonical, $legacy);
    }
});

require_once __DIR__ . '/includes/EnvironmentDetector.php';

// Define plugin constants first
if (!defined('SMO_SOCIAL_VERSION')) {
    define('SMO_SOCIAL_VERSION', '2.0.0');
}
if (!defined('SMO_SOCIAL_PLUGIN_DIR')) {
    define('SMO_SOCIAL_PLUGIN_DIR', __DIR__ . '/');
}
if (!defined('SMO_SOCIAL_PLUGIN_BASENAME')) {
    define('SMO_SOCIAL_PLUGIN_BASENAME', 'smo-social/smo-social.php');
}
if (!defined('SMO_SOCIAL_PLUGIN_FILE')) {
    define('SMO_SOCIAL_PLUGIN_FILE', __FILE__);
}

// Load compatibility layer and global declarations for standalone mode
if (!\SMOSocial\Utilities\EnvironmentDetector::isWordPress()) {
    if (!defined('SMOSOCIAL_STANDALONE')) {
        define('SMOSOCIAL_STANDALONE', true);
    }

    // Define ABSPATH for compatibility
    if (!defined('ABSPATH')) {
        define('ABSPATH', dirname(__FILE__) . '/');
    }

    // Load WordPress function compatibility layer
    if (!is_file(__DIR__ . '/includes/wordpress-functions.php')) {
        return;
    }
    require_once __DIR__ . '/includes/wordpress-functions.php';
    require_once __DIR__ . '/includes/global-declarations.php';
    require_once __DIR__ . '/includes/type-stubs.php';
}

if (!function_exists('smosocial_is_wordpress')) {
    function smosocial_is_wordpress() {
        return \SMOSocial\Utilities\EnvironmentDetector::isWordPress();
    }
}

// Define plugin URL based on environment
if (!defined('SMO_SOCIAL_PLUGIN_URL')) {
    if (smosocial_is_wordpress() && function_exists('plugin_dir_url')) {
        define('SMO_SOCIAL_PLUGIN_URL', plugin_dir_url(__FILE__));
    } else {
        // Standalone callers can override this relative path before bootstrap.
        define('SMO_SOCIAL_PLUGIN_URL', '/smo-social/');
    }
}

// Update basename for WordPress mode
if (smosocial_is_wordpress() && function_exists('plugin_basename') && !defined('SMO_SOCIAL_PLUGIN_BASENAME')) {
    define('SMO_SOCIAL_PLUGIN_BASENAME', plugin_basename(__FILE__));
}

require_once __DIR__ . '/includes/Core/Logger.php';

// Forward legacy extension hooks during the prefix migration.
if (smosocial_is_wordpress()) {
    add_action('smosocial_after_class_load', static function (...$args) {
        do_action_deprecated('smo_after_class_load', $args, '2.0.0', 'smosocial_after_class_load');
    }, 1, PHP_INT_MAX);
    add_action('smosocial_ai_provider_configured', static function (...$args) {
        do_action_deprecated('smo_ai_provider_configured', $args, '2.0.0', 'smosocial_ai_provider_configured');
    }, 1, PHP_INT_MAX);
    add_action('smosocial_before_class_load', static function (...$args) {
        do_action_deprecated('smo_before_class_load', $args, '2.0.0', 'smosocial_before_class_load');
    }, 1, PHP_INT_MAX);
    add_action('smosocial_branding_setting_updated', static function (...$args) {
        do_action_deprecated('smo_branding_setting_updated', $args, '2.0.0', 'smosocial_branding_setting_updated');
    }, 1, PHP_INT_MAX);
    add_filter('smosocial_critical_platforms', static function ($value) {
        return apply_filters_deprecated('smo_critical_platforms', [$value], '2.0.0', 'smosocial_critical_platforms');
    }, 1);
    add_action('smosocial_process_queue_now', static function (...$args) {
        do_action_deprecated('smo_process_queue_now', $args, '2.0.0', 'smosocial_process_queue_now');
    }, 1, PHP_INT_MAX);
    add_filter('smosocial_ai_provider', static function ($value) {
        return apply_filters_deprecated('smo_social_ai_provider', [$value], '2.0.0', 'smosocial_ai_provider');
    }, 1);
    add_action('smosocial_critical_error', static function (...$args) {
        do_action_deprecated('smo_social_critical_error', $args, '2.0.0', 'smosocial_critical_error');
    }, 1, PHP_INT_MAX);
    add_filter('smosocial_enable_frontend_realtime', static function ($value) {
        return apply_filters_deprecated('smo_social_enable_frontend_realtime', [$value], '2.0.0', 'smosocial_enable_frontend_realtime');
    }, 1);
    add_action('smosocial_error_log', static function (...$args) {
        do_action_deprecated('smo_social_error_log', $args, '2.0.0', 'smosocial_error_log');
    }, 1, PHP_INT_MAX);
    add_action('smosocial_user_action', static function (...$args) {
        do_action_deprecated('smo_user_action', $args, '2.0.0', 'smosocial_user_action');
    }, 1, PHP_INT_MAX);
    add_action('smosocial_websocket_message', static function (...$args) {
        do_action_deprecated('smo_websocket_message', $args, '2.0.0', 'smosocial_websocket_message');
    }, 1, PHP_INT_MAX);
}

// Validate environment and display any issues
$smosocial_validation_results = \SMOSocial\Utilities\EnvironmentDetector::validateEnvironment();
if (!$smosocial_validation_results['valid']) {
    $smosocial_error_message = 'SMO Social Plugin Environment Errors:' . PHP_EOL;
    foreach ($smosocial_validation_results['errors'] as $error) {
        $smosocial_error_message .= '- ' . $error . PHP_EOL;
    }
    
    if (smosocial_is_wordpress()) {
        add_action('admin_notices', function() use ($smosocial_validation_results) {
            foreach ($smosocial_validation_results['errors'] as $error) {
                echo '<div class="notice notice-error"><p>' . esc_html($error) . '</p></div>';
            }
        });
    } else {
        echo "<!-- SMO Social Environment Errors -->" . PHP_EOL;
        echo esc_html($smosocial_error_message);
        \SMOSocial\Utilities\EnvironmentDetector::log($smosocial_error_message, 'error');
    }
}

// Autoload classes
spl_autoload_register(function ($class_name) {
    if (strpos($class_name, 'SMOSocial\\') === 0) {
        $class_name = str_replace('SMOSocial\\', '', $class_name);
        $class_name = str_replace('\\', '/', $class_name);
        $file_path = SMO_SOCIAL_PLUGIN_DIR . 'includes/' . $class_name . '.php';
        if (file_exists($file_path)) {
            require_once $file_path;
        }
    }
});

// Initialize the plugin
function smosocial_init() {
    // Error handling for missing dependencies
    $errors = array();
    
    // Validate WordPress dependencies if in WordPress mode
    if (smosocial_is_wordpress()) {
        // Validate WordPress version
        if (function_exists('get_bloginfo')) {
            $wp_version = get_bloginfo('version');
            if (version_compare($wp_version, '5.9', '<')) {
                $errors[] = sprintf(/* translators: %s: Installed WordPress version. */
                    __('SMO Social requires WordPress 5.9 or higher. Current version: %s', 'smo-social'), $wp_version);
            }
        }
    } else {
        // Standalone mode initialization
        echo "<!-- SMO Social Plugin - Standalone Mode -->\n";
        
        // Set up standalone mode environment
        if (!defined('WPINC')) {
            define('WPINC', 'wp-includes');
        }
        if (!defined('WP_CONTENT_DIR')) {
            define('WP_CONTENT_DIR', ABSPATH . 'wp-content');
        }
    }
    
    // Display errors if any
    if (!empty($errors)) {
        if (smosocial_is_wordpress() && function_exists('add_action')) {
            add_action('admin_notices', function() use ($errors) {
                foreach ($errors as $error) {
                    echo '<div class="notice notice-error"><p>' . esc_html($error) . '</p></div>';
                }
            });
        } else {
            foreach ($errors as $error) {
                echo "Error: " . esc_html($error) . "\n";
            }
        }
        return;
    }
    
    if (smosocial_is_wordpress()) {
        \SMOSocial\Admin\AutoShare::register();
    }

    // Fast-path for public frontend visitor requests: zero DB queries & lazy REST-only boot.
    $is_wp_backend = !smosocial_is_wordpress()
        || (function_exists('is_admin') && is_admin())
        || (function_exists('wp_doing_ajax') && wp_doing_ajax())
        || (function_exists('wp_doing_cron') && wp_doing_cron())
        || (defined('WP_CLI') && WP_CLI)
        || (isset($GLOBALS['pagenow']) && $GLOBALS['pagenow'] === 'wp-login.php');

    if (!$is_wp_backend) {
        // Register REST endpoints lazily only if a REST API request actually executes
        add_action('rest_api_init', function () {
            if (file_exists(SMO_SOCIAL_PLUGIN_DIR . 'includes/Integrations/IntegrationActivator.php')) {
                require_once SMO_SOCIAL_PLUGIN_DIR . 'includes/Integrations/IntegrationActivator.php';
                if (class_exists('SMOSocial\\Integrations\\IntegrationActivator')) {
                    \SMOSocial\Integrations\IntegrationActivator::init();
                }
            }
            if (class_exists('SMOSocial\\API\\API')) {
                new \SMOSocial\API\API();
            }
            if (file_exists(SMO_SOCIAL_PLUGIN_DIR . 'includes/RealTime/RealTimeManager.php')) {
                require_once SMO_SOCIAL_PLUGIN_DIR . 'includes/RealTime/RealTimeManager.php';
                if (class_exists('SMOSocial\\RealTime\\RealTimeManager')) {
                    $rt = new \SMOSocial\RealTime\RealTimeManager();
                    $rt->initialize();
                    $rt->register_compatibility_routes();
                    $GLOBALS['smosocial_real_time_manager'] = $rt;
                }
            }
        }, 5);

        // Opt-in frontend realtime scripts (no-op unless smo_social_enable_frontend_realtime filter is true)
        add_action('wp_enqueue_scripts', function () {
            if (!apply_filters('smosocial_enable_frontend_realtime', false)) {
                return;
            }
            if (class_exists('SMOSocial\\Core\\Plugin')) {
                $plugin = new \SMOSocial\Core\Plugin();
                $plugin->enqueue_frontend_scripts();
            }
        });
        return;
    }

    // Initialize enhanced security components
    $security_files = array(
        SMO_SOCIAL_PLUGIN_DIR . 'includes/Security/CSRFManager.php',
        SMO_SOCIAL_PLUGIN_DIR . 'includes/Security/InputValidator.php',
        SMO_SOCIAL_PLUGIN_DIR . 'includes/Core/EnhancedCacheManager.php'
    );
    
    foreach ($security_files as $file) {
        if (file_exists($file)) {
            try {
                require_once $file;
            } catch (Exception $e) {
                \SMOSocial\Core\Logger::error("SMO Social: Error loading security file: " . $file . " - " . $e->getMessage());
            }
        } else {
            \SMOSocial\Core\Logger::error("SMO Social: Missing security file: " . $file);
        }
    }
    
    // Initialize security systems
    if (class_exists('SMOSocial\\Security\\CSRFManager')) {
        try {
            \SMOSocial\Security\CSRFManager::init();
        } catch (Exception $e) {
            \SMOSocial\Core\Logger::error("SMO Social: Error initializing CSRF Manager: " . $e->getMessage());
        }
    }
    
    // Load performance optimizations
    $perf_files = array(
        SMO_SOCIAL_PLUGIN_DIR . 'performance-optimizations/database-optimizations.php',
        SMO_SOCIAL_PLUGIN_DIR . 'performance-optimizations/ai-optimizations.php',
        SMO_SOCIAL_PLUGIN_DIR . 'performance-optimizations/platform-optimizations.php'
    );
    
    foreach ($perf_files as $file) {
        if (file_exists($file)) {
            try {
                require_once $file;
            } catch (Exception $e) {
                \SMOSocial\Core\Logger::error("SMO Social: Error loading performance file: " . $file . " - " . $e->getMessage());
            }
        }
    }
    
    $load_services = \SMOSocial\Core\Plugin::needs_services();
    if ($load_services && class_exists('SMOSocial\Integrations\IntegrationActivator')) {
        \SMOSocial\Integrations\IntegrationActivator::init();
    }

    // Initialize core class with error handling
    if (file_exists(SMO_SOCIAL_PLUGIN_DIR . 'includes/Core/Plugin.php')) {
        try {
            require_once SMO_SOCIAL_PLUGIN_DIR . 'includes/Core/Plugin.php';
            if (class_exists('SMOSocial\\Core\\Plugin')) {
                $plugin = new SMOSocial\Core\Plugin();
                $plugin->init();
            }
        } catch (Exception $e) {
            \SMOSocial\Core\Logger::error("SMO Social: Error initializing core plugin: " . $e->getMessage());
            // In standalone mode, we can continue without full functionality
            if (!smosocial_is_wordpress()) {
                \SMOSocial\Core\Logger::error("SMO Social: Continuing in limited standalone mode");
            } else {
                return;
            }
        }
    }
    
    // Initialize Real-Time system (replaces WebSocket with REST API polling)
    if ($load_services && smosocial_is_wordpress()) {
        if (file_exists(SMO_SOCIAL_PLUGIN_DIR . 'includes/RealTime/RealTimeManager.php')) {
            try {
                require_once SMO_SOCIAL_PLUGIN_DIR . 'includes/RealTime/RealTimeManager.php';
                if (class_exists('SMOSocial\\RealTime\\RealTimeManager')) {
                    $real_time_manager = new \SMOSocial\RealTime\RealTimeManager();
                    $real_time_manager->initialize();
                    
                    // Store instance globally for access
                    $GLOBALS['smosocial_real_time_manager'] = $real_time_manager;
                    

                }
            } catch (Exception $e) {
                \SMOSocial\Core\Logger::error("SMO Social: Error initializing Real-Time system: " . $e->getMessage());
            }
        }
    }
    
    // Schedule AI optimizations if class exists
    if ($load_services && !get_transient('smo_cron_checked') && class_exists('SMOSocial\\Performance\\AI\\AIoptimizations')) {
        try {
            \SMOSocial\Performance\AI\AIoptimizations::schedule_ai_optimizations();
        } catch (Exception $e) {
            \SMOSocial\Core\Logger::error("SMO Social: Error scheduling AI optimizations: " . $e->getMessage());
        }
    }
}

// Hook initialization based on environment
if (smosocial_is_wordpress()) {
    if (function_exists('add_action')) {
        add_action('plugins_loaded', 'smosocial_init');
    }
} else {
    // In standalone mode, initialize immediately
    smosocial_init();
}

// Activation hook
if (smosocial_is_wordpress()) {
    register_activation_hook(__FILE__, 'smosocial_activate');
}
function smosocial_activate() {
    // Capture any stray output so activation never emits "unexpected output"; log it for diagnosis.
    ob_start();
    try {
        smosocial_activate_inner();
    } finally {
        $smo_stray_output = ob_get_clean();
        if ($smo_stray_output !== '' && $smo_stray_output !== false) {
            \SMOSocial\Core\Logger::error('SMO Social: suppressed ' . strlen($smo_stray_output) . ' chars of output during activation: ' . substr(wp_strip_all_tags($smo_stray_output), 0, 500));
        }
    }
}

function smosocial_activate_inner() {
    // Initialize Integration System
    if (file_exists(SMO_SOCIAL_PLUGIN_DIR . 'includes/Integrations/IntegrationActivator.php')) {
        require_once SMO_SOCIAL_PLUGIN_DIR . 'includes/Integrations/IntegrationActivator.php';
        if (class_exists('SMOSocial\\Integrations\\IntegrationActivator')) {
            \SMOSocial\Integrations\IntegrationActivator::activate();
        }
    }
    
    // Run the activator for database setup and default options
    if (file_exists(SMO_SOCIAL_PLUGIN_DIR . 'includes/Core/Activator.php')) {
        require_once SMO_SOCIAL_PLUGIN_DIR . 'includes/Core/Activator.php';
        if (class_exists('SMOSocial\\Core\\Activator')) {
            \SMOSocial\Core\Activator::activate();
        }
    }
    
    // Initialize Real-Time system on activation
    if (smosocial_is_wordpress()) {
        if (file_exists(SMO_SOCIAL_PLUGIN_DIR . 'includes/RealTime/RealTimeManager.php')) {
            try {
                require_once SMO_SOCIAL_PLUGIN_DIR . 'includes/RealTime/RealTimeManager.php';
                if (class_exists('SMOSocial\\RealTime\\RealTimeManager')) {
                    $real_time_manager = new \SMOSocial\RealTime\RealTimeManager();
                    $real_time_manager->initialize();
                }
            } catch (Exception $e) {
                \SMOSocial\Core\Logger::error("SMO Social: Error initializing Real-Time system on activation: " . $e->getMessage());
            }
        }
    }
    
    // Log activation in standalone mode
    if (!smosocial_is_wordpress()) {
        \SMOSocial\Core\Logger::error("SMO Social Plugin activated in standalone mode");
    }
}

// Run idempotent schema migration for existing installs after plugin updates.
if (smosocial_is_wordpress() && function_exists('add_action')) {
    add_action('admin_init', function () {
        if (class_exists('SMOSocial\\Core\\Activator')) {
            \SMOSocial\Core\Activator::maybe_upgrade();
        }
    });
}

// Deactivation hook
if (smosocial_is_wordpress()) {
    register_deactivation_hook(__FILE__, 'smosocial_deactivate');
}
function smosocial_deactivate() {
    // Run the deactivator for cleanup
    if (file_exists(SMO_SOCIAL_PLUGIN_DIR . 'includes/Core/Deactivator.php')) {
        require_once SMO_SOCIAL_PLUGIN_DIR . 'includes/Core/Deactivator.php';
        if (class_exists('SMOSocial\\Core\\Deactivator')) {
            \SMOSocial\Core\Deactivator::deactivate();
        }
    }
    
    // Cleanup Real-Time system on deactivation
    if (smosocial_is_wordpress() && isset($GLOBALS['smosocial_real_time_manager'])) {
        try {
            $GLOBALS['smosocial_real_time_manager']->cleanup_on_deactivation();
        } catch (Exception $e) {
            \SMOSocial\Core\Logger::error("SMO Social: Error cleaning up Real-Time system on deactivation: " . $e->getMessage());
        }
    }
    
    // Log deactivation in standalone mode
    if (!smosocial_is_wordpress()) {
        \SMOSocial\Core\Logger::error("SMO Social Plugin deactivated in standalone mode");
    }
}

// Uninstall is handled by uninstall.php


// --- SMO-Social Greenfield Architecture Wiring (feature flag OFF by default) ---
if (smosocial_is_wordpress()) {
    add_action('plugins_loaded', function () {
        if (!filter_var(get_option('smo_enable_greenfield', false), FILTER_VALIDATE_BOOLEAN)) {
            return;
        }
        $smo_autoload = SMO_SOCIAL_PLUGIN_DIR . 'vendor/autoload.php';
        if (file_exists($smo_autoload)) {
            require_once $smo_autoload;
        }
        if (class_exists('SMOSocial\\Greenfield\\GreenfieldBootstrap')) {
            \SMOSocial\Greenfield\GreenfieldBootstrap::init();
        }
    }, 20);
}
