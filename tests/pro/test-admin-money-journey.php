<?php
/**
 * Admin side of the money journey (card 10578838917, QA matrix 2026-12-06).
 *
 * Each case fails on the old code:
 * - C20: an inactive plan could not be activated again.
 * - C7: the Add new advertiser search offered users who already are advertisers.
 * - D17: the top menu carried no total of its sub-items' waiting counts.
 * - Round 3: an owner's deduction read Paid; an unapproved hold read Paid on
 *   Transactions; a short Balance quoted a negative Balance after.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Memberships\Membership_Manager;

class Test_Admin_Money_Journey extends Pro_Test_Case {

	public function test_an_inactive_plan_can_be_activated_again(): void {
		$m    = Membership_Manager::get_instance();
		$plan = (int) $m->save_plan( array( 'name' => 'Reactivate me', 'price' => 5, 'billing_cycle' => 'monthly', 'status' => 'active' ) );
		$this->assertTrue( $m->delete_plan( $plan ) );
		$this->assertSame( 'inactive', $m->get_plan( $plan )->status );
		$this->assertTrue( $m->set_plan_status( $plan, 'active' ) );
		$this->assertSame( 'active', $m->get_plan( $plan )->status );
	}

	public function test_user_search_leaves_out_existing_advertisers(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$advertiser = (int) self::factory()->user->create();
		Advertiser_Manager::get_instance()->get_or_create( $advertiser );

		$request = new \WP_REST_Request( 'GET', '/wp/v2/users' );
		$request->set_param( 'wbam_not_advertiser', 1 );
		$args = apply_filters( 'rest_user_query', array(), $request );
		$this->assertContains( $advertiser, $args['exclude'] );

		$plain = apply_filters( 'rest_user_query', array(), new \WP_REST_Request( 'GET', '/wp/v2/users' ) );
		$this->assertArrayNotHasKey( 'exclude', $plain, 'Other user searches are untouched.' );
	}

	public function test_top_menu_shows_the_total_of_its_badges(): void {
		global $menu, $submenu;
		$parent         = 'edit.php?post_type=wbam-ad';
		$saved          = array( $menu, $submenu );
		$menu           = array( 26 => array( 'WB Ad Manager', 'edit_posts', $parent ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$submenu        = array( // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			$parent => array(
				array( 'Submissions <span class="awaiting-mod">3</span>', 'manage_options', 'wbam-submissions' ),
				array( 'Partnerships <span class="awaiting-mod count-2"><span class="pending-count">2</span></span>', 'manage_options', 'wbam-partnerships' ),
				array( 'Settings', 'manage_options', 'wbam-settings' ),
			),
		);
		( new \WBAM_Pro\Core\Pro_Admin() )->add_menu_total_badge();
		$label = $menu[26][0];
		list( $menu, $submenu ) = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$this->assertStringContainsString( '<span class="pending-count">5</span>', $label );
	}

	private function row( array $fields ): \WBAM_Pro\Core\Ledger_Row {
		return new \WBAM_Pro\Core\Ledger_Row( (object) array_merge( array( 'id' => 1, 'user_id' => 1, 'item_id' => 0, 'created_at' => '2026-12-01 10:00:00', 'revenue_source' => '' ), $fields ) );
	}

	/**
	 * Round 3: an owner's deduction reads "Correction" everywhere Revenue does.
	 */
	public function test_owner_deduction_reads_correction_on_every_screen(): void {
		$row = $this->row( array( 'entry_type' => 'deduction', 'amount' => -10, 'note' => 'QA X4 deduct', 'revenue_source' => \WBAM_Pro\Core\Revenue_Ledger::SOURCE_CORRECTION ) );
		$this->assertSame( 'Correction', $row->get_type_label() );
		$this->assertSame( 'Correction by the site owner: QA X4 deduct', $row->member_line( $row->get_display_note() ) );
		$this->assertSame( 'Correction', \WBAM_Pro\Modules\Advertisers\Advertiser_Documents::receipt_data( $row )['type_label'] );
	}

	/**
	 * Round 3: a hold whose ad was never approved reads Held (not Paid) on
	 * Transactions, and a row never says its kind twice there.
	 */
	public function test_unapproved_hold_reads_held_and_notes_drop_the_kind_word(): void {
		$ad   = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad' ) );
		$hold = $this->row( array( 'entry_type' => 'deduction', 'amount' => -49, 'item_id' => $ad, 'note' => \WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager::held_note( 'QA ad' ) ) );
		$this->assertSame( 'Held', $hold->get_type_label() );
		$this->assertSame( 'QA ad', $hold->note_after_type() );
		$this->assertSame( 'Held for review: QA ad', $hold->member_line( $hold->get_display_note() ), 'The member line keeps its word.' );

		$released = $this->row( array( 'entry_type' => 'topup', 'amount' => 49, 'item_id' => $ad, 'note' => \WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager::released_note( 'QA ad', 'rejected' ) ) );
		$this->assertSame( 'Released', $released->get_type_label() );
		$this->assertSame( 'QA ad not approved', $released->note_after_type() );
	}

	/**
	 * Round 3: a Balance short of the plan quotes what to add, never a
	 * negative "Balance after".
	 */
	public function test_short_balance_quotes_what_to_add(): void {
		$user       = (int) self::factory()->user->create();
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );
		\WBAM_Pro\Core\Credits_Bridge::topup( (int) $advertiser->id, 8.2, 'Funds' );
		$plan  = (object) array( 'price' => 9.0, 'billing_cycle' => 'monthly' );
		$quote = Membership_Manager::get_instance()->subscribe_quote( $advertiser, $plan );
		$this->assertSame( '', $quote['balance_after'] );
		$this->assertSame( wbam_format_price( 0.8 ), $quote['short'] );

		\WBAM_Pro\Core\Credits_Bridge::topup( (int) $advertiser->id, 10, 'Funds' );
		$quote = Membership_Manager::get_instance()->subscribe_quote( $advertiser, $plan );
		$this->assertSame( '', $quote['short'] );
		$this->assertSame( wbam_format_price( 9.2 ), $quote['balance_after'] );
	}

	/**
	 * QA Y3: a paid hold's receipt dated the payment at submit. It is paid
	 * when the ad is approved, so it is dated then.
	 */
	public function test_paid_hold_is_dated_at_approval(): void {
		global $wpdb;
		$ad         = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad' ) );
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( (int) self::factory()->user->create() );
		$wpdb->insert(
			$wpdb->prefix . 'wbam_ad_submissions',
			array( 'advertiser_id' => (int) $advertiser->id, 'ad_id' => $ad, 'status' => 'approved', 'submitted_at' => '2026-12-01 10:00:00', 'reviewed_at' => '2026-12-03 15:30:00' )
		);
		$this->assertSame( '', $wpdb->last_error );
		wp_cache_delete( $ad, 'wbam_pro_approved_ads' );
		$hold = $this->row( array( 'entry_type' => 'deduction', 'amount' => -29.99, 'item_id' => $ad, 'note' => \WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager::held_note( 'QA ad' ) ) );
		$this->assertSame( 'paid', $hold->member_kind() );
		$this->assertSame( strtotime( '2026-12-03 15:30:00 UTC' ), $hold->paid_timestamp() );

		$topup = $this->row( array( 'entry_type' => 'topup', 'amount' => 50, 'note' => 'Card payment' ) );
		$this->assertSame( $topup->get_timestamp(), $topup->paid_timestamp(), 'Other rows keep their own time.' );
	}

	/**
	 * QA Z2: the Paid tab held Correction rows (member) and Held rows
	 * (admin), and receipts said the status twice. Tabs, receipt title and
	 * footer read the row's own word.
	 */
	public function test_tabs_and_receipts_follow_the_row_word(): void {
		$user       = (int) self::factory()->user->create();
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );
		$id         = (int) $advertiser->id;
		$bridge     = \WBAM_Pro\Core\Credits_Bridge::class;
		$bridge::topup( $id, 100, 'Funds' );
		$bridge::charge( $id, 10, 0, 'Campaign: Spring', false, \WBAM_Pro\Core\Revenue_Ledger::SOURCE_CAMPAIGN_SPEND );
		$ad = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad' ) );
		$bridge::charge( $id, 25, $ad, \WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager::held_note( 'Held ad' ), false, \WBAM_Pro\Core\Revenue_Ledger::SOURCE_AD_PACKAGE );
		$bridge::adjust( $id, -1, 'QA deduct' );

		$member = $bridge::member_history( $id );
		$this->assertSame( 1, $member['counts']['paid'], 'Paid is the campaign charge only.' );
		$this->assertSame( 1, $member['counts']['held'] );
		$this->assertSame( 1, $member['counts']['correction'] );
		$paid = $bridge::member_history( $id, array( 'kind' => 'paid' ) )['rows'];
		$this->assertCount( 1, $paid );
		$this->assertSame( 'paid', $paid[0]->member_kind() );

		$admin = $bridge::count_ledger_by_kind( array( 'user_id' => $user ) );
		$this->assertSame( 1, $admin['deduction'] );
		$this->assertSame( 1, $admin['hold'] );
		$this->assertSame( 1, $admin['correction'] );
		$held_rows = $bridge::query_ledger( array( 'user_id' => $user, 'kind' => 'hold' ) );
		$this->assertCount( 1, $held_rows );
		$this->assertCount( 1, $bridge::query_ledger( array( 'user_id' => $user, 'kind' => 'deduction' ) ) );

		$held_receipt = \WBAM_Pro\Modules\Advertisers\Advertiser_Documents::receipt_data( new \WBAM_Pro\Core\Ledger_Row( $held_rows[0] ) );
		$this->assertSame( 'Held', $held_receipt['type_label'] );
		$this->assertSame( 'Held ad', $held_receipt['description'], 'The ad name, not the status again.' );

		$correction = $bridge::member_history( $id, array( 'kind' => 'correction' ) )['rows'][0];
		$receipt    = \WBAM_Pro\Modules\Advertisers\Advertiser_Documents::receipt_data( $correction );
		$this->assertSame( 'Correction', $receipt['type_label'] );
		$this->assertStringNotContainsString( 'Paid', $receipt['total_label'] );
	}

	public function test_general_offline_payment_is_not_called_a_bank_transfer(): void {
		$row = $this->row( array( 'entry_type' => 'topup', 'amount' => 20, 'note' => 'Paid by cash', 'revenue_source' => \WBAM_Pro\Core\Revenue_Ledger::SOURCE_OFFLINE_PAYMENT ) );
		$this->assertSame( 'Paid offline', $row->payment_method() );
		$bank = $this->row( array( 'entry_type' => 'topup', 'amount' => 20, 'note' => 'Bank transfer WBAM-1-ABCD', 'revenue_source' => \WBAM_Pro\Core\Revenue_Ledger::SOURCE_OFFLINE_PAYMENT ) );
		$this->assertSame( 'Bank transfer', $bank->payment_method() );
	}

	/** QA round 6: an older owner deduction (no revenue Correction row) reads Correction, as its tab does. */
	public function test_older_owner_deduction_reads_correction_from_its_ledger_reason(): void {
		$row = $this->row( array( 'entry_type' => 'deduction', 'amount' => -5, 'note' => 'Old deduct', 'reason' => 'admin_adjust' ) );
		$this->assertSame( 'Correction', $row->get_type_label() );
		$this->assertSame( 'correction', $row->member_kind() );
	}

	/** QA Z6: one click-rate formatter: a dash with no views, two decimals otherwise. */
	public function test_click_rate_has_one_form(): void {
		$this->assertSame( '-', wbam_pro_click_rate( 0, 0 ) );
		$this->assertSame( number_format_i18n( 2.5, 2 ) . '%', wbam_pro_click_rate( 200, 5 ) );
	}
}
