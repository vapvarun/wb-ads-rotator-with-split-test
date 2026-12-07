<?php
/**
 * Owner decision 2026-12-05: "Link Cloaking" is "Short links" everywhere an
 * owner or member reads it. Internal slugs, option keys and hooks keep
 * "cloak" (renaming them would break existing sites), so this only scans
 * translatable strings and the customer docs.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

class Test_Short_Links_Wording extends \WP_UnitTestCase {

	/**
	 * Translatable strings (and doc lines) that still say cloak.
	 *
	 * @param string $dir Directory to scan.
	 * @return string[]
	 */
	private function offenders( string $dir ): array {
		$found = array();
		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			$ext = $file->getExtension();
			if ( ! in_array( $ext, array( 'php', 'md' ), true ) ) {
				continue;
			}
			$src = (string) file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			// Every gettext call's first string argument; whole lines for docs.
			$pattern = 'php' === $ext ? '/\b(?:__|_e|esc_html__|esc_html_e|esc_attr__|esc_attr_e|_x|_n)\(\s*\'((?:[^\'\\\\]|\\\\.)*)\'/' : '/^.*$/m';
			preg_match_all( $pattern, $src, $m );
			foreach ( $m[ 'php' === $ext ? 1 : 0 ] as $text ) {
				if ( false !== stripos( $text, 'cloak' ) ) {
					$found[] = $file->getFilename() . ': ' . $text;
				}
			}
		}
		return $found;
	}

	public function test_no_visible_string_says_cloak(): void {
		$root = dirname( __DIR__, 2 );
		$dirs = array( $root . '/includes', $root . '/docs/website' );
		if ( defined( 'WBAM_PRO_PATH' ) ) {
			$dirs[] = WBAM_PRO_PATH . 'includes';
			$dirs[] = WBAM_PRO_PATH . 'docs/website';
		}
		foreach ( $dirs as $dir ) {
			$this->assertSame( array(), $this->offenders( $dir ), $dir );
		}
		$this->assertStringContainsString( "__( 'Short links', 'wb-ads-rotator-with-split-test' )", (string) file_get_contents( $root . '/includes/Admin/class-settings.php' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}
}
