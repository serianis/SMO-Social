<?php
/**
 * SMO Social Health Monitoring Dashboard
 * Real-time platform health monitoring and status visualization
 */

if (!defined('ABSPATH')) {
    exit;
}

// Use Common Layout
if (class_exists('\SMOSocial\Admin\Views\Common\AppLayout')) {
    \SMOSocial\Admin\Views\Common\AppLayout::render_start('health-monitoring', __('Health Monitoring', 'smo-social'));
}

// Get platform manager and current health data
$smosocial_platform_manager = new \SMOSocial\Platforms\Manager();
$smosocial_platforms = $smosocial_platform_manager->get_platforms();
$smosocial_health_data = array();
$smosocial_overall_health = array(
    'healthy' => 0,
    'warning' => 0,
    'critical' => 0,
    'total' => 0
);

// Get latest health data for each platform
$smosocial_sanitizer = '\SMOSocial\Admin\Helpers\ViewDataSanitizer';
foreach ($smosocial_platforms as $smosocial_platform_slug => $smosocial_platform) {
    $smosocial_health_cache_key = 'smo_health_status_' . $smosocial_platform_slug;
    $smosocial_cached_health = get_transient($smosocial_health_cache_key);
    
    if ($smosocial_cached_health) {
        $smosocial_health_data[$smosocial_platform_slug] = $smosocial_cached_health;
        $status = $smosocial_sanitizer::safe_get($smosocial_cached_health, 'status', 'unknown');
        if (isset($smosocial_overall_health[$status])) {
            $smosocial_overall_health[$status]++;
        }
        $smosocial_overall_health['total']++;
    } else {
        // Trigger health check if no cached data
        $smosocial_platform->health_check();
        $smosocial_cached_health = get_transient($smosocial_health_cache_key);
        if ($smosocial_cached_health) {
            $smosocial_health_data[$smosocial_platform_slug] = $smosocial_cached_health;
            $status = $smosocial_sanitizer::safe_get($smosocial_cached_health, 'status', 'unknown');
            if (isset($smosocial_overall_health[$status])) {
                $smosocial_overall_health[$status]++;
            }
            $smosocial_overall_health['total']++;
        }
    }
}
?>

