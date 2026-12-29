<?php
/**
 * Enhanced SMO Social Create Post View
 * 
 * Comprehensive post creation interface with all advanced features:
 * - Link posts with preview generation
 * - Video posts from links
 * - Image posts with collections
 * - Post templates
 * - URL shortener integration
 * - Image editor
 * - Best time suggestions
 * - Reshare options
 * - AI-powered optimization
 */

// Debug logging - only output to server logs, not browser
if (defined('WP_DEBUG') && WP_DEBUG) {
    \SMOSocial\Core\Logger::error('SMO Social Debug: EnhancedCreatePost.php file started loading');
    
    // Start of file diagnostic
    \SMOSocial\Core\Logger::error('SMO Social Debug: ABSPATH defined: ' . (defined('ABSPATH') ? 'YES' : 'NO'));
    \SMOSocial\Core\Logger::error('SMO Social Debug: Current working directory: ' . getcwd());
    
}

if (!defined('ABSPATH')) {
    if (defined('WP_DEBUG') && WP_DEBUG) {
        \SMOSocial\Core\Logger::error('SMO Social Debug: ABSPATH not defined, exiting');
    }
    exit;
}

// Include WordPress function stubs for Intelephense compatibility
if (defined('WP_DEBUG') && WP_DEBUG) {
    \SMOSocial\Core\Logger::error('SMO Social Debug: Including WordPress function stubs');
}
if (!defined('WPINC')) { require_once __DIR__ . '/../../wordpress-functions.php'; }

// Check if we're in a WordPress environment and safely enqueue scripts
if (defined('WP_DEBUG') && WP_DEBUG) {
    \SMOSocial\Core\Logger::error('SMO Social Debug: wp_enqueue_media exists: ' . (function_exists('wp_enqueue_media') ? 'YES' : 'NO'));
    \SMOSocial\Core\Logger::error('SMO Social Debug: wp_enqueue_script exists: ' . (function_exists('wp_enqueue_script') ? 'YES' : 'NO'));
    \SMOSocial\Core\Logger::error('SMO Social Debug: wp_enqueue_media function: ' . (string) function_exists('wp_enqueue_media'));
    \SMOSocial\Core\Logger::error('SMO Social Debug: wp_enqueue_script function: ' . (string) function_exists('wp_enqueue_script'));
}

if (function_exists('wp_enqueue_media') && function_exists('wp_enqueue_script')) {
    wp_enqueue_media();
    wp_enqueue_script('jquery');
    wp_enqueue_script('jquery-validate', SMO_SOCIAL_PLUGIN_URL . 'assets/vendor/jquery-validation/jquery.validate.min.js', ['jquery'], '1.19.5', true);
    // Define plugin URL constant if not available
    if (!defined('SMO_SOCIAL_PLUGIN_URL')) {
        define('SMO_SOCIAL_PLUGIN_URL', plugin_dir_url(__FILE__) . '../../..//');
    }

    // Define plugin version constant if not available
    if (!defined('SMO_SOCIAL_VERSION')) {
        define('SMO_SOCIAL_VERSION', '2.0.0-debug');
    }

    // Add timestamp for cache busting
    $smosocial_timestamp = time();
    wp_enqueue_script('wp-api'); // Ensure WordPress REST API nonce is available
    
    // Enqueue enhanced create post scripts and styles
    // CSS and JS enqueuing moved to AssetManager for centralized management
    
    // Enqueue chat and realtime features
    wp_enqueue_script('smo-chat-interface', SMO_SOCIAL_PLUGIN_URL . 'assets/js/smo-chat-interface.js?v=' . $smosocial_timestamp, ['jquery', 'jquery-validate', 'wp-api'], SMO_SOCIAL_VERSION, true);
    // Chat styles moved to AssetManager for centralized management

    // Localize WebSocket script safely
    if (function_exists('wp_localize_script') && function_exists('admin_url') && function_exists('wp_create_nonce') && function_exists('get_current_user_id')) {
        wp_localize_script('smo-realtime', 'smo_ajax_object', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('smo_social_nonce'),
            'websocket_token' => wp_create_nonce('websocket_auth_' . get_current_user_id())
        ]);

        // Generate nonce for API authentication - prioritize wp_rest nonce
        $smosocial_rest_nonce = wp_create_nonce('wp_rest');
        $smosocial_chat_nonce = wp_create_nonce('smo_social_nonce');

        if (defined('WP_DEBUG') && WP_DEBUG) {
            
            
            \SMOSocial\Core\Logger::error('SMO Social Debug: Current user ID: ' . get_current_user_id());
            \SMOSocial\Core\Logger::error('SMO Social Debug: User logged in: ' . (is_user_logged_in() ? 'YES' : 'NO'));
        }

        // Localize script with API settings - prioritize wp_rest nonce
        wp_localize_script('smo-chat-interface', 'smoChatConfig', [
            'root' => esc_url_raw(rest_url('smo-social/v1/')),
            'nonce' => $smosocial_chat_nonce, // Keep for backward compatibility
            'restNonce' => $smosocial_rest_nonce, // Primary nonce for REST API
            'ajaxurl' => admin_url('admin-ajax.php'),
            'userId' => get_current_user_id(),
            'theme' => 'light',
            'autoScroll' => true,
            'showTyping' => true,
            'streamingEnabled' => true,
            'debug' => true
        ]);

        if (defined('WP_DEBUG') && WP_DEBUG) {
            \SMOSocial\Core\Logger::error('SMO Social Debug: Successfully localized smo-chat-interface script with restNonce');
            \SMOSocial\Core\Logger::error('SMO Social Debug: Localized config: ' . json_encode([
                'root' => esc_url_raw(rest_url('smo-social/v1/')),
                'nonce' => substr($smosocial_chat_nonce, 0, 8) . '...',
                'restNonce' => substr($smosocial_rest_nonce, 0, 8) . '...',
                'userId' => get_current_user_id()
            ]));
        }
    }
}

