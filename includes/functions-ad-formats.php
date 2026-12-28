<?php
/**
 * Global helper functions for ad format matching.
 *
 * Thin procedural wrappers over WBAM\Core\Ad_Formats so third-party
 * code (themes, add-ons, site-specific mu-plugins) can call into the
 * matching layer without referencing the namespaced class directly.
 *
 * See docs/superpowers/plans/2026-04-15-format-aware-placement-matching.md
 *
 * @package WB_Ad_Manager
 * @since   2.8.1
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WBAM\Core\Ad_Formats;
use WBAM\Core\Settings_Helper;

if ( ! function_exists( 'wbam_asset_url' ) ) {
	/**
	 * Build a plugin asset URL, inserting the SCRIPT_DEBUG minification
	 * suffix before the extension.
	 *
	 * Single source of truth for "which file does this handle load" —
	 * every wp_register_style()/wp_register_script()/wp_enqueue_*() call
	 * for a FREE-plugin-owned CSS/JS file must go through here instead of
	 * inlining its own `defined( 'SCRIPT_DEBUG' ) ...` copy, so the build
	 * only has to keep one rule true: ship both the source and the .min,
	 * and let this decide which loads.
	 *
	 * Accepts a path relative to assets/ ("css/toast.css") or a full
	 * plugin-relative path ("blocks/editor.js") for the one non-assets/
	 * case (block editor scripts).
	 *
	 * @since 3.2.0
	 * @param string $relative_path Path relative to assets/, or a full
	 *                              plugin-relative path starting with
	 *                              'assets/' or 'blocks/'.
	 * @return string Absolute URL with the .min suffix inserted unless
	 *                SCRIPT_DEBUG is on.
	 */
	function wbam_asset_url( $relative_path ) {
		$relative_path = ltrim( (string) $relative_path, '/' );

		if ( 0 !== strpos( $relative_path, 'assets/' ) && 0 !== strpos( $relative_path, 'blocks/' ) ) {
			$relative_path = 'assets/' . $relative_path;
		}

		$suffix = ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) ? '' : '.min';

		/**
		 * Filter the minification suffix an asset URL resolves to.
		 *
		 * Exists so the test suite can drive the SCRIPT_DEBUG-on (source
		 * file) path without defining the SCRIPT_DEBUG constant globally,
		 * which would leak into every other test in the run.
		 *
		 * @since 3.2.0
		 * @param string $suffix        '.min' or ''.
		 * @param string $relative_path The path passed to wbam_asset_url().
		 */
		$suffix = apply_filters( 'wbam_asset_suffix', $suffix, $relative_path );
		$dot    = strrpos( $relative_path, '.' );

		if ( false !== $dot ) {
			$relative_path = substr( $relative_path, 0, $dot ) . $suffix . substr( $relative_path, $dot );
		}

		return WBAM_URL . $relative_path;
	}
}

if ( ! function_exists( 'wbam_csv_safe' ) ) {
	/**
	 * Neutralise a CSV cell a spreadsheet would run as a formula.
	 *
	 * Per OWASP (CSV injection), a cell starting with = + - @, a tab or a
	 * carriage return is prefixed with an apostrophe so Excel and Sheets
	 * show it as text. Numbers (a negative amount) and a lone placeholder
	 * character pass through unchanged.
	 *
	 * @since 3.2.0
	 * @param mixed $value Cell value.
	 * @return mixed The value, or the prefixed string.
	 */
	function wbam_csv_safe( $value ) {
		if ( ! is_string( $value ) ) {
			return $value;
		}
		// Stored names hold entities; a spreadsheet prints "&amp;" as it stands.
		$value = wp_specialchars_decode( $value, ENT_QUOTES );
		if ( is_numeric( $value ) || strlen( $value ) < 2 ) {
			return $value;
		}

		return false !== strpos( "=+-@\t\r", $value[0] ) ? "'" . $value : $value;
	}
}

