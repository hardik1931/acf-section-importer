<?php
/**
 * Data import engine: data JSON -> Flexible Content rows of one post.
 *
 * @package ACFSI
 */

namespace ACFSI;

defined( 'ABSPATH' ) || exit;

/**
 * Builds previews and applies imports. Every public entry point re-validates input.
 */
class Data_Importer {

	const FORMAT  = 'acf-section-data';
	const VERSION = 1;

	/** @var int */
	private $post_id;

	/** @var array Flexible Content field. */
	private $fc;

	/** @var string overwrite|fill-empty */
	private $mode;

	/** @var bool */
	private $dry;

	/** @var Converter */
	private $converter;

	/**
	 * @param int    $post_id Post.
	 * @param array  $fc      Flexible Content field.
	 * @param string $mode    overwrite|fill-empty.
	 * @param bool   $dry     Preview only.
	 */
	public function __construct( $post_id, array $fc, $mode, $dry ) {
		$this->post_id   = (int) $post_id;
		$this->fc        = $fc;
		$this->mode      = 'fill-empty' === $mode ? 'fill-empty' : 'overwrite';
		$this->dry       = (bool) $dry;
		$this->converter = new Converter( $this->dry, new Media( $this->post_id ) );
	}

	/* ---------------------------------------------------------------------
	 * Parsing / validation
	 * ------------------------------------------------------------------- */

	/**
	 * Parse + validate a data JSON string. Accepts one document or an array of documents.
	 *
	 * @param string $json Raw JSON.
	 * @return array { ok, sections[], errors[], warnings[] }
	 */
	public static function parse( $json ) {
		$out = array(
			'ok'       => false,
			'sections' => array(),
			'errors'   => array(),
			'warnings' => array(),
		);
		$json = trim( (string) $json );
		if ( '' === $json ) {
			$out['errors'][] = __( 'No JSON provided. Upload a .json file or paste JSON.', 'flexible-content-layout-importer-for-acf' );
			return $out;
		}
		$data = json_decode( $json, true );
		if ( JSON_ERROR_NONE !== json_last_error() ) {
			/* translators: %s: JSON parser error */
			$out['errors'][] = sprintf( __( 'Invalid JSON: %s', 'flexible-content-layout-importer-for-acf' ), json_last_error_msg() );
			return $out;
		}
		if ( ! is_array( $data ) ) {
			$out['errors'][] = __( 'Wrong format: the JSON must be an object.', 'flexible-content-layout-importer-for-acf' );
			return $out;
		}

		$docs = wp_is_numeric_array( $data ) ? $data : array( $data );
		foreach ( $docs as $d => $doc ) {
			$label = count( $docs ) > 1 ? sprintf( 'Document %d: ', $d + 1 ) : '';
			if ( ! is_array( $doc ) || ! isset( $doc['format'] ) || self::FORMAT !== $doc['format'] ) {
				/* translators: %s: format name */
				$out['errors'][] = $label . sprintf( __( 'Wrong format: "format" must be "%s".', 'flexible-content-layout-importer-for-acf' ), self::FORMAT );
				continue;
			}
			if ( ! isset( $doc['version'] ) || (int) $doc['version'] !== self::VERSION ) {
				$out['errors'][] = $label . __( 'Unsupported version: "version" must be 1.', 'flexible-content-layout-importer-for-acf' );
				continue;
			}
			if ( empty( $doc['sections'] ) || ! is_array( $doc['sections'] ) || ! wp_is_numeric_array( $doc['sections'] ) ) {
				$out['errors'][] = $label . __( 'Wrong format: "sections" must be a non-empty array.', 'flexible-content-layout-importer-for-acf' );
				continue;
			}
			foreach ( $doc['sections'] as $i => $section ) {
				$n = $i + 1;
				if ( ! is_array( $section ) || empty( $section['layout'] ) || ! is_string( $section['layout'] ) ) {
					/* translators: %d: section number */
					$out['errors'][] = $label . sprintf( __( 'Section %d: missing "layout" (string).', 'flexible-content-layout-importer-for-acf' ), $n );
					continue;
				}
				if ( ! isset( $section['fields'] ) || ! is_array( $section['fields'] ) || ( $section['fields'] && wp_is_numeric_array( $section['fields'] ) ) ) {
					/* translators: %d: section number */
					$out['errors'][] = $label . sprintf( __( 'Section %d: "fields" must be an object of field_name: value.', 'flexible-content-layout-importer-for-acf' ), $n );
					continue;
				}
				$out['sections'][] = array(
					'layout' => sanitize_key( $section['layout'] ) === $section['layout'] ? $section['layout'] : sanitize_text_field( $section['layout'] ),
					'fields' => self::sanitize_field_names( $section['fields'], $label . sprintf( 'Section %d', $n ), $out['warnings'] ),
				);
			}
		}

		if ( ! $out['errors'] ) {
			$known = Schema::all_layout_names();
			foreach ( $out['sections'] as $i => $s ) {
				if ( ! in_array( $s['layout'], $known, true ) ) {
					/* translators: 1: section number 2: layout name */
					$out['errors'][] = sprintf( __( 'Section %1$d: unknown layout "%2$s" — no Flexible Content field has this layout.', 'flexible-content-layout-importer-for-acf' ), $i + 1, $s['layout'] );
				}
			}
		}

		$out['ok'] = empty( $out['errors'] ) && ! empty( $out['sections'] );
		return $out;
	}

