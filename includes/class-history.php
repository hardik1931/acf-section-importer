<?php
/**
 * Import history + backups (custom table) and revert.
 *
 * @package ACFSI
 */

namespace ACFSI;

defined( 'ABSPATH' ) || exit;

/**
 * History repository.
 */
class History {

	const DB_VERSION = '1';

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'acfsi_history';
	}

	/**
	 * Create/upgrade the table.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$table = esc_sql( self::table() );
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				type varchar(20) NOT NULL DEFAULT 'data',
				created_at datetime NOT NULL,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				object_id bigint(20) unsigned NOT NULL DEFAULT 0,
				object_label varchar(255) NOT NULL DEFAULT '',
				summary text NOT NULL,
				backup longtext NOT NULL,
				report longtext NOT NULL,
				after_hash varchar(64) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT 'applied',
				reverted_at datetime NULL,
				PRIMARY KEY  (id),
				KEY object_id (object_id),
				KEY type (type)
			) {$charset};"
		);
		update_option( 'acfsi_db_version', self::DB_VERSION, false );
	}

	/**
	 * Install the table if missing (e.g. plugin updated without reactivation).
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'acfsi_db_version' ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Add an entry.
	 *
	 * @param array $entry Entry.
	 * @return int ID.
	 */
	public static function add( array $entry ) {
		global $wpdb;
		self::maybe_upgrade();
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			self::table(),
			array(
				'type'         => $entry['type'],
				'created_at'   => current_time( 'mysql' ),
				'user_id'      => get_current_user_id(),
				'object_id'    => (int) $entry['object_id'],
				'object_label' => mb_substr( (string) $entry['object_label'], 0, 250 ),
				'summary'      => (string) $entry['summary'],
				'backup'       => wp_json_encode( $entry['backup'] ),
				'report'       => wp_json_encode( $entry['report'] ),
				'after_hash'   => (string) ( isset( $entry['after_hash'] ) ? $entry['after_hash'] : '' ),
				'status'       => 'applied',
			),
			array( '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		$id = (int) $wpdb->insert_id;
		self::prune();
		return $id;
	}

	/**
	 * Get one entry (decoded).
	 *
	 * @param int $id ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$table = esc_sql( self::table() );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore
		if ( ! $row ) {
			return null;
		}
		$row['backup'] = json_decode( $row['backup'], true );
		$row['report'] = json_decode( $row['report'], true );
		return $row;
	}

	/**
	 * Distinct post IDs that have history entries of a type.
	 *
	 * @param string $type Entry type.
	 * @return int[]
	 */
	public static function object_ids( $type = 'data' ) {
		global $wpdb;
		self::maybe_upgrade();
		$table = esc_sql( self::table() );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT object_id FROM {$table} WHERE type = %s", $type ) );
		return array_map( 'intval', $ids );
	}

	/**
	 * Paged list.
	 *
	 * @param int        $page       Page.
	 * @param int        $per        Per page.
	 * @param string     $type       Filter by type ('' = all).
	 * @param int[]|null $object_ids Only entries for these post IDs (null = no restriction).
	 * @return array { items, total }
	 */
	public static function query( $page = 1, $per = 20, $type = '', $object_ids = null ) {
		global $wpdb;
		self::maybe_upgrade();
		if ( is_array( $object_ids ) && ! $object_ids ) {
			return array(
				'items' => array(),
				'total' => 0,
			);
		}
		$table  = esc_sql( self::table() );
		$offset = max( 0, ( $page - 1 ) * $per );
		$type   = (string) $type;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		if ( null === $object_ids ) {
			$items = $wpdb->get_results(
				$wpdb->prepare( "SELECT id, type, created_at, user_id, object_id, object_label, summary, status, reverted_at, report FROM {$table} WHERE ( %s = '' OR type = %s ) ORDER BY id DESC LIMIT %d OFFSET %d", $type, $type, $per, $offset ),
				ARRAY_A
			);
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE ( %s = '' OR type = %s )", $type, $type ) );
		} else {
			// Restricted view: keep only entries for the allowed posts, then page in PHP.
			$allowed = array_flip( array_map( 'absint', $object_ids ) );
			$rows    = $wpdb->get_results(
				$wpdb->prepare( "SELECT id, object_id FROM {$table} WHERE ( %s = '' OR type = %s ) ORDER BY id DESC", $type, $type ),
				ARRAY_A
			);
			$ids = array();
			foreach ( $rows as $row ) {
				if ( isset( $allowed[ (int) $row['object_id'] ] ) ) {
					$ids[] = (int) $row['id'];
				}
			}
			$total = count( $ids );
			$items = array();
			foreach ( array_slice( $ids, $offset, $per ) as $id ) {
				$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, type, created_at, user_id, object_id, object_label, summary, status, reverted_at, report FROM {$table} WHERE id = %d", $id ), ARRAY_A );
				if ( $row ) {
					$items[] = $row;
				}
			}
		}
		// phpcs:enable
		foreach ( $items as &$item ) {
			$item['report'] = json_decode( $item['report'], true );
		}
		unset( $item );
		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * Mark reverted.
	 *
	 * @param int $id ID.
	 */
	public static function mark_reverted( $id ) {
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array(
				'status'      => 'reverted',
				'reverted_at' => current_time( 'mysql' ),
			),
			array( 'id' => (int) $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Keep only the newest N entries (setting; 0 = keep all).
	 */
	private static function prune() {
		global $wpdb;
		$keep = (int) Plugin::setting( 'history_limit', 200 );
		if ( $keep <= 0 ) {
			return;
		}
		$table = esc_sql( self::table() );
		// phpcs:disable WordPress.DB
		$cut = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} ORDER BY id DESC LIMIT 1 OFFSET %d", $keep ) );
		if ( $cut ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id <= %d", $cut ) );
		}
		// phpcs:enable
	}

	/**
	 * Revert an entry.
	 *
	 * @param int  $id    Entry ID.
	 * @param bool $force Revert even if the content changed after the import.
	 * @return array|\WP_Error { message } or error. Error code acfsi_changed means confirmation needed.
	 */
	public static function revert( $id, $force = false ) {
		$entry = self::get( $id );
		if ( ! $entry ) {
			return new \WP_Error( 'acfsi_missing', __( 'History entry not found.', 'flexible-content-layout-importer-for-acf' ) );
		}
		if ( 'applied' !== $entry['status'] ) {
			return new \WP_Error( 'acfsi_done', __( 'This import was already reverted.', 'flexible-content-layout-importer-for-acf' ) );
		}
		if ( 'layout' === $entry['type'] ) {
			if ( ! current_user_can( Plugin::admin_cap() ) ) {
				return new \WP_Error( 'acfsi_cap', __( 'You are not allowed to revert layout imports.', 'flexible-content-layout-importer-for-acf' ) );
			}
			$res = Layout_Importer::revert( $entry['backup'] );
		} else {
			if ( ! current_user_can( 'edit_post', (int) $entry['object_id'] ) ) {
				return new \WP_Error( 'acfsi_cap', __( 'You are not allowed to edit this post.', 'flexible-content-layout-importer-for-acf' ) );
			}
			$res = Data_Importer::revert( (int) $entry['object_id'], $entry['backup'], $entry['after_hash'], $force );
		}
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		self::mark_reverted( $id );
		return array( 'message' => $res );
	}
}
