<?php
/**
 * What Pro adds to the settings, setup and overview abilities, and totals that count more than one page.
 *
 * @package WBAM\Tests\Pro
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Settings_Helper;
use WBAM_Pro\Core\Site_Mode;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Campaigns\Campaign_Manager;

/**
 * @group pro
 */
class Test_Site_Abilities_Pro extends Pro_Test_Case {

	public function set_up(): void {
		parent::set_up();
		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'The Abilities API needs WordPress 6.9.' );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	private function run_ability( string $name, array $input = array() ) {
		return wp_get_ability( $name )->execute( $input );
	}

	private function values(): array {
		$result = $this->run_ability( 'wbam/get-settings' );
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		return array_column( $result['settings'], 'value', 'id' );
	}

	private function update( array $settings, bool $dry_run = false ) {
		return $this->run_ability(
			'wbam/update-settings',
			array(
				'settings' => $settings,
				'dry_run'  => $dry_run,
			)
		);
	}

	private function advertiser(): int {
		return (int) Advertiser_Manager::get_instance()->create(
			self::factory()->user->create(),
			array(
				'company_name' => 'Acme',
				'status'       => 'active',
			)
		)->id;
	}

	public function test_a_dry_run_names_exactly_what_the_save_then_changes(): void {
		Site_Mode::apply( Site_Mode::FULL );
		foreach ( array(
			array( 'site_mode' => Site_Mode::PUBLISHER ),
			array( 'site_mode' => Site_Mode::CLASSIFIEDS ),
			array( 'module_wallet' => false ),
			array( 'module_links' => false ),
			array( 'site_mode' => Site_Mode::FULL ),
			array( 'site_mode' => Site_Mode::PAID, 'module_reviews' => true, 'module_classifieds' => true ),
			array( 'currency' => 'EUR', 'classifieds_url_slug' => 'Garage Sale', 'classifieds_featured_price' => 5.509, 'email_low_balance' => false, 'blocked_terms' => "casino\nrival.example" ),
		) as $change ) {
			$before = $this->values();
			$dry    = $this->update( $change, true );
			$this->assertIsArray( $dry, is_wp_error( $dry ) ? $dry->get_error_message() : '' );
			$this->assertSame( $before, $this->values(), 'A dry run saves nothing.' );

			$done = $this->update( $change );
			$this->assertSame( $dry['changed'], $done['changed'] );
			$after = $this->values();
			foreach ( $done['changed'] as $row ) {
				if ( isset( $after[ $row['id'] ] ) ) {
					$this->assertSame( $row['new'], $after[ $row['id'] ], $row['id'] . ' after ' . wp_json_encode( $change ) );
				}
			}
			// Nothing changed without being named.
			$named = array_column( $done['changed'], 'new', 'id' );
			foreach ( array_intersect_key( $before, $after ) as $id => $value ) {
				if ( $value !== $after[ $id ] ) {
					$this->assertArrayHasKey( $id, $named, "$id changed silently after " . wp_json_encode( $change ) );
				}
			}
		}
		$this->assertSame( 'eur', get_option( 'wbam_pro_settings' )['currency'] );
		$this->assertSame( 'garage-sale', get_option( 'wbam_pro_classifieds_settings' )['url_slug'] );
	}

	public function test_a_module_change_switches_off_what_needs_it_and_makes_the_mode_custom(): void {
		Site_Mode::apply( Site_Mode::FULL );
		$changed = array_column( $this->update( array( 'module_wallet' => false ) )['changed'], 'new', 'id' );
		$this->assertFalse( $changed['module_campaigns'] );
		$this->assertFalse( $changed['module_messaging'], 'A dependent of a dependent.' );
		$this->assertSame( Site_Mode::CUSTOM, $changed['site_mode'] );
		$this->assertSame( Site_Mode::CUSTOM, Site_Mode::current() );

		$error = $this->update( array( 'module_campaigns' => true ) );
		$this->assertWPError( $error, 'Campaigns needs the wallet.' );
		$this->assertFalse( Settings_Helper::is_module_enabled( 'campaigns' ) );
	}

	public function test_switching_a_module_off_and_changing_its_settings_in_one_call_saves_both(): void {
		Site_Mode::apply( Site_Mode::FULL );
		$done = $this->update(
			array(
				'module_classifieds'             => false,
				'classifieds_max_images'         => 7,
				'max_classifieds_per_advertiser' => 3,
				'email_featured_downgrade_notification'        => false,
				'module_links'                   => false,
				'link_cloak_prefix'              => 'out',
			)
		);
		$this->assertIsArray( $done, is_wp_error( $done ) ? $done->get_error_message() : '' );
		$classifieds = get_option( 'wbam_pro_classifieds_settings' );
		$this->assertSame( 7, $classifieds['max_images'] );
		$this->assertArrayNotHasKey( '', $classifieds );
		$this->assertSame( 3, get_option( 'wbam_pro_settings' )['max_classifieds_per_advertiser'] );
		$this->assertSame( 'out', get_option( 'wbam_settings' )['link_cloak_prefix'] );
		$this->assertFalse( Settings_Helper::is_module_enabled( 'classifieds' ) );
		$this->assertFalse( Settings_Helper::is_module_enabled( 'links' ) );
	}

