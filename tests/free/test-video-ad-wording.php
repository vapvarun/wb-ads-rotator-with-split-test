<?php
/**
 * A video ad is never told to tick a placement (matrix A6): video ads
 * skip placements, so the Publish box says shortcode, block or lessons.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Admin\Admin;

class Test_Video_Ad_Wording extends \WP_UnitTestCase {

	private function where( string $type ): string {
		$id = self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish' ) );
		update_post_meta( $id, '_wbam_ad_type', $type );
		ob_start();
		Admin::get_instance()->render_publish_box_status( get_post( $id ) );
		return (string) ob_get_clean();
	}

	public function test_video_ad_is_not_told_to_tick_a_placement(): void {
		$video = $this->where( 'video' );
		$this->assertStringNotContainsString( 'Tick a placement', $video );
		$this->assertStringContainsString( 'shortcode or block', $video );
		$this->assertStringContainsString( 'Tick a placement', $this->where( 'image' ), 'Negative case: an image ad still is.' );
	}
}
