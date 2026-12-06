<?php
/**
 * QA step 4 findings on the advertiser order (card 10579111511):
 *
 * - A managed (billed offline) account sees a live per-click or per-view
 *   order's delivery, never its money.
 * - An order's ad comes only from its own versions: the owner cannot point
 *   an order at an ad from another order or a site ad (admin form, REST).
 * - Deleting an order that held money says what came back, or that it ended.
 * - Taking down a live ad says "Take down ad", and its email has a takedown
 *   footer, not the "not approved" one.
 *
 * Owner decision D5 (max_ads is per order, never a cap on orders) is in
 * test-package-limit-shown-early.php.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Pro_Admin;
use WBAM_Pro\Core\Template_Loader;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Campaigns\Campaign;
use WBAM_Pro\Modules\Campaigns\Campaign_Manager;

/**
 * @group pro
 */
class Test_Order_QA_Step4_Findings extends Pro_Test_Case {

	private int $user;
	private object $advertiser;
	private int $package_id;

	public function set_up(): void {
		parent::set_up();
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_packages WHERE name LIKE 'QA4 %'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $this->user );
		Advertiser_Manager::get_instance()->update_status( (int) $this->advertiser->id, 'active' );
		$this->advertiser = Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'wbam_packages',
			array(
				'name'              => 'QA4 flat',
				'price'             => 25.00,
				'pricing_model'     => 'flat',
				'status'            => 'active',
				'requires_approval' => 1,
				'duration_days'     => 30,
				'max_ads'           => 3,
				'created_at'        => current_time( 'mysql' ),
			)
		);
		$this->package_id = (int) $wpdb->insert_id;
		\Wbcom\Credits\Credits::topup( 'wbam-pro', $this->user, 100000, 'seed' );
		self::flush_credits_balance_cache();
	}

	private function send( string $title, int $order_id = 0 ) {
		$sent = Ad_Submission_Manager::get_instance()->submit_ad(
			$this->advertiser->id,
			array(
				'title'     => $title,
				'ad_type'   => 'image',
				'image_url' => self::own_image_url( (int) $this->advertiser->id ),
				'link_url'  => 'https://example.com',
			),
			$order_id ? 0 : $this->package_id,
			$order_id ? array( 'order_id' => $order_id ) : array()
		);
		$this->assertNotWPError( $sent );
		return $sent;
	}

	/** Finding 1: managed sees "0 of 500 clicks", not "$0.00 of $250.00 spent". */
	public function test_a_managed_account_sees_delivery_not_money(): void {
		$clicks = new Campaign( (object) array( 'pricing_model' => 'cpc', 'budget' => 250, 'price_per_unit' => 0.50, 'clicks' => 0, 'status' => 'active' ) );
		$this->assertSame( 'Delivered 0 of 500 clicks', $clicks->progress( false )['text'] );
		$this->assertStringNotContainsString( '$', $clicks->progress( false )['text'] );
		$this->assertSame( '$0.00 of $250.00 spent', $clicks->progress()['text'], 'Negative case: an advertiser who pays still sees the money.' );

		$views = new Campaign( (object) array( 'pricing_model' => 'cpm', 'budget' => 40, 'price_per_unit' => 2.00, 'impressions' => 1200, 'status' => 'active' ) );
		$this->assertSame( 'Delivered 1,200 of 20,000 views', $views->progress( false )['text'] );

		$capped = new Campaign( (object) array( 'pricing_model' => 'cpc', 'budget' => 250, 'price_per_unit' => 0.50, 'clicks_limit' => 300, 'clicks' => 7, 'status' => 'active' ) );
		$this->assertSame( 'Delivered 7 of 300 clicks', $capped->progress( false )['text'], 'The order\'s own limit wins.' );

		// My ads and Overview read ad_states(), which passes the advertiser's billing.
		$src = (string) file_get_contents( WBAM_PRO_PATH . 'includes/Modules/AdSubmissions/class-ad-submission-manager.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$this->assertSame( 2, substr_count( $src, '$campaign->progress( $show_money )' ) );
		$this->assertStringNotContainsString( '$campaign->progress();', $src );
	}

	/** The 94/335 case: a pending order cannot take a live ad of another order. */
	public function test_an_order_cannot_take_another_orders_ad(): void {
		$admin = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$live  = $this->send( 'Order 91 live ad' );
		$wait  = $this->send( 'Order 94 own ad' );
		$this->assertNotSame( (int) $live->campaign_id, (int) $wait->campaign_id );
		wp_set_current_user( $admin );
		$manager = Campaign_Manager::get_instance();

		$refused = $manager->update( (int) $wait->campaign_id, array( 'ad_id' => (int) $live->ad_id ) );
		$this->assertWPError( $refused, 'Old: saved, and both orders pointed at one ad.' );
		$this->assertSame( 'wbam_campaign_ad_not_its_own', $refused->get_error_code() );
		$this->assertStringContainsString( 'another order (#' . (int) $live->campaign_id . ')', $refused->get_error_message() );
		$this->assertSame( (int) $wait->ad_id, (int) $manager->get( (int) $wait->campaign_id )->ad_id, 'Nothing moved.' );
		$this->assertSame( (int) $live->campaign_id, (int) get_post_meta( (int) $live->ad_id, '_wbam_campaign_id', true ), 'The live ad still bills its own order.' );

		// A site ad is refused too.
		$site = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish', 'post_author' => $admin ) );
		$this->assertWPError( $manager->update( (int) $wait->campaign_id, array( 'ad_id' => $site ) ) );

		// Negative case: the order's own new version saves.
		$version = $this->send( 'Order 94 version 2', (int) $wait->campaign_id );
		$this->assertNotWPError( $manager->update( (int) $wait->campaign_id, array( 'ad_id' => (int) $version->ad_id ) ) );
		$this->assertSame( (int) $version->ad_id, (int) $manager->get( (int) $wait->campaign_id )->ad_id );

		// The REST update reaches the same gate.
		$request = new \WP_REST_Request( 'PUT', '/wbam-pro/v1/campaigns/' . (int) $wait->campaign_id );
		$request->set_url_params( array( 'id' => (int) $wait->campaign_id ) );
		$request->set_body_params( array( 'ad_id' => (int) $live->ad_id ) );
		$this->assertSame( 409, rest_do_request( $request )->get_status() );
		$this->assertSame( (int) $version->ad_id, (int) $manager->get( (int) $wait->campaign_id )->ad_id );
	}

	/** Finding 5: deleting an order that held money says what came back. */
	public function test_order_delete_notice_says_what_came_back(): void {
		$_GET = array(
			'message'     => 'campaign_cancelled_kept',
			'wbam_amount' => '25',
		);
		$method = new \ReflectionMethod( Pro_Admin::class, 'display_admin_notices' );
		ob_start();
		$method->invoke( new Pro_Admin() );
		$this->assertStringContainsString( 'Order cancelled and kept: $25.00 returned to the Balance.', ob_get_clean() );

		$_GET = array( 'message' => 'campaign_kept_ended' );
		ob_start();
		$method->invoke( new Pro_Admin() );
		$this->assertStringContainsString( 'Order kept: it already ended', ob_get_clean(), 'Old: "Action failed" for an ended order.' );
		$_GET = array();
	}

	/** Finding 6: a takedown says "Take down ad", and its email has a takedown footer. */
	public function test_takedown_words_on_the_form_and_the_email(): void {
		global $wpdb;
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$sent = $this->send( 'Live ad to take down' );
		$wpdb->update( $wpdb->prefix . 'wbam_ad_submissions', array( 'status' => 'approved' ), array( 'id' => (int) $sent->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$form = new \ReflectionMethod( Pro_Admin::class, 'render_submission_action_form' );
		ob_start();
		$form->invoke( new Pro_Admin(), (int) $sent->id, 'reject' );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Take down ad', $html );
		$this->assertStringNotContainsString( 'Reject submission', $html, 'Old: the takedown form said "Reject submission".' );

		$pending = $this->send( 'Waiting ad' );
		ob_start();
		$form->invoke( new Pro_Admin(), (int) $pending->id, 'reject' );
		$this->assertStringContainsString( 'Reject submission', (string) ob_get_clean(), 'Negative case: a review still rejects.' );

		$vars = array(
			'user'       => get_userdata( $this->user ),
			'advertiser' => $this->advertiser,
			'ad'         => get_post( (int) $sent->ad_id ),
			'submission' => $sent,
			'reason'     => 'Link broken',
			'money_line' => '',
			'site_name'  => 'Site',
		);
		$down = (string) Template_Loader::load_template( 'emails/ad-rejected', $vars + array( 'taken_down' => true ), true );
		$this->assertStringNotContainsString( 'Common reasons an ad is not approved', $down );
		$this->assertStringContainsString( 'takes a live ad down', $down );
		$not = (string) Template_Loader::load_template( 'emails/ad-rejected', $vars + array( 'taken_down' => false ), true );
		$this->assertStringContainsString( 'Common reasons an ad is not approved', $not );
	}
}
