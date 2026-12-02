<?php
/**
 * Read-only engine for Layout Usage and Find & Replace.
 *
 * ACF stores a top-level Flexible Content field as post meta:
 *   {name}          = array of layout names in order (serialized)
 *   _{name}         = the field key
 *   {name}_{i}_{sub} = each sub field value, with _{name}_{i}_{sub} = sub field key
 * This class finds those instances, lists layout positions and collects the
 * text fields of a layout row. It never writes anything.
 *
 * @package ACFSI
 */

namespace ACFSI;

defined( 'ABSPATH' ) || exit;

/**
 * Layout scanner.
 */
class Layout_Scanner {

	/** Field types whose stored string can be searched and replaced. */
	const TEXT_TYPES = array( 'text', 'textarea', 'wysiwyg', 'email', 'url' );

	/** Post statuses that are scanned. */
	const STATUSES = array( 'publish', 'draft', 'pending', 'private', 'future' );

	/** Post types that are never scanned. */
	const SKIP_TYPES = array( 'revision', 'nav_menu_item', 'attachment', 'acf-field', 'acf-field-group', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_block', 'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation' );

	/** Separator in a target id: "{fc_key}|{layout_name}". */
	const SEP = '|';

	/** @var array Field definitions cache (key => field|false). */
	private static $field_cache = array();

	/* ---------------------------------------------------------------------
	 * Catalog
	 * ------------------------------------------------------------------- */

	/**
	 * Every top-level Flexible Content field, keyed by field key.
	 *
	 * @return array[]
	 */
	public static function fc_fields() {
		$out = array();
		foreach ( Schema::all_flexible_fields() as $fc ) {
			$out[ $fc['key'] ] = $fc;
		}
		return $out;
	}

	/**
	 * Every layout of every top-level Flexible Content field.
	 *
	 * @return array[] { id, fc_key, fc_name, fc_label, group, name, label }
	 */
	public static function catalog() {
		$out = array();
		foreach ( self::fc_fields() as $fc ) {
			foreach ( (array) $fc['layouts'] as $layout ) {
				$out[] = array(
					'id'       => $fc['key'] . self::SEP . $layout['name'],
					'fc_key'   => $fc['key'],
					'fc_name'  => $fc['name'],
					'fc_label' => $fc['label'],
					'group'    => isset( $fc['group_title'] ) ? $fc['group_title'] : '',
					'name'     => $layout['name'],
					'label'    => $layout['label'],
				);
			}
		}
		return $out;
	}

	/**
	 * Turn the browser's layout choice into a validated target map.
	 *
	 * @param bool     $all     "All layouts".
	 * @param string[] $ids     Chosen ids (or, with $all, excluded ids).
	 * @return array fc_key => [ layout_name => true ]
	 */
	public static function targets( $all, array $ids ) {
		$ids     = array_flip( array_map( 'strval', $ids ) );
		$targets = array();
		foreach ( self::catalog() as $item ) {
			$picked = isset( $ids[ $item['id'] ] );
			if ( $all ? ! $picked : $picked ) {
				$targets[ $item['fc_key'] ][ $item['name'] ] = true;
			}
		}
		return $targets;
	}

	/* ---------------------------------------------------------------------
	 * Candidate posts (batched)
	 * ------------------------------------------------------------------- */

	/**
	 * Next batch of post IDs that store one of the target FC fields, after a cursor.
	 *
	 * @param array $targets Target map (fc_key => layouts).
	 * @param int   $after   Last post ID of the previous batch.
	 * @param int   $limit   Batch size.
	 * @return int[]
	 */
	public static function candidate_ids( array $targets, $after, $limit ) {
		global $wpdb;
		$fields = self::fc_fields();
		$ids    = array();
		foreach ( array_keys( $targets ) as $fc_key ) {
			if ( ! isset( $fields[ $fc_key ] ) ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$found = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND pm.meta_value = %s AND pm.post_id > %d AND p.post_status IN ('publish','draft','pending','private','future') AND p.post_type NOT IN ('revision','nav_menu_item','attachment','acf-field','acf-field-group') ORDER BY pm.post_id ASC LIMIT %d",
					'_' . $fields[ $fc_key ]['name'],
					$fc_key,
					(int) $after,
					(int) $limit
				)
			);
			$ids = array_merge( $ids, array_map( 'intval', $found ) );
		}
		$ids = array_values( array_unique( $ids ) );
		sort( $ids );
		return array_slice( $ids, 0, (int) $limit );
	}

