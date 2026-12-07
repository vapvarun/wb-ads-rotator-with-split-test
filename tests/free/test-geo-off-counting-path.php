<?php
/**
 * Counting an ad never waits on the geolocation provider (card B release
 * blocker): the counting request reads the country from the cache only and
 * a background job looks it up and fills the row.
 *
 * Before: a new visitor's first counted view called the provider inside
 * the counting request (5 s per request with the provider down).
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Frontend\Frontend;
use WBAM\Modules\GeoTargeting\Geo_Engine;
use WBAM\Tests\Helpers\Factory;
use WP_UnitTestCase;

/**
 * @group analytics
 */
class Test_Geo_Off_Counting_Path extends WP_UnitTestCase {

	private int $http_calls = 0;

	private int $ad_id;

	public function set_up(): void {
		parent::set_up();
		$GLOBALS['wpdb']->query( "DELETE FROM {$GLOBALS['wpdb']->prefix}wbam_rate_limits" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		update_option(
			'wbam_settings',
			array(
				'geo_enabled'          => true,
				'geo_primary_provider' => 'ipinfo',
				'geo_ipinfo_key'       => 'test-key',
			)
		);
		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/537.36 Chrome/126.0 Safari/537.36';
		$_SERVER['REMOTE_ADDR']     = '198.51.100.' . wp_rand( 1, 250 );
		( new \ReflectionProperty( Geo_Engine::class, 'current_location' ) )->setValue( Geo_Engine::get_instance(), null );
		$this->ad_id = Factory::make_ad();
		add_filter( 'pre_http_request', array( $this, 'ipinfo' ), 10, 3 );
	}

	public function tear_down(): void {
		wp_unschedule_hook( Geo_Engine::LOOKUP_HOOK );
		delete_transient( Geo_Engine::QUEUE_KEY );
		remove_filter( 'pre_http_request', array( $this, 'ipinfo' ), 10 );
		unset( $_SERVER['HTTP_USER_AGENT'] );
		$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
		Factory::reset_page_ads();
		parent::tear_down();
	}

	public function ipinfo( $preempt ) {
		++$this->http_calls;
		return array(
			'body'     => wp_json_encode( array( 'country' => 'DE' ) ),
			'response' => array( 'code' => 200 ),
			'headers'  => array(),
		);
	}

	private function countries(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- test assertion on a known table.
		return $wpdb->get_col( $wpdb->prepare( "SELECT COALESCE( country, 'NULL' ) FROM {$wpdb->prefix}wbam_analytics WHERE ad_id = %d ORDER BY id", $this->ad_id ) );
	}

	public function test_counting_makes_no_http_call_and_country_is_filled_later(): void {
		$frontend = Frontend::get_instance();
		$this->assertTrue( $frontend->record_event( $this->ad_id, 'impression', 'header', 'geo-pv-1' ) );
		$this->assertTrue( $frontend->record_event( $this->ad_id, 'impression', 'header', 'geo-pv-2' ) );

		$this->assertSame( 0, $this->http_calls, 'The counting request never asks the provider.' );
		$this->assertSame( array( 'NULL', 'NULL' ), $this->countries() );

		// One job for the site, carrying no IP in its arguments.
		$this->assertNotFalse( wp_next_scheduled( Geo_Engine::LOOKUP_HOOK ) );
		$this->assertCount( 1, get_transient( Geo_Engine::QUEUE_KEY ), 'One visitor queued once.' );

		Geo_Engine::run_lookup();

		$this->assertSame( 1, $this->http_calls );
		$this->assertSame( array( 'DE', 'DE' ), $this->countries(), 'Both waiting rows are filled.' );

		// The next view reads the cache: no call, country set at once.
		( new \ReflectionProperty( Geo_Engine::class, 'current_location' ) )->setValue( Geo_Engine::get_instance(), null );
		$frontend->record_event( $this->ad_id, 'impression', 'header', 'geo-pv-3' );
		$this->assertSame( 1, $this->http_calls );
		$this->assertSame( array( 'DE', 'DE', 'DE' ), $this->countries() );
	}

	public function test_geo_targeting_on_a_page_view_makes_no_http_call(): void {
		update_post_meta(
			$this->ad_id,
			'_wbam_geo_targeting',
			array(
				'enabled'           => true,
				'include_countries' => array( 'FR' ),
				'show_unknown'      => false,
			)
		);
		$engine = Geo_Engine::get_instance();

		// Not cached yet: unknown location (show_unknown decides), lookup queued.
		$this->assertFalse( $engine->matches_targeting( $this->ad_id ) );
		$this->assertSame( 0, $this->http_calls, 'Rendering an ad never asks the provider.' );
		$this->assertNotFalse( wp_next_scheduled( Geo_Engine::LOOKUP_HOOK ) );
		$this->assertCount( 1, get_transient( Geo_Engine::QUEUE_KEY ) );

		// The background job caches the country; the next page view targets on it.
		Geo_Engine::run_lookup();
		$this->assertSame( 1, $this->http_calls );
		( new \ReflectionProperty( Geo_Engine::class, 'current_location' ) )->setValue( $engine, null );
		$this->assertFalse( $engine->matches_targeting( $this->ad_id ), 'DE is not in the FR-only list.' );
		update_post_meta( $this->ad_id, '_wbam_geo_targeting', array( 'enabled' => true, 'include_countries' => array( 'DE' ), 'show_unknown' => false ) );
		$this->assertTrue( $engine->matches_targeting( $this->ad_id ) );
		$this->assertSame( 1, $this->http_calls );
	}
}
