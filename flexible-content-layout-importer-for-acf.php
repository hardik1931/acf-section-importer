<?php
/**
 * Plugin Name:       Flexible Content Layout Importer for ACF
 * Plugin URI:        https://github.com/hardik1931/acf-section-importer
 * Description:       Import section content (data JSON) into ACF Flexible Content rows, and import layout definitions (layout JSON) into Flexible Content fields — with preview, backups and one-click revert.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Hardik Galiya
 * Author URI:        https://profiles.wordpress.org/hardik2104/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       flexible-content-layout-importer-for-acf
 *
 * @package ACFSI
 */

namespace ACFSI;

defined( 'ABSPATH' ) || exit;

define( 'ACFSI_VERSION', '1.0.0' );
define( 'ACFSI_FILE', __FILE__ );
define( 'ACFSI_DIR', plugin_dir_path( __FILE__ ) );
define( 'ACFSI_URL', plugin_dir_url( __FILE__ ) );

/**
 * PSR-4-like autoloader: ACFSI\Data_Importer -> includes/class-data-importer.php
 */
spl_autoload_register(
	static function ( $class ) {
		if ( 0 !== strpos( $class, __NAMESPACE__ . '\\' ) ) {
			return;
		}
		$name = substr( $class, strlen( __NAMESPACE__ ) + 1 );
		$file = ACFSI_DIR . 'includes/class-' . strtolower( str_replace( '_', '-', $name ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

register_activation_hook( __FILE__, array( History::class, 'install' ) );

add_action( 'plugins_loaded', array( Plugin::class, 'instance' ) );
