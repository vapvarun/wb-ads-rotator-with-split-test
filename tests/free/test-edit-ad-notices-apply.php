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

	public function test_publisher_id_is_explained_once_and_knows_a_per_ad_id(): void {
		$adsense = new AdSense_Ad();
		ob_start();
		$adsense->render_metabox( $this->ad( 'adsense' ), array() );
		$none = (string) ob_get_clean();
		ob_start();
		$adsense->render_metabox( $this->ad( 'adsense' ), array( 'publisher_id' => 'ca-pub-1234567890123456' ) );
		$own = (string) ob_get_clean();

		// Matrix A10: said once, in the field (the separate box repeated it).
		$this->assertStringNotContainsString( 'wbam-adsense-publisher-notice', $none );
		$this->assertSame( 1, substr_count( $none, 'Required: enter your Publisher ID' ) );
		$this->assertStringNotContainsString( 'Required:', $own, 'A saved per-ad ID is not called missing.' );
		$this->assertStringContainsString( 'uses its own Publisher ID', $own );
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
