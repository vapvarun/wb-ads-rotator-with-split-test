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
		add_action( 'wp_ajax_wbam_track_click', array( $this, 'handle_click_tracking' ) );
		add_action( 'wp_ajax_nopriv_wbam_track_click', array( $this, 'handle_click_tracking' ) );
		add_action( 'wp_ajax_wbam_email_capture', array( $this, 'handle_email_capture' ) );
		add_action( 'wp_ajax_nopriv_wbam_email_capture', array( $this, 'handle_email_capture' ) );
		add_action( 'wp_head', array( $this, 'maybe_add_adsense_auto_ads' ) );

		// Track impressions when ads are rendered.
		add_filter( 'wbam_ad_output', array( $this, 'maybe_track_impression' ), 10, 3 );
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
		// frontend.css depends on the palette handle registered on init; a
		// style registry rebuilt after init must not leave it dangling.
		if ( ! wp_style_is( 'wbam-frontend-tokens', 'registered' ) ) {
			\WBAM\Core\Plugin::get_instance()->register_shared_assets();
		}

		$frontend_css_url = wbam_asset_url( 'css/frontend.css' );

		wp_register_style(
			'wbam-frontend',
			$frontend_css_url,
			// No dashicons dependency: asset optimisers often remove dashicons
			// on the front end, and a missing dependency drops this whole
			// stylesheet, unstyling every ad (card 10548699993). Ad markup
			// uses wbam_icon() (Lucide) and needs no icon font.
			array( 'wbam-frontend-tokens' ),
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
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'wbam_frontend' ),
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
	 * Handle click tracking AJAX request.
	 */
	public function handle_click_tracking() {
		// Rate limiting: 30 requests per minute per IP.
		if ( ! $this->check_rate_limit( 'click_tracking', 30, 60 ) ) {
			wp_send_json_error( array( 'message' => __( 'Too many requests. Please try again later.', 'wb-ads-rotator-with-split-test' ) ), 429 );
		}

		// Verify nonce.
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wbam_frontend' ) ) {
			wp_die( 'Invalid nonce', '', array( 'response' => 403 ) );
		}

		$ad_id     = isset( $_POST['ad_id'] ) ? absint( wp_unslash( $_POST['ad_id'] ) ) : 0;
		$placement = isset( $_POST['placement'] ) ? sanitize_text_field( wp_unslash( $_POST['placement'] ) ) : '';

		if ( $ad_id > 0 ) {
			// Record click in analytics table.
			//
			// Skipped when PRO is active: PRO's Analytics_Tracker writes its own
			// row in response to the `wbam_ad_clicked` action fired below, so
			// recording here too counts every click twice and inflates CTR 2x.
			// This mirrors the guard maybe_track_impression() already applies,
			// which is why impressions were unaffected while clicks doubled.
			if ( ! defined( 'WBAM_PRO_VERSION' ) ) {
				$result = $this->record_analytics( $ad_id, 'click', $placement );

				// Log if analytics recording failed (table missing or insert error).
				if ( false === $result && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
					error_log( sprintf( '[WBAM] Click tracking failed for ad %d on placement %s', $ad_id, $placement ) );
				}
			}

			/**
			 * Action fired when an ad is clicked.
			 *
			 * @since 1.0.0
			 * @param int    $ad_id     Ad ID.
			 * @param string $placement Placement ID.
			 */
			do_action( 'wbam_ad_clicked', $ad_id, $placement );
		}

		// Always return success to not block user experience, even if analytics failed.
		wp_send_json_success();
	}

	/**
	 * Record an analytics event.
	 *
	 * @param int    $ad_id     Ad ID.
	 * @param string $event_type Event type (impression, click).
	 * @param string $placement  Placement ID.
	 * @return bool|int False on failure, number of rows inserted on success.
	 */
	public function record_analytics( $ad_id, $event_type, $placement = '' ) {
		global $wpdb;

		// Bots and the site's own admins are not visitors, so their views and
		// clicks are not counted (card 10344382999). One writer for every
		// entry point: render, beacon, REST and click.
		$counts = ! Privacy_Helper::is_bot() && ! current_user_can( 'manage_options' );

		/**
		 * Filter whether this analytics event is counted.
		 *
		 * @since 3.2.0
		 * @param bool   $counts     False for bots and logged-in admins.
		 * @param int    $ad_id      Ad ID.
		 * @param string $event_type impression or click.
		 * @param string $placement  Placement ID.
		 */
		if ( ! apply_filters( 'wbam_count_analytics_event', $counts, $ad_id, $event_type, $placement ) ) {
			return false;
		}

		$table_name = $wpdb->prefix . 'wbam_analytics';

		// Check if table exists (cached to avoid repeated queries).
		if ( ! $this->table_exists( $table_name ) ) {
			// Log once per request when table is missing to help debugging.
			static $table_missing_logged = false;
			if ( ! $table_missing_logged && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( sprintf( '[WBAM] Analytics table "%s" does not exist. Re-activate the plugin to create it.', $table_name ) );
				$table_missing_logged = true;
			}
			return false;
		}

		// Generate visitor hash for GDPR-compliant anonymized tracking.
		// Uses daily rotating salt to prevent long-term tracking while still detecting unique visitors.
		$visitor_hash = '';
		if ( isset( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip_address     = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
			$user_agent_raw = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
			$daily_salt     = wp_hash( gmdate( 'Y-m-d' ) );
			$visitor_hash   = hash( 'sha256', $ip_address . $user_agent_raw . $daily_salt );
		}

		$user_agent  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$referer     = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		$device_type = \WBAM\Core\Device::type();

		// GDPR: Store empty string for IP address - use visitor_hash for unique visitor detection.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert(
			$table_name,
			array(
				'ad_id'        => $ad_id,
				'event_type'   => $event_type,
				'placement'    => $placement,
				'visitor_hash' => $visitor_hash,
				'ip_address'   => '', // GDPR: Never store raw IP addresses.
				'user_agent'   => $user_agent,
				'referer'      => $referer,
				'device_type'  => $device_type,
				'created_at'   => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		// The ads list table caches its totals for an hour; drop them so the
		// column reflects this event instead of sitting stale behind a
		// persistent object cache.
		\WBAM\Admin\Admin::flush_event_totals( $ad_id );

		\WBAM\Core\Analytics_Rollup::schedule();

		return $inserted;
	}


	/**
	 * Record an impression for an ad.
	 *
	 * @param int    $ad_id     Ad ID.
	 * @param string $placement Placement ID.
	 */
	public function record_impression( $ad_id, $placement = '' ) {
		$this->record_analytics( $ad_id, 'impression', $placement );

		/**
		 * Action fired when an ad impression is recorded.
		 *
		 * @since 2.3.0
		 * @param int    $ad_id     Ad ID.
		 * @param string $placement Placement ID.
		 */
		do_action( 'wbam_ad_impression', $ad_id, $placement );
	}

	/**
	 * Track impression via wbam_ad_output filter.
	 *
	 * Only tracks if PRO plugin is not active (PRO handles its own tracking).
	 *
	 * @since 2.3.1
	 *
	 * @param string $output    Ad output HTML.
	 * @param int    $ad_id     Ad ID.
	 * @param string $placement Placement ID.
	 * @return string Unmodified output.
	 */
	public function maybe_track_impression( $output, $ad_id, $placement ) {
		// Skip if PRO plugin is handling analytics.
		if ( defined( 'WBAM_PRO_VERSION' ) ) {
			return $output;
		}

		// Skip if output is empty (no ad rendered), or if the viewability
		// beacon will count it once it is seen.
		if ( empty( $output ) || self::defers_impression( $ad_id, $placement ) ) {
			return $output;
		}

		$this->record_impression( $ad_id, $placement );

		return $output;
	}

	/**
	 * Whether this ad's impression waits for the viewability beacon instead
	 * of counting at render.
	 *
	 * With the owner's "Count Impressions When Seen" setting on, a popup that
	 * never opens, a closed sticky bar or an empty network unit must not
	 * count. Those ads carry a beacon URL (see viewable_beacon_url()), and
	 * frontend.js sends it once at least half the ad has been on screen for
	 * one second. Every render-time writer (this plugin, and Pro's) skips
	 * the impression when this returns true.
	 *
	 * @since 3.2.0
	 *
	 * @param int    $ad_id     Ad ID.
	 * @param string $placement Placement ID.
	 * @return bool
	 */
	public static function defers_impression( $ad_id, $placement ) {
		/**
		 * Whether "viewable" impressions (popup/sticky/code/AdSense ads count
		 * only once actually seen) are counted this way.
		 *
		 * Plug and play (owner decision, card 10343706274): this used to be a
		 * Settings UI checkbox; the field is gone, but a site that already had
		 * it on keeps counting this way — the current stored value is this
		 * filter's default, so nothing changes silently. A developer who
		 * wants a different default uses this filter.
		 *
		 * @since 3.2.0
		 * @param bool $enabled Whether to defer viewable-only ad types.
		 */
		if ( ! apply_filters( 'wbam_viewable_impressions', Settings_Helper::is_enabled( 'viewable_impressions' ) ) ) {
			return false;
		}

		if ( in_array( $placement, array( 'popup', 'sticky' ), true ) ) {
			return true;
		}

		$data = get_post_meta( (int) $ad_id, '_wbam_ad_data', true );

		return is_array( $data ) && in_array( $data['type'] ?? '', array( 'code', 'adsense' ), true );
	}

	/**
	 * URL the viewability beacon posts to for one ad.
	 *
	 * Defaults to the public POST /wbam/v1/ads/track endpoint (IP rate
	 * limited). Pro points it at its tracking pixel, which bills and dedups.
	 *
	 * @since 3.2.0
	 *
	 * @param int    $ad_id     Ad ID.
	 * @param string $placement Placement ID.
	 * @return string
	 */
	public static function viewable_beacon_url( $ad_id, $placement ) {
		$url = add_query_arg(
			array(
				'ad_id'      => (int) $ad_id,
				'event_type' => 'impression',
				'placement'  => rawurlencode( (string) $placement ),
			),
			rest_url( 'wbam/v1/ads/track' )
		);

		/**
		 * Filters the URL the viewability beacon sends for an ad.
		 *
		 * @since 3.2.0
		 *
		 * @param string $url       Beacon URL (sent as a POST with no body).
		 * @param int    $ad_id     Ad ID.
		 * @param string $placement Placement ID.
		 */
		return (string) apply_filters( 'wbam_viewable_beacon_url', $url, (int) $ad_id, (string) $placement );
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
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( empty( $ip ) ) {
			return true; // Can't rate limit by IP without IP.
		}

		$key = 'wbam_rl_' . $action . '_' . md5( $ip );
		return $this->increment_rate_limit_atomic( $key, $limit, $window );
	}

	/**
	 * Atomically increment rate limit counter using database locking.
	 *
	 * Prevents TOCTOU race conditions by using MySQL INSERT ... ON DUPLICATE KEY UPDATE
	 * with LAST_INSERT_ID() to get the new count atomically in a single operation.
	 *
	 * MySQL rows_affected behavior for ON DUPLICATE KEY UPDATE:
	 * - INSERT (new row): 1 row affected
	 * - UPDATE (value changed): 2 rows affected
	 * - UPDATE (no change): 0 rows affected
	 *
	 * @since 2.3.2
	 *
	 * @param string $key    Rate limit key.
	 * @param int    $limit  Maximum requests allowed.
	 * @param int    $window Time window in seconds.
	 * @return bool True if within limit, false if exceeded.
	 */
	private function increment_rate_limit_atomic( $key, $limit, $window ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'wbam_rate_limits';

		// Check if rate limits table exists.
		if ( ! $this->table_exists( $table_name ) ) {
			// Fallback to transient-based rate limiting (non-atomic).
			return $this->increment_rate_limit_transient( $key, $limit, $window );
		}

		$expiration = time() + $window;

		// Rows are never read after they expire; clear a bounded batch on
		// about 1 in 100 writes so the table stays small without cron.
		if ( 1 === wp_rand( 1, 100 ) ) {
			self::prune_rate_limits();
		}

		// Atomic increment using INSERT ... ON DUPLICATE KEY UPDATE with LAST_INSERT_ID.
		// LAST_INSERT_ID(expr) sets the return value to expr, allowing us to retrieve the new count atomically.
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
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// Determine count based on operation type.
		// rows_affected: 1 = INSERT (new row), 2 = UPDATE, 0 = UPDATE (no change).
		$rows_affected = (int) $wpdb->rows_affected;

		if ( 1 === $rows_affected ) {
			// INSERT case: this is the first request, count is 1.
			$count = 1;
		} else {
			// UPDATE case: get the new count from LAST_INSERT_ID().
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic counter read on a WBAM custom table; no caching applicable.
			$count = (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' );
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

			// Safeguard: if LAST_INSERT_ID returns 0, fall back to SELECT (shouldn't happen).
			if ( 0 === $count ) {
				// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name validated by table_exists(); WBAM custom table name from $wpdb->prefix, not user input.
				$count = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT rate_count FROM {$table_name} WHERE rate_key = %s",
						$key
					)
				);
				// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
		}

		return $count <= $limit;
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
	 * Fallback non-atomic rate limit increment using transients.
	 *
	 * Used when rate limits table doesn't exist.
	 *
	 * @since 2.3.2
	 *
	 * @param string $key    Rate limit key.
	 * @param int    $limit  Maximum requests allowed.
	 * @param int    $window Time window in seconds.
	 * @return bool True if within limit, false if exceeded.
	 */
	private function increment_rate_limit_transient( $key, $limit, $window ) {
		$count = get_transient( $key );

		if ( false === $count ) {
			set_transient( $key, 1, $window );
			return true;
		}

		if ( $count >= $limit ) {
			return false;
		}

		set_transient( $key, $count + 1, $window );
		return true;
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
