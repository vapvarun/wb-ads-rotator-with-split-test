<?php
/**
 * Every placement wrapper carries the common wbam-placement
 * wbam-placement-{id} pair, so owners and themes style all ads one way.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WP_UnitTestCase;

class Test_Placement_Wrapper_Class extends WP_UnitTestCase {

	public function test_every_wrapper_has_the_common_pair(): void {
		$files = array(
			'includes/Modules/Placements/class-comment-placement.php'      => 'wbam-placement wbam-placement-comments',
			'includes/Modules/Placements/class-sticky-placement.php'       => 'wbam-placement wbam-placement-sticky',
			'includes/Modules/Placements/class-popup-placement.php'        => 'wbam-placement wbam-placement-popup',
			'includes/Modules/BuddyPress/class-bp-directory-placement.php' => 'class="wbam-placement wbam-placement-',
		);
		foreach ( $files as $file => $needle ) {
			$this->assertStringContainsString( $needle, (string) file_get_contents( WBAM_PATH . $file ), $file );
		}
		$css = (string) file_get_contents( WBAM_PATH . 'assets/css/frontend.css' );
		$this->assertStringContainsString( '.wbam-placement:not(.wbam-placement-sticky):not(.wbam-placement-popup)', $css, 'Overlays keep their own positioning.' );
	}
}
