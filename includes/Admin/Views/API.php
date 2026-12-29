<?php
/**
 * API Management View
 *
 * API key management and monitoring with modern gradient design
 * 
 * @package SMO_Social
 * @subpackage Admin/Views
 * @since 1.0.0
 */

/** @var \SMOSocial\Admin\Admin $this */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Get API data
$smosocial_api_keys = $this->get_api_keys();
$smosocial_api_usage = $this->get_api_usage();

// Use sanitizer helper
$smosocial_sanitizer = '\SMOSocial\Admin\Helpers\ViewDataSanitizer';

// Normalize API keys
$smosocial_api_keys = array_map(function($smosocial_key) use ($smosocial_sanitizer) {
    return $smosocial_sanitizer::normalize_api_key($smosocial_key);
}, $smosocial_api_keys ?: array());

// Calculate stats
$smosocial_total_keys = count($smosocial_api_keys);
$smosocial_active_keys = $smosocial_sanitizer::safe_count($smosocial_api_keys, 'status', 'active');
$smosocial_total_requests = $smosocial_sanitizer::safe_sum($smosocial_api_usage ?: array(), 'requests');
$smosocial_avg_response_time = $smosocial_sanitizer::safe_average($smosocial_api_usage ?: array(), 'avg_response_time');

// Use Common Layout
if (class_exists('\SMOSocial\Admin\Views\Common\AppLayout')) {
    \SMOSocial\Admin\Views\Common\AppLayout::render_start('api', __('API Management', 'smo-social'));
}
?>

<!-- Modern Gradient Header -->
<div class="smo-import-header">
    <div class="smo-header-content">
        <h1 class="smo-page-title">
            <span class="smo-icon">🔌</span>
            <?php esc_html_e('API Management', 'smo-social'); ?>
        </h1>
        <p class="smo-page-subtitle">
            <?php esc_html_e('Manage API keys and monitor usage', 'smo-social'); ?>
        </p>
    </div>
    <div class="smo-header-actions">
        <button type="button" class="smo-btn smo-btn-secondary" id="smo-view-docs">
            <span class="dashicons dashicons-book"></span>
            <?php esc_html_e('View Docs', 'smo-social'); ?>
        </button>
        <button type="button" class="smo-btn smo-btn-primary" id="smo-generate-api-key">
            <span class="dashicons dashicons-plus"></span>
            <?php esc_html_e('Generate API Key', 'smo-social'); ?>
        </button>
    </div>
</div>

<!-- Dashboard Stats Overview -->
<div class="smo-import-dashboard">
    <div class="smo-stats-grid">
        <div class="smo-stat-card smo-stat-gradient-1">
            <div class="smo-stat-icon">
                <span class="dashicons dashicons-admin-network"></span>
            </div>
            <div class="smo-stat-content">
                <h3 class="smo-stat-number"><?php echo esc_html($smosocial_total_keys); ?></h3>
                <p class="smo-stat-label"><?php esc_html_e('Total API Keys', 'smo-social'); ?></p>
                <span class="smo-stat-trend">🔑 All Time</span>
            </div>
        </div>

        <div class="smo-stat-card smo-stat-gradient-2">
            <div class="smo-stat-icon">
                <span class="dashicons dashicons-yes-alt"></span>
            </div>
            <div class="smo-stat-content">
                <h3 class="smo-stat-number"><?php echo esc_html($smosocial_active_keys); ?></h3>
                <p class="smo-stat-label"><?php esc_html_e('Active Keys', 'smo-social'); ?></p>
                <span class="smo-stat-trend">✅ Current</span>
            </div>
        </div>

        <div class="smo-stat-card smo-stat-gradient-3">
            <div class="smo-stat-icon">
                <span class="dashicons dashicons-chart-bar"></span>
            </div>
            <div class="smo-stat-content">
                <h3 class="smo-stat-number"><?php echo number_format($smosocial_total_requests); ?></h3>
                <p class="smo-stat-label"><?php esc_html_e('Total Requests', 'smo-social'); ?></p>
                <span class="smo-stat-trend">📊 All Time</span>
            </div>
        </div>

        <div class="smo-stat-card smo-stat-gradient-4">
            <div class="smo-stat-icon">
                <span class="dashicons dashicons-performance"></span>
            </div>
            <div class="smo-stat-content">
                <h3 class="smo-stat-number"><?php echo number_format($smosocial_avg_response_time, 0); ?>ms</h3>
                <p class="smo-stat-label"><?php esc_html_e('Avg Response', 'smo-social'); ?></p>
                <span class="smo-stat-trend">⚡ Speed</span>
            </div>
        </div>
    </div>
