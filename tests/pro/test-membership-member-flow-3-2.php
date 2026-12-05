<?php
/**
 * Membership member flow (card 10578491753): plan cards list each limit once
 * in the plan's words, plan payments say what each row was, and portal
 * numbers count an advertiser's ads by _wbam_advertiser_id, never by who
 * authored the post.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Modules\Advertisers\Advertiser;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Memberships\Membership_Manager;

class Test_Membership_Member_Flow_3_2 extends Pro_Test_Case {

	public function test_limit_lines_say_active_and_per_cycle(): void {
		$m = Membership_Manager::get_instance();
		$this->assertSame(
			array( '5 active classifieds', '3 Featured upgrades a month' ),
			$m->plan_limit_lines( (object) array( 'max_listings' => 5, 'max_featured' => 3, 'billing_cycle' => 'monthly' ) )
		);
		$this->assertSame(
			array( 'Unlimited active classifieds', '1 Featured upgrade a year' ),
			$m->plan_limit_lines( (object) array( 'max_listings' => 0, 'max_featured' => 1, 'billing_cycle' => 'yearly' ) )
		);
	}

	public function test_payments_say_first_switch_and_refund(): void {
		if ( ! Credits_Bridge::is_enabled() ) {
			$this->markTestSkipped( 'Payments off.' );
		}
		$m    = Membership_Manager::get_instance();
		$user = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$adv  = Advertiser_Manager::get_instance()->get_or_create( $user );
		Advertiser_Manager::get_instance()->update_status( (int) $adv->id, 'active' );
		Credits_Bridge::topup( (int) $adv->id, 100, 'test' );

		$a = (int) $m->save_plan( array( 'name' => 'Plan A', 'price' => 19, 'billing_cycle' => 'monthly', 'status' => 'active' ) );
		$b = (int) $m->save_plan( array( 'name' => 'Plan B', 'price' => 9, 'billing_cycle' => 'monthly', 'status' => 'active' ) );
		$this->assertIsInt( $m->subscribe( (int) $adv->id, $a ) );
		$this->assertIsInt( $m->subscribe( (int) $adv->id, $b ) );

		$labels = array();
		foreach ( $m->plan_payments( (int) $adv->id )['rows'] as $row ) {
			$labels[] = $m->payment_label( $row, (int) $row->item_id === $a ? 'Plan A' : 'Plan B' );
		}
		$this->assertContains( 'Plan A, first period', $labels );
		$this->assertContains( 'Switched to Plan B', $labels );
		$this->assertContains( 'Back to your Balance: unused part of Plan A', $labels );
		$this->assertNotContains( 'Switched to Plan A', $labels, 'The plan switched out is not the one switched to.' );
	}

	public function test_portal_totals_count_the_advertisers_ads_not_the_authors(): void {
		global $wpdb;
		$author = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$house  = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_author' => $author ) );
		$theirs = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_author' => $author ) );
		update_post_meta( $theirs, '_wbam_advertiser_id', '8801' );
		foreach ( array( $house, $house, $theirs ) as $ad ) {
			$wpdb->insert( $wpdb->prefix . 'wbam_analytics', array( 'ad_id' => $ad, 'event_type' => 'impression', 'ip_hash' => wp_generate_password( 12, false ), 'created_at' => current_time( 'mysql' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		$advertiser = new Advertiser( (object) array( 'id' => 8801, 'user_id' => $author ) );
		$this->assertSame( 1, $advertiser->get_total_impressions(), 'Only the ad linked to the advertiser; the author\'s house ads stay out.' );
	}
}
