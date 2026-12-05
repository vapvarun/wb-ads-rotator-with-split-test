<?php
/**
 * A selling site with sign-up closed tells the owner; the advertiser pitch
 * says how the site really charges (card 10578380225).
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Sales_Blockers;

class Test_Signup_Pitch_Honest extends Pro_Test_Case {

	public function test_owner_is_told_when_signup_is_closed(): void {
		update_option( 'users_can_register', 0 );
		Sales_Blockers::reset();
		$ids = wp_list_pluck( Sales_Blockers::collect(), 'id' );
		if ( wbam_can( 'allow_advertiser_self_register' ) ) {
			$this->assertContains( 'signup-closed', $ids );
		}
		update_option( 'users_can_register', 1 );
		Sales_Blockers::reset();
		$this->assertNotContains( 'signup-closed', wp_list_pluck( Sales_Blockers::collect(), 'id' ), 'Negative case: open sign-up, no row.' );
		Sales_Blockers::reset();
	}

	public function test_no_pay_only_for_results_promise(): void {
		$src = (string) file_get_contents( WBAM_PRO_PATH . 'includes/Modules/Advertisers/class-advertiser-shortcodes.php' );
		$this->assertStringNotContainsString( 'Pay only for results', $src );
		$this->assertStringNotContainsString( 'precision targeting', $src );
	}
}
