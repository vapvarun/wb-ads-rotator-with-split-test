<?php
/**
 * One "Show more details" button per list row: a table whose primary column
 * prints its own row actions does not get core's second toggle.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

class Test_Single_Row_Toggle extends \WP_UnitTestCase {

	public function test_primary_column_with_row_actions_gets_one_toggle(): void {
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		set_current_screen( 'edit-post' );
		$table = new class() extends \WP_List_Table {
			use \WBAM\Admin\Trait_Single_Row_Toggle;
			public function __construct() {
				parent::__construct( array( 'plural' => 'probes', 'singular' => 'probe' ) );
			}
			public function get_columns() {
				return array( 'name' => 'Name', 'other' => 'Other' );
			}
			protected function get_primary_column_name() {
				return 'name';
			}
			public function column_name( $item ) {
				return 'x' . $this->row_actions( array( 'edit' => '<a href="#">Edit</a>' ) );
			}
			public function column_other( $item ) {
				return 'y';
			}
		};
		$table->_column_headers = array( $table->get_columns(), array(), array(), 'name' );
		ob_start();
		$table->single_row( (object) array( 'id' => 1 ) );
		$html = (string) ob_get_clean();
		$this->assertSame( 1, substr_count( $html, 'toggle-row' ), 'One toggle, not two.' );
	}
}
