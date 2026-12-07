<?php
/**
 * Held and Paid are counted and paged in SQL (card 10579111511, SDK 1.15.1).
 *
 * Whether a deduction reads Held depends on its order or submission now
 * (Ledger_Row::member_kind()). The Transactions screen and the member's
 * Balance tab used to read at most 500 held rows and filter them in PHP, so
 * past 500 the Held count stopped at 500, the pages after it were empty and
 * Paid counted the rest as paid. The held rows are now worked out from the
 * plugin's own tables and passed to the SDK as row ids.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Core\Revenue_Ledger;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Campaigns\Campaign_Manager;

class Test_Held_Paid_In_Sql extends Pro_Test_Case {

	private int $user;
	private int $advertiser;

	public function set_up(): void {
		parent::set_up();
		$this->user       = (int) self::factory()->user->create();
		$this->advertiser = (int) Advertiser_Manager::get_instance()->get_or_create( $this->user )->id;
		Credits_Bridge::topup( $this->advertiser, 100000, 'Funds' );
	}

	/**
	 * A package held for review on a new ad, its submission in this status.
	 */
	private function held_package( string $status, int $n ): int {
		global $wpdb;
		$ad = 900000 + $n;
		Credits_Bridge::charge( $this->advertiser, 1, $ad, Ad_Submission_Manager::held_note( "Ad {$n}" ), false, Revenue_Ledger::SOURCE_AD_PACKAGE );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'wbam_ad_submissions',
			array(
				'advertiser_id' => $this->advertiser,
				'ad_id'         => $ad,
				'status'        => $status,
			)
		);
		return $ad;
	}

	public function test_more_than_500_held_rows_are_all_counted_and_paged(): void {
		for ( $i = 1; $i <= 505; $i++ ) {
			$this->held_package( 'pending', $i );
		}
		$this->held_package( 'approved', 600 );
		Credits_Bridge::charge( $this->advertiser, 2, 0, 'Campaign: Spring', false, Revenue_Ledger::SOURCE_CAMPAIGN_SPEND );
		Credits_Bridge::adjust( $this->advertiser, -1, 'Owner fix' );

		$admin = Credits_Bridge::count_ledger_by_kind( array( 'user_id' => $this->user ) );
		$this->assertSame( 505, $admin['hold'], 'Every held row, not the first 500.' );
		$this->assertSame( 2, $admin['deduction'], 'Paid: the approved package and the campaign charge.' );
		$this->assertSame( 1, $admin['correction'] );

		$last = Credits_Bridge::query_ledger(
			array(
				'user_id' => $this->user,
				'kind'    => 'hold',
				'limit'   => 20,
				'offset'  => 500,
			)
		);
		$this->assertCount( 5, $last, 'The page past 500 still lists rows.' );

		$paid = Credits_Bridge::query_ledger(
			array(
				'user_id' => $this->user,
				'kind'    => 'deduction',
			)
		);
		$this->assertCount( 2, $paid );
		foreach ( $paid as $row ) {
			$this->assertSame( 'paid', ( new \WBAM_Pro\Core\Ledger_Row( $row ) )->member_kind() );
		}

		$member = Credits_Bridge::member_history( $this->advertiser );
		$this->assertSame( 505, $member['counts']['held'] );
		$this->assertSame( 2, $member['counts']['paid'] );
		$page = Credits_Bridge::member_history(
			$this->advertiser,
			array(
				'kind'   => 'held',
				'offset' => 500,
				'limit'  => 20,
			)
		);
		$this->assertSame( 505, $page['total'] );
		$this->assertCount( 5, $page['rows'] );
		foreach ( $page['rows'] as $row ) {
			$this->assertSame( 'held', $row->member_kind() );
		}
	}

	public function test_an_order_holds_until_it_runs_then_reads_paid(): void {
		global $wpdb;
		$campaign = Campaign_Manager::get_instance()->create(
			array(
				'advertiser_id' => $this->advertiser,
				'name'          => 'Order',
				'pricing_model' => 'flat',
				'budget'        => 0,
				'status'        => 'pending',
			)
		);
		$wpdb->update( $wpdb->prefix . 'wbam_campaigns', array( 'pricing_model' => 'flat', 'status' => 'pending' ), array( 'id' => (int) $campaign->id ) );
		Credits_Bridge::charge( $this->advertiser, 40, (int) $campaign->id, Campaign_Manager::held_note( 'Order' ), false, Revenue_Ledger::SOURCE_CAMPAIGN_RESERVE );

		$this->assertSame( 1, Credits_Bridge::member_history( $this->advertiser )['counts']['held'], 'Pending order: held.' );

		$wpdb->update( $wpdb->prefix . 'wbam_campaigns', array( 'status' => 'active', 'start_date' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ), array( 'id' => (int) $campaign->id ) );
		$this->assertSame( 1, Credits_Bridge::member_history( $this->advertiser )['counts']['held'], 'Approved, not started: held until start.' );

		$wpdb->update( $wpdb->prefix . 'wbam_campaigns', array( 'start_date' => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ), array( 'id' => (int) $campaign->id ) );
		$counts = Credits_Bridge::member_history( $this->advertiser )['counts'];
		$this->assertSame( 0, $counts['held'], 'Running one-time order: paid.' );
		$this->assertSame( 1, $counts['paid'] );
	}

	public function test_held_tab_is_empty_and_paid_is_everything_when_nothing_is_held(): void {
		Credits_Bridge::charge( $this->advertiser, 2, 0, 'Campaign: Spring', false, Revenue_Ledger::SOURCE_CAMPAIGN_SPEND );
		$this->assertSame( array(), Credits_Bridge::query_ledger( array( 'user_id' => $this->user, 'kind' => 'hold' ) ), 'No held rows means none listed, not every row.' );
		$this->assertCount( 1, Credits_Bridge::query_ledger( array( 'user_id' => $this->user, 'kind' => 'deduction' ) ) );
	}
}
