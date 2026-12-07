<?php
/**
 * Pro's activation runs after plugins_loaded, before Pro's own classes
 * load, so every Pro class the activation path names must be loaded by that
 * path itself. 3.2.0's fresh-install test caught a fatal here: resuming
 * migrations named Revenue_Ledger, which nothing had loaded yet.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

/**
 * @group pro
 */
class Test_Activation_Loads_Its_Classes extends Pro_Test_Case {

	private function body( string $file, string $method ): string {
		$src = (string) file_get_contents( rtrim( WBAM_PRO_PATH, '/' ) . '/' . $file );
		$this->assertMatchesRegularExpression( '/function ' . $method . '\s*\(/', $src );
		preg_match( '/function ' . $method . '\s*\([^)]*\)\s*\{(.*?)\n\t\}/s', $src, $m );
		return $m[1] ?? '';
	}

	public function test_every_class_named_on_activation_is_loaded_first(): void {
		$cron   = $this->body( 'includes/Core/class-cron-manager.php', 'activate' ) . $this->body( 'includes/Core/class-cron-manager.php', 'resume_pending_migrations' );
		$loaded = array( 'self', 'static', 'Installer', 'Cron_Manager' ); // Loaded by wbam_pro_activate() itself.
		preg_match_all( '/require_once __DIR__ \. \'\/class-([a-z-]+)\.php\'/', $cron, $req );
		foreach ( $req[1] as $slug ) {
			$loaded[] = str_replace( ' ', '_', ucwords( str_replace( '-', ' ', $slug ) ) );
		}
		preg_match_all( '/\b([A-Z][A-Za-z]*(?:_[A-Z][A-Za-z]*)*)::/', $cron, $used );
		$missing = array_diff( array_unique( $used[1] ), $loaded );
		$this->assertSame( array(), array_values( $missing ), 'Named on activation but not loaded by it.' );
	}
}
