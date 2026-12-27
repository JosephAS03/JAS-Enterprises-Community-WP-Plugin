<?php

if (!defined('ABSPATH')) {
    exit;
}

class JAS_SP_Updates
{
    const REPOSITORY = 'JosephAS03/JAS-Enterprises-Community-WP-Plugin';
    const ASSET = 'jas-server-profiles.zip';

    public static function init()
    {
        add_filter('update_plugins_github.com', array(__CLASS__, 'check'), 10, 3);
        add_filter('plugins_api', array(__CLASS__, 'details'), 10, 3);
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
        $cache_key = 'jas_sp_github_release_v1';
        $cached = get_site_transient($cache_key);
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

        set_site_transient($cache_key, $release, $release ? HOUR_IN_SECONDS : 10 * MINUTE_IN_SECONDS);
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
