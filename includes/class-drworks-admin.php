<?php
/**
 * Admin screens and actions.
 *
 * @package DrWorks
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds the Tools > Dr. Works screen, the scan AJAX endpoint and the ignore actions.
 */
class DrWorks_Admin {

	const PAGE_SLUG   = 'dr-works-content-audit';
	const AJAX_ACTION = 'drworks_scan';
	const NONCE       = 'drworks_scan_nonce';

	/**
	 * Admin screen hook suffix.
	 *
	 * @var string
	 */
	protected static $hook_suffix = '';

	/**
	 * Capability needed to use the plugin.
	 *
	 * @return string
	 */
	public static function capability() {
		/**
		 * Filter the capability that can run scans and see the report.
		 *
		 * @param string $capability Capability. Default manage_options.
		 */
		return (string) apply_filters( 'drworks_capability', 'manage_options' );
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_init', array( 'DrWorks_Settings', 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( __CLASS__, 'ajax_scan' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( DRWORKS_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Add the Tools submenu.
	 *
	 * @return void
	 */
	public static function add_menu() {
		self::$hook_suffix = (string) add_management_page(
			__( 'Dr. Works Content Audit', 'dr-works-content-audit' ),
			__( 'Dr. Works', 'dr-works-content-audit' ),
			self::capability(),
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);

		add_action( 'load-' . self::$hook_suffix, array( __CLASS__, 'handle_actions' ) );
	}

	/**
	 * Add a Report link on the Plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		$report = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'tools.php?page=' . self::PAGE_SLUG ) ),
			esc_html__( 'Report', 'dr-works-content-audit' )
		);

		array_unshift( $links, $report );

		return $links;
	}

	/**
	 * Load CSS and JS on the plugin screen only.
	 *
	 * @param string $hook_suffix Current admin screen.
	 * @return void
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( self::$hook_suffix !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style( 'drworks-admin', DRWORKS_URL . 'assets/admin.css', array(), DRWORKS_VERSION );
		wp_enqueue_script( 'drworks-admin', DRWORKS_URL . 'assets/admin.js', array(), DRWORKS_VERSION, true );
		wp_localize_script(
			'drworks-admin',
			'drworksAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => self::AJAX_ACTION,
				'nonce'   => wp_create_nonce( self::NONCE ),
				'i18n'    => array(
					/* translators: 1: posts scanned so far, 2: total posts. */
					'progress' => __( 'Scanned %1$s of %2$s', 'dr-works-content-audit' ),
					'done'     => __( 'Scan complete. Reloading the report…', 'dr-works-content-audit' ),
					'error'    => __( 'The scan could not finish. Reload the page and try again.', 'dr-works-content-audit' ),
					'working'  => __( 'Scanning…', 'dr-works-content-audit' ),
				),
			)
		);
	}

	/**
	 * AJAX endpoint that starts a scan or runs one batch.
	 *
	 * @return void
	 */
	public static function ajax_scan() {
		check_ajax_referer( self::NONCE, 'nonce' );

		if ( ! current_user_can( self::capability() ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'dr-works-content-audit' ) ), 403 );
		}

		$mode = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'step';

		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'admin' );
		}

		$state = ( 'start' === $mode ) ? DrWorks_Scanner::start() : DrWorks_Scanner::step();

		wp_send_json_success(
			array(
				'status'    => $state['status'],
				'processed' => (int) $state['processed'],
				'total'     => (int) $state['total'],
			)
		);
	}

	/**
	 * Handle ignore and bulk actions before any output, then redirect back.
	 *
	 * @return void
	 */
	public static function handle_actions() {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}

		$ids    = array();
		$action = '';

		if ( isset( $_GET['drworks_do'], $_GET['drworks_post'] ) ) {
			// Single row action from a link.
			$action  = sanitize_key( wp_unslash( $_GET['drworks_do'] ) );
			$post_id = absint( wp_unslash( $_GET['drworks_post'] ) );

			if ( ! in_array( $action, array( 'ignore', 'unignore' ), true ) || $post_id < 1 ) {
				return;
			}
			check_admin_referer( 'drworks_' . $action . '_' . $post_id );
			$ids = array( $post_id );
		} elseif ( isset( $_POST['drworks_ids'] ) && is_array( $_POST['drworks_ids'] ) ) {
			// Bulk action from the table form.
			$action = '';
			if ( isset( $_POST['action'] ) && '-1' !== $_POST['action'] ) {
				$action = sanitize_key( wp_unslash( $_POST['action'] ) );
			} elseif ( isset( $_POST['action2'] ) && '-1' !== $_POST['action2'] ) {
				$action = sanitize_key( wp_unslash( $_POST['action2'] ) );
			}

			if ( ! in_array( $action, array( 'ignore', 'unignore' ), true ) ) {
				return;
			}
			check_admin_referer( 'bulk-drworks_items' );
			$ids = array_map( 'absint', wp_unslash( $_POST['drworks_ids'] ) );
		} else {
			return;
		}

		$changed = 0;
		foreach ( array_unique( array_filter( $ids ) ) as $id ) {
			if ( ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			if ( 'ignore' === $action ) {
				update_post_meta( $id, '_drworks_ignored', '1' );
			} else {
				delete_post_meta( $id, '_drworks_ignored' );
			}
			++$changed;
		}

		$view     = DrWorks_Settings::current_view();
		$redirect = add_query_arg(
			array(
				'page'            => self::PAGE_SLUG,
				'view'            => $view,
				'drworks_changed' => $changed,
				'drworks_action'  => $action,
			),
			admin_url( 'tools.php' )
		);

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Render the whole screen.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'dr-works-content-audit' ), '', array( 'response' => 403 ) );
		}

		$state    = DrWorks_Scanner::get_state();
		$settings = DrWorks_Settings::get();
		$has_scan = ( 'done' === $state['status'] );

		echo '<div class="wrap drworks-wrap">';
		echo '<h1>' . esc_html__( 'Dr. Works Content Audit', 'dr-works-content-audit' ) . '</h1>';
		echo '<p class="drworks-lead">' . esc_html__( 'Find pages with no incoming links, posts that have gone stale, and thin content. Then open, update or ignore them from one report.', 'dr-works-content-audit' ) . '</p>';

		self::render_notices();
		self::render_scan_box( $state );

		if ( $has_scan ) {
			self::render_summary( $settings );

			require_once DRWORKS_DIR . 'includes/class-drworks-list-table.php';

			$table = new DrWorks_List_Table();
			$table->prepare_items();

			echo '<form method="post" action="' . esc_url( admin_url( 'tools.php?page=' . self::PAGE_SLUG ) ) . '">';
			echo '<input type="hidden" name="view" value="' . esc_attr( DrWorks_Settings::current_view() ) . '" />';
			$table->views();
			$table->search_box( __( 'Search titles', 'dr-works-content-audit' ), 'drworks-search' );
			$table->display();
			echo '</form>';
		} else {
			echo '<div class="drworks-empty">';
			echo '<h2>' . esc_html__( 'No scan yet', 'dr-works-content-audit' ) . '</h2>';
			echo '<p>' . esc_html__( 'Press "Scan my content" to build your first report. You will see orphan pages, stale posts and thin content in one list.', 'dr-works-content-audit' ) . '</p>';
			echo '</div>';
		}

		self::render_settings( $settings );
		echo '</div>';
	}

	/**
	 * Notices after an ignore action or a settings save.
	 *
	 * @return void
	 */
	protected static function render_notices() {
		// Display-only values set by our own redirect. They change nothing.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['drworks_changed'] ) ) {
			$count  = absint( wp_unslash( $_GET['drworks_changed'] ) );
			$action = isset( $_GET['drworks_action'] ) ? sanitize_key( wp_unslash( $_GET['drworks_action'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Recommended

			if ( 'unignore' === $action ) {
				/* translators: %s: number of items. */
				$message = _n( '%s item is no longer ignored.', '%s items are no longer ignored.', $count, 'dr-works-content-audit' );
			} else {
				/* translators: %s: number of items. */
				$message = _n( '%s item is now ignored.', '%s items are now ignored.', $count, 'dr-works-content-audit' );
			}

			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( $message, number_format_i18n( $count ) ) ) . '</p></div>';
		}
	}

	/**
	 * The scan button and progress area.
	 *
	 * @param array $state Scan state.
	 * @return void
	 */
	protected static function render_scan_box( array $state ) {
		echo '<div class="drworks-scan">';
		echo '<button type="button" class="button button-primary" id="drworks-scan-button">';
		echo esc_html( 'done' === $state['status'] ? __( 'Scan again', 'dr-works-content-audit' ) : __( 'Scan my content', 'dr-works-content-audit' ) );
		echo '</button> ';

		echo '<span class="drworks-scan-status" id="drworks-scan-status" role="status" aria-live="polite">';
		if ( 'done' === $state['status'] && $state['finished'] ) {
			printf(
				/* translators: 1: date and time of the last scan, 2: number of posts scanned. */
				esc_html__( 'Last scan: %1$s. %2$s items scanned.', 'dr-works-content-audit' ),
				esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $state['finished'] ) ),
				esc_html( number_format_i18n( (int) $state['processed'] ) )
			);
		} elseif ( 'running' === $state['status'] ) {
			esc_html_e( 'A scan was interrupted. Press the button to start again.', 'dr-works-content-audit' );
		}
		echo '</span>';

		echo '<progress id="drworks-progress" class="drworks-progress" max="100" value="0" hidden></progress>';
		echo '</div>';
	}

	/**
	 * Summary cards.
	 *
	 * @param array $settings Settings.
	 * @return void
	 */
	protected static function render_summary( array $settings ) {
		$stale_before = DrWorks_Settings::stale_before( $settings );
		$cards        = array(
			'orphan' => __( 'Orphans', 'dr-works-content-audit' ),
			'stale'  => __( 'Stale', 'dr-works-content-audit' ),
			'thin'   => __( 'Thin', 'dr-works-content-audit' ),
		);
		$hints        = array(
			'orphan' => __( 'No other page, post, menu or widget links to these.', 'dr-works-content-audit' ),
			/* translators: %d: number of months. */
			'stale'  => sprintf( _n( 'Not updated in %d month.', 'Not updated in %d months.', $settings['stale_months'], 'dr-works-content-audit' ), $settings['stale_months'] ),
			/* translators: %d: number of words. */
			'thin'   => sprintf( _n( 'Fewer than %d word.', 'Fewer than %d words.', $settings['thin_words'], 'dr-works-content-audit' ), $settings['thin_words'] ),
		);

		echo '<div class="drworks-cards">';
		foreach ( $cards as $slug => $label ) {
			$count = DrWorks_DB::count_view( $slug, $stale_before, $settings['thin_words'] );
			$url   = add_query_arg(
				array(
					'page' => self::PAGE_SLUG,
					'view' => $slug,
				),
				admin_url( 'tools.php' )
			);
			echo '<a class="drworks-card" href="' . esc_url( $url ) . '">';
			echo '<span class="drworks-card-number">' . esc_html( number_format_i18n( $count ) ) . '</span>';
			echo '<span class="drworks-card-label">' . esc_html( $label ) . '</span>';
			echo '<span class="drworks-card-hint">' . esc_html( $hints[ $slug ] ) . '</span>';
			echo '</a>';
		}
		echo '</div>';
	}

	/**
	 * The settings form.
	 *
	 * @param array $settings Settings.
	 * @return void
	 */
	protected static function render_settings( array $settings ) {
		$option = DrWorks_Settings::OPTION;

		echo '<div class="drworks-settings">';
		echo '<h2>' . esc_html__( 'Settings', 'dr-works-content-audit' ) . '</h2>';
		echo '<form method="post" action="options.php">';
		settings_fields( DrWorks_Settings::GROUP );

		echo '<table class="form-table" role="presentation"><tbody>';

		echo '<tr><th scope="row">' . esc_html__( 'Content to scan', 'dr-works-content-audit' ) . '</th><td><fieldset>';
		echo '<legend class="screen-reader-text"><span>' . esc_html__( 'Content to scan', 'dr-works-content-audit' ) . '</span></legend>';
		foreach ( DrWorks_Settings::available_post_types() as $slug => $label ) {
			printf(
				'<label><input type="checkbox" name="%1$s[post_types][]" value="%2$s"%3$s /> %4$s</label><br />',
				esc_attr( $option ),
				esc_attr( $slug ),
				checked( in_array( $slug, $settings['post_types'], true ), true, false ),
				esc_html( $label )
			);
		}
		echo '<p class="description">' . esc_html__( 'Changes to this list apply the next time you scan.', 'dr-works-content-audit' ) . '</p>';
		echo '</fieldset></td></tr>';

		echo '<tr><th scope="row"><label for="drworks-stale-months">' . esc_html__( 'Stale after (months)', 'dr-works-content-audit' ) . '</label></th><td>';
		printf(
			'<input type="number" min="1" max="120" step="1" class="small-text" id="drworks-stale-months" name="%1$s[stale_months]" value="%2$d" />',
			esc_attr( $option ),
			(int) $settings['stale_months']
		);
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="drworks-thin-words">' . esc_html__( 'Thin below (words)', 'dr-works-content-audit' ) . '</label></th><td>';
		printf(
			'<input type="number" min="10" max="5000" step="10" class="small-text" id="drworks-thin-words" name="%1$s[thin_words]" value="%2$d" />',
			esc_attr( $option ),
			(int) $settings['thin_words']
		);
		echo '</td></tr>';

		echo '</tbody></table>';
		submit_button( __( 'Save settings', 'dr-works-content-audit' ) );
		echo '</form>';

		echo '<p class="description">' . esc_html__( 'Links are read from saved content, menus and widgets. Nothing is sent to any other site.', 'dr-works-content-audit' ) . '</p>';
		echo '</div>';
	}
}
