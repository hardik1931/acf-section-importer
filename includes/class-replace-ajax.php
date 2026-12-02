<?php
/**
 * AJAX endpoints for Layout Usage and Find & Replace.
 * Every action: nonce + capability check + sanitized input. Kept separate from
 * the import endpoints in class-ajax.php.
 *
 * @package ACFSI
 */

namespace ACFSI;

defined( 'ABSPATH' ) || exit;

/**
 * Layout tools AJAX controller.
 */
class Replace_Ajax {

	/** Posts per batch. */
	const BATCH = 20;

	/** Max length of the old/new value. */
	const MAX_LEN = 2000;

	/**
	 * Register endpoints.
	 */
	public function __construct() {
		foreach ( array( 'layouts', 'usage', 'scan', 'resolve_urls', 'apply' ) as $action ) {
			add_action( 'wp_ajax_acfsi_lt_' . $action, array( $this, $action ) );
		}
	}

	/* ---------------------------------------------------------------------
	 * Guards / input
	 * ------------------------------------------------------------------- */

	/**
	 * Verify nonce + capability or die with a JSON error.
	 */
	private function guard() {
		if ( ! check_ajax_referer( Ajax::NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed. Reload the page and try again.', 'flexible-content-layout-importer-for-acf' ) ), 403 );
		}
		if ( ! current_user_can( Plugin::data_cap() ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'flexible-content-layout-importer-for-acf' ) ), 403 );
		}
	}

	/**
	 * Raw text (old/new value): unslashed, not stripped, because the user may search
	 * for markup or spacing. Only used for substring matching; output is always escaped.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private function raw_text( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked in guard(); raw text is only used for matching.
		$v = isset( $_POST[ $key ] ) ? (string) wp_unslash( $_POST[ $key ] ) : '';
		$v = wp_check_invalid_utf8( $v );
		return mb_substr( $v, 0, self::MAX_LEN );
	}

	/**
	 * Sanitized flag.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	private function flag( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		return isset( $_POST[ $key ] ) && '1' === sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
	}

	/**
	 * Sanitized integer.
	 *
	 * @param string $key Key.
	 * @return int
	 */
	private function int( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		return isset( $_POST[ $key ] ) ? absint( wp_unslash( $_POST[ $key ] ) ) : 0;
	}

	/**
	 * Decoded JSON input.
	 *
	 * @param string $key Key.
	 * @return array
	 */
	private function json( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded then validated field by field.
		$raw  = isset( $_POST[ $key ] ) ? (string) wp_unslash( $_POST[ $key ] ) : '';
		$data = json_decode( $raw, true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Target map from the "all" flag + layout ids, or fail.
	 *
	 * @return array
	 */
	private function targets_or_fail() {
		$ids     = array_map( 'sanitize_text_field', array_filter( $this->json( 'layouts' ), 'is_string' ) );
		$targets = Layout_Scanner::targets( $this->flag( 'all' ), $ids );
		if ( ! $targets ) {
			wp_send_json_error( array( 'message' => __( 'Select at least one layout.', 'flexible-content-layout-importer-for-acf' ) ) );
		}
		return $targets;
	}

	/**
	 * Post IDs sent for URL mode / updates (max one batch).
	 *
	 * @return int[]
	 */
	private function ids() {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $this->json( 'ids' ) ) ) ) );
		return array_slice( $ids, 0, self::BATCH );
	}

	/**
	 * Next batch: explicit IDs (URL mode) or the next candidates after a cursor.
	 *
	 * @param array $targets Targets.
	 * @return array { ids, next, done, total }
	 */
	private function batch( array $targets ) {
		if ( $this->flag( 'by_ids' ) ) {
			return array(
				'ids'   => $this->ids(),
				'next'  => 0,
				'done'  => true,
				'total' => null,
			);
		}
		$after = $this->int( 'after' );
		$ids   = Layout_Scanner::candidate_ids( $targets, $after, self::BATCH );
		return array(
			'ids'   => $ids,
			'next'  => $ids ? (int) end( $ids ) : $after,
			'done'  => count( $ids ) < self::BATCH,
			'total' => 0 === $after ? Layout_Scanner::candidate_count( $targets ) : null,
		);
	}

	/**
	 * Post info for the UI.
	 *
	 * @param \WP_Post $post Post.
	 * @return array
	 */
	private function post_info( $post ) {
		$pto = get_post_type_object( $post->post_type );
		return array(
			'id'     => $post->ID,
			'title'  => get_the_title( $post ) ? get_the_title( $post ) : __( '(no title)', 'flexible-content-layout-importer-for-acf' ),
			'type'   => $pto ? $pto->labels->singular_name : $post->post_type,
			'status' => $post->post_status,
			'edit'   => (string) get_edit_post_link( $post->ID, 'raw' ),
		);
	}

	/* ---------------------------------------------------------------------
	 * Endpoints
	 * ------------------------------------------------------------------- */

	/** Layout catalog for the pickers. */
	public function layouts() {
		$this->guard();
		wp_send_json_success( array( 'layouts' => Layout_Scanner::catalog() ) );
	}

	/** Layout Usage: one batch. */
	public function usage() {
		$this->guard();
		$targets = $this->targets_or_fail();
		$batch   = $this->batch( $targets );
		$items   = array();
		$denied  = 0;
		foreach ( $batch['ids'] as $id ) {
			$post = get_post( $id );
			if ( ! Layout_Scanner::scannable( $post ) ) {
				continue;
			}
			$occ = Layout_Scanner::occurrences( $post->ID, $targets );
			if ( ! $occ ) {
				continue;
			}
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				$denied += count( $occ );
				continue;
			}
			foreach ( $occ as $o ) {
				$items[] = array_merge(
					$this->post_info( $post ),
					array(
						'fc_label' => $o['fc_label'],
						'layout'   => $o['layout'],
						'label'    => $o['label'],
						'position' => $o['position'],
					)
				);
			}
		}
		wp_send_json_success(
			array(
				'items'   => $items,
				'denied'  => $denied,
				'scanned' => count( $batch['ids'] ),
				'next'    => $batch['next'],
				'done'    => $batch['done'],
				'total'   => $batch['total'],
			)
		);
	}

	/** Find & Replace: dry run of one batch (never writes). */
	public function scan() {
		$this->guard();
		$targets = $this->targets_or_fail();
		$find    = $this->raw_text( 'find' );
		if ( '' === $find ) {
			wp_send_json_error( array( 'message' => __( 'Enter the old value to search for.', 'flexible-content-layout-importer-for-acf' ) ) );
		}
		$replace    = $this->raw_text( 'replace' );
		$match_case = $this->flag( 'match_case' );
		$batch      = $this->batch( $targets );
		$posts      = array();
		$skipped    = array();
		foreach ( $batch['ids'] as $id ) {
			$post = get_post( $id );
			if ( ! Layout_Scanner::scannable( $post ) ) {
				if ( $this->flag( 'by_ids' ) ) {
					$skipped[] = array(
						'post'   => '#' . $id,
						'reason' => __( 'Post not found, or its status/type is not scanned.', 'flexible-content-layout-importer-for-acf' ),
					);
				}
				continue;
			}
			$plan = Layout_Scanner::changes( $post->ID, $targets, $find, $replace, $match_case );
			if ( ! $plan['changes'] && ! $plan['skipped'] ) {
				continue;
			}
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				$skipped[] = array(
					'post'   => '#' . $post->ID,
					'reason' => __( 'You are not allowed to edit this post.', 'flexible-content-layout-importer-for-acf' ),
				);
				continue;
			}
			$posts[] = array_merge(
				$this->post_info( $post ),
				array(
					'fingerprint' => Layout_Scanner::fingerprint( $plan['changes'] ),
					'changes'     => array_map( array( $this, 'public_change' ), $plan['changes'] ),
					'skipped'     => array_map( array( $this, 'public_change' ), $plan['skipped'] ),
				)
			);
		}
		wp_send_json_success(
			array(
				'posts'   => $posts,
				'skipped' => $skipped,
				'scanned' => count( $batch['ids'] ),
				'next'    => $batch['next'],
				'done'    => $batch['done'],
				'total'   => $batch['total'],
			)
		);
	}

	/**
	 * Fields of a change that the browser needs.
	 *
	 * @param array $c Change.
	 * @return array
	 */
	public function public_change( $c ) {
		return array(
			'layout'      => $c['layout'],
			'label'       => $c['label'],
			'fc_label'    => $c['fc_label'],
			'position'    => $c['position'],
			'field_label' => $c['field_label'],
			'field_name'  => $c['field_name'],
			'type'        => $c['type'],
			'before'      => $c['before'],
			'after'       => $c['after'],
			'count'       => $c['count'],
			'reason'      => isset( $c['reason'] ) ? $c['reason'] : '',
		);
	}

	/** Manual URLs → post IDs. */
	public function resolve_urls() {
		$this->guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each line is sanitized with esc_url_raw below.
		$raw   = isset( $_POST['urls'] ) ? (string) wp_unslash( $_POST['urls'] ) : '';
		$lines = array_slice( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $raw ) ) ), 0, 500 );
		$found = array();
		$bad   = array();
		$home  = wp_parse_url( home_url(), PHP_URL_HOST );
		foreach ( $lines as $line ) {
			$url  = esc_url_raw( $line );
			$host = $url ? wp_parse_url( $url, PHP_URL_HOST ) : '';
			$id   = $url && $host === $home ? url_to_postid( $url ) : 0;
			if ( ! $id && ctype_digit( $line ) ) {
				$id = (int) $line; // A plain post ID is accepted too.
			}
			$post = $id ? get_post( $id ) : null;
			if ( ! $post ) {
				$bad[] = array(
					'url'    => sanitize_text_field( $line ),
					'reason' => $url && $host !== $home ? __( 'Not a URL of this site.', 'flexible-content-layout-importer-for-acf' ) : __( 'No page or post found at this URL.', 'flexible-content-layout-importer-for-acf' ),
				);
				continue;
			}
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				$bad[] = array(
					'url'    => sanitize_text_field( $line ),
					'reason' => __( 'You are not allowed to edit this post.', 'flexible-content-layout-importer-for-acf' ),
				);
				continue;
			}
			$found[ $post->ID ] = array_merge( $this->post_info( $post ), array( 'url' => $url ) );
		}
		if ( ! $found && ! $bad ) {
			wp_send_json_error( array( 'message' => __( 'Enter at least one URL.', 'flexible-content-layout-importer-for-acf' ) ) );
		}
		wp_send_json_success(
			array(
				'posts'   => array_values( $found ),
				'skipped' => $bad,
			)
		);
	}

	/** Real update of one batch of posts. */
	public function apply() {
		$this->guard();
		$targets = $this->targets_or_fail();
		$find    = $this->raw_text( 'find' );
		if ( '' === $find ) {
			wp_send_json_error( array( 'message' => __( 'Enter the old value to search for.', 'flexible-content-layout-importer-for-acf' ) ) );
		}
		$replace = $this->raw_text( 'replace' );
		if ( '' === $replace && ! $this->flag( 'confirm_empty' ) ) {
			wp_send_json_error( array( 'message' => __( 'The new value is empty, so the matched text would be deleted. Confirm the deletion first.', 'flexible-content-layout-importer-for-acf' ) ) );
		}
		$limit = (int) Plugin::setting( 'history_limit', 200 );
		$total = $this->int( 'run_total' );
		if ( $limit > 0 && $total > $limit ) {
			wp_send_json_error(
				array(
					/* translators: 1: posts in this run 2: history limit */
					'message' => sprintf( __( 'This update would change %1$d posts, but Import History keeps only %2$d backups, so some could not be reverted. Raise "History limit" in Settings (0 keeps all), or update fewer posts at once.', 'flexible-content-layout-importer-for-acf' ), $total, $limit ),
				)
			);
		}
		$prints  = $this->json( 'fingerprints' );
		$results = array();
		foreach ( $this->ids() as $id ) {
			$print = isset( $prints[ $id ] ) && is_string( $prints[ $id ] ) ? sanitize_key( $prints[ $id ] ) : '';
			if ( '' === $print ) {
				$results[] = array(
					'post_id' => $id,
					'post'    => '#' . $id,
					'status'  => 'skipped',
					'message' => __( 'Run the dry run first.', 'flexible-content-layout-importer-for-acf' ),
					'fields'  => 0,
					'history' => array(),
				);
				continue;
			}
			$results[] = Layout_Replacer::apply( $id, $targets, $find, $replace, $this->flag( 'match_case' ), $print );
		}
		wp_send_json_success( array( 'results' => $results ) );
	}
}
