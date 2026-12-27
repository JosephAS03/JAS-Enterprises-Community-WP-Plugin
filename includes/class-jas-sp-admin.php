<?php

if (!defined('ABSPATH')) {
    exit;
}

class JAS_SP_Admin
{
    public static function init()
    {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_init', array(__CLASS__, 'handle_posts'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'assets'));
    }

    public static function menu()
    {
        add_menu_page(
            __('Server Profiles', 'jas-server-profiles'),
            __('Server Profiles', 'jas-server-profiles'),
            'manage_options',
            'jas-server-profiles',
            array(__CLASS__, 'render'),
            'dashicons-groups',
            58
        );
    }

    public static function assets($hook)
    {
        if ($hook !== 'toplevel_page_jas-server-profiles') {
            return;
        }

        wp_enqueue_style('jas-sp-admin', JAS_SP_URL . 'assets/admin.css', array(), JAS_SP_VERSION);
        wp_enqueue_script('jas-sp-point-rules', JAS_SP_URL . 'assets/point-rules.js', array(), JAS_SP_VERSION, true);
    }

    public static function handle_posts()
    {
        if (empty($_POST['jas_sp_action']) || !current_user_can('manage_options')) {
            return;
        }

        check_admin_referer('jas_sp_admin');
        global $wpdb;

        $now = current_time('mysql');
        $action = sanitize_key($_POST['jas_sp_action']);

        if ($action === 'settings') {
            update_option('jas_sp_guild_id', sanitize_text_field(wp_unslash($_POST['guild_id'] ?? '')), false);
            update_option('jas_sp_bot_token', sanitize_text_field(wp_unslash($_POST['bot_token'] ?? '')), false);
            update_option('jas_sp_discord_client_id', sanitize_text_field(wp_unslash($_POST['discord_client_id'] ?? '')), false);
            update_option('jas_sp_discord_client_secret', sanitize_text_field(wp_unslash($_POST['discord_client_secret'] ?? '')), false);
            update_option('jas_sp_discord_bot_token', sanitize_text_field(wp_unslash($_POST['discord_bot_token'] ?? '')), false);
            update_option('jas_sp_discord_admin_role_ids', sanitize_text_field(wp_unslash($_POST['discord_admin_role_ids'] ?? '')), false);
            update_option('jas_sp_bot_api_url', esc_url_raw(JAS_SP_Shortcodes::normalize_bot_api_url(wp_unslash($_POST['bot_api_url'] ?? ''))), false);
            update_option('jas_sp_bot_api_token', sanitize_text_field(wp_unslash($_POST['bot_api_token'] ?? '')), false);
            update_option('jas_sp_require_login', !empty($_POST['require_login']) ? 1 : 0, false);
            add_settings_error('jas_sp', 'saved', __('Settings saved.', 'jas-server-profiles'), 'updated');
        }

        if ($action === 'page_create' || $action === 'page_delete') {
            $page_key = sanitize_key(wp_unslash($_POST['page_key'] ?? ''));
            $pages = JAS_SP_Activator::pages_config();
            if (!isset($pages[$page_key])) {
                add_settings_error('jas_sp', 'invalid_page', __('Unknown shortcode page.', 'jas-server-profiles'), 'error');
                return;
            }

            if ($action === 'page_create') {
                $page_id = JAS_SP_Activator::create_page($page_key);
                add_settings_error(
                    'jas_sp',
                    $page_id ? 'page_created' : 'page_failed',
                    $page_id ? __('Shortcode page created.', 'jas-server-profiles') : __('Could not create shortcode page.', 'jas-server-profiles'),
                    $page_id ? 'updated' : 'error'
                );
                return;
            }

            JAS_SP_Activator::delete_page($page_key);
            add_settings_error('jas_sp', 'page_deleted', __('Shortcode page deleted.', 'jas-server-profiles'), 'updated');
        }

        if ($action === 'role_group') {
            $slug = sanitize_title(wp_unslash($_POST['slug'] ?? ''));
            $label = sanitize_text_field(wp_unslash($_POST['label'] ?? ''));
            $mode = in_array($_POST['mode'] ?? 'single', array('single', 'multi'), true) ? $_POST['mode'] : 'single';
            $is_selectable = !empty($_POST['is_community_selectable']) ? 1 : 0;
            $options = self::build_role_options_from_post();

            if (!$slug || !$label || !$options) {
                add_settings_error('jas_sp', 'invalid_group', __('Role group requires a slug, label, and at least one visual role option.', 'jas-server-profiles'), 'error');
                return;
            }

            $wpdb->replace(
                $wpdb->prefix . 'jas_sp_role_groups',
                array(
                    'slug' => $slug,
                    'label' => $label,
                    'mode' => $mode,
                    'is_community_selectable' => $is_selectable,
                    'options_json' => wp_json_encode($options),
                    'updated_at' => $now,
                    'created_at' => $now,
                ),
                array('%s', '%s', '%s', '%d', '%s', '%s', '%s')
            );
            add_settings_error('jas_sp', 'group_saved', __('Role group saved.', 'jas-server-profiles'), 'updated');
        }

        if ($action === 'auto_rule') {
            $wpdb->insert(
                $wpdb->prefix . 'jas_sp_auto_rules',
                array(
                    'trigger_role_id' => sanitize_text_field(wp_unslash($_POST['trigger_role_id'] ?? '')),
                    'role_group_slug' => sanitize_title(wp_unslash($_POST['role_group_slug'] ?? '')),
                    'option_value' => sanitize_text_field(wp_unslash($_POST['option_value'] ?? '')),
                    'remove_trigger_role' => !empty($_POST['remove_trigger_role']) ? 1 : 0,
                    'enabled' => !empty($_POST['enabled']) ? 1 : 0,
                    'updated_at' => $now,
                    'created_at' => $now,
                ),
                array('%s', '%s', '%s', '%d', '%d', '%s', '%s')
            );
            add_settings_error('jas_sp', 'rule_saved', __('Auto role rule added.', 'jas-server-profiles'), 'updated');
        }

        if ($action === 'join_default') {
            $rows = json_decode(get_option('jas_sp_join_defaults', '[]'), true);
            if (!is_array($rows)) {
                $rows = array();
            }
            $rows[] = array(
                'group_slug' => sanitize_title(wp_unslash($_POST['group_slug'] ?? '')),
                'option_value' => sanitize_text_field(wp_unslash($_POST['option_value'] ?? '')),
                'enabled' => !empty($_POST['enabled']) ? 1 : 0,
            );
            update_option('jas_sp_join_defaults', wp_json_encode($rows), false);
            add_settings_error('jas_sp', 'join_default_saved', __('Join default added.', 'jas-server-profiles'), 'updated');
        }

        if ($action === 'point_rules') {
            $rules = self::build_point_rules_from_post();
            if (!$rules) {
                add_settings_error('jas_sp', 'invalid_point_rules', __('Add at least one visual point rule with a label and point amount.', 'jas-server-profiles'), 'error');
                return;
            }

            update_option('jas_sp_point_rules', wp_json_encode($rules), false);
            add_settings_error('jas_sp', 'point_rules_saved', __('Point rules saved.', 'jas-server-profiles'), 'updated');
        }

        if ($action === 'full_bot_sync') {
            $result = self::full_bot_sync();
            add_settings_error(
                'jas_sp',
                is_wp_error($result) ? 'full_bot_sync_failed' : 'full_bot_sync_done',
                is_wp_error($result) ? $result->get_error_message() : __('Full bot sync completed.', 'jas-server-profiles'),
                is_wp_error($result) ? 'error' : 'updated'
            );
        }
    }

