<?php
/**
 * Email Capture form (matrix A23, A24): only an overlay has a close
 * button, and the email field points at the error message.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Modules\AdTypes\Email_Capture_Ad;

class Test_Email_Capture_Form_A11y extends \WP_UnitTestCase {

	private function html( string $placement ): string {
		$ad = self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish' ) );
		update_post_meta( $ad, '_wbam_ad_type', 'email_capture' );
		return (string) ( new Email_Capture_Ad() )->render( $ad, array( 'placement' => $placement ) );
	}

	public function test_close_button_only_on_overlays(): void {
		$this->assertStringNotContainsString( 'wbam-email-close', $this->html( 'before_content' ), 'A form in the page cannot be closed.' );
		$this->assertStringNotContainsString( 'wbam-email-close', $this->html( '' ) );
		$this->assertStringContainsString( 'wbam-email-close', $this->html( 'popup' ), 'Negative case: a popup keeps its close button.' );
	}

	public function test_email_field_points_at_the_error(): void {
		$html = $this->html( '' );
		$this->assertMatchesRegularExpression( '/name="subscriber_email"[^>]*aria-describedby="([^"]+)-error"/', $html );
		preg_match( '/aria-describedby="([^"]+)"/', $html, $m );
		$this->assertStringContainsString( 'id="' . $m[1] . '" role="alert"', $html );
	}
}
