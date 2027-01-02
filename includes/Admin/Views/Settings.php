<?php
/**
 * SMO Social Settings View - Enhanced
 *
 * Modern settings interface with gradient design and responsive layout
 *
 * @package SMO_Social
 * @subpackage Admin/Views
 * @since 1.0.0
 */

namespace SMO_Social\Admin\Views;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Settings View Class
 */
class Settings
{

    /**
     * Initialize WordPress hooks (assets are centrally enqueued via AssetManager on admin_enqueue_scripts)
     */
    public function __construct() {
    }

    /**
     * Enqueue admin assets
     */
    public function enqueue_assets($hook) {
        if (strpos($hook, 'smo-social') === false) {
            return;
        }

        wp_enqueue_style(
            'smo-content-import-enhanced',
            SMO_SOCIAL_PLUGIN_URL . 'assets/css/smo-content-import-enhanced.css',
            array('smo-social-admin'),
            SMO_SOCIAL_VERSION
        );

        wp_enqueue_script(
            'smo-content-import-enhanced',
            SMO_SOCIAL_PLUGIN_URL . 'assets/js/smo-content-import-enhanced.js',
            array('jquery', 'wp-util', 'smo-social-admin'),
            SMO_SOCIAL_VERSION,
            true
        );

        wp_localize_script('smo-content-import-enhanced', 'smoContentImportEnhanced', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('smo_content_import_enhanced'),
            'strings' => array(
                'importing' => __('Importing...', 'smo-social'),
                'success' => __('Success!', 'smo-social'),
                'error' => __('Error occurred', 'smo-social'),
                'confirmDelete' => __('Are you sure you want to delete this item?', 'smo-social'),
                'processing' => __('Processing...', 'smo-social'),
                'completed' => __('Completed', 'smo-social'),
                'failed' => __('Failed', 'smo-social'),
                'running' => __('Running', 'smo-social'),
                'paused' => __('Paused', 'smo-social')
            )
        ));
    }

    /**
     * Render the Settings page
     */
    public function render() {
        // Get current settings & real counts
        $enabled = (int) get_option('smo_social_enabled', 0);
        $timezone = get_option('smo_social_timezone', 'UTC');
        $date_format = get_option('smo_social_date_format', 'Y-m-d H:i:s');
        $ai_provider = get_option('smo_social_primary_provider', 'huggingface');

        global $wpdb;
        $configured_providers_count = 0;
        if (class_exists('\SMO_Social\AI\ProvidersConfig')) {
            foreach (\SMO_Social\AI\ProvidersConfig::get_all_providers() as $pid => $pconf) {
                if (!empty($pconf['requires_key']) && !empty($pconf['key_option'])) {
                    if (trim((string) get_option($pconf['key_option'], '')) !== '') {
                        $configured_providers_count++;
                    }
                }
            }
        }
        $connected_platforms_count = 0;
        $tokens_table = $wpdb->prefix . 'smo_platform_tokens';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tokens_table)) === $tokens_table) {
            $connected_platforms_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$tokens_table}`");
        }
        $rules_count = 0;
        $rules_table = $wpdb->prefix . 'smo_import_automation_rules';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $rules_table)) === $rules_table) {
            $rules_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$rules_table}`");
        }
        $system_status_label = $enabled ? __('Enabled', 'smo-social') : __('Standby', 'smo-social');

        // Use Common Layout wrapper
        if (class_exists('\SMO_Social\Admin\Views\Common\AppLayout')) {
            \SMO_Social\Admin\Views\Common\AppLayout::render_start('settings', __('Settings', 'smo-social'));
            
            // Render standardized gradient header using AppLayout
            \SMO_Social\Admin\Views\Common\AppLayout::render_header([
                'icon' => '⚙️',
                'title' => __('System Settings', 'smo-social'),
                'subtitle' => __('Configure your preferences', 'smo-social'),
                'actions' => [
                    [
                        'id' => 'smo-save-settings',
                        'label' => __('Save Settings', 'smo-social'),
                        'icon' => 'yes',
                        'class' => 'smo-btn-primary'
                    ],
                    [
                        'id' => 'smo-export-settings',
                        'label' => __('Export Settings', 'smo-social'),
                        'icon' => 'download',
                        'class' => 'smo-btn-secondary'
                    ]
                ]
            ]);
            
            // Render standardized stats dashboard using AppLayout
            \SMO_Social\Admin\Views\Common\AppLayout::render_stats_dashboard([
                [
                    'icon' => 'admin-tools',
                    'value' => (string) $configured_providers_count,
                    'label' => __('Configured AI Keys', 'smo-social'),
                    'trend' => '⚡ Ready',
                    'id' => 'active-providers'
                ],
                [
                    'icon' => 'share',
                    'value' => (string) $connected_platforms_count,
                    'label' => __('Connected Platforms', 'smo-social'),
                    'trend' => '🔗 Active',
                    'id' => 'connected-platforms'
                ],
                [
                    'icon' => 'chart-line',
                    'value' => (string) $rules_count,
                    'label' => __('Automation Rules', 'smo-social'),
                    'trend' => '📈 Rules',
                    'id' => 'automation-rules'
                ],
                [
                    'icon' => 'admin-generic',
                    'value' => $system_status_label,
                    'label' => __('Plugin Features', 'smo-social'),
                    'trend' => '✅ Operational',
                    'id' => 'system-status'
                ]
            ]);
            
            // Render standardized quick actions using AppLayout
            \SMO_Social\Admin\Views\Common\AppLayout::render_quick_actions([
                [
                    'icon' => 'admin-network',
                    'label' => __('Test Connections', 'smo-social'),
                    'id' => 'smo-test-connections'
                ],
                [
                    'icon' => 'trash',
                    'label' => __('Clear Cache', 'smo-social'),
                    'id' => 'smo-clear-cache'
                ],
                [
                    'icon' => 'list-view',
                    'label' => __('View Logs', 'smo-social'),
                    'id' => 'smo-view-logs'
                ],
                [
                    'icon' => 'upload',
                    'label' => __('Import Settings', 'smo-social'),
                    'id' => 'smo-import-settings'
                ]
            ]);
        }
        ?>

            <!-- Main Content Tabs -->
            <div class="smo-tabs-wrapper">
                <nav class="smo-tabs-nav">
                    <a href="#general-settings" class="smo-tab-link active" data-tab="general-settings">
                        <span class="dashicons dashicons-admin-generic"></span>
                        <?php esc_html_e('General Settings', 'smo-social'); ?>
                    </a>
                    <a href="#ai-providers" class="smo-tab-link" data-tab="ai-providers">
                        <span class="dashicons dashicons-superhero"></span>
                        <?php esc_html_e('AI Providers', 'smo-social'); ?>
                    </a>
                    <a href="#social-networks" class="smo-tab-link" data-tab="social-networks">
                        <span class="dashicons dashicons-share"></span>
                        <?php esc_html_e('Social Networks', 'smo-social'); ?>
                    </a>
                    <a href="#dashboard-widgets" class="smo-tab-link" data-tab="dashboard-widgets">
                        <span class="dashicons dashicons-dashboard"></span>
                        <?php esc_html_e('Dashboard Widgets', 'smo-social'); ?>
                    </a>
                    <a href="#advanced-settings" class="smo-tab-link" data-tab="advanced-settings">
                        <span class="dashicons dashicons-admin-tools"></span>
                        <?php esc_html_e('Advanced Settings', 'smo-social'); ?>
                    </a>
                    <a href="#privacy-seo" class="smo-tab-link" data-tab="privacy-seo">
                        <span class="dashicons dashicons-shield"></span>
                        <?php esc_html_e('Privacy, Metadata & SEO', 'smo-social'); ?>
                    </a>
                </nav>

                <div class="smo-tabs-content">
                    <!-- General Settings Tab -->
                    <div class="smo-tab-panel active" id="general-settings-panel">
                        <?php $this->render_general_settings_panel(); ?>
                    </div>

                    <!-- AI Providers Tab -->
                    <div class="smo-tab-panel" id="ai-providers-panel">
                        <?php $this->render_ai_providers_panel(); ?>
                    </div>

                    <!-- Social Networks Tab -->
                    <div class="smo-tab-panel" id="social-networks-panel">
                        <?php $this->render_social_networks_panel(); ?>
                    </div>

                    <!-- Dashboard Widgets Tab -->
                    <div class="smo-tab-panel" id="dashboard-widgets-panel">
                        <?php $this->render_dashboard_widgets_panel(); ?>
                    </div>

                    <!-- Advanced Settings Tab -->
                    <div class="smo-tab-panel" id="advanced-settings-panel">
                        <?php $this->render_advanced_settings_panel(); ?>
                    </div>

                    <!-- Privacy, Metadata & SEO Conflicts Tab -->
                    <div class="smo-tab-panel" id="privacy-seo-panel">
                        <?php $this->render_privacy_and_seo_panel(); ?>
                    </div>
                </div>
            </div>

        <!-- Settings Form (hidden, handled via AJAX) -->
        <form method="post" action="options.php" id="smo-settings-form" style="display: none;">
            <?php settings_fields('smo_social_settings'); ?>
        </form>

        <?php
        // Close AppLayout wrapper
        if (class_exists('\SMO_Social\Admin\Views\Common\AppLayout')) {
            \SMO_Social\Admin\Views\Common\AppLayout::render_end();
        }
        
        $this->render_modals();
    }

    /**
     * Render General Settings Panel
     */
    private function render_general_settings_panel() {
        $enabled = (int) get_option('smo_social_enabled', 0);
        $timezone = get_option('smo_social_timezone', 'UTC');
        $date_format = get_option('smo_social_date_format', 'Y-m-d H:i:s');
        ?>
        <div class="smo-panel-header">
            <div class="smo-panel-title">
                <h2><?php esc_html_e('General Configuration', 'smo-social'); ?></h2>
                <p><?php esc_html_e('Basic settings for your social media operations', 'smo-social'); ?></p>
            </div>
        </div>

        <div class="smo-form-grid two-columns">
            <div class="smo-form-field">
                <label class="smo-toggle" for="smo_social_enabled">
                    <input type="checkbox" name="smo_social_enabled" value="1" <?php checked($enabled, 1); ?> class="smo-toggle-input" id="smo_social_enabled">
                    <span class="smo-toggle-switch"></span>
                    <span class="smo-form-label"><?php esc_html_e('Enable Plugin Features', 'smo-social'); ?></span>
                </label>
                <p class="smo-form-help">
                    <span class="icon">⚙️</span>
                    <?php esc_html_e('Master switch to enable/disable all plugin automated features', 'smo-social'); ?>
                </p>
            </div>

            <div class="smo-form-field">
                <label class="smo-form-label" for="smo_social_timezone"><?php esc_html_e('Timezone', 'smo-social'); ?></label>
                <select name="smo_social_timezone" id="smo_social_timezone" class="smo-select">
                    <?php echo wp_timezone_choice($timezone); ?>
                </select>
            </div>

            <div class="smo-form-field">
                <label class="smo-form-label" for="smo_social_date_format"><?php esc_html_e('Date Format', 'smo-social'); ?></label>
                <select name="smo_social_date_format" id="smo_social_date_format" class="smo-select">
                    <option value="Y-m-d H:i:s" <?php selected($date_format, 'Y-m-d H:i:s'); ?>>2024-11-24 14:30:00</option>
                    <option value="m/d/Y H:i" <?php selected($date_format, 'm/d/Y H:i'); ?>>11/24/2024 14:30</option>
                    <option value="d/m/Y H:i" <?php selected($date_format, 'd/m/Y H:i'); ?>>24/11/2024 14:30</option>
                </select>
                <p class="smo-form-help">
                    <span class="icon">📅</span>
                    <?php esc_html_e('Choose how dates and times are displayed throughout the interface', 'smo-social'); ?>
                </p>
            </div>
        </div>
        <?php
    }

    /**
     * Render AI Providers Panel
     */
    private function render_ai_providers_panel() {
        $ai_provider = get_option('smo_social_primary_provider', 'huggingface');
        ?>
        <div class="smo-panel-header">
            <div class="smo-panel-title">
                <h2><?php esc_html_e('AI Provider Configuration', 'smo-social'); ?></h2>
                <p><?php esc_html_e('Configure your AI providers with API keys, URLs, and model names', 'smo-social'); ?></p>
            </div>
        </div>

        <div class="smo-settings-panel-stack">
            <div class="smo-form-group">
                <label class="smo-form-label" for="smo-primary-provider"><?php esc_html_e('Primary AI Provider', 'smo-social'); ?></label>
                <select name="smo_social_primary_provider" id="smo-primary-provider" class="smo-form-select">
                    <?php
                    if (class_exists('\SMO_Social\AI\ProvidersHelper')) {
                        $categories = \SMO_Social\AI\ProvidersHelper::get_providers_by_category();
                        foreach ($categories as $type => $category) {
                            echo '<optgroup label="' . esc_attr($category['name']) . '">';
                            foreach ($category['providers'] as $id => $provider) {
                                $selected = selected($ai_provider, $id, false);
                                echo '<option value="' . esc_attr($id) . '" ' . $selected . '>';
                                echo esc_html($provider['name']);
                                echo '</option>';
                            }
                            echo '</optgroup>';
                        }
                    } else {
                        ?>
                        <option value="huggingface" <?php selected($ai_provider, 'huggingface'); ?>>HuggingFace (Free)</option>
                        <option value="openai" <?php selected($ai_provider, 'openai'); ?>>OpenAI</option>
                        <option value="anthropic" <?php selected($ai_provider, 'anthropic'); ?>>Anthropic</option>
                        <option value="openrouter" <?php selected($ai_provider, 'openrouter'); ?>>OpenRouter</option>
                        <?php
                    }
                    ?>
                </select>
                <p class="description"><?php esc_html_e('Select which AI provider to use for content generation', 'smo-social'); ?></p>
            </div>

            <!-- Dynamic Provider Configuration Cards -->
            <?php
            if (class_exists('\SMO_Social\AI\ProvidersConfig')) {
                $all_providers = \SMO_Social\AI\ProvidersConfig::get_all_providers();

                foreach ($all_providers as $provider_id => $provider) {
                    $is_active = ($ai_provider === $provider_id);
                    $display_style = $is_active ? 'block' : 'none';
                    ?>
                    <div class="smo-form-section smo-provider-config" id="provider-config-<?php echo esc_attr($provider_id); ?>" data-provider="<?php echo esc_attr($provider_id); ?>" style="display: <?php echo $display_style; ?>;">
                        <h4 class="smo-form-section-title">
                            <span class="icon">🤖</span>
                            <?php echo esc_html($provider['name']); ?> <?php esc_html_e('Configuration', 'smo-social'); ?>
                        </h4>
                        <p class="smo-form-section-description">
                            <?php echo esc_html(!empty($provider['description']) ? $provider['description'] : sprintf(__('Configure your %s AI provider settings', 'smo-social'), $provider['name'])); ?>
                            <?php if (!empty($provider['docs_url'])): ?>
                                — <a href="<?php echo esc_url($provider['docs_url']); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Get API Key / Docs ↗', 'smo-social'); ?></a>
                            <?php endif; ?>
                        </p>

                        <div class="smo-form-grid">
                            <?php if (!empty($provider['requires_key']) && isset($provider['key_option'])):
                                $current_key = trim((string) get_option($provider['key_option'], ''));
                                $has_saved_key = ($current_key !== '');
                            ?>
                                <div class="smo-form-field required">
                                    <label class="smo-form-label" for="<?php echo esc_attr($provider['key_option']); ?>">
                                        <?php esc_html_e('API Key', 'smo-social'); ?>
                                        <?php if ($has_saved_key): ?>
                                            <span style="font-size:11px;padding:2px 6px;border-radius:4px;background:#dcfce7;color:#166534;margin-left:6px;"><?php esc_html_e('Encrypted Locally', 'smo-social'); ?></span>
                                        <?php endif; ?>
                                    </label>
                                    <input type="password"
                                           id="<?php echo esc_attr($provider['key_option']); ?>"
                                           name="<?php echo esc_attr($provider['key_option']); ?>"
                                           value=""
                                           class="smo-input smo-provider-key-input"
                                           placeholder="<?php echo esc_attr($has_saved_key ? __('•••••••• (Saved & encrypted locally — leave blank to keep)', 'smo-social') : ('Enter your ' . $provider['name'] . ' API key')); ?>"
                                           autocomplete="new-password"
                                           aria-describedby="<?php echo esc_attr($provider['key_option']); ?>-help">
                                    <p id="<?php echo esc_attr($provider['key_option']); ?>-help" class="smo-form-help">
                                        <span class="icon">🔒</span>
                                        <?php printf(__('Your %s API key is encrypted locally with AES-256 and never sent to third parties', 'smo-social'), esc_html($provider['name'])); ?>
                                    </p>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($provider['url_option'])):
                                $current_url = get_option($provider['url_option'], $provider['base_url'] ?? '');
                            ?>
                                <div class="smo-form-field">
                                    <label class="smo-form-label" for="<?php echo esc_attr($provider['url_option']); ?>">
                                        <?php esc_html_e('Endpoint Base URL', 'smo-social'); ?>
                                    </label>
                                    <input type="url"
                                           id="<?php echo esc_attr($provider['url_option']); ?>"
                                           name="<?php echo esc_attr($provider['url_option']); ?>"
                                           value="<?php echo esc_attr($current_url); ?>"
                                           class="smo-input smo-provider-url-input"
                                           placeholder="<?php echo esc_attr($provider['base_url'] ?: 'https://api.example.com/v1'); ?>">
                                    <p class="smo-form-help">
                                        <span class="icon">🌐</span>
                                        <?php esc_html_e('Base endpoint URL for API requests', 'smo-social'); ?>
                                    </p>
                                </div>
                            <?php endif; ?>

                            <?php if (isset($provider['models']) && !empty($provider['models'])): 
                                $model_option = 'smo_social_' . $provider_id . '_model';
                                $current_model = get_option($model_option, $provider['models'][0]);
                            ?>
                                <div class="smo-form-field">
                                    <label class="smo-form-label" for="<?php echo esc_attr($model_option); ?>">
                                        <?php esc_html_e('Model', 'smo-social'); ?>
                                    </label>
                                    <?php if (count($provider['models']) === 1 && in_array($provider['models'][0], array('custom', 'local-models'), true)): ?>
                                        <input type="text"
                                               name="<?php echo esc_attr($model_option); ?>"
                                               id="<?php echo esc_attr($model_option); ?>"
                                               value="<?php echo esc_attr($current_model); ?>"
                                               class="smo-input smo-provider-model-input"
                                               placeholder="<?php esc_attr_e('e.g. llama3.2 or gpt-4o-mini', 'smo-social'); ?>">
                                    <?php else: ?>
                                        <select name="<?php echo esc_attr($model_option); ?>" id="<?php echo esc_attr($model_option); ?>" class="smo-select smo-provider-model-input">
                                            <?php foreach ($provider['models'] as $model): ?>
                                                <option value="<?php echo esc_attr($model); ?>" <?php selected($current_model, $model); ?>>
                                                    <?php echo esc_html($model); ?>
                                                </option>
                                            <?php endforeach; ?>
                                            <?php if (!in_array($current_model, $provider['models'], true) && $current_model !== ''): ?>
                                                <option value="<?php echo esc_attr($current_model); ?>" selected><?php echo esc_html($current_model); ?></option>
                                            <?php endif; ?>
                                        </select>
                                    <?php endif; ?>
                                    <p class="smo-form-help">
                                        <span class="icon">🤖</span>
                                        <?php esc_html_e('Select the AI model to use for content generation', 'smo-social'); ?>
                                    </p>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div style="margin-top: 12px; display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                            <button type="button" class="smo-btn smo-btn-secondary smo-btn-sm smo-test-ai-provider-btn" data-provider="<?php echo esc_attr($provider_id); ?>">
                                <span class="dashicons dashicons-yes-alt"></span>
                                <?php esc_html_e('Test AI Connection', 'smo-social'); ?>
                            </button>
                            <span class="smo-ai-test-result" id="smo-ai-test-result-<?php echo esc_attr($provider_id); ?>" style="font-size: 13px; font-weight: 500;"></span>
                        </div>
                    </div>
                    <?php
                }
            }
            ?>
        </div>
        <?php
    }

    /**
     * Render Social Networks Panel
     */
    private function render_social_networks_panel() {
        ?>
        <div class="smo-panel-header">
            <div class="smo-panel-title">
                <h2><?php esc_html_e('Social Networks', 'smo-social'); ?></h2>
                <p><?php esc_html_e('Configure connections to your social media platforms', 'smo-social'); ?></p>
            </div>
        </div>
        <div class="smo-settings-panel-stack">
            <p><?php esc_html_e('For detailed platform connections, visit the Platforms page.', 'smo-social'); ?></p>
            <div>
                <a href="<?php echo esc_url(admin_url('admin.php?page=smo-social-platforms')); ?>" class="smo-btn smo-btn-primary">
                    <?php esc_html_e('Go to Platforms', 'smo-social'); ?>
                </a>
            </div>
        </div>
        <?php
    }

    /**
     * Render Dashboard Widgets Panel
     */
    private function render_dashboard_widgets_panel() {
        $widgets_enabled = get_option('smo_social_dashboard_widgets', array());
        ?>
        <div class="smo-panel-header">
            <div class="smo-panel-title">
                <h2><?php esc_html_e('Dashboard Widgets', 'smo-social'); ?></h2>
                <p><?php esc_html_e('Configure which widgets appear on your dashboard', 'smo-social'); ?></p>
            </div>
        </div>

        <div class="smo-form-grid">
            <div class="smo-form-field">
                <label class="smo-toggle" for="smo_social_dashboard_widgets_overview">
                    <input type="checkbox" name="smo_social_dashboard_widgets[overview]" value="1" <?php checked(isset($widgets_enabled['overview']) ? $widgets_enabled['overview'] : 1, 1); ?> class="smo-toggle-input" id="smo_social_dashboard_widgets_overview">
                    <span class="smo-toggle-switch"></span>
                    <span class="smo-form-label"><?php esc_html_e('Overview Widget', 'smo-social'); ?></span>
                </label>
                <p class="smo-form-help">
                    <span class="icon">📊</span>
                    <?php esc_html_e('Show general overview statistics on the dashboard', 'smo-social'); ?>
                </p>
            </div>

            <div class="smo-form-field">
                <label class="smo-toggle">
                    <input type="checkbox" name="smo_social_dashboard_widgets[analytics]" value="1" <?php checked(isset($widgets_enabled['analytics']) ? $widgets_enabled['analytics'] : 1, 1); ?> class="smo-toggle-input">
                    <span class="smo-toggle-switch"></span>
                    <span class="smo-form-label"><?php esc_html_e('Analytics Widget', 'smo-social'); ?></span>
                </label>
                <p class="smo-form-help">
                    <span class="icon">📈</span>
                    <?php esc_html_e('Display analytics and performance metrics', 'smo-social'); ?>
                </p>
            </div>

            <div class="smo-form-field">
                <label class="smo-toggle">
                    <input type="checkbox" name="smo_social_dashboard_widgets[schedule]" value="1" <?php checked(isset($widgets_enabled['schedule']) ? $widgets_enabled['schedule'] : 1, 1); ?> class="smo-toggle-input">
                    <span class="smo-toggle-switch"></span>
                    <span class="smo-form-label"><?php esc_html_e('Schedule Widget', 'smo-social'); ?></span>
                </label>
                <p class="smo-form-help">
                    <span class="icon">📅</span>
                    <?php esc_html_e('View and manage scheduled posts', 'smo-social'); ?>
                </p>
            </div>
        </div>
        <?php
    }

    /**
     * Render Advanced Settings Panel
     */
    private function render_advanced_settings_panel() {
        $debug_mode = get_option('smo_social_debug_mode', 0);
        $cache_ttl = get_option('smo_social_cache_ttl', 3600);
        ?>
        <div class="smo-panel-header">
            <div class="smo-panel-title">
                <h2><?php esc_html_e('Advanced Settings', 'smo-social'); ?></h2>
                <p><?php esc_html_e('Advanced configuration options for power users', 'smo-social'); ?></p>
            </div>
        </div>

        <div class="smo-form-grid two-columns">
            <div class="smo-form-field">
                <label class="smo-toggle" for="smo_social_debug_mode">
                    <input type="checkbox" name="smo_social_debug_mode" id="smo_social_debug_mode" value="1" <?php checked((int) $debug_mode, 1); ?> class="smo-toggle-input">
                    <span class="smo-toggle-switch"></span>
                    <span class="smo-form-label"><?php esc_html_e('Debug Mode', 'smo-social'); ?></span>
                </label>
                <p class="smo-form-help"><?php esc_html_e('Enable debug logging for troubleshooting', 'smo-social'); ?></p>
            </div>

            <div class="smo-form-field">
                <label class="smo-form-label" for="smo_social_cache_ttl"><?php esc_html_e('Cache Duration (seconds)', 'smo-social'); ?></label>
                <input type="number" id="smo_social_cache_ttl" name="smo_social_cache_ttl" value="<?php echo esc_attr($cache_ttl); ?>" class="smo-form-input" min="60" max="86400">
                <p class="smo-form-help"><?php esc_html_e('How long to cache previews, OpenGraph metadata & API responses (default: 3600 seconds)', 'smo-social'); ?></p>
            </div>
        </div>
        <?php
    }

    /**
     * Render Privacy-First (GDPR), Social Metadata Engine & SEO Conflict Checker Panel
     */
    private function render_privacy_and_seo_panel() {
        $inventory = class_exists('\SMO_Social\Security\PrivacyManager')
            ? \SMO_Social\Security\PrivacyManager::get_privacy_inventory()
            : array(
                'encryption_cipher' => 'AES-256-GCM',
                'tokens' => array('total' => 0),
                'logs'   => array('total' => 0),
            );
        $seo_report = class_exists('\SMO_Social\SEO\ConflictChecker')
            ? \SMO_Social\SEO\ConflictChecker::scan()
            : array('detected_plugins' => array(), 'status_summary' => '');
        $queue_status = class_exists('\SMO_Social\Scheduling\ActionSchedulerBridge')
            ? \SMO_Social\Scheduling\ActionSchedulerBridge::get_engine_status()
            : array('label' => 'WP-Cron Async Queue');

        $anonymize_ips   = (int) get_option('smo_social_gdpr_anonymize_ips', 1);
        $meta_engine_on  = (int) get_option('smo_social_enable_meta_engine', 0);
        $twitter_handle  = (string) get_option('smo_social_twitter_handle', '');
        $fediverse_actor = (string) get_option('smo_social_fediverse_creator', '');
        $keep_on_uninst  = (int) get_option('smo_social_keep_data_on_uninstall', 0);
        ?>
        <div class="smo-panel-header">
            <div class="smo-panel-title">
                <h2><?php esc_html_e('Privacy-First (GDPR), Social Metadata & SEO Conflict Checker', 'smo-social'); ?></h2>
                <p><?php esc_html_e('Zero third-party telemetry, local AES-256 token encryption, transparent token/log deletion, and automatic Yoast / RankMath / SEOPress compatibility.', 'smo-social'); ?></p>
            </div>
        </div>

        <div class="smo-settings-panel-stack" style="display:grid;gap:20px;">
            <!-- 1. GDPR & Privacy-First Card -->
            <div class="smo-form-section" style="border:1px solid #e2e8f0;border-radius:12px;padding:20px;background:#fff;">
                <h3 style="margin-top:0;display:flex;align-items:center;gap:8px;">
                    <span>🛡️</span> <?php esc_html_e('Privacy-First & GDPR Controls', 'smo-social'); ?>
                    <span style="font-size:12px;padding:3px 8px;border-radius:999px;background:#dcfce7;color:#166534;font-weight:600;">
                        <?php echo esc_html($inventory['encryption_cipher'] ?? 'AES-256'); ?> · <?php esc_html_e('Zero Telemetry', 'smo-social'); ?>
                    </span>
                </h3>
                <p class="description" style="margin-bottom:16px;">
                    <?php esc_html_e('SMO Social sends zero data to external tracking or plugin servers. All OAuth tokens and AI API keys are encrypted locally using your WordPress cryptographic salts.', 'smo-social'); ?>
                </p>

                <div class="smo-form-grid two-columns" style="margin-bottom:16px;">
                    <div class="smo-form-field">
                        <label class="smo-toggle" for="smo_social_gdpr_anonymize_ips">
                            <input type="checkbox" name="smo_social_gdpr_anonymize_ips" id="smo_social_gdpr_anonymize_ips" value="1" <?php checked($anonymize_ips, 1); ?> class="smo-toggle-input">
                            <span class="smo-toggle-switch"></span>
                            <span class="smo-form-label"><?php esc_html_e('Anonymize IP Addresses in Logs (GDPR)', 'smo-social'); ?></span>
                        </label>
                        <p class="smo-form-help"><?php esc_html_e('Masks IP addresses via wp_privacy_anonymize_ip() before writing security/audit logs.', 'smo-social'); ?></p>
                    </div>

                    <div class="smo-form-field">
                        <label class="smo-toggle" for="smo_social_keep_data_on_uninstall">
                            <input type="checkbox" name="smo_social_keep_data_on_uninstall" id="smo_social_keep_data_on_uninstall" value="1" <?php checked($keep_on_uninst, 1); ?> class="smo-toggle-input">
                            <span class="smo-toggle-switch"></span>
                            <span class="smo-form-label"><?php esc_html_e('Retain Data on Plugin Uninstall', 'smo-social'); ?></span>
                        </label>
                        <p class="smo-form-help"><?php esc_html_e('When off (default), uninstalling SMO Social permanently deletes all smo_* tables, tokens, and options.', 'smo-social'); ?></p>
                    </div>
                </div>

                <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;padding:14px;border-radius:10px;background:#f8fafc;border:1px solid #e2e8f0;">
                    <div style="flex:1;min-width:220px;">
                        <strong id="smo-privacy-token-count"><?php echo (int) ($inventory['tokens']['total'] ?? 0); ?></strong>
                        <?php esc_html_e('stored encrypted tokens & API secrets', 'smo-social'); ?> ·
                        <strong id="smo-privacy-log-count"><?php echo (int) ($inventory['logs']['total'] ?? 0); ?></strong>
                        <?php esc_html_e('activity & security log entries', 'smo-social'); ?>
                        <div style="font-size:12px;color:#64748b;margin-top:2px;">
                            <?php esc_html_e('Queue Engine:', 'smo-social'); ?> <strong><?php echo esc_html($queue_status['label']); ?></strong>
                        </div>
                    </div>
                    <button type="button" class="smo-btn smo-btn-secondary" id="smo-purge-all-logs">
                        🗑️ <?php esc_html_e('Delete All Logs', 'smo-social'); ?>
                    </button>
                    <button type="button" class="smo-btn smo-btn-secondary" id="smo-purge-all-tokens" style="border-color:#fca5a5;color:#b91c1c;">
                        🔑 <?php esc_html_e('Delete All Stored Tokens & Keys', 'smo-social'); ?>
                    </button>
                </div>
            </div>

            <!-- 2. Social-Focused Metadata Engine & SEO Conflict Checker -->
            <div class="smo-form-section" style="border:1px solid #e2e8f0;border-radius:12px;padding:20px;background:#fff;">
                <h3 style="margin-top:0;display:flex;align-items:center;gap:8px;">
                    <span>🏷️</span> <?php esc_html_e('Social Metadata Engine & SEO Plugin Conflict Checker', 'smo-social'); ?>
                </h3>
                <div id="smo-seo-conflict-banner" style="padding:12px 14px;border-radius:8px;background:<?php echo !empty($seo_report['multiple_seo_conflict']) ? '#fef2f2' : '#f0fdf4'; ?>;border:1px solid <?php echo !empty($seo_report['multiple_seo_conflict']) ? '#fecaca' : '#bbf7d0'; ?>;color:<?php echo !empty($seo_report['multiple_seo_conflict']) ? '#991b1b' : '#166534'; ?>;margin-bottom:16px;font-size:13px;">
                    <strong><?php esc_html_e('Yoast / RankMath / SEOPress Check:', 'smo-social'); ?></strong>
                    <span id="smo-seo-conflict-summary"><?php echo esc_html($seo_report['status_summary'] ?? ''); ?></span>
                </div>

                <div class="smo-form-grid two-columns">
                    <div class="smo-form-field">
                        <label class="smo-toggle" for="smo_social_enable_meta_engine">
                            <input type="checkbox" name="smo_social_enable_meta_engine" id="smo_social_enable_meta_engine" value="1" <?php checked($meta_engine_on, 1); ?> class="smo-toggle-input">
                            <span class="smo-toggle-switch"></span>
                            <span class="smo-form-label"><?php esc_html_e('Enable Social Metadata Engine (OpenGraph, Twitter Cards & Niche Tags)', 'smo-social'); ?></span>
                        </label>
                        <p class="smo-form-help"><?php esc_html_e('Outputs og:*, twitter:*, and extended niche tags on singular posts, automatically yielding when Yoast, Rank Math, or SEOPress is active.', 'smo-social'); ?></p>
                    </div>

                    <div class="smo-form-field">
                        <label class="smo-form-label" for="smo_social_twitter_handle"><?php esc_html_e('X / Twitter @site Handle', 'smo-social'); ?></label>
                        <input type="text" id="smo_social_twitter_handle" name="smo_social_twitter_handle" value="<?php echo esc_attr($twitter_handle); ?>" class="smo-form-input" placeholder="@yourbrand">
                    </div>

                    <div class="smo-form-field">
                        <label class="smo-form-label" for="smo_social_fediverse_creator"><?php esc_html_e('Mastodon / Fediverse Creator Tag', 'smo-social'); ?></label>
                        <input type="text" id="smo_social_fediverse_creator" name="smo_social_fediverse_creator" value="<?php echo esc_attr($fediverse_actor); ?>" class="smo-form-input" placeholder="@you@mastodon.social">
                        <p class="smo-form-help"><?php esc_html_e('Extended niche metadata (fediverse:creator) for Mastodon author attribution.', 'smo-social'); ?></p>
                    </div>

                    <div class="smo-form-field" style="display:flex;align-items:flex-end;">
                        <button type="button" class="smo-btn smo-btn-secondary" id="smo-rescan-seo-conflicts">
                            🔍 <?php esc_html_e('Re-scan Yoast / RankMath / SEOPress Conflicts', 'smo-social'); ?>
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render modals
     */
    private function render_modals() {
        ?>
        <!-- Import Settings Modal -->
        <div class="smo-modal" id="smo-import-modal" style="display: none;">
            <div class="smo-modal-overlay"></div>
            <div class="smo-modal-content">
                <div class="smo-modal-header">
                    <h3><?php esc_html_e('Import Settings', 'smo-social'); ?></h3>
                    <button class="smo-modal-close">&times;</button>
                </div>
                <div class="smo-modal-body">
                    <textarea id="smo-import-data" class="smo-form-textarea" placeholder="<?php esc_attr_e('Paste exported settings JSON here...', 'smo-social'); ?>"></textarea>
                </div>
                <div class="smo-modal-footer">
                    <button class="smo-btn smo-btn-secondary smo-modal-close"><?php esc_html_e('Cancel', 'smo-social'); ?></button>
                    <button class="smo-btn smo-btn-primary" id="smo-do-import"><?php esc_html_e('Import', 'smo-social'); ?></button>
                </div>
            </div>
        </div>

        <script>
        jQuery(document).ready(function($) {
            // Switch visible AI provider configuration card
            $('#smo-primary-provider').on('change', function() {
                const selected = $(this).val();
                $('.smo-provider-config').hide();
                $('#provider-config-' + selected).fadeIn(150);
            });

            // Live Test AI Provider Connection button
            $(document).on('click', '.smo-test-ai-provider-btn', function() {
                const $btn = $(this);
                const provider = $btn.data('provider');
                const $section = $('#provider-config-' + provider);
                const apiKey = $section.find('.smo-provider-key-input').val() || '';
                const apiUrl = $section.find('.smo-provider-url-input').val() || '';
                const model = $section.find('.smo-provider-model-input').val() || '';
                const $res = $('#smo-ai-test-result-' + provider);
                const nonce = (window.smoContentImportEnhanced && window.smoContentImportEnhanced.nonce)
                    || (window.smo_social_ajax && window.smo_social_ajax.nonce) || '';

                $btn.prop('disabled', true);
                $res.css('color', '#475569').text('<?php echo esc_js(__('Testing connection...', 'smo-social')); ?>');

                $.post(ajaxurl, {
                    action: 'smo_test_ai_provider',
                    nonce: nonce,
                    provider: provider,
                    api_key: apiKey,
                    api_url: apiUrl,
                    model: model
                }, function(response) {
                    if (response && response.success) {
                        const msg = (response.data && response.data.message) || response.message || '<?php echo esc_js(__('Connection verified!', 'smo-social')); ?>';
                        $res.css('color', '#15803d').text('✓ ' + msg);
                        if (window.smoShowNotification) {
                            window.smoShowNotification(msg, 'success');
                        }
                    } else {
                        const err = (response && response.data && (response.data.message || response.data)) || '<?php echo esc_js(__('Connection test failed.', 'smo-social')); ?>';
                        $res.css('color', '#dc2626').text('✗ ' + err);
                    }
                }).fail(function(xhr) {
                    let err = '<?php echo esc_js(__('Connection test failed.', 'smo-social')); ?>';
                    if (xhr && xhr.responseJSON && xhr.responseJSON.data) {
                        err = xhr.responseJSON.data.message || xhr.responseJSON.data || err;
                    }
                    $res.css('color', '#dc2626').text('✗ ' + err);
                }).always(function() {
                    $btn.prop('disabled', false);
                });
            });

            // Quick Actions on Settings page
            $('#smo-clear-cache').on('click', function() {
                const nonce = (window.smo_social_ajax && window.smo_social_ajax.nonce) || '';
                $.post(ajaxurl, { action: 'smo_clear_transients', nonce: nonce }, function() {
                    if (window.smoShowNotification) {
                        window.smoShowNotification('<?php echo esc_js(__('Plugin cache cleared.', 'smo-social')); ?>', 'success');
                    }
                });
            });

            // Transparent GDPR Purge All Logs
            $('#smo-purge-all-logs').on('click', function() {
                if (!confirm('<?php echo esc_js(__('Permanently delete all SMO Social activity, health, and security logs?', 'smo-social')); ?>')) {
                    return;
                }
                const nonce = (window.smoContentImportEnhanced && window.smoContentImportEnhanced.nonce)
                    || (window.smo_social_ajax && window.smo_social_ajax.nonce) || '';
                $.post(ajaxurl, { action: 'smo_privacy_purge_logs', nonce: nonce }, function(res) {
                    if (res && res.success) {
                        $('#smo-privacy-log-count').text(res.data.inventory.logs.total);
                        if (window.smoShowNotification) {
                            window.smoShowNotification(res.data.message, 'success');
                        }
                    }
                });
            });

            // Transparent GDPR Purge All Tokens & Secrets
            $('#smo-purge-all-tokens').on('click', function() {
                if (!confirm('<?php echo esc_js(__('Permanently delete ALL stored OAuth platform tokens and encrypted AI API keys?', 'smo-social')); ?>')) {
                    return;
                }
                const nonce = (window.smoContentImportEnhanced && window.smoContentImportEnhanced.nonce)
                    || (window.smo_social_ajax && window.smo_social_ajax.nonce) || '';
                $.post(ajaxurl, { action: 'smo_privacy_purge_tokens', nonce: nonce, include_ai: '1' }, function(res) {
                    if (res && res.success) {
                        $('#smo-privacy-token-count').text(res.data.inventory.tokens.total);
                        $('#active-providers .smo-stat-value, #connected-platforms .smo-stat-value').text('0');
                        if (window.smoShowNotification) {
                            window.smoShowNotification(res.data.message, 'success');
                        }
                    }
                });
            });

            // Re-scan Yoast / RankMath / SEOPress Conflicts
            $('#smo-rescan-seo-conflicts').on('click', function() {
                const nonce = (window.smoContentImportEnhanced && window.smoContentImportEnhanced.nonce)
                    || (window.smo_social_ajax && window.smo_social_ajax.nonce) || '';
                $.post(ajaxurl, { action: 'smo_check_seo_conflicts', nonce: nonce }, function(res) {
                    if (res && res.success && res.data) {
                        $('#smo-seo-conflict-summary').text(res.data.status_summary || '');
                        if (window.smoShowNotification) {
                            window.smoShowNotification(res.data.status_summary, 'info');
                        }
                    }
                });
            });

            $('#smo-test-connections').on('click', function() {
                $('.smo-tab-link[data-tab="ai-providers"]').trigger('click');
                const activeProvider = $('#smo-primary-provider').val();
                const $activeBtn = $('#provider-config-' + activeProvider + ' .smo-test-ai-provider-btn');
                if ($activeBtn.length) {
                    $activeBtn.trigger('click');
                }
            });

            $('#smo-view-logs').on('click', function() {
                window.location.href = '<?php echo esc_url(admin_url('admin.php?page=smo-social-tools')); ?>';
            });

            $('#smo-import-settings').on('click', function() {
                $('#smo-import-modal').show();
            });
            $('#smo-import-modal .smo-modal-close, #smo-import-modal .smo-modal-overlay').on('click', function() {
                $('#smo-import-modal').hide();
            });
        });
        </script>
        <?php
    }
}