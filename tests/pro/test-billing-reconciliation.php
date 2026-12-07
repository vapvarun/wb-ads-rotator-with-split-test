<?php
/**
 * QA change 4 (card 10342761510): every Credits_Bridge charge and credit
 * writes its revenue row under the same per-user lock, and per advertiser
 * the item-linked ledger rows equal their revenue rows. A mismatch shows
 * in "What is stopping sales" and in Tools > Check billing records.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Core\Revenue_Ledger;
use WBAM_Pro\Core\Revenue_Query;
use WBAM_Pro\Core\Sales_Blockers;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;

class Test_Billing_Reconciliation extends Pro_Test_Case {

	private int $user;
	private object $advertiser;

	public function set_up(): void {
		parent::set_up();

		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}wbam_revenue" );
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}wbam_credit_ledger" );
		// phpcs:enable
		delete_option( Revenue_Ledger::BACKFILL_OPTION );
		wp_cache_flush();
		Sales_Blockers::reset();

		$this->user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $this->user );
		\Wbcom\Credits\Credits::topup( 'wbam-pro', $this->user, 100000, 'seed' );
	}

	private function blocker_ids(): array {
		Sales_Blockers::reset();
		return wp_list_pluck( Sales_Blockers::collect(), 'id' );
	}

	public function test_charges_and_refunds_reconcile_per_advertiser(): void {
		$this->assertNotWPError( Credits_Bridge::charge( $this->advertiser->id, 49.00, 77, 'Package', false, Revenue_Ledger::SOURCE_AD_PACKAGE ) );
		$this->assertNotWPError( Credits_Bridge::charge( $this->advertiser->id, 12.50, 78, 'Campaign', false, Revenue_Ledger::SOURCE_CAMPAIGN_RESERVE ) );
		$this->assertNotWPError( Credits_Bridge::credit( $this->advertiser->id, 5.25, 78, 'Unused budget', Revenue_Ledger::SOURCE_CAMPAIGN_RESERVE ) );

		$this->assertSame( array(), Revenue_Query::billing_mismatches(), 'sum(net charged) == ledger debits - refunds' );
		$this->assertNotContains( 'billing-records-disagree', $this->blocker_ids() );
	}

	public function test_a_missing_revenue_row_is_reported(): void {
		global $wpdb;
		$ledger_id = Credits_Bridge::charge( $this->advertiser->id, 49.00, 77, 'Package', false, Revenue_Ledger::SOURCE_AD_PACKAGE );
		$wpdb->delete( Revenue_Ledger::table_name(), array( 'ledger_id' => (int) $ledger_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_set_last_changed( Revenue_Ledger::CACHE_GROUP );

		$mismatches = Revenue_Query::billing_mismatches();
		$this->assertSame( array( (int) $this->advertiser->id ), array_keys( $mismatches ) );
		$this->assertSame( 4900, $mismatches[ (int) $this->advertiser->id ]['ledger'] );
		$this->assertSame( 0, $mismatches[ (int) $this->advertiser->id ]['revenue'] );
		$this->assertContains( 'billing-records-disagree', $this->blocker_ids() );
	}

	public function test_the_revenue_row_is_written_while_the_user_lock_is_held(): void {
		$held = null;
		$spy  = function ( $sql ) use ( &$held ) {
			if ( null === $held && false !== strpos( $sql, 'wbam_revenue' ) && 0 === stripos( ltrim( $sql ), 'INSERT' ) ) {
				$held = \Wbcom\Credits\Ledger::in_user_lock( 'wbam', $this->user );
			}
			return $sql;
		};
		add_filter( 'query', $spy );
		Credits_Bridge::charge( $this->advertiser->id, 3.00, 79, 'Lock probe', false, Revenue_Ledger::SOURCE_AD_PACKAGE );
		Credits_Bridge::credit( $this->advertiser->id, 1.00, 79, 'Lock probe refund', Revenue_Ledger::SOURCE_AD_PACKAGE );
		remove_filter( 'query', $spy );

		$this->assertTrue( $held, 'The revenue row is inserted inside the same lock as the ledger row.' );
	}
}
