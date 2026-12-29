<?php
/**
 * The portal prints its messages as plain text, so an ad named "Bine & Cone"
 * must not arrive as "Bine &amp; Cone".
 *
 * @package WBAM\Tests\Pro
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Shortcodes;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;

/**
 * @group pro
 */
class Test_Ad_Name_In_Messages extends Pro_Test_Case {

	private function message( string $method, array $post ): string {
		$_POST = $post + array( 'nonce' => wp_create_nonce( 'wp_rest' ) );
		$_REQUEST = $_POST;
		add_filter( 'wp_doing_ajax', '__return_true' );
		$stop = static fn() => static function () {
			throw new \Exception( 'done' );
		};
		add_filter( 'wp_die_ajax_handler', $stop );
		ob_start();
		try {
			( new \ReflectionClass( Ad_Submission_Shortcodes::class ) )->newInstanceWithoutConstructor()->$method();
		} catch ( \Exception $e ) {
			unset( $e );
		}
		$json = json_decode( (string) ob_get_clean(), true );
		$_POST = array();
		$_REQUEST = array();
		return (string) ( $json['data']['message'] ?? '' );
	}

	public function test_pause_resume_and_delete_name_the_ad_as_typed(): void {
		$user = self::factory()->user->create();
		wp_set_current_user( $user );
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );
		Advertiser_Manager::get_instance()->update_status( (int) $advertiser->id, 'active' );
		$ad = self::factory()->post->create(
			array(
				'post_type'   => 'wbam-ad',
				'post_title'  => 'Bine & Cone "banner"',
				'post_author' => $user,
				'meta_input'  => array(
					'_wbam_advertiser_id' => $advertiser->id,
					'_wbam_status'        => 'active',
				),
			)
		);

		foreach ( array(
			'pause'  => 'handle_toggle_ad_status',
			'resume' => 'handle_toggle_ad_status',
			'delete' => 'handle_delete_ad',
		) as $action => $method ) {
			$this->assertStringContainsString( '"Bine & Cone "banner""', $this->message( $method, array( 'ad_id' => $ad, 'action_type' => $action ) ), $action );
		}
	}
}
