<?php
/**
 * Free setup wizard (card 10578521932, group B): opening the Ready step does
 * not finish setup; the "Go to Ads Dashboard" click does. A site already
 * marked complete stays complete.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Admin\Setup_Wizard;
use WP_UnitTestCase;

class Test_Setup_Wizard_Finish_On_Click extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		delete_option( 'wbam_setup_complete' );
	}

	public function tear_down(): void {
		remove_all_filters( 'wp_redirect' );
		unset( $_REQUEST['_wpnonce'] );
		parent::tear_down();
	}

	private function render_ready(): string {
		ob_start();
		( new Setup_Wizard() )->step_ready();
		return (string) ob_get_clean();
	}

	public function test_opening_the_ready_step_does_not_finish_setup(): void {
		$fired = did_action( 'wbam_setup_wizard_complete' );
		$html  = $this->render_ready();

		$this->assertFalse( (bool) get_option( 'wbam_setup_complete' ), 'Visiting the URL ends nothing.' );
		$this->assertSame( $fired, did_action( 'wbam_setup_wizard_complete' ) );
		$this->assertStringContainsString( 'action=wbam_finish_setup', $html, 'The dashboard button is the finish click.' );
	}

	public function test_the_finish_click_marks_setup_complete(): void {
		$fired              = did_action( 'wbam_setup_wizard_complete' );
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'wbam_finish_setup' );
		add_filter(
			'wp_redirect',
			static function ( $location ) {
				throw new \RuntimeException( $location );
			}
		);

		try {
			( new Setup_Wizard() )->finish_setup();
			$this->fail( 'Expected a redirect.' );
		} catch ( \RuntimeException $redirect ) {
			$this->assertStringContainsString( 'post_type=wbam-ad', $redirect->getMessage() );
		}

		$this->assertTrue( (bool) get_option( 'wbam_setup_complete' ) );
		$this->assertSame( $fired + 1, did_action( 'wbam_setup_wizard_complete' ) );
	}

	public function test_an_upgraded_site_stays_complete(): void {
		update_option( 'wbam_setup_complete', true );
		$this->render_ready();

		$this->assertTrue( (bool) get_option( 'wbam_setup_complete' ) );
		$this->assertTrue( Setup_Wizard::is_setup_complete(), 'No notice and no redirect back into the wizard.' );
	}
}
