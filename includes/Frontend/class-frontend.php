<?php
/**
 * Frontend Class
 *
 * @package WB_Ad_Manager
 * @since   1.0.0
 */

namespace WBAM\Frontend;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
use WBAM\Core\Settings_Helper;
use WBAM\Core\Privacy_Helper;
use WBAM\Core\Singleton;
use WBAM\Modules\Placements\Placement_Engine;

/**
 * Frontend class.
 */
class Frontend {

	use Singleton;

	/**
	 * Cache for table existence checks.
	 *
	 * @var array
	 */
	private static $table_cache = array();

	/**
	 * Initialize.
	 */
	public function init() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		// Safety net: a style enqueued after wp_head (e.g. from a widget or a
		// bbPress/BuddyPress hook rendered deep in the body) never gets
		// printed by WP core's default wp_print_styles pass. Print it once
		// more, late, if render_ad() turned it on this request.
		add_action( 'wp_footer', array( $this, 'print_late_style' ), 1 );
		add_action( 'wp_ajax_wbam_viewed', array( $this, 'handle_viewed' ) );
		add_action( 'wp_ajax_nopriv_wbam_viewed', array( $this, 'handle_viewed' ) );
		add_action( 'wp_ajax_wbam_track_click', array( $this, 'handle_click_tracking' ) );
		add_action( 'wp_ajax_nopriv_wbam_track_click', array( $this, 'handle_click_tracking' ) );
		add_action( 'wp_ajax_wbam_email_capture', array( $this, 'handle_email_capture' ) );
		add_action( 'wp_ajax_nopriv_wbam_email_capture', array( $this, 'handle_email_capture' ) );
		add_action( 'wp_head', array( $this, 'maybe_add_adsense_auto_ads' ) );
	}

	/**
	 * Register the frontend CSS/JS handles and decide, cheaply, whether
	 * this request should have them turned on in the head.
	 *
	 * Registration always runs (no HTTP cost - it just tells WP where the
	 * files are) so `render_ad()`'s safety net can enqueue an
	 * already-registered handle by name from any render path (widget,
	 * shortcode, block, template call) without knowing the URLs itself.
	 *
	 * The actual `wp_enqueue_*()` call only fires when this request is
	 * predicted to show an ad: a live ad in a site-wide slot (header,
	 * footer, sticky, popup - shows on every page), or a page-specific
	 * signal (singular content/paragraph/comment placement, an archive
	 * placement, or a block/shortcode already in the content). A visitor
	 * on a page with no ads and no site-wide slot loads neither file.
	 *
	 * @since 3.2.0 Split from the previous always-on enqueue_assets().
	 */
	public function enqueue_assets() {
		// frontend.css depends on handles registered on init; a style registry
		// rebuilt after init must not leave them dangling, or core drops the sheet.
		if ( ! wp_style_is( 'wbam-frontend-tokens', 'registered' ) ) {
			\WBAM\Core\Plugin::get_instance()->register_shared_assets();
		}
		if ( ! wp_style_is( 'wbam-lucide', 'registered' ) ) {
			wbam_register_lucide();
		}

		$frontend_css_url = wbam_asset_url( 'css/frontend.css' );

		wp_register_style(
			'wbam-frontend',
			$frontend_css_url,
			// No dashicons dependency: asset optimisers often remove dashicons
			// on the front end, and a missing dependency drops this whole
			// stylesheet, unstyling every ad (card 10548699993). Ad markup
			// uses wbam_icon() (Lucide) and needs no icon font. wbam-lucide
			// also holds the wbam-spin keyframe the loading spinner uses.
			array( 'wbam-frontend-tokens', 'wbam-lucide' ),
			WBAM_VERSION
		);
		// Load the RTL stylesheet (frontend-rtl.css / frontend-rtl.min.css) on RTL locales.
		// WP core's RTL swap needs the raw suffix string, derived here from the
		// URL wbam_asset_url() already resolved rather than re-checking SCRIPT_DEBUG.
		wp_style_add_data( 'wbam-frontend', 'rtl', 'replace' );
		wp_style_add_data( 'wbam-frontend', 'suffix', false !== strpos( $frontend_css_url, '.min.css' ) ? '.min' : '' );

		$theme_button = self::theme_button_color();
		if ( '' !== $theme_button ) {
			wp_add_inline_style( 'wbam-frontend-tokens', ':root{--wbam-theme-button:' . $theme_button . ';}' );
		}

		wp_register_script(
			'wbam-frontend',
			wbam_asset_url( 'js/frontend.js' ),
			array(),
			WBAM_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		wp_localize_script(
			'wbam-frontend',
			'wbamFrontend',
			// No nonce: this goes into cached HTML. Counting is keyed by the
			// slot key on each ad (see slot_key()).
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'error'   => __( 'An error occurred. Please try again.', 'wb-ads-rotator-with-split-test' ),
			)
		);

		if ( $this->should_preload_ad_assets() ) {
			$this->enqueue_render_time_assets();
		}
	}

	/**
	 * Cheap, request-time prediction of whether this page will show an ad,
	 * so the CSS/JS can go out in the head instead of waiting for the
	 * render-time safety net (which only reaches styles printed before
	 * `wp_head` via the late-print fallback in the footer).
	 *
	 * Reuses Placement_Engine::get_ads_for_placement()'s own 5-minute
	 * object cache - no new cache layer, per placement checked here.
	 *
	 * @since 3.2.0
	 * @return bool
	 */
	private function should_preload_ad_assets() {
		if ( is_admin() ) {
			return false;
		}

		$engine = Placement_Engine::get_instance();

		// A live ad in a site-wide slot shows on every page, so the CSS/JS
		// belongs in the head everywhere - checking this first also covers
		// the header/footer/sticky/popup placements themselves, several of
		// which render on hooks (`wp_body_open`, `wp_footer`) that fire
		// too late for a style to make the initial <head> print.
		foreach ( array( 'header', 'footer', 'sticky', 'popup' ) as $sitewide_id ) {
			if ( ! empty( $engine->get_ads_for_placement( $sitewide_id ) ) ) {
				return true;
			}
		}

		if ( is_singular() ) {
			foreach ( array( 'content', 'after_paragraph' ) as $placement_id ) {
				if ( ! empty( $engine->get_ads_for_placement( $placement_id ) ) ) {
					return true;
				}
			}

			if ( ! empty( $engine->get_ads_for_placement( 'comments' ) ) ) {
				return true;
			}

			$post = get_queried_object();
			if ( $post instanceof \WP_Post
				&& ( has_block( 'wb-ads/ad', $post ) || has_block( 'wb-ads/placement', $post )
					|| has_shortcode( $post->post_content, 'wbam_ad' ) || has_shortcode( $post->post_content, 'wbam_ads' ) )
			) {
				return true;
			}
		}

		if ( is_archive() || is_home() || is_search() ) {
			foreach ( array( 'before_archive', 'after_archive', 'between_posts' ) as $placement_id ) {
				if ( ! empty( $engine->get_ads_for_placement( $placement_id ) ) ) {
					return true;
				}
			}
		}

		// BuddyPress / bbPress screens carry their own placements (profile,
		// group, activity, forum, topic) which render through the same
		// render_ad() funnel as everything else; asking each one here would
		// duplicate that placement's own eligibility rules. wbam_placements_init.
		if ( ( function_exists( 'is_buddypress' ) && is_buddypress() )
			|| ( function_exists( 'is_bbpress' ) && is_bbpress() )
		) {
			foreach ( array( 'bbpress' ) as $placement_id ) {
				if ( ! empty( $engine->get_ads_for_placement( $placement_id ) ) ) {
					return true;
				}
			}
		}

		// A classic sidebar renders after wp_head, so the render-time safety
		// net would print the CSS in the footer and the ad would flash
		// unstyled. An active WB Ad widget, or a block widget holding a WB Ad
		// block or shortcode, preloads it. Block-theme template parts render
		// before wp_head, where the safety net already reaches the head.
		if ( is_active_widget( false, false, 'wbam_ad_widget', true ) ) {
			return true;
		}
		foreach ( (array) get_option( 'widget_block', array() ) as $number => $instance ) {
			$content = is_array( $instance ) && isset( $instance['content'] ) ? (string) $instance['content'] : '';
			if ( ( false !== strpos( $content, 'wp:wb-ads/' ) || false !== strpos( $content, '[wbam_ad' ) )
				&& is_active_widget( false, 'block-' . $number, 'block', true )
			) {
				return true;
			}
		}

		/**
		 * Whether this request should preload the frontend ad CSS/JS in the
		 * head even though none of the built-in signals matched - e.g. a
		 * theme template that calls `do_shortcode('[wbam_ad id="1"]')`
		 * outside post_content, where has_shortcode() cannot see it.
		 *
		 * @since 3.2.0
		 * @param bool $preload Whether to preload.
		 */
		return (bool) apply_filters( 'wbam_preload_frontend_assets', false );
	}

	/**
	 * Turn on the already-registered frontend CSS/JS.
	 *
	 * The single place every render path funnels through
	 * (Placement_Engine::render_ad()) calls this the moment it actually
	 * produces ad output, so a widget, shortcode, block or template call
	 * that `should_preload_ad_assets()` could not predict still gets its
	 * ad styled. Idempotent - safe to call on every render.
	 *
	 * @since 3.2.0
	 * @return void
	 */
	public function enqueue_render_time_assets() {
		if ( is_admin() ) {
			return;
		}

		wp_enqueue_style( 'wbam-frontend' );
		wp_enqueue_script( 'wbam-frontend' );
	}

	/**
	 * Print the frontend stylesheet again in the footer if it was turned on
	 * after `wp_head` already ran (the render-time safety net firing from a
	 * widget or a hook deep in the body). WP core only auto-prints styles
	 * enqueued before `wp_print_styles` fires on `wp_head`; anything queued
	 * later is otherwise silently dropped from the page.
	 *
	 * @since 3.2.0
	 * @return void
	 */
	public function print_late_style() {
		if ( wp_style_is( 'wbam-frontend', 'enqueued' ) && ! wp_style_is( 'wbam-frontend', 'done' ) ) {
			wp_print_styles( array( 'wbam-frontend' ) );
		}
	}

	/**
	 * The block theme's button background from theme.json, as a CSS colour,
	 * so --wbam-accent follows the theme's own buttons. '' on classic
	 * themes (global styles there return core's default #32373c, not the
	 * theme's colour) and for gradients or anything that is not a colour.
	 *
	 * @return string
	 */
	private static function theme_button_color() {
		if ( ! wp_is_block_theme() ) {
			return '';
		}

		$value = wp_get_global_styles( array( 'elements', 'button', 'color', 'background' ) );
		if ( ! is_string( $value ) ) {
			return '';
		}

		// theme.json shorthand: var:preset|color|contrast.
		if ( preg_match( '/^var:preset\|color\|([a-z0-9-]+)$/', $value, $match ) ) {
			return 'var(--wp--preset--color--' . $match[1] . ')';
		}

		return preg_match( '/^(#[0-9a-f]{3,8}|var\(--wp--preset--color--[a-z0-9-]+\))$/i', $value ) ? $value : '';
	}

	/**
	 * Add AdSense Auto Ads script to head if enabled.
	 */
	public function maybe_add_adsense_auto_ads() {
		// Check if Auto Ads is enabled.
		if ( ! Settings_Helper::is_enabled( 'adsense_auto_ads' ) ) {
			return;
		}

		// Get Publisher ID.
		$publisher_id = Settings_Helper::get( 'adsense_publisher_id', '' );
		if ( empty( $publisher_id ) ) {
			return;
		}

		// GDPR: Check consent before loading third-party scripts.
		if ( ! Privacy_Helper::has_consent( 'marketing' ) ) {
			return;
		}

		// Enqueue AdSense script properly with async and crossorigin attributes.
		$adsense_url = add_query_arg( 'client', $publisher_id, 'https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js' );
		wp_enqueue_script( 'wbam-adsense', $adsense_url, array(), null, false ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion

		// Add async and crossorigin attributes via filter.
		add_filter( 'script_loader_tag', array( $this, 'add_adsense_script_attributes' ), 10, 2 );
	}

	/**
	 * Add async and crossorigin attributes to AdSense script tag.
	 *
	 * @param string $tag    Script tag HTML.
	 * @param string $handle Script handle.
	 * @return string Modified script tag.
	 */
	public function add_adsense_script_attributes( $tag, $handle ) {
		if ( 'wbam-adsense' !== $handle ) {
			return $tag;
		}

		// Add async and crossorigin attributes.
		$tag = str_replace( ' src=', ' async crossorigin="anonymous" src=', $tag );

		return $tag;
	}

	/**
	 * Option holding the secret the slot keys are signed with. Created on
	 * install and upgrade, never shown; rotated only by Pro's Tools > Repair.
	 */
	const SLOT_KEY_OPTION = 'wbam_slot_key_secret';

	/**
	 * Option holding when ads last rendered and when the endpoint last
	 * counted, for the "ads are not being counted" check.
	 */
	const COUNTING_OPTION = 'wbam_view_counting';

	/**
	 * Most events one counting request may carry.
	 */
	const MAX_EVENTS = 20;

	/**
	 * Event types the counting endpoint accepts.
	 */
	const EVENT_TYPES = array( 'impression', 'click' );

	/**
	 * Counting endpoint: admin-ajax.php?action=wbam_viewed, sent by
	 * frontend.js (one beacon per page view) and by amp-analytics.
	 *
	 * Public and cache-safe, so there is no nonce: a nonce baked into a
	 * cached page dies after a day. Each event instead carries the slot key
	 * the page was rendered with, and every field is validated here. The
	 * answer carries nothing about the visitor.
	 *
	 * Body (POST, or the query string for AMP): `pv` page-view token and
	 * `events`, a JSON list of at most MAX_EVENTS { ad, placement, k, type }.
	 *
	 * @since 3.2.0
	 * @return void
	 */
	public function handle_viewed() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public counting endpoint for cached pages; each event is proven by its HMAC slot key and every field is validated below.

		// Pro before 3.2.0 still counts at render; counting here as well
		// would record every view twice.
		if ( defined( 'WBAM_PRO_VERSION' ) && version_compare( WBAM_PRO_VERSION, '3.2.0', '<' ) ) {
			wp_send_json_success();
		}

		if ( ! $this->check_rate_limit( 'viewed', 120, MINUTE_IN_SECONDS ) ) {
			wp_send_json_error( null, 429 );
		}

		// amp-analytics sends its parameters in the URL.
		$source = isset( $_POST['events'] ) ? $_POST : $_GET;
		$pv     = isset( $source['pv'] ) ? sanitize_text_field( wp_unslash( $source['pv'] ) ) : '';
		$events = isset( $source['events'] ) && is_string( $source['events'] ) ? json_decode( wp_unslash( $source['events'] ), true ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON decoded, then every field is validated by valid_event().
		// phpcs:enable

		if ( ! preg_match( '/^[A-Za-z0-9_-]{8,64}$/', $pv ) || ! is_array( $events ) || ! $events || count( $events ) > self::MAX_EVENTS || array_values( $events ) !== $events ) {
			wp_send_json_error( null, 400 );
		}

		foreach ( $events as $event ) {
			$event = self::valid_event( $event );
			if ( $event ) {
				$this->record_event( $event['ad'], $event['type'], $event['placement'], $pv );
			}
		}

		wp_send_json_success();
	}

	/**
	 * One event from the counting endpoint, validated, or null.
	 *
	 * @param mixed $event Decoded event.
	 * @return array{ad:int, placement:string, type:string}|null
	 */
	private static function valid_event( $event ) {
		if ( ! is_array( $event ) || ! isset( $event['ad'], $event['type'], $event['k'] ) || ! is_string( $event['k'] ) || ! is_string( $event['type'] ) ) {
			return null;
		}

		$ad_id     = absint( $event['ad'] );
		$placement = isset( $event['placement'] ) && is_string( $event['placement'] ) ? $event['placement'] : '';

		if ( ! $ad_id || ! in_array( $event['type'], self::EVENT_TYPES, true ) || ! self::is_known_placement( $placement, $event['type'], $ad_id ) || ! self::valid_slot_key( $ad_id, $placement, $event['k'] ) ) {
			return null;
		}

		return array(
			'ad'        => $ad_id,
			'placement' => $placement,
			'type'      => $event['type'],
		);
	}

	/**
	 * Whether a placement id is one this site renders ads into: a registered
	 * placement, 'block' (the WB Ad block) or '' (a direct template call).
	 * The counting doors pass the event type and ad so an extension can let
	 * one kind of event through for a placement it renders elsewhere.
	 *
	 * @since 3.2.0
	 * @param string $placement Placement ID.
	 * @param string $type      Event type (impression | click), '' when not an event.
	 * @param int    $ad_id     Ad ID, 0 when not an event.
	 * @return bool
	 */
	public static function is_known_placement( $placement, $type = '', $ad_id = 0 ) {
		if ( in_array( $placement, array( '', 'block' ), true ) || ( is_string( $placement ) && null !== Placement_Engine::get_instance()->get_placement( $placement ) ) ) {
			return true;
		}

		if ( '' === $type || ! is_string( $placement ) ) {
			return false;
		}

		/**
		 * Whether the counting endpoint and the REST track routes accept an
		 * event for a placement the Placement Engine does not register. The
		 * slot key, the billable cap and the rate limits still apply. Pro
		 * answers true for clicks on video ads in MediaShield's in-video
		 * breaks (`mediashield_video`), whose impressions are claimed
		 * through wbam_claim_video_impression instead.
		 *
		 * @since 3.2.0
		 * @param bool   $known     Default false.
		 * @param string $placement Placement ID.
		 * @param string $type      Event type: impression | click.
		 * @param int    $ad_id     Ad ID.
		 */
		return (bool) apply_filters( 'wbam_is_known_placement', false, $placement, (string) $type, absint( $ad_id ) );
	}

	/**
	 * The secret slot keys are signed with, created on first use.
	 *
	 * @since 3.2.0
	 * @return string
	 */
	public static function slot_key_secret() {
		$secret = (string) get_option( self::SLOT_KEY_OPTION, '' );
		if ( strlen( $secret ) < 32 ) {
			$secret = wp_generate_password( 64, true, true );
			update_option( self::SLOT_KEY_OPTION, $secret, true );
		}

		return $secret;
	}

	/**
	 * Replace the slot key secret. Every page cached before this stops
	 * counting until the cache is purged.
	 *
	 * @since 3.2.0
	 * @return void
	 */
	public static function rotate_slot_key_secret() {
		update_option( self::SLOT_KEY_OPTION, wp_generate_password( 64, true, true ), true );
	}

	/**
	 * The slot key printed on an ad as data-wbam-k: proof that this site
	 * rendered this ad in this placement. It never expires, so a page
	 * cached for weeks still counts.
	 *
	 * @since 3.2.0
	 * @param int    $ad_id     Ad ID.
	 * @param string $placement Placement ID.
	 * @return string 16 hex characters.
	 */
	public static function slot_key( $ad_id, $placement ) {
		return substr( hash_hmac( 'sha256', (int) $ad_id . '|' . (string) $placement, self::slot_key_secret() ), 0, 16 );
	}

	/**
	 * Whether $key is the slot key for this ad and placement.
	 *
	 * @since 3.2.0
	 * @param int    $ad_id     Ad ID.
	 * @param string $placement Placement ID.
	 * @param mixed  $key       Key sent by the browser.
	 * @return bool
	 */
	public static function valid_slot_key( $ad_id, $placement, $key ) {
		return is_string( $key ) && hash_equals( self::slot_key( $ad_id, $placement ), $key );
	}

	/**
	 * Count one impression or click: the one writer for every entry point
	 * (the counting endpoint, AMP, the REST track routes and Pro's video
	 * breaks).
	 *
	 * 1. Bots are never counted, anywhere.
	 * 2. `wbam_count_ad_event`: admins (and, with Pro, the ad's own
	 *    advertiser) are not counted anywhere either.
	 * 3. Claim (page view, ad, type): a repeat is a no-op, so an ad counts
	 *    once per page view.
	 * 4. Over the billable cap for this visitor and ad this hour, the event
	 *    is kept but marked invalid: never billed, never delivery.
	 * 5. The analytics row, only when `wbam_analytics_allowed` says so.
	 * 6. Always `wbam_ad_impression` / `wbam_ad_clicked`, which Pro's
	 *    billing, Share of Voice and A/B listen to.
	 *
	 * @since 3.2.0
	 *
	 * @param int    $ad_id     Ad ID.
	 * @param string $type      impression | click.
	 * @param string $placement Placement ID.
	 * @param string $pv        Page-view token (a video break's own token).
	 * @return bool True when the event was counted (steps 1 to 3 passed).
	 */
	public function record_event( $ad_id, $type, $placement, $pv ) {
		$ad_id     = absint( $ad_id );
		$placement = (string) $placement;

		if ( ! $ad_id || ! in_array( $type, self::EVENT_TYPES, true ) || '' === (string) $pv || Privacy_Helper::is_bot() ) {
			return false;
		}

		/**
		 * Whether this visitor's view or click counts at all. An event that
		 * is not counted is written nowhere (analytics, billing, Share of
		 * Voice, A/B), so the records cannot disagree.
		 *
		 * @since 3.2.0
		 * @param bool   $counts    False for logged-in admins.
		 * @param int    $ad_id     Ad ID.
		 * @param string $type      impression | click.
		 * @param string $placement Placement ID.
		 */
		if ( ! apply_filters( 'wbam_count_ad_event', ! current_user_can( 'manage_options' ), $ad_id, $type, $placement ) ) {
			return false;
		}

		if ( 1 !== $this->claim_count( 'pv_' . md5( $pv . '|' . $ad_id . '|' . $type ), 30 * MINUTE_IN_SECONDS ) ) {
			return false;
		}

		$invalid = $this->claim_count( self::billable_cap_key( $ad_id, $type ), HOUR_IN_SECONDS ) > self::billable_cap( $type, $ad_id );

		self::note_counting( 'counted' );

		/**
		 * Whether this event gets an analytics row. Pro holds the analytics
		 * toggle, the logged-in setting and tracking consent here. Billing
		 * does not depend on it.
		 *
		 * @since 3.2.0
		 * @param bool   $allowed Default true.
		 * @param int    $ad_id   Ad ID.
		 * @param string $type    impression | click.
		 */
		if ( apply_filters( 'wbam_analytics_allowed', true, $ad_id, $type ) ) {
			$this->write_analytics_row( $ad_id, $type, $placement, $invalid );
		}

		$context = array(
			'invalid'   => $invalid,
			'page_view' => (string) $pv,
		);

		if ( 'impression' === $type ) {
			/**
			 * An ad was on screen: at least half of it for one second, once
			 * per page view (a video break when it starts playing).
			 *
			 * @since 2.3.0
			 * @since 3.2.0 Fired from record_event() only, with $context.
			 * @param int    $ad_id     Ad ID.
			 * @param string $placement Placement ID.
			 * @param array  $context   { invalid: bool over the billable cap, page_view: string }.
			 */
			do_action( 'wbam_ad_impression', $ad_id, $placement, $context );
		} else {
			/**
			 * An ad was clicked, counted once per ad per page view.
			 *
			 * @since 1.0.0
			 * @since 3.2.0 Fired from record_event() only, with $context.
			 * @param int    $ad_id     Ad ID.
			 * @param string $placement Placement ID.
			 * @param array  $context   { invalid: bool over the billable cap, page_view: string }.
			 */
			do_action( 'wbam_ad_clicked', $ad_id, $placement, $context );
		}

		return true;
	}

	/**
	 * Billable events one visitor may send for one ad in an hour; more are
	 * recorded as invalid and never billed (QA, card 10342761510).
	 *
	 * @since 3.2.0
	 * @param string $type  impression | click.
	 * @param int    $ad_id Ad ID.
	 * @return int
	 */
	public static function billable_cap( $type, $ad_id ) {
		/**
		 * Filter how many impressions or clicks of one ad one visitor
		 * (IP address) may be billed in an hour.
		 *
		 * @since 3.2.0
		 * @param int    $cap   Default 10 impressions, 2 clicks.
		 * @param string $type  impression | click.
		 * @param int    $ad_id Ad ID.
		 */
		return max( 1, (int) apply_filters( 'wbam_billable_event_cap', 'click' === $type ? 2 : 10, $type, (int) $ad_id ) );
	}

	/**
	 * Counter key of the hourly billable cap: the visitor IP (trusted-proxy
	 * aware), the ad and the event type. Never the User-Agent or the page-view
	 * token: both are sent by the client, so a script changing them on each
	 * request would reset the cap and bill without limit.
	 *
	 * @since 3.2.0
	 * @param int    $ad_id Ad ID.
	 * @param string $type  impression | click.
	 * @return string
	 */
	private static function billable_cap_key( $ad_id, $type ) {
		return 'cap_' . md5( Privacy_Helper::visitor_ip() . '|' . absint( $ad_id ) . '|' . $type );
	}

	/**
	 * Count of $key in its window, after adding this call: 1 on the first
	 * call. Atomic: the object cache when it persists, otherwise one upsert
	 * in wbam_rate_limits (pruned without cron, see prune_rate_limits()).
	 *
	 * @param string $key    Key, at most 200 characters.
	 * @param int    $window Seconds the count lives.
	 * @return int
	 */
	private function claim_count( $key, $window ) {
		if ( wp_using_ext_object_cache() ) {
			wp_cache_add( $key, 0, 'wbam_claims', $window );
			$count = wp_cache_incr( $key, 1, 'wbam_claims' );
			if ( false !== $count ) {
				return (int) $count;
			}
		}

		return $this->rate_count( 'wbam_' . $key, $window );
	}

	/**
	 * Record when ads last rendered or were last counted, at most once an
	 * hour each, for counting_stalled().
	 *
	 * @since 3.2.0
	 * @param string $what rendered | counted.
	 * @return void
	 */
	public static function note_counting( $what ) {
		$state = self::counting_state();
		$now   = time();
		if ( $state[ $what ] > $now - HOUR_IN_SECONDS ) {
			return;
		}
		$state[ $what ] = $now;
		if ( 'rendered' === $what && ! $state['since'] ) {
			$state['since'] = $now;
		}
		update_option( self::COUNTING_OPTION, $state, true );
	}

	/**
	 * Whether ads have been rendering for a day while the counting endpoint
	 * received nothing: usually a page cache serving HTML from before the
	 * update, or a script blocker.
	 *
	 * @since 3.2.0
	 * @return bool
	 */
	public static function counting_stalled() {
		$state = self::counting_state();
		$day   = time() - DAY_IN_SECONDS;

		return $state['rendered'] > $day && $state['since'] && $state['since'] < $day && $state['counted'] < $day;
	}

	/**
	 * Stored counting state.
	 *
	 * @return array{rendered:int, counted:int, since:int}
	 */
	private static function counting_state() {
		$state = get_option( self::COUNTING_OPTION, array() );
		$state = is_array( $state ) ? $state : array();

		return array(
			'rendered' => (int) ( $state['rendered'] ?? 0 ),
			'counted'  => (int) ( $state['counted'] ?? 0 ),
			'since'    => (int) ( $state['since'] ?? 0 ),
		);
	}

	/**
	 * Handle the legacy click request (wbam_track_click).
	 *
	 * frontend.js sends clicks to wbam_viewed since 3.2.0. This stays one
	 * release for a browser still running a cached copy of the old script:
	 * it counts through record_event(), once per ad per visitor per half
	 * hour. Removed in 3.3.0.
	 *
	 * @return void
	 */
	public function handle_click_tracking() {
		if ( ! $this->check_rate_limit( 'click_tracking', 30, 60 ) ) {
			wp_send_json_error( null, 429 );
		}

		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wbam_frontend' ) ) {
			wp_send_json_error( null, 403 );
		}

		$ad_id     = isset( $_POST['ad_id'] ) ? absint( wp_unslash( $_POST['ad_id'] ) ) : 0;
		$placement = isset( $_POST['placement'] ) ? sanitize_key( wp_unslash( $_POST['placement'] ) ) : '';

		// Only a published ad counts: the legacy door has no slot key to prove the ad was shown.
		if ( $ad_id && 'wbam-ad' === get_post_type( $ad_id ) && 'publish' === get_post_status( $ad_id ) && self::is_known_placement( $placement ) ) {
			$this->record_event( $ad_id, 'click', $placement, 'legacy-' . md5( Privacy_Helper::get_visitor_hash() . '|' . (int) floor( time() / 1800 ) ) );
		}

		wp_send_json_success();
	}

	/**
	 * Write the wbam_analytics row for a counted event.
	 *
	 * @param int    $ad_id     Ad ID.
	 * @param string $type      impression | click.
	 * @param string $placement Placement ID.
	 * @param bool   $invalid   Over the billable cap.
	 * @return bool
	 */
	private function write_analytics_row( $ad_id, $type, $placement, $invalid ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'wbam_analytics';

		if ( ! $this->table_exists( $table_name ) ) {
			return false;
		}

		$row = array(
			'ad_id'        => $ad_id,
			'event_type'   => $type,
			'placement'    => $placement,
			// Salted with the day, so a visitor is unique per day and never
			// tracked longer. No raw IP is stored.
			'visitor_hash' => Privacy_Helper::get_visitor_hash(),
			'ip_address'   => '',
			'user_agent'   => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
			// The counting request comes from the page, so its referer is
			// the page the ad was seen on.
			'referer'      => isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '',
			'device_type'  => \WBAM\Core\Device::type(),
			'invalid'      => $invalid ? 1 : 0,
			'created_at'   => current_time( 'mysql', true ),
		);

		// Country from the geolocation cache only: this request must never
		// wait on a provider. Not cached yet (a new visitor): stored empty
		// (NULL) and filled in the background, see Geo_Engine::lookup_later().
		$geo            = \WBAM\Modules\GeoTargeting\Geo_Engine::get_instance()->get_visitor_location( false );
		$row['country'] = null === $geo ? null : (string) ( $geo['country_code'] ?? '' );

		/**
		 * Filter the analytics row before it is written. Pro adds its
		 * columns (campaign, hashed IP, browser, page URL) here. Remove
		 * `country` to keep the row without one (it is then not looked up).
		 *
		 * @since 3.2.0
		 * @param array  $row       Column => value.
		 * @param int    $ad_id     Ad ID.
		 * @param string $type      impression | click.
		 * @param string $placement Placement ID.
		 */
		$row = (array) apply_filters( 'wbam_analytics_row', $row, $ad_id, $type, $placement );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the one writer of this plugin table.
		$inserted = $wpdb->insert( $table_name, $row );

		if ( false !== $inserted && null === $geo && array_key_exists( 'country', $row ) && null === $row['country'] ) {
			\WBAM\Modules\GeoTargeting\Geo_Engine::get_instance()->lookup_later( Privacy_Helper::visitor_ip(), (int) $wpdb->insert_id );
		}

		// The ads list table caches its totals for an hour; drop them so the
		// column reflects this event.
		\WBAM\Admin\Admin::flush_event_totals( $ad_id );

		\WBAM\Core\Analytics_Rollup::schedule();

		return false !== $inserted;
	}

	/**
	 * REST track routes (POST /wbam/v1/ads/track and /analytics/track):
	 * one event through record_event(). Each call needs the ad's slot key
	 * (`k`, the data-wbam-k of the rendered ad); a call without one is
	 * refused unless `wbam_allow_keyless_track` allows it.
	 *
	 * @since 3.2.0
	 * @param \WP_REST_Request $request Request with ad_id, event_type, placement, k, pv.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rest_track( $request ) {
		$ad_id     = absint( $request['ad_id'] );
		$type      = (string) $request['event_type'];
		$placement = (string) $request['placement'];
		$key       = (string) $request['k'];

		if ( ! $this->check_rate_limit( 'rest_track', 60, MINUTE_IN_SECONDS ) ) {
			return new \WP_Error( 'rate_limited', __( 'Too many requests. Please try again later.', 'wb-ads-rotator-with-split-test' ), array( 'status' => 429 ) );
		}

		$post = get_post( $ad_id );
		if ( ! $post || 'wbam-ad' !== $post->post_type || ! in_array( $type, self::EVENT_TYPES, true ) || ! self::is_known_placement( $placement, $type, $ad_id ) ) {
			return new \WP_Error( 'ad_not_found', __( 'Ad not found.', 'wb-ads-rotator-with-split-test' ), array( 'status' => 404 ) );
		}

		/**
		 * Whether the REST track routes accept a call without the ad's view
		 * key, for a headless client built before 3.2.0. Keyless calls can
		 * be sent for any ad by anyone, so leave this off unless such a
		 * client exists. Removed in a later release.
		 *
		 * @since 3.2.0
		 * @param bool             $allow   Default false.
		 * @param \WP_REST_Request $request The request.
		 */
		if ( ! self::valid_slot_key( $ad_id, $placement, $key ) && ! ( '' === $key && apply_filters( 'wbam_allow_keyless_track', false, $request ) ) ) {
			return new \WP_Error( 'wbam_slot_key', __( 'Send the ad\'s view key (its data-wbam-k attribute) as k.', 'wb-ads-rotator-with-split-test' ), array( 'status' => 403 ) );
		}

		$pv      = (string) $request['pv'];
		$pv      = preg_match( '/^[A-Za-z0-9_-]{8,64}$/', $pv ) ? $pv : wp_generate_uuid4();
		$tracked = $this->record_event( $ad_id, $type, $placement, $pv );

		/**
		 * Fires after a REST-tracked impression/click is handled.
		 *
		 * @since 2.7.0
		 * @param int    $ad_id      Ad post ID.
		 * @param string $event_type Event type ('impression' or 'click').
		 * @param string $placement  Placement slug the event was recorded for.
		 */
		do_action( 'wbam_rest_event_tracked', $ad_id, $type, $placement );

		return rest_ensure_response( array( 'tracked' => $tracked ) );
	}

	/**
	 * Arguments of the REST track routes.
	 *
	 * @since 3.2.0
	 * @return array<string, array<string, mixed>>
	 */
	public static function rest_track_args() {
		return array(
			'ad_id'      => array(
				'type'              => 'integer',
				'required'          => true,
				'sanitize_callback' => 'absint',
			),
			'event_type' => array(
				'type'     => 'string',
				'required' => true,
				'enum'     => self::EVENT_TYPES,
			),
			'placement'  => array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_key',
			),
			'k'          => array(
				'type'              => 'string',
				'default'           => '',
				'description'       => __( 'The view key of the rendered ad (its data-wbam-k attribute).', 'wb-ads-rotator-with-split-test' ),
				'sanitize_callback' => 'sanitize_text_field',
			),
			'pv'         => array(
				'type'              => 'string',
				'default'           => '',
				'description'       => __( 'Page-view token: an event counts once per ad per token.', 'wb-ads-rotator-with-split-test' ),
				'sanitize_callback' => 'sanitize_text_field',
			),
		);
	}

	/**
	 * amp-analytics for one ad: counts it when at least half of it is in
	 * view for one second, through the same endpoint and slot key.
	 *
	 * @since 3.2.0
	 * @param string $element_id Ad wrapper element ID.
	 * @param int    $ad_id      Ad ID.
	 * @param string $placement  Placement ID.
	 * @return string
	 */
	public static function amp_analytics( $element_id, $ad_id, $placement ) {
		$events = wp_json_encode(
			array(
				array(
					'ad'        => (int) $ad_id,
					'placement' => (string) $placement,
					'k'         => self::slot_key( $ad_id, $placement ),
					'type'      => 'impression',
				),
			)
		);
		$url    = add_query_arg(
			array(
				'action' => 'wbam_viewed',
				'events' => rawurlencode( (string) $events ),
			),
			admin_url( 'admin-ajax.php' )
		) . '&pv=${pageViewId64}';
		$config = array(
			'requests'  => array( 'view' => $url ),
			'triggers'  => array(
				'view' => array(
					'on'             => 'visible',
					'request'        => 'view',
					'visibilitySpec' => array(
						'selector'             => '#' . $element_id,
						'visiblePercentageMin' => 50,
						'totalTimeMin'         => 1000,
					),
				),
			),
			'transport' => array(
				'beacon'  => true,
				'xhrpost' => true,
				'image'   => false,
			),
		);

		// AMP reads its config only from a JSON script inside <amp-analytics>.
		return '<amp-analytics>' . wp_get_inline_script_tag( (string) wp_json_encode( $config, JSON_UNESCAPED_SLASHES ), array( 'type' => 'application/json' ) ) . '</amp-analytics>';
	}

	/**
	 * Whether this request renders AMP: 'amp' when a supported AMP plugin
	 * says so, 'unknown' when the URL asks for AMP but no supported plugin
	 * answers (paid ads are then not served, see Placement_Engine), '' for
	 * a normal page.
	 *
	 * @since 3.2.0
	 * @return string
	 */
	public static function amp_state() {
		if ( ( function_exists( 'amp_is_request' ) && amp_is_request() ) || ( function_exists( 'ampforwp_is_amp_endpoint' ) && ampforwp_is_amp_endpoint() ) ) {
			return 'amp';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of the URL.
		$asks_amp = isset( $_GET['amp'] ) || ( isset( $_SERVER['REQUEST_URI'] ) && preg_match( '#/amp/?(\?|$)#', sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) );

		/**
		 * Filter the AMP state of the request, for an AMP plugin this one
		 * does not detect. 'amp' adds amp-analytics counting to each ad;
		 * 'unknown' serves house ads only.
		 *
		 * @since 3.2.0
		 * @param string $state 'amp', 'unknown' or ''.
		 */
		return (string) apply_filters( 'wbam_amp_state', $asks_amp ? 'unknown' : '' );
	}

	/**
	 * Handle email capture AJAX request.
	 */
	public function handle_email_capture() {
		// Rate limiting: 10 email submissions per minute per IP.
		if ( ! $this->check_rate_limit( 'email_capture', 10, 60 ) ) {
			wp_send_json_error( array( 'message' => __( 'Too many requests. Please try again later.', 'wb-ads-rotator-with-split-test' ) ), 429 );
		}

		$ad_id = isset( $_POST['ad_id'] ) ? absint( wp_unslash( $_POST['ad_id'] ) ) : 0;
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

		// Verify nonce.
		if ( ! wp_verify_nonce( $nonce, 'wbam_email_capture_' . $ad_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'wb-ads-rotator-with-split-test' ) ), 403 );
		}

		$email = isset( $_POST['subscriber_email'] ) ? sanitize_email( wp_unslash( $_POST['subscriber_email'] ) ) : '';
		$name  = isset( $_POST['subscriber_name'] ) ? sanitize_text_field( wp_unslash( $_POST['subscriber_name'] ) ) : '';

		// Build sanitized form data array for hooks (instead of raw $_POST).
		$form_data = array(
			'subscriber_email' => $email,
			'subscriber_name'  => $name,
			'ad_id'            => $ad_id,
		);

		/**
		 * Fires before processing email capture submission.
		 *
		 * @since 2.2.0
		 * @param string $email     Subscriber email.
		 * @param string $name      Subscriber name.
		 * @param int    $ad_id     Ad ID.
		 * @param array  $form_data Sanitized form data.
		 */
		do_action( 'wbam_email_form_submission_before', $email, $name, $ad_id, $form_data );

		// Validate email.
		if ( empty( $email ) || ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a valid email address.', 'wb-ads-rotator-with-split-test' ) ) );
		}

		/**
		 * Custom validation filter for email capture.
		 *
		 * Return a WP_Error to fail validation with a custom message.
		 *
		 * @since 2.2.0
		 * @param true|WP_Error $valid     True if valid, WP_Error to fail.
		 * @param string        $email     Subscriber email.
		 * @param string        $name      Subscriber name.
		 * @param int           $ad_id     Ad ID.
		 * @param array         $form_data Sanitized form data.
		 */
		$validation = apply_filters( 'wbam_email_form_validation', true, $email, $name, $ad_id, $form_data );

		if ( is_wp_error( $validation ) ) {
			wp_send_json_error( array( 'message' => $validation->get_error_message() ) );
		}

		/**
		 * Action fired when an email is captured.
		 *
		 * Use this hook to integrate with email services like Mailchimp, ConvertKit, etc.
		 *
		 * @since 2.2.0
		 * @param string $email  Subscriber email.
		 * @param string $name   Subscriber name (may be empty).
		 * @param int    $ad_id  Ad ID.
		 */
		do_action( 'wbam_email_captured', $email, $name, $ad_id );

		// Store submission in database table.
		$this->save_email_submission( $ad_id, $email, $name );

		/**
		 * Fires after successful email capture submission.
		 *
		 * @since 2.2.0
		 * @param string $email Subscriber email.
		 * @param string $name  Subscriber name.
		 * @param int    $ad_id Ad ID.
		 */
		do_action( 'wbam_email_form_submission_after', $email, $name, $ad_id );

		// Get redirect URL if set (with validation).
		$data         = get_post_meta( $ad_id, '_wbam_ad_data', true );
		$redirect_url = isset( $data['redirect_url'] ) ? esc_url_raw( $data['redirect_url'] ) : ''; // JSON, not HTML: esc_url() turned & into &#038;.

		$success_message = __( 'Thank you for subscribing!', 'wb-ads-rotator-with-split-test' );

		/**
		 * Filter the success message for email capture.
		 *
		 * @since 2.2.0
		 * @param string $success_message Success message.
		 * @param string $email           Subscriber email.
		 * @param int    $ad_id           Ad ID.
		 */
		$success_message = apply_filters( 'wbam_email_capture_success_message', $success_message, $email, $ad_id );

		wp_send_json_success(
			array(
				'message'  => $success_message,
				'redirect' => $redirect_url,
			)
		);
	}

	/**
	 * Save email submission to database.
	 *
	 * @param int    $ad_id Ad ID.
	 * @param string $email Subscriber email.
	 * @param string $name  Subscriber name.
	 * @return bool|int False on failure, number of rows inserted on success.
	 */
	private function save_email_submission( $ad_id, $email, $name ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'wbam_email_submissions';

		// GDPR: Use anonymized IP based on privacy settings.
		$ip_address = Privacy_Helper::get_storage_ip();

		// Check if table exists (cached to avoid repeated queries).
		if ( ! $this->table_exists( $table_name ) ) {
			// Fallback to options for backward compatibility.
			$submissions   = get_option( 'wbam_email_submissions', array() );
			$submissions[] = array(
				'email' => $email,
				'name'  => $name,
				'ad_id' => $ad_id,
				'date'  => current_time( 'mysql', true ),
				'ip'    => $ip_address, // GDPR: Store anonymized IP hash.
			);

			// Keep only last 1000 submissions.
			if ( count( $submissions ) > 1000 ) {
				$submissions = array_slice( $submissions, -1000 );
			}

			update_option( 'wbam_email_submissions', $submissions );
			return true;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		return $wpdb->insert(
			$table_name,
			array(
				'ad_id'      => $ad_id,
				'email'      => $email,
				'name'       => $name,
				'ip_address' => $ip_address, // GDPR: Anonymized based on settings.
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Check rate limit for an action.
	 *
	 * Uses database-level locking to prevent TOCTOU race conditions.
	 * Falls back to transients if database locking is not available.
	 *
	 * @param string $action    Action identifier.
	 * @param int    $limit     Maximum requests allowed.
	 * @param int    $window    Time window in seconds.
	 * @return bool True if within limit, false if exceeded.
	 */
	public function check_rate_limit( $action, $limit, $window ) {
		// Check user-based rate limit for logged-in users.
		if ( is_user_logged_in() ) {
			$user_key = 'wbam_rl_' . $action . '_u' . get_current_user_id();
			if ( ! $this->increment_rate_limit_atomic( $user_key, $limit, $window ) ) {
				return false;
			}
		}

		// Check IP-based rate limit.
		$ip = Privacy_Helper::visitor_ip();
		if ( empty( $ip ) ) {
			return true; // Can't rate limit by IP without IP.
		}

		$key = 'wbam_rl_' . $action . '_' . md5( $ip );
		return $this->increment_rate_limit_atomic( $key, $limit, $window );
	}

	/**
	 * Atomically increment a rate-limit counter; true while within $limit.
	 *
	 * @since 2.3.2
	 *
	 * @param string $key    Rate limit key.
	 * @param int    $limit  Maximum requests allowed.
	 * @param int    $window Time window in seconds.
	 * @return bool True if within limit, false if exceeded.
	 */
	private function increment_rate_limit_atomic( $key, $limit, $window ) {
		return $this->rate_count( $key, $window ) <= $limit;
	}

	/**
	 * Add one to a counter in wbam_rate_limits and return the new count,
	 * restarting it once its window has passed. One statement
	 * (INSERT ... ON DUPLICATE KEY UPDATE with LAST_INSERT_ID()), so two
	 * requests at once never read the same count.
	 *
	 * MySQL rows_affected for ON DUPLICATE KEY UPDATE: 1 = inserted,
	 * 2 = updated, 0 = unchanged.
	 *
	 * @since 3.2.0
	 *
	 * @param string $key    Counter key.
	 * @param int    $window Seconds the count lives.
	 * @return int
	 */
	private function rate_count( $key, $window ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'wbam_rate_limits';

		if ( ! $this->table_exists( $table_name ) ) {
			return $this->increment_rate_limit_transient( $key, $window );
		}

		$expiration = time() + $window;

		// Rows are never read after they expire; clear a bounded batch on
		// about 1 in 100 writes so the table stays small without cron.
		// A full batch means more are waiting: make sure the daily job runs to
		// drain them, also for hits that are limited and record no event.
		if ( 1 === wp_rand( 1, 100 ) && 1000 <= self::prune_rate_limits( 1000 ) ) {
			\WBAM\Core\Analytics_Rollup::schedule();
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name validated by table_exists(); WBAM custom table name from $wpdb->prefix, not user input.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table_name} (rate_key, rate_count, expires)
				VALUES (%s, 1, %d)
				ON DUPLICATE KEY UPDATE
					rate_count = LAST_INSERT_ID(IF(expires < %d, 1, rate_count + 1)),
					expires = IF(expires < %d, %d, expires)",
				$key,
				$expiration,
				time(),
				time(),
				$expiration
			)
		);

		if ( 1 === (int) $wpdb->rows_affected ) {
			return 1;
		}

		$count = (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' );
		if ( 0 === $count ) {
			$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT rate_count FROM {$table_name} WHERE rate_key = %s", $key ) );
		}
		// phpcs:enable

		return $count;
	}

	/**
	 * Delete up to $limit expired rows from wbam_rate_limits. Runs from the
	 * analytics roll-up and from about 1 in 100 rate-limit writes, so the
	 * table never depends on cron alone. Uses the `expires` index.
	 *
	 * @since 3.2.0
	 * @param int $limit Rows per call.
	 * @return int Rows deleted.
	 */
	public static function prune_rate_limits( $limit = 1000 ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- plugin table from $wpdb->prefix; values bound.
		$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}wbam_rate_limits WHERE expires < %d LIMIT %d", time(), max( 1, (int) $limit ) ) );

		return (int) $deleted;
	}

	/**
	 * Counter fallback for a site whose rate-limits table is missing (not
	 * atomic).
	 *
	 * @since 2.3.2
	 *
	 * @param string $key    Counter key.
	 * @param int    $window Seconds the count lives.
	 * @return int The new count.
	 */
	private function increment_rate_limit_transient( $key, $window ) {
		$count = (int) get_transient( $key ) + 1;
		set_transient( $key, $count, $window );
		return $count;
	}

	/**
	 * Check if a database table exists (with static caching).
	 *
	 * Caches the result to avoid repeated SHOW TABLES queries during
	 * the same request. Tables are created during plugin activation,
	 * so they should always exist at runtime.
	 *
	 * @since 2.3.1
	 *
	 * @param string $table_name Full table name including prefix.
	 * @return bool True if table exists, false otherwise.
	 */
	private function table_exists( $table_name ) {
		// Return cached result if available.
		if ( isset( self::$table_cache[ $table_name ] ) ) {
			return self::$table_cache[ $table_name ];
		}

		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time table-existence probe, result cached in self::$table_cache.
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		// Cache the result for subsequent calls.
		self::$table_cache[ $table_name ] = ! empty( $exists );

		return self::$table_cache[ $table_name ];
	}
}
