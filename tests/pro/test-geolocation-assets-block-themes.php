<?php
/**
 * Geolocation scripts are registered before any content renders.
 *
 * Regression guard for card 10578264052: block themes render the page
 * content (classified form, single map, browse radius filter) before
 * wp_enqueue_scripts, so wp_localize_script() ran on an unregistered handle,
 * dropped wbamGeo, and the map was an empty box ("wbamGeo is not defined").
 * Verified in the browser on Twenty Twenty-Five: wbamGeo defined, Leaflet
 * map with tiles on the seller form.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

class Test_Geolocation_Assets_Block_Themes extends Pro_Test_Case {

	public function test_geolocation_assets_register_on_init_not_wp_enqueue_scripts(): void {
		$manager  = \WBAM_Pro\Modules\Geolocation\Geolocation_Manager::get_instance();
		$callback = array( $manager, 'register_assets' );

		$this->assertNotFalse( has_action( 'init', $callback ), 'The handle must exist before content renders on a block theme.' );
		$this->assertFalse( has_action( 'wp_enqueue_scripts', $callback ), 'wp_enqueue_scripts runs after block-theme content.' );
	}
}
