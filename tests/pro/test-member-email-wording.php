<?php
/**
 * Member emails use the words and links of the screens (card 10578516452):
 * statuses from Status_Labels, money as Paid / Held / Released, one primary
 * button that opens the current screen (My Ads, Balance, Classifieds,
 * Inbox), no "credits", no em dash, no ?tab=campaigns or ?tab=reviews.
 *
 * Every mail is captured at pre_wp_mail, after wbam_email_before_send, so
 * the assertions read what the member really receives.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Advertisers\Topup_Requests;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;
use WBAM_Pro\Modules\Classifieds\Classified_Manager;
use WBAM_Pro\Modules\Notifications\Email_Notifications;

class Test_Member_Email_Wording extends Pro_Test_Case {

	private array $sent = array();
	private int $user;
	private object $advertiser;
	private int $package_id;
	private string $dashboard;

	public function set_up(): void {
		parent::set_up();
		$this->snapshot_options( array( 'wbam_credits_payment_method', 'wbam_page_advertiser_dashboard', 'wbam_pro_settings' ) );

		global $wpdb;
		$wpdb->delete( $wpdb->usermeta, array( 'meta_key' => Topup_Requests::META_KEY ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
		$wpdb->delete( $wpdb->prefix . 'wbam_packages', array( 'name' => 'Wording Flat' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			$wpdb->prefix . 'wbam_packages',
			array(
				'name'              => 'Wording Flat',
				'price'             => 49.00,
				'pricing_model'     => 'flat',
				'status'            => 'active',
				'requires_approval' => 1,
				'created_at'        => current_time( 'mysql' ),
			)
		);
		$this->package_id = (int) $wpdb->insert_id;

		$page = (int) self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Advertiser Dashboard',
				'post_content' => '[wbam_advertiser_dashboard]',
			)
		);
		update_option( 'wbam_page_advertiser_dashboard', $page );
		$this->dashboard = (string) get_permalink( $page );

		$this->user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$advertiser       = Advertiser_Manager::get_instance()->get_or_create( $this->user );
		Advertiser_Manager::get_instance()->update_status( (int) $advertiser->id, 'active' );
		$this->advertiser = Advertiser_Manager::get_instance()->get( (int) $advertiser->id );

		$this->sent = array();
		add_filter( 'pre_wp_mail', array( $this, 'capture' ), 10, 2 );
	}

	public function tear_down(): void {
		global $wpdb;
		remove_filter( 'pre_wp_mail', array( $this, 'capture' ), 10 );
		$wpdb->delete( $wpdb->usermeta, array( 'meta_key' => Topup_Requests::META_KEY ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
		$wpdb->delete( $wpdb->prefix . 'wbam_packages', array( 'id' => $this->package_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		parent::tear_down();
	}

	public function capture( $short_circuit, $atts ) {
		$this->sent[] = $atts;
		return true;
	}

	private function fund( int $minor ): void {
		\Wbcom\Credits\Credits::topup( 'wbam-pro', $this->user, $minor, 'seed' );
		self::flush_credits_balance_cache();
		$this->sent = array();
	}

	private function submit( string $title ) {
		$submission = Ad_Submission_Manager::get_instance()->submit_ad(
			$this->advertiser->id,
			array(
				'title'     => $title,
				'ad_type'   => 'image',
				'image_url' => self::own_image_url( (int) $this->advertiser->id ),
				'link_url'  => 'https://example.com',
			),
			$this->package_id
		);
		$this->assertNotWPError( $submission );
		return $submission;
	}

	/** Mails to the advertiser, newest last. */
	private function to_member(): array {
		$email = get_userdata( $this->user )->user_email;
		return array_values(
			array_filter(
				$this->sent,
				static function ( $mail ) use ( $email ) {
					return in_array( $email, (array) $mail['to'], true );
				}
			)
		);
	}

	private function mail_about( string $needle ): array {
		foreach ( array_reverse( $this->to_member() ) as $mail ) {
			if ( false !== stripos( $mail['subject'], $needle ) ) {
				return $mail;
			}
		}
		$this->fail( 'No member email with subject containing "' . $needle . '": ' . implode( ' | ', array_column( $this->sent, 'subject' ) ) );
	}

	private function tab_url( string $tab, array $args = array() ): string {
		return esc_url( add_query_arg( $args, add_query_arg( 'tab', $tab, $this->dashboard ) ) );
	}

	/** The rules every member email follows. */
	private function assert_house_rules( array $mail ): void {
		$text = wp_strip_all_tags( $mail['message'] ) . ' ' . $mail['subject'];
		$this->assertStringNotContainsStringIgnoringCase( 'credit', $text, 'The advertiser never sees "credits".' );
		$this->assertStringNotContainsString( "\u{2014}", $text, 'No em dash.' );
		$this->assertStringNotContainsString( 'tab=campaigns', $mail['message'], 'Campaigns lives in My Ads.' );
		$this->assertStringNotContainsString( 'tab=reviews', $mail['message'], 'There is no Reviews tab.' );
		$this->assertSame( 1, substr_count( $mail['message'], 'class="btn' ), 'One primary button: ' . $mail['subject'] );
	}

	public function test_ad_sent_with_funds_reads_waiting_for_review_and_held(): void {
		$this->fund( 10000 );
		$this->submit( 'Held probe' );

		$mail = $this->mail_about( 'We received your ad' );
		$this->assertStringContainsString( 'Waiting for review', $mail['message'] );
		$this->assertStringContainsString( 'Held: ' . wbam_format_price( 49 ) . ' until the ad is reviewed', $mail['message'] );
		$this->assertStringContainsString( 'href="' . $this->tab_url( 'ads' ) . '"', $mail['message'] );
		$this->assertStringNotContainsString( 'pending review', $mail['message'] );
		$this->assertMatchesRegularExpression( '#<th>Submitted</th>\s*<td>[^<\s][^<]*</td>#', $mail['message'], 'The Submitted row shows the submit date.' );
		$this->assert_house_rules( $mail );
	}

	public function test_ad_approved_reads_live_and_paid_and_opens_my_ads(): void {
		$this->fund( 10000 );
		$submission = $this->submit( 'Approve probe' );
		$this->sent = array();

		$this->assertTrue( Ad_Submission_Manager::get_instance()->approve( $submission->id ) );

		$mail = $this->mail_about( '" is live' );
		$this->assertStringContainsString( 'Your ad is live', $mail['message'] );
		$this->assertStringContainsString( '>Live<', $mail['message'] );
		$this->assertStringContainsString( 'Paid: the ' . wbam_format_price( 49 ) . ' held since the ad was sent', $mail['message'] );
		$this->assertStringContainsString( 'href="' . $this->tab_url( 'ads' ) . '"', $mail['message'] );
		$this->assertStringContainsString( 'href="' . $this->tab_url( 'analytics' ) . '"', $mail['message'] );
		$this->assert_house_rules( $mail );
	}

	public function test_ad_rejected_reads_rejected_and_released(): void {
		$this->fund( 10000 );
		$submission = $this->submit( 'Reject probe' );
		$this->sent = array();

		Ad_Submission_Manager::get_instance()->reject( $submission->id, 'Image text too small.' );

		$mail = $this->mail_about( 'was not approved' );
		$this->assertStringContainsString( '>Not approved<', $mail['message'] );
		$this->assertStringContainsString( wbam_format_price( 49 ) . ' is back in your Balance.', $mail['message'] );
		$this->assertStringContainsString( 'Image text too small.', $mail['message'] );
		$this->assertStringContainsString( 'href="' . $this->tab_url( 'ads', array( 'action' => 'new' ) ) . '"', $mail['message'] );
		// The member's word comes from Status_Labels' ad map, not the admin one.
		$this->assertStringContainsString( '>' . \WBAM_Pro\Core\Status_Labels::get_label( 'ad', 'rejected' ) . '<', $mail['message'] );
		$this->assertStringNotContainsString( '>' . \WBAM_Pro\Core\Status_Labels::get_label( 'ad_submission', 'rejected' ) . '<', $mail['message'] );
		$this->assert_house_rules( $mail );

		// The owner's notice after the reject names whose Balance, not "your".
		$owner_line = Ad_Submission_Manager::money_line( $submission->id, true );
		$this->assertStringContainsString( 'is back in their Balance.', $owner_line );
		$this->assertStringNotContainsString( 'your Balance', $owner_line );
	}

	public function test_changes_requested_reads_the_screen_words_and_opens_the_editor(): void {
		$this->fund( 10000 );
		$submission = $this->submit( 'Changes probe' );
		$this->sent = array();

		Email_Notifications::get_instance()->send_ad_changes_requested( Ad_Submission_Manager::get_instance()->get( $submission->id ), 'Use a 728x90 image.' );

		$mail = $this->mail_about( 'Changes requested' );
		$this->assertStringContainsString( '>Changes requested<', $mail['message'] );
		$this->assertStringContainsString( 'What to change', $mail['message'] );
		$this->assertStringContainsString( 'Edit the ad and save it to send it back for review.', $mail['message'] );
		$this->assertStringContainsString( 'href="' . $this->tab_url( 'ads', array( 'action' => 'edit', 'ad_id' => $submission->ad_id ) ) . '"', $mail['message'] );
		$this->assertStringNotContainsString( 'Submission ID', $mail['message'] );
		$this->assert_house_rules( $mail );
	}

	public function test_ad_sent_short_on_a_manual_site_quotes_its_request_in_one_email(): void {
		update_option( 'wbam_credits_payment_method', 'manual' );
		$this->fund( 1000 );

		$submission = $this->submit( 'Short probe' );
		$this->assertSame( Ad_Submission::AWAITING_PAYMENT, $submission->status );
		$request = Topup_Requests::get( $this->user );

		$member = $this->to_member();
		$this->assertCount( 1, $member, 'One event, one email: ' . implode( ' | ', array_column( $member, 'subject' ) ) );
		$this->assertStringContainsString( 'Waiting for payment', $member[0]['message'] );
		$this->assertStringContainsString( 'You requested ' . wbam_format_price( 39 ) . ', reference ' . $request['reference'], wp_strip_all_tags( $member[0]['message'] ) );
		$this->assertStringContainsString( 'href="' . $this->tab_url( 'wallet' ) . '"', $member[0]['message'] );
		$this->assert_house_rules( $member[0] );
	}

	public function test_ad_sent_short_without_a_request_says_what_to_pay(): void {
		$this->fund( 1000 );
		$submission = $this->submit( 'Short probe two' );
		$submission = Ad_Submission_Manager::get_instance()->get( $submission->id );
		$submission->status = Ad_Submission::AWAITING_PAYMENT;
		$this->sent         = array();
		delete_user_meta( $this->user, Topup_Requests::META_KEY );

		Email_Notifications::get_instance()->send_ad_submitted_advertiser( $submission );

		$mail = $this->mail_about( 'We received your ad' );
		$this->assertStringContainsString( 'Waiting for payment: ', $mail['message'] );
		$this->assertStringContainsString( 'Open Balance to request funds.', $mail['message'] );
		$this->assert_house_rules( $mail );
	}

	public function test_ad_sent_short_on_a_gateway_site_says_add_funds(): void {
		// Short on an online-payment site: sent as Awaiting payment (D1).
		$this->fund( 1000 );
		add_filter( 'wbam_pro_can_purchase_credits', '__return_true' );
		$submission = Ad_Submission_Manager::get_instance()->get( $this->submit( 'Gateway probe' )->id );
		$this->assertSame( Ad_Submission::AWAITING_PAYMENT, $submission->status );
		$this->sent = array();
		delete_user_meta( $this->user, Topup_Requests::META_KEY );

		Email_Notifications::get_instance()->send_ad_submitted_advertiser( $submission );
		remove_filter( 'wbam_pro_can_purchase_credits', '__return_true' );

		$mail = $this->mail_about( 'We received your ad' );
		$this->assertStringContainsString( 'Open Balance to add funds.', $mail['message'] );
		$this->assertStringNotContainsString( 'request funds', $mail['message'] );
	}

	public function test_campaign_ended_opens_the_signed_statement_for_a_signed_out_advertiser(): void {
		global $wpdb;
		$wpdb->insert(
			$wpdb->prefix . 'wbam_campaigns',
			array(
				'advertiser_id' => (int) $this->advertiser->id,
				'name'          => 'Ended probe',
				'status'        => 'completed',
				'budget'        => 50,
				'spent'         => 50,
				'start_date'    => gmdate( 'Y-m-d H:i:s', time() - 10 * DAY_IN_SECONDS ),
				'end_date'      => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
			)
		);
		$campaign_id = (int) $wpdb->insert_id;

		\WBAM_Pro\Modules\Advertisers\Advertiser_Email_Notifications::get_instance()->campaign_ended( $campaign_id, $this->advertiser );

		$mail = $this->mail_about( 'Campaign ended' );
		$this->assertMatchesRegularExpression( '#<a href="([^"]+)" class="btn"[^>]*>View statement</a>#', $mail['message'] );
		preg_match( '#<a href="([^"]+)" class="btn"[^>]*>View statement</a>#', $mail['message'], $m );
		$this->assertStringContainsString( 'href="' . $this->tab_url( 'ads' ) . '"', $mail['message'], 'My Ads is the text link under it.' );
		$this->assert_house_rules( $mail );

		wp_parse_str( (string) wp_parse_url( html_entity_decode( $m[1] ), PHP_URL_QUERY ), $q );
		$this->assertSame( (string) $campaign_id, $q['statement'] );
		wp_set_current_user( 0 );
		list( $state ) = \WBAM_Pro\Modules\Advertisers\Advertiser_Documents::access( 'statement', (int) $q['statement'], (int) $q['expires'], (string) $q['sig'] );
		$this->assertSame( 'ok', $state, 'The signed link opens without signing in.' );
		$this->assertSame( 'ads', $q['tab'], 'Statements open on My Ads.' );

		// The emailed link, and the same link on the old Campaigns tab, both render the statement signed out.
		foreach ( array( 'ads', 'campaigns' ) as $tab ) {
			$_GET = array_merge( $q, array( 'tab' => $tab ) );
			$html = \WBAM_Pro\Modules\Advertisers\Advertiser_Documents::render_in_dashboard( false, 'wbam_advertiser_dashboard' );
			$this->assertIsString( $html, 'tab=' . $tab );
			$this->assertStringContainsString( 'S-' . $campaign_id, $html, 'tab=' . $tab );
		}
		$_GET = array();
	}

	public function test_request_funds_sends_how_to_pay_with_the_owner_instructions(): void {
		\WBAM_Pro\Core\Settings_Helper::update( 'payment_instructions', "Bank: Example Bank\nIBAN: XX00 1234" );

		$request = Topup_Requests::create( $this->advertiser, 98.00 );

		$mail = $this->mail_about( 'How to pay' );
		$this->assertStringContainsString( $request['reference'], $mail['subject'] );
		$this->assertStringContainsString( 'How to pay: ' . wbam_format_price( 98 ) . ', reference ' . $request['reference'], wp_strip_all_tags( $mail['message'] ) );
		$this->assertStringContainsString( 'IBAN: XX00 1234', $mail['message'] );
		$this->assertStringContainsString( 'href="' . $this->tab_url( 'wallet' ) . '"', $mail['message'] );
		$this->assert_house_rules( $mail );
	}

	public function test_request_funds_without_instructions_says_the_owner_will_contact_you(): void {
		\WBAM_Pro\Core\Settings_Helper::update( 'payment_instructions', '' );

		$request = Topup_Requests::create( $this->advertiser, 20.00 );

		$mail = $this->mail_about( 'How to pay' );
		$this->assertStringContainsString( 'reference ' . $request['reference'], wp_strip_all_tags( $mail['message'] ) );
		$this->assertStringContainsString( 'The site owner will contact you', $mail['message'] );
	}

	public function test_funds_added_reads_balance_and_opens_the_receipt(): void {
		$request    = Topup_Requests::create( $this->advertiser, 98.00 );
		$this->sent = array();

		$this->assertNotWPError( Topup_Requests::mark_paid( $this->user, $request['reference'], 98.00 ) );

		$mail = $this->mail_about( 'Funds added to your Balance' );
		$this->assertStringContainsString( '+' . wbam_format_price( 98 ), $mail['message'] );
		$this->assertStringContainsString( 'Balance now', $mail['message'] );
		$this->assertMatchesRegularExpression( '/href="[^"]*tab=wallet[^"]*receipt=\d+[^"]*" class="btn"/', $mail['message'], 'The receipt is the primary button.' );
		$this->assertStringContainsString( 'href="' . $this->tab_url( 'wallet' ) . '"', $mail['message'] );
		$this->assert_house_rules( $mail );
	}

	private function listing(): object {
		$term       = wp_insert_term( 'Wording ' . wp_generate_password( 6, false ), Classified_Manager::TAXONOMY_CATEGORY );
		$classified = Classified_Manager::get_instance()->submit(
			$this->advertiser,
			array(
				'title'      => 'Red kayak',
				'categories' => array( (int) $term['term_id'] ),
			)
		);
		$this->assertNotWPError( $classified );
		$this->sent = array();
		return Classified_Manager::get_instance()->get( (int) $classified->id );
	}

	public function test_classified_approved_reads_live_with_one_button(): void {
		Email_Notifications::get_instance()->send_classified_approved( $this->listing() );

		$mail = $this->mail_about( 'is live' );
		$this->assertStringContainsString( '>Live<', $mail['message'] );
		$this->assert_house_rules( $mail );
	}

	public function test_classified_expiring_reads_ends_and_renews_in_classifieds(): void {
		Email_Notifications::get_instance()->send_classified_expiring( $this->listing(), 3 );

		$mail = $this->mail_about( 'ends in 3 days' );
		$this->assertStringContainsString( 'ends in 3 days', $mail['message'] );
		$this->assertStringNotContainsString( 'expir', strtolower( wp_strip_all_tags( $mail['message'] ) ) );
		$this->assertMatchesRegularExpression( '/href="' . preg_quote( $this->tab_url( 'classifieds' ), '/' ) . '" class="btn"/', $mail['message'], 'Renew is the one button.' );
		$this->assert_house_rules( $mail );
	}

	public function test_inquiry_received_opens_the_inbox(): void {
		$listing = $this->listing();
		Classified_Manager::get_instance()->submit_inquiry(
			$listing,
			array(
				'name'    => 'Gary',
				'email'   => 'gary@example.test',
				'message' => 'Still available?',
			)
		);

		$mail = $this->mail_about( 'inquiry about' );
		$this->assertStringContainsString( 'Still available?', $mail['message'] );
		$this->assertStringContainsString( 'tab=inbox', $mail['message'] );
		$this->assert_house_rules( $mail );
	}
}
