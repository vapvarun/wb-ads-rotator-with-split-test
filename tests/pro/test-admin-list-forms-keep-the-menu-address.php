<?php
/**
 * The menu opens every screen at edit.php?post_type=wbam-ad&page=..., so a
 * search or filter form that sends only `page` lands on a 404.
 *
 * @package WBAM\Tests\Pro
 */

namespace WBAM\Tests\Pro;

/**
 * @group pro
 */
class Test_Admin_List_Forms_Keep_The_Menu_Address extends Pro_Test_Case {

	public function test_every_form_that_carries_the_page_carries_the_post_type(): void {
		$checked = 0;
		$bad     = array();
		foreach ( array( WBAM_PATH, WBAM_PRO_PATH ) as $root ) {
			$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . 'includes', \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $files as $file ) {
				if ( 'php' !== $file->getExtension() ) {
					continue;
				}
				foreach ( array_slice( explode( '<form ', (string) file_get_contents( $file->getPathname() ) ), 1 ) as $form ) {
					if ( ! preg_match( '/name="page" value="(wbam-[^"]+)"/', $form, $page ) ) {
						continue;
					}
					++$checked;
					if ( false === strpos( $form, 'name="post_type" value="wbam-ad"' ) && false === strpos( strtok( $form, "\n" ), 'action="' ) ) {
						$bad[] = $file->getFilename() . ': ' . $page[1];
					}
				}
			}
		}

		$this->assertGreaterThan( 12, $checked );
		$this->assertSame( array(), $bad );
	}
}
