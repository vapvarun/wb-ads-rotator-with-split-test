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

	/** Core looks for the page under "admin.php?post_type=wbam-ad" when a tab or redirect opened it, and finds none. */
	public function test_the_same_form_works_on_the_plain_admin_address(): void {
		global $pagenow, $plugin_page, $typenow;
		$before = array( $pagenow, $plugin_page, $typenow );
		$after  = static function ( $file ) {
			$GLOBALS['pagenow']     = $file;
			$GLOBALS['plugin_page'] = 'wbam-campaigns';
			$GLOBALS['typenow']     = 'wbam-ad';
			\WBAM\Admin\Admin::get_instance()->accept_list_forms_on_plain_address();
			return $GLOBALS['typenow'];
		};
		$plain = $after( 'admin.php' );
		$menu  = $after( 'edit.php' );
		list( $pagenow, $plugin_page, $typenow ) = $before;

		$this->assertSame( '', $plain );
		$this->assertSame( 'wbam-ad', $menu, 'The menu address needs the post type.' );
	}
}
