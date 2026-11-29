<?php
/**
 * Converts JSON values (keyed by field NAME) into sanitized ACF raw values (keyed by field KEY).
 *
 * @package ACFSI
 */

namespace ACFSI;

defined( 'ABSPATH' ) || exit;

/**
 * Field-type aware converter.
 */
class Converter {

	/** @var bool Preview only: never download media. */
	private $dry;

	/** @var Media */
	public $media;

	/** @var string[] Warnings collected during conversion. */
	public $warnings = array();

	/** @var string[] Media notes (path => note) for the preview. */
	public $notes = array();

	/**
	 * @param bool  $dry   Dry run.
	 * @param Media $media Media helper.
	 */
	public function __construct( $dry, Media $media ) {
		$this->dry   = (bool) $dry;
		$this->media = $media;
	}

	/**
	 * Convert a map of name => value for a list of sub fields.
	 *
	 * @param array  $sub_fields Field definitions.
	 * @param array  $values     name => value.
	 * @param string $path       Path prefix for messages.
	 * @param array  $unknown    (out) unknown names.
	 * @return array key => raw value (only fields that converted successfully).
	 */
	public function convert_map( $sub_fields, $values, $path, &$unknown = array() ) {
		$index = Schema::index_by_name( $sub_fields );
		$out   = array();
		foreach ( (array) $values as $name => $value ) {
			$name = sanitize_text_field( (string) $name );
			$p    = $path ? $path . ' › ' . $name : $name;
			if ( ! isset( $index[ $name ] ) ) {
				$unknown[]        = $p;
				$this->warnings[] = sprintf( '%s: unknown field name — skipped.', $p );
				continue;
			}
			$res = $this->convert( $index[ $name ], $value, $p );
			if ( $res['ok'] ) {
				$out[ $index[ $name ]['key'] ] = $res['value'];
			}
		}
		return $out;
	}

