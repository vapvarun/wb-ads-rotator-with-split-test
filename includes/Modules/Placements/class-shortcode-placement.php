<?php
/**
 * Shortcode Placement
 *
 * @package WB_Ad_Manager
 * @since   1.0.0
 */

namespace WBAM\Modules\Placements;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Shortcode Placement class.
 */
class Shortcode_Placement implements Placement_Interface {

	public function get_id() {
		return 'shortcode';
	}

	public function get_name() {
		return __( 'Shortcode', 'wb-ads-rotator-with-split-test' );
	}

	public function get_description() {
		return __( 'Display ads using [wbam_ad] shortcode.', 'wb-ads-rotator-with-split-test' );
	}

	public function get_group() {
		return 'WordPress';
	}

	public function is_available() {
		return true;
	}

	/**
	 * Shortcode placement should not appear in the placement selector.
	 * It's used manually via [wbam_ad] shortcode.
	 *
	 * @return bool
	 */
	public function show_in_selector() {
		return false;
	}

	public function register() {
		add_shortcode( 'wbam_ad', array( $this, 'shortcode_single' ) );
		add_shortcode( 'wbam_ads', array( $this, 'shortcode_multiple' ) );
	}

	/**
	 * Single ad shortcode.
	 * Usage: [wbam_ad id="123"]
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function shortcode_single( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'    => 0,
				'class' => '',
			),
			$atts,
			'wbam_ad'
		);

		$ad_id = absint( $atts['id'] );
		if ( $ad_id <= 0 ) {
			return \WBAM\Core\Ad_Status::editor_hint( 0 );
		}

		$html = Placement_Engine::get_instance()->render_ad(
			$ad_id,
			array(
				'placement' => 'shortcode',
				'class'     => sanitize_html_class( $atts['class'] ),
				'explicit'  => true,
			)
		);

		return '' === $html ? \WBAM\Core\Ad_Status::editor_hint( $ad_id ) : $html;
	}

	/**
	 * Multiple ads shortcode.
	 * Usage: [wbam_ads ids="123,456,789"]
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function shortcode_multiple( $atts ) {
		$atts = shortcode_atts(
			array(
				'ids'   => '',
				'class' => '',
			),
			$atts,
			'wbam_ads'
		);

		if ( empty( $atts['ids'] ) ) {
			return current_user_can( 'edit_posts' ) ? \WBAM\Core\Ad_Status::note( __( 'Add the ads to show, for example [wbam_ads ids="12,34"].', 'wb-ads-rotator-with-split-test' ) ) : '';
		}

		$ids        = array_map( 'absint', explode( ',', $atts['ids'] ) );
		$engine     = Placement_Engine::get_instance();
		$ads_output = '';
		$hints      = '';

		foreach ( $ids as $ad_id ) {
			if ( $ad_id > 0 ) {
				$one = $engine->render_ad(
					$ad_id,
					array(
						'placement' => 'shortcode',
						'class'     => sanitize_html_class( $atts['class'] ),
						'explicit'  => true,
					)
				);
				// Why an ad is missing, for people who can edit ads only.
				$hints      .= '' === $one ? \WBAM\Core\Ad_Status::editor_hint( $ad_id ) : '';
				$ads_output .= $one;
			}
		}

		// Only output wrapper if we have actual ads to show.
		if ( empty( $ads_output ) ) {
			return $hints;
		}

		return '<div class="wbam-placement wbam-placement-shortcode">' . $ads_output . '</div>';
	}
}
