<?php
/**
 * Placement Engine
 *
 * @package WB_Ad_Manager
 * @since   1.0.0
 */

namespace WBAM\Modules\Placements;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
use WBAM\Core\Singleton;
use WBAM\Modules\AdTypes\Ad_Type_Interface;
use WBAM\Modules\AdTypes\Image_Ad;
use WBAM\Modules\AdTypes\Rich_Content_Ad;
use WBAM\Modules\AdTypes\Code_Ad;
use WBAM\Modules\AdTypes\AdSense_Ad;
use WBAM\Modules\AdTypes\Email_Capture_Ad;
use WBAM\Modules\Targeting\Targeting_Engine;
use WBAM\Modules\Targeting\Frequency_Manager;

/**
 * Placement Engine class.
 */
class Placement_Engine {

	use Singleton;

	/**
	 * Delivery tiers. A slot goes to the highest tier that has an eligible,
	 * renderable ad; lower tiers only fill slots nothing above can serve.
	 * Pro marks advertiser and campaign ads as paid. Filter
	 * `wbam_ad_delivery_tier` to change an ad's tier.
	 */
	const TIER_SAMPLE = 0;
	const TIER_HOUSE  = 10;
	const TIER_PAID   = 20;

	/**
	 * Registered placements.
	 *
	 * @var array
	 */
	private $placements = array();

	/**
	 * Registered ad types.
	 *
	 * @var array
	 */
	private $ad_types = array();

	/**
	 * Ad IDs already rendered on the current request.
	 *
	 * Used by render_ad() to prevent the same creative firing in
	 * multiple placements on a single page load. Scoped to one request;
	 * resets naturally on the next page view.
	 *
	 * @var array<int,bool>
	 */
	private $rendered_ad_ids = array();

	/**
	 * Ads a placement may repeat this request, keyed by placement then ad ID.
	 *
	 * The page cap is for variety, never for leaving a paid slot empty: a
	 * placement first picks an ad the page has not shown yet, and only when
	 * every eligible ad already showed does it repeat one (QA + owner,
	 * card 10469873408).
	 *
	 * @var array<string,array<int,bool>>
	 */
	private $repeat_allowed = array();

	/**
	 * True while a placement re-runs its draw allowing repeats.
	 *
	 * @var bool
	 */
	private $ignore_page_cap = false;

	/**
	 * Initialize.
	 */
	public function init() {
		$this->register_ad_types();
		$this->register_placements();

		foreach ( $this->placements as $placement ) {
			if ( $placement->is_available() ) {
				$placement->register();
			}
		}

		// Clear placement cache when ads are saved/updated/deleted.
		add_action( 'wbam_save_ad_meta', array( $this, 'clear_placement_cache' ) );
		add_action( 'delete_post', array( $this, 'maybe_clear_cache_on_delete' ) );
		add_action( 'trashed_post', array( $this, 'maybe_clear_cache_on_delete' ) );
		// Restoring from trash must invalidate too, or the restored ad stays
		// out of rotation for up to the 5-minute cache TTL. Mirrors the same
		// hook on the ad-count cache (Plugin::init_hooks()).
		add_action( 'untrashed_post', array( $this, 'maybe_clear_cache_on_delete' ) );

		/**
		 * Fires once the placement engine has registered its built-in ad
		 * types and placements and is ready to serve ads.
		 *
		 * @since 3.2.0
		 * @param Placement_Engine $engine The placement engine instance.
		 */
		do_action( 'wbam_placements_init', $this );
	}

	/**
	 * Register ad types.
	 */
	private function register_ad_types() {
		$this->register_ad_type( new Image_Ad() );
		$this->register_ad_type( new Rich_Content_Ad() );
		$this->register_ad_type( new Code_Ad() );
		$this->register_ad_type( new AdSense_Ad() );
		$this->register_ad_type( new Email_Capture_Ad() );

		/**
		 * Fires after the built-in ad types are registered. Call
		 * `$engine->register_ad_type( new My_Ad_Type() )` here to add a
		 * custom ad type; `My_Ad_Type` must implement `Ad_Type_Interface`.
		 *
		 * @since 3.2.0
		 * @param Placement_Engine $engine The placement engine instance.
		 */
		do_action( 'wbam_register_ad_types', $this );
	}

	/**
	 * Register placements.
	 */
	private function register_placements() {
		$this->register_placement( new Header_Placement() );
		$this->register_placement( new Footer_Placement() );
		$this->register_placement( new Content_Placement() );
		$this->register_placement( new Shortcode_Placement() );
		$this->register_placement( new Paragraph_Placement() );
		$this->register_placement( new Widget_Placement() );
		$this->register_placement( new Before_Archive_Placement() );
		$this->register_placement( new After_Archive_Placement() );
		$this->register_placement( new Between_Posts_Placement() );
		$this->register_placement( new Sticky_Placement() );
		$this->register_placement( new Popup_Placement() );
		$this->register_placement( new Comment_Placement() );

		// The owner's own placements ("Top Sidebar"), stored in wbam_settings.
		foreach ( Slot_Placement::stored() as $slug => $slot ) {
			$this->register_placement( new Slot_Placement( $slug, $slot['name'], $slot['shape'] ) );
		}

		/**
		 * Fires after the built-in placements are registered. Call
		 * `$engine->register_placement( new My_Placement() )` here to add a
		 * custom placement; `My_Placement` must implement
		 * `Placement_Interface`. Placements registered after `init` (id est
		 * after `wbam_placements_init` has fired) still register
		 * immediately — see `register_placement()`.
		 *
		 * @since 3.2.0
		 * @param Placement_Engine $engine The placement engine instance.
		 */
		do_action( 'wbam_register_placements', $this );
	}

	/**
	 * Register an ad type.
	 *
	 * @param Ad_Type_Interface $ad_type Ad type.
	 */
	public function register_ad_type( Ad_Type_Interface $ad_type ) {
		$this->ad_types[ $ad_type->get_id() ] = $ad_type;
	}

	/**
	 * Register a placement.
	 *
	 * @param Placement_Interface $placement Placement.
	 */
	public function register_placement( Placement_Interface $placement ) {
		$this->placements[ $placement->get_id() ] = $placement;

		// If init already ran, register the placement now.
		if ( did_action( 'wbam_placements_init' ) && $placement->is_available() ) {
			$placement->register();
		}
	}

