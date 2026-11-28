<?php
/**
 * WP-CLI: wp acf-importer ...
 *
 * @package ACFSI
 */

namespace ACFSI;

defined( 'ABSPATH' ) || exit;

/**
 * Import ACF section data and manage import history.
 */
class CLI {

	/**
	 * Import a data JSON file into one or more posts.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path to the data JSON file.
	 *
	 * --post=<ids>
	 * : Post ID, or comma separated IDs for a bulk import.
	 *
	 * [--field=<name>]
	 * : Flexible Content field name or key. Default: first Flexible Content field on the post.
	 *
	 * [--mode=<mode>]
	 * : overwrite or fill-empty.
	 * ---
	 * default: overwrite
	 * options:
	 *   - overwrite
	 *   - fill-empty
	 * ---
	 *
	 * [--strategy=<strategy>]
	 * : auto = update the matching row (same layout) or add new; append = always add new rows.
	 * ---
	 * default: auto
	 * options:
	 *   - auto
	 *   - append
	 * ---
	 *
	 * [--user=<id>]
	 * : Run as this user (global WP-CLI flag; needed for capability checks).
	 *
	 * [--dry-run]
	 * : Show what would change, write nothing.
	 *
	 * ## EXAMPLES
	 *
	 *     wp acf-importer import hero.json --post=123 --mode=fill-empty --user=1
	 *     wp acf-importer import home.json --post=12,15,18 --strategy=append --dry-run --user=1
	 *
	 * @param array $args  Positional.
	 * @param array $assoc Assoc.
	 */
	public function import( $args, $assoc ) {
		$this->ensure_user();
		$file = $args[0];
		if ( ! is_readable( $file ) ) {
			\WP_CLI::error( "Cannot read file: {$file}" );
		}
		$parsed = Data_Importer::parse( (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $parsed['ok'] ) {
			\WP_CLI::error( "Invalid JSON:\n - " . implode( "\n - ", $parsed['errors'] ) );
		}
		$ids = array_filter( array_map( 'absint', explode( ',', (string) \WP_CLI\Utils\get_flag_value( $assoc, 'post', '' ) ) ) );
		if ( ! $ids ) {
			\WP_CLI::error( 'Pass --post=<id>.' );
		}
		$results = Ajax::bulk_run(
			$ids,
			(string) \WP_CLI\Utils\get_flag_value( $assoc, 'field', '' ),
			$parsed['sections'],
			'append' === \WP_CLI\Utils\get_flag_value( $assoc, 'strategy', 'auto' ),
			(string) \WP_CLI\Utils\get_flag_value( $assoc, 'mode', 'overwrite' ),
			(bool) \WP_CLI\Utils\get_flag_value( $assoc, 'dry-run', false )
		);

		$failed = 0;
		foreach ( $results as $r ) {
			\WP_CLI::log( '' );
			\WP_CLI::log( \WP_CLI::colorize( '%B' . $r['post'] . '%n' ) );
			foreach ( $r['errors'] as $e ) {
				\WP_CLI::warning( $e );
			}
			if ( ! empty( $r['errors'] ) ) {
				++$failed;
				continue;
			}
			foreach ( $r['sections'] as $s ) {
				\WP_CLI::log( sprintf( '  [%s] %s → %s', $s['action'], $s['label'], $s['target'] ) );
				if ( $s['updated'] ) {
					\WP_CLI::log( '      updated: ' . implode( ', ', $s['updated'] ) );
				}
				if ( $s['skipped'] ) {
					\WP_CLI::log( '      skipped: ' . implode( ', ', $s['skipped'] ) );
				}
				foreach ( $s['warnings'] as $w ) {
					\WP_CLI::log( \WP_CLI::colorize( '      %Ywarning:%n ' . $w ) );
				}
			}
			\WP_CLI::log( $r['dry_run'] ? '  (dry run — nothing saved)' : sprintf( '  Saved. History #%d', $r['history'] ) );
		}
		if ( $failed ) {
			\WP_CLI::error( sprintf( '%d of %d posts failed.', $failed, count( $results ) ) );
		}
		\WP_CLI::success( 'Done.' );
	}

	/**
	 * List import history.
	 *
	 * [--format=<format>]
	 * : table, json, csv.
	 * ---
	 * default: table
	 * ---
	 *
	 * @subcommand history
	 * @param array $args  Positional.
	 * @param array $assoc Assoc.
	 */
	public function history( $args, $assoc ) {
		$rows = History::query( 1, 50 );
		$out  = array();
		foreach ( $rows['items'] as $r ) {
			$out[] = array(
				'id'      => $r['id'],
				'type'    => $r['type'],
				'date'    => $r['created_at'],
				'object'  => $r['object_label'],
				'status'  => $r['status'],
				'summary' => str_replace( "\n", ' | ', $r['summary'] ),
			);
		}
		\WP_CLI\Utils\format_items( \WP_CLI\Utils\get_flag_value( $assoc, 'format', 'table' ), $out, array( 'id', 'type', 'date', 'object', 'status', 'summary' ) );
	}

	/**
	 * Revert an import by history ID.
	 *
	 * <id>
	 * : History ID.
	 *
	 * [--force]
	 * : Revert even if the content was edited after the import.
	 *
	 * @param array $args  Positional.
	 * @param array $assoc Assoc.
	 */
	public function revert( $args, $assoc ) {
		$this->ensure_user();
		$res = History::revert( absint( $args[0] ), (bool) \WP_CLI\Utils\get_flag_value( $assoc, 'force', false ) );
		if ( is_wp_error( $res ) ) {
			\WP_CLI::error( $res->get_error_message() . ( 'acfsi_changed' === $res->get_error_code() ? ' Use --force.' : '' ) );
		}
		\WP_CLI::success( $res['message'] );
	}

	/**
	 * Capability checks need a user.
	 */
	private function ensure_user() {
		if ( ! get_current_user_id() ) {
			\WP_CLI::error( 'Run with --user=<admin id or login>, e.g. --user=1' );
		}
	}
}
