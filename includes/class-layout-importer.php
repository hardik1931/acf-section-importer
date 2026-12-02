<?php
/**
 * Layout import: layout JSON (field definitions) -> new or updated layouts in a Flexible Content field.
 *
 * Flow: parse() -> plan( decisions ) shows every change -> apply( decisions ) writes it.
 * Nothing is ever deleted: existing fields that are not in the JSON are kept.
 *
 * @package ACFSI
 */

namespace ACFSI;

defined( 'ABSPATH' ) || exit;

/**
 * Layout importer.
 */
class Layout_Importer {

	const FORMAT = 'acf-layout';

	/** Settings never copied from JSON. */
	const RESERVED = array( 'ID', 'id', 'parent', 'menu_order', 'parent_layout', 'prefix', 'value', '_name', '_valid', '_prepare', 'sub_fields', 'layouts', 'key', '_provided', 'fields' );

	/** @var array Target Flexible Content field. */
	private $fc;

	/** @var array Keys reserved during this run. */
	private $used = array();

	/** @var array incoming key => final key (for conditional logic). */
	private $key_map = array();

	/** @var array Backup data collected during apply. */
	private $backup = array();

	/**
	 * @param array $fc Flexible Content field (with layouts + sub fields).
	 */
	public function __construct( array $fc ) {
		$this->fc = $fc;
	}

	/* ---------------------------------------------------------------------
	 * Parsing
	 * ------------------------------------------------------------------- */

	/**
	 * Parse and normalize layout JSON.
	 *
	 * Accepted shapes:
	 * - { "format": "acf-layout", "version": 1, "layouts": [ ... ] }
	 * - a single layout object { "name", "label", "sub_fields": [...] }
	 * - an array of layout objects
	 * - an ACF field group export (layouts of its Flexible Content fields are used)
	 *
	 * @param string $json JSON.
	 * @return array { ok, layouts[], errors[], warnings[] }
	 */
	public static function parse( $json ) {
		$out  = array(
			'ok'       => false,
			'layouts'  => array(),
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
			/* translators: %s: error */
			$out['errors'][] = sprintf( __( 'Invalid JSON: %s', 'flexible-content-layout-importer-for-acf' ), json_last_error_msg() );
			return $out;
		}
		$raw = self::extract_layouts( $data );
		if ( null === $raw || ! $raw ) {
			$out['errors'][] = __( 'Wrong format: no layouts found. Expected { "format": "acf-layout", "version": 1, "layouts": [ ... ] } or an ACF field group export.', 'flexible-content-layout-importer-for-acf' );
			return $out;
		}

		$names = array();
		foreach ( array_values( $raw ) as $i => $layout ) {
			$norm = self::normalize_layout( $layout, sprintf( 'Layout %d', $i + 1 ), $out['errors'], $out['warnings'] );
			if ( ! $norm ) {
				continue;
			}
			if ( isset( $names[ $norm['name'] ] ) ) {
				/* translators: %s: layout name */
				$out['errors'][] = sprintf( __( 'Layout name "%s" appears more than once in the JSON.', 'flexible-content-layout-importer-for-acf' ), $norm['name'] );
				continue;
			}
			$names[ $norm['name'] ] = true;
			$out['layouts'][]       = $norm;
		}
		$out['ok'] = ! $out['errors'] && $out['layouts'];
		return $out;
	}

	/**
	 * Find the layouts list in any supported shape.
	 *
	 * @param mixed $data Decoded JSON.
	 * @return array|null
	 */
	private static function extract_layouts( $data ) {
		if ( ! is_array( $data ) ) {
			return null;
		}
		// Our format, or any object with a "layouts" list that is not itself a field.
		if ( isset( $data['layouts'] ) && is_array( $data['layouts'] ) && ( ! isset( $data['type'] ) || 'flexible_content' === $data['type'] ) ) {
			return array_values( $data['layouts'] );
		}
		// ACF field group export (object or list of groups).
		if ( isset( $data['fields'] ) && isset( $data['key'] ) && 0 === strpos( (string) $data['key'], 'group_' ) ) {
			return self::layouts_in_fields( $data['fields'] );
		}
		if ( wp_is_numeric_array( $data ) && $data ) {
			$first = reset( $data );
			if ( is_array( $first ) && isset( $first['fields'], $first['key'] ) && 0 === strpos( (string) $first['key'], 'group_' ) ) {
				$all = array();
				foreach ( $data as $group ) {
					$all = array_merge( $all, self::layouts_in_fields( isset( $group['fields'] ) ? $group['fields'] : array() ) );
				}
				return $all;
			}
			if ( is_array( $first ) && ( isset( $first['sub_fields'] ) || isset( $first['fields'] ) ) && ! isset( $first['type'] ) ) {
				return $data;
			}
		}
		// Single layout object.
		if ( isset( $data['name'] ) && ( isset( $data['sub_fields'] ) || isset( $data['fields'] ) ) && ! isset( $data['type'] ) ) {
			return array( $data );
		}
		return null;
	}

	/**
	 * Layouts of every Flexible Content field in a field list (recursive).
	 *
	 * @param array $fields Fields.
	 * @return array
	 */
	private static function layouts_in_fields( $fields ) {
		$out = array();
		foreach ( (array) $fields as $f ) {
			if ( isset( $f['type'] ) && 'flexible_content' === $f['type'] && ! empty( $f['layouts'] ) ) {
				$out = array_merge( $out, array_values( (array) $f['layouts'] ) );
			} elseif ( ! empty( $f['sub_fields'] ) ) {
				$out = array_merge( $out, self::layouts_in_fields( $f['sub_fields'] ) );
			}
		}
		return $out;
	}

