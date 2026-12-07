<?php
/**
 * A campaign closes only when it has finished what it was bought for
 * (card 10578838872): a paid flat package (spent = budget from day one) and
 * a campaign that starts later stay live; a spent per-click budget, a
 * reached view limit and a passed end date close.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\Campaigns\Campaign_Manager;

/**
 * @group pro
 */
class Test_Campaign_Stop_Rule extends Pro_Test_Case {

	private function campaign( array $data ): int {
		global $wpdb;
		$advertiser = \WBAM_Pro\Modules\Advertisers\Advertiser_Manager::get_instance()->create( self::factory()->user->create(), array( 'status' => 'active' ) );
		$wpdb->insert(
			$wpdb->prefix . 'wbam_campaigns',
			array_merge(
				array(
					'advertiser_id'  => (int) $advertiser->id,
					'name'           => 'Stop rule probe',
					'pricing_model'  => 'flat',
					'budget'         => 29.99,
					'spent'          => 0,
					'price_per_unit' => 0,
					'status'         => 'active',
					'start_date'     => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
					'end_date'       => gmdate( 'Y-m-d H:i:s', time() + 6 * DAY_IN_SECONDS ),
				),
				$data
			)
		);
		$this->assertSame( '', $wpdb->last_error );
		return (int) $wpdb->insert_id;
	}

	private function status_after_sweep( int $id ): string {
		$manager = Campaign_Manager::get_instance();
		$manager->check_all_budgets();
		return (string) $manager->get( $id )->status;
	}

	public function test_a_paid_flat_package_keeps_running(): void {
		$id = $this->campaign( array( 'spent' => 29.99 ) );
		$this->assertTrue( Campaign_Manager::get_instance()->get( $id )->can_run(), 'A paid flat package serves.' );
		$this->assertSame( 'active', $this->status_after_sweep( $id ), 'Paid in full is payment, not a used-up budget.' );
	}

	public function test_a_campaign_that_starts_later_is_not_closed(): void {
		$id = $this->campaign(
			array(
				'spent'      => 29.99,
				'start_date' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
				'end_date'   => gmdate( 'Y-m-d H:i:s', time() + 8 * DAY_IN_SECONDS ),
			)
		);
		$this->assertFalse( Campaign_Manager::get_instance()->get( $id )->can_run(), 'It does not serve before its start.' );
		$this->assertSame( 'active', $this->status_after_sweep( $id ), 'Waiting to start is not finished.' );
	}

	public function test_finished_campaigns_still_close(): void {
		$spent_cpc = $this->campaign(
			array(
				'pricing_model'  => 'cpc',
				'price_per_unit' => 0.5,
				'budget'         => 10,
				'spent'          => 10,
			)
		);
		$ended     = $this->campaign( array( 'end_date' => gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) ) );
		$views     = $this->campaign(
			array(
				'impressions_limit' => 100,
				'impressions'       => 100,
			)
		);

		$this->assertNotSame( 'active', $this->status_after_sweep( $spent_cpc ), 'A spent per-click budget closes.' );
		$this->assertNotSame( 'active', $this->status_after_sweep( $ended ), 'A passed end date closes.' );
		$this->assertNotSame( 'active', $this->status_after_sweep( $views ), 'A reached view limit closes.' );
	}
}
