<?php
/**
 * Audit Log "Export CSV" downloads the filtered log.
 *
 * The button linked to `action=export`, which nothing handled: the click
 * reloaded the list and no file ever arrived.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Admin\Audit_Log_List_Table;
use WBAM_Pro\Core\Audit_Logger;

/**
 * @group pro
 * @group reports
 */
class Test_Audit_Log_Export extends Pro_Test_Case {

	public function tear_down(): void {
		unset( $_GET['object_type'], $_GET['start_date'], $_GET['end_date'] );
		parent::tear_down();
	}

	public function test_export_streams_the_filtered_log(): void {
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_audit_log" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- test isolation.

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator', 'display_name' => 'Owner Olga' ) ) );
		Audit_Logger::get_instance()->log( 'update', 'campaign', 12 );
		Audit_Logger::get_instance()->log( 'update', 'package', 3 );

		$_GET['object_type'] = 'campaign';

		$handle = fopen( 'php://memory', 'w+' );
		Audit_Log_List_Table::stream_csv( $handle );
		rewind( $handle );
		$lines = array();
		while ( false !== ( $line = fgetcsv( $handle, null, ',', '"', '\\' ) ) ) {
			$lines[] = $line;
		}
		fclose( $handle );

		$this->assertSame( array( 'Date', 'Done by', 'Action', 'Item', 'Item #', 'Details', 'IP address' ), $lines[0] );
		$this->assertCount( 2, $lines, 'Only the campaign entry matches the filter.' );
		$this->assertSame( 'Owner Olga', $lines[1][1] );
		$this->assertSame( 'Campaign #12 (deleted)', $lines[1][3], 'The Item cell reads as on the list: type and name, or the number marked deleted.' );
		$this->assertSame( '12', $lines[1][4] );
	}

	public function test_date_filter_reads_site_days(): void {
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_audit_log" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- test isolation.
		update_option( 'timezone_string', 'Asia/Kolkata' );
		update_option( 'gmt_offset', '' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		// 27 Sep 00:30 and 28 Sep 00:30 in Kolkata, stored in UTC.
		foreach ( array( 21 => '2026-09-26 19:00:00', 22 => '2026-09-27 19:00:00' ) as $object_id => $at ) {
			Audit_Logger::get_instance()->log( 'update', 'campaign', $object_id );
			$wpdb->update( $wpdb->prefix . 'wbam_audit_log', array( 'created_at' => $at ), array( 'object_id' => $object_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		}

		$_GET['start_date'] = '2026-09-27';
		$_GET['end_date']   = '2026-09-27';
		$filter             = new \ReflectionMethod( Audit_Log_List_Table::class, 'filter_args' );
		$logs = Audit_Logger::get_instance()->get_logs( $filter->invoke( null ) );

		$this->assertSame( array( 21 ), array_map( 'intval', wp_list_pluck( $logs, 'object_id' ) ), 'Only the entry made on 27 Sep, site time.' );
	}
}
