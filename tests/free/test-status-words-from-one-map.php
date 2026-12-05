<?php
/**
 * Status words come from one map (QA class: "the same state named
 * differently on different screens" bounced four cards). Fails on a badge
 * printed without its mapped label, or a raw status key turned into a word
 * with ucfirst()/ucwords(), anywhere in Free or Pro outside the map itself.
 * A fallback after a map lookup (`$labels[ $s ] ?? ucfirst( $s )`) is fine.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

class Test_Status_Words_From_One_Map extends \WP_UnitTestCase {

	public function test_no_status_word_bypasses_the_map(): void {
		$roots = array( dirname( __DIR__, 2 ) );
		if ( defined( 'WBAM_PRO_PATH' ) ) {
			$roots[] = rtrim( WBAM_PRO_PATH, '/' );
		}
		$patterns = array(
			'one-argument badge' => '/UX::status_badge\(\s*\$[A-Za-z_>-]+\s*\)/',
			'raw status word'    => '/uc(?:first|words)\(\s*(?:\(string\)\s*)?(?:\$[A-Za-z_]+->status|get_post_status\()/',
		);
		$bad = array();
		foreach ( $roots as $root ) {
			foreach ( array( 'includes', 'templates' ) as $dir ) {
				if ( ! is_dir( $root . '/' . $dir ) ) {
					continue;
				}
				foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . '/' . $dir ) ) as $file ) {
					if ( 'php' !== $file->getExtension() || false !== strpos( $file->getFilename(), 'status-labels' ) ) {
						continue;
					}
					foreach ( file( $file->getPathname() ) as $n => $line ) {
						foreach ( $patterns as $what => $pattern ) {
							if ( preg_match( $pattern, $line ) && false === strpos( $line, '??' ) && false === strpos( $line, 'isset(' ) ) {
								$bad[] = $what . ': ' . basename( $file->getPathname() ) . ':' . ( $n + 1 );
							}
						}
					}
				}
			}
		}
		$this->assertSame( array(), $bad, "Status words that skip the map:\n" . implode( "\n", $bad ) );
	}
}