	/**
	 * Normalize one layout.
	 *
	 * @param mixed  $l        Raw layout.
	 * @param string $where    Context for messages.
	 * @param array  $errors   (out).
	 * @param array  $warnings (out).
	 * @return array|null
	 */
	private static function normalize_layout( $l, $where, &$errors, &$warnings ) {
		if ( ! is_array( $l ) ) {
			$errors[] = $where . ': ' . __( 'must be an object.', 'flexible-content-layout-importer-for-acf' );
			return null;
		}
		$name = isset( $l['name'] ) ? self::clean_name( $l['name'] ) : '';
		if ( '' === $name && ! empty( $l['label'] ) ) {
			$name = self::clean_name( str_replace( '-', '_', sanitize_title( $l['label'] ) ) );
		}
		if ( '' === $name ) {
			$errors[] = $where . ': ' . __( 'missing "name".', 'flexible-content-layout-importer-for-acf' );
			return null;
		}
		$where .= ' "' . $name . '"';
		$provided = array();
		foreach ( array( 'label', 'display', 'min', 'max' ) as $k ) {
			if ( isset( $l[ $k ] ) ) {
				$provided[] = $k;
			}
		}
		$subs = isset( $l['sub_fields'] ) ? $l['sub_fields'] : ( isset( $l['fields'] ) ? $l['fields'] : array() );
		if ( ! is_array( $subs ) ) {
			$errors[] = $where . ': ' . __( '"sub_fields" must be an array.', 'flexible-content-layout-importer-for-acf' );
			return null;
		}
		$display = isset( $l['display'] ) && in_array( $l['display'], array( 'block', 'table', 'row' ), true ) ? $l['display'] : 'block';
		return array(
			'key'        => isset( $l['key'] ) && is_string( $l['key'] ) && 0 === strpos( $l['key'], 'layout_' ) ? self::clean_key( $l['key'] ) : '',
			'name'       => $name,
			'label'      => ! empty( $l['label'] ) ? sanitize_text_field( $l['label'] ) : ucwords( str_replace( array( '_', '-' ), ' ', $name ) ),
			'display'    => $display,
			'min'        => isset( $l['min'] ) && '' !== $l['min'] ? absint( $l['min'] ) : '',
			'max'        => isset( $l['max'] ) && '' !== $l['max'] ? absint( $l['max'] ) : '',
			'_provided'  => $provided,
			'sub_fields' => self::normalize_fields( array_values( $subs ), $where, $errors, $warnings ),
		);
	}

	/**
	 * Normalize a sibling list of fields.
	 *
	 * @param array  $fields   Fields.
	 * @param string $where    Context.
	 * @param array  $errors   (out).
	 * @param array  $warnings (out).
	 * @return array
	 */
	private static function normalize_fields( $fields, $where, &$errors, &$warnings ) {
		$out   = array();
		$names = array();
		$keys  = array();
		foreach ( $fields as $i => $f ) {
			$ctx = $where . ' › field ' . ( $i + 1 );
			if ( ! is_array( $f ) || empty( $f['type'] ) || ! is_string( $f['type'] ) ) {
				$errors[] = $ctx . ': ' . __( 'missing "type".', 'flexible-content-layout-importer-for-acf' );
				continue;
			}
			$type = sanitize_key( $f['type'] );
			if ( ! acf_get_field_type( $type ) ) {
				/* translators: %s: type */
				$errors[] = $ctx . ': ' . sprintf( __( 'unknown field type "%s".', 'flexible-content-layout-importer-for-acf' ), $type );
				continue;
			}
			$holds = ! in_array( $type, array( 'tab', 'message', 'accordion' ), true );
			$name  = isset( $f['name'] ) ? self::clean_name( $f['name'] ) : '';
			if ( '' === $name && $holds && ! empty( $f['label'] ) ) {
				$name = self::clean_name( str_replace( '-', '_', sanitize_title( $f['label'] ) ) );
			}
			if ( '' === $name && $holds ) {
				$errors[] = $ctx . ': ' . __( 'missing "name".', 'flexible-content-layout-importer-for-acf' );
				continue;
			}
			$ctx = $where . ' › ' . ( $name ? $name : $type );
			if ( $name && isset( $names[ $name ] ) ) {
				/* translators: %s: name */
				$errors[] = $ctx . ': ' . sprintf( __( 'duplicate field name "%s" at the same level.', 'flexible-content-layout-importer-for-acf' ), $name );
				continue;
			}
			$key = isset( $f['key'] ) && is_string( $f['key'] ) && 0 === strpos( $f['key'], 'field_' ) ? self::clean_key( $f['key'] ) : '';
			if ( $key && isset( $keys[ $key ] ) ) {
				/* translators: %s: key */
				$warnings[] = $ctx . ': ' . sprintf( __( 'duplicate key "%s" in the JSON — a new key will be generated.', 'flexible-content-layout-importer-for-acf' ), $key );
				$key        = '';
			}
			$names[ $name ] = true;
			if ( $key ) {
				$keys[ $key ] = true;
			}

			// Copy remaining settings, sanitized (HTML allowed in strings like instructions/message).
			$settings = array();
			foreach ( $f as $k => $v ) {
				if ( in_array( $k, self::RESERVED, true ) || in_array( $k, array( 'type', 'name', 'label' ), true ) ) {
					continue;
				}
				$settings[ sanitize_key( $k ) ] = self::clean_setting( $v );
			}
			$provided = array_merge( array( 'type', 'name' ), array_keys( $settings ) );
			if ( isset( $f['label'] ) ) {
				$provided[] = 'label';
			}

			$field = array_merge(
				$settings,
				array(
					'key'       => $key,
					'type'      => $type,
					'name'      => $name,
					'label'     => isset( $f['label'] ) ? sanitize_text_field( $f['label'] ) : ucwords( str_replace( array( '_', '-' ), ' ', $name ) ),
					'_provided' => $provided,
				)
			);

			if ( in_array( $type, array( 'repeater', 'group' ), true ) ) {
				$field['sub_fields'] = self::normalize_fields( array_values( (array) ( isset( $f['sub_fields'] ) ? $f['sub_fields'] : array() ) ), $ctx, $errors, $warnings );
			}
			if ( 'flexible_content' === $type ) {
				$layouts = array();
				foreach ( array_values( (array) ( isset( $f['layouts'] ) ? $f['layouts'] : array() ) ) as $j => $nl ) {
					$n = self::normalize_layout( $nl, $ctx . ' › layout ' . ( $j + 1 ), $errors, $warnings );
					if ( $n ) {
						$layouts[] = $n;
					}
				}
				$field['layouts'] = $layouts;
			}
			if ( 'clone' === $type ) {
				$warnings[] = $ctx . ': ' . __( 'clone fields reference other fields by key — check the "clone" setting after import.', 'flexible-content-layout-importer-for-acf' );
			}
			$out[] = $field;
		}
		return $out;
	}

