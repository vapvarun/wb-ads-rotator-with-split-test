<?php
/**
 * Analytics roll-up and retention for the free plugin.
 *
 * @package WB_Ad_Manager
 * @since   3.2.0
 */

namespace WBAM\Core;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rolls raw `wbam_analytics` events older than the retention window into
 * `wbam_analytics_daily` (one row per ad, site day and placement) and
 * deletes them, and is the one reader of both tables: totals(),
 * event_totals(), series(), by_placement(), top_ads(), ad_stats() and
 * raw_breakdown().
 *
 * Lazy: the first analytics write of the day arms a single run a day out.
 * A run handles one batch and queues the next only while old rows remain,
 * through Action Scheduler when it is loaded, WP-Cron otherwise. Nothing
 * runs on a site without traffic.
 *
 * With Pro active this stays idle: Pro's daily aggregation sums through
 * roll_up_before() and keeps raw rows until the owner confirms retention.
 */
class Analytics_Rollup {

	/**
	 * Cron / Action Scheduler hook.
	 */
	const HOOK = 'wbam_analytics_rollup';

	/**
	 * Raw rows handled per run.
	 */
	const BATCH_SIZE = 5000;

	/**
	 * Option holding the start ('Y-m-d 00:00:00', site time) of the first
	 * day not yet summed into wbam_analytics_daily by Pro's daily
	 * aggregation. Raw rows before it are already counted in the daily
	 * table even while they are kept (retention not confirmed).
	 */
	const ROLLED_OPTION = 'wbam_analytics_rolled_before';

	/**
	 * Placement key of impressions counted before 3.2.0, which recorded no
	 * placement. by_placement() and raw_events() return it instead of ''.
	 *
	 * @since 3.2.0
	 */
	const NO_PLACEMENT = 'unknown';

	/**
	 * Register the job. Called on every request so cron can run it.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
	}

	/**
	 * Arm the next run if none is pending. Called after an analytics write;
	 * reads the autoloaded cron option, writes it at most once a day.
	 *
	 * @return void
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + DAY_IN_SECONDS, self::HOOK );
		}
	}

	/**
	 * Days raw events are kept before they are rolled up.
	 *
	 * @return int
	 */
	public static function retention_days() {
		/**
		 * Filters how many days raw analytics events are kept.
		 *
		 * Older events are summed into wbam_analytics_daily and deleted, so
		 * lifetime totals are unchanged.
		 *
		 * @since 3.2.0
		 * @param int $days Default 90.
		 */
		return max( 1, (int) apply_filters( 'wbam_analytics_raw_retention_days', 90 ) );
	}

	/**
	 * Impressions, clicks, CTR and unique impressions for a date range.
	 *
	 * Every reader below merges the daily totals with the raw events not yet
	 * summed into them (see unrolled_sql()), in SQL, so a range that is
	 * partly rolled up, fully rolled up (raw pruned) or not rolled up at all
	 * gives the same number.
	 *
	 * @since 3.2.0
	 *
	 * @param string $start First site day (Y-m-d), or '' for no lower bound.
	 * @param string $end   Last site day (Y-m-d), or '' for no upper bound.
	 * @param array<string, mixed> $args  {
	 *     Optional scope.
	 *
	 *     @type int[]  $ad_ids    Only these ads.
	 *     @type string $scope_sql Prepared fragment starting " AND " that names
	 *                             only ad_id / campaign_id, e.g. an author or
	 *                             campaign scope built by Pro.
	 *     @type string $placement Only this placement ('' rows are pre-3.2.0 history).
	 * }
	 * @return array{impressions:int, clicks:int, ctr:float, unique_impressions:int}
	 */
	public static function totals( $start = '', $end = '', array $args = array() ) {
		$rows = self::merged( '', $start, $end, $args );
		$row  = $rows ? $rows[0] : null;

		$impressions = $row ? (int) $row->impressions : 0;
		$clicks      = $row ? (int) $row->clicks : 0;

		return array(
			'impressions'        => $impressions,
			'clicks'             => $clicks,
			'ctr'                => self::ctr( $impressions, $clicks ),
			// Summed across days and slots, so an upper bound ("approx.").
			'unique_impressions' => $row ? (int) $row->unique_impressions : 0,
		);
	}

	/**
	 * Impressions and clicks per ad for a date range.
	 *
	 * Lists call it once with the ids of the current page, never per row.
	 *
	 * @since 3.2.0
	 *
	 * @param int[]  $ad_ids Ad IDs; empty for every ad.
	 * @param string $start  First site day (Y-m-d), or ''.
	 * @param string $end    Last site day (Y-m-d), or ''.
	 * @param array<string, mixed> $args   Scope, see totals().
	 * @return array<int, array{impression:int, click:int}> Keyed by ad ID; ads with no events are absent.
	 */
	public static function event_totals( array $ad_ids = array(), $start = '', $end = '', array $args = array() ) {
		$args['ad_ids'] = $ad_ids;

		$totals = array();
		foreach ( self::merged( 'ad', $start, $end, $args ) as $row ) {
			$totals[ (int) $row->k ] = array(
				'impression' => (int) $row->impressions,
				'click'      => (int) $row->clicks,
			);
		}

		return $totals;
	}

