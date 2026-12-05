<?php
/**
 * One Settings page (BC#10339963947; reorganized into 10 sections by card
 * 10343706274): sidebar sections, legacy-URL redirects, each FREE-owned
 * top-level page still posting every field it owns in one form, and the
 * single Anonymize IP switch's Pro-active state (this shared test
 * environment always has Pro loaded — see individual test docblocks).
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Admin\Settings;
use WBAM\Core\Admin_Links;
use WP_UnitTestCase;

class Test_Settings_One_Page_3_2 extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		\WBAM\Admin\Notice_Suppressor::reset_advisory_slot();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		delete_option( 'wbam_settings' );
		$_GET = array();
		parent::tear_down();
	}

	/** Admin_Links::settings() builds `?section=` URLs, not the old `?tab=`. */
	public function test_admin_links_settings_uses_section_query_arg(): void {
		$url = Admin_Links::settings( 'classifieds' );
		$this->assertStringContainsString( 'page=wbam-settings', $url );
		$this->assertStringContainsString( 'section=classifieds', $url );
		$this->assertStringNotContainsString( 'tab=', $url );
	}

	public function test_admin_links_settings_with_no_section_omits_query_arg(): void {
		$url = Admin_Links::settings();
		$this->assertStringNotContainsString( 'section=', $url );
	}

	/**
	 * default_sections()'s own five entries (General is Pro-owned once Pro
	 * is active, so FREE steps aside — see class docblock).
	 *
	 * WBAM_PRO_VERSION is always defined in this test environment (Pro is
	 * installed alongside Free for the suite), so this only exercises the
	 * Pro-active branch — same constraint documented on
	 * Test_Settings_Pro_Only_Copy and
	 * Test_First_Run_Wizard_Handoff::test_not_pending_when_pro_is_not_active.
	 * The FREE-only branch (all six entries, including 'general') is a
	 * plain `if ( ! defined(...) )` guard, read at a glance in
	 * default_sections().
	 */
	public function test_default_sections_omit_general_when_pro_is_active(): void {
		$settings = new Settings();
		$method   = new \ReflectionMethod( Settings::class, 'get_sections' );
		$sections = $method->invoke( $settings );

		$this->assertSame(
			array( 'ads-display', 'links', 'location', 'privacy', 'tools' ),
			array_keys( $sections )
		);
		foreach ( $sections as $slug => $section ) {
			$this->assertTrue( is_callable( $section['render'] ), "Section '{$slug}' must have a callable render." );
		}
	}

	/**
	 * render_general_page() itself stays callable and structurally sound
	 * (one form) even though no FREE-only site reaches it in this shared
	 * test environment — see test_default_sections_omit_general_when_pro_is_active().
	 */
	public function test_general_page_renders_as_one_form(): void {
		$settings = Settings::get_instance();
		$settings->register_settings();

		ob_start();
		$settings->render_general_page();
		$html = ob_get_clean();

		$this->assertSame( 1, substr_count( $html, '<form' ) );
	}

	/** Ads & Display: who sees ads, label/wrapper, placements, AdSense — one form. */
	public function test_ads_display_page_renders_every_registered_field(): void {
		$settings = Settings::get_instance();
		$settings->register_settings();

		ob_start();
		$settings->render_ads_display_page();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'wbam_settings[disable_ads_logged_in]', $html, 'General (who sees ads)' );
		$this->assertStringContainsString( 'wbam_settings[ad_label]', $html, 'Display (label/wrapper)' );
		$this->assertStringContainsString( 'wbam_settings[format_matching]', $html, 'Placements' );
		$this->assertStringContainsString( 'wbam_settings[adsense_publisher_id]', $html, 'AdSense' );
		$this->assertStringContainsString( 'wbam_settings[require_consent_adsense]', $html, 'AdSense consent, grouped with AdSense not Privacy' );
		$this->assertSame( 1, substr_count( $html, '<form' ), 'Ads & Display must stay one form.' );

		// 4 cards (General/Display/Placements/AdSense) -> jump row required.
		$this->assertStringContainsString( 'wbam-page-jump', $html );
		$this->assertStringContainsString( 'href="#wbam-jump-wbam_general"', $html );
		$this->assertStringContainsString( 'id="wbam-jump-wbam_adsense"', $html );
	}

	/** Links: FREE's cloaking fields, one form. */
	public function test_links_page_renders_cloaking_fields(): void {
		$settings = Settings::get_instance();
		$settings->register_settings();

		ob_start();
		$settings->render_links_page();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'wbam_settings[link_cloak_prefix]', $html );
		$this->assertSame( 1, substr_count( $html, '<form' ) );
	}

	/** Location: FREE's visitor geolocation fields, one form. */
	public function test_location_page_renders_geo_fields(): void {
		$settings = Settings::get_instance();
		$settings->register_settings();

		ob_start();
		$settings->render_location_page();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'wbam_settings[geo_primary_provider]', $html );
		$this->assertStringContainsString( 'id="wbam_setting_geo_enabled"', $html );
		$this->assertSame( 1, substr_count( $html, '<form' ) );
	}

	/**
	 * QA reject 10343031101: the ad editor's Geo Targeting "Turn it on" link
	 * and the legacy-provider admin notice link must land on the Location
	 * section (the one that renders the Geolocation on/off checkbox), not
	 * General — both used `Admin_Links::settings( 'general' )` before this
	 * section existed.
	 */
	public function test_geo_targeting_links_resolve_to_the_section_with_the_geo_toggle(): void {
		$settings = Settings::get_instance();
		$settings->register_settings();

		$url          = \WBAM\Core\Admin_Links::settings( 'location' );
		$url_in_html  = esc_url( $url ); // Both callers echo the URL through esc_url() in an href attribute.
		$this->assertStringContainsString( 'section=location', $url );

		// The ad-editor metabox's "Turn it on in Settings" link. Geolocation
		// is off by default (no _wbam_geo_targeting meta yet), which is what
		// renders this notice.
		$ad_id = self::factory()->post->create( array( 'post_type' => 'wbam-ad' ) );
		ob_start();
		( new \WBAM\Admin\Display_Options() )->render_geo_targeting( get_post( $ad_id ) );
		$editor_html = ob_get_clean();
		$this->assertStringContainsString( $url_in_html, $editor_html );

		// The legacy-provider admin notice link.
		update_option( 'wbam_settings', array( 'geo_primary_provider' => 'ip-api' ) );
		$_GET['page'] = 'wbam-settings'; // Any WB Ad Manager screen; only current_user_can() + get_current_screen() gate this.
		set_current_screen( 'edit-wbam-ad' );
		ob_start();
		$settings->maybe_render_legacy_geo_notice();
		$notice_html = ob_get_clean();
		$this->assertStringContainsString( $url_in_html, $notice_html );

		// Both links land on a page that actually renders the toggle they promise.
		ob_start();
		$_GET['section'] = 'location';
		$settings->render_page();
		$page_html = ob_get_clean();
		$this->assertStringContainsString( 'id="wbam_setting_geo_enabled"', $page_html );
	}

	/**
	 * Privacy & Data with Pro active (the only state this shared environment
	 * can exercise — see test_default_sections_omit_general_when_pro_is_active()):
	 * FREE's own Anonymize IP switch must NOT render, leaving Pro's
	 * `wbam_pro_settings[gdpr_anonymize_ip]` (rendered by Pro's own card,
	 * appended via the `wbam_settings_privacy_content` action — see
	 * Pro_Admin::render_privacy_content_card()) as the one switch shown.
	 * Delete Data on Uninstall is FREE's regardless and must still render.
	 *
	 * The FREE-only state (this same switch shown because there is no Pro
	 * switch to prefer instead) is a plain `if ( ! defined(...) )` guard in
	 * register_general_settings(), read at a glance; the Pro suite's
	 * `test_privacy_page_shows_exactly_one_anonymize_switch()` proves the
	 * "exactly one, ever" invariant end-to-end with Pro's card attached.
	 */
	public function test_privacy_page_hides_free_anonymize_switch_when_pro_is_active(): void {
		$settings = Settings::get_instance();
		$settings->register_settings();

		ob_start();
		$settings->render_privacy_page();
		$html = ob_get_clean();

		$this->assertStringNotContainsString( 'wbam_settings[anonymize_ip]', $html, 'FREE\'s own switch must be suppressed once Pro provides one.' );
		$this->assertStringContainsString( 'wbam_settings[delete_data_on_uninstall]', $html );
		$this->assertSame( 1, substr_count( $html, '<form' ) );
	}

	/**
	 * Old wbam-tools URL redirects to the new Tools & License section.
	 * wbam-email-captures is a real registered page again (card 10343706274's
	 * own submenu, see Test_Email_Captures_List), so this hook never fires
	 * for it any more - covered instead by
	 * Test_Email_Captures_List::test_legacy_settings_section_url_redirects_to_the_new_screen().
	 */
	public function test_legacy_tools_url_redirects(): void {
		$admin = new \WBAM\Admin\Admin();

		$cases = array(
			'wbam-tools' => 'section=tools',
		);

		foreach ( $cases as $old_page => $expected_fragment ) {
			$_GET     = array( 'page' => $old_page );
			$redirect = static function ( $location ) {
				throw new \RuntimeException( $location );
			};
			add_filter( 'wp_redirect', $redirect );
			try {
				$admin->redirect_legacy_settings_url();
				$this->fail( "Expected a redirect for page={$old_page}" );
			} catch ( \RuntimeException $e ) {
				$this->assertStringContainsString( 'page=wbam-settings', $e->getMessage(), $old_page );
				$this->assertStringContainsString( $expected_fragment, $e->getMessage(), $old_page );
			} finally {
				remove_filter( 'wp_redirect', $redirect );
			}
		}
	}

	/** A page with no legacy slug must not redirect at all. */
	public function test_unrelated_page_does_not_redirect(): void {
		$admin    = new \WBAM\Admin\Admin();
		$_GET     = array( 'page' => 'wbam-links' );
		$redirect = static function ( $location ) {
			throw new \RuntimeException( $location );
		};
		add_filter( 'wp_redirect', $redirect );
		try {
			$admin->redirect_legacy_settings_url();
			$this->assertTrue( true );
		} catch ( \RuntimeException $e ) {
			$this->fail( 'Unrelated page must not trigger the legacy-settings redirect.' );
		} finally {
			remove_filter( 'wp_redirect', $redirect );
		}
	}

	/**
	 * wbam-email-captures is a real registered page again (card 10343706274),
	 * so this hook - which only ever fires for a page with no matching menu
	 * entry - must never trigger for it.
	 */
	public function test_email_captures_page_does_not_redirect(): void {
		$admin    = new \WBAM\Admin\Admin();
		$_GET     = array( 'page' => 'wbam-email-captures' );
		$redirect = static function ( $location ) {
			throw new \RuntimeException( $location );
		};
		add_filter( 'wp_redirect', $redirect );
		try {
			$admin->redirect_legacy_settings_url();
			$this->assertTrue( true );
		} catch ( \RuntimeException $e ) {
			$this->fail( 'wbam-email-captures is a real page now; it must not redirect.' );
		} finally {
			remove_filter( 'wp_redirect', $redirect );
		}
	}

	/** The old `?section=ad-display` URL still lands on the renamed Ads & Display section. */
	public function test_ad_display_alias_resolves_to_ads_display(): void {
		$settings = Settings::get_instance();
		$settings->register_settings();

		$_GET['section'] = 'ad-display';
		ob_start();
		$settings->render_page();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'wbam_settings[ad_label]', $html, 'ad-display alias must land on Ads & Display content.' );
	}

	/**
	 * Admin polish audit item 3a ("notices only where they act"): the legacy
	 * ip-api notice shows on the WB Ad Manager Dashboard (All Ads) and never
	 * twice on the Settings > Location screen, where the Geo Targeting card
	 * already carries its own copy inline. QA reject on card 10343706274:
	 * the global admin_notices hook used to fire on every WBAM screen,
	 * including Location, stacking a second copy above the one inside the
	 * card.
	 */
	public function test_legacy_geo_notice_does_not_repeat_on_the_location_screen(): void {
		update_option( 'wbam_settings', array( 'geo_primary_provider' => 'ip-api' ) );
		$settings = Settings::get_instance();
		$settings->register_settings();

		set_current_screen( 'wbam-ad_page_wbam-settings' );
		get_current_screen()->post_type = 'wbam-ad'; // As on a real request.
		$_GET['section'] = 'location';

		ob_start();
		$settings->maybe_render_legacy_geo_notice();
		$global_notice_html = ob_get_clean();
		$this->assertSame( '', $global_notice_html, 'The global hook must not render on Settings > Location - the card below already has its own copy.' );

		ob_start();
		$settings->render_page();
		$page_html = ob_get_clean();
		$this->assertSame(
			1,
			substr_count( $page_html, 'still using' ),
			'Exactly one copy of the legacy-provider notice on the Location screen.'
		);
	}

	/** The same notice does show on the WB Ad Manager Dashboard (All Ads). */
	public function test_legacy_geo_notice_shows_on_the_dashboard(): void {
		update_option( 'wbam_settings', array( 'geo_primary_provider' => 'ip-api' ) );
		$settings = Settings::get_instance();
		$settings->register_settings();

		set_current_screen( 'edit-wbam-ad' );

		ob_start();
		$settings->maybe_render_legacy_geo_notice();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'ip-api.com', $html );
	}

	/** Not on any other WBAM screen, even though they all carry post_type=wbam-ad. */
	public function test_legacy_geo_notice_is_hidden_on_other_wbam_screens(): void {
		update_option( 'wbam_settings', array( 'geo_primary_provider' => 'ip-api' ) );
		$settings = Settings::get_instance();
		$settings->register_settings();

		set_current_screen( 'wbam-ad_page_wbam-campaigns' );
		get_current_screen()->post_type = 'wbam-ad';

		ob_start();
		$settings->maybe_render_legacy_geo_notice();
		$this->assertSame( '', ob_get_clean() );
	}
}
