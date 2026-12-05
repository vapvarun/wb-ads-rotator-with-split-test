<?php
/**
 * An A/B test compares different ads (matrix C3): the original can't be its
 * own variant and one ad can't be two variants. A saved test lands on its
 * view with a notice naming it.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\ABTesting\AB_Test_Admin;

class Test_AB_Test_Distinct_Ads extends Pro_Test_Case {

	private function submit( int $original, array $variants ) {
		global $wp_settings_errors;
		$wp_settings_errors = array();
		$_POST              = array(
			'wbam_ab_test_nonce' => wp_create_nonce( 'wbam_save_ab_test' ),
			'test_name'          => 'Probe test',
			'original_ad_id'     => (string) $original,
			'variant_ad_ids'     => array_map( 'strval', $variants ),
		);
		$redirect           = static function ( $url ) {
			throw new \RuntimeException( (string) $url );
		};
		add_filter( 'wp_redirect', $redirect );
		try {
			AB_Test_Admin::get_instance()->handle_form_submission();
			$out = wp_list_pluck( get_settings_errors( 'wbam_ab_testing' ), 'code' );
		} catch ( \RuntimeException $e ) {
			$out = $e->getMessage();
		}
		remove_filter( 'wp_redirect', $redirect );
		$_POST = array();
		return $out;
	}

	public function test_same_ad_twice_is_refused_and_a_save_names_the_test(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$a = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad' ) );
		$b = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad' ) );

		$this->assertSame( array( 'same_ad' ), $this->submit( $a, array( $a ) ), 'The original as its own variant.' );
		$this->assertSame( array( 'same_ad' ), $this->submit( $a, array( $b, $b ) ), 'One ad as two variants.' );

		$url = $this->submit( $a, array( $b ) );
		$this->assertIsString( $url );
		$this->assertStringContainsString( 'action=view', $url );
		$this->assertStringContainsString( 'wbam_notice=test_saved', $url, 'A notice key, not free text.' );
	}

	public function test_free_text_notice_in_the_url_is_not_printed(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_GET = array(
			'page'        => 'wbam-ab-testing',
			'wbam_notice' => 'Your site is hacked, call 555',
		);
		ob_start();
		AB_Test_Admin::get_instance()->render_page();
		$html = (string) ob_get_clean();
		$_GET = array();
		$this->assertStringNotContainsString( 'call 555', $html, 'A crafted link cannot show its own message.' );
	}
}
