<?php
/**
 * The 4.3.31 upgrade (card 10579127496): the cascade keys that deleted an
 * advertiser's orders, submissions and listings with its row are dropped,
 * idempotently; while one is still in place, delete() keeps refusing an
 * account with a money trail, so no path ever loses records.
 *
 * Adding a foreign key is DDL (an implicit commit), so this test makes and
 * removes its own rows instead of relying on the per-test rollback.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Installer;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;

/**
 * @group pro
 */
class Test_Advertiser_Cascade_Upgrade extends Pro_Test_Case {

	public function test_upgrade_drops_the_cascade_and_the_guard_holds_until_then(): void {
		global $wpdb;
		$user_id = (int) wp_insert_user(
			array(
				'user_login' => 'cascade_' . wp_generate_password( 6, false ),
				'user_pass'  => wp_generate_password(),
			)
		);
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( $user_id );
		$wpdb->insert( $wpdb->prefix . 'wbam_campaigns', array( 'advertiser_id' => (int) $advertiser->id, 'name' => 'Cascade order', 'status' => 'completed' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$order_id = (int) $wpdb->insert_id;

		try {
			// An upgraded site still on the old schema (other tests' orphan rows must not block the key).
			$wpdb->query( 'SET foreign_key_checks = 0' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query( "ALTER TABLE {$wpdb->prefix}wbam_campaigns ADD CONSTRAINT fk_campaigns_advertiser FOREIGN KEY (advertiser_id) REFERENCES {$wpdb->prefix}wbam_advertisers(id) ON DELETE CASCADE" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( 'SET foreign_key_checks = 1' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->assertSame( array( 'fk_campaigns_advertiser' ), Installer::remaining_advertiser_cascades(), (string) $wpdb->last_error );

			// The guard holds: deleting would cascade the order away.
			$kept = Advertiser_Manager::get_instance()->delete( (int) $advertiser->id );
			$this->assertWPError( $kept );
			$this->assertSame( 'wbam_advertiser_kept', $kept->get_error_code() );

			Installer::drop_advertiser_cascades();
			Installer::drop_advertiser_cascades(); // Idempotent.
			$this->assertSame( array(), Installer::remaining_advertiser_cascades() );

			// Now the account goes and its order stays.
			$this->assertTrue( Advertiser_Manager::get_instance()->delete( (int) $advertiser->id ) );
			$this->assertSame( '1', (string) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}wbam_campaigns WHERE id = %d", $order_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} finally {
			Installer::drop_advertiser_cascades();
			$wpdb->delete( $wpdb->prefix . 'wbam_campaigns', array( 'id' => $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->delete( $wpdb->prefix . 'wbam_advertisers', array( 'id' => (int) $advertiser->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			require_once ABSPATH . 'wp-admin/includes/user.php';
			wp_delete_user( $user_id );
		}
	}
}
