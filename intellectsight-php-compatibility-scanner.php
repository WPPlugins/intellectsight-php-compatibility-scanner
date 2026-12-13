<?php
/**
 * Plugin Name: IntellectSight PHP Compatibility Scanner
 * Description: Find out which plugins and themes will break before your host upgrades PHP. Scans for removed functions, removed syntax and deprecated code for PHP 7.4 up to 8.5, in small batches so even big sites do not time out. Runs entirely on your own server.
 * Version: 1.0.1
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author: IntellectSight
 * Author URI: https://intellectsight.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: intellectsight-php-compatibility-scanner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ISPCS_VERSION', '1.0.1' );
define( 'ISPCS_FILE', __FILE__ );
define( 'ISPCS_PATH', plugin_dir_path( __FILE__ ) );

require_once ISPCS_PATH . 'includes/class-ispcs-rules.php';
require_once ISPCS_PATH . 'includes/class-ispcs-scanner.php';
require_once ISPCS_PATH . 'includes/class-ispcs-admin.php';

if ( is_admin() ) {
	new ISPCS_Admin();
}
