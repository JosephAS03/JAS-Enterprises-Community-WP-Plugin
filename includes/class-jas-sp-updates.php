<?php

if (!defined('ABSPATH')) {
    exit;
}

class JAS_SP_Updates
{
    const REPOSITORY = 'JosephAS03/JAS-Enterprises-Community-WP-Plugin';
    const ASSET = 'jas-server-profiles.zip';
    const CACHE_KEY = 'jas_sp_github_release_v1';
    const CHECK_ACTION = 'jas_sp_check_updates';

    public static function init()
    {
        add_filter('update_plugins_github.com', array(__CLASS__, 'check'), 10, 3);
        add_filter('plugins_api', array(__CLASS__, 'details'), 10, 3);

        $plugin_file = plugin_basename(JAS_SP_FILE);
        add_filter('plugin_action_links_' . $plugin_file, array(__CLASS__, 'action_links'));
        add_filter('network_admin_plugin_action_links_' . $plugin_file, array(__CLASS__, 'action_links'));
        add_action('admin_post_' . self::CHECK_ACTION, array(__CLASS__, 'refresh'));
        add_action('load-update-core.php', array(__CLASS__, 'clear_on_core_refresh'), 1);
        add_action('admin_notices', array(__CLASS__, 'refresh_notice'));
        add_action('network_admin_notices', array(__CLASS__, 'refresh_notice'));
    }

    public static function action_links($links)
    {
        if (!current_user_can('update_plugins') || (is_multisite() && !is_network_admin())) {
            return $links;
        }

        $url = wp_nonce_url(admin_url('admin-post.php?action=' . self::CHECK_ACTION), self::CHECK_ACTION);
        $links['jas_sp_check_updates'] = '<a href="' . esc_url($url) . '">' . esc_html__('Check for updates', 'jas-server-profiles') . '</a>';
        return $links;
    }

    public static function clear_on_core_refresh()
    {
        if (isset($_GET['force-check']) && $_GET['force-check'] === '1' && current_user_can('update_plugins')) {
            self::refresh_update_cache();
        }
    }

    public static function refresh()
    {
        if (!current_user_can('update_plugins')) {
            wp_die(esc_html__('You do not have permission to update plugins.', 'jas-server-profiles'), '', array('response' => 403));
        }
        check_admin_referer(self::CHECK_ACTION);

        self::refresh_update_cache();
        $url = is_multisite() ? network_admin_url('plugins.php') : admin_url('plugins.php');
        wp_safe_redirect(add_query_arg(self::CHECK_ACTION, '1', $url));
        exit;
    }

    private static function refresh_update_cache()
    {
        delete_site_transient(self::CACHE_KEY);
        delete_site_transient('update_plugins');
        wp_update_plugins();
    }

    public static function refresh_notice()
    {
        $screen = get_current_screen();
        if (!$screen || $screen->base !== 'plugins' || empty($_GET[self::CHECK_ACTION]) || !current_user_can('update_plugins')) {
            return;
        }

        $plugin_file = plugin_basename(JAS_SP_FILE);
        $updates = get_site_transient('update_plugins');
        $release = get_site_transient(self::CACHE_KEY);
        $error = empty($release) || (!isset($updates->response[$plugin_file]) && !isset($updates->no_update[$plugin_file]));

        if ($error) {
            $message = __('JAS Server Profiles could not check for updates. Try again later or install the latest GitHub release manually.', 'jas-server-profiles');
        } elseif (isset($updates->response[$plugin_file])) {
            $message = __('An update is available for JAS Server Profiles. Select Update now in the plugin row.', 'jas-server-profiles');
        } else {
            $message = __('JAS Server Profiles is up to date.', 'jas-server-profiles');
        }

        printf('<div class="notice %s is-dismissible"><p>%s</p></div>', $error ? 'notice-warning' : 'notice-success', esc_html($message));
    }

    public static function check($update, $plugin_data, $plugin_file)
    {
        if ($plugin_file !== plugin_basename(JAS_SP_FILE)) {
            return $update;
        }

        $release = self::latest_release();
        if (!$release) {
            return $update;
        }

        return array(
            'slug' => 'jas-server-profiles',
            'version' => $release['version'],
            'url' => $release['url'],
            'package' => $release['package'],
            'requires' => '5.8',
            'requires_php' => '7.4',
            'autoupdate' => !defined('JAS_SP_AUTO_UPDATES') || JAS_SP_AUTO_UPDATES,
        );
    }

    public static function details($result, $action, $args)
    {
        if ($action !== 'plugin_information' || ($args->slug ?? '') !== 'jas-server-profiles') {
            return $result;
        }

        $release = self::latest_release();
        if (!$release) {
            return $result;
        }

        return (object) array(
            'name' => 'JAS Server Profiles',
            'slug' => 'jas-server-profiles',
            'version' => $release['version'],
            'requires' => '5.8',
            'requires_php' => '7.4',
            'homepage' => $release['url'],
            'download_link' => $release['package'],
            'sections' => array('changelog' => '<p><a href="' . esc_url($release['url']) . '">GitHub release notes</a></p>'),
        );
    }

    private static function latest_release()
    {
        $cached = get_site_transient(self::CACHE_KEY);
        if (is_array($cached)) {
            return $cached;
        }

        $response = wp_safe_remote_get('https://api.github.com/repos/' . self::REPOSITORY . '/releases/latest', array(
            'timeout' => 8,
            'redirection' => 0,
            'limit_response_size' => 256 * 1024,
            'headers' => array('Accept' => 'application/vnd.github+json'),
        ));
        $release = array();
        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
            $release = self::parse_release(json_decode(wp_remote_retrieve_body($response), true));
        }

        set_site_transient(self::CACHE_KEY, $release, $release ? HOUR_IN_SECONDS : 10 * MINUTE_IN_SECONDS);
        return $release;
    }

    private static function parse_release($data)
    {
        $tag = $data['tag_name'] ?? '';
        if (!is_string($tag) || !preg_match('/\Av(\d+\.\d+\.\d+)\z/', $tag, $matches)
            || ($data['draft'] ?? true) !== false || ($data['prerelease'] ?? true) !== false) {
            return array();
        }

        $root = 'https://github.com/' . self::REPOSITORY . '/releases';
        $package = $root . '/download/' . $tag . '/' . self::ASSET;
        foreach ((array) ($data['assets'] ?? array()) as $asset) {
            if (($asset['name'] ?? '') === self::ASSET && ($asset['state'] ?? '') === 'uploaded'
                && ($asset['browser_download_url'] ?? '') === $package) {
                return array('version' => $matches[1], 'url' => $root . '/tag/' . $tag, 'package' => $package);
            }
        }
        return array();
    }
}
