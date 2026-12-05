<?php
/**
 * Theme journey (card 10578926921): the plugin on BuddyX and TT5. The
 * dashboard shell follows its own width, the Advertise page names shapes
 * from Free's one shape list, the dashboard tab says "My ads", and the
 * CSS fixes that keep plugin screens in the plugin's own size and box.
 *
 * @package WB_Ad_Manager
 */

class Test_Theme_Fit_Journey extends WP_UnitTestCase {

	private function css( string $file ): string {
		return (string) file_get_contents( $file );
	}

	public function test_advertise_page_puts_970x250_under_billboard_like_the_wizard(): void {
		$page   = ( new ReflectionClass( \WBAM_Pro\Modules\Advertisers\Advertise_Page_Shortcode::class ) )->newInstanceWithoutConstructor();
		$method = new ReflectionMethod( $page, 'shapes' );
		$groups = $method->invoke(
			$page,
			array(
				'before_content' => array(
					'name'             => 'Before content',
					'accepted_formats' => array( 'billboard', 'leaderboard' ),
				),
			)
		);
		$by_key = array_column( $groups, null, 'key' );

		$this->assertSame( \WBAM\Core\Placement_Format_Map::shape_labels()['billboard'], $by_key['billboard']['label'] );
		$this->assertContains( '970×250', $by_key['billboard']['sizes'] );
		$this->assertNotContains( '970×250', $by_key['banner']['sizes'], 'Not under Banner while the wizard calls it Billboard.' );
	}

	public function test_dashboard_tab_says_my_ads_in_sentence_case(): void {
		$shortcodes = ( new ReflectionClass( \WBAM_Pro\Modules\Advertisers\Advertiser_Shortcodes::class ) )->newInstanceWithoutConstructor();
		$this->assertSame( 'My ads', ( new ReflectionMethod( $shortcodes, 'get_tab_label' ) )->invoke( $shortcodes, 'ads' ) );
	}

	public function test_dashboard_shell_follows_its_own_width_not_the_screen(): void {
		$this->assertStringContainsString( 'container: wbam-portal / inline-size', $this->css( WBAM_PRO_PATH . 'assets/css/portal.css' ) );
		$shell = $this->css( WBAM_PRO_PATH . 'assets/css/dashboard/shell.css' );
		$this->assertGreaterThanOrEqual( 2, substr_count( $shell, '@container wbam-portal (max-width: 991px)' ), 'Menu above the content once a theme sidebar narrows the dashboard.' );
		$this->assertStringNotContainsString( '@media (max-width: 992px)', $shell );
	}

	public function test_stacked_table_drops_theme_cell_borders_and_search_fits_its_placeholder(): void {
		$css = $this->css( WBAM_PATH . 'assets/css/components.css' );
		$this->assertMatchesRegularExpression( '/\.wbam-table--stack td \{\s*padding: 2px 0;\s*border: 0;/', $css );
		$this->assertMatchesRegularExpression( '/\.wbam-list-bar__tools input\[type="search"\] \{[^}]*flex: 1 1 16em;/', $css );
		$this->assertMatchesRegularExpression( '/\.wbam-metric__main \{[^}]*flex-wrap: wrap;/', $css, 'The trend line wraps under the number in a narrow card.' );
	}

	public function test_listing_sections_use_the_plugin_text_size_and_the_bubble_has_padding(): void {
		$css = $this->css( WBAM_PRO_PATH . 'assets/css/classified.css' );
		$this->assertMatchesRegularExpression( '/\.wbam-reviews-section \{[^}]*font-size: var\(--wbam-font-size-md\);/', $css );
		$this->assertMatchesRegularExpression( '/\.wbam-buyer-conversation \.wbam-message-bubble \{[^}]*padding: var\(--wbam-space-2\) var\(--wbam-space-3\);/', $css );
		$this->assertMatchesRegularExpression( '/#wbam-report-form textarea \{[^}]*box-sizing: border-box;[^}]*font-family: inherit;/', $css, 'Report details box: no overflow, no monospace.' );
		$this->assertMatchesRegularExpression( '/\.wbam-report-link \{[^}]*white-space: nowrap;/', $css );
	}

	public function test_mounted_video_card_draws_its_icon(): void {
		$js = $this->css( WBAM_PRO_PATH . 'assets/js/portal.js' );
		$this->assertMatchesRegularExpression( '/videoCard\.content\.cloneNode\(true\)\);\s*\/\/[^\n]*\n\s*if \(window\.lucide && window\.lucide\.createIcons\)/', $js );
	}
}