	/**
	 * Get ad type.
	 *
	 * @param string $id Ad type ID.
	 * @return Ad_Type_Interface|null
	 */
	public function get_ad_type( $id ) {
		// Normalize legacy stored spellings to the canonical registered id.
		// The Rich Content handler registers as 'rich-content' but the setup
		// wizard, admin preview, and abilities API all wrote 'rich_content'
		// for years - so every such ad silently rendered as an empty string
		// (the whole creative type was dead, including the sample ad every
		// fresh install ships). PRO's installer migrates stored values, but
		// FREE-only sites never run it, so the lookup itself has to accept
		// the legacy forms. Same alias set as PRO's migration.
		if ( ! isset( $this->ad_types[ $id ] ) && in_array( $id, array( 'rich_content', 'rich', 'content' ), true ) ) {
			$id = 'rich-content';
		}

		return isset( $this->ad_types[ $id ] ) ? $this->ad_types[ $id ] : null;
	}

	/**
	 * Get all ad types.
	 *
	 * @return array
	 */
	public function get_ad_types() {
		return $this->ad_types;
	}

	/**
	 * Get placement.
	 *
	 * @param string $id Placement ID.
	 * @return Placement_Interface|null
	 */
	public function get_placement( $id ) {
		return isset( $this->placements[ $id ] ) ? $this->placements[ $id ] : null;
	}

	/**
	 * Get all placements.
	 *
	 * @return array
	 */
	public function get_placements() {
		return $this->placements;
	}

	/**
	 * Get placements grouped.
	 *
	 * @return array
	 */
	public function get_placements_grouped() {
		$grouped = array();

		foreach ( $this->placements as $placement ) {
			$group = $placement->get_group();
			if ( ! isset( $grouped[ $group ] ) ) {
				$grouped[ $group ] = array();
			}
			$grouped[ $group ][ $placement->get_id() ] = $placement;
		}

		return $grouped;
	}

	/**
	 * Placements an ad may be assigned to on this site.
	 *
	 * Applies, in order: is_available(), show_in_selector(), and the site
	 * allowlist. This is the ONLY method admin UI and the portal registry
	 * may use to build a placement list. Reading $this->placements
	 * directly reintroduces the drift this method exists to remove — the
	 * ad edit metabox and the advertiser portal previously read two
	 * different lists, so filtering one silently missed the other.
	 *
	 * @since 2.11.0
	 * @return Placement_Interface[] Keyed by placement ID.
	 */
	public function get_selectable_placements() {
		$out = array();

		foreach ( $this->placements as $id => $placement ) {
			if ( ! $placement->is_available() || ! $placement->show_in_selector() ) {
				continue;
			}

			if ( ! \WBAM\Core\Settings_Helper::is_placement_open( $id ) ) {
				continue;
			}

			$out[ $id ] = $placement;
		}

		return $out;
	}

	/**
	 * A placement group's heading. Group ids are raw keys ('buddypress',
	 * 'advanced'); owners see names ('BuddyPress', 'Overlay').
	 *
	 * @since 3.2.0
	 * @param string $group Group id from Placement_Interface::get_group().
	 * @return string
	 */
	public static function group_label( $group ) {
		$labels = array(
			'wordpress'  => __( 'WordPress', 'wb-ads-rotator-with-split-test' ),
			'advanced'   => __( 'Overlay', 'wb-ads-rotator-with-split-test' ),
			'content'    => __( 'Comments', 'wb-ads-rotator-with-split-test' ),
			'buddypress' => __( 'BuddyPress', 'wb-ads-rotator-with-split-test' ),
			'bbpress'    => __( 'bbPress', 'wb-ads-rotator-with-split-test' ),
			'jetonomy'   => __( 'Jetonomy', 'wb-ads-rotator-with-split-test' ),
		);
		$key    = strtolower( (string) $group );

		return $labels[ $key ] ?? ucfirst( (string) $group );
	}

	/**
	 * A placement group's heading in sentence case ("WordPress placements"),
	 * the one heading for the ad editor and the package form (card 10578792825).
	 *
	 * @since 3.2.0
	 * @param string $group Group slug.
	 * @return string
	 */
	public static function group_heading( $group ) {
		/* translators: %s: placement group name, e.g. "WordPress" or "BuddyPress" */
		return sprintf( __( '%s placements', 'wb-ads-rotator-with-split-test' ), self::group_label( $group ) );
	}

	/**
	 * get_selectable_placements() grouped by Placement_Interface::get_group().
	 *
	 * @since 2.11.0
	 * @return array<string, Placement_Interface[]>
	 */
	public function get_selectable_placements_grouped() {
		$grouped = array();

		foreach ( $this->get_selectable_placements() as $id => $placement ) {
			$grouped[ $placement->get_group() ][ $id ] = $placement;
		}

		return $grouped;
	}

	/**
	 * Get ads for a placement.
	 *
	 * Uses object caching to avoid repeated LIKE queries on serialized meta.
	 * Cache is invalidated when ads are saved (via wbam_save_ad_meta action).
	 *
	 * @param string $placement_id Placement ID.
	 * @return array
	 */
	public function get_ads_for_placement( $placement_id ) {
		// Site gate. A slot the admin has closed delivers nothing, so
		// unticking it in Settings actually stops the ads rather than
		// only hiding the checkbox. Checked before the cache lookup so a
		// warm cache cannot serve a closed slot.
		//
		// The advertiser gate is deliberately NOT applied here: closing a
		// slot for sale must never dark-drop a creative an advertiser has
		// already paid for. See plan/ad-slot-control.md §2.
		if ( ! \WBAM\Core\Settings_Helper::is_placement_open( $placement_id ) ) {
			return array();
		}

		// Try to get cached ad IDs for this placement.
		$cache_key = 'wbam_placement_ads_' . sanitize_key( $placement_id );
		$ad_ids    = wp_cache_get( $cache_key, 'wbam' );

		if ( false === $ad_ids ) {
			// Use a more precise LIKE pattern for serialized data.
			// Format: s:X:"placement_id"; where X is the string length.
			$serialized_pattern = sprintf( 's:%d:"%s"', strlen( $placement_id ), $placement_id );

			$args = array(
				'post_type'      => 'wbam-ad',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Cached to mitigate performance impact.
					'relation' => 'AND',
					array(
						'key'     => '_wbam_enabled',
						'value'   => '1',
						'compare' => '=',
					),
					array(
						'key'     => '_wbam_placements',
						'value'   => $serialized_pattern,
						'compare' => 'LIKE',
					),
				),
			);

			$ad_ids = get_posts( $args );

			// Cache for 5 minutes. Invalidated on ad save via clear_placement_cache().
			wp_cache_set( $cache_key, $ad_ids, 'wbam', 5 * MINUTE_IN_SECONDS );
		}

