<?php
/**
 * Template args become the template's variables and never replace the
 * loader's own.
 *
 * @package WBAM\Tests\Pro
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Template_Loader;

/**
 * @group pro
 */
class Test_Template_Args_Keep_The_Loader extends Pro_Test_Case {

	public function test_an_arg_cannot_change_the_file_or_the_return(): void {
		global $wp_stylesheet_path;
		wp_set_template_globals(); // A test that switched the theme before this one leaves them unset.
		$theme = $wp_stylesheet_path;
		$dir   = get_temp_dir() . 'wbam-theme-' . wp_generate_password( 6, false );
		mkdir( $dir . '/wb-ad-manager-pro', 0755, true );
		file_put_contents( $dir . '/wb-ad-manager-pro/probe.php', '<?php echo "probe " . $word;' );
		file_put_contents( $dir . '/other.php', 'another file' );

		$wp_stylesheet_path = $dir; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restored below.
		ob_start();
		$html   = Template_Loader::load_template(
			'probe',
			array(
				'word'          => 'ok',
				'template_path' => $dir . '/other.php',
				'return'        => false,
			),
			true
		);
		$echoed = ob_get_clean();
		$wp_stylesheet_path = $theme; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		unlink( $dir . '/wb-ad-manager-pro/probe.php' );
		unlink( $dir . '/other.php' );
		rmdir( $dir . '/wb-ad-manager-pro' );
		rmdir( $dir );

		$this->assertSame( 'probe ok', $html );
		$this->assertSame( '', $echoed );
	}
}
