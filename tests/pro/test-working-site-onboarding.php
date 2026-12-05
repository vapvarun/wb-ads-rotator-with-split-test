<?php
/**
 * A site that already sells gets no first-day onboarding; a fresh site
 * still does (card 10578414969).
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM\Admin\Setup_Wizard as Free_Wizard;
use WBAM_Pro\Admin\Dashboard_Widget;
use WBAM_Pro\Admin\Setup_Wizard;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Campaigns\Campaign_Manager;

class Test_Working_Site_Onboarding extends Pro_Test_Case {

	public function set_up(): void {
		parent::set_up();
		delete_option( 'wbam_pro_setup_complete' );
		update_option( 'wbam_pro_needs_setup', 1 );
		update_option( 'wbam_pro_onboarding_pointers_enabled', 1 );
	}

	public function test_fresh_site_keeps_the_first_run(): void {
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_campaigns" ); // phpcs:ignore
		Setup_Wizard::get_instance()->maybe_mark_set_up();
		$this->assertFalse( (bool) get_option( 'wbam_pro_setup_complete' ), 'Negative case: no campaigns, the wizard still runs.' );
		$this->assertSame( 1, (int) get_option( 'wbam_pro_needs_setup' ) );
	}

	public function test_a_site_with_campaigns_is_marked_set_up_once(): void {
		$user       = (int) self::factory()->user->create();
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );
		Campaign_Manager::get_instance()->create( array( 'advertiser_id' => $advertiser->id, 'name' => 'Live one', 'pricing_model' => 'flat', 'budget' => 0, 'status' => 'draft' ) );

		Setup_Wizard::get_instance()->maybe_mark_set_up();

		$this->assertTrue( (bool) get_option( 'wbam_pro_setup_complete' ) );
		$this->assertFalse( (bool) get_option( 'wbam_pro_needs_setup' ), 'No activation redirect.' );
		$this->assertSame( 0, (int) get_option( 'wbam_pro_onboarding_pointers_enabled' ), 'No first-install pointers.' );
		$this->assertTrue( Free_Wizard::is_setup_complete(), "Free's Welcome notice and redirect read the same flag." );
	}

	public function test_free_counts_a_site_with_ads_as_set_up(): void {
		delete_option( 'wbam_setup_complete' );
		$this->assertFalse( Free_Wizard::site_has_ads() );
		self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish' ) );
		$this->assertTrue( Free_Wizard::site_has_ads() );
	}

	public function test_widget_shows_todays_work_and_payments_reads_settings(): void {
		update_option( 'wbam_pro_setup_complete', 1 );
		update_option( 'wbam_credits_payment_method', 'manual' );
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		ob_start();
		Dashboard_Widget::render();
		$html = (string) ob_get_clean();

		$this->assertStringNotContainsString( 'First ad created', $html, 'No first-run checklist on a working site.' );
		$this->assertTrue( Dashboard_Widget::collect_extended_state()['stripe_connected'], 'Manual payments count, as on Settings > Payments.' );
	}
}
