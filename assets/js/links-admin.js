/**
 * WB Ad Manager - All Links and Add / Edit Link screens.
 *
 * Copy buttons on the "Your link is ready" box, and a new link's rel / target
 * boxes following its Link Type (Link::default_flags(), printed on the select)
 * until the owner ticks one of them.
 *
 * @package WB_Ad_Manager
 */

( function () {
	'use strict';

	var i18n = window.wbamLinksAdmin || { copied: 'Copied!', pressCopy: 'Press Ctrl+C' };

	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '.wbam-link-ready .wbam-copy-btn' );
		if ( ! btn ) {
			return;
		}
		e.preventDefault();
		var text = btn.getAttribute( 'data-copy' );
		var original = btn.textContent;
		var finish = function ( label ) {
			btn.textContent = label;
			setTimeout( function () {
				btn.textContent = original;
			}, 1500 );
		};
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( text ).then(
				function () {
					finish( i18n.copied );
				},
				function () {
					finish( i18n.pressCopy );
				}
			);
		} else {
			finish( i18n.pressCopy );
		}
	} );

	// All Links: a row's Copy link puts the short URL on the clipboard.
	document.addEventListener( 'click', function ( e ) {
		var link = e.target.closest( '.wbam-copy-row' );
		if ( ! link ) {
			return;
		}
		e.preventDefault();
		var text = link.getAttribute( 'data-copy' );
		var done = link.getAttribute( 'data-done' ) || i18n.copied;
		var original = link.textContent;
		var finish = function () {
			link.textContent = done;
			setTimeout( function () {
				link.textContent = original;
			}, 1500 );
		};
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( text ).then( finish, finish );
		} else {
			finish();
		}
	} );

	var type = document.querySelector( '#link_type[data-flag-defaults]' );
	if ( ! type ) {
		return;
	}
	var defaults = JSON.parse( type.getAttribute( 'data-flag-defaults' ) || '{}' );
	var boxes = document.querySelectorAll( 'input[name="nofollow"], input[name="sponsored"], input[name="new_tab"]' );
	var touched = false;

	boxes.forEach( function ( box ) {
		box.addEventListener( 'change', function () {
			touched = true;
		} );
	} );

	type.addEventListener( 'change', function () {
		var flags = defaults[ type.value ];
		if ( touched || ! flags ) {
			return;
		}
		boxes.forEach( function ( box ) {
			box.checked = !! flags[ box.name ];
		} );
	} );
}() );