</div>

<!-- Quick Actions Bar -->
<div class="smo-quick-actions">
    <button class="smo-quick-action-btn" id="smo-filter-active">
        <span class="dashicons dashicons-yes-alt"></span>
        <span><?php esc_html_e('Active Keys', 'smo-social'); ?></span>
    </button>
    <button class="smo-quick-action-btn" id="smo-filter-inactive">
        <span class="dashicons dashicons-dismiss"></span>
        <span><?php esc_html_e('Inactive Keys', 'smo-social'); ?></span>
    </button>
    <button class="smo-quick-action-btn" id="smo-view-usage">
        <span class="dashicons dashicons-chart-line"></span>
        <span><?php esc_html_e('View Usage', 'smo-social'); ?></span>
    </button>
    <button class="smo-quick-action-btn" id="smo-refresh-stats">
        <span class="dashicons dashicons-update"></span>
        <span><?php esc_html_e('Refresh', 'smo-social'); ?></span>
    </button>
</div>

<!-- API Keys Table -->
<div class="smo-card">
    <div class="smo-card-header">
        <h2 class="smo-card-title">
            <span class="dashicons dashicons-admin-network"></span>
            <?php esc_html_e('API Keys', 'smo-social'); ?>
        </h2>
    </div>
    <div class="smo-card-body">
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th><?php esc_html_e('Name', 'smo-social'); ?></th>
                    <th><?php esc_html_e('Key', 'smo-social'); ?></th>
                    <th><?php esc_html_e('Permissions', 'smo-social'); ?></th>
                    <th><?php esc_html_e('Created', 'smo-social'); ?></th>
                    <th><?php esc_html_e('Last Used', 'smo-social'); ?></th>
                    <th><?php esc_html_e('Actions', 'smo-social'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($smosocial_api_keys)): ?>
                    <?php foreach ($smosocial_api_keys as $smosocial_key): ?>
                        <tr>
                            <td><strong><?php echo esc_html($smosocial_key['name']); ?></strong></td>
                            <td>
                                <code class="smo-code">
                                    <?php echo esc_html(substr($smosocial_key['key'], 0, 20) . '...'); ?>
                                </code>
                            </td>
                            <td><?php echo esc_html(implode(', ', $smosocial_key['permissions'])); ?></td>
                            <td><?php echo esc_html($smosocial_key['created']); ?></td>
                            <td><?php echo esc_html($smosocial_key['last_used']); ?></td>
                            <td>
                                <button type="button" class="button button-small smo-copy-key"
                                    data-key="<?php echo esc_attr($smosocial_key['key']); ?>">
                                    <?php esc_html_e('Copy', 'smo-social'); ?>
                                </button>
                                <button type="button" class="button button-small button-link-delete smo-revoke-key"
                                    data-key-id="<?php echo esc_attr($smosocial_key['id']); ?>">
                                    <?php esc_html_e('Revoke', 'smo-social'); ?>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" class="smo-empty-state">
                            <p><?php esc_html_e('No API keys found. Generate your first API key to get started!', 'smo-social'); ?></p>
                            <button class="smo-btn smo-btn-primary" id="smo-generate-first-key">
                                <span class="dashicons dashicons-plus"></span>
                                <?php esc_html_e('Generate API Key', 'smo-social'); ?>
                            </button>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- API Usage -->
