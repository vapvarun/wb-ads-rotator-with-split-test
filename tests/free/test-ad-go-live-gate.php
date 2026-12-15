<?php
/**
 * An ad the wbam_ad_can_enable gate blocks never serves, and a deleted ad
 * leaves no serving events behind.
 *
 * Regression guard for Basecamp cards 10610411866 (a blocked ad could win
 * rotation and blank the slot, or be switched on through REST) and
 * 10610264520 (deleting an ad left its start/end events scheduled).
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Core\Ad_Serving;
use WBAM\Modules\Placements\Placement_Engine;

/**
 * @group free
 */
class Test_Ad_Go_Live_Gate extends \WP_UnitTestCase {

	/**
	 * Ads the test gate blocks.
	 *
	 * @var int[]
	 */
	private array $blocked = array();

	public function set_up(): void {
		parent::set_up();
		$engine = Placement_Engine::get_instance();
		( new \ReflectionProperty( $engine, 'rendered_ad_ids' ) )->setValue( $engine, array() );
		add_filter( 'wbam_ad_can_enable', array( $this, 'gate' ), 10, 2 );
	}

	public function tear_down(): void {
		remove_filter( 'wbam_ad_can_enable', array( $this, 'gate' ), 10 );
		parent::tear_down();
	}

	/**
	 * Test gate: blocks the ads listed in $blocked.
	 *
	 * @param bool $can   Whether the ad may go live.
	 * @param int  $ad_id Ad ID.
	 * @return bool
	 */
	public function gate( $can, $ad_id ) {
		return $can && ! in_array( (int) $ad_id, $this->blocked, true );
	}

	private function make_ad( string $title ): int {
		$ad_id = (int) self::factory()->post->create(
			array(
				'post_type'   => 'wbam-ad',
				'post_status' => 'publish',
				'post_title'  => $title,
			)
		);
		update_post_meta( $ad_id, '_wbam_enabled', '1' );
		update_post_meta(
			$ad_id,
			'_wbam_ad_data',
			array(
				'type' => 'code',
				'code' => '<span class="gate-guard">' . $title . '</span>',
			)
		);
		return $ad_id;
	}

	public function test_blocked_ad_renders_nothing_and_loses_rotation(): void {
		$healthy         = $this->make_ad( 'Healthy' );
		$blocked         = $this->make_ad( 'Blocked' );
		$this->blocked[] = $blocked;
		$engine          = Placement_Engine::get_instance();

		$this->assertTrue( Ad_Serving::can_go_live( $healthy ) );
		$this->assertFalse( Ad_Serving::can_go_live( $blocked ) );
		$this->assertTrue( $engine->ad_is_renderable( $healthy ), 'An enabled healthy ad stays in rotation.' );
		$this->assertFalse( $engine->ad_is_renderable( $blocked ), 'A blocked ad must not win rotation and then render nothing.' );
		$this->assertSame( '', trim( (string) $engine->render_ad( $blocked, array( 'explicit' => true, 'skip_targeting' => true ) ) ), 'A blocked ad never renders, even placed by id.' );
	}

	public function test_rest_enable_refuses_a_blocked_ad(): void {
		$ad_id           = $this->make_ad( 'Refused' );
		$this->blocked[] = $ad_id;
		update_post_meta( $ad_id, '_wbam_enabled', '0' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$request = new \WP_REST_Request( 'POST', '/wbam/v1/ads/' . $ad_id );
		$request->set_param( 'enabled', true );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 409, $response->get_status(), 'Switching on a blocked ad is refused.' );
		$this->assertSame( '0', (string) get_post_meta( $ad_id, '_wbam_enabled', true ) );
	}

	public function test_deleting_an_ad_clears_its_serving_events(): void {
		$ad_id = $this->make_ad( 'Scheduled' );
		foreach ( Ad_Serving::EDGES as $edge ) {
			Ad_Serving::schedule_edge( $ad_id, $edge, time() + DAY_IN_SECONDS );
			$this->assertNotFalse( wp_next_scheduled( Ad_Serving::EDGE_HOOK, array( $ad_id, $edge ) ), "Fixture: the $edge event is scheduled." );
		}

		wp_trash_post( $ad_id );
		$this->assertNotFalse( wp_next_scheduled( Ad_Serving::EDGE_HOOK, array( $ad_id, 'end' ) ), 'The Trash keeps the events, so Restore needs nothing rebuilt.' );

		wp_delete_post( $ad_id, true );
		foreach ( Ad_Serving::EDGES as $edge ) {
			$this->assertFalse( wp_next_scheduled( Ad_Serving::EDGE_HOOK, array( $ad_id, $edge ) ), "Deleting the ad clears its $edge event." );
		}
	}
}
