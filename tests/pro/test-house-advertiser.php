<?php
/**
 * House ads (owner decision 2026-12-05): the site owner's own ads and
 * listings go live at once and are never charged, so Revenue never counts
 * the owner paying themselves. A member's ad is still reviewed and held.
 * Core cannot create a classified post without its listing row.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Core\Revenue_Ledger;
use WBAM_Pro\Core\Site_Mode;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Packages\Package_Manager;

class Test_House_Advertiser extends Pro_Test_Case {

	private object $package;

	public function set_up(): void {
		parent::set_up();
		$this->snapshot_options( array( 'wbam_pro_settings' ) );
		Site_Mode::apply( Site_Mode::FULL );
		$this->package = Package_Manager::get_instance()->create(
			array(
				'name'              => 'Paid week',
				'pricing_model'     => 'flat',
				'price'             => 30,
				'duration_days'     => 7,
				'requires_approval' => 1,
				'status'            => 'active',
			)
		);
	}

	private function advertiser( string $role ): object {
		$user = (int) self::factory()->user->create( array( 'role' => $role ) );
		$adv  = Advertiser_Manager::get_instance()->get_or_create( $user );
		Advertiser_Manager::get_instance()->update_status( $adv->id, 'active' );
		Credits_Bridge::topup( $adv->id, 100, 'Grant' );
		wp_set_current_user( $user );
		return Advertiser_Manager::get_instance()->get( $adv->id );
	}

	private function submit( object $adv ) {
		return Ad_Submission_Manager::get_instance()->submit_ad(
			$adv->id,
			array(
				'title'     => 'Holiday offer',
				'ad_type'   => 'image',
				'image_url' => self::own_image_url( (int) $adv->id ),
				'click_url' => 'https://example.com',
			),
			(int) $this->package->id
		);
	}

	public function test_owner_ad_is_live_at_once_and_not_charged(): void {
		$admin = $this->advertiser( 'administrator' );
		$this->assertTrue( Credits_Bridge::is_house_advertiser( (int) $admin->id ) );

		$submission = $this->submit( $admin );
		$this->assertNotWPError( $submission );
		$this->assertSame( 'approved', $submission->status, 'No stop in Submissions.' );
		$this->assertSame( 100.0, (float) Credits_Bridge::get_balance( $admin->id ), 'Balance unchanged.' );
		$this->assertSame( 0.0, Revenue_Ledger::net_charged( $admin->id, 'ad', (int) $submission->ad_id ), 'Revenue does not count it.' );
		$this->assertFalse( wbam_can( 'show_billing_ui', $admin ) );
	}

	public function test_member_ad_is_still_reviewed_and_held(): void {
		$member = $this->advertiser( 'subscriber' );
		$this->assertFalse( Credits_Bridge::is_house_advertiser( (int) $member->id ) );

		$submission = $this->submit( $member );
		$this->assertNotWPError( $submission );
		$this->assertSame( 'pending', $submission->status );
		$this->assertSame( 70.0, (float) Credits_Bridge::get_balance( $member->id ) );
		$this->assertSame( 30.0, Revenue_Ledger::net_charged( $member->id, 'campaign', (int) $submission->campaign_id ), 'Held on the order (D5).' );
	}

	public function test_core_cannot_create_a_classified_post(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertFalse( current_user_can( get_post_type_object( 'wbam-classified' )->cap->create_posts ) );

		$request = new \WP_REST_Request( 'POST', '/wp/v2/wbam-classified' );
		$request->set_param( 'title', 'Orphan' );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );
	}
}
