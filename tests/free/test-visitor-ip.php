<?php
/**
 * One visitor IP getter (card 10578423149): forwarding headers are trusted
 * only from a proxy that sets them.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Core\Privacy_Helper;
use WP_UnitTestCase;

class Test_Visitor_Ip extends WP_UnitTestCase {

	public function tear_down(): void {
		unset( $_SERVER['HTTP_CF_CONNECTING_IP'], $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_X_REAL_IP'], $_SERVER['HTTP_CLIENT_IP'] );
		$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
		parent::tear_down();
	}

	/**
	 * @dataProvider requests
	 */
	public function test_visitor_ip( string $remote, array $headers, string $expected ): void {
		$_SERVER['REMOTE_ADDR'] = $remote;
		foreach ( $headers as $name => $value ) {
			$_SERVER[ $name ] = $value;
		}

		$this->assertSame( $expected, Privacy_Helper::visitor_ip() );
	}

	public function requests(): array {
		return array(
			'direct visitor'                            => array( '203.0.113.9', array(), '203.0.113.9' ),
			'Cloudflare edge sets CF-Connecting-IP'     => array( '172.68.10.1', array( 'HTTP_CF_CONNECTING_IP' => '198.51.100.4' ), '198.51.100.4' ),
			'Cloudflare IPv6 edge'                      => array( '2606:4700::1', array( 'HTTP_CF_CONNECTING_IP' => '198.51.100.4' ), '198.51.100.4' ),
			'spoofed CF header from a public address'   => array( '203.0.113.9', array( 'HTTP_CF_CONNECTING_IP' => '198.51.100.4' ), '203.0.113.9' ),
			'private proxy sets X-Forwarded-For'        => array( '10.0.0.5', array( 'HTTP_X_FORWARDED_FOR' => '198.51.100.4' ), '198.51.100.4' ),
			'loopback proxy, chain with private hops'   => array( '127.0.0.1', array( 'HTTP_X_FORWARDED_FOR' => '6.6.6.6, 198.51.100.4, 192.168.1.2' ), '198.51.100.4' ),
			'spoofed XFF from a public address'         => array( '203.0.113.9', array( 'HTTP_X_FORWARDED_FOR' => '198.51.100.4' ), '203.0.113.9' ),
			'other proxy headers are never trusted'     => array( '203.0.113.9', array( 'HTTP_X_REAL_IP' => '198.51.100.4', 'HTTP_CLIENT_IP' => '198.51.100.5' ), '203.0.113.9' ),
			'garbage CF header from Cloudflare'         => array( '172.68.10.1', array( 'HTTP_CF_CONNECTING_IP' => 'not-an-ip' ), '172.68.10.1' ),
			'no REMOTE_ADDR'                            => array( '', array( 'HTTP_X_FORWARDED_FOR' => '198.51.100.4' ), '' ),
		);
	}

	public function test_a_developer_filter_handles_other_proxies(): void {
		$_SERVER['REMOTE_ADDR']          = '203.0.113.9';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.4';
		$trust = static function ( $ip, $remote ) {
			return '203.0.113.9' === $remote ? '198.51.100.4' : $ip;
		};
		add_filter( 'wbam_visitor_ip', $trust, 10, 2 );
		$this->assertSame( '198.51.100.4', Privacy_Helper::visitor_ip() );
		remove_filter( 'wbam_visitor_ip', $trust, 10 );

		$junk = static function () {
			return 'nope';
		};
		add_filter( 'wbam_visitor_ip', $junk );
		$this->assertSame( '203.0.113.9', Privacy_Helper::visitor_ip(), 'An invalid filtered value falls back.' );
		remove_filter( 'wbam_visitor_ip', $junk );
	}

	/**
	 * Every getter in both plugins goes through visitor_ip(): no other code
	 * reads REMOTE_ADDR or a forwarding header.
	 */
	public function test_no_other_code_reads_ip_headers(): void {
		$hits = array();
		foreach ( array( dirname( __DIR__, 2 ) . '/includes', defined( 'WBAM_PRO_PATH' ) ? WBAM_PRO_PATH . 'includes' : '' ) as $dir ) {
			if ( ! is_dir( $dir ) ) {
				continue;
			}
			foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir ) ) as $file ) {
				if ( 'php' !== $file->getExtension() || false !== strpos( $file->getPathname(), '/libs/' ) || 'class-privacy-helper.php' === $file->getFilename() ) {
					continue;
				}
				if ( preg_match( '/REMOTE_ADDR|HTTP_X_FORWARDED|HTTP_CF_CONNECTING|HTTP_X_REAL_IP|HTTP_CLIENT_IP|HTTP_FORWARDED/', (string) file_get_contents( $file->getPathname() ) ) ) {
					$hits[] = $file->getPathname();
				}
			}
		}
		$this->assertSame( array(), $hits );
	}
}
