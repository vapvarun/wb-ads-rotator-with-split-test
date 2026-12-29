<?php
/**
 * A listing short of Balance is paid like an ad (card 10579111511, owner
 * decision D1: paying is one shared last step): it is sent as waiting for
 * payment with nothing held, the Review step pays the rest online (the same
 * online_payment(): exact cents, $10 minimum, named for the listing), and
 * the listing is charged once when the payment lands, never on the return
 * page. Deleting a waiting listing moves no money.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Core\Revenue_Ledger;
use WBAM_Pro\Core\Settings_Helper;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Classifieds\Classified_Manager;

/**
 * @group pro
 */
class Test_Classified_Pay_Online extends Pro_Test_Case {

	private int $user;
	private object $advertiser;

	public function set_up(): void {
		$this->snapshot_options( array( 'wbam_credits_payment_method', 'wbcom_credits_gateway_settings_wbam-pro', 'wbam_credit_price_cents', 'wbam_pro_classifieds_settings' ) );
		parent::set_up();
		global $wpdb;
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}wbam_revenue" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_classifieds" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		update_option( 'wbam_credit_price_cents', 100 );
		update_option( 'wbcom_credits_gateway_settings_wbam-pro', array( 'stripe' => array( 'enabled' => 1, 'mode' => 'test', 'secret_key_test' => 'sk_test_placeholder' ) ) );
		add_filter( 'wbcom_credits_active_slug', array( $this, 'slug' ) );
		add_filter( 'wbam_pro_can_purchase_credits', '__return_true' );
		$enabled                = Settings_Helper::get( 'enabled_modules', array() );
		$enabled['classifieds'] = true;
		Settings_Helper::update( 'enabled_modules', $enabled );
		$settings                     = (array) get_option( 'wbam_pro_classifieds_settings', array() );
		$settings['require_approval'] = true;
		update_option( 'wbam_pro_classifieds_settings', $settings );
		wp_cache_flush();

