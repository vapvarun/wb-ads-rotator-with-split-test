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
}
