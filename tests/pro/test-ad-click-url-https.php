<?php
/**
 * An advertiser who types "example.com" as the Click URL gets a working
 * https link, not "http://example.com" (which esc_url_raw() alone made of it).
 * Every door saves through Ad_Submission_Manager::update_ad_meta().
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;

class Test_Ad_Click_Url_Https extends Pro_Test_Case {

	public function test_bare_domain_is_saved_as_https(): void {
		$ad_id = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad' ) );
		Ad_Submission_Manager::get_instance()->update_ad_meta(
			$ad_id,
			array(
				'ad_type'   => 'rich-content',
				'click_url' => 'example.com/landing',
				'content'   => '<p>Hello</p>',
			)
		);
		$this->assertSame( 'https://example.com/landing', get_post_meta( $ad_id, '_wbam_click_url', true ) );
	}

	public function test_a_url_with_a_scheme_is_kept(): void {
		$this->assertSame( 'http://example.com', Ad_Submission_Manager::normalize_click_url( 'http://example.com' ) );
		$this->assertSame( 'https://example.com/a?b=1', Ad_Submission_Manager::normalize_click_url( ' https://example.com/a?b=1 ' ) );
		$this->assertSame( '', Ad_Submission_Manager::normalize_click_url( '' ) );
	}
}
