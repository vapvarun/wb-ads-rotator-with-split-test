<?php
/**
 * Card 10578380212: funds requests on manual-payment sites, and the package
 * held at submit (owner decision 10) instead of charged at approval.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Core\Revenue_Ledger;
use WBAM_Pro\Core\Revenue_Query;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Advertisers\Topup_Requests;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;

class Test_Manual_Topup_Requests extends Pro_Test_Case {

	private int $user;
	private object $advertiser;
	private int $package_id;

	public function set_up(): void {
		parent::set_up();
		$this->snapshot_options( array( 'wbam_credits_payment_method' ) );

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}wbam_revenue" );
		$wpdb->delete( $wpdb->usermeta, array( 'meta_key' => Topup_Requests::META_KEY ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
		wp_cache_flush();

		$this->user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->advertiser = $this->make_advertiser( $this->user );

		// The money paths below COMMIT, so this package outlives the rollback.
		// Left alone it piled up across runs (164 rows) and pushed other
		// tests' packages past get_active_packages()'s 50-row page.
		$wpdb->delete( $wpdb->prefix . 'wbam_packages', array( 'name' => 'Topup Flat' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			$wpdb->prefix . 'wbam_packages',
			array(
				'name'              => 'Topup Flat',
				'price'             => 49.00,
				'pricing_model'     => 'flat',
				'status'            => 'active',
				'requires_approval' => 1,
				'created_at'        => current_time( 'mysql' ),
			)
		);
		$this->package_id = (int) $wpdb->insert_id;
	}

	public function tear_down(): void {
		global $wpdb;
		$wpdb->delete( $wpdb->usermeta, array( 'meta_key' => Topup_Requests::META_KEY ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
		parent::tear_down();
	}

	private function make_advertiser( int $user ): object {
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );
		Advertiser_Manager::get_instance()->update_status( (int) $advertiser->id, 'active' );
		return Advertiser_Manager::get_instance()->get( (int) $advertiser->id );
	}

	private function fund( int $minor ): void {
		\Wbcom\Credits\Credits::topup( 'wbam-pro', $this->user, $minor, 'seed' );
		self::flush_credits_balance_cache();
	}

	private function balance(): int {
		self::flush_credits_balance_cache();
		return (int) \Wbcom\Credits\Credits::get_balance( 'wbam-pro', $this->user );
	}

	private function submit( string $title = 'Topup ad' ) {
		return Ad_Submission_Manager::get_instance()->submit_ad(
			$this->advertiser->id,
			array(
				'title'     => $title,
				'ad_type'   => 'image',
				'image_url' => self::own_image_url( (int) $this->advertiser->id ),
				'link_url'  => 'https://example.com',
			),
			$this->package_id
		);
	}

	/** @return string[] Ledger notes for this advertiser, oldest first. */
	private function notes(): array {
		global $wpdb;
		$table = \Wbcom\Credits\Ledger::table_name( Credits_Bridge::PREFIX );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_col( $wpdb->prepare( "SELECT note FROM {$table} WHERE user_id = %d ORDER BY id ASC", $this->user ) );
	}

	private function assert_reconciles(): void {
		$this->assertSame( array(), Revenue_Query::billing_mismatches(), 'Revenue rows equal ledger rows per advertiser.' );
	}

	public function test_request_is_stored_replaced_and_referenced(): void {
		$first = Topup_Requests::create( $this->advertiser, 98.00 );
		$this->assertMatchesRegularExpression( '/^WBAM-' . (int) $this->advertiser->id . '-[A-HJ-NP-Z2-9]{4}$/', $first['reference'] );
		$this->assertSame( 9800, $first['amount'] );

		$second = Topup_Requests::create( $this->advertiser, 120.00 );
		$stored = Topup_Requests::get( $this->user );
		$this->assertSame( $second['reference'], $stored['reference'], 'One open request: the new one replaces the old.' );
		$this->assertSame( $first['reference'], $stored['replaced']['reference'], 'A short note of the replaced one is kept.' );
		$this->assertSame( 1, Topup_Requests::count_open() );
		$this->assertCount( 1, get_user_meta( $this->user, Topup_Requests::META_KEY ) );
	}

	public function test_owner_list_pages_and_counts_in_one_user_query(): void {
		for ( $i = 0; $i < 23; $i++ ) {
			$user = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
			Topup_Requests::create( $this->make_advertiser( $user ), 10 + $i );
		}

		global $wpdb;
		$before = $wpdb->num_queries;
		$page1  = Topup_Requests::query( 1, 20 );
		$used   = $wpdb->num_queries - $before;

		$this->assertSame( 23, $page1['total'] );
		$this->assertCount( 20, $page1['user_ids'] );
		$this->assertCount( 3, Topup_Requests::query( 2, 20 )['user_ids'] );
		$this->assertSame( 23, Topup_Requests::count_open(), 'The Advertisers list filter count.' );
		$this->assertLessThanOrEqual( 2, $used, 'One paged query plus its FOUND_ROWS count, never one per advertiser.' );
	}

	public function test_mark_paid_credits_once_under_a_double_call(): void {
		$request = Topup_Requests::create( $this->advertiser, 98.00 );
		$before  = $this->balance();

		$first  = Topup_Requests::mark_paid( $this->user, $request['reference'], 98.00 );
		$second = Topup_Requests::mark_paid( $this->user, $request['reference'], 98.00 );

		$this->assertNotWPError( $first );
		$this->assertWPError( $second );
		$this->assertSame( 'wbam_topup_gone', $second->get_error_code() );
		$this->assertSame( $before + 9800, $this->balance(), 'Credited once.' );
		$this->assertNull( Topup_Requests::get( $this->user ), 'Request cleared.' );
		$this->assertContains( 'Bank transfer ' . $request['reference'], $this->notes() );

		$by_source = wp_list_pluck( Revenue_Query::by_source( null, null, (int) $this->advertiser->id ), 'net', 'source' );
		$this->assertEquals( 98.0, (float) ( $by_source[ Revenue_Ledger::SOURCE_OFFLINE_PAYMENT ] ?? 0 ), 'One offline-payment revenue row.' );
	}

	public function test_short_on_a_manual_site_waits_for_payment_then_goes_to_review_held(): void {
		$this->fund( 1000 );

		$submission = $this->submit( 'Bakery spring' );
		$this->assertNotWPError( $submission );
		$this->assertSame( Ad_Submission::AWAITING_PAYMENT, $submission->status );
		$this->assertSame( 1000, $this->balance(), 'Nothing is charged while it waits for payment.' );

		$request = Topup_Requests::get( $this->user );
		$this->assertNotNull( $request, 'The owner is asked on the advertiser\'s behalf.' );
		$this->assertSame( (int) $submission->id, (int) $request['submission_id'] );
		$this->assertSame( 3900, $request['amount'], 'Asked for the shortfall.' );

		$line = Ad_Submission_Manager::get_instance()->next_step( Ad_Submission_Manager::get_instance()->get( $submission->id ), Ad_Submission::AWAITING_PAYMENT );
		$this->assertStringContainsString( $request['reference'], $line );

		$this->assertNotWPError( Topup_Requests::mark_paid( $this->user, $request['reference'], 98.00 ) );

		$after = Ad_Submission_Manager::get_instance()->get( $submission->id );
		$this->assertSame( 'pending', $after->status, 'Funded: it went to review on its own.' );
		$this->assertSame( 1000 + 9800 - 4900, $this->balance(), 'Held once when funded.' );
		// Held on the order, the campaign (owner decision D5).
		$this->assertEquals( 49.0, Revenue_Ledger::net_charged( $this->advertiser->id, 'campaign', (int) $submission->campaign_id ) );
		$this->assertContains( 'Held for review: Bakery spring', $this->notes() );
		$this->assert_reconciles();
	}

	public function test_package_is_held_once_at_submit_and_approval_charges_nothing_more(): void {
		$this->fund( 10000 );

		$submission = $this->submit( 'Held ad' );
		$this->assertSame( 'pending', $submission->status );
		$this->assertSame( 5100, $this->balance(), 'Held at submit.' );
		$this->assertContains( 'Held for review: Held ad', $this->notes() );

		$this->assertTrue( Ad_Submission_Manager::get_instance()->approve( $submission->id ) );
		$this->assertSame( 5100, $this->balance(), 'Approval settles nothing new.' );
		$this->assert_reconciles();
	}

	public function test_reject_releases_the_hold(): void {
		$this->fund( 10000 );
		$submission = $this->submit( 'Rejected ad' );

		Ad_Submission_Manager::get_instance()->reject( $submission->id, 'no' );

		$this->assertSame( 10000, $this->balance() );
		$this->assertContains( 'Released: Rejected ad not approved', $this->notes() );
		$line = Ad_Submission_Manager::get_instance()->next_step( Ad_Submission_Manager::get_instance()->get( $submission->id ), 'rejected' );
		$this->assertStringContainsString( '$49.00 is back in your Balance', $line );
		$this->assert_reconciles();
	}

	public function test_deleting_a_pending_ad_releases_the_hold(): void {
		$this->fund( 10000 );
		$submission = $this->submit( 'Deleted ad' );

		wp_delete_post( (int) $submission->ad_id, true );

		$this->assertSame( 10000, $this->balance() );
		$this->assertContains( 'Released: Deleted ad deleted', $this->notes() );
		$this->assert_reconciles();
	}

	public function test_changes_and_resubmit_never_charge_twice(): void {
		$this->fund( 10000 );
		$submission = $this->submit();
		$manager    = Ad_Submission_Manager::get_instance();

		$manager->request_changes( $submission->id, 'fix' );
		$manager->update_ad_meta( (int) $submission->ad_id, array( 'link_url' => 'https://example.org' ) );
		$this->assertNotWPError( $manager->resubmit( $submission->id ) );
		$this->assertTrue( $manager->approve( $submission->id ) );

		$this->assertSame( 5100, $this->balance(), 'One charge across edit, resubmit and approval.' );
		$this->assert_reconciles();
	}

	public function test_a_pending_submission_from_before_this_change_is_charged_once_at_approval(): void {
		$this->fund( 10000 );
		// Not charged at submit: billing was offline for this advertiser then,
		// the same state an old pending submission is in.
		Advertiser_Manager::get_instance()->update( (int) $this->advertiser->id, array( 'billing_mode' => 'managed' ) );
		$submission = $this->submit();
		$this->assertSame( 10000, $this->balance() );
		Advertiser_Manager::get_instance()->update( (int) $this->advertiser->id, array( 'billing_mode' => 'self_serve' ) );

		$this->assertTrue( Ad_Submission_Manager::get_instance()->approve( $submission->id ) );
		$this->assertSame( 5100, $this->balance(), 'Charged at approval, once.' );
		$this->assert_reconciles();
	}

	/**
	 * Owner decision D1 (card 10579111511): None mode still offers no paid
	 * submission; an online-payment site sends a short ad as Awaiting
	 * payment (paid from the order with Stripe or PayPal), never a draft,
	 * and asks the owner for nothing.
	 */
	public function test_none_refuses_and_an_online_site_waits_for_payment(): void {
		$this->fund( 1000 );

		update_option( 'wbam_credits_payment_method', '' );
		$none = $this->submit();
		$this->assertWPError( $none );
		$this->assertSame( 'wbam_no_payment_method', $none->get_error_code(), 'None mode offers no paid submission.' );

		add_filter( 'wbam_pro_can_purchase_credits', '__return_true' );
		$this->assertSame( 'gateway', Credits_Bridge::payment_method_status() );
		$online = $this->submit( 'Online short' );
		$this->assertNotWPError( $online );
		$this->assertSame( Ad_Submission::AWAITING_PAYMENT, $online->status );
		$this->assertSame( 'pending', get_post_status( (int) $online->ad_id ), 'Sent, not kept as a draft.' );
		$this->assertSame( 1000, $this->balance(), 'Nothing held before the payment.' );
		$this->assertNull( Topup_Requests::get( $this->user ), 'An online site asks the owner for nothing.' );
		$line = Ad_Submission_Manager::get_instance()->next_step( Ad_Submission_Manager::get_instance()->get( $online->id ), Ad_Submission::AWAITING_PAYMENT );
		$this->assertStringContainsString( 'Waiting for payment: $39.00. Pay it online', $line );

		// The payment lands (webhook or claim): the whole cost is held once, the ad goes to review.
		$this->fund( 3900 );
		$after = Ad_Submission_Manager::get_instance()->get( $online->id );
		remove_filter( 'wbam_pro_can_purchase_credits', '__return_true' );
		$this->assertSame( 'pending', $after->status );
		$this->assertSame( 0, $this->balance() );
		$this->assertEquals( 49.0, Revenue_Ledger::net_charged( $this->advertiser->id, 'campaign', (int) $online->campaign_id ) );
		$this->fund( 1000 );
		$this->assertEquals( 49.0, Revenue_Ledger::net_charged( $this->advertiser->id, 'campaign', (int) $online->campaign_id ), 'A later top-up holds nothing more.' );
		$this->assert_reconciles();
	}
}
