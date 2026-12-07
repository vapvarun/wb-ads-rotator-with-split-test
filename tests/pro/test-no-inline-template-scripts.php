<?php
/**
 * Pro templates print no executable inline <script>.
 *
 * Regression guard for card 10578264052: block themes run the rendered page
 * content through wptexturize, which turned `&&` in an inline script into
 * `&#038;&#038;` and threw a SyntaxError (single classified star rating and
 * review submit broke on Twenty Twenty-Five). Behaviour belongs in the
 * enqueued script for the surface, data in wp_add_inline_script() or data-*
 * attributes. JSON-LD and <script type="text/template"> are not executed and
 * stay allowed.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

class Test_No_Inline_Template_Scripts extends Pro_Test_Case {

	public function test_pro_templates_have_no_executable_script_tags() {
		$dir = WBAM_PRO_PATH . 'templates';
		$this->assertDirectoryExists( $dir );

		$offenders = array();
		$files     = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) );

		foreach ( $files as $file ) {
			if ( 'php' !== $file->getExtension() ) {
				continue;
			}
			$source = (string) file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

			if ( ! preg_match_all( '/<script\b[^>]*>/i', $source, $matches ) ) {
				continue;
			}
			foreach ( $matches[0] as $tag ) {
				if ( preg_match( '/type\s*=\s*["\'](application\/ld\+json|text\/template)["\']/i', $tag ) ) {
					continue;
				}
				$offenders[] = str_replace( WBAM_PRO_PATH, '', $file->getPathname() ) . ': ' . $tag;
			}
		}

		$this->assertSame( array(), $offenders, "Pro templates must not print inline <script>; move the JS to the surface's enqueued script:\n" . implode( "\n", $offenders ) );
	}
}
