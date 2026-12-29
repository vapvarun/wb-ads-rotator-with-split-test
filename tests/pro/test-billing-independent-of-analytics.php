<?php
/**
 * Campaign billing does not depend on analytics or consent.
 *
 * Regression guard for Basecamp card 10342341754: Analytics_Tracker only
 * charged a campaign after writing the analytics row, so turning analytics
 * off, declining consent or not tracking logged-in visitors made every
 * CPM/CPC campaign free. Ownership is in plan/free-pro-architecture-contract.md
 * (Analytics event ownership).
 *
 * 3.2.0 (plan B step 4): one event, two records. Free's
 * Frontend::record_event() writes the analytics row (when analytics is
 * allowed) and always fires wbam_ad_impression / wbam_ad_clicked, which
 * Pro's billing listens to. Nothing is counted at render.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM\Modules\Placements\Placement_Engine;
use WBAM_Pro\Core\Pro_Plugin;
use WBAM_Pro\Core\Settings_Helper;

require_once dirname( __DIR__ ) . '/free/test-counting-event.php'; // Counting_Ajax_Done.

class Test_Billing_Independent_Of_Analytics extends Pro_Test_Case {

	private int $ad_id;

	private int $campaign_id = 0;

	private int $advertiser_id = 0;

	private int $advertiser_user = 0;

	private $user_agent;

	/** @var int[] */
	private array $users = array();

	public function set_up(): void {
		parent::set_up();
		// View claims and caps live in wbam_rate_limits; a commit elsewhere in the run keeps them.
		$GLOBALS['wpdb']->query( "DELETE FROM {$GLOBALS['wpdb']->prefix}wbam_rate_limits" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$this->user_agent           = $_SERVER['HTTP_USER_AGENT'] ?? null;
		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/605.1.15 Safari/605.1.15';
		$_SERVER['REMOTE_ADDR']     = '203.0.113.' . wp_rand( 1, 250 );

		Settings_Helper::update( 'enable_analytics', false );
		Settings_Helper::update( 'gdpr_require_consent', false );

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
				'content' => 'Billing body',
			)
		);

		$this->make_campaign( 'cpc' );
	}

	/**
	 * Clean up explicitly: the fixtures are written with $wpdb directly and a
	 * committed transaction elsewhere would leave them behind.
	 */
	public function tear_down(): void {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $wpdb->prefix . 'wbam_campaigns', array( 'id' => $this->campaign_id ) );
		$wpdb->delete( $wpdb->prefix . 'wbam_analytics', array( 'ad_id' => $this->ad_id ) );
		$wpdb->delete( $wpdb->prefix . 'wbam_analytics_daily', array( 'ad_id' => $this->ad_id ) );
		$wpdb->delete( $wpdb->prefix . 'wbam_advertisers', array( 'id' => $this->advertiser_id ) );
		wp_delete_post( $this->ad_id, true );
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( $this->users as $user_id ) {
			wp_delete_user( $user_id );
		}
		$wpdb->query( 'COMMIT' );
		// phpcs:enable

		$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
		if ( null === $this->user_agent ) {
			unset( $_SERVER['HTTP_USER_AGENT'] );
		} else {
			$_SERVER['HTTP_USER_AGENT'] = $this->user_agent;
		}
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	private function user( string $role ): int {
		$this->users[] = (int) self::factory()->user->create( array( 'role' => $role ) );

		return end( $this->users );
	}

	private function make_campaign( string $model ): void {
		global $wpdb;

		$this->advertiser_user = $this->user( 'subscriber' );

		// User ids are reused after rollback, but advertiser rows written by
		// other tests' committed transactions are not; clear any for this id.
		$wpdb->delete( $wpdb->prefix . 'wbam_advertisers', array( 'user_id' => $this->advertiser_user ) );
		$wpdb->insert(
			$wpdb->prefix . 'wbam_advertisers',
			array(
				'user_id' => $this->advertiser_user,
				'status'  => 'active',
			)
		);
		$this->advertiser_id = (int) $wpdb->insert_id;

		$wpdb->insert(
			$wpdb->prefix . 'wbam_campaigns',
			array(
				'advertiser_id'  => $this->advertiser_id,
				'ad_id'          => $this->ad_id,
				'name'           => 'Billing probe',
				'status'         => 'active',
				'pricing_model'  => $model,
				'price_per_unit' => 5.0,
				'budget'         => 0,
				'spent'          => 0,
			)
		);
		$this->campaign_id = (int) $wpdb->insert_id;

		update_post_meta( $this->ad_id, '_wbam_campaign_id', $this->campaign_id );
	}

	/**
	 * @return array{impressions:int,clicks:int,spent:float}
	 */
	private function billed(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- test assertion on a known table.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT impressions, clicks, spent FROM {$wpdb->prefix}wbam_campaigns WHERE id = %d", $this->campaign_id ) );

		return array(
			'impressions' => (int) $row->impressions,
			'clicks'      => (int) $row->clicks,
			'spent'       => round( (float) $row->spent, 4 ),
		);
	}

	private function rows(): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- test assertion on a known table.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}wbam_analytics WHERE ad_id = %d", $this->ad_id ) );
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

	/** One page view: the ad is seen, then clicked (Free's one writer). */
	private function view_and_click( string $pv = 'billing-page-view-1' ): void {
		$frontend = \WBAM\Frontend\Frontend::get_instance();
		$frontend->record_event( $this->ad_id, 'impression', 'header', $pv );
		$frontend->record_event( $this->ad_id, 'click', 'header', $pv );
	}

	private function assert_billed_once(): void {
		$this->assertSame(
			array(
				'impressions' => 1,
				'clicks'      => 1,
				'spent'       => 5.0, // The click; a CPC impression is counted, not charged.
			),
			$this->billed()
		);
	}

	private function assert_not_billed(): void {
		$this->assertSame(
			array(
				'impressions' => 0,
				'clicks'      => 0,
				'spent'       => 0.0,
			),
			$this->billed()
		);
	}

	public function test_analytics_off_still_bills_once_without_a_row(): void {
		$this->view_and_click();

		$this->assert_billed_once();
		$this->assertSame( 0, $this->rows() );
	}

	public function test_consent_declined_still_bills_without_a_row(): void {
		Settings_Helper::update( 'enable_analytics', true );
		Settings_Helper::update( 'gdpr_require_consent', true );

		$this->view_and_click();

		$this->assert_billed_once();
		$this->assertSame( 0, $this->rows() );
	}

	/** Members count like any visitor: billed and in analytics (card 10578473131). */
	public function test_logged_in_member_is_billed_and_counted_in_analytics(): void {
		Settings_Helper::update( 'enable_analytics', true );
		wp_set_current_user( $this->user( 'subscriber' ) );

		$this->view_and_click();

		$this->assert_billed_once();
		$this->assertSame( 2, $this->rows() );
	}

	/** Bots never bill, even with the bot-filtering setting off. */
	public function test_bot_is_not_billed(): void {
		Settings_Helper::update( 'enable_analytics', true );
		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

		$this->view_and_click();

		$this->assert_not_billed();
	}

	public function test_admin_preview_is_not_billed(): void {
		Settings_Helper::update( 'enable_analytics', true );
		wp_set_current_user( $this->user( 'administrator' ) );

		$this->view_and_click();

		$this->assert_not_billed();
	}

	public function test_advertisers_own_view_is_not_billed(): void {
		Settings_Helper::update( 'enable_analytics', true );
		wp_set_current_user( $this->advertiser_user );

		$this->view_and_click();

		$this->assert_not_billed();
	}

	public function test_render_bills_nothing(): void {
		$this->render();

		$this->assert_not_billed();
		$this->assertSame( 0, $this->rows(), 'Counted when seen, not when rendered.' );
	}

	public function test_repeat_within_a_page_view_bills_once_and_a_reload_bills_again(): void {
		$this->view_and_click();
		$this->view_and_click();

		$this->assert_billed_once();

		$this->view_and_click( 'billing-page-view-2' );
		$this->assertSame( 2, $this->billed()['clicks'], 'A reload is a new page view.' );
	}

	/**
	 * QA change 1: one visitor may bill an ad at most 10 impressions and 2
	 * clicks an hour. More are recorded as invalid, never billed and never
	 * delivery, and no report counts them.
	 */
	public function test_over_the_hourly_cap_is_invalid_not_billed(): void {
		Settings_Helper::update( 'enable_analytics', true );
		for ( $i = 1; $i <= 4; $i++ ) {
			$this->view_and_click( 'cap-page-view-' . $i );
		}

		$billed = $this->billed();
		$this->assertSame( 2, $billed['clicks'], 'Two clicks an hour are billed.' );
		$this->assertSame( 10.0, $billed['spent'] );
		$this->assertSame( 4, $billed['impressions'] );

		global $wpdb;
		$this->assertSame( 2, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}wbam_analytics WHERE ad_id = %d AND invalid = 1", $this->ad_id ) ), 'Recorded, marked invalid.' );

		// Reports count what the campaign counts (card 10578473131): the two
		// over-the-cap clicks are in no reader, today or after the roll-up.
		$totals = \WBAM\Core\Analytics_Rollup::totals( '', '', array( 'ad_ids' => array( $this->ad_id ) ) );
		$this->assertSame( array( 4, 2 ), array( $totals['impressions'], $totals['clicks'] ) );
		$this->snapshot_options( array( \WBAM\Core\Analytics_Rollup::ROLLED_OPTION ) );
		delete_option( \WBAM\Core\Analytics_Rollup::ROLLED_OPTION );
		\WBAM\Core\Analytics_Rollup::roll_up_before( wp_date( 'Y-m-d 00:00:00', time() + 2 * DAY_IN_SECONDS ) );
		$totals = \WBAM\Core\Analytics_Rollup::totals( '', '', array( 'ad_ids' => array( $this->ad_id ) ) );
		$this->assertSame( array( 4, 2 ), array( $totals['impressions'], $totals['clicks'] ), 'The roll-up leaves invalid events out too.' );
	}

	public function test_impression_cap_is_ten_an_hour(): void {
		$frontend = \WBAM\Frontend\Frontend::get_instance();
		for ( $i = 1; $i <= 12; $i++ ) {
			$frontend->record_event( $this->ad_id, 'impression', 'header', 'imp-cap-' . $i . '-view' );
		}

		$this->assertSame( 10, $this->billed()['impressions'], 'Never counted toward delivery past the cap.' );
	}

	/**
	 * An A/B variant shown in a paid slot bills the slot's campaign (the
	 * running test's original ad), and its analytics row carries it.
	 */
	public function test_ab_variant_bills_the_original_ads_campaign(): void {
		global $wpdb;
		Settings_Helper::update( 'enable_analytics', true );
		$variant = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish' ) );
		$wpdb->insert(
			$wpdb->prefix . 'wbam_ab_tests',
			array(
				'name'           => 'Variant billing',
				'original_ad_id' => $this->ad_id,
				'variant_ad_ids' => (string) $variant,
				'status'         => 'running',
			)
		);
		$test_id = (int) $wpdb->insert_id;

		try {
			\WBAM\Frontend\Frontend::get_instance()->record_event( $variant, 'click', 'header', 'variant-view-0001' );
		} finally {
			// A committed transaction elsewhere would keep this row for later tests.
			$wpdb->delete( $wpdb->prefix . 'wbam_ab_tests', array( 'id' => $test_id ) );
		}
		$this->assertSame( 1, $this->billed()['clicks'] );
		$this->assertSame( $this->campaign_id, (int) $wpdb->get_var( $wpdb->prepare( "SELECT campaign_id FROM {$wpdb->prefix}wbam_analytics WHERE ad_id = %d", $variant ) ) );
		$wpdb->delete( $wpdb->prefix . 'wbam_analytics', array( 'ad_id' => $variant ) );
	}

	public function test_analytics_on_writes_one_row_and_bills_once(): void {
		Settings_Helper::update( 'enable_analytics', true );

		$this->view_and_click();

		$this->assert_billed_once();
		$this->assertSame( 2, $this->rows(), 'One impression row and one click row.' );
	}

	/**
	 * A script that rotates its User-Agent and page-view token per click
	 * stops being billed at the hourly cap (QA security review, 3.2.0).
	 */
	public function test_rotating_user_agent_and_page_view_stops_billing_at_the_cap(): void {
		$frontend = \WBAM\Frontend\Frontend::get_instance();
		for ( $i = 1; $i <= 6; $i++ ) {
			$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 Rotator/' . $i;
			$frontend->record_event( $this->ad_id, 'click', 'header', 'rotating-page-view-' . $i );
		}

		$this->assertSame( 2, $this->billed()['clicks'], 'Two clicks an hour are billable, whatever the User-Agent.' );
		$this->assertSame( 10.0, $this->billed()['spent'] );
	}

	/** Make the probe ad a published, enabled video ad on a CPM campaign. */
	private function make_video_cpm(): void {
		global $wpdb;
		update_post_meta(
			$this->ad_id,
			'_wbam_ad_data',
			array(
				'type'      => 'video',
				'video_url' => 'https://example.com/ad.mp4',
			)
		);
		$wpdb->update( $wpdb->prefix . 'wbam_campaigns', array( 'pricing_model' => 'cpm' ), array( 'id' => $this->campaign_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Call wbam_claim_video_impression and return the decoded JSON answer.
	 *
	 * @param array<string,mixed> $post POST fields besides action and nonce.
	 * @return array<string,mixed>
	 */
	private function claim_video( array $post ): array {
		$_POST    = array_merge( array( 'nonce' => wp_create_nonce( 'wbam_track' ) ), $post );
		$_REQUEST = $_POST;
		$die   = static function () {
			return static function () {
				throw new \WBAM\Tests\Free\Counting_Ajax_Done();
			};
		};
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', $die );
		ob_start();
		try {
			do_action( 'wp_ajax_nopriv_wbam_claim_video_impression' );
		} catch ( \WBAM\Tests\Free\Counting_Ajax_Done $done ) {
			unset( $done );
		}
		$body = (string) ob_get_clean();
		remove_filter( 'wp_doing_ajax', '__return_true' );
		remove_filter( 'wp_die_ajax_handler', $die );
		$_POST    = array();
		$_REQUEST = array();

		$json = json_decode( $body, true );
		$this->assertIsArray( $json, 'The claim answers JSON.' );

		return $json;
	}

	private function video_key( int $ad_id = 0 ): string {
		return \WBAM\Frontend\Frontend::slot_key( $ad_id ? $ad_id : $this->ad_id, 'mediashield_video' );
	}

	public function test_video_claim_without_or_with_a_wrong_key_is_refused_and_bills_nothing(): void {
		$this->make_video_cpm();

		foreach ( array( '', 'deadbeefdeadbeef', \WBAM\Frontend\Frontend::slot_key( $this->ad_id, 'header' ) ) as $key ) {
			$answer = $this->claim_video(
				array(
					'ad_id'     => $this->ad_id,
					'placement' => 'mediashield_video',
					'k'         => $key,
				)
			);
			$this->assertFalse( $answer['success'], 'A claim without this ad\'s video view key is refused.' );
		}
		$this->assert_not_billed();

		$answer = $this->claim_video(
			array(
				'ad_id'     => $this->ad_id,
				'placement' => 'mediashield_video',
				'k'         => $this->video_key(),
			)
		);
		$this->assertTrue( $answer['success'] && $answer['data']['granted'], 'The right key is granted.' );
		$this->assertSame( 1, $this->billed()['impressions'], 'A granted claim bills one impression.' );
	}

	public function test_video_claim_refuses_a_non_video_or_unpublished_ad(): void {
		// Rich-content ad, with a valid key for it.
		$answer = $this->claim_video(
			array(
				'ad_id'     => $this->ad_id,
				'placement' => 'mediashield_video',
				'k'         => $this->video_key(),
			)
		);
		$this->assertFalse( $answer['success'], 'A non-video ad cannot be claimed.' );

		$this->make_video_cpm();
		wp_update_post(
			array(
				'ID'          => $this->ad_id,
				'post_status' => 'draft',
			)
		);
		$answer = $this->claim_video(
			array(
				'ad_id'     => $this->ad_id,
				'placement' => 'mediashield_video',
				'k'         => $this->video_key(),
			)
		);
		$this->assertFalse( $answer['success'], 'An unpublished video ad cannot be claimed.' );
		$this->assert_not_billed();
	}

	public function test_video_claim_stops_at_the_billable_cap_and_the_rate_limit(): void {
		$this->make_video_cpm();
		$post = array(
			'ad_id'     => $this->ad_id,
			'placement' => 'mediashield_video',
			'k'         => $this->video_key(),
		);

		$granted = 0;
		for ( $i = 1; $i <= 12; $i++ ) {
			$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 Rotator/' . $i;
			$answer                     = $this->claim_video( $post );
			$granted                   += ( $answer['success'] && ! empty( $answer['data']['granted'] ) ) ? 1 : 0;
		}
		$this->assertSame( 10, $granted, 'One visitor is granted at most the hourly billable cap per ad.' );
		$this->assertSame( 10, $this->billed()['impressions'] );

		// The per-minute rate limit holds across ads: a fresh IP, a lower limit.
		$_SERVER['REMOTE_ADDR'] = '198.51.100.' . wp_rand( 1, 250 );
		$limit                  = static function () {
			return 100;
		};
		add_filter( 'wbam_billable_event_cap', $limit );
		$granted = 0;
		for ( $i = 1; $i <= 32; $i++ ) {
			$answer   = $this->claim_video( $post );
			$granted += ( $answer['success'] && ! empty( $answer['data']['granted'] ) ) ? 1 : 0;
		}
		remove_filter( 'wbam_billable_event_cap', $limit );
		$this->assertSame( 30, $granted, 'At most 30 claims a minute from one visitor.' );
	}

	/** Make the probe ad a published, enabled video ad on its CPC campaign. */
	private function make_video_cpc(): void {
		update_post_meta(
			$this->ad_id,
			'_wbam_ad_data',
			array(
				'type'      => 'video',
				'video_url' => 'https://example.com/ad.mp4',
			)
		);
	}

	/**
	 * Send events to Free's counting endpoint (wbam_viewed).
	 *
	 * @param string              $pv     Page-view token.
	 * @param array<int,mixed>    $events Events.
	 * @return void
	 */
	private function post_viewed( string $pv, array $events ): void {
		$_POST = array(
			'pv'     => $pv,
			'events' => wp_slash( wp_json_encode( $events ) ),
		);
		$die   = static function () {
			return static function () {
				throw new \WBAM\Tests\Free\Counting_Ajax_Done();
			};
		};
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', $die );
		ob_start();
		try {
			\WBAM\Frontend\Frontend::get_instance()->handle_viewed();
		} catch ( \WBAM\Tests\Free\Counting_Ajax_Done $done ) {
			unset( $done );
		}
		ob_end_clean();
		remove_filter( 'wp_doing_ajax', '__return_true' );
		remove_filter( 'wp_die_ajax_handler', $die );
		$_POST = array();
	}

	/**
	 * One in-video break event, as MediaShield sends it.
	 *
	 * @param string      $type Event type.
	 * @param string|null $key  View key; null for the ad's own video key.
	 * @return array<string,mixed>
	 */
	private function video_event( string $type = 'click', ?string $key = null ): array {
		return array(
			'ad'        => $this->ad_id,
			'placement' => 'mediashield_video',
			'k'         => $key ?? $this->video_key(),
			'type'      => $type,
		);
	}

	/**
	 * POST /wbam/v1/ads/track and return the status.
	 *
	 * @param array<string,mixed> $params Request params.
	 * @return int
	 */
	private function rest_track( array $params ): int {
		do_action( 'rest_api_init' );
		$req = new \WP_REST_Request( 'POST', '/wbam/v1/ads/track' );
		foreach ( $params as $key => $value ) {
			$req->set_param( $key, $value );
		}

		return rest_get_server()->dispatch( $req )->get_status();
	}

	public function test_video_ad_click_counts_and_bills_once_through_the_click_path(): void {
		$this->make_video_cpc();

		$this->post_viewed( 'video-break-0001', array( $this->video_event() ) );
		$this->post_viewed( 'video-break-0001', array( $this->video_event() ) );
		$this->assertSame(
			array(
				'impressions' => 0,
				'clicks'      => 1,
				'spent'       => 5.0,
			),
			$this->billed(),
			'A video-ad click bills once per break.'
		);

		$this->assertSame(
			200,
			$this->rest_track(
				array(
					'ad_id'      => $this->ad_id,
					'event_type' => 'click',
					'placement'  => 'mediashield_video',
					'k'          => $this->video_key(),
					'pv'         => 'video-break-0002',
				)
			)
		);
		$this->assertSame( 2, $this->billed()['clicks'], 'The REST track route counts it the same way.' );
	}

	public function test_video_ad_click_without_or_with_a_wrong_key_is_refused(): void {
		$this->make_video_cpc();

		$keyless = $this->video_event();
		unset( $keyless['k'] );
		$this->post_viewed( 'video-break-0003', array( $keyless, $this->video_event( 'click', '' ), $this->video_event( 'click', 'deadbeefdeadbeef' ), $this->video_event( 'click', \WBAM\Frontend\Frontend::slot_key( $this->ad_id, 'header' ) ) ) );
		foreach ( array( '', 'deadbeefdeadbeef' ) as $key ) {
			$this->assertSame(
				403,
				$this->rest_track(
					array(
						'ad_id'      => $this->ad_id,
						'event_type' => 'click',
						'placement'  => 'mediashield_video',
						'k'          => $key,
					)
				)
			);
		}
		$this->assert_not_billed();
	}

	public function test_video_impressions_stay_claim_only(): void {
		$this->make_video_cpm();

		$this->post_viewed( 'video-break-0004', array( $this->video_event( 'impression' ) ) );
		$this->assertSame(
			404,
			$this->rest_track(
				array(
					'ad_id'      => $this->ad_id,
					'event_type' => 'impression',
					'placement'  => 'mediashield_video',
					'k'          => $this->video_key(),
				)
			),
			'An in-video impression is counted only by wbam_claim_video_impression.'
		);
		$this->assert_not_billed();
	}

	public function test_a_non_video_ad_cannot_be_clicked_on_the_video_placement(): void {
		// Rich-content ad, with a valid video key for it.
		$this->post_viewed( 'video-break-0005', array( $this->video_event() ) );
		$this->assertSame(
			404,
			$this->rest_track(
				array(
					'ad_id'      => $this->ad_id,
					'event_type' => 'click',
					'placement'  => 'mediashield_video',
					'k'          => $this->video_key(),
				)
			)
		);
		$this->assert_not_billed();
	}

	public function test_video_ad_clicks_stop_at_the_billable_cap(): void {
		$this->make_video_cpc();

		for ( $i = 1; $i <= 4; $i++ ) {
			$this->post_viewed( 'video-cap-break-' . $i, array( $this->video_event() ) );
		}
		$this->assertSame( 2, $this->billed()['clicks'], 'Two clicks an hour per visitor are billed, as anywhere else.' );
		$this->assertSame( 10.0, $this->billed()['spent'] );
	}
}
