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

	public function test_responsive_format_uses_the_uploaded_image_size(): void {
		$file = get_temp_dir() . 'wbam-banner-728x90.png';
		$im   = imagecreatetruecolor( 728, 90 );
		imagepng( $im, $file );
		$att = self::factory()->attachment->create_upload_object( $file );
		$id  = $this->ad( 'image', array( 'image_url' => wp_get_attachment_url( $att ), 'image_id' => $att ) );
		update_post_meta( $id, '_wbam_ad_format', 'responsive' );
		delete_post_meta( $id, '_wbam_ad_width' );
		delete_post_meta( $id, '_wbam_ad_height' );

		$html = Placement_Engine::get_instance()->render_ad( $id, array( 'placement' => 'between_posts', 'explicit' => true ) );
		$this->assertStringContainsString( 'wbam-ad-slot--sized', $html, 'The "responsive" format has no size; the image does (QA bounce, 10469873337).' );
		$this->assertStringContainsString( '--wbam-ad-ar:728 / 90', $html );
	}
}
