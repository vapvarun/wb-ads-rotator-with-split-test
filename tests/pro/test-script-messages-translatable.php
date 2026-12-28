<?php
/**
 * A sentence a script shows comes from the plugin's translated list; the
 * English one in the script is only the fallback behind it.
 *
 * @package WBAM\Tests\Pro
 */

namespace WBAM\Tests\Pro;

/**
 * @group pro
 */
class Test_Script_Messages_Translatable extends Pro_Test_Case {

	public function test_no_message_is_fixed_english(): void {
		$bad = array();
		foreach ( array( WBAM_PATH, WBAM_PRO_PATH ) as $root ) {
			foreach ( glob( $root . 'assets/js/*.js' ) as $file ) {
				if ( '.min.js' === substr( $file, -7 ) ) {
					continue;
				}
				// `typeof list !== 'undefined' ? list.i18n.x : 'Sentence'` is a fallback too.
				$js = (string) preg_replace( array( '#/\*.*?\*/#s', '/i18n\.\w+\s*:\s*\'/' ), '', (string) file_get_contents( $file ) );
				// A sentence handed straight to a toast, dialog, label or message, or picked by `cond ? x : 'Sentence'`.
				preg_match_all( '/(?:(?:success|error|warning|info|confirm|text|html|showMessage|showSubmitError)\(\s*|(?:title|text):\s*|stepError\(\$step,\s*|(?<!\|\|)\s:\s|data\.message \|\| )\'([A-Z][a-z]+(?: [^\']*)?)\'\s*[,;)+\]}]/', $js, $found );
				foreach ( $found[1] as $sentence ) {
					$bad[] = basename( $file ) . ': ' . $sentence;
				}
			}
		}
		$this->assertSame( array(), $bad );
	}

	/**
	 * A fallback nobody translates is the same bug.
	 *
	 * @dataProvider lists
	 */
	public function test_every_key_a_script_reads_is_in_its_list( string $script, string $list ): void {
		$js  = (string) file_get_contents( WBAM_PRO_PATH . 'assets/js/' . $script );
		$php = (string) file_get_contents( WBAM_PRO_PATH . $list );
		preg_match_all( '/(?:i18n|wbamVideoAd)(?:\.|\(\s*\')(\w+)(?=\'|\s*\)?\s*\|\|)/', $js, $keys );

		$this->assertNotEmpty( $keys[1] );
		$missing = array_filter( array_unique( $keys[1] ), static fn( $key ) => ! preg_match( "/'{$key}'\s*=>/", $php ) );
		$this->assertSame( array(), array_values( $missing ) );
	}

	public function lists(): array {
		return array(
			array( 'portal.js', 'includes/Core/class-pro-plugin.php' ),
			array( 'classified.js', 'includes/Modules/Classifieds/class-classified-shortcodes.php' ),
			array( 'license.js', 'license/class-wbam-pro-license-manager.php' ),
			array( 'membership.js', 'templates/portal/tabs/membership.php' ),
			array( 'messaging.js', 'includes/Modules/Messaging/class-message-manager.php' ),
			array( 'report-admin.js', 'includes/Modules/Classifieds/class-report-admin.php' ),
			array( 'ab-testing.js', 'includes/Modules/ABTesting/class-ab-test-admin.php' ),
			array( 'links-pro-admin.js', 'includes/Modules/Links/class-links-pro-module.php' ),
			array( 'admin-video-ad.js', 'includes/Core/class-pro-admin.php' ),
		);
	}
}