if ( ! function_exists( 'wbam_fputcsv' ) ) {
	/**
	 * Write one CSV row with every cell run through wbam_csv_safe().
	 *
	 * Every CSV export in both plugins writes rows through here.
	 *
	 * @since 3.2.0
	 * @param resource          $handle Writable handle.
	 * @param array<int, mixed> $fields Row cells.
	 * @return int|false Bytes written, or false on failure.
	 */
	function wbam_fputcsv( $handle, array $fields ) {
		return fputcsv( $handle, array_map( 'wbam_csv_safe', $fields ), ',', '"', '\\' );
	}
}

if ( ! function_exists( 'wbam_update_ad_data' ) ) {
	/**
	 * Merge changes into an ad's `_wbam_ad_data` and save it.
	 *
	 * Every save path goes through here, so a partial save (the advertiser
	 * portal, a REST update, an ability) never clears keys it did not send,
	 * such as the owner's per-placement popup and sticky options.
	 *
	 * Callers pass plain (already unslashed) values. update_post_meta()
	 * unslashes, so the data is slashed once here; without it a code ad's
	 * `\d+` or `class=\"x\"` lost its backslashes on every save.
	 *
	 * @since 3.2.0
	 * @param int                 $ad_id   Ad post ID.
	 * @param array<string,mixed> $changes Keys to set, unslashed.
	 * @return array<string,mixed> The saved data.
	 */
	function wbam_update_ad_data( $ad_id, array $changes ) {
		$data = get_post_meta( (int) $ad_id, '_wbam_ad_data', true );
		$data = array_merge( is_array( $data ) ? $data : array(), $changes );
		update_post_meta( (int) $ad_id, '_wbam_ad_data', wp_slash( $data ) );

		return $data;
	}
}

if ( ! function_exists( 'wbam_icon' ) ) {
	/**
	 * Render a Lucide icon.
	 *
	 * Project standard is Lucide everywhere — no emojis, no dashicons. Templates
	 * in either plugin go through this helper so the markup and CSS hook class
	 * stay consistent. The `wbam-lucide` script handle is registered and
	 * enqueued automatically whenever this function is called.
	 *
	 * Shipped from the FREE plugin so pages that render without the pro plugin
	 * active still get consistent icons. The pro plugin's identical helper is
	 * guarded with function_exists() so free's definition wins at load order.
	 *
	 * @since 2.8.1
	 *
	 * @param string $name Lucide icon name (kebab-case, e.g. "pencil").
	 * @param array  $args {
	 *     Optional. Rendering options.
	 *
	 *     @type string $size  Size token: sm (16px), md (20px, default), lg (24px), xl (32px).
	 *     @type string $class Extra CSS classes appended to the <i>.
	 *     @type string $label Accessible label; empty string marks the icon decorative.
	 * }
	 * @return string HTML markup for the icon (pre-escaped).
	 */
	function wbam_icon( $name, $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'size'  => 'md',
				'class' => '',
				'label' => '',
			)
		);

		$size_class = 'wbam-icon--' . sanitize_key( $args['size'] );
		$classes    = trim( 'wbam-icon ' . $size_class . ' ' . $args['class'] );

		$label_attr = ( '' !== $args['label'] )
			? ' role="img" aria-label="' . esc_attr( $args['label'] ) . '"'
			: ' aria-hidden="true"';

		// Lucide hydration only runs when the library is loaded. Auto-enqueue
		// on both frontend and admin so any template that calls the helper
		// automatically pulls the lib. Safe — wp_enqueue_script is idempotent.
		wp_enqueue_script( 'wbam-lucide' );
		wp_enqueue_style( 'wbam-lucide' );

		return sprintf(
			'<i data-lucide="%s" class="%s"%s></i>',
			esc_attr( sanitize_key( $name ) ),
			esc_attr( $classes ),
			$label_attr
		);
	}
}

