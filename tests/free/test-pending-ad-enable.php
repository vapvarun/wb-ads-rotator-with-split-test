<?php
/**
 * "Enable" never claims to make a pending ad live.
 *
 * Regression guard for card 10578257477: All Ads offered Enable on an
 * advertiser's pending ad, reported "1 ad enabled." and the ad stayed
 * pending (approval charges and emails, and lives in Pro's Submissions).
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

class Test_Pending_Ad_Enable extends \WP_UnitTestCase {

	private function ad( string $status ): \WP_Post {
		$id = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => $status ) );
		update_post_meta( $id, '_wbam_enabled', '0' );
		return get_post( $id );
	}

	private function admin(): \WBAM\Admin\Admin {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		return \WBAM\Admin\Admin::get_instance();
	}

	public function test_pending_ad_has_no_enable_toggle(): void {
		$actions = $this->admin()->add_row_action_toggle( array( 'edit' => 'Edit' ), $this->ad( 'pending' ) );
		$this->assertArrayNotHasKey( 'wbam_toggle', $actions, 'Enable cannot make a pending ad live, so it must not be offered.' );
	}

	public function test_pending_ad_offers_publish(): void {
		$actions = $this->admin()->add_row_action_toggle( array(), $this->ad( 'pending' ) );
		$this->assertArrayHasKey( 'wbam_publish', $actions, 'Publish is how a pending ad goes live (QA bounce, old 3.1 pending ads).' );
	}

	public function test_published_ad_keeps_the_toggle(): void {
		$actions = $this->admin()->add_row_action_toggle( array(), $this->ad( 'publish' ) );
		$this->assertArrayHasKey( 'wbam_toggle', $actions, 'Negative case: live ads keep Enable/Disable.' );
	}

	public function test_bulk_enable_skips_pending_and_says_so(): void {
		$admin    = $this->admin();
		$pending  = $this->ad( 'pending' );
		$live     = $this->ad( 'publish' );
		$redirect = $admin->handle_bulk_actions( 'edit.php?post_type=wbam-ad', 'wbam_enable', array( $pending->ID, $live->ID ) );

		$this->assertSame( '0', get_post_meta( $pending->ID, '_wbam_enabled', true ), 'The pending ad is not touched.' );
		$this->assertSame( '1', get_post_meta( $live->ID, '_wbam_enabled', true ) );
		$this->assertStringContainsString( 'wbam_bulk_count=1', $redirect );
		$this->assertStringContainsString( 'wbam_bulk_pending=1', $redirect, 'The notice must say one ad is waiting for review.' );
	}
}
