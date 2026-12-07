<?php
/**
 * Paying the rest of an order online (card 10579111511, owner decision D1):
 * the Balance is used first, the shortfall is paid through the SDK's top-up
 * checkout to the cent (SDK 1.15.0 amount_money; at least the minimum), the
 * ad waits as Awaiting payment, and fund_awaiting() sends it to review once
 * the payment lands. The checkout names the ad and carries the billing
 * address; an older SDK still gets whole credits.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Core\Revenue_Ledger;
use WBAM_Pro\Core\Revenue_Query;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;

/**
 * @group pro
 */
class Test_Online_Pay extends Pro_Test_Case {

	private int $user;
	private object $advertiser;
	private int $package_id;

	public function set_up(): void {
		parent::set_up();
		$this->snapshot_options( array( 'wbam_credits_payment_method', 'wbcom_credits_gateway_settings_wbam-pro', 'wbam_credit_price_cents' ) );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}wbam_revenue" );
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_packages WHERE name = 'Online pay flat'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		update_option( 'wbam_credit_price_cents', 100 );
		// An online-payment site: Stripe on in test mode (a placeholder key; no request is made).
		update_option( 'wbcom_credits_gateway_settings_wbam-pro', array( 'stripe' => array( 'enabled' => 1, 'mode' => 'test', 'secret_key_test' => 'sk_test_placeholder' ) ) );
		add_filter( 'wbcom_credits_active_slug', array( $this, 'slug' ) );
		add_filter( 'wbam_pro_can_purchase_credits', '__return_true' );
		wp_cache_flush();

