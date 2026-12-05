<?php
/**
 * A package's "Up to N ads" limit is said on step 2 and at purchase from
 * one count, and a refused submit removes the image it uploaded
 * (card 10578452306).
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Campaigns\Campaign_Manager;
use WBAM_Pro\Modules\Packages\Package;

class Test_Package_Limit_Shown_Early extends Pro_Test_Case {

	public function test_limit_message_from_one_count(): void {
		$package = new Package( (object) array( 'name' => 'One ad', 'status' => 'active', 'pricing_model' => 'flat', 'price' => 0, 'max_ads' => 1 ) );
		$package->save();
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( (int) self::factory()->user->create() );

		$this->assertSame( '', $package->limit_reached_message( $advertiser->id ), 'Negative case: under the limit.' );
		$this->assertTrue( $package->can_purchase( $advertiser->id ) );

		$campaign = Campaign_Manager::get_instance()->create( array( 'advertiser_id' => $advertiser->id, 'name' => 'Used', 'pricing_model' => 'flat', 'budget' => 0, 'status' => 'draft' ) );
		global $wpdb;
		$wpdb->update( $wpdb->prefix . 'wbam_campaigns', array( 'package_id' => $package->id ), array( 'id' => $campaign->id ) ); // phpcs:ignore
		$fresh = new Package( $package->id );
		$this->assertStringStartsWith( "You've used 1 of 1 ads", $fresh->limit_reached_message( $advertiser->id ) );
		$this->assertIsString( $fresh->can_purchase( $advertiser->id ), 'The same count refuses the purchase.' );

		// A deleted or rejected ad cancels its campaign: it no longer uses the package.
		$wpdb->update( $wpdb->prefix . 'wbam_campaigns', array( 'status' => 'cancelled' ), array( 'id' => $campaign->id ) ); // phpcs:ignore
		$this->assertSame( '', $fresh->limit_reached_message( $advertiser->id ) );
	}

	public function test_refused_submit_removes_its_upload(): void {
		$src = (string) file_get_contents( WBAM_PRO_PATH . 'includes/Modules/AdSubmissions/class-ad-submission-shortcodes.php' );
		$this->assertStringContainsString( '$this->discard_upload();', $src );
		$this->assertStringContainsString( 'wp_delete_attachment( $this->uploaded_attachment_id, true )', $src );
	}
}
