<?php
/**
 * Setup-wizard sample ads are a preview for the owner only (card 10578437010).
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Modules\Placements\Placement_Engine;
use WP_UnitTestCase;

class Test_Sample_Ads_Owner_Only extends WP_UnitTestCase {

	private function ad( bool $sample ): int {
		$id = self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish' ) );
		update_post_meta( $id, '_wbam_enabled', '1' );
		update_post_meta( $id, '_wbam_placements', array( 'header' ) );
		update_post_meta( $id, '_wbam_ad_type', 'rich_content' );
		update_post_meta( $id, '_wbam_ad_data', array( 'type' => 'rich_content', 'content' => 'x' ) );
		if ( $sample ) {
			update_post_meta( $id, '_wbam_sample_ad', true );
		}
		return $id;
	}

	public function test_visitors_never_get_wizard_samples_editors_do(): void {
		$sample = $this->ad( true );
		$own    = $this->ad( false );
		$engine = Placement_Engine::get_instance();

		wp_set_current_user( 0 );
		$this->assertContains( $own, $engine->get_ads_for_placement( 'header' ), "Negative case: the owner's own ad still serves." );

		// The sample alone in the placement: who gets it?
		update_post_meta( $own, '_wbam_enabled', '0' );
		wp_cache_flush();
		$this->assertNotContains( $sample, $engine->get_ads_for_placement( 'header' ), 'A guest does not see the sample.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertNotContains( $sample, $engine->get_ads_for_placement( 'header' ), 'Members do not either.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertContains( $sample, $engine->get_ads_for_placement( 'header' ), 'People who can edit ads preview it.' );
	}

	public function test_editors_see_the_sample_labelled_as_private(): void {
		$sample = $this->ad( true );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$html = Placement_Engine::get_instance()->render_ad( $sample, array( 'placement' => 'header', 'explicit' => true ) );
		$this->assertStringContainsString( 'Sample ad · visitors do not see this', $html );
	}
}
