<?php
/**
 * Pro setup wizard, steps 2 and 3 (card 10578521932, group B): "Add funds by
 * hand" is a tick box, the Done step only says "set up" when it is, the
 * registration fix is a real button, the demo-data box uses tokens only, and
 * the next steps link the widget/block screen through the shared helper.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM\Core\Admin_Links;
use WBAM_Pro\Core\Sales_Blockers;
use WBAM_Pro\Core\Settings_Helper;
use WBAM_Pro\Core\Site_Mode;

class Test_Setup_Wizard_Done_Step_Polish extends Pro_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->snapshot_options( array( 'users_can_register', 'wbam_pro_demo_data_ids', 'wbam_credits_payment_method' ) );
		if ( ! function_exists( 'wbam_setup_wizard_render_step_3_done' ) ) {
			ob_start();
			$current_step = 1;
			$settings     = array();
			include WBAM_PRO_PATH . 'templates/admin/setup-wizard.php';
			ob_end_clean();
		}
	}

	private function render_done(): string {
		ob_start();
		wbam_setup_wizard_render_step_3_done();
		return (string) ob_get_clean();
	}

	public function test_not_ready_says_almost_there_without_a_tick(): void {
		update_option( 'users_can_register', 0 );
		$html = $this->render_done();

		$this->assertStringContainsString( 'Almost there', $html );
		$this->assertStringNotContainsString( 'wbam-setup-wizard-done-icon', $html, 'No check icon while rows are open.' );
		$this->assertMatchesRegularExpression( '#<button[^>]*name="wbam_wizard_enable_registration"[^>]*class="wbam-setup-wizard-btn wbam-setup-wizard-btn--secondary"#', $html, 'A real button: it changes a site-wide setting.' );
		$this->assertStringContainsString( 'Advertisers can create an account', $html );
		$this->assertFalse( wbam_setup_wizard_is_ready( wbam_setup_wizard_ready_items() ) );
	}

	/** The Done step speaks of the mode just chosen. */
	public function test_done_step_uses_the_words_of_each_mode(): void {
		$this->snapshot_options( array( 'wbam_pro_settings', 'wbam_page_advertiser_dashboard', 'wbam_page_classifieds' ) );
		$page = (int) self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Advertiser Dashboard' ) );
		update_option( 'wbam_page_advertiser_dashboard', $page );
		update_option( 'users_can_register', 1 );
		update_option( 'wbam_credits_payment_method', 'manual' );
		$done = function ( $mode ) {
			Site_Mode::apply( $mode );
			return html_entity_decode( wp_strip_all_tags( $this->render_done() ), ENT_QUOTES );
		};

		$publisher = $done( Site_Mode::PUBLISHER );
		$this->assertStringContainsString( 'You place the ads on your site yourself', $publisher );
		$this->assertStringContainsString( 'Go to all ads', $publisher );
		foreach ( array( 'Advertiser', 'sell ads', 'create an account', 'sign up' ) as $word ) {
			$this->assertStringNotContainsString( $word, $publisher );
		}

		$classifieds = $done( Site_Mode::CLASSIFIEDS );
		foreach ( array( 'Sellers can create an account', 'Sellers can sign up and post classifieds', 'My classifieds', 'Go to all classifieds' ) as $words ) {
			$this->assertStringContainsString( $words, $classifieds );
		}
		foreach ( array( 'Advertiser', 'ad widget', 'submit ads', 'Go to all ads' ) as $word ) {
			$this->assertStringNotContainsString( $word, $classifieds );
		}
		$this->assertSame( 'My classifieds', get_the_title( $page ), 'A menu reads as the page does.' );

		$sponsored = $done( Site_Mode::SPONSORED );
		$this->assertStringContainsString( 'send ads for you to approve', $sponsored );
		$this->assertStringNotContainsString( 'sign up and pay', $sponsored );

		$full = $done( Site_Mode::FULL );
		$this->assertStringContainsString( 'Advertisers can sign up and pay', $full );
		$this->assertStringContainsString( 'Advertiser Dashboard', $full );
		$this->assertSame( 'Advertiser Dashboard', get_the_title( $page ) );
	}

	public function test_ready_site_says_set_up(): void {
		update_option( 'users_can_register', 1 );
		$caps = (array) Settings_Helper::get( 'capabilities', array() );
		Settings_Helper::update( 'capabilities', array_merge( $caps, array( 'show_billing_ui' => false ) ) );
		$items = wbam_setup_wizard_ready_items();
		$html  = $this->render_done();
		Settings_Helper::update( 'capabilities', $caps );

		$this->assertTrue( wbam_setup_wizard_is_ready( $items ), 'A site that never bills only needs sign-up open.' );
		$this->assertStringContainsString( 'You&#039;re set up', $html );
		$this->assertStringContainsString( 'wbam-setup-wizard-done-icon', $html );
	}

	public function test_demo_box_and_next_steps(): void {
		delete_option( 'wbam_pro_demo_data_ids' );
		$html = $this->render_done();

		preg_match( '#<div class="wbam-setup-wizard-demo-data">.*?</div>#s', $html, $box );
		$this->assertNotEmpty( $box, 'The demo-data box shows on an empty site.' );
		$this->assertStringNotContainsString( 'style=', $box[0], 'Tokens in the stylesheet, no inline styles.' );
		$this->assertDoesNotMatchRegularExpression( '/#[0-9a-f]{6}/i', $box[0] );
		$this->assertStringContainsString( esc_url( Admin_Links::settings( 'tools' ) ), $box[0], 'Settings > Tools & License directly.' );

		$this->assertStringContainsString( 'href="' . esc_url( Sales_Blockers::place_ads_url() ) . '"', $html, 'Same URL as What is stopping sales.' );
		$this->assertStringContainsString( 'Add the ad widget or block', $html );
		$this->assertStringNotContainsString( 'wbam-pro-settings', $html, 'No legacy slugs.' );
		$this->assertStringNotContainsString( 'page=wbam-tools', $html );
		$this->assertStringNotContainsString( 'Members', $html );
	}

	public function test_add_funds_by_hand_is_a_tick_box(): void {
		ob_start();
		wbam_setup_wizard_render_step_2_payment();
		$html = (string) ob_get_clean();

		$this->assertMatchesRegularExpression( '#<label class="wbam-setup-wizard-check-card[^"]*">\s*<input type="checkbox" name="wbam_credits_manual_topup"#', $html );
		$this->assertStringContainsString( 'Add funds by hand', $html );
		$this->assertStringNotContainsString( 'top-up', $html );
		$this->assertStringNotContainsString( 'tab=credits', $html );
	}
}
