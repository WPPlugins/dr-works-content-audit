<?php
/**
 * Uninstall: remove every table, option and piece of post meta the plugin created.
 *
 * @package DrWorks
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove the data of the current site.
 *
 * @return void
 */
function drworks_uninstall_site() {
	global $wpdb;

	delete_option( 'drworks_settings' );
	delete_option( 'drworks_scan' );
	delete_option( 'drworks_db_version' );

	delete_post_meta_by_key( '_drworks_ignored' );

	// Fixed table names built from the site prefix. Dropping them is the purpose of uninstalling.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}drworks_index" );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}drworks_links" );
}

if ( is_multisite() ) {
	$drworks_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $drworks_site_ids as $drworks_site_id ) {
		switch_to_blog( $drworks_site_id );
		drworks_uninstall_site();
		restore_current_blog();
	}
} else {
	drworks_uninstall_site();
}