		// One meta query for every candidate instead of one per ad below.
		update_postmeta_cache( $ad_ids );

		/**
		 * Fires with a placement's candidate ads before each one is checked,
		 * so an extension can batch-load what its `wbam_should_display_ad`
		 * callback needs in one query instead of one per ad.
		 *
		 * @since 3.2.0
		 * @param int[]  $ad_ids       Candidate ad IDs.
		 * @param string $placement_id Placement ID.
		 */
		do_action( 'wbam_placement_candidates', $ad_ids, $placement_id );

		// Filter through targeting engine and verify exact placement match.
		$targeting = Targeting_Engine::get_instance();
		$filtered  = array();

		// Phase D of the format-aware matching plan: drop ads whose
		// declared format doesn't match this placement's accepted list.
		// Feature-flagged via Ad Display > Placements > Format matching
		// so sites opt in after they've had a chance to review the
		// backfilled formats on their existing ads. Filterable for
		// A/B testing and per-env control.
		$enforce_format = \WBAM\Core\Settings_Helper::format_matching_enforced( $placement_id );

		// The setup wizard's sample ads are a preview for the owner: people who
		// can edit ads see them, visitors and members never do (card 10578437010).
		$can_preview_samples = current_user_can( 'edit_posts' );

		foreach ( $ad_ids as $ad_id ) {
			if ( ! $can_preview_samples && get_post_meta( $ad_id, '_wbam_sample_ad', true ) ) {
				continue;
			}

			// Some ad types are not served through placements at all - a video
			// ad is played in-stream by the host plugin, never painted into a
			// header or sidebar. The ad edit screen has said so since 2.11.1
			// ("ticking boxes below has no effect"), but this loop never asked,
			// so a video ad with default placements saved against it rendered
			// as a standalone <video> banner on every page (card 10235667764).
			if ( function_exists( 'wbam_ad_uses_placements' ) && ! wbam_ad_uses_placements( $ad_id ) ) {
				continue;
			}

			// Double-check that the placement is actually in the array (prevents false LIKE matches).
			$placements = get_post_meta( $ad_id, '_wbam_placements', true );
			if ( ! is_array( $placements ) || ! in_array( $placement_id, $placements, true ) ) {
				continue;
			}

			if ( $enforce_format && function_exists( 'wbam_ad_fits_placement' ) ) {
				if ( ! wbam_ad_fits_placement( $ad_id, $placement_id ) ) {
					continue;
				}
			}

			if ( $targeting->should_display( $ad_id ) ) {
				$filtered[] = $ad_id;
			}
		}

		/**
		 * Filter the ads eligible for a placement, before a winner is picked.
		 *
		 * Eligibility rules that depend on the placement belong here, not on
		 * `wbam_ads_for_placement`: dropping the winner after the draw blanks
		 * the slot instead of letting the next eligible ad fill it.
		 *
		 * @since 3.2.0
		 * @param int[]  $filtered     Ad IDs that passed targeting.
		 * @param string $placement_id Placement ID.
		 */
		$filtered = array_values( (array) apply_filters( 'wbam_ads_eligible_for_placement', $filtered, $placement_id ) );

		// Delivery tier first (paid, then house, then sample), then priority.
		$tiers = array();
		foreach ( $filtered as $ad_id ) {
			$tiers[ $ad_id ] = $this->get_delivery_tier( $ad_id, $placement_id );
		}

		// An AMP page this plugin cannot detect cannot count views, so a paid
		// ad would be delivered unbilled: serve house ads only there.
		if ( 'unknown' === \WBAM\Frontend\Frontend::amp_state() ) {
			$tiers    = array_filter(
				$tiers,
				static function ( $tier ) {
					return $tier < self::TIER_PAID;
				}
			);
			$filtered = array_keys( $tiers );
		}

		usort(
			$filtered,
			function ( $a, $b ) use ( $tiers ) {
				if ( $tiers[ $a ] !== $tiers[ $b ] ) {
					return $tiers[ $b ] - $tiers[ $a ];
				}

				// Default priority is 5 if not set. Higher priority first.
				$priority_a = (int) get_post_meta( $a, '_wbam_priority', true );
				$priority_b = (int) get_post_meta( $b, '_wbam_priority', true );

				return ( $priority_b ? $priority_b : 5 ) - ( $priority_a ? $priority_a : 5 );
			}
		);

		/**
		 * Filter the render mode for a placement.
		 *
		 * Slot policy: a rotating placement shows `wbam_placement_ad_count`
		 * ads per load (one by default), never every creative that targets
		 * it. Placements that legitimately render every eligible ad can opt
		 * out per-placement by returning 'stack' for their slug.
		 *
		 * @since 2.7.0
		 * @param string $render_mode  'rotate' (default) or 'stack'.
		 * @param string $placement_id Placement slug being rendered.
		 */
		$render_mode = apply_filters( 'wbam_placement_render_mode', 'rotate', $placement_id );

		/**
		 * Filter how many ads a rotating placement shows per page load.
		 * Pro's "Max ads at once" column on the Placements matrix sets it.
		 *
		 * @since 3.2.0
		 * @param int    $count        Ads to show; 0 shows every eligible ad.
		 * @param string $placement_id Placement ID.
		 */
		$count = max( 0, (int) apply_filters( 'wbam_placement_ad_count', 1, $placement_id ) );

