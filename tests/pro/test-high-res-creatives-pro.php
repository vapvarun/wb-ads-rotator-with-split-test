<?php
/**
 * The portal's size check (ad form, REST and submit_ad all go through
 * Ad_Submission_Manager::validate_creative_fit()) takes a 2x or 3x export of
 * an accepted size, and still refuses 1.5x and a wrong shape.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;

/**
 * @group pro
 */
class Test_High_Res_Creatives_Pro extends Pro_Test_Case {

	private string $slug = '';

	public function set_up(): void {
		parent::set_up();
		// A placement that takes 728x90 only.
		$this->slug = (string) array_key_first( (array) wbam_pro_get_selectable_placements() );
		add_filter( 'wbam_get_placements', array( $this, 'leaderboard_only' ), 999 );
	}

	public function tear_down(): void {
		remove_filter( 'wbam_get_placements', array( $this, 'leaderboard_only' ), 999 );
		\WBAM\Core\Placement_Format_Map::reset_cache();
		parent::tear_down();
	}

	public function leaderboard_only( $placements ) {
		$placements                                    = (array) $placements;
		$placements[ $this->slug ]['accepted_formats'] = array( 'leaderboard' );
		$placements[ $this->slug ]['name']             = $placements[ $this->slug ]['name'] ?? 'Header';
		return $placements;
	}

	private function fit( int $w, int $h ) {
		$method = new \ReflectionMethod( Ad_Submission_Manager::class, 'validate_creative_fit' );
		return $method->invoke(
			Ad_Submission_Manager::get_instance(),
			array(
				'ad_type'    => 'image',
				'placements' => array( $this->slug ),
				'ad_width'   => $w,
				'ad_height'  => $h,
			)
		);
	}

	public function test_2x_and_3x_of_an_accepted_size_are_accepted(): void {
		$this->assertNotEmpty( $this->slug, 'A placement to check against.' );
		$this->assertTrue( $this->fit( 728, 90 ) );
		$this->assertTrue( $this->fit( 1456, 180 ), '2x is accepted.' );
		$this->assertTrue( $this->fit( 2184, 270 ), '3x is accepted.' );
	}

	public function test_1_5x_and_a_wrong_shape_are_refused(): void {
		$this->assertWPError( $this->fit( 1092, 135 ), '1.5x is not a sharp-screen export.' );
		$this->assertWPError( $this->fit( 1456, 90 ), 'Wrong aspect ratio.' );
		$this->assertWPError( $this->fit( 600, 500 ), '2x of a size this placement does not take.' );
	}
}