	/**
	 * Approximate number of candidate posts (for the progress bar).
	 *
	 * @param array $targets Target map.
	 * @return int
	 */
	public static function candidate_count( array $targets ) {
		global $wpdb;
		$fields = self::fc_fields();
		$total  = 0;
		foreach ( array_keys( $targets ) as $fc_key ) {
			if ( ! isset( $fields[ $fc_key ] ) ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$total += (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND pm.meta_value = %s AND p.post_status IN ('publish','draft','pending','private','future') AND p.post_type NOT IN ('revision','nav_menu_item','attachment','acf-field','acf-field-group')",
					'_' . $fields[ $fc_key ]['name'],
					$fc_key
				)
			);
		}
		return $total;
	}

	/**
	 * Whether a post may be scanned at all (type/status rules).
	 *
	 * @param \WP_Post|null $post Post.
	 * @return bool
	 */
	public static function scannable( $post ) {
		return $post
			&& in_array( $post->post_status, self::STATUSES, true )
			&& ! in_array( $post->post_type, self::SKIP_TYPES, true );
	}

	/* ---------------------------------------------------------------------
	 * One post
	 * ------------------------------------------------------------------- */

	/**
	 * Occurrences of the target layouts on one post.
	 *
	 * @param int   $post_id Post.
	 * @param array $targets Target map.
	 * @return array[] { fc_key, fc_name, fc_label, index, position, layout, label }
	 */
	public static function occurrences( $post_id, array $targets ) {
		$fields = self::fc_fields();
		$out    = array();
		foreach ( $targets as $fc_key => $layouts ) {
			if ( ! isset( $fields[ $fc_key ] ) ) {
				continue;
			}
			$fc = $fields[ $fc_key ];
			if ( get_post_meta( $post_id, '_' . $fc['name'], true ) !== $fc_key ) {
				continue;
			}
			$order = get_post_meta( $post_id, $fc['name'], true );
			if ( ! is_array( $order ) ) {
				continue;
			}
			foreach ( array_values( $order ) as $i => $name ) {
				$name = (string) $name;
				if ( isset( $layouts[ $name ] ) ) {
					$out[] = array(
						'fc_key'   => $fc_key,
						'fc_name'  => $fc['name'],
						'fc_label' => $fc['label'],
						'index'    => $i,
						'position' => $i + 1,
						'layout'   => $name,
						'label'    => Schema::layout_label( $fc, $name ),
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Text fields stored inside one layout row (including nested repeaters/groups).
	 *
	 * @param int    $post_id Post.
	 * @param string $fc_name FC field name.
	 * @param int    $index   Row index (0-based).
	 * @param array  $meta    All post meta (get_post_meta( $id )), to avoid repeated reads.
	 * @return array[] { store_key, field (array), sub (string, e.g. "items_0_title"), value }
	 */
	public static function row_text_fields( $post_id, $fc_name, $index, array $meta ) {
		$prefix = $fc_name . '_' . (int) $index . '_';
		$out    = array();
		foreach ( $meta as $key => $values ) {
			$key = (string) $key;
			if ( 0 !== strpos( $key, $prefix ) || ! isset( $meta[ '_' . $key ][0] ) ) {
				continue;
			}
			$field = self::field( (string) $meta[ '_' . $key ][0] );
			if ( ! $field ) {
				continue;
			}
			$is_text = in_array( $field['type'], self::TEXT_TYPES, true );
			if ( ! $is_text && 'link' !== $field['type'] ) {
				continue;
			}
			$value = get_post_meta( $post_id, $key, true );
			if ( $is_text && ! is_string( $value ) ) {
				continue;
			}
			if ( 'link' === $field['type'] && ! is_array( $value ) ) {
				continue;
			}
			$out[] = array(
				'store_key' => $key,
				'field'    => $field,
				'sub'      => substr( $key, strlen( $prefix ) ),
				'value'    => $value,
			);
		}
		return $out;
	}

	/**
	 * Field definition by key (cached).
	 *
	 * @param string $key Field key.
	 * @return array|null
	 */
	public static function field( $key ) {
		if ( ! array_key_exists( $key, self::$field_cache ) ) {
			$f                         = 0 === strpos( $key, 'field_' ) ? acf_get_field( $key ) : false;
			self::$field_cache[ $key ] = $f ? $f : false;
		}
		return self::$field_cache[ $key ] ? self::$field_cache[ $key ] : null;
	}

	/* ---------------------------------------------------------------------
	 * Matching
	 * ------------------------------------------------------------------- */

	/**
	 * Replace in one string.
	 *
	 * @param string $subject    Text.
	 * @param string $find       Old value.
	 * @param string $replace    New value.
	 * @param bool   $match_case Exact case.
	 * @return array { 0: result string, 1: count }
	 */
	public static function replace_in( $subject, $find, $replace, $match_case ) {
		$count  = 0;
		$result = $match_case
			? str_replace( $find, $replace, $subject, $count )
			: str_ireplace( $find, $replace, $subject, $count );
		return array( $result, $count );
	}

	/**
	 * Every change find/replace would make on one post, inside the target layouts only.
	 *
	 * @param int    $post_id    Post.
	 * @param array  $targets    Target map.
	 * @param string $find       Old value.
	 * @param string $replace    New value.
	 * @param bool   $match_case Exact case.
	 * @return array { changes[], skipped[] }
	 *   change: { fc_key, fc_name, fc_label, layout, label, position, store_key, part, field_label, field_name, type, before, after, count }
	 */
	public static function changes( $post_id, array $targets, $find, $replace, $match_case ) {
		$changes = array();
		$skipped = array();
		$meta    = get_post_meta( $post_id );
		$meta    = is_array( $meta ) ? $meta : array();
		foreach ( self::occurrences( $post_id, $targets ) as $occ ) {
			foreach ( self::row_text_fields( $post_id, $occ['fc_name'], $occ['index'], $meta ) as $tf ) {
				$parts = 'link' === $tf['field']['type']
					? array_intersect_key( $tf['value'], array_flip( array( 'title', 'url' ) ) )
					: array( '' => $tf['value'] );
				foreach ( $parts as $part => $before ) {
					if ( ! is_string( $before ) || '' === $before ) {
						continue;
					}
					list( $after, $count ) = self::replace_in( $before, $find, $replace, $match_case );
					if ( ! $count ) {
						continue;
					}
					$item = array(
						'fc_key'      => $occ['fc_key'],
						'fc_name'     => $occ['fc_name'],
						'fc_label'    => $occ['fc_label'],
						'layout'      => $occ['layout'],
						'label'       => $occ['label'],
						'position'    => $occ['position'],
						'store_key'    => $tf['store_key'],
						'part'        => (string) $part,
						'field_label' => $tf['field']['label'] . ( '' !== $part ? ' › ' . $part : '' ),
						'field_name'  => $tf['sub'] . ( '' !== $part ? '.' . $part : '' ),
						'type'        => $tf['field']['type'],
						'before'      => $before,
						'after'       => $after,
						'count'       => $count,
					);
					$reason = self::invalid_reason( $item );
					if ( $reason ) {
						$item['reason'] = $reason;
						$skipped[]      = $item;
						continue;
					}
					$changes[] = $item;
				}
			}
		}
		return array(
			'changes' => $changes,
			'skipped' => $skipped,
		);
	}

	/**
	 * Why a resulting value cannot be saved (url/email that would become invalid), or ''.
	 *
	 * @param array $item Change.
	 * @return string
	 */
	private static function invalid_reason( array $item ) {
		$after = $item['after'];
		if ( '' === $after ) {
			return '';
		}
		if ( 'email' === $item['type'] && sanitize_email( $after ) !== $after ) {
			return __( 'The result would not be a valid email address.', 'flexible-content-layout-importer-for-acf' );
		}
		if ( ( 'url' === $item['type'] || 'url' === $item['part'] ) && esc_url_raw( $after ) !== $after ) {
			return __( 'The result would not be a valid URL.', 'flexible-content-layout-importer-for-acf' );
		}
		return '';
	}

	/**
	 * Fingerprint of a post's planned changes, so an update only saves what the dry run showed.
	 *
	 * @param array[] $changes Changes.
	 * @return string
	 */
	public static function fingerprint( array $changes ) {
		$parts = array();
		foreach ( $changes as $c ) {
			$parts[] = $c['store_key'] . '.' . $c['part'] . '=' . md5( $c['before'] ) . '>' . md5( $c['after'] );
		}
		sort( $parts );
		return md5( implode( "\n", $parts ) );
	}
}
