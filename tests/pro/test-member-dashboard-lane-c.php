<?php
/**
 * Member dashboard rework, Lane C (card 10578491753): the seller's own
 * Classifieds list (search, pills, sort, no-results, actions), Membership
 * and Profile built to their Decided boards.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Advertisers\Advertiser_Shortcodes;
use WBAM_Pro\Modules\Memberships\Membership_Manager;

class Test_Member_Dashboard_Lane_C extends Pro_Test_Case {

	private int $user;
	private object $advertiser;

	public function set_up(): void {
		parent::set_up();

		$this->user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $this->user );
		Advertiser_Manager::get_instance()->update_status( (int) $this->advertiser->id, 'active' );
		$this->advertiser = Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id );
		wp_set_current_user( $this->user );
	}

	public function tear_down(): void {
		unset( $_GET['listing_status'], $_GET['listing_q'], $_GET['listing_sort'], $_GET['listing_page'], $_GET['inbox_listing'] );
		$_POST = array();
		parent::tear_down();
	}

	private function render_tab( string $method ): string {
		$shortcodes = new Advertiser_Shortcodes();
		$render     = new \ReflectionMethod( $shortcodes, $method );
		ob_start();
		$render->invoke( $shortcodes, $this->advertiser );
		return (string) ob_get_clean();
	}

	private function listing( string $title, string $status = 'active', ?string $expires = '+30 days', string $notes = '' ): int {
		global $wpdb;
		$wpdb->insert(
			$wpdb->prefix . 'wbam_classifieds',
			array(
				'post_id'          => self::factory()->post->create(
					array(
						'post_type'   => 'wbam-classified',
						'post_title'  => $title,
						'post_status' => 'publish',
					)
				),
				'advertiser_id'    => (int) $this->advertiser->id,
				'status'           => $status,
				'expires_at'       => $expires ? gmdate( 'Y-m-d H:i:s', strtotime( $expires ) ) : null,
				'moderation_notes' => $notes,
			)
		);
		return (int) $wpdb->insert_id;
	}

	/** The row of one listing, from its title to the end of its <li>. */
	private function row( string $html, string $title ): string {
		$start = strpos( $html, '>' . $title . '<' );
		$this->assertNotFalse( $start, "Row for {$title}" );
		return substr( $html, $start, strpos( $html, '</li>', $start ) - $start );
	}

	public function test_pills_show_every_status_with_its_count_zero_included(): void {
		$this->listing( 'Bike' );
		$html = $this->render_tab( 'render_tab_classifieds' );

		foreach ( array( 'Live', 'Waiting for review', 'Sold', 'Ended' ) as $pill ) {
			$this->assertMatchesRegularExpression( '#' . preg_quote( $pill, '#' ) . '\s*<span class="count">#', $html, "Pill {$pill}" );
		}
		$this->assertStringContainsString( 'listing_status=expired', $html, 'Ended shows with 0.' );
		$this->assertStringNotContainsString( 'listing_status=rejected', $html, 'Not approved shows only when used.' );
	}

	public function test_search_filters_and_no_results_offers_a_way_back(): void {
		$this->listing( 'Mountain Bike' );
		$this->listing( 'Desk Lamp' );

		$_GET['listing_q'] = 'Lamp';
		$html              = $this->render_tab( 'render_tab_classifieds' );
		$this->assertSame( 1, substr_count( $html, 'class="wbam-ad-row wbam-ad-row--' ) );
		$this->assertStringContainsString( 'Desk Lamp', $html );

		$_GET['listing_q'] = 'zzzz';
		$html              = $this->render_tab( 'render_tab_classifieds' );
		$this->assertSame( 0, substr_count( $html, 'class="wbam-ad-row wbam-ad-row--' ) );
		$this->assertStringContainsString( 'match &quot;zzzz&quot;', $html );
		$this->assertStringContainsString( 'Clear search and filters', $html );
	}

	public function test_ending_soon_sort_puts_the_next_to_end_first(): void {
		$this->listing( 'Later', 'active', '+20 days' );
		$this->listing( 'Ended one', 'expired', '-2 days' );
		$this->listing( 'Sooner', 'active', '+2 days' );

		$_GET['listing_sort'] = 'ending';
		$html                 = $this->render_tab( 'render_tab_classifieds' );
		$this->assertLessThan( strpos( $html, '>Later<' ), strpos( $html, '>Sooner<' ) );
		$this->assertLessThan( strpos( $html, '>Ended one<' ), strpos( $html, '>Later<' ), 'Ended listings come after the ones still running.' );
	}

	public function test_mark_sold_is_in_more_and_renew_only_near_the_end(): void {
		$this->listing( 'Far away', 'active', '+30 days' );
		$this->listing( 'Ends soon', 'active', '+3 days' );
		$this->listing( 'Gone', 'expired', '-1 day' );
		$html = $this->render_tab( 'render_tab_classifieds' );

		$far = $this->row( $html, 'Far away' );
		$this->assertStringNotContainsString( 'action=renew', $far, 'No Renew a month before the end.' );
		$this->assertMatchesRegularExpression( '#class="wbam-more__menu">.*Mark sold#s', $far, 'Mark sold sits in More.' );

		$soon = $this->row( $html, 'Ends soon' );
		$this->assertStringContainsString( 'action=renew', $soon );
		$this->assertStringContainsString( 'Renew to keep it listed.', $soon );

		$this->assertStringContainsString( 'action=renew', $this->row( $html, 'Gone' ) );
	}

	public function test_at_most_two_visible_actions_per_row(): void {
		$this->listing( 'Ends soon', 'active', '+3 days' );
		$html = $this->render_tab( 'render_tab_classifieds' );
		$row  = $this->row( $html, 'Ends soon' );
		$out  = substr( $row, 0, (int) strpos( $row, '<details' ) );
		$this->assertLessThanOrEqual( 2, substr_count( $out, 'wbam-btn-sm' ), 'Edit and Renew, Promote goes to More.' );
	}

	public function test_not_approved_notice_is_the_reason_and_a_next_step(): void {
		$this->listing( 'Old camera', 'rejected', null, "Photos are blurry.\nAdd a clear photo." );
		$html = $this->render_tab( 'render_tab_classifieds' );
		$row  = $this->row( $html, 'Old camera' );

		$this->assertStringContainsString( '>Not approved<', $row, 'Badge word from Status_Labels.' );
		$this->assertStringContainsString( 'wbam-row-notice--warning', $row );
		$this->assertStringContainsString( 'Photos are blurry.', $row );
		$this->assertStringContainsString( 'Edit and send again', $row );
	}

	public function test_inquiry_count_links_to_the_filtered_inbox_and_zero_stays_text(): void {
		global $wpdb;
		$with = $this->listing( 'Camera' );
		// The count is conversations, the unit the Inbox lists (QA matrix B25):
		// messages counted on the row (inquiries_count) no longer decide it.
		$wpdb->update( $wpdb->prefix . 'wbam_classifieds', array( 'inquiries_count' => 14 ), array( 'id' => $with ) );
		$threads = array();
		foreach ( array( 'a', 'b' ) as $who ) {
			$wpdb->insert(
				$wpdb->prefix . 'wbam_message_threads',
				array(
					'participant_a' => 0,
					'participant_b' => $this->user,
					'classified_id' => $with,
					'guest_name'    => "Guest {$who}",
					'guest_email'   => "lane-c-{$who}-" . wp_generate_password( 6, false ) . '@example.test',
					'status'        => 'active',
				)
			);
			$threads[] = (int) $wpdb->insert_id;
		}
		update_option( 'wbam_page_advertiser_dashboard', self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Dashboard', 'post_status' => 'publish', 'post_content' => '[wbam_advertiser_dashboard]' ) ) );
		$this->listing( 'Quiet lamp' );
		$html = $this->render_tab( 'render_tab_classifieds' );

		foreach ( $threads as $thread ) {
			$wpdb->delete( $wpdb->prefix . 'wbam_message_threads', array( 'id' => $thread ) );
		}

		$this->assertMatchesRegularExpression( '#<a href="[^"]*inbox_listing=' . $with . '[^"]*">2 inquiries</a>#', $this->row( $html, 'Camera' ) );
		$quiet = $this->row( $html, 'Quiet lamp' );
		$this->assertStringContainsString( '0 inquiries', $quiet );
		$this->assertStringNotContainsString( '>0 inquiries</a>', $quiet, 'No link to an empty inbox.' );
		$this->assertStringNotContainsString( 'Array', $html );
	}

	public function test_inbox_names_the_sellers_own_listing_outside_the_newest_hundred(): void {
		$own   = $this->listing( 'Old sofa' );
		$other = (int) self::factory()->user->create();
		$adv   = Advertiser_Manager::get_instance()->get_or_create( $other );
		global $wpdb;
		$wpdb->insert(
			$wpdb->prefix . 'wbam_classifieds',
			array(
				'post_id'       => self::factory()->post->create( array( 'post_type' => 'wbam-classified', 'post_title' => 'Not yours', 'post_status' => 'publish' ) ),
				'advertiser_id' => (int) $adv->id,
				'status'        => 'active',
			)
		);
		$theirs = (int) $wpdb->insert_id;
		// One conversation on another listing, so the inbox shows its list bar.
		$wpdb->insert(
			$wpdb->prefix . 'wbam_message_threads',
			array(
				'participant_a'   => 0,
				'participant_b'   => $this->user,
				'classified_id'   => $this->listing( 'Recent chair' ),
				'guest_name'      => 'Guest',
				'guest_email'     => 'lane-c-' . wp_generate_password( 6, false ) . '@example.test',
				'status'          => 'active',
				'last_message_at' => current_time( 'mysql', true ),
			)
		);
		$thread = (int) $wpdb->insert_id;

		foreach ( array( $own => 'Old sofa', $theirs => 'Not yours' ) as $id => $title ) {
			$_GET['inbox_listing'] = (string) $id;
			$html                  = $this->render_tab( 'render_tab_inbox' );
			$selected              = (bool) preg_match( '#<option value="' . $id . '"\s+selected=\'selected\'>' . $title . '</option>#', $html );
			$this->assertSame( $id === $own, $selected, $title );
		}
		unset( $_GET['inbox_listing'] );
		$wpdb->delete( $wpdb->prefix . 'wbam_message_threads', array( 'id' => $thread ) );
	}

	public function test_wordpress_post_list_sends_the_owner_to_the_classifieds_screen(): void {
		$admin = new \WBAM_Pro\Core\Pro_Admin();
		$to    = null;
		$catch = static function ( $location ) use ( &$to ) {
			$to = $location;
			throw new \RuntimeException( 'redirected' );
		};
		add_filter( 'wp_redirect', $catch );
		$cases = array(
			array( array( 'post_type' => 'wbam-classified' ), 'page=wbam-classifieds' ),
			array( array( 'post_type' => 'wbam-classified', 'post_status' => 'pending' ), 'status=pending' ),
			array( array( 'post_type' => 'wbam-classified', 'post_status' => 'trash' ), null ),
			array( array( 'post_type' => 'wbam-classified', 'action' => 'trash' ), null ),
			array( array( 'post_type' => 'post' ), null ),
		);
		foreach ( $cases as list( $get, $want ) ) {
			$to       = null;
			$_GET     = $get;
			$_REQUEST = $get;
			try {
				$admin->redirect_classified_post_list();
			} catch ( \RuntimeException $e ) {
				unset( $e );
			}
			if ( null === $want ) {
				$this->assertNull( $to, wp_json_encode( $get ) );
			} else {
				$this->assertStringContainsString( $want, (string) $to, wp_json_encode( $get ) );
			}
		}
		remove_filter( 'wp_redirect', $catch );
		$_GET     = array();
		$_REQUEST = array();
	}

	public function test_membership_card_has_usage_bars_and_no_change_plan_on_the_only_plan(): void {
		$memberships = Membership_Manager::get_instance();
		$plan        = $memberships->save_plan(
			array(
				'name'         => 'Only Plan',
				'price'        => 0,
				'max_listings' => 10,
				'max_featured' => 2,
			)
		);
		$this->assertNotWPError( $memberships->subscribe( (int) $this->advertiser->id, (int) $plan ) );
		$this->listing( 'Bike' );

		$html = $this->render_tab( 'render_tab_membership' );
		$this->assertStringContainsString( 'Your plan sets how many', $html, 'One-sentence intro.' );
		$this->assertStringContainsString( ': 1 of 10', $html );
		$this->assertStringContainsString( 'Featured: 0 of 2', $html );
		$this->assertSame( 2, substr_count( $html, 'class="wbam-ad-row__bar"' ), 'Usage uses the My Ads bar.' );
		$this->assertStringNotContainsString( 'Change plan', $html );
		$this->assertStringNotContainsString( 'Upgrade', $html );
	}

	public function test_membership_lists_plan_payments_newest_first_with_a_count(): void {
		global $wpdb;
		foreach ( array( '2026-01-05 10:00:00' => 900, '2026-02-05 10:00:00' => 900, '2026-02-06 10:00:00' => -300 ) as $at => $minor ) {
			$wpdb->insert(
				$wpdb->prefix . 'wbam_revenue',
				array(
					'ledger_id'     => wp_rand( 800000, 899999 ),
					'advertiser_id' => (int) $this->advertiser->id,
					'source'        => 'membership',
					'item_type'     => 'plan',
					'item_id'       => 0,
					'amount'        => $minor,
					'created_at'    => $at,
				)
			);
		}
		$page = Membership_Manager::get_instance()->plan_payments( (int) $this->advertiser->id, 1, 2 );
		$this->assertSame( 3, $page['total'] );
		$this->assertCount( 2, $page['rows'] );
		$this->assertSame( '2026-02-06 10:00:00', $page['rows'][0]->created_at );
		$this->assertEqualsWithDelta( -3.0, (float) $page['rows'][0]->amount, 0.001 );

		$html = $this->render_tab( 'render_tab_membership' );
		$this->assertStringContainsString( 'Payments for this plan', $html );
		$this->assertStringContainsString( 'Back to your Balance', $html );
	}

	public function test_profile_email_labels_follow_opted_out(): void {
		global $wpdb;
		// Saved before 3.2.0: only legacy keys, so each email is still on; the weekly report is opt-in.
		$wpdb->update( $wpdb->prefix . 'wbam_advertisers', array( 'notification_settings' => maybe_serialize( array( 'low_balance' => false ) ) ), array( 'id' => (int) $this->advertiser->id ) );
		$this->advertiser = Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id );

		$html = $this->render_tab( 'render_tab_profile' );
		// Owner audit: no second section list beside the form; four full-width cards.
		$this->assertStringNotContainsString( 'wbam-profile-nav', $html );
		$this->assertStringNotContainsString( 'data-wbam-profile-jump', $html );
		$this->assertSame( 4, substr_count( $html, 'class="wbam-card wbam-profile-section"' ) );
		foreach ( array( 'Ad approved or not approved', 'Balance running low', 'Budget used up', 'Weekly performance report' ) as $label ) {
			$this->assertStringContainsString( $label, $html );
		}
		$this->assertStringNotContainsString( 'Campaign approved', $html );
		$this->assertMatchesRegularExpression( '#name="notifications\[campaign_approved\]" value="1"\s+checked#', $html, 'Unset means the email is sent, so the box is ticked.' );
		$this->assertDoesNotMatchRegularExpression( '#name="notifications\[low_balance\]" value="1"\s+checked#', $html, 'Opted out reads unticked.' );
		$this->assertDoesNotMatchRegularExpression( '#name="notifications\[weekly_report\]" value="1"\s+checked#', $html, 'The weekly report is opt-in.' );
	}

	public function test_profile_save_says_saved_and_a_bad_email_shows_under_its_field(): void {
		$_POST = array(
			'wbam_update_profile' => '1',
			'wbam_profile_nonce'  => wp_create_nonce( 'wbam_update_profile' ),
			'company_name'        => 'New Co',
			'contact_email'       => 'not-an-email',
			'notifications'       => array( 'campaign_approved' => '1' ),
		);
		$html = $this->render_tab( 'render_tab_profile' );
		$this->assertStringContainsString( 'id="contact_email-error"', $html );
		$this->assertStringContainsString( 'aria-invalid="true"', $html );
		$this->assertStringContainsString( 'value="New Co"', $html, 'What was typed stays in the form.' );
		$this->assertNotSame( 'New Co', Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id )->company_name, 'Nothing saved.' );

		$_POST['contact_email'] = 'new@example.com';
		$html                   = $this->render_tab( 'render_tab_profile' );
		$this->assertMatchesRegularExpression( '#data-wbam-profile-status[^>]*>.*?Your profile is saved\.</p>#s', $html );
		$this->assertStringNotContainsString( 'wbam-error-msg', $html );
		$saved = Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id );
		$this->assertSame( 'New Co', $saved->company_name );
		$this->assertTrue( $saved->opted_out( 'low_balance' ), 'An unticked box opts out.' );
		$this->assertFalse( $saved->opted_out( 'campaign_approved' ) );
	}
	/**
	 * P0 (card 10578838872): online checkout refused every member with no
	 * billing name or country, and no screen collected them. Profile >
	 * Billing details saves where checkout reads; the top-up box starts from
	 * the account and lists only what is still missing.
	 */
	public function test_profile_billing_details_are_what_checkout_reads(): void {
		$user = (int) $this->advertiser->user_id;
		wp_update_user(
			array(
				'ID'           => $user,
				'display_name' => 'Jo Member',
			)
		);
		foreach ( array( 'billing_first_name', 'billing_last_name', 'billing_country', 'first_name', 'last_name' ) as $key ) {
			delete_user_meta( $user, $key );
		}
		delete_user_meta( $user, 'wbam_profile_extra' );

		$details = \WBAM_Pro\Core\Credits_Bridge::billing_details( $user );
		$this->assertSame( array( 'Jo', 'Member' ), array( $details['billing_first_name'], $details['billing_last_name'] ), 'Starts from the account name.' );
		$this->assertSame( array( 'billing_country' ), \WBAM_Pro\Core\Credits_Bridge::billing_missing( $user ), 'Only the country is left to type.' );

		$_POST = array(
			'wbam_update_profile' => '1',
			'wbam_profile_nonce'  => wp_create_nonce( 'wbam_update_profile' ),
			'company_name'        => 'Jo Co',
			'contact_email'       => 'jo@example.com',
			'first_name'          => 'Joanna',
			'last_name'           => 'Member',
			'country'             => 'GB',
		);
		$html = $this->render_tab( 'render_tab_profile' );
		$this->assertStringContainsString( 'Billing details', $html );
		$this->assertSame( 'Joanna', get_user_meta( $user, 'billing_first_name', true ) );
		$this->assertSame( 'GB', get_user_meta( $user, 'billing_country', true ) );
		$this->assertSame( array(), \Wbcom\Credits\Billing::missing( \Wbcom\Credits\Billing::get( $user, 'wbam-pro' ), 'wbam-pro' ), 'The SDK checkout check now passes.' );
	}
}
