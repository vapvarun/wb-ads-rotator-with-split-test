<?php
/**
 * A/B tests owner screens (card 10578521932, group G).
 *
 * - Goal Metric was a dead control (the winner is always picked on CTR) and
 *   the form only offered ctr/clicks/impressions, so saving a test stored
 *   as "conversion" silently rewrote it. The control is gone and saving
 *   keeps the stored goal (column and AB_Test::$goal stay).
 * - The Original / Variant pickers printed every published ad (15k ads =
 *   15k options per picker). They now search an admin-only, paged route.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\ABTesting\AB_Test;
use WBAM_Pro\Modules\ABTesting\AB_Test_Admin;

class Test_AB_Goal_And_Ad_Search extends Pro_Test_Case {

	public function tear_down(): void {
		$_POST    = array();
		$_REQUEST = array();
		parent::tear_down();
	}

	private function ad( string $title ): int {
		return (int) self::factory()->post->create(
			array(
				'post_type'   => 'wbam-ad',
				'post_status' => 'publish',
				'post_title'  => $title,
			)
		);
	}

	private function make_test( string $goal ): AB_Test {
		$test                 = new AB_Test();
		$test->name           = 'Goal test';
		$test->original_ad_id = $this->ad( 'Goal original' );
		$test->variant_ad_ids = array( $this->ad( 'Goal variant' ) );
		$test->goal           = $goal;
		$test->id             = (int) $test->save();
		$this->assertGreaterThan( 0, $test->id );
		return $test;
	}

	public function test_saving_the_form_keeps_a_stored_goal(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$test = $this->make_test( 'conversion' );

		// Exactly what the form posts now: no goal field.
		$_POST = array(
			'wbam_ab_test_nonce' => wp_create_nonce( 'wbam_save_ab_test' ),
			'test_id'            => $test->id,
			'test_name'          => 'Goal test renamed',
			'original_ad_id'     => $test->original_ad_id,
			'variant_ad_ids'     => $test->variant_ad_ids,
			'traffic_split'      => 50,
			'min_sample_size'    => 100,
			'confidence_level'   => 95,
			'save_test'          => '1',
		);
		add_filter(
			'wp_redirect',
			static function () {
				throw new \RuntimeException( 'redirected' );
			}
		);
		try {
			// Reflection so the same test runs against the old (private) handler.
			( new \ReflectionMethod( AB_Test_Admin::class, 'handle_form_submission' ) )->invoke( AB_Test_Admin::get_instance() );
		} catch ( \RuntimeException $e ) {
			unset( $e );
		}

		$saved = new AB_Test( $test->id );
		$this->assertSame( 'Goal test renamed', $saved->name, 'The save ran.' );
		$this->assertSame( 'conversion', $saved->goal, 'Saving must not rewrite the stored goal.' );
	}

	public function test_form_has_no_goal_control_and_prints_only_the_chosen_ads(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$test = $this->make_test( 'ctr' );
		$this->ad( 'Unrelated catalogue ad' );

		$method = new \ReflectionMethod( AB_Test_Admin::class, 'render_form' );
		ob_start();
		$method->invoke( AB_Test_Admin::get_instance(), $test->id );
		$html = (string) ob_get_clean();

		$this->assertStringNotContainsString( 'name="goal"', $html );
		$this->assertStringNotContainsString( 'Goal Metric', $html );
		$this->assertStringContainsString( 'Goal original (ID: ' . $test->original_ad_id . ')', $html );
		$this->assertStringNotContainsString( 'Unrelated catalogue ad', $html, 'Ads not in the test are found by search, never printed.' );
		$this->assertStringContainsString( 'role="combobox"', $html );
	}

	public function test_ad_search_route_is_admin_only(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$response = rest_do_request( new \WP_REST_Request( 'GET', '/wbam-pro/v1/admin/ab-tests/ads' ) );
		$this->assertSame( 403, $response->get_status() );

		wp_set_current_user( 0 );
		$response = rest_do_request( new \WP_REST_Request( 'GET', '/wbam-pro/v1/admin/ab-tests/ads' ) );
		$this->assertContains( $response->get_status(), array( 401, 403 ) );
	}

	public function test_ad_search_is_paged_and_finds_by_name_or_id(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$ids = array();
		for ( $i = 1; $i <= 25; $i++ ) {
			$ids[] = $this->ad( "Zebra promo {$i}" );
		}
		$this->ad( 'Other campaign' );

		$request = new \WP_REST_Request( 'GET', '/wbam-pro/v1/admin/ab-tests/ads' );
		$request->set_param( 'search', 'Zebra' );
		$request->set_param( 'per_page', 20 );
		$data = rest_do_request( $request )->get_data();
		$this->assertCount( 20, $data['items'] );
		$this->assertSame( 25, $data['total'] );
		$this->assertTrue( $data['has_more'] );

		$request->set_param( 'page', 2 );
		$data = rest_do_request( $request )->get_data();
		$this->assertCount( 5, $data['items'] );
		$this->assertFalse( $data['has_more'] );

		$request = new \WP_REST_Request( 'GET', '/wbam-pro/v1/admin/ab-tests/ads' );
		$request->set_param( 'search', (string) $ids[3] );
		$data = rest_do_request( $request )->get_data();
		$this->assertSame( array( $ids[3] ), wp_list_pluck( $data['items'], 'id' ) );

		$request->set_param( 'per_page', 500 );
		$this->assertSame( 400, rest_do_request( $request )->get_status(), 'A page is capped at 50.' );
	}
}
