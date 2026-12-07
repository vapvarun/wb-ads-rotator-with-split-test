<?php
/**
 * Every Pro analytics reader reports the same impressions and clicks as
 * Free's Analytics_Rollup for the same ad (or campaign) and range, whether
 * the events are still raw (today), rolled up with raw kept (the default
 * until the owner confirms retention), or rolled up with raw pruned.
 *
 * Plan B step 3 (plan/3.2.0-implementation/B-stats-and-money.md): Pro had
 * its own merge copies (Analytics_Window, My Ads, the campaign stats
 * route, the abilities, the weekly summary); each read a different half of
 * the two tables, so one ad showed 7 on Overview, 0 on My Ads and 1 on
 * Campaigns.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM\Core\Analytics_Rollup;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Campaigns\Campaign_Manager;

/**
 * @group pro
 * @group analytics
 */
class Test_Reader_Parity extends Pro_Test_Case {

	private int $user;
	private int $advertiser;
	private int $ad;
	private int $ad_b;
	private int $ad_other;
	private int $ad_zero;
	private int $zero_user;
	private int $zero_advertiser;
	private int $campaign;
	private int $admin;
	private string $start;
	private string $end;

	public function set_up(): void {
		parent::set_up();
		$this->clean();

		$this->admin = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->user  = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$other       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );

		$this->zero_user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->advertiser      = (int) Advertiser_Manager::get_instance()->get_or_create( $this->user )->id;
		$this->zero_advertiser = (int) Advertiser_Manager::get_instance()->get_or_create( $this->zero_user )->id;

		$this->ad       = $this->ad_post( $this->user, $this->advertiser );
		$this->ad_b     = $this->ad_post( $other, 0 );
		$this->ad_other = $this->ad_post( $other, 0 );
		$this->ad_zero  = $this->ad_post( $this->zero_user, $this->zero_advertiser );

		$campaign = Campaign_Manager::get_instance()->create(
			array(
				'advertiser_id' => $this->advertiser,
				'name'          => 'Two ads',
				'pricing_model' => 'flat',
				'budget'        => 0,
				'status'        => 'draft',
				'ad_id'         => $this->ad,
			)
		);
		$this->assertNotWPError( $campaign );
		$this->campaign = (int) $campaign->id;
		update_post_meta( $this->ad, '_wbam_campaign_id', $this->campaign );
		update_post_meta( $this->ad_b, '_wbam_campaign_id', $this->campaign );

