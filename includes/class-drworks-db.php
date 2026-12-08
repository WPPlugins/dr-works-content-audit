<?php
/**
 * Database layer: schema and queries.
 *
 * @package DrWorks
 */

defined( 'ABSPATH' ) || exit;

/**
 * Creates the plugin tables and runs every query against them.
 *
 * Table names are built only from $wpdb->prefix plus a fixed suffix. All
 * dynamic values go through $wpdb->prepare().
 */
class DrWorks_DB {

	const DB_VERSION        = '1';
	const DB_VERSION_OPTION = 'drworks_db_version';

	/**
	 * Name of the per-post index table.
	 *
	 * @return string
	 */
	public static function index_table() {
		global $wpdb;
		return $wpdb->prefix . 'drworks_index';
	}

	/**
	 * Name of the link graph table.
	 *
	 * @return string
	 */
	public static function links_table() {
		global $wpdb;
		return $wpdb->prefix . 'drworks_links';
	}

	/**
	 * Create or upgrade the tables.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$index_table     = self::index_table();
		$links_table     = self::links_table();

		$sql_index = "CREATE TABLE {$index_table} (
			post_id bigint(20) unsigned NOT NULL,
			post_type varchar(20) NOT NULL DEFAULT '',
			word_count int(10) unsigned NOT NULL DEFAULT 0,
			outbound int(10) unsigned NOT NULL DEFAULT 0,
			inbound int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (post_id),
			KEY inbound (inbound),
			KEY post_type (post_type)
		) {$charset_collate};";

		$sql_links = "CREATE TABLE {$links_table} (
			source_id bigint(20) unsigned NOT NULL,
			target_id bigint(20) unsigned NOT NULL,
			PRIMARY KEY  (source_id,target_id),
			KEY target_id (target_id)
		) {$charset_collate};";

		dbDelta( $sql_index );
		dbDelta( $sql_links );

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Install the tables again when the stored schema version is old or missing.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Drop both tables.
	 *
	 * @return void
	 */
	public static function drop_tables() {
		global $wpdb;

		// Table names come from $wpdb->prefix plus a fixed suffix. Dropping them is the whole point of uninstalling.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::index_table() );
		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::links_table() );
		// phpcs:enable
	}

	/**
	 * Remove every row from both tables.
	 *
	 * @return void
	 */
	public static function clear() {
		global $wpdb;

		$index_table = self::index_table();
		$links_table = self::links_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->query( "DELETE FROM {$index_table}" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->query( "DELETE FROM {$links_table}" );
	}

	/**
	 * Save one scanned post.
	 *
	 * @param int    $post_id    Post ID.
	 * @param string $post_type  Post type.
	 * @param int    $word_count Words in the content.
	 * @param int    $outbound   Number of distinct internal posts it links to.
	 * @return void
	 */
	public static function save_index_row( $post_id, $post_type, $word_count, $outbound ) {
		global $wpdb;

		$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			self::index_table(),
			array(
				'post_id'    => absint( $post_id ),
				'post_type'  => substr( sanitize_key( $post_type ), 0, 20 ),
				'word_count' => absint( $word_count ),
				'outbound'   => absint( $outbound ),
				'inbound'    => 0,
			),
			array( '%d', '%s', '%d', '%d', '%d' )
		);
	}

	/**
	 * Save links from one source to a list of target posts.
	 *
	 * @param int   $source_id  Source post ID, or 0 for menus and widgets.
	 * @param int[] $target_ids Target post IDs.
	 * @return void
	 */
	public static function save_links( $source_id, array $target_ids ) {
		global $wpdb;

		foreach ( array_unique( array_map( 'absint', $target_ids ) ) as $target_id ) {
			if ( $target_id < 1 ) {
				continue;
			}
			$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				self::links_table(),
				array(
					'source_id' => absint( $source_id ),
					'target_id' => $target_id,
				),
				array( '%d', '%d' )
			);
		}
	}

	/**
	 * Recalculate inbound link counts for every indexed post.
	 *
	 * A link from a post to itself never counts.
	 *
	 * @return void
	 */
	public static function recount_inbound() {
		global $wpdb;

		$index_table = self::index_table();
		$links_table = self::links_table();

		// Table names are fixed strings built from $wpdb->prefix. There are no user values in this query.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->query(
			"UPDATE {$index_table} SET inbound = (
				SELECT COUNT(*) FROM {$links_table}
				WHERE {$links_table}.target_id = {$index_table}.post_id
				AND {$links_table}.source_id <> {$index_table}.post_id
			)"
		);
		// phpcs:enable
	}

	/**
	 * Count the indexed rows.
	 *
	 * @return int
	 */
	public static function count_indexed() {
		global $wpdb;

		$index_table = self::index_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$index_table}" );
	}

	/**
	 * Build the WHERE fragment for a report view.
	 *
	 * @param string $view         One of attention, orphan, stale, thin, ignored, all.
	 * @param string $stale_before MySQL GMT datetime. Posts modified before it are stale.
	 * @param int    $thin_words   Posts with fewer words are thin.
	 * @return string Prepared SQL, safe to append after WHERE.
	 */
	protected static function view_where( $view, $stale_before, $thin_words ) {
		global $wpdb;

		$stale  = $wpdb->prepare( 'p.post_modified_gmt < %s', $stale_before );
		$thin   = $wpdb->prepare( 'i.word_count < %d', $thin_words );
		$orph   = 'i.inbound = 0';
		$hidden = "( COALESCE( pm.meta_value, '' ) = '1' )";

		switch ( $view ) {
			case 'orphan':
				return "{$orph} AND NOT {$hidden}";
			case 'stale':
				return "{$stale} AND NOT {$hidden}";
			case 'thin':
				return "{$thin} AND NOT {$hidden}";
			case 'ignored':
				return $hidden;
			case 'all':
				return '1 = 1';
			case 'attention':
			default:
				return "( {$orph} OR {$stale} OR {$thin} ) AND NOT {$hidden}";
		}
	}

	/**
	 * Count rows for a report view.
	 *
	 * @param string $view         View slug.
	 * @param string $stale_before MySQL GMT datetime.
	 * @param int    $thin_words   Thin content threshold in words.
	 * @return int
	 */
	public static function count_view( $view, $stale_before, $thin_words ) {
		global $wpdb;

		$index_table = self::index_table();
		$where       = self::view_where( $view, $stale_before, $thin_words );

		// The WHERE fragment is built by view_where() from fixed strings and prepared values.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$count = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$index_table} i
			INNER JOIN {$wpdb->posts} p ON p.ID = i.post_id AND p.post_status = 'publish'
			LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_drworks_ignored'
			WHERE {$where}"
		);
		// phpcs:enable

		return $count;
	}

	/**
	 * Fetch one page of rows for a report view.
	 *
	 * @param array $args {
	 *     Query arguments.
	 *
	 *     @type string $view         View slug.
	 *     @type string $stale_before MySQL GMT datetime.
	 *     @type int    $thin_words   Thin content threshold.
	 *     @type string $post_type    Optional post type filter.
	 *     @type string $search       Optional title search.
	 *     @type string $orderby      One of title, type, inbound, outbound, words, modified.
	 *     @type string $order        ASC or DESC.
	 *     @type int    $per_page     Rows per page.
	 *     @type int    $offset       Row offset.
	 * }
	 * @return array{rows: array, total: int}
	 */
	public static function query_rows( array $args ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'view'         => 'attention',
				'stale_before' => gmdate( 'Y-m-d H:i:s' ),
				'thin_words'   => 300,
				'post_type'    => '',
				'search'       => '',
				'orderby'      => 'inbound',
				'order'        => 'ASC',
				'per_page'     => 20,
				'offset'       => 0,
			)
		);

		$index_table = self::index_table();
		$where       = self::view_where( $args['view'], $args['stale_before'], (int) $args['thin_words'] );

		if ( '' !== $args['post_type'] ) {
			$where .= $wpdb->prepare( ' AND i.post_type = %s', $args['post_type'] );
		}
		if ( '' !== $args['search'] ) {
			$where .= $wpdb->prepare( ' AND p.post_title LIKE %s', '%' . $wpdb->esc_like( $args['search'] ) . '%' );
		}

		$orderby_map = array(
			'title'    => 'p.post_title',
			'type'     => 'i.post_type',
			'inbound'  => 'i.inbound',
			'outbound' => 'i.outbound',
			'words'    => 'i.word_count',
			'modified' => 'p.post_modified_gmt',
		);
		$orderby     = isset( $orderby_map[ $args['orderby'] ] ) ? $orderby_map[ $args['orderby'] ] : 'i.inbound';
		$order       = ( 'DESC' === strtoupper( $args['order'] ) ) ? 'DESC' : 'ASC';

		$from = "FROM {$index_table} i
			INNER JOIN {$wpdb->posts} p ON p.ID = i.post_id AND p.post_status = 'publish'
			LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_drworks_ignored'
			WHERE {$where}";

		// $from and $where only contain fixed strings and values already passed through prepare().
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) {$from}" );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT i.post_id, i.post_type, i.word_count, i.inbound, i.outbound, p.post_title, p.post_modified_gmt, pm.meta_value AS ignored
				{$from}
				ORDER BY {$orderby} {$order}, i.post_id ASC
				LIMIT %d OFFSET %d",
				max( 1, (int) $args['per_page'] ),
				max( 0, (int) $args['offset'] )
			),
			ARRAY_A
		);
		// phpcs:enable

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}
}
