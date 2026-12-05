<?php
/**
 * QA gate "copies removed" (plan B step 3): Pro reads impressions and
 * clicks only through Free's WBAM\Core\Analytics_Rollup. A table name of
 * wbam_analytics or wbam_analytics_daily in Pro code is allowed only in
 * the writer, the rollup/retention jobs, the dedup migration, privacy
 * export/erase and the schema.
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
		'includes/Modules/Analytics/class-analytics-tracker.php' => array( 'record_analytics_row', 'delete_rolled_batch', 'cleanup_old_data' ),
	);

	/**
	 * Readers Free's reader API cannot serve yet. Each one is a reported gap
	 * (row-level event logs, the per-day-per-ad export grid, cross-ad
	 * distinct visitors); remove the entry when Free gains the reader.
	 */
	const PENDING_FREE_API = array(
		'includes/Modules/Analytics/class-analytics-dashboard.php'     => array( 'get_period_unique_visitors', 'get_visitors_reached_with_unique' ),
		'includes/Modules/Analytics/class-analytics-api.php'           => array( 'compute_visitors_reached', 'export_data' ),
		'includes/Modules/Advertisers/class-advertiser-shortcodes.php' => array( 'get_advertiser_export_rows' ),
		'includes/Modules/Analytics/class-inventory-dashboard.php'     => array( 'get_audit_ledger', 'get_campaign_ledger' ),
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
				$allowed  = array_merge( self::ALLOWED[ $relative ] ?? array(), self::PENDING_FREE_API[ $relative ] ?? array() );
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
