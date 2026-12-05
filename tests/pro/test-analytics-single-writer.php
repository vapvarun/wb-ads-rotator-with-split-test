<?php
/**
 * With Pro active, every ad event is written to wbam_analytics once.
 *
 * Regression guard for Basecamp card 10340183508: FREE's click handler
 * (wbam_track_click -> wbam_ad_clicked) and the render-time impression
 * hook already reach Pro's tracker, and Pro's tracking.js reported the
 * same impression and click again through wbam_track_event - two rows per
 * event. Pixel tracking did the same for impressions. Ownership is in
 * plan/free-pro-architecture-contract.md (Analytics event ownership).
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM\Modules\Placements\Placement_Engine;
use WBAM_Pro\Core\Pro_Plugin;
use WBAM_Pro\Core\Settings_Helper;

class Test_Analytics_Single_Writer extends Pro_Test_Case {

	private int $ad_id;

	public function set_up(): void {
		parent::set_up();
		// View claims and caps live in wbam_rate_limits; a commit elsewhere in the run keeps them.
		$GLOBALS['wpdb']->query( "DELETE FROM {$GLOBALS['wpdb']->prefix}wbam_rate_limits" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		Settings_Helper::update( 'enable_analytics', true );
		Settings_Helper::update( 'gdpr_require_consent', false );
		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/605.1.15 Safari/605.1.15';

		$this->ad_id = (int) self::factory()->post->create(
			array(
				'post_type'   => 'wbam-ad',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $this->ad_id, '_wbam_enabled', '1' );
		update_post_meta(
			$this->ad_id,
			'_wbam_ad_data',
			array(
				'type'    => 'rich-content',
				'content' => 'Single writer body',
			)
		);
	}

	private function rows( string $event ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- test assertion on a known table.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}wbam_analytics WHERE ad_id = %d AND event_type = %s",
				$this->ad_id,
				$event
			)
		);
	}

	private function render(): string {
		return Placement_Engine::get_instance()->render_ad(
			$this->ad_id,
			array(
				'placement'       => 'header',
				'allow_duplicate' => true,
				'skip_targeting'  => true,
			)
		);
	}

	public function test_no_second_client_side_writer(): void {
		// tracking.js re-reported every impression and click FREE already
		// sends; without this endpoint nothing can write that second row.
		$this->assertFalse( has_action( 'wp_ajax_nopriv_wbam_track_event' ) );
		$this->assertFalse( has_action( 'wp_ajax_wbam_track_event' ) );
	}

	/**
	 * MediaShield's wbam_claim_video_impression needs the 'wbam_track' nonce
	 * from window.wbamTracking: kept, data only, when video ads are available.
	 */
	public function test_video_claim_nonce_is_exposed_only_with_video_available(): void {
		$tracker = Pro_Plugin::get_instance()->get_module( 'analytics' );

		add_filter( 'wbam_pro_video_ads_available', '__return_false' );
		$tracker->enqueue_video_claim_data();
		remove_filter( 'wbam_pro_video_ads_available', '__return_false' );
		$this->assertFalse( wp_script_is( 'wbam-pro-tracking-data', 'enqueued' ) );

		add_filter( 'wbam_pro_video_ads_available', '__return_true' );
		$tracker->enqueue_video_claim_data();
		remove_filter( 'wbam_pro_video_ads_available', '__return_true' );

		$this->assertTrue( wp_script_is( 'wbam-pro-tracking-data', 'enqueued' ) );
		$data = (string) wp_scripts()->get_data( 'wbam-pro-tracking-data', 'data' );
		$this->assertStringContainsString( 'var wbamTracking', $data );
		$this->assertStringContainsString( wp_create_nonce( 'wbam_track' ), $data );
		$this->assertFalse( wp_scripts()->registered['wbam-pro-tracking-data']->src, 'Data only: no event-sending script.' );

		wp_dequeue_script( 'wbam-pro-tracking-data' );
		wp_deregister_script( 'wbam-pro-tracking-data' );
	}

	public function test_one_event_writes_one_row_with_pros_columns(): void {
		$this->render();
		$this->assertSame( 0, $this->rows( 'impression' ), 'Rendering writes nothing; the browser counts the ad once seen.' );

		$frontend = \WBAM\Frontend\Frontend::get_instance();
		$frontend->record_event( $this->ad_id, 'impression', 'header', 'writer-view-0001' );
		$frontend->record_event( $this->ad_id, 'click', 'header', 'writer-view-0001' );

		$this->assertSame( 1, $this->rows( 'impression' ) );
		$this->assertSame( 1, $this->rows( 'click' ) );

		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}wbam_analytics WHERE ad_id = %d AND event_type = 'impression'", $this->ad_id ) );
		$this->assertSame( 'header', $row->placement );
		$this->assertNotEmpty( $row->visitor_hash, 'Free writes the daily visitor hash.' );
		$this->assertNotEmpty( $row->ip_hash, 'Pro adds its columns through wbam_analytics_row.' );
		$this->assertSame( '0', (string) $row->invalid );
	}

	/** Nothing in Pro inserts into Free's table any more (contract "Known gap" closed). */
	public function test_pro_has_no_writer_and_no_render_time_counting(): void {
		$tracker = Pro_Plugin::get_instance()->get_module( 'analytics' );
		foreach ( array( 'track_event', 'record_analytics_row', 'claim_pixel_impression', 'track_impression', 'track_click' ) as $gone ) {
			$this->assertFalse( method_exists( $tracker, $gone ), $gone . '() is deleted.' );
		}
		foreach ( array( 'track_impression', 'get_tracking_beacon', 'get_pixel_url', 'viewable_beacon_url' ) as $gone ) {
			$this->assertFalse( method_exists( Pro_Plugin::get_instance(), $gone ), 'Pro_Plugin::' . $gone . '() is deleted.' );
		}
		$this->assertStringNotContainsString( 'wbam_track=1', $this->render(), 'No tracking pixel.' );
		$this->assertFalse( method_exists( Settings_Helper::class, 'tracking_options' ), 'Pixel tracking and bot filtering settings are gone.' );
	}
}
