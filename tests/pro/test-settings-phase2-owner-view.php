<?php
/**
 * Settings, phase 2 (card 10578521932, group A): one switch for hiding ads
 * from administrators (a saved Administrator role tick moves to it on
 * update), the three Classifieds posting controls in one "Who can post"
 * card with the same fields, and the one-time page-cache notice only on the
 * Settings sections about showing ads.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM\Admin\Admin;
use WBAM\Admin\Settings;
use WBAM\Modules\Targeting\Targeting_Engine;
use WBAM_Pro\Core\Installer;
use WBAM_Pro\Core\Pro_Admin;

class Test_Settings_Phase2_Owner_View extends Pro_Test_Case {

	public function set_up(): void {
		parent::set_up();
		\WBAM\Admin\Notice_Suppressor::reset_advisory_slot();
		$this->snapshot_options( array( 'wbam_pro_settings', 'wbam_settings', 'wbam_purge_cache_notice' ) );
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		unset( $_GET['page'], $_GET['section'] );
		parent::tear_down();
	}

	private function run_upgrade(): void {
		( new Pro_Admin() )->register_settings();
		Settings::get_instance()->register_settings();
		$method = new \ReflectionMethod( Installer::class, 'upgrade_to_4_3_29' );
		$method->invoke( null );
	}

	public function test_a_saved_administrator_role_tick_keeps_ads_hidden_from_admins(): void {
		$pro                     = (array) get_option( 'wbam_pro_settings', array() );
		$pro['ad_blocked_roles'] = array( 'administrator', 'subscriber' );
		update_option( 'wbam_pro_settings', $pro );
		\WBAM\Core\Settings_Helper::update( 'disable_ads_admin', false );

		$this->run_upgrade();

		$this->assertTrue( (bool) Settings::get_instance()->get( 'disable_ads_admin' ), 'Hide from administrators is on.' );
		$roles = (array) get_option( 'wbam_pro_settings' )['ad_blocked_roles'];
		$this->assertNotContains( 'administrator', $roles, 'The role list no longer carries it.' );
		$this->assertContains( 'subscriber', $roles, 'Other ticked roles are kept.' );

		$ad = self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish' ) );
		\WBAM_Pro\Modules\Targeting\Role_Visibility::reset_cache_for_tests();
		$this->assertFalse( ( new Targeting_Engine() )->should_display( $ad ), 'An admin still sees no ads after the update.' );

		// A rerun changes nothing.
		$before = get_option( 'wbam_pro_settings' );
		$this->run_upgrade();
		$this->assertSame( $before, get_option( 'wbam_pro_settings' ) );
	}

	public function test_a_site_that_never_ticked_administrator_is_untouched(): void {
		$pro                     = (array) get_option( 'wbam_pro_settings', array() );
		$pro['ad_blocked_roles'] = array( 'subscriber' );
		update_option( 'wbam_pro_settings', $pro );
		\WBAM\Core\Settings_Helper::update( 'disable_ads_admin', false );

		$this->run_upgrade();

		$this->assertFalse( (bool) Settings::get_instance()->get( 'disable_ads_admin' ) );
		$this->assertSame( array( 'subscriber' ), (array) get_option( 'wbam_pro_settings' )['ad_blocked_roles'] );
	}

	public function test_the_roles_box_no_longer_offers_administrator(): void {
		ob_start();
		( new Pro_Admin() )->render_blocked_roles_field();
		$html = (string) ob_get_clean();

		$this->assertStringNotContainsString( 'value="administrator"', $html, 'Hide from administrators is the one switch.' );
		$this->assertStringContainsString( 'value="subscriber"', $html );
	}

	public function test_who_can_post_holds_the_three_posting_controls_in_order(): void {
		$method = new \ReflectionMethod( Pro_Admin::class, 'render_classifieds_settings' );
		ob_start();
		$method->invoke( new Pro_Admin() );
		$html = (string) ob_get_clean();

		$start = strpos( $html, 'id="wbam-jump-classifieds-posting-access"' );
		$end   = strpos( $html, 'id="wbam-jump-classifieds-label-url"' );
		$this->assertNotFalse( $start );
		$this->assertNotFalse( $end );
		$card = substr( $html, $start, $end - $start );

		$plan   = strpos( $card, 'name="require_membership_to_post"' );
		$users  = strpos( $card, 'name="wbam_allow_user_posting"' );
		$roles  = strpos( $card, 'name="wbam_user_posting_roles[]"' );
		$accept = strpos( $card, 'name="wbam_classifieds_enabled"' );
		$this->assertNotFalse( $plan );
		$this->assertNotFalse( $accept, 'Accept new is in the same card, not under the rules card.' );
		$this->assertTrue( $plan < $users && $users < $roles && $roles < $accept, 'Plan rule, who may post, then the pause switch.' );
		$this->assertSame( 1, substr_count( $html, 'name="wbam_classifieds_enabled"' ), 'Each field once: same saves as before.' );
		$this->assertStringNotContainsString( 'id="wbam-jump-classifieds-user-posting"', $html );
	}

	public function test_page_cache_notice_shows_only_where_ads_are_set_up(): void {
		update_option( 'wbam_purge_cache_notice', 1 );
		set_current_screen( 'wbam-ad_page_wbam-settings' );
		$_GET['page'] = 'wbam-settings';

		$render = static function ( $section ) {
			$_GET['section'] = $section;
			\WBAM\Admin\Notice_Suppressor::reset_advisory_slot(); // One reminder per screen load.
			ob_start();
			Admin::get_instance()->render_purge_cache_notice();
			return (string) ob_get_clean();
		};

		$this->assertStringContainsString( 'Purge your page cache', $render( 'general' ) );
		$this->assertStringContainsString( 'Purge your page cache', $render( 'ads-display' ) );
		$this->assertStringContainsString( 'Purge your page cache', $render( '' ), 'General is the default section.' );
		$this->assertSame( '', $render( 'privacy' ) );
		$this->assertSame( '', $render( 'emails' ) );
	}
}
