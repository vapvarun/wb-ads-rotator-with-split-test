<?php
/**
 * describe, settings, setup and overview for AI clients: the same settings as the screen, all or nothing.
 *
 * @package WBAM\Tests\Free
 */

namespace WBAM\Tests\Free;

/**
 * @group free
 */
class Test_Site_Abilities extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'The Abilities API needs WordPress 6.9.' );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		delete_option( 'wbam_settings' );
	}

	private function run_ability( string $name, array $input = array() ) {
		return wp_get_ability( 'wbam/' . $name )->execute( $input );
	}

	private function settings(): array {
		$result = $this->run_ability( 'get-settings' );
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		return array_column( $result['settings'], null, 'id' );
	}

	public function test_every_row_is_complete_and_saving_it_unchanged_changes_nothing(): void {
		$rows = $this->settings();
		$this->assertGreaterThan( 20, count( $rows ) );
		foreach ( $rows as $id => $row ) {
			$this->assertNotSame( '', $row['label'], $id );
			$this->assertSame( $row['type'], array( 'double' => 'number' )[ gettype( $row['value'] ) ] ?? gettype( $row['value'] ), $id );
		}

		$same = $this->run_ability( 'update-settings', array( 'settings' => array_diff_key( array_column( $rows, 'value', 'id' ), array( 'geo_primary_provider' => 1 ) ) ) );
		$this->assertIsArray( $same, is_wp_error( $same ) ? $same->get_error_message() : '' );
		$this->assertSame( array(), $same['changed'] );
	}

	public function test_a_dry_run_and_a_wrong_value_change_nothing_and_a_change_can_be_put_back(): void {
		$change = array(
			'between_posts_every' => 4,
			'enabled_placements'  => array( 'header' ),
		);

		$dry = $this->run_ability(
			'update-settings',
			array(
				'settings' => $change,
				'dry_run'  => true,
			)
		);
		$this->assertCount( 2, $dry['changed'] );
		$this->assertFalse( get_option( 'wbam_settings' ), 'A dry run saves nothing.' );

		foreach ( array( 'between_posts_max' => 0, 'no_such_setting' => 1, 'max_ads_per_page' => 'many' ) as $id => $bad ) {
			$error = $this->run_ability( 'update-settings', array( 'settings' => $change + array( $id => $bad ) ) );
			$this->assertWPError( $error, $id );
			$this->assertFalse( get_option( 'wbam_settings' ), "$id: nothing is saved." );
		}

		$done = $this->run_ability( 'update-settings', array( 'settings' => $change ) );
		$this->assertSame( $dry['changed'], $done['changed'] );
		$this->assertSame( 4, $this->settings()['between_posts_every']['value'] );
		$this->assertSame( array( 'header' ), $this->settings()['enabled_placements']['value'] );

		$this->run_ability( 'update-settings', array( 'settings' => array_column( $done['changed'], 'old', 'id' ) ) );
		$this->assertSame( array(), $this->settings()['enabled_placements']['value'] );
	}

	public function test_a_switch_the_screen_refuses_is_refused_with_the_reason(): void {
		$error = $this->run_ability( 'update-settings', array( 'settings' => array( 'adsense_auto_ads' => true ) ) );
		$this->assertWPError( $error );
		$this->assertStringContainsString( 'Publisher ID', $error->get_error_message() );
	}

	public function test_keys_are_never_shown(): void {
		$done = $this->run_ability( 'update-settings', array( 'settings' => array( 'geo_ipinfo_key' => 'top-secret-key' ) ) );
		$this->assertSame( 'top-secret-key', get_option( 'wbam_settings' )['geo_ipinfo_key'] );
		$this->assertStringNotContainsString( 'top-secret-key', wp_json_encode( array( $done, $this->settings() ) ) );

		// The stars sent back, as "the old value", are not a new key.
		$back = $this->run_ability( 'update-settings', array( 'settings' => array( 'geo_ipinfo_key' => '********' ) ) );
		$this->assertSame( array(), $back['changed'] );
		$this->assertCount( 1, $back['notes'] );
		$this->assertSame( 'top-secret-key', get_option( 'wbam_settings' )['geo_ipinfo_key'] );
	}

	public function test_setup_and_overview(): void {
		delete_option( 'wbam_setup_complete' );
		$this->assertFalse( $this->run_ability( 'get-setup-state' )['complete'], 'No ad yet.' );
		$this->assertCount( 1, $this->run_ability( 'run-setup', array( 'dry_run' => true ) )['changes'] );
		$this->assertFalse( (bool) get_option( 'wbam_setup_complete' ) );
		$this->run_ability( 'run-setup' );
		$this->assertTrue( (bool) get_option( 'wbam_setup_complete' ) );
		$this->assertSame( array(), $this->run_ability( 'run-setup' )['changes'], 'A second run does nothing.' );

		self::factory()->post->create( array( 'post_type' => 'wbam-ad' ) );
		$this->assertTrue( $this->run_ability( 'get-setup-state' )['complete'] );
		$this->assertSame( 1, $this->run_ability( 'get-site-overview' )['counts']['ads'] );

		$about = $this->run_ability( 'describe' );
		$this->assertSame( array( 'advertise' ), $about['does'] );
		$this->assertContains( 'ads-display', array_column( $about['settings_sections'], 'id' ) );
	}
}
