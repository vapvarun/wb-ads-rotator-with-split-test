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

	public function test_a_deleted_ad_keeps_its_name_in_the_log(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Audit_Logger::get_instance();
		$listen = new \ReflectionMethod( Audit_Logger::class, 'listen' );
		$listen->invoke( Audit_Logger::get_instance() );

		$ad = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_title' => 'Spring banner' ) );
		wp_delete_post( $ad, true );

		$row = $this->last_log( 'ad_deleted' );
		$this->assertNotNull( $row, 'Deleting an ad (My Ads, wp-admin, cleanup) writes an audit row.' );
		$this->assertSame( 'Ad Spring banner (deleted)', \WBAM_Pro\Admin\Audit_Log_List_Table::item_text( $row ), 'The row keeps the name it had, marked deleted.' );
		$this->assertSame( array(), \WBAM_Pro\Admin\Audit_Log_List_Table::change_rows( $row->old_value, $row->new_value, 'ad' ), 'The saved name is not shown as a changed field.' );
	}

	public function test_a_row_with_no_lookup_uses_the_name_saved_with_it(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Audit_Logger::get_instance()->log( 'keyword_saved', 'keyword', 987654, null, null, 'running shoes' );
		$row = $this->last_log( 'keyword_saved' );
		$this->assertStringContainsString( 'running shoes', \WBAM_Pro\Admin\Audit_Log_List_Table::item_text( $row ), 'Not a bare "Keyword #987654".' );
	}

	public function test_campaign_badge_keeps_the_campaign_word_the_tabs_use(): void {
		$src = (string) file_get_contents( WBAM_PRO_PATH . 'includes/Admin/class-campaigns-list-table.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertStringNotContainsString( "'label' => Status_Labels::get_label( 'ad_submission'", $src, 'The badge is the campaign status; the ad review is a note.' );
		$this->assertStringContainsString( "Ad review: %s", $src );
	}

	public function test_audit_values_read_as_words_and_unchanged_saves_are_not_logged(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$logger = Audit_Logger::get_instance();

		$this->assertFalse( $logger->log( 'campaign_updated', 'campaign', 5, array( 'budget' => 10, 'status' => 'pending' ), array( 'budget' => 10, 'status' => 'pending' ) ), 'A save that changed nothing writes no row.' );

		$logger->log( 'campaign_updated', 'campaign', 5, array( 'budget' => 10, 'status' => 'pending' ), array( 'budget' => 25, 'status' => 'pending', 'submitted_at' => '2026-12-05 21:45:49', 'impressions_limit' => 5000, 'listing_type' => 'standard' ) );
		$text = \WBAM_Pro\Admin\Audit_Log_List_Table::details_text( $this->last_log( 'campaign_updated' ) );
		$this->assertStringNotContainsString( 'Status', $text, 'An unchanged field is not listed as a change.' );
		$this->assertStringNotContainsString( '2026-12-05 21:45:49', $text, 'Dates read in words.' );
		$this->assertStringContainsString( '5,000', $text );
		$this->assertStringContainsString( 'Listing type: Standard', $text );
	}

	public function test_resolving_a_report_keeps_the_typed_notes(): void {
		$src = (string) file_get_contents( WBAM_PRO_PATH . 'includes/Modules/Classifieds/class-report-admin.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$js  = (string) file_get_contents( WBAM_PRO_PATH . 'assets/js/report-admin.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertStringContainsString( "\$report->admin_notes = \$notes;", $src, 'The AJAX decision saves the notes typed with it.' );
		$this->assertStringContainsString( "admin_notes: $( '#admin_notes' )", $js, 'The button sends the notes box.' );
		$this->assertStringContainsString( "'report_resolved'", $src, 'The decision is logged.' );
	}
}
