<?php
/**
 * WordPress Abilities API Registration
 *
 * Registers plugin abilities for WP 6.9+ so 3rd-party AI agents can
 * discover and execute plugin features via wp-json/wp-abilities/v1/.
 *
 * @package WB_Ad_Manager
 * @since   2.8.0
 */

namespace WBAM\Core;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Abilities class.
 *
 * Plain class (no Singleton) — instantiated once inside Plugin::init_components().
 * Categories MUST be registered on wp_abilities_api_categories_init.
 * Abilities MUST be registered on wp_abilities_api_init.
 * Registering outside those hooks triggers _doing_it_wrong() and fails silently.
 */
class Abilities {

	/**
	 * Annotation sets, true to what the ability does. Core picks the REST
	 * method from them: READS is GET, REMOVES is DELETE, the rest are POST.
	 */
	const READS = array(
		'readonly'    => true,
		'destructive' => false,
		'idempotent'  => true,
		'open_world'  => false,
	);

	/** Adds something new; running it twice adds two. */
	const ADDS = array(
		'readonly'    => false,
		'destructive' => false,
		'idempotent'  => false,
		'open_world'  => false,
	);

	/** Replaces saved values with no undo, and runs the save hooks each time. */
	const OVERWRITES = array(
		'readonly'    => false,
		'destructive' => true,
		'idempotent'  => false,
		'open_world'  => false,
	);

	/** Moves something to a state it can be moved back from. */
	const SWITCHES = array(
		'readonly'    => false,
		'destructive' => false,
		'idempotent'  => true,
		'open_world'  => false,
	);

	/** Deletes for good. */
	const REMOVES = array(
		'readonly'    => false,
		'destructive' => true,
		'idempotent'  => true,
		'open_world'  => false,
	);

	/** Most rows one call may ask for. */
	const MAX_PER_PAGE = 50;

	/**
	 * Constructor — hooks registration onto the correct actions.
	 */
	public function __construct() {
		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_categories' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
	}

	/**
	 * Register one ability. The only door for this plugin and for Pro, so
	 * every ability is for administrators only, carries all four annotations
	 * and has capped list sizes.
	 *
	 * @since 3.2.2
	 *
	 * @param lowercase-string&non-falsy-string $name Ability name.
	 * @param array<string, bool>  $annotations One of the annotation constants.
	 * @param array<string, mixed> $args        wp_register_ability() arguments.
	 * @param bool                 $confirm     Whether it moves money, deletes or sends email, so the caller must pass confirm: true.
	 * @return void
	 */
	public static function register( $name, array $annotations, array $args, $confirm = false ) {
		$schema     = $args['input_schema'];
		$properties = $schema['properties'];

		foreach ( array( 'per_page', 'limit' ) as $key ) {
			if ( isset( $properties[ $key ] ) ) {
				$properties[ $key ]['minimum'] = 1;
				$properties[ $key ]['maximum'] = self::MAX_PER_PAGE;
			}
		}
		if ( isset( $properties['page'] ) ) {
			$properties['page']['minimum'] = 1;
		}

		if ( $confirm ) {
			$properties['confirm'] = array(
				'type'        => 'boolean',
				'enum'        => array( true ),
				'description' => __( 'Must be true. This action moves money, deletes something or sends an email, so ask the person first.', 'wb-ads-rotator-with-split-test' ),
			);
			$schema['required']    = array_merge( $schema['required'] ?? array(), array( 'confirm' ) );
		}

		$schema['properties'] = $properties ? $properties : new \ArrayObject(); // {} in JSON, not [].
		if ( empty( $schema['required'] ) ) {
			$schema['default'] = array(); // A call with no input works.
		}

		$args['input_schema']        = $schema;
		$args['permission_callback'] = array( __CLASS__, 'can_manage' );
		$args['meta']                = array(
			'show_in_rest' => true,
			'annotations'  => $annotations,
		);

		wp_register_ability( $name, $args );
	}

	/**
	 * Who may see and run the abilities: the same people as the plugin's
	 * admin screens. Members use the dashboard and the REST routes.
	 *
	 * @since 3.2.2
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Row limit and offset of a list call, within MAX_PER_PAGE.
	 *
	 * @since 3.2.2
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array{0: int, 1: int} Limit and offset.
	 */
	public static function page_args( $input ) {
		$limit = min( self::MAX_PER_PAGE, max( 1, absint( $input['per_page'] ?? 20 ) ) );
		return array( $limit, ( max( 1, absint( $input['page'] ?? 1 ) ) - 1 ) * $limit );
	}

	// -------------------------------------------------------------------------
	// Category & ability registration
	// -------------------------------------------------------------------------

	/**
	 * Register ability categories.
	 *
	 * Must only be called from the wp_abilities_api_categories_init hook.
	 */
	public function register_categories() {
		// The Abilities API ships in WP 6.9+. This method only runs on the
		// 6.9+ wp_abilities_api_categories_init hook, but guard the call so
		// the plugin stays compatible with its declared 5.8 minimum.
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		wp_register_ability_category(
			'wbam-ads',
			array(
				'label'       => __( 'Ad Management', 'wb-ads-rotator-with-split-test' ),
				'description' => __( 'Create, manage, and serve ads across your WordPress site', 'wb-ads-rotator-with-split-test' ),
			)
		);

		wp_register_ability_category(
			'wbam-analytics',
			array(
				'label'       => __( 'Ad Analytics', 'wb-ads-rotator-with-split-test' ),
				'description' => __( 'Track and analyze ad performance metrics', 'wb-ads-rotator-with-split-test' ),
			)
		);

		wp_register_ability_category(
			'wbam-links',
			array(
				'label'       => __( 'Link Management', 'wb-ads-rotator-with-split-test' ),
				'description' => __( 'Manage tracked affiliate and partnership links', 'wb-ads-rotator-with-split-test' ),
			)
		);

		wp_register_ability_category(
			'wbam-site',
			array(
				'label'       => __( 'Ad Manager setup', 'wb-ads-rotator-with-split-test' ),
				'description' => __( 'Read and change the settings, finish setup and see site totals', 'wb-ads-rotator-with-split-test' ),
			)
		);
	}

	/**
	 * Register all plugin abilities.
	 *
	 * Must only be called from the wp_abilities_api_init hook.
	 */
	public function register_abilities() {
		// The Abilities API ships in WP 6.9+. This method only runs on the
		// 6.9+ wp_abilities_api_init hook, but guard the calls so the plugin
		// stays compatible with its declared 5.8 minimum.
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		$this->register_ad_abilities();
		$this->register_analytics_abilities();
		$this->register_link_abilities();
		Site_Abilities::register();
	}