if ( ! function_exists( 'wbam_register_lucide' ) ) {
	/**
	 * Register the wbam-lucide script + its .wbam-icon CSS rules.
	 *
	 * Single source of truth for lucide registration. Companion plugins must
	 * NOT re-register this handle — they only call
	 * `wp_enqueue_script( 'wbam-lucide' )` / `wp_enqueue_style( 'wbam-lucide' )`.
	 *
	 * Hooked at `init` priority 1 so the handle is in the WP script registry
	 * before any plugin's enqueue logic runs (typically `wp_enqueue_scripts`
	 * priority 10). The cost is a single row in the registry; the benefit is
	 * deterministic version control: when this plugin updates lucide, every
	 * companion plugin inherits the new version automatically.
	 *
	 * @since 2.8.1
	 * @since 2.9.0 Hooked on init@1 instead of wp_enqueue_scripts@5 so the
	 *              registry is populated before any plugin's enqueue logic runs.
	 */
	function wbam_register_lucide() {
		// Idempotency guard preserves correctness if some third-party code
		// registers `wbam-lucide` first; the contract says they shouldn't, but
		// we don't crash on misbehaviour.
		if ( ! wp_script_is( 'wbam-lucide', 'registered' ) ) {
			wp_register_script(
				'wbam-lucide',
				WBAM_URL . 'assets/vendor/lucide.min.js',
				array(),
				'0.460.0',
				true
			);
			wp_add_inline_script(
				'wbam-lucide',
				'document.addEventListener("DOMContentLoaded",function(){if(typeof lucide!=="undefined"){lucide.createIcons();}});'
			);
		}

		if ( ! wp_style_is( 'wbam-lucide', 'registered' ) ) {
			wp_register_style(
				'wbam-lucide',
				wbam_asset_url( 'css/lucide.css' ),
				array(),
				WBAM_VERSION
			);
		}
	}
	// Register early on init so the handle is available before any plugin or
	// theme reaches `wp_enqueue_scripts`/`admin_enqueue_scripts`. Priority 1
	// keeps it ahead of WP core's late-init handlers.
	add_action( 'init', 'wbam_register_lucide', 1 );
}

if ( ! function_exists( 'wbam_ad_fits_placement' ) ) {
	/**
	 * Whether the given ad is compatible with the given placement.
	 *
	 * Single source of truth for compatibility checks. The render
	 * engine, admin warn banner, ad submission flow, and package
	 * picker all route through this function.
	 *
	 * @since 2.8.1
	 * @param int    $ad_id          Ad post ID.
	 * @param string $placement_slug Placement slug.
	 * @return bool
	 */
	function wbam_ad_fits_placement( $ad_id, $placement_slug ) {
		return Ad_Formats::fits( (int) $ad_id, (string) $placement_slug );
	}
}

if ( ! function_exists( 'wbam_get_ad_format' ) ) {
	/**
	 * Resolve the format slug currently associated with an ad.
	 *
	 * @since 2.8.1
	 * @param int $ad_id Ad post ID.
	 * @return string Format slug (one of the taxonomy keys, or the
	 *                literal 'responsive' fallback).
	 */
	function wbam_get_ad_format( $ad_id ) {
		return Ad_Formats::get_ad_format( (int) $ad_id );
	}
}

if ( ! function_exists( 'wbam_detect_ad_format' ) ) {
	/**
	 * Infer a format slug from pixel dimensions.
	 *
	 * @since 2.8.1
	 * @param int $width  Pixel width.
	 * @param int $height Pixel height.
	 * @return string Format slug.
	 */
	function wbam_detect_ad_format( $width, $height ) {
		return Ad_Formats::detect_by_dimensions( (int) $width, (int) $height );
	}
}

