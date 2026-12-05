<?php
/**
 * QA gate "copies removed" (plan B step 3): Pro reads impressions and
 * clicks only through Free's WBAM\Core\Analytics_Rollup. A table name of
 * wbam_analytics or wbam_analytics_daily in Pro code is allowed only in
 * the rollup/retention jobs, the dedup migration, privacy export/erase and
 * the schema. Pro has no writer: Free's Frontend::record_event() writes
 * every row (Pro adds columns through wbam_analytics_row), and the row
 * logs, export grid and distinct visitors come from Free's raw_events(),
 * ad_day_grid() and unique_visitors().
 *
 * bin/architecture-checks.sh runs the same rule at commit time.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

/**
 * @group pro
 * @group analytics
 */
class Test_No_Raw_Analytics_Sql extends Pro_Test_Case {

	/**
	 * file => functions allowed to name the tables ('*' = the whole file).
	 */
	const ALLOWED = array(
		'includes/Core/class-analytics-dedup.php'                => array( '*' ),
		'includes/Core/class-privacy.php'                        => array( '*' ),
		'includes/Core/class-installer.php'                      => array( '*' ),
		'includes/Modules/Analytics/class-analytics-tracker.php' => array( 'delete_rolled_batch', 'cleanup_old_data' ),
	);

	public function test_pro_names_the_analytics_tables_only_where_allowed(): void {
		$hits = array();
		foreach ( array( 'includes', 'templates' ) as $dir ) {
			$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( WBAM_PRO_PATH . $dir ) );
			foreach ( $iterator as $file ) {
				if ( 'php' !== $file->getExtension() ) {
					continue;
				}
				$relative = $dir . substr( $file->getPathname(), strlen( WBAM_PRO_PATH . $dir ) );
				$allowed  = self::ALLOWED[ $relative ] ?? array();
				if ( in_array( '*', $allowed, true ) ) {
					continue;
				}

				$function = '';
				foreach ( file( $file->getPathname() ) as $number => $line ) {
					if ( preg_match( '/function\s+&?(\w+)\s*\(/', $line, $match ) ) {
						$function = $match[1];
					}
					$code = ltrim( $line );
					if ( '' === $code || '*' === $code[0] || 0 === strpos( $code, '//' ) || 0 === strpos( $code, '/*' ) ) {
						continue;
					}
					if ( preg_match( "/wbam_analytics(_daily)?(\\b(?!_)|')/", $line ) && ! in_array( $function, $allowed, true ) ) {
						$hits[] = $relative . ':' . ( $number + 1 ) . ' ' . $function . '()';
					}
				}
			}
		}

		$this->assertSame( array(), $hits, 'Read impressions and clicks through WBAM\Core\Analytics_Rollup, scoped with Analytics_Scope.' );
	}

	public function test_the_old_merge_helper_is_gone(): void {
		$this->assertFileDoesNotExist( WBAM_PRO_PATH . 'includes/Modules/Analytics/class-analytics-window.php' );
		$this->assertFalse( class_exists( 'WBAM_Pro\Modules\Analytics\Analytics_Window' ) );
		$this->assertFalse( method_exists( \WBAM_Pro\Modules\Advertisers\Advertiser_Shortcodes::class, 'get_ad_stats' ), 'The third My Ads merge copy is deleted.' );
	}
}
