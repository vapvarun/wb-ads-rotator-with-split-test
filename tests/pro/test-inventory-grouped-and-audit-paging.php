<?php
/**
 * Group F (card 10578521932): the inventory overview reads every placement
 * and ad in one grouped query with the same numbers the old per-placement
 * reads gave, and the Impression Audit pages its rows while its totals
 * cover the whole filter (the CSV), not the rows on screen.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM\Core\Analytics_Rollup;
use WBAM_Pro\Modules\Analytics\Inventory_Dashboard;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Campaigns\Campaign_Manager;

class Test_Inventory_Grouped_And_Audit_Paging extends Pro_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->clean();
	}

	public function tear_down(): void {
		$this->clean();
		parent::tear_down();
	}

	private function clean(): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}wbam_analytics" );
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}wbam_analytics_daily" );
		// phpcs:enable
		delete_option( Analytics_Rollup::ROLLED_OPTION );
		wp_cache_flush();
	}

	private function ad(): int {
		return (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish' ) );
	}

	private function raw( int $ad_id, string $type, string $placement, int $campaign_id = 0, int $invalid = 0 ): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'wbam_analytics',
			array(
				'ad_id'       => $ad_id,
				'campaign_id' => $campaign_id ? $campaign_id : null,
				'event_type'  => $type,
				'placement'   => '' === $placement ? null : $placement,
				'ip_hash'     => wp_generate_password( 12, false ),
				'invalid'     => $invalid,
				'created_at'  => gmdate( 'Y-m-d H:i:s', time() - 60 ),
			)
		);
	}

	private function daily( int $ad_id, string $placement, int $impressions ): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'wbam_analytics_daily',
			array(
				'ad_id'       => $ad_id,
				'date'        => gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' -3 days' ) ),
				'placement'   => $placement,
				'impressions' => $impressions,
			)
		);
	}

	public function test_one_grouped_query_matches_the_per_placement_reads(): void {
		$a = $this->ad();
		$b = $this->ad();
		$this->daily( $a, 'header', 5 );
		$this->daily( $b, 'header', 2 );
		$this->daily( $a, '', 9 ); // Rolled up before 3.2.0: no placement.
		$this->raw( $a, 'impression', 'header' );
		$this->raw( $b, 'impression', 'sidebar' );
		$this->raw( $b, 'impression', 'sidebar' );
		$this->raw( $b, 'click', 'sidebar' );

		$start   = wbam_period_start( 7 )['day'];
		$grouped = Analytics_Rollup::by_placement_and_ad( $start );

		// What the overview used to read: one event_totals() per placement.
		$expected = array();
		foreach ( Analytics_Rollup::by_placement( $start ) as $slot ) {
			$args = array( 'placement' => Analytics_Rollup::NO_PLACEMENT === $slot['placement'] ? '' : $slot['placement'] );
			foreach ( Analytics_Rollup::event_totals( array(), $start, '', $args ) as $ad_id => $totals ) {
				$expected[ $slot['placement'] . '|' . $ad_id ] = array( $totals['impression'], $totals['click'] );
			}
		}
		$actual = array();
		foreach ( $grouped as $row ) {
			$actual[ $row['placement'] . '|' . $row['ad_id'] ] = array( $row['impressions'], $row['clicks'] );
		}
		ksort( $expected );
		ksort( $actual );
		$this->assertSame( $expected, $actual );
		$this->assertSame( array( 6, 0 ), $actual[ 'header|' . $a ] );
		$this->assertSame( array( 9, 0 ), $actual[ Analytics_Rollup::NO_PLACEMENT . '|' . $a ] );

		// The overview costs the same number of queries for 2 or 40 placements.
		$collect = new \ReflectionMethod( Inventory_Dashboard::class, 'collect_rollup' );
		$queries = static function () use ( $collect ) {
			global $wpdb;
			$before = $wpdb->num_queries;
			$rollup = $collect->invoke( null, wbam_period_start( 7 )['day'], current_time( 'Y-m-d' ) );
			return array( $wpdb->num_queries - $before, $rollup );
		};
		list( $few, $rollup ) = $queries();
		$this->assertSame( 8, $rollup['header']['impressions'] );
		$this->assertArrayNotHasKey( Analytics_Rollup::NO_PLACEMENT, $rollup, 'Impressions with no placement credit no slot.' );

		for ( $i = 0; $i < 40; $i++ ) {
			$this->raw( $a, 'impression', 'slot-' . $i );
		}
		list( $many ) = $queries();
		$this->assertSame( 1, $few, 'One grouped query.' );
		$this->assertSame( $few, $many, 'Not one query per placement.' );
	}

	public function test_overview_total_adds_up_to_the_placements(): void {
		$a = $this->ad();
		$this->daily( $a, '', 9 );
		$this->raw( $a, 'impression', 'header' );

		$render = new \ReflectionMethod( Inventory_Dashboard::class, 'render_overview_tab' );
		ob_start();
		$render->invoke( new Inventory_Dashboard() );
		$html = (string) ob_get_clean();

		$this->assertStringNotContainsString( 'earlier impressions', $html, 'No footnote: the total is what the placements below add up to.' );
		$this->assertMatchesRegularExpression( '#Total impressions</span>\s*<span class="wbam-stat-card__value">1</span>#', $html );
		$this->assertStringContainsString( 'Placements in use', $html );
		$this->assertStringNotContainsString( 'Fill rate', $html );
		$this->assertStringNotContainsString( 'Before 3.2.0', $html );
		$this->assertStringContainsString( 'class="wbam-report-filter"', $html, 'The shared report filter bar, not a Window select.' );
		$this->assertStringNotContainsString( 'Window:', $html );
	}

	public function test_audit_pages_rows_and_totals_cover_the_whole_filter(): void {
		$user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$advertiser = (int) Advertiser_Manager::get_instance()->get_or_create( $user )->id;
		$campaign   = Campaign_Manager::get_instance()->create(
			array(
				'advertiser_id'  => $advertiser,
				'name'           => 'CPM',
				'pricing_model'  => 'cpm',
				'price_per_unit' => 2,
				'budget'         => 0,
				'status'         => 'draft',
			)
		);
		$this->assertNotWPError( $campaign );
		$ad = $this->ad();
		for ( $i = 0; $i < 6; $i++ ) {
			$this->raw( $ad, 'impression', 'header', (int) $campaign->id );
		}
		$this->raw( $ad, 'impression', 'header', (int) $campaign->id, 1 ); // Over the cap: listed, never billed.
		$this->raw( $ad, 'click', 'header', (int) $campaign->id );

		$filters = array(
			'advertiser_id' => 0,
			'placement'     => '',
			'event_type'    => 'all',
			'days'          => 30,
			'limit'         => 3,
		);

		$summary = Inventory_Dashboard::get_audit_summary( $filters );
		$this->assertSame( 8, $summary['events'], 'Every matching event, not the 3 on screen.' );
		$this->assertSame( 7, $summary['impressions'] );
		$this->assertSame( 1, $summary['clicks'] );

		// Pages: 3 + 3 + 2, no overlap, and their billed sum is the total.
		$seen   = array();
		$billed = 0.0;
		foreach ( array( 0, 3, 6 ) as $offset ) {
			$page = Inventory_Dashboard::get_audit_ledger( $filters, 3, 30, $offset );
			$seen = array_merge( $seen, $page );
			$billed += array_sum( array_column( $page, 'billed_amount' ) );
		}
		$this->assertCount( 8, $seen );
		$this->assertSame( array(), Inventory_Dashboard::get_audit_ledger( $filters, 3, 30, 9 ) );
		$this->assertEqualsWithDelta( 6 * 2 / 1000, $summary['billed'], 0.000001 );
		$this->assertEqualsWithDelta( $billed, $summary['billed'], 0.000001, 'Totals equal the sum of every row (the CSV).' );

		$clicks = Inventory_Dashboard::get_audit_summary( array( 'event_type' => 'click' ) + $filters );
		$this->assertSame( 1, $clicks['events'], 'The count uses the same filter as the rows.' );
	}
}