if ( ! function_exists( 'wbam_ad_types_without_placements' ) ) {
	/**
	 * Ad type IDs that are never served through a placement.
	 *
	 * A video ad is played in-stream by the host plugin (MediaShield asks for
	 * a break list), not painted into a header or sidebar slot. The admin
	 * screen has known this since 2.11.1 and says so on the ad edit screen —
	 * but it kept the list to itself, in a private Admin method the frontend
	 * cannot reach, so Placement_Engine went on serving video ads as
	 * standalone banners in every ticked placement (card 10235667764). The
	 * list lives here now, in a file both sides already load, so the notice
	 * and the engine cannot disagree again.
	 *
	 * Listing 'video' is safe with Pro absent: free registers no type with
	 * that id, so the check is a no-op until Pro's Video_Ad type exists.
	 *
	 * @since 3.1.1
	 *
	 * @return string[] Ad type IDs that bypass placements.
	 */
	function wbam_ad_types_without_placements() {
		/**
		 * Filter which ad type IDs are never served through a placement
		 * (e.g. a video ad played in-stream by the host plugin instead of
		 * painted into a header/sidebar slot).
		 *
		 * @since 3.1.1
		 * @param string[] $types Ad type IDs to exclude from placements. Default `array( 'video' )`.
		 */
		return (array) apply_filters( 'wbam_ad_types_without_placements', array( 'video' ) );
	}
}

if ( ! function_exists( 'wbam_placement_sizes_label' ) ) {
	/**
	 * Build a human-readable, pixel-based description of what a placement
	 * (slot) accepts.
	 *
	 * Single source of truth for "what size does this slot need" — the
	 * admin ad editor's Placements metabox, the advertiser wizard's slot
	 * grid, and the package editor all call this so a slot is always
	 * described the same way. Sizes are always stated in pixels
	 * ("728×90"), never as format slugs ("leaderboard").
	 *
	 * `accepted_formats` empty means the slot is permissive (accepts any
	 * format) — mirrors Ad_Formats::fits()'s documented
	 * "unmapped = accept anything" default; not the same as "responsive
	 * only".
	 *
	 * @since 3.2.0
	 * @param string[] $accepted_formats Format slugs from the placement registry's 'accepted_formats' key.
	 * @return array{sizes:string[],responsive:bool,permissive:bool,label:string} `sizes` is a de-duplicated list of "WxH" strings for every named format the slot accepts; `responsive` is true when the slot's list includes the literal 'responsive' slug; `permissive` is true when accepted_formats was empty (accepts anything); `label` is the ready-to-echo human sentence.
	 */
	function wbam_placement_sizes_label( array $accepted_formats ) {
		$sizes      = array();
		$responsive = false;

		foreach ( $accepted_formats as $format_slug ) {
			$format_slug = (string) $format_slug;

			if ( Ad_Formats::RESPONSIVE === $format_slug ) {
				$responsive = true;
				continue;
			}

			$meta = Ad_Formats::get( $format_slug );
			if ( $meta && ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
				$sizes[] = $meta['width'] . '×' . $meta['height'];
			}
		}

		$sizes      = array_values( array_unique( $sizes ) );
		$permissive = empty( $accepted_formats );

		if ( $permissive ) {
			$label = __( 'Any size (not restricted by this site)', 'wb-ads-rotator-with-split-test' );
		} elseif ( $sizes && $responsive ) {
			$label = sprintf(
				/* translators: %s: comma-separated list of pixel sizes, e.g. "728×90, 970×90" */
				__( '%s, or a responsive ad that resizes to fit', 'wb-ads-rotator-with-split-test' ),
				implode( ', ', $sizes )
			);
		} elseif ( $sizes ) {
			$label = implode( ', ', $sizes );
		} elseif ( $responsive ) {
			$label = __( 'Responsive only', 'wb-ads-rotator-with-split-test' );
		} else {
			// accepted_formats was non-empty but none of its slugs resolved to
			// a displayable size (e.g. a slug the taxonomy filter later
			// removed). Don't claim false permissiveness for a slot that DID
			// declare a restriction — say so plainly instead of showing nothing.
			$label = __( 'Restricted (contact the site owner for accepted sizes)', 'wb-ads-rotator-with-split-test' );
		}

		return array(
			'sizes'      => $sizes,
			'responsive' => $responsive,
			'permissive' => $permissive,
			'label'      => $label,
		);
	}
}

