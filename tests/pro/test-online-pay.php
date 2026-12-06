<?php
/**
 * Paying the rest of an order online (card 10579111511, owner decision D1):
 * the Balance is used first, the shortfall is paid through the SDK's top-up
 * checkout in whole credits (at least the minimum), the ad waits as Awaiting
 * payment, and fund_awaiting() sends it to review once the payment lands.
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
				'image_url' => 'https://example.com/x.png',
				'link_url'  => 'https://example.com',
			),
			$this->package_id
		);
	}

	public function test_shortfall_is_whole_credits_and_at_least_the_minimum(): void {
		$this->fund( 1000 ); // $10.00 Balance.
		$id  = (int) $this->advertiser->id;
		$pay = Credits_Bridge::online_payment( $id, 25.00 );
		$this->assertNotNull( $pay );
		$this->assertSame( 15.0, $pay['short'], 'The Balance is used first.' );
		$this->assertSame( 15, $pay['credits'] );
		$this->assertSame( 15.0, $pay['amount'] );
		$this->assertSame( array( 'stripe' ), array_keys( $pay['gateways'] ), 'Only available gateways.' );
		$this->assertStringEndsWith( '/wbcom-credits/v1/wbam-pro/checkout/', $pay['checkout'] );

		$this->assertSame( 16, Credits_Bridge::online_payment( $id, 25.01 )['credits'], 'A part credit rounds up.' );
		$small = Credits_Bridge::online_payment( $id, 13.25 );
		$this->assertSame( 3.25, $small['short'] );
		$this->assertSame( Credits_Bridge::MIN_TOPUP_CREDITS, $small['credits'], 'The SDK minimum applies.' );
		$this->assertSame( 10.0, $small['amount'] );

		// Negative cases: nothing due, no online gateway, a managed advertiser.
		$this->assertNull( Credits_Bridge::online_payment( $id, 10.00 ), 'The Balance covers it: no payment, no Send and pay.' );
		update_option( 'wbcom_credits_gateway_settings_wbam-pro', array() );
		$this->assertNull( Credits_Bridge::online_payment( $id, 25.00 ), 'No Stripe or PayPal: no online payment.' );
		update_option( 'wbcom_credits_gateway_settings_wbam-pro', array( 'stripe' => array( 'enabled' => 1, 'mode' => 'test', 'secret_key_test' => 'sk_test_placeholder' ) ) );
		Advertiser_Manager::get_instance()->update( $id, array( 'billing_mode' => 'managed' ) );
		$this->assertNull( Credits_Bridge::online_payment( $id, 25.00 ), 'Managed: no money.' );
	}

	public function test_short_order_waits_pay_now_recomputes_and_payment_sends_it_once(): void {
		$sent = $this->send();
		$this->assertSame( Ad_Submission::AWAITING_PAYMENT, $sent->status );
		$manager = Ad_Submission_Manager::get_instance();
		$pay     = $manager->pay_now( $sent );
		$this->assertSame( 25, $pay['credits'] );
		$this->assertStringContainsString( 'wbam_pay=return', $pay['return_url'] );
		$this->assertStringContainsString( 'wbam_ad=' . (int) $sent->ad_id, $pay['return_url'] );

		// A partial top-up: Pay now asks only for the rest.
		$this->fund( 1200 );
		$this->assertSame( Ad_Submission::AWAITING_PAYMENT, $manager->get( (int) $sent->id )->status, 'Not covered yet.' );
		$this->assertSame( 13, $manager->pay_now( $manager->get( (int) $sent->id ) )['credits'] );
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

	public function test_cents_round_up_to_a_whole_credit_and_the_rest_stays_in_the_balance(): void {
		// The SDK sells whole credits (1 credit = 1 currency unit here): a $99.99 shortfall pays $100.00.
		$pay = Credits_Bridge::online_payment( (int) $this->advertiser->id, 99.99 );
		$this->assertSame( 99.99, $pay['short'] );
		$this->assertSame( 100, $pay['credits'] );
		$this->assertSame( 100.0, $pay['amount'] );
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
		$submission = Ad_Submission_Manager::get_instance()->submit_ad( $this->advertiser->id, array( 'title' => 'Clicks', 'ad_type' => 'image', 'image_url' => 'https://example.com/x.png', 'link_url' => 'https://example.com' ), (int) $package->id );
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
