<?php
/**
 * The payment screens speak this plugin's words, never the Credits SDK's:
 * the SDK's text domain has no translations here.
 *
 * @package WBAM\Tests\Pro
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Admin\Credits_Settings;
use WBAM_Pro\Core\Ledger_Row;

/**
 * @group pro
 */
class Test_Credits_Words_Are_Ours extends Pro_Test_Case {

	/** Marks every string that came through the SDK's text domain. */
	public function mark( $text ) {
		return 'SDK:' . $text;
	}

	public function test_the_gateway_form_shows_no_sdk_label(): void {
		add_filter( 'gettext_wbcom-credits-sdk', array( $this, 'mark' ) );
		ob_start();
		( new \ReflectionMethod( Credits_Settings::class, 'render_gateway_settings' ) )->invoke( new Credits_Settings() );
		$html = (string) ob_get_clean();
		remove_filter( 'gettext_wbcom-credits-sdk', array( $this, 'mark' ) );

		$this->assertStringContainsString( 'Publishable key (active mode)', $html );
		$this->assertStringContainsString( 'Sandbox', $html );
		$this->assertStringNotContainsString( 'SDK:', $html );
	}

	public function test_every_top_up_provider_has_a_name(): void {
		$registry = ( new \ReflectionMethod( Credits_Settings::class, 'get_adapter_registry' ) )->invoke( new Credits_Settings() );
		$this->assertNotEmpty( $registry->get_all() );
		foreach ( $registry->get_all() as $adapter ) {
			$this->assertSame( $adapter->get_label(), Ledger_Row::gateway_name( $adapter->get_id() ) );
		}
	}
}
