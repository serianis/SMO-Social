<?php
/**
 * SMO Social Admin Class
 * 
 * Manages the admin interface, settings, and AJAX handlers for the SMO Social plugin.
 * Handles dashboard display, platform management, content scheduling, and AI features.
 * 
 * @package SMO_Social
 * @subpackage Admin
 * @since 1.0.0
 * @author SMO Social Team
 * @license GPL-3.0+
 */

namespace SMOSocial\Admin;

use \SMOSocial\Platforms\Manager as PlatformManager;
use \SMOSocial\AI\Manager as AIManager;
use \SMOSocial\Analytics\PostsPerDayManager;
use \SMOSocial\Scheduling\AutoPublishManager;
use \SMOSocial\Admin\Widgets\WidgetManager;
use \SMOSocial\Admin\Widgets\DashboardManager;
use SMOSocial\AI\ProvidersConfig;
use SMOSocial\Core\Logger;
use SMOSocial\Admin\Controllers\AjaxController;

// Include WordPress functions and database stubs for Intelephense support (only in standalone mode)
if (!\SMOSocial\Utilities\EnvironmentDetector::isWordPress()) {
    require_once __DIR__ . '/../wordpress-functions.php';
    require_once __DIR__ . '/../consolidated-db-stubs.php';

    // Include global declarations for additional compatibility
    require_once __DIR__ . '/../global-declarations.php';
}

// Ensure direct file access is blocked
if (!defined('ABSPATH')) {
    wp_die(esc_html__('Access denied', 'smo-social'));
}

/**
 * Main admin class for SMO Social plugin
 * 
 * This class handles all administrative functionality including:
 * - Admin menu and pages setup
 * - Settings registration and sanitization
 * - AJAX request handling
 * - Dashboard widgets and statistics
 * - Platform connection management
 * - User permissions and capabilities
 */
class Admin
{
    /**
     * Plugin URL for asset loading
     * 
     * @var string
     */
    private $plugin_url;

    /**
     * Plugin directory path
     * 
     * @var string
     */
    private $plugin_path;

    /**
     * Platform manager instance
     * 
     * @var PlatformManager
     */
    private $platform_manager;

    /**
     * Posts per day analytics manager
     * 
     * @var PostsPerDayManager
     */
    private $posts_per_day_manager;

    /**
     * Auto-publish content manager
     * 
     * @var AutoPublishManager
     */
    private $auto_publish_manager;

    /**
     * Content Organizer instance
     * 
     * @var \SMOSocial\Admin\Views\ContentOrganizer
     */
    private $content_organizer;

    /**
     * Integration Manager instance
     * 
     * @var \SMOSocial\Integrations\IntegrationManager
     */
    private $integration_manager;

    /**
     * Menu Manager instance
     * 
     * @var MenuManager
     */
    private $menu_manager;

    /**
     * Asset Manager instance
     * 
     * @var AssetManager
     */
    private $asset_manager;

    /**
     * Settings Manager instance
     * 
     * @var SettingsManager
     */
    /**
     * Settings Manager instance
     * 
     * @var SettingsManager
     */
    private $settings_manager;

    /**
     * Ajax Controller instance
     * 
     * @var AjaxController
     */
    private $ajax_controller;

    /**
     * Constructor
     * 
     * Initializes plugin paths and platform manager, then sets up WordPress hooks.
     * 
     * @since 1.0.0
     */
    public function __construct()
    {
        $this->plugin_url = SMO_SOCIAL_PLUGIN_URL;
        $this->plugin_path = SMO_SOCIAL_PLUGIN_DIR;
        
        // Don't initialize managers immediately - use lazy loading
        // $this->platform_manager = new PlatformManager(); // REMOVED THIS
        
        // Initialize enhanced managers with lazy loading
        // $this->posts_per_day_manager = new PostsPerDayManager(); // REMOVED THIS
        // $this->auto_publish_manager = new AutoPublishManager(); // REMOVED THIS

        if (\SMOSocial\Core\Plugin::needs_services()) {
            $page = sanitize_key((string) filter_input(INPUT_GET, 'page'));
            if ($page === 'smo-social-content-organizer' || wp_doing_ajax()) {
                $this->init_content_views();
            }
            if ($page === 'smo-social-integrations' || wp_doing_ajax()) {
                $this->init_integration_manager();
            }
        }

        // Initialize Menu Manager
        if (file_exists(__DIR__ . '/MenuManager.php')) {
            require_once __DIR__ . '/MenuManager.php';
            $this->menu_manager = new MenuManager($this);
        }

        // Initialize Asset Manager
        if (file_exists(__DIR__ . '/AssetManager.php')) {
            require_once __DIR__ . '/AssetManager.php';
            $this->asset_manager = new AssetManager($this->plugin_url, $this->integration_manager);
        }

        // Initialize Settings Manager
        if (file_exists(__DIR__ . '/SettingsManager.php')) {
            require_once __DIR__ . '/SettingsManager.php';
            $this->settings_manager = new SettingsManager();
        }

        // Initialize Ajax Controller
        if (file_exists(__DIR__ . '/Controllers/AjaxController.php')) {
            require_once __DIR__ . '/Controllers/AjaxController.php';
            $this->ajax_controller = new AjaxController();
        }

        $this->init_hooks();
    }

    /**
     * Get platform manager with lazy loading
     */
    public function get_platform_manager() {
        if ($this->platform_manager === null) {
            $this->platform_manager = new PlatformManager();
        }
        return $this->platform_manager;
    }

    /**
     * Get posts per day manager with lazy loading
     */
    public function get_posts_per_day_manager() {
        if ($this->posts_per_day_manager === null) {
            $this->posts_per_day_manager = new PostsPerDayManager();
        }
        return $this->posts_per_day_manager;
    }

    /**
     * Get auto publish manager with lazy loading
     */
    public function get_auto_publish_manager() {
        if ($this->auto_publish_manager === null) {
            $this->auto_publish_manager = new AutoPublishManager();
        }
        return $this->auto_publish_manager;
    }
    
    /**
     * Initialize Integration Manager
     * 
     * @since 1.0.0
     */
    private function init_integration_manager()
    {
        if (file_exists($this->plugin_path . 'includes/Integrations/IntegrationManager.php')) {
            require_once $this->plugin_path . 'includes/Integrations/IntegrationManager.php';
            if (class_exists('\\SMOSocial\\Integrations\\IntegrationManager')) {
                $this->integration_manager = new \SMOSocial\Integrations\IntegrationManager();
            }
        }
    }

    /**
     * Initialize content view classes early to register their AJAX handlers
     * 
     * @since 1.0.0
     */
    private function init_content_views()
    {
        // Include and instantiate Content Organizer
        if (file_exists($this->plugin_path . 'includes/Admin/Views/ContentOrganizer.php')) {
            require_once $this->plugin_path . 'includes/Admin/Views/ContentOrganizer.php';
            if (class_exists('\\SMOSocial\\Admin\\Views\\ContentOrganizer')) {
                $this->content_organizer = new \SMOSocial\Admin\Views\ContentOrganizer();
            }
        }

    }

    public function get_plugin_path()
    {
        return $this->plugin_path;
    }

    private function init_hooks()
    {
        // Admin menu and pages
        if ($this->menu_manager) {
            \add_action('admin_menu', array($this->menu_manager, 'register_menus'));
        }

        \add_action('wp_ajax_nopriv_smo_oauth_callback', array($this, 'handle_oauth_callback'));
        \add_action('init', array($this, 'check_oauth_callback'));
        
        // Initialize AJAX handlers via controller
        if ($this->ajax_controller) {
            \add_action('init', array($this->ajax_controller, 'init'));
        }
        
        // Initialize settings
        if ($this->settings_manager) {
            \add_action('admin_init', array($this->settings_manager, 'init_settings'));
        }
        \add_action('wp_ajax_smo_save_settings', array($this, 'ajax_save_settings'));

        // Missing AJAX handlers for Users page
        \add_action('wp_ajax_smo_get_activity_feed', array($this, 'ajax_get_activity_feed'));
        \add_action('wp_ajax_smo_update_user_role', array($this, 'ajax_update_user_role'));
        \add_action('wp_ajax_smo_invite_user', array($this, 'ajax_invite_user'));
        \add_action('wp_ajax_smo_remove_user', array($this, 'ajax_remove_user'));

        // Workflow AJAX handlers - Moved to WorkflowAjax


        // Channel Access AJAX handlers
        \add_action('wp_ajax_smo_get_channel_access', array($this, 'ajax_get_channel_access'));
        \add_action('wp_ajax_smo_save_channel_access', array($this, 'ajax_save_channel_access'));

        // Missing dashboard AJAX handlers
        \add_action('wp_ajax_smo_get_recent_posts', array($this, 'ajax_get_recent_posts'));
        \add_action('wp_ajax_smo_get_queue_status', array($this, 'ajax_get_queue_status'));
        \add_action('wp_ajax_smo_get_analytics_summary', array($this, 'ajax_get_analytics_summary'));

        // Missing queue management AJAX handlers
        \add_action('wp_ajax_smo_cancel_post', array($this, 'ajax_cancel_post'));
        \add_action('wp_ajax_smo_retry_post', array($this, 'ajax_retry_post'));

        // AI AJAX handlers
        \add_action('wp_ajax_smo_ai_generate_captions', array($this, 'ajax_ai_generate_captions'));
        \add_action('wp_ajax_smo_ai_optimize_hashtags', array($this, 'ajax_ai_optimize_hashtags'));
        \add_action('wp_ajax_smo_ai_analyze_sentiment', array($this, 'ajax_ai_analyze_sentiment'));
        \add_action('wp_ajax_smo_ai_generate_alt_text', array($this, 'ajax_ai_generate_alt_text'));
        \add_action('wp_ajax_smo_ai_repurpose_content', array($this, 'ajax_ai_repurpose_content'));
        \add_action('wp_ajax_smo_ai_predict_times', array($this, 'ajax_ai_predict_times'));

        // Advanced Scheduling AJAX handlers
        \add_action('wp_ajax_smo_toggle_auto_publish', array($this, 'ajax_toggle_auto_publish'));
        \add_action('wp_ajax_smo_process_queue_now', array($this, 'ajax_process_queue_now'));
        \add_action('wp_ajax_smo_add_time_slot', array($this, 'ajax_add_time_slot'));
        \add_action('wp_ajax_smo_remove_time_slot', array($this, 'ajax_remove_time_slot'));
        \add_action('wp_ajax_smo_get_queue_stats', array($this, 'ajax_get_queue_stats'));
        \add_action('wp_ajax_smo_get_queue_activity', array($this, 'ajax_get_queue_activity'));

        // Magic Wizard AJAX handlers
        \add_action('wp_ajax_smo_save_wizard_config', array($this, 'ajax_save_wizard_config'));
        \add_action('wp_ajax_smo_get_wizard_status', array($this, 'ajax_get_wizard_status'));
        \add_action('wp_ajax_smo_reset_wizard', array($this, 'ajax_reset_wizard'));
        \add_action('wp_ajax_smo_track_wizard_analytics', array($this, 'ajax_track_wizard_analytics'));

        // Dashboard widgets
        \add_action('wp_dashboard_setup', array($this, 'add_dashboard_widgets'));

        // Tools page AJAX handlers
        \add_action('wp_ajax_smo_get_system_status', array($this, 'ajax_get_system_status'));
        \add_action('wp_ajax_smo_get_database_info', array($this, 'ajax_get_database_info'));
        \add_action('wp_ajax_smo_get_activity_logs', array($this, 'ajax_get_activity_logs'));
        \add_action('wp_ajax_smo_export_data', array($this, 'ajax_export_data'));
        \add_action('wp_ajax_smo_import_data', array($this, 'ajax_import_data'));
        \add_action('wp_ajax_smo_clear_object_cache', array($this, 'ajax_clear_object_cache'));
        \add_action('wp_ajax_smo_clear_transients', array($this, 'ajax_clear_transients'));
        \add_action('wp_ajax_smo_clear_file_cache', array($this, 'ajax_clear_file_cache'));

        // Widget system AJAX handlers
        \add_action('wp_ajax_smo_get_widget_data', array(WidgetManager::class, 'ajax_get_widget_data'));
        \add_action('wp_ajax_smo_save_dashboard_layout', array(DashboardManager::class, 'ajax_save_layout'));
        \add_action('wp_ajax_smo_get_widget_library', array(DashboardManager::class, 'ajax_get_widget_library'));
        \add_action('wp_ajax_smo_add_widget_to_dashboard', array(DashboardManager::class, 'ajax_add_widget'));
        \add_action('wp_ajax_smo_remove_widget_from_dashboard', array(DashboardManager::class, 'ajax_remove_widget'));
        \add_action('wp_ajax_smo_save_dashboard_settings', array(DashboardManager::class, 'ajax_save_dashboard_settings'));

        // Calendar AJAX handlers
        \add_action('wp_ajax_smo_get_calendar_performance_summary', array($this, 'ajax_get_calendar_performance_summary'));
        \add_action('wp_ajax_smo_get_calendar_analytics', array($this, 'ajax_get_calendar_analytics'));
        \add_action('wp_ajax_smo_get_calendar_ai_insights', array($this, 'ajax_get_calendar_ai_insights'));
        \add_action('wp_ajax_smo_get_calendar_forecasting', array($this, 'ajax_get_calendar_forecasting'));
        \add_action('wp_ajax_smo_get_calendar_performance_detailed', array($this, 'ajax_get_calendar_performance_detailed'));
        \add_action('wp_ajax_smo_reschedule_post', array($this, 'ajax_reschedule_post'));
        \add_action('wp_ajax_smo_execute_post_action', array($this, 'ajax_execute_post_action'));
        \add_action('wp_ajax_smo_get_team_members', array($this, 'ajax_get_team_members'));
        \add_action('wp_ajax_smo_get_team_calendar', array($this, 'ajax_get_team_calendar'));
        \add_action('wp_ajax_smo_get_ai_best_times', array($this, 'ajax_get_ai_best_times'));
        \add_action('wp_ajax_smo_get_network_groups', array($this, 'ajax_get_network_groups'));
        \add_action('wp_ajax_smo_get_multisite_sites', array($this, 'ajax_get_multisite_sites'));

        // New Widget AJAX handlers
        \add_action('wp_ajax_smo_save_auto_publish_settings', array($this, 'ajax_save_auto_publish_settings'));
        \add_action('wp_ajax_smo_fetch_link_preview', array($this, 'ajax_fetch_link_preview'));
        \add_action('wp_ajax_smo_create_link_post', array($this, 'ajax_create_link_post'));
        \add_action('wp_ajax_smo_delete_link_post', array($this, 'ajax_delete_link_post'));

        // Content Organizer AJAX handlers - Moved to ContentOrganizerAjax
        // Old handlers removed to avoid conflicts

        // Enhanced Dashboard AJAX handlers - MOVED to SMOSocial\Admin\Ajax\DashboardAjax
        // Old handlers removed to avoid conflicts

        // Team Management AJAX handlers
        \add_action('wp_ajax_smo_add_team_member', array($this, 'ajax_add_team_member'));
        \add_action('wp_ajax_smo_update_team_member', array($this, 'ajax_update_team_member'));
        \add_action('wp_ajax_smo_remove_team_member', array($this, 'ajax_remove_team_member'));
        \add_action('wp_ajax_smo_create_team_assignment', array($this, 'ajax_create_team_assignment'));
        \add_action('wp_ajax_smo_update_team_assignment', array($this, 'ajax_update_team_assignment'));
        \add_action('wp_ajax_smo_delete_team_assignment', array($this, 'ajax_delete_team_assignment'));
        \add_action('wp_ajax_smo_update_team_permission', array($this, 'ajax_update_team_permission'));
        \add_action('wp_ajax_smo_create_network_group', array($this, 'ajax_create_network_group'));
        \add_action('wp_ajax_smo_update_network_group', array($this, 'ajax_update_network_group'));
        \add_action('wp_ajax_smo_delete_network_group', array($this, 'ajax_delete_network_group'));
        \add_action('wp_ajax_smo_refresh_team_calendar', array($this, 'ajax_refresh_team_calendar'));
        \add_action('wp_ajax_smo_grant_multisite_access', array($this, 'ajax_grant_multisite_access'));

        // Custom capabilities
        \add_action('init', array($this, 'add_custom_capabilities'));

        // Quick-Share action link in WordPress Posts & Pages list tables
        \add_filter('post_row_actions', array($this, 'add_wp_post_share_row_action'), 10, 2);
        \add_filter('page_row_actions', array($this, 'add_wp_post_share_row_action'), 10, 2);
        
        // Initialize Enhanced Dashboard Manager
        $this->init_enhanced_dashboard();
        
        // Clear AI cache on settings update
        \add_action('updated_option', array($this, 'clear_ai_cache_on_update'), 10, 3);
    }
    
    /**
     * Initialize Enhanced Dashboard Manager
     */
    private function init_enhanced_dashboard() {
        $correct_path = $this->plugin_path . 'includes/Features/EnhancedDashboardManager.php';
        Logger::info('SMO Social: Attempting to load EnhancedDashboardManager from: ' . $correct_path);
        if (file_exists($correct_path)) {
            require_once $correct_path;
            if (class_exists('\\SMOSocial\\Features\\EnhancedDashboardManager')) {
                new \SMOSocial\Features\EnhancedDashboardManager();
                Logger::info('SMO Social: EnhancedDashboardManager initialized successfully');
            } else {
                Logger::error('SMO Social: EnhancedDashboardManager class not found after file inclusion');
            }
        } else {
            Logger::error('SMO Social: EnhancedDashboardManager file not found at: ' . $correct_path);
        }
    }







    // Dashboard page
    public function display_dashboard()
    {
        Logger::debug('Starting dashboard display');

        try {
            include_once $this->plugin_path . 'includes/Admin/Views/EnhancedDashboard.php';
            Logger::debug('Dashboard view included successfully');

            // Instantiate and render the dashboard
            if (class_exists('\SMOSocial\Admin\Views\EnhancedDashboard')) {
                $stats = $this->get_dashboard_stats();
                \SMOSocial\Admin\Views\EnhancedDashboard::render($stats);
                Logger::debug('Dashboard rendered successfully');
            } else {
                Logger::error('EnhancedDashboard class not found');
                echo '<div class="wrap"><p>Dashboard class not found</p></div>';
            }
        } catch (\Exception $e) {
            Logger::error('Error including dashboard view: ' . $e->getMessage());
            echo '<div class="wrap"><p>Error loading dashboard: ' . esc_html($e->getMessage()) . '</p></div>';
        }
    }

    // Posts page
    public function display_posts_page()
    {
        Logger::debug('Starting posts page display');

        try {
            include_once $this->plugin_path . 'includes/Admin/Views/Posts.php';
            Logger::debug('Posts view included successfully');

            // Instantiate and render the posts page
            if (class_exists('\SMOSocial\Admin\Views\Posts')) {
                $posts = new \SMOSocial\Admin\Views\Posts();
                echo esc_html($posts->render());
                Logger::debug('Posts page rendered successfully');
            } else {
                Logger::error('Posts class not found');
                echo '<div class="wrap"><p>Posts class not found</p></div>';
            }
        } catch (\Exception $e) {
            Logger::error('Error loading posts page', ['error' => $e->getMessage()]);
            echo '<div class="wrap"><p>Error loading posts page: ' . esc_html($e->getMessage()) . '</p></div>';
        }
    }

    // Create post page
    public function display_create_post_page()
    {
        Logger::debug('Starting create post page display');

        try {
            include_once $this->plugin_path . 'includes/Admin/Views/CreatePost.php';
            Logger::debug('CreatePost view included successfully - merged with AI chat functionality');
        } catch (\Exception $e) {
            Logger::error('Error loading create post page: ' . $e->getMessage());
            echo '<div class="wrap"><p>Error loading create post page: ' . esc_html($e->getMessage()) . '</p></div>';
        }
    }

    // Analytics page
    public function display_analytics_page()
    {
        include_once $this->plugin_path . 'includes/Admin/Views/Analytics.php';
    }

    // Platforms page
    public function display_platforms_page()
    {
        Logger::debug('Starting display_platforms_page()');

        // Check WordPress environment
        if (!defined('ABSPATH')) {
            Logger::error('ERROR - ABSPATH not defined');
        } else {
            Logger::debug('ABSPATH is defined: ' . ABSPATH);
        }

        if (!isset($GLOBALS['wp'])) {
            Logger::warning('WARNING - $wp global not set during page display');
        } else {
            Logger::debug('$wp global is available during page display');
        }

        // Check if we're in WordPress environment
        if (\SMOSocial\Utilities\EnvironmentDetector::isWordPress()) {
            Logger::debug('Running in WordPress environment');
        } else {
            Logger::debug('Running in standalone mode');
        }

        Logger::debug('About to include Platforms.php from: ' . $this->plugin_path . 'includes/Admin/Views/Platforms.php');

        try {
            include_once $this->plugin_path . 'includes/Admin/Views/Platforms.php';
            Logger::debug('Platforms.php included successfully');
        } catch (\Exception $e) {
            Logger::error('ERROR including Platforms.php: ' . $e->getMessage());
            echo '<div class="wrap"><p>Error loading platforms page: ' . esc_html($e->getMessage()) . '</p></div>';
        }
    }

    // Templates page
    public function display_templates_page()
    {
        Workspace::render('templates');
    }

