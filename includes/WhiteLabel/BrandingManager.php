<?php
namespace SMOSocial\WhiteLabel;

if (!defined('ABSPATH')) {
    exit; // Security check
}

/**
 * SMO_BrandingManager - White-label Capabilities System
 * 
 * Handles complete customization of SMO Social branding,
 * logos and colors for white-label deployment.
 * 
 * FIXED VERSION - Converts main menu to submenu to fix menu structure
 */
class BrandingManager {

    private $wpdb;
    private $settings_table;
    private $cache_duration = 3600; // 1 hour

    // Default branding settings
    private $default_settings = array(
        'plugin_name' => 'SMO Social',
        'plugin_description' => 'A comprehensive social media management plugin',
        'company_name' => '',
        'company_url' => '',
        'support_url' => '',
        'logo_url' => '',
        'logo_width' => 200,
        'logo_height' => 60,
        'primary_color' => '#0073aa',
        'secondary_color' => '#005177',
        'accent_color' => '#00a0d2',
        'admin_color_scheme' => 'default',
        'custom_css' => '',
        'hide_smo_branding' => false,
        'custom_menu_label' => 'Social Media',
        'custom_menu_icon' => 'dashicons-share',
        'welcome_message' => 'Welcome to your social media management dashboard',
        'footer_text' => 'Powered by SMO Social',
        'custom_css_classes' => array(),
        'white_label_mode' => false
    );

