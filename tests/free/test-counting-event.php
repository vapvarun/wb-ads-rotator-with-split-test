<?php
/**
 * One counting event (plan B step 4): an ad is counted by the browser once
 * it is on screen, through admin-ajax.php?action=wbam_viewed, and
 * Frontend::record_event() is the one writer.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Frontend\Frontend;
use WBAM\Tests\Helpers\Factory;
use WP_UnitTestCase;

/**
 * Thrown by the test wp_die handler so a JSON answer can be read.
 */
class Counting_Ajax_Done extends \Exception {}

/**
 * @group analytics
 */
class Test_Counting_Event extends WP_UnitTestCase {

	const BROWSER = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/537.36 Chrome/126.0 Safari/537.36';

	private int $ad_id;

	/** @var array<int, array{0:string, 1:int, 2:string, 3:array}> */
	private array $fired = array();

	public function set_up(): void {
		parent::set_up();
		// View claims and caps live in wbam_rate_limits; a commit elsewhere in the run keeps them.
		$GLOBALS['wpdb']->query( "DELETE FROM {$GLOBALS['wpdb']->prefix}wbam_rate_limits" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$_SERVER['HTTP_USER_AGENT'] = self::BROWSER;
		$_SERVER['REMOTE_ADDR']     = '203.0.113.' . wp_rand( 1, 250 );
		$this->ad_id                = Factory::make_ad();
		$this->fired                = array();
		foreach ( array( 'wbam_ad_impression', 'wbam_ad_clicked' ) as $hook ) {
			add_action(
				$hook,
				function ( $ad_id, $placement, $context = array() ) use ( $hook ) {
					$this->fired[] = array( $hook, $ad_id, $placement, $context );
				},
				10,
				3
			);
		}
	}

	public function tear_down(): void {
		unset( $_SERVER['HTTP_USER_AGENT'], $_SERVER['HTTP_CF_CONNECTING_IP'], $_SERVER['HTTP_X_FORWARDED_FOR'], $_POST['pv'], $_POST['events'] );
		$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
		Factory::reset_page_ads();
		parent::tear_down();
	}

	private function rows( string $type = 'impression', int $invalid = -1 ): int {
		global $wpdb;
		$sql = $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}wbam_analytics WHERE ad_id = %d AND event_type = %s", $this->ad_id, $type );
		if ( $invalid >= 0 ) {
			$sql .= $wpdb->prepare( ' AND invalid = %d', $invalid );
		}
		return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	private function view( string $pv, string $type = 'impression', string $placement = 'header' ): bool {
		return Frontend::get_instance()->record_event( $this->ad_id, $type, $placement, $pv );
	}

	/**
	 * Call the counting endpoint and return whether it answered success.
	 */
	private function post_viewed( string $pv, array $events ): bool {
		$_POST['pv']     = $pv;
		$_POST['events'] = wp_slash( wp_json_encode( $events ) );
		$die             = static function () {
			return static function () {
				throw new Counting_Ajax_Done();
			};
		};
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', $die );
		ob_start();
		try {
			Frontend::get_instance()->handle_viewed();
		} catch ( Counting_Ajax_Done $done ) {
			unset( $done );
		}
		$body = (string) ob_get_clean();
		remove_filter( 'wp_doing_ajax', '__return_true' );
		remove_filter( 'wp_die_ajax_handler', $die );

		$json = json_decode( $body, true );
		$this->assertIsArray( $json, 'The endpoint answers JSON.' );
		$this->assertArrayNotHasKey( 'data', array_filter( $json ), 'The answer carries nothing about the visitor.' );

		return (bool) $json['success'];
	}

	private function event( string $placement = 'header', string $type = 'impression', ?string $key = null ): array {
		return array(
			'ad'        => $this->ad_id,
			'placement' => $placement,
			'k'         => $key ?? Frontend::slot_key( $this->ad_id, $placement ),
			'type'      => $type,
		);
	}

	public function test_once_per_page_view_and_again_on_a_new_page_view(): void {
		$this->assertTrue( $this->view( 'page-view-0001' ) );
		$this->assertFalse( $this->view( 'page-view-0001' ), 'Scrolling back to an ad in the same page view counts nothing.' );
		$this->assertSame( 1, $this->rows() );
		$this->assertCount( 1, $this->fired );

		$this->assertTrue( $this->view( 'page-view-0002' ), 'A reload is a new page view.' );
		$this->assertSame( 2, $this->rows() );

		$this->assertTrue( $this->view( 'page-view-0001', 'click' ), 'A click is its own claim in the same page view.' );
		$this->assertFalse( $this->view( 'page-view-0001', 'click' ), 'A second click in the same page view counts nothing.' );
		$this->assertSame( 1, $this->rows( 'click' ) );
		$this->assertSame( 'wbam_ad_clicked', $this->fired[2][0] );
	}

	public function test_bots_admins_and_the_filter_count_nowhere(): void {
		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';
		$this->assertFalse( $this->view( 'bot-view-0001' ) );

		$_SERVER['HTTP_USER_AGENT'] = self::BROWSER;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertFalse( $this->view( 'admin-view-0001' ) );
		wp_set_current_user( 0 );

		add_filter( 'wbam_count_ad_event', '__return_false' );
		$this->assertFalse( $this->view( 'filtered-0001' ) );
		remove_filter( 'wbam_count_ad_event', '__return_false' );

		$this->assertSame( 0, $this->rows() );
		$this->assertSame( array(), $this->fired, 'Not counted means no billing, Share of Voice or A/B either.' );
	}

	public function test_analytics_off_still_fires_the_event_billing_listens_to(): void {
		add_filter( 'wbam_analytics_allowed', '__return_false' );
		$this->assertTrue( $this->view( 'no-analytics-01' ) );
		remove_filter( 'wbam_analytics_allowed', '__return_false' );

		$this->assertSame( 0, $this->rows() );
		$this->assertCount( 1, $this->fired );
		$this->assertFalse( $this->fired[0][3]['invalid'] );
	}

	public function test_billable_cap_marks_events_invalid_per_visitor_per_ad(): void {
		for ( $i = 1; $i <= 11; $i++ ) {
			$this->view( 'cap-view-' . str_pad( (string) $i, 4, '0', STR_PAD_LEFT ) );
		}
		$this->assertSame( 10, $this->rows( 'impression', 0 ), 'Ten impressions an hour are billable.' );
		$this->assertSame( 1, $this->rows( 'impression', 1 ), 'The eleventh is recorded as invalid.' );
		$this->assertTrue( end( $this->fired )[3]['invalid'] );

		for ( $i = 1; $i <= 3; $i++ ) {
			$this->view( 'cap-click-' . $i . '000', 'click' );
		}
		$this->assertSame( 2, $this->rows( 'click', 0 ), 'Two clicks an hour are billable.' );
		$this->assertSame( 1, $this->rows( 'click', 1 ) );

		$_SERVER['REMOTE_ADDR'] = '198.51.100.7';
		$this->view( 'other-visitor-1', 'click' );
		$this->assertSame( 3, $this->rows( 'click', 0 ), 'Another visitor has their own allowance.' );

		$cap = static function () {
			return 1;
		};
		add_filter( 'wbam_billable_event_cap', $cap );
		$this->view( 'other-visitor-2', 'click' );
		remove_filter( 'wbam_billable_event_cap', $cap );
		$this->assertSame( 2, $this->rows( 'click', 1 ), 'The cap is filterable.' );
	}

	/**
	 * A script that sends a new User-Agent and a new page-view token with
	 * every event still hits the cap: it is keyed on the IP, ad and type only.
	 */
	public function test_billable_cap_ignores_user_agent_and_page_view(): void {
		for ( $i = 1; $i <= 15; $i++ ) {
			$_SERVER['HTTP_USER_AGENT'] = self::BROWSER . ' Rotator/' . $i;
			$this->assertTrue( $this->view( 'ua-rotate-' . str_pad( (string) $i, 4, '0', STR_PAD_LEFT ) ) );
		}
		$this->assertSame( 10, $this->rows( 'impression', 0 ), 'A new User-Agent and page view per event does not reset the cap.' );
		$this->assertSame( 5, $this->rows( 'impression', 1 ) );

		for ( $i = 1; $i <= 5; $i++ ) {
			$_SERVER['HTTP_USER_AGENT'] = 'Rotator-click/' . $i;
			$this->view( 'ua-click-' . $i . '000', 'click' );
		}
		$this->assertSame( 2, $this->rows( 'click', 0 ), 'Clicks stop being billable at the cap too.' );

		$billable = array_filter(
			$this->fired,
			static function ( $fired ) {
				return empty( $fired[3]['invalid'] );
			}
		);
		$this->assertCount( 12, $billable, 'Billing listeners see only the capped events as valid.' );
	}

	public function test_slot_key_is_bound_to_ad_and_placement_and_rotates(): void {
		$key = Frontend::slot_key( $this->ad_id, 'header' );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{16}$/', $key );
		$this->assertTrue( Frontend::valid_slot_key( $this->ad_id, 'header', $key ) );
		$this->assertFalse( Frontend::valid_slot_key( $this->ad_id, 'footer', $key ), 'A key is for one placement.' );
		$this->assertFalse( Frontend::valid_slot_key( $this->ad_id + 1, 'header', $key ), 'A key is for one ad.' );
		$this->assertFalse( Frontend::valid_slot_key( $this->ad_id, 'header', substr( $key, 0, 15 ) . 'x' ) );
		$this->assertFalse( Frontend::valid_slot_key( $this->ad_id, 'header', array( $key ) ) );

		Frontend::rotate_slot_key_secret();
		$this->assertFalse( Frontend::valid_slot_key( $this->ad_id, 'header', $key ), 'Resetting the secret retires every printed key.' );
	}

	public function test_rendered_ad_carries_the_key_and_no_nonce(): void {
		update_post_meta( $this->ad_id, '_wbam_enabled', '1' );
		update_post_meta(
			$this->ad_id,
			'_wbam_ad_data',
			array(
				'type'    => 'rich-content',
				'content' => 'Counting probe',
			)
		);
		$html = \WBAM\Modules\Placements\Placement_Engine::get_instance()->render_ad(
			$this->ad_id,
			array(
				'placement'       => 'header',
				'allow_duplicate' => true,
				'skip_targeting'  => true,
			)
		);

		$this->assertStringContainsString( 'data-wbam-k="' . Frontend::slot_key( $this->ad_id, 'header' ) . '"', $html );
		$this->assertStringNotContainsString( 'nonce', $html );
		$this->assertStringNotContainsString( 'wbam_track=1', $html, 'No tracking pixel.' );
		$this->assertSame( 0, $this->rows(), 'Rendering counts nothing; the browser does, once the ad is seen.' );
	}

	public function test_endpoint_counts_valid_events_and_drops_forged_ones(): void {
		$events = array(
			$this->event(),
			$this->event( 'header', 'click' ),
			$this->event( 'footer', 'impression', Frontend::slot_key( $this->ad_id, 'header' ) ),
			$this->event( 'not-a-placement', 'impression', Frontend::slot_key( $this->ad_id, 'not-a-placement' ) ),
			$this->event( 'header', 'conversion' ),
			array(
				'ad'        => $this->ad_id,
				'placement' => 'header',
				'type'      => 'impression',
			),
		);

		$this->assertTrue( $this->post_viewed( 'endpoint-pv-01', $events ) );
		$this->assertSame( 1, $this->rows() );
		$this->assertSame( 1, $this->rows( 'click' ) );

		$this->assertTrue( $this->post_viewed( 'endpoint-pv-03', array( $this->event( 'block' ) ) ), 'The WB Ad block renders with placement "block".' );
		$this->assertSame( 2, $this->rows() );
	}

	public function test_endpoint_refuses_oversized_batches_and_bad_tokens(): void {
		$events = array_fill( 0, Frontend::MAX_EVENTS + 1, $this->event() );
		$this->assertFalse( $this->post_viewed( 'endpoint-pv-02', $events ), 'More than 20 events: refused whole.' );
		$this->assertFalse( $this->post_viewed( 'bad token!', array( $this->event() ) ) );
		$this->assertSame( 0, $this->rows() );
	}

	public function test_rest_track_requires_the_key_unless_a_headless_filter_allows_it(): void {
		$request = static function ( array $params ) {
			$req = new \WP_REST_Request( 'POST', '/wbam/v1/ads/track' );
			foreach ( $params as $key => $value ) {
				$req->set_param( $key, $value );
			}
			return rest_get_server()->dispatch( $req );
		};

		do_action( 'rest_api_init' );
		$base = array(
			'ad_id'      => $this->ad_id,
			'event_type' => 'impression',
			'placement'  => 'header',
		);

		$this->assertSame( 403, $request( $base )->get_status(), 'Keyless calls are refused.' );
		$this->assertSame( 403, $request( $base + array( 'k' => 'ffffffffffffffff' ) )->get_status(), 'A forged key is refused.' );
		$this->assertSame( 0, $this->rows() );

		$this->assertSame( 200, $request( $base + array( 'k' => Frontend::slot_key( $this->ad_id, 'header' ) ) )->get_status() );
		$this->assertSame( 1, $this->rows() );

		add_filter( 'wbam_allow_keyless_track', '__return_true' );
		$this->assertSame( 200, $request( $base )->get_status(), 'A 3.2.x site can re-allow keyless calls for a headless client.' );
		remove_filter( 'wbam_allow_keyless_track', '__return_true' );
	}

	public function test_amp_counts_through_the_same_endpoint_with_a_visibility_spec(): void {
		$markup = Frontend::amp_analytics( 'wbam-ad-1', $this->ad_id, 'header' );
		$this->assertStringContainsString( '<amp-analytics>', $markup );
		$this->assertStringContainsString( '"visiblePercentageMin":50', $markup );
		$this->assertStringContainsString( '"totalTimeMin":1000', $markup );
		$this->assertStringContainsString( 'action=wbam_viewed', $markup );
		$this->assertStringContainsString( rawurlencode( Frontend::slot_key( $this->ad_id, 'header' ) ), $markup );
	}

	public function test_undetected_amp_serves_house_ads_only(): void {
		update_post_meta( $this->ad_id, '_wbam_enabled', '1' );
		update_post_meta( $this->ad_id, '_wbam_placements', array( 'before_content' ) );
		update_post_meta( $this->ad_id, '_wbam_ad_data', array( 'type' => 'rich-content', 'content' => 'Paid' ) );
		$paid = function ( $tier, $ad_id ) {
			return $ad_id === $this->ad_id ? \WBAM\Modules\Placements\Placement_Engine::TIER_PAID : $tier;
		};
		add_filter( 'wbam_ad_delivery_tier', $paid, 10, 2 );
		// Pro serves a paid ad only with a running campaign; this test is about
		// the AMP gate alone.
		add_filter( 'wbam_should_display_ad', '__return_true', 999 );
		$engine = \WBAM\Modules\Placements\Placement_Engine::get_instance();
		wp_cache_delete( 'wbam_placement_ads_before_content', 'wbam' );

		$this->assertContains( $this->ad_id, $engine->get_ads_for_placement( 'before_content' ) );

		$unknown = static function () {
			return 'unknown';
		};
		add_filter( 'wbam_amp_state', $unknown );
		$this->assertNotContains( $this->ad_id, $engine->get_ads_for_placement( 'before_content' ), 'A paid ad is not served where views cannot be counted.' );
		remove_filter( 'wbam_amp_state', $unknown );
		remove_filter( 'wbam_ad_delivery_tier', $paid, 10 );
		remove_filter( 'wbam_should_display_ad', '__return_true', 999 );
	}

	public function test_expired_claims_are_pruned_without_cron(): void {
		global $wpdb;
		$wpdb->insert(
			$wpdb->prefix . 'wbam_rate_limits',
			array(
				'rate_key'   => 'wbam_pv_expired_probe',
				'rate_count' => 1,
				'expires'    => time() - 10,
			)
		);
		$this->assertGreaterThanOrEqual( 1, Frontend::prune_rate_limits() );
		$this->assertNull( $wpdb->get_var( "SELECT id FROM {$wpdb->prefix}wbam_rate_limits WHERE rate_key = 'wbam_pv_expired_probe'" ) );
	}

	public function test_counting_stalled_needs_a_day_of_renders_without_a_count(): void {
		delete_option( Frontend::COUNTING_OPTION );
		$this->assertFalse( Frontend::counting_stalled() );

		update_option(
			Frontend::COUNTING_OPTION,
			array(
				'rendered' => time() - 60,
				'counted'  => 0,
				'since'    => time() - 2 * DAY_IN_SECONDS,
			)
		);
		$this->assertTrue( Frontend::counting_stalled(), 'Ads rendered for two days, nothing counted.' );

		update_option(
			Frontend::COUNTING_OPTION,
			array(
				'rendered' => time() - 60,
				'counted'  => 0,
				'since'    => time() - HOUR_IN_SECONDS,
			)
		);
		$this->assertFalse( Frontend::counting_stalled(), 'Just updated: give it a day.' );

		$this->view( 'stall-check-01' );
		$this->assertFalse( Frontend::counting_stalled() );
		delete_option( Frontend::COUNTING_OPTION );
	}
}
