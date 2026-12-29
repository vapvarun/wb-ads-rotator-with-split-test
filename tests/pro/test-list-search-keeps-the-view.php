<?php
/**
 * Searching or filtering a list stays on the tab and filters it was on.
 *
 * @package WBAM\Tests\Pro
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Admin\Advertisers_List_Table;
use WBAM_Pro\Core\Pro_Admin;
use WBAM_Pro\Modules\Advertisers\Topup_Requests;

/**
 * @group pro
 */
class Test_List_Search_Keeps_The_View extends Pro_Test_Case {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		$_GET = array();
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/** The GET form that holds the search box (the Audit Log has only filters). */
	private function search_form( string $page, callable $render, array $get ): string {
		$_GET = $get + array( 'page' => $page );
		set_current_screen( 'wbam-ad_page_' . $page );
		ob_start();
		$render();
		preg_match_all( '#<form method="get".*?</form>#s', (string) ob_get_clean(), $forms );
		$this->assertNotEmpty( $forms[0], $page );
		return $forms[0][0];
	}

	public function test_every_list_form_carries_its_tab_and_filters(): void {
		$admin = ( new \ReflectionClass( Pro_Admin::class ) )->newInstanceWithoutConstructor();
		foreach ( array(
			array( 'wbam-advertisers', 'render_advertisers_page', array( 'payment_requested' => '1', 's' => 'x' ) ),
			array( 'wbam-campaigns', 'render_campaigns_page', array( 'status' => 'paused', 'advertiser_id' => '7', 'pricing_model' => 'cpm', 'package_id' => '3', 'end_from' => '2026-12-01', 'end_to' => '2026-12-31', 's' => 'x' ) ),
			array( 'wbam-submissions', 'render_submissions_page', array( 'status' => 'approved', 'advertiser_id' => '7', 'package_id' => '3', 's' => 'x' ) ),
			array( 'wbam-transactions', 'render_transactions_page', array( 'entry_type' => 'refund', 's' => 'x' ) ),
			array( 'wbam-classifieds', 'render_classifieds_page', array( 'status' => 'pending', 's' => 'x' ) ),
			array( 'wbam-reviews', 'render_reviews_page', array( 'status' => 'pending', 's' => 'x' ) ),
			array( 'wbam-audit-log', 'render_audit_log_page', array( 'object_type' => 'campaign' ) ),
			array( 'wbam-classified-inquiries', 'render_inquiries_page', array( 'status' => 'unread', 's' => 'x' ) ),
		) as list( $page, $method, $get ) ) {
			$form = $this->search_form( $page, array( $admin, $method ), $get );
			unset( $get['s'] );
			foreach ( $get as $key => $value ) {
				$this->assertSame( 1, preg_match_all( '#<input type="hidden" name="' . $key . '" value="' . $value . '"#', $form ), "{$page} {$key}" );
			}
		}
	}

	public function test_a_value_from_the_address_is_escaped_and_an_array_is_ignored(): void {
		$_GET = array( 'status' => '"><script>', 'page_x' => array( 'a' ) );
		ob_start();
		\WBAM_Pro\Admin\List_Filters::carry( 'status', 'page_x', 'none' );
		$html = (string) ob_get_clean();
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertSame( 1, substr_count( $html, '<input' ) );
	}

	public function test_search_and_export_stay_inside_payment_requested(): void {
		foreach ( array( 'Acme One' => true, 'Acme Two' => false, 'Other' => true ) as $name => $asked ) {
			$row = \WBAM_Pro\Modules\Advertisers\Advertiser_Manager::get_instance()->get_or_create( self::factory()->user->create( array( 'display_name' => $name ) ) );
			if ( $asked ) {
				Topup_Requests::create( $row, 25 );
			}
		}
		$_GET = array( 'page' => 'wbam-advertisers', 'payment_requested' => '1', 's' => 'Acme' );
		set_current_screen( 'wbam-ad_page_wbam-advertisers' );
		$table = new Advertisers_List_Table();
		$table->prepare_items();
		$this->assertCount( 1, $table->items );
		$this->assertSame( 1, $table->get_pagination_arg( 'total_items' ) );
		ob_start();
		$table->views();
		$this->assertSame( 1, substr_count( (string) ob_get_clean(), 'class="current"' ), 'One tab is on.' );

		unset( $_GET['s'] );
		$handle = fopen( 'php://memory', 'r+' );
		Advertisers_List_Table::stream_csv( $handle );
		rewind( $handle );
		$csv = (string) stream_get_contents( $handle );
		$this->assertStringContainsString( 'Acme One', $csv );
		$this->assertStringContainsString( 'Other', $csv );
		$this->assertStringNotContainsString( 'Acme Two', $csv );
	}

	public function test_inquiries_of_one_listing_keep_it_on_every_tab(): void {
		$_GET = array( 'page' => 'wbam-classified-inquiries', 'classified_id' => '987654' );
		set_current_screen( 'wbam-ad_page_wbam-classified-inquiries' );
		$table = new \WBAM_Pro\Admin\Inquiries_List_Table();
		$table->prepare_items();
		ob_start();
		$table->views();
		$views = (string) ob_get_clean();
		$this->assertSame( 4, substr_count( $views, 'classified_id=987654' ) );
		$this->assertStringContainsString( '(0)', $views );
	}
}
