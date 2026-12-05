<?php
/**
 * Demo import places one WB ad widget (card 10512310345): five demo
 * creatives run only in the Widget placement, so without a widget they
 * never show. The widget is recorded, so Remove All Demo Data takes it out,
 * and an existing one is never duplicated.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

class Test_Demo_Ad_Widget extends Pro_Test_Case {

	private \WBAM_Demo_Data_Generator $gen;

	public function set_up(): void {
		parent::set_up();
		if ( ! defined( 'WBAM_DEMO_DATA_INCLUDED' ) ) {
			define( 'WBAM_DEMO_DATA_INCLUDED', true );
		}
		require_once WBAM_PRO_PATH . 'demo-data-setup.php';
		register_sidebar( array( 'id' => 'sidebar-1', 'name' => 'Main' ) );
		wp_set_sidebars_widgets( array( 'sidebar-1' => array() ) );
		delete_option( 'widget_wbam_ad_widget' );
		delete_option( \WBAM_Demo_Data_Generator::DEMO_IDS_OPTION );
		$this->gen = new \WBAM_Demo_Data_Generator( false );
	}

	public function tear_down(): void {
		unregister_sidebar( 'sidebar-1' );
		delete_option( \WBAM_Demo_Data_Generator::DEMO_IDS_OPTION );
		parent::tear_down();
	}

	private function place(): void {
		ob_start();
		( new \ReflectionMethod( $this->gen, 'place_ad_widget' ) )->invoke( $this->gen );
		ob_end_clean();
	}

	public function test_places_one_rotating_widget_and_removal_takes_it_out(): void {
		if ( wp_is_block_theme() ) {
			$this->markTestSkipped( 'Test theme is a block theme.' );
		}
		$this->place();
		$this->assertSame( 'placed', $this->gen->widget_status );
		$placed = preg_grep( '/^wbam_ad_widget-\d+$/', wp_get_sidebars_widgets()['sidebar-1'] );
		$this->assertCount( 1, $placed );
		$number = (int) substr( (string) reset( $placed ), strlen( 'wbam_ad_widget-' ) );
		$this->assertSame( 0, get_option( 'widget_wbam_ad_widget' )[ $number ]['ad_id'], 'Rotates the Widget placement.' );

		$again = new \WBAM_Demo_Data_Generator( false );
		ob_start();
		( new \ReflectionMethod( $again, 'place_ad_widget' ) )->invoke( $again );
		ob_end_clean();
		$this->assertSame( 'exists', $again->widget_status, 'Never a second widget.' );

		$this->gen->delete_tracked_demo_data();
		$this->assertSame( array(), preg_grep( '/^wbam_ad_widget-/', (array) wp_get_sidebars_widgets()['sidebar-1'] ) );
		$this->assertArrayNotHasKey( $number, (array) get_option( 'widget_wbam_ad_widget' ) );
	}
}
