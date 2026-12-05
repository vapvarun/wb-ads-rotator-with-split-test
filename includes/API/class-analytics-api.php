<?php
/**
 * Analytics REST API
 *
 * Handles REST API routes for analytics data. Every read goes through
 * Analytics_Rollup, which merges the raw events and the daily totals.
 *
 * @package WB_Ad_Manager
 * @since   2.8.0
 */

namespace WBAM\API;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Analytics API class.
 */
class Analytics_API {

	/**
	 * REST namespace.
	 *
	 * @var non-falsy-string
	 */
	private const REST_NAMESPACE = 'wbam/v1';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register REST routes.
	 */
	public function register_routes() {
		// Admin: overview summary stats.
		register_rest_route(
			self::REST_NAMESPACE,
			'/analytics/overview',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_overview' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
				'args'                => array(
					'start_date' => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'end_date'   => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'limit'      => array(
						'type'              => 'integer',
						'default'           => 10,
						'minimum'           => 1,
						'maximum'           => 50,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		// Admin: per-ad stats with date range.
		register_rest_route(
			self::REST_NAMESPACE,
			'/analytics/ads/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_ad_analytics' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
				'args'                => array(
					'start_date' => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'end_date'   => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		// Admin: daily time-series data.
		register_rest_route(
			self::REST_NAMESPACE,
			'/analytics/daily',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_daily_stats' ),
				'permission_callback' => array( $this, 'check_admin_permission' ),
				'args'                => array(
					'start_date' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'end_date'   => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'ad_id'      => array(
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		// Public: track event (alternative path to /ads/track).
		register_rest_route(
			self::REST_NAMESPACE,
			'/analytics/track',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				// public: rate-limited tracking endpoint (Frontend::rest_track(): per-IP limit, slot key required).
				'callback'            => array( \WBAM\Frontend\Frontend::get_instance(), 'rest_track' ),
				'permission_callback' => '__return_true',
				'args'                => \WBAM\Frontend\Frontend::rest_track_args(),
			)
		);
	}

	/**
	 * Check admin permission.
	 *
	 * @return bool|\WP_Error
	 */
	public function check_admin_permission() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error(
				'rest_forbidden',
				__( 'You do not have permission to perform this action.', 'wb-ads-rotator-with-split-test' ),
				array( 'status' => 403 )
			);
		}
		return true;
	}

	/**
	 * GET /analytics/overview — Summary stats (admin).
	 *
	 * Returns total impressions, clicks, CTR, and top-performing ads.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response
	 */
	public function get_overview( $request ) {
		return rest_ensure_response(
			\WBAM\Core\Analytics_Rollup::overview(
				sanitize_text_field( (string) $request['start_date'] ),
				sanitize_text_field( (string) $request['end_date'] ),
				absint( $request['limit'] )
			)
		);
	}

	/**
	 * GET /analytics/ads/{id} — Per-ad stats with optional date range (admin).
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_ad_analytics( $request ) {
		$ad_id = absint( $request['id'] );
		$post  = get_post( $ad_id );

		if ( ! $post || 'wbam-ad' !== $post->post_type ) {
			return new \WP_Error(
				'ad_not_found',
				__( 'Ad not found.', 'wb-ads-rotator-with-split-test' ),
				array( 'status' => 404 )
			);
		}

		$stats = \WBAM\Core\Analytics_Rollup::ad_stats( $ad_id, sanitize_text_field( (string) $request['start_date'] ), sanitize_text_field( (string) $request['end_date'] ) );

		return rest_ensure_response(
			array(
				'ad_id' => $ad_id,
				'title' => $post->post_title,
			) + $stats
		);
	}

	/**
	 * GET /analytics/daily — Daily time-series data (admin).
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response
	 */
	public function get_daily_stats( $request ) {
		$start_date = (string) $request['start_date'];
		$end_date   = (string) $request['end_date'];
		$ad_id      = (int) $request['ad_id'];

		$daily = array();
		foreach ( \WBAM\Core\Analytics_Rollup::series( $start_date, $end_date, $ad_id > 0 ? array( 'ad_ids' => array( $ad_id ) ) : array() ) as $day => $row ) {
			$daily[] = array(
				'date'        => $day,
				'impressions' => $row['impressions'],
				'clicks'      => $row['clicks'],
				'ctr'         => \WBAM\Core\Analytics_Rollup::ctr( $row['impressions'], $row['clicks'] ),
			);
		}

		return rest_ensure_response(
			array(
				'start_date' => $start_date,
				'end_date'   => $end_date,
				'ad_id'      => $ad_id > 0 ? $ad_id : null,
				'daily'      => $daily,
			)
		);
	}
}
