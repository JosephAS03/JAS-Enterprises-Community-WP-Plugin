<?php

if (!defined('ABSPATH')) {
    exit;
}

class JAS_SP_Activator
{
    const DB_VERSION = '6';

    public static function activate()
    {
        self::install_schema();
        self::create_pages();
    }

    public static function maybe_upgrade()
    {
        if (get_option('jas_sp_db_version') === self::DB_VERSION) {
            return;
        }

        self::install_schema();
    }

    private static function install_schema()
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();
        $profiles = $wpdb->prefix . 'jas_sp_profiles';
        $points = $wpdb->prefix . 'jas_sp_points_log';
        $role_groups = $wpdb->prefix . 'jas_sp_role_groups';
        $auto_rules = $wpdb->prefix . 'jas_sp_auto_rules';
        $bulk_actions = $wpdb->prefix . 'jas_sp_bulk_actions';
        $message_index = $wpdb->prefix . 'jas_sp_message_index';

        dbDelta("CREATE TABLE {$profiles} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            wp_user_id BIGINT UNSIGNED NULL,
            discord_user_id VARCHAR(32) NOT NULL,
            discord_username VARCHAR(190) NULL,
            display_name VARCHAR(190) NULL,
            points BIGINT NOT NULL DEFAULT 0,
            lifetime_points BIGINT NOT NULL DEFAULT 0,
            points_redeemed BIGINT NOT NULL DEFAULT 0,
            total_points BIGINT NOT NULL DEFAULT 0,
            deductions BIGINT NOT NULL DEFAULT 0,
            selected_roles LONGTEXT NULL,
            inherited_roles LONGTEXT NULL,
            meta LONGTEXT NULL,
            updated_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY discord_user_id (discord_user_id),
            KEY wp_user_id (wp_user_id)
        ) {$charset};");

        dbDelta("CREATE TABLE {$points} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            discord_user_id VARCHAR(32) NOT NULL,
            delta BIGINT NOT NULL,
            transaction_type VARCHAR(30) NOT NULL DEFAULT 'earned',
            reason VARCHAR(255) NULL,
            actor_discord_id VARCHAR(32) NULL,
            total_before BIGINT NOT NULL DEFAULT 0,
            total_after BIGINT NOT NULL DEFAULT 0,
            lifetime_after BIGINT NOT NULL DEFAULT 0,
            redeemed_after BIGINT NOT NULL DEFAULT 0,
            deductions_after BIGINT NOT NULL DEFAULT 0,
            source VARCHAR(80) NULL,
            recovery_key VARCHAR(64) NULL,
            meta LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY recovery_key (recovery_key),
            KEY discord_user_id (discord_user_id),
            KEY transaction_type (transaction_type)
        ) {$charset};");

        dbDelta("CREATE TABLE {$role_groups} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            slug VARCHAR(80) NOT NULL,
            label VARCHAR(190) NOT NULL,
            mode VARCHAR(20) NOT NULL DEFAULT 'single',
            is_community_selectable TINYINT(1) NOT NULL DEFAULT 1,
            options_json LONGTEXT NOT NULL,
            updated_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY slug (slug)
        ) {$charset};");

        dbDelta("CREATE TABLE {$auto_rules} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            trigger_role_id VARCHAR(32) NOT NULL,
            role_group_slug VARCHAR(80) NOT NULL,
            option_value VARCHAR(100) NOT NULL,
            remove_trigger_role TINYINT(1) NOT NULL DEFAULT 0,
            enabled TINYINT(1) NOT NULL DEFAULT 1,
            updated_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY trigger_role_id (trigger_role_id)
        ) {$charset};");

        dbDelta("CREATE TABLE {$bulk_actions} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            action_type VARCHAR(80) NOT NULL,
            actor VARCHAR(190) NULL,
            payload LONGTEXT NULL,
            result LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY action_type (action_type)
        ) {$charset};");

        dbDelta("CREATE TABLE {$message_index} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            discord_message_id VARCHAR(32) NOT NULL,
            discord_channel_id VARCHAR(32) NOT NULL,
            discord_channel_name VARCHAR(190) NULL,
            discord_author_id VARCHAR(32) NOT NULL,
            discord_author_name VARCHAR(190) NULL,
            discord_author_avatar VARCHAR(255) NULL,
            message_type VARCHAR(40) NOT NULL DEFAULT 'message',
            message_content LONGTEXT NULL,
            content_known TINYINT(1) NOT NULL DEFAULT 0,
            thread_title VARCHAR(255) NULL,
            message_revisions LONGTEXT NULL,
            edited_at DATETIME NULL,
            deleted_at DATETIME NULL,
            jump_url VARCHAR(255) NOT NULL,
            posted_at DATETIME NOT NULL,
            cached_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY discord_message_id (discord_message_id),
            KEY discord_author_id (discord_author_id),
            KEY discord_channel_id (discord_channel_id),
            KEY posted_at (posted_at),
            KEY deleted_at (deleted_at),
            KEY message_type (message_type)
        ) {$charset};");

        if (!get_option('jas_sp_bot_token')) {
            update_option('jas_sp_bot_token', wp_generate_password(48, false, false), false);
        }
        if (get_option('jas_sp_require_login', null) === null) {
            update_option('jas_sp_require_login', 1, false);
        }

        $wpdb->query("UPDATE {$profiles} SET total_points = points WHERE total_points = 0 AND points <> 0");
        $wpdb->query("UPDATE {$profiles} SET lifetime_points = points WHERE lifetime_points = 0 AND points > 0");
        update_option('jas_sp_db_version', self::DB_VERSION, false);
    }

    public static function create_pages()
    {
        foreach (self::pages_config() as $option => $page) {
            self::create_page($option, $page);
        }
    }

    public static function pages_config()
    {
        return array(
            'jas_sp_login_page_id' => array(
                'slug' => 'community-login',
                'title' => 'Community Login',
                'content' => '[jas_discord_login]',
                'shortcode' => '[jas_discord_login]',
                'access' => 'public',
            ),
            'jas_sp_profile_page_id' => array(
                'slug' => 'server-profile',
                'title' => 'Server Profile',
                'content' => '[jas_server_profile]',
                'shortcode' => '[jas_server_profile]',
                'access' => 'member',
            ),
            'jas_sp_dashboard_page_id' => array(
                'slug' => 'server-dashboard',
                'title' => 'Server Dashboard',
                'content' => '[jas_server_dashboard]',
                'shortcode' => '[jas_server_dashboard]',
                'access' => 'admin',
            ),
        );
    }

    public static function create_page($option, $page = null)
    {
        $pages = self::pages_config();
        $page = $page ?: ($pages[$option] ?? null);
        if (!$page) {
            return 0;
        }

        $existing_id = intval(get_option($option, 0));
        if ($existing_id && get_post($existing_id)) {
            return $existing_id;
        }

        $existing = get_page_by_path($page['slug']);
        if ($existing) {
            update_option($option, $existing->ID, false);
            return $existing->ID;
        }

        $page_id = wp_insert_post(array(
            'post_title' => $page['title'],
            'post_name' => $page['slug'],
            'post_content' => $page['content'],
            'post_status' => 'publish',
            'post_type' => 'page',
            'comment_status' => 'closed',
            'ping_status' => 'closed',
        ));

        if (!is_wp_error($page_id)) {
            update_option($option, $page_id, false);
            return intval($page_id);
        }

        return 0;
    }

    public static function delete_page($option)
    {
        $page_id = intval(get_option($option, 0));
        if ($page_id && get_post($page_id)) {
            wp_delete_post($page_id, true);
        }
        delete_option($option);
    }
}
