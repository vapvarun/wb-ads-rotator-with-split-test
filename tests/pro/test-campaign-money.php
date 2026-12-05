<?php
/**
 * Campaign money comes from the billing records, whatever moment the
 * charge happened at, and progress is delivery, never money (card B,
 * 10578257447, step 5).
 *
 * Before: a flat package's Spent read the campaign's spent column (0 for
 * flat, so "Flat fee" or the budget was shown) and its progress was
 * spent / budget ("Spent $49, Progress 0%"); 1 of 10,000 impressions read
 * "0%"; a package over its limit read "1513%".
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Core\Revenue_Ledger;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Campaigns\Campaign_Manager;

class Test_Campaign_Money extends Pro_Test_Case {

	private object $advertiser;

	private int $ad_id;

	public function set_up(): void {
		parent::set_up();

		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( (int) self::factory()->user->create() );
		Credits_Bridge::topup( $this->advertiser->id, 500, 'Grant' );
		$this->ad_id = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad' ) );
	}

	private function campaign( array $data ): object {
		global $wpdb;

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->prefix . 'wbam_campaigns',
			array_merge(
				array(
					'advertiser_id' => $this->advertiser->id,
					'ad_id'         => $this->ad_id,
					'name'          => 'Money probe',
					'status'        => 'active',
					'pricing_model' => 'flat',
					'budget'        => 49,
					'spent'         => 0,
				),
				$data
			)
		);

		return Campaign_Manager::get_instance()->get( (int) $wpdb->insert_id );
	}

	private function money( object $campaign ): array {
		return Campaign_Manager::get_instance()->money( array( $campaign ) )[ (int) $campaign->id ];
	}

	/** Flat package charged at approval: its price is spent; nothing is held. */
	public function test_flat_charged_at_approval_is_spent(): void {
		$campaign = $this->campaign( array() );
		Credits_Bridge::charge( $this->advertiser->id, 49, $this->ad_id, 'Package', false, Revenue_Ledger::SOURCE_AD_PACKAGE );

		$this->assertSame(
			array(
				'paid'     => 49.0,
				'spent'    => 49.0,
				'reserved' => 0.0,
				'model'    => 'flat',
			),
			$this->money( $campaign )
		);
	}

	/** Charged at submit and still waiting for review: held, not spent; released: nothing. */
	public function test_flat_held_at_submit_then_released(): void {
		$campaign = $this->campaign( array( 'status' => 'pending' ) );
		Credits_Bridge::charge( $this->advertiser->id, 49, $this->ad_id, 'Held for review: Probe', false, Revenue_Ledger::SOURCE_AD_PACKAGE );

		$money = $this->money( $campaign );
		$this->assertSame( array( 49.0, 0.0, 49.0 ), array( $money['paid'], $money['spent'], $money['reserved'] ) );

		Credits_Bridge::credit( $this->advertiser->id, 49, $this->ad_id, 'Released: Probe not approved', Revenue_Ledger::SOURCE_AD_PACKAGE );

		$money = $this->money( $campaign );
		$this->assertSame( array( 0.0, 0.0, 0.0 ), array( $money['paid'], $money['spent'], $money['reserved'] ) );
	}

	/** CPM in flight: delivery cost is spent, the rest of the charged budget is reserved; ended: what stayed charged. */
	public function test_cpm_in_flight_then_refunded(): void {
		$campaign = $this->campaign(
			array(
				'pricing_model' => 'cpm',
				'budget'        => 100,
				'spent'         => 30,
			)
		);
		Credits_Bridge::charge( $this->advertiser->id, 100, (int) $campaign->id, 'Reserve', false, Revenue_Ledger::SOURCE_CAMPAIGN_RESERVE );

		$money = $this->money( $campaign );
		$this->assertSame( array( 100.0, 30.0, 70.0 ), array( $money['paid'], $money['spent'], $money['reserved'] ) );
		$this->assertEquals( $money['reserved'], Credits_Bridge::get_reserved( $this->advertiser->id ), 'Same rule as the wallet reserve.' );

		Credits_Bridge::credit( $this->advertiser->id, 70, (int) $campaign->id, 'Unspent budget', Revenue_Ledger::SOURCE_CAMPAIGN_RESERVE );
		$campaign->status = 'completed';

		$money = $this->money( $campaign );
		$this->assertSame( array( 30.0, 30.0, 0.0 ), array( $money['paid'], $money['spent'], $money['reserved'] ) );
	}

	/** Another advertiser's charge on the same item id is not this campaign's money. */
	public function test_other_advertisers_charge_is_not_counted(): void {
		$campaign = $this->campaign( array() );
		$other    = Advertiser_Manager::get_instance()->get_or_create( (int) self::factory()->user->create() );
		Credits_Bridge::topup( $other->id, 100, 'Grant' );
		Credits_Bridge::charge( $other->id, 20, $this->ad_id, 'Someone else', false, Revenue_Ledger::SOURCE_AD_PACKAGE );

		$this->assertSame( 0.0, $this->money( $campaign )['spent'] );
	}

	/** One revenue read for a whole page: the query count does not grow with rows. */
	public function test_money_for_a_page_is_batched(): void {
		global $wpdb;

		$one  = array( $this->campaign( array() ) );
		$many = array();
		for ( $i = 0; $i < 20; $i++ ) {
			$many[] = $this->campaign( array( 'ad_id' => 0 ) );
		}

		$before = $wpdb->num_queries;
		Campaign_Manager::get_instance()->money( $one );
		$for_one = $wpdb->num_queries - $before;

		$before = $wpdb->num_queries;
		Campaign_Manager::get_instance()->money( $many );
		$this->assertSame( $for_one, $wpdb->num_queries - $before );
	}

	/** Flat progress is delivery: "<1%" for 1 of 10,000, capped and "(complete)" past the limit. */
	public function test_flat_progress_is_delivery(): void {
		$campaign = $this->campaign(
			array(
				'impressions'       => 1,
				'impressions_limit' => 10000,
			)
		);
		Credits_Bridge::charge( $this->advertiser->id, 49, $this->ad_id, 'Package', false, Revenue_Ledger::SOURCE_AD_PACKAGE );

		$progress = $campaign->progress();
		$this->assertSame( '<1%', $progress['label'] );
		$this->assertSame( 'Delivered 1 of 10,000 impressions', $progress['text'] );

		$campaign->impressions = 18707;
		$campaign->impressions_limit = 5000;
		$progress = $campaign->progress();
		$this->assertSame( 100.0, $progress['percent'] );
		$this->assertSame( 'Delivered 18,707 of 5,000 impressions (complete)', $progress['text'] );
	}

	/** A package with no impression limit runs by days. */
	public function test_flat_progress_without_limit_is_the_day(): void {
		$campaign = $this->campaign(
			array(
				'start_date' => gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ),
				'end_date'   => gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS + 30 * DAY_IN_SECONDS ),
			)
		);

		$this->assertSame( 'Day 1 of 30', $campaign->progress()['text'] );
	}

	/** The portal Overview live-ads row reads delivery from progress(), the same as My Ads (card 10578491753). */
	public function test_portal_overview_row(): void {
		Advertiser_Manager::get_instance()->update_status( $this->advertiser->id, 'active' );
		update_post_meta( $this->ad_id, '_wbam_advertiser_id', (int) $this->advertiser->id );
		wp_update_post(
			array(
				'ID'          => $this->ad_id,
				'post_status' => 'publish',
			)
		);
		$this->campaign(
			array(
				'impressions'       => 1,
				'impressions_limit' => 10000,
			)
		);
		Credits_Bridge::charge( $this->advertiser->id, 49, $this->ad_id, 'Package', false, Revenue_Ledger::SOURCE_AD_PACKAGE );
		$advertiser = Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id );

		ob_start();
		include WBAM_PRO_PATH . 'templates/portal/tabs/overview.php';
		$html = ob_get_clean();

		$this->assertStringContainsString( 'Your live ads', $html );
		$this->assertStringContainsString( 'Delivered 1 of 10,000 impressions', $html );
	}
}
