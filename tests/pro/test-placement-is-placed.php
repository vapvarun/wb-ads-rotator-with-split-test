<?php
/**
 * One "is the Widget slot placed?" answer for the gate, the package list,
 * purchases, ad status and the owner's blockers (card 10578414989).
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Sales_Blockers;
use WBAM_Pro\Modules\Packages\Package;

class Test_Placement_Is_Placed extends Pro_Test_Case {

	public function set_up(): void {
		parent::set_up();
		update_option( 'sidebars_widgets', array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array() ) );
	}

	private function place_widget( string $base, array $instance ): void {
		update_option( 'widget_' . $base, array( 2 => $instance, '_multiwidget' => 1 ) );
		update_option( 'sidebars_widgets', array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( $base . '-2' ) ) );
	}

	private function widget_package(): Package {
		$package = new Package(
			(object) array(
				'name'          => 'Sidebar only',
				'status'        => 'active',
				'pricing_model' => 'flat',
				'price'         => 0,
				'placements'    => array( 'widget' ),
			)
		);
		$package->save();
		return $package;
	}

	public function test_nothing_placed_means_the_widget_package_cannot_be_bought(): void {
		$this->assertFalse( wbam_placement_is_placed( 'widget' ) );
		$this->assertArrayNotHasKey( 'widget', wbam_pro_get_selectable_placements() );

		$package = $this->widget_package();
		$this->assertNotSame( '', $package->unavailable_reason() );
		$this->assertIsString( $package->can_purchase( 1 ), 'submit_ad() refuses it through can_purchase().' );

		Sales_Blockers::reset();
		$this->assertContains( 'package-unsellable-' . $package->id, wp_list_pluck( Sales_Blockers::collect(), 'id' ), 'The owner is told.' );
		Sales_Blockers::reset();
	}

	public function test_a_buddypress_widget_alone_places_the_slot(): void {
		$this->place_widget( 'wbam_bp_activity_ad', array( 'title' => '' ) );
		$this->assertTrue( wbam_placement_is_placed( 'widget' ), 'BP/bbPress widgets serve the Widget slot too.' );
		$this->assertArrayHasKey( 'widget', wbam_pro_get_selectable_placements() );
		$package = $this->widget_package();
		$this->assertSame( '', $package->unavailable_reason() );
		$this->assertTrue( $package->can_purchase( 1 ) );
	}

	public function test_a_widget_showing_one_chosen_ad_does_not_place_the_slot(): void {
		$this->place_widget( 'wbam_ad_widget', array( 'ad_id' => 42 ) );
		$this->assertFalse( wbam_placement_is_placed( 'widget' ), 'It shows that ad, not the slot pool (negative case).' );
	}

	public function test_the_placement_block_in_a_template_places_the_slot(): void {
		self::factory()->post->create(
			array(
				'post_type'    => 'wp_template_part',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:wb-ads/placement {"placementId":"widget"} /-->',
			)
		);
		$this->assertTrue( wbam_placement_is_placed( 'widget' ), 'Block themes (TT5) place it with the block.' );
		$this->assertFalse( wbam_placement_is_placed( 'slot_other' ), 'Only the placement the block is set to.' );
	}

	public function test_a_widget_in_an_area_the_theme_does_not_show_places_nothing(): void {
		update_option( 'widget_wbam_ad_widget', array( 2 => array( 'title' => '' ), '_multiwidget' => 1 ) );
		update_option( 'sidebars_widgets', array( 'wp_inactive_widgets' => array(), 'old-theme-sidebar' => array( 'wbam_ad_widget-2' ) ) );
		$this->assertFalse( wbam_placement_is_placed( 'widget' ), 'A previous theme\'s area is not on the site.' );
	}
}
