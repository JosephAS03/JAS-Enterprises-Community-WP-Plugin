<?php

if (!defined('ABSPATH')) {
    exit;
}

class JAS_SP_Shortcodes
{
    public static function init()
    {
        add_action('init', array(__CLASS__, 'handle_dashboard_posts'));
        add_action('init', array(__CLASS__, 'handle_profile_posts'));
        add_shortcode('jas_discord_login', array(__CLASS__, 'discord_login'));
        add_shortcode('jas_server_profile', array(__CLASS__, 'profile'));
        add_shortcode('jas_server_dashboard', array(__CLASS__, 'dashboard'));
        add_action('wp_enqueue_scripts', array(__CLASS__, 'assets'));
    }

    public static function assets()
    {
        wp_enqueue_style('jas-sp-public', JAS_SP_URL . 'assets/public.css', array(), JAS_SP_VERSION);
        self::load_uploaded_fonts();
        wp_enqueue_script('jas-sp-point-rules', JAS_SP_URL . 'assets/point-rules.js', array(), JAS_SP_VERSION, true);
        wp_enqueue_style('jas-sp-workspace', JAS_SP_URL . 'assets/workspace.css', array('jas-sp-public'), JAS_SP_VERSION);
        wp_enqueue_script('jas-sp-workspace', JAS_SP_URL . 'assets/workspace.js', array('jas-sp-point-rules'), JAS_SP_VERSION, true);
    }

    private static function load_uploaded_fonts()
    {
        $uploads = wp_get_upload_dir();
        $fonts = array(
            array('Ginto', 400, '6284e0f599173e62453ac15f_Ginto Regular.ttf'),
            array('Ginto', 500, '628637495e0b73615e1e27b6_Ginto Medium.ttf'),
            array('Ginto', 700, '6286374983556efc2e78b45c_Ginto Bold.ttf'),
            array('Ginto Nord', 400, '62593142a696a55ccb710bf1_Ginto Nord Regular.ttf'),
            array('Ginto Nord Black', 900, '625933f807781e4a4303f1cb_Ginto Nord Black.ttf'),
        );
        $css = '';
        foreach ($fonts as list($family, $weight, $filename)) {
            if (is_file($uploads['basedir'] . '/jas-server-profiles/fonts/' . $filename)) {
                $url = esc_url_raw($uploads['baseurl'] . '/jas-server-profiles/fonts/' . rawurlencode($filename));
            } elseif (is_file(JAS_SP_DIR . 'fonts/' . $filename)) {
                $url = esc_url_raw(JAS_SP_URL . 'fonts/' . rawurlencode($filename));
            } else {
                continue;
            }
            if ($url) {
                $css .= '@font-face{font-display:swap;font-style:normal;font-family:"' . $family . '";font-weight:' . $weight . ';src:url("' . $url . '") format("truetype");}';
            }
        }
        if ($css) {
            wp_add_inline_style('jas-sp-public', $css);
        }
    }

