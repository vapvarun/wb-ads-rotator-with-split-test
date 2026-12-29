<?php
/**
 * A sharp-screen export (an exact 2x or 3x of a named size) is that size.
 *
 * A 1456x180 banner, exactly 2x 728x90, was refused as "none of the
 * placements you selected accept that size"; the plugin's own sample
 * creatives are 2x. The rule lives in one place for PHP
 * (Ad_Formats::detect_by_dimensions()) and one for the browser
 * (assets/js/format-match.js), and the ad renders in its 1x box.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Core\Ad_Formats;
use WBAM\Modules\AdTypes\Image_Ad;

class Test_High_Res_Creatives extends \WP_UnitTestCase {

	public function high_res_sizes(): array {
		return array(
			'728x90 at 2x'  => array( 1456, 180, 'leaderboard' ),
			'728x90 at 3x'  => array( 2184, 270, 'leaderboard' ),
			'970x250 at 2x' => array( 1940, 500, 'billboard' ),
			'300x250 at 2x' => array( 600, 500, 'medium-rectangle' ),
			'300x250 at 3x' => array( 900, 750, 'medium-rectangle' ),
			'1x unchanged'  => array( 728, 90, 'leaderboard' ),
		);
	}

	/**
	 * @dataProvider high_res_sizes
	 */
	public function test_exact_multiples_are_the_named_format( int $w, int $h, string $slug ): void {
		$this->assertSame( $slug, Ad_Formats::detect_by_dimensions( $w, $h ) );
	}

	public function not_multiples(): array {
		return array(
			'1.5x 728x90'        => array( 1092, 135 ),
			'4x 728x90'          => array( 2912, 360 ),
			'2x width, 1x height' => array( 1456, 90 ),
			'2x off by a pixel'  => array( 1456, 181 ),
		);
	}

	/**
	 * @dataProvider not_multiples
	 */
	public function test_other_sizes_stay_custom( int $w, int $h ): void {
		$this->assertSame( Ad_Formats::CUSTOM, Ad_Formats::detect_by_dimensions( $w, $h ) );
	}

	public function test_a_2x_image_renders_in_its_1x_box(): void {
		$ad_id = self::factory()->post->create( array( 'post_type' => 'wbam-ad' ) );
		update_post_meta( $ad_id, '_wbam_ad_data', array( 'image_url' => 'https://example.com/banner@2x.png' ) );
		// What the editor and the portal store for a 1456x180 upload.
		update_post_meta( $ad_id, '_wbam_ad_format', Ad_Formats::detect_by_dimensions( 1456, 180 ) );
		update_post_meta( $ad_id, '_wbam_ad_width', 1456 );
		update_post_meta( $ad_id, '_wbam_ad_height', 180 );

		$html = ( new Image_Ad() )->render( $ad_id );
		$this->assertStringContainsString( 'width="728" height="90"', $html, 'The layout box stays 1x.' );
		$this->assertSame( array( 'width' => 728, 'height' => 90 ), Ad_Formats::get_resolved_dimensions( $ad_id ), 'The slot reserves 1x.' );
	}

	public function test_browser_matcher_has_the_same_scales(): void {
		$js = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/format-match.js' );
		$this->assertMatchesRegularExpression( '/var SCALES = \[ ' . implode( ', ', Ad_Formats::HIGH_RES_SCALES ) . ' \];/', $js, 'format-match.js and Ad_Formats::HIGH_RES_SCALES agree.' );
		$this->assertTrue( wp_script_is( 'wbam-format-match', 'registered' ), 'Registered for the editor and the portal.' );
	}

	/** The formats list holds Custom as 0x0, so the notice must read the typed size and say the way out. */
	public function test_the_unfit_notice_reads_the_typed_custom_size(): void {
		$root = dirname( __DIR__, 2 );
		$this->assertStringContainsString( "custom ? { w: state.width, h: state.height }", (string) file_get_contents( $root . '/assets/js/admin-ad-edit.js' ) );
		$this->assertStringContainsString( 'customWayOut', (string) file_get_contents( $root . '/assets/js/admin-ad-edit.min.js' ) );
		$this->assertStringContainsString( "'customWayOut'", (string) file_get_contents( $root . '/includes/Admin/class-admin.php' ) );
	}
}
