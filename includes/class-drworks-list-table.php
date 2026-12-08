<?php
/**
 * Report table.
 *
 * @package DrWorks
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Lists the audited posts with their link, size and age numbers.
 */
class DrWorks_List_Table extends WP_List_Table {

	/**
	 * Saved settings.
	 *
	 * @var array
	 */
	protected $settings;

	/**
	 * Current view slug.
	 *
	 * @var string
	 */
	protected $view;

	/**
	 * GMT datetime before which posts are stale.
	 *
	 * @var string
	 */
	protected $stale_before;

	/**
	 * Set up the table.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'drworks_item',
				'plural'   => 'drworks_items',
				'ajax'     => false,
			)
		);

		$this->settings     = DrWorks_Settings::get();
		$this->stale_before = DrWorks_Settings::stale_before( $this->settings );
		$this->view         = DrWorks_Settings::current_view();
	}

	/**
	 * Column definitions.
	 *
	 * @return array<string,string>
	 */
	public function get_columns() {
		return array(
			'cb'       => '<input type="checkbox" />',
			'title'    => __( 'Title', 'dr-works-content-audit' ),
			'type'     => __( 'Type', 'dr-works-content-audit' ),
			'issues'   => __( 'Issues', 'dr-works-content-audit' ),
			'inbound'  => __( 'Links in', 'dr-works-content-audit' ),
			'outbound' => __( 'Links out', 'dr-works-content-audit' ),
			'words'    => __( 'Words', 'dr-works-content-audit' ),
			'modified' => __( 'Last modified', 'dr-works-content-audit' ),
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'title'    => array( 'title', false ),
			'type'     => array( 'type', false ),
			'inbound'  => array( 'inbound', true ),
			'outbound' => array( 'outbound', false ),
			'words'    => array( 'words', false ),
			'modified' => array( 'modified', false ),
		);
	}

	/**
	 * Views links with counts.
	 *
	 * @return array<string,string>
	 */
	protected function get_views() {
		$links = array();

		foreach ( DrWorks_Settings::views() as $slug => $label ) {
			$count = DrWorks_DB::count_view( $slug, $this->stale_before, $this->settings['thin_words'] );
			$url   = add_query_arg(
				array(
					'page' => DrWorks_Admin::PAGE_SLUG,
					'view' => $slug,
				),
				admin_url( 'tools.php' )
			);

			$links[ $slug ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( $url ),
				$this->view === $slug ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				esc_html( number_format_i18n( $count ) )
			);
		}

		return $links;
	}

	/**
	 * Bulk actions.
	 *
	 * @return array<string,string>
	 */
	protected function get_bulk_actions() {
		if ( 'ignored' === $this->view ) {
			return array( 'unignore' => __( 'Stop ignoring', 'dr-works-content-audit' ) );
		}

		return array( 'ignore' => __( 'Ignore', 'dr-works-content-audit' ) );
	}

	/**
	 * Fetch the rows for the current request.
	 *
	 * @return void
	 */
	public function prepare_items() {
		$per_page = 20;
		$paged    = $this->get_pagenum();

		// Read-only filters on a report screen. No data is changed.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$orderby   = isset( $_REQUEST['orderby'] ) ? sanitize_key( wp_unslash( $_REQUEST['orderby'] ) ) : 'inbound';
		$order     = isset( $_REQUEST['order'] ) ? sanitize_key( wp_unslash( $_REQUEST['order'] ) ) : 'asc';
		$search    = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '';
		$post_type = isset( $_REQUEST['post_type'] ) ? sanitize_key( wp_unslash( $_REQUEST['post_type'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$result = DrWorks_DB::query_rows(
			array(
				'view'         => $this->view,
				'stale_before' => $this->stale_before,
				'thin_words'   => $this->settings['thin_words'],
				'post_type'    => $post_type,
				'search'       => $search,
				'orderby'      => $orderby,
				'order'        => $order,
				'per_page'     => $per_page,
				'offset'       => ( $paged - 1 ) * $per_page,
			)
		);

		$this->items = $result['rows'];

		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => $per_page,
			)
		);

		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'title' );
	}

	/**
	 * Message for an empty table.
	 *
	 * @return void
	 */
	public function no_items() {
		if ( 'attention' === $this->view ) {
			echo '<p class="drworks-empty-row">' . esc_html__( 'Nothing needs attention. Every scanned item has incoming links, is recent, and has enough text.', 'dr-works-content-audit' ) . '</p>';
			return;
		}
		echo '<p class="drworks-empty-row">' . esc_html__( 'No items in this view.', 'dr-works-content-audit' ) . '</p>';
	}