		if ( count( $filtered ) > 1 ) {
			// Higher tiers take the places first; a lower tier only fills
			// places nothing above can serve. Rotate draws up to $count
			// winners, stack keeps every ad of the top tier that can serve.
			$pools = array();
			foreach ( $filtered as $ad_id ) {
				$pools[ $tiers[ $ad_id ] ][] = (int) $ad_id;
			}
			krsort( $pools );

			$winners = array();
			foreach ( $pools as $tier => $pool ) {
				$pool = array_values( array_unique( $pool ) );

				if ( 'rotate' !== $render_mode ) {
					$winners = array_values( array_filter( $pool, array( $this, 'ad_is_renderable' ) ) );
					if ( $winners ) {
						break;
					}
					continue;
				}

				$open = $count ? $count - count( $winners ) : -1;
				while ( $pool && 0 !== $open ) {
					$pick = $this->pick_winner( $pool, $placement_id, (int) $tier );
					if ( null === $pick ) {
						break;
					}
					$winners[] = $pick;
					$pool      = array_values( array_diff( $pool, array( $pick ) ) );
					--$open;
				}
				if ( 0 === $open ) {
					break;
				}
			}

			$filtered = $winners;

			// Every eligible ad already showed on this page: repeat one
			// rather than leave the slot empty.
			if ( empty( $filtered ) && ! $this->ignore_page_cap ) {
				$this->ignore_page_cap = true;
				$filtered              = $this->get_ads_for_placement( $placement_id );
				$this->ignore_page_cap = false;
				return $this->allow_repeats( $placement_id, $filtered );
			}
		}

		$filtered = $this->allow_repeats( $placement_id, $filtered );

