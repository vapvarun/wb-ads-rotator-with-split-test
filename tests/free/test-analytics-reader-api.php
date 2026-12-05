<?php
/**
 * One reader for impressions and clicks, split by placement in the daily
 * table (plan 3.2.0 B, steps 1 and 2).
 *
 * - wbam_analytics_daily gains `placement` and the unique key
 *   (ad_id, date, placement); history keeps placement ''.
 * - The roll-up writes one daily row per ad, site day and placement.
 * - Every reader on Analytics_Rollup gives the same numbers for events
 *   that are still raw (today) and events that were rolled up and pruned
 *   (older than retention).
 * - Raw created_at is UTC, so a site day is compared through its UTC
 *   bounds, not as a bare date string.
 * - Expired wbam_rate_limits rows are pruned without cron.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Core\Analytics_Rollup;
use WBAM\Core\Installer;
use WBAM\Frontend\Frontend;
use WBAM\Tests\Helpers\Factory;
use WP_UnitTestCase;

class Test_Analytics_Reader_Api extends WP_UnitTestCase {

	/**
	 * Ads made by the test.
	 *
	 * @var int[]
	 */
	private array $ads = array();

	public function set_up(): void {
		parent::set_up();
		$this->wipe();
	}

	/**
	 * The roll-up and the DDL commit, so clean up explicitly.
	 */
	public function tear_down(): void {
		global $wpdb;

		$this->wipe();
		foreach ( $this->ads as $ad_id ) {
			wp_delete_post( $ad_id, true );
		}
		delete_option( Analytics_Rollup::ROLLED_OPTION );
		update_option( 'timezone_string', '' );
		update_option( 'gmt_offset', 0 );
		$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		parent::tear_down();
	}

	private function wipe(): void {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}wbam_analytics" );
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}wbam_analytics_daily" );
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}wbam_rate_limits" );
		// phpcs:enable
	}

	private function ad(): int {
		$id          = (int) Factory::make_ad();
		$this->ads[] = $id;
		return $id;
	}

	private function event( int $ad_id, string $type, string $placement, string $created_at_utc ): void {
		global $wpdb;

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'wbam_analytics',
			array(
				'ad_id'        => $ad_id,
				'event_type'   => $type,
				'placement'    => $placement,
				'visitor_hash' => md5( $created_at_utc . $type . $placement . wp_rand() ),
				'created_at'   => $created_at_utc,
			)
		);
	}

	/**
	 * Three impressions and one click in "header", one impression in
	 * "sidebar", all on one site day, for $ad_id; one impression for $other.
	 */
	private function seed_day( int $ad_id, int $other, string $site_day ): void {
		$noon = wbam_site_day_utc_bounds( $site_day, $site_day )[0];
		$at   = static function ( $minutes ) use ( $noon ) {
			return gmdate( 'Y-m-d H:i:s', strtotime( $noon . ' UTC' ) + 12 * HOUR_IN_SECONDS + $minutes * MINUTE_IN_SECONDS );
		};

		$this->event( $ad_id, 'impression', 'header', $at( 1 ) );
		$this->event( $ad_id, 'impression', 'header', $at( 2 ) );
		$this->event( $ad_id, 'impression', 'header', $at( 3 ) );
		$this->event( $ad_id, 'click', 'header', $at( 4 ) );
		$this->event( $ad_id, 'impression', 'sidebar', $at( 5 ) );
		$this->event( $other, 'impression', 'header', $at( 6 ) );
	}

	private function count_rows( string $table, int $ad_id ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}{$table} WHERE ad_id = %d", $ad_id ) );
	}

	private function has_index( string $name ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND INDEX_NAME = %s', $wpdb->prefix . 'wbam_analytics_daily', $name ) );
	}

	/**
	 * Every reader, for one ad and one site day.
	 *
	 * @return array<string, mixed>
	 */
	private function read_all( int $ad_id, string $day ): array {
		$args   = array( 'ad_ids' => array( $ad_id ) );
		$series = Analytics_Rollup::series( $day, $day, $args );
		$top    = Analytics_Rollup::top_ads( $day, $day, 10, 0 );
		$places = array();
		foreach ( Analytics_Rollup::by_placement( $day, $day, $args ) as $row ) {
			$places[ $row['placement'] ] = array( $row['impressions'], $row['clicks'] );
		}

		$request = new \WP_REST_Request( 'GET', '/wbam/v1/analytics/daily' );
		$request->set_param( 'start_date', $day );
		$request->set_param( 'end_date', $day );
		$request->set_param( 'ad_id', $ad_id );
		$rest = ( new \WBAM\API\Analytics_API() )->get_daily_stats( $request )->get_data();

		$stats = Analytics_Rollup::ad_stats( $ad_id, $day, $day );
		unset( $stats['by_placement'] );

		$totals = Analytics_Rollup::totals( $day, $day, $args );
		unset( $totals['unique_impressions'] );

		return array(
			'totals'       => $totals,
			'event_totals' => Analytics_Rollup::event_totals( array( $ad_id ), $day, $day )[ $ad_id ] ?? null,
			'series'       => $series[ $day ] ?? null,
			'by_placement' => $places,
			'top_ad'       => $top[0] ?? null,
			'ad_stats'     => $stats,
			'overview'     => array_intersect_key( Analytics_Rollup::overview( $day, $day ), array_flip( array( 'impressions', 'clicks' ) ) ),
			'rest_daily'   => $rest['daily'],
		);
	}

	private function expected( int $ad_id, string $day ): array {
		return array(
			'totals'       => array(
				'impressions' => 4,
				'clicks'      => 1,
				'ctr'         => 25.0,
			),
			'event_totals' => array(
				'impression' => 4,
				'click'      => 1,
			),
			'series'       => array(
				'impressions' => 4,
				'clicks'      => 1,
			),
			'by_placement' => array(
				'header'  => array( 3, 1 ),
				'sidebar' => array( 1, 0 ),
			),
			'top_ad'       => array(
				'ad_id'       => $ad_id,
				'impressions' => 4,
				'clicks'      => 1,
				'ctr'         => 25.0,
			),
			'ad_stats'     => array(
				'impressions' => 4,
				'clicks'      => 1,
				'ctr'         => 25.0,
			),
			'overview'     => array(
				'impressions' => 5,
				'clicks'      => 1,
			),
			'rest_daily'   => array(
				array(
					'date'        => $day,
					'impressions' => 4,
					'clicks'      => 1,
					'ctr'         => 25.0,
				),
			),
		);
	}

	public function test_every_reader_counts_raw_events_not_yet_rolled_up(): void {
		$ad    = $this->ad();
		$other = $this->ad();
		$today = wp_date( 'Y-m-d' );
		$this->seed_day( $ad, $other, $today );

		$this->assertSame( $this->expected( $ad, $today ), $this->read_all( $ad, $today ) );
	}

	public function test_every_reader_counts_days_rolled_up_and_pruned(): void {
		$ad    = $this->ad();
		$other = $this->ad();
		$old   = wp_date( 'Y-m-d', time() - 200 * DAY_IN_SECONDS );
		$this->seed_day( $ad, $other, $old );

		Analytics_Rollup::rollup_batch();

		$this->assertSame( 0, $this->count_rows( 'wbam_analytics', $ad ), 'Raw rows past retention are pruned.' );
		$this->assertSame( $this->expected( $ad, $old ), $this->read_all( $ad, $old ) );
	}

	public function test_rollup_writes_one_daily_row_per_placement(): void {
		global $wpdb;

		$ad    = $this->ad();
		$other = $this->ad();
		$old   = wp_date( 'Y-m-d', time() - 200 * DAY_IN_SECONDS );
		$this->seed_day( $ad, $other, $old );

		Analytics_Rollup::rollup_batch();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT date, placement, impressions, clicks FROM {$wpdb->prefix}wbam_analytics_daily WHERE ad_id = %d ORDER BY placement", $ad ), ARRAY_A );
		$this->assertSame(
			array(
				array(
					'date'        => $old,
					'placement'   => 'header',
					'impressions' => '3',
					'clicks'      => '1',
				),
				array(
					'date'        => $old,
					'placement'   => 'sidebar',
					'impressions' => '1',
					'clicks'      => '0',
				),
			),
			$rows
		);
	}

	public function test_placement_and_scope_filters(): void {
		global $wpdb;

		$ad    = $this->ad();
		$other = $this->ad();
		$today = wp_date( 'Y-m-d' );
		$this->seed_day( $ad, $other, $today );

		$sidebar = Analytics_Rollup::totals( $today, $today, array( 'placement' => 'sidebar' ) );
		$this->assertSame( array( 1, 0 ), array( $sidebar['impressions'], $sidebar['clicks'] ) );

		// A caller-prepared scope (how Pro passes an author or campaign scope).
		$scope = $wpdb->prepare( ' AND ad_id IN (SELECT ID FROM ' . $wpdb->posts . ' WHERE ID = %d)', $other );
		$this->assertSame( 1, Analytics_Rollup::totals( '', '', array( 'scope_sql' => $scope ) )['impressions'] );

		// Ad ids that are all invalid scope to nothing, never to every ad.
		$this->assertSame( 0, Analytics_Rollup::totals( '', '', array( 'ad_ids' => array( 'x', 0 ) ) )['impressions'] );

		$this->assertSame( array(), Analytics_Rollup::raw_breakdown( 'ip_address' ) );
	}

	public function test_top_ads_pages_in_sql(): void {
		$first  = $this->ad();
		$second = $this->ad();
		$today  = wp_date( 'Y-m-d' );
		$this->seed_day( $first, $second, $today );

		$this->assertSame( $first, Analytics_Rollup::top_ads( $today, $today, 1, 0 )[0]['ad_id'] );
		$this->assertSame( $second, Analytics_Rollup::top_ads( $today, $today, 1, 1 )[0]['ad_id'] );
		$this->assertSame( array(), Analytics_Rollup::top_ads( $today, $today, 1, 2 ) );
	}

	/**
	 * created_at is UTC. In UTC+5:30, 20:00 UTC on 1 March is 01:30 on
	 * 2 March, so it belongs to the site day 2 March.
	 */
	public function test_site_day_is_compared_through_its_utc_bounds(): void {
		update_option( 'timezone_string', 'Asia/Kolkata' );

		$ad = $this->ad();
		$this->event( $ad, 'impression', 'header', '2026-03-01 20:00:00' );

		$this->assertSame( 1, Analytics_Rollup::event_totals( array( $ad ), '2026-03-02', '2026-03-02' )[ $ad ]['impression'] ?? 0 );
		$this->assertArrayNotHasKey( $ad, Analytics_Rollup::event_totals( array( $ad ), '2026-03-01', '2026-03-01' ) );
		$this->assertSame( array( '2026-03-02' ), array_keys( Analytics_Rollup::series( '2026-03-01', '2026-03-02', array( 'ad_ids' => array( $ad ) ) ) ) );
	}

	/**
	 * A daily table on the pre-3.2.0 key gets the placement column and the
	 * new key in one step, keeps its rows with placement '', and a second
	 * run changes nothing.
	 */
	public function test_migration_adds_placement_key_and_keeps_history(): void {
		global $wpdb;

		$table = $wpdb->prefix . 'wbam_analytics_daily';
		$ad    = $this->ad();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "ALTER TABLE {$table} DROP INDEX ad_date_placement, DROP COLUMN placement, ADD UNIQUE KEY ad_date (ad_id,date)" );
		$wpdb->insert(
			$table,
			array(
				'ad_id'       => $ad,
				'date'        => '2025-01-15',
				'impressions' => 7,
				'clicks'      => 2,
			)
		);

		$this->assertTrue( $this->has_index( 'ad_date' ) );

		Installer::migrate_daily_placement_key();
		Installer::migrate_daily_placement_key();
		( new Installer() )->create_tables();

		$this->assertFalse( $this->has_index( 'ad_date' ), 'The old (ad_id, date) key is gone.' );
		$this->assertTrue( $this->has_index( 'ad_date_placement' ), 'The (ad_id, date, placement) key exists.' );

		$row = $wpdb->get_row( $wpdb->prepare( "SELECT date, placement, impressions, clicks FROM {$table} WHERE ad_id = %d", $ad ), ARRAY_A );
		$this->assertSame(
			array(
				'date'        => '2025-01-15',
				'placement'   => '',
				'impressions' => '7',
				'clicks'      => '2',
			),
			$row
		);
		$this->assertSame( 1, $this->count_rows( 'wbam_analytics_daily', $ad ) );

		$columns = $wpdb->get_col( $wpdb->prepare( 'SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND INDEX_NAME = %s ORDER BY SEQ_IN_INDEX', $table, 'ad_date_placement' ) );
		// phpcs:enable
		$this->assertSame( array( 'ad_id', 'date', 'placement' ), $columns );

		$history = Analytics_Rollup::by_placement( '2025-01-15', '2025-01-15', array( 'ad_ids' => array( $ad ) ) );
		$this->assertSame( Analytics_Rollup::NO_PLACEMENT, $history[0]['placement'], 'History is named once, in the reader.' );
		$this->assertSame( 7, $history[0]['impressions'] );
	}

	public function test_expired_rate_limit_rows_are_pruned_in_bounded_batches(): void {
		global $wpdb;

		$table = $wpdb->prefix . 'wbam_rate_limits';
		foreach ( array( 'a', 'b', 'c' ) as $key ) {
			$wpdb->insert( $table, array( 'rate_key' => 'old_' . $key, 'rate_count' => 1, 'expires' => time() - 60 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		$wpdb->insert( $table, array( 'rate_key' => 'live', 'rate_count' => 1, 'expires' => time() + 600 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$this->assertSame( 2, Frontend::prune_rate_limits( 2 ) );
		Analytics_Rollup::run();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$this->assertSame( array( 'live' ), $wpdb->get_col( "SELECT rate_key FROM {$table}" ) );
	}
}
