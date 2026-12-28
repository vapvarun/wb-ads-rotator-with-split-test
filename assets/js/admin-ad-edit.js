/**
 * WB Ad Manager - ad edit screen.
 *
 * The behaviour of the ad editor's metaboxes (ad type, placements, status,
 * sizing, the AdSense unit and geo targeting). Enqueued by
 * Admin::enqueue_assets() on post.php / post-new.php for the wbam-ad post
 * type. Each block works only on its own metabox's markup and does nothing
 * when that metabox is not on the screen.
 *
 * @package WB_Ad_Manager
 */

/* global jQuery */

// Ad type cards: switch the type panel and the panels that depend on the type.
jQuery(function($) {
	function readTypeList(rawAttr) {
		try {
			var parsed = JSON.parse(rawAttr || '[]');
			return $.isArray(parsed) ? parsed : [];
		} catch (e) {
			return [];
		}
	}

	// A3 fix: some ad types (e.g. Pro's video type) don't use a
	// placement or a fixed size at all — Sizing (Ad Status metabox)
	// and Placements (its own metabox) both hide/disable themselves
	// for those types, driven by the same `data-no-*-types` lists
	// the two panels were rendered with, so switching tabs without
	// a page reload keeps both consistent.
	function syncTypeDependentPanels(typeId) {
		var $sizing         = $('.wbam-sizing-section'),
			$sizingNote     = $('.wbam-sizing-unavailable-notice'),
			$placementsWrap = $('.wbam-placements-metabox'),
			$placements     = $placementsWrap.find('.wbam-placements-fields'),
			$placementsNote = $('.wbam-placements-unavailable-notice');

		if ( ! $sizing.length && ! $placementsWrap.length ) {
			return;
		}

		var hideSizing     = readTypeList( $sizing.attr('data-no-sizing-types') ).indexOf(typeId) !== -1,
			hidePlacements = readTypeList( $placementsWrap.attr('data-no-placement-types') ).indexOf(typeId) !== -1;

		$sizing.prop('hidden', hideSizing);
		$sizingNote.prop('hidden', ! hideSizing);

		// `hidden` only (never `disabled`): a disabled checkbox is
		// dropped from the POST entirely, and the save handler's
		// "union posted with whatever the form didn't offer" logic
		// keys off get_selectable_placements() - a site-wide list
		// that has no notion of "not offered for this ad's type".
		// Disabling would make a video-ad save silently wipe
		// _wbam_placements instead of leaving it untouched.
		$placements.prop('hidden', hidePlacements);
		$placementsNote.prop('hidden', ! hidePlacements);
	}

	// The pill IS the radio's label now (see the PHP above) - a
	// click, a Tab, or an arrow-key move all end up here as one
	// native 'change' event on the radio the browser actually
	// selected, so this no longer needs to compute or set
	// .checked itself.
	$('.wbam-adtype-radio').on('change', function() {
		var typeId = $(this).val();
		$('.wbam-adtype-tab').removeClass('is-active');
		$(this).closest('.wbam-adtype-tab').addClass('is-active');
		$('.wbam-adtype-content').hide();
		$('.wbam-adtype-content[data-type="' + typeId + '"]').show();
		syncTypeDependentPanels( String( typeId ) );
	});

	// Re-assert on load: matches the PHP-rendered initial hidden
	// state (belt-and-braces — the two must never disagree).
	syncTypeDependentPanels( String( $('.wbam-adtype-radio:checked').val() || '' ) );
});

