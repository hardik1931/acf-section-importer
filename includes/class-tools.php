<?php
/**
 * Tools: sample data JSON generator and "validate JSON against layout".
 *
 * @package ACFSI
 */

namespace ACFSI;

defined( 'ABSPATH' ) || exit;

/**
 * Developer tools.
 */
class Tools {

	/**
	 * Sample data JSON for one layout, generated from the real field group.
	 *
	 * @param array  $fc     Flexible Content field.
	 * @param string $layout Layout name ('' = all layouts).
	 * @return array|null
	 */
	public static function sample( $fc, $layout = '' ) {
		$sections = array();
		foreach ( (array) $fc['layouts'] as $l ) {
			if ( $layout && $l['name'] !== $layout ) {
				continue;
			}
			$sections[] = array(
				'layout' => $l['name'],
				'fields' => self::sample_fields( (array) $l['sub_fields'], 0 ),
			);
		}
		if ( ! $sections ) {
			return null;
		}
		return array(
			'format'   => Data_Importer::FORMAT,
			'version'  => Data_Importer::VERSION,
			'sections' => $sections,
		);
	}

	/**
	 * @param array $fields Fields.
	 * @param int   $depth  Depth guard.
	 * @return array
	 */
	private static function sample_fields( array $fields, $depth ) {
		$out = array();
		foreach ( $fields as $f ) {
			if ( ! Schema::holds_value( $f ) || '' === $f['name'] ) {
				continue;
			}
			$out[ $f['name'] ] = self::sample_value( $f, $depth );
		}
		return (object) $out;
	}

	/**
	 * Placeholder value for a field type.
	 *
	 * @param array $f     Field.
	 * @param int   $depth Depth.
	 * @return mixed
	 */
	private static function sample_value( $f, $depth ) {
		$label   = $f['label'] ? $f['label'] : $f['name'];
		$choices = isset( $f['choices'] ) ? array_keys( (array) $f['choices'] ) : array();
		switch ( $f['type'] ) {
			case 'textarea':
				return 'Sample ' . $label . ' text.';
			case 'wysiwyg':
				return '<p>Sample ' . $label . ' content.</p>';
			case 'image':
				return 'https://example.com/image.jpg';
			case 'file':
				return 'https://example.com/file.pdf';
			case 'gallery':
				return array( 'https://example.com/image-1.jpg', 'https://example.com/image-2.jpg' );
			case 'url':
			case 'oembed':
				return 'https://example.com';
			case 'email':
				return 'hello@example.com';
			case 'number':
			case 'range':
				return 0;
			case 'true_false':
				return false;
			case 'link':
				return array(
					'url'    => 'https://example.com',
					'title'  => 'Learn more',
					'target' => '',
				);
			case 'select':
			case 'radio':
			case 'button_group':
				$multi = ! empty( $f['multiple'] );
				$first = $choices ? (string) $choices[0] : '';
				return $multi ? ( $first ? array( $first ) : array() ) : $first;
			case 'checkbox':
				return $choices ? array( (string) $choices[0] ) : array();
			case 'relationship':
			case 'gallery_ids':
				return array();
			case 'post_object':
			case 'page_link':
			case 'taxonomy':
			case 'user':
				return ! empty( $f['multiple'] ) ? array() : null;
			case 'repeater':
				return $depth > 5 ? array() : array( self::sample_fields( (array) $f['sub_fields'], $depth + 1 ) );
			case 'group':
				return $depth > 5 ? (object) array() : self::sample_fields( (array) $f['sub_fields'], $depth + 1 );
			case 'flexible_content':
				$rows = array();
				foreach ( array_slice( (array) $f['layouts'], 0, 1 ) as $l ) {
					$rows[] = array(
						'layout' => $l['name'],
						'fields' => $depth > 5 ? (object) array() : self::sample_fields( (array) $l['sub_fields'], $depth + 1 ),
					);
				}
				return $rows;
			case 'google_map':
				return array(
					'address' => '',
					'lat'     => '',
					'lng'     => '',
				);
			default:
				return 'Sample ' . $label;
		}
	}

	/**
	 * Compare data JSON sections with the layouts of a Flexible Content field.
	 *
	 * @param array $sections Parsed sections.
	 * @param array $fc       Field.
	 * @return array[] One result per section: layout, exists, missing[], extra[], ok.
	 */
	public static function validate( array $sections, array $fc ) {
		$out = array();
		foreach ( $sections as $i => $s ) {
			$layout = Schema::get_layout( $fc, $s['layout'] );
			$res    = array(
				'section' => $i + 1,
				'layout'  => $s['layout'],
				'exists'  => (bool) $layout,
				'missing' => array(),
				'extra'   => array(),
				'matched' => 0,
			);
			if ( $layout ) {
				self::compare( (array) $layout['sub_fields'], $s['fields'], '', $res );
			}
			$res['ok'] = $res['exists'] && ! $res['missing'] && ! $res['extra'];
			$out[]     = $res;
		}
		return $out;
	}

	/**
	 * Recursive compare (repeaters use their first row, groups their object).
	 *
	 * @param array  $fields Field definitions.
	 * @param mixed  $data   Data.
	 * @param string $prefix Path.
	 * @param array  $res    (in/out).
	 */
	private static function compare( array $fields, $data, $prefix, array &$res ) {
		$data  = is_array( $data ) ? $data : array();
		$index = Schema::index_by_name( $fields );
		foreach ( $index as $name => $f ) {
			$path = $prefix . $name;
			if ( ! array_key_exists( $name, $data ) ) {
				$res['missing'][] = $path . ' (' . $f['type'] . ')';
				continue;
			}
			++$res['matched'];
			if ( 'repeater' === $f['type'] && is_array( $data[ $name ] ) ) {
				foreach ( array_values( $data[ $name ] ) as $r => $row ) {
					self::compare( (array) $f['sub_fields'], $row, $path . '[' . ( $r + 1 ) . '] › ', $res );
				}
			}
			if ( 'group' === $f['type'] ) {
				self::compare( (array) $f['sub_fields'], $data[ $name ], $path . ' › ', $res );
			}
		}
		foreach ( array_keys( $data ) as $name ) {
			if ( ! isset( $index[ (string) $name ] ) ) {
				$res['extra'][] = $prefix . $name;
			}
		}
	}
}