<div class="smo-health-monitoring">
    
    <!-- Overall Health Summary -->
    <div class="smo-health-summary">
        <h3><?php esc_html_e('Overall Platform Health', 'smo-social'); ?></h3>
        <div class="smo-health-stats">
            <div class="smo-stat-card healthy">
                <span class="smo-stat-number"><?php echo esc_html($smosocial_overall_health['healthy']); ?></span>
                <span class="smo-stat-label"><?php esc_html_e('Healthy', 'smo-social'); ?></span>
            </div>
            <div class="smo-stat-card warning">
                <span class="smo-stat-number"><?php echo esc_html($smosocial_overall_health['warning']); ?></span>
                <span class="smo-stat-label"><?php esc_html_e('Warning', 'smo-social'); ?></span>
            </div>
            <div class="smo-stat-card critical">
                <span class="smo-stat-number"><?php echo esc_html($smosocial_overall_health['critical']); ?></span>
                <span class="smo-stat-label"><?php esc_html_e('Critical', 'smo-social'); ?></span>
            </div>
            <div class="smo-stat-card total">
                <span class="smo-stat-number"><?php echo esc_html($smosocial_overall_health['total']); ?></span>
                <span class="smo-stat-label"><?php esc_html_e('Total Platforms', 'smo-social'); ?></span>
            </div>
        </div>
    </div>

    <!-- Platform Health Details -->
    <div class="smo-platform-health-grid">
        <?php foreach ($smosocial_platforms as $smosocial_platform_slug => $smosocial_platform): ?>
            <?php 
            $smosocial_platform_health = $smosocial_health_data[$smosocial_platform_slug] ?? null;
            $smosocial_platform_name = $smosocial_platform->get_name();
            $smosocial_platform_icon = $this->get_platform_icon($smosocial_platform_slug);
            ?>
            
            <div class="smo-platform-health-card" data-platform="<?php echo esc_attr($smosocial_platform_slug); ?>">
                <div class="smo-platform-header">
                    <div class="smo-platform-info">
                        <span class="smo-platform-icon"><?php echo esc_html($smosocial_platform_icon); ?></span>
                        <h4><?php echo esc_html($smosocial_platform_name); ?></h4>
                    </div>
                    <div class="smo-platform-status">
                        <?php if ($smosocial_platform_health): ?>
                                        <?php
                                        $smosocial_health_status = $smosocial_sanitizer::safe_get($smosocial_platform_health, 'status', 'unknown');
                                        ?>
                                        <span class="smo-status-indicator status-<?php echo esc_attr($smosocial_health_status); ?>">
                                            <?php echo wp_kses_post($this->get_status_icon($smosocial_health_status)); ?>
                                        </span>
                                        <span class="smo-status-text"><?php echo esc_html(ucfirst($smosocial_health_status)); ?></span>
                                    <?php else: ?>
                                        <span class="smo-status-indicator status-unknown">
                                            <span class="dashicons dashicons-clock"></span>
                                        </span>
                                        <span class="smo-status-text"><?php esc_html_e('Checking...', 'smo-social'); ?></span>
                                    <?php endif; ?>
                    </div>
                </div>
                
                <?php if ($smosocial_platform_health): ?>
                    <?php
                    $smosocial_response_time = $smosocial_sanitizer::safe_get($smosocial_platform_health, 'response_time', 0);
                    $smosocial_last_check = $smosocial_sanitizer::safe_get($smosocial_platform_health, 'last_check', '');
                    $smosocial_summary = $smosocial_sanitizer::safe_get($smosocial_platform_health, 'summary', array());
                    $smosocial_critical_issues = $smosocial_sanitizer::safe_get($smosocial_summary, 'critical_issues', 0);
                    $smosocial_warnings = $smosocial_sanitizer::safe_get($smosocial_summary, 'warnings', 0);
                    $smosocial_total_issues = $smosocial_critical_issues + $smosocial_warnings;
                    ?>
                    <div class="smo-platform-metrics">
                         <div class="smo-metric">
                             <span class="smo-metric-label"><?php esc_html_e('Response Time', 'smo-social'); ?></span>
                             <span class="smo-metric-value"><?php echo esc_html($smosocial_response_time); ?>ms</span>
                         </div>
                         <div class="smo-metric">
                             <span class="smo-metric-label"><?php esc_html_e('Last Check', 'smo-social'); ?></span>
                             <span class="smo-metric-value">
                                 <?php echo !empty($smosocial_last_check) ? esc_html(human_time_diff(strtotime($smosocial_last_check))) . ' ago' : esc_html__('N/A', 'smo-social'); ?>
                             </span>
                         </div>
                         <div class="smo-metric">
                             <span class="smo-metric-label"><?php esc_html_e('Issues', 'smo-social'); ?></span>
                             <span class="smo-metric-value"><?php echo esc_html($smosocial_total_issues); ?></span>
                         </div>
                     </div>

                     <?php if ($smosocial_critical_issues > 0 || $smosocial_warnings > 0): ?>
                         <div class="smo-platform-issues">
                             <?php if ($smosocial_critical_issues > 0): ?>
                                 <div class="smo-issue critical">
                                     <strong><?php esc_html_e('Critical Issues:', 'smo-social'); ?></strong>
                                     <span><?php echo esc_html($smosocial_critical_issues); ?></span>
                                 </div>
                             <?php endif; ?>
                             <?php if ($smosocial_warnings > 0): ?>
                                 <div class="smo-issue warning">
                                     <strong><?php esc_html_e('Warnings:', 'smo-social'); ?></strong>
                                     <span><?php echo esc_html($smosocial_warnings); ?></span>
                                 </div>
                             <?php endif; ?>
                         </div>
                     <?php endif; ?>
                <?php endif; ?>
                
                <div class="smo-platform-actions">
                    <button class="button smo-refresh-health" data-platform="<?php echo esc_attr($smosocial_platform_slug); ?>">
                        <?php esc_html_e('Refresh', 'smo-social'); ?>
                    </button>
                    <button class="button smo-view-details" data-platform="<?php echo esc_attr($smosocial_platform_slug); ?>">
                        <?php esc_html_e('Details', 'smo-social'); ?>
                    </button>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Real-time Updates Notice -->
    <div class="smo-realtime-notice">
        <p><?php esc_html_e('Health data automatically refreshes every 5 minutes. Click "Refresh" to update immediately.', 'smo-social'); ?></p>
    </div>