	/**
	 * Impressions and clicks per site day, oldest first. Days without
	 * events are absent.
	 *
	 * @since 3.2.0
	 *
	 * @param string $start First site day (Y-m-d), or ''.
	 * @param string $end   Last site day (Y-m-d), or ''.
	 * @param array<string, mixed> $args  Scope, see totals().
	 * @return array<string, array{impressions:int, clicks:int}> Keyed by Y-m-d.
	 */
	public static function series( $start = '', $end = '', array $args = array() ) {
		$series = array();
		foreach ( self::merged( 'day', $start, $end, $args, 'k ASC' ) as $row ) {
			$series[ (string) $row->k ] = array(
				'impressions' => (int) $row->impressions,
				'clicks'      => (int) $row->clicks,
			);
		}

		return $series;
	}

	/**
	 * Impressions, clicks and CTR per placement, most impressions first.
	 * Days rolled up before 3.2.0 (not split by placement) and raw events
	 * stored without a placement come back as NO_PLACEMENT.
	 *
	 * @since 3.2.0
	 *
	 * @param string $start First site day (Y-m-d), or ''.
	 * @param string $end   Last site day (Y-m-d), or ''.
	 * @param array<string, mixed> $args  Scope, see totals().
	 * @return array<int, array{placement:string, impressions:int, clicks:int, ctr:float}>
	 */
	public static function by_placement( $start = '', $end = '', array $args = array() ) {
		$list = array();
		foreach ( self::merged( 'placement', $start, $end, $args, 'impressions DESC, k ASC' ) as $row ) {
			$list[] = array(
				'placement'   => '' !== (string) $row->k ? (string) $row->k : self::NO_PLACEMENT,
				'impressions' => (int) $row->impressions,
				'clicks'      => (int) $row->clicks,
				'ctr'         => self::ctr( (int) $row->impressions, (int) $row->clicks ),
			);
		}

		return $list;
	}

	/**
	 * Impressions and clicks per placement and ad, in one query, most
	 * impressions first within each placement. NO_PLACEMENT as in
	 * by_placement(). Uses the same indexes as by_placement() (daily
	 * `date`, raw `created_at`), so hundreds of placements cost one query.
	 *
	 * @since 3.2.0
	 *
	 * @param string $start First site day (Y-m-d), or ''.
	 * @param string $end   Last site day (Y-m-d), or ''.
	 * @param array<string, mixed> $args  Scope, see totals().
	 * @return array<int, array{placement:string, ad_id:int, impressions:int, clicks:int}>
	 */
	public static function by_placement_and_ad( $start = '', $end = '', array $args = array() ) {
		$list = array();
		foreach ( self::merged( 'placement_ad', $start, $end, $args, 'k ASC, impressions DESC, k2 ASC' ) as $row ) {
			$list[] = array(
				'placement'   => '' !== (string) $row->k ? (string) $row->k : self::NO_PLACEMENT,
				'ad_id'       => (int) $row->k2,
				'impressions' => (int) $row->impressions,
				'clicks'      => (int) $row->clicks,
			);
		}

		return $list;
	}

	/**
	 * Ads with the most impressions in a range, sorted and paged in SQL.
	 *
	 * @since 3.2.0
	 *
	 * @param string $start  First site day (Y-m-d), or ''.
	 * @param string $end    Last site day (Y-m-d), or ''.
	 * @param int    $limit  Rows to return (1-500).
	 * @param int    $offset Rows to skip.
	 * @param array<string, mixed> $args   Scope, see totals().
	 * @return array<int, array{ad_id:int, impressions:int, clicks:int, ctr:float}>
	 */
	public static function top_ads( $start = '', $end = '', $limit = 10, $offset = 0, array $args = array() ) {
		global $wpdb;

		$page = $wpdb->prepare( ' LIMIT %d OFFSET %d', min( 500, max( 1, (int) $limit ) ), max( 0, (int) $offset ) );

		$list = array();
		foreach ( self::merged( 'ad', $start, $end, $args, 'impressions DESC, k ASC', $page ) as $row ) {
			$list[] = array(
				'ad_id'       => (int) $row->k,
				'impressions' => (int) $row->impressions,
				'clicks'      => (int) $row->clicks,
				'ctr'         => self::ctr( (int) $row->impressions, (int) $row->clicks ),
			);
		}

		return $list;
	}

