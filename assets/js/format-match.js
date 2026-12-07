/**
 * Ad format matching for the browser: the same rule as
 * \WBAM\Core\Ad_Formats::detect_by_dimensions(). A named size at 1x, 2x or
 * 3x (Ad_Formats::HIGH_RES_SCALES, the sharp-screen exports designers make)
 * is that format and renders in its 1x box.
 *
 * Used by the ad editor (admin.js and its placement check) and Pro's
 * advertiser portal, so every size check agrees with the server.
 *
 * @package WBAM
 */
( function () {
	'use strict';

	var SCALES = [ 1, 2, 3 ];

	/**
	 * @param {Object} formats Slug => { w, h } (entries with no w/h are skipped).
	 * @param {number} width   Pixel width.
	 * @param {number} height  Pixel height.
	 * @return {string} The format slug, or 'custom'.
	 */
	window.wbamFormatMatch = function ( formats, width, height ) {
		width = parseInt( width, 10 ) || 0;
		height = parseInt( height, 10 ) || 0;
		if ( ! width || ! height || ! formats ) {
			return 'custom';
		}
		for ( var i = 0; i < SCALES.length; i++ ) {
			for ( var slug in formats ) {
				if ( ! Object.prototype.hasOwnProperty.call( formats, slug ) ) {
					continue;
				}
				var f = formats[ slug ];
				if ( 'custom' === slug || 'responsive' === slug || ! f || ! f.w || ! f.h ) {
					continue;
				}
				if ( f.w * SCALES[ i ] === width && f.h * SCALES[ i ] === height ) {
					return slug;
				}
			}
		}
		return 'custom';
	};
}() );
