<?php
/**
 * Main Plugin Class
 *
 * @package WB_Ad_Manager
 * @since   1.0.0
 */

namespace WBAM\Core;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
use WBAM\Modules\Placements\Placement_Engine;
use WBAM\Modules\Targeting\Targeting_Engine;
use WBAM\Modules\Targeting\Frequency_Manager;
use WBAM\Modules\Links\Links_Module;
use WBAM\Admin\Admin;
use WBAM\Admin\Settings;
use WBAM\Admin\Email_Captures;
use WBAM\Admin\Display_Options;
use WBAM\Admin\Setup_Wizard;
use WBAM\Admin\Demo_Data_Cleaner;
use WBAM\Admin\Help_Docs;
use WBAM\Admin\Upgrade_Pro;
use WBAM\Admin\First_Install_Pointers;
use WBAM\Admin\Field_Tooltips;
use WBAM\Admin\List_Empty_States;
use WBAM\Admin\Notice_Suppressor;
use WBAM\Frontend\Frontend;
use WBAM\API\API_Bootstrap;

/**
 * Plugin class.
 */
class Plugin {

	use Singleton;

	/**
	 * Placement engine instance.
	 *
	 * @var Placement_Engine
	 */
	private $placements;

	/**
	 * Admin instance.
	 *
	 * @var Admin
	 */
	private $admin;

	/**
	 * Settings instance.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Frontend instance.
	 *
	 * @var Frontend
	 */
	private $frontend;

	/**
	 * Setup wizard instance.
	 *
	 * @var Setup_Wizard
	 */
	private $setup_wizard;

	/**
	 * Links module instance.
	 *
	 * @var Links_Module
	 */
	private $links;

	/**
	 * Initialize the plugin.
	 */
	public function init() {
		// Database updates for existing installs, run once under a lock (see
		// maybe_update_database()). Not on plugins_loaded: too early. On
		// wp_loaded too, not only admin_init: an auto-updated site runs the new
		// code on visitor pages, REST and cron before any admin logs in, and
		// those writes would hit the old schema (QA upgrade lab: "Table
		// wp_wbam_revenue doesn't exist" from a cron run). wp_loaded fires
		// before WP-Cron runs its events and before REST or a template is
		// served; with the version current it is one option compare. Priority
		// 5 so Free's tables exist before Pro's step (priority 10) runs.
		add_action( 'admin_init', array( $this, 'maybe_update_database' ) );
		add_action( 'wp_loaded', array( $this, 'maybe_update_database' ), 5 );

		// Register post type on init hook (rewrite rules need this).
		add_action( 'init', array( $this, 'register_post_type' ), 5 );

		$this->init_components();
		$this->setup_hooks();

		/**
		 * Fires once the plugin's components and hooks are fully wired.
		 * The safe point for add-ons (including Pro) to register their
		 * own placements, ad types and integrations.
		 *
		 * @since 1.0.0
		 */
		do_action( 'wbam_init' );
	}