if ( ! function_exists( 'wbam_filter_placements_to_fitting' ) ) {
	/**
	 * Filter a placements list down to the ones the ad's resolved size
	 * fits, when shape/format matching is enforced.
	 *
	 * Single source of truth for "does every ticked placement fit" on
	 * SAVE, called from every write path that persists `_wbam_placements`
	 * for an ad that already exists (own post ID to check dimensions
	 * against): the admin editor (class-admin.php save_meta — the
	 * grey-out is the UI-level guard, this is its backstop), the
	 * advertiser portal's edit path, the FREE REST API, and the
	 * Abilities executor. Card 10343726460 wave 4: the rule previously
	 * only ran on the admin editor and the advertiser portal's CREATE
	 * path (Ad_Submission_Manager::validate_creative_fit(), which runs
	 * pre-persistence against submitted data and can't call this helper
	 * — no post ID exists yet).
	 *
	 * Existing sites that have not opted into format_matching keep
	 * every placement exactly as posted (today's behavior).
	 *
	 * @since 3.2.0
	 * @param int      $ad_id     Ad post ID (already has its resolved format/dimensions persisted).
	 * @param string[] $placements Placement slugs to filter.
	 * @param string[] $exempt     Slugs to keep regardless of fit — e.g. slugs a caller's own form
	 *                             didn't offer and so cannot have meaningfully re-validated (see
	 *                             class-admin.php save_meta()'s $unoffered).
	 * @return string[] The subset of $placements that fits, plus every slug in $exempt.
	 */
	function wbam_filter_placements_to_fitting( $ad_id, array $placements, array $exempt = array() ) {
		return wbam_split_placements_by_fit( $ad_id, $placements, $exempt )['kept'];
	}
}

if ( ! function_exists( 'wbam_split_placements_by_fit' ) ) {
	/**
	 * Split a placements list into the ones the ad's size fits and the ones
	 * it doesn't, when shape/format matching is enforced.
	 *
	 * The one fit computation behind every save path. Callers that can tell
	 * the person saving what was removed (REST, Abilities, the portal edit,
	 * the admin editor) read `dropped`; the rest use
	 * wbam_filter_placements_to_fitting().
	 *
	 * @since 3.2.0
	 * @param int      $ad_id      Ad post ID.
	 * @param string[] $placements Placement slugs.
	 * @param string[] $exempt     Slugs kept regardless of fit.
	 * @return array{kept:string[],dropped:array<int,array{id:string,label:string}>}
	 */
	function wbam_split_placements_by_fit( $ad_id, array $placements, array $exempt = array() ) {
		$enforce = Settings_Helper::format_matching_enforced( $ad_id );

		$split = array(
			'kept'    => $placements,
			'dropped' => array(),
		);

		if ( ! $enforce || ! class_exists( '\\WBAM\\Core\\Ad_Formats' ) ) {
			return $split;
		}

		$split['kept'] = array();
		foreach ( $placements as $slug ) {
			if ( in_array( $slug, $exempt, true ) || Ad_Formats::fits( $ad_id, $slug ) ) {
				$split['kept'][] = $slug;
			} else {
				$split['dropped'][] = array(
					'id'    => (string) $slug,
					'label' => wbam_placement_fit_label( $slug ),
				);
			}
		}

		return $split;
	}
}

if ( ! function_exists( 'wbam_placement_fit_label' ) ) {
	/**
	 * A placement's name plus the sizes it accepts, e.g. "Header (728×90, 970×90)".
	 *
	 * @since 3.2.0
	 * @param string $slug Placement slug.
	 * @return string Plain text; escape on output. '' for a slug no placement is registered under.
	 */
	function wbam_placement_fit_label( $slug ) {
		$slug      = (string) $slug;
		$placement = \WBAM\Modules\Placements\Placement_Engine::get_instance()->get_placement( $slug );
		if ( ! $placement ) {
			return '';
		}

		return sprintf(
			/* translators: 1: placement name, e.g. "Header". 2: the sizes it accepts, e.g. "728×90, 970×90". */
			__( '%1$s (accepts %2$s)', 'wb-ads-rotator-with-split-test' ),
			$placement->get_name(),
			wbam_placement_sizes_label( Ad_Formats::get_placement_accepted_formats( $slug ) )['label']
		);
	}
}

