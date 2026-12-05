<?php
/**
 * Edit Ad shows a notice only where it applies (card 10578437019).
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Admin\Display_Options;
use WBAM\Modules\AdTypes\AdSense_Ad;
use WP_UnitTestCase;

class Test_Edit_Ad_Notices_Apply extends WP_UnitTestCase {

	private function ad( string $type ): int {
		$id = self::factory()->post->create( array( 'post_type' => 'wbam-ad' ) );
		update_post_meta( $id, '_wbam_ad_type', $type );
		return $id;
	}

	public function test_publisher_id_notice_only_on_adsense_ads(): void {
		$adsense = new AdSense_Ad();
		ob_start();
		$adsense->render_metabox( $this->ad( 'image' ), array() );
		$image = (string) ob_get_clean();
		ob_start();
		$adsense->render_metabox( $this->ad( 'adsense' ), array() );
		$own = (string) ob_get_clean();

		$this->assertStringNotContainsString( 'No global Publisher ID', $image );
		$this->assertStringContainsString( 'No global Publisher ID', $own, 'Negative case: an AdSense ad still gets it.' );
	}

	public function test_geolocation_notice_sits_inside_the_ads_own_rules(): void {
		ob_start();
		Display_Options::get_instance()->render_geo_targeting( get_post( $this->ad( 'image' ) ) );
		$html = (string) ob_get_clean();
		$options = strpos( $html, 'wbam-geo-options' );
		$notice  = strpos( $html, 'Geolocation is off site-wide' );
		$this->assertNotFalse( $notice );
		$this->assertGreaterThan( $options, $notice, 'Shown only when the ad has location rules turned on.' );
	}
}
