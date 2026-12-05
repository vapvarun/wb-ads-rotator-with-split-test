<?php
/**
 * Ad code, titles and data keep their backslashes on every save path, and
 * re-saving never adds or removes one (card 10578423154).
 *
 * update_post_meta(), wp_insert_post() and wp_update_post() unslash what they
 * are given, so plain values must be slashed once before the write.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Admin\Admin;
use WBAM\Core\Abilities;
use WP_REST_Request;
use WP_UnitTestCase;

class Test_Slashing_Round_Trip extends WP_UnitTestCase {

	const CODE  = '<div class=\"x\">\d+</div><!-- C:\Users\ad -->';
	const TITLE = 'O\'Brien C:\Users\ad';

	public function set_up(): void {
		parent::set_up();
		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server();
		do_action( 'rest_api_init' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		$_POST = array();
		parent::tear_down();
	}

	private function stored_code( int $ad_id ): string {
		wp_cache_delete( $ad_id, 'post_meta' );
		return (string) ( get_post_meta( $ad_id, '_wbam_ad_data', true )['code'] ?? '' );
	}

	public function test_helper_keeps_backslashes_across_five_saves(): void {
		$ad_id = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad' ) );

		wbam_update_ad_data( $ad_id, array( 'type' => 'code', 'code' => self::CODE ) );
		$this->assertSame( self::CODE, $this->stored_code( $ad_id ) );

		for ( $i = 0; $i < 5; $i++ ) {
			wbam_update_ad_data( $ad_id, get_post_meta( $ad_id, '_wbam_ad_data', true ) );
		}
		$this->assertSame( self::CODE, $this->stored_code( $ad_id ), 'Re-saving five times changes nothing.' );
	}

	public function test_admin_editor_save_keeps_code(): void {
		$ad_id = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad' ) );

		for ( $i = 0; $i < 5; $i++ ) {
			// A real request arrives slashed (wp_magic_quotes()).
			$_POST = wp_slash(
				array(
					'wbam_nonce' => wp_create_nonce( 'wbam_save_ad' ),
					'wbam_data'  => array(
						'type' => 'code',
						'code' => 0 === $i ? self::CODE : $this->stored_code( $ad_id ),
					),
				)
			);
			Admin::get_instance()->save_meta( $ad_id, get_post( $ad_id ) );
			$this->assertSame( self::CODE, $this->stored_code( $ad_id ), "Admin save #{$i} keeps the code." );
		}
	}

	public function test_rest_create_update_and_duplicate_keep_title_and_code(): void {
		$request = new WP_REST_Request( 'POST', '/wbam/v1/ads' );
		$request->set_body_params(
			array(
				'title'   => self::TITLE,
				'ad_data' => array( 'type' => 'code', 'code' => self::CODE ),
			)
		);
		$response = rest_do_request( $request );
		$this->assertContains( $response->get_status(), array( 200, 201 ) );
		$ad_id = (int) ( $response->get_data()['id'] ?? 0 );
		$this->assertGreaterThan( 0, $ad_id );

		$this->assertSame( self::TITLE, get_post( $ad_id )->post_title, 'REST create keeps the title.' );
		$this->assertSame( self::CODE, $this->stored_code( $ad_id ), 'REST create keeps the code.' );

		for ( $i = 0; $i < 5; $i++ ) {
			$update = new WP_REST_Request( 'POST', '/wbam/v1/ads/' . $ad_id );
			$update->set_body_params(
				array(
					'title'   => get_post( $ad_id )->post_title,
					'ad_data' => array( 'code' => $this->stored_code( $ad_id ) ),
				)
			);
			$this->assertSame( 200, rest_do_request( $update )->get_status() );
		}
		clean_post_cache( $ad_id );
		$this->assertSame( self::TITLE, get_post( $ad_id )->post_title, 'Five REST updates change nothing in the title.' );
		$this->assertSame( self::CODE, $this->stored_code( $ad_id ), 'Five REST updates change nothing in the code.' );

		$copy = rest_do_request( new WP_REST_Request( 'POST', '/wbam/v1/ads/' . $ad_id . '/duplicate' ) );
		$copy_id = (int) ( $copy->get_data()['id'] ?? 0 );
		$this->assertGreaterThan( 0, $copy_id, 'The duplicate route returns the copy.' );
		$this->assertSame( self::CODE, $this->stored_code( $copy_id ), 'A duplicate keeps the code.' );
		$this->assertStringStartsWith( self::TITLE, get_post( $copy_id )->post_title, 'A duplicate keeps the title.' );
	}

	public function test_ability_create_and_update_keep_title_and_code(): void {
		$abilities = new Abilities();
		$created   = $abilities->execute_create_ad(
			array(
				'title'   => self::TITLE,
				'type'    => 'code',
				'content' => array( 'code' => self::CODE ),
			)
		);
		$this->assertNotWPError( $created );
		$ad_id = (int) ( $created['id'] ?? $created['ad_id'] ?? 0 );
		$this->assertGreaterThan( 0, $ad_id );
		$this->assertSame( self::TITLE, get_post( $ad_id )->post_title );
		$this->assertSame( self::CODE, $this->stored_code( $ad_id ) );

		$abilities->execute_update_ad( array( 'id' => $ad_id, 'title' => self::TITLE, 'content' => array( 'code' => self::CODE ) ) );
		clean_post_cache( $ad_id );
		$this->assertSame( self::TITLE, get_post( $ad_id )->post_title );
		$this->assertSame( self::CODE, $this->stored_code( $ad_id ) );
	}
}