	/**
	 * Checkbox column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="drworks_ids[]" value="%d" />', (int) $item['post_id'] );
	}

	/**
	 * Title column with row actions.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_title( $item ) {
		$post_id = (int) $item['post_id'];
		$title   = '' !== $item['post_title'] ? $item['post_title'] : __( '(no title)', 'dr-works-content-audit' );
		$output  = '<strong>' . esc_html( $title ) . '</strong>';

		$actions = array();

		if ( current_user_can( 'edit_post', $post_id ) ) {
			$actions['edit'] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( get_edit_post_link( $post_id ) ),
				esc_html__( 'Edit', 'dr-works-content-audit' )
			);
		}

		$permalink = get_permalink( $post_id );
		if ( $permalink ) {
			$actions['view'] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( $permalink ),
				esc_html__( 'View', 'dr-works-content-audit' )
			);
		}

		$is_ignored = ! empty( $item['ignored'] );
		$action     = $is_ignored ? 'unignore' : 'ignore';
		$ignore_url = wp_nonce_url(
			add_query_arg(
				array(
					'page'         => DrWorks_Admin::PAGE_SLUG,
					'drworks_do'   => $action,
					'drworks_post' => $post_id,
					'view'         => $this->view,
				),
				admin_url( 'tools.php' )
			),
			'drworks_' . $action . '_' . $post_id
		);

		$actions[ $action ] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( $ignore_url ),
			$is_ignored ? esc_html__( 'Stop ignoring', 'dr-works-content-audit' ) : esc_html__( 'Ignore', 'dr-works-content-audit' )
		);

		return $output . $this->row_actions( $actions );
	}

	/**
	 * Issues column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_issues( $item ) {
		$labels = array();

		if ( 0 === (int) $item['inbound'] ) {
			$labels[] = '<span class="drworks-badge drworks-badge-orphan">' . esc_html__( 'Orphan', 'dr-works-content-audit' ) . '</span>';
		}
		if ( $item['post_modified_gmt'] < $this->stale_before ) {
			$labels[] = '<span class="drworks-badge drworks-badge-stale">' . esc_html__( 'Stale', 'dr-works-content-audit' ) . '</span>';
		}
		if ( (int) $item['word_count'] < (int) $this->settings['thin_words'] ) {
			$labels[] = '<span class="drworks-badge drworks-badge-thin">' . esc_html__( 'Thin', 'dr-works-content-audit' ) . '</span>';
		}
		if ( empty( $labels ) ) {
			return '<span aria-hidden="true">&mdash;</span><span class="screen-reader-text">' . esc_html__( 'No issues', 'dr-works-content-audit' ) . '</span>';
		}

		// Every label above is built from translated, escaped text.
		return implode( ' ', $labels );
	}

	/**
	 * Default column renderer.
	 *
	 * @param array  $item        Row.
	 * @param string $column_name Column slug.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'type':
				$object = get_post_type_object( $item['post_type'] );
				return esc_html( $object ? $object->labels->singular_name : $item['post_type'] );
			case 'inbound':
				return esc_html( number_format_i18n( (int) $item['inbound'] ) );
			case 'outbound':
				return esc_html( number_format_i18n( (int) $item['outbound'] ) );
			case 'words':
				return esc_html( number_format_i18n( (int) $item['word_count'] ) );
			case 'modified':
				$timestamp = strtotime( $item['post_modified_gmt'] . ' UTC' );
				return esc_html( $timestamp ? wp_date( get_option( 'date_format' ), $timestamp ) : '' );
		}

		return '';
	}

	/**
	 * Post type filter above the table.
	 *
	 * @param string $which Top or bottom.
	 * @return void
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}

		// Read-only filter on a report screen. No data is changed.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$selected = isset( $_REQUEST['post_type'] ) ? sanitize_key( wp_unslash( $_REQUEST['post_type'] ) ) : '';

		echo '<div class="alignleft actions">';
		echo '<label class="screen-reader-text" for="drworks-post-type">' . esc_html__( 'Filter by type', 'dr-works-content-audit' ) . '</label>';
		echo '<select name="post_type" id="drworks-post-type">';
		echo '<option value="">' . esc_html__( 'All types', 'dr-works-content-audit' ) . '</option>';
		foreach ( $this->settings['post_types'] as $slug ) {
			$object = get_post_type_object( $slug );
			if ( ! $object ) {
				continue;
			}
			printf(
				'<option value="%1$s"%2$s>%3$s</option>',
				esc_attr( $slug ),
				selected( $selected, $slug, false ),
				esc_html( $object->labels->name )
			);
		}
		echo '</select>';
		submit_button( __( 'Filter', 'dr-works-content-audit' ), '', 'filter_action', false );
		echo '</div>';
	}
}
