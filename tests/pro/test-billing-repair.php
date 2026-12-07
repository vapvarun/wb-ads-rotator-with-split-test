<?php
/**
 * Card 10579119704: the billing check compares every revenue row with its
 * own ledger row (top-ups, offline payments and adjustments too, not only
 * item-linked charges), and Repair rebuilds the flagged rows from the
 * ledger, owner only, once.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Core\Pro_Admin;
use WBAM_Pro\Core\Revenue_Ledger;
use WBAM_Pro\Core\Revenue_Query;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;

class Test_Billing_Repair extends Pro_Test_Case {

	private object $advertiser;
	private int $admin;

	public function set_up(): void {
		parent::set_up();

		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}wbam_revenue" );
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}wbam_credit_ledger" );
		// phpcs:enable
		delete_option( Revenue_Ledger::BACKFILL_OPTION );
		wp_cache_flush();

		$user             = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );
		$this->admin      = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
	}

	/**
	 * QA's case: revenue row says "offline payment $100 for advertiser A",
	 * but its ledger id now holds the admin's own adjustment.
	 */
	private function seed_stale_offline_payment(): int {
		global $wpdb;
		$ledger_id = (int) Credits_Bridge::adjust( $this->advertiser->id, 100, 'Bank transfer', Revenue_Ledger::SOURCE_OFFLINE_PAYMENT );
		$this->assertGreaterThan( 0, $ledger_id );
		// The ledger row is removed and its id reused by another account (a restore).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( $wpdb->prefix . 'wbam_credit_ledger', array( 'user_id' => $this->admin, 'amount' => 2500, 'note' => 'Admin balance adjustment' ), array( 'id' => $ledger_id ) );
		wp_cache_flush();
		return $ledger_id;
	}

	public function test_check_flags_a_non_item_row_that_points_at_another_account(): void {
		$ledger_id  = $this->seed_stale_offline_payment();
		$mismatches = Revenue_Query::billing_mismatches();

		$this->assertArrayHasKey( (int) $this->advertiser->id, $mismatches, 'The old check ignored rows without an item.' );
		$row = $mismatches[ (int) $this->advertiser->id ]['rows'][0];
		$this->assertSame( $ledger_id, $row['ledger_id'] );
		$this->assertSame( 'account', $row['problem'] );
		$this->assertSame( Revenue_Ledger::SOURCE_OFFLINE_PAYMENT, $row['source'] );
	}

	public function test_check_flags_a_row_with_no_ledger_row_and_a_wrong_kind(): void {
		global $wpdb;
		$topup = (int) Credits_Bridge::adjust( $this->advertiser->id, 30, 'Cash', Revenue_Ledger::SOURCE_OFFLINE_PAYMENT );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->insert( Revenue_Ledger::table_name(), array( 'ledger_id' => 99999, 'advertiser_id' => $this->advertiser->id, 'source' => 'topup', 'item_type' => '', 'item_id' => 0, 'amount' => 700, 'created_at' => gmdate( 'Y-m-d H:i:s' ) ) );
		$wpdb->update( Revenue_Ledger::table_name(), array( 'source' => Revenue_Ledger::SOURCE_TOPUP_REFUND ), array( 'ledger_id' => $topup ) );
		// phpcs:enable
		wp_cache_set_last_changed( Revenue_Ledger::CACHE_GROUP );

		$problems = wp_list_pluck( Revenue_Query::billing_mismatches()[ (int) $this->advertiser->id ]['rows'], 'problem', 'ledger_id' );
		$this->assertSame( 'kind', $problems[ $topup ], 'A refund booked against money coming in.' );
		$this->assertSame( 'missing', $problems[99999] );
	}

	public function test_matching_rows_of_every_kind_are_not_flagged(): void {
		Credits_Bridge::adjust( $this->advertiser->id, 100, 'Bank transfer', Revenue_Ledger::SOURCE_OFFLINE_PAYMENT );
		Credits_Bridge::adjust( $this->advertiser->id, 10, 'Gift', Revenue_Ledger::SOURCE_COMPLIMENTARY_CREDIT );
		Credits_Bridge::adjust( $this->advertiser->id, -5, 'Correction' );
		Credits_Bridge::charge( $this->advertiser->id, 20, 77, 'Package', false, Revenue_Ledger::SOURCE_AD_PACKAGE );
		Credits_Bridge::credit( $this->advertiser->id, 20, 77, 'Released', Revenue_Ledger::SOURCE_AD_PACKAGE );

		$this->assertSame( array(), Revenue_Query::stale_rows() );
		$this->assertSame( array(), Revenue_Query::billing_mismatches() );
	}

	public function test_repair_rebuilds_from_the_ledger_once_and_logs_it(): void {
		global $wpdb;
		$ledger_id = $this->seed_stale_offline_payment();
		// And an item-linked charge whose revenue row is gone.
		\Wbcom\Credits\Credits::topup( 'wbam-pro', (int) $this->advertiser->user_id, 10000, 'seed' );
		$ad     = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_author' => (int) $this->advertiser->user_id ) );
		$charge = (int) Credits_Bridge::charge( $this->advertiser->id, 49, $ad, 'Package', false, Revenue_Ledger::SOURCE_AD_PACKAGE );
		$wpdb->delete( Revenue_Ledger::table_name(), array( 'ledger_id' => $charge ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_set_last_changed( Revenue_Ledger::CACHE_GROUP );

		$fixed = Revenue_Ledger::repair_from_ledger( Revenue_Query::billing_mismatches() );

		$this->assertCount( 2, $fixed );
		$rebuilt = array_column( $fixed, null, 'ledger_id' );
		$this->assertSame( 10000, $rebuilt[ $ledger_id ]['from_amount'] );
		$this->assertSame( (int) $this->advertiser->id, $rebuilt[ $ledger_id ]['from_advertiser'] );
		$this->assertSame( 0, $rebuilt[ $ledger_id ]['to_advertiser'], 'The admin has no advertiser row.' );
		$this->assertSame( Revenue_Ledger::SOURCE_UNCLASSIFIED, $rebuilt[ $ledger_id ]['source'], 'Another account\'s grant is never booked as cash received.' );
		$this->assertSame( -2500, $rebuilt[ $ledger_id ]['to_amount'] );
		$this->assertSame( Revenue_Ledger::SOURCE_AD_PACKAGE, $rebuilt[ $charge ]['source'] );
		$this->assertSame( 4900, $rebuilt[ $charge ]['to_amount'] );

		$this->assertSame( array(), Revenue_Query::billing_mismatches(), 'Repair leaves nothing flagged.' );
		$this->assertSame( array(), Revenue_Ledger::repair_from_ledger( Revenue_Query::billing_mismatches() ), 'A second run changes nothing.' );

		// The line the notice and the Audit Log show names the row and the amounts.
		$line = Pro_Admin::billing_fix_line( $rebuilt[ $ledger_id ] );
		$this->assertStringContainsString( '#' . $ledger_id, $line );
		$this->assertStringContainsString( '100.00', $line );
		// Named, not "advertiser #7" (card 10579119704, QA on :8907).
		$this->assertStringContainsString( Revenue_Query::advertiser_name( (int) $this->advertiser->id ), $line );
		$this->assertStringNotContainsString( 'advertiser #', $line );
		$this->assertSame( 'no advertiser', Revenue_Query::advertiser_name( 0 ) );
	}

	/**
	 * QA's :8905 case: an order charged under an advertiser row later
	 * deleted, for a user who is an advertiser again. The sum check flagged
	 * the new advertiser, but Repair changed nothing; now the row is moved.
	 */
	public function test_repair_moves_a_deleted_advertisers_row_to_the_users_advertiser_now(): void {
		global $wpdb;
		\Wbcom\Credits\Credits::topup( 'wbam-pro', (int) $this->advertiser->user_id, 10000, 'seed' );
		$ad     = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_author' => (int) $this->advertiser->user_id ) );
		$charge = (int) Credits_Bridge::charge( $this->advertiser->id, 29.99, $ad, 'Package', false, Revenue_Ledger::SOURCE_AD_PACKAGE );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->update( Revenue_Ledger::table_name(), array( 'advertiser_id' => 999 ), array( 'ledger_id' => $charge ) );
		// phpcs:enable
		wp_cache_set_last_changed( Revenue_Ledger::CACHE_GROUP );

		$this->assertSame( 'moved', Revenue_Query::billing_mismatches()[999]['rows'][0]['problem'] ?? '', 'Old code skipped a deleted advertiser\'s row, so Repair had nothing to do.' );
		$fixed = Revenue_Ledger::repair_from_ledger( Revenue_Query::billing_mismatches() );
		$this->assertSame( (int) $this->advertiser->id, $fixed[0]['to_advertiser'] );
		$this->assertSame( Revenue_Ledger::SOURCE_AD_PACKAGE, $fixed[0]['source'], 'The same account keeps its source.' );
		$this->assertSame( array(), Revenue_Query::billing_mismatches() );
	}

	public function test_repair_handler_is_owner_only(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->expectException( \WPDieException::class );
		( new Pro_Admin() )->handle_repair_billing();
	}
}
