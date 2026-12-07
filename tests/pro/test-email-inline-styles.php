<?php
/**
 * Emails keep their header and buttons in mail apps that strip <style>
 * (matrix D1): the essential styles are copied onto the elements at send.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Template_Loader;
use WBAM_Pro\Modules\Notifications\Email_Notifications;

class Test_Email_Inline_Styles extends Pro_Test_Case {

	public function test_header_buttons_and_boxes_survive_without_style_block(): void {
		$html = Template_Loader::load_template( 'emails/header', array( 'email_heading' => 'Your ad is live' ), true )
			. '<div class="info-box info-box-success"><p>Good news</p></div>'
			. '<p><a href="https://example.com" class="btn">Open My Ads</a></p>'
			. Template_Loader::load_template( 'emails/footer', array(), true );

		$out = Email_Notifications::inline_styles( $html );
		// What a <style>-stripping mail app keeps.
		$stripped = preg_replace( '#<style\b[^>]*>.*?</style>#s', '', $out );

		$this->assertMatchesRegularExpression( '/<td class="email-header" bgcolor="#[0-9a-f]{6}" style="background-color:#[0-9a-f]{6}/i', $stripped, 'The header keeps its colour, so the white site name stays readable.' );
		$this->assertMatchesRegularExpression( '/<h1 class="email-heading" style="color:#ffffff/', $stripped );
		$this->assertMatchesRegularExpression( '/<a href="https:\/\/example.com" class="btn" style="display:inline-block;[^"]*background-color:#[0-9a-f]{6};color:#ffffff/i', $stripped, 'The button still looks like a button.' );
		$this->assertStringContainsString( 'class="info-box info-box-success" style="background-color:#edf7ef', $stripped, 'A status box keeps its tint.' );
		$this->assertSame( $out, Email_Notifications::inline_styles( $out ), 'Running twice changes nothing.' );
	}
}
