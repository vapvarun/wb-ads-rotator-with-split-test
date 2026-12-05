<?php
/**
 * Admin side of the money journey (card 10578838917, QA matrix 2026-12-06).
 *
 * Each case fails on the old code:
 * - C20: an inactive plan could not be activated again.
 * - C7: the Add new advertiser search offered users who already are advertisers.
 * - D17: the top menu carried no total of its sub-items' waiting counts.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Memberships\Membership_Manager;

class Test_Admin_Money_Journey extends Pro_Test_Case {

	public function test_an_inactive_plan_can_be_activated_again(): void {
		$m    = Membership_Manager::get_instance();
		$plan = (int) $m->save_plan( array( 'name' => 'Reactivate me', 'price' => 5, 'billing_cycle' => 'monthly', 'status' => 'active' ) );
		$this->assertTrue( $m->delete_plan( $plan ) );
		$this->assertSame( 'inactive', $m->get_plan( $plan )->status );
		$this->assertTrue( $m->set_plan_status( $plan, 'active' ) );
		$this->assertSame( 'active', $m->get_plan( $plan )->status );
	}

	public function test_user_search_leaves_out_existing_advertisers(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$advertiser = (int) self::factory()->user->create();
		Advertiser_Manager::get_instance()->get_or_create( $advertiser );

		$request = new \WP_REST_Request( 'GET', '/wp/v2/users' );
		$request->set_param( 'wbam_not_advertiser', 1 );
		$args = apply_filters( 'rest_user_query', array(), $request );
		$this->assertContains( $advertiser, $args['exclude'] );

		$plain = apply_filters( 'rest_user_query', array(), new \WP_REST_Request( 'GET', '/wp/v2/users' ) );
		$this->assertArrayNotHasKey( 'exclude', $plain, 'Other user searches are untouched.' );
	}

	public function test_top_menu_shows_the_total_of_its_badges(): void {
		global $menu, $submenu;
		$parent         = 'edit.php?post_type=wbam-ad';
		$saved          = array( $menu, $submenu );
		$menu           = array( 26 => array( 'WB Ad Manager', 'edit_posts', $parent ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$submenu        = array( // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			$parent => array(
				array( 'Submissions <span class="awaiting-mod">3</span>', 'manage_options', 'wbam-submissions' ),
				array( 'Partnerships <span class="awaiting-mod count-2"><span class="pending-count">2</span></span>', 'manage_options', 'wbam-partnerships' ),
				array( 'Settings', 'manage_options', 'wbam-settings' ),
			),
		);
		( new \WBAM_Pro\Core\Pro_Admin() )->add_menu_total_badge();
		$label = $menu[26][0];
		list( $menu, $submenu ) = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$this->assertStringContainsString( '<span class="pending-count">5</span>', $label );
	}
}
