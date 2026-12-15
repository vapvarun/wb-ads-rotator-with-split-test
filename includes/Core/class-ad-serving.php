<?php
/**
 * Page-cache support: when an ad starts or stops serving, drop what WordPress
 * and the site's page cache hold for it.
 *
 * Owner guidance (card 10579127365): follow what WordPress offers, add
 * support, no cache layer of our own. So every serving change runs
 * clean_post_cache() on the ad, moves the `wbam_ads` last_changed token
 * (the placement reads are keyed on it), fires `wbam_ad_serving_changed`
 * and, once per request, asks the active page-cache plugin to purge.
 *
 * Changes are caught where WordPress records them, so every writer is
 * covered without calling this class: the `_wbam_enabled` meta (admin,
 * REST, abilities, Pro moderation, campaigns, suspension, A/B, folders),
 * the ad's post status (publish, draft, trash, delete) and the total view
 * cap. Start and end dates have no write at the moment they pass, so a
 * single cron event is set for each.
 *
 * @package WB_Ad_Manager
 * @since   3.2.0
 */

namespace WBAM\Core;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ad_Serving class.
 */
final class Ad_Serving {

	/**
	 * Object-cache group whose last_changed token keys the placement reads.
	 */
	const GROUP = 'wbam_ads';

	/**
	 * Cron hook run when an ad's start or end date passes.
	 */
	const EDGE_HOOK = 'wbam_ad_serving_edge';

	/**
	 * Every date edge an ad can have: its own run dates, and (Pro) its
	 * campaign's, scheduled by Campaign_Pacing.
	 */
	const EDGES = array( 'start', 'end', 'campaign_start', 'campaign_end' );

	/**
	 * Ad ID + reason pairs already announced in this request.
	 *
	 * @var array<string,bool>
	 */
	private static $announced = array();

	/**
	 * Whether the page-cache purge is already queued for shutdown.
	 *
	 * @var bool
	 */
	private static $purge_queued = false;

	/**
	 * Wire the listeners. Called from Plugin::setup_hooks().
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'added_post_meta', array( __CLASS__, 'on_meta' ), 10, 4 );
		add_action( 'updated_post_meta', array( __CLASS__, 'on_meta' ), 10, 4 );
		add_action( 'transition_post_status', array( __CLASS__, 'on_status' ), 10, 3 );
		add_action( 'delete_post', array( __CLASS__, 'on_delete' ), 10, 2 );
		add_action( 'wbam_ad_cap_reached', array( __CLASS__, 'on_cap_reached' ) );
		add_action( 'wbam_save_ad_meta', array( __CLASS__, 'schedule_date_edges' ) );
		add_action( self::EDGE_HOOK, array( __CLASS__, 'on_edge' ), 10, 2 );
	}

	/**
	 * Whether an ad may start serving. Free never blocks; Pro blocks an ad
	 * whose submission was rejected, sent back for changes, cancelled or is
	 * still unpaid. Every door that switches an ad on asks this, and
	 * Placement_Engine::render_ad() asks it again, so an ad switched on by
	 * any path (old data, a plugin, a direct meta write) still never shows.
	 *
	 * @since 3.2.1
	 * @param int $ad_id Ad ID.
	 * @return bool
	 */
	public static function can_go_live( $ad_id ) {
		/**
		 * Filter whether an ad may be switched on and served.
		 *
		 * @since 3.2.1
		 * @param bool $can   Whether the ad may go live. Default true.
		 * @param int  $ad_id Ad ID.
		 */
		return (bool) apply_filters( 'wbam_ad_can_enable', true, (int) $ad_id );
	}

	/**
	 * An ad's serving state changed: clear its caches, tell listeners, and
	 * queue one page-cache purge for the end of the request.
	 *
	 * @param int    $ad_id  Ad ID.
	 * @param string $reason Why: live, paused, unpublished, deleted, used_up,
	 *                       start, end, or what Pro passes (campaign_{status},
	 *                       campaign_start, campaign_end).
	 * @return void
	 */
	public static function changed( $ad_id, $reason ) {
		$ad_id = absint( $ad_id );
		if ( ! $ad_id ) {
			return;
		}

		clean_post_cache( $ad_id );
		wp_cache_set_last_changed( self::GROUP );

		$key = $ad_id . ':' . $reason;
		if ( isset( self::$announced[ $key ] ) ) {
			return;
		}
		self::$announced[ $key ] = true;

		/**
		 * Fires when an ad starts or stops serving: it went live, was paused
		 * or resumed, ended, used up its views, was rejected or taken down,
		 * or its advertiser was suspended. Hook it to purge a cache this
		 * plugin does not know (a CDN, a host cache).
		 *
		 * @since 3.2.0
		 * @param int    $ad_id  Ad ID.
		 * @param string $reason live, paused, unpublished, deleted, used_up,
		 *                       start, end; Pro adds campaign_{status},
		 *                       campaign_start and campaign_end.
		 */
		do_action( 'wbam_ad_serving_changed', $ad_id, (string) $reason );

		if ( ! self::$purge_queued ) {
			self::$purge_queued = true;
			// One purge per request, however many ads a bulk action changed.
			add_action( 'shutdown', array( __CLASS__, 'purge_page_cache' ) );
		}
	}