	/**
	 * @param mixed $v Setting value.
	 * @return mixed
	 */
	private static function clean_setting( $v ) {
		if ( is_array( $v ) ) {
			$o = array();
			foreach ( $v as $k => $item ) {
				$o[ is_int( $k ) ? $k : sanitize_text_field( $k ) ] = self::clean_setting( $item );
			}
			return $o;
		}
		if ( is_string( $v ) ) {
			return wp_kses_post( $v );
		}
		return is_scalar( $v ) || null === $v ? $v : '';
	}

	/**
	 * @param mixed $n Name.
	 * @return string
	 */
	private static function clean_name( $n ) {
		return is_scalar( $n ) ? trim( preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $n ) ) : '';
	}

	/**
	 * @param string $k Key.
	 * @return string
	 */
	private static function clean_key( $k ) {
		return preg_replace( '/[^A-Za-z0-9_]/', '', $k );
	}

	/* ---------------------------------------------------------------------
	 * Planning (dry): what will change
	 * ------------------------------------------------------------------- */

	/**
	 * Build the change plan for the given decisions.
	 *
	 * @param array $layouts   Normalized layouts.
	 * @param array $decisions name => { action: add|merge|rename|skip, new_name, new_label }.
	 * @return array { ok, errors[], layouts[] }
	 */
	public function plan( array $layouts, array $decisions = array() ) {
		$this->used    = array();
		$this->key_map = array();
		$errors        = array();
		$result        = array();
		$taken_names   = array();
		foreach ( (array) $this->fc['layouts'] as $l ) {
			$taken_names[ $l['name'] ] = true;
			$this->used[ $l['key'] ]   = true;
		}

		foreach ( $layouts as $layout ) {
			$name     = $layout['name'];
			$existing = Schema::get_layout( $this->fc, $name );
			$d        = isset( $decisions[ $name ] ) && is_array( $decisions[ $name ] ) ? $decisions[ $name ] : array();
			$action   = isset( $d['action'] ) ? sanitize_key( $d['action'] ) : ( $existing ? 'merge' : 'add' );
			if ( ! in_array( $action, array( 'add', 'merge', 'rename', 'skip' ), true ) ) {
				$action = $existing ? 'merge' : 'add';
			}
			if ( ! $existing && 'merge' === $action ) {
				$action = 'add';
			}

			$entry = array(
				'name'           => $name,
				'label'          => $layout['label'],
				'exists'         => (bool) $existing,
				'existing_label' => $existing ? $existing['label'] : '',
				'suggested_name' => $this->suggest_name( $name, $taken_names ),
				'action'         => $action,
				'final_name'     => $name,
				'final_label'    => $layout['label'],
				'items'          => array(),
				'warnings'       => array(),
				'counts'         => array(
					'create' => 0,
					'update' => 0,
					'keep'   => 0,
					'rekey'  => 0,
				),
				'ops'            => array(),
			);

			if ( 'skip' === $action ) {
				$result[] = $entry;
				continue;
			}

			if ( 'add' === $action && $existing ) {
				/* translators: %s: layout */
				$errors[]            = sprintf( __( 'Layout "%s" already exists — choose Update existing, Add as copy, or Skip.', 'flexible-content-layout-importer-for-acf' ), $name );
				$entry['warnings'][] = __( 'Layout already exists.', 'flexible-content-layout-importer-for-acf' );
				$result[]            = $entry;
				continue;
			}

			if ( 'rename' === $action ) {
				$new_name = isset( $d['new_name'] ) ? self::clean_name( $d['new_name'] ) : $entry['suggested_name'];
				if ( '' === $new_name || isset( $taken_names[ $new_name ] ) ) {
					/* translators: %s: name */
					$errors[] = sprintf( __( 'Layout name "%s" is empty or already used — pick another name.', 'flexible-content-layout-importer-for-acf' ), $new_name );
					$entry['warnings'][] = __( 'New layout name is not available.', 'flexible-content-layout-importer-for-acf' );
					$result[]            = $entry;
					continue;
				}
				$entry['final_name']  = $new_name;
				$entry['final_label'] = ! empty( $d['new_label'] ) ? sanitize_text_field( $d['new_label'] ) : $layout['label'] . ' (copy)';
			}

			if ( 'merge' === $action ) {
				$entry['layout_key'] = $existing['key'];
				$layout_changes      = array();
				foreach ( $layout['_provided'] as $k ) {
					if ( (string) $existing[ $k ] !== (string) $layout[ $k ] ) {
						$layout_changes[] = array(
							'setting' => $k,
							'old'     => $existing[ $k ],
							'new'     => $layout[ $k ],
						);
					}
				}
				$entry['layout_changes'] = $layout_changes;
				$entry['ops']            = $this->plan_siblings( $layout['sub_fields'], (array) $existing['sub_fields'], $name );
			} else {
				list( $lkey, $note ) = $this->assign_key( $layout['key'], 'layout_', 'L|' . $entry['final_name'] );
				$entry['layout_key'] = $lkey;
				$entry['new_layout'] = array(
					'key'     => $lkey,
					'name'    => $entry['final_name'],
					'label'   => $entry['final_label'],
					'display' => $layout['display'],
					'min'     => $layout['min'],
					'max'     => $layout['max'],
				);
				if ( $note ) {
					$entry['warnings'][] = $note;
				}
				$entry['ops'] = array();
				foreach ( $layout['sub_fields'] as $f ) {
					$entry['ops'][] = $this->create_op( $f, $entry['final_name'] );
				}
				$taken_names[ $entry['final_name'] ] = true;
			}
			$result[] = $entry;
		}

		// Second pass: remap conditional logic to final keys, then build display rows.
		foreach ( $result as &$entry ) {
			$this->remap_ops( $entry['ops'] );
			$this->flatten( $entry['ops'], $entry );
			if ( ! empty( $entry['layout_changes'] ) ) {
				foreach ( $entry['layout_changes'] as $c ) {
					array_unshift(
						$entry['items'],
						array(
							'path'     => $entry['name'],
							'op'       => 'update',
							'type'     => 'layout',
							'key'      => $entry['layout_key'],
							'details'  => array( sprintf( '%s: "%s" → "%s"', $c['setting'], $c['old'], $c['new'] ) ),
							'warnings' => array(),
						)
					);
				}
			}
		}
		unset( $entry );

		return array(
			'ok'      => empty( $errors ),
			'errors'  => $errors,
			'layouts' => $result,
		);
	}

	/**
	 * Plan a sibling list against existing siblings.
	 *
	 * @param array  $incoming Incoming fields.
	 * @param array  $existing Existing fields.
	 * @param string $path     Display path.
	 * @return array ops
	 */
	private function plan_siblings( array $incoming, array $existing, $path ) {
		$by_key  = array();
		$by_name = array();
		foreach ( $existing as $e ) {
			$by_key[ $e['key'] ] = $e;
			if ( '' !== $e['name'] ) {
				$by_name[ $e['name'] ] = $e;
			}
			$this->used[ $e['key'] ] = true;
		}
		$ops     = array();
		$matched = array();
		$order   = count( $existing );
		foreach ( $incoming as $f ) {
			$match = null;
			if ( $f['key'] && isset( $by_key[ $f['key'] ] ) ) {
				$match = $by_key[ $f['key'] ];
			} elseif ( '' !== $f['name'] && isset( $by_name[ $f['name'] ] ) ) {
				$match = $by_name[ $f['name'] ];
			}
			if ( $match && ! isset( $matched[ $match['key'] ] ) ) {
				$matched[ $match['key'] ] = true;
				$ops[]                    = $this->update_op( $f, $match, $path );
			} else {
				$op          = $this->create_op( $f, $path );
				$op['order'] = $order++;
				$ops[]       = $op;
			}
		}
		foreach ( $existing as $e ) {
			if ( ! isset( $matched[ $e['key'] ] ) ) {
				$ops[] = array(
					'op'    => 'keep',
					'path'  => $path . ' › ' . ( $e['name'] ? $e['name'] : $e['type'] ),
					'key'   => $e['key'],
					'type'  => $e['type'],
					'notes' => array( __( 'Not in JSON — kept unchanged', 'flexible-content-layout-importer-for-acf' ) ),
				);
			}
		}
		return $ops;
	}

	/**
	 * Op for a brand new field (recursive tree, keys assigned).
	 *
	 * @param array  $f    Normalized field.
	 * @param string $path Path.
	 * @return array
	 */
	private function create_op( array $f, $path ) {
		$p                   = $path . ' › ' . ( $f['name'] ? $f['name'] : $f['type'] );
		list( $key, $note )  = $this->assign_key( $f['key'], 'field_', 'F|' . $p );
		if ( $f['key'] ) {
			$this->key_map[ $f['key'] ] = $key;
		}
		$op = array(
			'op'       => 'create',
			'path'     => $p,
			'key'      => $key,
			'type'     => $f['type'],
			'field'    => $f,
			'notes'    => $note ? array( $note ) : array(),
			'warnings' => array(),
			'rekey'    => (bool) $note,
			'children' => array(),
			'layouts'  => array(),
			'order'    => 0,
		);
		foreach ( isset( $f['sub_fields'] ) ? $f['sub_fields'] : array() as $i => $c ) {
			$child          = $this->create_op( $c, $p );
			$child['order'] = $i;
			$op['children'][] = $child;
		}
		foreach ( isset( $f['layouts'] ) ? $f['layouts'] : array() as $nl ) {
			list( $lkey ) = $this->assign_key( $nl['key'], 'layout_', 'L|' . $p . '|' . $nl['name'] );
			$lop          = array(
				'op'     => 'create',
				'layout' => array(
					'key'     => $lkey,
					'name'    => $nl['name'],
					'label'   => $nl['label'],
					'display' => $nl['display'],
					'min'     => $nl['min'],
					'max'     => $nl['max'],
				),
				'ops'    => array(),
			);
			foreach ( $nl['sub_fields'] as $i => $c ) {
				$child          = $this->create_op( $c, $p . ' › ' . $nl['name'] );
				$child['order'] = $i;
				$lop['ops'][]   = $child;
			}
			$op['layouts'][] = $lop;
		}
		return $op;
	}

	/**
	 * Op for updating an existing field with incoming settings.
	 *
	 * @param array  $f    Incoming field.
	 * @param array  $e    Existing field.
	 * @param string $path Path.
	 * @return array
	 */
	private function update_op( array $f, array $e, $path ) {
		$p        = $path . ' › ' . ( $e['name'] ? $e['name'] : $e['type'] );
		$changes  = array();
		$notes    = array();
		$warnings = array();

		if ( $f['key'] && $f['key'] !== $e['key'] ) {
			/* translators: 1: incoming key 2: existing key */
			$notes[] = sprintf( __( 'Matched by name. JSON key %1$s ignored — existing key %2$s kept.', 'flexible-content-layout-importer-for-acf' ), $f['key'], $e['key'] );
		}
		if ( $f['key'] ) {
			$this->key_map[ $f['key'] ] = $e['key'];
		}

		foreach ( $f['_provided'] as $k ) {
			if ( in_array( $k, self::RESERVED, true ) ) {
				continue;
			}
			$old = isset( $e[ $k ] ) ? $e[ $k ] : null;
			$new = $f[ $k ];
			if ( self::norm( $old ) !== self::norm( $new ) ) {
				$changes[ $k ] = array(
					'old' => $old,
					'new' => $new,
				);
			}
		}
		if ( isset( $changes['type'] ) ) {
			/* translators: 1: old type 2: new type */
			$warnings[] = sprintf( __( 'Type changes from "%1$s" to "%2$s" — content already saved in this field may not display correctly.', 'flexible-content-layout-importer-for-acf' ), $e['type'], $f['type'] );
		}
		if ( isset( $changes['name'] ) ) {
			$warnings[] = __( 'Field name changes — content saved under the old name will no longer be shown.', 'flexible-content-layout-importer-for-acf' );
		}

		$op = array(
			'op'          => 'update',
			'path'        => $p,
			'key'         => $e['key'],
			'type'        => $f['type'],
			'changes'     => $changes,
			'notes'       => $notes,
			'warnings'    => $warnings,
			'children'    => array(),
			'layouts'     => array(),
		);

		$type = isset( $changes['type'] ) ? $f['type'] : $e['type'];
		if ( in_array( $type, array( 'repeater', 'group' ), true ) && isset( $f['sub_fields'] ) ) {
			$op['children'] = $this->plan_siblings( $f['sub_fields'], isset( $e['sub_fields'] ) ? (array) $e['sub_fields'] : array(), $p );
		}
		if ( 'flexible_content' === $type && isset( $f['layouts'] ) ) {
			$existing_layouts = isset( $e['layouts'] ) ? (array) $e['layouts'] : array();
			foreach ( $existing_layouts as $el ) {
				$this->used[ $el['key'] ] = true;
			}
			foreach ( $f['layouts'] as $nl ) {
				$match = null;
				foreach ( $existing_layouts as $el ) {
					if ( $el['name'] === $nl['name'] ) {
						$match = $el;
					}
				}
				if ( $match ) {
					$op['layouts'][] = array(
						'op'     => 'merge',
						'layout' => $match,
						'ops'    => $this->plan_siblings( $nl['sub_fields'], (array) $match['sub_fields'], $p . ' › ' . $nl['name'] ),
					);
				} else {
					list( $lkey ) = $this->assign_key( $nl['key'], 'layout_', 'L|' . $p . '|' . $nl['name'] );
					$lop          = array(
						'op'     => 'create',
						'layout' => array(
							'key'     => $lkey,
							'name'    => $nl['name'],
							'label'   => $nl['label'],
							'display' => $nl['display'],
							'min'     => $nl['min'],
							'max'     => $nl['max'],
						),
						'ops'    => array(),
					);
					foreach ( $nl['sub_fields'] as $i => $c ) {
						$child          = $this->create_op( $c, $p . ' › ' . $nl['name'] );
						$child['order'] = $i;
						$lop['ops'][]   = $child;
					}
					$op['layouts'][] = $lop;
				}
			}
		}
		if ( ! $changes && ! $this->has_changes( $op ) ) {
			$op['op'] = 'same';
		}
		return $op;
	}

	/**
	 * Any change below this op?
	 *
	 * @param array $op Op.
	 * @return bool
	 */
	private function has_changes( array $op ) {
		foreach ( $op['children'] as $c ) {
			if ( in_array( $c['op'], array( 'create', 'update' ), true ) ) {
				return true;
			}
		}
		foreach ( $op['layouts'] as $l ) {
			if ( 'create' === $l['op'] ) {
				return true;
			}
			foreach ( $l['ops'] as $c ) {
				if ( in_array( $c['op'], array( 'create', 'update' ), true ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Remap conditional_logic field references to final keys.
	 *
	 * @param array $ops Ops (by ref).
	 */
	private function remap_ops( array &$ops ) {
		foreach ( $ops as &$op ) {
			if ( 'create' === $op['op'] && ! empty( $op['field']['conditional_logic'] ) ) {
				$op['field']['conditional_logic'] = $this->remap_logic( $op['field']['conditional_logic'] );
			}
			if ( 'update' === $op['op'] && isset( $op['changes']['conditional_logic'] ) ) {
				$op['changes']['conditional_logic']['new'] = $this->remap_logic( $op['changes']['conditional_logic']['new'] );
			}
			if ( ! empty( $op['children'] ) ) {
				$this->remap_ops( $op['children'] );
			}
			if ( ! empty( $op['layouts'] ) ) {
				foreach ( $op['layouts'] as &$l ) {
					$this->remap_ops( $l['ops'] );
				}
				unset( $l );
			}
		}
	}

	/**
	 * @param mixed $logic Conditional logic.
	 * @return mixed
	 */
	private function remap_logic( $logic ) {
		if ( ! is_array( $logic ) ) {
			return $logic;
		}
		foreach ( $logic as &$group ) {
			foreach ( (array) $group as &$rule ) {
				if ( isset( $rule['field'] ) && isset( $this->key_map[ $rule['field'] ] ) ) {
					$rule['field'] = $this->key_map[ $rule['field'] ];
				}
			}
			unset( $rule );
		}
		return $logic;
	}

	/**
	 * Flatten ops into display rows + counts.
	 *
	 * @param array $ops   Ops.
	 * @param array $entry (in/out) layout entry.
	 */
	private function flatten( array $ops, array &$entry ) {
		foreach ( $ops as $op ) {
			$details = array();
			if ( 'create' === $op['op'] ) {
				$details[] = sprintf( 'New %s field "%s"', $op['type'], $op['field']['label'] );
			}
			if ( 'update' === $op['op'] ) {
				foreach ( $op['changes'] as $k => $c ) {
					$details[] = sprintf( '%s: %s → %s', $k, self::short( $c['old'] ), self::short( $c['new'] ) );
				}
				if ( ! $op['changes'] ) {
					$details[] = __( 'Settings unchanged (changes below)', 'flexible-content-layout-importer-for-acf' );
				}
			}
			$entry['items'][] = array(
				'path'     => $op['path'],
				'op'       => $op['op'],
				'type'     => $op['type'],
				'key'      => $op['key'],
				'details'  => array_merge( $details, isset( $op['notes'] ) ? $op['notes'] : array() ),
				'warnings' => isset( $op['warnings'] ) ? $op['warnings'] : array(),
			);
			if ( isset( $entry['counts'][ $op['op'] ] ) ) {
				++$entry['counts'][ $op['op'] ];
			}
			if ( ! empty( $op['rekey'] ) ) {
				++$entry['counts']['rekey'];
			}
			if ( ! empty( $op['warnings'] ) ) {
				$entry['warnings'] = array_merge( $entry['warnings'], $op['warnings'] );
			}
			if ( ! empty( $op['children'] ) ) {
				$this->flatten( $op['children'], $entry );
			}
			foreach ( isset( $op['layouts'] ) ? $op['layouts'] : array() as $l ) {
				if ( 'create' === $l['op'] ) {
					$entry['items'][] = array(
						'path'     => $op['path'] . ' › ' . $l['layout']['name'],
						'op'       => 'create',
						'type'     => 'layout',
						'key'      => $l['layout']['key'],
						'details'  => array( sprintf( 'New nested layout "%s"', $l['layout']['label'] ) ),
						'warnings' => array(),
					);
				}
				$this->flatten( $l['ops'], $entry );
			}
		}
	}

	/* ---------------------------------------------------------------------
	 * Apply
	 * ------------------------------------------------------------------- */

	/**
	 * Apply the plan.
	 *
	 * @param array $layouts   Normalized layouts.
	 * @param array $decisions Decisions.
	 * @return array|\WP_Error Report.
	 */
	public function apply( array $layouts, array $decisions ) {
		if ( empty( $this->fc['ID'] ) ) {
			return new \WP_Error( 'acfsi_local', __( 'This Flexible Content field is registered in PHP or local JSON and is not stored in the database, so it cannot be edited here. In ACF → Field Groups, sync the group first.', 'flexible-content-layout-importer-for-acf' ) );
		}
		$plan = $this->plan( $layouts, $decisions );
		if ( ! $plan['ok'] ) {
			return new \WP_Error( 'acfsi_plan', implode( "\n", $plan['errors'] ) );
		}

		$fc_raw       = acf_get_field( $this->fc['key'] );
		$this->backup = array(
			'fc'       => self::strip( $fc_raw ),
			'modified' => array(),
			'created'  => array(),
		);

		// 1. Layout list on the Flexible Content field.
		$fc_layouts = array();
		foreach ( (array) $fc_raw['layouts'] as $l ) {
			unset( $l['sub_fields'] );
			$fc_layouts[ $l['key'] ] = $l;
		}
		foreach ( $plan['layouts'] as $entry ) {
			if ( 'skip' === $entry['action'] ) {
				continue;
			}
			if ( 'merge' === $entry['action'] ) {
				foreach ( isset( $entry['layout_changes'] ) ? $entry['layout_changes'] : array() as $c ) {
					$fc_layouts[ $entry['layout_key'] ][ $c['setting'] ] = $c['new'];
				}
			} else {
				$fc_layouts[ $entry['layout_key'] ] = $entry['new_layout'];
			}
		}
		$fc_save            = self::strip( $fc_raw );
		$fc_save['layouts'] = $fc_layouts;
		acf_update_field( $fc_save );

		// 2. Fields.
		$report = array(
			'field'   => $this->fc['label'],
			'layouts' => array(),
		);
		foreach ( $plan['layouts'] as $entry ) {
			if ( 'skip' === $entry['action'] ) {
				$report['layouts'][] = array(
					'name'   => $entry['name'],
					'action' => 'skip',
					'counts' => $entry['counts'],
				);
				continue;
			}
			$this->exec_ops( $entry['ops'], (int) $fc_raw['ID'], $entry['layout_key'] );
			$report['layouts'][] = array(
				'name'       => $entry['final_name'],
				'label'      => $entry['final_label'],
				'action'     => $entry['action'],
				'counts'     => $entry['counts'],
				'warnings'   => $entry['warnings'],
				'items'      => $entry['items'],
				'layout_key' => $entry['layout_key'],
			);
		}

		$this->touch_group( (int) $fc_raw['ID'] );

		$summary = array();
		foreach ( $report['layouts'] as $l ) {
			$summary[] = $l['name'] . ' (' . $l['action'] . ')';
		}
		$report['history'] = History::add(
			array(
				'type'         => 'layout',
				'object_id'    => (int) $fc_raw['ID'],
				'object_label' => $this->fc['label'] . ( ! empty( $this->fc['group_title'] ) ? ' — ' . $this->fc['group_title'] : '' ) . ' [' . $this->fc['key'] . ']',
				'summary'      => implode( "\n", $summary ),
				'backup'       => $this->backup,
				'report'       => array(
					'layouts' => array_map(
						static function ( $l ) {
							return array(
								'name'   => $l['name'],
								'action' => $l['action'],
								'counts' => $l['counts'],
							);
						},
						$report['layouts']
					),
				),
			)
		);

		do_action( 'acfsi_layouts_imported', $this->fc['key'], $report );
		return $report;
	}

	/**
	 * Execute ops under a parent.
	 *
	 * @param array       $ops           Ops.
	 * @param int         $parent_id     Parent field (or group) ID.
	 * @param string|null $parent_layout Layout key when parent is a Flexible Content field.
	 */
	private function exec_ops( array $ops, $parent_id, $parent_layout ) {
		foreach ( $ops as $op ) {
			if ( 'create' === $op['op'] ) {
				$this->save_new( $op, $parent_id, $parent_layout );
			} elseif ( in_array( $op['op'], array( 'update', 'same' ), true ) ) {
				$this->save_update( $op );
			}
		}
	}

	/**
	 * Create a field (and its children).
	 *
	 * @param array       $op            Create op.
	 * @param int         $parent_id     Parent ID.
	 * @param string|null $parent_layout Layout key.
	 */
	private function save_new( array $op, $parent_id, $parent_layout ) {
		$field = $op['field'];
		unset( $field['sub_fields'], $field['_provided'] );
		$field['key']        = $op['key'];
		$field['parent']     = $parent_id;
		$field['menu_order'] = (int) $op['order'];
		if ( $parent_layout ) {
			$field['parent_layout'] = $parent_layout;
		}
		if ( ! empty( $op['layouts'] ) ) {
			$field['layouts'] = array();
			foreach ( $op['layouts'] as $l ) {
				$field['layouts'][ $l['layout']['key'] ] = $l['layout'];
			}
		} else {
			unset( $field['layouts'] );
		}
		$field = function_exists( 'acf_get_valid_field' ) ? acf_get_valid_field( $field ) : acf_validate_field( $field );
		$saved = acf_update_field( $field );
		if ( empty( $saved['ID'] ) ) {
			return;
		}
		$this->backup['created'][] = array(
			'key' => $saved['key'],
			'ID'  => (int) $saved['ID'],
		);
		foreach ( $op['children'] as $child ) {
			$this->save_new( $child, (int) $saved['ID'], null );
		}
		foreach ( $op['layouts'] as $l ) {
			foreach ( $l['ops'] as $child ) {
				$this->save_new( $child, (int) $saved['ID'], $l['layout']['key'] );
			}
		}
	}

	/**
	 * Update an existing field's settings (and recurse).
	 *
	 * @param array $op Update op.
	 */
	private function save_update( array $op ) {
		$field = acf_get_field( $op['key'] );
		if ( ! $field || empty( $field['ID'] ) ) {
			return;
		}
		$needs_save = ! empty( $op['changes'] );
		$layouts    = array();
		foreach ( (array) ( isset( $field['layouts'] ) ? $field['layouts'] : array() ) as $l ) {
			unset( $l['sub_fields'] );
			$layouts[ $l['key'] ] = $l;
		}
		foreach ( $op['layouts'] as $l ) {
			if ( 'create' === $l['op'] ) {
				$layouts[ $l['layout']['key'] ] = $l['layout'];
				$needs_save                     = true;
			}
		}
		if ( $needs_save ) {
			$this->backup['modified'][] = self::strip( $field );
			$save                       = self::strip( $field );
			foreach ( $op['changes'] as $k => $c ) {
				$save[ $k ] = $c['new'];
			}
			if ( 'flexible_content' === $save['type'] ) {
				$save['layouts'] = $layouts;
			}
			acf_update_field( $save );
		}
		$this->exec_ops( $op['children'], (int) $field['ID'], null );
		foreach ( $op['layouts'] as $l ) {
			$this->exec_ops( $l['ops'], (int) $field['ID'], $l['layout']['key'] );
		}
	}

	/**
	 * Re-save the root field group so ACF bumps "modified" and writes local JSON if enabled.
	 *
	 * @param int $field_id Field ID.
	 */
	private function touch_group( $field_id ) {
		$id = $field_id;
		for ( $i = 0; $i < 20 && $id; $i++ ) {
			$post = get_post( $id );
			if ( ! $post ) {
				return;
			}
			if ( 'acf-field-group' === $post->post_type ) {
				$group = acf_get_field_group( $post->ID );
				if ( $group ) {
					acf_update_field_group( $group );
				}
				return;
			}
			$id = (int) $post->post_parent;
		}
	}

	/**
	 * Undo a layout import.
	 *
	 * @param array $backup Backup.
	 * @return string|\WP_Error
	 */
	public static function revert( $backup ) {
		if ( empty( $backup['fc']['ID'] ) ) {
			return new \WP_Error( 'acfsi_backup', __( 'Backup is incomplete.', 'flexible-content-layout-importer-for-acf' ) );
		}
		// Delete only the fields this import created (children first).
		foreach ( array_reverse( (array) $backup['created'] ) as $c ) {
			if ( ! empty( $c['ID'] ) && get_post( (int) $c['ID'] ) ) {
				acf_delete_field( (int) $c['ID'] );
			}
		}
		foreach ( array_reverse( (array) $backup['modified'] ) as $field ) {
			if ( ! empty( $field['ID'] ) && get_post( (int) $field['ID'] ) ) {
				acf_update_field( $field );
			}
		}
		acf_update_field( $backup['fc'] );
		$self = new self( $backup['fc'] );
		$self->touch_group( (int) $backup['fc']['ID'] );
		/* translators: %s: field label */
		return sprintf( __( 'Layouts of "%s" were restored. Fields added by the import were removed; updated fields got their old settings back.', 'flexible-content-layout-importer-for-acf' ), $backup['fc']['label'] );
	}

	/* ---------------------------------------------------------------------
	 * Export (layout -> JSON)
	 * ------------------------------------------------------------------- */

	/**
	 * Export one layout of a Flexible Content field as layout JSON.
	 *
	 * @param array  $fc   Field.
	 * @param string $name Layout name.
	 * @return array|null
	 */
	public static function export_layout( $fc, $name ) {
		$layout = Schema::get_layout( $fc, $name );
		if ( ! $layout ) {
			return null;
		}
		return array(
			'format'  => self::FORMAT,
			'version' => 1,
			'layouts' => array(
				array(
					'key'        => $layout['key'],
					'name'       => $layout['name'],
					'label'      => $layout['label'],
					'display'    => $layout['display'],
					'sub_fields' => self::export_fields( (array) $layout['sub_fields'] ),
				),
			),
		);
	}

	/**
	 * @param array $fields Fields.
	 * @return array
	 */
	private static function export_fields( array $fields ) {
		$out = array();
		foreach ( $fields as $f ) {
			$clean = $f;
			foreach ( array( 'ID', 'id', 'parent', 'menu_order', 'parent_layout', 'prefix', 'value', '_name', '_valid', '_prepare', 'class' ) as $k ) {
				unset( $clean[ $k ] );
			}
			if ( isset( $f['sub_fields'] ) ) {
				$clean['sub_fields'] = self::export_fields( (array) $f['sub_fields'] );
			}
			if ( isset( $f['layouts'] ) ) {
				$clean['layouts'] = array();
				foreach ( (array) $f['layouts'] as $l ) {
					$l['sub_fields']     = self::export_fields( isset( $l['sub_fields'] ) ? (array) $l['sub_fields'] : array() );
					$clean['layouts'][] = $l;
				}
			}
			$out[] = $clean;
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------- */

	/**
	 * Reserve an existing key or generate a new one.
	 *
	 * New keys are derived from the target field + path (not random), so the key shown in the
	 * preview is exactly the key that gets saved when the user confirms.
	 *
	 * @param string $candidate Wanted key.
	 * @param string $prefix    field_|layout_.
	 * @param string $seed      Stable seed (layout/field path).
	 * @return array { key, note|null }
	 */
	private function assign_key( $candidate, $prefix, $seed = '' ) {
		if ( $candidate && ! $this->key_taken( $candidate ) ) {
			$this->used[ $candidate ] = true;
			return array( $candidate, null );
		}
		$attempt = 0;
		do {
			$new = $prefix . substr( md5( $this->fc['key'] . '|' . $seed . '|' . $candidate . '|' . $attempt ), 0, 13 );
			++$attempt;
		} while ( $this->key_taken( $new ) );
		$this->used[ $new ] = true;
		/* translators: 1: old key 2: new key */
		return array( $new, $candidate ? sprintf( __( 'Key %1$s already exists — will be saved as %2$s', 'flexible-content-layout-importer-for-acf' ), $candidate, $new ) : null );
	}

	/**
	 * @param string $key Key.
	 * @return bool
	 */
	private function key_taken( $key ) {
		if ( isset( $this->used[ $key ] ) ) {
			return true;
		}
		return 0 === strpos( $key, 'field_' ) && (bool) acf_get_field( $key );
	}

	/**
	 * Suggest a free layout name: hero_section_2, _3...
	 *
	 * @param string $name  Name.
	 * @param array  $taken Taken names.
	 * @return string
	 */
	private function suggest_name( $name, $taken ) {
		if ( ! isset( $taken[ $name ] ) ) {
			return $name;
		}
		$n = 2;
		while ( isset( $taken[ $name . '_' . $n ] ) ) {
			++$n;
		}
		return $name . '_' . $n;
	}

	/**
	 * Remove loaded children / runtime keys before saving a field.
	 *
	 * @param array $field Field.
	 * @return array
	 */
	private static function strip( $field ) {
		unset( $field['sub_fields'], $field['_provided'], $field['value'], $field['_valid'], $field['group_title'], $field['group_key'] );
		if ( isset( $field['layouts'] ) && is_array( $field['layouts'] ) ) {
			$layouts = array();
			foreach ( $field['layouts'] as $l ) {
				unset( $l['sub_fields'] );
				$layouts[ $l['key'] ] = $l;
			}
			$field['layouts'] = $layouts;
		}
		return $field;
	}

	/**
	 * @param mixed $v Value.
	 * @return string
	 */
	private static function norm( $v ) {
		if ( is_bool( $v ) ) {
			$v = (int) $v;
		}
		if ( is_array( $v ) ) {
			return wp_json_encode( map_deep( $v, 'strval' ) );
		}
		return null === $v ? '' : (string) $v;
	}

	/**
	 * @param mixed $v Value.
	 * @return string
	 */
	private static function short( $v ) {
		$s = is_array( $v ) ? wp_json_encode( $v ) : ( is_bool( $v ) ? ( $v ? 'true' : 'false' ) : (string) $v );
		if ( '' === $s ) {
			$s = '(empty)';
		}
		return mb_strlen( $s ) > 70 ? mb_substr( $s, 0, 69 ) . '…' : '"' . $s . '"';
	}
}
