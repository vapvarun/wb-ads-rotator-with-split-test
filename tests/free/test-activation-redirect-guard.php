<?php
/**
 * The post-activation redirect to setup runs only on a normal admin page
 * load. Inside an AJAX request it would redirect and exit, ending the
 * request silently (the same happened to a WP-CLI install of Pro right
 * after Free), so it waits and keeps its flag for the next admin visit.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WP_UnitTestCase;

/**
 * @group free
 */
class Test_Activation_Redirect_Guard extends WP_UnitTestCase {

	public function tear_down(): void {
		delete_transient( '_wbam_activation_redirect' );
		remove_all_filters( 'wp_doing_ajax' );
		remove_all_filters( 'wp_redirect' );
		parent::tear_down();
	}

	public function test_ajax_request_keeps_the_flag_and_does_not_redirect(): void {
		set_transient( '_wbam_activation_redirect', true, 30 );
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_redirect',
			static function () {
				// Thrown before the exit that follows a redirect, so a regression fails cleanly.
				throw new \RuntimeException( 'Redirected inside AJAX.' );
			}
		);

		wbam()->activation_redirect();

		$this->assertNotFalse( get_transient( '_wbam_activation_redirect' ), 'The flag waits for the next admin visit.' );
	}
}
