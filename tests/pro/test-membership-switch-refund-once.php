<?php
/**
 * A plan switch gives the unused part of the old plan back once, and never
 * more than was paid for it (QA security review, 3.2.0).
 *
 * Fails on the old code: switch_plan() refunded before ending the old row,
 * with an unconditional UPDATE, so a second switch racing the first refunded
 * the same plan again; and the refund was worked out from the plan's price
 * today, so a price rise or a plan taken while managed paid out money never
 * paid in.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Core\Revenue_Query;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Memberships\Membership_Manager;

/**
 * @group memberships
 * @group billing
 */
class Test_Membership_Switch_Refund_Once extends Pro_Test_Case {

	private int $advertiser_id;

	private Membership_Manager $m;

	public function set_up(): void {
		parent::set_up();
		if ( ! Credits_Bridge::is_enabled() ) {
			$this->markTestSkipped( 'Payments off.' );
		}
		$user = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$adv  = Advertiser_Manager::get_instance()->get_or_create( $user );
		Advertiser_Manager::get_instance()->update_status( (int) $adv->id, 'active' );
		$this->advertiser_id = (int) $adv->id;
		Credits_Bridge::topup( $this->advertiser_id, 100, 'test' );
		$this->m = Membership_Manager::get_instance();
	}

	private function plan( string $name, float $price ): int {
		return (int) $this->m->save_plan(
			array(
				'name'          => $name,
				'price'         => $price,
				'billing_cycle' => 'monthly',
				'status'        => 'active',
			)
		);
	}

	private function balance(): float {
		return (float) Credits_Bridge::get_balance( $this->advertiser_id );
	}

	/**
	 * Two switches racing: the second one starts (and has read the old plan)
	 * while the first is ending it. Simulated by running the second switch
	 * from inside the first, just before the first ends the old row.
	 */
	public function test_two_racing_switches_refund_once(): void {
		global $wpdb;

		$paid  = $this->plan( 'Paid', 30 );
		$free1 = $this->plan( 'Free one', 0 );
		$free2 = $this->plan( 'Free two', 0 );
		$this->assertIsInt( $this->m->subscribe( $this->advertiser_id, $paid ) );
		$this->assertSame( 70.0, $this->balance() );

		$subs  = $wpdb->prefix . 'wbam_subscriptions';
		$fired = false;
		$race  = function ( $query ) use ( &$fired, $subs, $free2 ) {
			if ( ! $fired && 0 === stripos( ltrim( $query ), 'UPDATE' ) && false !== strpos( $query, $subs ) && false !== strpos( $query, "'switched'" ) ) {
				$fired = true;
				$this->m->switch_plan( $this->advertiser_id, $free2 );
			}
			return $query;
		};
		add_filter( 'query', $race );
		$this->m->switch_plan( $this->advertiser_id, $free1 );
		remove_filter( 'query', $race );

		$this->assertTrue( $fired, 'The race ran.' );
		$this->assertSame( 100.0, $this->balance(), 'The 30 paid comes back once, not twice.' );
		$this->assertSame( array(), Revenue_Query::billing_mismatches() );
	}

	public function test_switching_twice_in_a_row_refunds_once(): void {
		$paid  = $this->plan( 'Paid', 30 );
		$free1 = $this->plan( 'Free one', 0 );
		$free2 = $this->plan( 'Free two', 0 );
		$this->m->subscribe( $this->advertiser_id, $paid );

		$this->assertIsInt( $this->m->switch_plan( $this->advertiser_id, $free1 ) );
		$this->assertIsInt( $this->m->switch_plan( $this->advertiser_id, $free2 ) );
		$this->assertSame( 100.0, $this->balance(), 'Leaving a free plan gives nothing back.' );
		$this->assertSame( array(), Revenue_Query::billing_mismatches() );
	}

	public function test_refund_never_exceeds_what_was_paid_after_a_price_rise(): void {
		$paid = $this->plan( 'Paid', 10 );
		$free = $this->plan( 'Free', 0 );
		$this->m->subscribe( $this->advertiser_id, $paid );
		$this->assertSame( 90.0, $this->balance() );

		$this->m->save_plan(
			array(
				'id'            => $paid,
				'name'          => 'Paid',
				'price'         => 50,
				'billing_cycle' => 'monthly',
				'status'        => 'active',
			)
		);
		$this->assertIsInt( $this->m->switch_plan( $this->advertiser_id, $free ) );
		$this->assertSame( 100.0, $this->balance(), 'The 10 paid comes back, not the new price of 50.' );
		$this->assertSame( array(), Revenue_Query::billing_mismatches() );
	}

	public function test_plan_taken_free_or_while_managed_refunds_nothing(): void {
		global $wpdb;

		$plan = $this->plan( 'Was free', 0 );
		$free = $this->plan( 'Free', 0 );
		$this->m->subscribe( $this->advertiser_id, $plan );
		$this->m->save_plan(
			array(
				'id'            => $plan,
				'name'          => 'Was free',
				'price'         => 40,
				'billing_cycle' => 'monthly',
				'status'        => 'active',
			)
		);
		$this->m->switch_plan( $this->advertiser_id, $free );
		$this->assertSame( 100.0, $this->balance(), 'A plan taken at 0 refunds 0 after a price rise.' );

		// Taken while managed (billed with the agreement), switched once self-serve.
		$managed = $this->plan( 'Managed plan', 25 );
		$table   = $wpdb->prefix . 'wbam_advertisers';
		$wpdb->update( $table, array( 'billing_mode' => 'managed' ), array( 'id' => $this->advertiser_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_flush();
		$this->assertIsInt( $this->m->subscribe( $this->advertiser_id, $managed ) );
		$this->assertSame( 100.0, $this->balance(), 'Managed: nothing taken.' );

		$wpdb->update( $table, array( 'billing_mode' => 'self_serve' ), array( 'id' => $this->advertiser_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_flush();
		$back = $this->plan( 'Free again', 0 );
		$this->assertIsInt( $this->m->switch_plan( $this->advertiser_id, $back ) );
		$this->assertSame( 100.0, $this->balance(), 'A plan never paid for refunds nothing.' );
		$this->assertSame( array(), Revenue_Query::billing_mismatches() );
	}
}
