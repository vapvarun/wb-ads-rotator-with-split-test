<?php
/**
 * Saving a WordPress user profile never changes an advertiser's balance
 * (card 10578423139): cents were cut off and charges made while the page
 * was open were reversed.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Advertisers\User_Profile_Integration;

class Test_Profile_Save_Keeps_Balance extends Pro_Test_Case {

	public function test_profile_save_with_a_stale_balance_field_changes_nothing(): void {
		$admin = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );
		Credits_Bridge::topup( $advertiser->id, 12.75, 'test' );
		$before = Credits_Bridge::get_balance_minor( $advertiser->id );

		// What the old form posted: the balance as an integer.
		$_POST = array(
			'wbam_user_advertiser_nonce' => wp_create_nonce( 'wbam_save_user_advertiser' ),
			'wbam_balance'               => '12',
			'wbam_status'                => 'active',
			'wbam_is_advertiser'         => '1',
		);
		User_Profile_Integration::get_instance()->save_advertiser_fields( $user );
		$_POST = array();

		$this->assertSame( $before, Credits_Bridge::get_balance_minor( $advertiser->id ), 'Balance is changed only through Adjust balance.' );
	}

	public function test_the_profile_shows_the_exact_balance_read_only(): void {
		$admin = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );
		Credits_Bridge::topup( $advertiser->id, 12.75, 'test' );

		ob_start();
		User_Profile_Integration::get_instance()->render_advertiser_fields( get_userdata( $user ) );
		$html = (string) ob_get_clean();

		$this->assertStringNotContainsString( 'name="wbam_balance"', $html );
		$this->assertStringContainsString( wbam_format_price( 12.75 ), $html );
		$this->assertStringContainsString( 'action=adjust_balance&#038;advertiser_id=' . $advertiser->id, $html );
	}
}