// Placements: grey out a placement the ad size does not fit.
jQuery(function($) {
	// Owner decision (card 10343726460): grey out a placement the
	// ad's resolved size doesn't fit, live, as the admin changes the
	// Sizing fields — same rule the portal wizard's slot grid
	// already enforces, and the same permissive-on-empty /
	// responsive-always-fits rules as \WBAM\Core\Ad_Formats::fits()
	// (PHP). Kept as its own small self-contained recompute rather
	// than reusing the Status metabox's updateCompat() summary,
	// which is deliberately NOT permissive on an empty
	// accepted_formats list (see Ad_Formats::summarize_placement_compat()
	// docblock) — reusing it here would grey out placements the
	// server-side backstop would actually allow.
	var $options = $( '.wbam-placement-option' );

	if ( ! $options.length || typeof window.wbamFormatData === 'undefined' || ! wbamFormatData.enforceMatching ) {
		return;
	}

	var i18n = wbamFormatData.i18n || {};

	function detectFormat( w, h ) {
		return window.wbamFormatMatch( wbamFormatData.formats, w, h );
	}

	// Mirrors Ad_Formats::fits() (PHP): responsive always fits: an
	// empty accepted list is permissive (accepts anything); a
	// custom size fits only when its detected dimensions appear in
	// the placement's accepted list.
	function fitsPlacement( format, width, height, accepted ) {
		if ( format === 'responsive' || ! accepted.length ) {
			return true;
		}
		if ( format === 'custom' ) {
			if ( ! width || ! height ) {
				return true; // Unresolved — don't block on a guess.
			}
			var matched = detectFormat( width, height );
			return matched !== 'custom' && accepted.indexOf( matched ) !== -1;
		}
		return accepted.indexOf( format ) !== -1;
	}

	// Current Sizing state, read live from the (separate) Status
	// metabox's fields. 'unresolved' covers Auto-detect pending and
	// Custom with no dimensions yet — treated as fits-everything,
	// the same permissive default Ad_Formats::get_ad_format() falls
	// back to for an ad with no resolved format yet.
	function currentSizingState() {
		var mode = $( 'input[name="wbam_sizing_mode"]:checked' ).val() || 'responsive';
		if ( mode === 'responsive' ) {
			return { format: 'responsive', width: 0, height: 0 };
		}
		var format = $( '#wbam_ad_format' ).val() || '';
		if ( '' === format ) {
			return { format: 'responsive', width: 0, height: 0 }; // Auto-detect pending.
		}
		if ( 'custom' === format ) {
			return {
				format: 'custom',
				width: parseInt( $( 'input[name="wbam_ad_width"]' ).val(), 10 ) || 0,
				height: parseInt( $( 'input[name="wbam_ad_height"]' ).val(), 10 ) || 0
			};
		}
		return { format: format, width: 0, height: 0 };
	}

	// "Accepts Banner shapes. This ad is a Box (300x250)."
	function unfitReason( state, accepted ) {
		var shapes = wbamFormatData.shapes || {};
		var labels = wbamFormatData.shapeLabels || {};
		var takes  = [];
		var mine   = '';
		$.each( shapes, function( shape, formats ) {
			if ( formats.some( function( f ) { return accepted.indexOf( f ) !== -1; } ) ) {
				takes.push( labels[ shape ] || shape );
			}
			if ( formats.indexOf( state.format ) !== -1 ) {
				mine = labels[ shape ] || shape;
			}
		} );
		var custom = 'custom' === state.format; // The list holds it as 0x0: the typed size is the real one.
		var dims   = custom ? { w: state.width, h: state.height } : ( wbamFormatData.formats[ state.format ] || { w: 0, h: 0 } );
		var size   = dims.w + 'x' + dims.h;
		var ad     = mine ? i18n.adShape.replace( '%1$s', mine ).replace( '%2$s', size ) : i18n.adSize.replace( '%s', size );
		return i18n.acceptsShapes.replace( '%1$s', takes.join( ', ' ) ).replace( '%2$s', ad ) + ( custom ? ' ' + i18n.customWayOut : '' );
	}

	function refreshPlacementAvailability() {
		var state = currentSizingState();

		$options.each( function() {
			var $option  = $( this );
			var $checkbox = $option.find( 'input[type="checkbox"]' );
			var entry    = wbamFormatData.placements[ $checkbox.val() ];
			if ( ! entry ) {
				return; // No registry data for this slug — leave it alone.
			}

			var fits = fitsPlacement( state.format, state.width, state.height, entry.accepted || [] );

			$option.toggleClass( 'wbam-placement-option--disabled', ! fits );
			$checkbox.prop( 'disabled', ! fits );
			$option.find( '.wbam-placement-reason' ).remove();
			if ( ! fits ) {
				var $body = $option.find( '.wbam-option-body' );
				$( '<span class="wbam-placement-reason"></span>' ).text( unfitReason( state, entry.accepted || [] ) ).appendTo( $body.length ? $body : $option );
			}

			if ( ! fits && $checkbox.is( ':checked' ) ) {
				$checkbox.prop( 'checked', false );
				addDropped( $checkbox.data( 'fitLabel' ) );
			}
		} );
	}

	// Name every placement unticked for not fitting (owner decision,
	// QA wave 5), seeded with the ones PHP already unticked.
	var $dropNotice = $( '.wbam-placements-dropped-notice' );
	var dropped     = $dropNotice.data( 'dropped' ) || [];

	function renderDropped() {
		$dropNotice.prop( 'hidden', ! dropped.length ).find( 'p' ).text(
			String( $dropNotice.data( 'template' ) ).replace( '%s', dropped.join( '; ' ) )
		);
	}

	function addDropped( label ) {
		if ( label && dropped.indexOf( label ) === -1 ) {
			dropped.push( label );
			renderDropped();
		}
	}

	// Re-ticking a placement takes it back off the list.
	$options.find( 'input[type="checkbox"]' ).on( 'change', function() {
		var at = dropped.indexOf( $( this ).data( 'fitLabel' ) );
		if ( this.checked && at !== -1 ) {
			dropped.splice( at, 1 );
			renderDropped();
		}
	} );

	// The Sizing controls live in the Status metabox, outside this
	// metabox's DOM subtree, and drag-reordering means load order
	// isn't guaranteed — delegate on document, same pattern the
	// Status metabox's own script already uses for the reverse
	// direction (listening to wbam_placements[] changes).
	$( document ).on(
		'change input',
		'input[name="wbam_sizing_mode"], #wbam_ad_format, input[name="wbam_ad_width"], input[name="wbam_ad_height"]',
		refreshPlacementAvailability
	);

	refreshPlacementAvailability();
});

