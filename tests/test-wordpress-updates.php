<?php

define('ABSPATH', __DIR__);
define('JAS_SP_FILE', 'jas-server-profiles.php');
define('HOUR_IN_SECONDS', 3600);
define('MINUTE_IN_SECONDS', 60);

require __DIR__ . '/../includes/class-jas-sp-updates.php';

function wp_safe_remote_get($url, $args)
{
    global $mock_release, $request_count;
    ++$request_count;
    check_value('https://api.github.com/repos/JosephAS03/JAS-Enterprises-Community-WP-Plugin/releases/latest', $url);
    check_value(0, $args['redirection']);
    return array('code' => 200, 'body' => json_encode($mock_release));
}

function get_site_transient($key) { return $GLOBALS['cache'][$key] ?? false; }
function set_site_transient($key, $value, $expires) { $GLOBALS['cache'][$key] = $value; }
function delete_site_transient($key) { unset($GLOBALS['cache'][$key]); }
function current_user_can($cap) { return $cap === 'update_plugins' && $GLOBALS['can_update_plugins']; }
function is_multisite() { return $GLOBALS['multisite']; }
function is_network_admin() { return $GLOBALS['network_admin']; }
function admin_url($path) { return '/wp-admin/' . $path; }
function wp_nonce_url($url, $action) { return $url . '&amp;_wpnonce=test-' . $action; }
function esc_html__($message, $domain) { return $message; }
function wp_update_plugins() {
    check_value(false, get_site_transient(JAS_SP_Updates::CACHE_KEY));
    check_value(false, get_site_transient('update_plugins'));
    $plugin = plugin_basename(JAS_SP_FILE);
    $offer = JAS_SP_Updates::check(false, array(), $plugin);
    set_site_transient('update_plugins', (object) array('response' => array($plugin => (object) $offer)), 0);
}
function plugin_basename($file) { return 'jas-server-profiles/' . $file; }
function is_wp_error($response) { return false; }
function wp_remote_retrieve_body($response) { return $response['body']; }
function wp_remote_retrieve_response_code($response) { return $response['code']; }
function esc_url($url) { return $url; }

function check_value($expected, $actual)
{
    if ($actual !== $expected) {
        fwrite(STDERR, 'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . PHP_EOL);
        exit(1);
    }
}

$request_count = 0;
$plugin = plugin_basename(JAS_SP_FILE);
$package = 'https://github.com/JosephAS03/JAS-Enterprises-Community-WP-Plugin/releases/download/v1.2.0/jas-server-profiles.zip';
$valid_release = array(
    'tag_name' => 'v1.2.0',
    'draft' => false,
    'prerelease' => false,
    'assets' => array(array('name' => 'jas-server-profiles.zip', 'state' => 'uploaded', 'browser_download_url' => $package)),
);

$mock_release = $valid_release;
check_value(false, JAS_SP_Updates::check(false, array(), 'other/plugin.php'));
check_value(0, $request_count);
$offer = JAS_SP_Updates::check(false, array(), $plugin);
check_value('1.2.0', $offer['version']);
check_value($package, $offer['package']);
check_value(true, $offer['autoupdate']);
check_value($package, JAS_SP_Updates::details(false, 'plugin_information', (object) array('slug' => 'jas-server-profiles'))->download_link);
check_value(1, $request_count);

$old_release = array_replace($valid_release, array('tag_name' => 'v1.1.0'));
$old_release['assets'][0]['browser_download_url'] = str_replace('v1.2.0', 'v1.1.0', $package);
$cache = array();
$mock_release = $old_release;
check_value('1.1.0', JAS_SP_Updates::check(false, array(), $plugin)['version']);
set_site_transient('update_plugins', (object) array('no_update' => array($plugin => true)), 0);
$mock_release = $valid_release;
$can_update_plugins = false;
$multisite = false;
$network_admin = false;
$_GET['force-check'] = '1';
JAS_SP_Updates::clear_on_core_refresh();
check_value('1.1.0', JAS_SP_Updates::check(false, array(), $plugin)['version']);
check_value(array(), JAS_SP_Updates::action_links(array()));
$can_update_plugins = true;
JAS_SP_Updates::clear_on_core_refresh();
check_value('1.2.0', get_site_transient('update_plugins')->response[$plugin]->version);
check_value(3, $request_count);
$links = JAS_SP_Updates::action_links(array());
check_value(true, strpos($links['jas_sp_check_updates'], '_wpnonce=test-jas_sp_check_updates') !== false);
$multisite = true;
check_value(array(), JAS_SP_Updates::action_links(array()));
$network_admin = true;
check_value($links, JAS_SP_Updates::action_links(array()));

define('JAS_SP_AUTO_UPDATES', false);
check_value(false, JAS_SP_Updates::check(false, array(), $plugin)['autoupdate']);

foreach (array(
    array('draft' => true),
    array('prerelease' => true),
    array('tag_name' => 'v1.2.0-rc.1'),
    array('assets' => array()),
    array('assets' => array(array('name' => 'jas-server-profiles.zip', 'state' => 'uploaded', 'browser_download_url' => 'https://example.com/jas-server-profiles.zip'))),
) as $invalid) {
    $cache = array();
    $mock_release = array_replace($valid_release, $invalid);
    check_value(false, JAS_SP_Updates::check(false, array(), $plugin));
}
echo 'WordPress release updater tests passed.' . PHP_EOL;
