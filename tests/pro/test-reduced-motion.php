<?php
/**
 * Every screen of both plugins loads a sheet that switches motion off for a
 * visitor whose system asks for less of it.
 *
 * @package WBAM\Tests\Pro
 */

namespace WBAM\Tests\Pro;

/**
 * @group pro
 */
class Test_Reduced_Motion extends Pro_Test_Case {

	public function test_the_shared_sheets_honour_the_visitors_setting(): void {
		foreach ( array(
			WBAM_PATH . 'assets/css/frontend-tokens.min.css',
			WBAM_PATH . 'assets/css/admin-tokens.min.css',
			WBAM_PATH . 'assets/css/toast.min.css',
			WBAM_PRO_PATH . 'assets/css/tokens.min.css',
		) as $sheet ) {
			$this->assertStringContainsString( 'prefers-reduced-motion:reduce', str_replace( ': ', ':', (string) file_get_contents( $sheet ) ), basename( $sheet ) );
		}
	}

	public function test_page_scrolls_check_the_setting(): void {
		foreach ( array(
			WBAM_PATH . 'assets/js/partnership-form.js',
			WBAM_PRO_PATH . 'assets/js/portal.js',
			WBAM_PRO_PATH . 'assets/js/portal-wizards.js',
			WBAM_PRO_PATH . 'assets/js/classified.js',
		) as $script ) {
			$js = (string) file_get_contents( $script );
			$this->assertStringContainsString( 'prefers-reduced-motion', $js, basename( $script ) );
			$this->assertStringNotContainsString( "behavior: 'smooth'", $js, basename( $script ) );
		}
	}
}