	/**
	 * Convert one value.
	 *
	 * @param array  $field Field definition.
	 * @param mixed  $value Incoming value.
	 * @param string $path  Path for messages.
	 * @return array { ok:bool, value:mixed }
	 */
	public function convert( $field, $value, $path ) {
		$type = $field['type'];

		// null always clears the field.
		if ( null === $value ) {
			return $this->ok( 'repeater' === $type || 'gallery' === $type || 'flexible_content' === $type ? array() : '' );
		}

		switch ( $type ) {
			case 'text':
			case 'password':
			case 'color_picker':
			case 'date_picker':
			case 'date_time_picker':
			case 'time_picker':
				return $this->scalar( $value, $path, 'sanitize_text_field' );

			case 'textarea':
				return $this->scalar( $value, $path, 'sanitize_textarea_field' );

			case 'number':
			case 'range':
				if ( '' === $value ) {
					return $this->ok( '' );
				}
				if ( ! is_numeric( $value ) ) {
					return $this->fail( $path, 'expected a number.' );
				}
				return $this->ok( $value + 0 );

			case 'email':
				if ( ! is_scalar( $value ) ) {
					return $this->fail( $path, 'expected an email string.' );
				}
				if ( '' === trim( (string) $value ) ) {
					return $this->ok( '' );
				}
				$email = sanitize_email( (string) $value );
				if ( ! is_email( $email ) ) {
					return $this->fail( $path, 'invalid email address.' );
				}
				return $this->ok( $email );

			case 'url':
			case 'oembed':
				if ( ! is_scalar( $value ) ) {
					return $this->fail( $path, 'expected a URL string.' );
				}
				$url = esc_url_raw( trim( (string) $value ) );
				if ( '' !== trim( (string) $value ) && '' === $url ) {
					return $this->fail( $path, 'invalid URL.' );
				}
				return $this->ok( $url );

			case 'true_false':
				$bool = is_bool( $value ) ? $value : filter_var( $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
				if ( null === $bool ) {
					return $this->fail( $path, 'expected true/false.' );
				}
				return $this->ok( $bool ? 1 : 0 );

			case 'wysiwyg':
				if ( ! is_scalar( $value ) ) {
					return $this->fail( $path, 'expected an HTML string.' );
				}
				return $this->ok( wp_kses_post( (string) $value ) );

			case 'image':
			case 'file':
				if ( '' === $value ) {
					return $this->ok( '' );
				}
				$res = $this->media->resolve( $value, $this->dry, 'image' === $type ? 'image' : 'file' );
				if ( $res['error'] ) {
					return $this->fail( $path, $res['error'] );
				}
				$this->notes[ $path ] = $res['note'];
				return $this->ok( $res['id'] ? $res['id'] : ( $this->dry ? '(new upload)' : '' ) );

			case 'gallery':
				if ( ! is_array( $value ) ) {
					return $this->fail( $path, 'expected an array of attachment IDs or URLs.' );
				}
				$ids   = array();
				$notes = array();
				foreach ( $value as $i => $item ) {
					$res = $this->media->resolve( $item, $this->dry, 'image' );
					if ( $res['error'] ) {
						$this->warnings[] = sprintf( '%s[%d]: %s — item skipped.', $path, $i, $res['error'] );
						continue;
					}
					$ids[]   = $res['id'] ? $res['id'] : '(new upload)';
					$notes[] = $res['note'];
				}
				$this->notes[ $path ] = implode( '; ', $notes );
				return $this->ok( $ids );

			case 'link':
				return $this->link( $field, $value, $path );

			case 'repeater':
				return $this->repeater( $field, $value, $path );

			case 'group':
				if ( ! is_array( $value ) || wp_is_numeric_array( $value ) ) {
					return $this->fail( $path, 'expected an object of sub fields.' );
				}
				return $this->ok( $this->convert_map( $field['sub_fields'], $value, $path ) );

			case 'flexible_content':
				return $this->nested_flexible( $field, $value, $path );

			case 'select':
			case 'checkbox':
			case 'radio':
			case 'button_group':
				return $this->choice( $field, $value, $path );

			case 'relationship':
			case 'post_object':
			case 'page_link':
				return $this->post_ids( $field, $value, $path );

			case 'taxonomy':
				return $this->id_list(
					$field,
					$value,
					$path,
					static function ( $id ) use ( $field ) {
						return (bool) get_term( $id, $field['taxonomy'] );
					},
					'term'
				);

			case 'user':
				return $this->id_list(
					$field,
					$value,
					$path,
					static function ( $id ) {
						return (bool) get_userdata( $id );
					},
					'user'
				);

			case 'google_map':
				if ( ! is_array( $value ) ) {
					return $this->fail( $path, 'expected an object (address, lat, lng).' );
				}
				return $this->ok( map_deep( $value, 'sanitize_text_field' ) );

			case 'tab':
			case 'message':
			case 'accordion':
				return $this->fail( $path, 'this field type does not store a value.' );

			default:
				if ( is_scalar( $value ) ) {
					$this->warnings[] = sprintf( '%s: field type "%s" is not specially supported — saved as plain text.', $path, $type );
					return $this->ok( sanitize_text_field( (string) $value ) );
				}
				return $this->fail( $path, sprintf( 'field type "%s" is not supported for structured values.', $type ) );
		}
	}

	/**
	 * Scalar with a sanitizer.
	 *
	 * @param mixed    $value Value.
	 * @param string   $path  Path.
	 * @param callable $fn    Sanitizer.
	 * @return array
	 */
	private function scalar( $value, $path, $fn ) {
		if ( is_bool( $value ) ) {
			$value = $value ? '1' : '';
		}
		if ( ! is_scalar( $value ) ) {
			return $this->fail( $path, 'expected text, got ' . gettype( $value ) . '.' );
		}
		return $this->ok( call_user_func( $fn, (string) $value ) );
	}

	/**
	 * Link field.
	 *
	 * @param array  $field Field.
	 * @param mixed  $value Value.
	 * @param string $path  Path.
	 * @return array
	 */
	private function link( $field, $value, $path ) {
		if ( is_string( $value ) ) {
			if ( '' === trim( $value ) ) {
				return $this->ok( '' );
			}
			$value = array( 'url' => $value );
		}
		if ( ! is_array( $value ) || empty( $value['url'] ) ) {
			return $this->fail( $path, 'expected an object with url/title/target.' );
		}
		$url = esc_url_raw( (string) $value['url'] );
		if ( '' === $url ) {
			return $this->fail( $path, 'invalid link URL.' );
		}
		$target = isset( $value['target'] ) ? (string) $value['target'] : '';
		if ( ! in_array( $target, array( '', '_blank', '_self', '_parent', '_top' ), true ) ) {
			$this->warnings[] = sprintf( '%s: invalid link target "%s" — cleared.', $path, sanitize_text_field( $target ) );
			$target           = '';
		}
		$link = array(
			'title'  => isset( $value['title'] ) ? sanitize_text_field( (string) $value['title'] ) : '',
			'url'    => $url,
			'target' => $target,
		);
		// ACF stores a plain URL when return format is "url" but accepts the array form too.
		return $this->ok( $link );
	}

	/**
	 * Repeater rows (nested resolution by name).
	 *
	 * @param array  $field Field.
	 * @param mixed  $value Rows.
	 * @param string $path  Path.
	 * @return array
	 */
	private function repeater( $field, $value, $path ) {
		if ( ! is_array( $value ) || ( $value && ! wp_is_numeric_array( $value ) ) ) {
			return $this->fail( $path, 'expected an array of rows.' );
		}
		$rows = array();
		foreach ( array_values( $value ) as $i => $row ) {
			if ( ! is_array( $row ) ) {
				$this->warnings[] = sprintf( '%s[%d]: row must be an object — skipped.', $path, $i + 1 );
				continue;
			}
			$rows[] = $this->convert_map( $field['sub_fields'], $row, $path . '[' . ( $i + 1 ) . ']' );
		}
		if ( ! empty( $field['max'] ) && count( $rows ) > (int) $field['max'] ) {
			$this->warnings[] = sprintf( '%s: %d rows given but the field allows max %d.', $path, count( $rows ), (int) $field['max'] );
		}
		return $this->ok( $rows );
	}

	/**
	 * Flexible Content nested inside a layout: [{ "layout": "x", "fields": {...} }].
	 *
	 * @param array  $field Field.
	 * @param mixed  $value Rows.
	 * @param string $path  Path.
	 * @return array
	 */
	private function nested_flexible( $field, $value, $path ) {
		if ( ! is_array( $value ) ) {
			return $this->fail( $path, 'expected an array of { layout, fields } rows.' );
		}
		$rows = array();
		foreach ( array_values( $value ) as $i => $row ) {
			$name   = isset( $row['layout'] ) ? $row['layout'] : ( isset( $row['acf_fc_layout'] ) ? $row['acf_fc_layout'] : '' );
			$layout = Schema::get_layout( $field, (string) $name );
			if ( ! $layout ) {
				$this->warnings[] = sprintf( '%s[%d]: unknown layout "%s" — row skipped.', $path, $i + 1, sanitize_text_field( (string) $name ) );
				continue;
			}
			$fields = isset( $row['fields'] ) && is_array( $row['fields'] ) ? $row['fields'] : array();
			$rows[] = array( 'acf_fc_layout' => $layout['name'] )
				+ $this->convert_map( $layout['sub_fields'], $fields, $path . '[' . ( $i + 1 ) . ']' );
		}
		return $this->ok( $rows );
	}

	/**
	 * Select / checkbox / radio / button group — validate against choices.
	 *
	 * @param array  $field Field.
	 * @param mixed  $value Value.
	 * @param string $path  Path.
	 * @return array
	 */
	private function choice( $field, $value, $path ) {
		$choices  = (array) ( isset( $field['choices'] ) ? $field['choices'] : array() );
		$multiple = 'checkbox' === $field['type'] || ( 'select' === $field['type'] && ! empty( $field['multiple'] ) );
		$custom   = ! empty( $field['allow_custom'] ) || ! empty( $field['other_choice'] ) || ( 'select' === $field['type'] && ! empty( $field['create_options'] ) );

		$items = is_array( $value ) ? array_values( $value ) : ( '' === $value ? array() : array( $value ) );
		if ( ! $multiple && count( $items ) > 1 ) {
			$this->warnings[] = sprintf( '%s: only one value allowed — using the first.', $path );
			$items            = array_slice( $items, 0, 1 );
		}

		$valid = array();
		foreach ( $items as $item ) {
			if ( ! is_scalar( $item ) ) {
				continue;
			}
			$item = (string) $item;
			if ( array_key_exists( $item, $choices ) ) {
				$valid[] = $item;
				continue;
			}
			$by_label = array_search( $item, array_map( 'strval', $choices ), true );
			if ( false !== $by_label ) {
				$valid[] = (string) $by_label;
				continue;
			}
			if ( $custom ) {
				$valid[] = sanitize_text_field( $item );
				continue;
			}
			$this->warnings[] = sprintf( '%s: "%s" is not a valid choice (allowed: %s).', $path, sanitize_text_field( (string) $item ), implode( ', ', array_map( 'sanitize_text_field', array_map( 'strval', array_keys( $choices ) ) ) ) );
		}

		if ( $items && ! $valid ) {
			// The specific invalid value was already reported above.
			return array(
				'ok'    => false,
				'value' => null,
			);
		}
		if ( $multiple ) {
			return $this->ok( $valid );
		}
		return $this->ok( $valid ? $valid[0] : '' );
	}

	/**
	 * Post IDs (relationship, post_object, page_link).
	 *
	 * @param array  $field Field.
	 * @param mixed  $value Value.
	 * @param string $path  Path.
	 * @return array
	 */
	private function post_ids( $field, $value, $path ) {
		if ( 'page_link' === $field['type'] && is_string( $value ) && ! is_numeric( $value ) ) {
			return $this->ok( esc_url_raw( $value ) );
		}
		return $this->id_list(
			$field,
			$value,
			$path,
			static function ( $id ) {
				return (bool) get_post( $id );
			},
			'post'
		);
	}

	/**
	 * Generic list of IDs with existence check.
	 *
	 * @param array    $field Field.
	 * @param mixed    $value Value.
	 * @param string   $path  Path.
	 * @param callable $exists Existence check.
	 * @param string   $what  Object name for messages.
	 * @return array
	 */
	private function id_list( $field, $value, $path, $exists, $what ) {
		$multiple = 'relationship' === $field['type'] || ! empty( $field['multiple'] )
			|| ( 'taxonomy' === $field['type'] && in_array( isset( $field['field_type'] ) ? $field['field_type'] : '', array( 'checkbox', 'multi_select' ), true ) );
		$items    = is_array( $value ) ? $value : ( '' === $value ? array() : array( $value ) );
		$ids      = array();
		foreach ( $items as $item ) {
			if ( ! is_numeric( $item ) ) {
				$this->warnings[] = sprintf( '%s: "%s" is not a numeric %s ID — ignored.', $path, is_scalar( $item ) ? sanitize_text_field( (string) $item ) : gettype( $item ), $what );
				continue;
			}
			$id = (int) $item;
			if ( ! $exists( $id ) ) {
				$this->warnings[] = sprintf( '%s: %s #%d does not exist — ignored.', $path, $what, $id );
				continue;
			}
			$ids[] = $id;
		}
		if ( $multiple ) {
			return $this->ok( $ids );
		}
		if ( count( $ids ) > 1 ) {
			$this->warnings[] = sprintf( '%s: only one %s allowed — using the first.', $path, $what );
		}
		return $this->ok( $ids ? $ids[0] : '' );
	}

	/**
	 * @param mixed $value Value.
	 * @return array
	 */
	private function ok( $value ) {
		return array(
			'ok'    => true,
			'value' => $value,
		);
	}

	/**
	 * @param string $path Path.
	 * @param string $msg  Message.
	 * @return array
	 */
	private function fail( $path, $msg ) {
		$this->warnings[] = sprintf( '%s: %s Field skipped.', $path, $msg );
		return array(
			'ok'    => false,
			'value' => null,
		);
	}
}
