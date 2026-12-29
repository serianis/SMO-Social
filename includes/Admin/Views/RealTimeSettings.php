<?php
/**
 * Real-Time Settings Page
 * Διαχείριση του νέου REST API polling system
 */

if (!defined('ABSPATH')) {
    exit;
}

// Get current settings
$smosocial_real_time_config = get_option('smo_realtime_config', [
    'enabled' => true,
    'method' => 'rest_api_polling',
    'default_poll_interval' => 5,
    'max_channels_per_user' => 10,
    'debug_mode' => false
]);

// Get system status
$smosocial_real_time_manager = isset($GLOBALS['smosocial_real_time_manager']) ? $GLOBALS['smosocial_real_time_manager'] : null;
$status = $smosocial_real_time_manager ? $smosocial_real_time_manager->get_status() : null;

// Get statistics
$smosocial_statistics = $smosocial_real_time_manager ? $smosocial_real_time_manager->get_statistics() : null;
?>

<div class="wrap">
    <h1><?php esc_html_e('SMO Social Real-Time Settings', 'smo-social'); ?></h1>
    
    <?php if (isset($_GET['settings-updated'])): ?>
        <div class="notice notice-success is-dismissible">
            <p><?php esc_html_e('Settings saved successfully.', 'smo-social'); ?></p>
        </div>
    <?php endif; ?>

    <div class="notice notice-info">
        <p><strong><?php esc_html_e('Migration Notice:', 'smo-social'); ?></strong> 
        <?php esc_html_e('The WebSocket system has been replaced with a WordPress-native REST API polling system. This provides better compatibility, reliability, and works on all hosting environments without requiring external servers.', 'smo-social'); ?></p>
    </div>

    <form method="post" action="options.php">
        <?php settings_fields('smo_realtime_config'); ?>
        <?php do_settings_sections('smo_realtime_config'); ?>

        <table class="form-table">
            <tr>
                <th scope="row"><?php esc_html_e('Real-Time System', 'smo-social'); ?></th>
                <td>
                    <label>
                        <input type="checkbox" name="smo_realtime_config[enabled]" value="1" 
                               <?php checked($smosocial_real_time_config['enabled'], true); ?>>
                        <?php esc_html_e('Enable real-time features', 'smo-social'); ?>
                    </label>
                    <p class="description"><?php esc_html_e('Enable/disable real-time notifications and updates.', 'smo-social'); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e('Polling Interval', 'smo-social'); ?></th>
                <td>
                    <input type="number" name="smo_realtime_config[default_poll_interval]" 
                           value="<?php echo esc_attr($smosocial_real_time_config['default_poll_interval']); ?>" 
                           min="2" max="30" class="small-text">
                    <p class="description"><?php esc_html_e('Time in seconds between polling requests (2-30 seconds).', 'smo-social'); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e('Max Channels per User', 'smo-social'); ?></th>
                <td>
                    <input type="number" name="smo_realtime_config[max_channels_per_user]" 
                           value="<?php echo esc_attr($smosocial_real_time_config['max_channels_per_user']); ?>" 
                           min="1" max="50" class="small-text">
                    <p class="description"><?php esc_html_e('Maximum number of channels a user can subscribe to.', 'smo-social'); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e('Debug Mode', 'smo-social'); ?></th>
                <td>
                    <label>
                        <input type="checkbox" name="smo_realtime_config[debug_mode]" value="1" 
                               <?php checked($smosocial_real_time_config['debug_mode'], true); ?>>
                        <?php esc_html_e('Enable debug logging', 'smo-social'); ?>
                    </label>
                    <p class="description"><?php esc_html_e('Log real-time system activity to WordPress debug log.', 'smo-social'); ?></p>
                </td>
            </tr>
        </table>

        <?php submit_button(__('Save Settings', 'smo-social')); ?>
    </form>

    <!-- System Status -->
    <div class="card">
        <h2><?php esc_html_e('System Status', 'smo-social'); ?></h2>
        <?php if ($status): ?>
            <table class="widefat">
                <tr>
                    <td><?php esc_html_e('System Enabled', 'smo-social'); ?></td>
                    <td><?php echo $status['enabled'] ? '✓' : '✗'; ?></td>
                </tr>
                <tr>
                    <td><?php esc_html_e('Method', 'smo-social'); ?></td>
                    <td><?php echo esc_html($status['method']); ?></td>
                </tr>
                <tr>
                    <td><?php esc_html_e('Initialized', 'smo-social'); ?></td>
                    <td><?php echo $status['initialized'] ? '✓' : '✗'; ?></td>
                </tr>
                <tr>
                    <td><?php esc_html_e('Components', 'smo-social'); ?></td>
                    <td>
                        <?php foreach ($status['components'] as $smosocial_component => $status): ?>
                            <div><?php echo esc_html($smosocial_component); ?>: <?php echo $status ? '✓' : '✗'; ?></div>
                        <?php endforeach; ?>
                    </td>
                </tr>
            </table>
        <?php else: ?>
            <p class="description"><?php esc_html_e('Real-time system is not initialized. Please check plugin activation.', 'smo-social'); ?></p>
        <?php endif; ?>
    </div>

    <!-- Statistics -->
    <?php if ($smosocial_statistics): ?>
    <div class="card">
        <h2><?php esc_html_e('Statistics', 'smo-social'); ?></h2>
        <table class="widefat">
            <tr>
                <td><?php esc_html_e('Data Manager', 'smo-social'); ?></td>
                <td>
                    <div><?php esc_html_e('Total Messages', 'smo-social'); ?>: <?php echo esc_html($smosocial_statistics['data_manager']['total_messages']); ?></div>
                    <div><?php esc_html_e('Total Channels', 'smo-social'); ?>: <?php echo esc_html($smosocial_statistics['data_manager']['total_channels']); ?></div>
                    <div><?php esc_html_e('Total Subscribers', 'smo-social'); ?>: <?php echo esc_html($smosocial_statistics['data_manager']['total_subscribers']); ?></div>
                </td>
            </tr>
            <tr>
                <td><?php esc_html_e('Polling Manager', 'smo-social'); ?></td>
                <td>
                    <div><?php esc_html_e('Total Sessions', 'smo-social'); ?>: <?php echo esc_html($smosocial_statistics['polling_manager']['total_sessions']); ?></div>
                    <div><?php esc_html_e('Active Sessions', 'smo-social'); ?>: <?php echo esc_html($smosocial_statistics['polling_manager']['active_sessions']); ?></div>
                    <div><?php esc_html_e('Total Requests', 'smo-social'); ?>: <?php echo esc_html($smosocial_statistics['polling_manager']['total_requests']); ?></div>
                </td>
            </tr>
        </table>
    </div>
    <?php endif; ?>

    <!-- Migration Tools -->
    <div class="card">
        <h2><?php esc_html_e('Migration Tools', 'smo-social'); ?></h2>
        <p class="description"><?php esc_html_e('Use these tools to migrate from the old WebSocket system or troubleshoot issues.', 'smo-social'); ?></p>
        
        <form method="post" action="">
            <input type="hidden" name="smo_realtime_action" value="migrate">
            <?php wp_nonce_field('smo_realtime_migration'); ?>
            <input type="submit" class="button button-primary" value="<?php esc_attr_e('Run Migration', 'smo-social'); ?>">
        </form>

        <form method="post" action="" style="margin-top: 10px;">
            <input type="hidden" name="smo_realtime_action" value="rollback">
            <?php wp_nonce_field('smo_realtime_rollback'); ?>
            <input type="submit" class="button" value="<?php esc_attr_e('Rollback Migration', 'smo-social'); ?>">
        </form>

        <form method="post" action="" style="margin-top: 10px;">
            <input type="hidden" name="smo_realtime_action" value="cleanup">
            <?php wp_nonce_field('smo_realtime_cleanup'); ?>
            <input type="submit" class="button" value="<?php esc_attr_e('Cleanup Old Files', 'smo-social'); ?>">
        </form>
    </div>

    <!-- Test Tools -->
    <div class="card">
        <h2><?php esc_html_e('Test Tools', 'smo-social'); ?></h2>
        <p class="description"><?php esc_html_e('Test the real-time system functionality.', 'smo-social'); ?></p>
        
        <form method="post" action="">
            <input type="hidden" name="smo_realtime_action" value="test">
            <?php wp_nonce_field('smo_realtime_test'); ?>
            <input type="submit" class="button button-secondary" value="<?php esc_attr_e('Test Real-Time System', 'smo-social'); ?>">
        </form>

        <?php if (isset($_POST['smo_realtime_action'], $_POST['_wpnonce']) && $_POST['smo_realtime_action'] === 'test' &&
                wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'smo_realtime_test')): ?>
        <div style="margin-top: 10px; padding: 10px; background: #f0f0f0; border-left: 4px solid #0073aa;">
            <h3><?php esc_html_e('Test Results:', 'smo-social'); ?></h3>
            <?php
            if ($smosocial_real_time_manager) {
                $smosocial_test_results = $smosocial_real_time_manager->get_status();
                echo '<pre>' . esc_html(wp_json_encode($smosocial_test_results, JSON_PRETTY_PRINT)) . '</pre>';
            }
            ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Documentation -->
    <div class="card">
        <h2><?php esc_html_e('Documentation', 'smo-social'); ?></h2>
        <h3><?php esc_html_e('What Changed:', 'smo-social'); ?></h3>
        <ul>
            <li><?php esc_html_e('WebSocket server replaced with WordPress REST API polling', 'smo-social'); ?></li>
            <li><?php esc_html_e('No external server dependencies required', 'smo-social'); ?></li>
            <li><?php esc_html_e('Works on all WordPress hosting environments', 'smo-social'); ?></li>
            <li><?php esc_html_e('Better error handling and reliability', 'smo-social'); ?></li>
        </ul>

        <h3><?php esc_html_e('Benefits:', 'smo-social'); ?></h3>
        <ul>
            <li><?php esc_html_e('No external server setup required', 'smo-social'); ?></li>
            <li><?php esc_html_e('No sockets extension configuration needed', 'smo-social'); ?></li>
            <li><?php esc_html_e('Works on shared hosting', 'smo-social'); ?></li>
            <li><?php esc_html_e('Better performance and scalability', 'smo-social'); ?></li>
        </ul>

        <h3><?php esc_html_e('API Endpoints:', 'smo-social'); ?></h3>
        <p><?php esc_html_e('New REST API endpoints available:', 'smo-social'); ?></p>
        <ul>
            <li><code>/wp-json/smo-social/v1/realtime/subscribe</code> - <?php esc_html_e('Subscribe to channel', 'smo-social'); ?></li>
            <li><code>/wp-json/smo-social/v1/realtime/unsubscribe</code> - <?php esc_html_e('Unsubscribe from channel', 'smo-social'); ?></li>
            <li><code>/wp-json/smo-social/v1/realtime/messages</code> - <?php esc_html_e('Get messages', 'smo-social'); ?></li>
            <li><code>/wp-json/smo-social/v1/realtime/publish</code> - <?php esc_html_e('Publish message', 'smo-social'); ?></li>
            <li><code>/wp-json/smo-social/v1/realtime/status</code> - <?php esc_html_e('Get system status', 'smo-social'); ?></li>
        </ul>
    </div>
</div>