	public function test_old_values_bring_a_custom_site_back(): void {
		Site_Mode::apply( Site_Mode::FULL );
		$this->update( array( 'module_reviews' => false ) );
		$before = $this->values();
		$stored = get_option( 'wbam_pro_settings' );
		$this->assertSame( Site_Mode::CUSTOM, $before['site_mode'] );

		$done = $this->update( array( 'site_mode' => Site_Mode::PUBLISHER ) );
		$this->assertFalse( wbam_can( 'show_billing_ui' ) );
		$back = $this->update( array_column( $done['changed'], 'old', 'id' ) );
		$this->assertIsArray( $back, is_wp_error( $back ) ? $back->get_error_message() : '' );
		$this->assertSame( $before, $this->values() );
		$this->assertEquals( $stored, get_option( 'wbam_pro_settings' ), 'What advertisers may see comes back too.' );

		// Custom on its own switches no module.
		$this->update( array( 'site_mode' => Site_Mode::PAID ) );
		$modules = Settings_Helper::get( 'enabled_modules' );
		$this->update( array( 'site_mode' => Site_Mode::CUSTOM ) );
		$this->assertSame( Site_Mode::CUSTOM, Site_Mode::current() );
		$this->assertEquals( $modules, Settings_Helper::get( 'enabled_modules' ) );
	}

	public function test_one_wrong_value_keeps_every_group_as_it_was(): void {
		$before = $this->values();
		$error  = $this->update(
			array(
				'currency'                 => 'EUR',
				'module_links'             => false,
				'trust_approvals_required' => 99,
			)
		);
		$this->assertWPError( $error );
		$this->assertSame( $before, $this->values() );
	}

	public function test_setup_applies_the_choices_once_and_never_replaces_a_chosen_mode(): void {
		delete_option( 'wbam_pro_setup_complete' );
		delete_option( 'wbam_credits_payment_method' );
		delete_option( 'wbam_page_advertise' );

		$this->run_ability( 'wbam/run-setup', array( 'site_mode' => Site_Mode::PAID ) );
		$this->assertFalse( (bool) get_option( 'wbam_pro_setup_complete' ), 'A site that sells is not ready without a way to be paid.' );

		$done = $this->run_ability(
			'wbam/run-setup',
			array(
				'site_mode'             => Site_Mode::PAID,
				'manual_top_up'         => true,
				'create_advertise_page' => true,
			)
		);
		$this->assertNotWPError( $done );
		$this->assertTrue( (bool) get_option( 'wbam_pro_setup_complete' ) );
		$this->assertSame( 'publish', get_post_status( Settings_Helper::get_page( 'advertise' ) ) );

		$again = $this->run_ability( 'wbam/run-setup', array( 'site_mode' => Site_Mode::PUBLISHER, 'create_advertise_page' => true ) );
		$this->assertCount( 2, $again['kept'] );
		$this->assertSame( Site_Mode::PAID, Site_Mode::current() );
	}

	public function test_totals_count_every_page_and_a_campaign_needs_an_advertiser(): void {
		$first = $this->advertiser();
		$this->advertiser();
		$ads = self::factory()->post->create_many(
			2,
			array(
				'post_type'  => 'wbam-ad',
				'meta_input' => array( '_wbam_advertiser_id' => $first ),
			)
		);

		$campaign = array(
			'ad_id'   => $ads[0],
			'name'    => 'Spring',
			'confirm' => true,
		);
		$error = $this->run_ability( 'wbam-pro/create-campaign', $campaign );
		$this->assertWPError( $error );
		$this->assertSame( 0, Campaign_Manager::get_instance()->get_count() );
		foreach ( $ads as $ad ) {
			$made = $this->run_ability( 'wbam-pro/create-campaign', array( 'ad_id' => $ad, 'advertiser_id' => $first ) + $campaign );
			$this->assertIsArray( $made, is_wp_error( $made ) ? $made->get_error_message() : '' );
		}

		foreach ( array( 'list-advertisers', 'list-campaigns' ) as $list ) {
			$page = $this->run_ability( 'wbam-pro/' . $list, array( 'per_page' => 1 ) );
			$this->assertCount( 1, $page['items'], $list );
			$this->assertSame( 2, $page['total'], $list );
		}
		$this->assertSame( 2, $this->run_ability( 'wbam-pro/get-advertiser', array( 'id' => $first ) )['campaigns_count'] );
		$this->assertSame( 2, $this->run_ability( 'wbam/get-site-overview' )['counts']['campaigns'] );
	}
}
