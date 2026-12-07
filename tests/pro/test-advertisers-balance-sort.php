<?php
/**
 * All Advertisers sorts by Balance from the ledger (card 10578497311):
 * correct across pages, both ways, inside the list's filter, with advertisers
 * that have no ledger rows counted as 0 and kept in a stable order.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Admin\Advertisers_List_Table;
use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;

class Test_Advertisers_Balance_Sort extends Pro_Test_Case {

	/** @var array<string, int> Company => balance (major units). */
	private array $balances = array();

	public function set_up(): void {
		parent::set_up();
		require_once WBAM_PRO_PATH . 'includes/Admin/class-advertisers-list-table.php';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'toplevel_page_wbam-advertisers' );
		update_user_option( get_current_user_id(), 'wbam_advertisers_per_page', 3 );

		// 7 funded (one spent down to 0, so it has rows but a zero total), 3 with no rows.
		$plan = array(
			'Funded 40' => 40,
			'Funded 70' => 70,
			'Funded 10' => 10,
			'Empty A'   => null,
			'Funded 90' => 90,
			'Funded 25' => 25,
			'Empty B'   => null,
			'Spent 0'   => 0,
			'Funded 55' => 55,
			'Empty C'   => null,
		);
		foreach ( $plan as $company => $balance ) {
			$adv = Advertiser_Manager::get_instance()->get_or_create( (int) self::factory()->user->create() );
			Advertiser_Manager::get_instance()->update( $adv->id, array( 'company_name' => $company ) );
			if ( null !== $balance ) {
				Credits_Bridge::topup( $adv->id, $balance + 5, 'Grant' );
				Credits_Bridge::adjust( $adv->id, -5, 'Debit' );
			}
			$this->balances[ $company ] = (int) $balance;
		}
	}

	public function tear_down(): void {
		unset( $_GET['orderby'], $_GET['order'], $_GET['paged'], $_GET['s'], $_REQUEST['paged'] );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/** @return array{0: string[], 1: int} Companies on every page in order, and the total. */
	private function walk( string $order, string $search = '' ): array {
		$_GET['orderby'] = 'balance';
		$_GET['order']   = $order;
		$_GET['s']       = $search;
		$seen            = array();
		$total           = 0;
		for ( $page = 1; $page <= 4; $page++ ) {
			$_GET['paged']     = (string) $page;
			$_REQUEST['paged'] = (string) $page; // get_pagenum() reads $_REQUEST.
			$table         = new Advertisers_List_Table();
			$table->prepare_items();
			$total = (int) $table->get_pagination_arg( 'total_items' );
			$this->assertLessThanOrEqual( 3, count( $table->items ) );
			foreach ( $table->items as $item ) {
				$seen[] = $item->company_name;
			}
		}
		return array( $seen, $total );
	}

	public function test_highest_first_across_pages_with_unfunded_last(): void {
		list( $seen, $total ) = $this->walk( 'desc' );

		$this->assertSame( 10, $total );
		$this->assertCount( 10, $seen, 'Every advertiser once across 4 pages of 3.' );
		$this->assertSame( array( 'Funded 90', 'Funded 70', 'Funded 55', 'Funded 40', 'Funded 25', 'Funded 10', 'Spent 0' ), array_slice( $seen, 0, 7 ) );
		// No rows: balance 0, newest first, after every ranked advertiser.
		$this->assertSame( array( 'Empty C', 'Empty B', 'Empty A' ), array_slice( $seen, 7 ) );
	}

	public function test_lowest_first_is_the_exact_reverse_of_the_ranked_part(): void {
		list( $seen ) = $this->walk( 'asc' );

		$this->assertCount( 10, $seen );
		$this->assertSame( array( 'Empty C', 'Empty B', 'Empty A' ), array_slice( $seen, 0, 3 ), 'Unfunded first going up, same stable order.' );
		$this->assertSame( array( 'Spent 0', 'Funded 10', 'Funded 25', 'Funded 40', 'Funded 55', 'Funded 70', 'Funded 90' ), array_slice( $seen, 3 ) );
	}

	public function test_sort_stays_inside_the_search(): void {
		list( $seen, $total ) = $this->walk( 'desc', 'Funded' );

		$this->assertSame( 6, $total );
		$this->assertSame( array( 'Funded 90', 'Funded 70', 'Funded 55', 'Funded 40', 'Funded 25', 'Funded 10' ), $seen );
	}
}
