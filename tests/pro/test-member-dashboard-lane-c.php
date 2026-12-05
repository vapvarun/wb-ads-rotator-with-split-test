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
		unset( $_GET['listing_status'], $_GET['listing_q'], $_GET['listing_sort'], $_GET['listing_page'] );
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
		$this->assertStringNotContainsString( 'wbam-renew', $far, 'No Renew a month before the end.' );
		$this->assertMatchesRegularExpression( '#class="wbam-more__menu">.*Mark sold#s', $far, 'Mark sold sits in More.' );

		$soon = $this->row( $html, 'Ends soon' );
		$this->assertStringContainsString( 'wbam-renew', $soon );
		$this->assertStringContainsString( 'Renew to keep it listed.', $soon );

		$this->assertStringContainsString( 'wbam-renew', $this->row( $html, 'Gone' ) );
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
}