	// -------------------------------------------------------------------------
	// Ad Management abilities (8)
	// -------------------------------------------------------------------------

	/**
	 * Register ad management abilities.
	 */
	private function register_ad_abilities() {

		// wbam/list-ads
		self::register(
			'wbam/list-ads',
			self::READS,
			array(
				'label'            => __( 'List Ads', 'wb-ads-rotator-with-split-test' ),
				'description'      => __( 'List all ads with optional filters by type, placement, and status. Returns ad IDs, titles, types, and enabled status.', 'wb-ads-rotator-with-split-test' ),
				'category'         => 'wbam-ads',
				'input_schema'     => array(
					'type'       => 'object',
					'properties' => array(
						'status'    => array(
							'type'        => 'string',
							'enum'        => array( 'publish', 'draft', 'any' ),
							'description' => __( 'Filter ads by post status.', 'wb-ads-rotator-with-split-test' ),
						),
						'type'      => array(
							'type'        => 'string',
							'description' => __( 'Filter ads by ad type.', 'wb-ads-rotator-with-split-test' ),
						),
						'placement' => array(
							'type'        => 'string',
							'description' => __( 'Filter ads assigned to a specific placement.', 'wb-ads-rotator-with-split-test' ),
						),
						'per_page'  => array(
							'type'        => 'integer',
							'default'     => 20,
							'description' => __( 'Number of ads per page.', 'wb-ads-rotator-with-split-test' ),
						),
						'page'      => array(
							'type'        => 'integer',
							'default'     => 1,
							'description' => __( 'Page number for pagination.', 'wb-ads-rotator-with-split-test' ),
						),
					),
				),
				'output_schema'    => array(
					'type'       => 'object',
					'properties' => array(
						'items' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'object' ),
						),
						'total' => array( 'type' => 'integer' ),
					),
				),
				'execute_callback' => array( $this, 'execute_list_ads' ),
			)
		);

		// wbam/get-ad
		self::register(
			'wbam/get-ad',
			self::READS,
			array(
				'label'            => __( 'Get Ad Details', 'wb-ads-rotator-with-split-test' ),
				'description'      => __( 'Get complete details for a single ad including content, targeting rules, placements, and performance stats.', 'wb-ads-rotator-with-split-test' ),
				'category'         => 'wbam-ads',
				'input_schema'     => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id' => array(
							'type'        => 'integer',
							'description' => __( 'Ad post ID.', 'wb-ads-rotator-with-split-test' ),
						),
					),
				),
				'output_schema'    => array(
					'type'       => 'object',
					'properties' => array(
						'id'         => array( 'type' => 'integer' ),
						'title'      => array( 'type' => 'string' ),
						'type'       => array( 'type' => 'string' ),
						'content'    => array( 'type' => 'object' ),
						'placements' => array( 'type' => 'array' ),
						'targeting'  => array( 'type' => 'object' ),
						'enabled'    => array( 'type' => 'boolean' ),
						'stats'      => array( 'type' => 'object' ),
					),
				),
				'execute_callback' => array( $this, 'execute_get_ad' ),
			)
		);

		// wbam/create-ad
		self::register(
			'wbam/create-ad',
			self::ADDS,
			array(
				'label'            => __( 'Create Ad', 'wb-ads-rotator-with-split-test' ),
				'description'      => __( 'Create a new ad with specified type (image, code, rich-content, email_capture, adsense), content, and placement assignments.', 'wb-ads-rotator-with-split-test' ),
				'category'         => 'wbam-ads',
				'input_schema'     => array(
					'type'       => 'object',
					'required'   => array( 'title', 'type', 'content' ),
					'properties' => array(
						'title'      => array(
							'type'        => 'string',
							'description' => __( 'Ad title.', 'wb-ads-rotator-with-split-test' ),
						),
						'type'       => array(
							'type'        => 'string',
							'enum'        => array( 'image', 'code', 'rich-content', 'rich_content', 'email_capture', 'adsense' ),
							'description' => __( 'Ad format type.', 'wb-ads-rotator-with-split-test' ),
						),
						'content'    => array(
							'type'        => 'object',
							'description' => __( 'Type-specific ad content fields.', 'wb-ads-rotator-with-split-test' ),
						),
						'placements' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => __( 'Placement IDs to assign this ad to.', 'wb-ads-rotator-with-split-test' ),
						),
						'enabled'    => array(
							'type'        => 'boolean',
							'default'     => true,
							'description' => __( 'Whether the ad is active.', 'wb-ads-rotator-with-split-test' ),
						),
					),
				),
				'output_schema'    => array(
					'type'       => 'object',
					'properties' => array(
						'id'                 => array( 'type' => 'integer' ),
						'title'              => array( 'type' => 'string' ),
						'edit_url'           => array( 'type' => 'string' ),
						'dropped_placements' => self::dropped_placements_schema(),
						'notice'             => array( 'type' => 'string' ),
					),
				),
				'execute_callback' => array( $this, 'execute_create_ad' ),
			)
		);

		// wbam/update-ad
		self::register(
			'wbam/update-ad',
			self::OVERWRITES,
			array(
				'label'            => __( 'Update Ad', 'wb-ads-rotator-with-split-test' ),
				'description'      => __( "Update an existing ad's title, content, placements, targeting rules, or enabled status.", 'wb-ads-rotator-with-split-test' ),
				'category'         => 'wbam-ads',
				'input_schema'     => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id'         => array(
							'type'        => 'integer',
							'description' => __( 'Ad post ID to update.', 'wb-ads-rotator-with-split-test' ),
						),
						'title'      => array(
							'type'        => 'string',
							'description' => __( 'New ad title.', 'wb-ads-rotator-with-split-test' ),
						),
						'content'    => array(
							'type'        => 'object',
							'description' => __( 'Updated ad content fields.', 'wb-ads-rotator-with-split-test' ),
						),
						'placements' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => __( 'Updated placement assignments.', 'wb-ads-rotator-with-split-test' ),
						),
						'enabled'    => array(
							'type'        => 'boolean',
							'description' => __( 'Whether the ad is active.', 'wb-ads-rotator-with-split-test' ),
						),
					),
				),
				'output_schema'    => array(
					'type'       => 'object',
					'properties' => array(
						'id'                 => array( 'type' => 'integer' ),
						'updated'            => array( 'type' => 'boolean' ),
						'dropped_placements' => self::dropped_placements_schema(),
						'notice'             => array( 'type' => 'string' ),
					),
				),
				'execute_callback' => array( $this, 'execute_update_ad' ),
			)
		);

		// wbam/delete-ad
		self::register(
			'wbam/delete-ad',
			self::REMOVES,
			array(
				'label'            => __( 'Delete Ad', 'wb-ads-rotator-with-split-test' ),
				'description'      => __( 'Permanently delete an ad and its associated analytics data.', 'wb-ads-rotator-with-split-test' ),
				'category'         => 'wbam-ads',
				'input_schema'     => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id' => array(
							'type'        => 'integer',
							'description' => __( 'Ad post ID to delete.', 'wb-ads-rotator-with-split-test' ),
						),
					),
				),
				'output_schema'    => array(
					'type'       => 'object',
					'properties' => array(
						'deleted' => array( 'type' => 'boolean' ),
					),
				),
				'execute_callback' => array( $this, 'execute_delete_ad' ),
			),
			true
		);

		// wbam/serve-ad
		self::register(
			'wbam/serve-ad',
			self::READS,
			array(
				'label'            => __( 'Serve Ad for Placement', 'wb-ads-rotator-with-split-test' ),
				'description'      => __( 'Get the best ad for a given placement, applying all targeting rules (device, geo, frequency, content analysis). Returns rendered HTML ready for display.', 'wb-ads-rotator-with-split-test' ),
				'category'         => 'wbam-ads',
				'input_schema'     => array(
					'type'       => 'object',
					'required'   => array( 'placement' ),
					'properties' => array(
						'placement' => array(
							'type'        => 'string',
							'description' => __( 'Placement ID to serve an ad for.', 'wb-ads-rotator-with-split-test' ),
						),
						'post_id'   => array(
							'type'        => 'integer',
							'description' => __( 'Current post ID for content targeting.', 'wb-ads-rotator-with-split-test' ),
						),
						'page_url'  => array(
							'type'        => 'string',
							'description' => __( 'Current page URL for targeting context.', 'wb-ads-rotator-with-split-test' ),
						),
					),
				),
				'output_schema'    => array(
					'type'       => 'object',
					'properties' => array(
						'html'      => array( 'type' => 'string' ),
						'ad_id'     => array( 'type' => 'integer' ),
						'placement' => array( 'type' => 'string' ),
					),
				),
				'execute_callback' => array( $this, 'execute_serve_ad' ),
			)
		);

		// wbam/list-placements
		self::register(
			'wbam/list-placements',
			self::READS,
			array(
				'label'            => __( 'List Ad Placements', 'wb-ads-rotator-with-split-test' ),
				'description'      => __( 'List all available ad placement types (header, footer, content, sidebar, popup, etc.) with their configuration.', 'wb-ads-rotator-with-split-test' ),
				'category'         => 'wbam-ads',
				'input_schema'     => array(
					'type'        => 'object',
					'properties'  => new \ArrayObject(), // {} in JSON: AI tools refuse an empty list here.
					'description' => __( 'No input required.', 'wb-ads-rotator-with-split-test' ),
				),
				'output_schema'    => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'id'          => array( 'type' => 'string' ),
							'label'       => array( 'type' => 'string' ),
							'description' => array( 'type' => 'string' ),
						),
					),
				),
				'execute_callback' => array( $this, 'execute_list_placements' ),
			)
		);

		// wbam/list-ad-types
		self::register(
			'wbam/list-ad-types',
			self::READS,
			array(
				'label'            => __( 'List Ad Types', 'wb-ads-rotator-with-split-test' ),
				'description'      => __( 'List all available ad format types (image, code, rich content, email capture, adsense) with their supported fields.', 'wb-ads-rotator-with-split-test' ),
				'category'         => 'wbam-ads',
				'input_schema'     => array(
					'type'        => 'object',
					'properties'  => new \ArrayObject(), // {} in JSON: AI tools refuse an empty list here.
					'description' => __( 'No input required.', 'wb-ads-rotator-with-split-test' ),
				),
				'output_schema'    => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'id'     => array( 'type' => 'string' ),
							'label'  => array( 'type' => 'string' ),
							'fields' => array( 'type' => 'array' ),
						),
					),
				),
				'execute_callback' => array( $this, 'execute_list_ad_types' ),
			)
		);
	}

	// -------------------------------------------------------------------------
	// Analytics abilities (2)
	// -------------------------------------------------------------------------

	/**
	 * Register analytics abilities.
	 */
	private function register_analytics_abilities() {

		// wbam/get-analytics-overview
		self::register(
			'wbam/get-analytics-overview',
			self::READS,
			array(
				'label'            => __( 'Analytics Overview', 'wb-ads-rotator-with-split-test' ),
				'description'      => __( 'Get summary analytics including total impressions, clicks, CTR, and top performing ads for a date range.', 'wb-ads-rotator-with-split-test' ),
				'category'         => 'wbam-analytics',
				'input_schema'     => array(
					'type'       => 'object',
					'properties' => array(
						'start_date' => array(
							'type'        => 'string',
							'description' => __( 'Start date in Y-m-d format.', 'wb-ads-rotator-with-split-test' ),
						),
						'end_date'   => array(
							'type'        => 'string',
							'description' => __( 'End date in Y-m-d format.', 'wb-ads-rotator-with-split-test' ),
						),
						'limit'      => array(
							'type'        => 'integer',
							'default'     => 10,
							'description' => __( 'Number of top ads to return.', 'wb-ads-rotator-with-split-test' ),
						),
					),
				),
				'output_schema'    => array(
					'type'       => 'object',
					'properties' => array(
						'total_impressions' => array( 'type' => 'integer' ),
						'total_clicks'      => array( 'type' => 'integer' ),
						'ctr'               => array( 'type' => 'number' ),
						'top_ads'           => array( 'type' => 'array' ),
					),
				),
				'execute_callback' => array( $this, 'execute_get_analytics_overview' ),
			)
		);

		// wbam/get-ad-stats
		self::register(
			'wbam/get-ad-stats',
			self::READS,
			array(
				'label'            => __( 'Get Ad Performance Stats', 'wb-ads-rotator-with-split-test' ),
				'description'      => __( 'Get detailed performance statistics for a specific ad including impressions, clicks, CTR, and placement breakdown.', 'wb-ads-rotator-with-split-test' ),
				'category'         => 'wbam-analytics',
				'input_schema'     => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id'         => array(
							'type'        => 'integer',
							'description' => __( 'Ad post ID.', 'wb-ads-rotator-with-split-test' ),
						),
						'start_date' => array(
							'type'        => 'string',
							'description' => __( 'Start date in Y-m-d format.', 'wb-ads-rotator-with-split-test' ),
						),
						'end_date'   => array(
							'type'        => 'string',
							'description' => __( 'End date in Y-m-d format.', 'wb-ads-rotator-with-split-test' ),
						),
					),
				),
				'output_schema'    => array(
					'type'       => 'object',
					'properties' => array(
						'impressions'  => array( 'type' => 'integer' ),
						'clicks'       => array( 'type' => 'integer' ),
						'ctr'          => array( 'type' => 'number' ),
						'by_placement' => array( 'type' => 'array' ),
					),
				),
				'execute_callback' => array( $this, 'execute_get_ad_stats' ),
			)
		);
	}

	// -------------------------------------------------------------------------
	// Link Management abilities (5)
	// -------------------------------------------------------------------------

	/**
	 * Register link management abilities.
	 */
	private function register_link_abilities() {

		// wbam/list-links
		self::register(
			'wbam/list-links',
			self::READS,
			array(
				'label'            => __( 'List Links', 'wb-ads-rotator-with-split-test' ),
				'description'      => __( 'List all managed/tracked links with click statistics.', 'wb-ads-rotator-with-split-test' ),
				'category'         => 'wbam-links',
				'input_schema'     => array(
					'type'       => 'object',
					'properties' => array(
						'category_id' => array(
							'type'        => 'integer',
							'description' => __( 'Filter by link category ID.', 'wb-ads-rotator-with-split-test' ),
						),
						'status'      => array(
							'type'        => 'string',
							'description' => __( 'Filter by link status (active, inactive, expired).', 'wb-ads-rotator-with-split-test' ),
						),
						'per_page'    => array(
							'type'        => 'integer',
							'default'     => 20,
							'description' => __( 'Number of links per page.', 'wb-ads-rotator-with-split-test' ),
						),
						'page'        => array(
							'type'        => 'integer',
							'default'     => 1,
							'description' => __( 'Page number for pagination.', 'wb-ads-rotator-with-split-test' ),
						),
					),
				),
				'output_schema'    => array(
					'type'       => 'object',
					'properties' => array(
						'items' => array( 'type' => 'array' ),
						'total' => array( 'type' => 'integer' ),
					),
				),
				'execute_callback' => array( $this, 'execute_list_links' ),
			)
		);

		// wbam/create-link
		self::register(
			'wbam/create-link',
			self::ADDS,
			array(
				'label'            => __( 'Create Link', 'wb-ads-rotator-with-split-test' ),
				'description'      => __( 'Create a new tracked short link with optional category assignment.', 'wb-ads-rotator-with-split-test' ),
				'category'         => 'wbam-links',
				'input_schema'     => array(
					'type'       => 'object',
					'required'   => array( 'name', 'url' ),
					'properties' => array(
						'name'        => array(
							'type'        => 'string',
							'description' => __( 'Link display name.', 'wb-ads-rotator-with-split-test' ),
						),
						'url'         => array(
							'type'        => 'string',
							'format'      => 'uri',
							'description' => __( 'Destination URL.', 'wb-ads-rotator-with-split-test' ),
						),
						'category_id' => array(
							'type'        => 'integer',
							'description' => __( 'Category ID to assign the link to.', 'wb-ads-rotator-with-split-test' ),
						),
						'nofollow'    => array(
							'type'        => 'boolean',
							'default'     => true,
							'description' => __( 'Add rel="nofollow" to the link.', 'wb-ads-rotator-with-split-test' ),
						),
						'new_tab'     => array(
							'type'        => 'boolean',
							'default'     => true,
							'description' => __( 'Open link in a new tab.', 'wb-ads-rotator-with-split-test' ),
						),
					),
				),
				'output_schema'    => array(
					'type'       => 'object',
					'properties' => array(
						'id'          => array( 'type' => 'integer' ),
						'name'        => array( 'type' => 'string' ),
						'cloaked_url' => array( 'type' => 'string' ),
					),
				),
				'execute_callback' => array( $this, 'execute_create_link' ),
			)
		);

		// wbam/update-link
		self::register(
			'wbam/update-link',
			self::OVERWRITES,
			array(
				'label'            => __( 'Update Link', 'wb-ads-rotator-with-split-test' ),
				'description'      => __( "Update a managed link's URL, name, category, or tracking settings.", 'wb-ads-rotator-with-split-test' ),
				'category'         => 'wbam-links',
				'input_schema'     => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id'          => array(
							'type'        => 'integer',
							'description' => __( 'Link ID to update.', 'wb-ads-rotator-with-split-test' ),
						),
						'name'        => array(
							'type'        => 'string',
							'description' => __( 'New link display name.', 'wb-ads-rotator-with-split-test' ),
						),
						'url'         => array(
							'type'        => 'string',
							'description' => __( 'New destination URL.', 'wb-ads-rotator-with-split-test' ),
						),
						'category_id' => array(
							'type'        => 'integer',
							'description' => __( 'New category ID.', 'wb-ads-rotator-with-split-test' ),
						),
						'nofollow'    => array(
							'type'        => 'boolean',
							'description' => __( 'Add rel="nofollow" to the link.', 'wb-ads-rotator-with-split-test' ),
						),
						'new_tab'     => array(
							'type'        => 'boolean',
							'description' => __( 'Open link in a new tab.', 'wb-ads-rotator-with-split-test' ),
						),
						'status'      => array(
							'type'        => 'string',
							'enum'        => array( 'active', 'inactive', 'expired' ),
							'description' => __( 'Link status.', 'wb-ads-rotator-with-split-test' ),
						),
					),
				),
				'output_schema'    => array(
					'type'       => 'object',
					'properties' => array(
						'id'      => array( 'type' => 'integer' ),
						'updated' => array( 'type' => 'boolean' ),
					),
				),
				'execute_callback' => array( $this, 'execute_update_link' ),
			)
		);

		// wbam/delete-link
		self::register(
			'wbam/delete-link',
			self::REMOVES,
			array(
				'label'            => __( 'Delete Link', 'wb-ads-rotator-with-split-test' ),
				'description'      => __( 'Delete a managed link and its click tracking history.', 'wb-ads-rotator-with-split-test' ),
				'category'         => 'wbam-links',
				'input_schema'     => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id' => array(
							'type'        => 'integer',
							'description' => __( 'Link ID to delete.', 'wb-ads-rotator-with-split-test' ),
						),
					),
				),
				'output_schema'    => array(
					'type'       => 'object',
					'properties' => array(
						'deleted' => array( 'type' => 'boolean' ),
					),
				),
				'execute_callback' => array( $this, 'execute_delete_link' ),
			),
			true
		);

		// wbam/get-link-stats
		self::register(
			'wbam/get-link-stats',
			self::READS,
			array(
				'label'            => __( 'Get Link Click Stats', 'wb-ads-rotator-with-split-test' ),
				'description'      => __( 'Get click statistics for a specific link including total clicks, unique clicks, and referrer breakdown.', 'wb-ads-rotator-with-split-test' ),
				'category'         => 'wbam-links',
				'input_schema'     => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id'         => array(
							'type'        => 'integer',
							'description' => __( 'Link ID.', 'wb-ads-rotator-with-split-test' ),
						),
						'start_date' => array(
							'type'        => 'string',
							'description' => __( 'Start date in Y-m-d format.', 'wb-ads-rotator-with-split-test' ),
						),
						'end_date'   => array(
							'type'        => 'string',
							'description' => __( 'End date in Y-m-d format.', 'wb-ads-rotator-with-split-test' ),
						),
					),
				),
				'output_schema'    => array(
					'type'       => 'object',
					'properties' => array(
						'total_clicks'  => array( 'type' => 'integer' ),
						'unique_clicks' => array( 'type' => 'integer' ),
						'by_date'       => array( 'type' => 'array' ),
					),
				),
				'execute_callback' => array( $this, 'execute_get_link_stats' ),
			)
		);
	}

	// -------------------------------------------------------------------------
	// Execute callbacks — Ad Management
	// -------------------------------------------------------------------------

	/**
	 * Execute wbam/list-ads.
	 *
	 * @since 2.8.0
	 *
	 * @param array $input Ability input parameters.
	 * @return array|\WP_Error
	 */
	public function execute_list_ads( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$status   = isset( $input['status'] ) ? sanitize_text_field( $input['status'] ) : 'publish';
		$per_page = isset( $input['per_page'] ) ? absint( $input['per_page'] ) : 20;
		$page     = isset( $input['page'] ) ? absint( $input['page'] ) : 1;

		// Map 'any' to WordPress post_status 'any'.
		$post_status = in_array( $status, array( 'publish', 'draft', 'any' ), true ) ? $status : 'publish';

		$query_args = array(
			'post_type'              => 'wbam-ad',
			'post_status'            => $post_status,
			'posts_per_page'         => $per_page,
			'paged'                  => $page,
			'no_found_rows'          => false,
			'update_post_meta_cache' => true,
			'update_post_term_cache' => false,
		);

		// Optional placement filter.
		if ( ! empty( $input['placement'] ) ) {
			$placement                = sanitize_text_field( $input['placement'] );
			$query_args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'     => '_wbam_placements',
					'value'   => $placement,
					'compare' => 'LIKE',
				),
			);
		}

		$query = new \WP_Query( $query_args );
		$items = array();

		foreach ( $query->posts as $post ) {
			$ad_data    = get_post_meta( $post->ID, '_wbam_ad_data', true );
			$placements = get_post_meta( $post->ID, '_wbam_placements', true );
			$items[]    = array(
				'id'         => $post->ID,
				'title'      => $post->post_title,
				'type'       => isset( $ad_data['type'] ) ? sanitize_text_field( $ad_data['type'] ) : '',
				'enabled'    => (bool) get_post_meta( $post->ID, '_wbam_enabled', true ),
				'placements' => is_array( $placements ) ? $placements : array(),
				'status'     => $post->post_status,
			);
		}

		return array(
			'items' => $items,
			'total' => (int) $query->found_posts,
		);
	}

	/**
	 * Execute wbam/get-ad.
	 *
	 * @since 2.8.0
	 *
	 * @param array $input Ability input parameters.
	 * @return array|\WP_Error
	 */
	public function execute_get_ad( $input ) {
		$input = is_array( $input ) ? $input : array();

		if ( empty( $input['id'] ) ) {
			return new \WP_Error( 'missing_id', __( 'Ad ID is required.', 'wb-ads-rotator-with-split-test' ) );
		}

		$id   = absint( $input['id'] );
		$post = get_post( $id );

		if ( ! $post || 'wbam-ad' !== $post->post_type ) {
			return new \WP_Error( 'ad_not_found', __( 'Ad not found.', 'wb-ads-rotator-with-split-test' ) );
		}

		$ad_data    = get_post_meta( $id, '_wbam_ad_data', true );
		$placements = get_post_meta( $id, '_wbam_placements', true );

		return array(
			'id'         => $id,
			'title'      => $post->post_title,
			'type'       => isset( $ad_data['type'] ) ? sanitize_text_field( $ad_data['type'] ) : '',
			'content'    => is_array( $ad_data ) ? $ad_data : array(),
			'placements' => is_array( $placements ) ? $placements : array(),
			'targeting'  => array(
				'priority' => (int) get_post_meta( $id, '_wbam_priority', true ),
			),
			'enabled'    => (bool) get_post_meta( $id, '_wbam_enabled', true ),
			'status'     => $post->post_status,
			'created'    => $post->post_date_gmt, // UTC, like every stored moment.
			'modified'   => $post->post_modified_gmt,
		);
	}

	/**
	 * Execute wbam/create-ad.
	 *
	 * @since 2.8.0
	 *
	 * @param array $input Ability input parameters.
	 * @return array|\WP_Error
	 */
	public function execute_create_ad( $input ) {
		$input = is_array( $input ) ? $input : array();

		if ( empty( $input['title'] ) ) {
			return new \WP_Error( 'missing_title', __( 'Ad title is required.', 'wb-ads-rotator-with-split-test' ) );
		}
		if ( empty( $input['type'] ) ) {
			return new \WP_Error( 'missing_type', __( 'Ad type is required.', 'wb-ads-rotator-with-split-test' ) );
		}
		if ( empty( $input['content'] ) || ! is_array( $input['content'] ) ) {
			return new \WP_Error( 'missing_content', __( 'Ad content is required.', 'wb-ads-rotator-with-split-test' ) );
		}

		$title   = sanitize_text_field( $input['title'] );
		$enabled = isset( $input['enabled'] ) ? (bool) $input['enabled'] : true;

		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_title'  => $title,
					'post_type'   => 'wbam-ad',
					'post_status' => 'publish',
				)
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return new \WP_Error( 'create_failed', __( 'Could not create ad.', 'wb-ads-rotator-with-split-test' ) );
		}

		// Build ad_data: merge 'type' into the content array.
		$ad_data         = $input['content'];
		$ad_data['type'] = sanitize_text_field( $input['type'] );
		wbam_update_ad_data( $post_id, $ad_data );
		update_post_meta( $post_id, '_wbam_enabled', $enabled ? '1' : '0' );

		$dropped = array();
		if ( ! empty( $input['placements'] ) && is_array( $input['placements'] ) ) {
			$placements = array_map( 'sanitize_text_field', $input['placements'] );
			// QA wave 4 (10343726460): same fit check as every other save
			// path, routed through the one shared helper.
			$split   = wbam_split_placements_by_fit( $post_id, $placements );
			$dropped = $split['dropped'];
			update_post_meta( $post_id, '_wbam_placements', $split['kept'] );
		}

		do_action( 'wbam_save_ad_meta', $post_id );

		return array(
			'id'                 => $post_id,
			'title'              => $title,
			'edit_url'           => get_edit_post_link( $post_id, 'raw' ),
			'dropped_placements' => $dropped,
			'notice'             => \WBAM\Core\Ad_Status::draft_notice( \WBAM\Core\Ad_Status::draft_if_incomplete( $post_id ) ),
		);
	}

	/**
	 * Output schema for `dropped_placements`, shared by create-ad and update-ad.
	 *
	 * @since 3.2.0
	 * @return array<string, mixed>
	 */
	private static function dropped_placements_schema() {
		return array(
			'type'        => 'array',
			'description' => __( 'Placements removed because the ad\'s size does not fit them.', 'wb-ads-rotator-with-split-test' ),
			'items'       => array(
				'type'       => 'object',
				'properties' => array(
					'id'    => array( 'type' => 'string' ),
					'label' => array( 'type' => 'string' ),
				),
			),
		);
	}

	/**
	 * Execute wbam/update-ad.
	 *
	 * @since 2.8.0
	 *
	 * @param array $input Ability input parameters.
	 * @return array|\WP_Error
	 */
	public function execute_update_ad( $input ) {
		$input = is_array( $input ) ? $input : array();

		if ( empty( $input['id'] ) ) {
			return new \WP_Error( 'missing_id', __( 'Ad ID is required.', 'wb-ads-rotator-with-split-test' ) );
		}

		$id   = absint( $input['id'] );
		$post = get_post( $id );

		if ( ! $post || 'wbam-ad' !== $post->post_type ) {
			return new \WP_Error( 'ad_not_found', __( 'Ad not found.', 'wb-ads-rotator-with-split-test' ) );
		}

		if ( ! empty( $input['enabled'] ) && '1' !== (string) get_post_meta( $id, '_wbam_enabled', true ) && ! Ad_Serving::can_go_live( $id ) ) {
			return new \WP_Error( 'wbam_ad_cannot_go_live', __( 'This ad cannot go live yet. Its status says why.', 'wb-ads-rotator-with-split-test' ) );
		}

		$update_data = array( 'ID' => $id );
		if ( isset( $input['title'] ) ) {
			$update_data['post_title'] = sanitize_text_field( $input['title'] );
		}

		wp_update_post( wp_slash( $update_data ) );

		if ( isset( $input['content'] ) && is_array( $input['content'] ) ) {
			wbam_update_ad_data( $id, $input['content'] );
		}

		if ( isset( $input['enabled'] ) ) {
			update_post_meta( $id, '_wbam_enabled', (bool) $input['enabled'] ? '1' : '0' );
		}

		$dropped = array();
		if ( isset( $input['placements'] ) && is_array( $input['placements'] ) ) {
			$placements = array_map( 'sanitize_text_field', $input['placements'] );
			// QA wave 4 (10343726460): same fit check as every other save
			// path, routed through the one shared helper.
			$split   = wbam_split_placements_by_fit( $id, $placements );
			$dropped = $split['dropped'];
			update_post_meta( $id, '_wbam_placements', $split['kept'] );
		}

		do_action( 'wbam_save_ad_meta', $id );

		return array(
			'id'                 => $id,
			'updated'            => true,
			'dropped_placements' => $dropped,
			'notice'             => isset( $input['content'] ) ? \WBAM\Core\Ad_Status::draft_notice( \WBAM\Core\Ad_Status::draft_if_incomplete( $id ) ) : '',
		);
	}

	/**
	 * Execute wbam/delete-ad.
	 *
	 * @since 2.8.0
	 *
	 * @param array $input Ability input parameters.
	 * @return array|\WP_Error
	 */
	public function execute_delete_ad( $input ) {
		$input = is_array( $input ) ? $input : array();

		if ( empty( $input['id'] ) ) {
			return new \WP_Error( 'missing_id', __( 'Ad ID is required.', 'wb-ads-rotator-with-split-test' ) );
		}

		$id   = absint( $input['id'] );
		$post = get_post( $id );

		if ( ! $post || 'wbam-ad' !== $post->post_type ) {
			return new \WP_Error( 'ad_not_found', __( 'Ad not found.', 'wb-ads-rotator-with-split-test' ) );
		}

		$result = wp_delete_post( $id, true );

		if ( ! $result ) {
			return new \WP_Error( 'delete_failed', __( 'Could not delete ad.', 'wb-ads-rotator-with-split-test' ) );
		}

		return array( 'deleted' => true );
	}

	/**
	 * Execute wbam/serve-ad.
	 *
	 * @since 2.8.0
	 *
	 * @param array $input Ability input parameters.
	 * @return array|\WP_Error
	 */
	public function execute_serve_ad( $input ) {
		$input = is_array( $input ) ? $input : array();

		if ( empty( $input['placement'] ) ) {
			return new \WP_Error( 'missing_placement', __( 'Placement is required.', 'wb-ads-rotator-with-split-test' ) );
		}

		$placement = sanitize_text_field( $input['placement'] );
		$post_id   = isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0;

		if ( $post_id > 0 ) {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Intentionally setting post context for targeting.
			$GLOBALS['post'] = get_post( $post_id );
			setup_postdata( $GLOBALS['post'] );
		}

		$engine = \WBAM\Modules\Placements\Placement_Engine::get_instance();
		$ad_ids = $engine->get_ads_for_placement( $placement );

		if ( $post_id > 0 ) {
			wp_reset_postdata();
		}

		if ( empty( $ad_ids ) ) {
			return array(
				'html'      => '',
				'ad_id'     => 0,
				'placement' => $placement,
			);
		}

		// Return the first served ad with its rendered HTML.
		$first_ad_id = $ad_ids[0];
		$html        = $engine->render_ad(
			$first_ad_id,
			array(
				'placement' => $placement,
				'context'   => 'abilities',
			)
		);

		return array(
			'html'      => (string) $html,
			'ad_id'     => $first_ad_id,
			'placement' => $placement,
		);
	}

	/**
	 * Execute wbam/list-placements.
	 *
	 * @since 2.8.0
	 *
	 * @param array $input Ability input parameters (unused; required by Abilities contract).
	 * @return array
	 */
	// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Signature required by Abilities contract.
	public function execute_list_placements( $input ) {
		$engine = \WBAM\Modules\Placements\Placement_Engine::get_instance();
		// Only the slots open for ads, as the ad editor lists them.
		$placements = $engine->get_selectable_placements();

		$items = array();
		foreach ( $placements as $placement ) {
			$items[] = array(
				'id'          => $placement->get_id(),
				// Placement_Interface exposes get_name(), not get_label() —
				// the call to a non-existent method fataled every invocation
				// of this ability before this fix.
				'label'       => $placement->get_name(),
				'description' => method_exists( $placement, 'get_description' ) ? $placement->get_description() : '',
			);
		}

		return $items;
	}

	/**
	 * Execute wbam/list-ad-types.
	 *
	 * @since 2.8.0
	 *
	 * @param array $input Ability input parameters (unused; required by Abilities contract).
	 * @return array
	 */
	// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Signature required by Abilities contract.
	public function execute_list_ad_types( $input ) {
		$engine   = \WBAM\Modules\Placements\Placement_Engine::get_instance();
		$ad_types = $engine->get_ad_types();

		$items = array();
		foreach ( $ad_types as $ad_type ) {
			$items[] = array(
				'id'     => $ad_type->get_id(),
				'label'  => $ad_type->get_name(),
				'fields' => method_exists( $ad_type, 'get_fields' ) ? $ad_type->get_fields() : array(),
			);
		}

		return $items;
	}

	// -------------------------------------------------------------------------
	// Execute callbacks — Analytics
	// -------------------------------------------------------------------------

	/**
	 * Execute wbam/get-analytics-overview.
	 *
	 * Raw events plus rolled-up daily totals, through Analytics_Rollup.
	 *
	 * @since 2.8.0
	 *
	 * @param array $input Ability input parameters.
	 * @return array|\WP_Error
	 */
	public function execute_get_analytics_overview( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$overview = Analytics_Rollup::overview(
			sanitize_text_field( $input['start_date'] ?? '' ),
			sanitize_text_field( $input['end_date'] ?? '' ),
			min( self::MAX_PER_PAGE, max( 1, absint( $input['limit'] ?? 10 ) ) )
		);

		return array(
			'total_impressions' => $overview['impressions'],
			'total_clicks'      => $overview['clicks'],
			'ctr'               => $overview['ctr'],
			'top_ads'           => $overview['top_ads'],
		);
	}

	/**
	 * Execute wbam/get-ad-stats.
	 *
	 * @since 2.8.0
	 *
	 * @param array $input Ability input parameters.
	 * @return array|\WP_Error
	 */
	public function execute_get_ad_stats( $input ) {
		$input = is_array( $input ) ? $input : array();

		if ( empty( $input['id'] ) ) {
			return new \WP_Error( 'missing_id', __( 'Ad ID is required.', 'wb-ads-rotator-with-split-test' ) );
		}

		$id   = absint( $input['id'] );
		$post = get_post( $id );

		if ( ! $post || 'wbam-ad' !== $post->post_type ) {
			return new \WP_Error( 'ad_not_found', __( 'Ad not found.', 'wb-ads-rotator-with-split-test' ) );
		}

		return Analytics_Rollup::ad_stats( $id, sanitize_text_field( $input['start_date'] ?? '' ), sanitize_text_field( $input['end_date'] ?? '' ) );
	}

	// -------------------------------------------------------------------------
	// Execute callbacks — Link Management
	// -------------------------------------------------------------------------

	/**
	 * Execute wbam/list-links.
	 *
	 * @since 2.8.0
	 *
	 * @param array $input Ability input parameters.
	 * @return array|\WP_Error
	 */
	public function execute_list_links( $input ) {
		$input                  = is_array( $input ) ? $input : array();
		list( $limit, $offset ) = self::page_args( $input );

		$manager = \WBAM\Modules\Links\Link_Manager::get_instance();

		$args = array(
			'status'      => isset( $input['status'] ) ? sanitize_text_field( $input['status'] ) : '',
			'category_id' => isset( $input['category_id'] ) ? absint( $input['category_id'] ) : 0,
			'limit'       => $limit,
			'offset'      => $offset,
		);

		$links = $manager->get_links( $args );
		$total = $manager->count_links( $args );

		$items = array();
		foreach ( $links as $link ) {
			$items[] = array(
				'id'          => (int) $link->id,
				'name'        => $link->name,
				'url'         => $link->destination_url,
				'slug'        => $link->slug,
				'link_type'   => $link->link_type,
				'status'      => $link->status,
				'category_id' => (int) $link->category_id,
				'click_count' => (int) $link->click_count,
			);
		}

		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * Execute wbam/create-link.
	 *
	 * @since 2.8.0
	 *
	 * @param array $input Ability input parameters.
	 * @return array|\WP_Error
	 */
	public function execute_create_link( $input ) {
		$input = is_array( $input ) ? $input : array();

		if ( empty( $input['name'] ) ) {
			return new \WP_Error( 'missing_name', __( 'Link name is required.', 'wb-ads-rotator-with-split-test' ) );
		}
		if ( empty( $input['url'] ) ) {
			return new \WP_Error( 'missing_url', __( 'Destination URL is required.', 'wb-ads-rotator-with-split-test' ) );
		}

		$manager = \WBAM\Modules\Links\Link_Manager::get_instance();

		$data = array(
			'name'            => sanitize_text_field( $input['name'] ),
			'destination_url' => esc_url_raw( $input['url'] ),
		);

		if ( isset( $input['category_id'] ) ) {
			$data['category_id'] = absint( $input['category_id'] );
		}
		if ( isset( $input['nofollow'] ) ) {
			$data['nofollow'] = (bool) $input['nofollow'] ? 1 : 0;
		}
		if ( isset( $input['new_tab'] ) ) {
			$data['new_tab'] = (bool) $input['new_tab'] ? 1 : 0;
		}

		$link_id = $manager->create( $data );

		if ( ! $link_id ) {
			return new \WP_Error( 'create_failed', __( 'Could not create link.', 'wb-ads-rotator-with-split-test' ) );
		}

		$link = $manager->get( $link_id );

		// Build the cloaked URL from the link slug if available.
		$cloaked_url = $link && ! empty( $link->slug )
			? home_url( '/go/' . $link->slug . '/' )
			: '';

		return array(
			'id'          => $link_id,
			'name'        => $data['name'],
			'cloaked_url' => $cloaked_url,
		);
	}

	/**
	 * Execute wbam/update-link.
	 *
	 * @since 2.8.0
	 *
	 * @param array $input Ability input parameters.
	 * @return array|\WP_Error
	 */
	public function execute_update_link( $input ) {
		$input = is_array( $input ) ? $input : array();

		if ( empty( $input['id'] ) ) {
			return new \WP_Error( 'missing_id', __( 'Link ID is required.', 'wb-ads-rotator-with-split-test' ) );
		}

		$id      = absint( $input['id'] );
		$manager = \WBAM\Modules\Links\Link_Manager::get_instance();
		$link    = $manager->get( $id );

		if ( ! $link ) {
			return new \WP_Error( 'link_not_found', __( 'Link not found.', 'wb-ads-rotator-with-split-test' ) );
		}

		$data = array();

		if ( isset( $input['name'] ) ) {
			$data['name'] = sanitize_text_field( $input['name'] );
		}
		if ( isset( $input['url'] ) ) {
			$data['destination_url'] = esc_url_raw( $input['url'] );
		}
		if ( isset( $input['category_id'] ) ) {
			$data['category_id'] = absint( $input['category_id'] );
		}
		if ( isset( $input['nofollow'] ) ) {
			$data['nofollow'] = (bool) $input['nofollow'] ? 1 : 0;
		}
		if ( isset( $input['new_tab'] ) ) {
			$data['new_tab'] = (bool) $input['new_tab'] ? 1 : 0;
		}
		if ( isset( $input['status'] ) ) {
			$data['status'] = sanitize_text_field( $input['status'] );
		}

		$result = $manager->update( $id, $data );

		return array(
			'id'      => $id,
			'updated' => (bool) $result,
		);
	}

	/**
	 * Execute wbam/delete-link.
	 *
	 * @since 2.8.0
	 *
	 * @param array $input Ability input parameters.
	 * @return array|\WP_Error
	 */
	public function execute_delete_link( $input ) {
		$input = is_array( $input ) ? $input : array();

		if ( empty( $input['id'] ) ) {
			return new \WP_Error( 'missing_id', __( 'Link ID is required.', 'wb-ads-rotator-with-split-test' ) );
		}

		$id      = absint( $input['id'] );
		$manager = \WBAM\Modules\Links\Link_Manager::get_instance();
		$link    = $manager->get( $id );

		if ( ! $link ) {
			return new \WP_Error( 'link_not_found', __( 'Link not found.', 'wb-ads-rotator-with-split-test' ) );
		}

		$result = $manager->delete( $id );

		if ( ! $result ) {
			return new \WP_Error( 'delete_failed', __( 'Could not delete link.', 'wb-ads-rotator-with-split-test' ) );
		}

		return array( 'deleted' => true );
	}

	/**
	 * Execute wbam/get-link-stats.
	 *
	 * @since 2.8.0
	 *
	 * @param array $input Ability input parameters.
	 * @return array|\WP_Error
	 */
	public function execute_get_link_stats( $input ) {
		$input = is_array( $input ) ? $input : array();

		if ( empty( $input['id'] ) ) {
			return new \WP_Error( 'missing_id', __( 'Link ID is required.', 'wb-ads-rotator-with-split-test' ) );
		}

		$id      = absint( $input['id'] );
		$manager = \WBAM\Modules\Links\Link_Manager::get_instance();
		$link    = $manager->get( $id );

		if ( ! $link ) {
			return new \WP_Error( 'link_not_found', __( 'Link not found.', 'wb-ads-rotator-with-split-test' ) );
		}

		global $wpdb;
		$clicks_table = $wpdb->prefix . 'wbam_link_clicks';

		$where  = array( 'link_id = %d' );
		$values = array( $id );

		if ( ! empty( $input['start_date'] ) ) {
			$where[]  = 'clicked_at >= %s';
			$values[] = wbam_site_day_utc_bounds( sanitize_text_field( $input['start_date'] ), sanitize_text_field( $input['start_date'] ) )[0]; // A site day, stored clicks are UTC.
		}

		if ( ! empty( $input['end_date'] ) ) {
			$where[]  = 'clicked_at <= %s';
			$values[] = wbam_site_day_utc_bounds( sanitize_text_field( $input['end_date'] ), sanitize_text_field( $input['end_date'] ) )[1];
		}

		$where_sql = implode( ' AND ', $where );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- WBAM custom table name from $wpdb->prefix, not user input.
		$total_clicks = (int) $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders interpolated via  /  fragments; safe.
				"SELECT COUNT(*) FROM {$clicks_table} WHERE {$where_sql}",
				$values
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- WBAM custom table name from $wpdb->prefix, not user input.
		$unique_clicks = (int) $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders interpolated via  /  fragments; safe.
				"SELECT COUNT(DISTINCT visitor_hash) FROM {$clicks_table} WHERE {$where_sql}",
				$values
			)
		);

		// Daily breakdown. The site-day expression is a static fragment
		// (wbam_sql_site_date() returns SQL built from an int offset).
		$day_sql = wbam_sql_site_date( 'clicked_at' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- WBAM custom table name from $wpdb->prefix, not user input.
		$by_date_raw = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders interpolated via  /  fragments; safe.
				"SELECT {$day_sql} as day, COUNT(*) as clicks, COUNT(DISTINCT visitor_hash) as unique_clicks FROM {$clicks_table} WHERE {$where_sql} GROUP BY day ORDER BY day ASC",
				$values
			)
		);

		$by_date = array();
		foreach ( $by_date_raw as $row ) {
			$by_date[] = array(
				'date'          => $row->day,
				'clicks'        => (int) $row->clicks,
				'unique_clicks' => (int) $row->unique_clicks,
			);
		}

		return array(
			'total_clicks'  => $total_clicks,
			'unique_clicks' => $unique_clicks,
			'by_date'       => $by_date,
		);
	}
}
