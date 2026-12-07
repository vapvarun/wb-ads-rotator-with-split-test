<?php
/**
 * A short link redirect never waits on a geolocation provider: an
 * uncached visitor is queued for the background lookup, and a cached one
 * is answered from the cache.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM\Modules\GeoTargeting\Geo_Engine;

/**
 * @group pro
 */
class Test_Link_Redirect_Geo extends Pro_Test_Case {

	private int $http_calls = 0;

	public function set_up(): void {
		parent::set_up();
		update_option(
			'wbam_settings',
			array(
				'geo_enabled'          => true,
				'geo_primary_provider' => 'ipinfo',
				'geo_ipinfo_key'       => 'test-key',
			)
		);
		$_SERVER['REMOTE_ADDR'] = '198.51.100.' . wp_rand( 1, 250 );
		( new \ReflectionProperty( Geo_Engine::class, 'current_location' ) )->setValue( Geo_Engine::get_instance(), null );
		add_filter( 'pre_http_request', array( $this, 'ipinfo' ) );
	}

	public function tear_down(): void {
		wp_unschedule_hook( Geo_Engine::LOOKUP_HOOK );
		delete_transient( Geo_Engine::QUEUE_KEY );
		remove_filter( 'pre_http_request', array( $this, 'ipinfo' ) );
		$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
		parent::tear_down();
	}

	public function ipinfo() {
		++$this->http_calls;
		return array(
			'body'     => wp_json_encode( array( 'country' => 'DE' ) ),
			'response' => array( 'code' => 200 ),
			'headers'  => array(),
			'cookies'  => array(),
		);
	}

	private function geo() {
		$tracker = ( new \ReflectionClass( \WBAM_Pro\Modules\Links\Link_Tracker::class ) )->newInstanceWithoutConstructor();
		$method  = new \ReflectionMethod( $tracker, 'get_geo_data' );
		return $method->invoke( $tracker );
	}

	public function test_a_redirect_never_asks_the_provider(): void {
		$this->assertNull( $this->geo(), 'Uncached: no country yet.' );
		$this->assertSame( 0, $this->http_calls, 'The redirect made no outside call.' );
		$this->assertNotFalse( wp_next_scheduled( Geo_Engine::LOOKUP_HOOK ), 'The lookup is queued.' );

		Geo_Engine::run_lookup();
		$this->assertSame( 1, $this->http_calls );
		( new \ReflectionProperty( Geo_Engine::class, 'current_location' ) )->setValue( Geo_Engine::get_instance(), null );
		$this->assertSame( 'DE', $this->geo()['country'], 'Cached: answered without a second call.' );
		$this->assertSame( 1, $this->http_calls );
	}
}
