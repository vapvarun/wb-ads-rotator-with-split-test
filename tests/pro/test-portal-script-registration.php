<?php
/**
 * The advertiser portal script is registered once, with Chart.js.
 *
 * Three places registered `wbam-pro-portal`. WordPress keeps the first
 * registration of a handle, so when the BuddyPress integration or the
 * classifieds form got there first (without `wbam-pro-chartjs`), the full
 * registration was ignored: `Chart` was undefined and every portal chart
 * rendered blank while the REST data was there. Each also printed its own
 * short `wbamPortal` config over the full one.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\Advertisers\Advertiser_Shortcodes;
use WBAM_Pro\Modules\Classifieds\Classified_Shortcodes;

/**
 * @group pro
 * @group reports
 */
class Test_Portal_Script_Registration extends Pro_Test_Case {

	/**
	 * The registry this test replaced; later tests need Free's handles.
	 *
	 * @var \WP_Scripts|null
	 */
	private $saved_scripts;

	public function set_up(): void {
		parent::set_up();
		$this->saved_scripts = $GLOBALS['wp_scripts'] ?? null;
	}

	public function tear_down(): void {
		$GLOBALS['wp_scripts'] = $this->saved_scripts;
		parent::tear_down();
	}

	public function test_portal_script_keeps_chartjs_whoever_registers_first(): void {
		global $wp_scripts;
		$wp_scripts = null;

		// A classified form enqueues the portal before the dashboard's
		// registration runs.
		$enqueue = new \ReflectionMethod( Classified_Shortcodes::class, 'enqueue_portal_assets' );
		$enqueue->invoke( Classified_Shortcodes::get_instance() );

		( new Advertiser_Shortcodes() )->register_assets();

		$registered = wp_scripts()->registered['wbam-pro-portal'];
		$this->assertContains( 'wbam-pro-chartjs', $registered->deps, 'Portal charts need Chart.js loaded before portal.js.' );

		$config = (string) wp_scripts()->get_data( 'wbam-pro-portal', 'data' );
		$this->assertSame( 1, substr_count( $config, 'var wbamPortal' ), 'One wbamPortal config, not a short copy printed over the full one.' );
		$this->assertStringContainsString( 'sendAndPay', $config, 'The full config, with the Review step\'s pay strings.' );
	}

	/**
	 * Visitors get the minified portal and classified scripts unless
	 * SCRIPT_DEBUG is on, like the stylesheets. classified.js is registered
	 * once, whichever of its four callers runs first, with every dependency
	 * any caller needs.
	 */
	public function test_portal_and_classified_scripts_are_minified_and_registered_once(): void {
		global $wp_scripts;
		$wp_scripts = null;

		// The classifieds shortcode path enqueues first.
		$enqueue = new \ReflectionMethod( Classified_Shortcodes::class, 'enqueue_portal_assets' );
		$enqueue->invoke( Classified_Shortcodes::get_instance() );
		\WBAM_Pro\Core\Pro_Plugin::register_classified_script();
		\WBAM_Pro\Core\Pro_Plugin::register_portal_script();

		$scripts = wp_scripts()->registered;
		$this->assertStringEndsWith( 'assets/js/portal.min.js', $scripts['wbam-pro-portal']->src );
		$this->assertStringEndsWith( 'assets/js/classified.min.js', $scripts['wbam-pro-classified']->src );
		$this->assertContains( 'wbam-lucide', $scripts['wbam-pro-classified']->deps );
		$this->assertContains( 'wbam-toast', $scripts['wbam-pro-classified']->deps );
	}

	/**
	 * The wizards' script (portal-wizards.js) loads only with a wizard form,
	 * after portal.js, so the other portal screens skip it.
	 */
	public function test_wizard_script_loads_only_with_a_wizard_form(): void {
		global $wp_scripts;
		$wp_scripts = null;

		\WBAM_Pro\Core\Pro_Plugin::enqueue_portal_wizards( array(), 'portal/tabs/wallet' );
		$this->assertFalse( wp_script_is( 'wbam-pro-portal-wizards', 'enqueued' ), 'Balance has no wizard.' );

		\WBAM_Pro\Core\Pro_Plugin::enqueue_portal_wizards( array(), 'portal/classified-form' );
		$this->assertTrue( wp_script_is( 'wbam-pro-portal-wizards', 'enqueued' ) );
		$this->assertSame( array( 'wbam-pro-portal' ), wp_scripts()->registered['wbam-pro-portal-wizards']->deps );
		$this->assertStringEndsWith( 'assets/js/portal-wizards.min.js', wp_scripts()->registered['wbam-pro-portal-wizards']->src );
	}

	/** [wbam_my_ads] and [wbam_advertiser_wallet] on their own page work as in the dashboard (card 10642616899). */
	public function test_the_ads_and_balance_shortcodes_load_the_portal_on_their_own_page(): void {
		$user = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		\WBAM_Pro\Modules\Advertisers\Advertiser_Manager::get_instance()->get_or_create( $user );
		wp_set_current_user( $user );
		foreach ( array( 'render_my_ads', 'render_wallet' ) as $render ) {
			$GLOBALS['wp_scripts'] = null;
			$html = ( new Advertiser_Shortcodes() )->$render( array() );
			$this->assertStringStartsWith( '<div class="wbam-portal">', $html, $render );
			$this->assertTrue( wp_script_is( 'wbam-pro-portal', 'enqueued' ), $render );
			$this->assertStringContainsString( 'var wbamPortal', (string) wp_scripts()->get_data( 'wbam-pro-portal', 'data' ), $render );
		}
	}
}
