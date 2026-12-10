<?php
/**
 * Uninstall handler.
 *
 * By default financial data is preserved: receipt tables, audit log and notification
 * records stay in the database and receipt images stay in protected storage. Only when the
 * administrator explicitly enabled "delete data on uninstall" is everything removed.
 * WooCommerce orders and customer accounts are never deleted.
 *
 * @package NaghmehPardakht
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

wp_clear_scheduled_hook( 'np_daily_maintenance' );

$np_settings = get_option( 'np_settings', array() );

if ( is_array( $np_settings ) && ! empty( $np_settings['delete_data_on_uninstall'] ) ) {
	global $wpdb;
	foreach ( array( 'np_receipts', 'np_receipt_items', 'np_audit_log', 'np_notifications' ) as $np_table ) {
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$np_table}" ); // phpcs:ignore
	}
	$np_dirname = get_option( 'np_storage_dirname' );
	$np_path    = get_option( 'np_storage_path' );
	if ( $np_dirname || $np_path ) {
		$np_uploads = wp_upload_dir( null, false );
		$np_dir     = $np_path ? $np_path : trailingslashit( $np_uploads['basedir'] ) . $np_dirname;
		if ( is_dir( $np_dir ) ) {
			foreach ( (array) glob( $np_dir . '/{,.}*', GLOB_BRACE ) as $np_file ) {
				if ( is_file( $np_file ) ) {
					wp_delete_file( $np_file );
				}
			}
			@rmdir( $np_dir ); // phpcs:ignore
		}
	}
	delete_option( 'np_settings' );
	delete_option( 'np_db_version' );
	delete_option( 'np_storage_dirname' );
	delete_option( 'np_storage_path' );
	delete_option( 'np_theme_fonts' );
	delete_option( 'np_gs_rev' );
	remove_role( 'np_receipt_reviewer' );
	$np_admin = get_role( 'administrator' );
	if ( $np_admin ) {
		$np_admin->remove_cap( 'np_review_receipts' );
	}
}
