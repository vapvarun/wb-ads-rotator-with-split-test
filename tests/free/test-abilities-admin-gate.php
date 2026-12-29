<?php
/**
 * Every ability is for administrators only, says what it really does, and
 * asks for confirmation before it deletes.
 *
 * @package WBAM\Tests\Free
 */

namespace WBAM\Tests\Free;

use WBAM\Core\Abilities;

/**
 * @group free
 */
class Test_Abilities_Admin_Gate extends \WP_UnitTestCase {

	const NAMES = array( 'list-ads', 'get-ad', 'create-ad', 'update-ad', 'delete-ad', 'serve-ad', 'list-placements', 'list-ad-types', 'get-analytics-overview', 'get-ad-stats', 'list-links', 'create-link', 'update-link', 'delete-link', 'get-link-stats', 'describe', 'get-settings', 'update-settings', 'get-setup-state', 'run-setup', 'get-site-overview' );

	public function set_up(): void {
		parent::set_up();
		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'The Abilities API needs WordPress 6.9.' );
		}
	}

	private function ability( string $name ) {
		$ability = wp_get_ability( 'wbam/' . $name );
		$this->assertNotNull( $ability, $name );
		return $ability;
	}

	public function test_only_administrators_may_run_any_ability(): void {
		foreach ( array( 0, 'subscriber', 'author', 'editor' ) as $role ) {
			wp_set_current_user( $role ? self::factory()->user->create( array( 'role' => $role ) ) : 0 );
			foreach ( self::NAMES as $name ) {
				$this->assertFalse( $this->ability( $name )->check_permissions( array( 'id' => 1 ) ), "$name as " . ( $role ? $role : 'guest' ) );
			}
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		foreach ( self::NAMES as $name ) {
			$this->assertTrue( $this->ability( $name )->check_permissions( array( 'id' => 1 ) ), "$name as administrator" );
		}
	}

	public function test_annotations_match_what_each_ability_does(): void {
		foreach ( self::NAMES as $name ) {
			$expected = Abilities::READS;
			if ( 0 === strpos( $name, 'create-' ) ) {
				$expected = Abilities::ADDS;
			} elseif ( 0 === strpos( $name, 'update-' ) ) {
				$expected = Abilities::OVERWRITES;
			} elseif ( 0 === strpos( $name, 'delete-' ) ) {
				$expected = Abilities::REMOVES;
			} elseif ( 'run-setup' === $name ) {
				$expected = Abilities::SWITCHES;
			}
			$this->assertEqualsCanonicalizing( $expected, $this->ability( $name )->get_meta()['annotations'], $name );
			$this->assertCount( 4, $this->ability( $name )->get_meta()['annotations'], $name );
		}
	}

	public function test_delete_needs_confirm_and_lists_are_capped(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$ad = self::factory()->post->create( array( 'post_type' => 'wbam-ad' ) );

		$this->assertWPError( $this->ability( 'delete-ad' )->execute( array( 'id' => $ad ) ) );
		$this->assertWPError(
			$this->ability( 'delete-ad' )->execute(
				array(
					'id'      => $ad,
					'confirm' => false,
				)
			)
		);
		$this->assertNotNull( get_post( $ad ), 'Nothing is deleted without confirm.' );

		$this->assertWPError( $this->ability( 'list-ads' )->execute( array( 'per_page' => 51 ) ) );
		$this->assertWPError( $this->ability( 'list-links' )->execute( array( 'page' => 0 ) ) );
		$this->assertIsArray( $this->ability( 'list-ads' )->execute( array( 'per_page' => 50 ) ) );
		$this->assertIsArray( $this->ability( 'list-ads' )->execute(), 'A call with no input works.' );

		$types = $this->ability( 'list-ad-types' )->execute();
		$this->assertIsArray( $types );
		$this->assertContains( 'image', wp_list_pluck( $types, 'id' ) );

		$done = $this->ability( 'delete-ad' )->execute(
			array(
				'id'      => $ad,
				'confirm' => true,
			)
		);
		$this->assertSame( array( 'deleted' => true ), $done );
		$this->assertNull( get_post( $ad ) );
	}
}