	/**
	 * Sanitize the field names (object keys) of an incoming fields object, recursively.
	 * ACF field names only use letters, numbers, "_" and "-". Any other key is dropped
	 * with a warning, so raw names never reach the response or the database.
	 *
	 * @param array  $fields   name => value (values may hold nested objects).
	 * @param string $where    Context for messages.
	 * @param array  $warnings (out).
	 * @return array
	 */
	public static function sanitize_field_names( array $fields, $where, array &$warnings ) {
		$out = array();
		foreach ( $fields as $name => $value ) {
			if ( is_int( $name ) ) {
				$out[ $name ] = is_array( $value ) ? self::sanitize_field_names( $value, $where, $warnings ) : $value;
				continue;
			}
			$clean = sanitize_text_field( (string) $name );
			if ( '' === $clean || ! preg_match( '/^[A-Za-z0-9_-]+$/', $clean ) || $clean !== $name ) {
				$shown = preg_replace( '/[^A-Za-z0-9_ -]/', '', $clean );
				/* translators: 1: section 2: field name */
				$warnings[] = sprintf( __( '%1$s: invalid field name "%2$s" — skipped. Field names may only use letters, numbers, "_" and "-".', 'flexible-content-layout-importer-for-acf' ), $where, '' === $shown ? '?' : $shown );
				continue;
			}
			$out[ $clean ] = is_array( $value ) ? self::sanitize_field_names( $value, $where, $warnings ) : $value;
		}
		return $out;
	}

	/**
	 * Auto-match sections to existing rows with the same layout (in order, each row used once).
	 *
	 * @param array $sections Sections.
	 * @param array $rows     Rows summary.
	 * @param bool  $append_only Always add as new rows.
	 * @return array[] Mapping.
	 */
	public static function auto_map( array $sections, array $rows, $append_only = false ) {
		$used = array();
		$map  = array();
		foreach ( $sections as $i => $s ) {
			$target = null;
			if ( ! $append_only ) {
				foreach ( $rows as $r ) {
					if ( $r['layout'] === $s['layout'] && ! isset( $used[ $r['index'] ] ) ) {
						$target                 = $r['index'];
						$used[ $r['index'] ] = true;
						break;
					}
				}
			}
			$map[ $i ] = array(
				'include' => true,
				'action'  => null === $target ? 'add' : 'update',
				'row'     => null === $target ? -1 : $target,
				'after'   => 'end',
			);
		}
		return $map;
	}