// Get available templates, network groups, and settings with fallbacks
$smosocial_templates = [];
$smosocial_network_groups = [];
$smosocial_url_shorteners = [];
$smosocial_best_times = [];

// Safe method calls with error handling
try {
    if (defined('WP_DEBUG') && WP_DEBUG) {
        \SMOSocial\Core\Logger::error('SMO Social Debug: Starting to get user network groups');

        if (isset($this) && method_exists($this, 'get_user_network_groups')) {
            $smosocial_network_groups = $this->get_user_network_groups();
            \SMOSocial\Core\Logger::error('SMO Social Debug: Successfully got network groups via $this');
        } else {
            \SMOSocial\Core\Logger::error('SMO Social Debug: $this not available for network groups, using fallback');
            // Fallback - check if Admin class has this method
            if (class_exists('\SMOSocial\Admin\Admin') && method_exists('\SMOSocial\Admin\Admin', 'get_user_network_groups')) {
                $smosocial_admin = new \SMOSocial\Admin\Admin();
                $smosocial_network_groups = $smosocial_admin->get_user_network_groups();
                \SMOSocial\Core\Logger::error('SMO Social Debug: Successfully got network groups via Admin class');
            } else {
                $smosocial_network_groups = array();
                \SMOSocial\Core\Logger::error('SMO Social Debug: Using empty network groups array');
            }
        }
    } else {
        if (isset($this) && method_exists($this, 'get_user_network_groups')) {
            $smosocial_network_groups = $this->get_user_network_groups();
        } else {
            // Fallback - check if Admin class has this method
            if (class_exists('\SMOSocial\Admin\Admin') && method_exists('\SMOSocial\Admin\Admin', 'get_user_network_groups')) {
                $smosocial_admin = new \SMOSocial\Admin\Admin();
                $smosocial_network_groups = $smosocial_admin->get_user_network_groups();
            } else {
                $smosocial_network_groups = array();
            }
        }
    }
} catch (Exception $e) {
    if (defined('WP_DEBUG') && WP_DEBUG) {
        \SMOSocial\Core\Logger::error('SMO Social: Error getting network groups: ' . $e->getMessage());
    }
    $smosocial_network_groups = array();
}

