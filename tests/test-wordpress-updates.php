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
