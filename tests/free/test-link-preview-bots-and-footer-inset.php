<?php
/**
 * Link-preview bots are bots; the footer placement is inset like the header.
 *
 * Regression guards for card 10365882213 (Slackbot, WhatsApp and Skype link
 * previews were counted as clicks) and card 10469873382 (the Footer placement
 * sat flush against the screen edge at 390px).
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Core\Privacy_Helper;

class Test_Link_Preview_Bots_And_Footer_Inset extends \WP_UnitTestCase {

	private $saved_ua;

	public function set_up(): void {
		parent::set_up();
		$this->saved_ua = $_SERVER['HTTP_USER_AGENT'] ?? null;
	}

	public function tear_down(): void {
		if ( null === $this->saved_ua ) {
			unset( $_SERVER['HTTP_USER_AGENT'] );
		} else {
			$_SERVER['HTTP_USER_AGENT'] = $this->saved_ua;
		}
		parent::tear_down();
	}

	/**
	 * @dataProvider preview_bots
	 */
	public function test_link_preview_bots_are_not_visitors( string $ua ): void {
		$_SERVER['HTTP_USER_AGENT'] = $ua;
		$this->assertTrue( Privacy_Helper::is_bot(), $ua . ' must not count as a click.' );
	}

	public static function preview_bots(): array {
		return array(
			'slack'    => array( 'Slackbot-LinkExpanding 1.0 (+https://api.slack.com/robots)' ),
			'slackimg' => array( 'Slack-ImgProxy (+https://api.slack.com/robots)' ),
			'whatsapp' => array( 'WhatsApp/2.23.20.0 A' ),
			'skype'    => array( 'Mozilla/5.0 (Windows NT 6.1; WOW64) SkypeUriPreview Preview/0.5' ),
			'telegram' => array( 'TelegramBot (like TwitterBot)' ),
			'discord'  => array( 'Mozilla/5.0 (compatible; Discordbot/2.0; +https://discordapp.com)' ),
		);
	}

	public function test_a_real_phone_browser_is_a_visitor(): void {
		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';
		$this->assertFalse( Privacy_Helper::is_bot(), 'Negative case: a real visitor still counts.' );
	}

	public function test_footer_placement_has_the_same_side_inset_as_the_header(): void {
		$css = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/frontend.css' );
		$this->assertMatchesRegularExpression( '/\.wbam-placement-footer \{[^}]*padding-inline:\s*var\(--wbam-spacing-sm\)/', $css );
	}
}
