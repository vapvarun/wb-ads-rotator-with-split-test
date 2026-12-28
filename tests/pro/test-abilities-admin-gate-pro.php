<?php
/**
 * Every Pro ability is for administrators only, says what it really does, and
 * asks for confirmation before money, a delete or an email.
 *
 * @package WBAM\Tests\Pro
 */

namespace WBAM\Tests\Pro;

use WBAM\Core\Abilities;

/**
 * @group pro
 */
class Test_Abilities_Admin_Gate_Pro extends Pro_Test_Case {

	/** Name => annotation set, and whether confirm is asked. */
	private static function expected(): array {
		$reads = array( 'list-classifieds', 'get-classified', 'search-classifieds', 'get-trending', 'list-campaigns', 'get-campaign-stats', 'get-balance', 'get-transactions', 'list-advertisers', 'get-advertiser', 'list-threads', 'list-reviews', 'analytics-overview', 'export-analytics', 'classified-analytics' );
		return array_fill_keys( $reads, array( Abilities::READS, false ) ) + array(
			'create-classified'  => array( Abilities::ADDS, true ),
			'update-classified'  => array( Abilities::OVERWRITES, false ),
			'delete-classified'  => array( Abilities::REMOVES, true ),
			'approve-classified' => array( Abilities::SWITCHES, true ),
			'create-campaign'    => array( Abilities::ADDS, true ),
			'update-campaign'    => array( Abilities::OVERWRITES, true ),
			'pause-campaign'     => array( Abilities::SWITCHES, false ),
			'resume-campaign'    => array( Abilities::SWITCHES, true ),
			'create-advertiser'  => array( Abilities::ADDS, false ),
			'get-thread'         => array( Abilities::SWITCHES, false ), // Marks the thread read.
			'send-message'       => array( Abilities::ADDS, true ),
			'submit-review'      => array( Abilities::ADDS, true ),
			'moderate-review'    => array( Abilities::SWITCHES, true ),
		);
	}

	public function set_up(): void {
		parent::set_up();
		if ( ! function_exists( 'wp_get_abilities' ) ) {
			$this->markTestSkipped( 'The Abilities API needs WordPress 6.9.' );
		}
	}

	public function test_every_ability_is_admin_only_with_true_labels(): void {
		$expected = self::expected();
		$found    = array();
		$editor   = self::factory()->user->create( array( 'role' => 'editor' ) );
		$member   = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$admin    = self::factory()->user->create( array( 'role' => 'administrator' ) );

		foreach ( wp_get_abilities() as $ability ) {
			if ( 0 !== strpos( $ability->get_name(), 'wbam-pro/' ) ) {
				continue;
			}
			$name    = substr( $ability->get_name(), 9 );
			$found[] = $name;
			$this->assertArrayHasKey( $name, $expected );
			$this->assertEquals( $expected[ $name ][0], $ability->get_meta()['annotations'], $name );
			$this->assertSame( $expected[ $name ][1], in_array( 'confirm', $ability->get_input_schema()['required'] ?? array(), true ), "$name confirm" );
			$this->assertSame( 50, $ability->get_input_schema()['properties']['per_page']['maximum'] ?? 50, $name );

			foreach ( array( 0, $member, $editor ) as $user ) {
				wp_set_current_user( $user );
				$this->assertNotTrue( $ability->check_permissions( array( 'id' => 1 ) ), "$name as user $user" );
			}
			wp_set_current_user( $admin );
			$this->assertTrue( $ability->check_permissions( array( 'id' => 1 ) ), "$name as administrator" );
		}
		$this->assertSame( array(), array_diff( array_keys( $expected ), $found ), 'All registered with every module on.' );
	}

	public function test_money_is_refused_without_confirm(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$before = \WBAM_Pro\Modules\Campaigns\Campaign_Manager::get_instance()->get_count();
		$result = wp_get_ability( 'wbam-pro/create-campaign' )->execute(
			array(
				'ad_id' => 0,
				'name'  => 'No confirm',
			)
		);
		$this->assertWPError( $result );
		$this->assertStringContainsString( 'confirm', $result->get_error_message() );
		$this->assertSame( $before, \WBAM_Pro\Modules\Campaigns\Campaign_Manager::get_instance()->get_count() );
	}
}
