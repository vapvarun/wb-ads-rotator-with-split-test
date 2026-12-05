<?php
/**
 * Pro link tracking uses the shared bot list; imported links default to
 * rel=sponsored like a new link in Free; the Classifieds mode text says
 * what the mode does.
 *
 * Regression guards for card 10365882213 (Pro kept its own, shorter bot
 * list), the B6 importer default and card 10488472431 (the Classifieds mode
 * said "no link partnerships" while the free Links module stays on).
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

class Test_Links_Import_And_Bot_Device extends Pro_Test_Case {

	public function test_pro_tracker_treats_a_slack_preview_as_a_bot(): void {
		$saved                      = $_SERVER['HTTP_USER_AGENT'] ?? null;
		$_SERVER['HTTP_USER_AGENT'] = 'Slackbot-LinkExpanding 1.0 (+https://api.slack.com/robots)';
		$this->assertTrue( \WBAM_Pro\Modules\Links\Link_Tracker::get_instance()->is_bot() );
		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';
		$this->assertFalse( \WBAM_Pro\Modules\Links\Link_Tracker::get_instance()->is_bot(), 'Negative case: a desktop browser is a visitor.' );
		$_SERVER['HTTP_USER_AGENT'] = $saved;
	}

	public function test_importer_defaults_sponsored_on(): void {
		$src = (string) file_get_contents( WBAM_PRO_PATH . 'includes/Modules/Links/class-link-importer.php' );
		$this->assertStringContainsString( "get_bool_value( \$data, 'sponsored', 1 )", $src );
		$this->assertStringNotContainsString( "'1 or 0 (default: 0)'", $src, 'The CSV help must match the default.' );
	}

	public function test_classifieds_mode_text_matches_what_it_turns_off(): void {
		$text = \WBAM_Pro\Core\Site_Mode::descriptions()[ \WBAM_Pro\Core\Site_Mode::CLASSIFIEDS ];
		$this->assertStringNotContainsString( 'link partnerships', $text );
		$this->assertStringContainsString( 'Links Pro', $text );
	}

	/**
	 * @dataProvider os_agents
	 */
	public function test_link_clicks_record_the_right_os( string $ua, string $os ): void {
		$saved                      = $_SERVER['HTTP_USER_AGENT'] ?? null;
		$_SERVER['HTTP_USER_AGENT'] = $ua;
		$detect                     = new \ReflectionMethod( \WBAM_Pro\Modules\Links\Link_Tracker::class, 'detect_os' );
		$detect->setAccessible( true );
		$this->assertSame( $os, $detect->invoke( \WBAM_Pro\Modules\Links\Link_Tracker::get_instance() ), $ua );
		$_SERVER['HTTP_USER_AGENT'] = $saved;
	}

	public static function os_agents(): array {
		return array(
			'iphone'  => array( 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1', 'iOS' ),
			'ipad'    => array( 'Mozilla/5.0 (iPad; CPU OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1', 'iOS' ),
			'mac'     => array( 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15', 'macOS' ),
			'android' => array( 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36', 'Android' ),
		);
	}
}
