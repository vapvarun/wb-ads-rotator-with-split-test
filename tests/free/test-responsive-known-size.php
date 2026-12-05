<?php
/**
 * A responsive ad of known size reserves its own ratio; only code and
 * AdSense keep the placement's reserve (card 10578442434).
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Modules\Placements\Placement_Engine;
use WP_UnitTestCase;

class Test_Responsive_Known_Size extends WP_UnitTestCase {

	private function ad( string $type, array $data ): int {
		$id = self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish' ) );
		update_post_meta( $id, '_wbam_ad_type', $type );
		update_post_meta( $id, '_wbam_enabled', '1' );
		update_post_meta( $id, '_wbam_placements', array( 'before_content' ) );
		update_post_meta( $id, '_wbam_is_responsive', '1' );
		update_post_meta( $id, '_wbam_ad_format', 'custom' );
		update_post_meta( $id, '_wbam_ad_width', 728 );
		update_post_meta( $id, '_wbam_ad_height', 90 );
		wbam_update_ad_data( $id, array_merge( array( 'type' => $type ), $data ) );
		return $id;
	}

	public function test_responsive_image_reserves_its_own_ratio(): void {
		$html = Placement_Engine::get_instance()->render_ad( $this->ad( 'image', array( 'image_url' => 'https://example.org/banner.jpg' ) ), array( 'placement' => 'before_content', 'explicit' => true ) );
		$this->assertStringContainsString( 'wbam-ad-slot--sized', $html );
		$this->assertStringContainsString( '--wbam-ad-ar:728 / 90', $html );
	}

	public function test_responsive_code_keeps_the_reserve(): void {
		$html = Placement_Engine::get_instance()->render_ad( $this->ad( 'code', array( 'code' => '<div>network</div>' ) ), array( 'placement' => 'before_content', 'explicit' => true ) );
		$this->assertStringContainsString( 'wbam-ad-slot--responsive', $html, 'Negative case.' );
		$this->assertStringNotContainsString( 'wbam-ad-slot--sized', $html );
	}
}