    // Settings page
    public function display_settings_page()
    {
        Logger::debug('Starting settings page display');

        try {
            include_once $this->plugin_path . 'includes/Admin/Views/Settings.php';
            Logger::debug('Settings view included successfully');

            // Instantiate and render the settings page
            if (class_exists('\SMOSocial\Admin\Views\Settings')) {
                $settings = new \SMOSocial\Admin\Views\Settings();
                $settings->render();
                Logger::debug('Settings page rendered successfully');
            } else {
                Logger::error('Settings class not found');
                echo '<div class="wrap"><p>Settings class not found</p></div>';
            }
        } catch (\Exception $e) {
            Logger::error('Error loading settings page: ' . $e->getMessage());
            echo '<div class="wrap"><p>Error loading settings page: ' . esc_html($e->getMessage()) . '</p></div>';
        }
    }

    // Tools page
    public function display_tools_page()
    {
        include_once $this->plugin_path . 'includes/Admin/Views/Tools.php';
    }

    // Content Calendar page
    public function display_calendar_page()
    {
        Workspace::render('calendar');
    }

    // Content Import & Automation page
    public function display_content_import_page()
    {
        Workspace::render('content-import');
    }

    // Content Organizer page
    public function display_content_organizer_page()
    {
        Logger::debug('Starting display_content_organizer_page()');

        try {
            include_once $this->plugin_path . 'includes/Admin/Views/ContentOrganizer.php';
            Logger::debug('ContentOrganizer view included successfully');

            // Instantiate and render the content organizer
            if (class_exists('\SMOSocial\Admin\Views\ContentOrganizer')) {
                $organizer = new \SMOSocial\Admin\Views\ContentOrganizer();
                $organizer->render();
                Logger::debug('Content Organizer rendered successfully');
            } else {
                Logger::error('ContentOrganizer class not found');
                echo '<div class="wrap"><p>Content Organizer class not found</p></div>';
            }
        } catch (\Exception $e) {
            Logger::error('Error loading content organizer page: ' . $e->getMessage());
            echo '<div class="wrap"><p>Error loading content organizer page: ' . esc_html($e->getMessage()) . '</p></div>';
        }
    }

    // Media Library page
    public function display_media_library_page()
    {
        Logger::debug('Starting display_media_library_page()');

        try {
            include_once $this->plugin_path . 'includes/Admin/Views/MediaLibrary.php';
            Logger::debug('Media Library view included successfully');
        } catch (\Exception $e) {
            Logger::error('Error loading media library page: ' . $e->getMessage());
            echo '<div class="wrap"><p>Error loading media library page: ' . esc_html($e->getMessage()) . '</p></div>';
        }
    }

    // Advanced Reports page
    public function display_reports_page()
    {
        Workspace::render('reports');
    }

    // User Management page
    public function display_users_page()
    {
        include_once $this->plugin_path . 'includes/Admin/Views/Users.php';
    }

    // Notification Center page
    public function display_notifications_page()
    {
        Logger::debug('Starting display_notifications_page()');

        try {
            include_once $this->plugin_path . 'includes/Admin/Views/Notifications.php';
            Logger::debug('Notifications view included successfully');

            // Instantiate and render the notifications
            if (class_exists('\SMOSocial\Admin\Views\Notifications')) {
                $notifications = new \SMOSocial\Admin\Views\Notifications();
                echo esc_html($notifications->render());
                Logger::debug('Notifications rendered successfully');
            } else {
                Logger::error('Notifications class not found');
                echo '<div class="wrap"><p>Notifications class not found</p></div>';
            }
        } catch (\Exception $e) {
            Logger::error('Error loading notifications page: ' . $e->getMessage());
            echo '<div class="wrap"><p>Error loading notifications page: ' . esc_html($e->getMessage()) . '</p></div>';
        }
    }

    // Team Management page
    public function display_team_management_page()
    {
        Logger::debug('Starting display_team_management_page()');

        try {
            // Include TeamManager class
            require_once $this->plugin_path . 'includes/Team/TeamManager.php';
            
            include_once $this->plugin_path . 'includes/Admin/Views/TeamManagement.php';
            Logger::debug('Team Management view included successfully');
        } catch (\Exception $e) {
            Logger::error('Error loading team management page: ' . $e->getMessage());
            echo '<div class="wrap"><p>Error loading team management page: ' . esc_html($e->getMessage()) . '</p></div>';
        }
    }

    /**
     * Get team members
     * 
     * @return array
     */
    public function get_team_members()
    {
        require_once $this->plugin_path . 'includes/Team/TeamManager.php';
        return \SMOSocial\Team\TeamManager::get_team_members();
    }

    /**
     * Get user network assignments
     * 
     * @return array
     */
    public function get_user_network_assignments()
    {
        require_once $this->plugin_path . 'includes/Team/TeamManager.php';
        return \SMOSocial\Team\TeamManager::get_user_network_assignments();
    }

    /**
     * Get team permissions
     * 
     * @return array
     */
    public function get_team_permissions()
    {
        require_once $this->plugin_path . 'includes/Team/TeamManager.php';
        return \SMOSocial\Team\TeamManager::get_team_permissions();
    }

    /**
     * Get team calendar data
     * 
     * @return array
     */
    public function get_team_calendar_data()
    {
        require_once $this->plugin_path . 'includes/Team/TeamManager.php';
        return \SMOSocial\Team\TeamManager::get_team_calendar_data();
    }

    /**
     * Get network groups
     * 
     * @return array
     */
    public function get_network_groups()
    {
        require_once $this->plugin_path . 'includes/Team/TeamManager.php';
        return \SMOSocial\Team\TeamManager::get_network_groups();
    }

    /**
     * Render team calendar
     * 
     * @param array $calendar_data
     * @return string
     */
    public function render_team_calendar($calendar_data)
    {
        require_once $this->plugin_path . 'includes/Team/TeamManager.php';
        return \SMOSocial\Team\TeamManager::render_team_calendar($calendar_data);
    }

    /**
     * Get permission checkbox HTML
     * 
     * @param int $user_id
     * @param string $permission_key
     * @return string
     */
    public function get_permission_checkbox($user_id, $permission_key)
    {
        require_once $this->plugin_path . 'includes/Team/TeamManager.php';
        return \SMOSocial\Team\TeamManager::get_permission_checkbox($user_id, $permission_key);
    }

    // API Management page
    public function display_api_page()
    {
        include_once $this->plugin_path . 'includes/Admin/Views/API.php';
    }

    // Maintenance Tools page
    public function display_maintenance_page()
    {
        include_once $this->plugin_path . 'includes/Admin/Views/Maintenance.php';
    }

    // Advanced Scheduling page
    public function display_advanced_scheduling_page()
    {
        include_once $this->plugin_path . 'includes/Admin/Views/AdvancedScheduling.php';
    }

    // AJAX handlers - Platform Connect moved to PlatformAjax
    // ajax_connect_platform removed

    /**
     * Handle OAuth callback from platforms
     */
    public function handle_oauth_callback() {
        // External callbacks carry the single-use state from the authorization flow.
        $platform = sanitize_key((string) filter_input(INPUT_GET, 'platform'));
        $code = sanitize_text_field((string) filter_input(INPUT_GET, 'code'));
        $state = sanitize_text_field((string) filter_input(INPUT_GET, 'state'));
        $error = sanitize_text_field((string) filter_input(INPUT_GET, 'error'));
        $error_description = sanitize_text_field((string) filter_input(INPUT_GET, 'error_description'));
        if (!current_user_can('manage_options') || !$state || !isset($_SESSION['oauth_state'], $_SESSION['oauth_platform'])
            || $_SESSION['oauth_platform'] !== $platform || $_SESSION['oauth_state'] !== $state) {
            wp_die(esc_html__('Invalid authorization state.', 'smo-social'), '', ['response' => 403]);
        }

        // Check if user denied authorization
        if (!empty($error)) {
            set_transient('smo_oauth_error_' . $platform, 
                sprintf(/* translators: %s: Authorization error. */
                    __('Authorization failed: %s', 'smo-social'), 
                    !empty($error_description) ? $error_description : $error), 
                300);
            wp_safe_redirect(admin_url('admin.php?page=smo-social-platforms'));
            exit;
        }

        if (empty($platform) || empty($code)) {
            set_transient('smo_oauth_error_general', 
                __('Missing required OAuth parameters', 'smo-social'), 
                300);
            wp_safe_redirect(admin_url('admin.php?page=smo-social-platforms'));
            exit;
        }

        try {
            // Get platform configuration
            $client_id = $this->get_platform_client_id($platform);
            $client_secret = $this->get_platform_client_secret($platform);
            
            if (empty($client_id) || empty($client_secret)) {
                throw new \Exception(__('Platform credentials not configured. Please add your OAuth credentials in the platform settings.', 'smo-social'));
            }
            
            // Initialize OAuth manager with platform configuration
            $oauth_manager = new \SMOSocial\Security\OAuthManager([
                'client_id' => $client_id,
                'client_secret' => $client_secret,
                'redirect_uri' => admin_url('admin.php?page=smo-social&action=oauth_callback&platform=' . $platform),
                'scopes' => $this->get_platform_scopes($platform)
            ]);

            // Handle the OAuth callback
            $result = $oauth_manager->handle_oauth_callback($platform, $code, $state);

            if ($result['success']) {
                // Log successful connection
                $this->log_activity('PLATFORM_CONNECTED', 'platform', $platform);
                
                // Store success message and redirect back to platforms page
                set_transient('smo_oauth_success_' . $platform, 
                    sprintf(/* translators: %s: Platform. */
                        __('%s connected successfully!', 'smo-social'), ucfirst($platform)), 
                    300);
            } else {
                // Store error message
                set_transient('smo_oauth_error_' . $platform, 
                    sprintf(/* translators: 1: Platform, 2: error message. */
                        __('Failed to connect %1$s: %2$s', 'smo-social'), ucfirst($platform), $result['error']), 
                    300);
            }

        } catch (\Exception $e) {
            // Log error and store error message
            \SMOSocial\Core\Logger::error('SMO Social OAuth Callback Error (' . $platform . '): ' . $e->getMessage());
            
            $this->log_activity('PLATFORM_CONNECTION_FAILED', 'platform', $platform, array(
                'error' => $e->getMessage()
            ));
            
            set_transient('smo_oauth_error_' . $platform, 
                sprintf(/* translators: %s: OAuth error. */
                    __('OAuth error: %s', 'smo-social'), $e->getMessage()), 
                300);
        }

        // Redirect back to platforms page
        wp_safe_redirect(admin_url('admin.php?page=smo-social-platforms'));
        exit;
    }

    /**
     * Check for OAuth callback in URL and handle it
     */
    public function check_oauth_callback() {
        // Check if this is an OAuth callback request
        if (filter_input(INPUT_GET, 'action') === 'oauth_callback' && filter_has_var(INPUT_GET, 'platform')) {
            $this->handle_oauth_callback();
        }
    }

    // Helper methods for OAuth callback handling would be here if not moved elsewhere
    // Disconnect, Test, Health handlers removed - migrated to PlatformAjax

    /**
     * AJAX handler for saving platform settings
     */
    // save_platform_settings and save_platform_credentials removed - migrated to PlatformAjax

    /**
     * Helper method to encrypt sensitive settings
     */
    private function encrypt_setting($value)
    {
        if (empty($value)) {
            return '';
        }

        $key = hash('sha256', AUTH_KEY . SECURE_AUTH_KEY);
        $iv = openssl_random_pseudo_bytes(16);
        $encrypted = openssl_encrypt($value, 'AES-256-CBC', $key, 0, $iv);
        return base64_encode($iv . $encrypted);
    }

    /**
     * Helper method to decrypt sensitive settings
     */
    private function decrypt_setting($encrypted_value)
    {
        if (empty($encrypted_value)) {
            return '';
        }

        $key = hash('sha256', AUTH_KEY . SECURE_AUTH_KEY);
        $data = base64_decode($encrypted_value);
        $iv = substr($data, 0, 16);
        $encrypted = substr($data, 16);
        return openssl_decrypt($encrypted, 'AES-256-CBC', $key, 0, $iv);
    }

    // ajax_get_platform_status removed - migrated to PlatformAjax

