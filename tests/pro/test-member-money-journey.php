<?php
/**
 * Self-serve journey fixes (card 10578838872, QA matrix 2026-12-06).
 *
 * Each case fails on the old code:
 * - B7: links on the page after an "Ad updated" notice kept &wbam_notice=,
 *   so the next screen showed the notice again.
 * - B14/B15: a paused ad counted as Live, a not-approved one as Ended.
 * - D8: the Funds added email linked an unsigned receipt that a signed-out
 *   member could not open.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;

class Test_Member_Money_Journey extends Pro_Test_Case {

	private int $user;
	private object $advertiser;
	private string $uri = '';

	public function set_up(): void {
		parent::set_up();
		$this->uri  = (string) ( $_SERVER['REQUEST_URI'] ?? '' );
		$this->user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$row              = Advertiser_Manager::get_instance()->get_or_create( $this->user );
		Advertiser_Manager::get_instance()->update_status( (int) $row->id, 'active' );
		$this->advertiser = Advertiser_Manager::get_instance()->get( (int) $row->id );
		wp_set_current_user( $this->user );
	}

	public function tear_down(): void {
		unset( $_GET['tab'], $_GET['wbam_notice'] );
		$_SERVER['REQUEST_URI'] = $this->uri;
		parent::tear_down();
	}

	private function ad( string $status ): int {
		$ad = (int) self::factory()->post->create(
			array(
				'post_type'   => 'wbam-ad',
				'post_author' => $this->user,
				'post_status' => 'publish',
			)
		);
		update_post_meta( $ad, '_wbam_advertiser_id', (string) $this->advertiser->id );
		update_post_meta( $ad, '_wbam_status', $status );
		return $ad;
	}

	public function test_notice_args_do_not_follow_the_links(): void {
		$_SERVER['REQUEST_URI'] = '/advertiser-dashboard/?tab=ads&wbam_notice=ad-updated&wbam_ad=5';
		$_GET['tab']            = 'ads';
		$_GET['wbam_notice']    = 'ad-updated';
		$html                   = do_shortcode( '[wbam_advertiser_dashboard]' );
		$this->assertStringNotContainsString( 'wbam_notice=', $html, 'No link carries the one-shot notice to the next screen.' );
	}

	public function test_paused_and_not_approved_have_their_own_views(): void {
		$this->ad( 'active' );
		$this->ad( 'paused' );
		$this->ad( 'rejected' );

		$counts = Ad_Submission_Manager::get_instance()->ad_group_counts( (int) $this->advertiser->id );
		$this->assertSame( 1, $counts['live'], 'A paused ad is not live.' );
		$this->assertSame( 1, $counts['paused'] );
		$this->assertSame( 1, $counts['not_approved'] );
		$this->assertSame( 0, $counts['ended'], 'Not approved is not Ended.' );
	}

	public function test_funds_added_email_links_a_signed_receipt(): void {
		$sent = array();
		add_filter(
			'pre_wp_mail',
			function ( $short, $atts ) use ( &$sent ) {
				$sent[] = $atts;
				return true;
			},
			10,
			2
		);
		$this->snapshot_options( array( 'wbam_page_advertiser_dashboard' ) );
		update_option( 'wbam_page_advertiser_dashboard', self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_content' => '[wbam_advertiser_dashboard]' ) ) );
		\WBAM_Pro\Core\Credits_Bridge::topup( (int) $this->advertiser->id, 30, 'Bank transfer WBAM-1-TEST' );
		\WBAM_Pro\Modules\Notifications\Email_Notifications::get_instance()->send_wallet_credit_notification( $this->user, 30 );

		$bodies = implode( "\n", wp_list_pluck( $sent, 'message' ) );
		$this->assertMatchesRegularExpression( '#receipt=\d+(&|&amp;|&\#038;)expires=\d+(&|&amp;|&\#038;)sig=#', $bodies, 'The receipt link opens signed out.' );
	}
	/**
	 * D14: "Last 30 days" was 31 days on the member screen and CSV, 30 in admin.
	 */
	public function test_last_30_days_is_30_days(): void {
		$p = \WBAM_Pro\Modules\Analytics\Analytics_Scope::member_period( 30 );
		$this->assertSame( 29 * DAY_IN_SECONDS, strtotime( $p['end'] ) - strtotime( $p['start'] ), '30 days counting today.' );
		$this->assertSame( DAY_IN_SECONDS, strtotime( $p['start'] ) - strtotime( $p['prev_end'] ) );
	}

	/**
	 * B22: the owner's sample reference "WBAM-..." showed literally.
	 */
	public function test_payment_instructions_name_the_real_reference(): void {
		$this->snapshot_options( array( 'wbam_pro_settings' ) );
		\WBAM_Pro\Core\Settings_Helper::update( 'payment_instructions', 'Pay Example Bank. Use your reference (WBAM-...).' );
		$this->assertSame( 'Pay Example Bank. Use your reference (WBAM-7-ABCD).', \WBAM_Pro\Modules\Advertisers\Topup_Requests::instructions( 'WBAM-7-ABCD' ) );
		$this->assertSame( 'Pay Example Bank. Use your reference (WBAM-...).', \WBAM_Pro\Modules\Advertisers\Topup_Requests::instructions() );
	}
}
