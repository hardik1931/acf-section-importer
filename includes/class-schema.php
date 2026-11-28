<?php
/**
 * Reads ACF field definitions: finds Flexible Content fields, layouts and sub fields by NAME.
 *
 * @package ACFSI
 */

namespace ACFSI;

defined( 'ABSPATH' ) || exit;

/**
 * Field schema helper.
 */
class Schema {

	/**
	 * All Flexible Content fields attached (by location rules) to a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array[] Field arrays (with layouts + sub_fields loaded), each with extra 'group_title'.
	 */
	public static function post_flexible_fields( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return array();
		}
		$groups = acf_get_field_groups(
			array(
				'post_id'   => $post->ID,
				'post_type' => $post->post_type,
			)
		);
		return self::flexible_fields_in_groups( $groups );
	}

	/**
	 * Every Flexible Content field from every field group.
	 *
	 * @return array[]
	 */
	public static function all_flexible_fields() {
		return self::flexible_fields_in_groups( acf_get_field_groups() );
	}

	/**
	 * Collect top-level Flexible Content fields from groups.
	 *
	 * @param array $groups Field groups.
	 * @return array[]
	 */
	private static function flexible_fields_in_groups( $groups ) {
		$out = array();
		foreach ( (array) $groups as $group ) {
			foreach ( (array) acf_get_fields( $group ) as $field ) {
				if ( 'flexible_content' === $field['type'] ) {
					$field['group_title'] = $group['title'];
					$field['group_key']   = $group['key'];
					$out[ $field['key'] ] = $field;
				}
			}
		}
		return array_values( $out );
	}

	/**
	 * Load a Flexible Content field by key (layouts + sub fields loaded).
	 *
	 * @param string $key Field key.
	 * @return array|null
	 */
	public static function get_flexible_field( $key ) {
		$field = acf_get_field( sanitize_text_field( $key ) );
		if ( ! $field || 'flexible_content' !== $field['type'] ) {
			return null;
		}
		return $field;
	}

	/**
	 * Find a top-level Flexible Content field on a post by name or key.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $selector Name or key.
	 * @return array|null
	 */
	public static function find_post_flexible_field( $post_id, $selector ) {
		foreach ( self::post_flexible_fields( $post_id ) as $field ) {
			if ( $field['key'] === $selector || $field['name'] === $selector ) {
				return $field;
			}
		}
		return null;
	}

	/**
	 * Layout definition by layout name (slug).
	 *
	 * @param array  $fc_field Flexible Content field.
	 * @param string $name Layout name.
	 * @return array|null
	 */
	public static function get_layout( $fc_field, $name ) {
		foreach ( (array) $fc_field['layouts'] as $layout ) {
			if ( $layout['name'] === $name ) {
				return $layout;
			}
		}
		return null;
	}

	/**
	 * Layout label by name, falls back to the name.
	 *
	 * @param array  $fc_field Flexible Content field.
	 * @param string $name Layout name.
	 * @return string
	 */
	public static function layout_label( $fc_field, $name ) {
		$layout = self::get_layout( $fc_field, $name );
		return $layout ? $layout['label'] : $name;
	}

	/**
	 * Map of sub field NAME => field array (value-holding fields only).
	 *
	 * @param array $sub_fields Sub fields.
	 * @return array
	 */
	public static function index_by_name( $sub_fields ) {
		$map = array();
		foreach ( (array) $sub_fields as $f ) {
			if ( self::holds_value( $f ) && '' !== $f['name'] ) {
				$map[ $f['name'] ] = $f;
			}
		}
		return $map;
	}

	/**
	 * Whether a field stores a value (tabs, messages, accordions do not).
	 *
	 * @param array $field Field.
	 * @return bool
	 */
	public static function holds_value( $field ) {
		return ! in_array( $field['type'], array( 'tab', 'message', 'accordion' ), true );
	}

	/**
	 * Every layout name known in any Flexible Content field (for early validation).
	 *
	 * @return string[]
	 */
	public static function all_layout_names() {
		$names = array();
		foreach ( self::all_flexible_fields() as $fc ) {
			foreach ( (array) $fc['layouts'] as $layout ) {
				$names[ $layout['name'] ] = true;
			}
		}
		return array_keys( $names );
	}

	/**
	 * The raw (unformatted, keyed by field key) rows of a Flexible Content field on a post.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $fc_field Field.
	 * @return array
	 */
	public static function raw_rows( $post_id, $fc_field ) {
		$rows = get_field( $fc_field['key'], $post_id, false );
		return is_array( $rows ) ? array_values( $rows ) : array();
	}

	/**
	 * Summary of existing rows for the UI.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $fc_field Field.
	 * @return array[]
	 */
	public static function rows_summary( $post_id, $fc_field ) {
		$out = array();
		foreach ( self::raw_rows( $post_id, $fc_field ) as $i => $row ) {
			$layout = isset( $row['acf_fc_layout'] ) ? (string) $row['acf_fc_layout'] : '';
			$out[]  = array(
				'index'    => $i,
				'position' => $i + 1,
				'layout'   => $layout,
				'label'    => self::layout_label( $fc_field, $layout ),
				'known'    => (bool) self::get_layout( $fc_field, $layout ),
			);
		}
		return $out;
	}

	/**
	 * Public FC field info for JSON responses (no heavy settings).
	 *
	 * @param array $fc Field.
	 * @return array
	 */
	public static function describe_flexible_field( $fc ) {
		$layouts = array();
		foreach ( (array) $fc['layouts'] as $layout ) {
			$layouts[] = array(
				'key'    => $layout['key'],
				'name'   => $layout['name'],
				'label'  => $layout['label'],
				'fields' => count( (array) ( isset( $layout['sub_fields'] ) ? $layout['sub_fields'] : array() ) ),
			);
		}
		return array(
			'key'         => $fc['key'],
			'name'        => $fc['name'],
			'label'       => $fc['label'],
			'group_title' => isset( $fc['group_title'] ) ? $fc['group_title'] : '',
			'editable'    => ! empty( $fc['ID'] ),
			'layouts'     => $layouts,
		);
	}
}
