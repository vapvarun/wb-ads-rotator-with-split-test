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

	public function test_a_stale_revenue_row_never_hides_a_real_charge(): void {
		global $wpdb;
		$table  = $wpdb->prefix . 'wbam_revenue';
		$ledger = 900000 + wp_rand( 1, 9999 );
		$fired  = 0;
		add_action(
			'wbam_pro_revenue_row_replaced',
			static function () use ( &$fired ) {
				++$fired;
			}
		);

		// A row left for an earlier ledger row whose id was reused (QA: ledger #17).
		$wpdb->insert( $table, array( 'ledger_id' => $ledger, 'advertiser_id' => 7, 'source' => Revenue_Ledger::SOURCE_AD_PACKAGE, 'item_type' => 'ad', 'item_id' => 98, 'amount' => 2999, 'created_at' => '2026-12-06 02:20:00' ) );

		// The real charge that id now belongs to.
		Revenue_Ledger::record( $ledger, 4, Revenue_Ledger::SOURCE_AD_PACKAGE, 100, 9999 );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT advertiser_id, item_id, amount FROM {$table} WHERE ledger_id = %d", $ledger ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$this->assertSame( array( 4, 100, 9999 ), array( (int) $row->advertiser_id, (int) $row->item_id, (int) $row->amount ), 'The ledger wins.' );
		$this->assertSame( 1, $fired );

		// Negative case: the same charge written twice changes nothing.
		Revenue_Ledger::record( $ledger, 4, Revenue_Ledger::SOURCE_AD_PACKAGE, 100, 9999 );
		$this->assertSame( 1, $fired, 'A repeat of the same charge is not a replacement.' );
		$this->assertSame( '1', (string) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE ledger_id = %d", $ledger ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$wpdb->delete( $table, array( 'ledger_id' => $ledger ) );
	}

	public function test_a_utc_conversion_stopped_by_deactivation_is_requeued(): void {
		$installer = \WBAM_Pro\Core\Installer::class;
		$saved     = array( get_option( $installer::UTC_MIGRATION_OPTION ), get_option( $installer::SDK_UTC_OPTION ) );
		wp_unschedule_hook( $installer::UTC_MIGRATION_HOOK );
		wp_unschedule_hook( $installer::SDK_UTC_HOOK );

		// Finished conversions are left alone.
		update_option( $installer::UTC_MIGRATION_OPTION, array( 'done' => array(), 'cursor' => array(), 'complete' => true ), false );
		update_option( $installer::SDK_UTC_OPTION, array( 'upto' => array( 'ledger' => 9 ), 'done' => true ), false );
		$queued = Cron_Manager::resume_pending_migrations();
		$this->assertNotContains( $installer::UTC_MIGRATION_HOOK, $queued );
		$this->assertNotContains( $installer::SDK_UTC_HOOK, $queued );

		// Deactivated mid-way: state unfinished, event gone.
		update_option( $installer::UTC_MIGRATION_OPTION, array( 'done' => array(), 'cursor' => array() ), false );
		update_option( $installer::SDK_UTC_OPTION, array( 'upto' => array( 'ledger' => 9 ), 'done' => false ), false );
		$queued = Cron_Manager::resume_pending_migrations();
		$this->assertContains( $installer::UTC_MIGRATION_HOOK, $queued );
		$this->assertContains( $installer::SDK_UTC_HOOK, $queued );
		$this->assertNotFalse( wp_next_scheduled( $installer::UTC_MIGRATION_HOOK ) );

		wp_unschedule_hook( $installer::UTC_MIGRATION_HOOK );
		wp_unschedule_hook( $installer::SDK_UTC_HOOK );
		false === $saved[0] ? delete_option( $installer::UTC_MIGRATION_OPTION ) : update_option( $installer::UTC_MIGRATION_OPTION, $saved[0] );
		false === $saved[1] ? delete_option( $installer::SDK_UTC_OPTION ) : update_option( $installer::SDK_UTC_OPTION, $saved[1] );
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
