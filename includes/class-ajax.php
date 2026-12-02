<?php
/**
 * AJAX controller. Every action: nonce + capability check + sanitized input.
 *
 * @package ACFSI
 */

namespace ACFSI;

defined( 'ABSPATH' ) || exit;

/**
 * AJAX endpoints.
 */
class Ajax {

	const NONCE = 'acfsi_ajax';

	/**
	 * Register endpoints.
	 */
	public function __construct() {
		$actions = array(
			'parse_data'   => 'parse_data',
			'search_posts' => 'search_posts',
			'post_fields'  => 'post_fields',
			'preview'      => 'preview',
			'apply'        => 'apply',
			'revert'       => 'revert',
			'fc_fields'    => 'fc_fields',
			'layout_parse' => 'layout_parse',
			'layout_plan'  => 'layout_plan',
			'layout_apply' => 'layout_apply',
			'validate'     => 'validate',
			'bulk'         => 'bulk',
		);
		foreach ( $actions as $action => $method ) {
			add_action( 'wp_ajax_acfsi_' . $action, array( $this, $method ) );
		}
		add_action( 'admin_post_acfsi_sample', array( $this, 'download_sample' ) );
		add_action( 'admin_post_acfsi_export_layout', array( $this, 'download_layout' ) );
	}

	/* ---------------------------------------------------------------------
	 * Guards / input
	 * ------------------------------------------------------------------- */