    public static function profile()
    {
        global $wpdb;
        $user_id = get_current_user_id();
        if (!$user_id) {
            return '<div class="jas-sp-profile">' . self::discord_login() . '</div>';
        }

        $profile = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}jas_sp_profiles WHERE wp_user_id = %d ORDER BY updated_at DESC LIMIT 1",
            $user_id
        ));
        $groups = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}jas_sp_role_groups WHERE is_community_selectable = 1 ORDER BY label ASC");
        $discord_id = get_user_meta($user_id, 'jas_sp_discord_user_id', true);
        $discord_avatar = get_user_meta($user_id, 'jas_sp_discord_avatar', true);
        $discord_name = get_user_meta($user_id, 'jas_sp_discord_global_name', true) ?: get_user_meta($user_id, 'jas_sp_discord_username', true);
        $avatar_url = $discord_id && $discord_avatar
            ? 'https://cdn.discordapp.com/avatars/' . rawurlencode($discord_id) . '/' . rawurlencode($discord_avatar) . '.png?size=128'
            : get_avatar_url($user_id, array('size' => 128));
        if ($discord_id) {
            self::sync_message_index_from_bot(array($discord_id));
            $bot_profile = self::fetch_profile_from_bot($discord_id);
            if (!is_wp_error($bot_profile) && is_array($bot_profile)) {
                self::upsert_profile_from_bot($user_id, $bot_profile);
                $profile = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM {$wpdb->prefix}jas_sp_profiles WHERE discord_user_id = %s ORDER BY updated_at DESC LIMIT 1",
                    $discord_id
                ));
            }
        }
        $selected_roles = json_decode($profile->selected_roles ?? '{}', true);
        if (!is_array($selected_roles)) {
            $selected_roles = array();
        }
        $inherited_roles = json_decode($profile->inherited_roles ?? '{}', true);
        if (!is_array($inherited_roles)) {
            $inherited_roles = array();
        }
        $active_roles = $selected_roles;
        foreach ($inherited_roles as $group_slug => $inherited) {
            $inherited_value = is_array($inherited) ? ($inherited['optionValue'] ?? '') : $inherited;
            if (!$inherited_value) {
                continue;
            }
            $current_active = $active_roles[$group_slug] ?? array();
            $current_active = is_array($current_active) ? $current_active : array($current_active);
            $current_active[] = $inherited_value;
            $active_roles[$group_slug] = array_values(array_unique(array_filter($current_active)));
        }
        $notices = array(
            'roles-updated' => __('Your roles were updated on Discord.', 'jas-server-profiles'),
            'discord-sync-failed' => __('Could not update Discord. Check your selections and try again.', 'jas-server-profiles'),
            'discord-not-linked' => __('Sign in with Discord to manage your roles.', 'jas-server-profiles'),
        );
        $notice = sanitize_key(wp_unslash($_GET['jas_sp_profile_notice'] ?? ''));
        $selected_labels = array();
        foreach ($groups as $label_group) {
            $group_selected = $active_roles[$label_group->slug] ?? array();
            $group_selected_values = is_array($group_selected) ? $group_selected : array($group_selected);
            $label_options = json_decode($label_group->options_json, true) ?: array();
            foreach ($label_options as $label_option) {
                if (in_array($label_option['value'] ?? '', $group_selected_values, true)) {
                    $selected_labels[] = $label_option['label'] ?? $label_option['value'];
                }
            }
        }

        ob_start();
        ?>
        <section class="jas-sp-workspace jas-sp-member">
            <div class="jas-sp-member-body">
                <header class="jas-sp-member-header">
                    <img class="jas-sp-member-avatar" src="<?php echo esc_url($avatar_url); ?>" alt="" width="72" height="72">
                    <div class="jas-sp-member-name">
                        <p><?php esc_html_e('JAS Enterprises Community', 'jas-server-profiles'); ?></p>
                        <h2><?php printf(esc_html__('Hello, %s', 'jas-server-profiles'), esc_html($discord_name ?: wp_get_current_user()->display_name)); ?></h2>
                    </div>
                    <div class="jas-sp-member-balance">
                        <span><?php esc_html_e('Total points', 'jas-server-profiles'); ?></span>
                        <strong><?php echo esc_html(number_format_i18n(self::effective_total_points($profile))); ?></strong>
                    </div>
                </header>
                <div class="jas-sp-current-roles">
                    <h3><?php esc_html_e('Current selectable roles', 'jas-server-profiles'); ?></h3>
                    <?php if ($selected_labels) : ?>
                        <ul><?php foreach ($selected_labels as $label) : ?><li><?php echo esc_html($label); ?></li><?php endforeach; ?></ul>
                    <?php else : ?>
                        <p><?php esc_html_e('None selected', 'jas-server-profiles'); ?></p>
                    <?php endif; ?>
                </div>
                <?php if (isset($notices[$notice])) : ?>
                    <p class="jas-sp-feedback" data-error="<?php echo $notice === 'roles-updated' ? 'false' : 'true'; ?>" role="status"><?php echo esc_html($notices[$notice]); ?></p>
                <?php endif; ?>
                <h3 class="jas-sp-member-section-title"><?php esc_html_e('Select roles', 'jas-server-profiles'); ?></h3>
                <?php if (!$discord_id || !$groups) : ?>
                    <p class="jas-sp-empty"><?php echo esc_html(!$discord_id ? __('Sign in with Discord to manage your roles.', 'jas-server-profiles') : __('There are no selectable roles yet.', 'jas-server-profiles')); ?></p>
                <?php else : ?>
            <form class="jas-sp-member-role-form" method="post">
                <?php wp_nonce_field('jas_sp_profile_roles'); ?>
                <input type="hidden" name="jas_sp_profile_action" value="roles">
                <div class="jas-sp-member-categories">
            <?php foreach ($groups as $group) :
                $options = json_decode($group->options_json, true) ?: array();
                $current = (array) ($active_roles[$group->slug] ?? array());
                $inherited = $inherited_roles[$group->slug] ?? '';
                $inherited_value = is_array($inherited) ? ($inherited['optionValue'] ?? '') : $inherited;
                $count = count(array_intersect($current, array_column($options, 'value')));
                $single_inherited = $group->mode !== 'multi' && $inherited_value && in_array($inherited_value, array_column($options, 'value'), true);
                ?>
                <details class="jas-sp-member-category" data-mode="<?php echo $group->mode === 'multi' ? 'multi' : 'single'; ?>">
                    <summary>
                        <span class="jas-sp-category-name"><?php echo esc_html($group->label); ?><small><?php echo esc_html($group->mode === 'multi' ? __('Multiple choices', 'jas-server-profiles') : __('Single choice', 'jas-server-profiles')); ?></small></span>
                        <span class="jas-sp-category-count"><span data-role-count><?php echo esc_html($count); ?></span> <?php esc_html_e('selected', 'jas-server-profiles'); ?></span>
                        <?php echo self::icon('chevron-down'); ?>
                    </summary>
                    <ul class="jas-sp-member-options">
                        <?php foreach ($options as $option) :
                            $value = sanitize_text_field($option['value'] ?? '');
                            $checked = in_array($value, $current, true);
                            $locked = !empty($option['locked']) || !empty($option['defaultLocked']);
                            $is_inherited = $value !== '' && $value === $inherited_value;
                            ?>
                            <li>
                                <label class="jas-sp-member-option">
                                    <input type="checkbox" name="roles[<?php echo esc_attr($group->slug); ?>][]" value="<?php echo esc_attr($value); ?>" <?php checked($checked); ?> <?php disabled($locked || $is_inherited || $single_inherited); ?>>
                                    <span>
                                        <strong><?php echo esc_html($option['label'] ?? $option['value'] ?? 'Role'); ?></strong>
                                        <?php if (!empty($option['description'])) : ?>
                                            <small><?php echo esc_html($option['description']); ?></small>
                                        <?php endif; ?>
                                    </span>
                                    <?php if ($locked || $is_inherited) : ?>
                                        <small class="jas-sp-option-source"><?php echo esc_html($is_inherited ? __('Inherited', 'jas-server-profiles') : __('Staff managed', 'jas-server-profiles')); ?></small>
                                    <?php elseif ($single_inherited) : ?>
                                        <small class="jas-sp-option-source"><?php esc_html_e('Set by inherited role', 'jas-server-profiles'); ?></small>
                                    <?php endif; ?>
                                </label>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </details>
            <?php endforeach; ?>
                </div>
                <div class="jas-sp-member-actions">
                    <span data-role-status role="status" data-clean="<?php esc_attr_e('No unsaved changes', 'jas-server-profiles'); ?>" data-dirty="<?php esc_attr_e('Unsaved changes', 'jas-server-profiles'); ?>"></span>
                    <button type="reset" class="jas-sp-secondary" hidden><?php esc_html_e('Discard', 'jas-server-profiles'); ?></button>
                    <button type="submit"><?php esc_html_e('Save roles', 'jas-server-profiles'); ?></button>
                </div>
            </form>
                <?php endif; ?>
            </div>
        </section>
        <?php
        return ob_get_clean();
    }

    public static function handle_profile_posts()
    {
        if (empty($_POST['jas_sp_profile_action']) || $_POST['jas_sp_profile_action'] !== 'roles') {
            return;
        }

        if (!is_user_logged_in()) {
            wp_safe_redirect(JAS_SP_Auth::login_url(home_url(add_query_arg(array(), $_SERVER['REQUEST_URI'] ?? '/'))));
            exit;
        }

        check_admin_referer('jas_sp_profile_roles');

        $user_id = get_current_user_id();
        $discord_id = get_user_meta($user_id, 'jas_sp_discord_user_id', true);
        if (!$discord_id) {
            self::redirect_profile_notice('discord-not-linked');
        }
        self::sync_message_index_from_bot(array($discord_id));

        global $wpdb;
        $groups = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}jas_sp_role_groups WHERE is_community_selectable = 1 ORDER BY label ASC");
        $live_profile = self::fetch_profile_from_bot($discord_id);
        if (!is_wp_error($live_profile) && is_array($live_profile)) {
            self::upsert_profile_from_bot($user_id, $live_profile);
        }
        $profile = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}jas_sp_profiles WHERE discord_user_id = %s", $discord_id));
        $inherited_roles = json_decode($profile->inherited_roles ?? '{}', true);
        if (!is_array($inherited_roles)) {
            $inherited_roles = array();
        }
        $posted_roles = wp_unslash($_POST['roles'] ?? array());
        $selections = array();

        foreach ($groups as $group) {
            $options = json_decode($group->options_json, true) ?: array();
            $allowed = array_map(function ($option) {
                if (!empty($option['locked']) || !empty($option['defaultLocked'])) {
                    return '';
                }
                return sanitize_text_field($option['value'] ?? '');
            }, $options);
            $raw = $posted_roles[$group->slug] ?? array();
            $values = is_array($raw) ? array_map('sanitize_text_field', $raw) : array(sanitize_text_field($raw));
            $values = array_values(array_intersect(array_filter($values), $allowed));
            $inherited = $inherited_roles[$group->slug] ?? array();
            $inherited_value = is_array($inherited) ? ($inherited['optionValue'] ?? '') : $inherited;
            if ($group->mode !== 'multi' && $inherited_value && in_array($inherited_value, array_column($options, 'value'), true)) {
                if (in_array($inherited_value, $allowed, true)) {
                    $selections[$group->slug] = $inherited_value;
                }
                continue;
            }
            if ($inherited_value && in_array($inherited_value, $allowed, true)) {
                $values[] = $inherited_value;
                $values = array_values(array_unique(array_filter($values)));
            }

            if ($group->mode === 'multi') {
                $selections[$group->slug] = $values;
            } else {
                $selections[$group->slug] = end($values) ?: '';
            }
        }

        $result = self::push_roles_to_bot($discord_id, $selections);
        if (is_wp_error($result)) {
            self::redirect_profile_notice('discord-sync-failed');
        }

        $now = current_time('mysql');
        if ($profile) {
            $wpdb->update($wpdb->prefix . 'jas_sp_profiles', array(
                'wp_user_id' => $user_id,
                'selected_roles' => wp_json_encode($selections),
                'updated_at' => $now,
            ), array('discord_user_id' => $discord_id));
        } else {
            $user = wp_get_current_user();
            $wpdb->insert($wpdb->prefix . 'jas_sp_profiles', array(
                'wp_user_id' => $user_id,
                'discord_user_id' => $discord_id,
                'discord_username' => get_user_meta($user_id, 'jas_sp_discord_username', true),
                'display_name' => $user->display_name,
                'points' => 0,
                'lifetime_points' => 0,
                'points_redeemed' => 0,
                'total_points' => 0,
                'deductions' => 0,
                'selected_roles' => wp_json_encode($selections),
                'updated_at' => $now,
                'created_at' => $now,
            ));
        }

        self::redirect_profile_notice('roles-updated');
    }

    private static function push_roles_to_bot($discord_id, $selections)
    {
        $bot_api_url = self::normalize_bot_api_url(get_option('jas_sp_bot_api_url', ''));
        $bot_api_token = get_option('jas_sp_bot_api_token', get_option('jas_sp_bot_token', ''));

        if (!$bot_api_url || !$bot_api_token) {
            $fallback = self::push_roles_to_discord($discord_id, $selections);
            self::save_role_sync_debug(array(
                'ok' => !is_wp_error($fallback),
                'path' => 'direct_discord',
                'reason' => 'missing_bot_api_url_or_token',
                'error' => is_wp_error($fallback) ? $fallback->get_error_message() : '',
            ));
            return $fallback;
        }

        $response = wp_remote_post($bot_api_url . '/wordpress/role-sync', array(
            'timeout' => 20,
            'headers' => array(
                'Content-Type' => 'application/json',
                'x-jas-bot-token' => $bot_api_token,
            ),
            'body' => wp_json_encode(array(
                'discord_user_id' => $discord_id,
                'selections' => $selections,
            )),
        ));

        if (is_wp_error($response)) {
            $fallback = self::push_roles_to_discord($discord_id, $selections);
            self::save_role_sync_debug(array(
                'ok' => !is_wp_error($fallback),
                'path' => 'direct_discord_fallback',
                'bot_url' => $bot_api_url . '/wordpress/role-sync',
                'bot_error' => $response->get_error_message(),
                'fallback_error' => is_wp_error($fallback) ? $fallback->get_error_message() : '',
            ));
            return $fallback;
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code < 200 || $code >= 300) {
            $fallback = self::push_roles_to_discord($discord_id, $selections);
            self::save_role_sync_debug(array(
                'ok' => !is_wp_error($fallback),
                'path' => 'direct_discord_fallback',
                'bot_url' => $bot_api_url . '/wordpress/role-sync',
                'bot_status' => $code,
                'bot_body' => substr(wp_remote_retrieve_body($response), 0, 500),
                'fallback_error' => is_wp_error($fallback) ? $fallback->get_error_message() : '',
            ));
            return $fallback;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (is_array($body) && !empty($body['skipped'])) {
            $fallback = self::push_roles_to_discord($discord_id, $selections);
            self::save_role_sync_debug(array(
                'ok' => !is_wp_error($fallback),
                'path' => 'direct_discord_fallback',
                'reason' => 'bot_skipped_role_groups_or_options',
                'bot_response' => $body,
                'fallback_error' => is_wp_error($fallback) ? $fallback->get_error_message() : '',
            ));
            return $fallback;
        }

        self::save_role_sync_debug(array(
            'ok' => true,
            'path' => 'bot_api',
            'bot_url' => $bot_api_url . '/wordpress/role-sync',
            'bot_response' => is_array($body) ? $body : array(),
        ));
        return true;
    }

    private static function save_role_sync_debug($data)
    {
        $data['checked_at'] = current_time('mysql');
        update_option('jas_sp_last_role_sync', wp_json_encode($data), false);
    }

    private static function push_roles_to_discord($discord_id, $selections)
    {
        global $wpdb;
        $guild_id = get_option('jas_sp_guild_id', '');
        $discord_bot_token = get_option('jas_sp_discord_bot_token', '');

        if (!$guild_id || !$discord_bot_token) {
            return new WP_Error('missing_discord_direct_sync', 'Discord Guild ID and Discord Bot Token are required for direct role sync.');
        }

        $groups = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}jas_sp_role_groups WHERE is_community_selectable = 1 ORDER BY label ASC");
        $roles_to_add = array();
        $roles_to_remove = array();

        foreach ($groups as $group) {
            $options = json_decode($group->options_json, true) ?: array();
            $selected_values = $selections[$group->slug] ?? array();
            $selected_values = is_array($selected_values) ? $selected_values : array($selected_values);
            $selected_values = array_values(array_filter(array_map('sanitize_text_field', $selected_values)));
            $group_role_ids = array();
            $selected_role_ids = array();

            foreach ($options as $option) {
                if (!empty($option['locked']) || !empty($option['defaultLocked'])) {
                    continue;
                }

                $role_ids = $option['roleIds'] ?? array();
                $role_ids = is_array($role_ids) ? $role_ids : array($role_ids);
                $role_ids = array_values(array_filter(array_map('sanitize_text_field', $role_ids)));
                $group_role_ids = array_merge($group_role_ids, $role_ids);

                if (in_array($option['value'] ?? '', $selected_values, true)) {
                    $selected_role_ids = array_merge($selected_role_ids, $role_ids);
                }
            }

            $roles_to_add = array_merge($roles_to_add, $selected_role_ids);
            $roles_to_remove = array_merge($roles_to_remove, array_diff($group_role_ids, $selected_role_ids));
        }

        $roles_to_add = array_values(array_unique(array_filter($roles_to_add)));
        $roles_to_remove = array_values(array_unique(array_diff(array_filter($roles_to_remove), $roles_to_add)));

        foreach ($roles_to_remove as $role_id) {
            $result = self::discord_role_request('DELETE', $guild_id, $discord_id, $role_id, $discord_bot_token);
            if (is_wp_error($result)) {
                return $result;
            }
        }

        foreach ($roles_to_add as $role_id) {
            $result = self::discord_role_request('PUT', $guild_id, $discord_id, $role_id, $discord_bot_token);
            if (is_wp_error($result)) {
                return $result;
            }
        }

        return true;
    }

    private static function discord_role_request($method, $guild_id, $discord_id, $role_id, $discord_bot_token)
    {
        $url = sprintf(
            'https://discord.com/api/v10/guilds/%s/members/%s/roles/%s',
            rawurlencode($guild_id),
            rawurlencode($discord_id),
            rawurlencode($role_id)
        );
        $response = wp_remote_request($url, array(
            'method' => $method,
            'timeout' => 20,
            'headers' => array(
                'Authorization' => 'Bot ' . $discord_bot_token,
                'Content-Type' => 'application/json',
            ),
        ));

        if (is_wp_error($response)) {
            return $response;
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code < 200 || $code >= 300) {
            return new WP_Error('discord_role_sync_failed', wp_remote_retrieve_body($response));
        }

        return true;
    }

    private static function fetch_profile_from_bot($discord_id)
    {
        $bot_api_url = self::normalize_bot_api_url(get_option('jas_sp_bot_api_url', ''));
        $bot_api_token = get_option('jas_sp_bot_api_token', get_option('jas_sp_bot_token', ''));

        if (!$bot_api_url || !$bot_api_token) {
            return self::fetch_profile_from_discord($discord_id);
        }

        $response = wp_remote_get(add_query_arg('discord_user_id', rawurlencode($discord_id), $bot_api_url . '/wordpress/profile'), array(
            'timeout' => 20,
            'headers' => array(
                'x-jas-bot-token' => $bot_api_token,
            ),
        ));

        if (is_wp_error($response)) {
            $fallback = self::fetch_profile_from_discord($discord_id);
            return is_wp_error($fallback) ? $response : $fallback;
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code < 200 || $code >= 300) {
            $fallback = self::fetch_profile_from_discord($discord_id);
            return is_wp_error($fallback) ? new WP_Error('bot_api_failed', wp_remote_retrieve_body($response)) : $fallback;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        return $body['profile'] ?? new WP_Error('invalid_bot_profile', 'Bot profile response was invalid.');
    }

    private static function fetch_profile_from_discord($discord_id)
    {
        global $wpdb;
        $guild_id = get_option('jas_sp_guild_id', '');
        $discord_bot_token = get_option('jas_sp_discord_bot_token', '');

        if (!$guild_id || !$discord_bot_token) {
            return new WP_Error('missing_discord_direct_read', 'Discord Guild ID and Discord Bot Token are required for direct role reads.');
        }

        $url = sprintf(
            'https://discord.com/api/v10/guilds/%s/members/%s',
            rawurlencode($guild_id),
            rawurlencode($discord_id)
        );
        $response = wp_remote_get($url, array(
            'timeout' => 20,
            'headers' => array(
                'Authorization' => 'Bot ' . $discord_bot_token,
                'Content-Type' => 'application/json',
            ),
        ));

        if (is_wp_error($response)) {
            return $response;
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code < 200 || $code >= 300) {
            return new WP_Error('discord_profile_read_failed', wp_remote_retrieve_body($response));
        }

        $member = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($member)) {
            return new WP_Error('invalid_discord_member', 'Discord member response was invalid.');
        }

        $active_role_ids = array_values(array_map('strval', $member['roles'] ?? array()));
        $selected_roles = self::map_role_ids_to_selections($active_role_ids);
        $user = $member['user'] ?? array();

        return array(
            'discord_user_id' => $discord_id,
            'discord_username' => sanitize_text_field($user['username'] ?? ''),
            'display_name' => sanitize_text_field($member['nick'] ?? $user['global_name'] ?? $user['username'] ?? ''),
            'points' => intval($wpdb->get_var($wpdb->prepare("SELECT CASE WHEN total_points <> 0 OR points = 0 THEN total_points ELSE points END FROM {$wpdb->prefix}jas_sp_profiles WHERE discord_user_id = %s", $discord_id)) ?: 0),
            'selected_roles' => $selected_roles,
            'inherited_roles' => array(),
            'meta' => array(
                'liveRoleIds' => $active_role_ids,
                'syncedFromDiscordAt' => current_time('mysql'),
                'source' => 'wordpress_direct_discord_read',
            ),
        );
    }

    private static function map_role_ids_to_selections($active_role_ids)
    {
        global $wpdb;
        $active_role_ids = array_values(array_unique(array_map('strval', $active_role_ids)));
        $selected_roles = array();
        $groups = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}jas_sp_role_groups WHERE is_community_selectable = 1 ORDER BY label ASC");

        foreach ($groups as $group) {
            $matched_values = array();
            $options = json_decode($group->options_json, true) ?: array();
            foreach ($options as $option) {
                $role_ids = $option['roleIds'] ?? array();
                $role_ids = is_array($role_ids) ? $role_ids : array($role_ids);
                $role_ids = array_values(array_filter(array_map('strval', $role_ids)));
                if ($role_ids && !array_diff($role_ids, $active_role_ids)) {
                    $matched_values[] = sanitize_text_field($option['value'] ?? '');
                }
            }

            $matched_values = array_values(array_filter($matched_values));
            if ($matched_values) {
                $selected_roles[$group->slug] = $group->mode === 'multi' ? $matched_values : end($matched_values);
            }
        }

        return $selected_roles;
    }

    private static function upsert_profile_from_bot($user_id, $bot_profile)
    {
        global $wpdb;

        $discord_id = sanitize_text_field($bot_profile['discord_user_id'] ?? '');
        if (!$discord_id) {
            return;
        }

        $now = current_time('mysql');
        $data = array(
            'wp_user_id' => $user_id,
            'discord_user_id' => $discord_id,
            'discord_username' => sanitize_text_field($bot_profile['discord_username'] ?? ''),
            'display_name' => sanitize_text_field($bot_profile['display_name'] ?? ''),
            'selected_roles' => wp_json_encode($bot_profile['selected_roles'] ?? array()),
            'inherited_roles' => wp_json_encode($bot_profile['inherited_roles'] ?? array()),
            'meta' => wp_json_encode($bot_profile['meta'] ?? array()),
            'updated_at' => $now,
        );

        $existing_profile = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}jas_sp_profiles WHERE discord_user_id = %s", $discord_id));
        $existing = $existing_profile ? $existing_profile->id : 0;
        if ($existing) {
            $bot_points = intval($bot_profile['points'] ?? 0);
            if (self::effective_total_points($existing_profile) === 0 && $bot_points !== 0) {
                $data['points'] = $bot_points;
                $data['total_points'] = $bot_points;
                $data['lifetime_points'] = max(0, $bot_points);
                $data['points_redeemed'] = 0;
                $data['deductions'] = 0;
            }
            $wpdb->update($wpdb->prefix . 'jas_sp_profiles', $data, array('discord_user_id' => $discord_id));
        } else {
            $points = intval($bot_profile['points'] ?? 0);
            $data['points'] = $points;
            $data['total_points'] = $points;
            $data['lifetime_points'] = max(0, $points);
            $data['points_redeemed'] = 0;
            $data['deductions'] = 0;
            $data['created_at'] = $now;
            $wpdb->insert($wpdb->prefix . 'jas_sp_profiles', $data);
        }
    }

    private static function test_bot_api()
    {
        $bot_api_url = self::normalize_bot_api_url(get_option('jas_sp_bot_api_url', ''));
        $bot_api_token = get_option('jas_sp_bot_api_token', get_option('jas_sp_bot_token', ''));

        if (!$bot_api_url || !$bot_api_token) {
            return new WP_Error('missing_bot_api', 'Bot API URL and token are required.');
        }

        $health = wp_remote_get($bot_api_url . '/health', array(
            'timeout' => 15,
        ));
        if (is_wp_error($health)) {
            update_option('jas_sp_last_bot_api_test', wp_json_encode(array(
                'ok' => false,
                'url' => $bot_api_url . '/health',
                'error' => $health->get_error_message(),
                'checked_at' => current_time('mysql'),
            )), false);
            return $health;
        }

        $health_code = wp_remote_retrieve_response_code($health);
        if ($health_code < 200 || $health_code >= 300) {
            update_option('jas_sp_last_bot_api_test', wp_json_encode(array(
                'ok' => false,
                'url' => $bot_api_url . '/health',
                'status' => $health_code,
                'body' => substr(wp_remote_retrieve_body($health), 0, 500),
                'checked_at' => current_time('mysql'),
            )), false);
            return new WP_Error('bot_health_failed', 'Bot health check failed.');
        }

        $response = wp_remote_get($bot_api_url . '/wordpress/status', array(
            'timeout' => 15,
            'headers' => array(
                'x-jas-bot-token' => $bot_api_token,
            ),
        ));
        if (is_wp_error($response)) {
            update_option('jas_sp_last_bot_api_test', wp_json_encode(array(
                'ok' => false,
                'url' => $bot_api_url . '/wordpress/status',
                'error' => $response->get_error_message(),
                'checked_at' => current_time('mysql'),
            )), false);
            return $response;
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code < 200 || $code >= 300) {
            update_option('jas_sp_last_bot_api_test', wp_json_encode(array(
                'ok' => false,
                'url' => $bot_api_url . '/wordpress/status',
                'status' => $code,
                'body' => substr(wp_remote_retrieve_body($response), 0, 500),
                'checked_at' => current_time('mysql'),
            )), false);
            return new WP_Error('bot_api_failed', wp_remote_retrieve_body($response));
        }

        update_option('jas_sp_last_bot_api_test', wp_json_encode(array(
            'ok' => true,
            'url' => $bot_api_url . '/wordpress/status',
            'status' => $code,
            'body' => substr(wp_remote_retrieve_body($response), 0, 500),
            'checked_at' => current_time('mysql'),
        )), false);
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (!empty($body['messageLoggingStartedAt'])) {
            update_option('jas_sp_message_logging_started_at', sanitize_text_field($body['messageLoggingStartedAt']), false);
        }
        return true;
    }

    public static function normalize_bot_api_url($url)
    {
        $url = trim((string) $url);
        if (!$url) {
            return '';
        }

        if (!preg_match('#^https?://#i', $url)) {
            $url = 'http://' . $url;
        }

        $url = untrailingslashit($url);
        $known_suffixes = array('/health', '/wordpress/status', '/wordpress/profile', '/wordpress/role-sync', '/wordpress/message-index', '/wordpress/config-sync', '/wordpress/community-role');
        foreach ($known_suffixes as $suffix) {
            if (substr($url, -strlen($suffix)) === $suffix) {
                $url = substr($url, 0, -strlen($suffix));
                break;
            }
        }

        return untrailingslashit($url);
    }

    private static function redirect_profile_notice($notice)
    {
        wp_safe_redirect(add_query_arg('jas_sp_profile_notice', $notice, wp_get_referer() ?: home_url('/')));
        exit;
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

    public static function discord_login($atts = array())
    {
        if (is_user_logged_in()) {
            return '<div class="jas-sp-login-shell"><p class="jas-sp-login-state">' . esc_html__('You are signed in.', 'jas-server-profiles') . '</p></div>';
        }

        $redirect = esc_url_raw(wp_unslash($_GET['redirect_to'] ?? ''));
        if (!$redirect) {
            $redirect = home_url('/');
        }

        if (!empty($_GET['wplogin'])) {
            $form = wp_login_form(array(
                'echo' => false,
                'redirect' => $redirect,
                'label_username' => __('Username or Email', 'jas-server-profiles'),
                'label_password' => __('Password', 'jas-server-profiles'),
                'label_log_in' => __('Log In', 'jas-server-profiles'),
                'remember' => true,
            ));

            return '<div class="jas-sp-login-shell jas-sp-wp-login-shell">'
                . '<section class="jas-sp-login-card jas-sp-wp-login-card">'
                . '<div class="jas-sp-login-orb">WP</div>'
                . '<p class="jas-sp-login-kicker">' . esc_html__('Fallback Access', 'jas-server-profiles') . '</p>'
                . '<h2>' . esc_html__('WordPress Login', 'jas-server-profiles') . '</h2>'
                . '<p>' . esc_html__('Use this only for site administrator access.', 'jas-server-profiles') . '</p>'
                . $form
                . '<a class="jas-sp-login-small-link" href="' . esc_url(remove_query_arg('wplogin')) . '">' . esc_html__('Use Discord instead', 'jas-server-profiles') . '</a>'
                . '</section></div>';
        }

        $client_id = get_option('jas_sp_discord_client_id', '');
        $discord_url = $client_id ? JAS_SP_Auth::login_url($redirect) : '';
        return '<div class="jas-sp-login-shell">'
            . '<section class="jas-sp-login-card">'
            . '<div class="jas-sp-login-server-rail"><span></span><span></span><span></span></div>'
            . '<div class="jas-sp-login-mark">JAS</div>'
            . '<p class="jas-sp-login-kicker">' . esc_html__('JAS Enterprises Community', 'jas-server-profiles') . '</p>'
            . '<h2>' . esc_html__('Continue with Discord', 'jas-server-profiles') . '</h2>'
            . '<p>' . esc_html__('Sign in with your Discord account to manage your server profile, roles, and points.', 'jas-server-profiles') . '</p>'
            . ($discord_url
                ? '<a class="jas-sp-discord-button jas-sp-login-discord-button" href="' . esc_url($discord_url) . '"><span class="jas-sp-discord-glyph">Discord</span>' . esc_html__('Login with Discord', 'jas-server-profiles') . '</a>'
                : '<div class="jas-sp-login-warning">' . esc_html__('Discord login is not configured yet.', 'jas-server-profiles') . '</div>')
            . '<span class="jas-sp-login-footnote">' . esc_html__('Discord is the only public login method for this community.', 'jas-server-profiles') . '</span>'
            . '</section></div>';
    }

    public static function handle_dashboard_posts()
    {
        if (!empty($_GET['jas_sp_points_export']) && JAS_SP_Auth::current_user_can_manage_server()) {
            self::export_points_audit_csv();
        }
        if (!empty($_GET['jas_sp_messages_export']) && JAS_SP_Auth::current_user_can_manage_server()) {
            self::export_message_index_csv();
        }

        if (empty($_POST['jas_sp_front_action']) || !JAS_SP_Auth::current_user_can_manage_server()) {
            return;
        }

        check_admin_referer('jas_sp_front_dashboard');
        global $wpdb;

        $action = sanitize_key($_POST['jas_sp_front_action']);
        $now = current_time('mysql');

        if ($action === 'settings') {
            update_option('jas_sp_guild_id', sanitize_text_field(wp_unslash($_POST['guild_id'] ?? '')), false);
            update_option('jas_sp_bot_token', sanitize_text_field(wp_unslash($_POST['bot_token'] ?? '')), false);
            update_option('jas_sp_discord_client_id', sanitize_text_field(wp_unslash($_POST['discord_client_id'] ?? '')), false);
            update_option('jas_sp_discord_client_secret', sanitize_text_field(wp_unslash($_POST['discord_client_secret'] ?? '')), false);
            update_option('jas_sp_discord_bot_token', sanitize_text_field(wp_unslash($_POST['discord_bot_token'] ?? '')), false);
            update_option('jas_sp_discord_admin_role_ids', sanitize_text_field(wp_unslash($_POST['discord_admin_role_ids'] ?? '')), false);
            update_option('jas_sp_bot_api_url', esc_url_raw(self::normalize_bot_api_url(wp_unslash($_POST['bot_api_url'] ?? ''))), false);
            update_option('jas_sp_bot_api_token', sanitize_text_field(wp_unslash($_POST['bot_api_token'] ?? '')), false);
            update_option('jas_sp_require_login', !empty($_POST['require_login']) ? 1 : 0, false);
            self::redirect_with_notice('settings-saved');
        }

        if ($action === 'bot_api_test') {
            $result = self::test_bot_api();
            self::redirect_with_notice(is_wp_error($result) ? 'bot-api-failed' : 'bot-api-connected');
        }

        if ($action === 'role_group') {
            $slug = sanitize_title(wp_unslash($_POST['slug'] ?? ''));
            $label = sanitize_text_field(wp_unslash($_POST['label'] ?? ''));
            $mode = in_array($_POST['mode'] ?? 'single', array('single', 'multi'), true) ? $_POST['mode'] : 'single';
            $options = self::build_role_options_from_post();

            if (!$slug || !$label || !$options) {
                self::redirect_with_notice('invalid-role-group');
            }

            $wpdb->replace($wpdb->prefix . 'jas_sp_role_groups', array(
                'slug' => $slug,
                'label' => $label,
                'mode' => $mode,
                'is_community_selectable' => !empty($_POST['is_community_selectable']) ? 1 : 0,
                'options_json' => wp_json_encode($options),
                'updated_at' => $now,
                'created_at' => $now,
            ));
            self::redirect_with_notice('role-group-saved');
        }

        if ($action === 'auto_rule') {
            list($group_slug, $option_value) = self::posted_role_choice();
            $trigger = sanitize_text_field(wp_unslash($_POST['trigger_role_id'] ?? ''));
            if (!$group_slug || !$trigger) {
                self::redirect_with_notice('invalid-auto-rule');
            }
            $wpdb->insert($wpdb->prefix . 'jas_sp_auto_rules', array(
                'trigger_role_id' => $trigger,
                'role_group_slug' => $group_slug,
                'option_value' => $option_value,
                'remove_trigger_role' => !empty($_POST['remove_trigger_role']) ? 1 : 0,
                'enabled' => !empty($_POST['enabled']) ? 1 : 0,
                'updated_at' => $now,
                'created_at' => $now,
            ));
            self::redirect_with_notice('auto-rule-saved');
        }

        if ($action === 'join_default') {
            list($group_slug, $option_value) = self::posted_role_choice();
            if (!$group_slug) {
                self::redirect_with_notice('invalid-join-default');
            }
            $rows = json_decode(get_option('jas_sp_join_defaults', '[]'), true);
            if (!is_array($rows)) {
                $rows = array();
            }

            $rows[] = array(
                'group_slug' => $group_slug,
                'option_value' => $option_value,
                'enabled' => !empty($_POST['enabled']) ? 1 : 0,
            );
            update_option('jas_sp_join_defaults', wp_json_encode($rows), false);
            self::redirect_with_notice('join-default-saved');
        }

        if ($action === 'point_rules') {
            $rules = self::build_point_rules_from_post();
            if ($rules === null) {
                self::redirect_with_notice('invalid-point-rules');
            }

            update_option('jas_sp_point_rules', wp_json_encode($rules), false);
            self::redirect_with_notice('point-rules-saved');
        }

        if ($action === 'point_recovery_preview' || $action === 'point_recovery_apply') {
            self::handle_point_recovery($action);
        }

        if ($action === 'points') {
            $discord_user_id = sanitize_text_field(wp_unslash($_POST['discord_user_id'] ?? ''));
            $amount = abs(intval($_POST['amount'] ?? 0));
            $transaction_type = sanitize_key(wp_unslash($_POST['transaction_type'] ?? 'earned'));
            $reason = sanitize_text_field(wp_unslash($_POST['reason'] ?? 'Front-end dashboard adjustment'));

            if (!$discord_user_id || $amount <= 0) {
                self::redirect_with_notice('invalid-points');
            }

            $result = JAS_SP_Points::apply_transaction(
                $discord_user_id,
                $amount,
                $transaction_type,
                $reason,
                get_user_meta(get_current_user_id(), 'jas_sp_discord_user_id', true),
                'admin'
            );
            if (is_wp_error($result)) {
                self::redirect_with_notice('invalid-points');
            }
            self::redirect_with_notice('points-saved');
        }
    }

    private static function redirect_with_notice($notice)
    {
        $action = sanitize_key(wp_unslash($_POST['jas_sp_front_action'] ?? ''));
        $views = array('role_group' => 'roles', 'auto_rule' => 'roles', 'join_default' => 'roles', 'point_rules' => 'points', 'points' => 'points', 'point_recovery_preview' => 'points', 'point_recovery_apply' => 'points', 'settings' => 'settings', 'bot_api_test' => 'settings');
        $url = wp_get_referer() ?: (get_permalink(get_option('jas_sp_dashboard_page_id')) ?: home_url('/'));
        $anchor = strpos($action, 'point_recovery_') === 0 ? '#jas-sp-point-recovery' : '';
        wp_safe_redirect(add_query_arg(array('jas_sp_notice' => $notice, 'jas_sp_view' => $views[$action] ?? 'overview'), $url) . $anchor);
        exit;
    }

    private static function handle_point_recovery($action)
    {
        $user_id = get_current_user_id();
        $key = 'jas_sp_point_recovery_' . $user_id;
        if ($action === 'point_recovery_preview') {
            $input = array(
                'mode' => ($_POST['recovery_mode'] ?? '') === 'all-time' ? 'all-time' : 'range',
                'from' => sanitize_text_field(wp_unslash($_POST['recovery_from'] ?? '')),
                'through' => sanitize_text_field(wp_unslash($_POST['recovery_through'] ?? '')),
                'batchDays' => intval($_POST['recovery_batch_days'] ?? 7),
                'memberId' => sanitize_text_field(wp_unslash($_POST['recovery_user'] ?? '')),
                'channelId' => sanitize_text_field(wp_unslash($_POST['recovery_channel'] ?? '')),
            );
            $preview = self::point_recovery_request('/wordpress/point-recovery', $input + array('pointRules' => self::get_point_rules_for_display()), 30);
            if (is_wp_error($preview)) {
                set_transient($key, array('input' => $input, 'error' => $preview->get_error_message()), 15 * MINUTE_IN_SECONDS);
                self::redirect_with_notice('point-scan-failed');
            }
            foreach ($preview['awards'] as $award) {
                if (!is_string($award['key'] ?? null) || strlen($award['key']) > 512 || !preg_match('/^\d{17,20}$/', $award['userId'] ?? '')
                    || !is_int($award['amount'] ?? null) || $award['amount'] < 1 || !is_string($award['reason'] ?? null)) {
                    set_transient($key, array('input' => $input, 'error' => __('The bot returned an invalid award.', 'jas-server-profiles')), 15 * MINUTE_IN_SECONDS);
                    self::redirect_with_notice('point-scan-failed');
                }
            }
            $preview['token'] = wp_generate_uuid4();
            $preview['input'] = $input;
            set_transient($key, $preview, 15 * MINUTE_IN_SECONDS);
            self::redirect_with_notice('point-scan-complete');
        }

        $preview = get_transient($key);
        $token = sanitize_text_field(wp_unslash($_POST['recovery_token'] ?? ''));
        $selected = array_map('sanitize_text_field', (array) wp_unslash($_POST['recovery_awards'] ?? array()));
        if (empty($preview['token']) || $token !== $preview['token'] || !$selected) {
            self::redirect_with_notice('point-recovery-invalid');
        }
        if (empty($_POST['recovery_ack_history'])) {
            foreach ($preview['awards'] as $award) {
                if (!empty($award['needsReview']) && in_array(hash('sha256', $award['key']), $selected, true)) {
                    self::redirect_with_notice('point-recovery-confirm-history');
                }
            }
        }
        $actor = get_user_meta($user_id, 'jas_sp_discord_user_id', true);
        $errors = 0;
        $granted = 0;
        $recorded = array();
        foreach ($preview['awards'] as $award) {
            if (!in_array(hash('sha256', $award['key']), $selected, true)) {
                continue;
            }
            $result = JAS_SP_Points::apply_recovery($award, $actor);
            if (is_wp_error($result)) {
                $errors++;
                continue;
            }
            $recorded[] = array_intersect_key($award, array('key' => true, 'userId' => true, 'amount' => true));
            $granted += empty($result['duplicate']) ? 1 : 0;
        }
        if ($recorded) {
            $ack = self::point_recovery_request('/wordpress/point-recovery-recorded', array('awards' => $recorded), 8);
            if (is_wp_error($ack)) {
                $errors++;
            }
        }
        $preview['result'] = array('granted' => $granted, 'errors' => $errors);
        set_transient($key, $preview, 15 * MINUTE_IN_SECONDS);
        self::redirect_with_notice($errors ? 'point-recovery-partial' : 'point-recovery-complete');
    }

    private static function point_recovery_request($route, $input, $timeout)
    {
        $url = self::normalize_bot_api_url(get_option('jas_sp_bot_api_url', ''));
        $token = get_option('jas_sp_bot_api_token', get_option('jas_sp_bot_token', ''));
        if (!$url || !$token) {
            return new WP_Error('bot_missing', __('Set the Bot API URL and token in Settings.', 'jas-server-profiles'));
        }
        $response = wp_remote_post($url . $route, array(
            'timeout' => $timeout,
            'redirection' => 0,
            'headers' => array('x-jas-bot-token' => $token, 'content-type' => 'application/json'),
            'body' => wp_json_encode($input),
        ));
        if (is_wp_error($response)) {
            return $response;
        }
        $status = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if ($status !== 200 || empty($body['ok'])) {
            $message = isset($body['error']) && is_string($body['error']) ? sanitize_text_field($body['error']) : '';
            return new WP_Error('bot_request_failed', $message ?: sprintf(__('The bot returned HTTP %d.', 'jas-server-profiles'), $status));
        }
        if ($route === '/wordpress/point-recovery' && (!is_array($body['awards'] ?? null) || count($body['awards']) > 500)) {
            return new WP_Error('bot_invalid_response', __('The bot returned an invalid points preview.', 'jas-server-profiles'));
        }
        return $body;
    }

    private static function csv_to_array($value)
    {
        $value = is_array($value) ? implode(',', $value) : (string) $value;
        return array_values(array_filter(array_map('sanitize_text_field', array_map('trim', explode(',', $value)))));
    }

    private static function posted_role_choice()
    {
        global $wpdb;
        $choice = explode(':', sanitize_text_field(wp_unslash($_POST['role_choice'] ?? '')), 2);
        if (count($choice) === 2 && $choice[0] !== '' && $choice[1] !== '') {
            $options_json = $wpdb->get_var($wpdb->prepare("SELECT options_json FROM {$wpdb->prefix}jas_sp_role_groups WHERE slug = %s", $choice[0]));
            $options = json_decode($options_json ?: '[]', true) ?: array();
            if (in_array($choice[1], array_column($options, 'value'), true)) {
                return $choice;
            }
        }
        return array('', '');
    }

    private static function role_choice_field($groups)
    {
        ?>
        <label><span><?php esc_html_e('Role option', 'jas-server-profiles'); ?></span>
            <select name="role_choice" required>
                <option value=""><?php esc_html_e('Select a role option', 'jas-server-profiles'); ?></option>
                <?php foreach ($groups as $group) : $options = json_decode($group->options_json, true) ?: array(); ?>
                    <optgroup label="<?php echo esc_attr($group->label); ?>">
                        <?php foreach ($options as $option) : ?>
                            <option value="<?php echo esc_attr($group->slug . ':' . $option['value']); ?>"><?php echo esc_html($option['label'] ?? $option['value']); ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endforeach; ?>
            </select>
        </label>
        <?php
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
            $value = sanitize_title($values[$index] ?? '') ?: sanitize_title($label);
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

    public static function get_point_rules_for_display()
    {
        $rules = json_decode(get_option('jas_sp_point_rules', '[]'), true);
        return is_array($rules) ? array_values($rules) : array();
    }

    public static function build_point_rules_from_post()
    {
        if (empty($_POST['point_rules_complete'])) {
            return null;
        }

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
        $ids = wp_unslash($_POST['point_rule_id'] ?? array());
        $saved_ids = array_column(self::get_point_rules_for_display(), 'id');
        $allowed_event_types = array('post', 'forum_thread_author', 'forum_thread_reply', 'weekly_threshold', 'weekly_post_days');
        $rules = array();

        foreach ((array) $labels as $index => $label) {
            $label = sanitize_text_field($label);
            $amount = intval($amounts[$index] ?? 0);
            if (!$label || $amount === 0) {
                return null;
            }

            $event_type = sanitize_key($event_types[$index] ?? 'post');
            if (!in_array($event_type, $allowed_event_types, true)) {
                $event_type = 'post';
            }

            $id = sanitize_text_field($ids[$index] ?? '');
            $saved_index = array_search($id, $saved_ids, true);
            if ($saved_index !== false) {
                unset($saved_ids[$saved_index]);
            }
            $rules[] = array(
                'id' => $saved_index !== false ? $id : wp_generate_uuid4(),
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
        $options = $options ? array_values($options) : array(array());
        ob_start();
        ?>
        <div class="jas-sp-visual-config" data-role-builder data-next-index="<?php echo esc_attr(count($options)); ?>">
            <strong><?php esc_html_e('Role options', 'jas-server-profiles'); ?></strong>
            <div class="jas-sp-point-rule-list" data-role-list>
                <?php foreach ($options as $index => $option) { self::role_option_row($index, $option); } ?>
            </div>
            <template><?php self::role_option_row('__index__', array()); ?></template>
            <button type="button" class="jas-sp-secondary" data-add-role><?php echo self::icon('plus'); ?><?php esc_html_e('Add option', 'jas-server-profiles'); ?></button>
        </div>
        <?php
        return ob_get_clean();
    }

    private static function role_option_row($index, $option)
    {
        $index = esc_attr($index);
        ?>
        <div class="jas-sp-config-row" data-role-row>
            <label><span><?php esc_html_e('Option name', 'jas-server-profiles'); ?></span><input type="text" name="option_label[<?php echo $index; ?>]" value="<?php echo esc_attr($option['label'] ?? ''); ?>" required></label>
            <label><span><?php esc_html_e('Option key', 'jas-server-profiles'); ?></span><input type="text" name="option_value[<?php echo $index; ?>]" value="<?php echo esc_attr($option['value'] ?? ''); ?>" placeholder="<?php esc_attr_e('Defaults to option name', 'jas-server-profiles'); ?>"></label>
            <label><span><?php esc_html_e('Discord role IDs', 'jas-server-profiles'); ?></span><input type="text" name="option_role_ids[<?php echo $index; ?>]" value="<?php echo esc_attr(implode(', ', (array) ($option['roleIds'] ?? array()))); ?>" placeholder="<?php esc_attr_e('Comma-separated IDs', 'jas-server-profiles'); ?>" required></label>
            <label><span><?php esc_html_e('Description', 'jas-server-profiles'); ?></span><input type="text" name="option_description[<?php echo $index; ?>]" value="<?php echo esc_attr($option['description'] ?? ''); ?>"></label>
            <label class="jas-sp-check"><input type="checkbox" name="option_locked[<?php echo $index; ?>]" <?php checked(!empty($option['locked'])); ?>> <?php esc_html_e('Staff managed', 'jas-server-profiles'); ?></label>
            <div class="jas-sp-rule-actions">
                <label class="jas-sp-check"><input type="checkbox" name="option_default_locked[<?php echo $index; ?>]" <?php checked(!empty($option['defaultLocked'])); ?>> <?php esc_html_e('Default locked', 'jas-server-profiles'); ?></label>
                <button type="button" class="jas-sp-secondary jas-sp-remove-point-rule" data-remove-role title="<?php esc_attr_e('Remove option', 'jas-server-profiles'); ?>" aria-label="<?php esc_attr_e('Remove option', 'jas-server-profiles'); ?>"><?php echo self::icon('trash'); ?></button>
            </div>
        </div>
        <?php
    }

    public static function point_rules_fields($rules)
    {
        ob_start();
        ?>
        <div class="jas-sp-visual-config jas-sp-point-rules-builder" data-next-index="<?php echo esc_attr(count($rules)); ?>">
            <p class="jas-sp-empty jas-sp-rule-empty" <?php echo $rules ? 'hidden' : ''; ?>><?php esc_html_e('No point rules yet.', 'jas-server-profiles'); ?></p>
            <div class="jas-sp-point-rule-list">
                <?php foreach ($rules as $index => $rule) { self::point_rule_row($index, $rule); } ?>
            </div>
            <template class="jas-sp-point-rule-template"><?php self::point_rule_row('__index__', array()); ?></template>
            <button type="button" class="button jas-sp-secondary jas-sp-add-point-rule"><?php echo self::icon('plus'); ?><?php esc_html_e('New rule', 'jas-server-profiles'); ?></button>
            <input type="hidden" name="point_rules_complete" value="1">
        </div>
        <?php
        return ob_get_clean();
    }

    private static function point_rule_row($index, $rule)
    {
        $event_options = array(
            'post' => __('Regular channel post', 'jas-server-profiles'),
            'forum_thread_author' => __('Forum post authoring', 'jas-server-profiles'),
            'forum_thread_reply' => __('Forum reply', 'jas-server-profiles'),
            'weekly_post_days' => __('Weekly post-days bonus', 'jas-server-profiles'),
            'weekly_threshold' => __('Legacy weekly total bonus', 'jas-server-profiles'),
        );
        $index = esc_attr($index);
        ?>
        <div class="jas-sp-config-row jas-sp-config-row-points">
            <input type="hidden" name="point_rule_id[<?php echo $index; ?>]" value="<?php echo esc_attr($rule['id'] ?? ''); ?>">
            <label><span><?php esc_html_e('Rule name', 'jas-server-profiles'); ?></span><input required type="text" name="point_rule_label[<?php echo $index; ?>]" value="<?php echo esc_attr($rule['label'] ?? ''); ?>"></label>
            <label><span><?php esc_html_e('Event', 'jas-server-profiles'); ?></span><select name="point_rule_event_type[<?php echo $index; ?>]" data-rule-event>
                <?php foreach ($event_options as $value => $label) : ?>
                    <option value="<?php echo esc_attr($value); ?>" <?php selected($rule['event_type'] ?? 'post', $value); ?>><?php echo esc_html($label); ?></option>
                <?php endforeach; ?>
            </select></label>
            <label><span><?php esc_html_e('Points', 'jas-server-profiles'); ?></span><input required type="number" name="point_rule_amount[<?php echo $index; ?>]" value="<?php echo esc_attr($rule['amount'] ?? ''); ?>"></label>
            <label data-rule-for="weekly_post_days weekly_threshold"><span><?php esc_html_e('Posts per week', 'jas-server-profiles'); ?></span><input type="number" name="point_rule_threshold_count[<?php echo $index; ?>]" value="<?php echo esc_attr($rule['threshold_count'] ?? 5); ?>" min="1"></label>
            <label data-rule-for="weekly_post_days"><span><?php esc_html_e('Distinct days (Sun to Sat)', 'jas-server-profiles'); ?></span><input type="number" name="point_rule_threshold_days[<?php echo $index; ?>]" value="<?php echo esc_attr($rule['threshold_days'] ?? 3); ?>" min="1" max="7"></label>
            <label data-rule-for="weekly_threshold"><span><?php esc_html_e('Source events (legacy)', 'jas-server-profiles'); ?></span><input type="text" name="point_rule_source_event_types[<?php echo $index; ?>]" value="<?php echo esc_attr(implode(', ', (array) ($rule['source_event_types'] ?? array('post')))); ?>"></label>
            <label><span data-rule-include><?php esc_html_e('Channel IDs', 'jas-server-profiles'); ?></span><span data-rule-exclude hidden><?php esc_html_e('Excluded channel IDs', 'jas-server-profiles'); ?></span><input type="text" name="point_rule_channel_ids[<?php echo $index; ?>]" value="<?php echo esc_attr(implode(', ', (array) ($rule['channel_ids'] ?? array()))); ?>" placeholder="<?php esc_attr_e('Comma-separated IDs', 'jas-server-profiles'); ?>"></label>
            <label><span data-rule-include><?php esc_html_e('Category IDs', 'jas-server-profiles'); ?></span><span data-rule-exclude hidden><?php esc_html_e('Excluded category IDs', 'jas-server-profiles'); ?></span><input type="text" name="point_rule_category_ids[<?php echo $index; ?>]" value="<?php echo esc_attr(implode(', ', (array) ($rule['category_ids'] ?? array()))); ?>" placeholder="<?php esc_attr_e('Comma-separated IDs', 'jas-server-profiles'); ?>"></label>
            <label data-rule-for="post forum_thread_author forum_thread_reply"><span><?php esc_html_e('Cooldown (seconds)', 'jas-server-profiles'); ?></span><input type="number" name="point_rule_cooldown_seconds[<?php echo $index; ?>]" value="<?php echo esc_attr($rule['cooldown_seconds'] ?? 0); ?>" min="0"></label>
            <div class="jas-sp-rule-actions">
                <label class="jas-sp-check"><input type="checkbox" name="point_rule_enabled[<?php echo $index; ?>]" <?php checked(!array_key_exists('enabled', $rule) || !empty($rule['enabled'])); ?>> <?php esc_html_e('Enabled', 'jas-server-profiles'); ?></label>
                <button type="button" class="button jas-sp-secondary jas-sp-remove-point-rule" title="<?php esc_attr_e('Remove rule', 'jas-server-profiles'); ?>" aria-label="<?php esc_attr_e('Remove rule', 'jas-server-profiles'); ?>"><?php echo self::icon('trash'); ?></button>
            </div>
        </div>
        <?php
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

    private static function points_audit_filters()
    {
        return array(
            'discord_user_id' => sanitize_text_field(wp_unslash($_GET['points_user'] ?? '')),
            'reason' => sanitize_text_field(wp_unslash($_GET['points_reason'] ?? '')),
            'transaction_type' => sanitize_key(wp_unslash($_GET['points_type'] ?? '')),
            'date_from' => sanitize_text_field(wp_unslash($_GET['points_from'] ?? '')),
            'date_to' => sanitize_text_field(wp_unslash($_GET['points_to'] ?? '')),
        );
    }

    private static function points_audit_rows($limit = 100)
    {
        global $wpdb;
        $filters = self::points_audit_filters();
        $where = array('1=1');
        $params = array();

        if ($filters['discord_user_id']) {
            $where[] = 'l.discord_user_id = %s';
            $params[] = $filters['discord_user_id'];
        }
        if ($filters['reason']) {
            $where[] = 'l.reason LIKE %s';
            $params[] = '%' . $wpdb->esc_like($filters['reason']) . '%';
        }
        if (in_array($filters['transaction_type'], array('earned', 'redeemed', 'deduction'), true)) {
            $where[] = 'l.transaction_type = %s';
            $params[] = $filters['transaction_type'];
        }
        if ($filters['date_from']) {
            $where[] = 'l.created_at >= %s';
            $params[] = $filters['date_from'] . ' 00:00:00';
        }
        if ($filters['date_to']) {
            $where[] = 'l.created_at <= %s';
            $params[] = $filters['date_to'] . ' 23:59:59';
        }

        $sql = "SELECT l.*, p.discord_username, p.display_name
                FROM {$wpdb->prefix}jas_sp_points_log l
                LEFT JOIN {$wpdb->prefix}jas_sp_profiles p ON p.discord_user_id = l.discord_user_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY l.created_at DESC, l.id DESC
                LIMIT %d";
        $params[] = max(1, min(1000, intval($limit)));

        return $wpdb->get_results($wpdb->prepare($sql, $params));
    }

    private static function export_points_audit_csv()
    {
        $rows = self::points_audit_rows(1000);
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=points-audit-' . gmdate('Y-m-d') . '.csv');
        $out = fopen('php://output', 'w');
        fputcsv($out, array('Date', 'Discord User ID', 'Display Name', 'Type', 'Delta', 'Reason', 'Actor Discord ID', 'Total Before', 'Total After', 'Lifetime After', 'Redeemed After', 'Deductions After', 'Source'));
        foreach ($rows as $row) {
            fputcsv($out, array(
                $row->created_at,
                $row->discord_user_id,
                $row->display_name ?: $row->discord_username,
                $row->transaction_type,
                $row->delta,
                $row->reason,
                $row->actor_discord_id,
                $row->total_before,
                $row->total_after,
                $row->lifetime_after,
                $row->redeemed_after,
                $row->deductions_after,
                $row->source,
            ));
        }
        fclose($out);
        exit;
    }

    private static function message_index_filters()
    {
        return array(
            'users' => self::csv_to_array(wp_unslash($_GET['message_users'] ?? '')),
            'channel' => sanitize_text_field(wp_unslash($_GET['message_channel'] ?? '')),
            'sort' => sanitize_key(wp_unslash($_GET['message_sort'] ?? 'posted_desc')),
            'status' => sanitize_key(wp_unslash($_GET['message_status'] ?? '')),
        );
    }

    public static function sync_message_index_from_bot($user_ids = array())
    {
        global $wpdb;
        $bot_api_url = self::normalize_bot_api_url(get_option('jas_sp_bot_api_url', ''));
        $bot_api_token = get_option('jas_sp_bot_api_token', get_option('jas_sp_bot_token', ''));
        if (!$bot_api_url || !$bot_api_token) {
            return new WP_Error('missing_bot_api', 'Bot API URL and token are required.');
        }

        $cursor = !$user_ids ? get_option('jas_sp_message_archive_cursor', array()) : array();
        $query = array(
            'discord_user_ids' => implode(',', array_map('sanitize_text_field', $user_ids)),
            'limit' => !$user_ids ? 300 : 250,
        );
        if (!$user_ids) {
            $query['after'] = $cursor['position'] ?? 0;
            $query['archive_id'] = $cursor['id'] ?? '';
        }
        $url = add_query_arg($query, $bot_api_url . '/wordpress/message-index');
        $response = wp_remote_get($url, array(
            'timeout' => 20,
            'headers' => array('x-jas-bot-token' => $bot_api_token),
        ));
        if (is_wp_error($response)) {
            return $response;
        }
        if (wp_remote_retrieve_response_code($response) < 200 || wp_remote_retrieve_response_code($response) >= 300) {
            return new WP_Error('bot_message_index_failed', sprintf(__('The bot message API returned HTTP %d.', 'jas-server-profiles'), wp_remote_retrieve_response_code($response)));
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($body['records'] ?? null)) {
            return new WP_Error('invalid_message_index', __('The bot returned an invalid message archive response.', 'jas-server-profiles'));
        }
        $imported = 0;
        if (!empty($body['loggingStartedAt'])) {
            update_option('jas_sp_message_logging_started_at', sanitize_text_field($body['loggingStartedAt']), false);
        }

        foreach (($body['records'] ?? array()) as $record) {
            $message_id = sanitize_text_field($record['messageId'] ?? $record['message_id'] ?? '');
            if (!$message_id) {
                continue;
            }
            $posted_at = self::archive_date($record['postedAt'] ?? $record['posted_at'] ?? '');
            if (!$posted_at) {
                continue;
            }
            $data = array(
                'discord_message_id' => $message_id,
                'discord_channel_id' => sanitize_text_field($record['channelId'] ?? $record['channel_id'] ?? ''),
                'discord_channel_name' => sanitize_text_field($record['channelName'] ?? $record['channel_name'] ?? ''),
                'discord_author_id' => sanitize_text_field($record['authorId'] ?? $record['author_id'] ?? ''),
                'discord_author_name' => sanitize_text_field($record['authorName'] ?? $record['author_name'] ?? ''),
                'discord_author_avatar' => esc_url_raw($record['authorAvatar'] ?? $record['author_avatar'] ?? ''),
                'message_type' => sanitize_key($record['messageType'] ?? $record['message_type'] ?? 'message'),
                'jump_url' => esc_url_raw($record['jumpUrl'] ?? $record['jump_url'] ?? ''),
                'posted_at' => $posted_at,
                'cached_at' => current_time('mysql'),
            );
            $content = $record['messageContent'] ?? $record['message_content'] ?? null;
            if (is_string($content) && (!empty($record['contentKnown']) || $content !== '')) {
                $data['message_content'] = wp_check_invalid_utf8($content);
                $data['content_known'] = 1;
            }
            if (!empty($record['threadTitle'])) {
                $data['thread_title'] = sanitize_text_field($record['threadTitle']);
            }
            foreach (array('edited_at' => 'editedAt', 'deleted_at' => 'deletedAt') as $field => $key) {
                if ($date = self::archive_date($record[$key] ?? '')) {
                    $data[$field] = $date;
                }
            }
            if (isset($record['revisions']) && is_array($record['revisions'])) {
                $revisions = array();
                foreach ($record['revisions'] as $revision) {
                    if (is_string($revision['content'] ?? null)) {
                        $revisions[] = array('at' => self::archive_date($revision['at'] ?? ''), 'content' => wp_check_invalid_utf8($revision['content']));
                    }
                }
                $data['message_revisions'] = wp_json_encode($revisions) ?: '[]';
            }
            $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}jas_sp_message_index WHERE discord_message_id = %s", $message_id));
            if ($existing && isset($data['thread_title']) && !isset($data['message_content'])
                && empty($existing->thread_title) && $existing->message_type === 'forum_thread_author'
                && $existing->message_content === $data['thread_title']) {
                $data['message_content'] = null;
                $data['content_known'] = 0;
            }
            if ($existing && (string) ($existing->edited_at ?? '') > (string) ($data['edited_at'] ?? '')) {
                unset($data['message_content'], $data['content_known'], $data['edited_at'], $data['message_revisions']);
            }
            if ($existing) {
                foreach (array('discord_author_id', 'discord_author_name', 'discord_author_avatar', 'jump_url') as $field) {
                    if ($data[$field] === '') {
                        unset($data[$field]);
                    }
                }
            }
            $written = $existing
                ? $wpdb->update($wpdb->prefix . 'jas_sp_message_index', $data, array('discord_message_id' => $message_id))
                : $wpdb->insert($wpdb->prefix . 'jas_sp_message_index', $data);
            if ($written === false) {
                return new WP_Error('message_index_write_failed', __('WordPress could not save a message archive record.', 'jas-server-profiles'));
            }
            $imported++;
        }

        if (!$user_ids && !empty($body['archiveId']) && is_numeric($body['nextCursor'] ?? null)) {
            $latest = get_option('jas_sp_message_archive_cursor', array());
            if (($latest['id'] ?? '') !== $body['archiveId'] || (int) ($latest['position'] ?? 0) <= (int) $body['nextCursor']) {
                update_option('jas_sp_message_archive_cursor', array('id' => sanitize_text_field($body['archiveId']), 'position' => (int) $body['nextCursor']), false);
            }
        }

        update_option('jas_sp_last_message_index_sync', wp_json_encode(array(
            'ok' => true,
            'imported' => $imported,
            'requested_users' => array_values(array_map('sanitize_text_field', $user_ids)),
            'logging_started_at' => sanitize_text_field($body['loggingStartedAt'] ?? ''),
            'content_enabled' => $body['messageContentEnabled'] ?? null,
            'has_more' => !empty($body['hasMore']),
            'checked_at' => current_time('mysql'),
        )), false);

        return array(
            'imported' => $imported,
            'logging_started_at' => sanitize_text_field($body['loggingStartedAt'] ?? ''),
        );
    }

    private static function archive_date($value)
    {
        $timestamp = is_string($value) && $value !== '' ? strtotime($value) : false;
        return $timestamp === false ? null : gmdate('Y-m-d H:i:s', $timestamp);
    }

    private static function message_index_rows($limit = 250, $offset = 0, $refresh = true)
    {
        global $wpdb;
        $filters = self::message_index_filters();
        $sync = $refresh ? self::sync_message_index_from_bot() : null;
        if ($sync && is_wp_error($sync)) {
            update_option('jas_sp_last_message_index_sync', wp_json_encode(array(
                'ok' => false,
                'error' => $sync->get_error_message(),
                'requested_users' => array_values($filters['users']),
                'checked_at' => current_time('mysql'),
            )), false);
        }
        $where = array('1=1');
        $params = array();
        $logging_started_at = get_option('jas_sp_message_logging_started_at', '');
        if ($logging_started_at && strtotime($logging_started_at)) {
            $where[] = 'posted_at >= %s';
            $params[] = gmdate('Y-m-d H:i:s', strtotime($logging_started_at));
        }
        if ($filters['users']) {
            $placeholders = implode(',', array_fill(0, count($filters['users']), '%s'));
            $where[] = "discord_author_id IN ({$placeholders})";
            $params = array_merge($params, $filters['users']);
        }
        if ($filters['channel']) {
            $where[] = '(discord_channel_id = %s OR discord_channel_name LIKE %s)';
            $params[] = $filters['channel'];
            $params[] = '%' . $wpdb->esc_like($filters['channel']) . '%';
        }
        if ($filters['status'] === 'deleted') {
            $where[] = 'deleted_at IS NOT NULL';
        } elseif ($filters['status'] === 'edited') {
            $where[] = 'edited_at IS NOT NULL';
        }
        $order = 'posted_at DESC';
        if ($filters['sort'] === 'posted_asc') {
            $order = 'posted_at ASC';
        } elseif ($filters['sort'] === 'user') {
            $order = 'discord_author_name ASC, posted_at DESC';
        } elseif ($filters['sort'] === 'channel') {
            $order = 'discord_channel_name ASC, posted_at DESC';
        }
        $sql = "SELECT * FROM {$wpdb->prefix}jas_sp_message_index WHERE " . implode(' AND ', $where) . " ORDER BY {$order}, id DESC LIMIT %d OFFSET %d";
        $params[] = max(1, intval($limit));
        $params[] = max(0, intval($offset));
        return $wpdb->get_results($wpdb->prepare($sql, $params));
    }

    private static function export_message_index_csv()
    {
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=discord-message-index-' . gmdate('Y-m-d') . '.csv');
        $out = fopen('php://output', 'w');
        fputcsv($out, array('Author', 'Timestamp (UTC)', 'Channel', 'Message', 'Edited (UTC)', 'Deleted (UTC)', 'Previous versions'));
        $batch_size = 500;
        for ($offset = 0; ; $offset += $batch_size) {
            $rows = self::message_index_rows($batch_size, $offset, $offset === 0);
            foreach ($rows as $row) {
                $cells = array($row->discord_author_name ?: $row->discord_author_id, $row->posted_at, $row->discord_channel_name ?: $row->discord_channel_id, $row->message_content, $row->edited_at, $row->deleted_at, $row->message_revisions);
                fputcsv($out, array_map(function ($value) {
                    $value = (string) $value;
                    return preg_match('/^(?:\s*[=+\-@]|[\t\r\n])/', $value) ? "'" . $value : $value;
                }, $cells), ',', '"', '');
            }
            if (count($rows) < $batch_size) {
                break;
            }
        }
        fclose($out);
        exit;
    }

    public static function dashboard()
    {
        if (!is_user_logged_in()) {
            return self::discord_login();
        }

        if (!JAS_SP_Auth::current_user_can_manage_server()) {
            return '<div class="jas-sp-notice">' . esc_html__('You do not have permission to manage server settings.', 'jas-server-profiles') . '</div>';
        }

        $views = array(
            'overview' => array(__('Overview', 'jas-server-profiles'), 'layout'),
            'roles' => array(__('Roles', 'jas-server-profiles'), 'shield'),
            'points' => array(__('Points', 'jas-server-profiles'), 'coins'),
            'chat-logs' => array(__('Chat logs', 'jas-server-profiles'), 'message'),
            'settings' => array(__('Settings', 'jas-server-profiles'), 'settings'),
        );
        $current_view = sanitize_key(wp_unslash($_GET['jas_sp_view'] ?? 'overview'));
        if (!isset($views[$current_view])) {
            $current_view = 'overview';
        }
        $dashboard_url = get_permalink() ?: home_url('/');
        $view_url = add_query_arg('jas_sp_view', $current_view, $dashboard_url);

        global $wpdb;
        $groups = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}jas_sp_role_groups ORDER BY label ASC");
        $rules = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}jas_sp_auto_rules ORDER BY id DESC LIMIT 50");
        $profiles = $current_view === 'points' ? $wpdb->get_results("SELECT * FROM {$wpdb->prefix}jas_sp_profiles ORDER BY (CASE WHEN total_points <> 0 OR points = 0 THEN total_points ELSE points END) DESC, updated_at DESC LIMIT 50") : array();
        $points_audit = $current_view === 'points' ? self::points_audit_rows(100) : array();
        $message_page = max(1, min(100000, intval($_GET['message_page'] ?? 1)));
        $message_rows = $current_view === 'chat-logs' ? self::message_index_rows(251, ($message_page - 1) * 250) : array();
        $more_messages = count($message_rows) > 250;
        if ($more_messages) {
            array_pop($message_rows);
        }
        $message_filters = $current_view === 'chat-logs' ? self::message_index_filters() : array();
        $bulk_actions = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}jas_sp_bulk_actions ORDER BY id DESC LIMIT 8");
        $total_profiles = intval($wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}jas_sp_profiles"));
        $total_points = intval($wpdb->get_var("SELECT COALESCE(SUM(CASE WHEN total_points <> 0 OR points = 0 THEN total_points ELSE points END), 0) FROM {$wpdb->prefix}jas_sp_profiles"));
        $join_defaults = json_decode(get_option('jas_sp_join_defaults', '[]'), true);
        if (!is_array($join_defaults)) {
            $join_defaults = array();
        }
        $point_rules = self::get_point_rules_for_display();
        $notice = sanitize_key(wp_unslash($_GET['jas_sp_notice'] ?? ''));
        $notices = array(
            'settings-saved' => __('Settings saved.', 'jas-server-profiles'),
            'bot-api-connected' => __('Connected to the bot.', 'jas-server-profiles'),
            'bot-api-failed' => __('Could not connect to the bot. Check the connection details below.', 'jas-server-profiles'),
            'role-group-saved' => __('Role group saved.', 'jas-server-profiles'),
            'invalid-role-group' => __('Enter a group key, a name, and at least one complete role option.', 'jas-server-profiles'),
            'auto-rule-saved' => __('Auto-add rule saved.', 'jas-server-profiles'),
            'invalid-auto-rule' => __('Choose a valid role option and enter a trigger role ID.', 'jas-server-profiles'),
            'join-default-saved' => __('Join default saved.', 'jas-server-profiles'),
            'invalid-join-default' => __('Choose a valid role option.', 'jas-server-profiles'),
            'point-rules-saved' => __('Point rules saved.', 'jas-server-profiles'),
            'invalid-point-rules' => __('Enter a name and a nonzero point amount for each rule.', 'jas-server-profiles'),
            'points-saved' => __('Point adjustment recorded.', 'jas-server-profiles'),
            'invalid-points' => __('Could not record the adjustment. Check the member, amount, and transaction type.', 'jas-server-profiles'),
            'point-scan-failed' => __('Could not complete the points scan.', 'jas-server-profiles'),
            'point-scan-complete' => __('Points scan complete. Review possible missed awards below.', 'jas-server-profiles'),
            'point-recovery-invalid' => __('Select at least one award from a current preview.', 'jas-server-profiles'),
            'point-recovery-confirm-history' => __('Confirm you reviewed the selected awards with incomplete history before applying them.', 'jas-server-profiles'),
            'point-recovery-complete' => __('Selected awards have been processed.', 'jas-server-profiles'),
            'point-recovery-partial' => __('Some awards or the bot confirmation could not be saved. It is safe to retry the same selection.', 'jas-server-profiles'),
        );
        $editing_group = null;
        if ($current_view === 'roles' && !empty($_GET['jas_sp_group'])) {
            $editing_slug = sanitize_title(wp_unslash($_GET['jas_sp_group']));
            foreach ($groups as $group) {
                if ($group->slug === $editing_slug) {
                    $editing_group = $group;
                    break;
                }
            }
        }
        $last_bot_api_test = json_decode(get_option('jas_sp_last_bot_api_test', '{}'), true);
        if (!is_array($last_bot_api_test)) {
            $last_bot_api_test = array();
        }
        $last_role_sync = json_decode(get_option('jas_sp_last_role_sync', '{}'), true);
        if (!is_array($last_role_sync)) {
            $last_role_sync = array();
        }
        $last_message_index_sync = json_decode(get_option('jas_sp_last_message_index_sync', '{}'), true);
        if (!is_array($last_message_index_sync)) {
            $last_message_index_sync = array();
        }
        $message_logging_started_at = get_option('jas_sp_message_logging_started_at', '');

        ob_start();
        ?>
        <div class="jas-sp-workspace jas-sp-manager">
            <aside class="jas-sp-manager-sidebar">
                <div class="jas-sp-server-name"><?php esc_html_e('JAS Enterprises', 'jas-server-profiles'); ?></div>
                <nav aria-label="<?php esc_attr_e('Server management', 'jas-server-profiles'); ?>">
                    <?php foreach ($views as $key => list($label, $icon)) : ?>
                        <a href="<?php echo esc_url(add_query_arg('jas_sp_view', $key, $dashboard_url)); ?>" <?php echo $current_view === $key ? 'aria-current="page"' : ''; ?>><?php echo self::icon($icon); ?><span><?php echo esc_html($label); ?></span></a>
                    <?php endforeach; ?>
                </nav>
            </aside>
            <div class="jas-sp-manager-content">
            <header class="jas-sp-manager-header">
                <?php echo self::icon($views[$current_view][1]); ?>
                <h2><?php echo esc_html($views[$current_view][0]); ?></h2>
                <a class="jas-sp-back-profile" href="<?php echo esc_url(get_permalink(get_option('jas_sp_profile_page_id')) ?: home_url('/server-profile/')); ?>"><?php esc_html_e('My profile', 'jas-server-profiles'); ?><?php echo self::icon('arrow-up-right'); ?></a>
            </header>
            <div class="jas-sp-manager-body">
            <?php if (isset($notices[$notice])) : ?>
                <p class="jas-sp-feedback" data-error="<?php echo strpos($notice, 'invalid-') === 0 || in_array($notice, array('bot-api-failed', 'point-scan-failed', 'point-recovery-invalid', 'point-recovery-confirm-history', 'point-recovery-partial'), true) ? 'true' : 'false'; ?>" role="status"><?php echo esc_html($notices[$notice]); ?></p>
            <?php endif; ?>

            <?php if ($current_view === 'overview') : ?>
            <section class="jas-sp-overview-grid">
                <article><span><?php esc_html_e('Members', 'jas-server-profiles'); ?></span><strong><?php echo esc_html($total_profiles); ?></strong></article>
                <article><span><?php esc_html_e('Role Groups', 'jas-server-profiles'); ?></span><strong><?php echo esc_html(count($groups)); ?></strong></article>
                <article><span><?php esc_html_e('Auto Rules', 'jas-server-profiles'); ?></span><strong><?php echo esc_html(count($rules)); ?></strong></article>
                <article><span><?php esc_html_e('Total Points', 'jas-server-profiles'); ?></span><strong><?php echo esc_html($total_points); ?></strong></article>
            </section>

            <section class="jas-sp-panel">
                <h3><?php esc_html_e('Recent Bot Activity', 'jas-server-profiles'); ?></h3>
                <?php echo self::table(array('Action', 'Actor', 'Result', 'Created'), array_map(function ($row) {
                    return array($row->action_type, $row->actor, $row->result, $row->created_at);
                }, $bulk_actions)); ?>
            </section>
            <?php endif; ?>

            <?php if ($current_view === 'settings') : ?>
            <section class="jas-sp-panel">
                <h3><?php esc_html_e('Access and Discord Login', 'jas-server-profiles'); ?></h3>
                <form method="post">
                    <?php wp_nonce_field('jas_sp_front_dashboard'); ?>
                    <input type="hidden" name="jas_sp_front_action" value="settings">
                    <label><span><?php esc_html_e('Discord Guild ID', 'jas-server-profiles'); ?></span><input type="text" name="guild_id" value="<?php echo esc_attr(get_option('jas_sp_guild_id', '')); ?>"></label>
                    <label><span><?php esc_html_e('Shared Bot API Token', 'jas-server-profiles'); ?></span><input type="password" name="bot_token" autocomplete="new-password" value="<?php echo esc_attr(get_option('jas_sp_bot_token', '')); ?>"></label>
                    <label><span><?php esc_html_e('Discord OAuth Client ID', 'jas-server-profiles'); ?></span><input type="text" name="discord_client_id" value="<?php echo esc_attr(get_option('jas_sp_discord_client_id', '')); ?>"></label>
                    <label><span><?php esc_html_e('Discord OAuth Client Secret', 'jas-server-profiles'); ?></span><input type="password" name="discord_client_secret" value="<?php echo esc_attr(get_option('jas_sp_discord_client_secret', '')); ?>" autocomplete="new-password"></label>
                    <label><span><?php esc_html_e('Discord Bot Token', 'jas-server-profiles'); ?></span><input type="password" name="discord_bot_token" value="<?php echo esc_attr(get_option('jas_sp_discord_bot_token', '')); ?>" autocomplete="new-password"></label>
                    <label><span><?php esc_html_e('Discord Admin Role IDs', 'jas-server-profiles'); ?></span><input type="text" name="discord_admin_role_ids" value="<?php echo esc_attr(get_option('jas_sp_discord_admin_role_ids', '')); ?>" placeholder="123,456"></label>
                    <label><span><?php esc_html_e('Redirect URL', 'jas-server-profiles'); ?></span><input type="text" readonly value="<?php echo esc_attr(JAS_SP_Auth::redirect_uri()); ?>"></label>
                    <label><span><?php esc_html_e('Bot API URL', 'jas-server-profiles'); ?></span><input type="url" name="bot_api_url" value="<?php echo esc_attr(get_option('jas_sp_bot_api_url', '')); ?>" placeholder="https://your-wispbyte-bot.example.com"></label>
                    <label><span><?php esc_html_e('Bot API Token', 'jas-server-profiles'); ?></span><input type="password" name="bot_api_token" autocomplete="new-password" value="<?php echo esc_attr(get_option('jas_sp_bot_api_token', get_option('jas_sp_bot_token', ''))); ?>"></label>
                    <label class="jas-sp-check"><input type="checkbox" name="require_login" <?php checked(get_option('jas_sp_require_login', 1), 1); ?>> <?php esc_html_e('Require sign-in before site access', 'jas-server-profiles'); ?></label>
                    <button type="submit"><?php esc_html_e('Save Settings', 'jas-server-profiles'); ?></button>
                </form>
                <form method="post" class="jas-sp-inline-action">
                    <?php wp_nonce_field('jas_sp_front_dashboard'); ?>
                    <input type="hidden" name="jas_sp_front_action" value="bot_api_test">
                    <button type="submit" class="jas-sp-secondary"><?php esc_html_e('Test Bot API Connection', 'jas-server-profiles'); ?></button>
                </form>
                <?php if ($last_bot_api_test) : ?>
                    <div class="jas-sp-debug">
                        <strong><?php esc_html_e('Last Bot API Test', 'jas-server-profiles'); ?></strong>
                        <code><?php echo esc_html(wp_json_encode($last_bot_api_test)); ?></code>
                    </div>
                <?php endif; ?>
                <?php if ($last_role_sync) : ?>
                    <div class="jas-sp-debug">
                        <strong><?php esc_html_e('Last Role Sync', 'jas-server-profiles'); ?></strong>
                        <code><?php echo esc_html(wp_json_encode($last_role_sync)); ?></code>
                    </div>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <?php if ($current_view === 'chat-logs') : ?>
            <section class="jas-sp-panel">
                <div class="jas-sp-log-meta">
                    <span><?php printf(esc_html__('Logging from: %s', 'jas-server-profiles'), esc_html($message_logging_started_at ?: __('Waiting for bot sync', 'jas-server-profiles'))); ?></span>
                    <?php if ($last_message_index_sync) : ?>
                        <span><?php printf(esc_html__('Last pull: %s', 'jas-server-profiles'), esc_html($last_message_index_sync['checked_at'] ?? __('Unknown', 'jas-server-profiles'))); ?></span>
                        <?php if (isset($last_message_index_sync['imported'])) : ?>
                            <span><?php printf(esc_html__('Records received: %s', 'jas-server-profiles'), esc_html($last_message_index_sync['imported'])); ?></span>
                        <?php endif; ?>
                        <?php if (empty($last_message_index_sync['ok']) && !empty($last_message_index_sync['error'])) : ?>
                            <span class="jas-sp-log-error"><?php echo esc_html($last_message_index_sync['error']); ?></span>
                        <?php endif; ?>
                        <?php if (($last_message_index_sync['content_enabled'] ?? null) === false) : ?>
                            <span class="jas-sp-log-error"><?php esc_html_e('Message Content Intent is off. Some message text is unavailable.', 'jas-server-profiles'); ?></span>
                        <?php endif; ?>
                        <?php if (!empty($last_message_index_sync['has_more'])) : ?>
                            <span><?php esc_html_e('More records are waiting. Pull Chat Logs again to continue importing.', 'jas-server-profiles'); ?></span>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                <form method="get" class="jas-sp-filter-form">
                    <?php self::filter_route_fields($view_url); ?>
                    <label><span><?php esc_html_e('User IDs', 'jas-server-profiles'); ?></span><input type="text" name="message_users" value="<?php echo esc_attr($_GET['message_users'] ?? ''); ?>" placeholder="<?php esc_attr_e('Comma-separated Discord IDs', 'jas-server-profiles'); ?>"></label>
                    <label><span><?php esc_html_e('Channel', 'jas-server-profiles'); ?></span><input type="text" name="message_channel" value="<?php echo esc_attr($_GET['message_channel'] ?? ''); ?>" placeholder="<?php esc_attr_e('Channel ID or name', 'jas-server-profiles'); ?>"></label>
                    <label><span><?php esc_html_e('Status', 'jas-server-profiles'); ?></span><select name="message_status">
                        <option value=""><?php esc_html_e('All messages', 'jas-server-profiles'); ?></option>
                        <option value="edited" <?php selected($message_filters['status'], 'edited'); ?>><?php esc_html_e('Edited', 'jas-server-profiles'); ?></option>
                        <option value="deleted" <?php selected($message_filters['status'], 'deleted'); ?>><?php esc_html_e('Deleted', 'jas-server-profiles'); ?></option>
                    </select></label>
                    <label><span><?php esc_html_e('Sort', 'jas-server-profiles'); ?></span><select name="message_sort"><option value="posted_desc" <?php selected($_GET['message_sort'] ?? '', 'posted_desc'); ?>><?php esc_html_e('Newest first', 'jas-server-profiles'); ?></option><option value="posted_asc" <?php selected($_GET['message_sort'] ?? '', 'posted_asc'); ?>><?php esc_html_e('Oldest first', 'jas-server-profiles'); ?></option><option value="user" <?php selected($_GET['message_sort'] ?? '', 'user'); ?>><?php esc_html_e('User', 'jas-server-profiles'); ?></option><option value="channel" <?php selected($_GET['message_sort'] ?? '', 'channel'); ?>><?php esc_html_e('Channel', 'jas-server-profiles'); ?></option></select></label>
                    <button type="submit"><?php esc_html_e('Pull Chat Logs', 'jas-server-profiles'); ?></button>
                    <button type="submit" class="jas-sp-secondary" name="jas_sp_messages_export" value="1"><?php echo self::icon('download'); ?><?php esc_html_e('Export CSV', 'jas-server-profiles'); ?></button>
                </form>
                <div class="jas-sp-message-index">
                    <?php if (!$message_rows) : ?>
                        <div class="jas-sp-message-empty"><?php esc_html_e('No cached Discord messages found for this filter yet.', 'jas-server-profiles'); ?></div>
                    <?php endif; ?>
                    <?php foreach ($message_rows as $message_row) : ?>
                        <article class="jas-sp-message-row">
                            <?php if ($message_row->discord_author_avatar) : ?><img src="<?php echo esc_url($message_row->discord_author_avatar); ?>" alt="" loading="lazy" width="40" height="40"><?php endif; ?>
                            <div>
                                <header>
                                    <strong><?php echo esc_html($message_row->discord_author_name ?: ($message_row->discord_author_id ?: __('Unknown author', 'jas-server-profiles'))); ?></strong>
                                    <span><?php echo esc_html($message_row->posted_at); ?></span>
                                    <?php if (!empty($message_row->edited_at)) : ?><span class="jas-sp-message-state" title="<?php echo esc_attr($message_row->edited_at . ' UTC'); ?>"><?php esc_html_e('Edited', 'jas-server-profiles'); ?></span><?php endif; ?>
                                    <?php if (!empty($message_row->deleted_at)) : ?><span class="jas-sp-message-state is-deleted" title="<?php echo esc_attr($message_row->deleted_at . ' UTC'); ?>"><?php esc_html_e('Deleted', 'jas-server-profiles'); ?></span><?php endif; ?>
                                </header>
                                <p class="jas-sp-message-channel">#<?php echo esc_html($message_row->discord_channel_name ?: $message_row->discord_channel_id); ?></p>
                                <?php if (!empty($message_row->thread_title)) : ?><strong><?php echo esc_html($message_row->thread_title); ?></strong><?php endif; ?>
                                <?php if (isset($message_row->message_content) && $message_row->message_content !== '') : ?>
                                    <p class="jas-sp-message-body"><?php echo esc_html($message_row->message_content); ?></p>
                                <?php elseif (empty($message_row->content_known)) : ?>
                                    <p class="jas-sp-message-missing"><?php esc_html_e('Message text was not captured.', 'jas-server-profiles'); ?></p>
                                <?php else : ?>
                                    <p class="jas-sp-message-missing"><?php esc_html_e('No text in this message.', 'jas-server-profiles'); ?></p>
                                <?php endif; ?>
                                <?php $revisions = json_decode($message_row->message_revisions ?? '[]', true); if ($revisions) : ?>
                                    <details class="jas-sp-message-history">
                                        <summary><?php esc_html_e('Edit history', 'jas-server-profiles'); ?></summary>
                                        <?php foreach ($revisions as $revision) : ?>
                                            <div><time><?php echo esc_html(($revision['at'] ?? '') . ' UTC'); ?></time><p><?php echo esc_html($revision['content'] !== '' ? $revision['content'] : __('No text', 'jas-server-profiles')); ?></p></div>
                                        <?php endforeach; ?>
                                    </details>
                                <?php endif; ?>
                                <?php if (empty($message_row->deleted_at) && $message_row->jump_url) : ?>
                                    <a href="<?php echo esc_url($message_row->jump_url); ?>" target="_blank" rel="noopener"><?php esc_html_e('View on Discord', 'jas-server-profiles'); ?></a>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
                <?php if ($message_page > 1 || $more_messages) :
                    $paging_url = add_query_arg(array(
                        'message_users' => implode(',', $message_filters['users']),
                        'message_channel' => $message_filters['channel'],
                        'message_sort' => $message_filters['sort'],
                        'message_status' => $message_filters['status'],
                    ), $view_url); ?>
                    <nav class="jas-sp-log-pages" aria-label="<?php esc_attr_e('Chat log pages', 'jas-server-profiles'); ?>">
                        <?php if ($message_page > 1) : ?><a href="<?php echo esc_url(add_query_arg('message_page', $message_page - 1, $paging_url)); ?>"><?php esc_html_e('Previous page', 'jas-server-profiles'); ?></a><?php endif; ?>
                        <span><?php printf(esc_html__('Page %d', 'jas-server-profiles'), $message_page); ?></span>
                        <?php if ($more_messages) : ?><a href="<?php echo esc_url(add_query_arg('message_page', $message_page + 1, $paging_url)); ?>"><?php esc_html_e('Next page', 'jas-server-profiles'); ?></a><?php endif; ?>
                    </nav>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <?php if ($current_view === 'roles') : ?>
            <section class="jas-sp-panel">
                <h3><?php esc_html_e('Role Groups', 'jas-server-profiles'); ?></h3>
                <?php if ($groups) : ?>
                    <div class="jas-sp-group-links">
                        <a href="<?php echo esc_url($view_url); ?>" <?php echo $editing_group ? '' : 'aria-current="page"'; ?>><?php echo self::icon('plus'); ?><?php esc_html_e('New group', 'jas-server-profiles'); ?></a>
                        <?php foreach ($groups as $group) : ?>
                            <a href="<?php echo esc_url(add_query_arg('jas_sp_group', $group->slug, $view_url)); ?>" <?php echo $group === $editing_group ? 'aria-current="page"' : ''; ?>><?php echo esc_html($group->label); ?></a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <form method="post">
                    <?php wp_nonce_field('jas_sp_front_dashboard'); ?>
                    <input type="hidden" name="jas_sp_front_action" value="role_group">
                    <label><span><?php esc_html_e('Group key', 'jas-server-profiles'); ?></span><input type="text" name="slug" value="<?php echo esc_attr($editing_group->slug ?? ''); ?>" <?php echo $editing_group ? 'readonly' : 'required'; ?>></label>
                    <label><span><?php esc_html_e('Group name', 'jas-server-profiles'); ?></span><input type="text" name="label" value="<?php echo esc_attr($editing_group->label ?? ''); ?>" required></label>
                    <label><span><?php esc_html_e('Selection mode', 'jas-server-profiles'); ?></span><select name="mode"><option value="single"><?php esc_html_e('Single choice', 'jas-server-profiles'); ?></option><option value="multi" <?php selected($editing_group->mode ?? '', 'multi'); ?>><?php esc_html_e('Multiple choices', 'jas-server-profiles'); ?></option></select></label>
                    <label class="jas-sp-check"><input type="checkbox" name="is_community_selectable" <?php checked(!$editing_group || $editing_group->is_community_selectable); ?>> <?php esc_html_e('Community selectable', 'jas-server-profiles'); ?></label>
                    <?php echo self::role_options_fields(json_decode($editing_group->options_json ?? '[]', true) ?: array()); ?>
                    <button type="submit"><?php esc_html_e('Save Role Group', 'jas-server-profiles'); ?></button>
                </form>

                <?php echo self::table(array('Label', 'Slug', 'Mode', 'Selectable', 'Options'), array_map(function ($group) {
                    return array($group->label, $group->slug, $group->mode, $group->is_community_selectable ? 'Yes' : 'No', self::role_options_summary($group->options_json));
                }, $groups)); ?>
            </section>

            <section class="jas-sp-panel">
                <h3><?php esc_html_e('Auto-Add Inherited Roles', 'jas-server-profiles'); ?></h3>
                <form method="post">
                    <?php wp_nonce_field('jas_sp_front_dashboard'); ?>
                    <input type="hidden" name="jas_sp_front_action" value="auto_rule">
                    <label><span><?php esc_html_e('Trigger Role ID', 'jas-server-profiles'); ?></span><input type="text" name="trigger_role_id" required></label>
                    <?php self::role_choice_field($groups); ?>
                    <label class="jas-sp-check"><input type="checkbox" name="remove_trigger_role"> <?php esc_html_e('Remove trigger role after applying bundle', 'jas-server-profiles'); ?></label>
                    <label class="jas-sp-check"><input type="checkbox" name="enabled" checked> <?php esc_html_e('Enabled', 'jas-server-profiles'); ?></label>
                    <button type="submit"><?php esc_html_e('Add Rule', 'jas-server-profiles'); ?></button>
                </form>

                <?php echo self::table(array('Trigger Role', 'Group', 'Option', 'Remove Trigger', 'Enabled'), array_map(function ($rule) {
                    return array($rule->trigger_role_id, $rule->role_group_slug, $rule->option_value, $rule->remove_trigger_role ? 'Yes' : 'No', $rule->enabled ? 'Yes' : 'No');
                }, $rules)); ?>
            </section>

            <section class="jas-sp-panel">
                <h3><?php esc_html_e('New Member Join Defaults', 'jas-server-profiles'); ?></h3>
                <form method="post">
                    <?php wp_nonce_field('jas_sp_front_dashboard'); ?>
                    <input type="hidden" name="jas_sp_front_action" value="join_default">
                    <?php self::role_choice_field($groups); ?>
                    <label class="jas-sp-check"><input type="checkbox" name="enabled" checked> <?php esc_html_e('Enabled', 'jas-server-profiles'); ?></label>
                    <button type="submit"><?php esc_html_e('Add Join Default', 'jas-server-profiles'); ?></button>
                </form>

                <?php echo self::table(array('Group', 'Option', 'Enabled'), array_map(function ($rule) {
                    return array($rule['group_slug'] ?? '', $rule['option_value'] ?? '', !empty($rule['enabled']) ? 'Yes' : 'No');
                }, $join_defaults)); ?>
            </section>

            <?php endif; ?>
            <?php if ($current_view === 'points') : ?>
            <?php self::render_point_recovery(); ?>
            <section class="jas-sp-panel">
                <h3><?php esc_html_e('Point assignment rules', 'jas-server-profiles'); ?></h3>
                <form method="post">
                    <?php wp_nonce_field('jas_sp_front_dashboard'); ?>
                    <input type="hidden" name="jas_sp_front_action" value="point_rules">
                    <?php echo self::point_rules_fields($point_rules); ?>
                    <button type="submit"><?php esc_html_e('Save Point Rules', 'jas-server-profiles'); ?></button>
                </form>
            </section>

            <section class="jas-sp-panel">
                <h3><?php esc_html_e('Adjust points', 'jas-server-profiles'); ?></h3>
                <form method="post">
                    <?php wp_nonce_field('jas_sp_front_dashboard'); ?>
                    <input type="hidden" name="jas_sp_front_action" value="points">
                    <label><span><?php esc_html_e('Discord User ID', 'jas-server-profiles'); ?></span><input type="text" name="discord_user_id" required></label>
                    <label><span><?php esc_html_e('Transaction Type', 'jas-server-profiles'); ?></span><select name="transaction_type"><option value="earned"><?php esc_html_e('Earned', 'jas-server-profiles'); ?></option><option value="redeemed"><?php esc_html_e('Redeemed', 'jas-server-profiles'); ?></option><option value="deduction"><?php esc_html_e('Deduction', 'jas-server-profiles'); ?></option></select></label>
                    <label><span><?php esc_html_e('Amount', 'jas-server-profiles'); ?></span><input type="number" name="amount" min="1" required></label>
                    <label><span><?php esc_html_e('Reason', 'jas-server-profiles'); ?></span><input type="text" name="reason" required></label>
                    <button type="submit"><?php esc_html_e('Record adjustment', 'jas-server-profiles'); ?></button>
                </form>

                <?php echo self::table(array('Discord User', 'Display Name', 'Lifetime', 'Redeemed', 'Total', 'Deductions'), array_map(function ($profile) {
                    return array($profile->discord_username ?: $profile->discord_user_id, $profile->display_name, $profile->lifetime_points, $profile->points_redeemed, self::effective_total_points($profile), $profile->deductions);
                }, $profiles)); ?>
            </section>

            <section class="jas-sp-panel">
                <h3><?php esc_html_e('Admin Point Transactions', 'jas-server-profiles'); ?></h3>
                <form method="get" class="jas-sp-filter-form">
                    <?php self::filter_route_fields($view_url); ?>
                    <label><span><?php esc_html_e('Discord User ID', 'jas-server-profiles'); ?></span><input type="text" name="points_user" value="<?php echo esc_attr($_GET['points_user'] ?? ''); ?>"></label>
                    <label><span><?php esc_html_e('Reason Contains', 'jas-server-profiles'); ?></span><input type="text" name="points_reason" value="<?php echo esc_attr($_GET['points_reason'] ?? ''); ?>"></label>
                    <label><span><?php esc_html_e('Type', 'jas-server-profiles'); ?></span><select name="points_type"><option value=""><?php esc_html_e('Any', 'jas-server-profiles'); ?></option><option value="earned" <?php selected($_GET['points_type'] ?? '', 'earned'); ?>><?php esc_html_e('Earned', 'jas-server-profiles'); ?></option><option value="redeemed" <?php selected($_GET['points_type'] ?? '', 'redeemed'); ?>><?php esc_html_e('Redeemed', 'jas-server-profiles'); ?></option><option value="deduction" <?php selected($_GET['points_type'] ?? '', 'deduction'); ?>><?php esc_html_e('Deduction', 'jas-server-profiles'); ?></option></select></label>
                    <label><span><?php esc_html_e('From', 'jas-server-profiles'); ?></span><input type="date" name="points_from" value="<?php echo esc_attr($_GET['points_from'] ?? ''); ?>"></label>
                    <label><span><?php esc_html_e('To', 'jas-server-profiles'); ?></span><input type="date" name="points_to" value="<?php echo esc_attr($_GET['points_to'] ?? ''); ?>"></label>
                    <button type="submit"><?php esc_html_e('Filter Audit', 'jas-server-profiles'); ?></button>
                    <button type="submit" class="jas-sp-secondary" name="jas_sp_points_export" value="1"><?php echo self::icon('download'); ?><?php esc_html_e('Export CSV', 'jas-server-profiles'); ?></button>
                </form>
                <?php echo self::table(array('Date', 'User', 'Type', 'Delta', 'Reason', 'Total After'), array_map(function ($row) {
                    return array($row->created_at, $row->display_name ?: $row->discord_username ?: $row->discord_user_id, $row->transaction_type, $row->delta, $row->reason, $row->total_after);
                }, $points_audit)); ?>
            </section>
            <?php endif; ?>
            </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    private static function render_point_recovery()
    {
        $preview = get_transient('jas_sp_point_recovery_' . get_current_user_id());
        $input = $preview['input'] ?? array();
        $yesterday = gmdate('Y-m-d', time() - DAY_IN_SECONDS);
        $all_time = ($input['mode'] ?? '') === 'all-time';
        $window = $preview['window'] ?? array();
        $needs_review = !empty(array_filter(array_column($preview['awards'] ?? array(), 'needsReview')));
        ?>
        <section class="jas-sp-panel jas-sp-recovery" id="jas-sp-point-recovery">
            <h3><?php esc_html_e('Recover missed points', 'jas-server-profiles'); ?></h3>
            <p class="jas-sp-empty"><?php esc_html_e('Review possible missing awards under the current rules. Older awards without a reliable record may need manual verification.', 'jas-server-profiles'); ?></p>
            <form method="post" data-recovery-scan>
                <?php wp_nonce_field('jas_sp_front_dashboard'); ?>
                <input type="hidden" name="jas_sp_front_action" value="point_recovery_preview">
                <label><span><?php esc_html_e('Scan range', 'jas-server-profiles'); ?></span><select name="recovery_mode"><option value="range"><?php esc_html_e('Date range', 'jas-server-profiles'); ?></option><option value="all-time" <?php selected($all_time); ?>><?php esc_html_e('All time', 'jas-server-profiles'); ?></option></select></label>
                <label data-recovery-range><span><?php esc_html_e('From (UTC)', 'jas-server-profiles'); ?></span><input type="date" name="recovery_from" max="<?php echo esc_attr($yesterday); ?>" value="<?php echo esc_attr(($input['from'] ?? '') ?: $yesterday); ?>"></label>
                <label><span><?php esc_html_e('Through (UTC)', 'jas-server-profiles'); ?></span><input type="date" name="recovery_through" max="<?php echo esc_attr($yesterday); ?>" value="<?php echo esc_attr($input['through'] ?? $yesterday); ?>"></label>
                <label data-recovery-all-time><span><?php esc_html_e('Days per batch', 'jas-server-profiles'); ?></span><select name="recovery_batch_days">
                    <?php foreach (array(1, 3, 7, 14) as $days) : ?><option value="<?php echo esc_attr($days); ?>" <?php selected($input['batchDays'] ?? 7, $days); ?>><?php echo esc_html($days); ?></option><?php endforeach; ?>
                </select></label>
                <label><span><?php esc_html_e('Discord user ID (optional)', 'jas-server-profiles'); ?></span><input type="text" inputmode="numeric" name="recovery_user" pattern="[0-9]{17,20}" value="<?php echo esc_attr($input['memberId'] ?? ''); ?>"></label>
                <label><span><?php esc_html_e('Discord channel ID (optional)', 'jas-server-profiles'); ?></span><input type="text" inputmode="numeric" name="recovery_channel" pattern="[0-9]{17,20}" value="<?php echo esc_attr($input['channelId'] ?? ''); ?>"></label>
                <button type="submit"><?php esc_html_e('Preview missed points', 'jas-server-profiles'); ?></button>
            </form>
            <?php if (!empty($preview['error'])) : ?>
                <p class="jas-sp-feedback" data-error="true"><?php echo esc_html($preview['error']); ?></p>
            <?php elseif (isset($preview['awards'])) : ?>
                <?php if ($window) : ?>
                    <p><?php printf(esc_html__('Scanned %1$s through %2$s (UTC). Server history starts %3$s.', 'jas-server-profiles'), esc_html($window['from']), esc_html($window['through']), esc_html($window['oldest'])); ?></p>
                <?php endif; ?>
                <p><?php printf(esc_html__('%1$d activities scanned. %2$d possible awards found.', 'jas-server-profiles'), intval($preview['scanned'] ?? 0), count($preview['awards'])); ?></p>
                <?php if (empty($preview['weeklyIncluded'])) : ?>
                    <p class="jas-sp-empty"><?php esc_html_e('Weekly bonuses require a server-wide scan.', 'jas-server-profiles'); ?></p>
                <?php endif; ?>
                <?php if (!empty($preview['skipped'])) : ?>
                    <p class="jas-sp-feedback" data-error="true"><?php printf(esc_html__('Some channels could not be read: %s', 'jas-server-profiles'), esc_html(implode(', ', $preview['skipped']))); ?></p>
                <?php endif; ?>
                <?php if (isset($preview['result'])) : ?>
                    <p><?php printf(esc_html__('%d new awards saved on the last attempt.', 'jas-server-profiles'), intval($preview['result']['granted'])); ?></p>
                <?php endif; ?>
                <?php if ($preview['awards']) : ?>
                    <form method="post">
                        <?php wp_nonce_field('jas_sp_front_dashboard'); ?>
                        <input type="hidden" name="jas_sp_front_action" value="point_recovery_apply">
                        <input type="hidden" name="recovery_token" value="<?php echo esc_attr($preview['token']); ?>">
                        <div class="jas-sp-table-wrap" data-recovery-awards>
                            <label class="jas-sp-check" data-recovery-select-label hidden><input type="checkbox" data-recovery-select-all> <?php esc_html_e('Select all awards with retained history', 'jas-server-profiles'); ?></label>
                            <table class="jas-sp-table">
                                <thead><tr>
                                    <?php foreach (array(__('Select', 'jas-server-profiles'), __('Member', 'jas-server-profiles'), __('Activity (UTC)', 'jas-server-profiles'), __('Rule', 'jas-server-profiles'), __('Points', 'jas-server-profiles'), __('Award history', 'jas-server-profiles')) as $label) : ?><th scope="col"><?php echo esc_html($label); ?></th><?php endforeach; ?>
                                </tr></thead>
                                <tbody>
                                    <?php foreach ($preview['awards'] as $award) : ?>
                                        <tr><td><input type="checkbox" name="recovery_awards[]" <?php echo !empty($award['needsReview']) ? 'data-recovery-review' : ''; ?> value="<?php echo esc_attr(hash('sha256', $award['key'])); ?>" aria-label="<?php echo esc_attr(sprintf(__('Select %1$d points for %2$s', 'jas-server-profiles'), $award['amount'], $award['name'] ?: $award['userId'])); ?>"></td>
                                            <td><?php echo esc_html($award['name'] ?: $award['userId']); ?></td>
                                            <td><?php echo esc_html($award['at']); ?>
                                                <?php if (!empty($award['jumpUrl']) && is_string($award['jumpUrl']) && preg_match('~\Ahttps://discord\.com/channels/\d+/\d+/\d+\z~', $award['jumpUrl'])) : ?>
                                                    <br><a href="<?php echo esc_url($award['jumpUrl']); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('View on Discord', 'jas-server-profiles'); ?></a>
                                                <?php endif; ?>
                                            </td><td><?php echo esc_html($award['reason']); ?></td><td><?php echo esc_html($award['amount']); ?></td>
                                            <td><?php echo esc_html(!empty($award['needsReview']) ? __('Needs review', 'jas-server-profiles') : __('Retained', 'jas-server-profiles')); ?></td></tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php if ($needs_review) : ?>
                            <label class="jas-sp-check"><input type="checkbox" name="recovery_ack_history" value="1"> <?php esc_html_e('I verified selected awards marked Needs review against the points ledger.', 'jas-server-profiles'); ?></label>
                        <?php endif; ?>
                        <button type="submit"><?php esc_html_e('Award selected points', 'jas-server-profiles'); ?></button>
                    </form>
                <?php endif; ?>
                <?php if (!empty($window['nextThrough'])) : ?>
                    <form method="post">
                        <?php wp_nonce_field('jas_sp_front_dashboard'); ?>
                        <input type="hidden" name="jas_sp_front_action" value="point_recovery_preview">
                        <input type="hidden" name="recovery_mode" value="all-time">
                        <input type="hidden" name="recovery_through" value="<?php echo esc_attr($window['nextThrough']); ?>">
                        <input type="hidden" name="recovery_batch_days" value="<?php echo esc_attr($input['batchDays']); ?>">
                        <input type="hidden" name="recovery_user" value="<?php echo esc_attr($input['memberId']); ?>">
                        <input type="hidden" name="recovery_channel" value="<?php echo esc_attr($input['channelId']); ?>">
                        <button class="jas-sp-secondary" type="submit"><?php esc_html_e('Scan earlier batch', 'jas-server-profiles'); ?></button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        </section>
        <?php
    }

    private static function filter_route_fields($url)
    {
        parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $params);
        foreach ($params as $key => $value) {
            if (is_scalar($value)) {
                printf('<input type="hidden" name="%s" value="%s">', esc_attr($key), esc_attr($value));
            }
        }
    }

    private static function icon($name)
    {
        // Lucide icons, ISC licensed.
        $icons = array(
            'layout' => '<rect width="18" height="18" x="3" y="3" rx="2"/><path d="M3 9h18M9 9v12"/>',
            'shield' => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.68-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/>',
            'coins' => '<circle cx="8" cy="8" r="6"/><path d="M18.09 10.37A6 6 0 1 1 10.34 18M7 6h1v4M17.27 14l.71.71-2.83 2.83"/>',
            'message' => '<path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8z"/>',
            'settings' => '<path d="M4 7h16M4 17h16"/><circle cx="9" cy="7" r="3"/><circle cx="15" cy="17" r="3"/>',
            'chevron-down' => '<path d="m6 9 6 6 6-6"/>',
            'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4m4-3 5 5 5-5m-5 5V3"/>',
            'arrow-up-right' => '<path d="M7 7h10v10M7 17 17 7"/>',
            'plus' => '<path d="M12 5v14M5 12h14"/>',
            'trash' => '<path d="M3 6h18m-2 0-1 14H6L5 6m4 0V3h6v3m-5 4v6m4-6v6"/>',
        );
        return '<svg aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . ($icons[$name] ?? '') . '</svg>';
    }

    private static function table($headers, $rows)
    {
        ob_start();
        ?>
        <div class="jas-sp-table-wrap">
            <table class="jas-sp-table">
                <thead><tr><?php foreach ($headers as $header) : ?><th><?php echo esc_html($header); ?></th><?php endforeach; ?></tr></thead>
                <tbody>
                <?php if (empty($rows)) : ?>
                    <tr><td colspan="<?php echo esc_attr(count($headers)); ?>"><?php esc_html_e('No records yet.', 'jas-server-profiles'); ?></td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $row) : ?>
                    <tr><?php foreach ($row as $cell) : ?><td><?php echo esc_html($cell); ?></td><?php endforeach; ?></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
        return ob_get_clean();
    }
}
