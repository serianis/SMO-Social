<?php
defined('ABSPATH') || exit;
$smosocial_templates = self::templates();
array_unshift($smosocial_templates, ['id' => 0, 'name' => '', 'content_template' => '', 'created_by' => get_current_user_id()]);
foreach ($smosocial_templates as $smosocial_template) :
    $id = (int) $smosocial_template['id'];
    ?>
    <section>
        <h2><?php echo $id ? esc_html($smosocial_template['name']) : esc_html__('New template', 'smo-social'); ?></h2>
        <?php if (current_user_can('manage_options') || (int) $smosocial_template['created_by'] === get_current_user_id()) : ?>
            <?php self::form('save', $id); ?>
                <label><?php esc_html_e('Name', 'smo-social'); ?><input required maxlength="191" name="name" value="<?php echo esc_attr($smosocial_template['name']); ?>"></label>
                <label><?php esc_html_e('Caption', 'smo-social'); ?><textarea required name="content" rows="3"><?php echo esc_textarea($smosocial_template['content_template']); ?></textarea></label>
                <button class="button button-primary"><?php esc_html_e('Save template', 'smo-social'); ?></button>
            </form>
            <?php if ($id) : ?>
                <details>
                    <summary><?php esc_html_e('Delete template', 'smo-social'); ?></summary>
                    <?php self::form('delete', $id); ?>
                    <button class="button"><?php esc_html_e('Confirm deletion', 'smo-social'); ?></button></form>
                </details>
            <?php endif; ?>
        <?php else : ?>
            <p><?php echo esc_html($smosocial_template['content_template']); ?></p>
        <?php endif; ?>
        <?php if ($id) : ?>
            <a href="<?php echo esc_url(admin_url('admin.php?page=smo-social-create&template_id=' . $id)); ?>"><?php esc_html_e('Use in Create Post', 'smo-social'); ?></a>
        <?php endif; ?>
    </section>
<?php endforeach; ?>
