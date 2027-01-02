<?php
/**
 * One status per ad (card 10578491753): My Ads, Overview and the edit banner
 * read Ad_Submission_Manager::ad_states(), and the filter counts come from
 * the same rule in SQL. Before: an ad whose campaign ended read Live on My
 * Ads and "Ended: budget spent" on Campaigns; an ended campaign's drafted
 * ad read Draft. A classifieds-only Overview showed ad impressions, clicks
 * and spend.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Core\Site_Mode;
use WBAM_Pro\Core\Template_Loader;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Campaigns\Campaign_Manager;
use WBAM_Pro\Modules\Packages\Package_Manager;

class Test_Ad_Status_Helper extends Pro_Test_Case {

	private object $advertiser;

	public function set_up(): void {
		parent::set_up();
		$this->snapshot_options( array( 'wbam_pro_settings' ) );
		Site_Mode::apply( Site_Mode::FULL );

		$user             = (int) self::factory()->user->create();
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );
		Advertiser_Manager::get_instance()->update_status( $this->advertiser->id, 'active' );
		$this->advertiser = Advertiser_Manager::get_instance()->get( $this->advertiser->id );
	}

	private function ad( string $post_status, array $meta = array(), string $title = 'Probe ad' ): int {
		$ad_id = (int) self::factory()->post->create(
			array(
				'post_type'   => 'wbam-ad',
				'post_status' => $post_status,
				'post_title'  => $title,
				'post_author' => (int) $this->advertiser->user_id,
			)
		);
		update_post_meta( $ad_id, '_wbam_advertiser_id', (int) $this->advertiser->id );
		foreach ( $meta as $key => $value ) {
			update_post_meta( $ad_id, $key, $value );
		}
		return $ad_id;
	}

	private function campaign( int $ad_id, string $status, array $data = array() ): int {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->prefix . 'wbam_campaigns',
			array_merge(
				array(
					'advertiser_id' => $this->advertiser->id,
					'ad_id'         => $ad_id,
					'name'          => 'Probe campaign',
					'status'        => $status,
					'pricing_model' => 'flat',
					'budget'        => 49,
					'spent'         => 0,
					'start_date'    => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
					'end_date'      => gmdate( 'Y-m-d H:i:s', time() + 29 * DAY_IN_SECONDS ),
				),
				$data
			)
		);
		return (int) $wpdb->insert_id;
	}

	private function states( array $ad_ids ): array {
		return Ad_Submission_Manager::get_instance()->ad_states( $this->advertiser, array_map( 'get_post', $ad_ids ) );
	}

	/** The rule, one row per state: review states win, then the campaign, then the ad. */
	public function test_status_key_for_every_state(): void {
		$cases = array(
			// meta, post status, auto-disabled, campaign key => expected.
			array( '', 'publish', false, '', 'active' ),
			array( '', 'publish', false, 'active', 'active' ),
			array( '', 'publish', false, 'expired', 'expired' ),
			array( '', 'publish', false, 'completed', 'expired' ),
			array( '', 'publish', false, 'cancelled', 'cancelled' ),
			array( '', 'publish', false, 'paused', 'paused' ),
			array( '', 'publish', false, 'scheduled', 'scheduled' ),
			array( 'paused', 'publish', false, 'active', 'paused' ),
			array( 'paused', 'publish', false, 'expired', 'expired' ),
			array( '', 'pending', false, 'active', 'pending' ),
			array( 'changes_requested', 'pending', false, 'active', 'changes_requested' ),
			array( 'awaiting_payment', 'pending', false, '', 'awaiting_payment' ),
			array( 'rejected', 'draft', false, 'cancelled', 'rejected' ),
			array( '', 'draft', false, '', 'draft' ),
			array( '', 'draft', false, 'expired', 'expired' ),
			array( '', 'draft', true, '', 'expired' ),
			// Switched off by the site owner: not live, whatever its campaign says; an end or a review still wins.
			array( '', 'publish', false, '', 'paused', true ),
			array( 'active', 'publish', false, 'active', 'paused', true ),
			array( '', 'publish', false, 'expired', 'expired', true ),
			array( '', 'pending', false, '', 'pending', true ),
		);
		foreach ( $cases as $case ) {
			$this->assertSame( $case[4], Ad_Submission_Manager::ad_status_key( $case[0], $case[1], $case[2], $case[3], $case[5] ?? false ), implode( '|', $case ) );
		}

		$this->assertSame( 'paused', Ad_Submission_Manager::ad_group( 'paused' ), 'Paused has its own view (matrix B15).' );
		$this->assertSame( 'waiting', Ad_Submission_Manager::ad_group( 'awaiting_payment' ) );
		$this->assertSame( 'not_approved', Ad_Submission_Manager::ad_group( 'rejected' ), 'Not approved has its own view (matrix B14).' );
		$this->assertSame( 'drafts', Ad_Submission_Manager::ad_group( 'draft' ) );
	}

	/** The owner's switch: the row, the counts and the live list agree, and the advertiser cannot resume it. */
	public function test_an_ad_the_owner_switched_off_is_not_live(): void {
		$on   = $this->ad( 'publish', array( '_wbam_enabled' => '1' ) );
		$off  = $this->ad( 'publish', array( '_wbam_enabled' => '0' ) );
		$mine = $this->ad( 'publish', array( '_wbam_enabled' => '0', '_wbam_status' => 'paused' ) );

		$states  = $this->states( array( $on, $off, $mine ) );
		$manager = Ad_Submission_Manager::get_instance();
		$this->assertSame( array( 'active', 'paused', 'paused' ), array( $states[ $on ]['key'], $states[ $off ]['key'], $states[ $mine ]['key'] ) );
		$this->assertSame( array( false, true, false ), array( $states[ $on ]['switched_off'], $states[ $off ]['switched_off'], $states[ $mine ]['switched_off'] ) );
		$this->assertStringNotContainsString( 'Live', $states[ $off ]['next_step'] );
		$this->assertSame( array( $on ), wp_list_pluck( $manager->ad_page( $this->advertiser->id, 'live' ), 'ID' ) );
		$this->assertSame( 2, $manager->ad_group_counts( $this->advertiser->id )['paused'] );
	}

	/** Paused by the advertiser, switched on and off again by the owner: the owner's "off" counts. */
	public function test_switching_an_ad_on_clears_the_advertisers_pause(): void {
		$ad = $this->ad( 'publish', array( '_wbam_enabled' => '0', '_wbam_status' => 'paused' ) );
		$this->assertFalse( Ad_Submission_Manager::is_switched_off( $ad ) );
		update_post_meta( $ad, '_wbam_enabled', '1' );
		update_post_meta( $ad, '_wbam_enabled', '0' );
		$this->assertTrue( Ad_Submission_Manager::is_switched_off( $ad ) );

		$sent_back = $this->ad( 'pending', array( '_wbam_enabled' => '0', '_wbam_status' => 'changes_requested' ) );
		update_post_meta( $sent_back, '_wbam_enabled', '1' );
		$this->assertSame( 'changes_requested', get_post_meta( $sent_back, '_wbam_status', true ) );
	}

	/** A cancelled ad without a campaign has ended; it is never in the live list other members see. */
	public function test_a_cancelled_ad_is_not_live(): void {
		$this->ad( 'draft', array( '_wbam_status' => 'cancelled' ) );
		$manager = Ad_Submission_Manager::get_instance();
		$this->assertSame( array(), $manager->ad_page( $this->advertiser->id, 'live' ) );
		$this->assertSame( 1, $manager->ad_group_counts( $this->advertiser->id )['ended'] );
	}

	/** Resumed once, then moved to Draft by the owner: a draft in the row and in the counts. */
	public function test_a_resumed_ad_moved_to_draft_is_a_draft(): void {
		$ad      = $this->ad( 'draft', array( '_wbam_status' => 'active', '_wbam_enabled' => '1' ) );
		$manager = Ad_Submission_Manager::get_instance();
		$this->assertSame( 'draft', $this->states( array( $ad ) )[ $ad ]['key'] );
		$this->assertSame( array( $ad ), wp_list_pluck( $manager->ad_page( $this->advertiser->id, 'drafts' ), 'ID' ) );
		$this->assertSame( array(), $manager->ad_page( $this->advertiser->id, 'live' ) );
	}

	/** A page on YouTube or Vimeo is not a video file; a real file, also on Vimeo's file host, is. */
	public function test_a_video_page_is_not_a_video_file(): void {
		foreach ( array( 'https://www.youtube.com/watch?v=abc', 'https://youtu.be/abc', 'https://m.youtube.com/shorts/abc', 'https://vimeo.com/123' ) as $url ) {
			$this->assertNotSame( '', \WBAM\Core\Ad_Status::missing_setting( array( 'type' => 'video', 'video_url' => $url ) ), $url );
		}
		foreach ( array( '', 'https://example.com/ad.mp4', 'https://player.vimeo.com/progressive_redirect/playback/1/rendition/720p/file.mp4', 'https://notyoutube.com/a.mp4' ) as $url ) {
			$this->assertSame( '', \WBAM\Core\Ad_Status::missing_setting( array( 'type' => 'video', 'video_url' => $url ) ), $url );
		}
	}

	/**
	 * The screen the bug report named: a published ad whose campaign ended
	 * reads its campaign's own words, and the SQL counts agree with every
	 * row's group (a negative case for the old code, which read Live).
	 */
	public function test_rows_and_counts_agree_for_every_state(): void {
		$live    = $this->ad( 'publish' );
		$ended   = $this->ad( 'publish' );
		$drafted = $this->ad( 'draft', array( '_wbam_auto_disabled' => '2026-12-01 00:00:00' ) );
		$waiting = $this->ad( 'pending' );
		$draft   = $this->ad( 'draft' );
		$paused  = $this->ad( 'publish', array( '_wbam_status' => 'paused' ) );
		$later   = $this->ad( 'publish' );
		$this->campaign( $live, 'active' );
		// QA Z6: approved but not started reads Scheduled in the row AND the counts, not Live.
		update_post_meta( $later, '_wbam_campaign_id', $this->campaign( $later, 'active', array( 'start_date' => gmdate( 'Y-m-d H:i:s', time() + 2 * DAY_IN_SECONDS ) ) ) );
		$this->campaign( $ended, 'completed', array( 'pricing_model' => 'cpc', 'spent' => 49 ) );

		$states = $this->states( array( $live, $ended, $drafted, $waiting, $draft, $paused, $later ) );
		$this->assertSame( 'scheduled', $states[ $later ]['group'] );
		$this->assertNotSame( '', Ad_Submission_Manager::starts_on( $later ) );
		$this->assertSame( '', Ad_Submission_Manager::starts_on( $live ) );

		$this->assertSame( 'active', $states[ $live ]['key'] );
		$this->assertSame( 'expired', $states[ $ended ]['key'] );
		$this->assertSame( 'Ended: budget spent', $states[ $ended ]['label'] );
		$this->assertSame( 'expired', $states[ $drafted ]['key'] );
		$this->assertSame( 'pending', $states[ $waiting ]['key'] );
		$this->assertSame( 'draft', $states[ $draft ]['key'] );
		$this->assertSame( 'paused', $states[ $paused ]['key'] );

		$expected = array_fill_keys( Ad_Submission_Manager::AD_GROUPS, 0 );
		foreach ( $states as $state ) {
			++$expected[ $state['group'] ];
		}
		$expected['all'] = count( $states );
		$this->assertSame( $expected, Ad_Submission_Manager::get_instance()->ad_group_counts( $this->advertiser->id ) );

		$ended_page = wp_list_pluck( Ad_Submission_Manager::get_instance()->ad_page( $this->advertiser->id, 'ended' ), 'ID' );
		sort( $ended_page );
		$this->assertSame( array( $ended, $drafted ), $ended_page );
	}

	/**
	 * More than one campaign per ad: the meta link wins over an older row
	 * naming the ad (the rule serving uses), and without a link the newest
	 * row wins, in the rows and in the SQL counts alike.
	 */
	public function test_more_than_one_campaign_per_ad(): void {
		$linked = $this->ad( 'publish' );
		$this->campaign( $linked, 'completed' );
		$current = $this->campaign( $linked, 'active' );
		$this->campaign( $linked, 'expired' ); // Newer row, but the meta link points elsewhere.
		update_post_meta( $linked, '_wbam_campaign_id', $current );

		$unlinked = $this->ad( 'publish' );
		$this->campaign( $unlinked, 'active' );
		$this->campaign( $unlinked, 'cancelled' ); // Newest row decides.

		$states = $this->states( array( $linked, $unlinked ) );
		$this->assertSame( 'active', $states[ $linked ]['key'] );
		$this->assertSame( $current, (int) $states[ $linked ]['campaign']->id );
		$this->assertSame( 'cancelled', $states[ $unlinked ]['key'] );

		$counts = Ad_Submission_Manager::get_instance()->ad_group_counts( $this->advertiser->id );
		$this->assertSame( 1, $counts['live'] );
		$this->assertSame( 1, $counts['ended'] );
	}

	/** One campaign holding several ads: each row shows the same campaign figures, labelled. */
	public function test_shared_campaign_rows(): void {
		$first  = $this->ad( 'publish' );
		$second = $this->ad( 'publish' );
		$shared = $this->campaign( $first, 'active', array( 'name' => 'Spring push' ) );
		update_post_meta( $first, '_wbam_campaign_id', $shared );
		update_post_meta( $second, '_wbam_campaign_id', $shared );

		$states = $this->states( array( $first, $second ) );
		$this->assertSame( 'Campaign: Spring push · 2 ads', $states[ $first ]['package'] );
		$this->assertSame( $states[ $first ]['package'], $states[ $second ]['package'] );
		$this->assertSame( $states[ $first ]['delivered'], $states[ $second ]['delivered'] );
	}

	/**
	 * The money word follows the campaign's state (QA, card 10578491753): a
	 * running flat package with no revenue row (charged before the rows
	 * existed) reads Paid, not Not charged.
	 */
	public function test_flat_money_label(): void {
		$ad      = $this->ad( 'publish' );
		$running = Campaign_Manager::get_instance()->get( $this->campaign( $ad, 'active' ) );
		$pending = Campaign_Manager::get_instance()->get( $this->campaign( $ad, 'pending' ) );
		$gone    = Campaign_Manager::get_instance()->get( $this->campaign( $ad, 'cancelled' ) );

		$this->assertSame( 'Paid', Campaign_Manager::flat_money_label( $running, 0.0 ) );
		$this->assertSame( 'Held', Campaign_Manager::flat_money_label( $pending, 49.0 ) );
		$this->assertSame( 'Released', Campaign_Manager::flat_money_label( $gone, 0.0 ) );

		// A running package charged before the revenue rows existed reads Paid.
		$old_run = $this->ad( 'publish' );
		$this->campaign( $old_run, 'active' );
		$states = $this->states( array( $old_run ) );
		$this->assertStringStartsWith( 'Paid', $states[ $old_run ]['money'] );
	}

	/**
	 * Finish and send: an unsent draft is sent as itself, held like any new
	 * submission, never copied into a second ad, and cannot be sent twice.
	 */
	public function test_finish_and_send_sends_the_draft_itself(): void {
		Credits_Bridge::topup( $this->advertiser->id, 500, 'Grant' );
		$package = Package_Manager::get_instance()->create(
			array(
				'name'              => 'Probe package',
				'pricing_model'     => 'flat',
				'price'             => 20,
				'duration_days'     => 7,
				'requires_approval' => 1,
				'status'            => 'active',
			)
		);
		$this->assertNotWPError( $package );

		$draft = $this->ad( 'draft', array(), 'Unsent draft' );
		$this->assertTrue( Ad_Submission_Manager::is_unsent_draft( $draft, (int) $this->advertiser->id ) );
		$states = $this->states( array( $draft ) );
		$this->assertTrue( $states[ $draft ]['sendable'] );

		$ads_before = (int) wp_count_posts( 'wbam-ad' )->draft + (int) wp_count_posts( 'wbam-ad' )->pending;
		$submission = Ad_Submission_Manager::get_instance()->submit_ad(
			$this->advertiser->id,
			array(
				'title'     => 'Unsent draft',
				'ad_type'   => 'rich-content',
				'content'   => '<p>Kept</p>',
				'click_url' => 'https://example.com',
				'draft_id'  => $draft,
			),
			(int) $package->id
		);
		$this->assertNotWPError( $submission );
		$this->assertSame( $draft, (int) $submission->ad_id, 'The draft itself is sent.' );
		$this->assertSame( 'pending', get_post_status( $draft ) );
		wp_cache_flush();
		$this->assertSame( $ads_before, (int) wp_count_posts( 'wbam-ad' )->draft + (int) wp_count_posts( 'wbam-ad' )->pending, 'No second ad.' );
		// Held like a new submission: on its order, the campaign (owner decision D5).
		$this->assertSame( 20.0, \WBAM_Pro\Core\Revenue_Ledger::net_charged( $this->advertiser->id, 'campaign', (int) $submission->campaign_id ), 'Held like a new submission.' );
		$this->assertSame( 0.0, \WBAM_Pro\Core\Revenue_Ledger::net_charged( $this->advertiser->id, 'ad', $draft ), 'Nothing is written on the ad.' );

		$again = Ad_Submission_Manager::get_instance()->submit_ad(
			$this->advertiser->id,
			array(
				'title'     => 'Unsent draft',
				'ad_type'   => 'rich-content',
				'content'   => '<p>Kept</p>',
				'click_url' => 'https://example.com',
				'draft_id'  => $draft,
			),
			(int) $package->id
		);
		$this->assertWPError( $again, 'A sent ad cannot be sent again.' );
	}

	/** Classifieds-only: Overview never shows an ad number, ad money or ad activity. */
	public function test_classifieds_overview_has_no_ad_numbers(): void {
		$ad = $this->ad( 'publish', array(), 'Visible ad title' );
		$this->campaign( $ad, 'active' );

		Site_Mode::apply( Site_Mode::CLASSIFIEDS );
		$html = (string) Template_Loader::load_template( 'portal/tabs/overview', array( 'advertiser' => $this->advertiser ), true );

		foreach ( array( 'Live ads', 'Impressions, last 30 days', 'Clicks, last 30 days', 'Create ad', 'Your live ads', 'Visible ad title', 'waiting for review' ) as $ad_word ) {
			$this->assertStringNotContainsString( $ad_word, $html, $ad_word );
		}

		// The same member on a full site sees the ad numbers (the check can fail).
		Site_Mode::apply( Site_Mode::FULL );
		$html = (string) Template_Loader::load_template( 'portal/tabs/overview', array( 'advertiser' => $this->advertiser ), true );
		$this->assertStringContainsString( 'Live ads', $html );
		$this->assertStringContainsString( 'Visible ad title', $html );
	}

	/**
	 * QA bounce (card 10578491753): an ad sent before holds existed and
	 * rejected unpaid has its flat campaign cancelled with no charge row. Its
	 * row read "Released $49.00" beside "Nothing was charged". Released needs
	 * a hold row for the ad.
	 */
	public function test_released_only_when_a_hold_row_exists(): void {
		global $wpdb;
		$never_held = $this->ad( 'publish' );
		$this->campaign( $never_held, 'cancelled' );
		$held = $this->ad( 'publish' );
		$this->campaign( $held, 'cancelled' );
		// Fresh ledger IDs: post IDs restart between runs, so an ID built from one collided with an earlier run's row.
		$next_ledger_id = 1 + (int) $wpdb->get_var( "SELECT COALESCE( MAX( ledger_id ), 900000 ) FROM {$wpdb->prefix}wbam_revenue" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( array( 4900, -4900 ) as $i => $amount ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$wpdb->prefix . 'wbam_revenue',
				array(
					'ledger_id'     => $next_ledger_id + $i,
					'advertiser_id' => (int) $this->advertiser->id,
					'source'        => 'ad_package',
					'item_type'     => 'ad',
					'item_id'       => $held,
					'amount'        => $amount,
					'created_at'    => gmdate( 'Y-m-d H:i:s' ),
				)
			);
		}

		$states = $this->states( array( $never_held, $held ) );
		$this->assertSame( 'Not charged', $states[ $never_held ]['money'] );
		$this->assertStringStartsWith( 'Released', $states[ $held ]['money'] );
	}

	/**
	 * QA bounce (card 10578491753): on a classifieds-only site a member whose
	 * old advertiser application is still pending saw "You will be able to
	 * create ads once approved" and four zero stats instead of the
	 * "Post your first" card.
	 */
	public function test_classifieds_only_pending_applicant_gets_the_first_run_card(): void {
		$this->snapshot_options( array( 'wbam_pro_classifieds_settings' ) );
		$settings                       = (array) get_option( 'wbam_pro_classifieds_settings', array() );
		$settings['allow_user_posting'] = 1;
		$settings['user_posting_roles'] = array( 'subscriber' );
		update_option( 'wbam_pro_classifieds_settings', $settings );

		$user = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$row  = Advertiser_Manager::get_instance()->get_or_create( $user );
		Advertiser_Manager::get_instance()->update_status( $row->id, 'pending' );
		wp_set_current_user( $user );
		$_GET['tab'] = 'overview';

		Site_Mode::apply( Site_Mode::CLASSIFIEDS );
		$html = do_shortcode( '[wbam_advertiser_dashboard]' );
		$this->assertStringNotContainsString( 'reviews new advertiser accounts by hand', $html );
		$this->assertStringContainsString( 'Post your first', $html );

		// The same applicant on a site that sells ads still sees the note (the check can fail).
		Site_Mode::apply( Site_Mode::FULL );
		$html = do_shortcode( '[wbam_advertiser_dashboard]' );
		unset( $_GET['tab'] );
		$this->assertStringContainsString( 'reviews new advertiser accounts by hand', $html );
		$this->assertStringNotContainsString( 'Post your first', $html );
	}

	/**
	 * QA round 7: a paid flat package whose campaign has not started is
	 * held, not spent, so Analytics Spent and cost per click leave it out.
	 */
	public function test_unstarted_paid_flat_campaign_is_held_not_spent(): void {
		$ad       = $this->ad( 'publish' );
		$campaign = $this->campaign( $ad, 'active', array( 'start_date' => gmdate( 'Y-m-d H:i:s', time() + 2 * DAY_IN_SECONDS ) ) );
		update_post_meta( $ad, '_wbam_campaign_id', $campaign );
		\WBAM_Pro\Core\Credits_Bridge::topup( (int) $this->advertiser->id, 100, 'Funds' );
		\WBAM_Pro\Core\Credits_Bridge::charge( (int) $this->advertiser->id, 49, $ad, 'Package purchase: Probe', false, \WBAM_Pro\Core\Revenue_Ledger::SOURCE_AD_PACKAGE );

		$money = \WBAM_Pro\Modules\Campaigns\Campaign_Manager::get_instance()->money( array( \WBAM_Pro\Modules\Campaigns\Campaign_Manager::get_instance()->get( $campaign ) ) )[ $campaign ];
		$this->assertSame( 0.0, $money['spent'] );
		$this->assertEqualsWithDelta( 49.0, $money['reserved'], 0.001 );
		$this->assertEqualsWithDelta( 49.0, \WBAM_Pro\Core\Credits_Bridge::get_held_until_start( (int) $this->advertiser->id ), 0.001 );
		$this->assertEqualsWithDelta( 0.0, \WBAM_Pro\Core\Credits_Bridge::member_period_totals( (int) $this->advertiser->id, gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) )['spent'], 0.001 );
	}

	/**
	 * QA round 8: one state for a paid ad that has not started. Every
	 * reader says Held for it, and the Balance cards add up to the
	 * "Where your money went" breakdown.
	 */
	public function test_cards_and_breakdown_agree_on_an_unstarted_paid_ad(): void {
		$id      = (int) $this->advertiser->id;
		$bridge  = \WBAM_Pro\Core\Credits_Bridge::class;
		$running = $this->ad( 'publish' );
		$later   = $this->ad( 'publish' );
		$run_c   = $this->campaign( $running, 'active' );
		$later_c = $this->campaign( $later, 'active', array( 'budget' => 29.99, 'start_date' => gmdate( 'Y-m-d H:i:s', time() + 2 * DAY_IN_SECONDS ) ) );
		update_post_meta( $running, '_wbam_campaign_id', $run_c );
		update_post_meta( $later, '_wbam_campaign_id', $later_c );
		$bridge::topup( $id, 100, 'Funds' );
		$bridge::charge( $id, 49, $running, 'Package purchase: Run', false, \WBAM_Pro\Core\Revenue_Ledger::SOURCE_AD_PACKAGE );
		$bridge::charge( $id, 29.99, $later, 'Package purchase: Later', false, \WBAM_Pro\Core\Revenue_Ledger::SOURCE_AD_PACKAGE );

		$held  = $bridge::get_held_until_start( $id );
		$spent = $bridge::get_total_spent( $id );
		$this->assertEqualsWithDelta( 29.99, $held, 0.001 );
		$this->assertEqualsWithDelta( 49.0, $spent, 0.001 );
		$this->assertEqualsWithDelta( 49.0, $bridge::member_period_totals( $id, gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) )['spent'], 0.001 );

		// The breakdown: what the ad package rows net, less what is held, is Total spent.
		$gross = 0.0;
		foreach ( \WBAM_Pro\Core\Revenue_Query::by_source( null, null, $id ) as $row ) {
			$gross += 'usage' === $row['counts_as'] ? (float) $row['net'] : 0.0;
		}
		$this->assertEqualsWithDelta( $spent, $gross - $held - $bridge::get_reserved( $id ) - $bridge::get_held_for_review( $id ), 0.001 );

		// Analytics per ad and the campaign reader say Held, not spent.
		$states = $this->states( array( $running, $later ) );
		$this->assertSame( 0.0, $states[ $later ]['spent'] );
		$this->assertEqualsWithDelta( 49.0, $states[ $running ]['spent'], 0.001 );
		$money = \WBAM_Pro\Modules\Campaigns\Campaign_Manager::get_instance()->money( array( \WBAM_Pro\Modules\Campaigns\Campaign_Manager::get_instance()->get( $later_c ) ) )[ $later_c ];
		$this->assertSame( 0.0, $money['spent'] );
		$this->assertEqualsWithDelta( 29.99, $money['reserved'], 0.001 );

		// The list pages read the same rule in one batch.
		$totals = $bridge::wallet_totals( array( (int) $this->advertiser->user_id ) );
		$this->assertEqualsWithDelta( 49.0, $totals[ (int) $this->advertiser->user_id ]['spent'], 0.001 );
	}

	/**
	 * QA round 9: every surface that words a ledger row says Held, never
	 * Paid, for a flat package whose ad has not started: the row word, the
	 * Balance history line and its filter counts, Transactions, the receipt
	 * and the recent activity line; and a held-at-submit row the same.
	 */
	public function test_no_surface_calls_an_unstarted_paid_ad_paid(): void {
		$id      = (int) $this->advertiser->id;
		$user    = (int) $this->advertiser->user_id;
		$bridge  = \WBAM_Pro\Core\Credits_Bridge::class;
		$bridge::topup( $id, 200, 'Funds' );
		foreach ( array( 'Package purchase: Starter', \WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager::held_note( 'Future held ad' ) ) as $note ) {
			$ad = $this->ad( 'publish' );
			update_post_meta( $ad, '_wbam_campaign_id', $this->campaign( $ad, 'active', array( 'budget' => 29.99, 'start_date' => gmdate( 'Y-m-d H:i:s', time() + 2 * DAY_IN_SECONDS ) ) ) );
			$bridge::charge( $id, 29.99, $ad, $note, false, \WBAM_Pro\Core\Revenue_Ledger::SOURCE_AD_PACKAGE );
		}

		$history = $bridge::member_history( $id );
		$this->assertSame( 0, $history['counts']['paid'], 'The Paid filter holds none of them.' );
		$this->assertSame( 2, $history['counts']['held'] );
		foreach ( $bridge::member_history( $id, array( 'kind' => 'held' ) )['rows'] as $row ) {
			$this->assertSame( 'Held', $row->get_type_label() );
			$this->assertStringStartsWith( 'Held until it starts: ', $row->member_line( $row->get_display_note() ) );
			$this->assertSame( 'Held', \WBAM_Pro\Modules\Advertisers\Advertiser_Documents::receipt_data( $row )['type_label'] );
		}

		$admin = $bridge::count_ledger_by_kind( array( 'user_id' => $user ) );
		$this->assertSame( 0, $admin['deduction'] );
		$this->assertSame( 2, $admin['hold'] );

		foreach ( $this->advertiser->get_recent_activity( 10, false ) as $activity ) {
			$this->assertStringNotContainsString( 'Paid', (string) $activity['message'] );
		}
	}

	/**
	 * QA round 10, the day of the start (QA cannot move the clock): a
	 * future-start flat ad paid at submit reads Held in member_kind(),
	 * start_holds() and money(); once its start date is in the past the
	 * same readers say Paid / spent with nothing written (the switch is
	 * computed), and the budget sweep leaves the campaign running.
	 */
	public function test_on_its_start_day_a_held_ad_becomes_paid_without_a_write(): void {
		global $wpdb;
		$id       = (int) $this->advertiser->id;
		$bridge   = \WBAM_Pro\Core\Credits_Bridge::class;
		$ad       = $this->ad( 'publish' );
		$campaign = $this->campaign( $ad, 'active', array( 'budget' => 29.99, 'start_date' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ) );
		update_post_meta( $ad, '_wbam_campaign_id', $campaign );
		$wpdb->insert( $wpdb->prefix . 'wbam_ad_submissions', array( 'advertiser_id' => $id, 'ad_id' => $ad, 'campaign_id' => $campaign, 'status' => 'approved', 'submitted_at' => gmdate( 'Y-m-d H:i:s' ), 'reviewed_at' => gmdate( 'Y-m-d H:i:s' ) ) );
		$bridge::topup( $id, 100, 'Funds' );
		$bridge::charge( $id, 29.99, $ad, \WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager::held_note( 'Start day ad' ), false, \WBAM_Pro\Core\Revenue_Ledger::SOURCE_AD_PACKAGE );
		$manager = \WBAM_Pro\Modules\Campaigns\Campaign_Manager::get_instance();
		$row     = static function () use ( $bridge, $id ) {
			foreach ( $bridge::get_ledger( $id, 10 ) as $entry ) {
				if ( 'deduction' === $entry->get_kind() ) {
					return $entry;
				}
			}
			return null;
		};

		$this->assertSame( 'held', $row()->member_kind() );
		$this->assertEqualsWithDelta( 29.99, $bridge::get_held_until_start( $id ), 0.001 );
		$this->assertEqualsWithDelta( 29.99, $manager->money( array( $manager->get( $campaign ) ) )[ $campaign ]['reserved'], 0.001 );
		$user = (int) $this->advertiser->user_id;
		$this->assertEqualsWithDelta( 29.99, $bridge::wallet_totals( array( $user ) )[ $user ]['until_start'], 0.001, 'The admin Advertisers list reads the start hold.' );

		// The start date passes. Nothing is written but the date; a new request has no cache.
		$ledger_before = $bridge::get_ledger( $id, 10 );
		$wpdb->update( $wpdb->prefix . 'wbam_campaigns', array( 'start_date' => gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) ), array( 'id' => $campaign ) );
		wp_cache_delete( $ad, 'wbam_pro_start_held' );
		wp_cache_delete( $ad, 'wbam_pro_approved_ads' );

		$this->assertSame( 'paid', $row()->member_kind() );
		$this->assertSame( 0.0, $bridge::get_held_until_start( $id ) );
		$this->assertSame( 0.0, $bridge::wallet_totals( array( $user ) )[ $user ]['until_start'] );
		$money = $manager->money( array( $manager->get( $campaign ) ) )[ $campaign ];
		$this->assertEqualsWithDelta( 29.99, $money['spent'], 0.001 );
		$this->assertSame( 0.0, $money['reserved'] );
		$this->assertCount( count( $ledger_before ), $bridge::get_ledger( $id, 10 ), 'The switch writes no ledger row.' );

		$manager->check_all_budgets();
		$this->assertSame( 'active', $manager->get( $campaign )->status, 'The sweep leaves a started, paid flat ad running.' );
	}

	/**
	 * QA round 10: the Approve confirm for an ad whose start date is ahead
	 * says it is scheduled and the money stays held, on the review screen
	 * (money read) and on the list (start passed in, no read per row).
	 */
	public function test_approve_confirm_for_a_future_ad_says_scheduled_and_held(): void {
		global $wpdb;
		$id       = (int) $this->advertiser->id;
		$ad       = $this->ad( 'pending' );
		$start    = gmdate( 'Y-m-d H:i:s', time() + 3 * DAY_IN_SECONDS );
		$package  = Package_Manager::get_instance()->create( array( 'name' => 'Future package', 'pricing_model' => 'flat', 'price' => 29.99, 'duration_days' => 7, 'requires_approval' => 1, 'status' => 'active' ) );
		// A package order bought before D5: its money is on the ad.
		$campaign = $this->campaign( $ad, 'pending', array( 'budget' => 29.99, 'start_date' => $start, 'package_id' => (int) $package->id ) );
		$wpdb->insert( $wpdb->prefix . 'wbam_ad_submissions', array( 'advertiser_id' => $id, 'ad_id' => $ad, 'campaign_id' => $campaign, 'package_id' => (int) $package->id, 'status' => 'pending', 'submitted_at' => gmdate( 'Y-m-d H:i:s' ) ) );
		$submission_id = (int) $wpdb->insert_id;
		\WBAM_Pro\Core\Credits_Bridge::topup( $id, 100, 'Funds' );
		\WBAM_Pro\Core\Credits_Bridge::charge( $id, 29.99, $ad, \WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager::held_note( 'Future ad' ), false, \WBAM_Pro\Core\Revenue_Ledger::SOURCE_AD_PACKAGE );
		$manager    = \WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager::get_instance();
		$submission = $manager->get( $submission_id );
		$date       = wbam_format_datetime( $start, (string) get_option( 'date_format' ) );

		$confirm = $manager->approve_confirm( $submission );
		$this->assertStringContainsString( 'scheduled to start on ' . $date, $confirm );
		$this->assertStringContainsString( 'stays held until then', $confirm );
		$this->assertStringNotContainsString( 'kept as payment', $confirm );
		$this->assertStringNotContainsString( 'goes live', $confirm );

		// QA round 11: the list says it the same way.
		$this->assertSame(
			sprintf( 'Approve "Probe ad"? It is scheduled to start on %s; the $29.99 stays held until then.', $date ),
			$manager->approve_confirm( $submission, false, $package, $this->advertiser, $start )
		);

		$this->assertSame( array( $campaign => $start ), \WBAM_Pro\Modules\Campaigns\Campaign_Manager::future_starts( array( $campaign ) ) );
		$wpdb->update( $wpdb->prefix . 'wbam_campaigns', array( 'start_date' => gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) ), array( 'id' => $campaign ) );
		$this->assertSame( array(), \WBAM_Pro\Modules\Campaigns\Campaign_Manager::future_starts( array( $campaign ) ) );
		$this->assertSame( 'Approve "Probe ad"? It goes live, and the $29.99 held since it was sent now pays for it.', $manager->approve_confirm( $submission ), 'A start already passed: the held money pays for it, said plainly.' );
		// The list row says the same, never "held when it was submitted, or taken from their Balance now".
		$this->assertSame( 'Approve "Probe ad"? It goes live, and the $29.99 held since it was sent now pays for it.', $manager->approve_confirm( $submission, false, $package, $this->advertiser, '' ) );
	}

	/** An approved ad that starts later is Scheduled on both lists: row, tab, tab filter and CSV. */
	public function test_an_ad_that_starts_later_is_scheduled_on_both_lists(): void {
		global $wpdb;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_campaigns" );
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_ad_submissions" );
		$ids = array();
		foreach ( array( 3, 3, -1 ) as $days ) {
			$ad       = $this->ad( 'publish' );
			$campaign = $this->campaign( $ad, 'active', array( 'start_date' => gmdate( 'Y-m-d H:i:s', time() + $days * DAY_IN_SECONDS ) ) );
			$wpdb->insert( $wpdb->prefix . 'wbam_ad_submissions', array( 'advertiser_id' => (int) $this->advertiser->id, 'ad_id' => $ad, 'campaign_id' => $campaign, 'status' => 'approved', 'submitted_at' => gmdate( 'Y-m-d H:i:s' ) ) );
			$ids[]    = (int) $wpdb->insert_id;
		}

		$manager = \WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager::get_instance();
		$this->assertSame( 'Scheduled', $manager->get( $ids[0] )->get_status_label() );
		$this->assertSame( 'Live', $manager->get( $ids[2] )->get_status_label() );

		foreach ( array(
			array( \WBAM_Pro\Admin\Campaigns_List_Table::class, 'wbam-campaigns', 'active' ),
			array( \WBAM_Pro\Admin\Ad_Submissions_List_Table::class, 'wbam-submissions', 'approved' ),
		) as list( $class, $page, $live ) ) {
			foreach ( array( 'scheduled' => array( 2, 'Scheduled' ), $live => array( 1, 'Live' ) ) as $tab => list( $count, $word ) ) {
				$_GET['status'] = $tab;
				set_current_screen( 'wbam-ad_page_' . $page );
				$table = new $class();
				$table->prepare_items();
				$this->assertCount( $count, $table->items, "{$page} {$tab} tab" );
				$this->assertStringContainsString( '>' . $word . '<', $table->column_status( $table->items[0] ) );
				ob_start();
				$table->views();
				$views = wp_strip_all_tags( (string) ob_get_clean() );
				$this->assertStringContainsString( "Scheduled (2)", $views );
				$this->assertStringContainsString( "Live (1)", $views );
			}
		}

		$_GET['status'] = 'scheduled';
		$handle         = fopen( 'php://memory', 'r+' );
		\WBAM_Pro\Admin\Campaigns_List_Table::stream_csv( $handle );
		rewind( $handle );
		$csv = stream_get_contents( $handle );
		unset( $_GET['status'] );
		set_current_screen( 'front' );
		$this->assertSame( 2, substr_count( $csv, 'Scheduled' ) );
		$this->assertStringNotContainsString( 'Live', $csv );
	}

	/** Ad Submissions says what Campaigns says for every order state: row, submission and tab count. */
	public function test_an_approved_ad_reads_as_its_order_does(): void {
		global $wpdb;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_campaigns" );
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_ad_submissions" );
		$words = array();
		foreach ( array(
			array( 'active', -1, 'Live' ),
			array( 'active', 3, 'Scheduled' ),
			array( 'paused', 3, 'Paused' ),
			array( 'paused', -1, 'Paused' ),
			array( 'cancelled', 3, 'Cancelled' ),
			array( 'cancelled', -1, 'Cancelled' ),
			array( 'completed', -1, 'Ended' ),
			array( 'expired', -1, 'Ended' ),
			array( '', 0, 'Live' ), // No order.
		) as list( $status, $days, $word ) ) {
			$ad       = $this->ad( 'publish' );
			$campaign = $status ? $this->campaign( $ad, $status, array( 'start_date' => gmdate( 'Y-m-d H:i:s', time() + $days * DAY_IN_SECONDS ) ) ) : 0;
			$wpdb->insert( $wpdb->prefix . 'wbam_ad_submissions', array( 'advertiser_id' => (int) $this->advertiser->id, 'ad_id' => $ad, 'campaign_id' => $campaign, 'status' => 'approved', 'submitted_at' => gmdate( 'Y-m-d H:i:s' ) ) );
			$words[ (int) $wpdb->insert_id ] = $word;
		}
		$tabs = array( 'approved' => array( 'Live' ), 'scheduled' => array( 'Scheduled' ), 'paused' => array( 'Paused' ), 'ended' => array( 'Ended' ), 'cancelled' => array( 'Cancelled' ) );
		foreach ( $tabs as $tab => $expected ) {
			$_GET['status'] = $tab;
			set_current_screen( 'wbam-ad_page_wbam-submissions' );
			$table = new \WBAM_Pro\Admin\Ad_Submissions_List_Table();
			$table->prepare_items();
			$this->assertCount( count( array_intersect( $words, $expected ) ), $table->items, $tab );
			foreach ( $table->items as $item ) {
				$this->assertSame( $words[ (int) $item->id ], $item->get_status_label() );
				$this->assertStringContainsString( '>' . $words[ (int) $item->id ] . '<', $table->column_status( $item ) );
				$this->assertContains( $words[ (int) $item->id ], $expected );
			}
			ob_start();
			$table->views();
			$views = wp_strip_all_tags( (string) ob_get_clean() );
			$this->assertMatchesRegularExpression( '/All \(9\).*Live \(2\).*Scheduled \(1\).*Paused \(2\).*Ended \(2\).*Cancelled \(2\)/s', $views );
		}
		unset( $_GET['status'] );
		set_current_screen( 'front' );
	}

	/**
	 * QA round 11: approving a future ad says the date once (the notice and
	 * the email carry it), and "its ad" / "its ads" follows how many ads the
	 * start hold covers.
	 */
	public function test_start_hold_wording_counts_ads_and_says_the_date_once(): void {
		global $wpdb;
		$id      = (int) $this->advertiser->id;
		$user    = (int) $this->advertiser->user_id;
		$bridge  = \WBAM_Pro\Core\Credits_Bridge::class;
		$start   = gmdate( 'Y-m-d H:i:s', time() + 3 * DAY_IN_SECONDS );
		$package = Package_Manager::get_instance()->create( array( 'name' => 'Future package', 'pricing_model' => 'flat', 'price' => 29.99, 'duration_days' => 7, 'requires_approval' => 1, 'status' => 'active' ) );
		$bridge::topup( $id, 100, 'Funds' );

		$ad       = $this->ad( 'pending' );
		$campaign = $this->campaign( $ad, 'pending', array( 'budget' => 29.99, 'start_date' => $start, 'package_id' => (int) $package->id ) );
		update_post_meta( $ad, '_wbam_campaign_id', $campaign );
		$wpdb->insert( $wpdb->prefix . 'wbam_ad_submissions', array( 'advertiser_id' => $id, 'ad_id' => $ad, 'campaign_id' => $campaign, 'package_id' => (int) $package->id, 'status' => 'pending', 'submitted_at' => gmdate( 'Y-m-d H:i:s' ) ) );
		$submission_id = (int) $wpdb->insert_id;
		$bridge::charge( $id, 29.99, $ad, \WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager::held_note( 'First' ), false, \WBAM_Pro\Core\Revenue_Ledger::SOURCE_AD_PACKAGE );

		$this->assertTrue( Ad_Submission_Manager::get_instance()->approve( $submission_id ) );
		$line = Ad_Submission_Manager::money_line( $submission_id );
		$this->assertSame( 'Held until it starts: $29.99. Balance $70.01.', $line );
		$this->assertStringNotContainsString( 'pays for it from', $line );
		$this->assertSame( 1, $bridge::count_ads_held_until_start( $id ) );

		$second = $this->ad( 'publish' );
		$this->campaign( $second, 'active', array( 'budget' => 29.99, 'start_date' => $start ) );
		$bridge::charge( $id, 29.99, $second, \WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager::held_note( 'Second' ), false, \WBAM_Pro\Core\Revenue_Ledger::SOURCE_AD_PACKAGE );
		$this->assertSame( 2, $bridge::count_ads_held_until_start( $id ) );
		$this->assertSame( 2, $bridge::wallet_totals( array( $user ) )[ $user ]['until_start_ads'] );
		$this->assertEqualsWithDelta( 59.98, $bridge::get_held_until_start( $id ), 0.001 );
	}

	/**
	 * QA round 12: a scheduled, paid flat campaign's By campaign cell is
	 * labelled Held, not Spent (flat_is_held()), and a started one Spent.
	 */
	public function test_by_campaign_cell_says_held_for_a_scheduled_campaign(): void {
		$ad       = $this->ad( 'publish' );
		$campaign = $this->campaign( $ad, 'active', array( 'name' => 'Winter launch', 'start_date' => gmdate( 'Y-m-d H:i:s', time() + 2 * DAY_IN_SECONDS ) ) );
		update_post_meta( $ad, '_wbam_campaign_id', $campaign );
		Credits_Bridge::topup( (int) $this->advertiser->id, 100, 'Funds' );
		Credits_Bridge::charge( (int) $this->advertiser->id, 49, $ad, 'Package purchase: Probe', false, \WBAM_Pro\Core\Revenue_Ledger::SOURCE_AD_PACKAGE );

		$render = static function ( $advertiser ): string {
			$shortcodes = new \WBAM_Pro\Modules\Advertisers\Advertiser_Shortcodes();
			$method     = new \ReflectionMethod( $shortcodes, 'render_tab_wallet' );
			ob_start();
			$method->invoke( $shortcodes, $advertiser );
			return (string) ob_get_clean();
		};
		$html = $render( $this->advertiser );
		$this->assertMatchesRegularExpression( '#data-label="Held"><span class="wbam-campaign-spend__held-word">Held </span>\$49\.00</td>#', $html );
		$this->assertStringNotContainsString( 'data-label="Spent">Held', $html );
	}
}
