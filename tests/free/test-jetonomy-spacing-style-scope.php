<?php
/**
 * The Jetonomy spacing rules load only where an ad renders (owner decision,
 * card 10342761510). Since 3.2.0 they live in frontend.css, which itself
 * loads only when an ad renders, so a Jetonomy ad prints no <style> tag.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Modules\Jetonomy\Jetonomy_Module;
use WBAM\Modules\Jetonomy\Jetonomy_Placement;
use WBAM\Modules\Placements\Placement_Engine;
use WBAM\Tests\Helpers\Factory;
use WP_UnitTestCase;

class Test_Jetonomy_Spacing_Style_Scope extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		if ( ! defined( 'JETONOMY_VERSION' ) ) {
			define( 'JETONOMY_VERSION', '1.3.0' );
		}
	}

	public function tear_down(): void {
		Factory::reset_page_ads();
		parent::tear_down();
	}

	public function test_spacing_rules_live_in_the_frontend_stylesheet(): void {
		$this->assertFalse( method_exists( Jetonomy_Module::class, 'print_spacing_styles' ) );
		$css = (string) file_get_contents( WBAM_PATH . 'assets/css/frontend.css' );
		foreach ( array( '.wbam-jetonomy-ad {', '.wbam-jetonomy-sidebar_before,', '.wbam-jetonomy-between_replies {' ) as $selector ) {
			$this->assertStringContainsString( $selector, $css );
		}
	}

	public function test_a_rendered_jetonomy_ad_prints_no_style_tag(): void {
		$ad_id = Factory::make_ad();
		update_post_meta( $ad_id, '_wbam_enabled', '1' );
		update_post_meta( $ad_id, '_wbam_placements', array( 'jetonomy_after_post_article' ) );
		update_post_meta( $ad_id, '_wbam_ad_data', array( 'type' => 'rich-content', 'content' => 'Jetonomy probe' ) );
		Placement_Engine::get_instance()->clear_placement_cache( $ad_id );

		$placement = new Jetonomy_Placement(
			array(
				'id'   => 'jetonomy_after_post_article',
				'name' => 'After Topic Body',
				'hook' => 'jetonomy_after_post_article',
				'args' => 1,
			)
		);

		ob_start();
		$placement->render( 1 );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'wbam-jetonomy-ad', $output, 'The ad renders in its Jetonomy wrapper.' );
		$this->assertStringNotContainsString( '<style', $output, 'The spacing comes from frontend.css, not a printed <style> tag.' );
	}

	public function test_style_does_not_print_when_no_ad_is_assigned(): void {
		$placement = new Jetonomy_Placement(
			array(
				'id'   => 'jetonomy_sidebar_before',
				'name' => 'Sidebar Top',
				'hook' => 'jetonomy_sidebar_before',
				'args' => 1,
			)
		);

		ob_start();
		$placement->render( 1 );
		$output = ob_get_clean();

		$this->assertSame( '', $output );
	}
}
