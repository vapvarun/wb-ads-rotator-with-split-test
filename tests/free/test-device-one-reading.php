<?php
/**
 * One device, OS and browser reading for targeting, analytics and links.
 *
 * Regression guard for card 10578407286: four user-agent detectors
 * disagreed (an iPad was "tablet" to targeting, "mobile" to analytics and
 * link stats; iPhones were stored as macOS).
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Core\Device;

class Test_Device_One_Reading extends \WP_UnitTestCase {

	const IPAD    = 'Mozilla/5.0 (iPad; CPU OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1';
	const IPHONE  = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';
	const OPERA   = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 OPR/116.0.0.0';
	const ANDROID = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36';

	public function tear_down(): void {
		unset( $_SERVER['HTTP_USER_AGENT'] );
		Device::reset();
		parent::tear_down();
	}

	public function test_ipad_is_a_tablet(): void {
		$this->assertSame( 'tablet', Device::type_from_user_agent( self::IPAD ) );
		$this->assertSame( 'iOS', Device::os( self::IPAD ) );
	}

	public function test_iphone_and_android_phone_are_mobile(): void {
		$this->assertSame( 'mobile', Device::type_from_user_agent( self::IPHONE ) );
		$this->assertSame( 'iOS', Device::os( self::IPHONE ) );
		$this->assertSame( 'mobile', Device::type_from_user_agent( self::ANDROID ) );
		$this->assertSame( 'Android', Device::os( self::ANDROID ) );
	}

	public function test_opera_is_not_reported_as_chrome(): void {
		$this->assertSame( 'Opera', Device::browser( self::OPERA ) );
		$this->assertSame( 'desktop', Device::type_from_user_agent( self::OPERA ) );
	}

	public function test_targeting_and_the_current_request_agree(): void {
		$_SERVER['HTTP_USER_AGENT'] = self::IPAD;
		Device::reset();
		$this->assertSame( 'tablet', Device::type(), 'Analytics and links read Device::type() for the current request.' );
	}

	public function test_no_other_detector_remains(): void {
		$root = dirname( __DIR__, 2 );
		$pro  = dirname( $root ) . '/wb-ad-manager-pro';
		foreach ( array(
			$root . '/includes/Frontend/class-frontend.php'                  => 'function detect_device_type',
			$root . '/includes/Modules/Targeting/class-targeting-engine.php' => 'function detect_device_from_user_agent',
			$pro . '/includes/Modules/Analytics/class-analytics-tracker.php' => 'function get_browser',
			$pro . '/includes/Modules/Links/class-link-tracker.php'          => 'function detect_os',
		) as $file => $needle ) {
			if ( is_readable( $file ) ) {
				$this->assertStringNotContainsString( $needle, (string) file_get_contents( $file ), basename( $file ) . ' must use WBAM\\Core\\Device.' );
			}
		}
	}
}
