<?php
defined('ABSPATH') || exit;
$month = sanitize_text_field(wp_unslash($_GET['month'] ?? wp_date('Y-m')));
$first = DateTimeImmutable::createFromFormat('!Y-m', $month, wp_timezone());
if (!$first || $first->format('Y-m') !== $month) {
    $first = current_datetime()->modify('first day of this month')->setTime(0, 0);
}
$next = $first->modify('+1 month');
$rows = \SMO_Social\Core\QueryStore::on($wpdb)->rowsBound(
    "SELECT id, title, platforms, scheduled_time, status FROM {{id}}
     WHERE scheduled_time >= %s AND scheduled_time < %s ORDER BY scheduled_time, id", [$wpdb->prefix . 'smo_scheduled_posts'],
    $first->format('Y-m-d'), $next->format('Y-m-d')
);
$days = [];
foreach ($rows as $row) {
    $days[(int) substr($row->scheduled_time, 8, 2)][] = $row;
}
$start = (int) get_option('start_of_week');
$offset = ((int) $first->format('w') - $start + 7) % 7;
$base = admin_url('admin.php?page=smo-social-calendar');
?>
<nav>
    <a class="button" href="<?php echo esc_url(add_query_arg('month', $first->modify('-1 month')->format('Y-m'), $base)); ?>"><?php esc_html_e('Previous month', 'smo-social'); ?></a>
    <strong><?php echo esc_html(wp_date('F Y', $first->getTimestamp())); ?></strong>
    <a class="button" href="<?php echo esc_url($base); ?>"><?php esc_html_e('Today', 'smo-social'); ?></a>
    <a class="button" href="<?php echo esc_url(add_query_arg('month', $next->format('Y-m'), $base)); ?>"><?php esc_html_e('Next month', 'smo-social'); ?></a>
</nav>
<div class="smo-month">
    <?php for ($i = 0; $i < 7; ++$i) : ?>
        <strong><?php echo esc_html(wp_date('D', $first->modify(($i - $offset) . ' days')->getTimestamp())); ?></strong>
    <?php endfor; ?>
    <?php for ($i = 0; $i < $offset; ++$i) : ?><span></span><?php endfor; ?>
    <?php for ($day = 1; $day <= (int) $first->format('t'); ++$day) : ?>
        <section>
            <b><?php echo (int) $day; ?></b>
            <?php foreach ($days[$day] ?? [] as $event) : ?>
                <details>
                    <summary><?php echo esc_html(substr($event->scheduled_time, 11, 5) . ' ' . $event->title); ?></summary>
                    <p><?php echo esc_html($event->platforms . ' · ' . $event->status); ?></p>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=smo-social-create&post_id=' . (int) $event->id)); ?>"><?php esc_html_e('Open post', 'smo-social'); ?></a>
                    <?php if ($event->status === 'scheduled') : ?>
                        <?php self::form('move', $event->id); ?>
                            <label><?php esc_html_e('New site time', 'smo-social'); ?><input required type="datetime-local" name="when" value="<?php echo esc_attr(str_replace(' ', 'T', substr($event->scheduled_time, 0, 16))); ?>"></label>
                            <button class="button"><?php esc_html_e('Reschedule', 'smo-social'); ?></button>
                        </form>
                    <?php endif; ?>
                </details>
            <?php endforeach; ?>
        </section>
    <?php endfor; ?>
</div>
