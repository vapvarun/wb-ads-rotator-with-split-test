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

	public function test_list_shows_a_short_line_and_a_full_width_row_notice(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'wbam-ad_page_wbam-ab-testing' );
		$variant = $this->ad( 'Dead four', '0' );
		$test    = AB_Test_Manager::get_instance()->get_test( $this->running_test( $this->ad( 'Original four', '1' ), $variant )->id );

		$table = new \WBAM_Pro\Admin\AB_Tests_List_Table();
		$table->prepare_items();
		$status = $table->column_status( $test );
		$this->assertStringContainsString( "1 variant can't serve", html_entity_decode( $status, ENT_QUOTES ) );
		$this->assertStringNotContainsString( 'cannot serve', $status, 'The full sentence leaves the narrow status column (card 10578521932).' );

		ob_start();
		$table->single_row( $test );
		$html = (string) ob_get_clean();
		$this->assertMatchesRegularExpression( '#<tr class="wbam-row-notice-row"><td colspan="\d+"><p class="wbam-row-notice wbam-row-notice--warning">#', $html );
		$this->assertStringContainsString( 'Variant &quot;Dead four&quot; cannot serve', $html );
		$this->assertStringContainsString( 'Edit the variant', $html );
		$this->assertStringContainsString( '<tr class="wbam-row-notice-spacer" hidden></tr>', $html, 'Keeps the odd/even stripes per test.' );

		// Negative case: a test whose variants all serve gets neither.
		$live = AB_Test_Manager::get_instance()->get_test( $this->running_test( $this->ad( 'Original five', '1' ), $this->ad( 'Live five', '1' ) )->id );
		$this->assertStringNotContainsString( "can't serve", html_entity_decode( $table->column_status( $live ), ENT_QUOTES ) );
		ob_start();
		$table->single_row( $live );
		$this->assertStringNotContainsString( 'wbam-row-notice-row', (string) ob_get_clean() );
		set_current_screen( 'front' );
	}
}
