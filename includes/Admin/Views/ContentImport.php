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
<?php if (filter_has_var(INPUT_GET, 'imported')) : ?>
    <p><?php esc_html_e('New drafts', 'smo-social'); ?> · <?php echo absint(filter_input(INPUT_GET, 'imported', FILTER_VALIDATE_INT)); ?></p>
<?php endif; ?>
<h2><?php esc_html_e('Recent imports', 'smo-social'); ?></h2>
<?php
$smosocial_items = \SMOSocial\Core\QueryStore::on($wpdb)->rowsBound(
    "SELECT id, title, status FROM {{id}} WHERE created_by = %d AND import_hash IS NOT NULL ORDER BY id DESC LIMIT 20", [$wpdb->prefix . 'smo_scheduled_posts'],
    get_current_user_id()
);
foreach ($smosocial_items as $smosocial_item) : ?>
    <p><a href="<?php echo esc_url(admin_url('admin.php?page=smo-social-create&post_id=' . (int) $smosocial_item->id)); ?>"><?php echo esc_html($smosocial_item->title); ?></a> · <?php echo esc_html($smosocial_item->status); ?></p>
<?php endforeach; ?>
