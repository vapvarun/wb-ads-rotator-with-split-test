<?php
/**
 * Admin moderation journey (card 10578838995): a flag decision keeps the
 * notes typed with it and is logged; the Audit Log covers decisions made
 * on other screens (matrix C6, C21).
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Audit_Logger;

class Test_Admin_Moderation_Journey extends Pro_Test_Case {

	private function last_log( string $action ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}wbam_audit_log WHERE action = %s ORDER BY id DESC LIMIT 1", $action ) );
	}

	public function test_audit_log_covers_link_partnership_and_review_decisions(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Audit_Logger::get_instance();

		do_action( 'wbam_link_created', 77, array( 'name' => 'Spring deal' ) );
		$this->assertNotNull( $this->last_log( 'link_created' ) );

		do_action( 'wbam_partnership_updated', (object) array( 'id' => 5, 'status' => 'accepted' ), (object) array( 'id' => 5, 'status' => 'pending' ) );
		$row = $this->last_log( 'partnership_accepted' );
		$this->assertNotNull( $row );
		$this->assertStringContainsString( 'to', \WBAM_Pro\Admin\Audit_Log_List_Table::details_text( $row ), 'The CSV details line says what changed.' );

		// Only the audit listener: the review emails need a real review row.
		remove_all_actions( 'wbam_review_status_updated' );
		$listen = new \ReflectionMethod( Audit_Logger::class, 'listen' );
		$listen->invoke( Audit_Logger::get_instance() );
		do_action( 'wbam_review_status_updated', 9, 'approved', null );
		$this->assertNotNull( $this->last_log( 'review_updated' ) );
	}

	public function test_resolving_a_report_keeps_the_typed_notes(): void {
		$src = (string) file_get_contents( WBAM_PRO_PATH . 'includes/Modules/Classifieds/class-report-admin.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$js  = (string) file_get_contents( WBAM_PRO_PATH . 'assets/js/report-admin.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertStringContainsString( "\$report->admin_notes = \$notes;", $src, 'The AJAX decision saves the notes typed with it.' );
		$this->assertStringContainsString( "admin_notes: $( '#admin_notes' )", $js, 'The button sends the notes box.' );
		$this->assertStringContainsString( "'report_resolved'", $src, 'The decision is logged.' );
	}
}
