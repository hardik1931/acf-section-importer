<?php
/**
 * Admin menu, screens, assets and settings.
 *
 * @package ACFSI
 */

namespace ACFSI;

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI.
 */
class Admin {

	const SLUG = 'acfsi';

	/** @var string[] Hook suffixes of our screens. */
	private $hooks = array();

	/** @var string[] Screen hooks of Layout Usage and Find & Replace. */
	private $tool_hooks = array();

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ACFSI_FILE ), array( $this, 'action_links' ) );
		add_filter(
			'option_page_capability_acfsi_settings',
			static function () {
				return Plugin::admin_cap();
			}
		);
	}

	/**
	 * Menu + sub pages.
	 */
	public function menu() {
		$data  = Plugin::data_cap();
		$admin = Plugin::admin_cap();

		$this->hooks[] = add_menu_page(
			__( 'Layout Importer', 'flexible-content-layout-importer-for-acf' ),
			__( 'Layout Importer', 'flexible-content-layout-importer-for-acf' ),
			$data,
			self::SLUG,
			array( $this, 'page_import' ),
			'dashicons-database-import',
			81
		);
		$pages = array(
			array( self::SLUG, __( 'Import Data', 'flexible-content-layout-importer-for-acf' ), $data, 'page_import' ),
			array( self::SLUG . '-layout', __( 'Import Layout', 'flexible-content-layout-importer-for-acf' ), $admin, 'page_layout' ),
			array( self::SLUG . '-bulk', __( 'Bulk Apply', 'flexible-content-layout-importer-for-acf' ), $data, 'page_bulk' ),
			array( self::SLUG . '-tools', __( 'Tools', 'flexible-content-layout-importer-for-acf' ), $data, 'page_tools' ),
			array( self::SLUG . '-usage', __( 'Layout Usage', 'flexible-content-layout-importer-for-acf' ), $data, 'page_usage' ),
			array( self::SLUG . '-replace', __( 'Find & Replace', 'flexible-content-layout-importer-for-acf' ), $data, 'page_replace' ),
			array( self::SLUG . '-history', __( 'Import History', 'flexible-content-layout-importer-for-acf' ), $data, 'page_history' ),
			array( self::SLUG . '-settings', __( 'Settings', 'flexible-content-layout-importer-for-acf' ), $admin, 'page_settings' ),
		);
		foreach ( $pages as $p ) {
			$hook          = add_submenu_page( self::SLUG, $p[1] . ' ‹ ' . __( 'Layout Importer', 'flexible-content-layout-importer-for-acf' ), $p[1], $p[2], $p[0], array( $this, $p[3] ) );
			$this->hooks[] = $hook;
			if ( in_array( $p[3], array( 'page_usage', 'page_replace' ), true ) ) {
				$this->tool_hooks[] = $hook;
			}
		}
	}

	/**
	 * Enqueue only on our screens.
	 *
	 * @param string $hook Screen hook.
	 */
	public function assets( $hook ) {
		if ( ! in_array( $hook, $this->hooks, true ) ) {
			return;
		}
		wp_enqueue_style( 'acfsi-admin', ACFSI_URL . 'assets/css/admin.css', array(), ACFSI_VERSION );
		wp_enqueue_script( 'acfsi-admin', ACFSI_URL . 'assets/js/admin.js', array(), ACFSI_VERSION, true );
		if ( in_array( $hook, $this->tool_hooks, true ) ) {
			wp_enqueue_script( 'acfsi-layout-tools', ACFSI_URL . 'assets/js/layout-tools.js', array( 'acfsi-admin' ), ACFSI_VERSION, true );
		}

		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt ) {
			if ( 'attachment' !== $pt->name ) {
				$types[] = array(
					'name'  => $pt->name,
					'label' => $pt->labels->name,
				);
			}
		}
		wp_localize_script(
			'acfsi-admin',
			'ACFSI',
			array(
				'ajax'      => admin_url( 'admin-ajax.php' ),
				'adminPost' => admin_url( 'admin-post.php' ),
				'nonce'     => wp_create_nonce( Ajax::NONCE ),
				'dlNonce'   => wp_create_nonce( 'acfsi_download' ),
				'postTypes' => $types,
				'historyUrl' => admin_url( 'admin.php?page=' . self::SLUG . '-history' ),
				'canLayout' => current_user_can( Plugin::admin_cap() ),
				'defaultMode' => Plugin::setting( 'default_mode', 'overwrite' ),
			)
		);
	}

	/**
	 * Settings link on plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Import', 'flexible-content-layout-importer-for-acf' ) . '</a>' );
		return $links;
	}

	/**
	 * Render a view inside the common shell.
	 *
	 * @param string $view  View file name (admin/views/{view}.php).
	 * @param string $title Title.
	 * @param string $intro Intro text.
	 * @param array  $vars  Variables for the view.
	 */
	private function render( $view, $title, $intro, $vars = array() ) {
		$active = $view;
		extract( $vars, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract
		include ACFSI_DIR . 'admin/views/header.php';
		include ACFSI_DIR . 'admin/views/' . $view . '.php';
		echo '</div>'; // .acfsi-wrap.
	}

	/** Import Data wizard. */
	public function page_import() {
		$this->render( 'import', __( 'Import Data', 'flexible-content-layout-importer-for-acf' ), __( 'Fill content from a data JSON file into the Flexible Content sections of a page or post.', 'flexible-content-layout-importer-for-acf' ) );
	}

	/** Import Layout. */
	public function page_layout() {
		$this->render( 'layout', __( 'Import Layout', 'flexible-content-layout-importer-for-acf' ), __( 'Add layout definitions (fields) from a layout JSON to a Flexible Content field. Duplicates are detected and every change is shown before saving.', 'flexible-content-layout-importer-for-acf' ) );
	}

	/** Bulk Apply. */
	public function page_bulk() {
		$this->render( 'bulk', __( 'Bulk Apply', 'flexible-content-layout-importer-for-acf' ), __( 'Import the same data JSON into many pages at once. Sections are matched automatically by layout.', 'flexible-content-layout-importer-for-acf' ) );
	}

	/** Tools. */
	public function page_tools() {
		$this->render( 'tools', __( 'Tools', 'flexible-content-layout-importer-for-acf' ), __( 'Generate sample JSON from your real field groups, validate JSON against a layout and export layout definitions.', 'flexible-content-layout-importer-for-acf' ) );
	}

	/** Layout Usage. */
	public function page_usage() {
		$this->render( 'usage', __( 'Layout Usage', 'flexible-content-layout-importer-for-acf' ), __( 'Find every page, post and custom post type item that uses a layout, with its position on the page.', 'flexible-content-layout-importer-for-acf' ) );
	}

	/** Find & Replace. */
	public function page_replace() {
		$this->render( 'replace', __( 'Find & Replace', 'flexible-content-layout-importer-for-acf' ), __( 'Replace text inside the fields of chosen layouts across the site. A dry run always comes first, and every change can be reverted from History.', 'flexible-content-layout-importer-for-acf' ) );
	}

	/** History. */
	public function page_history() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters; access is checked per entry below.
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		$type  = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '';
		// phpcs:enable
		if ( ! in_array( $type, array( 'data', 'layout', 'replace' ), true ) ) {
			$type = '';
		}

		// Administrators see every entry. Other users only see data imports and
		// replacements for posts they can edit.
		$object_ids = null;
		if ( ! current_user_can( Plugin::admin_cap() ) ) {
			$type       = 'replace' === $type ? 'replace' : ( 'data' === $type ? 'data' : '' );
			$object_ids = array_values(
				array_filter(
					array_unique( array_merge( History::object_ids( 'data' ), History::object_ids( 'replace' ) ) ),
					function ( $id ) {
						return current_user_can( 'edit_post', $id );
					}
				)
			);
		}

		$per  = 20;
		$list = History::query( $paged, $per, $type, $object_ids );
		$this->render(
			'history',
			__( 'Import History', 'flexible-content-layout-importer-for-acf' ),
			__( 'Every import is backed up. Revert restores the field exactly as it was before that import.', 'flexible-content-layout-importer-for-acf' ),
			array(
				'items'     => $list['items'],
				'total'     => $list['total'],
				'paged'     => $paged,
				'per'       => $per,
				'type'      => $type,
				'all_types' => null === $object_ids,
			)
		);
	}

	/** Settings. */
	public function page_settings() {
		$this->render( 'settings', __( 'Settings', 'flexible-content-layout-importer-for-acf' ), '' );
	}

	/**
	 * Settings API.
	 */
	public function register_settings() {
		register_setting(
			'acfsi_settings',
			'acfsi_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => array(
					'history_limit'      => 200,
					'default_mode'       => 'overwrite',
					'delete_on_uninstall' => 0,
				),
			)
		);
	}

	/**
	 * Sanitize settings.
	 *
	 * @param mixed $in Input.
	 * @return array
	 */
	public function sanitize_settings( $in ) {
		$in = is_array( $in ) ? $in : array();
		return array(
			'history_limit'       => isset( $in['history_limit'] ) ? min( 5000, absint( $in['history_limit'] ) ) : 200,
			'default_mode'        => isset( $in['default_mode'] ) && 'fill-empty' === $in['default_mode'] ? 'fill-empty' : 'overwrite',
			'delete_on_uninstall' => empty( $in['delete_on_uninstall'] ) ? 0 : 1,
		);
	}
}
