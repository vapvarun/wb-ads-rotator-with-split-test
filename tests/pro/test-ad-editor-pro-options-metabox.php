<?php
/**
 * Card 10343765758, E5: with Pro loaded, its A/B testing + campaign
 * options render inside the "A/B test" side metabox (renamed from "Pro Options" in 3.2.0), registered
 * through the same wbam_ad_metabox_options action Pro has always used.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM\Admin\Admin;

class Test_Ad_Editor_Pro_Options_Metabox extends Pro_Test_Case {

	private function ad(): int {
		return (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish' ) );
	}

	public function test_pro_options_metabox_registers_when_pro_is_loaded(): void {
		global $post, $wp_meta_boxes;
		$wp_meta_boxes = array();
		$post          = get_post( $this->ad() );

		Admin::get_instance()->add_metaboxes();

		$this->assertArrayHasKey(
			'wbam-ad-pro-options',
			$wp_meta_boxes['wbam-ad']['side']['default'],
			'Pro always hooks wbam_ad_metabox_options, so the box must register.'
		);
	}

	public function test_pro_options_metabox_renders_the_ab_testing_content(): void {
		ob_start();
		Admin::get_instance()->render_pro_options_metabox( get_post( $this->ad() ) );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'not part of an A/B test', $html );
		$this->assertStringContainsString( '(the Original)', $html, 'One pair of words: Original and Variant.' );
		$this->assertStringContainsString( 'wbam_pro_nonce', $html, 'Pro\'s own nonce still renders inside the shared box.' );
	}

	/**
	 * Group D: the Campaign line links to the campaign (a wbam_campaigns
	 * row, not a post: the old get_post() lookup showed whatever post had
	 * that ID).
	 */
	public function test_campaign_line_links_to_the_campaign_screen(): void {
		$user     = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$campaign = \WBAM_Pro\Modules\Campaigns\Campaign_Manager::get_instance()->create(
			array(
				'advertiser_id' => (int) \WBAM_Pro\Modules\Advertisers\Advertiser_Manager::get_instance()->get_or_create( $user )->id,
				'name'          => 'Spring push',
				'pricing_model' => 'flat',
				'budget'        => 0,
				'status'        => 'draft',
			)
		);
		$this->assertNotWPError( $campaign );
		$campaign_id = (int) $campaign->id;
		$ad          = $this->ad();
		update_post_meta( $ad, '_wbam_campaign_id', $campaign_id );

		ob_start();
		Admin::get_instance()->render_pro_options_metabox( get_post( $ad ) );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'page=wbam-campaigns&#038;action=view&#038;campaign_id=' . $campaign_id, $html );
		$this->assertStringContainsString( '>Spring push</a>', $html );
	}
}
