<?php
defined('ABSPATH') || exit;
$smosocial_month = sanitize_text_field(filter_input(INPUT_GET, 'month') ?? wp_date('Y-m'));
$smosocial_first = DateTimeImmutable::createFromFormat('!Y-m', $smosocial_month, wp_timezone());
if (!$smosocial_first || $smosocial_first->format('Y-m') !== $smosocial_month) {
    $smosocial_first = current_datetime()->modify('first day of this month')->setTime(0, 0);
}
$smosocial_next = $smosocial_first->modify('+1 month');
$smosocial_rows = \SMOSocial\Core\QueryStore::on($wpdb)->rowsBound(
    "SELECT id, title, platforms, scheduled_time, status FROM {{id}}
     WHERE scheduled_time >= %s AND scheduled_time < %s ORDER BY scheduled_time, id", [$wpdb->prefix . 'smo_scheduled_posts'],
    $smosocial_first->format('Y-m-d'), $smosocial_next->format('Y-m-d')
);
$smosocial_days = [];
foreach ($smosocial_rows as $smosocial_row) {
    $smosocial_days[(int) substr($smosocial_row->scheduled_time, 8, 2)][] = $smosocial_row;
}
$smosocial_start = (int) get_option('start_of_week');
$smosocial_offset = ((int) $smosocial_first->format('w') - $smosocial_start + 7) % 7;
$smosocial_base = admin_url('admin.php?page=smo-social-calendar');
?>
<nav>
    <a class="button" href="<?php echo esc_url(add_query_arg('month', $smosocial_first->modify('-1 month')->format('Y-m'), $smosocial_base)); ?>"><?php esc_html_e('Previous month', 'smo-social'); ?></a>
    <strong><?php echo esc_html(wp_date('F Y', $smosocial_first->getTimestamp())); ?></strong>
    <a class="button" href="<?php echo esc_url($smosocial_base); ?>"><?php esc_html_e('Today', 'smo-social'); ?></a>
    <a class="button" href="<?php echo esc_url(add_query_arg('month', $smosocial_next->format('Y-m'), $smosocial_base)); ?>"><?php esc_html_e('Next month', 'smo-social'); ?></a>
</nav>
<div class="smo-month">
    <?php for ($smosocial_i = 0; $smosocial_i < 7; ++$smosocial_i) : ?>
        <strong><?php echo esc_html(wp_date('D', $smosocial_first->modify(($smosocial_i - $smosocial_offset) . ' days')->getTimestamp())); ?></strong>
    <?php endfor; ?>
    <?php for ($smosocial_i = 0; $smosocial_i < $smosocial_offset; ++$smosocial_i) : ?><span></span><?php endfor; ?>
    <?php for ($smosocial_day = 1; $smosocial_day <= (int) $smosocial_first->format('t'); ++$smosocial_day) : ?>
        <section>
            <b><?php echo (int) $smosocial_day; ?></b>
            <?php foreach ($smosocial_days[$smosocial_day] ?? [] as $smosocial_event) : ?>
                <details>
                    <summary><?php echo esc_html(substr($smosocial_event->scheduled_time, 11, 5) . ' ' . $smosocial_event->title); ?></summary>
                    <p><?php echo esc_html($smosocial_event->platforms . ' · ' . $smosocial_event->status); ?></p>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=smo-social-create&post_id=' . (int) $smosocial_event->id)); ?>"><?php esc_html_e('Open post', 'smo-social'); ?></a>
                    <?php if ($smosocial_event->status === 'scheduled') : ?>
                        <?php self::form('move', $smosocial_event->id); ?>
                            <label><?php esc_html_e('New site time', 'smo-social'); ?><input required type="datetime-local" name="when" value="<?php echo esc_attr(str_replace(' ', 'T', substr($smosocial_event->scheduled_time, 0, 16))); ?>"></label>
                            <button class="button"><?php esc_html_e('Reschedule', 'smo-social'); ?></button>
                        </form>
                    <?php endif; ?>
                </details>
            <?php endforeach; ?>
        </section>
    <?php endfor; ?>
</div>
