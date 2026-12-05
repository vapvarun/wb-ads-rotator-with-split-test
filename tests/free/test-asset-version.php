<?php
/**
 * Our own assets carry the file time next to the release number in every
 * build, so a cached script from another build of the same version never
 * runs against new PHP (Custom Fields showed "undefined" labels).
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Core\Plugin;

class Test_Asset_Version extends \WP_UnitTestCase {

	public function test_own_assets_get_release_and_file_time(): void {
		$this->assertNotFalse( has_filter( 'script_loader_src', array( Plugin::class, 'asset_version' ) ), 'On in every build, not only SCRIPT_DEBUG.' );

		$src = WBAM_URL . 'assets/js/frontend.js?ver=' . WBAM_VERSION;
		$out = Plugin::asset_version( $src );
		$this->assertStringContainsString( 'ver=' . WBAM_VERSION . '-' . filemtime( WBAM_PATH . 'assets/js/frontend.js' ), $out );

		$other = 'https://example.com/other.js?ver=1.0';
		$this->assertSame( $other, Plugin::asset_version( $other ), 'Another plugin keeps its own version.' );
	}
}
