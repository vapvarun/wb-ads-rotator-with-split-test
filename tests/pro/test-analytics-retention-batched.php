<?php
/**
 * Analytics retention deletes in batches (house rule: every data method
 * works at 2000+ rows): one unbatched DELETE on a large events table held
 * a long lock while the site kept writing to it.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Settings_Helper;
use WBAM_Pro\Modules\Analytics\Analytics_Tracker;

/**
 * @group pro
 * @group analytics
 */
class Test_Analytics_Retention_Batched extends Pro_Test_Case {

	public function test_retention_deletes_old_rows_in_batches_and_keeps_new_ones(): void {
		global $wpdb;
		Settings_Helper::update( 'retention_cleanup_confirmed', true );
		Settings_Helper::update( 'data_retention_days', 30 );

		foreach ( array( 9101 => 60, 9102 => 1 ) as $ad_id => $days_ago ) {
			$wpdb->insert(
				$wpdb->prefix . 'wbam_analytics',
				array(
					'ad_id'      => $ad_id,
					'event_type' => 'impression',
					'created_at' => gmdate( 'Y-m-d H:i:s', time() - $days_ago * DAY_IN_SECONDS ),
				)
			);
		}

		$deletes = array();
		$watch   = static function ( $query ) use ( &$deletes ) {
			if ( 0 === stripos( ltrim( $query ), 'DELETE' ) && false !== strpos( $query, 'wbam_analytics' ) ) {
				$deletes[] = $query;
			}
			return $query;
		};
		add_filter( 'query', $watch );
		( new \ReflectionClass( Analytics_Tracker::class ) )->newInstanceWithoutConstructor()->cleanup_old_data(); // No second set of billing hooks.
		remove_filter( 'query', $watch );

		$this->assertNotEmpty( $deletes );
		foreach ( $deletes as $query ) {
			$this->assertMatchesRegularExpression( '/LIMIT \d+\s*$/', $query, 'Every retention DELETE is batched.' );
		}
		$left = array_map( 'intval', $wpdb->get_col( "SELECT ad_id FROM {$wpdb->prefix}wbam_analytics WHERE ad_id IN (9101, 9102)" ) );
		$this->assertSame( array( 9102 ), $left, 'Rows past retention go, recent rows stay.' );
	}
}
