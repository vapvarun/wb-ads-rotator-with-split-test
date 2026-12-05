<?php
/**
 * The Pro installer heals the schema and never treats an existing site as new.
 *
 * Regression guard for Basecamp card 10512311010: with the version option
 * missing (restore, migration tool, options cleanup) the installer treated
 * the site as a fresh install, stamped the version without restoring missing
 * columns ("Unknown column 'featured_fee'") and reset the site to Publisher
 * mode. Also guards the 3.2.0 schema rules: Pro never redefines the free
 * plugin's analytics tables (a narrower copy would truncate referrer and
 * page_url once dbDelta diffs every table).
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Installer;
use WBAM_Pro\Core\Site_Mode;
use WBAM_Pro\Core\Settings_Helper;

class Test_Installer_Schema_Self_Heal extends Pro_Test_Case {

	/**
	 * install() runs DDL, which commits the test transaction (MySQL does
	 * that), so options are saved and put back by hand, then committed.
	 *
	 * @var array<string,mixed>
	 */
	private $saved = array();

	public function set_up(): void {
		parent::set_up();
		foreach ( array( 'wbam_pro_db_version', 'wbam_pro_settings' ) as $key ) {
			$this->saved[ $key ] = get_option( $key );
		}
	}

	public function tear_down(): void {
		global $wpdb;
		foreach ( $this->saved as $key => $value ) {
			false === $value ? delete_option( $key ) : update_option( $key, $value );
		}
		$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		parent::tear_down();
	}

	private function columns( string $table ): array {
		global $wpdb;
		return $wpdb->get_col( "SHOW COLUMNS FROM {$wpdb->prefix}{$table}" ); // phpcs:ignore
	}

	public function test_lost_version_option_restores_columns_and_keeps_the_site_as_it_was(): void {
		global $wpdb;
		Site_Mode::apply( Site_Mode::FULL );

		// Schema changes commit implicitly; restore the columns in tear-down either way.
		$table = $wpdb->prefix . 'wbam_classifieds';
		foreach ( array( 'featured_fee', 'featured_fee_status', 'featured_expires_at' ) as $col ) {
			$wpdb->query( "ALTER TABLE {$table} DROP COLUMN {$col}" ); // phpcs:ignore
		}
		delete_option( 'wbam_pro_db_version' );

		Installer::install();

		$cols = $this->columns( 'wbam_classifieds' );
		foreach ( array( 'featured_fee', 'featured_fee_status', 'featured_expires_at' ) as $col ) {
			$this->assertContains( $col, $cols, "{$col} must come back whatever the stored version says." );
		}
		$this->assertSame( Site_Mode::FULL, Settings_Helper::get( 'site_mode' ), 'A lost version option must not reset the owner to Publisher mode.' );
		$this->assertSame( Installer::DB_VERSION, get_option( 'wbam_pro_db_version' ) );
	}

	public function test_current_version_with_a_missing_column_heals_on_the_next_install(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'wbam_campaigns';
		$wpdb->query( "ALTER TABLE {$table} DROP COLUMN spent_today_date" ); // phpcs:ignore

		Installer::install();

		$this->assertContains( 'spent_today_date', $this->columns( 'wbam_campaigns' ) );
	}

	public function test_pro_never_redefines_the_free_analytics_tables(): void {
		$src = (string) file_get_contents( WBAM_PRO_PATH . 'includes/Core/class-installer.php' );
		$this->assertDoesNotMatchRegularExpression( '/CREATE TABLE (IF NOT EXISTS )?\{\$wpdb->prefix\}wbam_analytics(_daily)? \(/', $src, 'wbam_analytics and wbam_analytics_daily belong to the free plugin.' );
	}

	public function test_canonical_schema_is_diffable_and_idempotent(): void {
		$queries = array();
		$spy     = static function ( $q ) use ( &$queries ) {
			if ( preg_match( '/^\s*ALTER TABLE/i', $q ) ) {
				$queries[] = $q;
			}
			return $q;
		};
		Installer::install();
		add_filter( 'query', $spy );
		Installer::install();
		remove_filter( 'query', $spy );

		$this->assertSame( array(), $queries, 'A second install on a current schema must change nothing.' );
	}
}