	/**
	 * Sanitize a mapping coming from the browser.
	 *
	 * @param mixed $raw Raw mapping.
	 * @param int   $count Section count.
	 * @return array[]
	 */
	public static function sanitize_mapping( $raw, $count ) {
		$map = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$m         = isset( $raw[ $i ] ) && is_array( $raw[ $i ] ) ? $raw[ $i ] : array();
			$after     = isset( $m['after'] ) ? (string) $m['after'] : 'end';
			$map[ $i ] = array(
				'include' => ! empty( $m['include'] ),
				'action'  => ( isset( $m['action'] ) && 'update' === $m['action'] ) ? 'update' : 'add',
				'row'     => isset( $m['row'] ) ? (int) $m['row'] : -1,
				'after'   => in_array( $after, array( 'end', 'start' ), true ) ? $after : (int) $after,
			);
		}
		return $map;
	}

	/* ---------------------------------------------------------------------
	 * Build (preview) and apply
	 * ------------------------------------------------------------------- */

	/**
	 * Build the plan: new rows array + per-section/field report.
	 *
	 * @param array $sections Sections.
	 * @param array $mapping  Mapping.
	 * @return array { ok, errors[], rows[], sections[], order[], counts }
	 */
	public function build( array $sections, array $mapping ) {
		$rows    = Schema::raw_rows( $this->post_id, $this->fc );
		$errors  = array();
		$results = array();
		$inserts = array(); // after-index => list of new rows. -1 = start, 'end' = end.
		$updated = array(); // row index => true.
		$targets = array();

		foreach ( $sections as $i => $section ) {
			$m      = isset( $mapping[ $i ] ) ? $mapping[ $i ] : array( 'include' => false );
			$layout = Schema::get_layout( $this->fc, $section['layout'] );
			$res    = array(
				'index'    => $i,
				'layout'   => $section['layout'],
				'label'    => $layout ? $layout['label'] : $section['layout'],
				'action'   => empty( $m['include'] ) ? 'excluded' : $m['action'],
				'target'   => '',
				'fields'   => array(),
				'warnings' => array(),
				'updated'  => array(),
				'skipped'  => array(),
			);

			if ( empty( $m['include'] ) ) {
				$results[] = $res;
				continue;
			}
			if ( ! $layout ) {
				$res['action'] = 'error';
				/* translators: 1: layout 2: field label */
				$msg       = sprintf( __( 'Layout "%1$s" does not exist in "%2$s".', 'flexible-content-layout-importer-for-acf' ), $section['layout'], $this->fc['label'] );
				$errors[]  = sprintf( 'Section %d: %s', $i + 1, $msg );
				$res['warnings'][] = $msg;
				$results[] = $res;
				continue;
			}

			if ( 'update' === $m['action'] ) {
				$r = (int) $m['row'];
				if ( ! isset( $rows[ $r ] ) ) {
					/* translators: %d: section number */
					$errors[] = sprintf( __( 'Section %d: the selected row does not exist.', 'flexible-content-layout-importer-for-acf' ), $i + 1 );
					$res['action'] = 'error';
					$results[]     = $res;
					continue;
				}
				if ( ( isset( $rows[ $r ]['acf_fc_layout'] ) ? $rows[ $r ]['acf_fc_layout'] : '' ) !== $section['layout'] ) {
					/* translators: 1: section 2: row position */
					$errors[] = sprintf( __( 'Section %1$d: row #%2$d uses a different layout.', 'flexible-content-layout-importer-for-acf' ), $i + 1, $r + 1 );
					$res['action'] = 'error';
					$results[]     = $res;
					continue;
				}
				if ( isset( $targets[ $r ] ) ) {
					/* translators: 1: section 2: row 3: other section */
					$errors[] = sprintf( __( 'Section %1$d: row #%2$d is already targeted by section %3$d.', 'flexible-content-layout-importer-for-acf' ), $i + 1, $r + 1, $targets[ $r ] + 1 );
					$res['action'] = 'error';
					$results[]     = $res;
					continue;
				}
				$targets[ $r ] = $i;
				$res['target'] = sprintf( 'Row #%d', $r + 1 );
				$rows[ $r ]    = $this->merge_fields( $rows[ $r ], $layout, $section['fields'], $res );
				$updated[ $r ] = true;
			} else {
				$after = $m['after'];
				if ( is_int( $after ) && ! isset( $rows[ $after ] ) ) {
					$after = 'end';
				}
				$new                  = $this->merge_fields( array( 'acf_fc_layout' => $layout['name'] ), $layout, $section['fields'], $res );
				$bucket               = 'start' === $after ? -1 : $after;
				$inserts[ $bucket ][] = array(
					'row'     => $new,
					'section' => $i,
				);
				$res['target']        = 'end' === $after ? 'At the end' : ( 'start' === $after ? 'At the beginning' : sprintf( 'After row #%d', $after + 1 ) );
			}
			$results[] = $res;
		}

		// Assemble final rows: original order with inserts placed after their anchor.
		$final = array();
		$order = array();
		$push  = function ( $row, $state, $section = null ) use ( &$final, &$order ) {
			$final[] = $row;
			$layout  = isset( $row['acf_fc_layout'] ) ? $row['acf_fc_layout'] : '';
			$order[] = array(
				'position' => count( $final ),
				'layout'   => $layout,
				'label'    => Schema::layout_label( $this->fc, $layout ),
				'state'    => $state,
				'section'  => $section,
			);
		};
		foreach ( isset( $inserts[-1] ) ? $inserts[-1] : array() as $ins ) {
			$push( $ins['row'], 'new', $ins['section'] );
		}
		foreach ( $rows as $idx => $row ) {
			$push( $row, isset( $updated[ $idx ] ) ? 'updated' : 'unchanged', isset( $updated[ $idx ] ) ? $targets[ $idx ] : null );
			foreach ( isset( $inserts[ $idx ] ) ? $inserts[ $idx ] : array() as $ins ) {
				$push( $ins['row'], 'new', $ins['section'] );
			}
		}
		foreach ( isset( $inserts['end'] ) ? $inserts['end'] : array() as $ins ) {
			$push( $ins['row'], 'new', $ins['section'] );
		}

		// New positions back into section results.
		foreach ( $order as $o ) {
			if ( null !== $o['section'] && 'new' === $o['state'] ) {
				$results[ $o['section'] ]['target'] .= sprintf( ' (becomes row #%d)', $o['position'] );
			}
		}

		$counts = array(
			'updated' => 0,
			'skipped' => 0,
			'rows'    => 0,
		);
		foreach ( $results as $r ) {
			$counts['updated'] += count( $r['updated'] );
			$counts['skipped'] += count( $r['skipped'] );
			if ( in_array( $r['action'], array( 'update', 'add' ), true ) ) {
				++$counts['rows'];
			}
		}

		return array(
			'ok'       => empty( $errors ),
			'errors'   => $errors,
			'rows'     => $final,
			'sections' => $results,
			'order'    => $order,
			'counts'   => $counts,
			'mode'     => $this->mode,
		);
	}

	/**
	 * Merge incoming name => value pairs into a raw row.
	 *
	 * @param array $row    Raw row (key => value).
	 * @param array $layout Layout definition.
	 * @param array $values Incoming values by name.
	 * @param array $res    (in/out) Section result.
	 * @return array
	 */
	private function merge_fields( array $row, array $layout, array $values, array &$res ) {
		$index = Schema::index_by_name( $layout['sub_fields'] );
		foreach ( $values as $name => $value ) {
			$name = (string) $name;
			$item = array(
				'name'    => $name,
				'label'   => $name,
				'type'    => '',
				'current' => '',
				'new'     => $this->display( null, $value ),
				'status'  => 'update',
				'note'    => '',
			);

			if ( ! isset( $index[ $name ] ) ) {
				$item['status']    = 'unknown';
				$item['note']      = __( 'Unknown field name — skipped', 'flexible-content-layout-importer-for-acf' );
				/* translators: %s: field name */
				$res['warnings'][] = sprintf( __( 'Unknown field "%s" — skipped.', 'flexible-content-layout-importer-for-acf' ), $name );
				$res['skipped'][]  = $name . ' (unknown)';
				$res['fields'][]   = $item;
				continue;
			}

			$field           = $index[ $name ];
			$item['label']   = $field['label'];
			$item['type']    = $field['type'];
			$current         = array_key_exists( $field['key'], $row ) ? $row[ $field['key'] ] : null;
			$item['current'] = $this->display( $field, $current );
			$item['new']     = $this->display( $field, $value );

			$before    = count( $this->converter->warnings );
			$converted = $this->converter->convert( $field, $value, $name );
			$new_warn  = array_slice( $this->converter->warnings, $before );
			if ( $new_warn ) {
				$res['warnings'] = array_merge( $res['warnings'], $new_warn );
				$item['note']    = implode( ' ', $new_warn );
			}
			if ( isset( $this->converter->notes[ $name ] ) ) {
				$item['note'] = trim( $item['note'] . ' ' . $this->converter->notes[ $name ] );
				unset( $this->converter->notes[ $name ] );
			}

			if ( ! $converted['ok'] ) {
				$item['status']   = 'invalid';
				$res['skipped'][] = $name . ' (invalid value)';
				$res['fields'][]  = $item;
				continue;
			}

			if ( 'fill-empty' === $this->mode && ! self::is_empty( $current ) ) {
				$item['status']   = 'skip-filled';
				$item['note']     = trim( __( 'Has a value — kept (Fill only empty fields)', 'flexible-content-layout-importer-for-acf' ) . ' ' . $item['note'] );
				$res['skipped'][] = $name . ' (not empty)';
				$res['fields'][]  = $item;
				continue;
			}

			if ( self::same( $current, $converted['value'] ) ) {
				$item['status']  = 'same';
				$res['fields'][] = $item;
				continue;
			}

			$row[ $field['key'] ] = $converted['value'];
			$res['updated'][]     = $name;
			$res['fields'][]      = $item;
		}
		return $row;
	}

	/**
	 * Run the import (or a dry run) for one post with full validation, backup and history.
	 *
	 * @param int    $post_id  Post.
	 * @param string $fc_key   Flexible Content field key.
	 * @param array  $sections Parsed sections.
	 * @param array  $mapping  Sanitized mapping.
	 * @param string $mode     overwrite|fill-empty.
	 * @param bool   $dry      Dry run.
	 * @return array|\WP_Error Report.
	 */
	public static function run( $post_id, $fc_key, array $sections, array $mapping, $mode, $dry ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new \WP_Error( 'acfsi_post', __( 'Post not found.', 'flexible-content-layout-importer-for-acf' ) );
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return new \WP_Error( 'acfsi_cap', __( 'You are not allowed to edit this post.', 'flexible-content-layout-importer-for-acf' ) );
		}
		$fc = Schema::get_flexible_field( $fc_key );
		if ( ! $fc ) {
			return new \WP_Error( 'acfsi_fc', __( 'Flexible Content field not found.', 'flexible-content-layout-importer-for-acf' ) );
		}

		$engine = new self( $post->ID, $fc, $mode, $dry );
		$before = Schema::raw_rows( $post->ID, $fc );
		$plan   = $engine->build( $sections, $mapping );

		$report = array(
			'post_id'   => $post->ID,
			'post'      => get_the_title( $post ) . ' (#' . $post->ID . ')',
			'field'     => $fc['label'],
			'dry_run'   => (bool) $dry,
			'mode'      => $plan['mode'],
			'errors'    => $plan['errors'],
			'sections'  => $plan['sections'],
			'order'     => $plan['order'],
			'counts'    => $plan['counts'],
			'history'   => 0,
			'media'     => array(),
			'applied'   => false,
		);

		if ( ! $plan['ok'] || $dry ) {
			return $report;
		}
		if ( ! $plan['counts']['rows'] ) {
			$report['errors'][] = __( 'Nothing selected to import.', 'flexible-content-layout-importer-for-acf' );
			return $report;
		}

		update_field( $fc['key'], $plan['rows'], $post->ID );
		$after = Schema::raw_rows( $post->ID, $fc );

		$names = array();
		foreach ( $plan['sections'] as $s ) {
			if ( in_array( $s['action'], array( 'update', 'add' ), true ) ) {
				$names[] = $s['label'] . ' → ' . $s['target'];
			}
		}

		$report['applied'] = true;
		$report['media']   = $engine->converter->media->created;
		$report['history'] = History::add(
			array(
				'type'         => 'data',
				'object_id'    => $post->ID,
				'object_label' => get_the_title( $post ) . ' (#' . $post->ID . ', ' . $post->post_type . ')',
				'summary'      => implode( "\n", $names ),
				'backup'       => array(
					'fc_key'  => $fc['key'],
					'fc_name' => $fc['name'],
					'rows'    => $before,
				),
				'report'       => array(
					'counts' => $plan['counts'],
					'mode'   => $plan['mode'],
					'field'  => $fc['label'],
					'media'  => $report['media'],
				),
				'after_hash'   => self::hash( $after ),
			)
		);

		/**
		 * Fires after a data import was applied.
		 *
		 * @param int   $post_id Post ID.
		 * @param array $report  Report.
		 */
		do_action( 'acfsi_data_imported', $post->ID, $report );
		return $report;
	}

	/**
	 * Restore a Flexible Content field from a backup.
	 *
	 * @param int    $post_id    Post.
	 * @param array  $backup     Backup.
	 * @param string $after_hash Hash right after the import.
	 * @param bool   $force      Ignore later edits.
	 * @return string|\WP_Error
	 */
	public static function revert( $post_id, $backup, $after_hash, $force ) {
		$fc = Schema::get_flexible_field( isset( $backup['fc_key'] ) ? $backup['fc_key'] : '' );
		if ( ! $fc ) {
			return new \WP_Error( 'acfsi_fc', __( 'The Flexible Content field no longer exists.', 'flexible-content-layout-importer-for-acf' ) );
		}
		if ( ! $force && $after_hash && self::hash( Schema::raw_rows( $post_id, $fc ) ) !== $after_hash ) {
			return new \WP_Error( 'acfsi_changed', __( 'This field was edited after the import. Reverting will also undo those later edits. Revert anyway?', 'flexible-content-layout-importer-for-acf' ) );
		}
		update_field( $fc['key'], isset( $backup['rows'] ) ? (array) $backup['rows'] : array(), $post_id );
		/* translators: 1: field label 2: post id */
		return sprintf( __( '"%1$s" on post #%2$d was restored to its state before the import. Media downloaded by the import stays in the Media Library.', 'flexible-content-layout-importer-for-acf' ), $fc['label'], $post_id );
	}

	/* ---------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------- */

	/**
	 * Is a stored value empty?
	 *
	 * @param mixed $v Value.
	 * @return bool
	 */
	public static function is_empty( $v ) {
		return null === $v || '' === $v || ( is_array( $v ) && ! array_filter( $v, array( __CLASS__, 'not_empty' ) ) );
	}

	/**
	 * @param mixed $v Value.
	 * @return bool
	 */
	public static function not_empty( $v ) {
		return ! self::is_empty( $v );
	}

	/**
	 * Loose equality for stored vs new values.
	 *
	 * @param mixed $a A.
	 * @param mixed $b B.
	 * @return bool
	 */
	private static function same( $a, $b ) {
		return self::normalize( $a ) === self::normalize( $b );
	}

	/**
	 * @param mixed $v Value.
	 * @return string
	 */
	private static function normalize( $v ) {
		if ( is_array( $v ) ) {
			return wp_json_encode( map_deep( $v, 'strval' ) );
		}
		return null === $v ? '' : (string) $v;
	}

	/**
	 * Stable hash of rows.
	 *
	 * @param array $rows Rows.
	 * @return string
	 */
	public static function hash( $rows ) {
		return md5( self::normalize( $rows ) );
	}

	/**
	 * Short human readable value for the preview table.
	 *
	 * @param array|null $field Field (null = unknown).
	 * @param mixed      $v     Value.
	 * @return string
	 */
	public function display( $field, $v ) {
		$type = $field ? $field['type'] : '';
		if ( null === $v || '' === $v || array() === $v ) {
			return '—';
		}
		if ( in_array( $type, array( 'repeater', 'flexible_content', 'gallery', 'group', 'link', 'relationship' ), true ) && ! is_array( $v ) ) {
			// Raw empty repeaters/galleries load as false / "" / 0.
			/* translators: %d: number of repeater rows. */
			return is_numeric( $v ) && (int) $v > 0 && 'repeater' === $type ? sprintf( _n( '%d row', '%d rows', (int) $v, 'flexible-content-layout-importer-for-acf' ), (int) $v ) : '—';
		}
		if ( 'true_false' === $type || is_bool( $v ) ) {
			return filter_var( $v, FILTER_VALIDATE_BOOLEAN ) ? __( 'Yes', 'flexible-content-layout-importer-for-acf' ) : __( 'No', 'flexible-content-layout-importer-for-acf' );
		}
		if ( in_array( $type, array( 'image', 'file' ), true ) && is_numeric( $v ) ) {
			$file = get_attached_file( (int) $v );
			return '#' . (int) $v . ( $file ? ' ' . wp_basename( $file ) : '' );
		}
		if ( is_array( $v ) ) {
			if ( isset( $v['url'] ) ) {
				return trim( ( isset( $v['title'] ) ? $v['title'] . ' — ' : '' ) . $v['url'] );
			}
			if ( wp_is_numeric_array( $v ) ) {
				if ( isset( $v[0] ) && is_array( $v[0] ) ) {
					$first = array_map( 'wp_strip_all_tags', array_filter( array_map( array( $this, 'scalar_or_empty' ), $v[0] ) ) );
					/* translators: %d: number of rows. */
					return sprintf( _n( '%d row', '%d rows', count( $v ), 'flexible-content-layout-importer-for-acf' ), count( $v ) ) . ( $first ? ': ' . $this->truncate( implode( ' / ', $first ), 60 ) . ( count( $v ) > 1 ? ' …' : '' ) : '' );
				}
				return $this->truncate( implode( ', ', array_map( array( $this, 'scalar_or_empty' ), $v ) ), 120 );
			}
			return $this->truncate( wp_json_encode( $v ), 120 );
		}
		return $this->truncate( wp_strip_all_tags( (string) $v ), 120 );
	}

	/**
	 * @param mixed $v Value.
	 * @return string
	 */
	private function scalar_or_empty( $v ) {
		return is_scalar( $v ) ? (string) $v : '';
	}

	/**
	 * @param string $s String.
	 * @param int    $n Length.
	 * @return string
	 */
	private function truncate( $s, $n ) {
		return mb_strlen( $s ) > $n ? mb_substr( $s, 0, $n - 1 ) . '…' : $s;
	}
}
