<?php
/**
 * Uninstall: remove data only when the user opted in (Settings → Delete on uninstall).
 *
 * @package ACFSI
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$acfsi_opts = get_option( 'acfsi_settings', array() );
if ( empty( $acfsi_opts['delete_on_uninstall'] ) ) {
	return;
}

global $wpdb;
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}acfsi_history" ); // phpcs:ignore WordPress.DB
delete_option( 'acfsi_settings' );
delete_option( 'acfsi_db_version' );
