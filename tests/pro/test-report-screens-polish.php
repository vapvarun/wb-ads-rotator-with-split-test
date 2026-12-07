<?php
/**
 * Report screens polish (card 10578792825, B4 B5 B6 B7): each test fails on
 * the code before the fix.
 *
 * - Link Analytics: the Clicks card and the top-links table counted every
 *   click ever (the click_count column) while the chart showed the selected
 *   days, so "2,862 clicks" sat over a chart of about 5.
 * - Reviews: created_at was inserted with a %d format, so every review was
 *   stored with a zero date and the Date column was empty.
 * - Revenue: Top advertisers ranked only money paid in during the period, so
 *   an advertiser who paid from an earlier balance was missing.
 * - Link Health: the score mixed in redirects and response time and counted
 *   a site that refused our robot (403/405) as broken.
 * - KPI tiles: seven tiles drew 3 + 3 + 1.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Admin\Report_Shell;
use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Core\Revenue_Ledger;
use WBAM_Pro\Core\Revenue_Query;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Links\Link_Health_Checker;
use WBAM_Pro\Modules\Links\Links_Pro_Module;
use WBAM_Pro\Modules\Reviews\Review_Manager;

/**
 * @group pro
 */
class Test_Report_Screens_Polish extends Pro_Test_Case {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		unset( $_GET['range'] );
		wp_cache_delete( 'health_stats', 'wbam_pro_link_health' );
		parent::tear_down();
	}

	public function test_link_analytics_counts_only_the_selected_days(): void {
		global $wpdb;
		$links = \WBAM\Modules\Links\Link_Manager::get_instance();
		$id    = $links->create(
			array(
				'name'            => 'Period link',
				'destination_url' => 'https://example.com/period',
				'link_type'       => 'affiliate',
				'status'          => 'active',
			)
		);
		$this->assertIsInt( $id );
		// All time: 50 clicks on the link's own counter, one old click row and one today.
		$wpdb->update( $wpdb->prefix . 'wbam_links', array( 'click_count' => 50 ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert( $wpdb->prefix . 'wbam_link_clicks', array( 'link_id' => $id, 'clicked_at' => gmdate( 'Y-m-d H:i:s', strtotime( '-60 days' ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert( $wpdb->prefix . 'wbam_link_clicks', array( 'link_id' => $id, 'clicked_at' => gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$range  = Report_Shell::range( array( 'range' => '7d' ) );
		$report = $links->get_click_report( $range['start'], $range['end'] );
		$this->assertSame( 1, $report['total'], 'Only the click inside the 7 days.' );
		$this->assertSame( 1, (int) $report['top'][0]->clicks );

		$_GET['range'] = '7d';
		ob_start();
		Links_Pro_Module::get_instance()->render_analytics_page();
		$html = (string) ob_get_clean();

		$this->assertMatchesRegularExpression( '#Clicks\s*</p>\s*<p class="wbam-report-kpi__value">\s*<span aria-hidden="true">1</span>#', $html, 'The Clicks card counts the selected days, not 50.' );
		$this->assertStringNotContainsString( 'wbam_get_analytics_data', $html );
	}

	public function test_a_new_review_keeps_its_date(): void {
		$seller     = Advertiser_Manager::get_instance()->get_or_create( (int) self::factory()->user->create() );
		$reviewer   = (int) self::factory()->user->create();
		$review_id  = Review_Manager::get_instance()->create(
			array(
				'advertiser_id'    => $seller->id,
				'reviewer_user_id' => $reviewer,
				'rating'           => 5,
				'title'            => 'Great',
			)
		);
		$this->assertIsInt( $review_id );

		global $wpdb;
		$created = $wpdb->get_var( $wpdb->prepare( "SELECT created_at FROM {$wpdb->prefix}wbam_reviews WHERE id = %d", $review_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$this->assertNotSame( '0000-00-00 00:00:00', $created );
		$this->assertLessThan( 60, abs( time() - strtotime( $created . ' UTC' ) ), 'Stored as the UTC moment it was written.' );
	}

	public function test_top_advertisers_include_one_who_paid_from_an_earlier_balance(): void {
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . $wpdb->prefix . 'wbam_revenue' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- test isolation.

		$user       = (int) self::factory()->user->create();
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );
		\Wbcom\Credits\Credits::topup( 'wbam-pro', $user, 100000, 'seed' );
		// The money came in ten days ago; today they only pay from that balance.
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}wbam_revenue SET created_at = %s", gmdate( 'Y-m-d H:i:s', strtotime( '-10 days' ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		wp_cache_set_last_changed( 'wbam_pro_revenue' );
		$this->assertNotWPError( Credits_Bridge::charge( $advertiser->id, 29.99, 1, 'package', false, Revenue_Ledger::SOURCE_AD_PACKAGE ) );

		$today = current_time( 'Y-m-d' );
		$rows  = Revenue_Query::top_advertisers( $today, $today );
		$this->assertCount( 1, $rows, 'Paying from a balance makes them a paying advertiser.' );
		$this->assertSame( (int) $advertiser->id, $rows[0]['advertiser_id'] );
		$this->assertSame( 0.0, $rows[0]['net'] );
		$this->assertSame( 29.99, $rows[0]['used'] );
	}

	public function test_health_score_is_the_share_of_links_not_broken(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'wbam_link_health';
		$wpdb->query( "DELETE FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = array(
			array( 404, 1 ), // Broken.
			array( 403, 1 ), // The site refused our robot: Blocked.
			array( 405, 1 ), // Blocked.
			array( 200, 0 ),
		);
		foreach ( $rows as $i => $row ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$table,
				array(
					'url'         => 'https://example.com/h' . $i,
					'url_hash'    => md5( 'h' . $i ),
					'status_code' => $row[0],
					'is_broken'   => $row[1],
				)
			);
		}
		wp_cache_delete( 'health_stats', 'wbam_pro_link_health' );

		$checker = Link_Health_Checker::get_instance();
		$counts  = $checker->get_view_counts();
		$this->assertSame( 1, $counts['broken'], '403 and 405 are not broken.' );
		$this->assertSame( 2, $counts['blocked'] );
		$stats = $checker->get_statistics();
		$this->assertSame( 75, $stats['health_score'], '1 broken of 4 checked is 75%.' );
		$this->assertSame( 1, $stats['broken_count'] );
		$this->assertSame( 'The site blocked our check (it may still work)', Link_Health_Checker::describe( 403, 'Forbidden' ) );
	}

	public function test_seven_kpi_tiles_never_leave_one_alone(): void {
		ob_start();
		Report_Shell::kpis( array_fill( 0, 7, array( 'label' => 'Tile', 'value' => 1 ) ) );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'wbam-report-kpis--4', $html, '7 tiles go 4 + 3, not 3 + 3 + 1.' );
	}
}