    /**
     * Constructor
     */
    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
        $this->settings_table = $wpdb->prefix . 'smo_branding_settings';
        $this->init_hooks();
    }

    /**
     * Initialize hooks
     */
    private function init_hooks() {
        // Admin interface hooks
        \add_action('admin_menu', array($this, 'add_branding_menu'), 99);
        \add_action('admin_enqueue_scripts', array($this, 'enqueue_branding_scripts'));
        \add_action('admin_init', array($this, 'handle_branding_actions'));

        // Customization hooks
        \add_action('admin_head', array($this, 'inject_custom_branding'));
        \add_action('login_head', array($this, 'inject_login_branding'));
        \add_action('admin_footer', array($this, 'inject_custom_css'));
        \add_filter('admin_page_title', array($this, 'customize_admin_titles'));
        \add_filter('plugin_action_links_' . \SMO_SOCIAL_PLUGIN_BASENAME, array($this, 'customize_plugin_action_links'));
        
        // AJAX handlers
        \add_action('wp_ajax_smo_save_branding', array($this, 'ajax_save_branding'));
        \add_action('wp_ajax_smo_upload_logo', array($this, 'ajax_upload_logo'));
        \add_action('wp_ajax_smo_preview_color_scheme', array($this, 'ajax_preview_color_scheme'));

        // Plugin initialization
        \add_action('init', array($this, 'ensure_branding_tables'));
    }

    /**
     * Ensure branding tables exist
     */
    public function ensure_branding_tables() {
        if (\function_exists('get_option') && \get_option('smo_social_branding_tables_ready') === '1') {
            return;
        }
        $charset_collate = $this->wpdb->get_charset_collate();

        // Branding settings table
        $settings_table_sql = "CREATE TABLE IF NOT EXISTS {$this->settings_table} (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            setting_key varchar(100) NOT NULL,
            setting_value longtext DEFAULT '',
            setting_type varchar(20) NOT NULL DEFAULT 'string',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY setting_key (setting_key)
        ) $charset_collate;";

        require_once(\ABSPATH . 'wp-admin/includes/upgrade.php');
        \dbDelta($settings_table_sql);

        // Initialize default settings if not exist
        $this->initialize_default_settings();
        if (\function_exists('update_option')) {
            \update_option('smo_social_branding_tables_ready', '1', true);
        }
    }

    /**
     * Initialize default settings
     */
    private function initialize_default_settings() {
        foreach ($this->default_settings as $key => $value) {
            $existing = $this->get_setting($key);
            if ($existing === null) {
                $this->set_setting($key, $value);
            }
        }
    }

    /**
     * Get branding setting
     */
    public function get_setting($key, $default = null) {
        return $this->stored_settings()[$key] ?? $default ?? $this->default_settings[$key] ?? null;
    }

    /**
     * Set branding setting
     */
    public function set_setting($key, $value, $type = null) {
        // Determine type if not specified
        if ($type === null) {
            if (is_array($value)) {
                $type = 'json';
                $value = json_encode($value);
            } elseif (is_bool($value)) {
                $type = 'boolean';
                $value = $value ? '1' : '0';
            } elseif (is_int($value)) {
                $type = 'integer';
            } else {
                $type = 'string';
            }
        }

        // Insert or update
        $existing = \SMOSocial\Core\QueryStore::on($this->wpdb)->scalarBound(
            "SELECT id FROM {{id}} WHERE setting_key = %s", [$this->settings_table],
            $key
        );

        if ($existing) {
            $result = \SMOSocial\Core\QueryStore::on($this->wpdb)->update(
                $this->settings_table,
                array(
                    'setting_value' => $value,
                    'setting_type' => $type
                ),
                array('setting_key' => $key),
                array('%s', '%s'),
                array('%s')
            );
        } else {
            $result = \SMOSocial\Core\QueryStore::on($this->wpdb)->insert(
                $this->settings_table,
                array(
                    'setting_key' => $key,
                    'setting_value' => $value,
                    'setting_type' => $type
                ),
                array('%s', '%s', '%s')
            );
        }

        if ($result !== false) {
            // Clear cache
            \wp_cache_delete('branding_settings', 'smo_social');
            
            // Fire action for external integrations
            \do_action('smosocial_branding_setting_updated', $key, $value);
        }

        return $result !== false;
    }

    /**
     * Get all branding settings
     */
    public function get_all_settings() {
        return $this->stored_settings() + $this->default_settings;
    }

    private function stored_settings() {
        $cached = wp_cache_get('branding_settings', 'smo_social');
        if (is_array($cached)) {
            return $cached;
        }
        $settings = array();
        $results = \SMOSocial\Core\QueryStore::on($this->wpdb)->rowsBound("SELECT setting_key, setting_value, setting_type FROM {{id}}", [$this->settings_table]);

        foreach ($results as $result) {
            $value = $result->setting_value;
            
            switch ($result->setting_type) {
                case 'json':
                    $value = json_decode($value, true);
                    break;
                case 'boolean':
                    $value = (bool) $value;
                    break;
                case 'integer':
                    $value = (int) $value;
                    break;
            }

            $settings[$result->setting_key] = $value;
        }

        wp_cache_set('branding_settings', $settings, 'smo_social', $this->cache_duration);
        return $settings;
    }

    /**
     * FIXED: Add branding menu as submenu (not main menu)
     * This fixes the menu structure conflict
     */
    public function add_branding_menu() {
        // FIX: Convert from main menu to submenu under existing SMO Social menu
        \add_submenu_page(
            'smo-social', // Parent slug - makes it a submenu
            \__('White Label Settings', 'smo-social'), // Page title
            \__('White Label Settings', 'smo-social'), // Menu title
            'manage_options', // Capability required
            'smo-branding', // Menu slug
            array($this, 'branding_settings_page') // Callback function
            // Note: Removed position parameter - will be added automatically
        );
    }

    /**
     * Branding settings admin page
     */
    public function branding_settings_page() {
        if (!\current_user_can('manage_options')) {
            return;
        }

        $settings = $this->get_all_settings();
        
        ?>
        <div class="wrap smo-branding-settings">
            <h1><?php echo \esc_html($settings['plugin_name']); ?> - White Label Settings</h1>
            
            
            <form id="smo-branding-form" method="post" enctype="multipart/form-data">
                <?php \wp_nonce_field('smo_branding_nonce', 'branding_nonce'); ?>
                
                <!-- Tab Navigation -->
                <nav class="nav-tab-wrapper">
                    <a href="#general" class="nav-tab nav-tab-active"><?php esc_html_e('General', 'smo-social'); ?></a>
                    <a href="#branding" class="nav-tab"><?php esc_html_e('Branding', 'smo-social'); ?></a>
                    <a href="#colors" class="nav-tab"><?php esc_html_e('Colors & Styles', 'smo-social'); ?></a>
                    <a href="#menu" class="nav-tab"><?php esc_html_e('Menu & Interface', 'smo-social'); ?></a>
                    <a href="#advanced" class="nav-tab"><?php esc_html_e('Advanced', 'smo-social'); ?></a>
                </nav>

                <!-- General Settings -->
                <div id="general" class="tab-content active">
                    <h2><?php esc_html_e('General Settings', 'smo-social'); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th><label for="plugin_name"><?php esc_html_e('Plugin Name', 'smo-social'); ?></label></th>
                            <td>
                                <input type="text" id="plugin_name" name="plugin_name" value="<?php echo \esc_attr($settings['plugin_name']); ?>" class="regular-text">
                                <p class="description"><?php esc_html_e('Name displayed in admin and public areas', 'smo-social'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="plugin_description"><?php esc_html_e('Plugin Description', 'smo-social'); ?></label></th>
                            <td>
                                <textarea id="plugin_description" name="plugin_description" rows="3" class="large-text"><?php echo \esc_textarea($settings['plugin_description']); ?></textarea>
                                <p class="description"><?php esc_html_e('Description shown in plugin listings', 'smo-social'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="company_name"><?php esc_html_e('Company/Brand Name', 'smo-social'); ?></label></th>
                            <td>
                                <input type="text" id="company_name" name="company_name" value="<?php echo \esc_attr($settings['company_name']); ?>" class="regular-text">
                                <p class="description"><?php esc_html_e('Your company or brand name', 'smo-social'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="company_url"><?php esc_html_e('Company URL', 'smo-social'); ?></label></th>
                            <td>
                                <input type="url" id="company_url" name="company_url" value="<?php echo \esc_url($settings['company_url']); ?>" class="regular-text">
                                <p class="description"><?php esc_html_e('URL to your company website', 'smo-social'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="support_url"><?php esc_html_e('Support URL', 'smo-social'); ?></label></th>
                            <td>
                                <input type="url" id="support_url" name="support_url" value="<?php echo \esc_url($settings['support_url']); ?>" class="regular-text">
                                <p class="description"><?php esc_html_e('URL for support/help documentation', 'smo-social'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="welcome_message"><?php esc_html_e('Welcome Message', 'smo-social'); ?></label></th>
                            <td>
                                <textarea id="welcome_message" name="welcome_message" rows="2" class="large-text"><?php echo \esc_textarea($settings['welcome_message']); ?></textarea>
                                <p class="description"><?php esc_html_e('Message shown on the main dashboard', 'smo-social'); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- Branding Settings -->
                <div id="branding" class="tab-content">
                    <h2><?php esc_html_e('Logo & Branding', 'smo-social'); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th><label for="logo_upload"><?php esc_html_e('Logo Upload', 'smo-social'); ?></label></th>
                            <td>
                                <div class="logo-upload-container">
                                    <?php if ($settings['logo_url']): ?>
                                        <div class="current-logo">
                                            <img src="<?php echo \esc_url($settings['logo_url']); ?>" style="max-width: 200px; height: auto;">
                                        </div>
                                    <?php endif; ?>
                                    <input type="file" id="logo_upload" name="logo_upload" accept="image/*">
                                    <input type="hidden" id="logo_url" name="logo_url" value="<?php echo \esc_attr($settings['logo_url']); ?>">
                                    <p class="description"><?php esc_html_e('Upload your logo (PNG, JPG, SVG recommended)', 'smo-social'); ?></p>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="logo_width"><?php esc_html_e('Logo Dimensions', 'smo-social'); ?></label></th>
                            <td>
                                <input type="number" id="logo_width" name="logo_width" value="<?php echo \esc_attr($settings['logo_width']); ?>" min="50" max="500" style="width: 80px;"> px × 
                                <input type="number" id="logo_height" name="logo_height" value="<?php echo \esc_attr($settings['logo_height']); ?>" min="30" max="300" style="width: 80px;"> px
                                <p class="description"><?php esc_html_e('Maximum dimensions for your logo', 'smo-social'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="hide_smo_branding"><?php esc_html_e('Hide SMO Social Branding', 'smo-social'); ?></label></th>
                            <td>
                                <label>
                                    <input type="checkbox" id="hide_smo_branding" name="hide_smo_branding" value="1" <?php \checked($settings['hide_smo_branding']); ?>>
                                    <?php esc_html_e('Remove all SMO Social references and branding', 'smo-social'); ?>
                                </label>
                                <p class="description"><?php esc_html_e('When enabled, SMO Social branding will be replaced with your custom branding', 'smo-social'); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- Color Settings -->
                <div id="colors" class="tab-content">
                    <h2><?php esc_html_e('Color Scheme', 'smo-social'); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th><label for="primary_color"><?php esc_html_e('Primary Color', 'smo-social'); ?></label></th>
                            <td>
                                <input type="color" id="primary_color" name="primary_color" value="<?php echo \esc_attr($settings['primary_color']); ?>" class="color-picker">
                                <label for="primary_color_text" style="display: none;">Primary Color Text</label>
                                <input type="text" id="primary_color_text" value="<?php echo \esc_attr($settings['primary_color']); ?>" class="small-text">
                                <p class="description"><?php esc_html_e('Main accent color for buttons and highlights', 'smo-social'); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- Menu Settings -->
                <div id="menu" class="tab-content">
                    <h2><?php esc_html_e('Menu & Interface Customization', 'smo-social'); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th><label for="custom_menu_label"><?php esc_html_e('Custom Menu Label', 'smo-social'); ?></label></th>
                            <td>
                                <input type="text" id="custom_menu_label" name="custom_menu_label" value="<?php echo \esc_attr($settings['custom_menu_label']); ?>" class="regular-text">
                                <p class="description"><?php esc_html_e('Text shown in the admin menu', 'smo-social'); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- Advanced Settings -->
                <div id="advanced" class="tab-content">
                    <h2><?php esc_html_e('Advanced Customization', 'smo-social'); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th><label for="custom_css"><?php esc_html_e('Custom CSS', 'smo-social'); ?></label></th>
                            <td>
                                <textarea id="custom_css" name="custom_css" rows="10" class="large-text code"><?php echo \esc_textarea($settings['custom_css']); ?></textarea>
                                <p class="description"><?php esc_html_e('Custom CSS to further customize the appearance', 'smo-social'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="white_label_mode"><?php esc_html_e('Enable White Label Mode', 'smo-social'); ?></label></th>
                            <td>
                                <label>
                                    <input type="checkbox" id="white_label_mode" name="white_label_mode" value="1" <?php \checked($settings['white_label_mode']); ?>>
                                    <?php esc_html_e('Enable complete white-label mode', 'smo-social'); ?>
                                </label>
                                <p class="description"><?php esc_html_e('When enabled, all SMO Social references will be hidden', 'smo-social'); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>

                <p class="submit">
                    <input type="submit" name="submit" id="submit" class="button-primary" value="<?php esc_attr_e('Save Changes', 'smo-social'); ?>">
                    <button type="button" id="preview_branding" class="button"><?php esc_html_e('Preview Changes', 'smo-social'); ?></button>
                </p>
            </form>
        </div>

        <style>
        .smo-branding-settings .nav-tab-wrapper {
            margin-bottom: 20px;
        }
        .smo-branding-settings .tab-content {
            display: none;
            margin-top: 20px;
        }
        .smo-branding-settings .tab-content.active {
            display: block;
        }
        </style>

        <script>
        jQuery(document).ready(function($) {
            // Tab functionality
            $('.nav-tab').click(function(e) {
                e.preventDefault();
                $('.nav-tab').removeClass('nav-tab-active');
                $(this).addClass('nav-tab-active');
                $('.tab-content').removeClass('active').hide();
                $($(this).attr('href')).addClass('active').show();
            });

            // Color picker sync
            $('.color-picker').on('change', function() {
                var color = $(this).val();
                $(this).siblings('.small-text').val(color);
            });
            
            $('.small-text').on('change', function() {
                var color = $(this).val();
                $(this).siblings('.color-picker').val(color);
            });
        });
        </script>
        <?php
    }

    /**
     * Enqueue branding scripts and styles
     */
    public function enqueue_branding_scripts($hook) {
        if (strpos($hook, 'smo-branding') === false) {
            return;
        }

        \wp_enqueue_media();
        \wp_enqueue_script('wp-color-picker');
        \wp_enqueue_style('wp-color-picker');
        
        \wp_enqueue_script('smo-branding-admin', \SMO_SOCIAL_PLUGIN_URL . 'assets/js/branding-admin.js', array('jquery', 'wp-color-picker'), \SMO_SOCIAL_VERSION, true);
        \wp_enqueue_style('smo-branding-admin', \SMO_SOCIAL_PLUGIN_URL . 'assets/css/branding-admin.css', array(), \SMO_SOCIAL_VERSION);

        \wp_localize_script('smo-branding-admin', 'smoBranding', array(
            'ajaxurl' => \admin_url('admin-ajax.php'),
            'nonce' => \wp_create_nonce('smo_branding_nonce'),
            'uploadNonce' => \wp_create_nonce('smo_media_upload'),
            'settings' => $this->get_all_settings()
        ));
    }

    /**
     * Handle branding form submission
     */
    public function handle_branding_actions() {
        if (!isset($_POST['submit']) || !isset($_POST['branding_nonce'])) {
            return;
        }

        if (!\wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['branding_nonce'])), 'smo_branding_nonce') || !\current_user_can('manage_options')) {
            \wp_die('Security check failed');
        }

        // Save all settings
        foreach ($this->default_settings as $key => $default_value) {
            if (isset($_POST[$key])) {
                $value = sanitize_text_field(wp_unslash($_POST[$key]));
                
                // Sanitize based on field type
                switch ($key) {
                    case 'plugin_name':
                    case 'company_name':
                    case 'custom_menu_label':
                        $value = \sanitize_text_field($value);
                        break;
                    case 'company_url':
                    case 'support_url':
                        $value = \esc_url_raw($value);
                        break;
                    case 'plugin_description':
                    case 'custom_css':
                        $value = \sanitize_textarea_field($value);
                        break;
                    case 'hide_smo_branding':
                    case 'white_label_mode':
                        $value = isset($_POST[$key]) ? 1 : 0;
                        break;
                    default:
                        $value = \sanitize_text_field($value);
                }
                
                $this->set_setting($key, $value);
            }
        }

        \add_action('admin_notices', function() {
            echo '<div class="notice notice-success"><p>' . esc_html__('Branding settings saved successfully!', 'smo-social') . '</p></div>';
        });
    }

    /**
     * Inject custom branding into admin head
     */
    public function inject_custom_branding() {
        $settings = $this->get_all_settings();
        
        // Skip if white label mode is disabled
        if (!$settings['white_label_mode'] && !$settings['hide_smo_branding']) {
            return;
        }

        ?>
        <style type="text/css">
        :root {
            --smo-primary-color: <?php echo \esc_attr($settings['primary_color']); ?>;
            --smo-secondary-color: <?php echo \esc_attr($settings['secondary_color']); ?>;
            --smo-accent-color: <?php echo \esc_attr($settings['accent_color']); ?>;
        }
        
        .smo-logo {
            max-width: <?php echo \esc_attr($settings['logo_width']); ?>px;
            height: <?php echo \esc_attr($settings['logo_height']); ?>px;
        }
        </style>
        <?php
    }

    /**
     * Inject custom branding into login page
     */
    public function inject_login_branding() {
        $settings = $this->get_all_settings();
        
        if (!$settings['white_label_mode'] && !$settings['hide_smo_branding']) {
            return;
        }

        $logo_url = $settings['logo_url'];
        $custom_css = $settings['custom_css'];
        
        ?>
        <style type="text/css">
        #login h1 a {
            background-image: url('<?php echo \esc_url($logo_url); ?>');
            background-size: contain;
            width: 200px;
            height: 60px;
        }
        <?php if (!empty($custom_css)): ?>
        <?php echo esc_html($custom_css); ?>
        <?php endif; ?>
        </style>
        <?php
    }

    /**
     * Inject custom CSS into admin footer
     */
    public function inject_custom_css() {
        $settings = $this->get_all_settings();
        $custom_css = $settings['custom_css'];
        
        if (!empty($custom_css)) {
            echo '<style type="text/css">' . esc_html($custom_css) . '</style>';
        }
    }

    /**
     * Customize admin page titles
     */
    public function customize_admin_titles($title) {
        $settings = $this->get_all_settings();
        $plugin_name = $settings['plugin_name'];
        
        if (strpos($title, 'SMO Social') !== false) {
            $title = str_replace('SMO Social', $plugin_name, $title);
        }
        
        return $title;
    }

    /**
     * Customize plugin action links
     */
    public function customize_plugin_action_links($links) {
        $settings = $this->get_all_settings();
        $plugin_name = $settings['plugin_name'];
        
        $custom_links = array();
        foreach ($links as $link) {
            $custom_links[] = str_replace('SMO Social', $plugin_name, $link);
        }
        
        return $custom_links;
    }

    /**
     * AJAX: Save branding settings
     */
    public function ajax_save_branding() {
        \check_ajax_referer('smo_branding_nonce', 'nonce');

        if (!\current_user_can('manage_options')) {
            \wp_send_json_error('Insufficient permissions');
        }

        $settings = map_deep((array) wp_unslash($_POST['settings'] ?? array()), 'sanitize_text_field');
        
        foreach ($settings as $key => $value) {
            if (array_key_exists($key, $this->default_settings)) {
                $this->set_setting($key, $value);
            }
        }

        \wp_send_json_success('Branding settings saved');
    }

    /**
     * AJAX: Upload logo
     */
    public function ajax_upload_logo() {
        \check_ajax_referer('smo_media_upload', 'nonce');

        if (!\current_user_can('manage_options')) {
            \wp_send_json_error('Insufficient permissions');
        }

        if (!function_exists('wp_handle_upload')) {
            require_once(\ABSPATH . 'wp-admin/includes/file.php');
        }

        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $id = media_handle_upload('logo', 0, [], [
            'test_form' => false,
            'mimes' => ['jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'],
        ]);
        if (is_wp_error($id)) {
            wp_send_json_error($id->get_error_message());
        }
        wp_send_json_success(['id' => $id, 'url' => wp_get_attachment_url($id)]);
    }

    /**
     * AJAX: Preview color scheme
     */
    public function ajax_preview_color_scheme() {
        \check_ajax_referer('smo_branding_nonce', 'nonce');

        $colors = map_deep((array) wp_unslash($_POST['colors'] ?? array()), 'sanitize_text_field');
        
        echo '<style>';
        echo '.preview-button { background-color: ' . \esc_attr($colors['primary'] ?? '#0073aa') . '; }';
        echo '.preview-link a { color: ' . \esc_attr($colors['accent'] ?? '#00a0d2') . '; }';
        echo '.preview-header { background-color: ' . \esc_attr($colors['secondary'] ?? '#005177') . '; }';
        echo '</style>';
        
        \wp_die();
    }

}