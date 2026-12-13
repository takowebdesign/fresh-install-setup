<?php
/**
 * Plugin Name:       Fresh Install Setup
 * Plugin URI:        https://github.com/takowebdesign/fresh-install-setup
 * Description:       Removes the default demo content from a fresh WordPress install and installs your standard theme and plugin stack.
 * Version:           0.6.1
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Tako Web Design
 * Author URI:        https://takowebdesign.fi/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fresh-install-setup
 * Domain Path:       /languages
 * Update URI:        https://github.com/takowebdesign/fresh-install-setup
 *
 * @package FreshInstallSetup
 */

defined( 'ABSPATH' ) || exit;

define( 'FRESH_SETUP_VERSION', '0.6.1' );
define( 'FRESH_SETUP_FILE', __FILE__ );
define( 'FRESH_SETUP_DIR', plugin_dir_path( __FILE__ ) );

require_once FRESH_SETUP_DIR . 'includes/class-fresh-setup-packages.php';
require_once FRESH_SETUP_DIR . 'includes/class-fresh-setup-installer.php';
require_once FRESH_SETUP_DIR . 'includes/class-fresh-setup-cleanup.php';
require_once FRESH_SETUP_DIR . 'includes/class-fresh-setup-settings.php';
require_once FRESH_SETUP_DIR . 'includes/class-fresh-setup-ajax.php';
require_once FRESH_SETUP_DIR . 'includes/class-fresh-setup-admin.php';
require_once FRESH_SETUP_DIR . 'includes/class-fresh-setup-updater.php';

add_action( 'plugins_loaded', array( 'Fresh_Setup_Admin', 'init' ) );
add_action( 'plugins_loaded', array( 'Fresh_Setup_Ajax', 'init' ) );
add_action( 'plugins_loaded', array( 'Fresh_Setup_Updater', 'init' ) );
