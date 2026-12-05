<?php
/**
 * A package held for an ad waiting for review is held, not spent
 * (card 10578496089).
 *
 * The flat package is charged at submit and given back if the ad is not
 * approved. Spent used to subtract only campaign budgets, so the owner's
 * advertiser view and list counted the hold as spent.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Core\Revenue_Ledger;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;

class Test_Review_Holds extends Pro_Test_Case {

	private object $advertiser;

	private int $user_id;

	public function set_up(): void {
		parent::set_up();

		$this->user_id    = (int) self::factory()->user->create();
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $this->user_id );

		Credits_Bridge::topup( $this->advertiser->id, 500, 'Grant' );
		// Approved earlier: spent.
		Credits_Bridge::charge( $this->advertiser->id, 100, 21, 'Package A', false, Revenue_Ledger::SOURCE_AD_PACKAGE );
		$this->submission( 21, 'approved' );
		// Waiting for review: held.
		Credits_Bridge::charge( $this->advertiser->id, 49, 22, 'Held for review: Spring sale', false, Revenue_Ledger::SOURCE_AD_PACKAGE );
		$this->submission( 22, 'pending' );
	}

	private function submission( int $ad_id, string $status ): int {
		global $wpdb;
		$wpdb->insert(
			$wpdb->prefix . 'wbam_ad_submissions',
			array(
				'advertiser_id' => (int) $this->advertiser->id,
				'ad_id'         => $ad_id,
				'status'        => $status,
			)
		);
		return (int) $wpdb->insert_id;
	}

	private function set_status( int $ad_id, string $status ): void {
		global $wpdb;
		$wpdb->update( $wpdb->prefix . 'wbam_ad_submissions', array( 'status' => $status ), array( 'ad_id' => $ad_id ) );
	}

	public function test_pending_hold_is_held_not_spent(): void {
		$this->assertSame( array( (int) $this->advertiser->id => 49.0 ), Revenue_Ledger::review_holds( array( $this->advertiser->id ) ) );
		$this->assertSame( 49.0, Credits_Bridge::get_held_for_review( $this->advertiser->id ) );
		$this->assertSame( 100.0, (float) Credits_Bridge::get_total_spent( $this->advertiser->id ) );

		$wallet = Credits_Bridge::wallet_totals( array( $this->user_id ) )[ $this->user_id ];
		$this->assertSame( 100.0, $wallet['spent'] );
		$this->assertSame( 49.0, $wallet['held_for_review'] );
		$this->assertSame( 351.0, $wallet['balance'] );
	}

	public function test_changes_requested_still_holds(): void {
		$this->set_status( 22, 'changes_requested' );
		$this->assertSame( 49.0, Credits_Bridge::get_held_for_review( $this->advertiser->id ) );
	}

	public function test_reject_releases_and_spent_is_unchanged(): void {
		Credits_Bridge::credit( $this->advertiser->id, 49, 22, 'Released: Spring sale not approved', Revenue_Ledger::SOURCE_AD_PACKAGE );
		$this->set_status( 22, 'rejected' );

		$this->assertSame( array(), Revenue_Ledger::review_holds( array( $this->advertiser->id ) ) );
		$this->assertSame( 0.0, Credits_Bridge::get_held_for_review( $this->advertiser->id ) );
		$this->assertSame( 100.0, (float) Credits_Bridge::get_total_spent( $this->advertiser->id ) );
		$this->assertSame( 400.0, (float) Credits_Bridge::get_balance( $this->advertiser->id ) );
	}

	public function test_approve_turns_the_hold_into_spent(): void {
		$this->set_status( 22, 'approved' );

		$this->assertSame( 0.0, Credits_Bridge::get_held_for_review( $this->advertiser->id ) );
		$this->assertSame( 149.0, (float) Credits_Bridge::get_total_spent( $this->advertiser->id ) );
	}

	public function test_another_advertisers_hold_never_mixes(): void {
		$other = Advertiser_Manager::get_instance()->get_or_create( (int) self::factory()->user->create() );

		$holds = Revenue_Ledger::review_holds( array( $this->advertiser->id, $other->id ) );
		$this->assertSame( array( (int) $this->advertiser->id => 49.0 ), $holds );
		$this->assertSame( 0.0, Credits_Bridge::get_held_for_review( $other->id ) );
	}
}
