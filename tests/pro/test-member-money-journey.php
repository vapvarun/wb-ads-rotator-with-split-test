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

	private function ad( string $status, string $post_status = '' ): int {
		$ad = (int) self::factory()->post->create(
			array(
				'post_type'   => 'wbam-ad',
				'post_author' => $this->user,
				// A rejected ad that never ran is still pending; one taken down after it ran is published.
				'post_status' => '' !== $post_status ? $post_status : ( 'rejected' === $status ? 'pending' : 'publish' ),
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
		$this->ad( 'rejected', 'publish' ); // Taken down after it ran (card 10579111511).

		$counts = Ad_Submission_Manager::get_instance()->ad_group_counts( (int) $this->advertiser->id );
		$this->assertSame( 1, $counts['live'], 'A paused ad is not live.' );
		$this->assertSame( 1, $counts['paused'] );
		$this->assertSame( 1, $counts['not_approved'], 'A taken-down ad is not "Not approved".' );
		$this->assertSame( 1, $counts['ended'], 'Not approved is not Ended; a takedown is.' );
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
	/**
	 * B10: a plan's first period read "Membership plan: Starter" on Balance
	 * and "Starter, first period" on Membership; old rows read the new words.
	 */
	public function test_plan_rows_use_the_membership_words(): void {
		$this->assertSame( 'Starter, first period', \WBAM_Pro\Core\Ledger_Row::display_note( 'Membership plan: Starter' ) );
		$this->assertSame( 'Starter, renewal', \WBAM_Pro\Core\Ledger_Row::display_note( 'Membership renewal: Starter' ) );
		$this->assertSame( 'Switched to Starter', \WBAM_Pro\Core\Ledger_Row::display_note( 'Plan switch charge: Starter' ) );
		$this->assertSame( 'Unused part of Pro', \WBAM_Pro\Core\Ledger_Row::display_note( 'Plan switch refund: Pro -> Starter' ) );
	}

	/**
	 * B23: a receipt for an approved hold still said "Held for review: X".
	 */
	public function test_receipt_for_an_approved_hold_reads_paid(): void {
		global $wpdb;
		\WBAM_Pro\Core\Credits_Bridge::topup( (int) $this->advertiser->id, 100, 'Seed' );
		$ad = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad' ) );
		\WBAM_Pro\Core\Credits_Bridge::charge( (int) $this->advertiser->id, 30, $ad, Ad_Submission_Manager::held_note( 'Winter sale' ), false, \WBAM_Pro\Core\Revenue_Ledger::SOURCE_AD_PACKAGE );
		$rows = \WBAM_Pro\Core\Credits_Bridge::query_ledger( array( 'user_id' => $this->user, 'limit' => 1 ) );
		$wpdb->insert( $wpdb->prefix . 'wbam_ad_submissions', array( 'advertiser_id' => (int) $this->advertiser->id, 'ad_id' => $ad, 'status' => 'approved' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$receipt = \WBAM_Pro\Modules\Advertisers\Advertiser_Documents::receipt_data( \WBAM_Pro\Core\Credits_Bridge::get_ledger_entry( (int) $rows[0]->id ) );
		$this->assertSame( 'Winter sale', $receipt['description'] );
		$this->assertSame( 'Paid', $receipt['type_label'] );
		$this->assertSame( 'Paid from your Balance', $receipt['total_label'] );
	}

	/**
	 * D4/D12: CSV money is one plain format with the currency's decimals.
	 */
	public function test_csv_money_has_two_decimals(): void {
		$this->assertSame( '40.00', wbam_pro_csv_money( 40 ) );
		$this->assertSame( '0.01', wbam_pro_csv_money( '0.01' ) );
		$this->assertSame( '1450.50', wbam_pro_csv_money( 1450.5 ) );
	}
	/**
	 * Membership step 2: the plan-change email names what was paid today, as the dialog did.
	 */
	public function test_plan_change_email_states_the_net(): void {
		$html = \WBAM_Pro\Modules\Notifications\Email_Notifications::get_template(
			'subscription-switched',
			array(
				'user_name'      => 'Jo',
				'old_plan_name'  => 'Pro',
				'new_plan_name'  => 'Starter',
				'charge_display' => wbam_format_price( 9 ),
				'refund_amount'  => 5,
				'refund_display' => wbam_format_price( 5 ),
				'net_amount'     => 4.0,
				'renewal_date'   => 'January 4, 2027',
			)
		);
		$this->assertMatchesRegularExpression( '#Paid today</th>\s*<td><strong>' . preg_quote( esc_html( wbam_format_price( 4 ) ), '#' ) . '#', $html );
	}
}
