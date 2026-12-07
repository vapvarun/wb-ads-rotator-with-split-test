<?php
/**
 * Matrix B2 (owner default 2026-12-06): a managed advertiser is billed with
 * its agreement, like a house account. Nothing is taken from a Balance, a
 * plan switch gives nothing back, and the Membership tab shows no price.
 *
 * Fails on the old code: subscribing debited the plan price from the
 * Balance and the tab showed "$19.00 a month" and "Ads are paid from your
 * Balance".
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Core\Revenue_Ledger;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Advertisers\Advertiser_Shortcodes;
use WBAM_Pro\Modules\Memberships\Membership_Manager;

class Test_Managed_Billed_Offline extends Pro_Test_Case {

	private object $advertiser;

	public function set_up(): void {
		parent::set_up();
		if ( ! Credits_Bridge::is_enabled() ) {
			$this->markTestSkipped( 'Payments off.' );
		}
		global $wpdb;
		$user = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$adv  = Advertiser_Manager::get_instance()->get_or_create( $user );
		Advertiser_Manager::get_instance()->update_status( (int) $adv->id, 'active' );
		Credits_Bridge::topup( (int) $adv->id, 100, 'test' );
		$wpdb->update( $wpdb->prefix . 'wbam_advertisers', array( 'billing_mode' => 'managed' ), array( 'id' => (int) $adv->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->advertiser = Advertiser_Manager::get_instance()->get( (int) $adv->id );
		wp_set_current_user( $user );
	}

	public function test_nothing_is_taken_from_a_managed_balance(): void {
		$this->assertTrue( Credits_Bridge::is_billed_offline( (int) $this->advertiser->id ) );
		$this->assertSame( 0, Credits_Bridge::charge( (int) $this->advertiser->id, 25, 1, 'Package purchase: Gold', false, Revenue_Ledger::SOURCE_AD_PACKAGE ) );
		$this->assertSame( 100.0, (float) Credits_Bridge::get_balance( (int) $this->advertiser->id ) );
	}

	public function test_plans_are_billed_with_the_agreement(): void {
		$m = Membership_Manager::get_instance();
		$a = (int) $m->save_plan( array( 'name' => 'Plan A', 'price' => 19, 'billing_cycle' => 'monthly', 'status' => 'active' ) );
		$b = (int) $m->save_plan( array( 'name' => 'Plan B', 'price' => 9, 'billing_cycle' => 'monthly', 'status' => 'active' ) );

		$this->assertIsInt( $m->subscribe( (int) $this->advertiser->id, $a ) );
		$this->assertIsInt( $m->subscribe( (int) $this->advertiser->id, $b ) );
		$this->assertSame( 100.0, (float) Credits_Bridge::get_balance( (int) $this->advertiser->id ), 'No charge and no refund.' );
		$this->assertSame( 0, $m->plan_payments( (int) $this->advertiser->id )['total'] );

		$shortcodes = new Advertiser_Shortcodes();
		$render     = new \ReflectionMethod( $shortcodes, 'render_tab_membership' );
		ob_start();
		$render->invoke( $shortcodes, $this->advertiser );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Billed with your agreement', $html );
		$this->assertStringNotContainsString( '$19.00', $html );
		$this->assertStringNotContainsString( 'paid from your Balance', $html );
		$this->assertStringNotContainsString( 'data-balance-after', $html );
	}
}