		$this->user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $this->user );
		Advertiser_Manager::get_instance()->update_status( (int) $this->advertiser->id, 'active' );
		$this->advertiser = Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id );
	}

	public function tear_down(): void {
		remove_filter( 'wbcom_credits_active_slug', array( $this, 'slug' ) );
		remove_filter( 'wbam_pro_can_purchase_credits', '__return_true' );
		parent::tear_down();
	}

	public function slug(): string {
		return Credits_Bridge::SLUG;
	}

	private function fund( int $minor ): void {
		\Wbcom\Credits\Credits::topup( 'wbam-pro', $this->user, $minor, 'seed' );
		self::flush_credits_balance_cache();
	}

	private function balance(): int {
		self::flush_credits_balance_cache();
		return (int) \Wbcom\Credits\Credits::get_balance( 'wbam-pro', $this->user );
	}

	private function send( string $title ) {
		$term = wp_insert_term( 'Pay ' . wp_generate_password( 6, false ), Classified_Manager::TAXONOMY_CATEGORY );
		return Classified_Manager::get_instance()->submit(
			$this->advertiser,
			array(
				'title'           => $title,
				'categories'      => array( (int) $term['term_id'] ),
				'listing_package' => 1, // Default "Standard": $5.
				'upgrades'        => array( 'urgent' ),
			)
		);
	}

	public function test_short_balance_waits_and_the_payment_charges_it_once(): void {
		$cost = round( 5 + Settings_Helper::classified_upgrade_price( 'urgent' ), 2 );
		$this->fund( 200 );
		$submitted = 0;
		add_action(
			'wbam_classified_created',
			function () use ( &$submitted ) {
				++$submitted;
			}
		);

		$listing = $this->send( 'Old lamp' );
		$this->assertNotWPError( $listing );
		$this->assertSame( 'awaiting_payment', $listing->status, 'Short: sent as waiting for payment, not refused.' );
		$this->assertSame( 'draft', get_post_status( (int) $listing->post_id ), 'Out of sight until paid.' );
		$this->assertSame( 200, $this->balance(), 'Nothing held before the payment.' );
		$this->assertSame( 0, $submitted, 'The owner hears about it once it is paid.' );

		// Review's "Send and pay $X": the shortfall, at least the $10 minimum, named for the listing.
		$pay = Classified_Manager::get_instance()->pay_now( $listing );
		$this->assertSame( round( $cost - 2, 2 ), $pay['short'] );
		$this->assertSame( max( 10.0, round( $cost - 2, 2 ) ), $pay['amount'] );
		$this->assertSame( 'Old lamp', $pay['item_name'] );
		$this->assertStringContainsString( 'wbam_listing=' . (int) $listing->id, $pay['return_url'] );

		// The payment lands: charged once, sent to review, its upgrade queued for approval.
		$this->fund( (int) round( $pay['amount'] * 100 ) );
		$after = Classified_Manager::get_instance()->get( (int) $listing->id );
		$this->assertSame( 'pending', $after->status );
		$this->assertSame( 'pending', get_post_status( (int) $after->post_id ) );
		$this->assertSame( (int) round( ( 2 + $pay['amount'] - $cost ) * 100 ), $this->balance() );
		$this->assertEqualsWithDelta( $cost, Revenue_Ledger::net_charged( (int) $this->advertiser->id, 'classified', (int) $listing->id ), 0.001 );
		$this->assertSame( array( 'urgent' ), $after->get_meta( 'pending_upgrades' ) );
		$this->assertSame( 1, $submitted );
		$this->assertNull( Classified_Manager::get_instance()->pay_now( $after ), 'Nothing left to pay.' );

		// A second webhook moves nothing more.
		$balance = $this->balance();
		$this->fund( 2500 );
		$this->assertSame( $balance + 2500, $this->balance() );
		$this->assertEqualsWithDelta( $cost, Revenue_Ledger::net_charged( (int) $this->advertiser->id, 'classified', (int) $listing->id ), 0.001 );
		$this->assertSame( 1, $submitted );
	}

	public function test_paying_exactly_what_was_asked_sends_no_low_balance_email_but_spending_does(): void {
		$warned = 0;
		add_action(
			'wbam_advertiser_low_balance',
			function () use ( &$warned ) {
				++$warned;
			}
		);
		$listing = $this->send( 'Exact lamp' );
		$this->assertSame( 'awaiting_payment', $listing->status );
		$this->fund( (int) round( ( 5 + Settings_Helper::classified_upgrade_price( 'urgent' ) ) * 100 ) );
		$this->assertSame( 'pending', Classified_Manager::get_instance()->get( (int) $listing->id )->status );
		$this->assertSame( 0, $this->balance() );
		$this->assertSame( 0, $warned, 'The member paid what was asked: no warning.' );

		$this->fund( 200 );
		$this->assertSame( 0, $warned );
		$this->assertNotWPError( Credits_Bridge::charge( (int) $this->advertiser->id, 1.0, 0, 'Spend', false, Revenue_Ledger::SOURCE_CAMPAIGN_SPEND ) );
		$this->assertSame( 1, $warned, 'A Balance that runs low from spending still warns.' );
	}

	public function test_a_covered_listing_is_charged_at_send_as_before(): void {
		$this->fund( 10000 );
		$listing = $this->send( 'Paid lamp' );
		$this->assertSame( 'pending', $listing->status );
		$this->assertNull( Classified_Manager::get_instance()->pay_now( $listing ) );
		$this->assertGreaterThan( 0.0, Revenue_Ledger::net_charged( (int) $this->advertiser->id, 'classified', (int) $listing->id ) );
	}

	public function test_deleting_a_listing_waiting_for_payment_moves_no_money(): void {
		$this->fund( 100 );
		$listing = $this->send( 'Never paid' );
		$this->assertSame( 'awaiting_payment', $listing->status );

		$this->assertTrue( Classified_Manager::get_instance()->delete( (int) $listing->id, true ) );
		$this->assertSame( 100, $this->balance() );
		$this->assertSame( 0.0, (float) Revenue_Ledger::net_charged( (int) $this->advertiser->id, 'classified', (int) $listing->id ) );

		// A later top-up has nothing to pay for.
		$this->fund( 5000 );
		$this->assertSame( 5100, $this->balance() );
	}

	public function test_renew_offers_package_lengths_and_a_short_renewal_is_paid_then_renewed_once(): void {
		global $wpdb;
		$this->fund( 10000 );
		$listing = $this->send( 'Renew lamp' );
		$manager = Classified_Manager::get_instance();
		$wpdb->update( $wpdb->prefix . 'wbam_classifieds', array( 'status' => 'active', 'expires_at' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ), array( 'id' => (int) $listing->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$listing = $manager->get( (int) $listing->id );
		$before  = $this->balance();

		// The 90-day package: its days and its $15, charged once.
		$this->assertSame( 90, $manager->renew_by_seller( (int) $listing->id, (int) $this->advertiser->id, 2 ) );
		$this->assertSame( $before - 1500, $this->balance() );

		// Short of Balance: nothing charged, the checkout for the rest, renewed once when it lands.
		\WBAM_Pro\Core\Credits_Bridge::charge( (int) $this->advertiser->id, $this->balance() / 100 - 3, 0, 'drain', true, Revenue_Ledger::SOURCE_UNCLASSIFIED );
		$expires = $manager->get( (int) $listing->id )->expires_at;
		$short   = $manager->renew_by_seller( (int) $listing->id, (int) $this->advertiser->id, 1 );
		$this->assertWPError( $short );
		$this->assertSame( 'awaiting_payment', $short->get_error_code() );
		$this->assertSame( 2.0, $short->get_error_data()['pay']['short'] );
		$this->assertSame( 10.0, $short->get_error_data()['pay']['amount'], 'At least the $10 minimum.' );
		$this->assertSame( 300, $this->balance() );
		$this->assertSame( $expires, $manager->get( (int) $listing->id )->expires_at );

		$this->fund( 1000 );
		$this->assertSame( 800, $this->balance(), 'The 60-day $5 renewal charged once.' );
		$this->assertSame( strtotime( $expires . ' UTC' ) + 60 * DAY_IN_SECONDS, strtotime( $manager->get( (int) $listing->id )->expires_at . ' UTC' ) );
		$this->fund( 1000 );
		$this->assertSame( 1800, $this->balance(), 'A second webhook renews nothing more.' );
	}

	public function test_a_listing_with_a_blocked_word_paid_later_still_waits_for_review(): void {
		$settings                     = (array) get_option( 'wbam_pro_classifieds_settings', array() );
		$settings['require_approval'] = false;
		update_option( 'wbam_pro_classifieds_settings', $settings );
		Settings_Helper::update( 'blocked_terms', 'casino' );
		$this->fund( 100 );

		$listing = $this->send( 'Casino chips' );
		$this->assertSame( 'awaiting_payment', $listing->status );
		$this->fund( 2000 );
		$this->assertSame( 'pending', Classified_Manager::get_instance()->get( (int) $listing->id )->status, 'The blocked word still sends it to review once paid.' );

		// Negative case: the same with no blocked word goes live, as the setting says.
		$clean = $this->send( 'Garden chairs' );
		$this->assertSame( 'active', $clean->status );
		Settings_Helper::update( 'blocked_terms', '' );
	}

	public function test_an_edited_live_listing_stays_live_until_the_edit_is_approved(): void {
		$this->fund( 10000 );
		$manager = Classified_Manager::get_instance();
		$listing = $this->send( 'Blue bike' );
		$manager->approve( (int) $listing->id );
		$this->assertSame( 'active', $manager->get( (int) $listing->id )->status );

		$emails = array();
		add_filter(
			'pre_wp_mail',
			function ( $short, $atts ) use ( &$emails ) {
				$emails[] = $atts['subject'];
				return true;
			},
			10,
			2
		);

		$saved = $manager->update_by_seller( (int) $listing->id, array( 'title' => 'Red bike', 'price' => 120 ) );
		$live  = $manager->get( (int) $listing->id );
		$this->assertSame( 'active', $live->status, 'Still live while the edit is reviewed.' );
		$this->assertSame( 'publish', get_post_status( (int) $live->post_id ) );
		$this->assertSame( 'Blue bike', $live->get_title(), 'Buyers see the approved version.' );
		$changes = Classified_Manager::pending_edit_changes( $live );
		$this->assertSame( array( 'Blue bike', 'Red bike' ), $changes['Title'] );
		$this->assertArrayHasKey( 'Price', $changes );
		$this->assertSame( 1, $manager->get_stats()['edit_pending'] );
		$this->assertSame( array( (int) $listing->id ), array_map( static fn( $c ) => (int) $c->id, $manager->get_classifieds( array( 'status' => 'edit_pending' ) )['items'] ) );

		// Approve swaps the edit in; the listing stays live.
		$this->assertTrue( $manager->approve( (int) $listing->id ) );
		$after = $manager->get( (int) $listing->id );
		$this->assertSame( 'Red bike', $after->get_title() );
		$this->assertSame( 'active', $after->status );
		$this->assertSame( array(), Classified_Manager::pending_edit_changes( $after ) );

		// Reject drops a new edit, keeps the listing live, and tells the seller why.
		$manager->update_by_seller( (int) $listing->id, array( 'title' => 'Green bike' ) );
		$this->assertTrue( $manager->reject( (int) $listing->id, 'Photos do not match.' ) );
		$kept = $manager->get( (int) $listing->id );
		$this->assertSame( 'active', $kept->status );
		$this->assertSame( 'Red bike', $kept->get_title() );
		$this->assertStringContainsString( 'Your changes to "Red bike" were not approved', implode( ' | ', $emails ) );

		// A listing never approved behaves as before: the edit applies and it stays in review.
		$new = $this->send( 'Old sofa' );
		$manager->update_by_seller( (int) $new->id, array( 'title' => 'Old sofa, blue' ) );
		$this->assertSame( 'Old sofa, blue', $manager->get( (int) $new->id )->get_title() );
		$this->assertSame( 'pending', $manager->get( (int) $new->id )->status );
	}

	/** Promote pays like a new listing (owner rule: one last step): the order box, Balance first, the rest online, applied once when it lands. */
	public function test_promote_short_is_paid_online_and_applied_once(): void {
		global $wpdb;
		$this->fund( 10000 );
		$listing = $this->send( 'Promote lamp' );
		$manager = Classified_Manager::get_instance();
		$wpdb->update( $wpdb->prefix . 'wbam_classifieds', array( 'status' => 'active' ), array( 'id' => (int) $listing->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// The Promote screen: the shared upgrade cards, order box and pay box, posting to the one endpoint.
		ob_start();
		\WBAM_Pro\Modules\Classifieds\Classified_Shortcodes::get_instance()->render_promote( $this->advertiser, (int) $listing->id, home_url( '/' ) );
		$html = (string) ob_get_clean();
		foreach ( array( 'name="action" value="wbam_purchase_upgrade"', 'class="wbam-order-box"', 'data-online-pay=', 'name="upgrades[]" value="top"' ) as $needle ) {
			$this->assertStringContainsString( $needle, $html );
		}
		$this->assertStringNotContainsString( 'wbam-upgrade-featured', $html, 'No second, Balance-only pay button.' );

		$cost = Classified_Manager::price_upgrades( array( 'top', 'urgent' ) )['cost'];
		\WBAM_Pro\Core\Credits_Bridge::charge( (int) $this->advertiser->id, $this->balance() / 100 - 3, 0, 'drain', true, Revenue_Ledger::SOURCE_UNCLASSIFIED );
		$short = $manager->promote_by_seller( (int) $listing->id, (int) $this->advertiser->id, array( 'top', 'urgent' ) );
		$this->assertWPError( $short );
		$this->assertSame( 'awaiting_payment', $short->get_error_code(), 'Short: "Send and pay", not "Insufficient funds".' );
		$this->assertSame( round( $cost - 3, 2 ), $short->get_error_data()['pay']['short'], 'Exact cents.' );
		$this->assertSame( max( 10.0, round( $cost - 3, 2 ) ), $short->get_error_data()['pay']['amount'], 'At least the $10 minimum.' );
		$this->assertSame( 300, $this->balance(), 'Nothing charged yet.' );
		$this->assertFalse( $manager->get( (int) $listing->id )->has_upgrade( 'top' ) );

		$this->fund( 1000 );
		$this->assertSame( 1300 - (int) round( $cost * 100 ), $this->balance(), 'Charged once when the payment lands.' );
		$this->assertTrue( $manager->get( (int) $listing->id )->has_upgrade( 'top' ) );
		$this->assertTrue( $manager->get( (int) $listing->id )->has_upgrade( 'urgent' ) );
		$this->fund( 1000 );
		$this->assertSame( 2300 - (int) round( $cost * 100 ), $this->balance(), 'A second webhook applies nothing more.' );
	}
}