		$this->user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $this->user );
		Advertiser_Manager::get_instance()->update_status( (int) $this->advertiser->id, 'active' );
		$this->advertiser = Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id );

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'wbam_packages',
			array(
				'name'              => 'Online pay flat',
				'price'             => 25.00,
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

	private function fund( int $minor ): void {
		\Wbcom\Credits\Credits::topup( 'wbam-pro', $this->user, $minor, 'seed' );
		self::flush_credits_balance_cache();
	}

	private function balance(): int {
		self::flush_credits_balance_cache();
		return (int) \Wbcom\Credits\Credits::get_balance( 'wbam-pro', $this->user );
	}

	private function send() {
		return Ad_Submission_Manager::get_instance()->submit_ad(
			$this->advertiser->id,
			array(
				'title'     => 'Pay online',
				'ad_type'   => 'image',
				'image_url' => self::own_image_url( (int) $this->advertiser->id ),
				'link_url'  => 'https://example.com',
			),
			$this->package_id
		);
	}

	public function test_shortfall_is_exact_and_at_least_the_minimum(): void {
		$this->fund( 1000 ); // $10.00 Balance.
		$id  = (int) $this->advertiser->id;
		$pay = Credits_Bridge::online_payment( $id, 25.00 );
		$this->assertNotNull( $pay );
		$this->assertSame( 15.0, $pay['short'], 'The Balance is used first.' );
		$this->assertSame( 15, $pay['credits'], 'Whole credits stay as the older SDK\'s fallback.' );
		$this->assertSame( 15.0, $pay['amount'] );
		$this->assertSame( 15.0, $pay['amount_money'] );
		$this->assertSame( array( 'stripe' ), array_keys( $pay['gateways'] ), 'Only available gateways.' );
		$this->assertStringEndsWith( '/wbcom-credits/v1/wbam-pro/checkout/', $pay['checkout'] );

		$cents = Credits_Bridge::online_payment( $id, 25.01 );
		$this->assertSame( 15.01, $cents['amount'], 'A part credit is charged to the cent, not rounded up.' );
		$this->assertFalse( $cents['minimum'] );
		$small = Credits_Bridge::online_payment( $id, 13.25 );
		$this->assertSame( 3.25, $small['short'] );
		$this->assertSame( 10.0, $small['amount'], 'The smallest online payment applies.' );
		$this->assertTrue( $small['minimum'] );

		// Negative cases: nothing due, no online gateway, a managed advertiser.
		$this->assertNull( Credits_Bridge::online_payment( $id, 10.00 ), 'The Balance covers it: no payment, no Send and pay.' );
		update_option( 'wbcom_credits_gateway_settings_wbam-pro', array() );
		$this->assertNull( Credits_Bridge::online_payment( $id, 25.00 ), 'No Stripe or PayPal: no online payment.' );
		update_option( 'wbcom_credits_gateway_settings_wbam-pro', array( 'stripe' => array( 'enabled' => 1, 'mode' => 'test', 'secret_key_test' => 'sk_test_placeholder' ) ) );
		Advertiser_Manager::get_instance()->update( $id, array( 'billing_mode' => 'managed' ) );
		$this->assertNull( Credits_Bridge::online_payment( $id, 25.00 ), 'Managed: no money.' );
	}

	public function test_a_shortfall_above_the_largest_top_up_opens_no_checkout(): void {
		$limits = static fn() => array( 'min' => 10, 'max' => 20 );
		add_filter( 'wbam_pro_topup_limits', $limits );
		$id = (int) $this->advertiser->id;

		$this->assertSame( 20.0, Credits_Bridge::online_payment( $id, 20.00 )['amount'], 'At the largest top-up: still paid online.' );
		$this->assertNull( Credits_Bridge::online_payment( $id, 20.01 ), 'Above it the SDK refuses the checkout: no online payment.' );
		add_filter( 'wbam_pro_exact_checkout', '__return_false' );
		$this->assertNull( Credits_Bridge::online_payment( $id, 20.01 ), 'Whole credits: 21 credits is above the largest top-up too.' );
		remove_filter( 'wbam_pro_exact_checkout', '__return_false' );
		remove_filter( 'wbam_pro_topup_limits', $limits );
	}

	public function test_short_order_waits_pay_now_recomputes_and_payment_sends_it_once(): void {
		$sent = $this->send();
		$this->assertSame( Ad_Submission::AWAITING_PAYMENT, $sent->status );
		$manager = Ad_Submission_Manager::get_instance();
		$pay     = $manager->pay_now( $sent );
		$this->assertSame( 25.0, $pay['amount_money'] );
		$this->assertSame( 'Pay online', $pay['item_name'], 'Pay now names the ad.' );
		$this->assertStringContainsString( 'wbam_pay=return', $pay['return_url'] );
		$this->assertStringContainsString( 'wbam_ad=' . (int) $sent->ad_id, $pay['return_url'] );

		// A partial top-up: Pay now asks only for the rest.
		$this->fund( 1200 );
		$this->assertSame( Ad_Submission::AWAITING_PAYMENT, $manager->get( (int) $sent->id )->status, 'Not covered yet.' );
		$this->assertSame( 13.0, $manager->pay_now( $manager->get( (int) $sent->id ) )['amount'] );
		$this->assertSame( 1200, $this->balance(), 'Nothing held before the payment.' );

		// The return page holds nothing: its notice reads the ad, money untouched.
		$this->assertSame( 'warning', $manager->pay_return_notice( (int) $this->advertiser->id, (int) $sent->ad_id, 'cancel' )['tone'] );
		$this->assertSame( 1200, $this->balance() );

		// The payment lands (webhook or claim): to review once, the whole cost held.
		$this->fund( 1300 );
		$after = $manager->get( (int) $sent->id );
		$this->assertSame( 'pending', $after->status );
		$this->assertSame( 0, $this->balance() );
		$this->assertNull( $manager->pay_now( $after ), 'Nothing left to pay.' );
		$this->assertSame( 'success', $manager->pay_return_notice( (int) $this->advertiser->id, (int) $sent->ad_id, 'done' )['tone'] );

		// A second webhook for the same order moves nothing more.
		$this->fund( 2500 );
		$this->assertSame( 2500, $this->balance() );
		$this->assertEqualsWithDelta( 25.0, Revenue_Ledger::net_charged( (int) $this->advertiser->id, 'campaign', (int) $after->campaign_id ), 0.001 );
		$this->assertSame( array(), $manager->pay_return_notice( (int) $this->advertiser->id + 999, (int) $sent->ad_id, 'done' ), 'Not their ad: no notice.' );
		$this->assertSame( array(), Revenue_Query::billing_mismatches() );
	}

	public function test_a_cent_shortfall_is_charged_exactly(): void {
		// SDK 1.15.0 sells exact amounts: a $99.99 shortfall pays $99.99, not $100.00.
		$pay = Credits_Bridge::online_payment( (int) $this->advertiser->id, 99.99 );
		$this->assertSame( 99.99, $pay['short'] );
		$this->assertSame( 99.99, $pay['amount'] );
		$this->assertSame( 99.99, $pay['amount_money'] );
		$this->assertFalse( $pay['minimum'] );
		$this->assertSame( 100, $pay['credits'], 'Only the older-SDK fallback is whole credits.' );
	}

	/**
	 * Start the SDK checkout for $pay as portal.js does (WBAMOnlinePay.start()),
	 * with Stripe's API stubbed, and return the Stripe session request body.
	 *
	 * @param array $pay     online_payment() result.
	 * @param array $billing The Review step's billing fields.
	 * @param array $customer Captured Stripe customer request body (out).
	 * @return array{0: \WP_REST_Response|\WP_Error, 1: array}
	 */
	private function checkout( array $pay, array $billing, &$customer = null ): array {
		$session = array();
		$stub    = function ( $pre, $args, $url ) use ( &$session, &$customer ) {
			if ( 0 === strpos( $url, 'https://api.stripe.com/v1/customers' ) ) {
				if ( 'GET' === ( $args['method'] ?? 'GET' ) ) {
					return array( 'response' => array( 'code' => 200 ), 'body' => '{"data":[]}' );
				}
				parse_str( (string) $args['body'], $customer );
				return array( 'response' => array( 'code' => 200 ), 'body' => '{"id":"cus_test_1"}' );
			}
			if ( 'https://api.stripe.com/v1/checkout/sessions' === $url ) {
				parse_str( (string) $args['body'], $session );
				return array( 'response' => array( 'code' => 200 ), 'body' => '{"id":"cs_test_exact_' . $this->user . '","url":"https://checkout.stripe.com/c/pay/cs_test_exact"}' );
			}
			return $pre;
		};
		add_filter( 'pre_http_request', $stub, 10, 3 );
		wp_set_current_user( $this->user );
		// The same body portal.js posts: credits always, amount_money and item_name when the SDK takes them.
		$body = array_filter(
			array(
				'credits'      => $pay['credits'],
				'amount_money' => $pay['amount_money'] ?? null,
				'item_name'    => $pay['item_name'] ?? '',
				'billing'      => array_merge( $pay['billing'] ?? array(), $billing ),
			)
		);
		$request = new \WP_REST_Request( 'POST', '/wbcom-credits/v1/wbam-pro/checkout/stripe' );
		$request->set_body_params( $body );
		$response = rest_do_request( $request );
		remove_filter( 'pre_http_request', $stub, 10 );
		return array( $response, $session );
	}

	/** The Stripe webhook for the session checkout() started, for what Stripe charged. */
	private function paid( int $minor ): void {
		( new \Wbcom\Credits\Gateways\Stripe() )->handle_webhook(
			Credits_Bridge::SLUG,
			array(
				'id'   => 'evt_exact_' . $this->user . '_' . $minor,
				'type' => 'checkout.session.completed',
				'data' => array( 'object' => array( 'id' => 'cs_test_exact_' . $this->user, 'payment_status' => 'paid', 'amount_total' => $minor, 'currency' => strtolower( wbam_get_currency_code() ), 'payment_intent' => 'pi_exact_' . $this->user ) ),
			)
		);
		self::flush_credits_balance_cache();
	}

	private function review_billing(): array {
		return array(
			'billing_first_name' => 'Asha',
			'billing_last_name'  => 'Rao',
			'billing_email'      => 'asha@example.test',
			'billing_country'    => 'US',
		);
	}

	public function test_exact_99_99_is_charged_and_credited_and_the_order_leaves_zero(): void {
		global $wpdb;
		$wpdb->update( $wpdb->prefix . 'wbam_packages', array( 'price' => 99.99 ), array( 'id' => $this->package_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		update_user_meta( $this->user, 'wbam_profile_extra', array( 'address_line1' => '1 Main St', 'city' => 'Austin', 'postal_code' => '73301', 'country' => 'US' ) );
		$sent = $this->send();
		$this->assertSame( Ad_Submission::AWAITING_PAYMENT, $sent->status );
		$pay = Ad_Submission_Manager::get_instance()->pay_now( $sent );
		$this->assertSame( 99.99, $pay['amount_money'] );

		$customer = array();
		list( $response, $session ) = $this->checkout( $pay, $this->review_billing(), $customer );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertSame( '9999', $session['line_items'][0]['price_data']['unit_amount'], 'Stripe charges $99.99, not $100.00.' );
		$this->assertSame( 'Pay online', $session['line_items'][0]['price_data']['product_data']['name'], 'The payment page names the ad, not "100 credits".' );
		$this->assertSame( 'cus_test_1', $session['customer'], 'Stripe pre-fills from the buyer\'s Customer.' );
		$this->assertSame( 'asha@example.test', $customer['email'] );
		$this->assertSame( 'US', $customer['address']['country'], 'The country is the member\'s, not guessed by Stripe.' );
		$this->assertSame( '1 Main St', $customer['address']['line1'], 'The Profile address reaches the checkout.' );

		$this->paid( 9999 );
		$after = Ad_Submission_Manager::get_instance()->get( (int) $sent->id );
		$this->assertSame( 'pending', $after->status, 'fund_awaiting() sent the ad to review.' );
		$this->assertSame( 0, $this->balance(), 'The $99.99 credited is exactly the $99.99 held: $0.00 left.' );
	}

	public function test_below_the_minimum_pays_ten_and_leaves_exactly_5_01(): void {
		global $wpdb;
		$wpdb->update( $wpdb->prefix . 'wbam_packages', array( 'price' => 99.99 ), array( 'id' => $this->package_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->fund( 9500 ); // $95.00.
		$sent = $this->send();
		$pay  = Ad_Submission_Manager::get_instance()->pay_now( $sent );
		$this->assertSame( 4.99, $pay['short'] );
		$this->assertSame( 10.0, $pay['amount'], 'Raised to the $10.00 minimum.' );
		$this->assertTrue( $pay['minimum'] );
		$this->assertSame( 'The smallest online payment is $10.00, so $5.01 stays in your Balance.', Credits_Bridge::pay_split( 99.99, $pay['balance'], $pay['amount'], $pay['minimum'] )['rest'], 'Said on Review before paying.' );

		list( $response, $session ) = $this->checkout( $pay, $this->review_billing() );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( '1000', $session['line_items'][0]['price_data']['unit_amount'] );
		$this->paid( 1000 );
		$this->assertSame( 'pending', Ad_Submission_Manager::get_instance()->get( (int) $sent->id )->status );
		$this->assertSame( 501, $this->balance(), '$95.00 + $10.00 - $99.99 = $5.01.' );
	}

	public function test_an_older_sdk_still_takes_whole_credits(): void {
		add_filter( 'wbam_pro_exact_checkout', '__return_false' );
		$pay = Credits_Bridge::online_payment( (int) $this->advertiser->id, 99.99 );
		$cfg = Credits_Bridge::online_checkout_config();
		remove_filter( 'wbam_pro_exact_checkout', '__return_false' );
		$this->assertFalse( $cfg['exact'], 'portal.js quotes whole credits too.' );
		$this->assertArrayNotHasKey( 'amount_money', $pay, 'Not sent to an SDK that does not take it.' );
		$this->assertSame( 100, $pay['credits'] );
		$this->assertSame( 100.0, $pay['amount'] );

		// What an older SDK reads from the body: credits only, still a valid whole-credit checkout.
		list( $response, $session ) = $this->checkout( $pay, $this->review_billing() );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertSame( '10000', $session['line_items'][0]['price_data']['unit_amount'] );
		$this->paid( 10000 );
		$this->assertSame( 10000, $this->balance() );
	}

	public function test_a_revenue_row_for_a_deleted_order_still_names_it(): void {
		global $wpdb;
		$this->fund( 10000 );
		$sent = $this->send();
		$this->assertSame( 'pending', $sent->status );
		// The order's row is gone; its money rows stay.
		$wpdb->delete( $wpdb->prefix . 'wbam_campaigns', array( 'id' => (int) $sent->campaign_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$day   = wp_date( 'Y-m-d' );
		$found = '';
		foreach ( Revenue_Query::recent( $day, $day, 50 ) as $row ) {
			if ( 'campaign' === $row['item_type'] && (int) $row['item_id'] === (int) $sent->campaign_id ) {
				$found = $row['item_title'];
			}
		}
		$this->assertSame( sprintf( 'Order #%d (deleted)', (int) $sent->campaign_id ), $found, 'Never a blank name.' );
	}

	public function test_owner_approve_confirm_for_a_budget_says_it_runs_on_the_budget(): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'wbam_packages',
			array(
				'name'              => 'Online pay flat',
				'price'             => 0,
				'price_per_unit'    => 0.50,
				'clicks_limit'      => 100,
				'pricing_model'     => 'cpc',
				'status'            => 'active',
				'requires_approval' => 1,
				'created_at'        => current_time( 'mysql' ),
			)
		);
		$package    = \WBAM_Pro\Modules\Packages\Package_Manager::get_instance()->get( (int) $wpdb->insert_id );
		$this->fund( 10000 );
		$submission = Ad_Submission_Manager::get_instance()->submit_ad( $this->advertiser->id, array( 'title' => 'Clicks', 'ad_type' => 'image', 'image_url' => self::own_image_url( (int) $this->advertiser->id ), 'link_url' => 'https://example.com' ), (int) $package->id );
		$confirm    = Ad_Submission_Manager::get_instance()->approve_confirm( $submission, false, $package, $this->advertiser, '' );
		$this->assertStringContainsString( 'runs on its $50.00 budget', $confirm );
		$this->assertStringNotContainsString( 'kept as payment', $confirm, 'A budget is not a payment.' );
	}

	public function test_deleting_an_ad_waiting_for_payment_moves_no_money(): void {
		$this->fund( 500 );
		$sent = $this->send();
		$this->assertSame( Ad_Submission::AWAITING_PAYMENT, $sent->status );

		wp_delete_post( (int) $sent->ad_id, true );

		$this->assertSame( 500, $this->balance(), 'Nothing was held, so nothing moves.' );
		$this->assertSame( 0.0, Revenue_Ledger::net_charged( (int) $this->advertiser->id, 'campaign', (int) $sent->campaign_id ) );
		$this->assertSame( 'cancelled', Ad_Submission_Manager::get_instance()->get( (int) $sent->id )->status );
		$this->fund( 5000 );
		$this->assertSame( 5500, $this->balance(), 'A later payment holds nothing for the deleted ad.' );
	}
}
