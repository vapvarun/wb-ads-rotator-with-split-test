<?php
/**
 * QA matrix A5: the video player is never inside the click-through link
 * (interactive controls inside <a> are invalid and the link had no name);
 * the click-through is its own named "Learn more" link, rel="sponsored".
 * A4: skip rules belong to the lesson player, so the page player carries
 * no data-skip-after that nothing reads.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\AdTypes\Video_Ad;

class Test_Video_Ad_Render extends Pro_Test_Case {

	public function test_player_and_link_are_siblings(): void {
		$ad_id = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish' ) );
		update_post_meta(
			$ad_id,
			'_wbam_ad_data',
			array(
				'type'       => 'video',
				'video_url'  => 'https://cdn.example.com/ad.mp4',
				'click_url'  => 'https://sponsor.example.com/',
				'skip_after' => 5,
			)
		);

		$html = ( new Video_Ad() )->render( $ad_id );

		$this->assertDoesNotMatchRegularExpression( '#<a[^>]*>\s*<video#', $html );
		$this->assertMatchesRegularExpression( '#</video><a class="wbam-video-ad__link"[^>]*rel="sponsored noopener"[^>]*aria-label="Learn more at sponsor\.example\.com#', $html );
		$this->assertStringNotContainsString( 'data-skip-after', $html );
		$this->assertStringNotContainsString( 'style=', $html );
	}
}
