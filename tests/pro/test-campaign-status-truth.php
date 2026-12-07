<?php
/**
 * Campaign status reads true whether or not WP-Cron runs.
 *
 * Regression guard for card 10578412372: campaigns read "Live" after their
 * end date or impression limit because only a cron job changed the stored
 * status, and nothing told the owner the jobs were not running.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Cron_Manager;
use WBAM_Pro\Core\Sales_Blockers;
use WBAM_Pro\Core\Status_Labels;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Campaigns\Campaign;
use WBAM_Pro\Modules\Campaigns\Campaign_Manager;

class Test_Campaign_Status_Truth extends Pro_Test_Case {

	private function row( array $fields ): object {
		return (object) array_merge(
			array(
				'status'            => 'active',
				'start_date'        => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
				'end_date'          => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
				'impressions'       => 0,
				'impressions_limit' => 0,
				'clicks'            => 0,
				'clicks_limit'      => 0,
				'budget'            => 0,
				'spent'             => 0,
			),
			$fields
		);
	}

	public function test_labels_say_why_a_campaign_stopped(): void {
		$this->assertSame( 'Live', Status_Labels::campaign( $this->row( array() ) )['label'], 'Negative case: a running campaign is Live.' );
		$this->assertSame( 'Ended: date passed', Status_Labels::campaign( $this->row( array( 'end_date' => '2020-01-01 00:00:00' ) ) )['label'] );
		$this->assertSame( 'Ended: views delivered', Status_Labels::campaign( $this->row( array( 'impressions' => 10, 'impressions_limit' => 10 ) ) )['label'] );
		$this->assertSame( 'Ended: clicks delivered', Status_Labels::campaign( $this->row( array( 'clicks' => 5, 'clicks_limit' => 5 ) ) )['label'] );
		$this->assertSame( 'Ended: budget spent', Status_Labels::campaign( $this->row( array( 'pricing_model' => 'cpc', 'budget' => 50, 'spent' => 50 ) ) )['label'] );
		// A paid flat package (spent = budget from day one) is payment, not a spent budget (card 10578838872).
		$this->assertSame( 'Live', Status_Labels::campaign( $this->row( array( 'pricing_model' => 'flat', 'budget' => 50, 'spent' => 50 ) ) )['label'] );
		$this->assertStringStartsWith( 'Scheduled (starts', Status_Labels::campaign( $this->row( array( 'start_date' => gmdate( 'Y-m-d H:i:s', time() + 3 * DAY_IN_SECONDS ) ) ) )['label'] );
		$this->assertSame( 'Paused', Status_Labels::campaign( $this->row( array( 'status' => 'paused' ) ) )['label'] );

		// A list column shows the word alone and the date or reason under it (card 10579104206).
		$sched = Status_Labels::campaign( $this->row( array( 'start_date' => gmdate( 'Y-m-d H:i:s', time() + 3 * DAY_IN_SECONDS ) ) ) );
		$this->assertSame( 'Scheduled', $sched['badge'] );
		$this->assertStringStartsWith( 'Starts ', $sched['reason'] );
		$views = Status_Labels::campaign( $this->row( array( 'impressions' => 10, 'impressions_limit' => 10 ) ) );
		$this->assertSame( array( 'Ended', 'Views delivered' ), array( $views['badge'], $views['reason'] ) );
		$this->assertSame( '', Status_Labels::campaign( $this->row( array() ) )['reason'], 'Negative case: Live has no reason line.' );
	}

	public function test_serving_and_labels_share_one_rule(): void {
		$this->assertSame( 'impressions', Campaign::stop_reason( $this->row( array( 'impressions' => 3, 'impressions_limit' => 3 ) ) ) );
		$this->assertSame( '', Campaign::stop_reason( $this->row( array() ) ) );
	}

	public function test_catch_up_closes_an_ended_flat_campaign_when_cron_is_overdue(): void {
		$user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );
		$manager    = Campaign_Manager::get_instance();
		$campaign   = $manager->create(
			array(
				'advertiser_id' => $advertiser->id,
				'name'          => 'Ended flat',
				'pricing_model' => 'flat',
				'budget'        => 0,
				'status'        => 'draft',
			)
		);
		global $wpdb;
		$wpdb->update( $wpdb->prefix . 'wbam_campaigns', array( 'status' => 'active', 'end_date' => '2020-01-01 00:00:00' ), array( 'id' => $campaign->id ) ); // phpcs:ignore

		wp_clear_scheduled_hook( 'wbam_check_campaign_budgets' );
		wp_schedule_event( time() - 2 * DAY_IN_SECONDS, 'hourly', 'wbam_check_campaign_budgets' );
		delete_transient( 'wbam_pro_campaign_catch_up' );
		$this->assertTrue( Cron_Manager::is_overdue( 'wbam_check_campaign_budgets' ), 'Fixture: the status job is overdue.' );

		$manager->catch_up();

		$this->assertSame( 'expired', $manager->get( $campaign->id )->status, 'The stored status catches up on the first owner page load.' );
		wp_clear_scheduled_hook( 'wbam_check_campaign_budgets' );
	}

	public function test_owner_is_told_when_scheduled_tasks_do_not_run(): void {
		wp_clear_scheduled_hook( 'wbam_expire_classifieds' );
		wp_schedule_event( time() - 3 * DAY_IN_SECONDS, 'hourly', 'wbam_expire_classifieds' );
		Sales_Blockers::reset();
		$this->assertContains( 'cron-not-running', wp_list_pluck( Sales_Blockers::collect(), 'id' ) );
		wp_clear_scheduled_hook( 'wbam_expire_classifieds' );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'wbam_expire_classifieds' );
		Sales_Blockers::reset();
	}
}
