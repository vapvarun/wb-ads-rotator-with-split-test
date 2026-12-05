<?php
/**
 * Member Analytics tab (card 10578491753): the ad picker's suggestions
 * (REST /analytics/my-ads) list only the signed-in advertiser's own ads and
 * need an advertiser; the "Your ads" table searches, sorts by any column and
 * pages 20 at a time, with the state in its own prefixed args.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Advertisers\Advertiser_Shortcodes;
use WBAM_Pro\Modules\Analytics\Analytics_Scope;

class Test_Member_Analytics extends Pro_Test_Case {

	private object $advertiser;
	private object $other;
	private $analytics_was;

	public function set_up(): void {
		parent::set_up();
		// The tab renders only with analytics on; an earlier test may have turned it off.
		$this->analytics_was = \WBAM_Pro\Core\Settings_Helper::get( 'enable_analytics', null );
		\WBAM_Pro\Core\Settings_Helper::update( 'enable_analytics', true );
		$this->advertiser = $this->make_advertiser();
		$this->other      = $this->make_advertiser();
		wp_set_current_user( (int) $this->advertiser->user_id );
	}

	public function tear_down(): void {
		\WBAM_Pro\Core\Settings_Helper::update( 'enable_analytics', $this->analytics_was );
		unset( $_GET['tab'], $_GET['analytics_q'], $_GET['analytics_sort'], $_GET['analytics_order'], $_GET['analytics_page'], $_GET['ad'], $_GET['ad_q'] );
		parent::tear_down();
	}

	private function make_advertiser(): object {
		$user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );
		Advertiser_Manager::get_instance()->update_status( (int) $advertiser->id, 'active' );
		return Advertiser_Manager::get_instance()->get( (int) $advertiser->id );
	}

	private function ad( object $advertiser, string $title, string $status = 'publish' ): int {
		$id = (int) self::factory()->post->create(
			array(
				'post_type'   => 'wbam-ad',
				'post_status' => $status,
				'post_title'  => $title,
				'post_author' => (int) $advertiser->user_id,
			)
		);
		update_post_meta( $id, '_wbam_advertiser_id', (string) $advertiser->id );
		return $id;
	}

	private function rest( string $route, array $params = array() ): \WP_REST_Response {
		$request = new \WP_REST_Request( 'GET', '/wbam-pro/v1/' . $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_do_request( $request );
	}

	private function render(): string {
		$shortcodes = new Advertiser_Shortcodes();
		$render     = new \ReflectionMethod( $shortcodes, 'render_tab_analytics' );
		ob_start();
		$render->invoke( $shortcodes, $this->advertiser );
		return (string) ob_get_clean();
	}

	public function test_suggestions_are_own_ads_only_and_need_an_advertiser(): void {
		$this->ad( $this->advertiser, 'Spring sale' );
		$this->ad( $this->advertiser, 'Spring launch', 'draft' );
		$this->ad( $this->advertiser, 'Winter sale' );
		$this->ad( $this->other, 'Spring by someone else' );
		for ( $i = 1; $i <= 12; $i++ ) {
			$this->ad( $this->advertiser, 'Promo ' . $i );
		}

		$data = $this->rest( 'analytics/my-ads', array( 'q' => 'Spring' ) )->get_data();
		$this->assertSame( array( 'Spring launch', 'Spring sale' ), wp_list_pluck( $data, 'label' ), 'Own ads only, title order; never another advertiser\'s.' );

		$this->assertCount( 10, $this->rest( 'analytics/my-ads', array( 'q' => 'Promo' ) )->get_data(), 'At most 10 suggestions.' );

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->rest( 'analytics/my-ads', array( 'q' => 'Spring' ) )->get_status(), 'A member with no advertiser record gets nothing.' );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->rest( 'analytics/my-ads', array( 'q' => 'Spring' ) )->get_status() );
	}

	public function test_summary_counts_only_the_chosen_ads(): void {
		$ad   = $this->ad( $this->advertiser, 'Spring sale' );
		$data = $this->rest( 'analytics/summary', array( 'ad' => $ad ) )->get_data();
		$this->assertSame( 1, $data['ads'] );

		$theirs = $this->ad( $this->other, 'Theirs' );
		$data   = $this->rest( 'analytics/summary', array( 'ad' => $theirs ) )->get_data();
		$this->assertSame( 0, $data['ads'], 'Another advertiser\'s ad id reads as no ads.' );
	}

	public function test_member_ads_search_and_rows_sort_by_any_column(): void {
		$this->ad( $this->advertiser, 'Alpha' );
		$this->ad( $this->advertiser, 'Beta' );
		$this->ad( $this->advertiser, 'Gamma', 'trash' );
		$this->ad( $this->other, 'Alpha too' );

		$this->assertSame( array( 'Alpha', 'Beta' ), array_column( Analytics_Scope::member_ads( (int) $this->advertiser->id ), 'title' ) );
		$this->assertSame( array( 'Beta' ), array_column( Analytics_Scope::member_ads( (int) $this->advertiser->id, array( 'search' => 'bet' ) ), 'title' ) );

		$rows = array(
			array( 'ad_id' => 1, 'title' => 'B', 'impressions' => 10, 'clicks' => 5, 'ctr' => 50.0, 'spent' => 1.0 ),
			array( 'ad_id' => 2, 'title' => 'A', 'impressions' => 30, 'clicks' => 1, 'ctr' => 3.33, 'spent' => 9.0 ),
			array( 'ad_id' => 3, 'title' => 'C', 'impressions' => 20, 'clicks' => 3, 'ctr' => 15.0, 'spent' => 5.0 ),
		);
		$order = static function ( $sort, $dir ) use ( $rows ) {
			return array_column( Analytics_Scope::sort_ad_rows( $rows, $sort, $dir ), 'title' );
		};
		$this->assertSame( array( 'A', 'C', 'B' ), $order( 'impressions', 'desc' ) );
		$this->assertSame( array( 'B', 'C', 'A' ), $order( 'clicks', 'desc' ) );
		$this->assertSame( array( 'A', 'C', 'B' ), $order( 'ctr', 'asc' ) );
		$this->assertSame( array( 'B', 'C', 'A' ), $order( 'spent', 'asc' ) );
		$this->assertSame( array( 'A', 'B', 'C' ), $order( 'title', 'asc' ) );
		$this->assertSame( array( 'A', 'C', 'B' ), $order( 'nonsense', 'desc' ), 'An unknown column sorts by impressions.' );
	}

	public function test_your_ads_table_searches_and_pages_twenty(): void {
		for ( $i = 1; $i <= 22; $i++ ) {
			$this->ad( $this->advertiser, 'Promo ' . $i );
		}
		$this->ad( $this->advertiser, 'Spring sale' );
		$this->ad( $this->other, 'Spring by someone else' );

		$html = $this->render();
		$this->assertSame( 20, substr_count( $html, '<td class="wbam-num" data-label="Impressions">' ) );
		$this->assertStringContainsString( '1-20 of 23', $html );
		$this->assertStringContainsString( 'name="analytics_q"', $html );
		$this->assertSame( 'Earlier (placement not recorded)', \WBAM\Core\Analytics_Rollup::no_placement_label(), 'Never a version number.' );

		$_GET['analytics_q'] = 'Spring';
		$html                = $this->render();
		$this->assertSame( 1, substr_count( $html, '<td class="wbam-num" data-label="Impressions">' ) );
		$this->assertStringNotContainsString( 'someone else', $html );

		$_GET['analytics_q'] = 'zzzz';
		$html                = $this->render();
		$this->assertStringContainsString( 'No ads match &quot;zzzz&quot;', $html );
		$this->assertStringContainsString( 'Clear search', $html );
	}

	public function test_money_matches_balance_and_my_ads(): void {
		global $wpdb;
		Credits_Bridge::topup( $this->advertiser->id, 500, 'Bank transfer' );

		// A package charged against the ad itself.
		$package = $this->ad( $this->advertiser, 'Package ad' );
		Credits_Bridge::charge( $this->advertiser->id, 49.99, $package, 'Package purchase: Starter', false, \WBAM_Pro\Core\Revenue_Ledger::SOURCE_AD_PACKAGE );

		// A flat campaign, charged against the campaign, whose own ad is this one.
		$through = $this->ad( $this->advertiser, 'Campaign ad' );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->prefix . 'wbam_campaigns',
			array(
				'advertiser_id' => $this->advertiser->id,
				'ad_id'         => $through,
				'name'          => 'Professional',
				'status'        => 'active',
				'pricing_model' => 'flat',
				'budget'        => 152.49,
				'spent'         => 0,
				'start_date'    => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
				'end_date'      => gmdate( 'Y-m-d H:i:s', time() + 29 * DAY_IN_SECONDS ),
			)
		);
		$campaign = (int) $wpdb->insert_id;
		update_post_meta( $through, '_wbam_campaign_id', $campaign );
		Credits_Bridge::charge( $this->advertiser->id, 152.49, $campaign, 'Campaign: Professional', false, \WBAM_Pro\Core\Revenue_Ledger::SOURCE_CAMPAIGN_RESERVE );
		wp_cache_flush();

		$balance = Credits_Bridge::member_period_totals( (int) $this->advertiser->id, gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) )['spent'];
		$card    = $this->rest( 'analytics/summary', array( 'range' => 30 ) )->get_data()['spent'];
		$this->assertEqualsWithDelta( $balance, $card, 0.001, 'The Analytics Spent card is Balance\'s Spent for the same 30 days.' );
		$this->assertGreaterThan( 0, $card );

		$ads    = Analytics_Scope::member_ads( (int) $this->advertiser->id );
		$rows   = array_column( Analytics_Scope::member_ad_rows( $this->advertiser, $ads, gmdate( 'Y-m-d', time() - 30 * DAY_IN_SECONDS ), gmdate( 'Y-m-d' ) ), 'spent', 'ad_id' );
		$states = \WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager::get_instance()->ad_states( $this->advertiser, array( get_post( $package ), get_post( $through ) ) );
		$this->assertEqualsWithDelta( 49.99, $rows[ $package ], 0.001, 'A package charged to the ad shows on its row.' );
		$this->assertEqualsWithDelta( 152.49, $rows[ $through ], 0.001, 'A campaign charge shows on the campaign\'s ad.' );
		$this->assertStringContainsString( '152.49', $states[ $through ]['money'], 'The same figure My Ads shows.' );
		$this->assertSame( $states[ $through ]['spent'], $rows[ $through ] );
	}
}
