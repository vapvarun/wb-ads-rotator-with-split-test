<?php
/**
 * Upgraded sites keep selling; the owner sees what stops sales; Tools can
 * repair the schema.
 *
 * Regression guards for card 10578257432: a 3.1.x site that funded
 * advertisers by hand fell into "no payment method" after the update, so
 * advertisers with a balance saw "No packages are available yet" while
 * every owner screen said nothing; and QA's A3 follow-up (a column lost at
 * the current version had no repair path short of reactivating Pro).
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Core\Installer;
use WBAM_Pro\Core\Sales_Blockers;
use WBAM_Pro\Core\Site_Mode;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;

class Test_Payment_Gate_Upgrade_And_Blockers extends Pro_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->snapshot_options( array( 'wbam_credits_payment_method', 'wbam_pro_settings', 'wbam_pro_db_version' ) );
		delete_option( 'wbam_credits_payment_method' );
		delete_option( 'wbcom_credits_gateway_settings_wbam-pro' );
		Site_Mode::apply( Site_Mode::FULL );
		Sales_Blockers::reset();
	}

	private function run_upgrade_step(): void {
		$step = new \ReflectionMethod( Installer::class, 'upgrade_to_4_3_26' );
		$step->setAccessible( true );
		$step->invoke( null );
	}

	public function test_site_that_funded_advertisers_keeps_selling_after_the_update(): void {
		$user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );
		Credits_Bridge::adjust( $advertiser->id, 100, 'Paid top-up before 3.2.0' );

		$this->run_upgrade_step();

		$this->assertSame( 'manual', get_option( 'wbam_credits_payment_method' ) );
		$this->assertNull( Credits_Bridge::paid_features_error(), 'Packages must be offered again.' );
	}

	public function test_demo_import_balances_do_not_count(): void {
		$user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );
		Credits_Bridge::adjust( $advertiser->id, 1000, 'Demo balance' );
		$this->snapshot_options( array( 'wbam_pro_demo_data_ids' ) );
		update_option( 'wbam_pro_demo_data_ids', array( 'advertisers' => array( (int) $advertiser->id ), 'users' => array( $user ) ) );

		$this->run_upgrade_step();

		$this->assertFalse( get_option( 'wbam_credits_payment_method', false ), 'Demo advertisers funded by Import Demo Data say nothing about how the owner sells.' );
	}

	public function test_site_where_no_money_ever_moved_stays_unset(): void {
		$this->run_upgrade_step();
		$this->assertFalse( get_option( 'wbam_credits_payment_method', false ), 'Negative case: owner decision 1 still applies to a site that never sold.' );
	}

	public function test_an_owner_choice_is_never_overwritten(): void {
		update_option( 'wbam_credits_payment_method', 'gateway' );
		$this->run_upgrade_step();
		$this->assertSame( 'gateway', get_option( 'wbam_credits_payment_method' ) );
	}

	public function test_blockers_list_names_the_missing_payment_method(): void {
		$ids = wp_list_pluck( Sales_Blockers::collect(), 'id' );
		$this->assertContains( 'no-payment-method', $ids );

		update_option( 'wbam_credits_payment_method', 'manual' );
		Sales_Blockers::reset();
		$this->assertNotContains( 'no-payment-method', wp_list_pluck( Sales_Blockers::collect(), 'id' ), 'Negative case: manual top-ups are a working method.' );
	}

	public function test_other_fixes_add_rows_through_the_filter(): void {
		update_option( 'wbam_credits_payment_method', 'manual' );
		Sales_Blockers::reset();
		add_filter(
			'wbam_pro_sales_blockers',
			static function ( $rows ) {
				$rows[] = array( 'id' => 'x', 'message' => 'Example blocker', 'action_label' => '', 'action_url' => '' );
				return $rows;
			}
		);
		$this->assertStringContainsString( 'Example blocker', Sales_Blockers::render_list() );
	}

	public function test_repair_restores_a_column_lost_at_the_current_version(): void {
		global $wpdb;
		$wpdb->query( "ALTER TABLE {$wpdb->prefix}wbam_campaigns DROP COLUMN spent_today_date" ); // phpcs:ignore

		$changes = Installer::repair_schema();
		$this->assertContains( 'Added column spent_today_date to ' . $wpdb->prefix . 'wbam_campaigns', $changes, 'The repair says what it changed.' );
		$this->assertContains( 'spent_today_date', $wpdb->get_col( "SHOW COLUMNS FROM {$wpdb->prefix}wbam_campaigns" ) ); // phpcs:ignore
		$this->assertSame( array(), Installer::repair_schema(), 'A healthy schema reports no changes.' );
	}
}
