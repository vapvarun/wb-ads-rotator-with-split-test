<?php
/**
 * Credit the owner gives an advertiser shows under Balance on All
 * Advertisers at once (card 10578101055): the list, its sort and the
 * advertiser payload read the ledger, never the retired balance column.
 *
 * Before: sorting by balance ordered every row by the retired column (0 for
 * all), and to_array() (audit log, advertiser hooks) reported 0.00.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Admin\Advertisers_List_Table;
use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Core\Revenue_Ledger;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;

class Test_Advertisers_Balance_From_Ledger extends Pro_Test_Case {

	public function set_up(): void {
		parent::set_up();
		require_once WBAM_PRO_PATH . 'includes/Admin/class-advertisers-list-table.php';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'toplevel_page_wbam-advertisers' );
	}

	public function tear_down(): void {
		unset( $_GET['orderby'], $_GET['order'] );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	private function advertiser( string $company ): object {
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( (int) self::factory()->user->create() );
		Advertiser_Manager::get_instance()->update( $advertiser->id, array( 'company_name' => $company ) );
		return Advertiser_Manager::get_instance()->get( $advertiser->id );
	}

	/** @return array<string,string> Company => Balance column text. */
	private function balances(): array {
		$table = new Advertisers_List_Table();
		$table->prepare_items();
		$out = array();
		foreach ( $table->items as $item ) {
			$out[ $item->company_name ] = wp_strip_all_tags( $table->column_balance( $item ) );
		}
		return $out;
	}

	public function test_owner_credit_shows_under_balance_at_once(): void {
		$riverside = $this->advertiser( 'Riverside Bakery' );
		$other     = $this->advertiser( 'Other Shop' );

		// Admin > Advertisers > Adjust balance, "Payment received offline".
		Advertiser_Manager::get_instance()->adjust_balance( $riverside->id, 100, 'Payment received offline', Revenue_Ledger::SOURCE_OFFLINE_PAYMENT );

		$balances = $this->balances();
		$this->assertStringContainsString( '100.00', $balances['Riverside Bakery'] );
		$this->assertStringNotContainsString( '100.00', $balances['Other Shop'], 'Another advertiser\'s credit is not shown.' );
		$this->assertSame( 100.0, Credits_Bridge::get_balance( $riverside->id ) );
		$this->assertSame( 0.0, Credits_Bridge::get_balance( $other->id ) );
	}

	/**
	 * The retired column is no sort key in the model: get_advertisers()
	 * ignores orderby=balance. The list sorts by the ledger instead
	 * (Credits_Bridge::users_by_balance(), test-advertisers-balance-sort).
	 */
	public function test_retired_balance_column_is_not_a_model_sort_key(): void {
		$first  = $this->advertiser( 'First' );
		$second = $this->advertiser( 'Second' );
		Credits_Bridge::topup( $first->id, 500, 'Grant' );

		$by_balance = Advertiser_Manager::get_instance()->get_advertisers(
			array(
				'orderby' => 'balance',
				'order'   => 'ASC',
			)
		);
		$by_default = Advertiser_Manager::get_instance()->get_advertisers( array( 'order' => 'ASC' ) );

		$this->assertSame( wp_list_pluck( $by_default, 'id' ), wp_list_pluck( $by_balance, 'id' ) );
		$this->assertArrayHasKey( 'balance', ( new Advertisers_List_Table() )->get_sortable_columns() );
		unset( $second );
	}

	/** Audit entries and advertiser hooks carry the live balance and spend (plan B9). */
	public function test_to_array_reads_the_ledger(): void {
		$advertiser = $this->advertiser( 'Ledger Co' );
		Credits_Bridge::topup( $advertiser->id, 25, 'Grant' );
		Credits_Bridge::charge( $advertiser->id, 10, 777, 'Package', false, Revenue_Ledger::SOURCE_AD_PACKAGE );

		$data = $advertiser->to_array();
		$this->assertSame( 15.0, $data['balance'] );
		$this->assertSame( 10.0, $data['total_spent'] );
	}
}
