<?php
/**
 * WB Ad Manager
 *
 * @link              https://wbcomdesigns.com
 * @since             1.0.0
 * @package           WB_Ad_Manager
 *
 * @wordpress-plugin
 * Plugin Name:       Wbcom Designs - WB Ad Manager
 * Plugin URI:        https://wbcomdesigns.com/downloads/wb-ad-manager-pro/
 * Description:       Comprehensive ad management for WordPress with ad rotation, split testing, multiple placements, Google AdSense, BuddyPress and bbPress integration.
 * Version:           3.2.0
 * Author:            Wbcom Designs
 * Author URI:        https://wbcomdesigns.com
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       wb-ads-rotator-with-split-test
 * Domain Path:       /languages
 * Requires at least: 6.9
 * Requires PHP:      8.1
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// One copy only: stop if this plugin is already loaded from another folder.
if ( defined( 'WB_ADS_ROTATOR_WITH_SPLIT_TEST_LOADED' ) ) {
	return;
}
define( 'WB_ADS_ROTATOR_WITH_SPLIT_TEST_LOADED', __FILE__ ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Wbcom one-copy guard, named after the WordPress.org slug.

// Stop before loading anything on a site below the supported floor, with a
// notice instead of a fatal. Kept to syntax any PHP can parse.
if ( version_compare( PHP_VERSION, '8.1', '<' ) || version_compare( get_bloginfo( 'version' ), '6.9', '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-error"><p>' . esc_html(
				sprintf(
					/* translators: 1: required PHP version, 2: required WordPress version */
					__( 'WB Ad Manager needs PHP %1$s and WordPress %2$s or newer, so it is not running. Ask your host to update PHP, or update WordPress.', 'wb-ads-rotator-with-split-test' ),
					'8.1',
					'6.9'
				)
			) . '</p></div>';
		}
	);
	return;
}

/**
 * Plugin constants.
 */
define( 'WBAM_VERSION', '3.2.0' );
define( 'WBAM_FILE', __FILE__ );
define( 'WBAM_PATH', plugin_dir_path( __FILE__ ) );
define( 'WBAM_URL', plugin_dir_url( __FILE__ ) );
define( 'WBAM_BASENAME', plugin_basename( __FILE__ ) );

// Manually load trait (traits need special handling).
require_once WBAM_PATH . 'includes/Core/trait-singleton.php';

// Global helper functions for format matching. Load early so hooks
// fired during plugins_loaded (pro plugin, mu-plugins) can call them.
require_once WBAM_PATH . 'includes/functions-ad-formats.php';
require_once WBAM_PATH . 'includes/functions-dates.php';

/**
 * Autoloader for plugin classes.
 *
 * @param string $class_fqn Fully-qualified class name.
 */
spl_autoload_register(
	function ( $class_fqn ) {
		$prefix = 'WBAM\\';
		$len    = strlen( $prefix );

		if ( strncmp( $prefix, $class_fqn, $len ) !== 0 ) {
				return;
		}

		$relative_class = substr( $class_fqn, $len );

		// Split into namespace parts and class name.
		$parts      = explode( '\\', $relative_class );
		$class_name = array_pop( $parts );
		$namespace  = implode( '/', $parts );

		// Convert class name: Underscores to hyphens, CamelCase to hyphen-separated.
		$file_name = str_replace( '_', '-', $class_name );
		$file_name = preg_replace( '/([a-z])([A-Z])/', '$1-$2', $file_name );
		$file_name = strtolower( $file_name );

		// Determine file type prefix.
		$file_prefix = 'class-';
		if ( strpos( $class_name, 'Interface' ) !== false || substr( $class_name, -9 ) === 'Interface' ) {
			$file_prefix = 'interface-';
			$file_name   = str_replace( '-interface', '', $file_name );
		} elseif ( strpos( $class_name, 'Trait' ) !== false || substr( $class_name, 0, 5 ) === 'Trait' ) {
			$file_prefix = 'trait-';
			$file_name   = str_replace( 'trait-', '', $file_name );
		}

		// Build file path.
		$file = WBAM_PATH . 'includes/' . $namespace . '/' . $file_prefix . $file_name . '.php';

		if ( file_exists( $file ) ) {
				require_once $file;
		}
	}
);

if ( ! function_exists( 'wbam_activate' ) ) {
	/**
	 * Plugin activation.
	 */
	function wbam_activate() {
		flush_rewrite_rules();

		if ( false === get_option( 'wbam_settings' ) ) {
			add_option( 'wbam_settings', array() );
		}

		// Run installer to create database tables. A fresh install gets the
		// current schema immediately (nothing to lose, cheap on an empty
		// database); an existing site being reactivated defers its migrations
		// to the next admin_init instead of running table-altering DDL inside
		// this activation request (see Installer::install()).
		require_once WBAM_PATH . 'includes/Core/trait-singleton.php';
		require_once WBAM_PATH . 'includes/Core/class-installer.php';
		$installer = WBAM\Core\Installer::get_instance();
		$installer->install( false );
		WBAM\Core\Installer::resume_utc_migration();

		set_transient( '_wbam_activation_redirect', true, 30 );
	}
}
register_activation_hook( __FILE__, 'wbam_activate' );

if ( ! function_exists( 'wbam_deactivate' ) ) {
	/**
	 * Plugin deactivation.
	 */
	function wbam_deactivate() {
		flush_rewrite_rules();
		wp_clear_scheduled_hook( 'wbam_analytics_rollup' );
		wp_unschedule_hook( 'wbam_geo_lookup' );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'wbam_analytics_rollup' );
			as_unschedule_all_actions( 'wbam_geo_lookup' );
		}
	}
}
register_deactivation_hook( __FILE__, 'wbam_deactivate' );

if ( ! function_exists( 'wbam_init' ) ) {
	/**
	 * Initialize the plugin.
	 */
	function wbam_init() {
		// Initialize plugin.
		WBAM\Core\Plugin::get_instance()->init();
	}
}
add_action( 'plugins_loaded', 'wbam_init' );

if ( ! function_exists( 'wbam' ) ) {
	/**
	 * Helper function to get plugin instance.
	 *
	 * @return WBAM\Core\Plugin
	 */
	function wbam() {
		return WBAM\Core\Plugin::get_instance();
	}
}

if ( ! function_exists( 'wbam_display_ad' ) ) {
	/**
	 * Helper function to display an ad.
	 *
	 * @param int   $ad_id   Ad post ID.
	 * @param array $options Display options.
	 * @return string
	 */
	function wbam_display_ad( $ad_id, $options = array() ) {
		// The caller named the ad, so it always shows (see Placement_Engine::render_ad()).
		return wbam()->placements()->render_ad( $ad_id, array_merge( array( 'explicit' => true ), (array) $options ) );
	}
}

if ( ! function_exists( 'wbam_get_ads' ) ) {
	/**
	 * Helper function to get ads for a placement.
	 *
	 * @param string $placement_id Placement ID.
	 * @return array
	 */
	function wbam_get_ads( $placement_id ) {
		return wbam()->placements()->get_ads_for_placement( $placement_id );
	}
}