try {
    if (defined('WP_DEBUG') && WP_DEBUG) {
        \SMOSocial\Core\Logger::error('SMO Social Debug: Starting to get URL shortener settings');

        if (isset($this) && method_exists($this, 'get_url_shortener_settings')) {
            $smosocial_url_shorteners = $this->get_url_shortener_settings();
            \SMOSocial\Core\Logger::error('SMO Social Debug: Successfully got URL shortener settings via $this');
        } else {
            \SMOSocial\Core\Logger::error('SMO Social Debug: $this not available for URL shortener settings, using fallback');
            // Fallback - check if Admin class has this method
            if (class_exists('\SMOSocial\Admin\Admin') && method_exists('\SMOSocial\Admin\Admin', 'get_url_shortener_settings')) {
                $smosocial_admin = new \SMOSocial\Admin\Admin();
                $smosocial_url_shorteners = $smosocial_admin->get_url_shortener_settings();
                \SMOSocial\Core\Logger::error('SMO Social Debug: Successfully got URL shortener settings via Admin class');
            } else {
                $smosocial_url_shorteners = array();
                \SMOSocial\Core\Logger::error('SMO Social Debug: Using empty URL shortener settings array');
            }
        }
    } else {
        if (isset($this) && method_exists($this, 'get_url_shortener_settings')) {
            $smosocial_url_shorteners = $this->get_url_shortener_settings();
        } else {
            // Fallback - check if Admin class has this method
            if (class_exists('\SMOSocial\Admin\Admin') && method_exists('\SMOSocial\Admin\Admin', 'get_url_shortener_settings')) {
                $smosocial_admin = new \SMOSocial\Admin\Admin();
                $smosocial_url_shorteners = $smosocial_admin->get_url_shortener_settings();
            } else {
                $smosocial_url_shorteners = array();
            }
        }
    }
} catch (Exception $e) {
    if (defined('WP_DEBUG') && WP_DEBUG) {
        \SMOSocial\Core\Logger::error('SMO Social: Error getting URL shortener settings: ' . $e->getMessage());
    }
    $smosocial_url_shorteners = array();
}

try {
    if (defined('WP_DEBUG') && WP_DEBUG) {
        \SMOSocial\Core\Logger::error('SMO Social Debug: Starting to get best posting times');

        if (isset($this) && method_exists($this, 'get_best_posting_times')) {
            $smosocial_best_times = $this->get_best_posting_times();
            \SMOSocial\Core\Logger::error('SMO Social Debug: Successfully got best posting times via $this');
        } else {
            \SMOSocial\Core\Logger::error('SMO Social Debug: $this not available for best posting times, using fallback');
            // Fallback - check if Admin class has this method
            if (class_exists('\SMOSocial\Admin\Admin') && method_exists('\SMOSocial\Admin\Admin', 'get_best_posting_times')) {
                $smosocial_admin = new \SMOSocial\Admin\Admin();
                $smosocial_best_times = $smosocial_admin->get_best_posting_times();
                \SMOSocial\Core\Logger::error('SMO Social Debug: Successfully got best posting times via Admin class');
            } else {
                $smosocial_best_times = array();
                \SMOSocial\Core\Logger::error('SMO Social Debug: Using empty best times array');
            }
        }
    } else {
        if (isset($this) && method_exists($this, 'get_best_posting_times')) {
            $smosocial_best_times = $this->get_best_posting_times();
        } else {
            // Fallback - check if Admin class has this method
            if (class_exists('\SMOSocial\Admin\Admin') && method_exists('\SMOSocial\Admin\Admin', 'get_best_posting_times')) {
                $smosocial_admin = new \SMOSocial\Admin\Admin();
                $smosocial_best_times = $smosocial_admin->get_best_posting_times();
            } else {
                $smosocial_best_times = array();
            }
        }
    }
} catch (Exception $e) {
    if (defined('WP_DEBUG') && WP_DEBUG) {
        \SMOSocial\Core\Logger::error('SMO Social: Error getting best posting times: ' . $e->getMessage());
    }
    $smosocial_best_times = array();
}

