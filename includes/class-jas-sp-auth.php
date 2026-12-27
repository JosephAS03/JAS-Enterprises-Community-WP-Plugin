<?php

if (!defined('ABSPATH')) {
    exit;
}

class JAS_SP_Auth
{
    public static function init()
    {
        add_action('template_redirect', array(__CLASS__, 'require_login_for_site'));
        add_action('admin_init', array(__CLASS__, 'block_non_admin_backend'));
        add_action('login_init', array(__CLASS__, 'maybe_redirect_wp_login'));
        add_action('init', array(__CLASS__, 'handle_discord_callback'));
        add_filter('login_message', array(__CLASS__, 'login_message'));
        add_filter('show_admin_bar', array(__CLASS__, 'hide_admin_bar_for_non_admins'));
        add_filter('wp_get_nav_menu_items', array(__CLASS__, 'filter_admin_nav_items'), 10, 3);
        add_filter('wp_nav_menu_objects', array(__CLASS__, 'filter_admin_nav_items'), 10, 2);
        add_filter('wp_list_pages_excludes', array(__CLASS__, 'exclude_admin_pages_from_lists'));
    }

    public static function require_login_for_site()
    {
        if (is_user_logged_in() || !get_option('jas_sp_require_login', 1)) {
            if (is_user_logged_in() && is_page(self::admin_page_ids()) && !self::current_user_can_manage_server()) {
                wp_safe_redirect(home_url('/'));
                exit;
            }
            return;
        }

        if (is_admin() || wp_doing_ajax() || defined('REST_REQUEST')) {
            return;
        }

        $request_uri = $_SERVER['REQUEST_URI'] ?? '/';
        if (strpos($request_uri, 'wp-json') !== false || !empty($_GET['jas_discord_oauth'])) {
            return;
        }

        $login_page_id = intval(get_option('jas_sp_login_page_id', 0));
        if ($login_page_id && is_page($login_page_id)) {
            return;
        }

        if (!empty($_GET['wplogin'])) {
            wp_safe_redirect(self::community_login_url(home_url($request_uri), true));
            exit;
        }

        wp_safe_redirect(self::community_login_url(home_url($request_uri)));
        exit;
    }

    public static function maybe_redirect_wp_login()
    {
        if (is_user_logged_in() || !empty($_GET['wplogin'])) {
            return;
        }

        $action = sanitize_key($_GET['action'] ?? '');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' || in_array($action, array('logout', 'lostpassword', 'rp', 'resetpass'), true)) {
            return;
        }

