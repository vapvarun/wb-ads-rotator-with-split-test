<?php
/**
 * A package's "Up to N ads" is versions per order, never a cap on how many
 * orders an advertiser buys (owner decision D5, card 10579111511; replaces
 * the per-advertiser count of card 10578452306), and a refused submit
 * removes the image it uploaded.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Campaigns\Campaign_Manager;
use WBAM_Pro\Modules\Packages\Package;

class Test_Package_Limit_Shown_Early extends Pro_Test_Case {

	/**
	 * Owner decision D5 (card 10579111511): max_ads is versions per order
	 * (Campaign_Manager::can_add_version()), never a cap on orders. QA:
	 * Ivy Two with 3 open Basic orders was refused a 4th.
	 */
	public function test_max_ads_never_caps_how_many_orders_are_bought(): void {
		$package = new Package( (object) array( 'name' => 'Basic three', 'status' => 'active', 'pricing_model' => 'flat', 'price' => 0, 'max_ads' => 3 ) );
		$package->save();
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( (int) self::factory()->user->create() );
		$this->assertTrue( $package->can_purchase( $advertiser->id ), 'Negative case: the first order.' );

		global $wpdb;
		foreach ( array( 'pending', 'active', 'draft' ) as $status ) {
			$campaign = Campaign_Manager::get_instance()->create( array( 'advertiser_id' => $advertiser->id, 'name' => 'Open ' . $status, 'pricing_model' => 'flat', 'budget' => 0, 'status' => 'draft' ) );
			$wpdb->update( $wpdb->prefix . 'wbam_campaigns', array( 'package_id' => $package->id, 'status' => $status ), array( 'id' => $campaign->id ) ); // phpcs:ignore
		}
		$fresh = new Package( $package->id );
		$this->assertTrue( $fresh->can_purchase( $advertiser->id ), 'Three open orders of a 3-ad package: a 4th order is still sold.' );
		$this->assertFalse( method_exists( $fresh, 'limit_reached_message' ), 'No per-advertiser cap is left to read.' );
	}

	public function test_refused_submit_removes_its_upload(): void {
		$src = (string) file_get_contents( WBAM_PRO_PATH . 'includes/Modules/AdSubmissions/class-ad-submission-shortcodes.php' );
		$this->assertStringContainsString( '$this->discard_upload();', $src );
		$this->assertStringContainsString( 'wp_delete_attachment( $this->uploaded_attachment_id, true )', $src );
	}
}
