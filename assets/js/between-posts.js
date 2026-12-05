/**
 * Between Posts placement: fit the ad into the theme's post grid.
 *
 * 1. Line the ad up with the cards when the theme spaces them with padding.
 * 2. Isotope / Masonry grids absolutely position their own items and ignore
 *    anything else, so an ad between two posts would sit under the cards.
 *    Once the theme has built its grid, add each ad slot to the grid's items
 *    and lay it out again: the slot is full width (frontend.css), so it takes
 *    a whole row in its place in the post order.
 *
 * @package WB_Ad_Manager
 * @since   3.2.0
 */
( function () {
	'use strict';

	var SLOT = '.wbam-placement-between-posts';

	function gridOf( el ) {
		var libs = [ window.Isotope, window.Masonry ];
		for ( var i = 0; i < libs.length; i++ ) {
			if ( libs[ i ] && typeof libs[ i ].data === 'function' && libs[ i ].data( el ) ) {
				return libs[ i ].data( el );
			}
		}
		return null;
	}

	// A theme that spaces its cards with padding on a plain wrapper (BuddyX,
	// Reign columns) gets the same inset on the ad, so its edges line up
	// with the cards instead of the grid's outer gutter. A wrapper that is
	// the card itself (background or border) is left alone.
	function matchGutter( slot ) {
		var item = slot.previousElementSibling;
		if ( ! item ) {
			return;
		}
		var css = window.getComputedStyle( item );
		var plain = css.backgroundColor === 'rgba(0, 0, 0, 0)' && parseFloat( css.borderLeftWidth ) === 0 && parseFloat( css.borderRightWidth ) === 0;
		if ( plain && ( parseFloat( css.paddingLeft ) > 0 || parseFloat( css.paddingRight ) > 0 ) ) {
			slot.style.setProperty( '--wbam-between-posts-inset-start', css.paddingInlineStart );
			slot.style.setProperty( '--wbam-between-posts-inset-end', css.paddingInlineEnd );
		}
	}

	function adopt() {
		var done = [];
		document.querySelectorAll( SLOT ).forEach( function ( slot ) {
			var grid = slot.parentElement ? gridOf( slot.parentElement ) : null;
			if ( ! grid || done.indexOf( grid ) !== -1 ) {
				return;
			}
			done.push( grid );

			var selector = grid.options.itemSelector;
			if ( selector && ! slot.matches( selector ) ) {
				grid.options.itemSelector = selector + ', ' + SLOT;
			}
			grid.reloadItems();
			// Isotope re-filters and lays out with arrange(); Masonry with layout().
			if ( typeof grid.arrange === 'function' ) {
				grid.arrange();
			} else {
				grid.layout();
			}
		} );
	}

	// Deferred: the DOM and stylesheets are ready, before first paint.
	document.querySelectorAll( SLOT ).forEach( matchGutter );

	// Themes build their grid on load; run after every load listener.
	if ( document.readyState === 'complete' ) {
		setTimeout( adopt, 0 );
	} else {
		window.addEventListener( 'load', function () {
			setTimeout( adopt, 0 );
		} );
	}
} )();
