/**
 * Settings screen: mobile section `<select>` auto-submit + Geo Targeting
 * field toggles.
 *
 * Pure progressive enhancement — every field this script hides stays in the
 * DOM and keeps posting its stored value either way (see
 * render_geo_provider_field()); this script only narrows what's visible.
 *
 * @package WB_Ad_Manager
 * @since   3.2.0
 * @since   3.2.0 The Ad Display sub-nav pills this file also used to drive
 *          were removed — each former pill is now its own top-level
 *          settings section (General, Ads & Display, Links, Location, ...),
 *          so there is no in-page tab bar left to enhance.
 */
( function () {
	'use strict';

	/**
	 * Mobile settings-rail `<select>` (UX::settings_nav()). The `<select>`
	 * lives in a plain GET `<form>` with its own "Go" submit button, so
	 * navigation works with JS off. With JS on, auto-submit on change and
	 * hide the now-redundant button — no inline `onchange` attribute.
	 */
	function initSettingsNavSelect() {
		var form   = document.querySelector( '.wbam-settings-nav__form' );
		var select = form && form.querySelector( '.wbam-settings-nav__select' );

		if ( ! form || ! select ) {
			return;
		}

		form.classList.add( 'wbam-js-enhanced' );
		select.addEventListener( 'change', function () {
			form.submit();
		} );
	}

	/**
	 * "On this page" jump row (UX::page_jump_nav()). Confirms JS can run
	 * (CSS only swaps to the <select> at <=782px once this class lands —
	 * see admin-family.css), then makes that select jump to the chosen
	 * card's anchor. Not a form/submit — a same-page fragment isn't
	 * something a GET form can carry per option, see the PHP docblock.
	 */
	function initPageJumpNav() {
		document.querySelectorAll( '.wbam-page-jump' ).forEach( function ( nav ) {
			var select = nav.querySelector( '.wbam-page-jump__select' );
			if ( ! select ) {
				return;
			}

			nav.classList.add( 'wbam-js-enhanced' );
			select.addEventListener( 'change', function () {
				if ( this.value ) {
					window.location.hash = this.value;
				}
			} );

			trackActiveCard( nav, select );
		} );

		// Saving goes through options.php and back: carry the card in view
		// on the form's URL so the redirect lands on it again.
		document.querySelectorAll( '.wbam-settings-form' ).forEach( function ( form ) {
			form.addEventListener( 'submit', function () {
				if ( /^#wbam-jump-/.test( window.location.hash ) ) {
					// Not form.action: settings_fields() adds an input named
					// "action", which shadows the property on options.php forms.
					form.setAttribute( 'action', ( form.getAttribute( 'action' ) || '' ).split( '#' )[ 0 ] + window.location.hash );
				}
			} );
		} );
	}

	/**
	 * While scrolling, mark the card in view as the current jump link and
	 * keep it in the URL (replaceState: no history entries, no jump).
	 *
	 * @param {Element} nav    The .wbam-page-jump nav.
	 * @param {Element} select Its phone <select>.
	 */
	function trackActiveCard( nav, select ) {
		var links = Array.prototype.slice.call( nav.querySelectorAll( '.wbam-page-jump__link' ) );
		var cards = links.map( function ( link ) {
			return document.getElementById( link.getAttribute( 'href' ).slice( 1 ) );
		} ).filter( Boolean );

		if ( ! cards.length ) {
			return;
		}

		function setActive( id, writeHash ) {
			links.forEach( function ( link ) {
				var on = link.getAttribute( 'href' ) === '#' + id;
				link.classList.toggle( 'is-active', on );
				if ( on ) {
					link.setAttribute( 'aria-current', 'true' );
				} else {
					link.removeAttribute( 'aria-current' );
				}
			} );
			select.value = id;
			if ( writeHash && window.location.hash !== '#' + id ) {
				window.history.replaceState( null, '', '#' + id );
			}
		}

		// The card in view is the last one whose top has come up to just
		// below the row (a jump lands a card there, see scroll-margin-top in
		// admin-family.css); at the bottom of the page, the last card. A card the member jumped to
		// stays current until they scroll by hand: a short page may not be
		// able to bring it up to the row.
		var ticking = false;
		var pinned = false;
		function update() {
			ticking = false;
			if ( pinned ) {
				return;
			}
			// Below the row while it is sticky; below the admin bar once it has scrolled away (phones).
			var line = Math.max( nav.getBoundingClientRect().bottom, 46 ) + 64;
			var current = cards[ 0 ];
			cards.forEach( function ( card ) {
				if ( card.getBoundingClientRect().top <= line ) {
					current = card;
				}
			} );
			if ( window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 2 ) {
				current = cards[ cards.length - 1 ];
			}
			// Back at the page top: no card in the URL.
			setActive( current.id, window.scrollY > 0 );
			if ( 0 === window.scrollY && /^#wbam-jump-/.test( window.location.hash ) ) {
				window.history.replaceState( null, '', window.location.pathname + window.location.search );
			}
		}
		function isCard( id ) {
			return !! id && cards.indexOf( document.getElementById( id ) ) > -1;
		}
		function pin( id ) {
			pinned = true;
			setActive( id, false );
		}
		function unpin( event ) {
			if ( 'keydown' !== event.type || /^(ArrowUp|ArrowDown|PageUp|PageDown|Home|End| )$/.test( event.key ) ) {
				pinned = false;
			}
		}
		[ 'wheel', 'touchmove', 'mousedown', 'keydown' ].forEach( function ( type ) {
			window.addEventListener( type, unpin, { passive: true } );
		} );
		// Back / forward or an edited address to another card.
		window.addEventListener( 'hashchange', function () {
			var id = window.location.hash.slice( 1 );
			if ( isCard( id ) ) {
				pin( id );
			}
		} );
		links.forEach( function ( link ) {
			link.addEventListener( 'click', function () {
				pin( link.getAttribute( 'href' ).slice( 1 ) );
			} );
		} );
		select.addEventListener( 'change', function () {
			if ( this.value ) {
				pin( this.value );
			}
		} );
		window.addEventListener( 'scroll', function () {
			if ( ! ticking ) {
				ticking = true;
				window.requestAnimationFrame( update );
			}
		}, { passive: true } );

		// A card named in the URL (a link, or the return from Save) stays
		// current while the browser scrolls to it.
		var start = window.location.hash.slice( 1 );
		if ( isCard( start ) ) {
			pin( start );
		} else {
			setActive( cards[ 0 ].id, false );
		}
	}

	/**
	 * Geo Targeting section: hide the provider picker + its two
	 * provider-specific rows while geolocation is off, and show only the
	 * row matching whichever provider is selected (owner decision 8).
	 */
	function initGeoProviderToggle() {
		var enabledToggle = document.getElementById( 'wbam_setting_geo_enabled' );
		var providerRadios = document.querySelectorAll( '.wbam-geo-provider-radio' );

		if ( ! enabledToggle || ! providerRadios.length ) {
			return;
		}

		var providerRow = document.querySelector( '.wbam-geo-provider-picker' ).closest( 'tr' );
		var fieldRows   = Array.prototype.map.call(
			document.querySelectorAll( '.wbam-geo-provider-field' ),
			function ( field ) {
				return field.closest( 'tr' );
			}
		);

		function selectedProvider() {
			var checked = document.querySelector( '.wbam-geo-provider-radio:checked' );
			return checked ? checked.value : '';
		}

		function refresh() {
			var enabled  = enabledToggle.checked;
			var provider = selectedProvider();

			if ( providerRow ) {
				providerRow.classList.toggle( 'wbam-geo-is-hidden', ! enabled );
			}

			fieldRows.forEach( function ( row, index ) {
				if ( ! row ) {
					return;
				}
				var field = document.querySelectorAll( '.wbam-geo-provider-field' )[ index ];
				var isMatch = field.classList.contains( 'wbam-geo-provider-' + provider );
				row.classList.toggle( 'wbam-geo-is-hidden', ! enabled || ! isMatch );
			} );
		}

		enabledToggle.addEventListener( 'change', refresh );
		providerRadios.forEach( function ( radio ) {
			radio.addEventListener( 'change', refresh );
		} );

		refresh();
	}

	/**
	 * MaxMind upload: send the chosen .mmdb to admin-ajax and put the
	 * stored path in the MaxMind Database field.
	 */
	function initGeoDbUpload() {
		var box   = document.querySelector( '.wbam-geo-upload' );
		var input = box && box.querySelector( 'input[type="file"]' );
		var path  = document.getElementById( 'wbam_setting_geo_maxmind_db_path' );
		if ( ! input || ! path || ! window.fetch || ! window.FormData ) {
			return;
		}
		var status = box.querySelector( '.wbam-geo-upload__status' );

		input.addEventListener( 'change', function () {
			if ( ! input.files.length ) {
				return;
			}
			var data = new FormData();
			data.append( 'action', 'wbam_upload_geo_db' );
			data.append( 'nonce', box.getAttribute( 'data-nonce' ) );
			data.append( 'mmdb', input.files[ 0 ] );
			status.textContent = '…';

			fetch( box.getAttribute( 'data-ajax' ), { method: 'POST', body: data, credentials: 'same-origin' } )
				.then( function ( response ) {
					return response.json();
				} )
				.then( function ( json ) {
					if ( json && json.success ) {
						path.value = json.data.path;
					}
					status.textContent = ( json && json.data && json.data.message ) || box.getAttribute( 'data-failed' );
				} )
				.catch( function () {
					status.textContent = box.getAttribute( 'data-failed' );
				} );
			input.value = '';
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		initSettingsNavSelect();
		initPageJumpNav();
		initGeoProviderToggle();
		initGeoDbUpload();
	} );
}() );
