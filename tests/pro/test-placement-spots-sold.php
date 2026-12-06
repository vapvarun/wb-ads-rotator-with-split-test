<?php
/**
 * Placement Inventory says what is sold in each spot (card 10579127599):
 * paid orders now and in the next 7 days, whether a house ad is behind it,
 * the views a day still owed; and "What is stopping sales" names a sold
 * spot with no house ad, which goes blank when its orders end.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM\Tests\Helpers\Factory;
use WBAM_Pro\Core\Sales_Blockers;
use WBAM_Pro\Modules\Analytics\Inventory_Dashboard;

class Test_Placement_Spots_Sold extends Pro_Test_Case {

	/** @var int */
	private $advertiser_id;

	public function set_up(): void {
		parent::set_up();
		global $wpdb;
		Factory::reset_page_ads();
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_campaigns" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			$wpdb->prefix . 'wbam_advertisers',
			array(
				'user_id' => (int) self::factory()->user->create(),
				'status'  => 'active',
			)
		);
		$this->advertiser_id = (int) $wpdb->insert_id;
		Sales_Blockers::reset();
	}

	private function ad( string $placement, bool $paid ): int {
		$ad_id = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish' ) );
		update_post_meta( $ad_id, '_wbam_enabled', '1' );
		update_post_meta( $ad_id, '_wbam_ad_data', array( 'type' => 'code', 'code' => '<span>Ad</span>' ) );
		update_post_meta( $ad_id, '_wbam_placements', array( $placement ) );
		if ( $paid ) {
			update_post_meta( $ad_id, '_wbam_advertiser_id', $this->advertiser_id );
		}
		return $ad_id;
	}

	private function order( int $ad_id, array $row ): void {
		global $wpdb;
		$wpdb->insert(
			$wpdb->prefix . 'wbam_campaigns',
			array_merge(
				array(
					'advertiser_id' => $this->advertiser_id,
					'ad_id'         => $ad_id,
					'name'          => 'Spot',
					'status'        => 'active',
					'pricing_model' => 'flat',
				),
				$row
			)
		);
		update_post_meta( $ad_id, '_wbam_campaign_id', (int) $wpdb->insert_id );
	}

	public function test_orders_now_and_in_seven_days_and_views_owed_per_day(): void {
		$day = static function ( $days ) {
			return gmdate( 'Y-m-d H:i:s', time() + (int) round( $days * DAY_IN_SECONDS ) );
		};
		$this->order( $this->ad( 'header', true ), array( 'start_date' => $day( -1 ), 'end_date' => $day( 9 ), 'impressions_limit' => 1000, 'impressions' => 100 ) );
		$this->order( $this->ad( 'header', true ), array( 'start_date' => $day( 3 ), 'end_date' => $day( 30 ) ) );
		$this->order( $this->ad( 'header', true ), array( 'start_date' => $day( 20 ), 'end_date' => $day( 40 ) ) );
		$this->order( $this->ad( 'header', true ), array( 'status' => 'completed' ) );
		$this->order( $this->ad( 'header', true ), array( 'end_date' => $day( -2 ) ) );

		$sold = Inventory_Dashboard::sold_by_placement();

		$this->assertSame( 1, $sold['header']['now'], 'Running now; a completed or past order is not sold.' );
		$this->assertSame( 1, $sold['header']['soon'], 'Starts within 7 days; one starting in 20 days is not counted yet.' );
		$this->assertEqualsWithDelta( 100.0, $sold['header']['views_per_day'], 1.0, '900 views owed over 9 days.' );
		$this->assertArrayNotHasKey( 'sidebar', $sold );
	}

	public function test_a_sold_spot_without_a_house_ad_is_a_sales_blocker(): void {
		$this->order( $this->ad( 'header', true ), array() );
		$this->ad( 'sidebar', false );

		$this->assertFalse( Inventory_Dashboard::has_house_ad( 'header' ), 'A paid ad is not a fallback.' );
		$this->assertTrue( Inventory_Dashboard::has_house_ad( 'sidebar' ) );

		$row = wp_list_filter( Sales_Blockers::collect(), array( 'id' => 'sold-placement-no-house-ad' ) );
		$this->assertCount( 1, $row );
		$this->assertStringContainsString( wbam_pro_get_placement_label( 'header' ) . ' has no house ad', current( $row )['message'] );

		// A house ad behind it clears the row.
		$this->ad( 'header', false );
		Sales_Blockers::reset();
		$this->assertTrue( Inventory_Dashboard::has_house_ad( 'header' ) );
		$this->assertSame( array(), wp_list_filter( Sales_Blockers::collect(), array( 'id' => 'sold-placement-no-house-ad' ) ) );
	}

	public function test_approve_confirm_warns_the_owner_only_when_the_spot_is_oversold(): void {
		( new \ReflectionProperty( Inventory_Dashboard::class, 'load' ) )->setValue( null, null );
		$soon = gmdate( 'Y-m-d H:i:s', time() + 9 * DAY_IN_SECONDS );
		// 900 views still owed over 9 days in the header, and it served none.
		$this->order( $this->ad( 'header', true ), array( 'start_date' => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ), 'end_date' => $soon, 'impressions_limit' => 1000, 'impressions' => 100 ) );
		// The sidebar sells no views a day, so it is not oversold.
		$this->order( $this->ad( 'sidebar', true ), array( 'end_date' => $soon ) );

		$manager = \WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager::get_instance();
		$header  = new \WBAM_Pro\Modules\AdSubmissions\Ad_Submission( (object) array( 'ad_id' => $this->ad( 'header', true ) ) );
		$sidebar = new \WBAM_Pro\Modules\AdSubmissions\Ad_Submission( (object) array( 'ad_id' => $this->ad( 'sidebar', true ) ) );

		$confirm = $manager->approve_confirm( $header, false );
		$this->assertStringContainsString( wbam_pro_get_placement_label( 'header' ) . ': 100 views a day already sold, 0 a day served; this order shares the spot in rotation.', $confirm );
		$this->assertStringStartsWith( 'Approve "', $confirm, 'The money sentence still leads.' );

		$this->assertSame( '', $manager->approve_oversold_note( $sidebar ), 'No warning when the spot is not oversold.' );
		$this->assertStringNotContainsString( 'shares the spot', $manager->approve_confirm( $sidebar, false ) );
	}
}
