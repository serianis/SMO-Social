<?php
defined('ABSPATH') || exit;
self::form('import');
?>
<label><?php esc_html_e('RSS, Atom or public page URL', 'smo-social'); ?>
    <input required type="url" name="url" placeholder="https://example.com/feed/">
</label>
<button class="button button-primary"><?php esc_html_e('Import as drafts', 'smo-social'); ?></button>
</form>
<p><?php esc_html_e('Imports up to 20 titles and links. Previously imported URLs are skipped.', 'smo-social'); ?></p>
<?php if (isset($_GET['imported'])) : ?>
    <p><?php esc_html_e('New drafts', 'smo-social'); ?> · <?php echo absint($_GET['imported']); ?></p>
<?php endif; ?>
<h2><?php esc_html_e('Recent imports', 'smo-social'); ?></h2>
<?php
$items = \SMO_Social\Core\QueryStore::on($wpdb)->rowsBound(
    "SELECT id, title, status FROM {{id}} WHERE created_by = %d AND import_hash IS NOT NULL ORDER BY id DESC LIMIT 20", [$wpdb->prefix . 'smo_scheduled_posts'],
    get_current_user_id()
);
foreach ($items as $item) : ?>
    <p><a href="<?php echo esc_url(admin_url('admin.php?page=smo-social-create&post_id=' . (int) $item->id)); ?>"><?php echo esc_html($item->title); ?></a> · <?php echo esc_html($item->status); ?></p>
<?php endforeach; ?>