// Generate CSRF token safely
$smosocial_csrf_token = '';
try {
    if (defined('WP_DEBUG') && WP_DEBUG) {
        \SMOSocial\Core\Logger::error('SMO Social Debug: Starting to generate CSRF token');
        \SMOSocial\Core\Logger::error('SMO Social Debug: CSRFManager class exists: ' . (class_exists('SMOSocial\\Security\\CSRFManager') ? 'YES' : 'NO'));

        if (class_exists('SMOSocial\\Security\\CSRFManager') && method_exists('SMOSocial\\Security\\CSRFManager', 'generateToken')) {
            $smosocial_csrf_token = SMOSocial\Security\CSRFManager::generateToken('create_post');
            \SMOSocial\Core\Logger::error('SMO Social Debug: Successfully generated CSRF token via CSRFManager');
        } else {
            \SMOSocial\Core\Logger::error('SMO Social Debug: CSRFManager not available, trying WordPress nonce');
            // Fallback to WordPress nonce
            if (function_exists('wp_create_nonce')) {
                $smosocial_csrf_token = wp_create_nonce('smo_create_post');
                \SMOSocial\Core\Logger::error('SMO Social Debug: Successfully generated CSRF token via WordPress nonce');
            } else {
                \SMOSocial\Core\Logger::error('SMO Social Debug: WordPress nonce function not available, using empty token');
                $smosocial_csrf_token = '';
            }
        }
    } else {
        if (class_exists('SMOSocial\\Security\\CSRFManager') && method_exists('SMOSocial\\Security\\CSRFManager', 'generateToken')) {
            $smosocial_csrf_token = SMOSocial\Security\CSRFManager::generateToken('create_post');
        } else {
            // Fallback to WordPress nonce
            if (function_exists('wp_create_nonce')) {
                $smosocial_csrf_token = wp_create_nonce('smo_create_post');
            } else {
                $smosocial_csrf_token = '';
            }
        }
    }
} catch (Exception $e) {
    if (function_exists('wp_create_nonce')) {
        $smosocial_csrf_token = wp_create_nonce('smo_create_post');
        if (defined('WP_DEBUG') && WP_DEBUG) {
            \SMOSocial\Core\Logger::error('SMO Social Debug: Generated CSRF token via WordPress nonce after error');
        }
    } else {
        $smosocial_csrf_token = '';
        if (defined('WP_DEBUG') && WP_DEBUG) {
            \SMOSocial\Core\Logger::error('SMO Social Debug: Unable to generate CSRF token, using empty string');
        }
    }
}

?>