	/**
	 * Site-wide totals and the top ads by impressions for a date range.
	 *
	 * @since 3.2.0
	 *
	 * @param string $start First site day (Y-m-d), or ''.
	 * @param string $end   Last site day (Y-m-d), or ''.
	 * @param int    $limit Top ads to return.
	 * @return array{impressions:int, clicks:int, ctr:float, top_ads:array<int, array{ad_id:int, title:string, impressions:int}>}
	 */
	public static function overview( $start = '', $end = '', $limit = 10 ) {
		$totals = self::totals( $start, $end );
		$top    = array_filter(
			self::top_ads( $start, $end, max( 1, (int) $limit ) ),
			static function ( $ad ) {
				return $ad['impressions'] > 0;
			}
		);

		_prime_post_caches( wp_list_pluck( $top, 'ad_id' ), false, false );

		$top_ads = array();
		foreach ( $top as $ad ) {
			$top_ads[] = array(
				'ad_id'       => $ad['ad_id'],
				'title'       => get_the_title( $ad['ad_id'] ),
				'impressions' => $ad['impressions'],
			);
		}

		return array(
			'impressions' => $totals['impressions'],
			'clicks'      => $totals['clicks'],
			'ctr'         => $totals['ctr'],
			'top_ads'     => $top_ads,
		);
	}

	/**
	 * One ad's totals for a date range, with the placement breakdown.
	 *
	 * @since 3.2.0
	 *
	 * @param int    $ad_id Ad ID.
	 * @param string $start First site day (Y-m-d), or ''.
	 * @param string $end   Last site day (Y-m-d), or ''.
	 * @return array{impressions:int, clicks:int, ctr:float, by_placement:array<int, array{placement:string, impressions:int, clicks:int, ctr:float}>}
	 */
	public static function ad_stats( $ad_id, $start = '', $end = '' ) {
		$args   = array( 'ad_ids' => array( (int) $ad_id ) );
		$totals = self::totals( $start, $end, $args );

		return array(
			'impressions'  => $totals['impressions'],
			'clicks'       => $totals['clicks'],
			'ctr'          => $totals['ctr'],
			'by_placement' => self::by_placement( $start, $end, $args ),
		);
	}

	/**
	 * Impressions and clicks per device type, country or browser. Raw
	 * events only: the daily table keeps no such detail, so this covers the
	 * days raw rows are kept (retention_days()).
	 *
	 * @since 3.2.0
	 *
	 * @param string $column device_type | country | browser.
	 * @param string $start  First site day (Y-m-d), or ''.
	 * @param string $end    Last site day (Y-m-d), or ''.
	 * @param array<string, mixed> $args   Scope, see totals().
	 * @return array<int, array{value:string, impressions:int, clicks:int}> Most impressions first; empty for an unknown column.
	 */
	public static function raw_breakdown( $column, $start = '', $end = '', array $args = array() ) {
		global $wpdb;

		if ( ! in_array( $column, array( 'device_type', 'country', 'browser' ), true ) ) {
			return array();
		}

		$where = self::raw_where( $start, $end, $args );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- plugin table; $column allow-listed above; WHERE prepared by raw_where().
		$rows = $wpdb->get_results(
			"SELECT COALESCE( {$column}, '' ) AS k, SUM( event_type = 'impression' ) AS impressions, SUM( event_type = 'click' ) AS clicks
			FROM {$wpdb->prefix}wbam_analytics WHERE {$where} GROUP BY k ORDER BY impressions DESC, k ASC"
		);
		// phpcs:enable

		$list = array();
		foreach ( (array) $rows as $row ) {
			$list[] = array(
				'value'       => (string) $row->k,
				'impressions' => (int) $row->impressions,
				'clicks'      => (int) $row->clicks,
			);
		}

		return $list;
	}

	/**
	 * Impressions and clicks per site day per ad, newest day first, merging
	 * the daily rows with the raw events not yet summed into them, so today
	 * is included. Paged in SQL for exports.
	 *
	 * @since 3.2.0
	 *
	 * @param string $start  First site day (Y-m-d), or ''.
	 * @param string $end    Last site day (Y-m-d), or ''.
	 * @param array<string, mixed> $args   Scope, see totals().
	 * @param int    $limit  Rows to return (1-5000).
	 * @param int    $offset Rows to skip.
	 * @return array<int, array{date:string, ad_id:int, impressions:int, clicks:int, unique_impressions:int}>
	 */
	public static function ad_day_grid( $start = '', $end = '', array $args = array(), $limit = 1000, $offset = 0 ) {
		global $wpdb;

		$page = $wpdb->prepare( ' LIMIT %d OFFSET %d', min( 5000, max( 1, (int) $limit ) ), max( 0, (int) $offset ) );

		$list = array();
		foreach ( self::merged( 'day_ad', $start, $end, $args, 'k DESC, k2 ASC', $page ) as $row ) {
			$list[] = array(
				'date'               => (string) $row->k,
				'ad_id'              => (int) $row->k2,
				'impressions'        => (int) $row->impressions,
				'clicks'             => (int) $row->clicks,
				'unique_impressions' => (int) $row->unique_impressions,
			);
		}

		return $list;
	}

