<?php
/**
 * The Link Partnerships form accepts any well-formed website address and
 * reaches the AJAX handler from the advertiser dashboard (card 10470379644).
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Modules\Links\Partnership_Form;
use WP_UnitTestCase;

class Test_Partnership_Website_Field extends WP_UnitTestCase {

	private function submit( string $url ): array {
		$_POST = array(
			'nonce'            => wp_create_nonce( 'wbam_partnership_form' ),
			'name'             => 'QA Partner',
			'email'            => 'partner-' . wp_generate_password( 6, false ) . '@example.test',
			'website_url'      => $url,
			'partnership_type' => 'paid_link',
		);
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', static fn() => static function () { throw new \RuntimeException( 'die' ); } );
		ob_start();
		try {
			Partnership_Form::get_instance()->handle_ajax_submission();
		} catch ( \RuntimeException $e ) {
			unset( $e );
		}
		$out = (string) ob_get_clean();
		remove_all_filters( 'wp_doing_ajax' );
		remove_all_filters( 'wp_die_ajax_handler' );
		$_POST = array();
		return (array) json_decode( $out, true );
	}

	public function test_a_site_whose_dns_is_not_live_is_accepted(): void {
		$this->assertTrue( $this->submit( 'https://my-new-site.test' )['success'] ?? false, 'Format, not reachability.' );
	}

	public function test_not_a_website_is_refused(): void {
		$this->assertFalse( $this->submit( 'not a url' )['success'] ?? true, 'Negative case.' );
		$this->assertFalse( $this->submit( 'ftp://files.example.test' )['success'] ?? true );
	}

	public function test_the_dashboard_form_loads_its_script_when_rendered(): void {
		wp_dequeue_script( 'wbam-partnership-form' );
		do_shortcode( '[wbam_partnership_inquiry title=""]' );
		$this->assertTrue( wp_script_is( 'wbam-partnership-form', 'enqueued' ), 'Rendered by do_shortcode() in the Pro dashboard: the script that sends it over AJAX loads (the 404).' );
	}
}