</div>

<!-- Health Details Modal -->
<div id="smo-health-details-modal" class="smo-modal" style="display: none;">
    <div class="smo-modal-content">
        <div class="smo-modal-header">
            <h3><?php esc_html_e('Platform Health Details', 'smo-social'); ?></h3>
            <span class="smo-modal-close">&times;</span>
        </div>
        <div class="smo-modal-body">
            <div id="smo-health-details-content"></div>
        </div>
    </div>
</div>

<script>
jQuery(document).ready(function($) {
    
    // Auto-refresh health data every 5 minutes
    setInterval(function() {
        refreshAllHealthData();
    }, 300000); // 5 minutes
    
    // Manual refresh button
    $('.smo-refresh-health').on('click', function() {
        var platform = $(this).data('platform');
        refreshPlatformHealth(platform);
    });
    
    // View details button
    $('.smo-view-details').on('click', function() {
        var platform = $(this).data('platform');
        showHealthDetails(platform);
    });
    
    // Modal close
    $('.smo-modal-close, .smo-modal').on('click', function(e) {
        if (e.target === this) {
            $('#smo-health-details-modal').hide();
        }
    });
    
    function refreshPlatformHealth(platform) {
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'smo_refresh_platform_health',
                platform: platform,
                nonce: '<?php echo esc_js(wp_create_nonce("smo_health_nonce")); ?>'
            },
            success: function(response) {
                if (response.success) {
                    location.reload(); // Simple refresh for now
                }
            }
        });
    }
    
    function refreshAllHealthData() {
        $('.smo-platform-health-card').each(function() {
            var platform = $(this).data('platform');
            refreshPlatformHealth(platform);
        });
    }
    
    function showHealthDetails(platform) {
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'smo_get_platform_health_details',
                platform: platform,
                nonce: '<?php echo esc_js(wp_create_nonce("smo_health_nonce")); ?>'
            },
            success: function(response) {
                if (response.success) {
                    $('#smo-health-details-content').html(response.data.html);
                    $('#smo-health-details-modal').show();
                }
            }
        });
    }
});
</script>


<?php
// Helper methods for the view
class SMOSocialHealthMonitoringViewHelper {
    
    public function get_platform_icon($smosocial_platform_slug) {
        $icons = array(
            'twitter' => '🐦',
            'facebook' => '📘',
            'instagram' => '📷',
            'linkedin' => '💼',
            'youtube' => '📺',
            'tiktok' => '🎵',
            'pinterest' => '📌',
            'snapchat' => '👻',
            'telegram' => '✈️',
            'whatsapp' => '💬'
        );
        
        return $icons[$smosocial_platform_slug] ?? '🌐';
    }
    
    public function get_status_icon($status) {
        $icons = array(
            'healthy' => '✅',
            'warning' => '⚠️',
            'critical' => '❌',
            'unknown' => '❓'
        );
        
        return $icons[$status] ?? '❓';
    }
}

$smosocial_helper = new SMOSocialHealthMonitoringViewHelper();
?>