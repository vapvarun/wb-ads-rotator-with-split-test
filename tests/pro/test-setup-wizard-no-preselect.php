<?php
/**
 * Owner decision (card 10578521932): setup wizard step 1 chooses nothing.
 * Continue is disabled with a hint until a mode is picked, and a post with
 * no mode is sent back to step 1 instead of applying Full Platform.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Admin\Setup_Wizard;
use WBAM_Pro\Core\Site_Mode;

class Test_Setup_Wizard_No_Preselect extends Pro_Test_Case {

	private array $post_snapshot;

	public function set_up(): void {
		parent::set_up();
		$this->post_snapshot = $_POST;
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter(
			'wp_redirect',
			static function ( $location ) {
				throw new \RuntimeException( $location );
			}
		);
	}

	public function tear_down(): void {
		$_POST = $this->post_snapshot;
		remove_all_filters( 'wp_redirect' );
		parent::tear_down();
	}

	private function render_step_1(): string {
		if ( ! function_exists( 'wbam_setup_wizard_render_step_1' ) ) {
			ob_start();
			$current_step = 1;
			$settings     = array();
			include WBAM_PRO_PATH . 'templates/admin/setup-wizard.php';
			ob_end_clean();
		}
		ob_start();
		wbam_setup_wizard_render_step_1( array( 'site_mode' => 'full' ) );
		return (string) ob_get_clean();
	}

	public function test_first_run_has_no_mode_chosen_and_continue_disabled(): void {
		delete_option( 'wbam_pro_setup_complete' );
		$html = $this->render_step_1();

		$this->assertDoesNotMatchRegularExpression( '/name="site_mode"[^>]*checked/', $html );
		$this->assertMatchesRegularExpression( '/data-wbam-needs-mode[^>]*disabled/', $html );
		$this->assertStringContainsString( 'aria-describedby="wbam-wizard-mode-hint"', $html );
		$this->assertStringContainsString( 'Choose a mode above to continue.', $html );
	}

	public function test_rerun_after_setup_shows_the_saved_mode(): void {
		update_option( 'wbam_pro_setup_complete', true );
		$html = $this->render_step_1();

		$this->assertMatchesRegularExpression( '/value="full"\s*checked/', $html );
		$this->assertDoesNotMatchRegularExpression( '/data-wbam-needs-mode[^>]*disabled/', $html );
	}

	public function test_post_without_mode_returns_to_step_1_and_changes_nothing(): void {
		Site_Mode::apply( 'publisher' );
		$_POST = array(
			'wbam_wizard_nonce' => wp_create_nonce( 'wbam_setup_wizard' ),
			'wbam_wizard_step'  => '1',
		);

		try {
			Setup_Wizard::get_instance()->handle_save();
			$this->fail( 'Expected a redirect.' );
		} catch ( \RuntimeException $redirect ) {
			$location = $redirect->getMessage();
		}

		$this->assertStringContainsString( 'mode_needed=1', $location );
		$this->assertStringContainsString( 'step=1', $location );
		$this->assertSame( 'publisher', Site_Mode::current() );
	}
}
