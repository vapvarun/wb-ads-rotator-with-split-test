<?php
/**
 * Pro's classifieds stylesheet must not hard-depend on dashicons (card 10548699993).
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

class Test_Classified_Css_No_Icon_Font_Dependency extends Pro_Test_Case {

	public function test_classified_css_has_no_dashicons_dependency(): void {
		\WBAM_Pro\Core\Pro_Plugin::register_frontend_styles();
		$style = wp_styles()->query( 'wbam-pro-classified', 'registered' );

		$this->assertNotFalse( $style, 'Fixture: wbam-pro-classified is registered.' );
		$this->assertNotContains( 'dashicons', $style->deps );
	}
}
