<?php
/**
 * Small portal and admin fixes from the 3.2.0 QA pass.
 *
 * - Card 10578380202: "Cancel and return to My Ads" kept action=new and
 *   reopened the Create Ad form.
 * - Card 10578257477: a pending advertiser ad on All Ads offers "Review in
 *   Submissions" and its status names where the review happens.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;

class Test_Portal_Small_Fixes extends Pro_Test_Case {

	public function test_create_ad_cancel_link_goes_to_my_ads(): void {
		$src = (string) file_get_contents( WBAM_PRO_PATH . 'templates/portal/ad-form.php' );
		$this->assertStringContainsString( "add_query_arg( 'tab', 'ads', wbam_get_portal_url() )", $src );
		$this->assertStringNotContainsString( "esc_url( add_query_arg( 'tab', 'ads' ) )", $src, 'A base-less link keeps action=new.' );
	}

	public function test_pending_ad_row_offers_review_in_submissions(): void {
		global $wpdb;
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$ad_id = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'pending' ) );
		$seller     = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$advertiser = \WBAM_Pro\Modules\Advertisers\Advertiser_Manager::get_instance()->get_or_create( $seller );
		$wpdb->insert( $wpdb->prefix . 'wbam_ad_submissions', array( 'ad_id' => $ad_id, 'advertiser_id' => (int) $advertiser->id, 'status' => 'pending', 'submitted_at' => current_time( 'mysql', true ) ) ); // phpcs:ignore
		$submission_id = (int) $wpdb->insert_id;

		$manager = Ad_Submission_Manager::get_instance();
		$actions = $manager->pending_ad_row_actions( array(), get_post( $ad_id ) );
		$this->assertArrayHasKey( 'wbam_review', $actions );
		$this->assertStringContainsString( 'submission_id=' . $submission_id, $actions['wbam_review'] );

		$status = $manager->pending_ad_status( array( 'state' => \WBAM\Core\Ad_Status::PENDING, 'label' => '', 'reason' => 'Waiting for review.' ), $ad_id );
		$this->assertStringContainsString( 'Submissions', $status['reason'] );
	}
}
