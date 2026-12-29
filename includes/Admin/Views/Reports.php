<?php
defined('ABSPATH') || exit;
[$smosocial_start, $smosocial_end] = self::range([
    'start_date' => filter_input(INPUT_GET, 'start_date'),
    'end_date' => filter_input(INPUT_GET, 'end_date'),
]);
$smosocial_rows = self::report($smosocial_start, $smosocial_end);
?>
<form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
    <input type="hidden" name="page" value="smo-social-reports">
    <label><?php esc_html_e('Created from', 'smo-social'); ?><input type="date" name="start_date" required value="<?php echo esc_attr($smosocial_start); ?>"></label>
    <label><?php esc_html_e('Through', 'smo-social'); ?><input type="date" name="end_date" required value="<?php echo esc_attr($smosocial_end); ?>"></label>
    <button class="button"><?php esc_html_e('Apply dates', 'smo-social'); ?></button>
</form>
<?php self::form('export'); ?>
    <input type="hidden" name="start_date" value="<?php echo esc_attr($smosocial_start); ?>">
    <input type="hidden" name="end_date" value="<?php echo esc_attr($smosocial_end); ?>">
    <button class="button button-primary" name="format" value="csv"><?php esc_html_e('Export CSV', 'smo-social'); ?></button>
    <button class="button" name="format" value="json"><?php esc_html_e('Export JSON', 'smo-social'); ?></button>
</form>
<table class="widefat striped">
<thead><tr>
    <th><?php esc_html_e('Created', 'smo-social'); ?></th><th><?php esc_html_e('Status', 'smo-social'); ?></th>
    <th><?php esc_html_e('Platforms', 'smo-social'); ?></th><th><?php esc_html_e('Posts', 'smo-social'); ?></th>
</tr></thead>
<tbody>
<?php foreach ($smosocial_rows as $smosocial_row) : ?>
    <tr><?php foreach ($smosocial_row as $smosocial_value) : ?><td><?php echo esc_html($smosocial_value); ?></td><?php endforeach; ?></tr>
<?php endforeach; ?>
<?php if (!$smosocial_rows) : ?><tr><td colspan="4"><?php esc_html_e('No posts in this date range.', 'smo-social'); ?></td></tr><?php endif; ?>
</tbody></table>
