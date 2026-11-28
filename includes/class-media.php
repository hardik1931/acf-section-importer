<?php
/**
 * Resolves image/file values (attachment ID or URL) and sideloads URLs into the Media Library.
 *
 * @package ACFSI
 */

namespace ACFSI;

defined( 'ABSPATH' ) || exit;

/**
 * Media importer with de-duplication by source URL.
 */
class Media {

	const META_SOURCE = '_acfsi_source_url';

	/** @var int Post the media gets attached to. */
	private $parent_id;

	/** @var array Per-request cache url => id. */
	private static $cache = array();

	/** @var int[] Attachments created in this run. */
	public $created = array();

	/**
	 * @param int $parent_id Post to attach new media to.
	 */
	public function __construct( $parent_id = 0 ) {
		$this->parent_id = (int) $parent_id;
	}

	/**
	 * Resolve a value to an attachment ID.
	 *
	 * @param mixed  $value ID or URL.
	 * @param bool   $dry   Do not download (preview only).
	 * @param string $kind  'image' or 'file'.
	 * @return array { id:int, note:string, error:string }
	 */
	public function resolve( $value, $dry, $kind = 'image' ) {
		if ( is_array( $value ) ) {
			// Accept {"id": 12} or {"url": "..."} objects too.
			if ( isset( $value['id'] ) ) {
				$value = $value['id'];
			} elseif ( isset( $value['ID'] ) ) {
				$value = $value['ID'];
			} elseif ( isset( $value['url'] ) ) {
				$value = $value['url'];
			}
		}

		if ( is_numeric( $value ) ) {
			$id   = (int) $value;
			$post = get_post( $id );
			if ( ! $post || 'attachment' !== $post->post_type ) {
				return $this->err( sprintf( 'Attachment #%d does not exist.', $id ) );
			}
			if ( 'image' === $kind && ! wp_attachment_is_image( $id ) ) {
				return $this->err( sprintf( 'Attachment #%d is not an image.', $id ) );
			}
			return array( 'id' => $id, 'note' => sprintf( 'Attachment #%d', $id ), 'error' => '' );
		}

		$url = is_string( $value ) ? trim( $value ) : '';
		if ( '' === $url ) {
			return $this->err( 'Empty value.' );
		}
		$url = esc_url_raw( $url, array( 'http', 'https' ) );
		if ( ! $url || ! wp_http_validate_url( $url ) ) {
			return $this->err( 'Not a valid attachment ID or http(s) URL.' );
		}

		$existing = $this->find_existing( $url );
		if ( $existing ) {
			return array( 'id' => $existing, 'note' => sprintf( 'Reusing attachment #%d', $existing ), 'error' => '' );
		}

		if ( $dry ) {
			return array( 'id' => 0, 'note' => 'Will be downloaded to the Media Library', 'error' => '' );
		}

		$id = $this->sideload( $url, $kind );
		if ( is_wp_error( $id ) ) {
			return $this->err( 'Download failed: ' . $id->get_error_message() );
		}
		return array( 'id' => $id, 'note' => sprintf( 'Downloaded as attachment #%d', $id ), 'error' => '' );
	}

	/**
	 * Find an attachment previously imported from the same URL (or a local media URL).
	 *
	 * @param string $url URL.
	 * @return int
	 */
	public function find_existing( $url ) {
		if ( isset( self::$cache[ $url ] ) ) {
			return self::$cache[ $url ];
		}
		$found = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => self::META_SOURCE, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => $url, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		$id = $found ? (int) $found[0] : (int) attachment_url_to_postid( $url );
		if ( $id ) {
			self::$cache[ $url ] = $id;
		}
		return $id;
	}

	/**
	 * Download and add to the Media Library.
	 *
	 * @param string $url URL.
	 * @param string $kind image|file.
	 * @return int|\WP_Error
	 */
	private function sideload( $url, $kind ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = download_url( $url, 30 ); // Uses wp_safe_remote_get (blocks internal hosts).
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}

		$name = wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		$name = sanitize_file_name( urldecode( $name ) );
		if ( '' === $name || ! pathinfo( $name, PATHINFO_EXTENSION ) ) {
			// URL without extension (CDN/query-string images): detect from file contents.
			$mime = function_exists( 'wp_get_image_mime' ) ? wp_get_image_mime( $tmp ) : false;
			$map  = array(
				'image/jpeg' => 'jpg',
				'image/png'  => 'png',
				'image/gif'  => 'gif',
				'image/webp' => 'webp',
				'image/avif' => 'avif',
			);
			$ext  = ( $mime && isset( $map[ $mime ] ) ) ? $map[ $mime ] : '';
			if ( ! $ext ) {
				wp_delete_file( $tmp );
				return new \WP_Error( 'acfsi_ext', 'Could not detect the file type.' );
			}
			$name = ( $name ? $name : 'imported-' . wp_generate_password( 6, false ) ) . '.' . $ext;
		}

		$id = media_handle_sideload(
			array(
				'name'     => $name,
				'tmp_name' => $tmp,
			),
			$this->parent_id
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			return $id;
		}
		if ( 'image' === $kind && ! wp_attachment_is_image( $id ) ) {
			update_post_meta( $id, self::META_SOURCE, $url );
			return new \WP_Error( 'acfsi_not_image', sprintf( 'Downloaded file (attachment #%d) is not an image.', $id ) );
		}
		update_post_meta( $id, self::META_SOURCE, $url );
		self::$cache[ $url ] = (int) $id;
		$this->created[]     = (int) $id;
		return (int) $id;
	}

	/**
	 * @param string $msg Message.
	 * @return array
	 */
	private function err( $msg ) {
		return array( 'id' => 0, 'note' => '', 'error' => $msg );
	}
}