if ( ! function_exists( 'wbam_dropped_placements_message' ) ) {
	/**
	 * The sentence that tells the person saving which placements were
	 * removed because the ad's size does not fit them.
	 *
	 * @since 3.2.0
	 * @param array<int,array{label:string}> $dropped `dropped` from wbam_split_placements_by_fit().
	 * @return string Plain text, or '' when nothing was dropped.
	 */
	function wbam_dropped_placements_message( array $dropped ) {
		if ( ! $dropped ) {
			return '';
		}

		return sprintf(
			/* translators: %s: comma-separated placement names with their sizes, e.g. "Header (accepts 728×90)". */
			__( 'Removed from %s: this ad\'s size does not fit there.', 'wb-ads-rotator-with-split-test' ),
			implode( '; ', wp_list_pluck( $dropped, 'label' ) )
		);
	}
}

if ( ! function_exists( 'wbam_ad_uses_placements' ) ) {
	/**
	 * Whether an ad is eligible to be served through a placement at all.
	 *
	 * @since 3.1.1
	 *
	 * @param int $ad_id Ad post ID.
	 * @return bool False for types that are served some other way.
	 */
	function wbam_ad_uses_placements( $ad_id ) {
		$type = get_post_meta( (int) $ad_id, '_wbam_ad_type', true );

		if ( '' === $type || ! is_string( $type ) ) {
			// Older ads carry the type only inside the serialized data blob.
			$data = get_post_meta( (int) $ad_id, '_wbam_ad_data', true );
			$type = is_array( $data ) && isset( $data['type'] ) ? (string) $data['type'] : '';
		}

		if ( '' === $type ) {
			return true;
		}

		return ! in_array( $type, wbam_ad_types_without_placements(), true );
	}
}

if ( ! function_exists( 'wbam_sidebars_widgets' ) ) {
	/**
	 * Widget area => widget ids, as saved. Reads the option instead of core's
	 * wp_get_sidebars_widgets(), which is marked private and refused by the
	 * WordPress.org Plugin Check.
	 *
	 * @since 3.2.0
	 * @return array<string, string[]>
	 */
	function wbam_sidebars_widgets() {
		$sidebars = get_option( 'sidebars_widgets', array() );
		$sidebars = is_array( $sidebars ) ? $sidebars : array();
		unset( $sidebars['array_version'] );

		return $sidebars;
	}
}

