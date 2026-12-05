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
		$this->assertMatchesRegularExpression( '/\.wbam-list-bar__tools input\[type="search"\] \{[^}]*flex: 1 1 13em;/', $css );
		$this->assertMatchesRegularExpression( '/\.wbam-metric__main \{[^}]*flex-wrap: wrap;/', $css, 'The trend line wraps under the number in a narrow card.' );
	}

	public function test_listing_sections_use_the_plugin_text_size_and_the_bubble_has_padding(): void {
		$css = $this->css( WBAM_PRO_PATH . 'assets/css/classified.css' );
		$this->assertMatchesRegularExpression( '/\.wbam-reviews-section \{[^}]*font-size: var\(--wbam-font-size-md\);/', $css );
		$this->assertMatchesRegularExpression( '/\.wbam-buyer-conversation \.wbam-message-bubble \{[^}]*padding: var\(--wbam-space-2\) var\(--wbam-space-3\);/', $css );
		$this->assertMatchesRegularExpression( '/#wbam-report-form textarea \{[^}]*box-sizing: border-box;/', $css, 'Report details box: no overflow.' );
		$this->assertMatchesRegularExpression( '/\.wbam-report-link \{[^}]*white-space: nowrap;/', $css );
	}

	public function test_mounted_video_card_draws_its_icon(): void {
		$js = $this->css( WBAM_PRO_PATH . 'assets/js/portal.js' );
		$this->assertMatchesRegularExpression( '/videoCard\.content\.cloneNode\(true\)\);\s*\/\/[^\n]*\n\s*if \(window\.lucide && window\.lucide\.createIcons\)/', $js );
	}

	public function test_every_plugin_control_takes_the_page_font_from_one_rule(): void {
		$css = $this->css( WBAM_PATH . 'assets/css/components.css' );
		$this->assertMatchesRegularExpression( '/:where\(:is\(input, select, textarea, button\)\[class\*="wbam-"\], \[class\*="wbam-"\] :is\(input, select, textarea, button\)\) \{\s*font-family: inherit;/', $css );
		$this->assertDoesNotMatchRegularExpression( '/#wbam-report-form textarea \{[^}]*font-family/', $this->css( WBAM_PRO_PATH . 'assets/css/classified.css' ), 'No second per-component font rule.' );
	}

	public function test_table_cells_keep_only_row_dividers(): void {
		$css = $this->css( WBAM_PATH . 'assets/css/components.css' );
		$this->assertMatchesRegularExpression( '/\.wbam-table td \{[^}]*border-top: 0;\s*border-inline: 0;/', $css );
		$this->assertMatchesRegularExpression( '/\.wbam-list-bar__tools \{[^}]*flex: 1 1 auto;/', $css );
	}

	public function test_sort_is_the_same_select_as_the_filters(): void {
		foreach ( array( 'templates/classifieds/archive.php', 'templates/classifieds/taxonomy-category.php', 'templates/classifieds/taxonomy-location.php', 'includes/Modules/Classifieds/Shortcodes/class-browse-shortcode.php' ) as $file ) {
			$this->assertStringContainsString( 'id="wbam-sort" class="wbam-filter-select"', $this->css( WBAM_PRO_PATH . $file ), $file );
		}
		$this->assertStringContainsString( "'Browse more %s'", $this->css( WBAM_PRO_PATH . 'templates/portal/tabs/favorites.php' ) );
	}
}