	/**
	 * Ask the active page-cache plugin to drop its pages. Ads show on every
	 * page, so it is a full purge. Each call is guarded: only a plugin that
	 * is present is called.
	 *
	 * @return void
	 */
	public static function purge_page_cache() {
		self::$purge_queued = false;

		/**
		 * Filter whether a serving change purges the site's page cache.
		 * Return false on a busy site that prefers its cache's own expiry.
		 *
		 * @since 3.2.0
		 * @param bool $purge Purge the page cache. Default true.
		 */
		if ( ! apply_filters( 'wbam_purge_page_cache', true ) ) {
			return;
		}

		// WP Rocket, W3 Total Cache, WP Super Cache, WP Fastest Cache,
		// SiteGround Optimizer, WP Engine's host cache.
		$purges = array( 'rocket_clean_domain', 'w3tc_flush_all', 'wp_cache_clear_cache', 'wpfc_clear_all_cache', 'sg_cachepress_purge_cache', array( 'WpeCommon', 'purge_varnish_cache' ) );
		foreach ( $purges as $purge ) {
			if ( is_callable( $purge ) ) {
				call_user_func( $purge );
			}
		}

		// LiteSpeed, Cloudflare (APO), Hummingbird, Breeze, Nginx Helper, Cache Enabler.
		foreach ( array( 'litespeed_purge_all', 'cloudflare_purge_everything', 'wphb_clear_page_cache', 'breeze_clear_all_cache', 'rt_nginx_helper_purge_all', 'cache_enabler_clear_complete_cache' ) as $action ) {
			if ( has_action( $action ) ) {
				do_action( $action ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the cache plugin's own purge action.
			}
		}
	}

	/**
	 * The Ad Status switch changed on a published ad.
	 *
	 * @param int    $meta_id    Meta ID.
	 * @param int    $object_id  Post ID.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value New value.
	 * @return void
	 */
	public static function on_meta( $meta_id, $object_id, $meta_key, $meta_value ) {
		if ( '_wbam_enabled' !== $meta_key || 'publish' !== get_post_status( $object_id ) || 'wbam-ad' !== get_post_type( $object_id ) ) {
			return;
		}
		self::changed( $object_id, '0' === (string) $meta_value ? 'paused' : 'live' );
	}

	/**
	 * An ad was published, or left published (draft, pending, trash).
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 * @return void
	 */
	public static function on_status( $new_status, $old_status, $post ) {
		if ( 'wbam-ad' !== $post->post_type || ( 'publish' === $new_status ) === ( 'publish' === $old_status ) ) {
			return;
		}
		self::changed( $post->ID, 'publish' === $new_status ? 'live' : 'unpublished' );
	}

	/**
	 * An ad was deleted for good. A published one leaves the page cache;
	 * any one, whatever its status, loses its date-edge events, which would
	 * otherwise sit in cron for an ad that no longer exists (card
	 * 10610264520). Trashing keeps them: a restored ad still starts and
	 * ends on its dates, and an edge on a trashed ad only purges once.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 * @return void
	 */
	public static function on_delete( $post_id, $post ) {
		if ( ! $post instanceof \WP_Post || 'wbam-ad' !== $post->post_type ) {
			return;
		}
		if ( 'publish' === $post->post_status ) {
			self::changed( $post_id, 'deleted' );
		}
		foreach ( self::EDGES as $edge ) {
			wp_clear_scheduled_hook( self::EDGE_HOOK, array( (int) $post_id, $edge ) );
		}
	}

	/**
	 * The ad used up its total view cap.
	 *
	 * @param int $ad_id Ad ID.
	 * @return void
	 */
	public static function on_cap_reached( $ad_id ) {
		self::changed( $ad_id, 'used_up' );
	}

	/**
	 * A start or end date passed.
	 *
	 * @param int    $ad_id Ad ID.
	 * @param string $edge  start, end, campaign_start or campaign_end.
	 * @return void
	 */
	public static function on_edge( $ad_id, $edge ) {
		self::changed( $ad_id, (string) $edge );
	}

	/**
	 * Set one cron event for the moment a date makes the ad start or stop.
	 * A past or empty time just clears the old event.
	 *
	 * @param int    $ad_id     Ad ID.
	 * @param string $edge      start, end, campaign_start or campaign_end.
	 * @param int    $timestamp Unix time, 0 for none.
	 * @return void
	 */
	public static function schedule_edge( $ad_id, $edge, $timestamp ) {
		$args = array( absint( $ad_id ), (string) $edge );
		wp_clear_scheduled_hook( self::EDGE_HOOK, $args );
		if ( $timestamp > time() ) {
			wp_schedule_single_event( (int) $timestamp, self::EDGE_HOOK, $args );
		}
	}

	/**
	 * On ad save: an event at the start of its start day and the end of
	 * its end day (site time zone), the same days Targeting_Engine checks.
	 *
	 * @param int $ad_id Ad ID.
	 * @return void
	 */
	public static function schedule_date_edges( $ad_id ) {
		$dates = Ad_Status::dates( $ad_id );
		$zone  = wp_timezone();

		$start = $dates['start'] ? date_create_immutable( $dates['start'] . ' 00:00:00', $zone ) : false;
		$end   = $dates['end'] ? date_create_immutable( $dates['end'] . ' 23:59:59', $zone ) : false;

		self::schedule_edge( $ad_id, 'start', $start ? $start->getTimestamp() : 0 );
		self::schedule_edge( $ad_id, 'end', $end ? $end->getTimestamp() + 1 : 0 );
	}
}
