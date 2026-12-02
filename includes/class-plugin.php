<?php
/**
 * Plugin bootstrap: requirement checks and service wiring.
 *
 * @package ACFSI
 */

namespace ACFSI;

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin class (singleton).
 */
final class Plugin {

	/** @var Plugin|null */
	private static $instance = null;

	/**
	 * Get the instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hook everything up.
	 */
	private function __construct() {
		// Keep DB schema current after updates (activation hook does not run on update).
		add_action( 'admin_init', array( History::class, 'maybe_upgrade' ) );

		// ACF field types are registered on `acf/include_field_types`, so check on `init`.
		add_action( 'init', array( $this, 'boot' ), 20 );
	}

	/**
	 * True when ACF with Flexible Content + Repeater is available.
	 *
	 * @return bool
	 */
	public static function acf_ready() {
		return function_exists( 'acf_get_field' )
			&& function_exists( 'acf_get_field_type' )
			&& acf_get_field_type( 'flexible_content' )
			&& acf_get_field_type( 'repeater' );
	}

	/**
	 * Boot services once ACF is known.
	 */
	public function boot() {
		if ( ! self::acf_ready() ) {
			add_action( 'admin_notices', array( $this, 'missing_acf_notice' ) );
			return;
		}

		if ( is_admin() ) {
			new Admin();
			new Ajax();
			new Replace_Ajax();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'acf-importer', CLI::class );
		}
	}

	/**
	 * Admin notice when ACF Pro is missing.
	 */
	public function missing_acf_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Flexible Content Layout Importer for ACF', 'flexible-content-layout-importer-for-acf' ) . ':</strong> '
			. esc_html__( 'requires Advanced Custom Fields PRO (Flexible Content and Repeater fields). Please install and activate ACF PRO.', 'flexible-content-layout-importer-for-acf' )
			. '</p></div>';
	}

	/**
	 * Capability required for content (data) imports.
	 *
	 * @return string
	 */
	public static function data_cap() {
		return 'edit_posts';
	}

	/**
	 * Capability required for changing field definitions and settings.
	 *
	 * @return string
	 */
	public static function admin_cap() {
		$cap = function_exists( 'acf_get_setting' ) ? acf_get_setting( 'capability' ) : '';
		return $cap ? $cap : 'manage_options';
	}

	/**
	 * Read a plugin option with default.
	 *
	 * @param string $key Option key inside acfsi_settings.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	public static function setting( $key, $default = null ) {
		$opts = get_option( 'acfsi_settings', array() );
		return isset( $opts[ $key ] ) ? $opts[ $key ] : $default;
	}
}
