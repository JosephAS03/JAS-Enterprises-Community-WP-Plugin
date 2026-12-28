<?php
/**
 * Plugin Name: JAS Server Profiles
 * Description: Manage community server profiles, points, Discord role bundles, selectable roles, inherited role automation, and bot sync endpoints.
 * Version: 1.2.1
 * Author: JAS Enterprises
 * Requires PHP: 7.4
 * Requires at least: 5.8
 * Update URI: https://github.com/JosephAS03/JAS-Enterprises-Community-WP-Plugin
 * Text Domain: jas-server-profiles
 */

if (!defined('ABSPATH')) {
    exit;
}

define('JAS_SP_VERSION', '1.2.1');
define('JAS_SP_FILE', __FILE__);
define('JAS_SP_DIR', plugin_dir_path(__FILE__));
define('JAS_SP_URL', plugin_dir_url(__FILE__));

require_once JAS_SP_DIR . 'includes/class-jas-sp-activator.php';
require_once JAS_SP_DIR . 'includes/class-jas-sp-admin.php';
require_once JAS_SP_DIR . 'includes/class-jas-sp-auth.php';
require_once JAS_SP_DIR . 'includes/class-jas-sp-points.php';
require_once JAS_SP_DIR . 'includes/class-jas-sp-rest.php';
require_once JAS_SP_DIR . 'includes/class-jas-sp-shortcodes.php';
require_once JAS_SP_DIR . 'includes/class-jas-sp-updates.php';

JAS_SP_Updates::init();

register_activation_hook(__FILE__, array('JAS_SP_Activator', 'activate'));

add_action('plugins_loaded', function () {
    JAS_SP_Activator::maybe_upgrade();
    add_action('init', array('JAS_SP_Activator', 'create_pages'));
    JAS_SP_Auth::init();
    JAS_SP_Admin::init();
    JAS_SP_REST::init();
    JAS_SP_Shortcodes::init();
});