	/**
	 * Verify nonce + capability or die with JSON error.
	 *
	 * @param string $cap Capability.
	 */
	private function guard( $cap ) {
		if ( ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed. Reload the page and try again.', 'flexible-content-layout-importer-for-acf' ) ), 403 );
		}
		if ( ! current_user_can( $cap ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'flexible-content-layout-importer-for-acf' ) ), 403 );
		}
	}

	/**
	 * Raw JSON text from the request (not sanitized as text: it is parsed and every value is sanitized per field type).
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private function json_input( $key = 'json' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked in guard(); JSON validated and sanitized downstream.
		return isset( $_POST[ $key ] ) ? (string) wp_unslash( $_POST[ $key ] ) : '';
	}

	/**
	 * Decoded structured input (mapping, decisions...).
	 *
	 * @param string $key Key.
	 * @return array
	 */
	private function array_input( $key ) {
		$raw  = $this->json_input( $key );
		$data = json_decode( $raw, true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * @param string $key Key.
	 * @return string
	 */
	private function text( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	/**
	 * @param string $key Key.
	 * @return int
	 */
	private function int( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		return isset( $_POST[ $key ] ) ? absint( $_POST[ $key ] ) : 0;
	}

	/**
	 * Parse data JSON or send an error response.
	 *
	 * @return array Parsed.
	 */
	private function parsed_data_or_fail() {
		$parsed = Data_Importer::parse( $this->json_input() );
		if ( ! $parsed['ok'] ) {
			wp_send_json_error(
				array(
					'message' => __( 'The JSON is not valid.', 'flexible-content-layout-importer-for-acf' ),
					'errors'  => $parsed['errors'],
				)
			);
		}
		return $parsed;
	}

	/* ---------------------------------------------------------------------
	 * Data import wizard
	 * ------------------------------------------------------------------- */

	/** Step 1: validate JSON. */
	public function parse_data() {
		$this->guard( Plugin::data_cap() );
		$parsed = Data_Importer::parse( $this->json_input() );
		$list   = array();
		foreach ( $parsed['sections'] as $i => $s ) {
			$list[] = array(
				'index'  => $i,
				'layout' => $s['layout'],
				'fields' => array_keys( $s['fields'] ),
			);
		}
		wp_send_json_success(
			array(
				'ok'       => $parsed['ok'],
				'errors'   => $parsed['errors'],
				'warnings' => $parsed['warnings'],
				'sections' => $list,
			)
		);
	}

	/** Step 2: AJAX post search. */
	public function search_posts() {
		$this->guard( Plugin::data_cap() );
		$q     = $this->text( 'q' );
		$type  = sanitize_key( $this->text( 'post_type' ) );
		$types = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
		if ( $type && ! in_array( $type, $types, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid post type.', 'flexible-content-layout-importer-for-acf' ) ) );
		}
		$args = array(
			'post_type'        => $type ? $type : $types,
			'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page'   => 20,
			'orderby'          => 'modified',
			'order'            => 'DESC',
			'no_found_rows'    => true,
			'suppress_filters' => false,
		);
		if ( is_numeric( $q ) ) {
			$args['post__in'] = array( absint( $q ) );
		} elseif ( '' !== $q ) {
			$args['s'] = $q;
		}
		$items = array();
		foreach ( get_posts( $args ) as $p ) {
			if ( ! current_user_can( 'edit_post', $p->ID ) ) {
				continue;
			}
			$pto     = get_post_type_object( $p->post_type );
			$items[] = array(
				'id'        => $p->ID,
				'title'     => get_the_title( $p ) ? get_the_title( $p ) : __( '(no title)', 'flexible-content-layout-importer-for-acf' ),
				'type'      => $p->post_type,
				'typeLabel' => $pto ? $pto->labels->singular_name : $p->post_type,
				'status'    => $p->post_status,
				'edit'      => get_edit_post_link( $p->ID, 'raw' ),
			);
		}
		wp_send_json_success( array( 'items' => $items ) );
	}

	/** Step 3: Flexible Content fields + existing rows for a post. */
	public function post_fields() {
		$this->guard( Plugin::data_cap() );
		$post_id = $this->int( 'post_id' );
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot edit this post.', 'flexible-content-layout-importer-for-acf' ) ) );
		}
		$attached = Schema::post_flexible_fields( $post_id );
		$fallback = false;
		$fields   = $attached;
		if ( ! $fields ) {
			$fields   = Schema::all_flexible_fields();
			$fallback = true;
		}
		$out = array();
		foreach ( $fields as $fc ) {
			$info         = Schema::describe_flexible_field( $fc );
			$info['rows'] = Schema::rows_summary( $post_id, $fc );
			$out[]        = $info;
		}
		wp_send_json_success(
			array(
				'fields'   => $out,
				'fallback' => $fallback,
			)
		);
	}

	/**
	 * Shared preview/apply.
	 *
	 * @param bool $force_dry Always dry.
	 */
	private function run( $force_dry ) {
		$this->guard( Plugin::data_cap() );
		$parsed  = $this->parsed_data_or_fail();
		$post_id = $this->int( 'post_id' );
		$fc_key  = $this->text( 'fc_key' );
		$mode    = 'fill-empty' === $this->text( 'mode' ) ? 'fill-empty' : 'overwrite';
		$dry     = $force_dry || '1' === $this->text( 'dry_run' );
		$mapping = Data_Importer::sanitize_mapping( $this->array_input( 'mapping' ), count( $parsed['sections'] ) );
		$report  = Data_Importer::run( $post_id, $fc_key, $parsed['sections'], $mapping, $mode, $dry );
		if ( is_wp_error( $report ) ) {
			wp_send_json_error( array( 'message' => $report->get_error_message() ) );
		}
		wp_send_json_success( $report );
	}

	/** Step 4: preview. */
	public function preview() {
		$this->run( true );
	}

	/** Step 4: apply (or dry run). */
	public function apply() {
		$this->run( false );
	}

	/** History: revert. */
	public function revert() {
		$this->guard( Plugin::data_cap() );
		$res = History::revert( $this->int( 'id' ), '1' === $this->text( 'force' ) );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error(
				array(
					'message' => $res->get_error_message(),
					'code'    => $res->get_error_code(),
				)
			);
		}
		wp_send_json_success( $res );
	}

	/* ---------------------------------------------------------------------
	 * Shared lists
	 * ------------------------------------------------------------------- */

	/** All Flexible Content fields (layout import, tools, bulk). */
	public function fc_fields() {
		$this->guard( Plugin::data_cap() );
		$out = array();
		foreach ( Schema::all_flexible_fields() as $fc ) {
			$out[] = Schema::describe_flexible_field( $fc );
		}
		wp_send_json_success( array( 'fields' => $out ) );
	}

	/* ---------------------------------------------------------------------
	 * Layout import
	 * ------------------------------------------------------------------- */

	/** Parse layout JSON. */
	public function layout_parse() {
		$this->guard( Plugin::admin_cap() );
		$parsed = Layout_Importer::parse( $this->json_input() );
		$list   = array();
		foreach ( $parsed['layouts'] as $l ) {
			$list[] = array(
				'name'   => $l['name'],
				'label'  => $l['label'],
				'fields' => count( $l['sub_fields'] ),
			);
		}
		wp_send_json_success(
			array(
				'ok'       => $parsed['ok'],
				'errors'   => $parsed['errors'],
				'warnings' => $parsed['warnings'],
				'layouts'  => $list,
			)
		);
	}

	/**
	 * Load importer for request or fail.
	 *
	 * @return array { importer, layouts, decisions }
	 */
	private function layout_context() {
		$this->guard( Plugin::admin_cap() );
		$parsed = Layout_Importer::parse( $this->json_input() );
		if ( ! $parsed['ok'] ) {
			wp_send_json_error(
				array(
					'message' => __( 'The layout JSON is not valid.', 'flexible-content-layout-importer-for-acf' ),
					'errors'  => $parsed['errors'],
				)
			);
		}
		$fc = Schema::get_flexible_field( $this->text( 'fc_key' ) );
		if ( ! $fc ) {
			wp_send_json_error( array( 'message' => __( 'Select a Flexible Content field.', 'flexible-content-layout-importer-for-acf' ) ) );
		}
		foreach ( Schema::all_flexible_fields() as $f ) {
			if ( $f['key'] === $fc['key'] ) {
				$fc['group_title'] = $f['group_title'];
			}
		}
		return array(
			'importer'  => new Layout_Importer( $fc ),
			'layouts'   => $parsed['layouts'],
			'decisions' => $this->array_input( 'decisions' ),
			'fc'        => $fc,
		);
	}

	/** Duplicate check + change list. */
	public function layout_plan() {
		$ctx  = $this->layout_context();
		$plan = $ctx['importer']->plan( $ctx['layouts'], $ctx['decisions'] );
		foreach ( $plan['layouts'] as &$l ) {
			unset( $l['ops'], $l['new_layout'] ); // Not needed client side.
		}
		$plan['editable'] = ! empty( $ctx['fc']['ID'] );
		wp_send_json_success( $plan );
	}

	/** Apply layout import. */
	public function layout_apply() {
		$ctx    = $this->layout_context();
		$report = $ctx['importer']->apply( $ctx['layouts'], $ctx['decisions'] );
		if ( is_wp_error( $report ) ) {
			wp_send_json_error( array( 'message' => $report->get_error_message() ) );
		}
		wp_send_json_success( $report );
	}

	/* ---------------------------------------------------------------------
	 * Tools + bulk
	 * ------------------------------------------------------------------- */

	/** Validate data JSON against a field's layouts. */
	public function validate() {
		$this->guard( Plugin::data_cap() );
		$parsed = Data_Importer::parse( $this->json_input() );
		if ( ! $parsed['sections'] ) {
			wp_send_json_error(
				array(
					'message' => __( 'The JSON is not valid.', 'flexible-content-layout-importer-for-acf' ),
					'errors'  => $parsed['errors'],
				)
			);
		}
		$fc = Schema::get_flexible_field( $this->text( 'fc_key' ) );
		if ( ! $fc ) {
			wp_send_json_error( array( 'message' => __( 'Select a Flexible Content field.', 'flexible-content-layout-importer-for-acf' ) ) );
		}
		wp_send_json_success(
			array(
				'results'  => Tools::validate( $parsed['sections'], $fc ),
				'warnings' => $parsed['warnings'],
			)
		);
	}

	/** Bulk apply the same JSON to many posts. */
	public function bulk() {
		$this->guard( Plugin::data_cap() );
		$parsed   = $this->parsed_data_or_fail();
		$ids      = array_slice( array_filter( array_map( 'absint', $this->array_input( 'post_ids' ) ) ), 0, 200 );
		$fc_name  = $this->text( 'fc_name' );
		$append   = 'append' === $this->text( 'strategy' );
		$mode     = 'fill-empty' === $this->text( 'mode' ) ? 'fill-empty' : 'overwrite';
		$dry      = '1' === $this->text( 'dry_run' );
		if ( ! $ids ) {
			wp_send_json_error( array( 'message' => __( 'Select at least one post.', 'flexible-content-layout-importer-for-acf' ) ) );
		}
		wp_send_json_success(
			array(
				'results'  => self::bulk_run( $ids, $fc_name, $parsed['sections'], $append, $mode, $dry ),
				'warnings' => $parsed['warnings'],
			)
		);
	}

	/**
	 * Bulk engine (also used by WP-CLI).
	 *
	 * @param int[]  $ids      Posts.
	 * @param string $fc_name  Flexible Content field name or key ('' = first on each post).
	 * @param array  $sections Sections.
	 * @param bool   $append   Always add new rows.
	 * @param string $mode     Mode.
	 * @param bool   $dry      Dry run.
	 * @return array[]
	 */
	public static function bulk_run( array $ids, $fc_name, array $sections, $append, $mode, $dry ) {
		$results = array();
		foreach ( $ids as $id ) {
			$fc = $fc_name ? Schema::find_post_flexible_field( $id, $fc_name ) : current( Schema::post_flexible_fields( $id ) );
			if ( ! $fc ) {
				$results[] = array(
					'post_id' => $id,
					'post'    => get_the_title( $id ) . ' (#' . $id . ')',
					'errors'  => array( __( 'Flexible Content field not found on this post.', 'flexible-content-layout-importer-for-acf' ) ),
					'applied' => false,
				);
				continue;
			}
			$mapping = Data_Importer::auto_map( $sections, Schema::rows_summary( $id, $fc ), $append );
			$report  = Data_Importer::run( $id, $fc['key'], $sections, $mapping, $mode, $dry );
			if ( is_wp_error( $report ) ) {
				$results[] = array(
					'post_id' => $id,
					'post'    => '#' . $id,
					'errors'  => array( $report->get_error_message() ),
					'applied' => false,
				);
				continue;
			}
			unset( $report['order'] );
			$results[] = $report;
		}
		return $results;
	}

	/** Download a sample data JSON (admin-post). */
	public function download_sample() {
		check_admin_referer( 'acfsi_download' );
		if ( ! current_user_can( Plugin::data_cap() ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'flexible-content-layout-importer-for-acf' ), 403 );
		}
		$fc     = Schema::get_flexible_field( isset( $_GET['fc_key'] ) ? sanitize_text_field( wp_unslash( $_GET['fc_key'] ) ) : '' );
		$layout = isset( $_GET['layout'] ) ? sanitize_text_field( wp_unslash( $_GET['layout'] ) ) : '';
		$data   = $fc ? Tools::sample( $fc, $layout ) : null;
		if ( ! $data ) {
			wp_die( esc_html__( 'Layout not found.', 'flexible-content-layout-importer-for-acf' ), 404 );
		}
		$this->send_json_file( $data, 'sample-' . ( $layout ? $layout : $fc['name'] ) . '.json' );
	}

	/** Download a layout definition (admin-post). */
	public function download_layout() {
		check_admin_referer( 'acfsi_download' );
		if ( ! current_user_can( Plugin::admin_cap() ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'flexible-content-layout-importer-for-acf' ), 403 );
		}
		$fc     = Schema::get_flexible_field( isset( $_GET['fc_key'] ) ? sanitize_text_field( wp_unslash( $_GET['fc_key'] ) ) : '' );
		$layout = isset( $_GET['layout'] ) ? sanitize_text_field( wp_unslash( $_GET['layout'] ) ) : '';
		$data   = $fc ? Layout_Importer::export_layout( $fc, $layout ) : null;
		if ( ! $data ) {
			wp_die( esc_html__( 'Layout not found.', 'flexible-content-layout-importer-for-acf' ), 404 );
		}
		$this->send_json_file( $data, 'layout-' . $layout . '.json' );
	}

	/**
	 * Stream a JSON download.
	 *
	 * @param array  $data Data.
	 * @param string $name File name.
	 */
	private function send_json_file( $data, $name ) {
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $name ) . '"' );
		echo wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}
}
