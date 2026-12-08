<?php
/**
 * Content scanner: finds internal links and word counts.
 *
 * @package DrWorks
 */

defined( 'ABSPATH' ) || exit;

/**
 * Walks published content in small batches and records which posts link to which.
 *
 * Links are read from the stored post content, so nothing is rendered and no
 * request is made to the front end or to any other site.
 */
class DrWorks_Scanner {

	const STATE_OPTION = 'drworks_scan';

	/**
	 * Per-request cache of URL to post ID lookups.
	 *
	 * @var array<string,int>
	 */
	protected static $url_cache = array();

	/**
	 * Default scan state.
	 *
	 * @return array
	 */
	public static function default_state() {
		return array(
			'status'     => 'idle',
			'last_id'    => 0,
			'processed'  => 0,
			'total'      => 0,
			'started'    => 0,
			'finished'   => 0,
			'post_types' => array(),
		);
	}

	/**
	 * Current scan state.
	 *
	 * @return array
	 */
	public static function get_state() {
		$state = get_option( self::STATE_OPTION, array() );

		return wp_parse_args( is_array( $state ) ? $state : array(), self::default_state() );
	}

	/**
	 * Save the scan state without autoloading it.
	 *
	 * @param array $state State.
	 * @return void
	 */
	protected static function save_state( array $state ) {
		update_option( self::STATE_OPTION, $state, false );
	}

	/**
	 * Post IDs that are never reported, such as the home page and the privacy policy.
	 *
	 * @return int[]
	 */
	public static function exempt_ids() {
		$ids = array(
			(int) get_option( 'page_on_front' ),
			(int) get_option( 'page_for_posts' ),
			(int) get_option( 'wp_page_for_privacy_policy' ),
		);

		/**
		 * Filter the post IDs left out of the report.
		 *
		 * @param int[] $ids Post IDs.
		 */
		$ids = apply_filters( 'drworks_exempt_post_ids', $ids );

		return array_values( array_filter( array_map( 'absint', (array) $ids ) ) );
	}

	/**
	 * Build the SQL fragment that selects the posts to scan.
	 *
	 * @param string[] $post_types Post types.
	 * @param int[]    $exempt     Excluded IDs.
	 * @return array{0:string,1:array} SQL fragment with placeholders, and its values.
	 */
	protected static function scope_sql( array $post_types, array $exempt ) {
		$values = $post_types;
		$sql    = "post_status = 'publish' AND post_type IN (" . implode( ', ', array_fill( 0, count( $post_types ), '%s' ) ) . ')';

		if ( ! empty( $exempt ) ) {
			$sql   .= ' AND ID NOT IN (' . implode( ', ', array_fill( 0, count( $exempt ), '%d' ) ) . ')';
			$values = array_merge( $values, $exempt );
		}

		return array( $sql, $values );
	}

	/**
	 * Start a new scan. Existing results are cleared.
	 *
	 * @return array Scan state.
	 */
	public static function start() {
		global $wpdb;

		$settings   = DrWorks_Settings::get();
		$post_types = $settings['post_types'];
		$exempt     = self::exempt_ids();

		list( $scope, $values ) = self::scope_sql( $post_types, $exempt );

		// $scope holds fixed text and placeholders only.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE {$scope}", $values ) );

		DrWorks_DB::clear();
		self::$url_cache = array();

		$state               = self::default_state();
		$state['status']     = 'running';
		$state['total']      = $total;
		$state['started']    = time();
		$state['post_types'] = $post_types;

		self::save_state( $state );

		return $state;
	}

	/**
	 * Process one batch. Starts a scan first when none is running.
	 *
	 * @param int $batch_size Posts per batch.
	 * @return array Scan state.
	 */
	public static function step( $batch_size = 0 ) {
		global $wpdb;

		$state = self::get_state();
		if ( 'running' !== $state['status'] ) {
			$state = self::start();
		}

		if ( $batch_size < 1 ) {
			/**
			 * Filter how many posts one scan request processes.
			 *
			 * @param int $size Batch size.
			 */
			$batch_size = (int) apply_filters( 'drworks_batch_size', 20 );
		}
		$batch_size = min( 200, max( 1, $batch_size ) );

		list( $scope, $values ) = self::scope_sql( $state['post_types'], self::exempt_ids() );
		$values[]               = (int) $state['last_id'];
		$values[]               = $batch_size;

		// $scope holds fixed text and placeholders only.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE {$scope} AND ID > %d ORDER BY ID ASC LIMIT %d", $values ) );
		$ids = array_map( 'absint', $ids );

		if ( empty( $ids ) ) {
			return self::finish( $state );
		}

		_prime_post_caches( $ids, false, true );

		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( $post instanceof WP_Post ) {
				self::process_post( $post );
			}
			$state['last_id'] = $id;
			++$state['processed'];
		}