    public static function render()
    {
        global $wpdb;
        $groups = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}jas_sp_role_groups ORDER BY label ASC");
        $rules = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}jas_sp_auto_rules ORDER BY id DESC LIMIT 50");
        $profiles = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}jas_sp_profiles ORDER BY (CASE WHEN total_points <> 0 OR points = 0 THEN total_points ELSE points END) DESC, updated_at DESC LIMIT 25");
        $join_defaults = json_decode(get_option('jas_sp_join_defaults', '[]'), true);
        if (!is_array($join_defaults)) {
            $join_defaults = array();
        }
        $point_rules = self::get_point_rules_for_display();
        $last_full_bot_sync = json_decode(get_option('jas_sp_last_full_bot_sync', '{}'), true);
        if (!is_array($last_full_bot_sync)) {
            $last_full_bot_sync = array();
        }
        $community_sync = get_option('jas_sp_last_community_role_sync', array());
        $community_status = array(
            'assigned' => __('Assigned', 'jas-server-profiles'),
            'already_assigned' => __('Already assigned', 'jas-server-profiles'),
            'missing_role' => __('No role named Community was found.', 'jas-server-profiles'),
            'duplicate_role' => __('More than one role is named Community.', 'jas-server-profiles'),
            'unassignable_role' => __('The bot lacks permission to assign the Community role.', 'jas-server-profiles'),
            'not_a_member' => __('This account has not joined the Discord server.', 'jas-server-profiles'),
            'guild_not_configured' => __('Set DISCORD_GUILD_ID on the bot.', 'jas-server-profiles'),
            'guild_mismatch' => __('WordPress and the bot have different Discord Guild IDs.', 'jas-server-profiles'),
            'missing_bot_settings' => __('Set the Discord Guild ID, Bot API URL, and Bot API Token.', 'jas-server-profiles'),
            'bot_unreachable' => __('WordPress could not reach the bot.', 'jas-server-profiles'),
            'invalid_bot_token' => __('The bot rejected the Bot API Token.', 'jas-server-profiles'),
            'bot_update_required' => __('The bot does not expose the Community role endpoint.', 'jas-server-profiles'),
        );
        ?>
        <div class="wrap jas-sp-wrap">
            <h1><?php esc_html_e('JAS Server Profiles', 'jas-server-profiles'); ?></h1>
            <?php settings_errors('jas_sp'); ?>

            <section class="jas-sp-panel">
                <h2><?php esc_html_e('Bot Sync Settings', 'jas-server-profiles'); ?></h2>
                <form method="post">
                    <?php wp_nonce_field('jas_sp_admin'); ?>
                    <input type="hidden" name="jas_sp_action" value="settings">
                    <label>
                        <span><?php esc_html_e('Discord Guild ID', 'jas-server-profiles'); ?></span>
                        <input type="text" name="guild_id" value="<?php echo esc_attr(get_option('jas_sp_guild_id', '')); ?>" class="regular-text">
                    </label>
                    <label>
                        <span><?php esc_html_e('Shared Bot API Token', 'jas-server-profiles'); ?></span>
                        <input type="text" name="bot_token" value="<?php echo esc_attr(get_option('jas_sp_bot_token', '')); ?>" class="large-text code">
                    </label>
                    <label>
                        <span><?php esc_html_e('Discord OAuth Client ID', 'jas-server-profiles'); ?></span>
                        <input type="text" name="discord_client_id" value="<?php echo esc_attr(get_option('jas_sp_discord_client_id', '')); ?>" class="regular-text">
                    </label>
                    <label>
                        <span><?php esc_html_e('Discord OAuth Client Secret', 'jas-server-profiles'); ?></span>
                        <input type="password" name="discord_client_secret" value="<?php echo esc_attr(get_option('jas_sp_discord_client_secret', '')); ?>" class="regular-text" autocomplete="new-password">
                    </label>
                    <label>
                        <span><?php esc_html_e('Discord Bot Token', 'jas-server-profiles'); ?></span>
                        <input type="password" name="discord_bot_token" value="<?php echo esc_attr(get_option('jas_sp_discord_bot_token', '')); ?>" class="large-text code" autocomplete="new-password">
                    </label>
                    <label>
                        <span><?php esc_html_e('Discord Admin Role IDs', 'jas-server-profiles'); ?></span>
                        <input type="text" name="discord_admin_role_ids" value="<?php echo esc_attr(get_option('jas_sp_discord_admin_role_ids', '')); ?>" class="large-text code" placeholder="123456789012345678,987654321098765432">
                    </label>
                    <label>
                        <span><?php esc_html_e('Discord OAuth Redirect URL', 'jas-server-profiles'); ?></span>
                        <input type="text" readonly value="<?php echo esc_attr(JAS_SP_Auth::redirect_uri()); ?>" class="large-text code">
                    </label>
                    <label>
                        <span><?php esc_html_e('Bot API URL', 'jas-server-profiles'); ?></span>
                        <input type="url" name="bot_api_url" value="<?php echo esc_attr(get_option('jas_sp_bot_api_url', '')); ?>" class="large-text code" placeholder="https://your-wispbyte-bot.example.com">
                    </label>
                    <label>
                        <span><?php esc_html_e('Bot API Token', 'jas-server-profiles'); ?></span>
                        <input type="text" name="bot_api_token" value="<?php echo esc_attr(get_option('jas_sp_bot_api_token', get_option('jas_sp_bot_token', ''))); ?>" class="large-text code">
                    </label>
                    <label class="jas-sp-check"><input type="checkbox" name="require_login" <?php checked(get_option('jas_sp_require_login', 1), 1); ?>> <?php esc_html_e('Require users to sign in before accessing the site', 'jas-server-profiles'); ?></label>
                    <p class="description"><?php esc_html_e('Use this token in the bot WORDPRESS_API_TOKEN value.', 'jas-server-profiles'); ?></p>
                    <?php submit_button(__('Save Settings', 'jas-server-profiles')); ?>
                </form>
                <form method="post">
                    <?php wp_nonce_field('jas_sp_admin'); ?>
                    <input type="hidden" name="jas_sp_action" value="full_bot_sync">
                    <?php submit_button(__('Full Bot Sync', 'jas-server-profiles'), 'secondary'); ?>
                </form>
                <?php if ($last_full_bot_sync) : ?>
                    <pre class="jas-sp-sync-summary"><?php echo esc_html(wp_json_encode($last_full_bot_sync, JSON_PRETTY_PRINT)); ?></pre>
                <?php endif; ?>
                <?php if (!empty($community_sync['status'])) : ?>
                    <p><strong><?php esc_html_e('Last Community Role Sync', 'jas-server-profiles'); ?></strong></p>
                    <p><?php echo esc_html($community_status[$community_sync['status']] ?? __('Role assignment failed.', 'jas-server-profiles')); ?>
                    <code><?php echo esc_html($community_sync['discord_user_id']); ?></code>
                    <span><?php echo esc_html($community_sync['checked_at']); ?></span></p>
                <?php endif; ?>
            </section>

            <section class="jas-sp-panel">
                <h2><?php esc_html_e('Shortcode Pages', 'jas-server-profiles'); ?></h2>
                <p class="description"><?php esc_html_e('Create or remove the WordPress pages used by the Discord login, user profile, and server dashboard shortcodes.', 'jas-server-profiles'); ?></p>
                <div class="jas-sp-page-manager">
                    <?php foreach (JAS_SP_Activator::pages_config() as $page_key => $page) : $page_id = intval(get_option($page_key, 0)); $exists = $page_id && get_post($page_id); ?>
                        <article class="jas-sp-page-card">
                            <div>
                                <strong><?php echo esc_html($page['title']); ?></strong>
                                <code><?php echo esc_html($page['shortcode']); ?></code>
                                <span><?php echo esc_html(ucfirst($page['access'])); ?></span>
                            </div>
                            <p>
                                <?php if ($exists) : ?>
                                    <a href="<?php echo esc_url(get_permalink($page_id)); ?>" target="_blank" rel="noreferrer"><?php echo esc_html(get_permalink($page_id)); ?></a>
                                <?php else : ?>
                                    <?php esc_html_e('Not created', 'jas-server-profiles'); ?>
                                <?php endif; ?>
                            </p>
                            <form method="post">
                                <?php wp_nonce_field('jas_sp_admin'); ?>
                                <input type="hidden" name="jas_sp_action" value="<?php echo $exists ? 'page_delete' : 'page_create'; ?>">
                                <input type="hidden" name="page_key" value="<?php echo esc_attr($page_key); ?>">
                                <?php submit_button($exists ? __('Delete Page', 'jas-server-profiles') : __('Create Page', 'jas-server-profiles'), $exists ? 'delete small' : 'secondary small', 'submit', false); ?>
                            </form>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="jas-sp-panel">
                <h2><?php esc_html_e('Role Groups', 'jas-server-profiles'); ?></h2>
                <form method="post">
                    <?php wp_nonce_field('jas_sp_admin'); ?>
                    <input type="hidden" name="jas_sp_action" value="role_group">
                    <label><span><?php esc_html_e('Slug', 'jas-server-profiles'); ?></span><input type="text" name="slug" placeholder="game-region" required></label>
                    <label><span><?php esc_html_e('Label', 'jas-server-profiles'); ?></span><input type="text" name="label" placeholder="Game Region" required></label>
                    <label><span><?php esc_html_e('Selection Mode', 'jas-server-profiles'); ?></span>
                        <select name="mode"><option value="single">Single option</option><option value="multi">Multiple options</option></select>
                    </label>
                    <label class="jas-sp-check"><input type="checkbox" name="is_community_selectable" checked> <?php esc_html_e('Community selectable', 'jas-server-profiles'); ?></label>
                    <?php echo self::role_options_fields(); ?>
                    <?php submit_button(__('Save Role Group', 'jas-server-profiles')); ?>
                </form>

                <table class="widefat striped">
                    <thead><tr><th>Label</th><th>Slug</th><th>Mode</th><th>Selectable</th><th>Options</th></tr></thead>
                    <tbody>
                    <?php foreach ($groups as $group) : ?>
                        <tr>
                            <td><?php echo esc_html($group->label); ?></td>
                            <td><code><?php echo esc_html($group->slug); ?></code></td>
                            <td><?php echo esc_html($group->mode); ?></td>
                            <td><?php echo $group->is_community_selectable ? 'Yes' : 'No'; ?></td>
                            <td><?php echo esc_html(self::role_options_summary($group->options_json)); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </section>

            <section class="jas-sp-panel">
                <h2><?php esc_html_e('Auto-Add Role Rules', 'jas-server-profiles'); ?></h2>
                <form method="post">
                    <?php wp_nonce_field('jas_sp_admin'); ?>
                    <input type="hidden" name="jas_sp_action" value="auto_rule">
                    <label><span><?php esc_html_e('Trigger Role ID', 'jas-server-profiles'); ?></span><input type="text" name="trigger_role_id" required></label>
                    <label><span><?php esc_html_e('Role Group Slug', 'jas-server-profiles'); ?></span><input type="text" name="role_group_slug" required></label>
                    <label><span><?php esc_html_e('Option Value', 'jas-server-profiles'); ?></span><input type="text" name="option_value" required></label>
                    <label class="jas-sp-check"><input type="checkbox" name="remove_trigger_role"> <?php esc_html_e('Remove trigger role after applying bundle', 'jas-server-profiles'); ?></label>
                    <label class="jas-sp-check"><input type="checkbox" name="enabled" checked> <?php esc_html_e('Enabled', 'jas-server-profiles'); ?></label>
                    <?php submit_button(__('Add Rule', 'jas-server-profiles')); ?>
                </form>

                <table class="widefat striped">
                    <thead><tr><th>Trigger Role</th><th>Group</th><th>Option</th><th>Remove Trigger</th><th>Enabled</th></tr></thead>
                    <tbody>
                    <?php foreach ($rules as $rule) : ?>
                        <tr>
                            <td><code><?php echo esc_html($rule->trigger_role_id); ?></code></td>
                            <td><?php echo esc_html($rule->role_group_slug); ?></td>
                            <td><?php echo esc_html($rule->option_value); ?></td>
                            <td><?php echo $rule->remove_trigger_role ? 'Yes' : 'No'; ?></td>
                            <td><?php echo $rule->enabled ? 'Yes' : 'No'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </section>

            <section class="jas-sp-panel">
                <h2><?php esc_html_e('New Member Join Defaults', 'jas-server-profiles'); ?></h2>
                <form method="post">
                    <?php wp_nonce_field('jas_sp_admin'); ?>
                    <input type="hidden" name="jas_sp_action" value="join_default">
                    <label><span><?php esc_html_e('Role Group Slug', 'jas-server-profiles'); ?></span><input type="text" name="group_slug" required></label>
                    <label><span><?php esc_html_e('Option Value', 'jas-server-profiles'); ?></span><input type="text" name="option_value" required></label>
                    <label class="jas-sp-check"><input type="checkbox" name="enabled" checked> <?php esc_html_e('Enabled', 'jas-server-profiles'); ?></label>
                    <?php submit_button(__('Add Join Default', 'jas-server-profiles')); ?>
                </form>

                <table class="widefat striped">
                    <thead><tr><th>Group</th><th>Option</th><th>Enabled</th></tr></thead>
                    <tbody>
                    <?php foreach ($join_defaults as $rule) : ?>
                        <tr>
                            <td><?php echo esc_html($rule['group_slug'] ?? ''); ?></td>
                            <td><?php echo esc_html($rule['option_value'] ?? ''); ?></td>
                            <td><?php echo !empty($rule['enabled']) ? 'Yes' : 'No'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </section>

            <section class="jas-sp-panel">
                <h2><?php esc_html_e('Point Assignment Rules', 'jas-server-profiles'); ?></h2>
                <form method="post">
                    <?php wp_nonce_field('jas_sp_admin'); ?>
                    <input type="hidden" name="jas_sp_action" value="point_rules">
                    <?php echo self::point_rules_fields($point_rules); ?>
                    <?php submit_button(__('Save Point Rules', 'jas-server-profiles')); ?>
                </form>
            </section>

            <section class="jas-sp-panel">
                <h2><?php esc_html_e('Top Profiles', 'jas-server-profiles'); ?></h2>
                <table class="widefat striped">
                    <thead><tr><th>Discord User</th><th>Display Name</th><th>Lifetime</th><th>Redeemed</th><th>Total</th><th>Deductions</th><th>Selected Roles</th><th>Inherited Roles</th></tr></thead>
                    <tbody>
                    <?php foreach ($profiles as $profile) : ?>
                        <tr>
                            <td><?php echo esc_html($profile->discord_username ?: $profile->discord_user_id); ?></td>
                            <td><?php echo esc_html($profile->display_name); ?></td>
                            <td><?php echo esc_html($profile->lifetime_points); ?></td>
                            <td><?php echo esc_html($profile->points_redeemed); ?></td>
                            <td><?php echo esc_html(self::effective_total_points($profile)); ?></td>
                            <td><?php echo esc_html($profile->deductions); ?></td>
                            <td><code><?php echo esc_html($profile->selected_roles); ?></code></td>
                            <td><code><?php echo esc_html($profile->inherited_roles); ?></code></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </section>
        </div>
        <?php
    }

    private static function csv_to_array($value)
    {
        $value = is_array($value) ? implode(',', $value) : (string) $value;
        return array_values(array_filter(array_map('sanitize_text_field', array_map('trim', explode(',', $value)))));
    }

    private static function effective_total_points($profile)
    {
        if (!$profile) {
            return 0;
        }

        $total = intval(is_array($profile) ? ($profile['total_points'] ?? 0) : ($profile->total_points ?? 0));
        $legacy = intval(is_array($profile) ? ($profile['points'] ?? 0) : ($profile->points ?? 0));
        return $total !== 0 || $legacy === 0 ? $total : $legacy;
    }

    private static function build_role_options_from_post()
    {
        $labels = wp_unslash($_POST['option_label'] ?? array());
        $values = wp_unslash($_POST['option_value'] ?? array());
        $role_ids = wp_unslash($_POST['option_role_ids'] ?? array());
        $descriptions = wp_unslash($_POST['option_description'] ?? array());
        $locked = wp_unslash($_POST['option_locked'] ?? array());
        $default_locked = wp_unslash($_POST['option_default_locked'] ?? array());
        $options = array();

        foreach ((array) $labels as $index => $label) {
            $label = sanitize_text_field($label);
            $value = sanitize_title($values[$index] ?? $label);
            $ids = self::csv_to_array($role_ids[$index] ?? '');
            if (!$label || !$value || !$ids) {
                continue;
            }

            $options[] = array(
                'label' => $label,
                'value' => $value,
                'roleIds' => $ids,
                'description' => sanitize_text_field($descriptions[$index] ?? ''),
                'locked' => !empty($locked[$index]),
                'defaultLocked' => !empty($default_locked[$index]),
            );
        }

        return $options;
    }

    private static function default_point_rules()
    {
        return array(
            array('id' => 'forum-author-50', 'label' => 'Forum thread author bonus', 'event_type' => 'forum_thread_author', 'amount' => 50, 'channel_ids' => array(), 'category_ids' => array(), 'cooldown_seconds' => 0, 'enabled' => true),
            array('id' => 'forum-reply-30', 'label' => 'Forum reply bonus', 'event_type' => 'forum_thread_reply', 'amount' => 30, 'channel_ids' => array(), 'category_ids' => array(), 'cooldown_seconds' => 0, 'enabled' => true),
            array('id' => 'weekly-five-posts-three-days-10', 'label' => 'Weekly post-days bonus', 'event_type' => 'weekly_post_days', 'amount' => 10, 'threshold_count' => 5, 'threshold_days' => 3, 'source_event_types' => array('post'), 'channel_ids' => array(), 'category_ids' => array(), 'enabled' => true),
        );
    }

    private static function get_point_rules_for_display()
    {
        $rules = json_decode(get_option('jas_sp_point_rules', '[]'), true);
        return is_array($rules) && $rules ? $rules : self::default_point_rules();
    }

    private static function build_point_rules_from_post()
    {
        $labels = wp_unslash($_POST['point_rule_label'] ?? array());
        $event_types = wp_unslash($_POST['point_rule_event_type'] ?? array());
        $amounts = wp_unslash($_POST['point_rule_amount'] ?? array());
        $channel_ids = wp_unslash($_POST['point_rule_channel_ids'] ?? array());
        $category_ids = wp_unslash($_POST['point_rule_category_ids'] ?? array());
        $cooldowns = wp_unslash($_POST['point_rule_cooldown_seconds'] ?? array());
        $thresholds = wp_unslash($_POST['point_rule_threshold_count'] ?? array());
        $threshold_days = wp_unslash($_POST['point_rule_threshold_days'] ?? array());
        $source_events = wp_unslash($_POST['point_rule_source_event_types'] ?? array());
        $enabled = wp_unslash($_POST['point_rule_enabled'] ?? array());
        $allowed_event_types = array('post', 'forum_thread_author', 'forum_thread_reply', 'weekly_threshold', 'weekly_post_days');
        $rules = array();

        foreach ((array) $labels as $index => $label) {
            $label = sanitize_text_field($label);
            $amount = intval($amounts[$index] ?? 0);
            if (!$label || $amount === 0) {
                continue;
            }

            $event_type = sanitize_key($event_types[$index] ?? 'post');
            if (!in_array($event_type, $allowed_event_types, true)) {
                $event_type = 'post';
            }

            $rules[] = array(
                'id' => sanitize_title($label) . '-' . $index,
                'label' => $label,
                'event_type' => $event_type,
                'amount' => $amount,
                'channel_ids' => self::csv_to_array($channel_ids[$index] ?? ''),
                'category_ids' => self::csv_to_array($category_ids[$index] ?? ''),
                'cooldown_seconds' => max(0, intval($cooldowns[$index] ?? 0)),
                'threshold_count' => max(1, intval($thresholds[$index] ?? 5)),
                'threshold_days' => max(1, min(7, intval($threshold_days[$index] ?? 1))),
                'source_event_types' => self::csv_to_array($source_events[$index] ?? 'post'),
                'enabled' => !empty($enabled[$index]),
            );
        }

        return $rules;
    }

    private static function role_options_fields($options = array())
    {
        if (!$options) {
            $options = array(
                array('label' => 'Builder', 'value' => 'builder', 'roleIds' => array('123', '456'), 'description' => 'Adds multiple Discord roles from one selection'),
                array('label' => 'Trader', 'value' => 'trader', 'roleIds' => array('789'), 'description' => ''),
            );
        }
        while (count($options) < 6) {
            $options[] = array();
        }

        ob_start();
        ?>
        <div class="jas-sp-visual-config">
            <p><strong><?php esc_html_e('Role Options', 'jas-server-profiles'); ?></strong></p>
            <?php foreach ($options as $index => $option) : ?>
                <div class="jas-sp-config-row">
                    <input type="text" name="option_label[<?php echo esc_attr($index); ?>]" value="<?php echo esc_attr($option['label'] ?? ''); ?>" placeholder="<?php esc_attr_e('Option label', 'jas-server-profiles'); ?>">
                    <input type="text" name="option_value[<?php echo esc_attr($index); ?>]" value="<?php echo esc_attr($option['value'] ?? ''); ?>" placeholder="<?php esc_attr_e('option-value', 'jas-server-profiles'); ?>">
                    <?php $option_role_ids = $option['roleIds'] ?? array(); $option_role_ids = is_array($option_role_ids) ? $option_role_ids : array($option_role_ids); ?>
                    <input type="text" name="option_role_ids[<?php echo esc_attr($index); ?>]" value="<?php echo esc_attr(implode(', ', $option_role_ids)); ?>" placeholder="<?php esc_attr_e('Role IDs, comma separated', 'jas-server-profiles'); ?>">
                    <input type="text" name="option_description[<?php echo esc_attr($index); ?>]" value="<?php echo esc_attr($option['description'] ?? ''); ?>" placeholder="<?php esc_attr_e('Description', 'jas-server-profiles'); ?>">
                    <label class="jas-sp-check"><input type="checkbox" name="option_locked[<?php echo esc_attr($index); ?>]" <?php checked(!empty($option['locked'])); ?>> <?php esc_html_e('Locked', 'jas-server-profiles'); ?></label>
                    <label class="jas-sp-check"><input type="checkbox" name="option_default_locked[<?php echo esc_attr($index); ?>]" <?php checked(!empty($option['defaultLocked'])); ?>> <?php esc_html_e('Default', 'jas-server-profiles'); ?></label>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    private static function point_rules_fields($rules)
    {
        $event_options = array(
            'post' => __('Regular channel post', 'jas-server-profiles'),
            'forum_thread_author' => __('Forum post authoring', 'jas-server-profiles'),
            'forum_thread_reply' => __('Forum reply', 'jas-server-profiles'),
            'weekly_post_days' => __('Server weekly post-days bonus', 'jas-server-profiles'),
            'weekly_threshold' => __('Legacy weekly total bonus', 'jas-server-profiles'),
        );

        ob_start();
        ?>
        <div class="jas-sp-visual-config jas-sp-point-rules-builder" data-next-index="<?php echo esc_attr(count($rules)); ?>">
            <p><strong><?php esc_html_e('Point Assignment Rules', 'jas-server-profiles'); ?></strong></p>
            <div class="jas-sp-point-rule-list">
            <?php foreach ($rules as $index => $rule) : ?>
                <div class="jas-sp-config-row jas-sp-config-row-points">
                    <label><span><?php esc_html_e('Rule Label', 'jas-server-profiles'); ?></span><input type="text" name="point_rule_label[<?php echo esc_attr($index); ?>]" value="<?php echo esc_attr($rule['label'] ?? ''); ?>" placeholder="<?php esc_attr_e('Example: Forum author bonus', 'jas-server-profiles'); ?>"></label>
                    <label><span><?php esc_html_e('Event Type', 'jas-server-profiles'); ?></span><select name="point_rule_event_type[<?php echo esc_attr($index); ?>]">
                            <?php foreach ($event_options as $value => $label) : ?>
                                <option value="<?php echo esc_attr($value); ?>" <?php selected($rule['event_type'] ?? 'post', $value); ?>><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </select></label>
                    <label><span><?php esc_html_e('Points', 'jas-server-profiles'); ?></span><input type="number" name="point_rule_amount[<?php echo esc_attr($index); ?>]" value="<?php echo esc_attr($rule['amount'] ?? ''); ?>" placeholder="<?php esc_attr_e('50', 'jas-server-profiles'); ?>"></label>
                    <label><span><?php esc_html_e('Required Posts', 'jas-server-profiles'); ?></span><input type="number" name="point_rule_threshold_count[<?php echo esc_attr($index); ?>]" value="<?php echo esc_attr($rule['threshold_count'] ?? 5); ?>" min="1" placeholder="<?php esc_attr_e('5', 'jas-server-profiles'); ?>"></label>
                    <label><span><?php esc_html_e('Required Days', 'jas-server-profiles'); ?></span><input type="number" name="point_rule_threshold_days[<?php echo esc_attr($index); ?>]" value="<?php echo esc_attr($rule['threshold_days'] ?? 1); ?>" min="1" max="7" placeholder="<?php esc_attr_e('3', 'jas-server-profiles'); ?>"></label>
                    <?php $source_events = $rule['source_event_types'] ?? array('post'); $source_events = is_array($source_events) ? $source_events : array($source_events); ?>
                    <?php $channel_ids = $rule['channel_ids'] ?? array(); $channel_ids = is_array($channel_ids) ? $channel_ids : array($channel_ids); ?>
                    <?php $category_ids = $rule['category_ids'] ?? array(); $category_ids = is_array($category_ids) ? $category_ids : array($category_ids); ?>
                    <label><span><?php esc_html_e('Source Events / Legacy Only', 'jas-server-profiles'); ?></span><input type="text" name="point_rule_source_event_types[<?php echo esc_attr($index); ?>]" value="<?php echo esc_attr(implode(', ', $source_events)); ?>" placeholder="<?php esc_attr_e('post, forum_thread_reply', 'jas-server-profiles'); ?>"></label>
                    <label><span><?php esc_html_e('Channel IDs / Post-Days Blacklist', 'jas-server-profiles'); ?></span><input type="text" name="point_rule_channel_ids[<?php echo esc_attr($index); ?>]" value="<?php echo esc_attr(implode(', ', $channel_ids)); ?>" placeholder="<?php esc_attr_e('Comma-separated channels', 'jas-server-profiles'); ?>"></label>
                    <label><span><?php esc_html_e('Category IDs / Post-Days Blacklist', 'jas-server-profiles'); ?></span><input type="text" name="point_rule_category_ids[<?php echo esc_attr($index); ?>]" value="<?php echo esc_attr(implode(', ', $category_ids)); ?>" placeholder="<?php esc_attr_e('Comma-separated categories', 'jas-server-profiles'); ?>"></label>
                    <label><span><?php esc_html_e('Cooldown Seconds', 'jas-server-profiles'); ?></span><input type="number" name="point_rule_cooldown_seconds[<?php echo esc_attr($index); ?>]" value="<?php echo esc_attr($rule['cooldown_seconds'] ?? 0); ?>" min="0" placeholder="<?php esc_attr_e('0', 'jas-server-profiles'); ?>"></label>
                    <label class="jas-sp-check"><input type="checkbox" name="point_rule_enabled[<?php echo esc_attr($index); ?>]" <?php checked(!array_key_exists('enabled', $rule) || !empty($rule['enabled'])); ?>> <?php esc_html_e('Enabled', 'jas-server-profiles'); ?></label>
                </div>
            <?php endforeach; ?>
            </div>
            <template class="jas-sp-point-rule-template">
                <div class="jas-sp-config-row jas-sp-config-row-points">
                    <label><span><?php esc_html_e('Rule Label', 'jas-server-profiles'); ?></span><input type="text" name="point_rule_label[__index__]" value="" placeholder="<?php esc_attr_e('Example: Forum author bonus', 'jas-server-profiles'); ?>"></label>
                    <label><span><?php esc_html_e('Event Type', 'jas-server-profiles'); ?></span><select name="point_rule_event_type[__index__]">
                            <?php foreach ($event_options as $value => $label) : ?>
                                <option value="<?php echo esc_attr($value); ?>" <?php selected($value, 'weekly_post_days'); ?>><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </select></label>
                    <label><span><?php esc_html_e('Points', 'jas-server-profiles'); ?></span><input type="number" name="point_rule_amount[__index__]" value="" placeholder="<?php esc_attr_e('50', 'jas-server-profiles'); ?>"></label>
                    <label><span><?php esc_html_e('Required Posts', 'jas-server-profiles'); ?></span><input type="number" name="point_rule_threshold_count[__index__]" value="5" min="1" placeholder="<?php esc_attr_e('5', 'jas-server-profiles'); ?>"></label>
                    <label><span><?php esc_html_e('Required Days', 'jas-server-profiles'); ?></span><input type="number" name="point_rule_threshold_days[__index__]" value="3" min="1" max="7" placeholder="<?php esc_attr_e('3', 'jas-server-profiles'); ?>"></label>
                    <label><span><?php esc_html_e('Source Events / Legacy Only', 'jas-server-profiles'); ?></span><input type="text" name="point_rule_source_event_types[__index__]" value="post" placeholder="<?php esc_attr_e('post, forum_thread_reply', 'jas-server-profiles'); ?>"></label>
                    <label><span><?php esc_html_e('Channel IDs / Post-Days Blacklist', 'jas-server-profiles'); ?></span><input type="text" name="point_rule_channel_ids[__index__]" value="" placeholder="<?php esc_attr_e('Comma-separated channels', 'jas-server-profiles'); ?>"></label>
                    <label><span><?php esc_html_e('Category IDs / Post-Days Blacklist', 'jas-server-profiles'); ?></span><input type="text" name="point_rule_category_ids[__index__]" value="" placeholder="<?php esc_attr_e('Comma-separated categories', 'jas-server-profiles'); ?>"></label>
                    <label><span><?php esc_html_e('Cooldown Seconds', 'jas-server-profiles'); ?></span><input type="number" name="point_rule_cooldown_seconds[__index__]" value="0" min="0" placeholder="<?php esc_attr_e('0', 'jas-server-profiles'); ?>"></label>
                    <label class="jas-sp-check"><input type="checkbox" name="point_rule_enabled[__index__]" checked> <?php esc_html_e('Enabled', 'jas-server-profiles'); ?></label>
                </div>
            </template>
            <button type="button" class="button jas-sp-add-point-rule"><?php esc_html_e('New Rule', 'jas-server-profiles'); ?></button>
        </div>
        <?php
        return ob_get_clean();
    }

    private static function role_options_summary($json)
    {
        $options = json_decode($json, true);
        if (!is_array($options) || !$options) {
            return 'No options';
        }

        return implode('; ', array_map(function ($option) {
            $role_ids = $option['roleIds'] ?? array();
            $role_ids = is_array($role_ids) ? $role_ids : array($role_ids);
            return ($option['label'] ?? $option['value'] ?? 'Option') . ' (' . implode(', ', $role_ids) . ')';
        }, $options));
    }

    private static function full_bot_sync()
    {
        global $wpdb;

        $bot_api_url = JAS_SP_Shortcodes::normalize_bot_api_url(get_option('jas_sp_bot_api_url', ''));
        $bot_api_token = get_option('jas_sp_bot_api_token', get_option('jas_sp_bot_token', ''));
        if (!$bot_api_url || !$bot_api_token) {
            return new WP_Error('missing_bot_api', __('Bot API URL and token are required for full sync.', 'jas-server-profiles'));
        }

        $summary = array(
            'ok' => false,
            'checked_at' => current_time('mysql'),
            'push' => array(),
            'pull' => array(),
        );

        $payload = self::bot_config_payload();
        $push = wp_remote_post($bot_api_url . '/wordpress/config-sync', array(
            'timeout' => 25,
            'headers' => array(
                'Content-Type' => 'application/json',
                'x-jas-bot-token' => $bot_api_token,
            ),
            'body' => wp_json_encode($payload),
        ));

        if (is_wp_error($push)) {
            $summary['error'] = $push->get_error_message();
            update_option('jas_sp_last_full_bot_sync', wp_json_encode($summary), false);
            return $push;
        }

        $push_code = wp_remote_retrieve_response_code($push);
        $push_body = json_decode(wp_remote_retrieve_body($push), true);
        $summary['push'] = array(
            'status' => $push_code,
            'body' => is_array($push_body) ? $push_body : substr(wp_remote_retrieve_body($push), 0, 500),
        );
        if ($push_code < 200 || $push_code >= 300) {
            $summary['error'] = 'Bot config push failed.';
            update_option('jas_sp_last_full_bot_sync', wp_json_encode($summary), false);
            return new WP_Error('bot_config_push_failed', wp_remote_retrieve_body($push));
        }

        $status = self::bot_get($bot_api_url, $bot_api_token, '/wordpress/status');
        if (is_wp_error($status)) {
            $summary['pull']['status_error'] = $status->get_error_message();
        } else {
            $summary['pull']['status'] = $status;
            if (!empty($status['messageLoggingStartedAt'])) {
                update_option('jas_sp_message_logging_started_at', sanitize_text_field($status['messageLoggingStartedAt']), false);
            }
        }

        $message_sync = class_exists('JAS_SP_Shortcodes') ? JAS_SP_Shortcodes::sync_message_index_from_bot(array()) : new WP_Error('missing_shortcodes', 'Shortcode sync helper missing.');
        $summary['pull']['messages'] = is_wp_error($message_sync) ? array('ok' => false, 'error' => $message_sync->get_error_message()) : array('ok' => true, 'result' => $message_sync);

        $profile_ids = $wpdb->get_col("SELECT DISTINCT discord_user_id FROM {$wpdb->prefix}jas_sp_profiles WHERE discord_user_id <> '' ORDER BY updated_at DESC");
        $profiles_synced = 0;
        $profile_errors = array();
        foreach ($profile_ids as $discord_id) {
            $profile_result = self::bot_get($bot_api_url, $bot_api_token, '/wordpress/profile', array('discord_user_id' => $discord_id));
            if (is_wp_error($profile_result)) {
                $profile_errors[] = array('discord_user_id' => $discord_id, 'error' => $profile_result->get_error_message());
                continue;
            }

            if (!empty($profile_result['profile']) && is_array($profile_result['profile'])) {
                self::upsert_profile_from_bot($profile_result['profile']);
                $profiles_synced++;
            }
        }
        $summary['pull']['profiles'] = array(
            'requested' => count($profile_ids),
            'synced' => $profiles_synced,
            'errors' => array_slice($profile_errors, 0, 10),
        );

        $summary['ok'] = true;
        update_option('jas_sp_last_full_bot_sync', wp_json_encode($summary), false);
        return $summary;
    }

    private static function bot_config_payload()
    {
        global $wpdb;

        $groups = $wpdb->get_results("SELECT slug, label, mode, is_community_selectable, options_json FROM {$wpdb->prefix}jas_sp_role_groups ORDER BY label ASC", ARRAY_A);
        foreach ($groups as &$group) {
            $group['is_community_selectable'] = (bool) $group['is_community_selectable'];
            $group['options'] = json_decode($group['options_json'], true) ?: array();
            unset($group['options_json']);
        }
        unset($group);

        $rules = $wpdb->get_results("SELECT trigger_role_id, role_group_slug, option_value, remove_trigger_role, enabled FROM {$wpdb->prefix}jas_sp_auto_rules WHERE enabled = 1", ARRAY_A);
        foreach ($rules as &$rule) {
            $rule['remove_trigger_role'] = (bool) $rule['remove_trigger_role'];
            $rule['enabled'] = (bool) $rule['enabled'];
        }
        unset($rule);

        $join_defaults = json_decode(get_option('jas_sp_join_defaults', '[]'), true);
        $join_defaults = is_array($join_defaults) ? array_values($join_defaults) : array();
        $point_rules = json_decode(get_option('jas_sp_point_rules', '[]'), true);
        $point_rules = is_array($point_rules) ? array_values($point_rules) : array();
        $profiles = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}jas_sp_profiles WHERE discord_user_id <> '' ORDER BY updated_at DESC", ARRAY_A);
        foreach ($profiles as &$profile) {
            $profile['points'] = self::effective_total_points($profile);
            $profile['total_points'] = $profile['points'];
            $profile['selected_roles'] = json_decode($profile['selected_roles'] ?? '{}', true) ?: array();
            $profile['inherited_roles'] = json_decode($profile['inherited_roles'] ?? '{}', true) ?: array();
            $profile['meta'] = json_decode($profile['meta'] ?? '{}', true) ?: array();
        }
        unset($profile);

        return array(
            'groups' => $groups,
            'rules' => $rules,
            'joinDefaults' => $join_defaults,
            'pointRules' => $point_rules,
            'profiles' => $profiles,
        );
    }

    private static function bot_get($bot_api_url, $bot_api_token, $path, $args = array())
    {
        $url = $bot_api_url . $path;
        if ($args) {
            $url = add_query_arg($args, $url);
        }

        $response = wp_remote_get($url, array(
            'timeout' => 25,
            'headers' => array('x-jas-bot-token' => $bot_api_token),
        ));
        if (is_wp_error($response)) {
            return $response;
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code < 200 || $code >= 300) {
            return new WP_Error('bot_get_failed', wp_remote_retrieve_body($response));
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        return is_array($body) ? $body : array();
    }

    private static function upsert_profile_from_bot($bot_profile)
    {
        global $wpdb;

        $discord_id = sanitize_text_field($bot_profile['discord_user_id'] ?? '');
        if (!$discord_id) {
            return;
        }

        $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}jas_sp_profiles WHERE discord_user_id = %s", $discord_id));
        $points = intval($bot_profile['points'] ?? 0);
        $data = array(
            'discord_user_id' => $discord_id,
            'discord_username' => sanitize_text_field($bot_profile['discord_username'] ?? ''),
            'display_name' => sanitize_text_field($bot_profile['display_name'] ?? ''),
            'selected_roles' => wp_json_encode($bot_profile['selected_roles'] ?? array()),
            'inherited_roles' => wp_json_encode($bot_profile['inherited_roles'] ?? array()),
            'meta' => wp_json_encode($bot_profile['meta'] ?? array()),
            'updated_at' => current_time('mysql'),
        );

        if (!$existing || self::effective_total_points($existing) === 0) {
            $data['points'] = $points;
            $data['total_points'] = $points;
            $data['lifetime_points'] = max(0, $points);
            $data['points_redeemed'] = 0;
            $data['deductions'] = 0;
        }

        if ($existing) {
            $wpdb->update($wpdb->prefix . 'jas_sp_profiles', $data, array('discord_user_id' => $discord_id));
        } else {
            $data['created_at'] = current_time('mysql');
            $wpdb->insert($wpdb->prefix . 'jas_sp_profiles', $data);
        }
    }
}