        wp_safe_redirect(self::community_login_url(admin_url()));
        exit;
    }

    public static function block_non_admin_backend()
    {
        if (!is_user_logged_in() || current_user_can('manage_options') || wp_doing_ajax()) {
            return;
        }

        wp_safe_redirect(home_url('/'));
        exit;
    }

    public static function hide_admin_bar_for_non_admins($show)
    {
        return current_user_can('manage_options') ? $show : false;
    }

    public static function current_user_can_manage_server($user_id = 0)
    {
        $user_id = $user_id ?: get_current_user_id();
        if (!$user_id) {
            return false;
        }

        if (user_can($user_id, 'manage_options')) {
            return true;
        }

        $admin_role_ids = array_values(array_filter(array_map('trim', explode(',', (string) get_option('jas_sp_discord_admin_role_ids', '')))));
        if (!$admin_role_ids) {
            return false;
        }

        self::refresh_user_discord_roles($user_id);
        $member_role_ids = get_user_meta($user_id, 'jas_sp_discord_role_ids', true);
        $member_role_ids = is_array($member_role_ids) ? $member_role_ids : array();
        return (bool) array_intersect($admin_role_ids, $member_role_ids);
    }

    public static function refresh_user_discord_roles($user_id, $discord_id = '')
    {
        $discord_id = $discord_id ?: get_user_meta($user_id, 'jas_sp_discord_user_id', true);
        $guild_id = get_option('jas_sp_guild_id', '');
        $bot_token = get_option('jas_sp_discord_bot_token', '');
        if (!$discord_id || !$guild_id || !$bot_token) {
            return array();
        }

        $last_checked = intval(get_user_meta($user_id, 'jas_sp_discord_roles_checked_at', true));
        if ($last_checked && time() - $last_checked < 300) {
            $cached = get_user_meta($user_id, 'jas_sp_discord_role_ids', true);
            return is_array($cached) ? $cached : array();
        }

        $response = wp_remote_get(sprintf(
            'https://discord.com/api/v10/guilds/%s/members/%s',
            rawurlencode($guild_id),
            rawurlencode($discord_id)
        ), array(
            'timeout' => 15,
            'headers' => array('Authorization' => 'Bot ' . $bot_token),
        ));
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) < 200 || wp_remote_retrieve_response_code($response) >= 300) {
            return array();
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        $roles = array_values(array_map('sanitize_text_field', $body['roles'] ?? array()));
        update_user_meta($user_id, 'jas_sp_discord_role_ids', $roles);
        update_user_meta($user_id, 'jas_sp_discord_roles_checked_at', time());
        return $roles;
    }

    public static function filter_admin_nav_items($items)
    {
        if (!is_array($items)) {
            return $items;
        }

        if (self::current_user_can_manage_server()) {
            return $items;
        }

        $admin_page_ids = self::admin_page_ids();
        return array_values(array_filter($items, function ($item) use ($admin_page_ids) {
            return !in_array(intval($item->object_id), $admin_page_ids, true);
        }));
    }

    public static function exclude_admin_pages_from_lists($excluded)
    {
        if (self::current_user_can_manage_server()) {
            return $excluded;
        }

        return array_values(array_unique(array_merge($excluded, self::admin_page_ids())));
    }

    private static function admin_page_ids()
    {
        return array_filter(array_map('intval', array(
            get_option('jas_sp_dashboard_page_id', 0),
        )));
    }

    public static function login_url($redirect_to = '')
    {
        $client_id = get_option('jas_sp_discord_client_id', '');
        if (!$client_id) {
            return wp_login_url($redirect_to);
        }

        $state = wp_generate_password(32, false, false);
        set_transient('jas_sp_discord_state_' . $state, array(
            'redirect_to' => $redirect_to ? esc_url_raw($redirect_to) : '',
        ), 15 * MINUTE_IN_SECONDS);
        self::set_state_cookie($state);
        $params = array(
            'client_id' => $client_id,
            'redirect_uri' => self::redirect_uri(),
            'response_type' => 'code',
            'scope' => 'identify email',
            'state' => $state,
        );

        return 'https://discord.com/oauth2/authorize?' . http_build_query($params, '', '&');
    }

    public static function community_login_url($redirect_to = '', $include_wp_login_hint = false)
    {
        $login_page_id = intval(get_option('jas_sp_login_page_id', 0));
        $url = $login_page_id ? get_permalink($login_page_id) : home_url('/community-login/');
        $args = array();
        if ($redirect_to) {
            $args['redirect_to'] = $redirect_to;
        }
        if ($include_wp_login_hint) {
            $args['wplogin'] = 1;
        }
        return $args ? add_query_arg($args, $url) : $url;
    }

    private static function set_state_cookie($state)
    {
        if (headers_sent()) {
            return;
        }

        $secure = is_ssl();
        $value = self::state_signature($state);
        setcookie('jas_sp_discord_state', $value, time() + 15 * MINUTE_IN_SECONDS, self::cookie_path(), self::cookie_domain(), $secure, true);
    }

    private static function clear_state_cookie()
    {
        if (headers_sent()) {
            return;
        }

        setcookie('jas_sp_discord_state', '', time() - HOUR_IN_SECONDS, self::cookie_path(), self::cookie_domain(), is_ssl(), true);
    }

    private static function state_signature($state)
    {
        return hash_hmac('sha256', $state, wp_salt('auth'));
    }

    private static function cookie_path()
    {
        return defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/';
    }

    private static function cookie_domain()
    {
        return defined('COOKIE_DOMAIN') && COOKIE_DOMAIN ? COOKIE_DOMAIN : '';
    }

    public static function redirect_uri()
    {
        return home_url('/?jas_discord_oauth=1');
    }

    public static function login_message($message)
    {
        $client_id = get_option('jas_sp_discord_client_id', '');
        if (!$client_id) {
            return $message;
        }

        $button = '<p class="jas-sp-login-message"><a class="button button-primary button-large" href="' . esc_url(self::login_url(admin_url())) . '">Continue with Discord</a></p>';
        return $message . $button;
    }

    public static function handle_discord_callback()
    {
        if (empty($_GET['jas_discord_oauth'])) {
            return;
        }

        if (!empty($_GET['error'])) {
            $error = sanitize_text_field(wp_unslash($_GET['error']));
            $description = sanitize_text_field(wp_unslash($_GET['error_description'] ?? ''));
            wp_die(esc_html(trim($error . ' ' . $description)), 'Discord Login', array('response' => 400));
        }

        $state = sanitize_text_field(wp_unslash($_GET['state'] ?? ''));
        $code = sanitize_text_field(wp_unslash($_GET['code'] ?? ''));

        $state_data = $state ? get_transient('jas_sp_discord_state_' . $state) : false;
        $cookie_state = sanitize_text_field(wp_unslash($_COOKIE['jas_sp_discord_state'] ?? ''));
        $cookie_valid = $state && $cookie_state && hash_equals(self::state_signature($state), $cookie_state);

        if (!$code || (!$state_data && !$cookie_valid && !get_option('jas_sp_allow_relaxed_oauth_state', 1))) {
            wp_die('Invalid Discord login request.', 'Discord Login', array('response' => 400));
        }
        if ($state) {
            delete_transient('jas_sp_discord_state_' . $state);
        }
        self::clear_state_cookie();

        $token = self::exchange_code($code);
        $discord_user = self::fetch_discord_user($token['access_token'] ?? '');

        if (empty($discord_user['id'])) {
            wp_die('Discord did not return a user profile.', 'Discord Login', array('response' => 400));
        }

        $user_id = self::find_or_create_user($discord_user);
        wp_set_current_user($user_id);
        wp_set_auth_cookie($user_id, true);
        self::sync_community_role($user_id, $discord_user['id']);

        $redirect_to = is_array($state_data) ? ($state_data['redirect_to'] ?? '') : '';
        wp_safe_redirect($redirect_to ?: home_url('/'));
        exit;
    }

    private static function sync_community_role($user_id, $discord_id)
    {
        $bot_url = JAS_SP_Shortcodes::normalize_bot_api_url(get_option('jas_sp_bot_api_url', ''));
        $token = get_option('jas_sp_bot_api_token', get_option('jas_sp_bot_token', ''));
        $guild_id = (string) get_option('jas_sp_guild_id', '');
        $status = 'missing_bot_settings';

        if ($bot_url && $token && $guild_id) {
            $response = wp_remote_post($bot_url . '/wordpress/community-role', array(
                'timeout' => 5,
                'redirection' => 0,
                'headers' => array('Content-Type' => 'application/json', 'x-jas-bot-token' => $token),
                'body' => wp_json_encode(array('discord_user_id' => (string) $discord_id, 'guild_id' => $guild_id)),
            ));
            if (is_wp_error($response)) {
                $status = 'bot_unreachable';
            } else {
                $http_status = (int) wp_remote_retrieve_response_code($response);
                $result = json_decode(wp_remote_retrieve_body($response), true);
                if ($http_status === 200 && ($result['ok'] ?? false) === true && is_bool($result['assigned'] ?? null)) {
                    $status = $result['assigned'] ? 'assigned' : 'already_assigned';
                    if ($result['assigned']) {
                        delete_user_meta($user_id, 'jas_sp_discord_roles_checked_at');
                    }
                } elseif ($http_status === 401) {
                    $status = 'invalid_bot_token';
                } elseif ($http_status === 404) {
                    $status = 'bot_update_required';
                } else {
                    $status = sanitize_key($result['code'] ?? 'assignment_failed');
                }
            }
        }

        update_option('jas_sp_last_community_role_sync', array(
            'status' => $status,
            'discord_user_id' => (string) $discord_id,
            'checked_at' => current_time('mysql'),
        ), false);
    }

    private static function exchange_code($code)
    {
        $response = wp_remote_post('https://discord.com/api/oauth2/token', array(
            'timeout' => 15,
            'headers' => array('Content-Type' => 'application/x-www-form-urlencoded'),
            'body' => array(
                'client_id' => get_option('jas_sp_discord_client_id', ''),
                'client_secret' => get_option('jas_sp_discord_client_secret', ''),
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => self::redirect_uri(),
            ),
        ));

        if (is_wp_error($response)) {
            wp_die(esc_html($response->get_error_message()), 'Discord Login', array('response' => 500));
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (empty($body['access_token'])) {
            wp_die('Discord token exchange failed.', 'Discord Login', array('response' => 400));
        }

        return $body;
    }

    private static function fetch_discord_user($access_token)
    {
        $response = wp_remote_get('https://discord.com/api/users/@me', array(
            'timeout' => 15,
            'headers' => array('Authorization' => 'Bearer ' . $access_token),
        ));

        if (is_wp_error($response)) {
            wp_die(esc_html($response->get_error_message()), 'Discord Login', array('response' => 500));
        }

        return json_decode(wp_remote_retrieve_body($response), true) ?: array();
    }

    private static function find_or_create_user($discord_user)
    {
        global $wpdb;

        $discord_id = sanitize_text_field($discord_user['id']);
        $user_query = new WP_User_Query(array(
            'meta_key' => 'jas_sp_discord_user_id',
            'meta_value' => $discord_id,
            'number' => 1,
            'fields' => 'ID',
        ));
        $ids = $user_query->get_results();
        if (!empty($ids)) {
            $user_id = intval($ids[0]);
            self::update_user_meta($user_id, $discord_user);
            self::link_profile($user_id, $discord_user);
            return $user_id;
        }

        $email = sanitize_email($discord_user['email'] ?? '');
        if ($email) {
            $existing = get_user_by('email', $email);
            if ($existing) {
                self::update_user_meta($existing->ID, $discord_user);
                self::link_profile($existing->ID, $discord_user);
                return $existing->ID;
            }
        }

        $base_login = sanitize_user(($discord_user['username'] ?? 'discord') . '_' . $discord_id, true);
        $user_login = $base_login;
        $i = 2;
        while (username_exists($user_login)) {
            $user_login = $base_login . '_' . $i;
            $i++;
        }

        if (!$email) {
            $email = $discord_id . '@discord.local';
        }

        $user_id = wp_insert_user(array(
            'user_login' => $user_login,
            'user_email' => $email,
            'display_name' => sanitize_text_field($discord_user['global_name'] ?? $discord_user['username'] ?? $user_login),
            'user_pass' => wp_generate_password(32, true, true),
            'role' => get_option('default_role', 'subscriber'),
        ));

        if (is_wp_error($user_id)) {
            wp_die(esc_html($user_id->get_error_message()), 'Discord Login', array('response' => 500));
        }

        self::update_user_meta($user_id, $discord_user);
        self::link_profile($user_id, $discord_user);
        return $user_id;
    }

    private static function update_user_meta($user_id, $discord_user)
    {
        update_user_meta($user_id, 'jas_sp_discord_user_id', sanitize_text_field($discord_user['id']));
        update_user_meta($user_id, 'jas_sp_discord_username', sanitize_text_field($discord_user['username'] ?? ''));
        update_user_meta($user_id, 'jas_sp_discord_global_name', sanitize_text_field($discord_user['global_name'] ?? ''));
        update_user_meta($user_id, 'jas_sp_discord_avatar', sanitize_text_field($discord_user['avatar'] ?? ''));
        self::refresh_user_discord_roles($user_id, sanitize_text_field($discord_user['id']));
    }

    private static function link_profile($user_id, $discord_user)
    {
        global $wpdb;
        $discord_id = sanitize_text_field($discord_user['id']);
        $display = sanitize_text_field($discord_user['global_name'] ?? $discord_user['username'] ?? '');
        $username = sanitize_text_field($discord_user['username'] ?? '');
        $now = current_time('mysql');

        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$wpdb->prefix}jas_sp_profiles (wp_user_id, discord_user_id, discord_username, display_name, points, lifetime_points, points_redeemed, total_points, deductions, updated_at, created_at)
             VALUES (%d, %s, %s, %s, 0, 0, 0, 0, 0, %s, %s)
             ON DUPLICATE KEY UPDATE wp_user_id = VALUES(wp_user_id), discord_username = VALUES(discord_username), display_name = VALUES(display_name), updated_at = VALUES(updated_at)",
            $user_id,
            $discord_id,
            $username,
            $display,
            $now,
            $now
        ));

        if (class_exists('JAS_SP_Shortcodes')) {
            JAS_SP_Shortcodes::sync_message_index_from_bot(array($discord_id));
        }
    }
}