<div class="wrap smo-enhanced-create-post">
    <div class="smo-create-post-header">
        <h1><?php esc_html_e('Create Enhanced Social Media Post', 'smo-social'); ?></h1>
        <div class="smo-post-actions">
            <button type="button" class="button"
                id="smo-save-template"><?php esc_html_e('Save as Template', 'smo-social'); ?></button>
            <button type="button" class="button" id="smo-preview-post"><?php esc_html_e('Preview', 'smo-social'); ?></button>
            <input type="submit" name="submit" id="submit" class="smo-btn smo-btn-primary"
                value="<?php esc_attr_e('Schedule Post', 'smo-social'); ?>">
        </div>
    </div>

    <form id="smo-enhanced-create-post-form" method="post" class="smo-form">
        <?php
        // Enhanced CSRF protection
        echo '<input type="hidden" name="csrf_token" value="' . esc_attr($smosocial_csrf_token) . '">';
        ?>

        <div class="smo-create-post-layout">
            <!-- Main Content Area -->
            <div class="smo-main-content">

                <!-- Post Type Selection -->
                <div class="smo-post-type-selector">
                    <h3><?php esc_html_e('Post Type', 'smo-social'); ?></h3>
                    <div class="smo-post-types">
                        <label class="smo-post-type">
                            <input type="radio" name="post_type" value="text" checked>
                            <span class="smo-type-icon">📝</span>
                            <span class="smo-type-label"><?php esc_html_e('Text Post', 'smo-social'); ?></span>
                        </label>
                        <label class="smo-post-type">
                            <input type="radio" name="post_type" value="link">
                            <span class="smo-type-icon">🔗</span>
                            <span class="smo-type-label"><?php esc_html_e('Link Post', 'smo-social'); ?></span>
                        </label>
                        <label class="smo-post-type">
                            <input type="radio" name="post_type" value="video">
                            <span class="smo-type-icon">🎥</span>
                            <span class="smo-type-label"><?php esc_html_e('Video Post', 'smo-social'); ?></span>
                        </label>
                        <label class="smo-post-type">
                            <input type="radio" name="post_type" value="image">
                            <span class="smo-type-icon">🖼️</span>
                            <span class="smo-type-label"><?php esc_html_e('Image Post', 'smo-social'); ?></span>
                        </label>
                        <label class="smo-post-type">
                            <input type="radio" name="post_type" value="gallery">
                            <span class="smo-type-icon">🖼️</span>
                            <span class="smo-type-label"><?php esc_html_e('Image Gallery', 'smo-social'); ?></span>
                        </label>
                        <label class="smo-post-type">
                            <input type="radio" name="post_type" value="reshare">
                            <span class="smo-type-icon">🔄</span>
                            <span class="smo-type-label"><?php esc_html_e('Reshare', 'smo-social'); ?></span>
                        </label>
                    </div>
                </div>

                <!-- Template Selection -->
                <div class="smo-template-selector">
                    <h3><?php esc_html_e('Post Template', 'smo-social'); ?></h3>
                    <label for="post_template" style="display: none;">Post Template</label>
                    <select id="post_template" name="post_template" class="smo-select">
                        <option value=""><?php esc_html_e('Select a template...', 'smo-social'); ?></option>
                        <?php foreach ($smosocial_templates as $smosocial_template): ?>
                            <option value="<?php echo esc_attr($smosocial_template['id']); ?>">
                                <?php echo esc_html($smosocial_template['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" class="button"
                        id="smo-load-template"><?php esc_html_e('Load Template', 'smo-social'); ?></button>
                </div>

                <!-- Content Editor -->
                <div class="smo-content-editor">
                    <h3><?php esc_html_e('Content', 'smo-social'); ?></h3>

                    <!-- Title -->
                    <div class="smo-form-field">
                        <label for="post_title" class="smo-form-label"><?php esc_html_e('Title (Optional)', 'smo-social'); ?></label>
                        <input type="text" id="post_title" name="post_title" class="smo-input"
                            placeholder="<?php esc_attr_e('Internal title for your reference', 'smo-social'); ?>"
                            aria-describedby="post_title-help">
                        <p id="post_title-help" class="smo-form-help">
                            <span class="icon">📝</span>
                            <?php esc_html_e('Internal title for your reference - not published', 'smo-social'); ?>
                        </p>
                    </div>

                    <!-- Main Content -->
                    <div class="smo-form-field required">
                        <label for="post_content" class="smo-form-label"><?php esc_html_e('Post Content', 'smo-social'); ?></label>
                        <textarea id="post_content" name="post_content" class="smo-textarea" rows="8" required
                            placeholder="<?php esc_attr_e('Write your engaging post content here...', 'smo-social'); ?>"
                            data-maxlength="500"
                            aria-describedby="post_content-help char-count-display"></textarea>
                        <div class="smo-character-counter" id="char-count-display">
                            <span id="char-count">0</span> <?php esc_html_e('characters', 'smo-social'); ?>
                        </div>
                        <p id="post_content-help" class="smo-form-help">
                            <span class="icon">✍️</span>
                            <?php esc_html_e('Write engaging content for your audience', 'smo-social'); ?>
                        </p>

                        <!-- Content Tools -->
                        <div class="smo-button-group">
                            <button type="button" class="button"
                                id="smo-add-emoji"><?php esc_html_e('Add Emoji', 'smo-social'); ?></button>
                            <button type="button" class="button"
                                id="smo-ai-optimize"><?php esc_html_e('AI Optimize', 'smo-social'); ?></button>
                            <button type="button" class="button"
                                id="smo-best-time"><?php esc_html_e('Best Time', 'smo-social'); ?></button>
                        </div>
                    </div>

                    <!-- Link-specific fields -->
                    <div class="smo-link-fields">
                        <div class="smo-form-field">
                            <label for="post_links"><?php esc_html_e('Links', 'smo-social'); ?></label>
                            <div class="smo-links-container">
                                <div id="smo-links-list">
                                    <div class="smo-link-item">
                                        <input type="url" name="post_links[]" class="smo-link-input regular-text"
                                            placeholder="<?php esc_attr_e('https://example.com', 'smo-social'); ?>">
                                        <button type="button" class="button smo-remove-link"
                                            >&times;</button>
                                        <button type="button"
                                            class="button smo-preview-link"><?php esc_html_e('Preview', 'smo-social'); ?></button>
                                    </div>
                                </div>
                                <button type="button" class="button"
                                    id="smo-add-link"><?php esc_html_e('Add Another Link', 'smo-social'); ?></button>
                            </div>

                            <!-- URL Shortener Options -->
                            <div class="smo-url-shortener-options">
                                <label>
                                    <input type="checkbox" name="auto_shorten_urls" value="1">
                                    <?php esc_html_e('Auto-shorten URLs', 'smo-social'); ?>
                                </label>
                                <label for="url_shortener_provider" style="display: none;">URL Shortener Provider</label>
                                <select name="url_shortener_provider" id="url_shortener_provider">
                                    <option value="bitly"><?php esc_html_e('Bitly', 'smo-social'); ?></option>
                                    <option value="rebrandly"><?php esc_html_e('Rebrandly', 'smo-social'); ?></option>
                                    <option value="sniply"><?php esc_html_e('Sniply', 'smo-social'); ?></option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Video-specific fields -->
                    <div class="smo-video-fields">
                        <div class="smo-form-field">
                            <label for="video_url"><?php esc_html_e('Video URL', 'smo-social'); ?></label>
                            <div class="smo-flex-gap-sm">
                                <input type="url" id="video_url" name="video_url" class="large-text"
                                    placeholder="<?php esc_attr_e('https://youtube.com/watch?v=...', 'smo-social'); ?>">
                                <button type="button" class="button" id="smo-preview-video">
                                    <?php esc_html_e('Preview', 'smo-social'); ?>
                                </button>
                            </div>
                            <p class="description">
                                <?php esc_html_e('Supports YouTube, Vimeo, and other video platforms', 'smo-social'); ?></p>
                        </div>
                    </div>

                    <!-- Gallery-specific fields -->
                    <div class="smo-gallery-fields">
                        <div class="smo-form-field">
                            <label><?php esc_html_e('Image Gallery (Up to 10 images)', 'smo-social'); ?></label>
                            <div id="smo-gallery-upload">
                                <button type="button" class="button"
                                    id="smo-add-gallery-images"><?php esc_html_e('Add Images', 'smo-social'); ?></button>
                                <div id="smo-gallery-list" class="smo-gallery-grid"></div>
                            </div>
                        </div>
                    </div>

                    <!-- Reshare-specific fields -->
                    <div class="smo-reshare-fields">
                        <div class="smo-form-field">
                            <label for="original_post_url"><?php esc_html_e('Original Post URL', 'smo-social'); ?></label>
                            <div class="smo-flex-gap-sm">
                                <input type="url" id="original_post_url" name="original_post_url" class="large-text"
                                    placeholder="<?php esc_attr_e('URL of the post to reshare', 'smo-social'); ?>">
                                <button type="button" class="button" id="smo-preview-reshare">
                                    <?php esc_html_e('Preview', 'smo-social'); ?>
                                </button>
                            </div>
                        </div>
                        <div class="smo-form-field">
                            <label><?php esc_html_e('Reshare Settings', 'smo-social'); ?></label>
                            <div class="smo-reshare-options">
                                <label>
                                    <input type="checkbox" name="add_to_queue" value="1" checked>
                                    <?php esc_html_e('Add to reshare queue', 'smo-social'); ?>
                                </label>
                                <div class="smo-queue-settings">
                                    <label><?php esc_html_e('Max reshares:', 'smo-social'); ?></label>
                                    <input type="number" name="max_reshares" value="10" min="1" max="200"
                                        class="smo-input-xs">
                                    <label><?php esc_html_e('Interval (hours):', 'smo-social'); ?></label>
                                    <input type="number" name="reshare_interval" value="24" min="1" max="168"
                                        class="smo-input-xs">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Hashtags and Mentions -->
                    <div class="smo-social-elements">
                        <div class="smo-form-field">
                            <label for="post_hashtags"><?php esc_html_e('Hashtags', 'smo-social'); ?></label>
                            <input type="text" id="post_hashtags" name="post_hashtags" class="regular-text"
                                placeholder="<?php esc_attr_e('#hashtag1 #hashtag2', 'smo-social'); ?>">
                            <button type="button" class="button"
                                id="smo-generate-hashtags"><?php esc_html_e('Generate Hashtags', 'smo-social'); ?></button>
                        </div>

                        <div class="smo-form-field">
                            <label for="post_mentions"><?php esc_html_e('Mentions', 'smo-social'); ?></label>
                            <input type="text" id="post_mentions" name="post_mentions" class="regular-text"
                                placeholder="<?php esc_attr_e('@username1 @username2', 'smo-social'); ?>">
                        </div>
                    </div>
                </div>

                <!-- Media Attachment -->
                <div class="smo-media-section">
                    <h3><?php esc_html_e('Media & Attachments', 'smo-social'); ?></h3>
                    <div id="smo-media-upload">
                        <button type="button" class="button"
                            id="smo-add-media"><?php esc_html_e('Add Media', 'smo-social'); ?></button>
                        <div id="smo-media-list" class="smo-media-grid"></div>
                    </div>

                    <!-- Image Editor -->
                    <div class="smo-image-editor">
                        <h4><?php esc_html_e('Image Editor', 'smo-social'); ?></h4>
                        <div class="smo-editor-controls">
                            <button type="button" class="button"
                                id="smo-crop-image"><?php esc_html_e('Crop', 'smo-social'); ?></button>
                            <button type="button" class="button"
                                id="smo-rotate-image"><?php esc_html_e('Rotate', 'smo-social'); ?></button>
                            <button type="button" class="button"
                                id="smo-flip-image"><?php esc_html_e('Flip', 'smo-social'); ?></button>
                            <button type="button" class="button"
                                id="smo-filters"><?php esc_html_e('Filters', 'smo-social'); ?></button>
                            <button type="button" class="button"
                                id="smo-text-overlay"><?php esc_html_e('Add Text', 'smo-social'); ?></button>
                        </div>
                    </div>
                </div>

                <!-- Categories and Tags -->
                <div class="smo-categories-section">
                    <h3><?php esc_html_e('Categories & Organization', 'smo-social'); ?></h3>
                    <div class="smo-form-field">
                        <label for="post_categories"><?php esc_html_e('Categories/Tags', 'smo-social'); ?></label>
                        <select id="post_categories" name="post_categories[]" multiple class="regular-text">
                            <option value="news"><?php esc_html_e('News', 'smo-social'); ?></option>
                            <option value="promotion"><?php esc_html_e('Promotion', 'smo-social'); ?></option>
                            <option value="education"><?php esc_html_e('Education', 'smo-social'); ?></option>
                            <option value="entertainment"><?php esc_html_e('Entertainment', 'smo-social'); ?></option>
                            <option value="lifestyle"><?php esc_html_e('Lifestyle', 'smo-social'); ?></option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Sidebar -->
            <div class="smo-post-sidebar">

                <!-- Network Groups -->
                <div class="smo-network-groups">
                    <h3><?php esc_html_e('Network Groups', 'smo-social'); ?></h3>
                    <div class="smo-group-selector">
                        <?php if (!empty($smosocial_network_groups)): ?>
                            <?php foreach ($smosocial_network_groups as $smosocial_group): ?>
                                <label class="smo-network-group">
                                    <input type="checkbox" name="network_groups[]"
                                        value="<?php echo esc_attr($smosocial_group['id']); ?>">
                                    <span class="smo-group-name"><?php echo esc_html($smosocial_group['name']); ?></span>
                                    <span class="smo-group-platforms"><?php echo esc_html($smosocial_group['platforms']); ?></span>
                                </label>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="smo-no-groups"><?php esc_html_e('No network groups created yet.', 'smo-social'); ?></p>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=smo-social-settings')); ?>"
                                class="button"><?php esc_html_e('Create Groups', 'smo-social'); ?></a>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Individual Platforms -->
                <div class="smo-platforms">
                    <h3><?php esc_html_e('Platforms', 'smo-social'); ?></h3>
                    <fieldset>
                        <?php
                        $smosocial_platforms = array(
                            'twitter' => 'Twitter',
                            'facebook' => 'Facebook',
                            'linkedin' => 'LinkedIn',
                            'instagram' => 'Instagram',
                            'youtube' => 'YouTube',
                            'tiktok' => 'TikTok'
                        );

                        foreach ($smosocial_platforms as $smosocial_slug => $smosocial_name) {
                            ?>
                            <label class="smo-platform-option">
                                <input type="checkbox" name="post_platforms[]" value="<?php echo esc_attr($smosocial_slug); ?>">
                                <span class="smo-platform-name"><?php echo esc_html($smosocial_name); ?></span>
                                <?php if (isset($smosocial_best_times[$smosocial_slug])): ?>
                                    <span
                                        class="smo-best-time"><?php printf(/* translators: %s: Best posting time. */
                                            esc_html__('Best: %s', 'smo-social'), esc_html($smosocial_best_times[$smosocial_slug])); ?></span>
                                <?php endif; ?>
                            </label>
                            <?php
                        }
                        ?>
                    </fieldset>
                </div>

                <!-- Scheduling -->
                <div class="smo-scheduling">
                    <h3><?php esc_html_e('Scheduling', 'smo-social'); ?></h3>
                    <div class="smo-schedule-options">
                        <label>
                            <input type="radio" name="schedule_type" value="now" checked>
                            <?php esc_html_e('Post Now', 'smo-social'); ?>
                        </label>
                        <label>
                            <input type="radio" name="schedule_type" value="scheduled">
                            <?php esc_html_e('Schedule for Later', 'smo-social'); ?>
                        </label>
                        <label>
                            <input type="radio" name="schedule_type" value="best_time">
                            <?php esc_html_e('Best Time', 'smo-social'); ?>
                        </label>
                    </div>

                    <div class="smo-schedule-fields">
                        <div class="smo-form-field">
                            <label for="scheduled_time"><?php esc_html_e('Schedule Time', 'smo-social'); ?></label>
                            <input type="datetime-local" id="scheduled_time" name="scheduled_time">
                        </div>

                        <div class="smo-best-time-suggestions">
                            <h4><?php esc_html_e('AI Suggestions', 'smo-social'); ?></h4>
                            <div id="smo-time-suggestions"></div>
                        </div>
                    </div>
                </div>

                <!-- Priority -->
                <div class="smo-priority">
                    <h3><?php esc_html_e('Priority', 'smo-social'); ?></h3>
                    <select id="post_priority" name="post_priority">
                        <option value="low"><?php esc_html_e('Low', 'smo-social'); ?></option>
                        <option value="normal" selected><?php esc_html_e('Normal', 'smo-social'); ?></option>
                        <option value="high"><?php esc_html_e('High', 'smo-social'); ?></option>
                        <option value="urgent"><?php esc_html_e('Urgent', 'smo-social'); ?></option>
                    </select>
                </div>

                <!-- Auto-publish Options -->
                <div class="smo-auto-publish">
                    <h3><?php esc_html_e('Auto-Publish Options', 'smo-social'); ?></h3>
                    <label>
                        <input type="checkbox" name="enable_auto_publish" value="1">
                        <?php esc_html_e('Enable auto-publish for future posts', 'smo-social'); ?>
                    </label>
                </div>

                <!-- AI Assistant -->
                <div class="smo-ai-assistant">
                    <h3><?php esc_html_e('AI Assistant', 'smo-social'); ?></h3>
                    <div id="smo-chat-container" class="smo-chat-embedded"></div>
                    <div class="smo-ai-tools">
                        <button type="button" class="button"
                            id="smo-ai-generate"><?php esc_html_e('Generate Content', 'smo-social'); ?></button>
                        <button type="button" class="button"
                            id="smo-ai-improve"><?php esc_html_e('Improve Content', 'smo-social'); ?></button>
                        <button type="button" class="button"
                            id="smo-ai-translate"><?php esc_html_e('Translate', 'smo-social'); ?></button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Action Buttons -->
        <div class="smo-form-actions">
            <input type="submit" name="submit" id="submit" class="smo-btn smo-btn-primary"
                value="<?php esc_attr_e('Schedule Post', 'smo-social'); ?>">
            <input type="submit" name="save_draft" id="save_draft" class="button"
                value="<?php esc_attr_e('Save as Draft', 'smo-social'); ?>">
            <button type="button" class="button" id="smo-reset-form"><?php esc_html_e('Reset Form', 'smo-social'); ?></button>
            <a href="<?php echo esc_url(admin_url('admin.php?page=smo-social-posts')); ?>"
                class="button"><?php esc_html_e('Cancel', 'smo-social'); ?></a>
        </div>
    </form>
</div>


<script>
    // The SMOEnhancedPost object is defined in smo-enhanced-create-post.js
    // It will automatically initialize when the document is ready
    console.log('SMO Social Debug: EnhancedCreatePost.php file loaded successfully');
</script>
