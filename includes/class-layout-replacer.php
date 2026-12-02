<?php
/**
 * Write engine for Find & Replace inside layouts.
 *
 * Only the meta rows that matched are written (update_post_meta, so WordPress
 * handles serialized values). Each changed Flexible Content field gets a
 * History entry of type "replace" with a backup in the same shape imports use,
 * so the existing Revert restores it.
 *
 * @package ACFSI
 */

namespace ACFSI;

defined( 'ABSPATH' ) || exit;

/**
 * Layout replacer.
 */
class Layout_Replacer {

	/**
	 * Apply find/replace to one post.
	 *
	 * @param int    $post_id     Post.
	 * @param array  $targets     Target map (fc_key => layouts).
	 * @param string $find        Old value.
	 * @param string $replace     New value.
	 * @param bool   $match_case  Exact case.
	 * @param string $fingerprint Fingerprint from the dry run ('' = do not check).
	 * @return array { post_id, status: updated|skipped|error, message, fields, history[] }
	 */
	public static function apply( $post_id, array $targets, $find, $replace, $match_case, $fingerprint ) {
		$post = get_post( $post_id );
		$res  = array(
			'post_id' => (int) $post_id,
			'post'    => $post ? get_the_title( $post ) . ' (#' . $post->ID . ')' : '#' . (int) $post_id,
			'status'  => 'skipped',
			'message' => '',
			'fields'  => 0,
			'history' => array(),
		);
		if ( ! Layout_Scanner::scannable( $post ) ) {
			$res['message'] = __( 'Post not found, or its status/type is not scanned.', 'flexible-content-layout-importer-for-acf' );
			return $res;
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			$res['message'] = __( 'You are not allowed to edit this post.', 'flexible-content-layout-importer-for-acf' );
			return $res;
		}

		$plan = Layout_Scanner::changes( $post->ID, $targets, $find, $replace, $match_case );
		if ( ! $plan['changes'] ) {
			$res['message'] = __( 'Nothing matches any more.', 'flexible-content-layout-importer-for-acf' );
			return $res;
		}
		if ( '' !== $fingerprint && ! hash_equals( $fingerprint, Layout_Scanner::fingerprint( $plan['changes'] ) ) ) {
			$res['message'] = __( 'This post changed since the dry run. Run the dry run again to review it.', 'flexible-content-layout-importer-for-acf' );
			return $res;
		}

		// Group by Flexible Content field: one backup + History entry per field.
		$by_fc  = array();
		$fields = Layout_Scanner::fc_fields();
		foreach ( $plan['changes'] as $c ) {
			$by_fc[ $c['fc_key'] ][] = $c;
		}

		foreach ( $by_fc as $fc_key => $changes ) {
			$fc = $fields[ $fc_key ];
			self::flush_acf_cache();
			$before = Schema::raw_rows( $post->ID, $fc );

			// Merge link parts so a link field is written once.
			$writes = array();
			foreach ( $changes as $c ) {
				if ( '' === $c['part'] ) {
					$writes[ $c['store_key'] ] = $c['after'];
					continue;
				}
				if ( ! isset( $writes[ $c['store_key'] ] ) ) {
					$writes[ $c['store_key'] ] = get_post_meta( $post->ID, $c['store_key'], true );
				}
				$writes[ $c['store_key'] ][ $c['part'] ] = $c['after'];
			}
			foreach ( $writes as $meta_key => $value ) {
				update_post_meta( $post->ID, $meta_key, wp_slash( $value ) );
			}

			self::flush_acf_cache(); // ACF caches loaded values per request.
			$after   = Schema::raw_rows( $post->ID, $fc );
			$summary = array();
			foreach ( $changes as $c ) {
				$summary[] = sprintf( '%1$s #%2$d › %3$s: "%4$s" → "%5$s"', $c['label'], $c['position'], $c['field_label'], self::short( $c['before'] ), self::short( $c['after'] ) );
			}
			$res['history'][] = History::add(
				array(
					'type'         => 'replace',
					'object_id'    => $post->ID,
					'object_label' => get_the_title( $post ) . ' (#' . $post->ID . ', ' . $post->post_type . ')',
					'summary'      => implode( "\n", $summary ),
					// Revert restores with update_field(), which unslashes its input like
					// all WordPress meta writes, so the rows are stored pre-slashed here to
					// keep backslashes in the text exactly as they were.
					'backup'       => array(
						'fc_key'  => $fc['key'],
						'fc_name' => $fc['name'],
						'rows'    => wp_slash( $before ),
					),
					'report'       => array(
						'find'       => $find,
						'replace'    => $replace,
						'match_case' => (bool) $match_case,
						'field'      => $fc['label'],
						'layouts'    => array_values( array_unique( wp_list_pluck( $changes, 'layout' ) ) ),
						'replaced'   => array(
							'fields'       => count( $writes ),
							'replacements' => array_sum( wp_list_pluck( $changes, 'count' ) ),
						),
					),
					'after_hash'   => Data_Importer::hash( $after ),
				)
			);
			$res['fields'] += count( $writes );
		}

		// Bump "last modified" without re-saving the post body (wp_update_post would run
		// content filters on unrelated content), then let caches refresh.
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->posts,
			array(
				'post_modified'     => current_time( 'mysql' ),
				'post_modified_gmt' => current_time( 'mysql', true ),
			),
			array( 'ID' => $post->ID ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		clean_post_cache( $post->ID );

		$res['status'] = 'updated';
		/* translators: %d: number of fields */
		$res['message'] = sprintf( _n( '%d field updated.', '%d fields updated.', $res['fields'], 'flexible-content-layout-importer-for-acf' ), $res['fields'] );

		/**
		 * Fires after Find & Replace changed a post.
		 *
		 * @param int   $post_id Post ID.
		 * @param array $result  Result.
		 */
		do_action( 'acfsi_layout_text_replaced', $post->ID, $res );
		return $res;
	}

	/**
	 * Forget values ACF loaded earlier in this request, so snapshots read the database.
	 */
	private static function flush_acf_cache() {
		if ( function_exists( 'acf_get_store' ) ) {
			$store = acf_get_store( 'values' );
			if ( $store ) {
				$store->reset();
			}
		}
	}

	/**
	 * Short single-line excerpt for History summaries.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	private static function short( $s ) {
		$s = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $s ) ) );
		return mb_strlen( $s ) > 80 ? mb_substr( $s, 0, 77 ) . '…' : $s;
	}
}
