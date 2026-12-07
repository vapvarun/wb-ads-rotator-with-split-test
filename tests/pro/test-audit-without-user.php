<?php
/**
 * The audit log keeps the money trail when no one is logged in (QA, card
 * 10579111511): a scheduled job, a payment webhook or WP-CLI is written as
 * user 0 with where it came from, instead of being dropped.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Audit_Logger;

/**
 * @group pro
 */
class Test_Audit_Without_User extends Pro_Test_Case {

	private function row( int $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}wbam_audit_log WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public function test_an_action_with_no_user_is_logged_as_the_system(): void {
		wp_set_current_user( 0 );
		$id = Audit_Logger::get_instance()->log( 'campaign_deleted', 'campaign', 84, null, null, 'Order 84' );
		$this->assertIsInt( $id, 'Before: returned false and nothing was written.' );

		$row  = $this->row( (int) $id );
		$data = json_decode( (string) $row->new_value, true );
		$this->assertSame( 0, (int) $row->user_id );
		$this->assertSame( 'system', $data[ Audit_Logger::SOURCE_KEY ] );
		$this->assertSame( 'Order 84', $data[ Audit_Logger::ITEM_KEY ], 'The item name is kept for the trail.' );

		$table = new \WBAM_Pro\Admin\Audit_Log_List_Table();
		$this->assertSame( 'System', $table->column_user( $row ) );
	}

	public function test_a_logged_in_action_has_no_source(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$id   = Audit_Logger::get_instance()->log( 'campaign_deleted', 'campaign', 85, null, null, 'Order 85' );
		$data = json_decode( (string) $this->row( (int) $id )->new_value, true );
		$this->assertArrayNotHasKey( Audit_Logger::SOURCE_KEY, $data, 'Negative case: a person acted, no system source.' );
	}

	public function test_each_source_has_words(): void {
		$this->assertSame( 'System (scheduled job)', Audit_Logger::source_label( 'cron' ) );
		$this->assertSame( 'System (payment provider)', Audit_Logger::source_label( 'webhook' ) );
		$this->assertSame( 'System (command line)', Audit_Logger::source_label( 'cli' ) );
	}
}
