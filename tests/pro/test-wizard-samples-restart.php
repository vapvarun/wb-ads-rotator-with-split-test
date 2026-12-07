<?php
/**
 * A new setup-wizard run starts the samples over (the "first paid ad is
 * live, samples switched off" banner must not come back with no paid ad),
 * and [wbam_submit_ad] sends people to the ad form, not the Overview.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Pro_Plugin;

class Test_Wizard_Samples_Restart extends Pro_Test_Case {

	public function test_new_samples_forget_the_retired_flag(): void {
		update_option( Pro_Plugin::SAMPLES_RETIRED_OPTION, 3, false );
		do_action( 'wbam_setup_wizard_sample_ad_created', 0, 'header_banner', array() );
		$this->assertFalse( get_option( Pro_Plugin::SAMPLES_RETIRED_OPTION ) );
	}

	public function test_submit_ad_shortcode_goes_to_the_ad_form(): void {
		// A signed-in member is sent to the form; a visitor sees the guest card.
		wp_set_current_user( (int) self::factory()->user->create() );
		$page = (int) self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		update_option( 'wbam_page_advertiser_dashboard', $page );
		$shortcodes = new \WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Shortcodes();
		$html       = (string) $shortcodes->render_submit_ad_form( array() );
		$this->assertStringContainsString( 'tab=ads', $html );
		$this->assertStringContainsString( 'action=new', $html );
		$this->assertStringNotContainsString( 'create-ad', $html );
	}
}