		$this->end   = current_time( 'Y-m-d' );
		$this->start = gmdate( 'Y-m-d', strtotime( $this->end . ' -25 days' ) );
	}

	public function tear_down(): void {
		$this->clean();
		remove_all_filters( 'wbam_template_args' );
		parent::tear_down();
	}

	private function clean(): void {
		global $wpdb;
		// The rollup commits its own transaction, so clean up explicitly.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}wbam_analytics" );
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}wbam_analytics_daily" );
		// phpcs:enable
		delete_option( Analytics_Rollup::ROLLED_OPTION );
		wp_cache_flush();
	}

	private function ad_post( int $author, int $advertiser ): int {
		$id = (int) self::factory()->post->create(
			array(
				'post_type'   => 'wbam-ad',
				'post_author' => $author,
				'post_status' => 'publish',
			)
		);
		if ( $advertiser ) {
			update_post_meta( $id, '_wbam_advertiser_id', $advertiser );
		}
		return $id;
	}

	private function events( int $ad_id, int $impressions, int $clicks, string $utc, string $placement ): void {
		global $wpdb;
		foreach ( array_merge( array_fill( 0, $impressions, 'impression' ), array_fill( 0, $clicks, 'click' ) ) as $i => $type ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prefix . 'wbam_analytics',
				array(
					'ad_id'       => $ad_id,
					'campaign_id' => (int) get_post_meta( $ad_id, '_wbam_campaign_id', true ) ?: null,
					'event_type'  => $type,
					'placement'   => $placement,
					'ip_hash'     => md5( $ad_id . $type . $i ),
					'created_at'  => $utc,
				)
			);
		}
	}

	/**
	 * Ad A: 3 impressions + 1 click; ad B (same campaign): 2 + 1; another
	 * advertiser's ad: 5 + 2; the zero ad: nothing.
	 *
	 * @param string $scenario today | rolled_kept | rolled_pruned.
	 */
	private function seed( string $scenario ): void {
		$utc = 'today' === $scenario
			? gmdate( 'Y-m-d H:i:s', time() - MINUTE_IN_SECONDS )
			: get_gmt_from_date( gmdate( 'Y-m-d', strtotime( $this->end . ' -10 days' ) ) . ' 12:00:00' );

		$this->events( $this->ad, 2, 1, $utc, 'header' );
		$this->events( $this->ad, 1, 0, $utc, 'sidebar' );
		$this->events( $this->ad_b, 2, 1, $utc, 'header' );
		$this->events( $this->ad_other, 5, 2, $utc, 'header' );

		if ( 'today' === $scenario ) {
			return;
		}

		$this->assertTrue( Analytics_Rollup::roll_up_before( wp_date( 'Y-m-d 00:00:00' ) ) );
		if ( 'rolled_pruned' === $scenario ) {
			global $wpdb;
			$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_analytics" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		wp_cache_flush();
	}

	private function rest( string $route, array $params = array() ) {
		$request = new \WP_REST_Request( 'GET', '/wbam-pro/v1/' . ltrim( $route, '/' ) );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_do_request( $request )->get_data();
	}

	private function private_call( $object, string $method, array $args = array() ) {
		$reflection = new \ReflectionMethod( $object, $method );
		return $reflection->invokeArgs( is_object( $object ) ? $object : null, $args );
	}

	private function range(): array {
		return array(
			'start_date' => $this->start,
			'end_date'   => $this->end,
		);
	}

	private static function pair( $impressions, $clicks ): array {
		return array( (int) $impressions, (int) $clicks );
	}

	private static function row_for( array $rows, int $ad_id, string $id_key = 'ad_id' ): array {
		foreach ( $rows as $row ) {
			$row = (array) $row;
			if ( (int) $row[ $id_key ] === $ad_id ) {
				return $row;
			}
		}
		return array();
	}

	// ---------------------------------------------------------------------
	// Readers for one ad (ad A, the only ad its advertiser has events on).
	// ---------------------------------------------------------------------

	private function my_ads_stats( int $user_id, int $advertiser_id ): array {
		$captured = array();
		add_filter(
			'wbam_template_args',
			static function ( $args, $template ) use ( &$captured ) {
				if ( 'portal/tabs/ads' === $template ) {
					$captured = (array) $args['stats_by_ad'];
				}
				return $args;
			},
			10,
			2
		);
		wp_set_current_user( $user_id );
		$shortcodes = ( new \ReflectionClass( \WBAM_Pro\Modules\Advertisers\Advertiser_Shortcodes::class ) )->newInstanceWithoutConstructor();
		ob_start();
		$this->private_call( $shortcodes, 'render_tab_ads', array( Advertiser_Manager::get_instance()->get( $advertiser_id ) ) );
		ob_end_clean();
		return $captured;
	}

	private function read_my_ads(): array {
		$stats = $this->my_ads_stats( $this->user, $this->advertiser )[ $this->ad ] ?? array();
		return self::pair( $stats['impressions'] ?? 0, $stats['clicks'] ?? 0 );
	}

	private function read_advertiser_totals(): array {
		$advertiser = Advertiser_Manager::get_instance()->get( $this->advertiser );
		return self::pair( $advertiser->get_total_impressions(), $advertiser->get_total_clicks() );
	}

	private function read_advertiser_rest_stats(): array {
		wp_set_current_user( $this->user );
		$data = $this->rest( 'advertiser/stats', $this->range() );
		return self::pair( $data['total_impressions'], $data['total_clicks'] );
	}

	private function read_tracker_ad_stats(): array {
		$stats = ( new \WBAM_Pro\Modules\Analytics\Analytics_Tracker() )->get_ad_stats( $this->ad, $this->start, $this->end );
		return self::pair( $stats['impressions'] ?? -1, $stats['clicks'] ?? -1 );
	}

	private function read_weekly_summary(): array {
		$summary = ( new \WBAM_Pro\Modules\Analytics\Analytics_Tracker() )->get_advertiser_summary( $this->advertiser, $this->start, $this->end );
		return self::pair( $summary['impressions'], $summary['clicks'] );
	}

	private function read_analytics_rest_overview(): array {
		wp_set_current_user( $this->user );
		$data = $this->rest( 'analytics/overview', $this->range() );
		return self::pair( $data['impressions'], $data['clicks'] );
	}

	private function read_analytics_rest_ad(): array {
		wp_set_current_user( $this->user );
		$data = $this->rest( 'analytics/ads/' . $this->ad, $this->range() );
		return self::pair( $data['impressions'], $data['clicks'] );
	}

	private function read_analytics_rest_chart(): array {
		wp_set_current_user( $this->user );
		$impressions = $this->rest( 'analytics/chart', $this->range() + array( 'ad_id' => $this->ad ) );
		$clicks      = $this->rest( 'analytics/chart', $this->range() + array( 'ad_id' => $this->ad, 'metric' => 'clicks' ) );
		return self::pair( array_sum( $impressions['values'] ), array_sum( $clicks['values'] ) );
	}

	private function read_analytics_rest_top_ads(): array {
		wp_set_current_user( $this->user );
		$row = self::row_for( $this->rest( 'analytics/top-ads', $this->range() ), $this->ad, 'id' );
		return self::pair( $row['impressions'] ?? 0, $row['clicks'] ?? 0 );
	}

	private function read_analytics_rest_top_placements(): array {
		wp_set_current_user( $this->user );
		$rows = $this->rest( 'analytics/top-placements', $this->range() );
		return self::pair( array_sum( array_column( $rows, 'impressions' ) ), array_sum( array_column( $rows, 'clicks' ) ) );
	}

	private function read_dashboard_overview(): array {
		$stats = $this->private_call( new \WBAM_Pro\Modules\Analytics\Analytics_Dashboard(), 'get_overview_stats', array( $this->start, $this->end, $this->ad ) );
		return self::pair( $stats['impressions'], $stats['clicks'] );
	}

	private function read_dashboard_ads_performance(): array {
		$row = self::row_for( $this->private_call( new \WBAM_Pro\Modules\Analytics\Analytics_Dashboard(), 'get_ads_performance', array( $this->start, $this->end, $this->ad ) ), $this->ad );
		return self::pair( $row['impressions'] ?? 0, $row['clicks'] ?? 0 );
	}

	private function read_dashboard_chart(): array {
		$chart = $this->private_call( new \WBAM_Pro\Modules\Analytics\Analytics_Dashboard(), 'get_chart_data', array( $this->start, $this->end, $this->ad, 'day' ) );
		return self::pair( array_sum( $chart['timeline']['impressions'] ), array_sum( $chart['timeline']['clicks'] ) );
	}

	private function read_ability_overview(): array {
		wp_set_current_user( $this->admin );
		$data = ( new \WBAM_Pro\Core\Pro_Abilities() )->execute_analytics_overview( $this->range() );
		$row  = self::row_for( $data['top_ads'], $this->ad );
		return self::pair( $row['impressions'] ?? 0, $row['clicks'] ?? 0 );
	}

	private function read_inventory_slot_breakdown(): array {
		$rows = \WBAM_Pro\Modules\Analytics\Inventory_Dashboard::get_ad_slot_breakdown( $this->ad, 25 );
		// The slot breakdown counts impressions only.
		return self::pair( array_sum( array_column( $rows, 'impressions' ) ), $this->truth()[1] );
	}

	/** REST /analytics/export, every page, rows of ad A summed. */
	private function read_analytics_rest_export(): array {
		$sum = array( 0, 0 );
		for ( $page = 1; $page < 10; $page++ ) {
			$data = $this->rest( 'analytics/export', $this->range() + array( 'format' => 'json', 'ad_id' => $this->ad, 'per_page' => 1, 'page' => $page ) );
			foreach ( $data['data'] as $row ) {
				$sum[0] += $row['impressions'];
				$sum[1] += $row['clicks'];
			}
			if ( ! $data['has_more'] ) {
				break;
			}
		}
		return $sum;
	}

	/** Portal CSV: the advertiser's scope through the per-day grid. */
	private function read_portal_csv_export(): array {
		// The scope handle_analytics_export() reads: the member's own ads.
		$scope = \WBAM_Pro\Modules\Analytics\Analytics_Scope::reader_args( array_keys( \WBAM_Pro\Modules\Analytics\Analytics_Scope::member_ads( $this->advertiser ) ) );
		$sum   = array( 0, 0 );
		foreach ( Analytics_Rollup::ad_day_grid( $this->start, $this->end, $scope, 1000 ) as $row ) {
			$sum[0] += $row['impressions'];
			$sum[1] += $row['clicks'];
		}
		return $sum;
	}

	/**
	 * Row-level readers (raw events, so today and kept days only): the
	 * owner's audit ledger and the campaign billing proof read the same rows
	 * as the reader, scoped the same way.
	 */
	public function test_event_ledgers_and_visitors_read_free_raw_rows(): void {
		$this->seed( 'today' );
		$this->assertSame( 4, count( Analytics_Rollup::raw_events( $this->start, $this->end, array( 'ad_ids' => array( $this->ad ) ) ) ) );

		$audit = \WBAM_Pro\Modules\Analytics\Inventory_Dashboard::get_audit_ledger( array( 'advertiser_id' => $this->advertiser ), 100, 30 );
		$this->assertCount( 7, $audit, 'Both linked ads of the advertiser\'s campaign: 5 impressions and 2 clicks.' );
		$this->assertSame( $this->campaign, $audit[0]['campaign_id'] );

		$clicks = \WBAM_Pro\Modules\Analytics\Inventory_Dashboard::get_audit_ledger( array( 'event_type' => 'click' ), 100, 30 );
		$this->assertCount( 4, $clicks );

		$visitors = Analytics_Rollup::unique_visitors( $this->start, $this->end, array( 'ad_ids' => array( $this->ad ) ) );
		$this->assertSame( 2, $visitors['visitors'], 'Ad A: three impressions from two visitor hashes (the sidebar one repeats a header visitor).' );
		$this->assertSame( 2, $visitors['ad_visitor_pairs'] );
		$this->assertNull( Analytics_Rollup::unique_visitors( '2001-01-01', '2001-01-02' )['visitors'], 'No raw rows reads null, shown as a dash.' );

		wp_set_current_user( $this->admin );
		$this->assertSame( 9, $this->rest( 'analytics/overview', $this->range() )['visitors_reached'], 'Distinct across ads: 2 + 2 + 5.' );
	}

	public function test_billing_proof_lists_only_billed_valid_events(): void {
		global $wpdb;
		$wpdb->update( $wpdb->prefix . 'wbam_campaigns', array( 'pricing_model' => 'cpc' ), array( 'id' => $this->campaign ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->seed( 'today' );
		$this->assertCount( 2, \WBAM_Pro\Modules\Analytics\Inventory_Dashboard::get_campaign_ledger( $this->campaign ) );

		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}wbam_analytics SET invalid = 1 WHERE ad_id = %d AND event_type = 'click'", $this->ad ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertCount( 1, \WBAM_Pro\Modules\Analytics\Inventory_Dashboard::get_campaign_ledger( $this->campaign ), 'An invalid click was never billed.' );
	}

	/**
	 * Readers of one ad, keyed by name.
	 *
	 * @return array<string, array{0:string}>
	 */
	public function ad_readers(): array {
		$readers = array(
			'my_ads',
			'advertiser_totals',
			'advertiser_rest_stats',
			'tracker_ad_stats',
			'weekly_summary',
			'analytics_rest_overview',
			'analytics_rest_ad',
			'analytics_rest_chart',
			'analytics_rest_top_ads',
			'analytics_rest_top_placements',
			'dashboard_overview',
			'dashboard_ads_performance',
			'dashboard_chart',
			'ability_overview',
			'inventory_slot_breakdown',
			'analytics_rest_export',
			'portal_csv_export',
		);

		$cases = array();
		foreach ( array( 'today', 'rolled_kept', 'rolled_pruned' ) as $scenario ) {
			foreach ( $readers as $reader ) {
				$cases[ "{$reader} / {$scenario}" ] = array( $reader, $scenario );
			}
		}
		return $cases;
	}

	private function truth( array $ad_ids = array() ): array {
		$totals = Analytics_Rollup::totals( $this->start, $this->end, array( 'ad_ids' => $ad_ids ? $ad_ids : array( $this->ad ) ) );
		return self::pair( $totals['impressions'], $totals['clicks'] );
	}

	/**
	 * @dataProvider ad_readers
	 */
	public function test_ad_reader_matches_the_rollup( string $reader, string $scenario ): void {
		$this->seed( $scenario );
		wp_set_current_user( $this->admin );

		$this->assertSame( array( 3, 1 ), $this->truth(), 'Fixture: ad A has 3 impressions and 1 click.' );
		$this->assertSame( $this->truth(), $this->{"read_{$reader}"}(), "{$reader} must equal Analytics_Rollup::totals() ({$scenario})." );
	}

	public function scenarios(): array {
		return array(
			'today'         => array( 'today' ),
			'rolled_kept'   => array( 'rolled_kept' ),
			'rolled_pruned' => array( 'rolled_pruned' ),
		);
	}

	/**
	 * RPM and the Revenue screen's inventory value read site-wide delivery.
	 *
	 * @dataProvider scenarios
	 */
	public function test_site_wide_delivery_matches_the_rollup( string $scenario ): void {
		$this->seed( $scenario );

		$totals = Analytics_Rollup::totals( $this->start, $this->end );
		$this->assertSame( array( 10, 4 ), array( $totals['impressions'], $totals['clicks'] ), 'Fixture: every ad together.' );
		$this->assertSame(
			array(
				'impressions' => 10,
				'clicks'      => 4,
			),
			\WBAM_Pro\Core\Revenue_Query::delivery( $this->start, $this->end )
		);
	}

	// ---------------------------------------------------------------------
	// Campaign surfaces: two linked ads, every surface shows the sum.
	// ---------------------------------------------------------------------

	private function read_campaign_rest_stats(): array {
		$data = $this->rest( 'campaigns/' . $this->campaign . '/stats', array( 'period' => 'month' ) );
		return self::pair( $data['total_impressions'], $data['total_clicks'] );
	}

	private function read_campaign_rest_daily(): array {
		$data = $this->rest( 'campaigns/' . $this->campaign . '/stats', array( 'period' => 'month' ) );
		return self::pair( array_sum( array_column( $data['daily_stats'], 'impressions' ) ), array_sum( array_column( $data['daily_stats'], 'clicks' ) ) );
	}

	private function read_campaign_ability_daily(): array {
		$data = ( new \WBAM_Pro\Core\Pro_Abilities() )->execute_get_campaign_stats( array( 'id' => $this->campaign ) );
		return self::pair( array_sum( array_column( $data['daily_stats'], 'impressions' ) ), array_sum( array_column( $data['daily_stats'], 'clicks' ) ) );
	}

	private function read_campaign_chart(): array {
		$impressions = $this->rest( 'analytics/chart', $this->range() + array( 'campaign_id' => $this->campaign ) );
		$clicks      = $this->rest( 'analytics/chart', $this->range() + array( 'campaign_id' => $this->campaign, 'metric' => 'clicks' ) );
		return self::pair( array_sum( $impressions['values'] ), array_sum( $clicks['values'] ) );
	}

	public function campaign_readers(): array {
		$cases = array();
		foreach ( array( 'today', 'rolled_pruned' ) as $scenario ) {
			foreach ( array( 'campaign_rest_stats', 'campaign_rest_daily', 'campaign_ability_daily', 'campaign_chart' ) as $reader ) {
				$cases[ "{$reader} / {$scenario}" ] = array( $reader, $scenario );
			}
		}
		return $cases;
	}

	/**
	 * @dataProvider campaign_readers
	 */
	public function test_campaign_reader_sums_every_linked_ad( string $reader, string $scenario ): void {
		$this->seed( $scenario );
		wp_set_current_user( $this->admin );

		$this->assertSame( array( 5, 2 ), $this->truth( array( $this->ad, $this->ad_b ) ), 'Fixture: the two linked ads hold 5 impressions and 2 clicks.' );
		$this->assertSame( array( 5, 2 ), $this->{"read_{$reader}"}(), "{$reader} sums both linked ads ({$scenario})." );
	}

	// ---------------------------------------------------------------------
	// Negative: an ad with no events reads 0 and borrows nobody's rows.
	// ---------------------------------------------------------------------

	public function test_an_ad_with_no_events_reads_zero_everywhere(): void {
		$this->seed( 'rolled_kept' );
		$this->seed( 'today' );
		wp_set_current_user( $this->admin );

		$stats = $this->my_ads_stats( $this->zero_user, $this->zero_advertiser )[ $this->ad_zero ] ?? array();
		$this->assertSame( 0, (int) ( $stats['impressions'] ?? 0 ), 'My Ads' );

		$advertiser = Advertiser_Manager::get_instance()->get( $this->zero_advertiser );
		$this->assertSame( 0, $advertiser->get_total_impressions(), 'Advertiser totals' );

		$summary = ( new \WBAM_Pro\Modules\Analytics\Analytics_Tracker() )->get_advertiser_summary( $this->zero_advertiser, $this->start, $this->end );
		$this->assertSame( 0, $summary['impressions'], 'Weekly summary' );

		$this->assertSame( 0, $this->rest( 'analytics/ads/' . $this->ad_zero, $this->range() )['impressions'], 'Analytics REST' );

		$overview = $this->private_call( new \WBAM_Pro\Modules\Analytics\Analytics_Dashboard(), 'get_overview_stats', array( $this->start, $this->end, $this->ad_zero ) );
		$this->assertSame( 0, $overview['impressions'], 'Ad Analytics overview' );

		wp_set_current_user( $this->zero_user );
		$this->assertSame( 0, $this->rest( 'analytics/overview', $this->range() )['impressions'], 'Portal analytics overview' );
		$this->assertSame( 0, $this->rest( 'advertiser/stats', $this->range() )['total_impressions'], 'Portal overview cards' );
	}

	/**
	 * QA's My Ads card: the old merge dropped every raw event on a date any
	 * other ad had a daily row for, so an ad read 0 beside a full chart.
	 */
	public function test_my_ads_keeps_its_raw_events_when_another_ad_has_a_daily_row_that_day(): void {
		$this->seed( 'today' );
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'wbam_analytics_daily',
			array(
				'ad_id'       => $this->ad_other,
				'date'        => current_time( 'Y-m-d' ),
				'impressions' => 9,
				'clicks'      => 1,
			)
		);

		$stats = $this->my_ads_stats( $this->user, $this->advertiser )[ $this->ad ] ?? array();
		$this->assertSame( array( 3, 1 ), self::pair( $stats['impressions'] ?? 0, $stats['clicks'] ?? 0 ) );
	}

	/**
	 * Days counted before 3.2.0 (daily rows with no placement) are named
	 * once, in Free's reader, and every report shows that name (card B,
	 * step 6). Before: the REST route dropped them, so placements summed
	 * below the totals, and ad stats called them 'unknown'.
	 */
	public function test_history_before_3_2_0_is_one_named_placement_row(): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'wbam_analytics_daily',
			array(
				'ad_id'       => $this->ad,
				'date'        => gmdate( 'Y-m-d', strtotime( $this->end . ' -5 days' ) ),
				'placement'   => '',
				'impressions' => 4,
				'clicks'      => 1,
			)
		);
		$this->events( $this->ad, 2, 0, gmdate( 'Y-m-d H:i:s', time() - MINUTE_IN_SECONDS ), 'header' );

		$rows = array_column( Analytics_Rollup::by_placement( $this->start, $this->end, array( 'ad_ids' => array( $this->ad ) ) ), 'impressions', 'placement' );
		$this->assertSame( array( 'unknown' => 4, 'header' => 2 ), array( 'unknown' => $rows['unknown'] ?? 0, 'header' => $rows['header'] ?? 0 ) );
		$this->assertSame( 'Earlier (placement not recorded)', wbam_pro_get_placement_label( Analytics_Rollup::NO_PLACEMENT ) );

		wp_set_current_user( $this->user );
		$names = array_column( $this->rest( 'analytics/top-placements', $this->range() ), 'name', 'placement' );
		$this->assertSame( 'Earlier (placement not recorded)', $names['unknown'] ?? '' );
		$this->assertSame( 'unknown', Analytics_Rollup::ad_stats( $this->ad, $this->start, $this->end )['by_placement'][0]['placement'] );
	}

	// ---------------------------------------------------------------------
	// Classified views: one source, wbam_classifieds.views_count.
	// ---------------------------------------------------------------------

	public function test_classified_views_come_from_views_count(): void {
		wp_set_current_user( $this->admin );
		$classified = \WBAM_Pro\Modules\Classifieds\Classified_Manager::get_instance()->create(
			array(
				'title'         => 'Viewed listing',
				'description'   => 'Views test.',
				'advertiser_id' => $this->advertiser,
				'status'        => 'active',
			)
		);
		$this->assertNotWPError( $classified );
		$classified->increment_views();
		$classified->increment_views();
		$classified->increment_views();

		$slug = sanitize_title( (string) \WBAM_Pro\Core\Settings_Helper::get_classifieds_slug() );
		$rest = $this->rest( ( '' !== $slug ? $slug : 'classifieds' ) . '/' . $classified->id . '/analytics' );
		$this->assertSame( 3, $rest['views'], 'Classified analytics REST' );

		$ability = ( new \WBAM_Pro\Core\Pro_Abilities() )->execute_classified_analytics( array( 'classified_id' => $classified->id ) );
		$this->assertSame( 3, $ability['views'], 'Classified analytics ability' );
	}

	/**
	 * Favourites are members' saved lists (user meta), not a table: the REST
	 * analytics read a table that never existed (a DB error and 0 every
	 * call). One count, the same on REST and the ability, counting the
	 * listing's ID only where it is a saved value, never a list position.
	 */
	public function test_classified_favorites_count_members_who_saved_it(): void {
		wp_set_current_user( $this->admin );
		$classified = \WBAM_Pro\Modules\Classifieds\Classified_Manager::get_instance()->create(
			array(
				'title'         => 'Saved listing',
				'description'   => 'Favourites test.',
				'advertiser_id' => $this->advertiser,
				'status'        => 'active',
			)
		);
		$this->assertNotWPError( $classified );
		$id = (int) $classified->id;

		foreach ( array( 1, 2 ) as $n ) {
			$classified->toggle_favorite( (int) self::factory()->user->create() );
		}
		// A long saved list where the ID is only a list position (index $id).
		update_user_meta( (int) self::factory()->user->create(), '_wbam_favorite_classifieds', array_fill( 0, $id + 2, $id + 1000 ) );

		$this->assertSame( 2, $classified->favorites_count() );

		$slug = sanitize_title( (string) \WBAM_Pro\Core\Settings_Helper::get_classifieds_slug() );
		$rest = $this->rest( ( '' !== $slug ? $slug : 'classifieds' ) . '/' . $id . '/analytics' );
		$this->assertSame( 2, $rest['favorites'], 'Classified analytics REST' );

		$ability = ( new \WBAM_Pro\Core\Pro_Abilities() )->execute_classified_analytics( array( 'classified_id' => $id ) );
		$this->assertSame( 2, $ability['favorites'], 'Classified analytics ability' );
	}
}
