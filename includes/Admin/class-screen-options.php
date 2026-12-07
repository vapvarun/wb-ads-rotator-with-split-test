<?php
/**
 * Per-page Screen Option for every owner list table.
 *
 * @package WB_Ad_Manager
 * @since   3.2.0
 */

namespace WBAM\Admin;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core's Screen Options > "Number of items per page" for our list screens.
 *
 * A list table reads the value with get_items_per_page( $option, $default );
 * this class only shows the box (add_screen_option on the list's screen) and
 * lets WordPress save it (set-screen-option). The value is per-user meta, as
 * on Posts and Comments. Pro registers its own screens through register().
 *
 * @since 3.2.0
 */
final class Screen_Options {

	/**
	 * Registered screens: page slug => [ option name, default ].
	 *
	 * @var array<string, array{0: string, 1: int}>
	 */
	private static $screens = array();

	/**
	 * Register a list screen.
	 *
	 * @param string $page    Admin page slug (?page=).
	 * @param string $option  User option name; must end in _per_page.
	 * @param int    $per_page Rows per page when the user has not chosen.
	 * @return void
	 */
	public static function register( $page, $option, $per_page = 20 ) {
		self::$screens[ $page ] = array( $option, (int) $per_page );

		if ( ! has_filter( 'set-screen-option', array( __CLASS__, 'save' ) ) ) {
			add_action( 'current_screen', array( __CLASS__, 'add_option' ) );
			add_filter( 'set-screen-option', array( __CLASS__, 'save' ), 10, 3 );
		}
	}

	/**
	 * Add the per-page box on a registered screen.
	 *
	 * @return void
	 */
	public static function add_option() {
		global $plugin_page;

		if ( ! is_string( $plugin_page ) || ! isset( self::$screens[ $plugin_page ] ) ) {
			return;
		}

		// A sub-view (edit form, detail) of the same page is not a list.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		if ( in_array( $action, array( 'new', 'add', 'edit', 'view' ), true ) ) {
			return;
		}

		add_screen_option(
			'per_page',
			array(
				'default' => self::$screens[ $plugin_page ][1],
				'option'  => self::$screens[ $plugin_page ][0],
			)
		);
	}

	/**
	 * Let WordPress store a registered per-page value.
	 *
	 * @param mixed  $status Value to store, false to refuse.
	 * @param string $option Option name.
	 * @param mixed  $value  Submitted value (core already bounds it to 1-999).
	 * @return mixed
	 */
	public static function save( $status, $option, $value ) {
		foreach ( self::$screens as $screen ) {
			if ( $screen[0] === $option ) {
				return (int) $value;
			}
		}

		return $status;
	}
}
