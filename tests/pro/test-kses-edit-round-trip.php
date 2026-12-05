<?php
/**
 * Text saved through wp_kses_post() reads back in its edit box as typed,
 * and five saves change nothing (card 10578423170).
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\Packages\Package;

class Test_Kses_Edit_Round_Trip extends Pro_Test_Case {

	const TYPED = 'Tom & Jerry <b>bold</b>';

	/** What the browser submits back from a textarea holding $printed. */
	private function submitted( string $printed ): string {
		return html_entity_decode( $printed, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	public function test_edit_box_shows_what_was_typed(): void {
		$stored = wp_kses_post( self::TYPED );
		$this->assertSame( self::TYPED, $this->submitted( wbam_esc_kses_textarea( $stored ) ), 'The box shows "Tom & Jerry", not "Tom &amp; Jerry".' );
	}

	public function test_package_description_survives_five_saves(): void {
		$package              = new Package( (object) array( 'name' => 'Round trip', 'status' => 'active', 'pricing_model' => 'flat', 'price' => 0 ) );
		$package->description = self::TYPED;
		$package->save();
		for ( $i = 0; $i < 5; $i++ ) {
			$fresh              = new Package( $package->id );
			$fresh->description = $this->submitted( wbam_esc_kses_textarea( $fresh->description ) );
			$fresh->save();
		}
		$final = new Package( $package->id );
		$this->assertSame( self::TYPED, $this->submitted( wbam_esc_kses_textarea( $final->description ) ) );
		$this->assertStringNotContainsString( '&amp;amp;', $final->description );
	}

	public function test_admin_package_handler_keeps_allowed_html(): void {
		$src = (string) file_get_contents( WBAM_PRO_PATH . 'includes/Core/class-pro-admin.php' );
		$this->assertStringNotContainsString( "sanitize_textarea_field( wp_unslash( \$_POST['description'] ) )", $src, 'Sanitized once, in Package::save().' );
	}
}
