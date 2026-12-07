<?php
/**
 * A payment funds what its checkout was for (card 10579111511, QA final
 * flow): an advertiser with older unpaid orders paid "Send and pay" for a
 * new one, and the money was held for the oldest. Pay_Target keeps each
 * checkout's target against its provider session and funds it first; only
 * a general top-up funds what waits oldest first, skipping what the
 * Balance cannot cover.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Core\Pay_Target;
use WBAM_Pro\Core\Revenue_Ledger;
use WBAM_Pro\Core\Revenue_Query;
use WBAM_Pro\Core\Settings_Helper;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Advertisers\Topup_Requests;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;
use WBAM_Pro\Modules\Classifieds\Classified_Manager;

/**
 * @group pro
 * @group pay-target
 */
class Test_Pay_Target extends Pro_Test_Case {

	private int $user;
	private object $advertiser;
	private int $package_id;
	private int $sessions = 0;

	public function set_up(): void {
		$this->snapshot_options( array( 'wbam_credits_payment_method', 'wbcom_credits_gateway_settings_wbam-pro', 'wbam_credit_price_cents', 'wbam_pro_classifieds_settings' ) );
		parent::set_up();
		global $wpdb;
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}wbam_revenue" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_classifieds" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_packages WHERE name = 'Pay target flat'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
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
		Classified_Manager::get_instance(); // Registers the listing funder.
		wp_cache_flush();