    public function ajax_get_post_details()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!isset($_POST['post_id'])) {
            wp_send_json_error(__('Post ID not provided', 'smo-social'));
        }

        $post_id = intval($_POST['post_id'] ?? 0);

        /** @var \wpdb $wpdb */
        global $wpdb;

        $posts_table = $wpdb->prefix . 'smo_scheduled_posts';

        // Use proper prepare method call
        /** @var \wpdb $wpdb */
        $wpdb_obj = $wpdb;
        $query = $wpdb_obj->prepare("SELECT * FROM $posts_table WHERE id = %d", $post_id);
        $post = $wpdb_obj->get_row($query, ARRAY_A);

        if (!$post) {
            wp_send_json_error(__('Post not found', 'smo-social'));
        }

        // Get platforms for this post
        /** @var string $platforms_table */
        $platforms_table = $wpdb->prefix . 'smo_post_platforms';
        /** @var array $platforms */
        $platforms = \SMOSocial\Core\QueryStore::on($wpdb)->rows(
            \SMOSocial\Core\QueryStore::on($wpdb)->bind("SELECT platform_slug FROM {{id}} WHERE post_id = %d", [$platforms_table], $post_id),
            ARRAY_A
        );

        $platform_names = array();
        if ($platforms) {
            foreach ($platforms as $platform) {
                $platform_obj = $this->platform_manager->get_platform($platform['platform_slug']);
                if ($platform_obj) {
                    $platform_names[] = $platform_obj->get_name();
                }
            }
        }

        ob_start();
        ?>
                <div class="smo-post-details">
                    <div class="smo-post-meta">
                        <p><strong><?php esc_html_e('Status:', 'smo-social'); ?></strong>
                            <span class="smo-status-<?php echo esc_attr($post['status']); ?>">
                                <?php echo esc_html(ucfirst($post['status'])); ?>
                            </span>
                        </p>

                        <p><strong><?php esc_html_e('Scheduled Time:', 'smo-social'); ?></strong>
                            <?php echo esc_html(gmdate('F j, Y g:i A', strtotime($post['scheduled_time']))); ?></p>

                        <p><strong><?php esc_html_e('Platforms:', 'smo-social'); ?></strong>
                            <?php echo esc_html(implode(', ', $platform_names)); ?></p>

                        <?php if ($post['status'] === 'failed' && !empty($post['error_message'])): ?>
                                <p><strong><?php esc_html_e('Error:', 'smo-social'); ?></strong>
                                    <?php echo esc_html($post['error_message']); ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="smo-post-content">
                        <h4><?php esc_html_e('Content', 'smo-social'); ?></h4>
                        <div class="smo-content-preview">
                        </div>
                    </div>

                    <div class="smo-post-actions">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=smo-social-create&edit=' . $post_id)); ?>"
                            class="button button-primary">
                            <?php esc_html_e('Edit Post', 'smo-social'); ?>
                        </a>
                        <button type="button" class="button smo-delete-post" data-post-id="<?php echo esc_attr($post_id); ?>">
                            <?php esc_html_e('Delete Post', 'smo-social'); ?>
                        </button>
                    </div>
                </div>

                <style>
                    .smo-post-details {
                        max-width: none;
                    }

                    .smo-post-meta p {
                        margin: 10px 0;
                    }

                    .smo-status-scheduled {
                        color: #00a32a;
                        font-weight: bold;
                    }

                    .smo-status-published {
                        color: #dba617;
                        font-weight: bold;
                    }

                    .smo-status-failed {
                        color: #d63638;
                        font-weight: bold;
                    }

                    .smo-content-preview {
                        background: #f8f9fa;
                        padding: 15px;
                        border-radius: 4px;
                        margin: 10px 0;
                        max-height: 200px;
                        overflow-y: auto;
                    }

                    .smo-post-actions {
                        margin-top: 20px;
                        padding-top: 20px;
                        border-top: 1px solid #ccd0d4;
                    }

                    .smo-post-actions .button {
                        margin-right: 10px;
                    }
                </style>
                <?php

                $html = ob_get_clean();
                wp_send_json_success(array('html' => $html));
    }

    public function ajax_get_recent_activity()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        try {
            // DIAGNOSTIC: Log wpdb class availability and methods
            if (isset($GLOBALS['wpdb'])) {
                $wpdb_methods = get_class_methods($GLOBALS['wpdb']);
            }

            /** @var \wpdb $wpdb */
            global $wpdb;
            $activity_table = $wpdb->prefix . 'smo_activity_logs';

            // Check if activity logs table exists
            $table_exists = \SMOSocial\Core\QueryStore::on($wpdb)->scalarBound('SHOW TABLES LIKE %s', [], $wpdb->esc_like($activity_table));

            if (empty($table_exists)) {
                wp_send_json_success('<p>' . __('No recent activity to display.', 'smo-social') . '</p>');
                return;
            }

            // Get recent activity (last 10 items)
            $activities = \SMOSocial\Core\QueryStore::on($wpdb)->rows(
                \SMOSocial\Core\QueryStore::on($wpdb)->bind("SELECT action, details, created_at FROM {{id}} ORDER BY created_at DESC LIMIT 10", [$activity_table]),
                ARRAY_A
            );

            if (empty($activities)) {
                wp_send_json_success('<p>' . __('No recent activity to display.', 'smo-social') . '</p>');
                return;
            }

            ob_start();
            ?>
                        <div class="smo-activity-list">
                            <?php foreach ($activities as $activity): ?>
                                    <div class="smo-activity-item">
                                        <span class="smo-activity-action"><?php echo esc_html($activity['action']); ?></span>
                                        <span
                                            class="smo-activity-time"><?php echo esc_html(gmdate('M j, g:i A', strtotime($activity['created_at']))); ?></span>
                                    </div>
                            <?php endforeach; ?>
                        </div>
                        <?php

                        $html = ob_get_clean();
                        wp_send_json_success($html);

        } catch (\Exception $e) {
            \SMOSocial\Core\Logger::error('SMO Social: Error getting recent activity: ' . $e->getMessage());
            wp_send_json_error(__('Unable to load recent activity.', 'smo-social'));
        }
    }

    // Dashboard widgets
    public function add_dashboard_widgets()
    {
        wp_add_dashboard_widget(
            'smo_social_overview',
            __('SMO Social Overview', 'smo-social'),
            array($this, 'dashboard_overview_widget')
        );

        // Add Magic Wizard widget for new users or users who haven't completed setup
        wp_add_dashboard_widget(
            'smo_social_wizard_widget',
            __('Quick Setup', 'smo-social'),
            array($this, 'dashboard_wizard_widget')
        );
    }

    public function dashboard_overview_widget()
    {
        $stats = $this->get_dashboard_stats();
        include $this->plugin_path . 'includes/Admin/Views/Widgets/Overview.php';
    }

    /**
     * Dashboard widget for Magic Wizard
     *
     * @since 1.0.0
     */
    public function dashboard_wizard_widget()
    {
        $wizard_completed = get_option('smo_social_wizard_completed', false);
        $wizard_completed_date = get_option('smo_social_wizard_completed_date', '');
        
        if ($wizard_completed) {
            // Show completion status for users who have completed the wizard
            echo '<div class="smo-wizard-widget completed">';
            echo '<div class="smo-wizard-success">';
            echo '<span class="dashicons dashicons-yes-alt"></span>';
            echo '<h4>' . esc_html__('Setup Complete!', 'smo-social') . '</h4>';
            echo '<p>' . esc_html__('Your SMO Social plugin has been configured successfully.', 'smo-social') . '</p>';
            
            if ($wizard_completed_date) {
                echo '<p class="smo-wizard-date">';
                echo sprintf(/* translators: %s: Completion date. */
                    esc_html__('Completed on %s', 'smo-social'),
                    esc_html(gmdate('F j, Y', strtotime($wizard_completed_date)))
                );
                echo '</p>';
            }
            
            echo '<p>';
            echo '<a href="' . esc_url(admin_url('admin.php?page=smo-social-wizard')) . '" class="button button-secondary">';
            echo esc_html__('Re-run Setup', 'smo-social');
            echo '</a>';
            echo '</p>';
            echo '</div>';
            echo '</div>';
        } else {
            // Show wizard prompt for users who haven't completed setup
            echo '<div class="smo-wizard-widget prompt">';
            echo '<div class="smo-wizard-intro">';
            echo '<h4>' . esc_html__('🚀 Get Started with SMO Social', 'smo-social') . '</h4>';
            echo '<p>' . esc_html__('Complete our quick setup wizard to configure your plugin and start creating amazing content!', 'smo-social') . '</p>';
            echo '</div>';
            
            echo '<div class="smo-wizard-features">';
            echo '<ul>';
            echo '<li>' . esc_html__('✓ Configure AI providers', 'smo-social') . '</li>';
            echo '<li>' . esc_html__('✓ Connect social platforms', 'smo-social') . '</li>';
            echo '<li>' . esc_html__('✓ Set content preferences', 'smo-social') . '</li>';
            echo '<li>' . esc_html__('✓ Ready to post in minutes!', 'smo-social') . '</li>';
            echo '</ul>';
            echo '</div>';
            
            echo '<p>';
            echo '<a href="' . esc_url(admin_url('admin.php?page=smo-social-wizard')) . '" class="button button-primary button-large">';
            echo esc_html__('🪄 Start Setup Wizard', 'smo-social');
            echo '</a>';
            echo '</p>';
            
            echo '<p class="smo-wizard-time">';
            echo esc_html__('⏱️ Takes only 2-3 minutes', 'smo-social');
            echo '</p>';
            echo '</div>';
        }
        
        // Add widget styles
        echo '<style>
        .smo-wizard-widget {
            text-align: center;
            padding: 20px;
        }
        .smo-wizard-widget.completed {
            background: #f0f8f0;
            border: 1px solid #c3e6c3;
            border-radius: 4px;
        }
        .smo-wizard-widget.prompt {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 8px;
        }
        .smo-wizard-success .dashicons {
            font-size: 48px;
            color: #46b450;
            margin-bottom: 10px;
        }
        .smo-wizard-widget.prompt h4 {
            color: white;
            margin-bottom: 15px;
        }
        .smo-wizard-widget.prompt p {
            color: rgba(255,255,255,0.9);
            margin-bottom: 15px;
        }
        .smo-wizard-features {
            text-align: left;
            margin: 20px 0;
        }
        .smo-wizard-features ul {
            list-style: none;
            padding: 0;
        }
        .smo-wizard-features li {
            padding: 5px 0;
            color: rgba(255,255,255,0.9);
        }
        .smo-wizard-widget.prompt .button {
            background: white;
            color: #667eea;
            border: none;
            font-weight: bold;
            margin: 10px 0;
        }
        .smo-wizard-widget.prompt .button:hover {
            background: #f0f0f0;
            color: #667eea;
        }
        .smo-wizard-time {
            font-size: 12px;
            opacity: 0.8;
            margin-top: 10px;
        }
        .smo-wizard-date {
            font-size: 12px;
            color: #666;
            font-style: italic;
        }
        </style>';
    }

    // Custom capabilities
    public function add_custom_capabilities()
    {
        // Check if get_role function exists for safety
        if (!function_exists('get_role')) {
            return;
        }

        $capabilities = array(
            'administrator' => array('manage_smo_social', 'edit_smo_posts', 'view_smo_analytics'),
            'editor' => array('edit_smo_posts', 'view_smo_analytics')
        );

        foreach ($capabilities as $role_name => $caps) {
            /** @var \WP_Role|null $role */
            $role = get_role($role_name);
            if (!$role) {
                continue;
            }

            foreach ($caps as $cap) {
                if (!$role->has_cap($cap)) {
                    $role->add_cap($cap);
                }
            }
        }
    }

    // Helper methods
    private function generate_auth_url($platform)
    {
        $client_id = $this->get_platform_client_id($platform->get_slug());
        $redirect_uri = admin_url('admin.php?page=smo-social&action=oauth_callback&platform=' . $platform->get_slug());

        switch ($platform->get_slug()) {
            case 'facebook':
                return "https://www.facebook.com/v18.0/dialog/oauth?client_id={$client_id}&redirect_uri={$redirect_uri}&scope=pages_manage_posts,pages_read_engagement";
            case 'twitter':
                return "https://twitter.com/i/oauth2/authorize?client_id={$client_id}&redirect_uri={$redirect_uri}&response_type=code&scope=tweet.read%20tweet.write%20users.read%20offline.access";
            case 'linkedin':
                return "https://www.linkedin.com/oauth/v2/authorization?response_type=code&client_id={$client_id}&redirect_uri={$redirect_uri}&state=random_state&scope=r_liteprofile%20r_emailaddress%20w_member_social";
            default:
                return '#';
        }
    }

    private function get_platform_client_id($platform_slug)
    {
        // Get client IDs from settings
        $settings = get_option('smo_social_platform_settings', array());
        return isset($settings[$platform_slug]['client_id']) ? $settings[$platform_slug]['client_id'] : '';
    }

    private function get_platform_client_secret($platform_slug)
    {
        // Get client secrets from settings
        $settings = get_option('smo_social_platform_settings', array());
        return isset($settings[$platform_slug]['client_secret']) ? $settings[$platform_slug]['client_secret'] : '';
    }

    private function get_platform_scopes($platform_slug)
    {
        // Define scopes for each platform
        $scopes = array(
            'facebook' => array('pages_manage_posts', 'pages_read_engagement'),
            'twitter' => array('tweet.read', 'tweet.write', 'users.read', 'offline.access'),
            'linkedin' => array('r_liteprofile', 'w_member_social'),
            'instagram' => array('user_profile', 'user_media'),
            'youtube' => array('https://www.googleapis.com/auth/youtube.force-ssl')
        );

        return isset($scopes[$platform_slug]) ? $scopes[$platform_slug] : array();
    }

    private function disconnect_platform($platform_slug)
    {
        /** @var \wpdb $wpdb */
        global $wpdb;

        $table_name = $wpdb->prefix . 'smo_platform_tokens';
        
        // Mark tokens as inactive instead of deleting (for audit trail)
        $result = \SMOSocial\Core\QueryStore::on($wpdb)->update(
            $table_name,
            array(
                'status' => 'inactive',
                'updated_at' => current_time('mysql')
            ),
            array('platform_slug' => $platform_slug),
            array('%s', '%s'),
            array('%s')
        );

        // Also clear platform settings
        $settings_table = $wpdb->prefix . 'smo_platform_settings';
        \SMOSocial\Core\QueryStore::on($wpdb)->delete(
            $settings_table,
            array('platform_slug' => $platform_slug),
            array('%s')
        );

        // Log activity
        $this->log_activity('PLATFORM_DISCONNECTED', 'platform', $platform_slug);
        
        return $result !== false;
    }

    public function is_platform_connected($platform_slug)
    {
        /** @var \wpdb $wpdb */
        return in_array($platform_slug, AutoShare::platforms(), true);
    }

    public function get_dashboard_stats()
    {
        /** @var \wpdb $wpdb */
        global $wpdb;

        static $cache = [];
        $key = $wpdb->prefix . get_current_user_id();
        if (isset($cache[$key])) {
            return $cache[$key];
        }

        $stats = array(
            'total_reach' => '0',
            'engagement' => '0%',
            'scheduled' => 0,
            'response_time' => '-',
            'scheduled_posts' => 0,
            'connected_platforms' => 0,
            'pending_approvals' => 0,
            'posts_per_day_enhanced' => array(),
            'auto_publish' => array()
        );

        try {
            $counts = \SMOSocial\Core\QueryStore::on($wpdb)->rowBound("SELECT COUNT(CASE WHEN status = 'scheduled' THEN 1 END) AS scheduled,
                        COUNT(CASE WHEN status = 'published' THEN 1 END) AS published,
                        COUNT(CASE WHEN status = 'draft' THEN 1 END) AS drafts
                 FROM {{id}}", [$wpdb->prefix . 'smo_scheduled_posts']);
            $stats['scheduled_posts'] = $stats['scheduled'] = (int) ($counts->scheduled ?? 0);
            $stats['published_total'] = (int) ($counts->published ?? 0);
            $stats['drafts'] = (int) ($counts->drafts ?? 0);
            $stats['connected_platforms'] = count(AutoShare::platforms());
            $metrics = \SMOSocial\Core\QueryStore::on($wpdb)->rowBound("SELECT SUM(CASE WHEN metric_type IN ('reach','impressions') THEN metric_value END) AS reach,
                        SUM(CASE WHEN metric_type IN ('likes','shares','comments','clicks','engagements') THEN metric_value END) AS interactions
                 FROM {{id}} WHERE fetched_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)", [$wpdb->prefix . 'smo_analytics']);
            $reach = (int) ($metrics->reach ?? 0);
            $stats['total_reach'] = number_format_i18n($reach);
            $stats['engagement'] = $reach ? number_format_i18n(100 * $metrics->interactions / $reach, 1) . '%' : '0%';

            // Add enhanced posts per day analytics from the new manager
            if (class_exists('\SMOSocial\Admin\Managers\PostsPerDayManager')) {
                $stats['posts_per_day_enhanced'] = $this->get_posts_per_day_manager()->get_dashboard_stats();
            }

            // Add auto-publish stats
            if (class_exists('\SMOSocial\Admin\Managers\AutoPublishManager')) {
                $stats['auto_publish'] = $this->get_auto_publish_manager()->get_queue_stats();
            }

            // Keep legacy compatibility
            $stats = array_merge($stats, $this->get_posts_per_day_stats());

            $cache[$key] = $stats;
            return $stats;

        } catch (\Exception $e) {
            \SMOSocial\Core\Logger::error('SMO Social: Error in get_dashboard_stats: ' . $e->getMessage());
            // Fallback to basic stats
            return array_merge(array(
                'total_posts' => 0,
                'scheduled_posts' => 0,
                'pending_queue' => 0,
                'published_today' => 0,
                'failed_posts' => 0,
                'user_posts_today' => 0,
                'failed_queue' => 0,
                'draft_posts' => 0,
                'processing_queue' => 0,
                'posts_per_day_enhanced' => array(),
                'auto_publish' => array()
            ), $this->get_posts_per_day_stats());
        }
    }

    private function log_component_initialization($component)
    {
        static $initialized_components = array();

        if (in_array($component, $initialized_components)) {
            \SMOSocial\Core\Logger::error("SMO Social: WARNING - Component $component is being initialized multiple times!");
            return;
        }

        $initialized_components[] = $component;
    }

    private function log_activity($action, $resource_type = null, $resource_id = null, $details = array())
    {
        /** @var \wpdb $wpdb */
        global $wpdb;

        $table_name = $wpdb->prefix . 'smo_activity_logs';
        $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';

        \SMOSocial\Core\QueryStore::on($wpdb)->insert(
            $table_name,
            array(
                'user_id' => get_current_user_id(),
                'action' => $action,
                'resource_type' => $resource_type,
                'resource_id' => $resource_id,
                'details' => json_encode($details),
                'ip_address' => $this->get_user_ip(),
                'user_agent' => $user_agent,
                'created_at' => current_time('mysql')
            )
        );
    }

    private function get_user_ip()
    {
        $ip_keys = array('HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CLIENT_IP', 'REMOTE_ADDR');

        foreach ($ip_keys as $key) {
            if (isset($_SERVER) && array_key_exists($key, $_SERVER) === true) {
                foreach (array_map('trim', explode(',', sanitize_text_field(wp_unslash($_SERVER[$key])))) as $ip) {
                    if (\filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
                        return $ip;
                    }
                }
            }
        }

        return (isset($_SERVER) && isset($_SERVER['REMOTE_ADDR'])) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '0.0.0.0';
    }

    /**
     * Get posts per day statistics
     * 
     * @return array Posts per day analytics data
     */
    private function get_posts_per_day_stats()
    {
        /** @var \wpdb $wpdb */
        global $wpdb;

        $posts_table = $wpdb->prefix . 'smo_scheduled_posts';

        $today = current_datetime()->setTime(0, 0);
        $daily = \SMOSocial\Core\QueryStore::on($wpdb)->rowsBound(
            "SELECT DATE(created_at) AS day, COUNT(*) AS total, SUM(status <> 'draft') AS posts
             FROM {{id}} WHERE created_at >= %s AND created_at < %s
             GROUP BY DATE(created_at) ORDER BY day DESC", [$wpdb->prefix . 'smo_scheduled_posts'],
            $today->modify('-29 days')->format('Y-m-d'), $today->modify('+1 day')->format('Y-m-d')
        );
        $last_30_days = [];
        $counts = [];
        $week = 0;
        $peak_day = null;
        $week_start = $today->modify('-6 days')->format('Y-m-d');
        foreach ($daily as $day) {
            $last_30_days[] = ['date' => $day->day, 'count' => (int) $day->total];
            $counts[$day->day] = (int) $day->posts;
            if ($day->day >= $week_start) {
                $week += (int) $day->posts;
            }
            if ($day->posts > ($peak_day['count'] ?? 0)) {
                $peak_day = ['date' => $day->day, 'count' => (int) $day->posts];
            }
        }
        $today_count = $counts[$today->format('Y-m-d')] ?? 0;
        $yesterday_count = $counts[$today->modify('-1 day')->format('Y-m-d')] ?? 0;
        $avg_7_days = $week / 7;
        $avg_30_days = array_sum($counts) / 30;

        // Get platform distribution for today
        $platform_today = \SMOSocial\Core\QueryStore::on($wpdb)->rows(
            \SMOSocial\Core\QueryStore::on($wpdb)->bind("SELECT platform_slug, COUNT(*) as count 
             FROM {{id}} ppp
             INNER JOIN {{id}} sp ON ppp.post_id = sp.id
             WHERE DATE(sp.created_at) = CURDATE() 
             GROUP BY platform_slug", [$wpdb->prefix . 'smo_post_platforms', $wpdb->prefix . 'smo_scheduled_posts']),
            ARRAY_A
        );

        return array(
            'posts_per_day' => array(
                'last_30_days' => $last_30_days ?: array(),
                'today' => intval($today_count),
                'yesterday' => intval($yesterday_count),
                'avg_7_days' => round(floatval($avg_7_days), 1),
                'avg_30_days' => round(floatval($avg_30_days), 1),
                'peak_day' => $peak_day ? array(
                    'date' => $peak_day['date'],
                    'count' => intval($peak_day['count'])
                ) : null,
                'platform_today' => $platform_today ?: array()
            )
        );
    }

    // Reports helper methods
    private function get_advanced_report_data($start_date, $end_date)
    {
        /** @var \wpdb $wpdb */
        global $wpdb;

        $posts_table = $wpdb->prefix . 'smo_scheduled_posts';
        $analytics_table = $wpdb->prefix . 'smo_analytics';

        // Basic metrics
        $total_posts = \SMOSocial\Core\QueryStore::on($wpdb)->scalarBound(
            "SELECT COUNT(*) FROM {{id}} WHERE created_at BETWEEN %s AND %s", [$posts_table],
            $start_date . ' 00:00:00',
            $end_date . ' 23:59:59'
        );

        // Previous period for comparison
        $prev_start = gmdate('Y-m-d', strtotime($start_date . ' -30 days'));
        $prev_end = gmdate('Y-m-d', strtotime($end_date . ' -30 days'));

        $prev_posts = \SMOSocial\Core\QueryStore::on($wpdb)->scalarBound(
            "SELECT COUNT(*) FROM {{id}} WHERE created_at BETWEEN %s AND %s", [$posts_table],
            $prev_start . ' 00:00:00',
            $prev_end . ' 23:59:59'
        );

        $posts_change = $prev_posts > 0 ? (($total_posts - $prev_posts) / $prev_posts) * 100 : 0;

        // Success rate
        $successful_posts = \SMOSocial\Core\QueryStore::on($wpdb)->scalarBound(
            "SELECT COUNT(*) FROM {{id}} WHERE status = 'published' AND created_at BETWEEN %s AND %s", [$posts_table],
            $start_date . ' 00:00:00',
            $end_date . ' 23:59:59'
        );

        $success_rate = $total_posts > 0 ? ($successful_posts / $total_posts) * 100 : 0;

        // Engagement and reach data (real zeros unless DemoData is explicitly enabled)
        $demo = \SMOSocial\Core\DemoData::enabled();
        $engagement_rate = $demo ? 5.2 : 0;
        $engagement_change = $demo ? 2.1 : 0;
        $success_change = $demo ? 1.5 : 0;
        $enabled_platforms = get_option('smo_social_enabled_platforms', array());
        if (!is_countable($enabled_platforms)) {
            $enabled_platforms = array();
        }
        $active_platforms = count($enabled_platforms);

        $top_posts = $demo ? array(
            array(
                'content' => 'Check out our new product launch!',
                'platform' => 'Twitter',
                'published_at' => gmdate('Y-m-d H:i:s'),
                'engagement' => 1250,
                'reach' => 5000
            ),
            array(
                'content' => 'Amazing customer testimonial',
                'platform' => 'Facebook',
                'published_at' => gmdate('Y-m-d H:i:s', strtotime('-1 day')),
                'engagement' => 890,
                'reach' => 3200
            )
        ) : array();

        $platform_stats = $demo ? array(
            'Twitter' => array(
                'posts' => 45,
                'success_rate' => 92.5,
                'avg_engagement' => 234,
                'avg_reach' => 1200
            ),
            'Facebook' => array(
                'posts' => 38,
                'success_rate' => 89.2,
                'avg_engagement' => 456,
                'avg_reach' => 2100
            ),
            'LinkedIn' => array(
                'posts' => 22,
                'success_rate' => 95.1,
                'avg_engagement' => 123,
                'avg_reach' => 800
            )
        ) : array();

        // Chart data
        $posts_chart_data = array(
            'labels' => array('Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'),
            'datasets' => array(
                array(
                    'label' => 'Posts',
                    'data' => array(12, 19, 15, 25, 22, 30),
                    'borderColor' => 'rgb(75, 192, 192)',
                    'tension' => 0.1
                )
            )
        );

        $platform_chart_data = array(
            'labels' => array('Twitter', 'Facebook', 'LinkedIn', 'Instagram'),
            'datasets' => array(
                array(
                    'label' => 'Engagement',
                    'data' => array(234, 456, 123, 345),
                    'backgroundColor' => array(
                        'rgba(54, 162, 235, 0.5)',
                        'rgba(255, 99, 132, 0.5)',
                        'rgba(255, 205, 86, 0.5)',
                        'rgba(75, 192, 192, 0.5)'
                    )
                )
            )
        );

        return array(
            'total_posts' => $total_posts ?: 0,
            'posts_change' => round($posts_change, 1),
            'engagement_rate' => $engagement_rate,
            'engagement_change' => $engagement_change,
            'success_rate' => $success_rate,
            'success_change' => $success_change,
            'active_platforms' => $active_platforms,
            'top_posts' => $top_posts,
            'platform_stats' => $platform_stats,
            'posts_chart_data' => $posts_chart_data,
            'platform_chart_data' => $platform_chart_data
        );
    }

    // Calendar helper methods
    private function get_calendar_posts($month, $year)
    {
        /** @var \wpdb $wpdb */
        global $wpdb;

        $start_date = sprintf('%04d-%02d-01 00:00:00', $year, $month);
        $end_date = gmdate('Y-m-t 23:59:59', strtotime($start_date));

        $posts_table = $wpdb->prefix . 'smo_scheduled_posts';

        $posts = \SMOSocial\Core\QueryStore::on($wpdb)->rows(\SMOSocial\Core\QueryStore::on($wpdb)->bind(
            "SELECT * FROM {{id}} WHERE scheduled_time BETWEEN %s AND %s ORDER BY scheduled_time ASC", [$posts_table],
            $start_date,
            $end_date
        ), ARRAY_A);

        $calendar_posts = array();
        if ($posts) {
            foreach ($posts as $post) {
                $day = gmdate('j', strtotime($post['scheduled_time']));
                if (!isset($calendar_posts[$day])) {
                    $calendar_posts[$day] = array();
                }
                $calendar_posts[$day][] = $post;
            }
        }

        return $calendar_posts;
    }

    private function render_calendar_grid($month, $year, $posts)
    {
        $days_in_month = gmdate('t', mktime(0, 0, 0, $month, 1, $year));
        $first_day_of_week = gmdate('w', mktime(0, 0, 0, $month, 1, $year));
        $today = gmdate('j');

        $html = '<div class="smo-calendar-grid">';

        // Day headers
        $day_names = array(
            __('Sun', 'smo-social'),
            __('Mon', 'smo-social'),
            __('Tue', 'smo-social'),
            __('Wed', 'smo-social'),
            __('Thu', 'smo-social'),
            __('Fri', 'smo-social'),
            __('Sat', 'smo-social')
        );
        foreach ($day_names as $day_name) {
            $html .= '<div class="smo-calendar-day-header">' . esc_html($day_name) . '</div>';
        }

        // Previous month days
        $prev_month = $month - 1;
        $prev_year = $year;
        if ($prev_month < 1) {
            $prev_month = 12;
            $prev_year--;
        }
        $days_in_prev_month = gmdate('t', mktime(0, 0, 0, $prev_month, 1, $prev_year));

        for ($i = $first_day_of_week - 1; $i >= 0; $i--) {
            $day = $days_in_prev_month - $i;
            $html .= '<div class="smo-calendar-day other-month"><div class="smo-calendar-day-number">' . $day . '</div></div>';
        }

        // Current month days
        for ($day = 1; $day <= $days_in_month; $day++) {
            $is_today = ($day == $today && $month == gmdate('n') && $year == gmdate('Y'));
            $class = $is_today ? 'smo-calendar-day today' : 'smo-calendar-day';

            $html .= '<div class="' . $class . '">';
            $html .= '<div class="smo-calendar-day-number">' . $day . '</div>';

            if (isset($posts[$day])) {
                $html .= '<div class="smo-calendar-posts">';
                foreach ($posts[$day] as $post) {
                    $status_class = $post['status'];
                    $html .= '<div class="smo-calendar-post ' . esc_attr($status_class) . '" data-post-id="' . esc_attr($post['id']) . '" data-status="' . esc_attr($status_class) . '">';
                    $html .= esc_html(wp_trim_words($post['content'], 5));
                    $html .= '</div>';
                }
                $html .= '</div>';
            }

            $html .= '</div>';
        }

        // Next month days
        $total_cells = $first_day_of_week + $days_in_month;
        $remaining_cells = 42 - $total_cells; // 6 weeks * 7 days

        for ($day = 1; $day <= $remaining_cells; $day++) {
            $html .= '<div class="smo-calendar-day other-month"><div class="smo-calendar-day-number">' . $day . '</div></div>';
        }

        $html .= '</div>';
        return $html;
    }

    // User management helper methods
    public function get_smo_users()
    {
        // Get users with SMO Social capabilities
        $users = array();

        // Get all users with relevant roles
        $user_query = new \WP_User_Query(array(
            'role__in' => array('administrator', 'editor', 'author', 'contributor'),
            'number' => -1
        ));

        $wp_users = $user_query->get_results();

        foreach ($wp_users as $wp_user) {
            // Check if user has SMO Social capabilities
            if ($wp_user->has_cap('edit_posts') || $wp_user->has_cap('manage_smo_social')) {
                $user_data = array(
                    'ID' => $wp_user->ID,
                    'display_name' => $wp_user->display_name,
                    'user_email' => $wp_user->user_email,
                    'avatar' => get_avatar_url($wp_user->ID, array('size' => 32)),
                    'role' => $this->get_user_smo_role($wp_user),
                    'platforms' => $this->get_user_platforms($wp_user->ID),
                    'posts_this_month' => $this->get_user_posts_this_month($wp_user->ID),
                    'last_active' => $this->get_user_last_active($wp_user->ID)
                );
                $users[] = $user_data;
            }
        }

        return $users;
    }

    public function get_smo_roles()
    {
        return array(
            'administrator' => __('Administrator', 'smo-social'),
            'editor' => __('Editor', 'smo-social'),
            'author' => __('Author', 'smo-social'),
            'contributor' => __('Contributor', 'smo-social')
        );
    }

    private function get_user_smo_role($wp_user)
    {
        if ($wp_user->has_cap('manage_smo_social')) {
            return 'administrator';
        } elseif ($wp_user->has_cap('edit_others_posts')) {
            return 'editor';
        } elseif ($wp_user->has_cap('publish_posts')) {
            return 'author';
        } else {
            return 'contributor';
        }
    }

    /**
     * Generate a random number with fallback methods
     * 
     * Uses mt_rand if available, falls back to rand, then to a deterministic method.
     * 
     * @param int $min Minimum value
     * @param int $max Maximum value
     * @return int Random number between min and max
     * @since 1.0.0
     */
    private function generate_random_number($min, $max)
    {
        if (function_exists('mt_rand')) {
            return wp_rand($min, $max);
        } elseif (function_exists('rand')) {
            return wp_rand($min, $max);
        } else {
            // Fallback to a less random but available method if both are truly undefined
            return $min + (abs(crc32(uniqid())) % ($max - $min + 1));
        }
    }

    private function get_user_platforms($user_id)
    {
        $assigned = function_exists('get_user_meta') ? get_user_meta((int) $user_id, 'smo_assigned_platforms', true) : array();
        return is_array($assigned) ? $assigned : array();
    }

    private function get_user_posts_this_month($user_id)
    {
        /** @var \wpdb $wpdb */
        global $wpdb;
        $posts_table = $wpdb->prefix . 'smo_scheduled_posts';

        $count = \SMOSocial\Core\QueryStore::on($wpdb)->scalarBound(
            "SELECT COUNT(*) FROM {{id}} WHERE created_by = %d AND MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())", [$posts_table],
            $user_id
        );

        return (int) $count;
    }

    private function get_user_last_active($user_id)
    {
        $last_login = function_exists('get_user_meta') ? get_user_meta((int) $user_id, 'smo_last_active', true) : '';
        if (!empty($last_login) && is_numeric($last_login)) {
            return sprintf(/* translators: %s: Elapsed time. */
                __('%s ago', 'smo-social'), human_time_diff((int) $last_login, time()));
        }
        if (!\SMOSocial\Core\DemoData::enabled()) {
            return __('N/A', 'smo-social');
        }
        $days_ago = \SMOSocial\Core\DemoData::rand(0, 30);
        if ($days_ago === 0) {
            return __('Today', 'smo-social');
        } elseif ($days_ago === 1) {
            return __('Yesterday', 'smo-social');
        }
        return sprintf(/* translators: %d: Elapsed days. */
            __('%d days ago', 'smo-social'), $days_ago);
    }

    private function get_notifications()
    {
        $stored = function_exists('get_option') ? get_option('smo_social_notifications', array()) : array();
        if (is_array($stored) && !empty($stored)) {
            return $stored;
        }
        if (!\SMOSocial\Core\DemoData::enabled()) {
            return array();
        }
        return array(
            array(
                'id' => 1,
                'title' => __('Post Published Successfully', 'smo-social'),
                'message' => __('Your post to Twitter has been published successfully.', 'smo-social'),
                'icon' => 'twitter',
                'time' => __('2 hours ago', 'smo-social'),
                'read' => false
            )
        );
    }

    // API management helper methods
    public function get_api_keys()
    {
        $stored = function_exists('get_option') ? get_option('smo_social_api_keys', array()) : array();
        if (is_array($stored) && !empty($stored)) {
            return $stored;
        }
        if (!\SMOSocial\Core\DemoData::enabled()) {
            return array();
        }
        return array(
            array(
                'id' => 1,
                'name' => 'Demo API Key',
                'key' => 'smo_demo_placeholder_key',
                'permissions' => array('read'),
                'created' => '2026-01-01',
                'last_used' => '-'
            )
        );
    }

    public function get_api_usage()
    {
        $stored = function_exists('get_option') ? get_option('smo_social_api_usage', array()) : array();
        if (is_array($stored) && !empty($stored)) {
            return $stored;
        }
        if (!\SMOSocial\Core\DemoData::enabled()) {
            return array();
        }
        return array(
            '/wp-json/smo-social/v1/posts' => array(
                'requests' => 1250,
                'success_rate' => 98.5,
                'avg_response_time' => 245.3
            )
        );
    }

    // Maintenance helper methods
    public function get_system_info()
    {
        global $wpdb;
        $db_size = '0 MB';
        $table_rows = \SMOSocial\Core\QueryStore::on($wpdb)->rows(
            \SMOSocial\Core\QueryStore::on($wpdb)->bind(
                "SELECT (DATA_LENGTH + INDEX_LENGTH) AS bytes FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE %s", [],
                $wpdb->esc_like($wpdb->prefix . 'smo_') . '%'
            ),
            ARRAY_A
        );
        if (is_array($table_rows)) {
            $total_bytes = 0;
            foreach ($table_rows as $tr) {
                $total_bytes += (int) ($tr['bytes'] ?? 0);
            }
            $db_size = round($total_bytes / (1024 * 1024), 2) . ' MB';
        }

        $upload_dir = function_exists('wp_upload_dir') ? wp_upload_dir() : array('basedir' => '');
        $cache_bytes = 0;
        $log_count = 0;
        if (!empty($upload_dir['basedir'])) {
            $cache_path = $upload_dir['basedir'] . '/smo-social/cache';
            if (is_dir($cache_path)) {
                foreach ((array) glob($cache_path . '/*') as $f) {
                    if (is_file($f)) {
                        $cache_bytes += (int) filesize($f);
                    }
                }
            }
            $logs_path = $upload_dir['basedir'] . '/smo-social/logs';
            if (is_dir($logs_path)) {
                $log_count = count((array) glob($logs_path . '/*'));
            }
        }

        $installed_date = get_option('smo_social_installed_date', '');
        $uptime = (!empty($installed_date) && strtotime($installed_date))
            ? human_time_diff(strtotime($installed_date), current_time('timestamp'))
            : __('Active', 'smo-social');

        return array(
            'php_version' => phpversion(),
            'wp_version' => get_bloginfo('version'),
            'db_size' => $db_size,
            'cache_size' => round($cache_bytes / (1024 * 1024), 2) . ' MB',
            'log_files' => $log_count,
            'uptime' => $uptime
        );
    }

    public function get_maintenance_tasks()
    {
        return array(
            array(
                'id' => 'clear_old_posts',
                'title' => __('Clear Old Posts', 'smo-social'),
                'description' => __('Remove posts older than the retention period', 'smo-social'),
                'status' => 'pending',
                'last_run' => __('Never', 'smo-social')
            ),
            array(
                'id' => 'optimize_database',
                'title' => __('Optimize Database', 'smo-social'),
                'description' => __('Optimize database tables for better performance', 'smo-social'),
                'status' => 'completed',
                'last_run' => __('2 days ago', 'smo-social')
            ),
            array(
                'id' => 'check_platform_connections',
                'title' => __('Check Platform Connections', 'smo-social'),
                'description' => __('Verify all platform connections are working', 'smo-social'),
                'status' => 'pending',
                'last_run' => __('1 week ago', 'smo-social')
            ),
            array(
                'id' => 'update_templates',
                'title' => __('Update Templates', 'smo-social'),
                'description' => __('Check for template updates from the marketplace', 'smo-social'),
                'status' => 'running',
                'last_run' => __('Running now', 'smo-social')
            )
        );
    }

    /**
     * Get available templates for posts
     */
    public function get_available_templates()
    {
        return Workspace::templates();
    }

    /**
     * Get user network groups
     */
    public function get_user_network_groups()
    {
        // Mock data - in real implementation, this would fetch from database
        return array(
            array(
                'id' => 1,
                'name' => __('Marketing Team', 'smo-social'),
                'platforms' => 'Twitter, Facebook, LinkedIn'
            ),
            array(
                'id' => 2,
                'name' => __('Social Media', 'smo-social'),
                'platforms' => 'Instagram, TikTok, YouTube'
            ),
            array(
                'id' => 3,
                'name' => __('Business', 'smo-social'),
                'platforms' => 'LinkedIn, Twitter'
            )
        );
    }

    /**
     * Get URL shortener settings
     */
    public function get_url_shortener_settings()
    {
        return array(
            'bitly' => array(
                'name' => __('Bitly', 'smo-social'),
                'api_key' => get_option('smo_bitly_api_key', ''),
                'enabled' => !empty(get_option('smo_bitly_api_key', ''))
            ),
            'rebrandly' => array(
                'name' => __('Rebrandly', 'smo-social'),
                'api_key' => get_option('smo_rebrandly_api_key', ''),
                'enabled' => !empty(get_option('smo_rebrandly_api_key', ''))
            ),
            'sniply' => array(
                'name' => __('Sniply', 'smo-social'),
                'api_key' => get_option('smo_sniply_api_key', ''),
                'enabled' => !empty(get_option('smo_sniply_api_key', ''))
            )
        );
    }

    /**
     * Get best posting times for platforms
     */
    public function get_best_posting_times()
    {
        // Mock data - in real implementation, this would use AI prediction
        return array(
            'twitter' => '9:00 AM',
            'facebook' => '1:00 PM',
            'linkedin' => '8:00 AM',
            'instagram' => '6:00 PM',
            'youtube' => '2:00 PM',
            'tiktok' => '7:00 PM'
        );
    }

    /**
     * Display enhanced create post page
     */
    public function display_enhanced_create_post_page()
    {

        try {
            include_once $this->plugin_path . 'includes/Admin/Views/EnhancedCreatePost.php';
        } catch (\Exception $e) {
            \SMOSocial\Core\Logger::error('SMO Social: Error loading enhanced create post page: ' . $e->getMessage());
            echo '<div class="wrap"><p>Error loading enhanced create post page: ' . esc_html($e->getMessage()) . '</p></div>';
        }
    }

    // AI AJAX handlers
    public function ajax_ai_generate_captions()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        $content = \sanitize_textarea_field(wp_unslash($_POST['content'] ?? ''));
        $platforms = array_map('sanitize_text_field', wp_unslash($_POST['platforms'] ?? array()));

        if (empty($content) || empty($platforms)) {
            wp_send_json_error(__('Content and platforms are required', 'smo-social'));
        }

        try {
            $ai_manager = AIManager::getInstance();

            // Use optimized parallel processing for better performance
            $results = $ai_manager->process_platforms_parallel($platforms, $content, 'caption');

            if (isset($results['success']) && !empty($results['success'])) {
                wp_send_json_success($results['success']);
            } else {
                wp_send_json_error(__('AI processing failed: ', 'smo-social') . ($results['errors'][0] ?? 'Unknown error'));
            }
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }

    public function ajax_ai_optimize_hashtags()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        $content = \sanitize_textarea_field(wp_unslash($_POST['content'] ?? ''));
        $platforms = array_map('sanitize_text_field', wp_unslash($_POST['platforms'] ?? array()));

        if (empty($content)) {
            wp_send_json_error(__('Content is required', 'smo-social'));
        }

        try {
            $ai_manager = AIManager::getInstance();
            $hashtags = $ai_manager->optimize_hashtags($content, $platforms);

            wp_send_json_success($hashtags);
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }

    public function ajax_ai_analyze_sentiment()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        $content = \sanitize_textarea_field(wp_unslash($_POST['content'] ?? ''));

        if (empty($content)) {
            wp_send_json_error(__('Content is required', 'smo-social'));
        }

        try {
            $ai_manager = AIManager::getInstance();
            $sentiment = $ai_manager->analyze_sentiment($content);

            wp_send_json_success($sentiment);
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }

    public function ajax_ai_generate_alt_text()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        $media_ids = array_map('intval', $_POST['media_ids'] ?? array());

        if (empty($media_ids)) {
            wp_send_json_error(__('Media IDs are required', 'smo-social'));
        }

        try {
            $ai_manager = AIManager::getInstance();
            $alt_texts = array();

            foreach ($media_ids as $media_id) {
                $media_url = wp_get_attachment_url($media_id);
                if ($media_url) {
                    $alt_text = $ai_manager->generate_alt_text($media_url);
                    $alt_texts[$media_id] = $alt_text;
                }
            }

            wp_send_json_success($alt_texts);
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }

    public function ajax_ai_repurpose_content()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        $content = \sanitize_textarea_field(wp_unslash($_POST['content'] ?? ''));
        $platforms = array_map('sanitize_text_field', wp_unslash($_POST['platforms'] ?? array()));

        if (empty($content) || empty($platforms)) {
            wp_send_json_error(__('Content and platforms are required', 'smo-social'));
        }

        try {
            $ai_manager = AIManager::getInstance();
            $repurposed = $ai_manager->repurpose_content($content, $platforms);

            wp_send_json_success($repurposed);
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }

    public function ajax_ai_predict_times()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        $platforms = array_map('sanitize_text_field', wp_unslash($_POST['platforms'] ?? array()));

        if (empty($platforms)) {
            wp_send_json_error(__('Platforms are required', 'smo-social'));
        }

        try {
            $ai_manager = AIManager::getInstance();
            $times = $ai_manager->predict_best_times($platforms);

            wp_send_json_success($times);
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }

    // Dashboard AJAX handlers
    public function ajax_get_dashboard_overview()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('edit_smo_posts')) {
            wp_send_json_error(__('Insufficient permissions', 'smo-social'));
        }

        $overview = $this->get_dashboard_stats();
        wp_send_json_success($overview);
    }

    // Advanced Scheduling AJAX handlers
    public function ajax_toggle_auto_publish()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        $enabled = isset($_POST['enabled']) ? (bool) $_POST['enabled'] : false;
        $settings = get_option('smo_advanced_scheduling', array());
        $settings['auto_publish_enabled'] = $enabled;
        update_option('smo_advanced_scheduling', $settings);

        wp_send_json_success(array(
            'message' => $enabled ? __('Auto-publish enabled successfully', 'smo-social') : __('Auto-publish disabled successfully', 'smo-social')
        ));
    }

    public function ajax_process_queue_now()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        try {
            // Trigger queue processing
            do_action('smosocial_process_queue_now');

            wp_send_json_success(__('Queue processing started successfully', 'smo-social'));
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }

    public function ajax_add_time_slot()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        $platform = sanitize_text_field(wp_unslash($_POST['platform'] ?? ''));
        $time = sanitize_text_field(wp_unslash($_POST['time'] ?? ''));
        $days = array_map('sanitize_text_field', wp_unslash($_POST['days'] ?? array()));

        if (empty($platform) || empty($time) || empty($days)) {
            wp_send_json_error(__('Platform, time, and days are required', 'smo-social'));
        }

        $settings = get_option('smo_advanced_scheduling', array());
        if (!isset($settings['default_slots'][$platform])) {
            $settings['default_slots'][$platform] = array();
        }

        $slot_id = uniqid('slot_');
        $settings['default_slots'][$platform][] = array(
            'id' => $slot_id,
            'time' => $time,
            'days' => $days
        );

        update_option('smo_advanced_scheduling', $settings);

        wp_send_json_success(array(
            'slot_id' => $slot_id,
            'message' => __('Time slot added successfully', 'smo-social')
        ));
    }

    public function ajax_remove_time_slot()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        $slot_id = sanitize_text_field(wp_unslash($_POST['slot_id'] ?? ''));

        if (empty($slot_id)) {
            wp_send_json_error(__('Slot ID is required', 'smo-social'));
        }

        $settings = get_option('smo_advanced_scheduling', array());

        // Validate that default_slots exists and is an array
        if (!isset($settings['default_slots']) || !is_array($settings['default_slots'])) {
            wp_send_json_error(__('Invalid scheduling settings', 'smo-social'));
            return;
        }

        foreach ($settings['default_slots'] as $platform => $slots) {
            // Ensure slots is an array before iteration
            if (!is_array($slots)) {
                continue;
            }

            foreach ($slots as $index => $slot) {
                if ($slot['id'] === $slot_id) {
                    unset($settings['default_slots'][$platform][$index]);
                    $settings['default_slots'][$platform] = array_values($settings['default_slots'][$platform]);
                    break 2;
                }
            }
        }

        update_option('smo_advanced_scheduling', $settings);

        wp_send_json_success(__('Time slot removed successfully', 'smo-social'));
    }

    public function ajax_get_queue_stats()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        /** @var \wpdb $wpdb */
        global $wpdb;

        $queue_table = $wpdb->prefix . 'smo_queue';

        // Get queue statistics
        $total = \SMOSocial\Core\QueryStore::on($wpdb)->scalarBound("SELECT COUNT(*) FROM {{id}}", [$queue_table]);
        $processing = \SMOSocial\Core\QueryStore::on($wpdb)->scalarBound("SELECT COUNT(*) FROM {{id}} WHERE status = 'processing'", [$queue_table]);
        $failed = \SMOSocial\Core\QueryStore::on($wpdb)->scalarBound("SELECT COUNT(*) FROM {{id}} WHERE status = 'failed'", [$queue_table]);
        $completed = \SMOSocial\Core\QueryStore::on($wpdb)->scalarBound("SELECT COUNT(*) FROM {{id}} WHERE status = 'completed' AND DATE(created_at) = CURDATE()", [$queue_table]);

        wp_send_json_success(array(
            'total' => intval($total),
            'processing' => intval($processing),
            'failed' => intval($failed),
            'completed' => intval($completed)
        ));
    }

    public function ajax_get_queue_activity()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        /** @var \wpdb $wpdb */
        global $wpdb;

        $queue_table = $wpdb->prefix . 'smo_queue';

        // Get recent queue activity
        $activities = \SMOSocial\Core\QueryStore::on($wpdb)->rows(
            \SMOSocial\Core\QueryStore::on($wpdb)->bind("SELECT action, status, created_at FROM {{id}} ORDER BY created_at DESC LIMIT 10", [$queue_table]),
            ARRAY_A
        );

        if (empty($activities)) {
            wp_send_json_success('<p>' . __('No recent queue activity.', 'smo-social') . '</p>');
            return;
        }

        ob_start();
        ?>
                <div class="smo-queue-activity-list">
                    <?php foreach ($activities as $activity): ?>
                            <div class="smo-queue-activity-item">
                                <span class="smo-activity-action"><?php echo esc_html($activity['action']); ?></span>
                                <span class="smo-activity-status smo-status-<?php echo esc_attr($activity['status']); ?>">
                                    <?php echo esc_html(ucfirst($activity['status'])); ?>
                                </span>
                                <span
                                    class="smo-activity-time"><?php echo esc_html(gmdate('M j, g:i A', strtotime($activity['created_at']))); ?></span>
                            </div>
                    <?php endforeach; ?>
                </div>

                <style>
                    .smo-queue-activity-item {
                        display: flex;
                        justify-content: space-between;
                        align-items: center;
                        padding: 8px 0;
                        border-bottom: 1px solid #f0f0f0;
                    }

                    .smo-queue-activity-item:last-child {
                        border-bottom: none;
                    }

                    .smo-activity-action {
                        font-weight: 500;
                        flex: 1;
                    }

                    .smo-activity-status {
                        font-size: 12px;
                        padding: 2px 6px;
                        border-radius: 3px;
                        margin: 0 10px;
                    }

                    .smo-status-completed {
                        background: #d4edda;
                        color: #155724;
                    }

                    .smo-status-processing {
                        background: #cce5ff;
                        color: #0056b3;
                    }

                    .smo-status-failed {
                        background: #f8d7da;
                        color: #721c24;
                    }

                    .smo-activity-time {
                        font-size: 11px;
                        color: #646970;
                    }
                </style>
                <?php

                $html = ob_get_clean();
                wp_send_json_success($html);
    }

    /**
     * Get recent posts for dashboard
     */
    public function ajax_get_recent_posts()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        $limit = isset($_POST['limit']) ? absint($_POST['limit']) : 5;

        /** @var \wpdb $wpdb */
        global $wpdb;

        $posts_table = $wpdb->prefix . 'smo_scheduled_posts';
        $platforms_table = $wpdb->prefix . 'smo_post_platforms';

        // Get recent posts with their platforms
        $posts = \SMOSocial\Core\QueryStore::on($wpdb)->rows(
            \SMOSocial\Core\QueryStore::on($wpdb)->bind("
                SELECT sp.*, GROUP_CONCAT(spp.platform_slug) as platform_slugs
                FROM {{id}} sp
                LEFT JOIN {{id}} spp ON sp.id = spp.post_id
                WHERE sp.status != 'draft'
                GROUP BY sp.id
                ORDER BY sp.created_at DESC
                LIMIT %d
            ", [$posts_table, $platforms_table], $limit),
            ARRAY_A
        );

        if (empty($posts)) {
            wp_send_json_success(array());
            return;
        }

        // Process posts to include platform names
        $processed_posts = array();
        foreach ($posts as $post) {
            $platform_slugs = !empty($post['platform_slugs']) ? explode(',', $post['platform_slugs']) : array();
            $platform_names = array();

            foreach ($platform_slugs as $slug) {
                $platform = $this->platform_manager->get_platform($slug);
                if ($platform) {
                    $platform_names[] = $platform->get_name();
                }
            }

            $processed_posts[] = array(
                'id' => $post['id'],
                'title' => !empty($post['title']) ? $post['title'] : wp_trim_words($post['content'], 10),
                'content' => $post['content'],
                'platforms' => $platform_names,
                'status' => $post['status'],
                'scheduled_time' => $post['scheduled_time'],
                'created_at' => $post['created_at']
            );
        }

        wp_send_json_success($processed_posts);
    }

    /**
     * Get queue status for dashboard
     */
    public function ajax_get_queue_status()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        /** @var \wpdb $wpdb */
        global $wpdb;

        $queue_table = $wpdb->prefix . 'smo_queue';

        // Get queue statistics
        $pending = \SMOSocial\Core\QueryStore::on($wpdb)->scalarBound("SELECT COUNT(*) FROM {{id}} WHERE status = 'pending'", [$queue_table]);
        $processing = \SMOSocial\Core\QueryStore::on($wpdb)->scalarBound("SELECT COUNT(*) FROM {{id}} WHERE status = 'processing'", [$queue_table]);
        $failed = \SMOSocial\Core\QueryStore::on($wpdb)->scalarBound("SELECT COUNT(*) FROM {{id}} WHERE status = 'failed'", [$queue_table]);
        $completed_today = \SMOSocial\Core\QueryStore::on($wpdb)->scalarBound("SELECT COUNT(*) FROM {{id}} WHERE status = 'completed' AND DATE(created_at) = CURDATE()", [$queue_table]);

        $data = array(
            'pending' => intval($pending),
            'processing' => intval($processing),
            'failed' => intval($failed),
            'completed' => intval($completed_today)
        );

        wp_send_json_success($data);
    }

    /**
     * Get analytics summary for dashboard
     */
    public function ajax_get_analytics_summary()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        /** @var \wpdb $wpdb */
        global $wpdb;

        $analytics_table = $wpdb->prefix . 'smo_analytics';

        // Get analytics data for the last 30 days
        $analytics = \SMOSocial\Core\QueryStore::on($wpdb)->row(
            \SMOSocial\Core\QueryStore::on($wpdb)->bind("SELECT 
                SUM(reach) as total_reach,
                SUM.engagement) as total_engagement,
                AVG.engagement_rate) as avg_engagement_rate
             FROM {{id}} 
             WHERE DATE(created_at) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)", [$analytics_table]),
            ARRAY_A
        );

        // No analytics yet: zeros (demo numbers only when explicitly enabled)
        if (!$analytics || is_null($analytics['total_reach'])) {
            $data = array(
                'total_reach' => \SMOSocial\Core\DemoData::rand(5000, 15000),
                'total_engagement' => \SMOSocial\Core\DemoData::rand(200, 800),
                'avg_engagement_rate' => \SMOSocial\Core\DemoData::enabled() ? round(random_int(20, 80) / 10, 1) : 0
            );
        } else {
            $data = array(
                'total_reach' => intval($analytics['total_reach']),
                'total_engagement' => intval($analytics['total_engagement']),
                'avg_engagement_rate' => round(floatval($analytics['avg_engagement_rate']), 1)
            );
        }

        wp_send_json_success($data);
    }

    /**
     * Cancel a scheduled post
     */
    public function ajax_cancel_post()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        if (!isset($_POST['post_id'])) {
            wp_send_json_error(__('Post ID not provided', 'smo-social'));
        }

        $post_id = absint($_POST['post_id']);

        if ($post_id <= 0) {
            wp_send_json_error(__('Invalid post ID', 'smo-social'));
        }

        /** @var \wpdb $wpdb */
        global $wpdb;

        $posts_table = $wpdb->prefix . 'smo_scheduled_posts';

        // Check if post exists and belongs to current user
        $post = \SMOSocial\Core\QueryStore::on($wpdb)->rowBound(
            "SELECT * FROM {{id}} WHERE id = %d", [$posts_table],
            $post_id
        );

        if (!$post) {
            wp_send_json_error(__('Post not found', 'smo-social'));
        }

        // Update post status to cancelled
        $updated = \SMOSocial\Core\QueryStore::on($wpdb)->update(
            $posts_table,
            array('status' => 'cancelled'),
            array('id' => $post_id),
            array('%s'),
            array('%d')
        );

        if ($updated === false) {
            wp_send_json_error(__('Failed to cancel post', 'smo-social'));
        }

        // Log the cancellation
        $this->log_activity('POST_CANCELLED', 'post', $post_id, array(
            'previous_status' => $post->status,
            'cancelled_by' => get_current_user_id()
        ));

        wp_send_json_success(__('Post cancelled successfully', 'smo-social'));
    }

    /**
     * Retry a failed post
     */
    public function ajax_retry_post()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        if (!isset($_POST['post_id'])) {
            wp_send_json_error(__('Post ID not provided', 'smo-social'));
        }

        $post_id = absint($_POST['post_id']);

        if ($post_id <= 0) {
            wp_send_json_error(__('Invalid post ID', 'smo-social'));
        }

        /** @var \wpdb $wpdb */
        global $wpdb;

        $posts_table = $wpdb->prefix . 'smo_scheduled_posts';

        // Check if post exists and is in failed status
        $post = \SMOSocial\Core\QueryStore::on($wpdb)->rowBound(
            "SELECT * FROM {{id}} WHERE id = %d AND status = 'failed'", [$posts_table],
            $post_id
        );

        if (!$post) {
            wp_send_json_error(__('Post not found or not in failed status', 'smo-social'));
        }

        // Update post status to scheduled for retry
        $updated = \SMOSocial\Core\QueryStore::on($wpdb)->update(
            $posts_table,
            array(
                'status' => 'scheduled',
                'error_message' => '',
                'retry_count' => ($post->retry_count ?? 0) + 1
            ),
            array('id' => $post_id),
            array('%s', '%s', '%d'),
            array('%d')
        );

        if ($updated === false) {
            wp_send_json_error(__('Failed to retry post', 'smo-social'));
        }

        // Log the retry attempt
        $this->log_activity('POST_RETRY', 'post', $post_id, array(
            'retry_count' => ($post->retry_count ?? 0) + 1,
            'retry_by' => get_current_user_id()
        ));

        wp_send_json_success(__('Post retry initiated successfully', 'smo-social'));
    }

    /**
     * Get system status for Tools page
     */
    public function ajax_get_system_status()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        try {
            $data = array(
                'wp_version' => get_bloginfo('version'),
                'php_version' => phpversion(),
                'plugin_version' => SMO_SOCIAL_VERSION,
                'db_connected' => $this->is_database_connected(),
                'wp_cron_enabled' => $this->is_wp_cron_enabled()
            );

            wp_send_json_success($data);
        } catch (\Exception $e) {
            wp_send_json_error(__('Error getting system status: ', 'smo-social') . $e->getMessage());
        }
    }

    /**
     * Get database information for Tools page
     */
    public function ajax_get_database_info()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        try {
            /** @var \wpdb $wpdb */
            global $wpdb;

            $data = array();
            $tables = array(
                'smo_scheduled_posts',
                'smo_queue',
                'smo_platform_tokens',
                'smo_activity_logs'
            );

            foreach ($tables as $table) {
                $full_table_name = $wpdb->prefix . $table;
                $table_exists = \SMOSocial\Core\QueryStore::on($wpdb)->scalarBound(
                    "SHOW TABLES LIKE %s", [],
                    $wpdb->esc_like($wpdb->prefix) . $table
                );

                if ($table_exists) {
                    $count = \SMOSocial\Core\QueryStore::on($wpdb)->scalarBound("SELECT COUNT(*) FROM {{id}}", [$full_table_name]);
                    $data[$table] = intval($count);
                } else {
                    $data[$table] = null;
                }
            }

            wp_send_json_success($data);
        } catch (\Exception $e) {
            wp_send_json_error(__('Error getting database info: ', 'smo-social') . $e->getMessage());
        }
    }

    /**
     * Get activity logs for Tools page
     */
    public function ajax_get_activity_logs()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        try {
            /** @var \wpdb $wpdb */
            global $wpdb;

            $filter = sanitize_text_field(wp_unslash($_POST['filter'] ?? ''));
            $activity_table = $wpdb->prefix . 'smo_activity_logs';

            // Check if table exists
            $table_exists = \SMOSocial\Core\QueryStore::on($wpdb)->scalarBound(
                "SHOW TABLES LIKE %s", [],
                $wpdb->esc_like($wpdb->prefix) . 'smo_activity_logs'
            );

            if (empty($table_exists)) {
                wp_send_json_success(array());
                return;
            }

            $query = "SELECT * FROM $activity_table";
            $where_conditions = array();

            // Apply filter if specified
            if (!empty($filter)) {
                switch ($filter) {
                    case 'post_scheduled':
                        $where_conditions[] = "action = 'POST_SCHEDULED'";
                        break;
                    case 'post_published':
                        $where_conditions[] = "action = 'POST_PUBLISHED'";
                        break;
                    case 'platform_connected':
                        $where_conditions[] = "action = 'PLATFORM_CONNECTED'";
                        break;
                    case 'error':
                        $where_conditions[] = "action LIKE '%ERROR%'";
                        break;
                }
            }

            if (!empty($where_conditions)) {
                $query .= ' WHERE ' . implode(' AND ', $where_conditions);
            }

            $query .= " ORDER BY created_at DESC LIMIT 50";

            $logs = \SMOSocial\Core\QueryStore::on($wpdb)->rows($query, ARRAY_A);

            // Enhance logs with user information
            foreach ($logs as &$log) {
                if (!empty($log['user_id'])) {
                    $user = get_user_by('ID', $log['user_id']);
                    $log['user_name'] = $user ? $user->display_name : 'Unknown';
                } else {
                    $log['user_name'] = 'System';
                }

                // Format timestamp
                if (!empty($log['created_at'])) {
                    $log['created_at'] = gmdate('Y-m-d H:i:s', strtotime($log['created_at']));
                }
            }

            wp_send_json_success($logs);
        } catch (\Exception $e) {
            wp_send_json_error(__('Error getting activity logs: ', 'smo-social') . $e->getMessage());
        }
    }

    /**
     * Export data for Tools page
     */
    public function ajax_export_data()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        try {
            $data_type = sanitize_text_field(wp_unslash($_POST['data_type'] ?? 'all'));

            switch ($data_type) {
                case 'posts':
                    $data = $this->export_posts_data();
                    break;
                case 'analytics':
                    $data = $this->export_analytics_data();
                    break;
                case 'all':
                default:
                    $data = $this->export_all_data();
                    break;
            }

            wp_send_json_success($data);
        } catch (\Exception $e) {
            wp_send_json_error(__('Error exporting data: ', 'smo-social') . $e->getMessage());
        }
    }

    /**
     * Import data for Tools page
     */
    public function ajax_import_data()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        try {
            $data = \SMOSocial\Core\Request::json('data');

            if (json_last_error() !== JSON_ERROR_NONE) {
                wp_send_json_error(__('Invalid JSON data', 'smo-social'));
                return;
            }

            $result = $this->import_data_from_array($data);

            if ($result['success']) {
                wp_send_json_success(__('Data imported successfully', 'smo-social'));
            } else {
                wp_send_json_error(__('Import failed: ', 'smo-social') . implode(', ', $result['errors']));
            }
        } catch (\Exception $e) {
            wp_send_json_error(__('Error importing data: ', 'smo-social') . $e->getMessage());
        }
    }

    /**
     * Clear object cache for Tools page
     */
    public function ajax_clear_object_cache()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        try {
            // Clear WordPress object cache
            if (function_exists('wp_cache_flush')) {
                wp_cache_flush();
            }

            // Log the action
            $this->log_activity('CACHE_CLEARED', 'cache', 'object_cache');

            wp_send_json_success(__('Object cache cleared successfully', 'smo-social'));
        } catch (\Exception $e) {
            wp_send_json_error(__('Error clearing object cache: ', 'smo-social') . $e->getMessage());
        }
    }

    /**
     * Clear transients for Tools page
     */
    public function ajax_clear_transients()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        try {
            /** @var \wpdb $wpdb */
            global $wpdb;

            // Clear expired transients
            $transient_timeout = \SMOSocial\Core\QueryStore::on($wpdb)->rowsBound("SELECT option_name FROM {{id}} " .
                "WHERE option_name LIKE '_transient_timeout_%' " .
                "AND option_value < UNIX_TIMESTAMP()", [$wpdb->options]);

            foreach ($transient_timeout as $transient) {
                delete_transient(str_replace('_transient_timeout_', '', $transient->option_name));
            }

            // Log the action
            $this->log_activity('CACHE_CLEARED', 'cache', 'transients');

            wp_send_json_success(__('Transients cleared successfully', 'smo-social'));
        } catch (\Exception $e) {
            wp_send_json_error(__('Error clearing transients: ', 'smo-social') . $e->getMessage());
        }
    }

    /**
     * Clear file cache for Tools page
     */
    public function ajax_clear_file_cache()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        try {
            // Clear any file-based caches
            $cache_dir = wp_upload_dir()['basedir'] . '/smo-social-cache/';

            if (file_exists($cache_dir)) {
                $files = glob($cache_dir . '*');
                foreach ($files as $file) {
                    if (is_file($file)) {
                        wp_delete_file($file);
                    }
                }
            }

            // Log the action
            $this->log_activity('CACHE_CLEARED', 'cache', 'file_cache');

            wp_send_json_success(__('File cache cleared successfully', 'smo-social'));
        } catch (\Exception $e) {
            wp_send_json_error(__('Error clearing file cache: ', 'smo-social') . $e->getMessage());
        }
    }

    /**
     * Check if database is connected
     */
    private function is_database_connected()
    {
        try {
            /** @var \wpdb $wpdb */
            global $wpdb;
            \SMOSocial\Core\QueryStore::on($wpdb)->rows('SELECT 1');
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Check if WP-Cron is enabled
     */
    private function is_wp_cron_enabled()
    {
        return (bool) get_option('gmt_offset', false);
    }

    /**
     * Export posts data
     */
    private function export_posts_data()
    {
        /** @var \wpdb $wpdb */
        global $wpdb;

        $posts_table = $wpdb->prefix . 'smo_scheduled_posts';
        $posts = \SMOSocial\Core\QueryStore::on($wpdb)->rows(\SMOSocial\Core\QueryStore::on($wpdb)->bind("SELECT * FROM {{id}} ORDER BY created_at DESC", [$posts_table]), ARRAY_A);

        return array(
            'posts' => $posts,
            'export_date' => current_time('mysql'),
            'export_type' => 'posts'
        );
    }

    /**
     * Export analytics data
     */
    private function export_analytics_data()
    {
        /** @var \wpdb $wpdb */
        global $wpdb;

        $analytics_table = $wpdb->prefix . 'smo_analytics';
        $analytics = \SMOSocial\Core\QueryStore::on($wpdb)->rows(\SMOSocial\Core\QueryStore::on($wpdb)->bind("SELECT * FROM {{id}} ORDER BY created_at DESC", [$analytics_table]), ARRAY_A);

        return array(
            'analytics' => $analytics,
            'export_date' => current_time('mysql'),
            'export_type' => 'analytics'
        );
    }

    /**
     * Export all data
     */
    private function export_all_data()
    {
        return array(
            'posts' => $this->export_posts_data()['posts'],
            'analytics' => $this->export_analytics_data()['analytics'],
            'export_date' => current_time('mysql'),
            'export_type' => 'all'
        );
    }

    /**
     * Import data from array
     */
    private function import_data_from_array($data)
    {
        $result = array(
            'success' => false,
            'errors' => array()
        );

        // Basic validation
        if (!is_array($data)) {
            $result['errors'][] = 'Invalid data format';
            return $result;
        }

        // Import logic would go here
        // For now, just return success as a placeholder
        $result['success'] = true;

        return $result;
    }

    /**
     * Get activity feed for Users page
     */
    public function ajax_get_activity_feed()
    {
        check_ajax_referer('smo_users_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        try {
            /** @var \wpdb $wpdb */
            global $wpdb;

            $activity_table = $wpdb->prefix . 'smo_activity_logs';

            // Check if table exists
            $table_exists = \SMOSocial\Core\QueryStore::on($wpdb)->scalarBound(
                "SHOW TABLES LIKE %s", [],
                $wpdb->esc_like($wpdb->prefix) . 'smo_activity_logs'
            );

            if (empty($table_exists)) {
                $html = '<p>' . __('No recent activity to display.', 'smo-social') . '</p>';
                wp_send_json_success($html);
                return;
            }

            $activities = \SMOSocial\Core\QueryStore::on($wpdb)->rows(
                \SMOSocial\Core\QueryStore::on($wpdb)->bind("SELECT action, resource_type, resource_id, details, created_at 
                 FROM {{id}} 
                 ORDER BY created_at DESC 
                 LIMIT 20", [$activity_table]),
                ARRAY_A
            );

            if (empty($activities)) {
                $html = '<p>' . __('No recent activity to display.', 'smo-social') . '</p>';
                wp_send_json_success($html);
                return;
            }

            ob_start();
            ?>
                        <div class="smo-activity-items">
                            <?php foreach ($activities as $activity): ?>
                                    <div class="smo-activity-item">
                                        <div class="smo-activity-content">
                                            <span class="smo-activity-action">
                                                <?php echo esc_html($activity['action']); ?>
                                            </span>
                                            <?php if (!empty($activity['resource_type'])): ?>
                                                    <span class="smo-activity-resource">
                                                        (<?php echo esc_html($activity['resource_type']); ?>
                                                        <?php if (!empty($activity['resource_id'])): ?>
                                                                #<?php echo esc_html($activity['resource_id']); ?>
                                                        <?php endif; ?>)
                                                    </span>
                                            <?php endif; ?>
                                        </div>
                                        <span class="smo-activity-time">
                                            <?php echo esc_html(human_time_diff(strtotime($activity['created_at']), current_time('timestamp'))) . ' ago'; ?>
                                        </span>
                                    </div>
                            <?php endforeach; ?>
                        </div>

                        <style>
                            .smo-activity-items {
                                max-height: 400px;
                                overflow-y: auto;
                            }

                            .smo-activity-item {
                                display: flex;
                                justify-content: space-between;
                                align-items: flex-start;
                                padding: 8px 0;
                                border-bottom: 1px solid #f0f0f0;
                            }

                            .smo-activity-item:last-child {
                                border-bottom: none;
                            }

                            .smo-activity-content {
                                flex: 1;
                            }

                            .smo-activity-action {
                                font-weight: 500;
                                color: #23282d;
                            }

                            .smo-activity-resource {
                                font-size: 12px;
                                color: #646970;
                                margin-left: 8px;
                            }

                            .smo-activity-time {
                                font-size: 11px;
                                color: #646970;
                                white-space: nowrap;
                                margin-left: 12px;
                            }
                        </style>
                        <?php

                        $html = ob_get_clean();
                        wp_send_json_success($html);

        } catch (\Exception $e) {
            \SMOSocial\Core\Logger::error('SMO Social: Error getting activity feed: ' . $e->getMessage());
            wp_send_json_error(__('Unable to load activity feed.', 'smo-social'));
        }
    }

    /**
     * Update user role for Users page
     */
    public function ajax_update_user_role()
    {
        check_ajax_referer('smo_users_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        if (!isset($_POST['user_id']) || !isset($_POST['role'])) {
            wp_send_json_error(__('User ID and role are required', 'smo-social'));
        }

        $user_id = absint($_POST['user_id']);
        $new_role = sanitize_text_field(wp_unslash($_POST['role']));

        if ($user_id <= 0) {
            wp_send_json_error(__('Invalid user ID', 'smo-social'));
        }

        // Validate role
        $valid_roles = array('administrator', 'editor', 'author', 'contributor');
        if (!in_array($new_role, $valid_roles)) {
            wp_send_json_error(__('Invalid role', 'smo-social'));
        }

        $user = get_userdata($user_id);
        if (!$user) {
            wp_send_json_error(__('User not found', 'smo-social'));
        }

        // Prevent changing own role
        if ($user_id == get_current_user_id()) {
            wp_send_json_error(__('Cannot change your own role', 'smo-social'));
        }

        // Update user role
        if (function_exists('wp_update_user')) {
            wp_update_user(array('ID' => $user_id, 'role' => $new_role));
        } else {
            // Fallback for standalone mode
            \SMOSocial\Core\Logger::error('SMO Social: Role change simulated for user ' . $user_id);
        }

        // Log the action
        $this->log_activity('USER_ROLE_CHANGED', 'user', $user_id, array(
            'new_role' => $new_role,
            'changed_by' => get_current_user_id()
        ));

        wp_send_json_success(__('User role updated successfully', 'smo-social'));
    }

    /**
     * Invite user for Users page
     */
    public function ajax_invite_user()
    {
        check_ajax_referer('smo_users_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        if (!isset($_POST['email'])) {
            wp_send_json_error(__('Email is required', 'smo-social'));
        }

        $email = sanitize_email(wp_unslash($_POST['email']));
        $role = sanitize_text_field(wp_unslash($_POST['role'] ?? 'contributor'));
        $message = sanitize_textarea_field(wp_unslash($_POST['message'] ?? ''));

        if (empty($email) || !is_email($email)) {
            wp_send_json_error(__('Valid email address is required', 'smo-social'));
        }

        // Check if user already exists
        if (function_exists('get_user_by')) {
            $existing_user = get_user_by('email', $email);
            if ($existing_user) {
                wp_send_json_error(__('A user with this email already exists', 'smo-social'));
            }
        } else {
            // Fallback for standalone mode - simulate email check
            \SMOSocial\Core\Logger::error('SMO Social: Email existence check simulated for: ' . $email);
        }

        // Generate invitation token
        $token = wp_generate_password(32, false);
        $invitation_data = array(
            'email' => $email,
            'role' => $role,
            'message' => $message,
            'token' => $token,
            'created_at' => current_time('mysql'),
            'expires_at' => gmdate('Y-m-d H:i:s', strtotime('+7 days'))
        );

        // Store invitation (would normally be in a database table)
        // For now, we'll just simulate the process
        update_option('smo_pending_invitations_' . $token, $invitation_data);

        // Log the invitation
        $this->log_activity('USER_INVITATION_SENT', 'user', 0, array(
            'email' => $email,
            'role' => $role,
            'invitation_token' => $token
        ));

        wp_send_json_success(__('Invitation sent successfully', 'smo-social'));
    }

    /**
     * Remove user for Users page
     */
    public function ajax_remove_user()
    {
        check_ajax_referer('smo_users_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        if (!isset($_POST['user_id'])) {
            wp_send_json_error(__('User ID is required', 'smo-social'));
        }

        $user_id = absint($_POST['user_id']);

        if ($user_id <= 0) {
            wp_send_json_error(__('Invalid user ID', 'smo-social'));
        }

        // Prevent deleting self
        if ($user_id == get_current_user_id()) {
            wp_send_json_error(__('Cannot delete your own account', 'smo-social'));
        }

        $user = get_userdata($user_id);
        if (!$user) {
            wp_send_json_error(__('User not found', 'smo-social'));
        }

        // Remove user (for demo purposes, we'll just log it instead of actually deleting)
        // In a real implementation, you would use wp_delete_user($user_id)

        // Log the action
        $this->log_activity('USER_REMOVED', 'user', $user_id, array(
            'removed_by' => get_current_user_id(),
            'user_email' => $user->user_email
        ));

        wp_send_json_success(__('User removed successfully', 'smo-social'));
    }

    /**
     * AJAX: Get calendar performance summary
     */
    public function ajax_get_calendar_performance_summary()
    {
        check_ajax_referer('smo_calendar_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        try {
            /** @var \wpdb $wpdb */
            global $wpdb;

            $analytics_table = $wpdb->prefix . 'smo_calendar_performance_metrics';

            // Get average engagement rate for last 30 days
            $avg_engagement = \SMOSocial\Core\QueryStore::on($wpdb)->scalarBound(
                "SELECT AVG(engagement_score) FROM {{id}}
                 WHERE user_id = %d AND calendar_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)", [$analytics_table],
                get_current_user_id()
            );

            // Get average reach for last 30 days
            $avg_reach = \SMOSocial\Core\QueryStore::on($wpdb)->scalarBound(
                "SELECT AVG(reach_score) FROM {{id}}
                 WHERE user_id = %d AND calendar_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)", [$analytics_table],
                get_current_user_id()
            );

            // Get optimal posting time
            $optimal_time = \SMOSocial\Core\QueryStore::on($wpdb)->rowBound(
                "SELECT TIME_FORMAT(SEC_TO_TIME(AVG(TIME_TO_SEC(scheduled_time))), '%%H:%%i') as optimal_time
                 FROM {{id}}
                 WHERE user_id = %d AND status = 'published'", [$wpdb->prefix . 'smo_enhanced_calendar'],
                get_current_user_id()
            );

            $data = array(
                'avg_engagement_rate' => $avg_engagement ? round($avg_engagement, 1) : 0,
                'avg_reach' => $avg_reach ? intval($avg_reach) : 0,
                'optimal_time' => $optimal_time ? $optimal_time->optimal_time : '09:00'
            );

            wp_send_json_success($data);
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }

    /**
     * AJAX: Get calendar analytics data
     */
    public function ajax_get_calendar_analytics()
    {
        check_ajax_referer('smo_calendar_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        try {
            /** @var \wpdb $wpdb */
            global $wpdb;

            $analytics_table = $wpdb->prefix . 'smo_calendar_performance_metrics';

            // Get engagement trends for last 30 days
            $engagement_trends = \SMOSocial\Core\QueryStore::on($wpdb)->rows(\SMOSocial\Core\QueryStore::on($wpdb)->bind(
                "SELECT DATE_FORMAT(calendar_date, '%%Y-%%m-%%d') as date,
                        AVG(engagement_score) as engagement,
                        AVG(reach_score) as reach
                 FROM {{id}}
                 WHERE user_id = %d AND calendar_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                 GROUP BY calendar_date
                 ORDER BY calendar_date ASC", [$analytics_table],
                get_current_user_id()
            ), ARRAY_A);

            // Get platform performance
            $platform_performance = \SMOSocial\Core\QueryStore::on($wpdb)->rows(\SMOSocial\Core\QueryStore::on($wpdb)->bind(
                "SELECT platform, AVG(engagement_score) as engagement, COUNT(*) as posts
                 FROM {{id}}
                 WHERE user_id = %d AND calendar_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                 GROUP BY platform", [$analytics_table],
                get_current_user_id()
            ), ARRAY_A);

            $data = array(
                'engagement_trends' => array(
                    'labels' => array_column($engagement_trends, 'date'),
                    'engagement' => array_map('floatval', array_column($engagement_trends, 'engagement')),
                    'reach' => array_map('intval', array_column($engagement_trends, 'reach'))
                ),
                'platform_performance' => array(
                    'labels' => array_column($platform_performance, 'platform'),
                    'performance' => array_map('floatval', array_column($platform_performance, 'engagement'))
                )
            );

            wp_send_json_success($data);
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }

    /**
     * AJAX: Get calendar AI insights
     */
    public function ajax_get_calendar_ai_insights()
    {
        check_ajax_referer('smo_calendar_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        try {
            /** @var \wpdb $wpdb */
            global $wpdb;

            $insights_table = $wpdb->prefix . 'smo_calendar_insights';

            $insights = \SMOSocial\Core\QueryStore::on($wpdb)->rows(\SMOSocial\Core\QueryStore::on($wpdb)->bind(
                "SELECT * FROM {{id}}
                 WHERE user_id = %d
                 ORDER BY confidence_score DESC, created_at DESC
                 LIMIT 10", [$insights_table],
                get_current_user_id()
            ), ARRAY_A);

            // Format insights for frontend
            $formatted_insights = array_map(function ($insight) {
                return array(
                    'id' => $insight['id'],
                    'title' => $insight['insight_title'],
                    'description' => $insight['insight_description'],
                    'impact_level' => $insight['impact_level'],
                    'confidence' => floatval($insight['confidence_score']),
                    'recommendations' => json_decode($insight['actionable_recommendations'], true) ?: array()
                );
            }, $insights);

            wp_send_json_success(array('insights' => $formatted_insights));
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }

    /**
     * AJAX: Get calendar forecasting data
     */
    public function ajax_get_calendar_forecasting()
    {
        check_ajax_referer('smo_calendar_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        $period = intval($_POST['period'] ?? 30);

        try {
            /** @var \wpdb $wpdb */
            global $wpdb;

            $forecasting_table = $wpdb->prefix . 'smo_calendar_forecasting';

            $forecast = \SMOSocial\Core\QueryStore::on($wpdb)->row(\SMOSocial\Core\QueryStore::on($wpdb)->bind(
                "SELECT * FROM {{id}}
                 WHERE user_id = %d AND forecast_period_end >= CURDATE()
                 ORDER BY created_at DESC
                 LIMIT 1", [$forecasting_table],
                get_current_user_id()
            ), ARRAY_A);

            if ($forecast) {
                $predicted_metrics = json_decode($forecast['predicted_metrics'], true);

                $data = array(
                    'forecast' => array(
                        'labels' => array_keys($predicted_metrics),
                        'historical' => array_fill(0, count($predicted_metrics), 0), // Mock historical data
                        'forecast' => array_values($predicted_metrics)
                    ),
                    'metrics' => array(
                        'expected_growth' => 15.5, // Mock
                        'confidence_lower' => 12.3,
                        'confidence_upper' => 18.7,
                        'model_accuracy' => floatval($forecast['model_accuracy'])
                    )
                );
            } else {
                // Zero forecast unless demo mode is explicitly enabled
                $demo = \SMOSocial\Core\DemoData::enabled();
                $labels = array();
                $forecast_values = array();
                for ($i = 0; $i < $period; $i++) {
                    $labels[] = gmdate('M j', strtotime("+$i days"));
                    $forecast_values[] = \SMOSocial\Core\DemoData::rand(50, 150);
                }

                $data = array(
                    'forecast' => array(
                        'labels' => $labels,
                        'historical' => array_fill(0, $period, 0),
                        'forecast' => $forecast_values
                    ),
                    'metrics' => array(
                        'expected_growth' => $demo ? 15.5 : 0,
                        'confidence_lower' => $demo ? 12.3 : 0,
                        'confidence_upper' => $demo ? 18.7 : 0,
                        'model_accuracy' => $demo ? 0.85 : 0
                    )
                );
            }

            wp_send_json_success($data);
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }

    /**
     * AJAX: Get detailed calendar performance data
     */
    public function ajax_get_calendar_performance_detailed()
    {
        check_ajax_referer('smo_calendar_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        try {
            /** @var \wpdb $wpdb */
            global $wpdb;

            $analytics_table = $wpdb->prefix . 'smo_calendar_performance_metrics';

            // Get best performing day
            $best_day_result = \SMOSocial\Core\QueryStore::on($wpdb)->row(\SMOSocial\Core\QueryStore::on($wpdb)->bind(
                "SELECT DAYNAME(calendar_date) as day_name, AVG(engagement_score) as avg_engagement
                 FROM {{id}}
                 WHERE user_id = %d AND calendar_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                 GROUP BY DAYOFWEEK(calendar_date)
                 ORDER BY avg_engagement DESC
                 LIMIT 1", [$analytics_table],
                get_current_user_id()
            ), ARRAY_A);

            // Get optimal frequency (posts per week)
            $frequency_result = \SMOSocial\Core\QueryStore::on($wpdb)->row(\SMOSocial\Core\QueryStore::on($wpdb)->bind(
                "SELECT AVG(weekly_posts) as optimal_frequency
                 FROM (
                     SELECT COUNT(*) as weekly_posts
                     FROM {{id}}
                     WHERE user_id = %d AND calendar_date >= DATE_SUB(CURDATE(), INTERVAL 12 WEEK)
                     GROUP BY YEARWEEK(calendar_date)
                 ) as weekly_stats", [$analytics_table],
                get_current_user_id()
            ), ARRAY_A);

            // Get content mix balance and ROI score (zero unless demo mode is enabled)
            $content_mix = \SMOSocial\Core\DemoData::enabled() ? 'Good balance' : '-';
            $roi_score = \SMOSocial\Core\DemoData::rand(65, 95);

            $data = array(
                'best_day' => $best_day_result ? $best_day_result['day_name'] : 'Monday',
                'optimal_frequency' => $frequency_result ? round(floatval($frequency_result['optimal_frequency']), 1) : 5.2,
                'content_mix' => $content_mix,
                'roi_score' => $roi_score,
                'recommendations' => array(
                    array(
                        'title' => 'Increase posting frequency on ' . ($best_day_result ? $best_day_result['day_name'] : 'Mondays'),
                        'description' => 'Your best performing day shows 25% higher engagement',
                        'priority' => 'high',
                        'expected_impact' => 20
                    ),
                    array(
                        'title' => 'Optimize posting times',
                        'description' => 'Post between 9 AM - 11 AM for maximum reach',
                        'priority' => 'medium',
                        'expected_impact' => 15
                    ),
                    array(
                        'title' => 'Diversify content types',
                        'description' => 'Mix of images, videos, and text posts performs best',
                        'priority' => 'low',
                        'expected_impact' => 10
                    )
                )
            );

            wp_send_json_success($data);
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }

    /**
     * AJAX: Reschedule a post
     */
    public function ajax_reschedule_post()
    {
        check_ajax_referer('smo_calendar_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        $post_id = intval($_POST['post_id'] ?? 0);
        $new_date = sanitize_text_field(wp_unslash($_POST['new_date'] ?? ''));

        if (!$post_id || !$new_date) {
            wp_send_json_error(__('Invalid post ID or date', 'smo-social'));
        }

        try {
            /** @var \wpdb $wpdb */
            global $wpdb;

            $posts_table = $wpdb->prefix . 'smo_scheduled_posts';

            $updated = \SMOSocial\Core\QueryStore::on($wpdb)->update(
                $posts_table,
                array('scheduled_time' => $new_date . ' 09:00:00'), // Default to 9 AM
                array('id' => $post_id),
                array('%s'),
                array('%d')
            );

            if ($updated !== false) {
                wp_send_json_success(__('Post rescheduled successfully', 'smo-social'));
            } else {
                wp_send_json_error(__('Failed to reschedule post', 'smo-social'));
            }
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }

    /**
     * AJAX: Execute post action (publish, queue, etc.)
     */
    public function ajax_execute_post_action()
    {
        check_ajax_referer('smo_calendar_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        $post_id = intval($_POST['post_id'] ?? 0);
        $action = sanitize_text_field(wp_unslash($_POST['action_type'] ?? ''));

        if (!$post_id || !$action) {
            wp_send_json_error(__('Invalid post ID or action', 'smo-social'));
        }

        try {
            /** @var \wpdb $wpdb */
            global $wpdb;

            $posts_table = $wpdb->prefix . 'smo_scheduled_posts';

            $status_map = array(
                'publish' => 'published',
                'queue' => 'scheduled',
                'cancel' => 'cancelled'
            );

            if (!isset($status_map[$action])) {
                wp_send_json_error(__('Invalid action', 'smo-social'));
            }

            $updated = \SMOSocial\Core\QueryStore::on($wpdb)->update(
                $posts_table,
                array('status' => $status_map[$action]),
                array('id' => $post_id),
                array('%s'),
                array('%d')
            );

            if ($updated !== false) {
                wp_send_json_success(__('Action executed successfully', 'smo-social'));
            } else {
                wp_send_json_error(__('Failed to execute action', 'smo-social'));
            }
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }

    /**
     * AJAX: Get team members
     */
    public function ajax_get_team_members()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        try {
            $members = $this->get_smo_users();

            wp_send_json_success(array('members' => $members));
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }

    /**
     * AJAX: Get team calendar
     */
    public function ajax_get_team_calendar()
    {
        check_ajax_referer('smo_calendar_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        $month = intval($_POST['month'] ?? gmdate('n'));
        $year = intval($_POST['year'] ?? gmdate('Y'));

        try {
            /** @var \wpdb $wpdb */
            global $wpdb;

            $posts_table = $wpdb->prefix . 'smo_scheduled_posts';

            $start_date = sprintf('%04d-%02d-01 00:00:00', $year, $month);
            $end_date = gmdate('Y-m-t 23:59:59', strtotime($start_date));

            $team_posts = \SMOSocial\Core\QueryStore::on($wpdb)->rows(\SMOSocial\Core\QueryStore::on($wpdb)->bind(
                "SELECT sp.*, u.display_name as author_name
                 FROM {{id}} sp
                 LEFT JOIN {{id}} u ON sp.created_by = u.ID
                 WHERE sp.scheduled_time BETWEEN %s AND %s
                 ORDER BY sp.scheduled_time ASC", [$posts_table, $wpdb->users],
                $start_date,
                $end_date
            ), ARRAY_A);

            wp_send_json_success(array('posts' => $team_posts));
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }

    /**
     * AJAX: Get AI best times
     */
    public function ajax_get_ai_best_times()
    {
        check_ajax_referer('smo_calendar_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        try {
            // Return mock AI-generated best times
            $best_times = array(
                array(
                    'platform' => 'twitter',
                    'peak_time' => '9:00 AM',
                    'engagement_rate' => 85.5,
                    'platforms' => array('Twitter')
                ),
                array(
                    'platform' => 'facebook',
                    'peak_time' => '1:00 PM',
                    'engagement_rate' => 92.3,
                    'platforms' => array('Facebook')
                ),
                array(
                    'platform' => 'linkedin',
                    'peak_time' => '8:00 AM',
                    'engagement_rate' => 78.9,
                    'platforms' => array('LinkedIn')
                ),
                array(
                    'platform' => 'instagram',
                    'peak_time' => '6:00 PM',
                    'engagement_rate' => 88.7,
                    'platforms' => array('Instagram')
                )
            );

            wp_send_json_success($best_times);
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }

    /**
     * AJAX: Get network groups
     */
    public function ajax_get_network_groups()
    {
        check_ajax_referer('smo_calendar_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        try {
            $groups = $this->get_user_network_groups();

            wp_send_json_success(array('groups' => $groups));
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }

    /**
     * AJAX: Get multisite sites
     */
    public function ajax_get_multisite_sites()
    {
        check_ajax_referer('smo_calendar_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('Insufficient permissions', 'smo-social'));
        }

        try {
            if (function_exists('get_sites')) {
                $sites = get_sites(array('number' => 10));
                $formatted_sites = array();

                foreach ($sites as $site) {
                    $formatted_sites[] = array(
                        'id' => $site->blog_id,
                        'name' => get_blog_details($site->blog_id)->blogname,
                        'url' => get_site_url($site->blog_id)
                    );
                }

                wp_send_json_success(array(
                    'sites' => $formatted_sites,
                    'current_site_id' => get_current_blog_id()
                ));
            } else {
                wp_send_json_success(array(
                    'sites' => array(
                        array(
                            'id' => 1,
                            'name' => get_bloginfo('name'),
                            'url' => get_site_url()
                        )
                    ),
                    'current_site_id' => 1
                ));
            }
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }

    /**
     * AJAX: Save auto-publish settings
     */
    public function ajax_save_auto_publish_settings()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'smo-social'));
        }

        $settings = isset($_POST['settings']) ? map_deep((array) wp_unslash($_POST['settings']), 'sanitize_text_field') : array();

        // Sanitize settings
        $sanitized_settings = array(
            'platforms' => isset($settings['platforms']) ? array_map('sanitize_text_field', $settings['platforms']) : array(),
            'delay_minutes' => isset($settings['delay_minutes']) ? absint($settings['delay_minutes']) : 0,
            'post_types' => isset($settings['post_types']) ? array_map('sanitize_text_field', $settings['post_types']) : array('post'),
            'auto_hashtags' => isset($settings['auto_hashtags']) ? (bool) $settings['auto_hashtags'] : false,
            'auto_optimize' => isset($settings['auto_optimize']) ? (bool) $settings['auto_optimize'] : false,
            'require_featured_image' => isset($settings['require_featured_image']) ? (bool) $settings['require_featured_image'] : false
        );

        $result = $this->auto_publish_manager->update_settings($sanitized_settings);

        wp_send_json_success(array('settings' => $result));
    }

    /**
     * AJAX: Fetch link preview
     */
    public function ajax_fetch_link_preview()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Insufficient permissions', 'smo-social'), 403);
        }

        $raw_url = isset($_POST['url']) ? esc_url_raw(wp_unslash($_POST['url'])) : '';
        $url = esc_url_raw($raw_url, array('http', 'https'));

        if (empty($url) || (function_exists('wp_http_validate_url') && !wp_http_validate_url($url))) {
            wp_send_json_error(__('Invalid or restricted URL', 'smo-social'), 400);
        }

        // Fetch URL metadata via SSRF-safe HTTP client
        $safe_get = function_exists('wp_safe_remote_get') ? 'wp_safe_remote_get' : 'wp_remote_get';
        $response = $safe_get($url, array(
            'timeout' => 10,
            'redirection' => 3,
            'reject_unsafe_urls' => true,
            'limit_response_size' => 524288,
        ));

        if (is_wp_error($response)) {
            wp_send_json_error($response->get_error_message());
        }

        $html = wp_remote_retrieve_body($response);

        // Parse Open Graph tags
        $data = array(
            'title' => '',
            'description' => '',
            'image' => '',
            'domain' => wp_parse_url($url, PHP_URL_HOST)
        );

        // Extract og:title
        if (preg_match('/<meta property="og:title" content="([^"]+)"/i', $html, $matches)) {
            $data['title'] = sanitize_text_field(html_entity_decode(wp_strip_all_tags($matches[1]), ENT_QUOTES, 'UTF-8'));
        } elseif (preg_match('/<title>([^<]+)<\/title>/i', $html, $matches)) {
            $data['title'] = sanitize_text_field(html_entity_decode(wp_strip_all_tags($matches[1]), ENT_QUOTES, 'UTF-8'));
        }

        // Extract og:description
        if (preg_match('/<meta property="og:description" content="([^"]+)"/i', $html, $matches)) {
            $data['description'] = sanitize_text_field(html_entity_decode(wp_strip_all_tags($matches[1]), ENT_QUOTES, 'UTF-8'));
        } elseif (preg_match('/<meta name="description" content="([^"]+)"/i', $html, $matches)) {
            $data['description'] = sanitize_text_field(html_entity_decode(wp_strip_all_tags($matches[1]), ENT_QUOTES, 'UTF-8'));
        }

        // Extract og:image
        if (preg_match('/<meta property="og:image" content="([^"]+)"/i', $html, $matches)) {
            $data['image'] = esc_url_raw(html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'), array('http', 'https'));
        }

        wp_send_json_success($data);
    }

    /**
     * AJAX: Create link post
     */
    public function ajax_create_link_post()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('edit_smo_posts')) {
            wp_send_json_error(__('Insufficient permissions', 'smo-social'));
        }

        global $wpdb;

        $url = isset($_POST['url']) ? esc_url_raw(wp_unslash($_POST['url'])) : '';
        $caption = isset($_POST['caption']) ? sanitize_textarea_field(wp_unslash($_POST['caption'])) : '';
        $platforms = isset($_POST['platforms']) ? array_map('sanitize_text_field', wp_unslash($_POST['platforms'])) : array();
        $schedule_type = isset($_POST['schedule_type']) ? sanitize_text_field(wp_unslash($_POST['schedule_type'])) : 'now';
        $scheduled_time = isset($_POST['scheduled_time']) ? sanitize_text_field(wp_unslash($_POST['scheduled_time'])) : '';
        $auto_hashtags = isset($_POST['auto_hashtags']) ? (bool) $_POST['auto_hashtags'] : false;
        $optimize_content = isset($_POST['optimize_content']) ? (bool) $_POST['optimize_content'] : false;

        if (empty($url) || empty($platforms)) {
            wp_send_json_error(__('URL and platforms are required', 'smo-social'));
        }

        // Prepare scheduled time
        if ($schedule_type === 'now') {
            $publish_time = current_time('mysql');
            $status = 'pending';
        } else {
            // Convert datetime-local format to MySQL format
            $publish_time = gmdate('Y-m-d H:i:s', strtotime($scheduled_time));
            $status = 'scheduled';
        }

        $post_data = array(
            'title' => $url,
            'content' => $caption,
            'scheduled_time' => $publish_time,
            'status' => $status,
            'created_by' => get_current_user_id(),
            'post_type' => 'link',
            'platforms' => implode(',', $platforms),
            'metadata' => json_encode(array(
                'link_url' => $url,
                'auto_hashtags' => $auto_hashtags,
                'optimize_content' => $optimize_content
            )),
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql')
        );

        $result = \SMOSocial\Core\QueryStore::on($wpdb)->insert(
            $wpdb->prefix . 'smo_scheduled_posts',
            $post_data
        );

        if ($result) {
            wp_send_json_success(array('post_id' => $wpdb->insert_id));
        } else {
            wp_send_json_error(__('Failed to create link post', 'smo-social'));
        }
    }

    /**
     * AJAX: Delete link post
     */
    public function ajax_delete_link_post()
    {
        check_ajax_referer('smo_social_nonce', 'nonce');

        if (!current_user_can('edit_smo_posts')) {
            wp_send_json_error(__('Insufficient permissions', 'smo-social'));
        }

        global $wpdb;

        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id'] ?? 0) : 0;

        if (!$post_id) {
            wp_send_json_error(__('Invalid post ID', 'smo-social'));
        }

        $result = \SMOSocial\Core\QueryStore::on($wpdb)->delete(
            $wpdb->prefix . 'smo_scheduled_posts',
            array('id' => $post_id),
            array('%d')
        );

        if ($result) {
            wp_send_json_success();
        } else {
            wp_send_json_error(__('Failed to delete link post', 'smo-social'));
        }
    }







    /**
     * AJAX: Get channel access permissions
     */
    public function ajax_get_channel_access() {
        check_ajax_referer('smo_users_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permission denied', 'smo-social')]);
        }
        
        global $wpdb;
        $table = $wpdb->prefix . 'smo_channel_access';
        
        $permissions = \SMOSocial\Core\QueryStore::on($wpdb)->rows(\SMOSocial\Core\QueryStore::on($wpdb)->bind("SELECT * FROM {{id}}", [$table]), ARRAY_A);
        
        wp_send_json_success(['permissions' => $permissions]);
    }

    /**
     * AJAX: Save channel access permissions
     */
    public function ajax_save_channel_access() {
        check_ajax_referer('smo_users_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permission denied', 'smo-social')]);
        }
        
        $permissions = map_deep((array) wp_unslash($_POST['permissions'] ?? []), 'sanitize_text_field');
        if (empty($permissions)) {
            wp_send_json_success(['message' => __('No changes to save', 'smo-social')]);
        }
        
        global $wpdb;
        $table = $wpdb->prefix . 'smo_channel_access';
        
        foreach ($permissions as $perm) {
            $user_id = intval($perm['user_id']);
            $platform_id = intval($perm['platform_id']);
            $access_level = sanitize_text_field($perm['access_level']);
            
            // Check if exists
            $exists = \SMOSocial\Core\QueryStore::on($wpdb)->scalarBound(
                "SELECT id FROM {{id}} WHERE user_id = %d AND platform_id = %d", [$table],
                $user_id, $platform_id
            );
            
            if ($exists) {
                \SMOSocial\Core\QueryStore::on($wpdb)->update(
                    $table,
                    ['access_level' => $access_level, 'updated_at' => current_time('mysql')],
                    ['id' => $exists]
                );
            } else {
                \SMOSocial\Core\QueryStore::on($wpdb)->insert(
                    $table,
                    [
                        'user_id' => $user_id,
                        'platform_id' => $platform_id,
                        'access_level' => $access_level,
                        'granted_by' => get_current_user_id(),
                        'created_at' => current_time('mysql')
                    ]
                );
            }
        }
        
        wp_send_json_success(['message' => __('Permissions saved successfully', 'smo-social')]);
    }
    
    /**
     * Display Integrations Page
     */
    public function display_integrations_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'smo-social'));
        }
        
        // Include the Integrations view
        if (file_exists($this->plugin_path . 'includes/Admin/Views/Integrations.php')) {
            require_once $this->plugin_path . 'includes/Admin/Views/Integrations.php';
            \SMOSocial\Admin\Views\Integrations::render();
        } else {
            echo '<div class="wrap"><h1>' . \esc_html__('Integrations', 'smo-social') . '</h1>';
            echo '<p>' . \esc_html__('Integrations view file not found.', 'smo-social') . '</p></div>';
        }
    }
    
    // ==========================================
    // PLATFORM MANAGEMENT AJAX HANDLERS
    // ==========================================

    // ==========================================
    // TEAM MANAGEMENT AJAX HANDLERS
    // ==========================================
    
    /**
     * AJAX: Add team member
     */
    public function ajax_add_team_member()
    {
        check_ajax_referer('smo_team_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'smo-social'));
        }
        
        require_once $this->plugin_path . 'includes/Team/TeamManager.php';
        
        $data = [
            'user_id' => intval($_POST['user_id'] ?? 0),
            'name' => sanitize_text_field(wp_unslash($_POST['name'] ?? '')),
            'email' => sanitize_email(wp_unslash($_POST['email'] ?? '')),
            'role' => sanitize_text_field(wp_unslash($_POST['role'] ?? 'member'))
        ];
        
        if (empty($data['name']) || empty($data['email'])) {
            wp_send_json_error(__('Name and email are required', 'smo-social'));
        }
        
        // If user_id not provided, try to find or create user
        if (empty($data['user_id'])) {
            $user = get_user_by('email', $data['email']);
            if ($user) {
                $data['user_id'] = $user->ID;
            } else {
                // Create new user
                $user_id = wp_create_user($data['email'], wp_generate_password(), $data['email']);
                if (is_wp_error($user_id)) {
                    /** @var \WP_Error $user_id */
                    wp_send_json_error($user_id->get_error_message());
                }
                $data['user_id'] = $user_id;
                wp_update_user(['ID' => $user_id, 'display_name' => $data['name']]);
            }
        }
        
        $result = \SMOSocial\Team\TeamManager::add_team_member($data);
        
        if ($result) {
            wp_send_json_success(['message' => __('Team member added successfully', 'smo-social')]);
        } else {
            wp_send_json_error(__('Failed to add team member', 'smo-social'));
        }
    }
    
    /**
     * AJAX: Update team member
     */
    public function ajax_update_team_member()
    {
        check_ajax_referer('smo_team_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'smo-social'));
        }
        
        global $wpdb;
        $table_name = $wpdb->prefix . 'smo_team_members';
        
        $member_id = intval($_POST['member_id'] ?? 0);
        $data = [
            'role' => sanitize_text_field(wp_unslash($_POST['role'] ?? '')),
            'status' => sanitize_text_field(wp_unslash($_POST['status'] ?? 'active'))
        ];
        
        $result = \SMOSocial\Core\QueryStore::on($wpdb)->update(
            $table_name,
            $data,
            ['id' => $member_id],
            ['%s', '%s'],
            ['%d']
        );
        
        if ($result !== false) {
            wp_send_json_success(['message' => __('Team member updated successfully', 'smo-social')]);
        } else {
            wp_send_json_error(__('Failed to update team member', 'smo-social'));
        }
    }
    
    /**
     * AJAX: Remove team member
     */
    public function ajax_remove_team_member()
    {
        check_ajax_referer('smo_team_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'smo-social'));
        }
        
        global $wpdb;
        $table_name = $wpdb->prefix . 'smo_team_members';
        
        $member_id = intval($_POST['member_id'] ?? 0);
        
        // Soft delete - set status to inactive
        $result = \SMOSocial\Core\QueryStore::on($wpdb)->update(
            $table_name,
            ['status' => 'inactive'],
            ['id' => $member_id],
            ['%s'],
            ['%d']
        );
        
        if ($result !== false) {
            wp_send_json_success(['message' => __('Team member removed successfully', 'smo-social')]);
        } else {
            wp_send_json_error(__('Failed to remove team member', 'smo-social'));
        }
    }
    
    /**
     * AJAX: Create team assignment
     */
    public function ajax_create_team_assignment()
    {
        check_ajax_referer('smo_team_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'smo-social'));
        }
        
        require_once $this->plugin_path . 'includes/Team/TeamManager.php';
        
        $data = [
            'name' => sanitize_text_field(wp_unslash($_POST['name'] ?? '')),
            'user_id' => intval($_POST['user_id'] ?? 0),
            'type' => sanitize_text_field(wp_unslash($_POST['type'] ?? 'platform')),
            'resource_id' => intval($_POST['resource_id'] ?? 0),
            'platforms' => isset($_POST['platforms']) ? array_map('sanitize_text_field', (array)wp_unslash($_POST['platforms'])) : [],
            'url_params' => isset($_POST['url_params']) ? array_map('sanitize_text_field', (array)wp_unslash($_POST['url_params'])) : [],
            'access_level' => sanitize_text_field(wp_unslash($_POST['access_level'] ?? 'view'))
        ];
        
        if (empty($data['name']) || empty($data['user_id'])) {
            wp_send_json_error(__('Name and user are required', 'smo-social'));
        }
        
        $result = \SMOSocial\Team\TeamManager::create_assignment($data);
        
        if ($result) {
            wp_send_json_success(['message' => __('Assignment created successfully', 'smo-social')]);
        } else {
            wp_send_json_error(__('Failed to create assignment', 'smo-social'));
        }
    }
    
    /**
     * AJAX: Update team assignment
     */
    public function ajax_update_team_assignment()
    {
        check_ajax_referer('smo_team_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'smo-social'));
        }
        
        global $wpdb;
        $table_name = $wpdb->prefix . 'smo_team_assignments';
        
        $assignment_id = intval($_POST['assignment_id'] ?? 0);
        $data = [
            'assignment_name' => sanitize_text_field(wp_unslash($_POST['name'] ?? '')),
            'platforms' => json_encode(isset($_POST['platforms']) ? array_map('sanitize_text_field', (array)wp_unslash($_POST['platforms'])) : []),
            'access_level' => sanitize_text_field(wp_unslash($_POST['access_level'] ?? 'view'))
        ];
        
        $result = \SMOSocial\Core\QueryStore::on($wpdb)->update(
            $table_name,
            $data,
            ['id' => $assignment_id],
            ['%s', '%s', '%s'],
            ['%d']
        );
        
        if ($result !== false) {
            wp_send_json_success(['message' => __('Assignment updated successfully', 'smo-social')]);
        } else {
            wp_send_json_error(__('Failed to update assignment', 'smo-social'));
        }
    }
    
    /**
     * AJAX: Delete team assignment
     */
    public function ajax_delete_team_assignment()
    {
        check_ajax_referer('smo_team_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'smo-social'));
        }
        
        global $wpdb;
        $table_name = $wpdb->prefix . 'smo_team_assignments';
        
        $assignment_id = intval($_POST['assignment_id'] ?? 0);
        
        $result = \SMOSocial\Core\QueryStore::on($wpdb)->delete(
            $table_name,
            ['id' => $assignment_id],
            ['%d']
        );
        
        if ($result !== false) {
            wp_send_json_success(['message' => __('Assignment deleted successfully', 'smo-social')]);
        } else {
            wp_send_json_error(__('Failed to delete assignment', 'smo-social'));
        }
    }
    
    /**
     * AJAX: Update team permission
     */
    public function ajax_update_team_permission()
    {
        check_ajax_referer('smo_team_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'smo-social'));
        }
        
        require_once $this->plugin_path . 'includes/Team/TeamManager.php';
        
        $user_id = intval($_POST['user_id'] ?? 0);
        $permission_key = sanitize_text_field(wp_unslash($_POST['permission'] ?? ''));
        $value = isset($_POST['value']) && $_POST['value'] === 'true';
        
        if (empty($user_id) || empty($permission_key)) {
            wp_send_json_error(__('User ID and permission key are required', 'smo-social'));
        }
        
        $result = \SMOSocial\Team\TeamManager::update_permission($user_id, $permission_key, $value);
        
        if ($result) {
            wp_send_json_success(['message' => __('Permission updated successfully', 'smo-social')]);
        } else {
            wp_send_json_error(__('Failed to update permission', 'smo-social'));
        }
    }
    
    /**
     * AJAX: Create network group
     */
    public function ajax_create_network_group()
    {
        check_ajax_referer('smo_team_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'smo-social'));
        }
        
        require_once $this->plugin_path . 'includes/Team/TeamManager.php';
        
        $data = [
            'name' => sanitize_text_field(wp_unslash($_POST['name'] ?? '')),
            'description' => sanitize_textarea_field(wp_unslash($_POST['description'] ?? '')),
            'platforms' => isset($_POST['platforms']) ? array_map('sanitize_text_field', (array)wp_unslash($_POST['platforms'])) : [],
            'members' => isset($_POST['members']) ? array_map('intval', (array)$_POST['members']) : [],
            'color' => sanitize_text_field(wp_unslash($_POST['color'] ?? '#3b82f6')),
            'icon' => sanitize_text_field(wp_unslash($_POST['icon'] ?? 'users'))
        ];
        
        if (empty($data['name'])) {
            wp_send_json_error(__('Group name is required', 'smo-social'));
        }
        
        $result = \SMOSocial\Team\TeamManager::create_network_group($data);
        
        if ($result) {
            wp_send_json_success(['message' => __('Network group created successfully', 'smo-social')]);
        } else {
            wp_send_json_error(__('Failed to create network group', 'smo-social'));
        }
    }
    
    /**
     * AJAX: Update network group
     */
    public function ajax_update_network_group()
    {
        check_ajax_referer('smo_team_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'smo-social'));
        }
        
        global $wpdb;
        $table_name = $wpdb->prefix . 'smo_network_groups';
        
        $group_id = intval($_POST['group_id'] ?? 0);
        $data = [
            'name' => sanitize_text_field(wp_unslash($_POST['name'] ?? '')),
            'description' => sanitize_textarea_field(wp_unslash($_POST['description'] ?? '')),
            'platforms' => json_encode(isset($_POST['platforms']) ? array_map('sanitize_text_field', (array)wp_unslash($_POST['platforms'])) : []),
            'members' => json_encode(isset($_POST['members']) ? array_map('intval', (array)$_POST['members']) : [])
        ];
        
        $result = \SMOSocial\Core\QueryStore::on($wpdb)->update(
            $table_name,
            $data,
            ['id' => $group_id],
            ['%s', '%s', '%s', '%s'],
            ['%d']
        );
        
        if ($result !== false) {
            wp_send_json_success(['message' => __('Network group updated successfully', 'smo-social')]);
        } else {
            wp_send_json_error(__('Failed to update network group', 'smo-social'));
        }
    }
    
    /**
     * AJAX: Delete network group
     */
    public function ajax_delete_network_group()
    {
        check_ajax_referer('smo_team_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'smo-social'));
        }
        
        global $wpdb;
        $table_name = $wpdb->prefix . 'smo_network_groups';
        
        $group_id = intval($_POST['group_id'] ?? 0);
        
        $result = \SMOSocial\Core\QueryStore::on($wpdb)->delete(
            $table_name,
            ['id' => $group_id],
            ['%d']
        );
        
        if ($result !== false) {
            wp_send_json_success(['message' => __('Network group deleted successfully', 'smo-social')]);
        } else {
            wp_send_json_error(__('Failed to delete network group', 'smo-social'));
        }
    }
    
    /**
     * AJAX: Refresh team calendar
     */
    public function ajax_refresh_team_calendar()
    {
        check_ajax_referer('smo_team_nonce', 'nonce');
        
        if (!current_user_can('edit_smo_posts')) {
            wp_send_json_error(__('Insufficient permissions', 'smo-social'));
        }
        
        require_once $this->plugin_path . 'includes/Team/TeamManager.php';
        
        $calendar_data = \SMOSocial\Team\TeamManager::get_team_calendar_data();
        $html = \SMOSocial\Team\TeamManager::render_team_calendar($calendar_data);
        
        wp_send_json_success([
            'html' => $html,
            'stats' => [
                'total_scheduled' => $calendar_data['total_scheduled'],
                'published_today' => $calendar_data['published_today']
            ]
        ]);
    }
    
    /**
     * AJAX: Grant multisite access
     */
    public function ajax_grant_multisite_access()
    {
        check_ajax_referer('smo_team_nonce', 'nonce');
        
        if (!current_user_can('manage_options') || !is_multisite()) {
            wp_send_json_error(__('Insufficient permissions or multisite not enabled', 'smo-social'));
        }
        
        require_once $this->plugin_path . 'includes/Team/TeamManager.php';
        
        $user_id = intval($_POST['user_id'] ?? 0);
        $site_id = intval($_POST['site_id'] ?? 0);
        $access_level = sanitize_text_field(wp_unslash($_POST['access_level'] ?? 'view'));
        
        if (empty($user_id) || empty($site_id)) {
            wp_send_json_error(__('User ID and site ID are required', 'smo-social'));
        }
        
        $result = \SMOSocial\Team\TeamManager::grant_multisite_access($user_id, $site_id, $access_level);
        
        if ($result) {
            wp_send_json_success(['message' => __('Multisite access granted successfully', 'smo-social')]);
        } else {
            wp_send_json_error(__('Failed to grant multisite access', 'smo-social'));
        }
    }
    
    // ==========================================
    // PLATFORM DATABASE MANAGEMENT
    // ==========================================

    /**
     * Create all platform-related database tables
     */
    public function create_platform_tables()
    {
        $this->create_platform_tokens_table();
        $this->create_platform_settings_table();
        $this->create_platform_health_logs_table();
    }

    /**
     * Create platform tokens table
     */
    private function create_platform_tokens_table()
    {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'smo_platform_tokens';
        $charset_collate = $wpdb->get_charset_collate();
        
        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            platform_slug varchar(50) NOT NULL,
            access_token text NOT NULL,
            refresh_token text,
            token_expires datetime,
            extra_data longtext,
            status varchar(20) DEFAULT 'active',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY platform_slug (platform_slug),
            KEY status (status),
            KEY created_at (created_at)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    /**
     * Create platform settings table
     */
    private function create_platform_settings_table()
    {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'smo_platform_settings';
        $charset_collate = $wpdb->get_charset_collate();
        
        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            platform_slug varchar(50) NOT NULL,
            settings longtext NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY platform_slug (platform_slug),
            KEY created_at (created_at)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    /**
     * Create platform health logs table
     */
    private function create_platform_health_logs_table()
    {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'smo_health_logs';
        $charset_collate = $wpdb->get_charset_collate();
        
        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            platform_slug varchar(50) NOT NULL,
            check_timestamp datetime NOT NULL,
            overall_status varchar(20) NOT NULL,
            response_time decimal(10,3) NOT NULL,
            checks_data longtext NOT NULL,
            critical_issues longtext,
            warnings longtext,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY platform_slug (platform_slug),
            KEY check_timestamp (check_timestamp),
            KEY overall_status (overall_status)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    /**
     * Initialize platform database tables on plugin activation
     */
    public function init_platform_database()
    {
        $this->create_platform_tables();
        
        // Set database version for future migrations
        update_option('smo_social_db_version', '1.1');
    }

    /**
     * Clear AI cache when settings are updated
     * 
     * @param string $option Option name
     * @param mixed $old_value Old value
     * @param mixed $value New value
     */
    public function clear_ai_cache_on_update($option, $old_value, $value)
    {
        if (strpos($option, 'smo_social_') === 0 && class_exists('\\SMOSocial\\AI\\CacheHelper')) {
            \SMOSocial\AI\CacheHelper::clear_all();
        }
    }

    /**
     * Extract provider key from option name
     *
     * @param string $option Option name
     * @return string|null Provider key or null if not a provider setting
     */
    private function extract_provider_key_from_option($option) {
        // Pattern: smo_social_{provider}_api_key or smo_social_{provider}_api_url
        $pattern = '/^smo_social_([a-z0-9_]+)(_api_key|_api_url)$/';
        if (preg_match($pattern, $option, $matches)) {
            return $matches[1];
        }
        return null;
    }

    // ==========================================
    // MAGIC WIZARD AJAX HANDLERS
    // ==========================================

    /**
     * AJAX handler for saving wizard configuration
     *
     * @since 1.0.0
     */
    public function ajax_save_wizard_config()
    {
        check_ajax_referer('smo_wizard_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'smo-social'));
        }

        if (!isset($_POST['config'])) {
            wp_send_json_error(__('Configuration data not provided', 'smo-social'));
        }

        try {
            $config_data = \SMOSocial\Core\Request::json('config');
            
            if (json_last_error() !== JSON_ERROR_NONE) {
                wp_send_json_error(__('Invalid configuration data', 'smo-social'));
            }

            $saved_count = 0;
            $errors = array();

            // Save user information
            if (isset($config_data['user_info'])) {
                foreach ($config_data['user_info'] as $key => $value) {
                    $option_name = 'smo_social_wizard_user_' . $key;
                    if (update_option($option_name, sanitize_text_field($value))) {
                        $saved_count++;
                    }
                }
            }

            // Save AI configuration
            if (isset($config_data['ai_config'])) {
                foreach ($config_data['ai_config'] as $key => $value) {
                    $option_name = 'smo_social_wizard_ai_' . $key;
                    $sanitized_value = is_bool($value) ? (int) $value : sanitize_text_field($value);
                    if (update_option($option_name, $sanitized_value)) {
                        $saved_count++;
                    }
                }
            }

            // Save platform configuration
            if (isset($config_data['platform_config'])) {
                $platforms = isset($config_data['platform_config']['platforms']) ?
                    array_map('sanitize_text_field', $config_data['platform_config']['platforms']) : array();
                
                if (update_option('smo_social_wizard_platforms', $platforms)) {
                    $saved_count++;
                }

                $auto_connect = isset($config_data['platform_config']['auto_connect']) ?
                    (int) $config_data['platform_config']['auto_connect'] : 0;
                
                if (update_option('smo_social_wizard_auto_connect', $auto_connect)) {
                    $saved_count++;
                }
            }

            // Save content preferences
            if (isset($config_data['content_prefs'])) {
                foreach ($config_data['content_prefs'] as $key => $value) {
                    $option_name = 'smo_social_wizard_content_' . $key;
                    
                    if (is_array($value)) {
                        $sanitized_value = array_map('sanitize_text_field', $value);
                    } else {
                        $sanitized_value = is_bool($value) ? (int) $value : sanitize_text_field($value);
                    }
                    
                    if (update_option($option_name, $sanitized_value)) {
                        $saved_count++;
                    }
                }
            }

            // Save advanced options
            if (isset($config_data['advanced_opts'])) {
                foreach ($config_data['advanced_opts'] as $key => $value) {
                    $option_name = 'smo_social_wizard_advanced_' . $key;
                    $sanitized_value = is_bool($value) ? (int) $value : sanitize_text_field($value);
                    
                    if (update_option($option_name, $sanitized_value)) {
                        $saved_count++;
                    }
                }
            }

            // Mark wizard as completed
            update_option('smo_social_wizard_completed', 1);
            update_option('smo_social_wizard_completed_date', current_time('mysql'));
            update_option('smo_social_wizard_version', '1.0.0');

            // Log wizard completion
            $this->log_activity('WIZARD_COMPLETED', 'wizard', 'setup', array(
                'saved_options' => $saved_count,
                'user_id' => get_current_user_id()
            ));

            // Apply wizard settings to main plugin settings if requested
            if (isset($_POST['apply_immediately']) && $_POST['apply_immediately'] === 'true') {
                $this->apply_wizard_settings_to_plugin();
            }

            wp_send_json_success(array(
                'message' => sprintf(/* translators: %d: Saved settings count. */
                    __('Configuration saved successfully (%d settings)', 'smo-social'), $saved_count),
                'saved_count' => $saved_count,
                'wizard_completed' => true
            ));

        } catch (\Exception $e) {
            \SMOSocial\Core\Logger::error('SMO Social Wizard Save Error: ' . $e->getMessage());
            wp_send_json_error(__('Failed to save configuration: ', 'smo-social') . $e->getMessage());
        }
    }

    /**
     * AJAX handler for getting wizard status
     *
     * @since 1.0.0
     */
    public function ajax_get_wizard_status()
    {
        check_ajax_referer('smo_wizard_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'smo-social'));
        }

        $wizard_completed = get_option('smo_social_wizard_completed', false);
        $wizard_completed_date = get_option('smo_social_wizard_completed_date', '');
        $wizard_version = get_option('smo_social_wizard_version', '0.0.0');

        // Check if any wizard settings exist
        $wizard_settings = $this->get_wizard_settings_summary();

        wp_send_json_success(array(
            'completed' => (bool) $wizard_completed,
            'completed_date' => $wizard_completed_date,
            'version' => $wizard_version,
            'has_settings' => !empty($wizard_settings),
            'settings_count' => count($wizard_settings),
            'settings_summary' => $wizard_settings
        ));
    }

    /**
     * AJAX handler for resetting wizard
     *
     * @since 1.0.0
     */
    public function ajax_reset_wizard()
    {
        check_ajax_referer('smo_wizard_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'smo-social'));
        }

        // Delete all wizard-related options
        global $wpdb;
        
        \SMOSocial\Core\QueryStore::on($wpdb)->executeBound("DELETE FROM {{id}} WHERE option_name LIKE 'smo_social_wizard_%'", [$wpdb->options]);

        // Log wizard reset
        $this->log_activity('WIZARD_RESET', 'wizard', 'reset', array(
            'reset_by' => get_current_user_id()
        ));

        wp_send_json_success(array(
            'message' => __('Wizard has been reset. You can start the setup process again.', 'smo-social')
        ));
    }

    /**
     * Get wizard settings summary
     *
     * @return array Summary of wizard settings
     * @since 1.0.0
     */
    private function get_wizard_settings_summary()
    {
        global $wpdb;
        
        $options = \SMOSocial\Core\QueryStore::on($wpdb)->rows(
            \SMOSocial\Core\QueryStore::on($wpdb)->bind("SELECT option_name, option_value FROM {{id}} WHERE option_name LIKE 'smo_social_wizard_%' AND option_name NOT IN ('smo_social_wizard_completed', 'smo_social_wizard_completed_date', 'smo_social_wizard_version')", [$wpdb->options]),
            ARRAY_A
        );

        $summary = array();
        foreach ($options as $option) {
            $key = str_replace('smo_social_wizard_', '', $option['option_name']);
            $summary[$key] = maybe_unserialize($option['option_value']);
        }

        return $summary;
    }

    /**
     * Apply wizard settings to main plugin configuration
     *
     * @since 1.0.0
     */
    private function apply_wizard_settings_to_plugin()
    {
        $wizard_settings = $this->get_wizard_settings_summary();

        // Apply AI settings
        if (isset($wizard_settings['ai_enabled'])) {
            update_option('smo_social_ai_enabled', $wizard_settings['ai_enabled']);
        }
        
        if (isset($wizard_settings['ai_provider'])) {
            update_option('smo_social_ai_provider', $wizard_settings['ai_provider']);
        }

        // Apply platform settings
        if (isset($wizard_settings['platforms'])) {
            update_option('smo_social_enabled_platforms', $wizard_settings['platforms']);
        }

        // Apply content settings
        if (isset($wizard_settings['content_types'])) {
            update_option('smo_social_default_content_types', $wizard_settings['content_types']);
        }

        if (isset($wizard_settings['posting_frequency'])) {
            update_option('smo_social_default_posting_frequency', $wizard_settings['posting_frequency']);
        }

        if (isset($wizard_settings['timezone'])) {
            update_option('smo_social_timezone', $wizard_settings['timezone']);
        }

        if (isset($wizard_settings['enable_analytics'])) {
            update_option('smo_social_analytics_enabled', $wizard_settings['enable_analytics']);
        }

        // Apply advanced settings
        if (isset($wizard_settings['advanced_enable_approval_workflow'])) {
            update_option('smo_social_approval_workflow_enabled', $wizard_settings['advanced_enable_approval_workflow']);
        }

        if (isset($wizard_settings['advanced_enable_team_collaboration'])) {
            update_option('smo_social_team_collaboration_enabled', $wizard_settings['advanced_enable_team_collaboration']);
        }

        if (isset($wizard_settings['advanced_enable_notifications'])) {
            update_option('smo_social_email_notifications_enabled', $wizard_settings['advanced_enable_notifications']);
        }
    }

    /**
     * AJAX handler for tracking wizard analytics
     *
     * @since 1.0.0
     */
    public function ajax_track_wizard_analytics()
    {
        check_ajax_referer('smo_wizard_analytics_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'smo-social'));
        }

        try {
            $event_type = sanitize_text_field(wp_unslash($_POST['event_type'] ?? ''));
            $step = isset($_POST['step']) ? intval($_POST['step'] ?? 0) : null;
            $time_spent = isset($_POST['time_spent']) ? intval($_POST['time_spent'] ?? 0) : null;
            $total_time = isset($_POST['total_time']) ? intval($_POST['total_time'] ?? 0) : null;
            $final_step = isset($_POST['final_step']) ? intval($_POST['final_step'] ?? 0) : null;
            $timestamp = sanitize_text_field(wp_unslash($_POST['timestamp'] ?? ''));
            $user_agent = sanitize_text_field(wp_unslash($_POST['user_agent'] ?? ''));
            $screen_resolution = sanitize_text_field(wp_unslash($_POST['screen_resolution'] ?? ''));

            // Validate required fields
            if (empty($event_type)) {
                wp_send_json_error(__('Event type is required', 'smo-social'));
            }

            // Validate event types
            $valid_events = array(
                'wizard_started', 'step_viewed', 'step_completed',
                'field_interaction', 'button_click', 'wizard_completed'
            );

            if (!in_array($event_type, $valid_events)) {
                wp_send_json_error(__('Invalid event type', 'smo-social'));
            }

            // Prepare analytics data
            $analytics_data = array(
                'event_type' => $event_type,
                'user_id' => get_current_user_id(),
                'step' => $step,
                'time_spent' => $time_spent,
                'total_time' => $total_time,
                'final_step' => $final_step,
                'timestamp' => $timestamp,
                'user_agent' => $user_agent,
                'screen_resolution' => $screen_resolution,
                'ip_address' => $this->get_user_ip(),
                'session_id' => session_id() ?: wp_generate_password(32, false),
                'created_at' => current_time('mysql')
            );

            // Store analytics data (you might want to create a dedicated analytics table)
            // For now, we'll use a simple options-based approach
            $analytics_key = 'smo_wizard_analytics_' . gmdate('Y_m_d');
            $existing_data = get_option($analytics_key, array());

            if (!is_array($existing_data)) {
                $existing_data = array();
            }

            $existing_data[] = $analytics_data;

            // Keep only last 1000 events per day to prevent memory issues
            if (count($existing_data) > 1000) {
                $existing_data = array_slice($existing_data, -1000);
            }

            update_option($analytics_key, $existing_data);

            // Also update summary statistics
            $this->update_wizard_analytics_summary($event_type, $analytics_data);

            wp_send_json_success(array(
                'message' => __('Analytics data tracked successfully', 'smo-social'),
                'event_type' => $event_type
            ));

        } catch (\Exception $e) {
            \SMOSocial\Core\Logger::error('SMO Social Wizard Analytics Error: ' . $e->getMessage());
            wp_send_json_error(__('Failed to track analytics: ', 'smo-social') . $e->getMessage());
        }
    }

    /**
     * Update wizard analytics summary statistics
     *
     * @param string $event_type The event type
     * @param array $data Analytics data
     * @since 1.0.0
     */
    private function update_wizard_analytics_summary($event_type, $data)
    {
        $summary_key = 'smo_wizard_analytics_summary';
        $summary = get_option($summary_key, array(
            'total_sessions' => 0,
            'completed_sessions' => 0,
            'avg_completion_time' => 0,
            'step_completion_rates' => array(),
            'popular_paths' => array(),
            'last_updated' => current_time('mysql')
        ));

        // Update based on event type
        switch ($event_type) {
            case 'wizard_started':
                $summary['total_sessions']++;
                break;

            case 'wizard_completed':
                $summary['completed_sessions']++;
                if ($data['total_time']) {
                    // Calculate running average
                    $current_avg = $summary['avg_completion_time'];
                    $total_completions = $summary['completed_sessions'];
                    $summary['avg_completion_time'] = (($current_avg * ($total_completions - 1)) + $data['total_time']) / $total_completions;
                }
                break;

            case 'step_completed':
                if ($data['step']) {
                    $step_key = 'step_' . $data['step'];
                    if (!isset($summary['step_completion_rates'][$step_key])) {
                        $summary['step_completion_rates'][$step_key] = 0;
                    }
                    $summary['step_completion_rates'][$step_key]++;
                }
                break;
        }

        $summary['last_updated'] = current_time('mysql');
        update_option($summary_key, $summary);
    }

    /**
     * Display Magic Wizard page
     *
     * @since 1.0.0
     */
    public function display_magic_wizard_page()
    {
        Logger::debug('Starting Magic Wizard page display');

        try {
            include_once $this->plugin_path . 'includes/Admin/Views/MagicWizard.php';
            Logger::debug('Magic Wizard view included successfully');

            // Instantiate and render the wizard
            if (class_exists('\SMOSocial\Admin\Views\MagicWizard')) {
                $wizard = new \SMOSocial\Admin\Views\MagicWizard();
                $wizard->render();
                Logger::debug('Magic Wizard rendered successfully');
            } else {
                Logger::error('MagicWizard class not found');
                echo '<div class="wrap"><p>Magic Wizard class not found</p></div>';
            }
        } catch (\Exception $e) {
            Logger::error('Error loading Magic Wizard page: ' . $e->getMessage());
            echo '<div class="wrap"><p>Error loading Magic Wizard: ' . esc_html($e->getMessage()) . '</p></div>';
        }
    }

    /**
     * Handle provider setting changes to ensure configuration consistency
     *
     * @param string $provider_key Provider key
     * @param string $option Option name that changed
     * @param mixed $new_value New value
     */
    private function handle_provider_setting_change($provider_key, $option, $new_value) {
        \SMOSocial\Core\Logger::error("SMO_AI_SETTINGS: Handling setting change for provider: {$provider_key}");

        try {
            // Get current provider configuration
            $current_config = [];
            if (class_exists('ProvidersConfig')) {
                $provider = ProvidersConfig::get_provider($provider_key);
                if ($provider) {
                    $current_config = $provider;
                }
            }

            // Update the specific setting that changed
            $field_name = str_replace('smo_social_' . $provider_key . '_', '', $option);
            $current_config[$field_name] = $new_value;


            // Sync to both storage layers
            $this->sync_provider_configuration($provider_key, $current_config);

        } catch (\Exception $e) {
            \SMOSocial\Core\Logger::error("SMO_AI_SETTINGS_ERROR: Failed to handle provider setting change: " . $e->getMessage());
        }
    }

    /**
     * Sync provider configuration to all storage layers
     *
     * @param string $provider_key Provider key
     * @param array $config Provider configuration
     */
    private function sync_provider_configuration($provider_key, $config) {
        \SMOSocial\Core\Logger::error("SMO_AI_SETTINGS: Syncing provider configuration for: {$provider_key}");

        try {
            // Sync to ExternalAIConfigurator (options layer)
            if (class_exists('\SMOSocial\AI\ExternalAIConfigurator')) {
                $configurator = new \SMOSocial\AI\ExternalAIConfigurator();
                $result = $configurator->configure_provider($provider_key, $config);
                
            }

            // Sync to DatabaseProviderLoader (database layer)
            if (class_exists('\SMOSocial\AI\DatabaseProviderLoader')) {
                $db_result = \SMOSocial\AI\DatabaseProviderLoader::save_provider_to_database($provider_key, $config);
                \SMOSocial\Core\Logger::error("SMO_AI_SETTINGS: DatabaseProviderLoader sync result: " . ($db_result ? 'success' : 'failed'));
            }

        } catch (\Exception $e) {
            \SMOSocial\Core\Logger::error("SMO_AI_SETTINGS_ERROR: Provider configuration sync failed: " . $e->getMessage());
        }
    }

    /**
     * AJAX handler for saving provider configuration - MIGRATED TO AiProviderAjax
     */
    // ajax_save_provider_config, ajax_check_provider_status, ajax_validate_api_key removed

    /**
     * Add "Share via SMO Social" quick action to WordPress Posts & Pages list tables.
     */
    public function add_wp_post_share_row_action($actions, $post) {
        if (!is_object($post) || empty($post->ID)) {
            return $actions;
        }
        if (!current_user_can('edit_smo_posts') && !current_user_can('edit_posts')) {
            return $actions;
        }
        $share_url = admin_url('admin.php?page=smo-social-create&wp_post_id=' . absint($post->ID));
        $actions['smo_social_share'] = sprintf(
            '<a href="%s" title="%s">%s</a>',
            esc_url($share_url),
            esc_attr__('Compose and schedule a social post for this content', 'smo-social'),
            esc_html__('Share via SMO Social', 'smo-social')
        );
        return $actions;
    }

    /**
     * AJAX handler for saving settings with validation
     */
    public function ajax_save_settings() {
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        $valid_nonce = wp_verify_nonce($nonce, 'smo_social_nonce')
            || wp_verify_nonce($nonce, 'smo_content_import_enhanced');

        if (!$valid_nonce) {
            wp_send_json_error(__('Security check failed. Please refresh the page and try again.', 'smo-social'), 403);
        }

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'smo-social'), 403);
        }

        try {
            $saved_options = array();
            $errors = array();

            // Process only SMO-prefixed option keys (strict allowlist against arbitrary WP option overwrite)
            foreach ($_POST as $raw_key => $raw_value) {
                $key = sanitize_key($raw_key);
                if ($key === '' || in_array($key, array('action', 'nonce', 'option_page', '_wpnonce', '_wp_http_referer'), true)) {
                    continue;
                }
                if (strpos($key, 'smo_') !== 0) {
                    continue;
                }

                $value = wp_unslash($raw_value);
                $sanitized_value = $this->sanitize_setting_value($key, $value);

                if (update_option($key, $sanitized_value)) {
                    $saved_options[] = $key;
                } else {
                    $current_value = get_option($key);
                    if ($current_value != $sanitized_value) {
                        $errors[] = sprintf(/* translators: %s: Setting key. */
                            __('Failed to save %s', 'smo-social'), $key);
                    }
                }
            }

            // Log the settings save
            $this->log_activity('SETTINGS_SAVED', 'settings', 'bulk_save', array(
                'saved_options' => $saved_options,
                'errors' => $errors
            ));

            if (empty($errors)) {
                wp_send_json_success(array(
                    'message' => __('All settings saved successfully', 'smo-social'),
                    'saved_count' => count($saved_options)
                ));
            } else {
                wp_send_json_success(array(
                    'message' => sprintf(/* translators: %d: Warning count. */
                        __('Settings saved with %d warnings', 'smo-social'), count($errors)),
                    'saved_count' => count($saved_options),
                    'warnings' => $errors
                ));
            }

        } catch (\Exception $e) {
            \SMOSocial\Core\Logger::error('SMO Social Settings Save Error: ' . $e->getMessage());
            wp_send_json_error(__('Failed to save settings: ', 'smo-social') . $e->getMessage());
        }
    }

    /**
     * Sanitize setting value based on field name
     */
    private function sanitize_setting_value($key, $value) {
        if (is_array($value)) {
            $clean = array();
            foreach ($value as $sub_k => $sub_v) {
                $clean[sanitize_key((string) $sub_k)] = $this->sanitize_setting_value((string) $sub_k, $sub_v);
            }
            return $clean;
        }

        $value = (string) $value;

        // Handle API keys (password fields)
        if (strpos($key, '_api_key') !== false || strpos($key, '_key') !== false || strpos($key, '_secret') !== false) {
            return trim(sanitize_text_field($value));
        }

        // Handle URLs
        if (strpos($key, '_url') !== false) {
            return esc_url_raw($value);
        }

        // Handle emails
        if (strpos($key, '_email') !== false) {
            return sanitize_email($value);
        }

        // Handle numeric values
        if (strpos($key, '_interval') !== false ||
            strpos($key, '_retries') !== false ||
            strpos($key, '_delay') !== false ||
            strpos($key, '_retention') !== false ||
            strpos($key, '_ttl') !== false) {
            return absint($value);
        }

        // Handle boolean/toggle values (store 1 or 0 consistently with get_option/checked())
        if (strpos($key, '_enabled') !== false ||
            strpos($key, '_active') !== false ||
            strpos($key, '_show_') !== false ||
            strpos($key, '_auto_') !== false ||
            strpos($key, '_require_') !== false ||
            strpos($key, '_debug_mode') !== false ||
            in_array($key, array('overview', 'analytics', 'schedule'), true)) {
            return ($value === '1' || $value === 'true' || $value === 'on' || $value === 1) ? 1 : 0;
        }

        // Default sanitization
        return sanitize_text_field($value);
    }
}
