<?php
/**
 * First-run journey (card 10578839097, C28): saving Settings > Classifieds
 * is the review the featured-price notice asks for, so that save clears it.
 *
 * @package WB_Ad_Manager
 */

class Test_First_Run_Notices extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		\WBAM\Admin\Notice_Suppressor::reset_advisory_slot();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		update_option(
			\WBAM_Pro\Core\Featured_Price_Notice::OPTION,
			array(
				'old_fee'   => 5,
				'new_price' => 9,
			)
		);
		$_GET = array(
			'page'    => 'wbam-settings',
			'section' => 'classifieds',
		);
	}

	public function tear_down(): void {
		$_GET  = array();
		$_POST = array();
		parent::tear_down();
	}

	public function test_saving_classifieds_settings_clears_the_notice(): void {
		$_POST = array(
			'wbam_save_classifieds_settings' => '1',
			'_wpnonce'                       => wp_create_nonce( 'wbam_classifieds_settings' ),
		);
		ob_start();
		\WBAM_Pro\Core\Featured_Price_Notice::maybe_render();
		$html = (string) ob_get_clean();

		$this->assertSame( '', $html );
		$this->assertFalse( get_option( \WBAM_Pro\Core\Featured_Price_Notice::OPTION ) );
	}

	public function test_on_the_settings_section_it_does_not_link_to_itself(): void {
		ob_start();
		\WBAM_Pro\Core\Featured_Price_Notice::maybe_render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'wbam-featured-price-notice', $html );
		$this->assertStringNotContainsString( 'Open settings', $html );
	}
}
