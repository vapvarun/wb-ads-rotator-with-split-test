<?php
/**
 * The owner's own placements ("Top Sidebar", "Bottom Sidebar") sold
 * separately (card 10371281720, plan A5).
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Admin\Placement_Settings;
use WBAM\Core\Placement_Format_Map;
use WBAM\Core\Settings_Helper;
use WBAM\Modules\Placements\Placement_Engine;
use WBAM\Modules\Placements\Slot_Placement;
use WBAM\Modules\Placements\WBAM_Ad_Widget;
use WP_UnitTestCase;

class Test_Own_Placements extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Settings_Helper::update(
			Slot_Placement::SETTING,
			array(
				'top-sidebar'    => array( 'name' => 'Top Sidebar', 'shape' => 'box' ),
				'bottom-sidebar' => array( 'name' => 'Bottom Sidebar', 'shape' => 'box' ),
			)
		);
		$this->reregister();
		update_option( 'sidebars_widgets', array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array() ) );
	}

	public function tear_down(): void {
		Settings_Helper::delete( Slot_Placement::SETTING );
		$this->reregister();
		unset( $_POST['name'], $_POST['shape'], $_POST['placement'], $_POST['_wpnonce'], $_REQUEST['_wpnonce'] );
		parent::tear_down();
	}

	/** Re-run the engine's own registration, as the next request would. */
	private function reregister(): void {
		$engine = Placement_Engine::get_instance();
		$prop   = new \ReflectionProperty( $engine, 'placements' );
		$prop->setValue( $engine, array_filter( $prop->getValue( $engine ), static fn( $id ) => ! Slot_Placement::is_slot_id( $id ), ARRAY_FILTER_USE_KEY ) );
		$method = new \ReflectionMethod( $engine, 'register_placements' );
		$method->invoke( $engine );
		Placement_Format_Map::reset_cache();
	}

	private function ad_in( string $placement, string $html ): int {
		$ad_id = self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish', 'post_title' => $html ) );
		update_post_meta( $ad_id, '_wbam_enabled', '1' );
		update_post_meta( $ad_id, '_wbam_placements', array( $placement ) );
		update_post_meta( $ad_id, '_wbam_is_responsive', '1' );
		update_post_meta( $ad_id, '_wbam_ad_data', array( 'type' => 'rich', 'content' => '<p>' . $html . '</p>' ) );
		Placement_Engine::get_instance()->clear_placement_cache( $ad_id );
		return $ad_id;
	}

	/** Run an admin-post handler; its redirect is caught instead of exit. */
	private function run_handler( string $method ): string {
		$catch = static function ( $location ) {
			throw new \RuntimeException( (string) $location );
		};
		add_filter( 'wp_redirect', $catch );
		try {
			Placement_Settings::$method();
		} catch ( \RuntimeException $e ) {
			return $e->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $catch );
			$this->reregister();
		}
		return '';
	}

	public function test_a_stored_placement_is_a_real_placement_with_the_owners_name(): void {
		$selectable = Placement_Engine::get_instance()->get_selectable_placements();

		$this->assertArrayHasKey( 'slot_top-sidebar', $selectable );
		$this->assertSame( 'Top Sidebar', $selectable['slot_top-sidebar']->get_name() );
		// Free reads the registry through the filter (Ad_Formats); wbam_get_placements() is Pro's wrapper of it.
		$this->assertArrayHasKey( 'slot_top-sidebar', apply_filters( 'wbam_get_placements', array() ), 'Packages, the advertiser step and the block read this registry.' );
		$this->assertContains( 'medium-rectangle', Placement_Format_Map::map()['slot_top-sidebar'], 'It takes the shape the owner picked.' );
		$this->assertNotContains( 'leaderboard', Placement_Format_Map::map()['slot_top-sidebar'] );
	}

	public function test_a_widget_set_to_a_placement_rotates_only_that_placements_ads(): void {
		$this->ad_in( 'slot_top-sidebar', 'Top ad' );
		$this->ad_in( 'slot_bottom-sidebar', 'Bottom ad' );
		$this->ad_in( 'widget', 'Widget ad' );

		$engine = Placement_Engine::get_instance();
		$top    = $engine->render_widget_ad( 0, 'slot_top-sidebar' );

		$this->assertStringContainsString( 'Top ad', $top );
		$this->assertStringNotContainsString( 'Bottom ad', $top );
		$this->assertStringNotContainsString( 'Widget ad', $top );
		$this->assertStringContainsString( 'wbam-placement-slot-top-sidebar', $top );
	}

	public function test_an_unknown_placement_falls_back_to_widget(): void {
		$this->ad_in( 'widget', 'Widget ad' );

		$this->assertSame( 'widget', Placement_Engine::get_instance()->widget_placement_id( 'slot_gone' ) );
		$this->assertStringContainsString( 'Widget ad', Placement_Engine::get_instance()->render_widget_ad( 0, 'slot_gone' ) );
	}

	public function test_no_live_ad_means_no_empty_box(): void {
		$this->assertSame( '', Placement_Engine::get_instance()->render_widget_ad( 0, 'slot_bottom-sidebar' ) );
	}

	public function test_the_ad_manager_widget_saves_and_uses_its_placement(): void {
		$this->ad_in( 'slot_bottom-sidebar', 'Bottom ad' );
		$widget   = new WBAM_Ad_Widget();
		$instance = $widget->update( array( 'title' => '', 'ad_id' => '', 'placement' => 'slot_bottom-sidebar' ), array() );
		$this->assertSame( 'slot_bottom-sidebar', $instance['placement'] );
		$this->assertSame( 'widget', $widget->update( array( 'placement' => 'slot_nope' ), array() )['placement'], 'Only a real placement is saved.' );

		ob_start();
		$widget->widget( array( 'before_widget' => '', 'after_widget' => '', 'before_title' => '', 'after_title' => '' ), $instance );
		$this->assertStringContainsString( 'Bottom ad', (string) ob_get_clean() );
	}

	public function test_every_ad_widget_passes_its_placement_to_the_renderer(): void {
		$root  = dirname( __DIR__, 2 ) . '/includes/Modules/';
		$files = array( 'Placements/class-widget-placement.php' => 1, 'BuddyPress/class-bp-widgets.php' => 3, 'bbPress/class-bb-press-module.php' => 2 );
		foreach ( $files as $file => $widgets ) {
			$src = (string) file_get_contents( $root . $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$this->assertSame( 0, substr_count( $src, 'render_widget_ad( $ad_id )' ), $file );
			$this->assertSame( $widgets, substr_count( $src, "render_widget_ad( \$ad_id, \$instance['placement'] ?? 'widget' )" ), $file );
			$this->assertSame( $widgets, substr_count( $src, 'widget_placement_field( $this, $instance )' ), $file );
			$this->assertSame( $widgets, substr_count( $src, "\$instance['placement'] = Placement_Engine::get_instance()->widget_placement_id(" ), $file );
		}
	}

	public function test_a_widget_set_to_a_placement_places_it_and_not_the_others(): void {
		$this->assertFalse( wbam_placement_is_placed( 'slot_top-sidebar' ) );
		update_option( 'widget_wbam_ad_widget', array( 2 => array( 'ad_id' => 0, 'placement' => 'slot_top-sidebar' ), '_multiwidget' => 1 ) );
		update_option( 'sidebars_widgets', array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 'wbam_ad_widget-2' ) ) );

		$this->assertTrue( wbam_placement_is_placed( 'slot_top-sidebar' ) );
		$this->assertFalse( wbam_placement_is_placed( 'slot_bottom-sidebar' ) );
		$this->assertFalse( wbam_placement_is_placed( 'widget' ), 'A widget rotating Top Sidebar does not place Widget.' );
		$this->assertTrue( wbam_placement_is_placed( 'header' ), 'Hooked placements place themselves.' );
	}

	public function test_the_placement_block_places_it(): void {
		self::factory()->post->create(
			array(
				'post_type'    => 'wp_template_part',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:wb-ads/placement {"placementId":"slot_bottom-sidebar"} /-->',
			)
		);
		$this->assertTrue( wbam_placement_is_placed( 'slot_bottom-sidebar' ) );
		$this->assertFalse( wbam_placement_is_placed( 'slot_top-sidebar' ) );
	}

	public function test_add_then_rename_keeps_the_id(): void {
		$_POST['name']     = 'Footer Box';
		$_POST['shape']    = 'tower';
		$_POST['_wpnonce'] = wp_create_nonce( 'wbam_add_placement' );
		$_REQUEST['_wpnonce'] = $_POST['_wpnonce'];
		$this->assertStringContainsString( 'wbam_placement=added', $this->run_handler( 'handle_add' ) );
		$this->assertSame( array( 'name' => 'Footer Box', 'shape' => 'tower' ), Slot_Placement::stored()['footer-box'] );

		$_POST['name']      = 'Footer Tower';
		$_POST['placement'] = 'slot_footer-box';
		$_POST['_wpnonce']  = wp_create_nonce( 'wbam_rename_placement_slot_footer-box' );
		$_REQUEST['_wpnonce'] = $_POST['_wpnonce'];
		$this->assertStringContainsString( 'wbam_placement=renamed', $this->run_handler( 'handle_rename' ) );
		$this->assertSame( 'Footer Tower', Placement_Engine::get_instance()->get_placement( 'slot_footer-box' )->get_name(), 'Renaming changes only the label.' );
	}

	public function test_a_name_already_used_is_refused(): void {
		$_POST['name']     = 'top sidebar';
		$_POST['shape']    = 'box';
		$_POST['_wpnonce'] = wp_create_nonce( 'wbam_add_placement' );
		$_REQUEST['_wpnonce'] = $_POST['_wpnonce'];
		$this->assertStringContainsString( 'wbam_placement=taken', $this->run_handler( 'handle_add' ) );
		$this->assertCount( 2, Slot_Placement::stored() );
	}

	public function test_removal_is_blocked_while_a_live_ad_uses_it(): void {
		$this->ad_in( 'slot_top-sidebar', 'Top ad' );
		$_POST['placement'] = 'slot_top-sidebar';
		$_POST['_wpnonce']  = wp_create_nonce( 'wbam_remove_placement_slot_top-sidebar' );
		$_REQUEST['_wpnonce'] = $_POST['_wpnonce'];

		$this->assertStringContainsString( 'wbam_placement=in_use', $this->run_handler( 'handle_remove' ) );
		$this->assertArrayHasKey( 'top-sidebar', Slot_Placement::stored() );
		$this->assertSame( array( 'Ad: Top ad' ), Slot_Placement::uses( array( 'slot_top-sidebar' ) )['slot_top-sidebar'], 'The row says what uses it.' );

		// The settings REST route goes through the same sanitizer.
		$saved = \WBAM\Admin\Settings::get_instance()->sanitize_settings( array( Slot_Placement::SETTING => array() ) );
		$this->assertArrayHasKey( 'top-sidebar', $saved[ Slot_Placement::SETTING ] );
		$this->assertArrayNotHasKey( 'bottom-sidebar', $saved[ Slot_Placement::SETTING ], 'An unused one can go.' );
	}

	public function test_an_unused_placement_is_removed(): void {
		$_POST['placement'] = 'slot_bottom-sidebar';
		$_POST['_wpnonce']  = wp_create_nonce( 'wbam_remove_placement_slot_bottom-sidebar' );
		$_REQUEST['_wpnonce'] = $_POST['_wpnonce'];

		$this->assertStringContainsString( 'wbam_placement=removed', $this->run_handler( 'handle_remove' ) );
		$this->assertArrayNotHasKey( 'bottom-sidebar', Slot_Placement::stored() );
		$this->assertNull( Placement_Engine::get_instance()->get_placement( 'slot_bottom-sidebar' ) );
	}

	public function test_a_subscriber_cannot_add(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->expectException( \WPDieException::class );
		Placement_Settings::handle_add();
	}

	public function test_shape_keys_need_no_translation_and_match_the_labels(): void {
		// clean() runs while plugins load; it must read keys, not translated labels (QA bounce, card 10371281720).
		$src = (string) file_get_contents( WBAM_PATH . 'includes/Modules/Placements/class-slot-placement.php' );
		$clean = substr( $src, (int) strpos( $src, 'function clean(' ), 900 );
		$this->assertStringNotContainsString( '::shape_labels(', $clean );
		$this->assertSame( \WBAM\Core\Placement_Format_Map::SHAPE_KEYS, array_keys( \WBAM\Core\Placement_Format_Map::shape_labels() ) );
	}
}
