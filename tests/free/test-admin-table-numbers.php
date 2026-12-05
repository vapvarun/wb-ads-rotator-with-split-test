<?php
/**
 * Admin lists (card 10578521932): money and counts are right-aligned, header
 * included, through one shared rule, and the page header spans the wrap even
 * beside WordPress's floated Screen Options tab.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

class Test_Admin_Table_Numbers extends \WP_UnitTestCase {

	private function css(): string {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/admin-family.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	public function test_numeric_columns_are_right_aligned_in_cells_and_headers(): void {
		$css = $this->css();
		$this->assertSame( 1, preg_match( '/((?:\.wbam-admin-table \.column-[a-z_]+,?\s*)+)\{\s*text-align:\s*end;/', $css, $m ), 'One shared rule right-aligns the numeric columns.' );
		foreach ( array( 'amount', 'ads_count', 'balance', 'budget', 'click_count', 'clicks', 'impressions', 'inquiries', 'price', 'spent', 'total_spent', 'variants', 'views' ) as $key ) {
			$this->assertStringContainsString( '.wbam-admin-table .column-' . $key, $m[1], $key );
			$this->assertStringContainsString( '.wbam-admin-table th.column-' . $key . ' a', $css, "Sortable {$key} header label moves to the end." );
		}
		// Text columns stay at the start.
		$this->assertStringNotContainsString( '.wbam-admin-table .column-name', $m[1] );
	}

	public function test_page_header_clears_the_screen_options_float(): void {
		$this->assertMatchesRegularExpression( '/\.wbam-page-header \{[^}]*clear:\s*both/', $this->css() );
	}
}