	/**
	 * Check and run database updates if needed.
	 *
	 * This ensures existing installations get new tables without requiring
	 * plugin deactivation/reactivation, on the next wp-admin request.
	 *
	 * Hooked to admin_init only, and locked: two admin requests both loaded
	 * before either finished upgrading would otherwise both run every
	 * pending migration concurrently. The stored version is re-read directly
	 * from the database once the lock is held, bypassing the options cache,
	 * so a persistent object cache cannot serve a stale copy from before the
	 * other request committed. Mirrors wb-ad-manager-pro's
	 * Pro_Plugin::maybe_run_upgrades().
	 */
	public function maybe_update_database() {
		$installer = Installer::get_instance();

		if ( ! $installer->needs_update() ) {
			return;
		}

		global $wpdb;

		$lock = substr( $wpdb->prefix . 'wbam_db_upgrade', 0, 64 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			return;
		}

		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- must bypass the options cache.
			$stored = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", Installer::DB_VERSION_OPTION ) );
			if ( version_compare( $stored ? $stored : '0', Installer::DB_VERSION, '<' ) ) {
				$installer->install();
			}
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/**
	 * Initialize components.
	 */
	private function init_components() {
		// Placement -> accepted-formats map. Register the filter before
		// the Placement_Engine boots so every surface that reads the
		// wbam_get_placements registry sees the format metadata.
		Placement_Format_Map::register();

		// Tools > Export / Erase Personal Data. On every request, not only
		// is_admin(): the data outlives any setting that hides its screens.
		Privacy::register();

		// Placements engine.
		$this->placements = Placement_Engine::get_instance();
		$this->placements->init();

		// Frequency manager.
		$frequency = Frequency_Manager::get_instance();
		$frequency->init();

		// Admin.
		if ( is_admin() ) {
			$this->admin = Admin::get_instance();
			$this->admin->init();

			$this->settings = Settings::get_instance();
			$this->settings->init();

			// Email Captures — read/export/erase surface for the Email Capture
			// ad type's submissions (previously write-only; GDPR gap).
			( new Email_Captures() )->init();

			$display_options = Display_Options::get_instance();
			$display_options->init();

			// Setup wizard.
			$this->setup_wizard = new Setup_Wizard();
			$this->setup_wizard->init();

			// Demo data cleaner (Phase K) — one-click removal of rows
			// seeded by the setup wizard, with double-check against
			// the `_wbam_is_demo` post meta flag.
			$demo_cleaner = new Demo_Data_Cleaner();
			$demo_cleaner->register();

			// Help & Documentation.
			Help_Docs::get_instance();

			// Upgrade to PRO (only when PRO is not active).
			Upgrade_Pro::get_instance();

			// First-install WP-pointer tooltips (Phase G.2).
			// Class is flag-gated internally; safe to always register.
			$pointers = new First_Install_Pointers();
			$pointers->init();

			// Field-level tooltip popovers on the Ad edit screen (Phase G.4).
			$field_tooltips = new Field_Tooltips();
			$field_tooltips->init();

			// Friendly empty states for admin list screens (Phase G.5).
			$empty_states = new List_Empty_States();
			$empty_states->init();

			// Third-party admin-notice suppressor for WB Ad Manager screens.
			$notice_suppressor = new Notice_Suppressor();
			$notice_suppressor->init();
		}

		// Frontend.
		$this->frontend = Frontend::get_instance();
		$this->frontend->init();

		// BuddyPress module.
		if ( class_exists( 'BuddyPress' ) ) {
			$bp = new \WBAM\Modules\BuddyPress\BP_Module();
			$bp->init();
		}

		// bbPress module.
		if ( class_exists( 'bbPress' ) ) {
			$bbpress = new \WBAM\Modules\bbPress\bbPress_Module();
			$bbpress->init();
		}

		// Jetonomy module.
		if ( \WBAM\Modules\Jetonomy\Jetonomy_Module::is_jetonomy_active() ) {
			$jetonomy = new \WBAM\Modules\Jetonomy\Jetonomy_Module();
			$jetonomy->init();
		}

		// Links module.
		$this->links = Links_Module::get_instance();
		$this->links->init();

		// Blocks - `wb-ads/ad` and `wb-ads/placement`, for block (FSE) theme
		// Site Editor support. Always on (not is_admin()-gated): the block
		// type must be registered on every request so its render.php runs
		// on the front end too.
		( new \WBAM\Modules\Blocks\Block_Registry() )->init();

		// REST API — must load on both frontend and admin for rest_api_init to fire.
		new API_Bootstrap();

		// Abilities API (WP 6.9+) — registers categories and abilities on dedicated hooks.
		if ( function_exists( 'wp_register_ability' ) ) {
			new Abilities();
		}
	}

	/**
	 * Setup hooks.
	 */
	private function setup_hooks() {
		add_action( 'admin_init', array( $this, 'activation_redirect' ) );

		// Canonical registration for the shared toast/confirm toolkit
		// (`wbam-toast`). Hooked at init@1 so the handle exists in the
		// script/style registry before ANY request type — admin, frontend,
		// or AJAX — reaches a point where it, or WB Ad Manager Pro, needs
		// to enqueue it. Pro's advertiser portal and classifieds run on the
		// frontend, where `WBAM\Admin\Admin` (is_admin()-gated) never
		// loads, so registration lives here in the always-on bootstrap
		// instead. Every consumer calls `wp_enqueue_script( 'wbam-toast' )`
		// / `wp_enqueue_style( 'wbam-toast' )` with the bare handle — they
		// MUST NOT re-register.
		add_action( 'init', array( $this, 'register_shared_assets' ), 1 );

		// Every build: our own CSS/JS carry the file time next to the release
		// number, so a browser, page cache or CDN never pairs an old script
		// with new PHP (betas, staging copies and the final all say 3.2.0).
		add_filter( 'style_loader_src', array( __CLASS__, 'asset_version' ) );
		add_filter( 'script_loader_src', array( __CLASS__, 'asset_version' ) );

		Analytics_Rollup::register();
		add_action( \WBAM\Modules\GeoTargeting\Geo_Engine::LOOKUP_HOOK, array( \WBAM\Modules\GeoTargeting\Geo_Engine::class, 'run_lookup' ) );
		add_action( Installer::UTC_MIGRATION_HOOK, array( Installer::class, 'continue_utc_migration' ) );
		Ad_Type_Meta::register();

		// Page-cache support: a serving change clears the ad's caches and
		// purges the active page-cache plugin (card 10579127365). The
		// placement and count reads are keyed on core's posts token, so
		// deleting, trashing or restoring an ad needs no hook of its own.
		Ad_Serving::register();

		// The owner's own placements: add, rename, remove.
		add_action( 'admin_post_wbam_add_placement', array( '\WBAM\Admin\Placement_Settings', 'handle_add' ) );
		add_action( 'admin_post_wbam_rename_placement', array( '\WBAM\Admin\Placement_Settings', 'handle_rename' ) );
		add_action( 'admin_post_wbam_remove_placement', array( '\WBAM\Admin\Placement_Settings', 'handle_remove' ) );
	}

	/**
	 * Add the file's modification time to ?ver= on this plugin's and Pro's
	 * own assets ("3.2.0-1765050000"). filemtime() is served from PHP's
	 * stat cache, so this costs no disk read per request in practice.
	 * shortcut: one stat per enqueued file; bake a hash manifest at build time if profiling ever shows it.
	 *
	 * @since 3.2.0
	 * @param string $src Asset URL.
	 * @return string
	 */
	public static function asset_version( $src ) {
		$roots = array( WBAM_URL => WBAM_PATH );
		if ( defined( 'WBAM_PRO_URL' ) && defined( 'WBAM_PRO_PATH' ) ) {
			$roots[ WBAM_PRO_URL ] = WBAM_PRO_PATH;
		}
		$plain = (string) strtok( (string) $src, '?' );
		foreach ( $roots as $url => $path ) {
			if ( 0 === strpos( $plain, $url ) ) {
				$file = $path . substr( $plain, strlen( $url ) );
				if ( is_file( $file ) ) {
					$query_string = wp_parse_url( (string) $src, PHP_URL_QUERY );
					parse_str( is_string( $query_string ) ? $query_string : '', $query );
					$release = isset( $query['ver'] ) && is_string( $query['ver'] ) ? $query['ver'] : '';
					return add_query_arg( 'ver', ( '' !== $release ? $release . '-' : '' ) . filemtime( $file ), $src );
				}
			}
		}
		return $src;
	}

	/**
	 * Register the shared toast/confirm toolkit (script + style) and the
	 * frontend design tokens.
	 *
	 * Single source of truth for the `wbam-toast` handle — both this plugin
	 * and WB Ad Manager Pro depend on it. Mirrors the guard pattern in
	 * `Admin::enqueue_admin_tokens()`: registered (not enqueued) here so it
	 * exists everywhere, and each screen/shortcode that renders a confirm
	 * or toast opts in with a bare `wp_enqueue_script()` / `wp_enqueue_style()`
	 * call.
	 *
	 * @since 3.0.0
	 */
	public function register_shared_assets(): void {
		if ( ! wp_script_is( 'wbam-toast', 'registered' ) ) {
			wp_register_script(
				'wbam-toast',
				wbam_asset_url( 'js/toast.js' ),
				array( 'wp-i18n' ),
				WBAM_VERSION,
				true
			);
			wp_set_script_translations( 'wbam-toast', 'wb-ads-rotator-with-split-test', WBAM_PATH . 'languages' );
		}

		// Ad format matching (Ad_Formats::detect_by_dimensions() for the
		// browser): the ad editor and Pro's portal both size-check with it.
		if ( ! wp_script_is( 'wbam-format-match', 'registered' ) ) {
			wp_register_script(
				'wbam-format-match',
				wbam_asset_url( 'js/format-match.js' ),
				array(),
				WBAM_VERSION,
				true
			);
		}

		// The frontend palette: frontend.css (ads) and Pro's portal both
		// build on it, and frontend.css only loads where an ad renders.
		if ( ! wp_style_is( 'wbam-frontend-tokens', 'registered' ) ) {
			wp_register_style(
				'wbam-frontend-tokens',
				wbam_asset_url( 'css/frontend-tokens.css' ),
				array(),
				WBAM_VERSION
			);
		}

		// Shared components (buttons, badge, notice, empty state, card,
		// headings, table, pagination, forms): defined once here; Pro's
		// screen stylesheets only lay them out. Icons come from lucide.css.
		if ( ! wp_style_is( 'wbam-components', 'registered' ) ) {
			wp_register_style(
				'wbam-components',
				wbam_asset_url( 'css/components.css' ),
				// Admin screens read the admin palette, the front end the theme's.
				array( is_admin() ? 'wbam-admin-tokens' : 'wbam-frontend-tokens', 'wbam-lucide' ),
				WBAM_VERSION
			);
		}

		if ( ! wp_style_is( 'wbam-toast', 'registered' ) ) {
			wp_register_style(
				'wbam-toast',
				wbam_asset_url( 'css/toast.css' ),
				array(),
				WBAM_VERSION
			);
		}
	}

	/**
	 * Register custom post type.
	 */
	public function register_post_type() {
		$labels = array(
			'name'               => _x( 'Ads', 'Post Type General Name', 'wb-ads-rotator-with-split-test' ),
			'singular_name'      => _x( 'Ad', 'Post Type Singular Name', 'wb-ads-rotator-with-split-test' ),
			// Short so the pending-count badge stays on the label's line in the 160px menu.
			'menu_name'          => __( 'Ad Manager', 'wb-ads-rotator-with-split-test' ),
			'all_items'          => __( 'All Ads', 'wb-ads-rotator-with-split-test' ),
			'add_new_item'       => __( 'Add New Ad', 'wb-ads-rotator-with-split-test' ),
			'add_new'            => __( 'Add New Ad', 'wb-ads-rotator-with-split-test' ),
			'new_item'           => __( 'New Ad', 'wb-ads-rotator-with-split-test' ),
			'edit_item'          => __( 'Edit Ad', 'wb-ads-rotator-with-split-test' ),
			'update_item'        => __( 'Update Ad', 'wb-ads-rotator-with-split-test' ),
			'view_item'          => __( 'View Ad', 'wb-ads-rotator-with-split-test' ),
			'search_items'       => __( 'Search Ads', 'wb-ads-rotator-with-split-test' ),
			'not_found'          => __( 'Not found', 'wb-ads-rotator-with-split-test' ),
			'not_found_in_trash' => __( 'Not found in Trash', 'wb-ads-rotator-with-split-test' ),
		);

		$args = array(
			'label'               => __( 'Ad', 'wb-ads-rotator-with-split-test' ),
			'labels'              => $labels,
			'supports'            => array( 'title' ),
			'hierarchical'        => false,
			'public'              => false,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'menu_position'       => 25,
			'menu_icon'           => 'dashicons-megaphone',
			'show_in_admin_bar'   => true,
			'show_in_nav_menus'   => false,
			'can_export'          => true,
			'has_archive'         => false,
			'exclude_from_search' => true,
			'publicly_queryable'  => false,
			'capability_type'     => 'post',
			'show_in_rest'        => false,
		);

		register_post_type( 'wbam-ad', $args );

		$this->register_ad_tag_taxonomy();
	}

	/**
	 * Register the ad tag taxonomy.
	 *
	 * Ads were the only thing here with no grouping. Placements are grouped in
	 * the picker, campaigns group ads for billing, packages group placements for
	 * sale - but the ads themselves had nothing, so at any real inventory size a
	 * site owner could not find one sponsor's ads, stop them all when a contract
	 * lapsed, or hand them to someone else to manage.
	 *
	 * Called from register_post_type() rather than its own `init` listener: a
	 * taxonomy attached to a post type that has not registered yet silently does
	 * nothing, and two listeners on one hook is a reordering waiting to happen.
	 *
	 * Flat, not hierarchical. Real inventories group flat - "Sponsor A",
	 * "Season 2026", "Leaderboards" - and nesting only earns its keep when
	 * someone wants everything under a parent as one action. Flat can be made
	 * hierarchical later by flipping one argument, with terms intact; the
	 * reverse is not true once site owners have built trees.
	 *
	 * @since 3.1.0
	 * @return void
	 */
	private function register_ad_tag_taxonomy() {
		$labels = array(
			'name'                       => _x( 'Ad Tags', 'Taxonomy General Name', 'wb-ads-rotator-with-split-test' ),
			'singular_name'              => _x( 'Ad Tag', 'Taxonomy Singular Name', 'wb-ads-rotator-with-split-test' ),
			'menu_name'                  => __( 'Ad Tags', 'wb-ads-rotator-with-split-test' ),
			'all_items'                  => __( 'All Ad Tags', 'wb-ads-rotator-with-split-test' ),
			'new_item_name'              => __( 'New Ad Tag', 'wb-ads-rotator-with-split-test' ),
			'add_new_item'               => __( 'Add New Ad Tag', 'wb-ads-rotator-with-split-test' ),
			'edit_item'                  => __( 'Edit Ad Tag', 'wb-ads-rotator-with-split-test' ),
			'update_item'                => __( 'Update Ad Tag', 'wb-ads-rotator-with-split-test' ),
			'view_item'                  => __( 'View Ad Tag', 'wb-ads-rotator-with-split-test' ),
			'separate_items_with_commas' => __( 'Separate tags with commas', 'wb-ads-rotator-with-split-test' ),
			'add_or_remove_items'        => __( 'Add or remove tags', 'wb-ads-rotator-with-split-test' ),
			'choose_from_most_used'      => __( 'Most used tags', 'wb-ads-rotator-with-split-test' ),
			'popular_items'              => __( 'Popular tags', 'wb-ads-rotator-with-split-test' ),
			'search_items'               => __( 'Search Ad Tags', 'wb-ads-rotator-with-split-test' ),
			'not_found'                  => __( 'No ad tags found', 'wb-ads-rotator-with-split-test' ),
			'no_terms'                   => __( 'No ad tags', 'wb-ads-rotator-with-split-test' ),
			'items_list'                 => __( 'Ad tags list', 'wb-ads-rotator-with-split-test' ),
			'items_list_navigation'      => __( 'Ad tags list navigation', 'wb-ads-rotator-with-split-test' ),
		);

		$args = array(
			'labels'             => $labels,
			'hierarchical'       => false,
			// No archive: an ad has no front-end URL of its own, so a tag
			// archive would route to a page that cannot render anything.
			'public'             => false,
			'publicly_queryable' => false,
			'show_ui'            => true,
			'show_admin_column'  => true,
			'show_in_nav_menus'  => false,
			'show_tagcloud'      => false,
			// Off /wp/v2 for the same reason the CPT is: ads are served through
			// /wbam/v1, which filters by enabled state and placement, and the
			// core route has none of that filtering. See tests/free/test-cpt.php.
			'show_in_rest'       => false,
			'rewrite'            => false,
			'capabilities'       => array(
				// Inventing the filing system is an owner decision.
				'manage_terms' => 'manage_options',
				'edit_terms'   => 'manage_options',
				'delete_terms' => 'manage_options',
				// Filing an ad you can already edit is not.
				'assign_terms' => 'edit_posts',
			),
		);

		/**
		 * Filter the ad tag taxonomy arguments.
		 *
		 * Lets a site relabel the taxonomy, widen its capabilities, or turn on
		 * hierarchy without forking the plugin.
		 *
		 * @since 3.1.0
		 * @param array $args Arguments passed to register_taxonomy().
		 */
		$args = apply_filters( 'wbam_ad_tag_taxonomy_args', $args );

		register_taxonomy( 'wbam_ad_tag', array( 'wbam-ad' ), $args );
	}

	/**
	 * Activation redirect.
	 */
	public function activation_redirect() {
		// Only on a normal admin page load: a redirect and exit inside WP-CLI,
		// AJAX or the network admin ends that process silently (a scripted
		// install of Pro right after Free did nothing). The flag stays set, so
		// the owner still lands on setup at their next admin visit.
		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_ajax() || is_network_admin() ) {
			return;
		}
		if ( get_transient( '_wbam_activation_redirect' ) ) {
			delete_transient( '_wbam_activation_redirect' );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- No form data processed, just checking activation type.
			if ( ! isset( $_GET['activate-multi'] ) ) {
				// Redirect to setup wizard if not completed. Uses the shared
				// helper so a site that finished PRO's wizard is not bounced
				// back into the free one.
				if ( ! \WBAM\Admin\Setup_Wizard::is_setup_complete() ) {
					wp_safe_redirect( admin_url( 'index.php?page=wbam-setup' ) );
				} else {
					wp_safe_redirect( admin_url( 'edit.php?post_type=wbam-ad' ) );
				}
				exit;
			}
		}
	}

	/**
	 * Get placements engine.
	 *
	 * @return Placement_Engine
	 */
	public function placements() {
		return $this->placements;
	}

	/**
	 * Get admin instance.
	 *
	 * @return Admin
	 */
	public function admin() {
		return $this->admin;
	}

	/**
	 * Get frontend instance.
	 *
	 * @return Frontend
	 */
	public function frontend() {
		return $this->frontend;
	}

	/**
	 * Get settings instance.
	 *
	 * @return Settings
	 */
	public function settings() {
		return $this->settings;
	}

	/**
	 * Get links module instance.
	 *
	 * @return Links_Module
	 */
	public function links() {
		return $this->links;
	}
}