// Ad Status: priority slider value and win-share hint.
jQuery(function($) {
	// Priority slider live value + win-share hint. Frequency_Manager
	// builds a weighted pool where each ad contributes `priority`
	// copies, so this ad's share is p / (p + sum of the others).
	// The others are the real enabled ads sharing its placements.
	// Printed on the hint element by Admin::render_status_metabox().
	var priorityHint = $( '.wbam-priority-share-hint' ).data( 'hint' ) || { others: 0, template: '' };

	function updatePriorityHint( value ) {
		if ( priorityHint.fixed ) {
			$( '.wbam-priority-share-hint' ).text( priorityHint.fixed );
			return;
		}
		var p     = parseInt( value, 10 ) || 5;
		var share = Math.round( ( p / ( p + priorityHint.others ) ) * 100 );
		$( '.wbam-priority-share-hint' ).text(
			priorityHint.template.replace( '%2$d', share ).replace( /%%/g, '%' )
		);
	}

	$('#wbam_priority').on('input', function() {
		$(this).next('.wbam-priority-value').text(this.value);
		updatePriorityHint( this.value );
	});

	// Initial paint so the hint is visible on page load.
	updatePriorityHint( $( '#wbam_priority' ).val() );
});

// Sizing: responsive / fixed mode, custom size and the placement summary.
jQuery(function($) {
	// Sizing section wiring. We use a two-choice radio group for the
	// sizing mode instead of a standalone checkbox so the mental
	// model is explicit: 'responsive' or 'fixed', with the fixed
	// controls only visible when fixed is selected.
	var $modeRadios = $('input[name="wbam_sizing_mode"]'),
		$hidden     = $('#wbam_is_responsive'),
		$fixed      = $('.wbam-sizing-fixed-fields'),
		$format     = $('#wbam_ad_format'),
		$customDims = $('.wbam-sizing-custom-dims'),
		$compat     = $('.wbam-sizing-compat__value'),
		$options    = $('.wbam-sizing-option');

	function currentMode() {
		return $modeRadios.filter(':checked').val() || 'responsive';
	}

	function syncMode() {
		var mode = currentMode();
		$hidden.val( mode === 'responsive' ? '1' : '' );
		$fixed.prop('hidden', mode === 'responsive');
		$options.each(function() {
			$(this).toggleClass('is-active', $(this).find('input[type="radio"]').is(':checked'));
		});
		updateCompat();
	}

	function syncCustomDims() {
		$customDims.prop('hidden', $format.val() !== 'custom');
		updateCompat();
	}

	var $compatLabel = $('.wbam-sizing-compat__label');

	// Placements ticked in the (separate) Placements metabox on this
	// same screen. Read live via selector rather than cached at load
	// time so ticking/unticking a box updates the summary below
	// without a page reload.
	function selectedPlacementSlugs() {
		var ids = [];
		$('input[name="wbam_placements[]"]:checked').each(function() {
			ids.push( String( this.value ) );
		});
		return ids;
	}

	function placementName( slug ) {
		var entry = wbamFormatData.placements[ slug ];
		return entry && entry.name ? entry.name : slug;
	}

	function namesFor( slugs ) {
		return $.map( slugs, placementName );
	}

	// A1 fix: this summary must answer "will THIS ad render in the
	// placements the admin ticked", not "which placements accept
	// this ad's format" — and it must say so honestly when nothing
	// is ticked yet, or when a ticked placement's format doesn't
	// match. Mirrors Ad_Formats::summarize_placement_compat() (PHP)
	// used for the initial server-rendered value; kept in sync by
	// hand since the live recompute here has no AJAX round-trip.
	//
	// No AJAX round-trip — the match logic is pure and fast, driven
	// entirely by data emitted in wbamFormatData (populated via
	// wp_localize).
	function updateCompat() {
		if ( typeof window.wbamFormatData === 'undefined' ) {
			$compat.text('');
			return;
		}

		var i18n   = wbamFormatData.i18n,
			mode   = currentMode(),
			format = mode === 'responsive' ? 'responsive' : ($format.val() || 'auto');

		if ( mode === 'fixed' && format === 'auto' ) {
			$compatLabel.text( i18n.labelPending );
			$compat.text( 'image' === ( $( '.wbam-adtype-radio:checked' ).val() || 'image' ) ? i18n.autoDetect : i18n.chooseFormat );
			return;
		}

		if ( mode === 'fixed' && format === 'custom' ) {
			var w = parseInt($customDims.find('input[name="wbam_ad_width"]').val(), 10) || 0,
				h = parseInt($customDims.find('input[name="wbam_ad_height"]').val(), 10) || 0;
			if ( w <= 0 || h <= 0 ) {
				$compatLabel.text( i18n.labelPending );
				$compat.text( i18n.enterDims );
				return;
			}
			format = detectFormat(w, h);
			if ( format === 'custom' ) {
				$compatLabel.text( i18n.labelPending );
				$compat.text( i18n.noMatch );
				return;
			}
		}

		var compatible = [];
		$.each( wbamFormatData.placements, function( slug, entry ) {
			if ( format === 'responsive' || (entry.accepted || []).indexOf( format ) !== -1 ) {
				compatible.push( slug );
			}
		} );

		var selected = selectedPlacementSlugs();

		// Nothing ticked yet in the Placements metabox: this ad
		// will not render anywhere regardless of format, so we
		// describe capability ("could render in"), never a promise
		// ("will render in").
		if ( selected.length === 0 ) {
			$compatLabel.text( i18n.labelPotential );

			if ( compatible.length === 0 ) {
				$compat.text( i18n.noMatch );
			} else if ( compatible.length === Object.keys(wbamFormatData.placements).length ) {
				$compat.text( i18n.every + ' ' + i18n.untickedHint );
			} else {
				$compat.text( namesFor(compatible).join(', ') + '. ' + i18n.untickedHint );
			}
			return;
		}

		// Intersect the ticked placements with the format-compatible
		// ones so a mismatch (ticked, but wrong size for this
		// placement) is surfaced explicitly instead of silently
		// listed alongside placements that actually match.
		var willRender = [],
			mismatched = [];
		$.each( selected, function( i, slug ) {
			if ( ! wbamFormatData.placements.hasOwnProperty( slug ) ) {
				return; // No checkbox exists for an unregistered slug.
			}
			if ( compatible.indexOf( slug ) !== -1 ) {
				willRender.push( slug );
			} else {
				mismatched.push( slug );
			}
		} );

		$compatLabel.text( i18n.labelWillRender );

		if ( willRender.length > 0 ) {
			var text = namesFor(willRender).join(', ');
			if ( mismatched.length > 0 ) {
				text += ' ' + i18n.mismatchPrefix + ' ' + namesFor(mismatched).join(', ') + '.';
			}
			$compat.text( text );
		} else {
			$compat.text( i18n.noneOfSelected + ' ' + namesFor(mismatched).join(', ') + '.' );
		}
	}

	function detectFormat(w, h) {
		return window.wbamFormatMatch( wbamFormatData.formats, w, h );
	}

	$modeRadios.on('change', syncMode);
	$format.on('change', syncCustomDims);
	$customDims.on('input', 'input[type="number"]', updateCompat);
	// Placements metabox lives outside this metabox's DOM subtree,
	// so delegate on document — works regardless of metabox render
	// order or drag-reordering.
	$(document).on('change', 'input[name="wbam_placements[]"]', updateCompat);

	syncMode();
	syncCustomDims();
});

// AdSense: show the layout key for in-feed units and the full-width box for auto units.
jQuery(function($) {
	$('#wbam_adsense_format').on('change', function() {
		var format = $(this).val();
		$('.wbam-adsense-layout').toggle(format === 'in-feed');
		$('.wbam-adsense-responsive').toggle(format === 'auto');
	});
});

// Geo targeting: the country list's label and help follow the mode. Both
// wordings are printed on the elements as data-include / data-exclude.
jQuery(function($) {
	$('.wbam-geo-mode-radio').on('change', function() {
		var mode = 'exclude' === $(this).val() ? 'exclude' : 'include';
		$('.wbam-geo-countries-label, .wbam-geo-countries-desc').each(function() {
			$(this).text($(this).attr('data-' + mode) || '');
		});
	});
});
