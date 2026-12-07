<?php
/**
 * After submitting, the advertiser is told what happens next (card
 * 10578414964): one next-step line per status, the review decisions and
 * money moves in Recent Activity, and their own partnership inquiries on
 * the Links tab.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Status_Labels;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;

class Test_Advertiser_Next_Step extends Pro_Test_Case {

	private int $user;
	private int $admin;
	private object $advertiser;
	private int $package_id;

	public function set_up(): void {
		parent::set_up();

		$this->admin      = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $this->user );
		Advertiser_Manager::get_instance()->update_status( (int) $this->advertiser->id, 'active' );
		$this->advertiser = Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id );
		\Wbcom\Credits\Credits::topup( 'wbam-pro', $this->user, 100000, 'seed' );

		global $wpdb;
		$wpdb->insert(
			$wpdb->prefix . 'wbam_packages',
			array(
				'name'          => 'Next Step Flat',
				'price'         => 49.00,
				'pricing_model' => 'flat',
				'status'        => 'active',
				'created_at'    => current_time( 'mysql' ),
			)
		);
		$this->package_id = (int) $wpdb->insert_id;
	}

	private function submit(): object {
		$submission = Ad_Submission_Manager::get_instance()->submit_ad(
			$this->advertiser->id,
			array(
				'title'     => 'Next step ad',
				'ad_type'   => 'image',
				'image_url' => self::own_image_url( (int) $this->advertiser->id ),
				'link_url'  => 'https://example.com',
			),
			$this->package_id
		);
		$this->assertNotWPError( $submission );
		$this->assertSame( 'pending', $submission->status );

		return $submission;
	}

	private function activity_text(): string {
		$advertiser = Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id );

		return implode( "\n", wp_list_pluck( $advertiser->get_recent_activity( 10 ), 'message' ) );
	}

	public function test_pending_flat_package_names_the_review_and_the_price(): void {
		$submission = $this->submit();
		$line       = Ad_Submission_Manager::get_instance()->next_step( $submission, 'pending' );

		// The money wording (charged on approval vs held at submit) belongs to
		// card 10578380212; this only checks the line names the review and the price.
		$this->assertStringContainsString( 'Waiting for the site owner to review it.', $line );
		$this->assertStringContainsString( wbam_format_price( 49 ), $line );
	}

	public function test_changes_requested_and_rejected_carry_the_owner_note_and_what_to_do(): void {
		$manager = Ad_Submission_Manager::get_instance();
		wp_set_current_user( $this->admin );

		$first = $this->submit();
		$manager->request_changes( (int) $first->id, 'Shorter headline' );
		$line = $manager->next_step( $manager->get( (int) $first->id ), 'changes_requested' );
		$this->assertStringContainsString( '"Shorter headline"', $line );
		$this->assertStringContainsString( 'Edit the ad and save it', $line );

		$second = $this->submit();
		$manager->reject( (int) $second->id, 'Off-topic' );
		$line = $manager->next_step( $manager->get( (int) $second->id ), 'rejected' );
		$this->assertStringContainsString( '"Off-topic"', $line );
		$this->assertStringContainsString( 'back in your Balance', $line );
	}

	public function test_approved_ad_reads_live_since_and_ended_campaign_reads_ended(): void {
		$this->assertStringStartsWith( 'Live since Dec 1', Status_Labels::next_step( 'active', array( 'date' => 'Dec 1' ) ) );

		$campaign = (object) array(
			'status'            => 'completed',
			'pricing_model'     => 'cpm',
			'budget'            => 20,
			'spent'             => 20,
			'start_date'        => '2026-01-01 00:00:00',
			'end_date'          => null,
			'updated_at'        => '2026-02-01 10:00:00',
			'impressions'       => 0,
			'impressions_limit' => 0,
			'clicks'            => 0,
			'clicks_limit'      => 0,
		);
		$line     = Status_Labels::campaign_next_step( $campaign, true );
		$this->assertStringStartsWith( 'Ended ' . wbam_format_datetime( '2026-02-01 10:00:00', get_option( 'date_format' ) ), $line );
		$this->assertStringContainsString( 'went back to your Balance', $line );
	}

	public function test_recent_activity_lists_each_review_decision_and_the_charge(): void {
		$manager = Ad_Submission_Manager::get_instance();
		wp_set_current_user( $this->admin );

		$changed = $this->submit();
		$manager->request_changes( (int) $changed->id, 'Bigger logo' );
		$this->assertStringContainsString( 'Changes requested on ad "Next step ad": "Bigger logo"', $this->activity_text() );

		$this->assertTrue( $manager->resubmit( (int) $changed->id ) );
		$this->assertTrue( $manager->approve( (int) $changed->id ) );
		$text = $this->activity_text();
		$this->assertStringContainsString( 'Ad "Next step ad" approved. It is live.', $text );
		$this->assertStringContainsString( wbam_format_price( 49 ), $text, 'The money moved for the package is listed.' );

		$rejected = $this->submit();
		$manager->reject( (int) $rejected->id, 'Not our audience' );
		$this->assertStringContainsString( 'not approved: "Not our audience"', $this->activity_text() );
	}

	public function test_recent_activity_never_shows_another_advertisers_reviews(): void {
		$manager = Ad_Submission_Manager::get_instance();
		wp_set_current_user( $this->admin );
		$manager->request_changes( (int) $this->submit()->id, 'Only mine' );

		$other_user = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$other      = Advertiser_Manager::get_instance()->get_or_create( $other_user );

		$this->assertStringNotContainsString( 'Only mine', implode( "\n", wp_list_pluck( $other->get_recent_activity( 10 ), 'message' ) ) );
	}

	public function test_links_tab_lists_only_the_members_own_inquiries(): void {
		if ( ! class_exists( '\WBAM\Modules\Links\Partnership_Manager' ) || ! class_exists( '\WBAM\Modules\Links\Partnership_Form' ) ) {
			$this->markTestSkipped( 'Links module not loaded.' );
		}

		$partnerships = \WBAM\Modules\Links\Partnership_Manager::get_instance();
		$mine_email   = get_userdata( $this->user )->user_email;
		$partnerships->create(
			array(
				'name'        => 'Me',
				'email'       => $mine_email,
				'website_url' => 'https://mine-inquiry.example',
			)
		);
		$partnerships->create(
			array(
				'name'        => 'Someone else',
				'email'       => 'someone-else@example.org',
				'website_url' => 'https://other-inquiry.example',
			)
		);

		$own = $partnerships->get_partnerships( array( 'email' => $mine_email ) );
		$this->assertCount( 1, $own, 'The email filter returns only that address.' );
		$this->assertSame( 1, $partnerships->count_partnerships( array( 'email' => $mine_email ) ) );

		wp_set_current_user( $this->user );
		$shortcodes = new \WBAM_Pro\Modules\Advertisers\Advertiser_Shortcodes();
		$render     = new \ReflectionMethod( $shortcodes, 'render_tab_links' );
		ob_start();
		$render->invoke( $shortcodes, Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id ) );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'id="wbam-link-requests"', $html );
		$this->assertStringContainsString( 'mine-inquiry.example', $html );
		$this->assertStringContainsString( 'Waiting for a reply', $html );
		$this->assertStringNotContainsString( 'other-inquiry.example', $html, 'Another person\'s inquiry never shows.' );
	}

	public function test_resubmit_adds_a_sent_back_line_and_created_keeps_its_first_submit_time(): void {
		global $wpdb;
		$manager = Ad_Submission_Manager::get_instance();
		wp_set_current_user( $this->admin );

		$submission = $this->submit();
		$first      = gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS );
		$wpdb->update( $wpdb->prefix . 'wbam_ad_submissions', array( 'submitted_at' => $first ), array( 'id' => (int) $submission->id ) );

		$manager->request_changes( (int) $submission->id, 'Bigger logo' );
		wp_set_current_user( $this->user );
		$this->assertTrue( $manager->resubmit( (int) $submission->id ) );

		$advertiser = Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id );
		$activity   = $advertiser->get_recent_activity( 10 );
		$by_message = wp_list_pluck( $activity, 'time', 'message' );

		$this->assertArrayHasKey( 'Ad "Next step ad" sent back for review', $by_message );
		$this->assertSame( $first, $by_message['Ad "Next step ad" created'] ?? '', 'Created is dated by the first submission, not the re-saved post.' );
		$this->assertSame( 'Ad "Next step ad" created', end( $activity )['message'], 'Created sorts below the review events.' );
	}

	public function test_auto_approved_submit_shows_approved_in_recent_activity(): void {
		global $wpdb;
		$wpdb->update( $wpdb->prefix . 'wbam_packages', array( 'requires_approval' => 0 ), array( 'id' => $this->package_id ) );
		wp_set_current_user( $this->user );

		$submission = Ad_Submission_Manager::get_instance()->submit_ad(
			$this->advertiser->id,
			array(
				'title'     => 'Auto ad',
				'ad_type'   => 'image',
				'image_url' => self::own_image_url( (int) $this->advertiser->id ),
				'link_url'  => 'https://example.com',
			),
			$this->package_id
		);
		$this->assertNotWPError( $submission );
		$this->assertSame( 'approved', $submission->status );

		$this->assertStringContainsString( 'Ad "Auto ad" approved. It is live.', $this->activity_text() );
	}

	public function test_editing_an_ad_with_changes_requested_reviews_its_package_and_sends_it_for_review(): void {
		$manager    = Ad_Submission_Manager::get_instance();
		$submission = $this->submit();
		wp_set_current_user( $this->admin );
		$manager->request_changes( (int) $submission->id, 'Shorter' );
		wp_set_current_user( $this->user );

		$html = (string) \WBAM_Pro\Core\Template_Loader::load_template(
			'portal/ad-form',
			array(
				'advertiser' => Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id ),
				'ad_id'      => (int) $submission->ad_id,
				'is_edit'    => true,
			),
			true
		);

		$this->assertMatchesRegularExpression( '/name="package_id" value="' . $this->package_id . '"[^>]*checked/', $html, 'The ad\'s own package is selected for Review.' );
		$this->assertStringContainsString( 'Send for review', $html );
		// No past start date: an edit keeps its order's dates and has no date fields (card 10579111511).
		$this->assertStringNotContainsString( 'id="start_date"', $html, 'No past start date: it starts when approved.' );
	}

	public function test_rejected_ad_card_has_no_edit_link(): void {
		$manager    = Ad_Submission_Manager::get_instance();
		$submission = $this->submit();
		wp_set_current_user( $this->admin );
		$manager->reject( (int) $submission->id, 'No' );
		wp_set_current_user( $this->user );

		$shortcodes = new \WBAM_Pro\Modules\Advertisers\Advertiser_Shortcodes();
		$render     = new \ReflectionMethod( $shortcodes, 'render_tab_ads' );
		ob_start();
		$render->invoke( $shortcodes, Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id ) );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Not approved', $html );
		$this->assertStringNotContainsString( 'action=edit&#038;ad_id=' . (int) $submission->ad_id, $html, 'Saving a rejected ad does not resubmit it, so there is no Edit.' );
		$this->assertStringNotContainsString( 'action=edit&amp;ad_id=' . (int) $submission->ad_id, $html );
	}
}
