<?php
/**
 * An auto-updated site runs the new code on visitor pages, REST and WP-Cron
 * before any admin logs in, so the schema upgrade must not wait for
 * admin_init (QA upgrade lab: a cron run failed on a missing wbam_revenue
 * table). Both upgrade runners also hang on wp_loaded, locked and
 * version-checked.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

/**
 * @group pro
 */
class Test_Upgrade_Runs_Outside_Admin extends Pro_Test_Case {

	public function test_both_upgrade_runners_hang_on_wp_loaded_in_order(): void {
		$free = \WBAM\Core\Plugin::get_instance();
		$pro  = \WBAM_Pro\Core\Pro_Plugin::get_instance();

		$free_at = has_action( 'wp_loaded', array( $free, 'maybe_update_database' ) );
		$pro_at  = has_action( 'wp_loaded', array( $pro, 'maybe_run_upgrades' ) );

		$this->assertNotFalse( $free_at, 'Free upgrades on wp_loaded, not only admin_init.' );
		$this->assertNotFalse( $pro_at, 'Pro upgrades on wp_loaded, not only admin_init.' );
		$this->assertLessThan( $pro_at, $free_at, "Free's tables are upgraded before Pro's step runs." );
	}

	public function test_a_front_end_request_upgrades_an_old_pro_schema(): void {
		$this->assertFalse( is_admin(), 'This request is not wp-admin.' );
		update_option( 'wbam_pro_db_version', '4.0.0' );

		\WBAM_Pro\Core\Pro_Plugin::get_instance()->maybe_run_upgrades();

		$this->assertSame( \WBAM_Pro\Core\Installer::DB_VERSION, get_option( 'wbam_pro_db_version' ), 'Brought to the current schema outside admin.' );
	}
}