	/**
	 * Row-level events, newest first: the delivery evidence behind a
	 * campaign's bill and the owner's impression audit. Raw rows only, so
	 * this covers the days raw rows are kept (retention_days()).
	 *
	 * @since 3.2.0
	 *
	 * @param string $start  First site day (Y-m-d), or ''.
	 * @param string $end    Last site day (Y-m-d), or ''.
	 * @param array<string, mixed> $args   Scope, see totals(), plus `event_types` (string[] of impression | click).
	 * @param int    $limit  Rows to return (1-500).
	 * @param int    $offset Rows to skip.
	 * @return array<int, array{ad_id:int, campaign_id:int, event_type:string, placement:string, created_at:string, visitor_hash:string, invalid:bool}>
	 */
	public static function raw_events( $start = '', $end = '', array $args = array(), $limit = 100, $offset = 0 ) {
		global $wpdb;

		$where = self::raw_events_where( $start, $end, $args );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- plugin table; WHERE prepared by raw_where(), event types allow-listed above.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ad_id, campaign_id, event_type, COALESCE( placement, '' ) AS placement, created_at,
					COALESCE( NULLIF( visitor_hash, '' ), ip_hash, '' ) AS visitor_hash, invalid
				FROM {$wpdb->prefix}wbam_analytics WHERE {$where} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d",
				min( 500, max( 1, (int) $limit ) ),
				max( 0, (int) $offset )
			)
		);
		// phpcs:enable

		return array_map( array( __CLASS__, 'event_row' ), (array) $rows );
	}

	/**
	 * One raw_events() row as the callers read it.
	 *
	 * @param \stdClass $row Row from the raw events SELECT.
	 * @return array{ad_id:int, campaign_id:int, event_type:string, placement:string, created_at:string, visitor_hash:string, invalid:bool}
	 */
	private static function event_row( $row ) {
		return array(
			'ad_id'        => (int) $row->ad_id,
			'campaign_id'  => (int) $row->campaign_id,
			'event_type'   => (string) $row->event_type,
			'placement'    => '' !== (string) $row->placement ? (string) $row->placement : self::NO_PLACEMENT,
			'created_at'   => (string) $row->created_at,
			'visitor_hash' => (string) $row->visitor_hash,
			'invalid'      => (bool) $row->invalid,
		);
	}

	/**
	 * The newest raw events of several campaigns at once, $limit each: the
	 * delivery evidence for a page of campaigns in one round trip (one
	 * index-backed SELECT per campaign, joined with UNION ALL), so a list
	 * never runs a query per row. Rows as raw_events().
	 *
	 * @since 3.2.0
	 *
	 * @param string                  $start First site day (Y-m-d), or ''.
	 * @param array<int, string[]>    $types Campaign ID => event types it is billed by (impression | click).
	 * @param int                     $limit Rows per campaign (1-500).
	 * @return array<int, array<int, array{ad_id:int, campaign_id:int, event_type:string, placement:string, created_at:string, visitor_hash:string, invalid:bool}>> Keyed by campaign ID, newest first.
	 */
	public static function raw_events_by_campaign( $start, array $types, $limit = 50 ) {
		global $wpdb;

		$parts = array();
		foreach ( $types as $campaign_id => $event_types ) {
			$event_types = array_values( array_intersect( array( 'impression', 'click' ), (array) $event_types ) );
			if ( (int) $campaign_id <= 0 || ! $event_types ) {
				continue;
			}
			$where = self::raw_events_where(
				$start,
				'',
				array(
					'event_types' => $event_types,
					'scope_sql'   => $wpdb->prepare( ' AND campaign_id = %d', (int) $campaign_id ),
				)
			);
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- plugin table; WHERE prepared by raw_events_where().
			$parts[] = $wpdb->prepare(
				"( SELECT id, ad_id, campaign_id, event_type, COALESCE( placement, '' ) AS placement, created_at,
					COALESCE( NULLIF( visitor_hash, '' ), ip_hash, '' ) AS visitor_hash, invalid
				FROM {$wpdb->prefix}wbam_analytics WHERE {$where} ORDER BY created_at DESC, id DESC LIMIT %d )",
				min( 500, max( 1, (int) $limit ) )
			);
			// phpcs:enable
		}

		$out = array_fill_keys( array_map( 'intval', array_keys( $types ) ), array() );
		if ( ! $parts ) {
			return $out;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- every part prepared above.
		$rows = $wpdb->get_results( implode( ' UNION ALL ', $parts ) . ' ORDER BY created_at DESC, id DESC' );
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row->campaign_id ][] = self::event_row( $row );
		}

		return $out;
	}

	/**
	 * Every raw event raw_events() would list for the same arguments, counted
	 * per campaign, event type and invalid flag: the whole window, not one
	 * page, so a paged list can show "N of M" and totals that match its CSV.
	 * One query on the `created_at` index (plus `campaign_id` when the
	 * caller scopes by campaign).
	 *
	 * @since 3.2.0
	 *
	 * @param string $start First site day (Y-m-d), or ''.
	 * @param string $end   Last site day (Y-m-d), or ''.
	 * @param array<string, mixed> $args  As raw_events().
	 * @return array<int, array{campaign_id:int, event_type:string, invalid:bool, events:int}>
	 */
	public static function raw_event_counts( $start = '', $end = '', array $args = array() ) {
		global $wpdb;

		$where = self::raw_events_where( $start, $end, $args );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- plugin table; WHERE prepared by raw_events_where().
		$rows = $wpdb->get_results(
			"SELECT campaign_id, event_type, invalid, COUNT(*) AS events
			FROM {$wpdb->prefix}wbam_analytics WHERE {$where} GROUP BY campaign_id, event_type, invalid"
		);
		// phpcs:enable

		$list = array();
		foreach ( (array) $rows as $row ) {
			$list[] = array(
				'campaign_id' => (int) $row->campaign_id,
				'event_type'  => (string) $row->event_type,
				'invalid'     => (bool) $row->invalid,
				'events'      => (int) $row->events,
			);
		}

		return $list;
	}

	/**
	 * WHERE clause shared by raw_events() and raw_event_counts(), so a
	 * page and its count always describe the same rows.
	 *
	 * @param string $start First site day (Y-m-d), or ''.
	 * @param string $end   Last site day (Y-m-d), or ''.
	 * @param array<string, mixed> $args  As raw_events().
	 * @return string
	 */
	private static function raw_events_where( $start, $end, array $args ) {
		$where = self::raw_where( $start, $end, $args, false );
		$types = array_values( array_intersect( array( 'impression', 'click' ), (array) ( $args['event_types'] ?? array() ) ) );
		if ( $types ) {
			$where .= " AND event_type IN ('" . implode( "','", $types ) . "')";
		}

		return $where;
	}

	/**
	 * Distinct visitors who saw any ad in scope. Raw rows only: the daily
	 * table is per ad and cannot give a cross-ad distinct count.
	 *
	 * @since 3.2.0
	 *
	 * @param string $start First site day (Y-m-d), or ''.
	 * @param string $end   Last site day (Y-m-d), or ''.
	 * @param array<string, mixed> $args  Scope, see totals().
	 * @return array{visitors:int|null, ad_visitor_pairs:int, period_visitors:int|null}
	 *     visitors: distinct daily visitor hashes, null when the range has no raw rows;
	 *     ad_visitor_pairs: distinct (ad, visitor) pairs, for "ads per visitor";
	 *     period_visitors: distinct monthly visitor ids, null when no row carries one.
	 */
	public static function unique_visitors( $start = '', $end = '', array $args = array() ) {
		global $wpdb;

		$where   = self::raw_where( $start, $end, $args );
		$visitor = "CASE WHEN event_type = 'impression' THEN COALESCE( NULLIF( ip_hash, '' ), NULLIF( visitor_hash, '' ) ) END";

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- plugin table; WHERE prepared by raw_where().
		$row = $wpdb->get_row(
			"SELECT COUNT(*) AS n, COUNT( DISTINCT {$visitor} ) AS visitors,
				COUNT( DISTINCT CONCAT( ad_id, '|', {$visitor} ) ) AS pairs,
				COUNT( DISTINCT CASE WHEN event_type = 'impression' THEN NULLIF( visitor_id_hash, '' ) END ) AS period
			FROM {$wpdb->prefix}wbam_analytics WHERE {$where}"
		);
		// phpcs:enable

		$rows = $row ? (int) $row->n : 0;

		return array(
			'visitors'         => $rows ? (int) $row->visitors : null,
			'ad_visitor_pairs' => $rows ? (int) $row->pairs : 0,
			'period_visitors'  => $rows && (int) $row->period > 0 ? (int) $row->period : null,
		);
	}

	/**
	 * The one merge of wbam_analytics_daily and the raw events after the
	 * watermark, grouped by one key, in a single query.
	 *
	 * @param string $group '' (one row), 'ad', 'day', 'placement', 'day_ad' (k = day, k2 = ad) or 'placement_ad' (k = placement, k2 = ad).
	 * @param string $start First site day (Y-m-d), or ''.
	 * @param string $end   Last site day (Y-m-d), or ''.
	 * @param array<string, mixed> $args  Scope, see totals().
	 * @param string $order ORDER BY clause from code, or ''.
	 * @param string $page  Prepared LIMIT clause, or ''.
	 * @return array<int, object{k: string, k2: string, impressions: string, clicks: string, unique_impressions: string}> Rows from $wpdb->get_results().
	 */
	private static function merged( $group, $start, $end, array $args, $order = '', $page = '' ) {
		global $wpdb;

		$keys = array(
			''             => array( '0', '0', '0', '0' ),
			'ad'           => array( 'ad_id', 'ad_id', '0', '0' ),
			'day'          => array( 'date', wbam_sql_site_date( 'created_at' ), '0', '0' ),
			'placement'    => array( 'placement', "COALESCE( placement, '' )", '0', '0' ),
			'day_ad'       => array( 'date', wbam_sql_site_date( 'created_at' ), 'ad_id', 'ad_id' ),
			'placement_ad' => array( 'placement', "COALESCE( placement, '' )", 'ad_id', 'ad_id' ),
		);
		list( $daily_key, $raw_key, $daily_k2, $raw_k2 ) = $keys[ $group ];

		$daily_where = self::daily_where( $start, $end, $args );
		$raw_where   = self::raw_where( $start, $end, $args ) . self::unrolled_sql();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- plugin tables; keys and order come from code; both WHERE clauses and the LIMIT are prepared.
		$rows = $wpdb->get_results(
			"SELECT k, k2, SUM( impressions ) AS impressions, SUM( clicks ) AS clicks, SUM( uniq ) AS unique_impressions FROM (
				SELECT {$daily_key} AS k, {$daily_k2} AS k2, SUM( impressions ) AS impressions, SUM( clicks ) AS clicks, SUM( unique_impressions ) AS uniq
				FROM {$wpdb->prefix}wbam_analytics_daily WHERE {$daily_where} GROUP BY k, k2
				UNION ALL
				SELECT {$raw_key} AS k, {$raw_k2} AS k2, SUM( event_type = 'impression' ), SUM( event_type = 'click' ),
					COUNT( DISTINCT CASE WHEN event_type = 'impression' THEN COALESCE( NULLIF( visitor_hash, '' ), ip_hash ) END )
				FROM {$wpdb->prefix}wbam_analytics WHERE {$raw_where} GROUP BY k, k2
			) merged GROUP BY k, k2 HAVING SUM( impressions ) > 0 OR SUM( clicks ) > 0"
			. ( $order ? " ORDER BY {$order}" : '' ) . $page
		);
		// phpcs:enable

		return (array) $rows;
	}

	/**
	 * Prepared WHERE clause (without "WHERE") for daily rows between two
	 * site days, plus the scope.
	 *
	 * @param string $start First site day (Y-m-d), or ''.
	 * @param string $end   Last site day (Y-m-d), or ''.
	 * @param array<string, mixed> $args  Scope, see totals().
	 * @return string
	 */
	private static function daily_where( $start, $end, array $args ) {
		global $wpdb;

		$start = self::day( $start );
		$end   = self::day( $end );
		$where = '1=1';
		if ( '' !== $start ) {
			$where .= $wpdb->prepare( ' AND date >= %s', $start );
		}
		if ( '' !== $end ) {
			$where .= $wpdb->prepare( ' AND date <= %s', $end );
		}

		return $where . self::scope_where( $args, 'placement' );
	}

	/**
	 * Prepared WHERE clause (without "WHERE") for raw impression/click
	 * events between two site days, plus the scope. created_at is UTC, so
	 * the site days are converted to their UTC bounds.
	 *
	 * Events over the billable cap (invalid = 1) are left out, so every
	 * report counts what the campaign counts; only raw_events() asks for
	 * them, to list them as left out.
	 *
	 * @param string $start       First site day (Y-m-d), or ''.
	 * @param string $end         Last site day (Y-m-d), or ''.
	 * @param array<string, mixed> $args        Scope, see totals().
	 * @param bool   $valid_only  Leave out events over the billable cap.
	 * @return string
	 */
	private static function raw_where( $start, $end, array $args, $valid_only = true ) {
		global $wpdb;

		$start = self::day( $start );
		$end   = self::day( $end );
		$where = "event_type IN ('impression','click')" . ( $valid_only ? ' AND invalid = 0' : '' );
		if ( '' !== $start ) {
			$where .= $wpdb->prepare( ' AND created_at >= %s', wbam_site_day_utc_bounds( $start, $start )[0] );
		}
		if ( '' !== $end ) {
			$where .= $wpdb->prepare( ' AND created_at <= %s', wbam_site_day_utc_bounds( $end, $end )[1] );
		}

		return $where . self::scope_where( $args, "COALESCE( placement, '' )" );
	}

	/**
	 * Ad, placement and caller scope as a prepared fragment starting
	 * " AND ", or ''.
	 *
	 * @param array<string, mixed> $args             Scope, see totals().
	 * @param string $placement_column Placement expression of the table, from code.
	 * @return string
	 */
	private static function scope_where( array $args, $placement_column ) {
		global $wpdb;

		$sql = '';

		if ( ! empty( $args['ad_ids'] ) ) {
			$ad_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $args['ad_ids'] ) ) ) );
			// Ids that are all invalid scope to nothing, not to every ad.
			$sql .= $ad_ids ? ' AND ad_id IN (' . implode( ',', $ad_ids ) . ')' : ' AND 1=0';
		}
		if ( isset( $args['placement'] ) && is_string( $args['placement'] ) ) {
			$sql .= $wpdb->prepare( " AND {$placement_column} = %s", $args['placement'] ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- column expression from code.
		}
		if ( ! empty( $args['scope_sql'] ) && is_string( $args['scope_sql'] ) && 0 === strpos( $args['scope_sql'], ' AND ' ) ) {
			// Prepared by the caller (Pro's author or campaign scope); it may
			// name only ad_id and campaign_id, which both tables share.
			$sql .= $args['scope_sql'];
		}

		return $sql;
	}

	/**
	 * A site day as Y-m-d, or '' for anything else.
	 *
	 * @param mixed $day Candidate.
	 * @return string
	 */
	private static function day( $day ) {
		return is_string( $day ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ? $day : '';
	}

	/**
	 * Click-through rate as a percentage, two decimals.
	 *
	 * @since 3.2.0
	 * @param int $impressions Impressions.
	 * @param int $clicks      Clicks.
	 * @return float
	 */
	public static function ctr( $impressions, $clicks ) {
		return $impressions > 0 ? round( $clicks / $impressions * 100, 2 ) : 0.0;
	}

	/**
	 * Name of the NO_PLACEMENT row on every report and export.
	 *
	 * @since 3.2.0
	 * @return string
	 */
	public static function no_placement_label() {
		return __( 'Earlier (placement not recorded)', 'wb-ads-rotator-with-split-test' );
	}

	/**
	 * The watermark and cutoffs are site-calendar midnights ('Y-m-d 00:00:00'
	 * in the site's zone); raw created_at is UTC (docs/standards/dates.md).
	 * This is that site midnight as a UTC moment, for comparing the two.
	 *
	 * @since 3.2.0
	 * @param string $site_midnight Site-local 'Y-m-d 00:00:00'.
	 * @return string UTC 'Y-m-d H:i:s'.
	 */
	public static function utc_start_of( $site_midnight ) {
		$day = substr( (string) $site_midnight, 0, 10 );
		return wbam_site_day_utc_bounds( $day, $day )[0];
	}

	/**
	 * The watermark as a UTC moment, for comparing with raw created_at, or ''.
	 *
	 * @since 3.2.0
	 * @return string UTC 'Y-m-d H:i:s' or ''.
	 */
	public static function rolled_before_utc() {
		$before = self::rolled_before();
		return '' === $before ? '' : self::utc_start_of( $before );
	}

	/**
	 * Start of the first day whose raw rows are not yet in the daily table,
	 * or '' when every raw row is uncounted there.
	 *
	 * @since 3.2.0
	 * @return string 'Y-m-d 00:00:00' or ''.
	 */
	public static function rolled_before() {
		$value = (string) get_option( self::ROLLED_OPTION, '' );
		return preg_match( '/^\d{4}-\d{2}-\d{2} 00:00:00$/', $value ) ? $value : '';
	}

	/**
	 * Prepared " AND {column} >= ..." fragment that keeps a raw-events query
	 * off the rows already summed into the daily table, or ''. Append it to
	 * any raw query whose result is added to wbam_analytics_daily.
	 *
	 * @since 3.2.0
	 * @param string $column Raw timestamp column, e.g. 'created_at' or 'a.created_at'.
	 * @return string
	 */
	public static function unrolled_sql( $column = 'created_at' ) {
		global $wpdb;

		$from = self::rolled_before();
		if ( '' === $from || ! preg_match( '/^([a-z_]+\.)?[a-z_]+$/', $column ) ) {
			return '';
		}

		return $wpdb->prepare( " AND {$column} >= %s", self::utc_start_of( $from ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- column whitelisted above.
	}

	/**
	 * Sum every raw row before $before into the daily table and advance the
	 * watermark, keeping the raw rows. One transaction, so a day is either
	 * summed and marked or neither; running it again for the same $before
	 * adds nothing. Used by Pro's daily aggregation.
	 *
	 * @since 3.2.0
	 * @param string $before 'Y-m-d 00:00:00', site time.
	 * @return bool False when the sum failed; the watermark is unchanged.
	 */
	public static function roll_up_before( $before ) {
		global $wpdb;

		$from = self::rolled_before();
		if ( '' !== $from && $before <= $from ) {
			return true;
		}

		$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		if ( false === self::sum_into_daily( $before ) ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return false;
		}

		update_option( self::ROLLED_OPTION, $before, false );
		$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		return true;
	}

	/**
	 * Add raw rows before $before (and not already summed, see
	 * rolled_before()) into wbam_analytics_daily, one row per ad, site day
	 * and placement (a raw row without one goes to placement '').
	 * Adds to an existing row rather than replacing it. Unique counts take
	 * the larger of the two, so they are a lower bound when a day is summed
	 * in parts.
	 *
	 * @param string $before Exclusive upper bound on created_at.
	 * @param int    $max_id Highest raw id to include, 0 for no limit.
	 * @return int|false Rows affected, false on error.
	 */
	private static function sum_into_daily( $before, $max_id = 0 ) {
		global $wpdb;

		$raw   = $wpdb->prefix . 'wbam_analytics';
		$daily = $wpdb->prefix . 'wbam_analytics_daily';
		// Events over the billable cap are not counted anywhere, so they are
		// not summed either.
		$where = $wpdb->prepare( 'created_at < %s', self::utc_start_of( $before ) ) . ' AND invalid = 0' . self::unrolled_sql();
		if ( $max_id > 0 ) {
			$where .= $wpdb->prepare( ' AND id <= %d', $max_id );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- plugin tables from $wpdb->prefix; $where is prepared above.
		$result = $wpdb->query(
			"INSERT INTO {$daily} ( ad_id, campaign_id, date, placement, impressions, clicks, unique_impressions, unique_clicks )
			SELECT ad_id, MAX(campaign_id), " . wbam_sql_site_date( 'created_at' ) . ", COALESCE( placement, '' ),
				SUM( event_type = 'impression' ), SUM( event_type = 'click' ),
				COUNT( DISTINCT CASE WHEN event_type = 'impression' THEN COALESCE( NULLIF( visitor_hash, '' ), ip_hash ) END ),
				COUNT( DISTINCT CASE WHEN event_type = 'click' THEN COALESCE( NULLIF( visitor_hash, '' ), ip_hash ) END )
			FROM {$raw}
			WHERE {$where}
			GROUP BY ad_id, " . wbam_sql_site_date( 'created_at' ) . ", COALESCE( placement, '' )
			ON DUPLICATE KEY UPDATE
				impressions = impressions + VALUES(impressions),
				clicks = clicks + VALUES(clicks),
				unique_impressions = GREATEST( unique_impressions, VALUES(unique_impressions) ),
				unique_clicks = GREATEST( unique_clicks, VALUES(unique_clicks) )"
		);
		// phpcs:enable

		return $result;
	}

	/**
	 * Cron callback.
	 *
	 * @return void
	 */
	public static function run() {
		// Expired rate-limit and claim rows, whoever wrote them: batch after
		// batch until none is full, within 5 seconds, so a burst of traffic
		// drains within a day even when the site goes quiet after it.
		// A run that stops on the budget with batches still full comes back.
		$until = microtime( true ) + 5;
		do {
			$full = 1000 <= \WBAM\Frontend\Frontend::prune_rate_limits( 1000 );
		} while ( $full && microtime( true ) < $until );

		// Pro rolls up raw events itself.
		$more = $full || ( ! defined( 'WBAM_PRO_VERSION' ) && self::rollup_batch() );
		if ( ! $more ) {
			return;
		}

		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::HOOK, array(), 'wbam' );
		} else {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::HOOK );
		}
	}

	/**
	 * Roll up one batch of expired raw events.
	 *
	 * The batch is an id range, so the sum and the delete cover exactly the
	 * same rows, inside one transaction: a run that dies half-way cannot
	 * count a row twice. Unique counts take the larger of two batches that
	 * share a day, so they are a lower bound when a day spans batches.
	 *
	 * @return bool True when more expired rows remain.
	 */
	public static function rollup_batch() {
		global $wpdb;

		$raw = $wpdb->prefix . 'wbam_analytics';
		$day = wbam_format_datetime( gmdate( 'Y-m-d H:i:s', time() - self::retention_days() * DAY_IN_SECONDS ), 'Y-m-d 00:00:00' );
		if ( '' === $day ) {
			return false;
		}
		$cutoff = self::utc_start_of( $day );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- plugin tables from $wpdb->prefix; values bound.
		$max_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MAX(id) FROM ( SELECT id FROM {$raw} WHERE created_at < %s ORDER BY id LIMIT %d ) batch",
				$cutoff,
				self::BATCH_SIZE
			)
		);

		if ( ! $max_id ) {
			return false;
		}

		$wpdb->query( 'START TRANSACTION' );

		// Rows before the watermark were summed by Pro's aggregation: delete
		// them without adding them again.
		$summed = self::sum_into_daily( $cutoff, $max_id );

		$deleted = false === $summed ? false : $wpdb->query( $wpdb->prepare( "DELETE FROM {$raw} WHERE id <= %d AND created_at < %s", $max_id, $cutoff ) );

		if ( false === $deleted ) {
			$wpdb->query( 'ROLLBACK' );
			return false;
		}

		$wpdb->query( 'COMMIT' );

		$more = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$raw} WHERE created_at < %s LIMIT 1", $cutoff ) );
		// phpcs:enable

		return $more;
	}
}
