<?php
/**
 * A brand-new advertiser's first purchase (card 10579111511): no
 * "Balance is low" for the package hold they just placed, the Balance
 * page finds the draft saved while short once it is covered, the
 * package picked before sign-up is kept until the first ad is sent, and
 * every email greets by one name.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Core\Revenue_Ledger;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;
use WBAM_Pro\Modules\Notifications\Email_Notifications;

/**
 * @group pro
 */
class Test_First_Purchase_Journey extends Pro_Test_Case {

	private int $user;
	private object $advertiser;
	private int $package_id;

	public function set_up(): void {
		parent::set_up();
		$this->user       = (int) self::factory()->user->create(
			array(
				'role'         => 'subscriber',
				'display_name' => 'Rosa Lopez',
			)
		);
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $this->user );
		Advertiser_Manager::get_instance()->update( (int) $this->advertiser->id, array( 'company_name' => "Rosa's Bakery" ) );
		Advertiser_Manager::get_instance()->update_status( (int) $this->advertiser->id, 'active' );
		$this->advertiser = Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id );

		global $wpdb;
		$wpdb->insert(
			$wpdb->prefix . 'wbam_packages',
			array(
				'name'          => 'Journey Starter',
				'price'         => 25.00,
				'pricing_model' => 'flat',
				'status'        => 'active',
				'created_at'    => current_time( 'mysql' ),
			)
		);
		$this->package_id = (int) $wpdb->insert_id;
	}

	private function submit() {
		return Ad_Submission_Manager::get_instance()->submit_ad(
			$this->advertiser->id,
			array(
				'title'      => 'Fresh bread every morning',
				'ad_type'    => 'image',
				'image_url'  => self::own_image_url( (int) $this->advertiser->id ),
				'link_url'   => 'https://example.com',
				'placements' => array( (string) array_key_first( wbam_pro_get_selectable_placements() ) ),
			),
			$this->package_id
		);
	}

	public function test_no_low_balance_alert_for_the_hold_just_placed(): void {
		\Wbcom\Credits\Credits::topup( 'wbam-pro', $this->user, 2500, 'seed' );
		$fired = 0;
		$count = static function () use ( &$fired ) {
			++$fired;
		};
		add_action( 'wbam_advertiser_low_balance', $count );

		$this->assertNotWPError( $this->submit() );
		$this->assertSame( 0, $fired, 'The package hold at send leaves $0, but that is the advertiser\'s own choice.' );

		// Negative case: a real spend that leaves the Balance low still warns.
		\Wbcom\Credits\Credits::topup( 'wbam-pro', $this->user, 500, 'seed' );
		Credits_Bridge::charge( (int) $this->advertiser->id, 1.00, 1, 'spend', false, Revenue_Ledger::SOURCE_CAMPAIGN_SPEND );
		$this->assertSame( 1, $fired, 'Spending still warns.' );

		remove_action( 'wbam_advertiser_low_balance', $count );
	}

	public function test_a_zero_balance_order_waits_for_payment_then_goes_to_review(): void {
		// The site takes payment online (Rosa's walk: Stripe). Owner decision D1:
		// the ad is sent as Awaiting payment, never kept as a draft.
		add_filter( 'wbam_pro_can_purchase_credits', '__return_true' );
		$fired = 0;
		$count = static function () use ( &$fired ) {
			++$fired;
		};
		add_action( 'wbam_advertiser_low_balance', $count );

		$sent = $this->submit();
		$this->assertNotWPError( $sent, 'A $0 account can still send its order.' );
		$this->assertSame( \WBAM_Pro\Modules\AdSubmissions\Ad_Submission::AWAITING_PAYMENT, $sent->status );
		$this->assertEqualsWithDelta( 25.0, Ad_Submission_Manager::get_instance()->submission_cost( $sent ), 0.001, 'It needs the whole price.' );

		\Wbcom\Credits\Credits::topup( 'wbam-pro', $this->user, 2500, 'top-up' );
		$after = Ad_Submission_Manager::get_instance()->get( (int) $sent->id );
		remove_filter( 'wbam_pro_can_purchase_credits', '__return_true' );
		remove_action( 'wbam_advertiser_low_balance', $count );

		$this->assertSame( 'pending', $after->status, 'Paid: it went to review on its own.' );
		$this->assertEqualsWithDelta( 25.0, Revenue_Ledger::net_charged( (int) $this->advertiser->id, 'campaign', (int) $after->campaign_id ), 0.001, 'Held once, on the order.' );
		$this->assertSame( 0, $fired, 'No "Balance is low" for the hold the payment just funded.' );
	}

	public function test_signup_package_is_forgotten_at_the_first_order(): void {
		update_user_meta( $this->user, '_wbam_signup_package', $this->package_id );
		\Wbcom\Credits\Credits::topup( 'wbam-pro', $this->user, 2500, 'seed' );

		$this->assertNotWPError( $this->submit() );
		$this->assertSame( '', get_user_meta( $this->user, '_wbam_signup_package', true ) );
	}

	public function test_every_email_greets_by_one_name(): void {
		$user = get_user_by( 'id', $this->user );
		$this->assertSame( "Rosa's Bakery", Email_Notifications::greeting_name( array( 'user' => $user ) ), 'From the user alone.' );
		$this->assertSame( "Rosa's Bakery", Email_Notifications::greeting_name( array( 'advertiser' => $this->advertiser ) ), 'From the advertiser.' );

		$member = get_user_by( 'id', (int) self::factory()->user->create( array( 'display_name' => 'Sam Park' ) ) );
		$this->assertSame( 'Sam Park', Email_Notifications::greeting_name( array( 'user' => $member ) ), 'No advertiser profile: the person\'s name.' );

		// No template greets by the raw WordPress display name any more.
		$bad = array();
		foreach ( (array) glob( rtrim( WBAM_PRO_PATH, '/' ) . '/templates/emails/*.php' ) as $file ) {
			if ( preg_match( '/Hi %(1\$)?s[^;]{0,400}?\$user->display_name/s', (string) file_get_contents( $file ) ) ) {
				$bad[] = basename( $file );
			}
		}
		$this->assertSame( array(), $bad );
	}
}
