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

use WBAM_Pro\Core\Site_Mode;
use WBAM_Pro\Core\Template_Loader;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;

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
		);
		foreach ( $cases as $case ) {
			$this->assertSame( $case[4], Ad_Submission_Manager::ad_status_key( $case[0], $case[1], $case[2], $case[3] ), implode( '|', $case ) );
		}

		$this->assertSame( 'live', Ad_Submission_Manager::ad_group( 'paused' ) );
		$this->assertSame( 'waiting', Ad_Submission_Manager::ad_group( 'awaiting_payment' ) );
		$this->assertSame( 'ended', Ad_Submission_Manager::ad_group( 'rejected' ) );
		$this->assertSame( 'drafts', Ad_Submission_Manager::ad_group( 'draft' ) );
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
		$this->campaign( $live, 'active' );
		$this->campaign( $ended, 'completed', array( 'spent' => 49 ) );

		$states = $this->states( array( $live, $ended, $drafted, $waiting, $draft, $paused ) );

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
}
