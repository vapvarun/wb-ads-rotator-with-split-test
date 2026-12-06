<?php
/**
 * Date filters pick site days, and stored moments are UTC
 * (docs/standards/dates.md): a "From/To" day is the site day's UTC bounds,
 * not that date read as UTC. Kolkata (+05:30) puts 19:00 UTC on the next day.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Modules\Links\Link_Manager;
use WP_UnitTestCase;

class Test_Site_Day_Date_Filters extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'Asia/Kolkata' );
		update_option( 'gmt_offset', '' );
	}

	public function test_link_click_stats_count_the_site_day(): void {
		global $wpdb;
		$id = (int) Link_Manager::get_instance()->create(
			array(
				'name'            => 'Day filter link',
				'destination_url' => 'https://example.com/',
			)
		);
		// 27 Sep 00:30, then 28 Sep 00:30 and 01:30, in Kolkata.
		foreach ( array( '2026-09-26 19:00:00', '2026-09-27 19:00:00', '2026-09-27 20:00:00' ) as $i => $at ) {
			$wpdb->insert(
				$wpdb->prefix . 'wbam_link_clicks',
				array(
					'link_id'      => $id,
					'visitor_hash' => 'v' . $i,
					'clicked_at'   => $at,
				)
			);
		}

		$request = new \WP_REST_Request( 'GET', '/wbam/v1/links/' . $id . '/stats' );
		$request->set_url_params( array( 'id' => $id ) );
		$request->set_param( 'start_date', '2026-09-27' );
		$request->set_param( 'end_date', '2026-09-27' );
		$stats = ( new \WBAM\API\Links_API() )->get_link_stats( $request )->get_data();
		$this->assertSame( 1, $stats['total_clicks'], 'Only the click made on 27 Sep, site time.' );

		$ability = ( new \WBAM\Core\Abilities() )->execute_get_link_stats(
			array(
				'id'         => $id,
				'start_date' => '2026-09-27',
				'end_date'   => '2026-09-27',
			)
		);
		$this->assertSame( 1, $ability['total_clicks'] );
	}
}