<div class="smo-card">
    <div class="smo-card-header">
        <h2 class="smo-card-title">
            <span class="dashicons dashicons-chart-bar"></span>
            <?php esc_html_e('API Usage Statistics', 'smo-social'); ?>
        </h2>
    </div>
    <div class="smo-card-body">
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th><?php esc_html_e('Endpoint', 'smo-social'); ?></th>
                    <th><?php esc_html_e('Requests', 'smo-social'); ?></th>
                    <th><?php esc_html_e('Success Rate', 'smo-social'); ?></th>
                    <th><?php esc_html_e('Avg Response Time', 'smo-social'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($smosocial_api_usage)): ?>
                    <?php foreach ($smosocial_api_usage as $smosocial_endpoint => $smosocial_usage): ?>
                        <?php
                        $smosocial_requests = $smosocial_sanitizer::safe_get($smosocial_usage, 'requests', 0);
                        $smosocial_success_rate = $smosocial_sanitizer::safe_get($smosocial_usage, 'success_rate', 0);
                        $smosocial_avg_response_time = $smosocial_sanitizer::safe_get($smosocial_usage, 'avg_response_time', 0);
                        ?>
                        <tr>
                            <td><code><?php echo esc_html($smosocial_endpoint); ?></code></td>
                            <td><?php echo number_format($smosocial_requests); ?></td>
                            <td>
                                <span class="smo-status-badge <?php echo $smosocial_success_rate >= 95 ? 'smo-status-published' : 'smo-status-warning'; ?>">
                                    <?php echo number_format($smosocial_success_rate, 1); ?>%
                                </span>
                            </td>
                            <td><?php echo number_format($smosocial_avg_response_time, 2); ?>ms</td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="4" class="smo-empty-state">
                            <p><?php esc_html_e('No API usage data available yet.', 'smo-social'); ?></p>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- API Documentation -->
<div class="smo-card">
    <div class="smo-card-header">
        <h2 class="smo-card-title">
            <span class="dashicons dashicons-book"></span>
            <?php esc_html_e('API Documentation', 'smo-social'); ?>
        </h2>
    </div>
    <div class="smo-card-body">
        <div class="smo-api-endpoints">
            <div class="smo-api-endpoint">
                <h4>POST /wp-json/smo-social/v1/posts</h4>
                <p><?php esc_html_e('Create a new social media post', 'smo-social'); ?></p>
                <pre><code>{
  "content": "Post content",
  "platforms": ["twitter", "facebook"],
  "scheduled_time": "2024-01-01 12:00:00"
}</code></pre>
            </div>

            <div class="smo-api-endpoint">
                <h4>GET /wp-json/smo-social/v1/posts</h4>
                <p><?php esc_html_e('Retrieve scheduled posts', 'smo-social'); ?></p>
            </div>

            <div class="smo-api-endpoint">
                <h4>GET /wp-json/smo-social/v1/analytics</h4>
                <p><?php esc_html_e('Get analytics data', 'smo-social'); ?></p>
            </div>
        </div>
    </div>
</div>

<?php
if (class_exists('\SMOSocial\Admin\Views\Common\AppLayout')) {
    \SMOSocial\Admin\Views\Common\AppLayout::render_end();
}
?>

<script>
jQuery(document).ready(function($) {
    // Generate new API key
    $('#smo-generate-api-key, #smo-generate-first-key').on('click', function() {
        const keyName = prompt('<?php echo esc_js(__("Enter a name for the API key:", "smo-social")); ?>');
        if (keyName) {
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'smo_generate_api_key',
                    name: keyName,
                    nonce: '<?php echo esc_js(wp_create_nonce("smo_api_nonce")); ?>'
                },
                success: function(response) {
                    if (response.success) {
                        alert('<?php echo esc_js(__("API key generated successfully!", "smo-social")); ?>');
                        location.reload();
                    } else {
                        alert('<?php echo esc_js(__("Error generating API key", "smo-social")); ?>');
                    }
                }
            });
        }
    });

    // Copy API key
    $('.smo-copy-key').on('click', function() {
        const key = $(this).data('key');
        navigator.clipboard.writeText(key).then(function() {
            alert('<?php echo esc_js(__("API key copied to clipboard!", "smo-social")); ?>');
        });
    });

    // Revoke API key
    $('.smo-revoke-key').on('click', function() {
        if (confirm('<?php echo esc_js(__("Are you sure you want to revoke this API key?", "smo-social")); ?>')) {
            const keyId = $(this).data('key-id');

            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'smo_revoke_api_key',
                    key_id: keyId,
                    nonce: '<?php echo esc_js(wp_create_nonce("smo_api_nonce")); ?>'
                },
                success: function(response) {
                    if (response.success) {
                        location.reload();
                    }
                }
            });
        }
    });

    // View documentation
    $('#smo-view-docs').on('click', function() {
        const targetScroll = $('.smo-api-endpoints').offset().top - 100;
        if (window.smoPrefersReducedMotion && window.smoPrefersReducedMotion()) {
            $('html, body').scrollTop(targetScroll);
        } else {
            $('html, body').animate({
                scrollTop: targetScroll
            }, 500);
        }
    });

    // Refresh stats
    $('#smo-refresh-stats').on('click', function() {
        location.reload();
    });
});
</script>