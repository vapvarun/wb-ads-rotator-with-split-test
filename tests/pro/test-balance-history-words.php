<?php
/**
 * Balance history to the decided board (card 10578491753): one sentence per
 * row in the words the emails use (Funds added, Paid, Held for review,
 * Released), filter counts from COUNT queries, search inside a filter, and
 * Paid paging past the held rows it leaves out. No per-row badge.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Core\Revenue_Ledger;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Advertisers\Advertiser_Shortcodes;

class Test_Balance_History_Words extends Pro_Test_Case {

	private object $advertiser;

	public function set_up(): void {
		parent::set_up();

		$user             = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );
		Advertiser_Manager::get_instance()->update_status( (int) $this->advertiser->id, 'active' );
		$this->advertiser = Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id );
		wp_set_current_user( $user );

		Credits_Bridge::topup( $this->advertiser->id, 500, 'Bank transfer WBAM-1-AAAA' );
		Credits_Bridge::charge( $this->advertiser->id, 25, 501, 'Package purchase: Gold', false, Revenue_Ledger::SOURCE_AD_PACKAGE );
		Credits_Bridge::charge( $this->advertiser->id, 49, 502, Ad_Submission_Manager::held_note( 'Spring sale' ), false, Revenue_Ledger::SOURCE_AD_PACKAGE );
		Credits_Bridge::credit( $this->advertiser->id, 49, 502, Ad_Submission_Manager::released_note( 'Spring sale', 'rejected' ), Revenue_Ledger::SOURCE_AD_PACKAGE );
	}

	public function tear_down(): void {
		unset( $_GET['history'], $_GET['history_search'], $_GET['balance_page'] );
		parent::tear_down();
	}

	private function render(): string {
		$shortcodes = new Advertiser_Shortcodes();
		$render     = new \ReflectionMethod( $shortcodes, 'render_tab_wallet' );
		ob_start();
		$render->invoke( $shortcodes, $this->advertiser );
		return (string) ob_get_clean();
	}

	public function test_each_row_is_one_sentence_in_the_email_words(): void {
		$html = $this->render();

		$this->assertStringContainsString( 'Funds added: Bank transfer WBAM-1-AAAA', $html );
		$this->assertStringContainsString( 'Paid: Gold', $html, 'The package prefix is dropped after Paid.' );
		$this->assertStringContainsString( 'Held for review: Spring sale', $html );
		$this->assertStringContainsString( 'Released: Spring sale not approved', $html );
		$this->assertStringNotContainsString( 'wbam-transaction-card', $html, 'No tall card per row.' );
		$this->assertStringNotContainsString( 'wbam-btn-sm wbam-btn-outline', $html, 'Receipt is a small link, not a button.' );
	}

	public function test_counts_filters_and_search_run_in_the_query(): void {
		$all = Credits_Bridge::member_history( $this->advertiser->id );
		$this->assertSame(
			array(
				'all'      => 4,
				'added'    => 1,
				'paid'     => 1,
				'held'     => 1,
				'released' => 1,
				'correction' => 0,
			),
			$all['counts']
		);

		$held = Credits_Bridge::member_history( $this->advertiser->id, array( 'kind' => 'held' ) );
		$this->assertSame( 1, $held['total'] );
		$this->assertSame( 'held', $held['rows'][0]->member_kind() );

		$spring = Credits_Bridge::member_history(
			$this->advertiser->id,
			array(
				'search' => 'Spring',
				'kind'   => 'paid',
			)
		);
		$this->assertSame( 2, $spring['counts']['all'] );
		$this->assertSame( 1, $spring['counts']['held'] );
		$this->assertSame( 0, $spring['counts']['paid'], 'A held row is never counted as Paid.' );
		$this->assertSame( array(), $spring['rows'] );

		$_GET['history'] = 'released';
		$html            = $this->render();
		$this->assertSame( 1, substr_count( $html, 'class="wbam-history__row"' ) );
		$this->assertStringContainsString( 'aria-current="page"', $html, 'The pill shows the filter in use.' );

		$_GET['history']        = '';
		$_GET['history_search'] = 'nothing like this';
		$html                   = $this->render();
		$this->assertStringContainsString( 'Nothing in your history matches', $html );
		$this->assertStringContainsString( 'Clear search and filters', $html );
	}

	public function test_paid_pages_past_the_held_rows(): void {
		for ( $i = 1; $i <= 3; $i++ ) {
			Credits_Bridge::charge( $this->advertiser->id, 1, 600 + $i, Ad_Submission_Manager::held_note( "Held {$i}" ), false, Revenue_Ledger::SOURCE_AD_PACKAGE );
		}
		for ( $i = 1; $i <= 24; $i++ ) {
			Credits_Bridge::charge( $this->advertiser->id, 1, 700 + $i, "Package purchase: P{$i}", false, Revenue_Ledger::SOURCE_AD_PACKAGE );
		}

		$page2 = Credits_Bridge::member_history(
			$this->advertiser->id,
			array(
				'kind'   => 'paid',
				'offset' => 20,
			)
		);
		$this->assertSame( 25, $page2['total'] );
		$this->assertCount( 5, $page2['rows'] );
		foreach ( $page2['rows'] as $row ) {
			$this->assertSame( 'paid', $row->member_kind() );
		}
		$this->assertSame( 'Package purchase: Gold', $page2['rows'][4]->get_note(), 'Oldest paid row last.' );
	}
	/**
	 * QA walk (card 10578838872): after approval the "Held for review" row
	 * still said Held. The ledger row is not rewritten; its word follows the
	 * ad's submission, so an approved hold reads and counts as Paid.
	 */
	public function test_an_approved_hold_reads_as_paid(): void {
		global $wpdb;
		$ad = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad' ) );
		Credits_Bridge::charge( $this->advertiser->id, 30, $ad, Ad_Submission_Manager::held_note( 'Summer sale' ), false, Revenue_Ledger::SOURCE_AD_PACKAGE );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'wbam_ad_submissions',
			array(
				'advertiser_id' => (int) $this->advertiser->id,
				'ad_id'         => $ad,
				'status'        => 'approved',
			)
		);

		$all = Credits_Bridge::member_history( $this->advertiser->id );
		$this->assertSame( 1, $all['counts']['held'], 'Only the hold still waiting counts as Held.' );
		$this->assertSame( 2, $all['counts']['paid'] );
		$this->assertSame( 'paid', $all['rows'][0]->member_kind() );
		$this->assertSame( 'Paid: Summer sale', $all['rows'][0]->member_line( $all['rows'][0]->get_display_note() ) );
	}

	/**
	 * QA round 12: complimentary funds use the admin's word in the member
	 * history, and the Added card counts payments only.
	 */
	public function test_complimentary_funds_read_as_admin_and_are_not_payments(): void {
		Credits_Bridge::adjust( $this->advertiser->id, 10, 'Welcome bonus', Revenue_Ledger::SOURCE_COMPLIMENTARY_CREDIT );
		Credits_Bridge::adjust( $this->advertiser->id, 20, 'Cheque 1042', Revenue_Ledger::SOURCE_OFFLINE_PAYMENT );
		$html = $this->render();

		$this->assertStringContainsString( 'Complimentary funds: Welcome bonus', $html );
		$this->assertStringNotContainsString( 'Funds added: Welcome bonus', $html );
		foreach ( Credits_Bridge::get_ledger( $this->advertiser->id, 20 ) as $row ) {
			if ( false !== strpos( (string) $row->get_display_note(), 'Welcome bonus' ) ) {
				$this->assertSame( 'Complimentary funds', $row->get_type_label(), 'Admin reads the same word.' );
			}
		}

		$totals = Credits_Bridge::member_period_totals( $this->advertiser->id, gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) );
		$this->assertSame( 1, $totals['paid_count'], 'The offline payment only; the gift and the owner grant are not payments.' );
		$this->assertStringContainsString( 'Last 30 days · 1 payment', $html );
		$this->assertStringNotContainsString( '2 payments', $html );
	}
}
