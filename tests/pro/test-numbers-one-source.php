<?php
/**
 * Numbers card 10579107490: click rate has one formula
 * (Analytics_Rollup::ctr()), and a one-time migration whose event was
 * cleared (deactivation) resumes instead of staying stuck, which kept
 * Revenue_Query::billing_mismatches() empty for good.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Cron_Manager;
use WBAM_Pro\Core\Revenue_Ledger;

/**
 * @group pro
 */
class Test_Numbers_One_Source extends Pro_Test_Case {

	public function test_no_click_rate_is_worked_out_by_hand(): void {
		$roots = array( dirname( __DIR__, 2 ) );
		if ( defined( 'WBAM_PRO_PATH' ) ) {
			$roots[] = rtrim( WBAM_PRO_PATH, '/' );
		}
		$bad = array();
		foreach ( $roots as $root ) {
			foreach ( array( 'includes', 'templates' ) as $dir ) {
				if ( ! is_dir( "$root/$dir" ) ) {
					continue;
				}
				foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( "$root/$dir" ) ) as $file ) {
					if ( 'php' !== $file->getExtension() || 'class-analytics-rollup.php' === $file->getFilename() ) {
						continue;
					}
					foreach ( file( $file->getPathname() ) as $n => $line ) {
						// clicks / impressions (or views) * 100, any spacing or casts.
						if ( preg_match( '#clicks[^;/]*\)?\s*/\s*\(?[^;]*(impressions|imps|views)[^;]*\*\s*100#i', $line ) ) {
							$bad[] = $file->getFilename() . ':' . ( $n + 1 );
						}
					}
				}
			}
		}
		$this->assertSame( array(), $bad, "Click rate worked out by hand; use Analytics_Rollup::ctr():\n" . implode( "\n", $bad ) );
		$this->assertFalse( method_exists( \WBAM_Pro\Core\Pricing_Calculator::class, 'calculate_ctr' ), 'Dead duplicate removed.' );
	}

	public function test_a_stuck_revenue_backfill_is_requeued(): void {
		wp_unschedule_hook( Revenue_Ledger::BACKFILL_HOOK );
		delete_option( Revenue_Ledger::BACKFILL_OPTION );

		$this->assertSame( array(), Cron_Manager::resume_pending_migrations(), 'Negative case: nothing pending, nothing queued.' );
		$this->assertFalse( wp_next_scheduled( Revenue_Ledger::BACKFILL_HOOK ) );

		// The state QA found on :8907: marker present, event gone.
		update_option(
			Revenue_Ledger::BACKFILL_OPTION,
			array(
				'v'      => 1,
				'cursor' => 0,
				'max_id' => 15,
			),
			false
		);
		$this->assertContains( Revenue_Ledger::BACKFILL_HOOK, Cron_Manager::resume_pending_migrations() );
		$this->assertNotFalse( wp_next_scheduled( Revenue_Ledger::BACKFILL_HOOK ) );
		$this->assertSame( array(), Cron_Manager::resume_pending_migrations(), 'Already queued: not queued twice.' );

		wp_unschedule_hook( Revenue_Ledger::BACKFILL_HOOK );
		delete_option( Revenue_Ledger::BACKFILL_OPTION );
	}
}
