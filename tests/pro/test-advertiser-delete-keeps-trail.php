<?php
/**
 * Deleting an advertiser keeps all data for the money trail (card
 * 10579127496, owner rule): the account row and role go; its orders, ads,
 * submissions, holds and ledger stay; its ads stop serving; Revenue and
 * receipts still name it. The owner is warned first with what is running
 * and held. The 4.3.31 upgrade drops the cascade keys that purged orders.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Audit_Logger;
use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Core\Installer;
use WBAM_Pro\Core\Revenue_Ledger;
use WBAM_Pro\Core\Revenue_Query;
use WBAM_Pro\Modules\Advertisers\Advertiser_Documents;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;
use WBAM_Pro\Modules\Campaigns\Campaign_Manager;

/**
 * @group pro
 */
class Test_Advertiser_Delete_Keeps_Trail extends Pro_Test_Case {

	private int $user;
	private int $admin;
	private object $advertiser;
	private int $package_id;

	public function set_up(): void {
		parent::set_up();
		$this->snapshot_options( array( 'wbam_credits_payment_method', 'wbcom_credits_gateway_settings_wbam-pro', 'wbam_credit_price_cents' ) );
		global $wpdb;
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}wbam_revenue" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		update_option( 'wbam_credit_price_cents', 100 );
		update_option( 'wbcom_credits_gateway_settings_wbam-pro', array( 'stripe' => array( 'enabled' => 1, 'mode' => 'test', 'secret_key_test' => 'sk_test_placeholder' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		add_filter( 'wbcom_credits_active_slug', array( $this, 'slug' ) );
		add_filter( 'pre_wp_mail', '__return_true' );
		wp_cache_flush();

		$this->admin      = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $this->user );
		Advertiser_Manager::get_instance()->update( (int) $this->advertiser->id, array( 'company_name' => 'Trail Co' ) );
		Advertiser_Manager::get_instance()->update_status( (int) $this->advertiser->id, 'active' );
		$this->advertiser = Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id );

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'wbam_packages',
			array(
				'name'              => 'Trail flat',
				'pricing_model'     => 'flat',
				'status'            => 'active',
				'requires_approval' => 1,
				'duration_days'     => 30,
				'max_ads'           => 3,
				'price'             => 25.00,
				'created_at'        => current_time( 'mysql' ),
			)
		);
		$this->package_id = (int) $wpdb->insert_id;
	}

	public function tear_down(): void {
		remove_filter( 'wbcom_credits_active_slug', array( $this, 'slug' ) );
		remove_filter( 'pre_wp_mail', '__return_true' );
		parent::tear_down();
	}

	public function slug(): string {
		return Credits_Bridge::SLUG;
	}

	/** A live, paid order with one approved ad. */
	private function running_order(): object {
		\Wbcom\Credits\Credits::topup( 'wbam-pro', $this->user, 5000, 'seed' );
		self::flush_credits_balance_cache();
		wp_set_current_user( $this->user );
		$submission = Ad_Submission_Manager::get_instance()->submit_ad(
			$this->advertiser->id,
			array(
				'title'     => 'Trail ad',
				'ad_type'   => 'image',
				'image_url' => self::own_image_url( (int) $this->advertiser->id ),
				'link_url'  => 'https://example.com',
			),
			$this->package_id
		);
		$this->assertNotWPError( $submission );
		wp_set_current_user( $this->admin );
		$this->assertTrue( Ad_Submission_Manager::get_instance()->approve( (int) $submission->id ) );
		return Ad_Submission_Manager::get_instance()->get( (int) $submission->id );
	}

	/** Fresh installs carry no cascade from the advertiser row. */
	public function test_no_advertiser_cascade_on_install(): void {
		$this->assertSame( array(), Installer::remaining_advertiser_cascades() );
	}

	/** The warning names what is running and what is held, before anything changes. */
	public function test_warning_says_what_is_running_and_held(): void {
		$this->running_order();
		$summary = Advertiser_Manager::get_instance()->running_summary( $this->advertiser );
		$this->assertSame( 1, $summary['orders'] );
		$this->assertSame( 1, $summary['ads'] );
		$this->assertGreaterThan( 0.0, $summary['held'] + $summary['balance'] );

		$lines = implode( ' ', Advertiser_Manager::get_instance()->stop_warning_lines( $this->advertiser ) );
		$this->assertStringContainsString( '1 order', $lines );
		$this->assertStringContainsString( '1 live ad', $lines );
		$this->assertStringContainsString( 'nothing is refunded', $lines );

		// Negative: an empty account says nothing is running.
		$empty = Advertiser_Manager::get_instance()->get_or_create( (int) self::factory()->user->create() );
		$this->assertStringContainsString( 'Nothing is running.', implode( ' ', Advertiser_Manager::get_instance()->stop_warning_lines( $empty ) ) );
	}

	/** Delete removes the account only; every record stays and the ads stop. */
	public function test_delete_keeps_every_record_and_stops_the_ads(): void {
		$submission = $this->running_order();
		$ad_id      = (int) $submission->ad_id;
		$order_id   = (int) $submission->campaign_id;
		$id         = (int) $this->advertiser->id;
		$this->assertTrue( apply_filters( 'wbam_should_display_ad', true, $ad_id ), 'Serves before.' );
		$ledger_before = (int) Credits_Bridge::query_ledger(
			array(
				'user_id'    => $this->user,
				'count_only' => true,
			)
		);

		// Old code refused (wbam_advertiser_kept): the account stayed.
		$this->assertTrue( Advertiser_Manager::get_instance()->delete( $id ) );
		$this->assertNull( Advertiser_Manager::get_instance()->get( $id ), 'The account is gone.' );

		// Every record stays.
		$order = Campaign_Manager::get_instance()->get( $order_id );
		$this->assertNotNull( $order, 'The order stays.' );
		$this->assertSame( 'paused', $order->status, 'A running order pauses; its hold stays.' );
		$this->assertNotNull( Ad_Submission_Manager::get_instance()->get( (int) $submission->id ), 'The submission stays.' );
		$this->assertNotNull( get_post( $ad_id ), 'The ad stays.' );
		$this->assertNotEmpty( Revenue_Ledger::charges_by_item( $id, 'campaign', array( $order_id ) ), 'Its revenue rows stay.' );
		$this->assertSame(
			$ledger_before,
			(int) Credits_Bridge::query_ledger(
				array(
					'user_id'    => $this->user,
					'count_only' => true,
				)
			),
			'Nothing settled: no new ledger row.'
		);

		// Its ads stop serving, even switched back on by hand.
		$this->assertSame( '0', get_post_meta( $ad_id, '_wbam_enabled', true ) );
		$this->assertSame( '1', get_post_meta( $ad_id, Advertiser_Manager::DELETED_OWNER_META, true ) );
		update_post_meta( $ad_id, '_wbam_enabled', '1' );
		$this->assertFalse( apply_filters( 'wbam_should_display_ad', true, $ad_id ) );

		// Revenue and receipts still name it.
		$today = gmdate( 'Y-m-d' );
		foreach ( Revenue_Query::recent( $today, $today ) as $row ) {
			$this->assertSame( 'Trail Co (deleted)', $row['advertiser'] );
		}
		$entries = Credits_Bridge::get_ledger( $id, 1, 0 );
		if ( $entries ) {
			$this->assertNotSame( '', Advertiser_Documents::receipt_data( $entries[0] )['buyer']['name'] );
		}
	}

	/** A suspended advertiser's ads never serve; an active one's do. */
	public function test_suspended_advertiser_ads_never_serve(): void {
		$ad_id = (int) $this->running_order()->ad_id;
		Advertiser_Manager::get_instance()->update_status( (int) $this->advertiser->id, 'suspended' );
		update_post_meta( $ad_id, '_wbam_enabled', '1' );
		// A fresh manager, so the per-request serving map starts empty.
		$fresh = ( new \ReflectionClass( Advertiser_Manager::class ) )->newInstanceWithoutConstructor();
		$this->assertFalse( $fresh->hide_ads_of_stopped_advertisers( true, $ad_id ) );

		// Negative: an ad with no advertiser is untouched.
		$house = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad' ) );
		$this->assertTrue( $fresh->hide_ads_of_stopped_advertisers( true, $house ) );

		// Negative: an ad naming an advertiser row that never existed (an import, a fixture) is not taken for a deleted one.
		update_post_meta( $house, '_wbam_advertiser_id', 99999999 );
		$this->assertTrue( $fresh->hide_ads_of_stopped_advertisers( true, $house ) );
	}

	/** Deleting the WordPress user never deletes its ads or listings. */
	public function test_user_delete_keeps_ad_posts(): void {
		$types = apply_filters( 'post_types_to_delete_with_user', array( 'post', 'wbam-ad', 'wbam-classified' ), $this->user );
		$this->assertSame( array( 'post' ), $types );
	}

	/** Owner notes live in the audit log and survive its cleanup, like the deleted account's name. */
	public function test_notes_and_deleted_name_survive_log_cleanup(): void {
		global $wpdb;
		Audit_Logger::get_instance()->log( 'advertiser_note', 'advertiser', (int) $this->advertiser->id, null, array( 'note' => 'Paid by cheque' ) );
		Audit_Logger::get_instance()->log( 'ad_created', 'ad', 1 );
		$wpdb->query( "UPDATE {$wpdb->prefix}wbam_audit_log SET created_at = '2000-01-01 00:00:00'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		Audit_Logger::get_instance()->cleanup( 90 );
		$left = $wpdb->get_col( "SELECT action FROM {$wpdb->prefix}wbam_audit_log" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertContains( 'advertiser_note', $left );
		$this->assertNotContains( 'ad_created', $left, 'Other old rows still go.' );
	}

	/** The list's quick Approve and Delete go through the one form each: billing mode, and the warning. */
	public function test_list_row_approve_and_delete_use_the_page_forms(): void {
		require_once WBAM_PRO_PATH . 'includes/Admin/class-advertisers-list-table.php';
		set_current_screen( 'dashboard' );
		wp_set_current_user( $this->admin );
		$pending = Advertiser_Manager::get_instance()->get_or_create( (int) self::factory()->user->create() );
		Advertiser_Manager::get_instance()->update_status( (int) $pending->id, 'pending' );
		$pending = Advertiser_Manager::get_instance()->get( (int) $pending->id );

		$row = ( new \WBAM_Pro\Admin\Advertisers_List_Table() )->column_advertiser( $pending );
		// Old code: a one-click GET approve with no billing choice.
		$this->assertStringNotContainsString( 'action=approve', $row );
		$this->assertStringContainsString( 'action=view&#038;advertiser_id=' . (int) $pending->id . '#wbam-approve-billing', $row );
		$this->assertStringContainsString( 'action=stop_confirm', $row );
		$this->assertStringNotContainsString( 'wbam_advertiser_delete_', $row );

		// The page's form carries the billing control the anchor lands on.
		$admin   = ( new \ReflectionClass( \WBAM_Pro\Core\Pro_Admin::class ) )->newInstanceWithoutConstructor();
		$actions = ( new \ReflectionMethod( $admin, 'advertiser_review_actions' ) )->invoke( $admin, $pending );
		$this->assertStringContainsString( 'id="wbam-approve-billing"', $actions );
		$this->assertStringContainsString( 'value="managed"', $actions );
	}
}
