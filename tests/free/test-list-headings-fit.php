<?php
/**
 * List headings are whole at 1280px: a sortable heading is padded once, on
 * its link, never on the cell as well.
 *
 * @package WBAM\Tests\Free
 */

namespace WBAM\Tests\Free;

/**
 * @group free
 */
class Test_List_Headings_Fit extends \WP_UnitTestCase {

	public function test_a_sortable_heading_is_padded_once(): void {
		$css = (string) preg_replace( '/\s+/', '', (string) file_get_contents( WBAM_PATH . 'assets/css/admin-family.css' ) );
		$one = '.wp-list-table.wbam-admin-tableth.sortable,.wp-list-table.wbam-admin-tableth.sorted{padding-inline:0;}';
		$this->assertStringContainsString( $one, $css );
		$this->assertGreaterThan( strpos( $css, 'td{padding-inline:var(--wbam-space-3);}' ), strpos( $css, $one ), 'It must come after the cell padding it undoes.' );
	}
}
