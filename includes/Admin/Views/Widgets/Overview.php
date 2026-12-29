<?php
/**
 * SMO Social Dashboard Overview Widget
 */

if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="smo-dashboard-widget">
    <h3><?php esc_html_e('SMO Social Quick Stats', 'smo-social'); ?></h3>
    
    <div class="smo-widget-stats">
        <div class="smo-widget-stat">
            <span class="smo-stat-label"><?php esc_html_e('Scheduled Posts', 'smo-social'); ?></span>
            <span class="smo-stat-value"><?php echo isset($stats['scheduled_posts']) ? esc_html($stats['scheduled_posts']) : '0'; ?></span>
        </div>
        
        <div class="smo-widget-stat">
            <span class="smo-stat-label"><?php esc_html_e('Queue Items', 'smo-social'); ?></span>
            <span class="smo-stat-value"><?php echo isset($stats['pending_queue']) ? esc_html($stats['pending_queue']) : '0'; ?></span>
        </div>
        
        <div class="smo-widget-stat">
            <span class="smo-stat-label"><?php esc_html_e('Published Today', 'smo-social'); ?></span>
            <span class="smo-stat-value"><?php echo isset($stats['published_today']) ? esc_html($stats['published_today']) : '0'; ?></span>
        </div>
        
        <div class="smo-widget-stat">
            <span class="smo-stat-label"><?php esc_html_e('Failed Posts', 'smo-social'); ?></span>
            <span class="smo-stat-value"><?php echo isset($stats['failed_posts']) ? esc_html($stats['failed_posts']) : '0'; ?></span>
        </div>
    </div>

    <?php if (isset($stats['posts_per_day'])): ?>
    <div class="smo-widget-posts-per-day">
        <h4><?php esc_html_e('Posts Per Day', 'smo-social'); ?></h4>
        <div class="smo-widget-day-stats">
            <div class="smo-widget-day-stat">
                <span class="smo-widget-day-number"><?php echo esc_html($stats['posts_per_day']['today']); ?></span>
                <span class="smo-widget-day-label"><?php esc_html_e('Today', 'smo-social'); ?></span>
            </div>
            <div class="smo-widget-day-stat">
                <span class="smo-widget-day-number"><?php echo esc_html($stats['posts_per_day']['avg_7_days']); ?></span>
                <span class="smo-widget-day-label"><?php esc_html_e('Avg (7d)', 'smo-social'); ?></span>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <div class="smo-widget-actions">
        <a href="<?php echo esc_url(admin_url('admin.php?page=smo-social-create')); ?>" class="button button-primary">
            <?php esc_html_e('Create Post', 'smo-social'); ?>
        </a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=smo-social-posts')); ?>" class="button">
            <?php esc_html_e('View All Posts', 'smo-social'); ?>
        </a>
    </div>
    
    <div class="smo-widget-footer">
        <p><?php esc_html_e('Last updated:', 'smo-social'); ?> <?php echo esc_html(current_time('mysql')); ?></p>
    </div>
</div>