<?php
/**
 * Uninstall handler for OpenHire POC.
 *
 * By default, uninstalling keeps applicant data safe.
 * Define OPENHIRE_REMOVE_ALL_DATA as true in wp-config.php to purge tables on uninstall.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( defined( 'OPENHIRE_REMOVE_ALL_DATA' ) && OPENHIRE_REMOVE_ALL_DATA ) {
	global $wpdb;

	$jobs_table = $wpdb->prefix . 'openhire_jobs';
	$apps_table = $wpdb->prefix . 'openhire_applications';

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS {$apps_table}" );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS {$jobs_table}" );

	delete_option( 'openhire_schema_version' );
	delete_option( 'openhire_db_version' );
	delete_option( 'openhire_appearance' );
	delete_option( 'openhire_branding' );
}
