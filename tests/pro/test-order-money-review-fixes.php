<?php
/**
 * Order money (review of 3.2.0, card 10579111511): money an order holds
 * cannot be orphaned by a terms change, comes back once when two requests
 * end the order together, and the refund rules hold for each order shape.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM\Tests\Helpers\Factory;
use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Campaigns\Campaign_Manager;
use WBAM_Pro\Core\Revenue_Query;

class Test_Order_Money_Review_Fixes extends Pro_Test_Case {

	/** @var int Advertiser row ID. */
	private int $advertiser_id = 0;

	public function set_up(): void {
		parent::set_up();
		$user = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		Factory::topup_user( $user, 10000 ); // 100.00.
		$this->advertiser_id = (int) Advertiser_Manager::get_instance()->get_or_create( $user )->id;
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	private function balance(): float {
		return round( (float) Credits_Bridge::get_balance( $this->advertiser_id ), 2 );
	}

	/** A per-view order holding its 10.00 budget, paused. */
	private function held_cpm_order(): int {
		$manager  = Campaign_Manager::get_instance();
		$campaign = $manager->create(
			array(
				'advertiser_id'  => $this->advertiser_id,
				'name'           => 'Held order',
				'pricing_model'  => 'cpm',
				'price_per_unit' => 5,
				'budget'         => 10,
				'status'         => 'draft',
			)
		);
		$this->assertNotWPError( $campaign );
		$this->assertTrue( $manager->activate( $campaign->id ) );
		$this->assertTrue( $manager->pause( $campaign->id ) );
		$this->assertSame( 90.0, $this->balance() );
		return (int) $campaign->id;
	}

	public function test_budget_or_pricing_cannot_change_while_the_order_holds_money(): void {
		$id      = $this->held_cpm_order();
		$manager = Campaign_Manager::get_instance();

		foreach ( array( array( 'budget' => 0 ), array( 'budget' => 25 ), array( 'pricing_model' => 'flat' ) ) as $change ) {
			$result = $manager->update( $id, $change );
			$this->assertWPError( $result, wp_json_encode( $change ) );
			$this->assertSame( 'wbam_campaign_money_held', $result->get_error_code() );
		}
		$campaign = $manager->get( $id );
		$this->assertSame( 10.0, (float) $campaign->budget );
		$this->assertSame( 'cpm', $campaign->pricing_model );

		// The admin form re-posts unchanged terms with every save.
		$this->assertNotWPError( $manager->update( $id, array( 'budget' => '10.00', 'pricing_model' => 'cpm', 'name' => 'Renamed' ) ) );

		// Ending it gives the full hold back.
		$this->assertTrue( $manager->cancel( $id ) );
		$this->assertSame( 100.0, $this->balance() );
		$this->assertSame( array(), Revenue_Query::billing_mismatches() );
	}

	public function test_an_order_holding_nothing_can_still_change_terms(): void {
		$manager  = Campaign_Manager::get_instance();
		$campaign = $manager->create(
			array(
				'advertiser_id'  => $this->advertiser_id,
				'name'           => 'Draft',
				'pricing_model'  => 'cpm',
				'price_per_unit' => 5,
				'budget'         => 10,
				'status'         => 'draft',
			)
		);
		$updated = $manager->update( $campaign->id, array( 'budget' => 20, 'pricing_model' => 'cpc' ) );
		$this->assertNotWPError( $updated );
		$this->assertSame( 20.0, (float) $updated->budget );
	}

	public function test_two_requests_ending_an_order_at_once_refund_once(): void {
		global $wpdb;
		$id      = $this->held_cpm_order();
		$manager = Campaign_Manager::get_instance();
		$table   = $wpdb->prefix . 'wbam_campaigns';

		// Request B reads the order; before it moves money, request A ends it.
		$read_by_b = false;
		$race      = function ( $query ) use ( &$read_by_b, &$race, $manager, $id, $table ) {
			if ( ! $read_by_b ) {
				$read_by_b = 0 === stripos( ltrim( $query ), 'SELECT' ) && false !== strpos( $query, $table );
				return $query;
			}
			remove_filter( 'query', $race );
			$this->assertTrue( $manager->cancel( $id ), 'Request A ends the order.' );
			return $query;
		};
		add_filter( 'query', $race );
		$second = $manager->cancel( $id );
		remove_filter( 'query', $race );

		$this->assertWPError( $second, 'Request B finds the order already ended.' );
		$this->assertSame( 100.0, $this->balance(), 'The 10.00 hold comes back once, not twice.' );
		$this->assertSame( array(), Revenue_Query::billing_mismatches() );
	}

	public function test_refund_rules_for_a_per_view_order(): void {
		global $wpdb;
		$id      = $this->held_cpm_order();
		$manager = Campaign_Manager::get_instance();

		// 2.00 delivered of the 10.00 held.
		$wpdb->update( $wpdb->prefix . 'wbam_campaigns', array( 'spent' => 2 ), array( 'id' => $id ) );
		$campaign = $manager->get( $id );
		$this->assertSame( 8.0, $manager->refundable_amount( $campaign ) );
		$this->assertSame( 8.0, Campaign_Manager::ending_refund( $campaign ) );

		// A budget raised without a charge never refunds more than was charged.
		$wpdb->update( $wpdb->prefix . 'wbam_campaigns', array( 'budget' => 1000 ), array( 'id' => $id ) );
		$campaign = $manager->get( $id );
		$this->assertSame( 8.0, $manager->refundable_amount( $campaign ) );
		$this->assertSame( 8.0, Campaign_Manager::ending_refund( $campaign ) );

		// Spent past what was charged: nothing back, never negative.
		$wpdb->update( $wpdb->prefix . 'wbam_campaigns', array( 'spent' => 12 ), array( 'id' => $id ) );
		$this->assertSame( 0.0, $manager->refundable_amount( $manager->get( $id ) ) );

		$wpdb->update( $wpdb->prefix . 'wbam_campaigns', array( 'spent' => 2 ), array( 'id' => $id ) );
		$this->assertTrue( $manager->cancel( $id ) );
		$this->assertSame( 98.0, $this->balance() );

		// Ended: nothing left to give back.
		$campaign = $manager->get( $id );
		$this->assertSame( 0.0, Campaign_Manager::ending_refund( $campaign ) );
		$this->assertSame( 0.0, $manager->refundable_amount( $campaign ) );
	}

	public function test_refund_rules_for_a_one_time_order(): void {
		global $wpdb;
		$manager  = Campaign_Manager::get_instance();
		$campaign = $manager->create(
			array(
				'advertiser_id' => $this->advertiser_id,
				'name'          => 'Package order',
				'pricing_model' => 'flat',
				'package_id'    => 999,
				'budget'        => 15,
				'status'        => 'pending',
			)
		);
		$this->assertNotWPError( $campaign );
		$this->assertSame( 15.0, $manager->hold_order( $campaign ) );
		$this->assertSame( 85.0, $this->balance() );

		// Waiting for review: all of it comes back.
		$this->assertSame( 15.0, Campaign_Manager::ending_refund( $manager->get( $campaign->id ) ) );

		// Running: paid, nothing comes back.
		$wpdb->update(
			$wpdb->prefix . 'wbam_campaigns',
			array(
				'status'     => 'active',
				'start_date' => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
			),
			array( 'id' => $campaign->id )
		);
		$this->assertSame( 0.0, Campaign_Manager::ending_refund( $manager->get( $campaign->id ) ) );

		// Active but not started yet: still held, all of it comes back.
		$wpdb->update( $wpdb->prefix . 'wbam_campaigns', array( 'start_date' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ), array( 'id' => $campaign->id ) );
		$this->assertSame( 15.0, Campaign_Manager::ending_refund( $manager->get( $campaign->id ) ) );
	}

	/** A one-time order of 15.00 that is live, with its start this many days away. */
	private function one_time_order( int $days ): int {
		global $wpdb;
		$manager  = Campaign_Manager::get_instance();
		$campaign = $manager->create(
			array(
				'advertiser_id' => $this->advertiser_id,
				'name'          => 'Package order',
				'pricing_model' => 'flat',
				'package_id'    => 999,
				'budget'        => 15,
				'status'        => 'pending',
			)
		);
		$this->assertSame( 15.0, $manager->hold_order( $campaign ) );
		$wpdb->update(
			$wpdb->prefix . 'wbam_campaigns',
			array(
				'status'     => 'active',
				'start_date' => gmdate( 'Y-m-d H:i:s', time() + $days * DAY_IN_SECONDS ),
			),
			array( 'id' => $campaign->id )
		);
		return (int) $campaign->id;
	}

	/** Paused before it starts, then ended any way: the full amount comes back, once. */
	public function test_an_order_paused_before_its_start_gives_its_money_back(): void {
		$manager = Campaign_Manager::get_instance();
		foreach ( array( 'cancel', 'delete', 'complete' ) as $end ) {
			$before = $this->balance();
			$id     = $this->one_time_order( 3 );
			$this->assertTrue( $manager->pause( $id ) );
			$this->assertSame( $before - 15, $this->balance(), 'Pausing moves nothing.' );
			$manager->$end( $id );
			$this->assertSame( $before, $this->balance(), $end );
			$manager->$end( $id );
			$this->assertSame( $before, $this->balance(), $end . ' twice' );
		}
	}

	/** It ran, so it is paid: pausing first does not bring the money back. */
	public function test_an_order_paused_after_its_start_gives_nothing_back(): void {
		$manager = Campaign_Manager::get_instance();
		$id      = $this->one_time_order( -1 );
		$this->assertTrue( $manager->pause( $id ) );
		$this->assertSame( 'paid', Campaign_Manager::order_money_states( array( $id ) )[ $id ] );
		$this->assertTrue( $manager->cancel( $id ) );
		$this->assertSame( 85.0, $this->balance() );
	}

	/** Pause and resume before the start: every reader still says held, and nothing moves. */
	public function test_an_order_paused_before_its_start_still_reads_as_held(): void {
		$manager = Campaign_Manager::get_instance();
		$id      = $this->one_time_order( 3 );
		$read    = function () use ( $manager, $id ): array {
			$campaign = $manager->get( $id );
			return array(
				$manager->money( array( $campaign ) )[ $id ]['reserved'],
				Campaign_Manager::flat_money_label( $campaign, 15 ),
				Campaign_Manager::order_money_states( array( $id ) )[ $id ],
				Credits_Bridge::get_held_until_start( $this->advertiser_id ),
				count( \WBAM_Pro\Core\Revenue_Ledger::held_charge_ids( array( $this->advertiser_id ) )['sure'] ),
				$this->balance(),
			);
		};
		$held = array( 15.0, 'Held', 'start', 15.0, 1, 85.0 );
		$this->assertSame( $held, $read() );
		$this->assertTrue( $manager->pause( $id ) );
		$this->assertSame( $held, $read(), 'paused' );
		$this->assertTrue( $manager->activate( $id ) );
		$this->assertSame( $held, $read(), 'resumed' );
	}

	/** The same for a package bought before orders held the money: it sits on the ad. */
	public function test_an_ad_package_paused_before_its_start_still_reads_as_held(): void {
		global $wpdb;
		$ad = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad' ) );
		$id = $this->one_time_order( 3 );
		$wpdb->update( $wpdb->prefix . 'wbam_campaigns', array( 'ad_id' => $ad, 'status' => 'paused' ), array( 'id' => $id ) );
		Credits_Bridge::charge( $this->advertiser_id, 20, $ad, 'Package', false, \WBAM_Pro\Core\Revenue_Ledger::SOURCE_AD_PACKAGE );
		$this->assertSame( array( $ad ), Campaign_Manager::ads_held_until_start( array( $ad ) ) );
		$this->assertSame( 35.0, Credits_Bridge::get_held_until_start( $this->advertiser_id ) );
		$this->assertCount( 2, \WBAM_Pro\Core\Revenue_Ledger::held_charge_ids( array( $this->advertiser_id ) )['sure'] );
	}

	/** While another request is taking an order's money, a second one waits and takes nothing. */
	public function test_two_requests_starting_an_order_at_once_hold_its_money_once(): void {
		$manager  = Campaign_Manager::get_instance();
		$campaign = $manager->create(
			array(
				'advertiser_id' => $this->advertiser_id,
				'name'          => 'Package order',
				'pricing_model' => 'flat',
				'package_id'    => 999,
				'budget'        => 15,
				'status'        => 'pending',
			)
		);
		// The other request is a second database connection that holds the order.
		$other = new \wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$lock  = 'wbam_order_hold_' . (int) $campaign->id;
		$this->assertSame( '1', $other->get_var( $other->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) );
		$no_wait = static fn( $query ) => str_replace( "'{$lock}', 10", "'{$lock}', 0", $query );
		add_filter( 'query', $no_wait );
		$second = $manager->hold_order( $campaign );
		$this->assertWPError( $second );
		$this->assertSame( 'wbam_order_busy', $second->get_error_code() );
		$this->assertSame( 100.0, $this->balance() );

		$other->get_var( $other->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		$this->assertSame( 15.0, $manager->hold_order( $campaign ) );
		$this->assertSame( 0.0, $manager->hold_order( $campaign ), 'Nothing is left to take.' );
		$this->assertSame( 85.0, $this->balance() );
		// And the lock is free again for the next request.
		$this->assertSame( '1', $other->get_var( $other->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) );
		remove_filter( 'query', $no_wait );
		$other->close();
	}

	/** An order in the shape 3.1.1 left: charged on its ad, approved, start this many days away. */
	private function old_order( int $days, string $status = 'active' ): array {
		global $wpdb;
		$ad = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish' ) );
		update_post_meta( $ad, '_wbam_advertiser_id', $this->advertiser_id );
		$wpdb->insert(
			$wpdb->prefix . 'wbam_campaigns',
			array(
				'advertiser_id' => $this->advertiser_id,
				'ad_id'         => $ad,
				'package_id'    => 999,
				'name'          => 'Old order',
				'status'        => $status,
				'pricing_model' => 'flat',
				'budget'        => 20,
				'start_date'    => gmdate( 'Y-m-d H:i:s', time() + $days * DAY_IN_SECONDS ),
				'end_date'      => gmdate( 'Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS ),
			)
		);
		$id = (int) $wpdb->insert_id;
		update_post_meta( $ad, '_wbam_campaign_id', $id );
		$wpdb->insert( $wpdb->prefix . 'wbam_ad_submissions', array( 'advertiser_id' => $this->advertiser_id, 'ad_id' => $ad, 'campaign_id' => $id, 'package_id' => 999, 'status' => 'approved', 'submitted_at' => gmdate( 'Y-m-d H:i:s' ) ) );
		Credits_Bridge::charge( $this->advertiser_id, 20, $ad, 'Package purchase', false, \WBAM_Pro\Core\Revenue_Ledger::SOURCE_AD_PACKAGE );
		return array( $id, $ad );
	}

	/** Bought before 3.2.0, not started: cancel, pause and cancel, or delete the ad gives it all back, once. */
	public function test_an_order_from_before_3_2_gives_back_what_its_ad_holds(): void {
		$manager = Campaign_Manager::get_instance();
		foreach ( array( 'cancel', 'pause and cancel', 'delete the ad' ) as $way ) {
			list( $id, $ad ) = $this->old_order( 7 );
			$this->assertSame( 80.0, $this->balance(), $way );
			if ( 'delete the ad' === $way ) {
				wp_delete_post( $ad, true );
			} else {
				if ( 'cancel' !== $way ) {
					$this->assertTrue( $manager->pause( $id ) );
				}
				$this->assertTrue( $manager->cancel( $id ) );
			}
			$this->assertSame( 'cancelled', $manager->get( $id )->status, $way );
			$this->assertSame( 100.0, $this->balance(), $way );
			$manager->cancel( $id );
			wp_delete_post( $ad, true );
			$this->assertSame( 100.0, $this->balance(), $way . ', then again' );
			$this->assertSame( array(), Revenue_Query::billing_mismatches(), $way );
		}
	}

	/** It ran, so it is paid: nothing comes back, whichever way it ends. */
	public function test_an_order_from_before_3_2_that_ran_gives_nothing_back(): void {
		list( $id )    = $this->old_order( -1 );
		list( , $ad ) = $this->old_order( -1 );
		$this->assertTrue( Campaign_Manager::get_instance()->cancel( $id ) );
		wp_delete_post( $ad, true );
		$this->assertSame( 60.0, $this->balance() );
	}

	/** A new order on an ad whose old order ran gives back its own money only. */
	public function test_a_new_order_does_not_give_back_what_an_old_one_spent_on_the_ad(): void {
		global $wpdb;
		list( $old, $ad ) = $this->old_order( -1, 'completed' );
		$new = $this->one_time_order( 3 );
		$this->assertSame( 65.0, $this->balance() );
		$wpdb->update( $wpdb->prefix . 'wbam_campaigns', array( 'ad_id' => $ad ), array( 'id' => $new ) );
		$this->assertTrue( Campaign_Manager::get_instance()->cancel( $new ) );
		$this->assertSame( 80.0, $this->balance() );
	}

	/** Minutes after an update from 3.1.1 the old charges are not recorded yet: money still comes back, a paid order is still kept. */
	public function test_an_order_is_safe_before_the_update_job_reaches_it(): void {
		global $wpdb;
		$manager = Campaign_Manager::get_instance();
		$ledger  = \WBAM_Pro\Core\Revenue_Ledger::class;
		$unread  = function () use ( $wpdb, $ledger ): void {
			$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_revenue" );
			update_option( $ledger::BACKFILL_OPTION, array( 'v' => 1, 'cursor' => 0, 'max_id' => (int) $wpdb->get_var( "SELECT MAX(id) FROM {$wpdb->prefix}wbam_credit_ledger" ) ) );
		};

		list( $id ) = $this->old_order( 7 );
		$unread();
		$this->assertTrue( Campaign_Manager::keeps_on_delete_map( array( $manager->get( $id ) ) )[ $id ], 'The dialog says the record stays.' );
		$unread();
		$this->assertTrue( $manager->delete( $id ) );
		$this->assertSame( 'cancelled', $manager->get( $id )->status );
		$this->assertSame( 100.0, $this->balance() );

		list( , $ad ) = $this->old_order( 7 );
		$unread();
		wp_delete_post( $ad, true );
		$this->assertSame( 100.0, $this->balance() );

		list( $ran ) = $this->old_order( -1 );
		$unread();
		$this->assertTrue( $manager->delete( $ran ) );
		$this->assertSame( 'cancelled', $manager->get( $ran )->status, 'Paid and running: kept.' );
		$this->assertSame( 80.0, $this->balance() );

		// A per-view order whose old hold is not recorded yet gives back its unused budget.
		$cpm = $this->old_order( -1 )[0];
		$wpdb->update( $wpdb->prefix . 'wbam_campaigns', array( 'pricing_model' => 'cpm', 'ad_id' => null, 'spent' => 5 ), array( 'id' => $cpm ) );
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}wbam_credit_ledger SET item_id = %d ORDER BY id DESC LIMIT 1", $cpm ) );
		$unread();
		$this->assertTrue( $manager->delete( $cpm ) );
		$this->assertSame( 75.0, $this->balance() );

		// The job then runs over the same rows and adds nothing twice.
		$ledger::run_backfill_batch();
		$this->assertFalse( get_option( $ledger::BACKFILL_OPTION ) );
		$this->assertSame( array(), Revenue_Query::billing_mismatches() );
		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) - COUNT( DISTINCT ledger_id ) FROM {$wpdb->prefix}wbam_revenue" ) );
	}
}