		/**
		 * Filter the ads returned for a placement.
		 *
		 * @since 2.3.0
		 * @param array  $filtered     Array of ad IDs that passed targeting.
		 * @param string $placement_id Placement ID.
		 * @param array  $ad_ids       Original array of ad IDs before targeting.
		 */
		return apply_filters( 'wbam_ads_for_placement', $filtered, $placement_id, $ad_ids );
	}

	/**
	 * Mark the selected ads that already showed on this page as allowed to
	 * repeat in this placement. Selection only keeps such an ad when the
	 * placement has no unshown alternative (the single-candidate case or the
	 * repeat fallback above), so this never trades variety for a repeat.
	 *
	 * @param string $placement_id Placement ID.
	 * @param int[]  $ad_ids       Selected ad IDs.
	 * @return int[] The same IDs.
	 */
	private function allow_repeats( $placement_id, $ad_ids ) {
		foreach ( (array) $ad_ids as $ad_id ) {
			if ( isset( $this->rendered_ad_ids[ (int) $ad_id ] ) ) {
				$this->repeat_allowed[ (string) $placement_id ][ (int) $ad_id ] = true;
			}
		}
		return $ad_ids;
	}

	/**
	 * The real pixel size of a responsive ad whose size is known: a format
	 * with fixed dimensions, the width and height stored when the image was
	 * uploaded, or the uploaded image's own size. A responsive ad stores
	 * the "responsive" format, which has no dimensions, so without this the
	 * slot reserved the placement's tallest shape (QA bounce, card
	 * 10469873337).
	 *
	 * @param int    $ad_id Ad ID.
	 * @param string $type  Ad type.
	 * @return array{width:int, height:int} Zeros when unknown.
	 */
	private function known_size( $ad_id, $type ) {
		$dims = \WBAM\Core\Ad_Formats::get_resolved_dimensions( $ad_id );
		if ( ! $dims['width'] || ! $dims['height'] ) {
			$dims = \WBAM\Core\Ad_Formats::get_ad_dimensions( $ad_id );
		}
		if ( ( ! $dims['width'] || ! $dims['height'] ) && 'image' === $type ) {
			$data     = (array) get_post_meta( $ad_id, '_wbam_ad_data', true );
			$image_id = ! empty( $data['image_id'] ) ? (int) $data['image_id'] : ( ! empty( $data['image_url'] ) ? attachment_url_to_postid( (string) $data['image_url'] ) : 0 );
			$meta     = $image_id ? wp_get_attachment_metadata( $image_id ) : array();
			if ( ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
				$dims = array(
					'width'  => (int) $meta['width'],
					'height' => (int) $meta['height'],
				);
			}
		}
		return $dims;
	}

	/**
	 * Delivery tier of an ad in a placement.
	 *
	 * Plugin sample ads never outrank the owner's own ads; everything else
	 * is a house ad until an extension (Pro) marks it paid.
	 *
	 * @since 3.2.0
	 * @param int    $ad_id        Ad ID.
	 * @param string $placement_id Placement ID.
	 * @return int One of the TIER_* constants, or any int from the filter.
	 */
	public function get_delivery_tier( $ad_id, $placement_id ) {
		$is_sample = get_post_meta( $ad_id, '_wbam_is_demo', true ) || get_post_meta( $ad_id, '_wbam_sample_ad', true );

		/**
		 * Filter an ad's delivery tier. Higher tiers win the slot first.
		 *
		 * @since 3.2.0
		 * @param int    $tier         Placement_Engine::TIER_SAMPLE, TIER_HOUSE or TIER_PAID.
		 * @param int    $ad_id        Ad ID.
		 * @param string $placement_id Placement ID.
		 */
		return (int) apply_filters( 'wbam_ad_delivery_tier', $is_sample ? self::TIER_SAMPLE : self::TIER_HOUSE, $ad_id, $placement_id );
	}

	/**
	 * The rel attribute for an ad's click-through link.
	 *
	 * An ad link is an advertisement, so it carries rel="sponsored" (Google
	 * requires paid links to be qualified) on every surface: the live ad,
	 * the editor preview and links inside a Code ad. The one exception is a
	 * house or sample ad that points at this site itself: an internal link
	 * is not a paid one.
	 *
	 * @since 3.2.0
	 * @param int    $ad_id Ad ID.
	 * @param string $url   The link's address. Since 3.2.0; empty treats the link as external.
	 * @return string
	 */
	public function get_ad_link_rel( $ad_id, $url = '' ) {
		$internal = '' !== (string) $url && self::is_internal_url( (string) $url );
		$rel      = $internal && $this->get_delivery_tier( $ad_id, '' ) < self::TIER_PAID ? 'noopener' : 'sponsored noopener';

		/**
		 * Filter the rel attribute of an ad's click-through link. Return
		 * 'noopener' to stop marking a link as sponsored.
		 *
		 * @since 3.2.0
		 * @param string $rel   Space-separated rel tokens.
		 * @param int    $ad_id Ad ID.
		 * @param string $url   The link's address, or '' when unknown.
		 */
		return (string) apply_filters( 'wbam_ad_link_rel', $rel, $ad_id, (string) $url );
	}

	/**
	 * Whether a URL points at this site (relative, or this site's host).
	 *
	 * @since 3.2.0
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_internal_url( $url ) {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( null === $host || false === $host || '' === $host ) {
			return 0 !== strpos( ltrim( $url ), '//' ) && ! preg_match( '#^[a-z][a-z0-9+.-]*:#i', ltrim( $url ) );
		}
		return strtolower( (string) $host ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	}

	/**
	 * Add rel="sponsored noopener" to the outbound links in an ad's own
	 * markup (a Code ad) that do not already say sponsored or nofollow.
	 *
	 * @since 3.2.0
	 * @param string $html  Ad markup.
	 * @param int    $ad_id Ad ID.
	 * @return string
	 */
	public function qualify_ad_links( $html, $ad_id ) {
		if ( false === stripos( (string) $html, '<a' ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return (string) $html;
		}
		$tags = new \WP_HTML_Tag_Processor( (string) $html );
		while ( $tags->next_tag( array( 'tag_name' => 'a' ) ) ) {
			$href = (string) $tags->get_attribute( 'href' );
			if ( '' === $href ) {
				continue;
			}
			$have = (array) preg_split( '/\s+/', strtolower( trim( (string) $tags->get_attribute( 'rel' ) ) ), -1, PREG_SPLIT_NO_EMPTY );
			if ( array_intersect( $have, array( 'sponsored', 'nofollow' ) ) ) {
				continue;
			}
			$want = (array) preg_split( '/\s+/', $this->get_ad_link_rel( $ad_id, $href ), -1, PREG_SPLIT_NO_EMPTY );
			$rel  = array_values( array_unique( array_merge( $have, $want ) ) );
			if ( $rel !== $have ) {
				$tags->set_attribute( 'rel', implode( ' ', $rel ) );
			}
		}
		return $tags->get_updated_html();
	}

	/**
	 * Pick one renderable ad from a pool of same-tier ads.
	 *
	 * Fill-fallback: when the pick cannot render right now (already shown
	 * elsewhere on this page, broken creative) it leaves the pool and the
	 * next pick is tried, so the slot stays full while any option remains.
	 *
	 * @param int[]  $pool         Ad IDs of one tier.
	 * @param string $placement_id Placement ID.
	 * @param int    $tier         The pool's tier.
	 * @return int|null
	 */
	private function pick_winner( array $pool, $placement_id, $tier ) {
		$frequency = Frequency_Manager::get_instance();

		while ( ! empty( $pool ) ) {
			/**
			 * Choose the winner from a pool of same-tier ads. Return an ID
			 * from the pool, or null for the default priority-weighted draw.
			 *
			 * @since 3.2.0
			 * @param int|null $pick         Chosen ad ID.
			 * @param int[]    $pool         Candidate ad IDs.
			 * @param string   $placement_id Placement ID.
			 * @param int      $tier         The pool's delivery tier.
			 */
			$candidate = apply_filters( 'wbam_rotation_pick', null, $pool, $placement_id, $tier );
			if ( ! in_array( (int) $candidate, $pool, true ) ) {
				$candidate = $frequency->get_weighted_random( $pool );
			}
			if ( null === $candidate ) {
				return null;
			}

			if ( $this->ad_is_renderable( (int) $candidate ) ) {
				return (int) $candidate;
			}

			$pool = array_values( array_diff( $pool, array( (int) $candidate ) ) );
		}

		return null;
	}

	/**
	 * Render an ad.
	 *
	 * @param int   $ad_id   Ad ID.
	 * @param array $options Options.
	 * @return string
	 */
	public function render_ad( $ad_id, $options = array() ) {
		$ad_id = (int) $ad_id;

		$enabled = get_post_meta( $ad_id, '_wbam_enabled', true );
		if ( ! $enabled ) {
			return '';
		}

		// A setup-wizard sample is a preview for people who can edit ads.
		// Every door renders through here (placements, the Ad block,
		// [wbam_ad], [wbam_ads], widgets, A/B variants), so visitors and
		// members never receive one, whichever way it was placed.
		if ( get_post_meta( $ad_id, '_wbam_sample_ad', true ) && ! current_user_can( 'edit_posts' ) ) {
			return '';
		}

		// Per-creative page cap: an ad renders at most once per request
		// regardless of how many placements it targets. Prevents the
		// "same ad 6 times on one page" experience when an advertiser
		// enables every compatible placement on a single creative.
		//
		// Bypass by setting $options['allow_duplicate'] = true (reserved
		// for surfaces that legitimately need the same ad twice, e.g.
		// preview screens).
		//
		// $options['explicit'] = true marks a render the owner asked for by
		// id ([wbam_ad id], [wbam_ads ids], the Ad block, a widget with an
		// ad chosen, wbam_display_ad()). The cap only arbitrates between
		// automatic placements, so an explicit render always shows; it is
		// still recorded so automatic placements on the same page pick a
		// different ad instead of repeating it (card 10469873408).
		$explicit        = ! empty( $options['explicit'] );
		$allow_duplicate = ! empty( $options['allow_duplicate'] ) || $explicit;

		/**
		 * Filter whether the once-per-request page cap is enforced for an ad.
		 * Lets a site owner opt out per placement (e.g. a sticky bar that must
		 * always show, even if the same ad already rendered elsewhere).
		 *
		 * @since 2.8.0
		 * @param bool  $enforce_cap Whether to enforce the cap. Defaults to
		 *                           the inverse of $options['allow_duplicate'].
		 * @param int   $ad_id       Ad ID being rendered.
		 * @param array $options     Render options passed to render_ad().
		 */
		$enforce_cap = apply_filters( 'wbam_enforce_page_cap', ! $allow_duplicate, $ad_id, $options );

		$placement_key = isset( $options['placement'] ) ? (string) $options['placement'] : '';
		if ( $enforce_cap && isset( $this->rendered_ad_ids[ $ad_id ] ) && empty( $this->repeat_allowed[ $placement_key ][ $ad_id ] ) ) {
			return '';
		}

		// Full delivery gate on EVERY render path. Placement selection
		// already filters through Targeting_Engine::should_display(), but
		// by-id surfaces (the [wbam_ad] / [wbam_ads] shortcodes) used to
		// reach here directly - honouring _wbam_enabled above while
		// silently ignoring schedule windows, impression caps, session
		// limits, geo, and the wbam_should_display_ad filter. An expired
		// seasonal creative dropped into a post with a shortcode kept
		// serving years past its end date. Admin/preview surfaces are
		// exempt (an owner must be able to preview a scheduled ad), and
		// callers that already gated can pass skip_targeting to avoid the
		// re-check.
		if ( empty( $options['skip_targeting'] ) && ! is_admin() ) {
			$targeting = \WBAM\Modules\Targeting\Targeting_Engine::get_instance();
			if ( ! $targeting->should_display( $ad_id ) ) {
				return '';
			}
		}

		$data    = get_post_meta( $ad_id, '_wbam_ad_data', true );
		$ad_type = isset( $data['type'] ) ? $data['type'] : '';

		$handler = $this->get_ad_type( $ad_type );
		if ( ! $handler ) {
			return '';
		}

		$output    = $handler->render( $ad_id, $options );
		$placement = isset( $options['placement'] ) ? $options['placement'] : '';

		// Track only renders that actually produced output — an empty
		// string (disabled handler, missing image URL) should not count
		// as "shown" and block the ad from appearing elsewhere.
		if ( ( $enforce_cap || $explicit ) && '' !== $output ) {
			$this->rendered_ad_ids[ $ad_id ] = true;
		}

		// Wrap every rendered ad in a standard container carrying BOTH
		// the .wbam-ad-slot class (responsive rules: max-width:100%,
		// aspect-ratio preservation) and the canonical .wbam-ad class,
		// which the frontend contract depends on: frontend.js attaches
		// the click-tracking listener to .wbam-ad[data-ad-id], and
		// frontend.css applies the base/print/focus rules to .wbam-ad.
		// No ad-type handler emits .wbam-ad itself, so this wrapper is
		// the single source of that class.
		if ( '' !== $output ) {
			// Safety net (owner decision, card 10342761510): every render
			// path funnels through here, so this is the one place that
			// guarantees the frontend CSS/JS is on for an ad that
			// enqueue_assets()'s cheap page-level prediction could not see
			// coming (a widget, a template do_shortcode() call outside
			// post_content, etc). No-op if it is already on.
			if ( ! is_admin() ) {
				\WBAM\Frontend\Frontend::get_instance()->enqueue_render_time_assets();
			}

			$is_responsive = '1' === (string) get_post_meta( $ad_id, '_wbam_is_responsive', true );
			$classes       = 'wbam-ad wbam-ad-slot';
			$sized_style   = '';
			if ( $is_responsive ) {
				$classes .= ' wbam-ad-slot--responsive';
				// Responsive means "scale to the column". Only third-party
				// markup (code, AdSense) has an unknown size and keeps the
				// placement's reserve; an image, rich or video ad of known
				// size reserves its own ratio, not the tallest shape the
				// placement accepts (~110px bands around a banner, card
				// 10578442434).
				$type = (string) get_post_meta( $ad_id, '_wbam_ad_type', true );
				$dims = in_array( $type, array( 'code', 'adsense' ), true )
					? array(
						'width'  => 0,
						'height' => 0,
					)
					: $this->known_size( $ad_id, $type );
				if ( $dims['width'] > 0 && $dims['height'] > 0 ) {
					$classes    .= ' wbam-ad-slot--sized';
					$sized_style = sprintf( ' style="--wbam-ad-ar:%1$d / %2$d;--wbam-ad-w:%1$dpx;--wbam-ad-h:%2$dpx"', $dims['width'], $dims['height'] );
				}
			} else {
				// The creative reserves height by its own shape, not the
				// slot's tallest accepted one (see frontend.css).
				$shape = \WBAM\Core\Placement_Format_Map::shape_for_ad( $ad_id );
				if ( '' !== $shape ) {
					$classes .= ' wbam-ad-slot--shape-' . sanitize_html_class( $shape );
				}
				// Known pixel size: the creative reserves exactly its own
				// aspect ratio at any column width (frontend.css).
				$dims = \WBAM\Core\Ad_Formats::get_resolved_dimensions( $ad_id );
				if ( $dims['width'] > 0 && $dims['height'] > 0 ) {
					$classes    .= ' wbam-ad-slot--sized';
					$sized_style = sprintf( ' style="--wbam-ad-ar:%1$d / %2$d;--wbam-ad-w:%1$dpx;--wbam-ad-h:%2$dpx"', $dims['width'], $dims['height'] );
				}
			}
			/**
			 * Filter the extra CSS class added to every rendered ad's
			 * container wrapper.
			 *
			 * Plug and play (owner decision, card 10343726590): no Settings
			 * UI field any more. A site's already-stored `container_class`
			 * is this filter's default, so nothing changes silently; a
			 * developer who wants a class without a field to click uses
			 * this filter instead.
			 *
			 * @since 3.2.0
			 * @param string $container_class Extra class, or '' for none.
			 */
			$container_class = sanitize_html_class( (string) apply_filters( 'wbam_ad_container_class', \WBAM\Core\Settings_Helper::get( 'container_class', '' ) ) );
			if ( '' !== $container_class ) {
				$classes .= ' ' . $container_class;
			}

			// Ad-disclosure label. The `ad_label` / `ad_label_position` settings
			// and the .wbam-ad-label-{above,below} CSS shipped, but nothing ever
			// emitted the markup — so the disclosure a site owner configured
			// never appeared. Render it here (the single wrapping point) when a
			// non-empty label is set.
			// Default to a disclosure until the owner saves one; a label they
			// clear on purpose is stored as '' and still wins.
			$label_text = trim( (string) \WBAM\Core\Settings_Helper::get( 'ad_label', __( 'Advertisement', 'wb-ads-rotator-with-split-test' ) ) );
			$label_pos  = 'below' === \WBAM\Core\Settings_Helper::get( 'ad_label_position', 'above' ) ? 'below' : 'above';
			$label_html = '';
			/**
			 * Whether this ad carries the disclosure label. The site's own
			 * signup form is not an advertisement, so Email Capture ads go
			 * without it unless this filter says otherwise.
			 *
			 * @since 3.2.0
			 * @param bool   $show    Whether to print the label.
			 * @param int    $ad_id   Ad ID.
			 * @param string $ad_type Ad type ID.
			 */
			$show_label = (bool) apply_filters( 'wbam_show_ad_label', 'email_capture' !== $ad_type, $ad_id, $ad_type );

			// A setup-wizard sample is shown only to people who can edit ads;
			// say so on the ad itself (card 10578437010).
			if ( get_post_meta( $ad_id, '_wbam_sample_ad', true ) && current_user_can( 'edit_posts' ) ) {
				$show_label = true;
				$label_text = __( 'Sample ad · only you can see this', 'wb-ads-rotator-with-split-test' );
			}
			if ( $show_label && '' !== $label_text ) {
				$label_html = sprintf(
					'<span class="wbam-ad-label wbam-ad-label-%1$s">%2$s</span>',
					esc_attr( $label_pos ),
					esc_html( $label_text )
				);
			}

			$inner = 'below' === $label_pos
				? $output . $label_html
				: $label_html . $output;

			// Counting: frontend.js (or amp-analytics on AMP) sends the slot
			// key once the ad has been on screen. Nothing per request goes in
			// the markup, so a cached page keeps counting.
			$slot_key = \WBAM\Frontend\Frontend::slot_key( $ad_id, $placement );
			$amp      = 'amp' === \WBAM\Frontend\Frontend::amp_state();
			$dom_id   = $amp ? wp_unique_id( 'wbam-ad-' . $ad_id . '-' ) : '';

			$output = sprintf(
				'<div class="%1$s" data-ad-id="%2$d" data-responsive="%3$s"%4$s>%5$s</div>',
				esc_attr( $classes ),
				$ad_id,
				$is_responsive ? '1' : '0',
				( $placement ? ' data-placement="' . esc_attr( $placement ) . '"' : '' ) . ' data-wbam-k="' . esc_attr( $slot_key ) . '"' . ( $dom_id ? ' id="' . esc_attr( $dom_id ) . '"' : '' ) . $sized_style,
				$inner // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ad rendered upstream by ad type handler; label escaped above.
			);

			if ( $amp ) {
				$output .= \WBAM\Frontend\Frontend::amp_analytics( $dom_id, $ad_id, $placement ); // JSON from wp_json_encode() of code-built values.
			}

			if ( ! is_admin() ) {
				\WBAM\Frontend\Frontend::note_counting( 'rendered' );
			}
		}

		/**
		 * Filter the ad output HTML.
		 *
		 * @since 1.0.0
		 * @param string $output    Ad output HTML.
		 * @param int    $ad_id     Ad ID.
		 * @param string $placement Placement ID.
		 */
		return apply_filters( 'wbam_ad_output', $output, $ad_id, $placement );
	}

	/**
	 * Render every ad assigned to a placement, wrapped in the standard
	 * `.wbam-placement` container.
	 *
	 * Single source for "render a whole placement slot" — used by
	 * Before/After Archive Placement (both the classic-theme hook and the
	 * block-safe `render_block_core/query` filter) and the `wb-ads/placement`
	 * block, so all three can't drift into different markup.
	 *
	 * @since 3.2.0
	 * @param string $placement_id Placement ID.
	 * @param string $tag          Wrapper element: 'div', or 'li' when the slot sits in a list.
	 * @return string HTML, or '' if the placement has nothing to show.
	 */
	public function render_placement( $placement_id, $tag = 'div' ) {
		$ads = $this->get_ads_for_placement( $placement_id );

		if ( empty( $ads ) ) {
			return '';
		}

		// CSS class suffix uses hyphens (matches every existing placement's
		// hand-written wrapper - e.g. `before_archive` -> `wbam-placement-before-archive`),
		// while $placement_id itself (data attrs, get_ads_for_placement()) keeps underscores.
		$css_suffix = sanitize_html_class( str_replace( '_', '-', $placement_id ) );

		$inner = '';
		foreach ( $ads as $ad_id ) {
			$inner .= $this->render_ad( $ad_id, array( 'placement' => $placement_id ) );
		}

		// Every candidate can still drop out at render time (page cap,
		// targeting, a broken creative). No ad, no wrapper: an empty
		// padded box is a layout gap on the owner's page.
		if ( '' === $inner ) {
			return '';
		}

		$tag = 'li' === $tag ? 'li' : 'div';

		return '<' . $tag . ' class="wbam-placement wbam-placement-' . esc_attr( $css_suffix ) . '">' . $inner . '</' . $tag . '>';
	}

	/**
	 * Inner HTML for an ad widget, shared by every ad widget (WB Ad Manager,
	 * BuddyPress profile/activity/group, bbPress forum/topic) so they cannot
	 * drift: an ad chosen in the widget is shown on its own; no ad chosen
	 * rotates the placement the widget is set to, Widget by default or one of
	 * the owner's own placements (card 10371281720).
	 *
	 * @since 3.2.0
	 * @param int    $ad_id        Ad chosen in the widget, 0 for rotation.
	 * @param string $placement_id Placement the widget rotates. Unknown ids fall back to 'widget'.
	 * @return string HTML, or '' when nothing can show.
	 */
	public function render_widget_ad( $ad_id, $placement_id = 'widget' ) {
		$ad_id        = absint( $ad_id );
		$placement_id = $this->widget_placement_id( $placement_id );
		if ( $ad_id ) {
			$ad = $this->render_ad(
				$ad_id,
				array(
					'placement' => $placement_id,
					'explicit'  => true,
				)
			);
			return '' === $ad ? '' : '<div class="wbam-placement wbam-placement-' . esc_attr( sanitize_html_class( str_replace( '_', '-', $placement_id ) ) ) . '">' . $ad . '</div>';
		}
		return $this->render_placement( $placement_id );
	}

	/**
	 * The placement an ad widget rotates: 'widget', or one of the owner's
	 * own placements while it exists. A removed one falls back to 'widget'.
	 *
	 * @since 3.2.0
	 * @param mixed $placement_id Saved widget value.
	 * @return string
	 */
	public function widget_placement_id( $placement_id ) {
		$placement_id = sanitize_key( (string) $placement_id );

		return Slot_Placement::is_slot_id( $placement_id ) && isset( $this->placements[ $placement_id ] ) ? $placement_id : 'widget';
	}

	/**
	 * Whether a placement shows only where the owner puts it (a WB Ad widget
	 * or the WB Ad Placement block): Widget and the owner's own placements.
	 * Every other placement shows by itself through its theme hook.
	 *
	 * @since 3.2.0
	 * @param string $placement_id Placement id.
	 * @return bool
	 */
	public static function is_placed_by_owner( $placement_id ) {
		return 'widget' === (string) $placement_id || Slot_Placement::is_slot_id( $placement_id );
	}

	/**
	 * The "Rotate ads from" field every ad widget form shows: Widget plus the
	 * owner's own placements, with a link to add one.
	 *
	 * @since 3.2.0
	 * @param \WP_Widget           $widget   Widget whose form is drawn.
	 * @param array<string, mixed> $instance Saved widget settings.
	 * @return void
	 */
	public function widget_placement_field( \WP_Widget $widget, $instance ) {
		$saved   = sanitize_key( (string) ( $instance['placement'] ?? 'widget' ) );
		$current = $this->widget_placement_id( $saved );
		$field   = $widget->get_field_id( 'placement' );
		$choices = array_filter(
			$this->placements,
			static function ( $id ) {
				return self::is_placed_by_owner( $id );
			},
			ARRAY_FILTER_USE_KEY
		);
		?>
		<?php if ( count( $choices ) > 1 ) : ?>
			<p>
				<label for="<?php echo esc_attr( $field ); ?>"><?php esc_html_e( 'Rotate ads from', 'wb-ads-rotator-with-split-test' ); ?></label>
				<select class="widefat" id="<?php echo esc_attr( $field ); ?>" name="<?php echo esc_attr( $widget->get_field_name( 'placement' ) ); ?>">
					<?php foreach ( $choices as $id => $placement ) : ?>
						<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $current, $id ); ?>><?php echo esc_html( $placement->get_name() ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
		<?php else : ?>
			<?php // Nothing to choose: say where it rotates from instead of a one-option list. ?>
			<input type="hidden" name="<?php echo esc_attr( $widget->get_field_name( 'placement' ) ); ?>" value="<?php echo esc_attr( $current ); ?>">
			<p class="description"><?php esc_html_e( 'Rotates the ads that have the Sidebar widget placement ticked.', 'wb-ads-rotator-with-split-test' ); ?></p>
		<?php endif; ?>
		<?php if ( $saved !== $current ) : ?>
			<p class="description"><?php esc_html_e( 'The placement this widget used was removed, so it now rotates Widget.', 'wb-ads-rotator-with-split-test' ); ?></p>
		<?php endif; ?>
		<?php if ( current_user_can( 'manage_options' ) ) : ?>
			<p class="description">
				<?php esc_html_e( 'Selling two spots in one sidebar separately?', 'wb-ads-rotator-with-split-test' ); ?>
				<a href="<?php echo esc_url( \WBAM\Admin\Placement_Settings::add_url() ); ?>"><?php esc_html_e( 'Add a placement', 'wb-ads-rotator-with-split-test' ); ?></a>
			</p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Why an ad widget is empty, for editors only; visitors get ''.
	 *
	 * @since 3.2.0
	 * @param int    $ad_id        Ad chosen in the widget, 0 for rotation.
	 * @param string $placement_id Placement the widget rotates.
	 * @return string
	 */
	public function widget_editor_hint( $ad_id, $placement_id = 'widget' ) {
		$ad_id = absint( $ad_id );
		if ( $ad_id ) {
			return \WBAM\Core\Ad_Status::editor_hint( $ad_id );
		}
		if ( ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		$placement = $this->get_placement( $this->widget_placement_id( $placement_id ) );

		return \WBAM\Core\Ad_Status::note(
			/* translators: %s: placement name, e.g. Widget or Top Sidebar. */
			sprintf( __( 'No live ad has the %s placement ticked.', 'wb-ads-rotator-with-split-test' ), $placement ? $placement->get_name() : __( 'Sidebar widget', 'wb-ads-rotator-with-split-test' ) )
		);
	}

	/**
	 * Clear placement cache when an ad is saved.
	 *
	 * Clears cache for all placements the ad uses, ensuring fresh
	 * query results after ad configuration changes.
	 *
	 * @since 2.3.1
	 *
	 * @param int $ad_id Ad post ID.
	 */
	public function clear_placement_cache( $ad_id ) {
		$placements = get_post_meta( $ad_id, '_wbam_placements', true );

		if ( ! empty( $placements ) && is_array( $placements ) ) {
			foreach ( $placements as $placement_id ) {
				$cache_key = 'wbam_placement_ads_' . sanitize_key( $placement_id );
				wp_cache_delete( $cache_key, 'wbam' );
			}
		}

		// Also clear cache for all registered placements in case ad was removed from some.
		foreach ( array_keys( $this->placements ) as $placement_id ) {
			$cache_key = 'wbam_placement_ads_' . sanitize_key( $placement_id );
			wp_cache_delete( $cache_key, 'wbam' );
		}
	}

	/**
	 * Clear placement cache when an ad is deleted or trashed.
	 *
	 * @since 2.3.1
	 *
	 * @param int $post_id Post ID.
	 */
	public function maybe_clear_cache_on_delete( $post_id ) {
		if ( 'wbam-ad' === get_post_type( $post_id ) ) {
			$this->clear_placement_cache( $post_id );
		}
	}

	/**
	 * Cheap renderability probe used by Phase I.1 fill-fallback.
	 *
	 * Returns false when render_ad() would short-circuit on this
	 * request — currently that's the per-page dedup case (the ad
	 * already rendered in another slot during this page load) and
	 * the disabled-ad case. Format / session / package gates were
	 * already applied by the caller, so we don't re-check them here.
	 *
	 * Pure read; no side effects on the page-cap registry.
	 *
	 * @since 2.8.1
	 * @param int $ad_id Ad post ID.
	 * @return bool
	 */
	public function ad_is_renderable( $ad_id ) {
		$ad_id = (int) $ad_id;
		if ( $ad_id <= 0 ) {
			return false;
		}

		if ( ! $this->ignore_page_cap && isset( $this->rendered_ad_ids[ $ad_id ] ) ) {
			return false;
		}

		$enabled = get_post_meta( $ad_id, '_wbam_enabled', true );
		if ( ! $enabled ) {
			return false;
		}

		// A sample the viewer may not see gives up the slot (see render_ad()).
		if ( get_post_meta( $ad_id, '_wbam_sample_ad', true ) && ! current_user_can( 'edit_posts' ) ) {
			return false;
		}

		// Creative-health probe: an enabled ad whose creative cannot render
		// (image deleted from the media library, required field empty) must
		// lose the slot to a healthy competitor, not blank it. Kept cheap by
		// design - types opt in via has_creative(), which checks required
		// fields without rendering; types without the method are assumed
		// healthy, exactly as before.
		$data    = get_post_meta( $ad_id, '_wbam_ad_data', true );
		$type_id = isset( $data['type'] ) ? $data['type'] : '';
		$handler = $this->get_ad_type( $type_id );
		if ( $handler && method_exists( $handler, 'has_creative' ) && ! $handler->has_creative( $ad_id ) ) {
			return false;
		}

		return true;
	}
}
