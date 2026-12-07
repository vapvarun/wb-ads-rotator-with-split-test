<?php
/**
 * Selling one of the owner's own placements ("Top Sidebar") on its own
 * (card 10371281720): sellable only once a widget or block shows it, and
 * not removable while a package sells it.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM\Core\Placement_Format_Map;
use WBAM\Core\Settings_Helper;
use WBAM\Modules\Placements\Placement_Engine;
use WBAM\Modules\Placements\Slot_Placement;
use WBAM_Pro\Core\Sales_Blockers;
use WBAM_Pro\Modules\Packages\Package;

class Test_Own_Placement_Sales extends Pro_Test_Case {

	public function set_up(): void {
		parent::set_up();
		Settings_Helper::update( Slot_Placement::SETTING, array( 'top-sidebar' => array( 'name' => 'Top Sidebar', 'shape' => 'box' ) ) );
		$this->reregister();
		update_option( 'sidebars_widgets', array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array() ) );
	}

	public function tear_down(): void {
		Settings_Helper::delete( Slot_Placement::SETTING );
		$this->reregister();
		Sales_Blockers::reset();
		parent::tear_down();
	}

	private function reregister(): void {
		$engine = Placement_Engine::get_instance();
		$prop   = new \ReflectionProperty( $engine, 'placements' );
		$prop->setValue( $engine, array_filter( $prop->getValue( $engine ), static fn( $id ) => ! Slot_Placement::is_slot_id( $id ), ARRAY_FILTER_USE_KEY ) );
		$method = new \ReflectionMethod( $engine, 'register_placements' );
		$method->invoke( $engine );
		Placement_Format_Map::reset_cache();
	}

	private function top_package(): Package {
		$package = new Package(
			(object) array(
				'name'          => 'Top Sidebar only',
				'status'        => 'active',
				'pricing_model' => 'flat',
				'price'         => 0,
				'placements'    => array( 'slot_top-sidebar' ),
			)
		);
		$package->save();
		return $package;
	}

	public function test_an_unplaced_placement_cannot_be_bought_and_the_owner_is_told(): void {
		$this->assertArrayNotHasKey( 'slot_top-sidebar', wbam_pro_get_selectable_placements() );

		$package = $this->top_package();
		$this->assertNotSame( '', $package->unavailable_reason() );

		Sales_Blockers::reset();
		$rows = wp_list_pluck( Sales_Blockers::collect(), 'message', 'id' );
		$this->assertArrayHasKey( 'package-unsellable-' . $package->id, $rows );
		$this->assertStringContainsString( 'Top Sidebar', $rows[ 'package-unsellable-' . $package->id ], 'It names the placement to put in place.' );
	}

	public function test_a_wb_ad_widget_set_to_it_makes_it_sellable(): void {
		update_option( 'widget_wbam_bp_activity_ad', array( 2 => array( 'placement' => 'slot_top-sidebar' ), '_multiwidget' => 1 ) );
		update_option( 'sidebars_widgets', array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 'wbam_bp_activity_ad-2' ) ) );

		$selectable = wbam_pro_get_selectable_placements();
		$this->assertArrayHasKey( 'slot_top-sidebar', $selectable );
		$this->assertArrayNotHasKey( 'widget', $selectable, 'That widget rotates Top Sidebar, not Widget.' );
		$this->assertSame( '', $this->top_package()->unavailable_reason() );
	}

	public function test_the_placement_block_makes_it_sellable(): void {
		self::factory()->post->create(
			array(
				'post_type'    => 'wp_template',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:wb-ads/placement {"placementId":"slot_top-sidebar"} /-->',
			)
		);
		$this->assertArrayHasKey( 'slot_top-sidebar', wbam_pro_get_selectable_placements() );
	}

	public function test_an_active_package_keeps_it_from_being_removed(): void {
		$this->top_package();

		$this->assertSame( array( 'Package: Top Sidebar only' ), Slot_Placement::uses( array( 'slot_top-sidebar' ) )['slot_top-sidebar'] );
		$saved = \WBAM\Admin\Settings::get_instance()->sanitize_settings( array( Slot_Placement::SETTING => array() ) );
		$this->assertArrayHasKey( 'top-sidebar', $saved[ Slot_Placement::SETTING ] );
	}
}
