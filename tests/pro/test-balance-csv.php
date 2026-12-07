<?php
/**
 * Balance Download CSV (card 10578491753): the file holds the rows the page
 * shows for the same filter, search and sort, read through the SDK API only,
 * with a UTF-8 byte order mark; another advertiser's rows never appear; the
 * download needs its nonce.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Advertisers\Advertiser_Shortcodes;

class Test_Balance_Csv extends Pro_Test_Case {

	private object $advertiser;
	private object $other;

	public function set_up(): void {
		parent::set_up();
		$this->advertiser = $this->make_advertiser();
		$this->other      = $this->make_advertiser();
		wp_set_current_user( (int) $this->advertiser->user_id );
	}

	public function tear_down(): void {
		unset( $_GET['_wpnonce'], $_REQUEST['_wpnonce'] );
		parent::tear_down();
	}

	private function make_advertiser(): object {
		$user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );
		Advertiser_Manager::get_instance()->update_status( (int) $advertiser->id, 'active' );
		return Advertiser_Manager::get_instance()->get( (int) $advertiser->id );
	}

	private function csv( array $args ): string {
		$out = fopen( 'php://memory', 'w+' );
		Advertiser_Shortcodes::stream_balance_csv( (int) $this->advertiser->id, Advertiser_Shortcodes::balance_history_view( $args ), $out );
		rewind( $out );
		$csv = (string) stream_get_contents( $out );
		fclose( $out );
		return $csv;
	}

	public function test_csv_holds_the_filtered_rows_of_this_advertiser_only(): void {
		Credits_Bridge::topup( $this->advertiser->id, 10, 'Bank transfer WBAM-ALPHA' );
		Credits_Bridge::topup( $this->advertiser->id, 20, 'Bank transfer WBAM-BETA' );
		Credits_Bridge::topup( $this->other->id, 30, 'Bank transfer WBAM-ALPHA-OTHER' );

		$csv = $this->csv( array() );
		$this->assertStringStartsWith( "\xEF\xBB\xBF", $csv, 'UTF-8 byte order mark first.' );
		$lines = array_values( array_filter( explode( "\n", substr( $csv, 3 ) ) ) );
		$this->assertCount( 3, $lines, 'Header plus this advertiser\'s 2 rows.' );
		$this->assertStringContainsString( 'Funds added: Bank transfer WBAM-BETA', $lines[1], 'Newest first, in the page\'s words.' );
		$this->assertStringNotContainsString( 'OTHER', $csv, 'Another advertiser\'s rows never export.' );

		$csv = $this->csv( array( 'history_search' => 'ALPHA' ) );
		$this->assertStringContainsString( 'WBAM-ALPHA', $csv );
		$this->assertStringNotContainsString( 'WBAM-BETA', $csv, 'The search narrows the file as it narrows the page.' );

		$csv = $this->csv( array( 'history_sort' => 'oldest' ) );
		$this->assertLessThan( strpos( $csv, 'WBAM-BETA' ), strpos( $csv, 'WBAM-ALPHA' ), 'Oldest first when the page is.' );

		$this->assertSame( 1, substr_count( $this->csv( array( 'history' => 'paid' ) ), "\n" ), 'A filter with no rows is the header only.' );
	}

	public function test_download_link_carries_the_view_and_needs_its_nonce(): void {
		$url = Advertiser_Shortcodes::balance_export_url( Advertiser_Shortcodes::balance_history_view( array( 'history' => 'added', 'history_search' => 'a b' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		wp_parse_str( (string) wp_parse_url( html_entity_decode( $url ), PHP_URL_QUERY ), $args );
		$this->assertSame( 'wbam_portal_export_balance', $args['action'] );
		$this->assertSame( 'added', $args['history'] );
		$this->assertSame( 'a b', $args['history_search'] );
		$this->assertArrayHasKey( '_wpnonce', $args );

		$_GET['_wpnonce']     = 'not-a-nonce';
		$_REQUEST['_wpnonce'] = 'not-a-nonce';
		$this->expectException( \WPDieException::class );
		( new Advertiser_Shortcodes() )->handle_balance_export();
	}
}
