<?php
/**
 * The "Sample ads switched off" banner follows the real state (matrix E3): a stale
 * stored count with no paid ad live shows nothing.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Pro_Plugin;

class Test_Samples_Retired_Banner_State extends Pro_Test_Case {

	private function now(): int {
		$m = new \ReflectionMethod( \WBAM_Pro\Core\Next_Step_Banner::class, 'samples_retired_now' );
		return (int) $m->invoke( null );
	}

	public function test_banner_needs_a_live_paid_ad_and_a_switched_off_sample(): void {
		update_option( Pro_Plugin::SAMPLES_RETIRED_OPTION, 3, false );
		$sample = self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish' ) );
		update_post_meta( $sample, '_wbam_sample_ad', 1 );
		update_post_meta( $sample, '_wbam_enabled', '0' );

		$this->assertSame( 0, $this->now(), 'Stale count, no paid ad: no banner.' );

		$paid = self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish' ) );
		update_post_meta( $paid, '_wbam_advertiser_id', 7 );
		update_post_meta( $paid, '_wbam_enabled', '1' );
		$this->assertSame( 1, $this->now(), 'Negative case: a live paid ad and one switched-off sample.' );
	}
}
