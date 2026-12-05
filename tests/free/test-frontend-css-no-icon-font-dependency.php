<?php
/**
 * The front-end stylesheet must not depend on dashicons.
 *
 * Regression guard for Basecamp card 10548699993: asset optimisers (Asset
 * CleanUp and similar) deregister dashicons for visitors; WordPress then
 * drops every stylesheet that lists it as a dependency, so all ads rendered
 * unstyled and debug.log filled with "dependencies that are not registered".
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

class Test_Frontend_Css_No_Icon_Font_Dependency extends \WP_UnitTestCase {

	public function test_frontend_css_has_no_dashicons_dependency(): void {
		\WBAM\Frontend\Frontend::get_instance()->enqueue_assets();
		$style = wp_styles()->query( 'wbam-frontend', 'registered' );

		$this->assertNotFalse( $style, 'Fixture: wbam-frontend is registered.' );
		$this->assertNotContains( 'dashicons', $style->deps, 'Removing dashicons must not take the ad stylesheet with it.' );
	}

	public function test_frontend_css_still_prints_when_dashicons_is_removed(): void {
		// Fresh registry: an earlier test may already have printed the handle.
		$GLOBALS['wp_styles'] = null;
		wp_styles();
		wp_deregister_style( 'dashicons' );
		\WBAM\Frontend\Frontend::get_instance()->enqueue_assets();
		wp_enqueue_style( 'wbam-frontend' );

		$this->assertTrue( wp_style_is( 'wbam-frontend', 'enqueued' ) );
		ob_start();
		wp_print_styles( array( 'wbam-frontend' ) );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( "id='wbam-frontend-css'", $html, 'The stylesheet must print even with dashicons gone.' );
	}
}