		$this->user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $this->user );
		Advertiser_Manager::get_instance()->update_status( (int) $this->advertiser->id, 'active' );
		$this->advertiser = Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id );

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'wbam_packages',
			array(
				'name'              => 'Pay target flat',
				'price'             => 99.99,
				'pricing_model'     => 'flat',
				'status'            => 'active',
				'requires_approval' => 1,
				'created_at'        => current_time( 'mysql' ),
			)
		);
		$this->package_id = (int) $wpdb->insert_id;
	}

	public function tear_down(): void {
		remove_filter( 'wbcom_credits_active_slug', array( $this, 'slug' ) );
		remove_filter( 'wbam_pro_can_purchase_credits', '__return_true' );
		parent::tear_down();
	}

	public function slug(): string {
		return Credits_Bridge::SLUG;
	}

	private function balance(): int {
		self::flush_credits_balance_cache();
		return (int) \Wbcom\Credits\Credits::get_balance( 'wbam-pro', $this->user );
	}

	private function send_ad( string $title ) {
		$sent = Ad_Submission_Manager::get_instance()->submit_ad(
			$this->advertiser->id,
			array(
				'title'     => $title,
				'ad_type'   => 'image',
				'image_url' => self::own_image_url( (int) $this->advertiser->id ),
				'link_url'  => 'https://example.com',
			),
			$this->package_id
		);
		$this->assertSame( Ad_Submission::AWAITING_PAYMENT, $sent->status );
		return $sent;
	}

	private function status( $submission ): string {
		return Ad_Submission_Manager::get_instance()->get( (int) $submission->id )->status;
	}

	private function send_listing( string $title, int $package = 1 ) {
		$term = wp_insert_term( 'Pay ' . wp_generate_password( 6, false ), Classified_Manager::TAXONOMY_CATEGORY );
		return Classified_Manager::get_instance()->submit(
			$this->advertiser,
			array(
				'title'           => $title,
				'categories'      => array( (int) $term['term_id'] ),
				'listing_package' => $package, // 1: $5 for 30 days, 2: $15 for 90 days.
			)
		);
	}

	/** A live listing and an empty Balance. */
	private function live_listing( string $title ) {
		global $wpdb;
		\Wbcom\Credits\Credits::topup( 'wbam-pro', $this->user, 500, 'seed' );
		$listing = $this->send_listing( $title );
		$wpdb->update( $wpdb->prefix . 'wbam_classifieds', array( 'status' => 'active', 'expires_at' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ), array( 'id' => (int) $listing->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		Credits_Bridge::charge( (int) $this->advertiser->id, $this->balance() / 100, 0, 'drain', true, Revenue_Ledger::SOURCE_UNCLASSIFIED );
		return Classified_Manager::get_instance()->get( (int) $listing->id );
	}

	/**
	 * Start the SDK checkout for $pay as portal.js does, Stripe stubbed.
	 *
	 * @return string The Stripe session id.
	 */
	private function checkout( array $pay ): string {
		$session = 'cs_test_pt' . ( ++$this->sessions ) . 'u' . $this->user;
		$stub    = static function ( $pre, $args, $url ) use ( $session ) {
			if ( 0 === strpos( $url, 'https://api.stripe.com/v1/customers' ) ) {
				return array( 'response' => array( 'code' => 200 ), 'body' => 'GET' === ( $args['method'] ?? 'GET' ) ? '{"data":[]}' : '{"id":"cus_pt"}' );
			}
			if ( 'https://api.stripe.com/v1/checkout/sessions' === $url ) {
				return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( array( 'id' => $session, 'url' => 'https://checkout.stripe.com/c/pay/' . $session . '#fid' ) ) );
			}
			return $pre;
		};
		add_filter( 'pre_http_request', $stub, 10, 3 );
		wp_set_current_user( $this->user );
		$request = new \WP_REST_Request( 'POST', '/wbcom-credits/v1/wbam-pro/checkout/stripe' );
		$request->set_body_params(
			array_filter(
				array(
					'credits'      => $pay['credits'],
					'amount_money' => $pay['amount_money'] ?? null,
					'item_name'    => $pay['item_name'] ?? '',
					'return_url'   => $pay['return_url'] ?? '',
					'billing'      => array(
						'billing_first_name' => 'Ivy',
						'billing_last_name'  => 'Two',
						'billing_email'      => 'ivy@example.test',
						'billing_country'    => 'US',
					),
				)
			)
		);
		$response = rest_do_request( $request );
		remove_filter( 'pre_http_request', $stub, 10 );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		wp_set_current_user( 0 ); // The webhook arrives as nobody.
		return $session;
	}

	/** Stripe's checkout.session.completed for $session. */
	private function paid( string $session, int $minor, string $event = '' ): void {
		( new \Wbcom\Credits\Gateways\Stripe() )->handle_webhook(
			Credits_Bridge::SLUG,
			array(
				'id'   => '' !== $event ? $event : 'evt_' . $session,
				'type' => 'checkout.session.completed',
				'data' => array( 'object' => array( 'id' => $session, 'payment_status' => 'paid', 'amount_total' => $minor, 'currency' => strtolower( wbam_get_currency_code() ), 'payment_intent' => 'pi_' . $session ) ),
			)
		);
		self::flush_credits_balance_cache();
	}

	/** The QA flow: three older unpaid orders, Send and pay for the newest: the newest is funded. */
	public function test_paying_for_the_newest_order_funds_that_order(): void {
		$older = array( $this->send_ad( 'Deli cap check' ), $this->send_ad( 'Older two' ), $this->send_ad( 'Older three' ) );
		$new   = $this->send_ad( 'Deli final flow' );

		$pay = Ad_Submission_Manager::get_instance()->pay_now( $new );
		$this->assertSame( 99.99, $pay['amount_money'] );
		$this->paid( $this->checkout( $pay ), 9999 );

		$this->assertSame( 'pending', $this->status( $new ), 'The order the payment named is funded.' );
		foreach ( $older as $submission ) {
			$this->assertSame( Ad_Submission::AWAITING_PAYMENT, $this->status( $submission ), 'An older order does not take the money.' );
		}
		$this->assertSame( 0, $this->balance() );
		$notice = Ad_Submission_Manager::get_instance()->pay_return_notice( (int) $this->advertiser->id, (int) $new->ad_id, 'done' );
		$this->assertSame( 'success', $notice['tone'], 'The return says Payment received, not "does not cover this ad yet".' );
		$this->assertSame( array(), Revenue_Query::billing_mismatches() );

		// The same webhook again (and its payment_intent twin) funds nothing twice.
		$this->paid( 'cs_test_pt1u' . $this->user, 9999 );
		$this->assertSame( 0, $this->balance() );
		foreach ( $older as $submission ) {
			$this->assertSame( Ad_Submission::AWAITING_PAYMENT, $this->status( $submission ) );
		}
	}

	/** Two checkouts open in parallel: each payment funds its own order, whichever lands first. */
	public function test_parallel_checkouts_each_fund_their_own_order(): void {
		$a        = $this->send_ad( 'Parallel A' );
		$b        = $this->send_ad( 'Parallel B' );
		$c        = $this->send_ad( 'Parallel C' );
		$manager  = Ad_Submission_Manager::get_instance();
		$c_session = $this->checkout( $manager->pay_now( $c ) );
		$b_session = $this->checkout( $manager->pay_now( $b ) );

		$this->paid( $c_session, 9999 );
		$this->assertSame( 'pending', $this->status( $c ) );
		$this->assertSame( Ad_Submission::AWAITING_PAYMENT, $this->status( $a ) );
		$this->assertSame( Ad_Submission::AWAITING_PAYMENT, $this->status( $b ) );

		$this->paid( $b_session, 9999 );
		$this->assertSame( 'pending', $this->status( $b ) );
		$this->assertSame( Ad_Submission::AWAITING_PAYMENT, $this->status( $a ) );
		$this->assertSame( array(), Revenue_Query::billing_mismatches() );
	}

	/** A checkout started and abandoned keeps no claim on a later payment for something else. */
	public function test_a_stale_target_does_not_capture_a_later_payment(): void {
		$a       = $this->send_ad( 'Stale A' );
		$b       = $this->send_ad( 'Stale B' );
		$manager = Ad_Submission_Manager::get_instance();
		$this->checkout( $manager->pay_now( $a ) ); // Abandoned.
		$this->paid( $this->checkout( $manager->pay_now( $b ) ), 9999 );

		$this->assertSame( 'pending', $this->status( $b ) );
		$this->assertSame( Ad_Submission::AWAITING_PAYMENT, $this->status( $a ) );
	}

	/** A general top-up funds oldest first and skips an order it cannot cover; the target already funded falls back the same way. */
	public function test_a_general_top_up_funds_oldest_first_and_skips_what_it_cannot_cover(): void {
		global $wpdb;
		$big = $this->send_ad( 'Too big' );
		$wpdb->update( $wpdb->prefix . 'wbam_packages', array( 'price' => 10.00 ), array( 'id' => $this->package_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$one = $this->send_ad( 'Small one' );
		$two = $this->send_ad( 'Small two' );

		// A Balance top-up from the wallet tab: its return URL names nothing.
		$top = Credits_Bridge::online_payment( (int) $this->advertiser->id, 1000.00 );
		$top['return_url']   = add_query_arg( 'tab', 'wallet', home_url( '/' ) );
		$top['amount_money'] = 15.00;
		$this->paid( $this->checkout( $top ), 1500 );

		$this->assertSame( Ad_Submission::AWAITING_PAYMENT, $this->status( $big ), 'Skipped, not a stop.' );
		$this->assertSame( 'pending', $this->status( $one ), 'The oldest one the Balance covers is funded.' );
		$this->assertSame( Ad_Submission::AWAITING_PAYMENT, $this->status( $two ) );
		$this->assertSame( 500, $this->balance() );
		$this->assertSame( array(), Revenue_Query::billing_mismatches() );
	}

	/** The named order was deleted before its payment landed: the money funds the others in the normal order. */
	public function test_a_deleted_target_funds_the_others(): void {
		$old     = $this->send_ad( 'Waiting old' );
		$named   = $this->send_ad( 'Deleted later' );
		$session = $this->checkout( Ad_Submission_Manager::get_instance()->pay_now( $named ) );
		wp_delete_post( (int) $named->ad_id, true );
		$this->paid( $session, 9999 );

		$this->assertSame( 'pending', $this->status( $old ) );
		$this->assertSame( 0, $this->balance() );
	}

	/** A funds request for an ad, marked paid: that ad is funded, not an older one. */
	public function test_a_funds_request_marked_paid_funds_the_ad_it_named(): void {
		$old   = $this->send_ad( 'Older bank' );
		$named = $this->send_ad( 'Named bank' );
		$req   = Topup_Requests::create( $this->advertiser, 99.99, (int) $named->id );
		$this->assertIsArray( $req );
		$this->assertNotWPError( Topup_Requests::mark_paid( $this->user, $req['reference'], 99.99 ) );

		$this->assertSame( 'pending', $this->status( $named ) );
		$this->assertSame( Ad_Submission::AWAITING_PAYMENT, $this->status( $old ) );
	}

	/** Listings: paying for the newer listing funds it, not an older cheaper one. */
	public function test_paying_for_a_listing_funds_that_listing(): void {
		$manager = Classified_Manager::get_instance();
		$old     = $this->send_listing( 'Old chair', 1 ); // $5.
		$named   = $this->send_listing( 'Named bike', 2 ); // $15.
		$this->assertSame( 'awaiting_payment', $named->status );

		$this->paid( $this->checkout( $manager->pay_now( $named ) ), 1500 );
		$this->assertSame( 'pending', $manager->get( (int) $named->id )->status );
		$this->assertSame( 'awaiting_payment', $manager->get( (int) $old->id )->status );
	}

	/** A listing payment is not spent on an older waiting ad first. */
	public function test_a_listing_payment_is_not_taken_by_a_waiting_ad(): void {
		global $wpdb;
		$wpdb->update( $wpdb->prefix . 'wbam_packages', array( 'price' => 10.00 ), array( 'id' => $this->package_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ad      = $this->send_ad( 'Waiting ad' );
		$manager = Classified_Manager::get_instance();
		$named   = $this->send_listing( 'Named lamp', 2 ); // $15.

		$this->paid( $this->checkout( $manager->pay_now( $named ) ), 1500 );
		$this->assertSame( 'pending', $manager->get( (int) $named->id )->status );
		$this->assertSame( Ad_Submission::AWAITING_PAYMENT, $this->status( $ad ) );
	}

	/** Promote and Renew paid online apply to the listing they were for, not an older waiting ad. */
	public function test_promote_and_renew_payments_fund_their_listing(): void {
		global $wpdb;
		$wpdb->update( $wpdb->prefix . 'wbam_packages', array( 'price' => 9.99 ), array( 'id' => $this->package_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$manager = Classified_Manager::get_instance();
		$listing = $this->live_listing( 'Promote me' );
		$older   = $this->send_ad( 'Older waiting ad' ); // $9.99: the $10 minimum payment covers it.

		$promote = $manager->promote_by_seller( (int) $listing->id, (int) $this->advertiser->id, array( 'urgent' ) );
		$this->assertSame( 'awaiting_payment', $promote->get_error_code() );
		$pay = $promote->get_error_data()['pay'];
		$this->paid( $this->checkout( $pay ), (int) round( $pay['amount_money'] * 100 ) );
		$this->assertTrue( $manager->get( (int) $listing->id )->has_upgrade( 'urgent' ), 'The Promote it paid for is applied.' );
		$this->assertSame( Ad_Submission::AWAITING_PAYMENT, $this->status( $older ) );

		// What the minimum payment left over is spent elsewhere first.
		Credits_Bridge::charge( (int) $this->advertiser->id, $this->balance() / 100, 0, 'drain', true, Revenue_Ledger::SOURCE_UNCLASSIFIED );
		$before = $manager->get( (int) $listing->id )->expires_at;
		$renew  = $manager->renew_by_seller( (int) $listing->id, (int) $this->advertiser->id, 1 );
		$this->assertSame( 'awaiting_payment', $renew->get_error_code() );
		$pay = $renew->get_error_data()['pay'];
		$this->paid( $this->checkout( $pay ), (int) round( $pay['amount_money'] * 100 ) );
		$this->assertGreaterThan( strtotime( $before ), strtotime( $manager->get( (int) $listing->id )->expires_at ), 'The Renew it paid for is applied.' );
		$this->assertSame( Ad_Submission::AWAITING_PAYMENT, $this->status( $older ) );
		$this->assertSame( array(), Revenue_Query::billing_mismatches() );
	}

	/** Manual site: Renew and Promote name the listing in its own word and say what happens when the funds arrive. */
	public function test_manual_site_pay_step_words(): void {
		global $wpdb;
		$listing = $this->live_listing( 'Words lamp' );
		$wpdb->update( $wpdb->prefix . 'wbam_classifieds', array( 'status' => 'active' ), array( 'id' => (int) $listing->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		remove_filter( 'wbam_pro_can_purchase_credits', '__return_true' );
		delete_option( 'wbcom_credits_gateway_settings_wbam-pro' );
		update_option( 'wbam_credits_payment_method', 'manual' );
		$shortcodes = \WBAM_Pro\Modules\Classifieds\Classified_Shortcodes::get_instance();
		$singular   = strtolower( Settings_Helper::get_classifieds_label( 'singular' ) );

		ob_start();
		$shortcodes->render_renew( $this->advertiser, (int) $listing->id, home_url( '/' ) );
		$renew = (string) ob_get_clean();
		$this->assertStringContainsString( sprintf( 'the %s waits for payment and is renewed when the funds arrive', $singular ), $renew );
		$this->assertStringNotContainsString( 'the ad waits', $renew, 'A listing is not called an ad.' );
		$this->assertStringContainsString( 'class="wbam-order-box"', $renew, 'Renew uses the shared order box.' );
		$this->assertStringNotContainsString( 'This submission', $renew, 'The old Balance / This submission / Short by panel is gone.' );

		ob_start();
		$shortcodes->render_promote( $this->advertiser, (int) $listing->id, home_url( '/' ) );
		$promote = (string) ob_get_clean();
		$this->assertStringContainsString( sprintf( 'the %s waits for payment and the upgrade starts when the funds arrive', $singular ), $promote );
		$this->assertStringNotContainsString( 'goes to review', $promote, 'A live listing is not reviewed again for a promotion.' );
	}

	/** Balance tab: "held for N ads waiting for review" counts only the ads that hold money, not one waiting for payment. */
	public function test_held_for_review_counts_only_ads_that_hold_money(): void {
		global $wpdb;
		$wpdb->update( $wpdb->prefix . 'wbam_packages', array( 'price' => 39.00 ), array( 'id' => $this->package_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		\Wbcom\Credits\Credits::topup( 'wbam-pro', $this->user, 3900, 'seed' );
		$held = Ad_Submission_Manager::get_instance()->submit_ad(
			$this->advertiser->id,
			array(
				'title'     => 'Rise and Crust',
				'ad_type'   => 'image',
				'image_url' => self::own_image_url( (int) $this->advertiser->id ),
				'link_url'  => 'https://example.com',
			),
			$this->package_id
		);
		$this->assertSame( 'pending', $held->status );
		$this->send_ad( 'Unpaid one' );

		$this->assertSame( 39.0, Credits_Bridge::get_held_for_review( (int) $this->advertiser->id ) );
		$this->assertSame( 1, Revenue_Ledger::review_hold_count( (int) $this->advertiser->id ), 'One ad holds the $39; the other waits for payment.' );
	}

	/** The one return URL rule both modules use. */
	public function test_return_urls_name_their_target(): void {
		$this->assertSame( array( 'type' => 'ad', 'id' => 7 ), Pay_Target::from_url( Ad_Submission_Manager::pay_return_url( 7 ) ) );
		$this->assertSame( array( 'type' => 'listing', 'id' => 9 ), Pay_Target::from_url( Pay_Target::return_url( 'listing', 9 ) ) );
		$this->assertNull( Pay_Target::from_url( add_query_arg( 'wbam_ad', 7, home_url( '/' ) ) ), 'Only a pay return names a target.' );
	}
}