if ( ! function_exists( 'wbam_placement_is_placed' ) ) {
	/**
	 * Whether a placement is placed on the site, so an ad bought for it can
	 * serve. Placements with a theme hook (header, content, BuddyPress, ...)
	 * place themselves. Widget and the owner's own placements ("Top
	 * Sidebar") show only where the owner puts them.
	 *
	 * One answer for every reader (ad status, the advertiser placement gate,
	 * the package list, the inventory screen, the sales blockers). Counts:
	 * any of the six ad widgets in an active widget area with no single ad
	 * chosen (one with an ad chosen shows that ad, not the pool) and set to
	 * rotate this placement, and the WB Ad Placement block set to it, in a
	 * widget area or in a published template, template part, pattern, page
	 * or post.
	 *
	 * @since 3.2.0
	 * @param string $placement_id Placement id. Default 'widget'.
	 * @return bool
	 */
	function wbam_placement_is_placed( $placement_id = 'widget' ) {
		$placement_id = (string) $placement_id;
		$placed       = ! \WBAM\Modules\Placements\Placement_Engine::is_placed_by_owner( $placement_id )
			|| wbam_placement_placed_in_widget_areas( $placement_id )
			|| wbam_placement_placed_in_content( $placement_id );

		/**
		 * Filter whether a placement is placed on the site. Lets a theme or
		 * builder that renders the slot its own way (e.g. a page builder
		 * module calling render_widget_ad()) say so.
		 *
		 * @since 3.2.0
		 * @param bool   $placed       Whether the slot is placed.
		 * @param string $placement_id Placement id.
		 */
		return (bool) apply_filters( 'wbam_placement_is_placed', $placed, $placement_id );
	}

	/**
	 * Widget-area half of wbam_placement_is_placed(). Reads the autoloaded
	 * sidebars and widget options only.
	 *
	 * @param string $placement_id Placement id.
	 * @return bool
	 */
	function wbam_placement_placed_in_widget_areas( $placement_id ) {
		$ad_widgets = array( 'wbam_ad_widget', 'wbam_bp_activity_ad', 'wbam_bp_profile_ad', 'wbam_bp_group_ad', 'wbam_bbpress_forum_ad', 'wbam_bbpress_topic_ad' );
		$engine     = \WBAM\Modules\Placements\Placement_Engine::get_instance();
		$needle     = '"placementId":"' . $placement_id . '"';

		foreach ( wbam_sidebars_widgets() as $sidebar => $widget_ids ) {
			// Only areas the active theme shows. A previous theme's areas stay in
			// the option after a switch (and a block theme registers none), so
			// they placed nothing on the live site.
			if ( 'wp_inactive_widgets' === $sidebar || ! is_registered_sidebar( (string) $sidebar ) ) {
				continue;
			}
			foreach ( (array) $widget_ids as $widget_id ) {
				if ( ! preg_match( '/^(.+)-(\d+)$/', (string) $widget_id, $m ) ) {
					continue;
				}
				$instances = get_option( 'widget_' . $m[1], array() );
				$instance  = is_array( $instances ) && isset( $instances[ (int) $m[2] ] ) && is_array( $instances[ (int) $m[2] ] ) ? $instances[ (int) $m[2] ] : array();
				if ( in_array( $m[1], $ad_widgets, true ) && empty( $instance['ad_id'] ) && $engine->widget_placement_id( $instance['placement'] ?? 'widget' ) === $placement_id ) {
					return true;
				}
				if ( 'block' === $m[1] && false !== strpos( (string) ( $instance['content'] ?? '' ), 'wp:wb-ads/placement' ) && false !== strpos( (string) $instance['content'], $needle ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Content half of wbam_placement_is_placed(): the placement block in a
	 * published block-theme template, template part, synced pattern, page
	 * or post. One LIMIT 1 query, cached until any post changes.
	 *
	 * shortcut: LIKE scan of post_content (no index can serve it); cached per
	 * posts last_changed, and only owner/advertiser screens ask. Move to a
	 * flag kept on save_post if a site with very many posts shows it slow.
	 *
	 * @param string $placement_id Placement id.
	 * @return bool
	 */
	function wbam_placement_placed_in_content( $placement_id ) {
		$key    = 'placed_' . md5( $placement_id ) . ':' . wp_cache_get_last_changed( 'posts' );
		$cached = wp_cache_get( $key, 'wbam_placements' );
		if ( false !== $cached ) {
			return 'yes' === $cached;
		}

		global $wpdb;
		$found = (bool) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- cached above.
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts}
				WHERE post_type IN ( 'wp_template', 'wp_template_part', 'wp_block', 'page', 'post' )
				AND post_status = 'publish'
				AND post_content LIKE %s
				AND post_content LIKE %s
				LIMIT 1",
				'%' . $wpdb->esc_like( 'wp:wb-ads/placement' ) . '%',
				'%' . $wpdb->esc_like( '"placementId":"' . $placement_id . '"' ) . '%'
			)
		);
		wp_cache_set( $key, $found ? 'yes' : 'no', 'wbam_placements' );
		return $found;
	}
}

if ( ! function_exists( 'wbam_esc_kses_textarea' ) ) {
	/**
	 * Print text saved through wp_kses_post() back into a <textarea>.
	 *
	 * kses stores a typed "&" as "&amp;", and esc_textarea() escapes that
	 * again, so the edit box showed "Tom &amp; Jerry" (card 10578423170).
	 * Turning the stored "&amp;" back into "&" first makes the box show what
	 * was typed; the next save stores the same text again.
	 *
	 * @since 3.2.0
	 * @param string $html Text stored through wp_kses_post().
	 * @return string Escaped for a textarea.
	 */
	function wbam_esc_kses_textarea( $html ) {
		return esc_textarea( str_replace( '&amp;', '&', (string) $html ) );
	}
}
