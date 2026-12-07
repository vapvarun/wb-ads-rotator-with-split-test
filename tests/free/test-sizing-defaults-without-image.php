<?php
/**
 * Matrix A8: the Sizing box defaulted to Fixed for ad types with no image,
 * and a Rich ad saved as fixed with an empty width and height. An ad with no
 * image now starts Responsive, and a "fixed" save with nothing to fix to is
 * stored Responsive. An image ad keeps Fixed (it reads its size from the file).
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Admin\Admin;
use WP_UnitTestCase;

class Test_Sizing_Defaults_Without_Image extends WP_UnitTestCase {

	private function save( string $type, string $format = '' ): int {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$ad_id    = self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish' ) );
		$original = $_POST;
		$_POST    = array(
			'wbam_nonce'       => wp_create_nonce( 'wbam_save_ad' ),
			'wbam_sizing_mode' => 'fixed',
			'wbam_ad_format'   => $format,
			'wbam_data'        => array(
				'type'    => $type,
				'content' => '<p>Rich</p>',
			),
		);
		Admin::get_instance()->save_meta( $ad_id, get_post( $ad_id ) );
		$_POST = $original;
		return $ad_id;
	}

	public function test_a_rich_ad_with_no_size_is_saved_responsive(): void {
		$this->assertSame( '1', get_post_meta( $this->save( 'rich-content' ), '_wbam_is_responsive', true ) );
	}

	public function test_a_rich_ad_with_a_chosen_size_stays_fixed(): void {
		$this->assertSame( '0', get_post_meta( $this->save( 'rich-content', 'leaderboard' ), '_wbam_is_responsive', true ) );
	}

	public function test_a_new_code_ad_opens_on_responsive(): void {
		$ad_id = self::factory()->post->create( array( 'post_type' => 'wbam-ad' ) );
		update_post_meta( $ad_id, '_wbam_ad_type', 'code' );
		ob_start();
		Admin::get_instance()->render_sizing_metabox( get_post( $ad_id ) );
		$html = (string) ob_get_clean();
		$this->assertMatchesRegularExpression( '#value="responsive"\s+checked#', $html );
		$this->assertStringContainsString( 'data-sizing-unset="1"', $html );
	}
}
