<?php
/**
 * A running A/B test whose variant cannot serve never blanks the original.
 *
 * Regression guard for card 10578383871: a visitor whose cookie picked a
 * disabled (or campaign-paused) variant got an empty slot for 30 days, in
 * the original's header/footer slots and its explicit [wbam_ad id], while
 * the test still read "running".
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Sales_Blockers;
use WBAM_Pro\Modules\ABTesting\AB_Test;
use WBAM_Pro\Modules\ABTesting\AB_Test_Admin;
use WBAM_Pro\Modules\ABTesting\AB_Test_Engine;
use WBAM_Pro\Modules\ABTesting\AB_Test_Manager;

class Test_AB_Dead_Variant extends Pro_Test_Case {

	private function ad( string $title, string $enabled ): int {
		$id = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish', 'post_title' => $title ) );
		update_post_meta( $id, '_wbam_enabled', $enabled );
		update_post_meta( $id, '_wbam_ad_data', array( 'type' => 'code', 'code' => '<span>' . $title . '</span>' ) );
		return $id;
	}

	private function running_test( int $original, int $variant ): AB_Test {
		$test = new AB_Test(
			array(
				'name'           => 'Dead variant guard',
				'status'         => 'running',
				'original_ad_id' => $original,
				'variant_ad_ids' => array( $variant ),
				'traffic_split'  => 50,
			)
		);
		$test->save();
		return $test;
	}

	public function test_visitor_on_a_dead_variant_sees_the_original(): void {
		$original = $this->ad( 'Original creative', '1' );
		$variant  = $this->ad( 'Dead variant', '0' );
		$test     = $this->running_test( $original, $variant );

		$_COOKIE[ 'wbam_ab_' . $test->id ] = (string) $variant;
		$out                                = AB_Test_Engine::get_instance()->maybe_swap_ad( '<div>Original creative</div>', $original, 'header' );
		unset( $_COOKIE[ 'wbam_ab_' . $test->id ] );

		$this->assertStringContainsString( 'Original creative', $out, 'A paid slot must never go blank because the variant cannot serve.' );
	}

	public function test_owner_is_told_the_test_is_not_testing(): void {
		$original = $this->ad( 'Original two', '1' );
		$variant  = $this->ad( 'Dead two', '0' );
		$test     = $this->running_test( $original, $variant );

		$this->assertArrayHasKey( $variant, AB_Test_Manager::get_instance()->dead_variants( AB_Test_Manager::get_instance()->get_test( $test->id ) ) );

		$rows = AB_Test_Admin::get_instance()->sales_blocker_rows( array() );
		$this->assertContains( 'ab-dead-variant-' . $test->id, wp_list_pluck( $rows, 'id' ) );
	}

	public function test_live_variant_is_not_flagged(): void {
		$test = $this->running_test( $this->ad( 'Original three', '1' ), $this->ad( 'Live three', '1' ) );
		$this->assertSame( array(), AB_Test_Manager::get_instance()->dead_variants( AB_Test_Manager::get_instance()->get_test( $test->id ) ), 'Negative case.' );
	}
}
