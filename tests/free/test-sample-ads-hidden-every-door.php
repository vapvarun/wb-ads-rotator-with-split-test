<?php
/**
 * Setup-wizard sample ads are a preview for people who can edit ads
 * (card 10578437010): visitors and members never receive one through any
 * door, not only automatic placements. The Ad block, [wbam_ad], [wbam_ads]
 * and widgets all render through Placement_Engine::render_ad().
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Modules\Placements\Placement_Engine;

class Test_Sample_Ads_Hidden_Every_Door extends \WP_UnitTestCase {

	private int $sample;

	public function set_up(): void {
		parent::set_up();
		$this->sample = (int) self::factory()->post->create(
			array(
				'post_type'   => 'wbam-ad',
				'post_status' => 'publish',
				'post_title'  => 'Sample ad probe',
			)
		);
		wbam_update_ad_data(
			$this->sample,
			array(
				'type'    => 'rich_content',
				'content' => '<p>Sample ad - replace me</p>',
			)
		);
		update_post_meta( $this->sample, '_wbam_enabled', '1' );
		update_post_meta( $this->sample, '_wbam_sample_ad', true );
	}

	public function test_guest_gets_nothing_from_any_door(): void {
		wp_set_current_user( 0 );
		$engine = Placement_Engine::get_instance();

		$this->assertSame( '', $engine->render_ad( $this->sample, array( 'explicit' => true ) ), 'Block / widget path.' );
		$this->assertStringNotContainsString( 'replace me', do_shortcode( '[wbam_ad id="' . $this->sample . '"]' ) );
		$this->assertStringNotContainsString( 'replace me', do_shortcode( '[wbam_ads ids="' . $this->sample . '"]' ) );

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( '', $engine->render_ad( $this->sample, array( 'explicit' => true ) ), 'Members never see one either.' );
	}

	public function test_editor_sees_it_labelled(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$html = Placement_Engine::get_instance()->render_ad( $this->sample, array( 'explicit' => true ) );
		$this->assertStringContainsString( 'replace me', $html );
		$this->assertStringContainsString( 'visitors do not see this', $html );
	}
}
