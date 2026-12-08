<?php
/**
 * Plugin settings.
 *
 * @package DrWorks
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads, validates and saves the plugin settings.
 */
class DrWorks_Settings {

	const OPTION = 'drworks_settings';
	const GROUP  = 'drworks_settings_group';

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'post_types'   => array( 'post', 'page' ),
			'stale_months' => 12,
			'thin_words'   => 300,
		);
	}

	/**
	 * Register the setting with the Settings API.
	 *
	 * @return void
	 */
	public static function register() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Public post types the report can cover. Attachments are left out.
	 *
	 * @return array<string,string> Post type slug => label.
	 */
	public static function available_post_types() {
		$types  = get_post_types( array( 'public' => true ), 'objects' );
		$result = array();

		foreach ( $types as $slug => $object ) {
			if ( 'attachment' === $slug ) {
				continue;
			}
			$result[ $slug ] = $object->labels->name;
		}

		return $result;
	}

	/**
	 * Current settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$saved    = get_option( self::OPTION, array() );
		$settings = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );

		return self::sanitize( $settings );
	}

	/**
	 * Clean untrusted settings input.
	 *
	 * @param mixed $input Raw input.
	 * @return array Clean settings.
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$allowed  = array_keys( self::available_post_types() );

		$post_types = array();
		if ( isset( $input['post_types'] ) && is_array( $input['post_types'] ) ) {
			foreach ( $input['post_types'] as $slug ) {
				$slug = sanitize_key( $slug );
				if ( in_array( $slug, $allowed, true ) ) {
					$post_types[] = $slug;
				}
			}
		}
		if ( empty( $post_types ) ) {
			$post_types = array_values( array_intersect( $defaults['post_types'], $allowed ) );
		}

		$stale_months = isset( $input['stale_months'] ) ? absint( $input['stale_months'] ) : $defaults['stale_months'];
		$stale_months = min( 120, max( 1, $stale_months ) );

		$thin_words = isset( $input['thin_words'] ) ? absint( $input['thin_words'] ) : $defaults['thin_words'];
		$thin_words = min( 5000, max( 10, $thin_words ) );

		return array(
			'post_types'   => array_values( array_unique( $post_types ) ),
			'stale_months' => $stale_months,
			'thin_words'   => $thin_words,
		);
	}

	/**
	 * GMT datetime before which a post counts as stale.
	 *
	 * @param array|null $settings Settings, or null for the saved ones.
	 * @return string MySQL datetime in GMT.
	 */
	public static function stale_before( $settings = null ) {
		$settings = is_array( $settings ) ? $settings : self::get();

		return gmdate( 'Y-m-d H:i:s', strtotime( '-' . (int) $settings['stale_months'] . ' months' ) );
	}

	/**
	 * Report view slugs mapped to their labels.
	 *
	 * @return array<string,string>
	 */
	public static function views() {
		return array(
			'attention' => __( 'Needs attention', 'dr-works-content-audit' ),
			'orphan'    => __( 'Orphans', 'dr-works-content-audit' ),
			'stale'     => __( 'Stale', 'dr-works-content-audit' ),
			'thin'      => __( 'Thin', 'dr-works-content-audit' ),
			'ignored'   => __( 'Ignored', 'dr-works-content-audit' ),
			'all'       => __( 'All scanned', 'dr-works-content-audit' ),
		);
	}

	/**
	 * The requested report view, validated against the known views.
	 *
	 * @return string
	 */
	public static function current_view() {
		// Read-only filter on a report screen. No data is changed.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$view = isset( $_REQUEST['view'] ) ? sanitize_key( wp_unslash( $_REQUEST['view'] ) ) : 'attention';

		return array_key_exists( $view, self::views() ) ? $view : 'attention';
	}
}
