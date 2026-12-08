<?php
/**
 * WP-CLI commands.
 *
 * @package DrWorks
 */

defined( 'ABSPATH' ) || exit;

/**
 * Scan content and print the report from the command line.
 */
class DrWorks_CLI {

	/**
	 * Scan all published content for internal links.
	 *
	 * ## EXAMPLES
	 *
	 *     wp drworks scan
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 * @return void
	 */
	public function scan( $args, $assoc_args ) {
		unset( $args, $assoc_args );

		DrWorks_DB::maybe_upgrade();

		$state = DrWorks_Scanner::run_all();

		WP_CLI::success(
			sprintf(
				/* translators: %d: number of posts scanned. */
				_n( 'Scanned %d item.', 'Scanned %d items.', $state['processed'], 'dr-works-content-audit' ),
				$state['processed']
			)
		);
	}

	/**
	 * Print the report.
	 *
	 * ## OPTIONS
	 *
	 * [--view=<view>]
	 * : One of attention, orphan, stale, thin, ignored, all.
	 * ---
	 * default: attention
	 * ---
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - count
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp drworks report --view=orphan
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 * @return void
	 */
	public function report( $args, $assoc_args ) {
		unset( $args );

		$view = isset( $assoc_args['view'] ) ? sanitize_key( $assoc_args['view'] ) : 'attention';
		if ( ! array_key_exists( $view, DrWorks_Settings::views() ) ) {
			WP_CLI::error( 'Unknown view.' );
		}

		$settings = DrWorks_Settings::get();
		$result   = DrWorks_DB::query_rows(
			array(
				'view'         => $view,
				'stale_before' => DrWorks_Settings::stale_before( $settings ),
				'thin_words'   => $settings['thin_words'],
				'per_page'     => 100000,
			)
		);

		$items = array();
		foreach ( $result['rows'] as $row ) {
			$items[] = array(
				'ID'       => (int) $row['post_id'],
				'title'    => $row['post_title'],
				'type'     => $row['post_type'],
				'links_in' => (int) $row['inbound'],
				'words'    => (int) $row['word_count'],
				'modified' => $row['post_modified_gmt'],
			);
		}

		$format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table';
		if ( 'count' === $format ) {
			WP_CLI::line( (string) count( $items ) );
			return;
		}

		WP_CLI\Utils\format_items( $format, $items, array( 'ID', 'title', 'type', 'links_in', 'words', 'modified' ) );
	}
}
