<?php
/**
 * Plugin bootstrap.
 *
 * @package DrWorks
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin into WordPress.
 */
class DrWorks_Plugin {

	/**
	 * Run on activation: create the tables.
	 *
	 * @return void
	 */
	public static function activate() {
		DrWorks_DB::install();

		if ( false === get_option( DrWorks_Settings::OPTION, false ) ) {
			add_option( DrWorks_Settings::OPTION, DrWorks_Settings::defaults(), '', false );
		}
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_init', array( 'DrWorks_DB', 'maybe_upgrade' ) );
		add_action( 'deleted_post', array( __CLASS__, 'forget_post' ) );

		if ( is_admin() ) {
			DrWorks_Admin::init();
		}
	}

	/**
	 * Remove a deleted post from the index and the link graph.
	 *
	 * @param int $post_id Deleted post ID.
	 * @return void
	 */
	public static function forget_post( $post_id ) {
		global $wpdb;

		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return;
		}

		$wpdb->delete( DrWorks_DB::index_table(), array( 'post_id' => $post_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( DrWorks_DB::links_table(), array( 'source_id' => $post_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( DrWorks_DB::links_table(), array( 'target_id' => $post_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}
}
