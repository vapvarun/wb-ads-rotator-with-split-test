<?php
/**
 * Settings contract (BC#10342779181), PRO side: every setting a screen saves
 * is the one the runtime reads, and fields with no reader are gone.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Next_Step_Banner;
use WBAM_Pro\Core\Pro_Admin;
use WBAM_Pro\Core\Settings_Helper;

class Test_Settings_Contract_3_2 extends Pro_Test_Case {

	private Pro_Admin $admin;

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->admin = new Pro_Admin();
	}

	public function tear_down(): void {
		delete_option( 'wbam_pro_settings' );
		delete_option( 'wbam_pro_classifieds_settings' );
		delete_option( 'wbam_settings' );
		delete_option( 'wbam_page_my_favorites' );
		delete_option( 'wbam_page_advertiser_dashboard' );
		delete_option( 'wbam_page_advertise' );
		$_POST    = array();
		$_REQUEST = array();
		parent::tear_down();
	}

	private function render( string $method, ...$args ): string {
		$reflection = new \ReflectionMethod( Pro_Admin::class, $method );
		ob_start();
		$reflection->invoke( $this->admin, ...$args );
		return (string) ob_get_clean();
	}

	/**
	 * D5: one uninstall switch - FREE's. PRO's checkbox had no reachable
	 * reader. render_general_settings() was split (card 10343706274) into
	 * render_general_section() (Site Mode/Modules/Currency/Pages) and
	 * render_advertisers_billing_section() (approval/trust/billing) — check
	 * both, since either would be the wrong place for a second switch.
	 */
	public function test_general_has_no_second_uninstall_checkbox(): void {
		$html = $this->render( 'render_general_section' )
			. $this->render( 'render_advertisers_billing_section', Settings_Helper::get() );

		$this->assertStringNotContainsString( 'wbam_pro_settings[delete_data_on_uninstall]', $html );
		$this->assertStringNotContainsString( 'value="delete_data_on_uninstall"', $html );
	}

	/** D6: the revenue estimate option that is actually written is the one registered. */
	public function test_revenue_estimate_option_is_registered(): void {
		$this->admin->register_settings();
		$registered = get_registered_settings();

		$this->assertArrayHasKey( 'wbam_revenue_settings', $registered );
		$this->assertArrayNotHasKey( 'wbam_pro_revenue_settings', $registered );
	}

	/**
	 * D8, superseded by the plug-and-play decision on the same card
	 * (10343706274): the low-balance threshold is no longer a settings
	 * field at all — Settings_Helper::low_balance_threshold() reads the
	 * site's already-stored value as the `wbam_pro_low_balance_threshold`
	 * filter's default. Confirm the field is gone and the filter works.
	 */
	public function test_low_balance_threshold_is_plug_and_play(): void {
		$html = $this->render( 'render_advertisers_billing_section', Settings_Helper::get() );
		$this->assertStringNotContainsString( 'name="wbam_pro_settings[low_balance_threshold]"', $html );

		update_option( 'wbam_pro_settings', array( 'low_balance_threshold' => 7.5 ) );
		$this->assertSame( 7.5, Settings_Helper::low_balance_threshold(), "Site's stored value is the filter's default." );

		$forced = static function () {
			return 3.0;
		};
		add_filter( 'wbam_pro_low_balance_threshold', $forced );
		$this->assertSame( 3.0, Settings_Helper::low_balance_threshold(), 'Filter overrides the stored default.' );
		remove_filter( 'wbam_pro_low_balance_threshold', $forced );
	}

	/** D10: toggles nothing reads are not rendered. */
	public function test_dead_toggles_are_not_rendered(): void {
		$classifieds = $this->render( 'render_classifieds_settings' );
		$this->assertStringNotContainsString( 'wbam_inquiry_notification', $classifieds );

		$reflection = new \ReflectionClass( \WBAM_Pro\Modules\Rotation\Rotation_Admin::class );
		$rotation   = $reflection->newInstanceWithoutConstructor();
		ob_start();
		$rotation->render_rotation_settings( array() );
		$this->assertStringNotContainsString( 'rotation_reset_period', (string) ob_get_clean() );
	}

	/** D11: with analytics off, a Privacy save must not claim (and reset) the hidden tracking toggles. */
	public function test_privacy_contract_only_claims_rendered_booleans(): void {
		update_option(
			'wbam_pro_settings',
			array(
				'enable_analytics'     => false,
				'enable_bot_filtering' => true,
			)
		);

		$html = $this->render( 'render_analytics_settings', Settings_Helper::get() );

		$this->assertStringNotContainsString( 'value="enable_bot_filtering"', $html );
		$this->assertStringContainsString( 'value="gdpr_require_consent"', $html );
	}

	/** D12: the Modules screen shows the dependencies the runtime enforces. */
	public function test_module_screen_dependencies_match_runtime(): void {
		foreach ( Settings_Helper::get_available_modules() as $slug => $module ) {
			$this->assertSame( Settings_Helper::get_module_dependencies( $slug ), $module['depends_on'], $slug );
		}
		$this->assertContains( 'wallet', Settings_Helper::get_available_modules()['classifieds']['depends_on'] );
	}

	/**
	 * D13: the Format Matching checkbox in Settings > Ads & Display is the
	 * one control (owner decision, QA wave 4, card 10343726460) - the
	 * banner's CTA only navigates there now; it must not carry its own
	 * write path, and the old direct-flip handler must be gone, not just
	 * unhooked.
	 */
	public function test_format_matching_step_links_to_the_setting_not_a_direct_flip(): void {
		$this->assertFalse(
			method_exists( Next_Step_Banner::class, 'handle_enable_format_matching' ),
			'The direct-flip handler must be removed, not left dead.'
		);

		// Clear every higher-priority step so format-matching is the one
		// resolve_next_step() actually surfaces.
		global $wpdb;
		foreach ( array( 'wbam_packages', 'wbam_advertisers' ) as $name ) {
			$table = $wpdb->prefix . $name;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- test isolation on a known table name.
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
				$wpdb->query( "DELETE FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
		}
		delete_option( 'wbam_pro_demo_data_ids' );
		self::factory()->post->create( array( 'post_type' => 'wbam-ad' ) );
		\WBAM_Pro\Modules\Packages\Package_Manager::get_instance()->create(
			array(
				'name'          => 'Sidebar month',
				'price'         => 49,
				'pricing_model' => 'flat',
			)
		);
		$advertiser = \WBAM_Pro\Modules\Advertisers\Advertiser_Manager::get_instance()->get_or_create(
			(int) self::factory()->user->create( array( 'role' => 'subscriber' ) )
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- test isolation, approving out of the default 'pending' status so it does not outrank the step under test.
		$wpdb->update( $wpdb->prefix . 'wbam_advertisers', array( 'status' => 'active' ), array( 'id' => $advertiser->id ) );
		\WBAM\Core\Settings_Helper::update( 'format_matching', false );

		$step = Next_Step_Banner::resolve_next_step();
		$this->assertNotNull( $step );
		$this->assertSame( 'enable-format-matching', $step['slug'] );
		$this->assertSame(
			\WBAM\Core\Admin_Links::settings( 'ads-display' ) . '#wbam_setting_format_matching',
			$step['cta_url']
		);

		// Never touched by merely reading the step - the checkbox is the
		// only writer.
		$this->assertFalse( Settings_Helper::format_matching_enabled() );
	}

	/** D14: a programmatic wbam_pro_settings write is not an error and logs nothing. */
	public function test_programmatic_settings_write_does_not_log(): void {
		$this->admin->register_settings();
		$log = wp_tempnam( 'wbam-log' );
		$old = ini_set( 'error_log', $log ); // phpcs:ignore WordPress.PHP.IniSet.Risky

		update_option( 'wbam_pro_settings', array( 'rotation_model' => 'equal' ) );

		ini_set( 'error_log', (string) $old ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		$contents = (string) file_get_contents( $log ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		unlink( $log ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink

		$this->assertStringNotContainsString( 'sanitize_settings', $contents );
		$this->assertSame( 'equal', Settings_Helper::get( 'rotation_model' ) );
	}

	/** D15: page options the plugin reads can be mapped from the Pages screen. */
	public function test_optional_pages_are_mappable(): void {
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );

		$_POST = array(
			'wbam_page_my_favorites' => (string) $page_id,
		);
		$_REQUEST = $_POST;

		// $saving=true: the shared General-section nonce (card 10343706274)
		// is now verified once by render_general_section(), not by this
		// card's own removed nonce/isset() check.
		$html = $this->render( 'render_pages_settings', true );

		$this->assertStringContainsString( 'name="wbam_page_my_favorites"', $html );
		$this->assertStringContainsString( 'name="wbam_page_contact"', $html );
		$this->assertSame( $page_id, (int) get_option( 'wbam_page_my_favorites' ) );
		$this->assertSame( get_permalink( $page_id ), wbam_get_my_favorites_url() );
	}

	/**
	 * D18 (card 10343787048 / 10343726460): the same page picked for two
	 * roles - on wp-ads, Advertise and Advertiser Dashboard both resolved to
	 * page 4 - must be refused on save, naming the conflicting roles,
	 * instead of silently writing both options to the same page.
	 */
	public function test_the_same_page_for_two_roles_is_refused(): void {
		// This shared test environment's fixture already has real default
		// pages installed - capture their pre-save values rather than
		// assume a blank 0, and prove the refused save left BOTH exactly
		// where they were, not just skipped the second one.
		$dashboard_before = (int) get_option( 'wbam_page_advertiser_dashboard' );
		$advertise_before = (int) get_option( 'wbam_page_advertise' );

		$page_id = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Shared Page' ) );

		$_POST = array(
			'wbam_page_advertiser_dashboard' => (string) $page_id,
			'wbam_page_advertise'        => (string) $page_id,
		);
		$_REQUEST = $_POST;

		// $saving=true: the one General-section form's nonce (card 10343706274).
		// The refusal is queued for General's one notice (wave 6).
		$this->render( 'render_pages_settings', true );
		$html = implode( ' ', wp_list_pluck( get_settings_errors( 'wbam_messages' ), 'message' ) );

		$this->assertStringContainsString( 'is used for more than one role', $html );
		$this->assertStringContainsString( 'Shared Page', $html );
		$this->assertStringContainsString( 'Advertiser Dashboard', $html );
		$this->assertStringContainsString( 'Advertise with us', $html );
		$this->assertSame( $dashboard_before, (int) get_option( 'wbam_page_advertiser_dashboard' ), 'A conflicting save must write nothing, not just skip the loser.' );
		$this->assertSame( $advertise_before, (int) get_option( 'wbam_page_advertise' ) );
	}

	/** The same save with two DIFFERENT pages must go through as normal. */
	public function test_different_pages_for_two_roles_still_saves(): void {
		$dashboard_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$advertise_id = self::factory()->post->create( array( 'post_type' => 'page' ) );

		$_POST = array(
			'wbam_page_advertiser_dashboard' => (string) $dashboard_id,
			'wbam_page_advertise'        => (string) $advertise_id,
		);
		$_REQUEST = $_POST;

		$this->render( 'render_pages_settings', true );

		$this->assertSame( $dashboard_id, (int) get_option( 'wbam_page_advertiser_dashboard' ) );
		$this->assertSame( $advertise_id, (int) get_option( 'wbam_page_advertise' ) );
	}

	/** D17: "Accept new listings" off pauses posting only; the module stays the one master switch. */
	public function test_accept_new_listings_off_does_not_disable_classifieds(): void {
		Settings_Helper::set_module_enabled( 'wallet', true );
		Settings_Helper::set_module_enabled( 'classifieds', true );
		update_option( 'wbam_pro_classifieds_settings', array( 'enabled' => false ) );

		$this->assertTrue( wbam_is_classifieds_enabled() );

		$manager = \WBAM_Pro\Modules\Classifieds\Classified_Manager::get_instance();
		$result  = $manager->submit( (object) array( 'id' => 1 ), array() );
		$this->assertWPError( $result );
		$this->assertSame( 'classifieds_disabled', $result->get_error_code() );
	}
}
