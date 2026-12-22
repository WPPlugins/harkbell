<?php
/**
 * Plugin Name:       Harkbell
 * Plugin URI:        https://harkbell.com/integrations/wordpress
 * Description:       Puts your Harkbell AI front desk on your site, so visitors can talk to it instead of filling out a form.
 * Version:           1.0.3
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Harkbell
 * Author URI:        https://harkbell.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       harkbell
 *
 * @package Harkbell
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'HARKBELL_VERSION', '1.0.3' );
define( 'HARKBELL_PLUGIN_FILE', __FILE__ );
define( 'HARKBELL_OPTION', 'harkbell_settings' );
// The settings page's menu slug doubles as its option group, so the page,
// settings_fields() and register_setting() cannot drift apart.
define( 'HARKBELL_SETTINGS_PAGE', 'harkbell' );
define( 'HARKBELL_CHECK_TRANSIENT', 'harkbell_connection_check' );
define( 'HARKBELL_SCRIPT_HANDLE', 'harkbell-widget' );

// Both origins can be overridden in wp-config.php to point a test site at
// another Harkbell deployment. They are constants rather than settings so a
// site owner can never be talked into sending visitors somewhere else, and so
// the shipped code names no development host.
if ( ! defined( 'HARKBELL_WIDGET_ORIGIN' ) ) {
	define( 'HARKBELL_WIDGET_ORIGIN', 'https://harkbell.com' );
}
if ( ! defined( 'HARKBELL_VOICE_ORIGIN' ) ) {
	define( 'HARKBELL_VOICE_ORIGIN', 'https://voice.harkbell.com' );
}

require_once __DIR__ . '/includes/token.php';
require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/targeting.php';
require_once __DIR__ . '/includes/frontend.php';
require_once __DIR__ . '/includes/connection.php';
require_once __DIR__ . '/includes/admin.php';
require_once __DIR__ . '/includes/privacy.php';

// Every hook is registered here and nowhere else, so this list is the whole
// of what the plugin does to a site. The include files only define functions.
add_action( 'init', 'harkbell_register_setting' );
add_action( 'admin_init', 'harkbell_register_settings_fields' );
add_action( 'admin_init', 'harkbell_add_privacy_policy_content' );
add_action( 'admin_menu', 'harkbell_add_settings_page' );
add_filter( 'plugin_action_links_' . plugin_basename( HARKBELL_PLUGIN_FILE ), 'harkbell_plugin_action_links' );
add_action( 'wp_enqueue_scripts', 'harkbell_enqueue_widget' );
add_filter( 'script_loader_tag', 'harkbell_script_loader_tag', 10, 2 );
add_action( 'admin_post_harkbell_check_connection', 'harkbell_admin_post_check_connection' );
add_action( 'add_option_' . HARKBELL_OPTION, 'harkbell_on_settings_added', 10, 2 );
add_action( 'update_option_' . HARKBELL_OPTION, 'harkbell_on_settings_updated', 10, 2 );
