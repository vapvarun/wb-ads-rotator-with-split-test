<?php
/**
 * Packages list (card 10578521932, group E): the Active/Inactive view is
 * filtered in SQL and paged, not loaded first and filtered in PHP. The
 * old screen loaded the first 50 rows of every status and dropped the
 * wrong ones, so an inactive package sitting past row 50 vanished from
 * the Inactive view while its count said it was there. The Duration
 * column is gone (Price already says "/ 7 days").
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Pro_Admin;
use WBAM_Pro\Modules\Packages\Package_Manager;

class Test_Packages_List_Status_In_Query extends Pro_Test_Case {

	public function set_up(): void {
		parent::set_up();
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_packages" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		unset( $_GET['status'], $_GET['paged'] );
		parent::tear_down();
	}

	private function render_list(): string {
		ob_start();
		( new Pro_Admin() )->render_packages_page();
		return (string) ob_get_clean();
	}

	private function make( string $name, string $status, int $sort ): void {
		$result = Package_Manager::get_instance()->create(
			array(
				'name'          => $name,
				'price'         => 10,
				'duration_days' => 7,
				'status'        => $status,
				'sort_order'    => $sort,
			)
		);
		$this->assertNotWPError( $result );
	}

	public function test_inactive_view_lists_an_inactive_package_past_the_first_fifty_rows(): void {
		for ( $i = 1; $i <= 55; $i++ ) {
			$this->make( "Active pkg {$i}", 'active', $i );
		}
		$this->make( 'Hidden inactive pkg', 'inactive', 99 );

		$_GET['status'] = 'inactive';
		$html           = $this->render_list();

		$this->assertStringContainsString( 'Hidden inactive pkg', $html, 'The Inactive view must show every inactive package, wherever it sorts.' );
		$this->assertStringNotContainsString( 'Active pkg 1<', $html, 'The Inactive view must not list active packages.' );
	}

	public function test_all_view_is_paged_at_fifty_with_a_pager(): void {
		for ( $i = 1; $i <= 55; $i++ ) {
			$this->make( "Pkg {$i}", 'active', $i );
		}

		$html = $this->render_list();
		$this->assertSame( 50, substr_count( $html, 'class="toggle-row"' ), 'Page 1 holds 50 rows.' );
		$this->assertStringContainsString( 'tablenav-pages', $html );

		$_GET['paged'] = 2;
		$html          = $this->render_list();
		$this->assertSame( 5, substr_count( $html, 'class="toggle-row"' ), 'Page 2 holds the other 5.' );
		$this->assertStringContainsString( 'Pkg 55<', $html );
	}

	public function test_list_has_no_duration_column_and_collapses_on_the_primary_column(): void {
		$this->make( 'Weekly', 'active', 1 );

		$html = $this->render_list();
		$this->assertStringNotContainsString( 'column-duration', $html );
		$this->assertStringContainsString( 'column-name column-primary has-row-actions', $html );
		$this->assertStringContainsString( 'data-colname="Price"', $html );
	}
}