		self::save_state( $state );

		return $state;
	}

	/**
	 * Run a whole scan in one call. Used by WP-CLI.
	 *
	 * @param callable|null $progress Called with the state after every batch.
	 * @return array Final state.
	 */
	public static function run_all( $progress = null ) {
		$state = self::start();

		while ( 'running' === $state['status'] ) {
			$state = self::step();
			if ( is_callable( $progress ) ) {
				call_user_func( $progress, $state );
			}
		}

		return $state;
	}

	/**
	 * Index one post: store its word count and the posts it links to.
	 *
	 * @param WP_Post $post Post to index.
	 * @return void
	 */
	public static function process_post( WP_Post $post ) {
		$content = self::content_for( $post );
		$targets = self::resolve_targets( self::extract_urls( $content ) );
		$targets = array_values( array_diff( $targets, array( (int) $post->ID ) ) );

		DrWorks_DB::save_index_row( $post->ID, $post->post_type, self::count_words( $content ), count( $targets ) );
		DrWorks_DB::save_links( $post->ID, $targets );
	}

	/**
	 * Stored content of a post, plus builder data that holds links outside post_content.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	protected static function content_for( WP_Post $post ) {
		$content = (string) $post->post_content;

		$elementor = get_post_meta( $post->ID, '_elementor_data', true );
		if ( is_string( $elementor ) && '' !== $elementor ) {
			$content .= "\n" . $elementor;
		}

		/**
		 * Filter the content that is searched for links.
		 *
		 * @param string  $content Content.
		 * @param WP_Post $post    Post.
		 */
		return (string) apply_filters( 'drworks_scan_content', $content, $post );
	}

	/**
	 * Count words, or characters for languages that do not use spaces.
	 *
	 * @param string $content Content with markup.
	 * @return int
	 */
	public static function count_words( $content ) {
		$text = wp_strip_all_tags( strip_shortcodes( (string) $content ) );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );

		/* translators: If your word count is based on single characters (such as East Asian characters), enter 'characters_excluding_spaces' or 'characters_including_spaces'. Otherwise, enter 'words'. Do not translate into your own language. */
		$type = _x( 'words', 'Word count type. Do not translate!', 'dr-works-content-audit' );

		if ( 'characters_excluding_spaces' === $type ) {
			return (int) preg_match_all( '/\S/u', $text );
		}
		if ( 'characters_including_spaces' === $type ) {
			return (int) preg_match_all( '/./us', $text );
		}

		return (int) preg_match_all( "/[\p{L}\p{N}][\p{L}\p{N}'’-]*/u", $text );
	}

	/**
	 * Pull link URLs out of HTML, block comments, shortcode attributes and builder JSON.
	 *
	 * @param string $content Content.
	 * @return string[] Unique raw URLs.
	 */
	public static function extract_urls( $content ) {
		$content = (string) $content;
		$urls    = array();

		// HTML attributes and shortcode attributes such as href="..." or button_url="...".
		if ( preg_match_all( '/\b(?:href|[\w-]*url)\s*=\s*(["\'])(.*?)\1/is', $content, $matches ) ) {
			$urls = array_merge( $urls, $matches[2] );
		}

		// JSON keys in block comments and builder data such as "url":"https:\/\/example.com\/".
		if ( preg_match_all( '/"(?:href|link|[\w-]*url)"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/i', $content, $matches ) ) {
			foreach ( $matches[1] as $raw ) {
				$decoded = json_decode( '"' . $raw . '"' );
				if ( is_string( $decoded ) ) {
					$urls[] = $decoded;
				}
			}
		}

		$clean = array();
		foreach ( $urls as $url ) {
			$url = trim( html_entity_decode( (string) $url, ENT_QUOTES, 'UTF-8' ) );
			if ( '' !== $url ) {
				$clean[ $url ] = true;
			}
		}

		return array_keys( $clean );
	}

	/**
	 * Turn a list of URLs into the IDs of the posts they point to on this site.
	 *
	 * @param string[] $urls Raw URLs.
	 * @return int[] Unique post IDs.
	 */
	public static function resolve_targets( array $urls ) {
		$ids = array();

		foreach ( $urls as $url ) {
			$id = self::resolve_url( $url );
			if ( $id > 0 ) {
				$ids[ $id ] = $id;
			}
		}

		return array_values( $ids );
	}

	/**
	 * Find the post an internal URL points to.
	 *
	 * @param string $url Raw URL from content.
	 * @return int Post ID, or 0 when the URL is external, not a post, or cannot be matched.
	 */
	public static function resolve_url( $url ) {
		$url = trim( (string) $url );

		if ( '' === $url || preg_match( '/^(?:#|mailto:|tel:|sms:|javascript:|data:|\{\{|\[)/i', $url ) ) {
			return 0;
		}

		$absolute = self::absolute_internal_url( $url );
		if ( '' === $absolute ) {
			return 0;
		}

		if ( ! isset( self::$url_cache[ $absolute ] ) ) {
			self::$url_cache[ $absolute ] = (int) url_to_postid( $absolute );
		}

		return self::$url_cache[ $absolute ];
	}

	/**
	 * Convert a URL to an absolute URL on this site, ignoring scheme and www differences.
	 *
	 * @param string $url Raw URL.
	 * @return string Absolute URL, or an empty string when it points to another site.
	 */
	protected static function absolute_internal_url( $url ) {
		$home = wp_parse_url( home_url( '/' ) );
		if ( empty( $home['host'] ) ) {
			return '';
		}

		// Protocol-relative URLs get a scheme so the parser sees the host.
		if ( 0 === strpos( $url, '//' ) ) {
			$url = 'https:' . $url;
		}

		$parts = wp_parse_url( $url );
		if ( false === $parts ) {
			return '';
		}

		$strip_www = static function ( $host ) {
			return preg_replace( '/^www\./', '', strtolower( (string) $host ) );
		};

		if ( ! empty( $parts['host'] ) ) {
			if ( $strip_www( $parts['host'] ) !== $strip_www( $home['host'] ) ) {
				return '';
			}
			$path = isset( $parts['path'] ) ? $parts['path'] : '/';
		} elseif ( isset( $parts['scheme'] ) ) {
			return '';
		} else {
			$path = isset( $parts['path'] ) ? $parts['path'] : '';
			if ( '' === $path || '/' !== $path[0] ) {
				$base = isset( $home['path'] ) ? $home['path'] : '/';
				$path = trailingslashit( $base ) . ltrim( $path, '/' );
			}
		}

		$rebuilt = $home['scheme'] . '://' . $home['host'];
		if ( ! empty( $home['port'] ) ) {
			$rebuilt .= ':' . $home['port'];
		}
		$rebuilt .= $path;

		if ( isset( $parts['query'] ) && '' !== $parts['query'] ) {
			$rebuilt .= '?' . $parts['query'];
		}

		return $rebuilt;
	}

	/**
	 * Finish a scan: record links from menus, widgets and site templates, then count.
	 *
	 * @param array $state Scan state.
	 * @return array Final state.
	 */
	protected static function finish( array $state ) {
		self::index_site_structure();
		DrWorks_DB::recount_inbound();

		$state['status']   = 'done';
		$state['finished'] = time();

		self::save_state( $state );

		return $state;
	}

	/**
	 * Count links that live outside posts, so linked pages are not reported as orphans.
	 *
	 * These links are stored with source 0 (menus and widgets) or with the ID of the
	 * navigation, template or reusable block that holds them.
	 *
	 * @return void
	 */
	protected static function index_site_structure() {
		// Classic menus.
		$menus = wp_get_nav_menus();
		foreach ( $menus as $menu ) {
			$items = wp_get_nav_menu_items( $menu->term_id );
			if ( ! is_array( $items ) ) {
				continue;
			}
			$targets = array();
			foreach ( $items as $item ) {
				if ( 'post_type' === $item->type && ! empty( $item->object_id ) ) {
					$targets[] = (int) $item->object_id;
				} elseif ( 'custom' === $item->type && ! empty( $item->url ) ) {
					$targets[] = self::resolve_url( $item->url );
				}
			}
			DrWorks_DB::save_links( 0, $targets );
		}

		// Widgets that hold text, HTML or blocks.
		$widget_sources = array(
			'widget_text'        => 'text',
			'widget_custom_html' => 'content',
			'widget_block'       => 'content',
		);
		foreach ( $widget_sources as $option => $field ) {
			$widgets = get_option( $option, array() );
			if ( ! is_array( $widgets ) ) {
				continue;
			}
			foreach ( $widgets as $widget ) {
				if ( is_array( $widget ) && isset( $widget[ $field ] ) && is_string( $widget[ $field ] ) ) {
					DrWorks_DB::save_links( 0, self::resolve_targets( self::extract_urls( $widget[ $field ] ) ) );
				}
			}
		}

		// Block navigation, templates, template parts and reusable blocks stored as posts.
		$structure_ids = get_posts(
			array(
				'post_type'        => array( 'wp_navigation', 'wp_template', 'wp_template_part', 'wp_block' ),
				'post_status'      => 'publish',
				'numberposts'      => -1,
				'fields'           => 'ids',
				'suppress_filters' => false,
				'no_found_rows'    => true,
			)
		);
		foreach ( $structure_ids as $structure_id ) {
			$structure_post = get_post( $structure_id );
			if ( $structure_post instanceof WP_Post ) {
				DrWorks_DB::save_links(
					$structure_post->ID,
					self::resolve_targets( self::extract_urls( $structure_post->post_content ) )
				);
			}
		}
	}
}
