<?php
/**
 * Group D (card 10578521932): an AdSense ad takes its size from the Sizing
 * box, and an ad saved before 3.2.0 (size kept on the ad itself) keeps the
 * size it had: same markup before it is saved again, and the same size
 * after, because the Sizing box reads that size and the next save stores it.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Admin\Admin;
use WBAM\Modules\AdTypes\AdSense_Ad;
use WP_UnitTestCase;

class Test_AdSense_Size_From_Sizing_Box extends WP_UnitTestCase {

	private function legacy_ad( array $data ): int {
		$ad_id = self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish' ) );
		update_post_meta( $ad_id, '_wbam_ad_type', 'adsense' );
		update_post_meta(
			$ad_id,
			'_wbam_ad_data',
			array_merge(
				array(
					'type'         => 'adsense',
					'slot_id'      => '1234567890',
					'publisher_id' => 'ca-pub-1234567890123456',
					'ad_layout'    => '',
				),
				$data
			)
		);
		// The installer backfill gives every ad a Sizing value; an AdSense
		// ad's old one was never read when it rendered.
		update_post_meta( $ad_id, '_wbam_is_responsive', '0' );
		update_post_meta( $ad_id, '_wbam_ad_format', 'leaderboard' );
		return $ad_id;
	}

	private function ins( int $ad_id ): string {
		$html = ( new AdSense_Ad() )->render( $ad_id );
		$this->assertSame( 1, preg_match( '/<ins[^>]*>/', $html, $m ), 'The unit renders.' );
		return $m[0];
	}

	/**
	 * What one Update from the 3.2.0 editor stores: the Sizing box as the
	 * editor shows it (legacy_sizing()), and the AdSense fields it posts.
	 */
	private function save_from_editor( int $ad_id, array $posted ): void {
		$data   = get_post_meta( $ad_id, '_wbam_ad_data', true );
		$sizing = AdSense_Ad::legacy_sizing( $data );
		$this->assertNotNull( $sizing, 'The editor reads the old size into the Sizing box.' );
		update_post_meta( $ad_id, '_wbam_is_responsive', $sizing['responsive'] ? '1' : '0' );
		update_post_meta( $ad_id, '_wbam_ad_format', $sizing['format'] );
		update_post_meta( $ad_id, '_wbam_ad_width', $sizing['width'] );
		update_post_meta( $ad_id, '_wbam_ad_height', $sizing['height'] );

		$saved = ( new AdSense_Ad() )->save( $ad_id, array_merge( $data, $posted ) );
		// The editor merges what the type saves into the stored data.
		wbam_update_ad_data( $ad_id, $saved );
	}

	public function test_a_fixed_size_ad_keeps_its_size_before_and_after_saving(): void {
		$ad_id = $this->legacy_ad(
			array(
				'ad_format'    => 'fixed',
				'responsive'   => false,
				'fixed_width'  => 300,
				'fixed_height' => 250,
			)
		);

		$before = $this->ins( $ad_id );
		$this->assertStringContainsString( 'width:300px;height:250px;', $before, 'Same size after the update, before any save.' );
		$this->assertStringContainsString( 'data-ad-format="fixed"', $before, 'Same markup until the ad is saved again.' );

		// The 3.2.0 form posts no Fixed Size fields and no "fixed" format.
		$this->save_from_editor(
			$ad_id,
			array(
				'ad_format'  => 'auto',
				'responsive' => '1',
			)
		);

		$after = $this->ins( $ad_id );
		$this->assertStringContainsString( 'width:300px;height:250px;', $after, 'Saved again: same size, now from the Sizing box.' );
		$this->assertStringNotContainsString( 'data-ad-format', $after, 'A fixed-size unit carries no data-ad-format.' );
		$this->assertSame( 'medium-rectangle', get_post_meta( $ad_id, '_wbam_ad_format', true ) );

		// From now on the Sizing box decides, although the old fields stay in the data.
		$this->assertNull( AdSense_Ad::legacy_sizing( get_post_meta( $ad_id, '_wbam_ad_data', true ) ) );
		update_post_meta( $ad_id, '_wbam_ad_format', 'leaderboard' );
		$this->assertStringContainsString( 'width:728px;height:90px;', $this->ins( $ad_id ) );
	}

	public function test_an_auto_ad_stays_responsive_although_its_old_sizing_said_leaderboard(): void {
		$ad_id = $this->legacy_ad(
			array(
				'ad_format'    => 'auto',
				'responsive'   => true,
				'fixed_width'  => 0,
				'fixed_height' => 0,
			)
		);

		$before = $this->ins( $ad_id );
		$this->assertStringContainsString( 'data-ad-format="auto"', $before );

		$this->save_from_editor(
			$ad_id,
			array(
				'ad_format'  => 'auto',
				'responsive' => '1',
			)
		);

		$after = $this->ins( $ad_id );
		$this->assertSame( $before, $after, 'Saved again: the same unit, not a 728x90 one.' );
		$this->assertSame( 'responsive', get_post_meta( $ad_id, '_wbam_ad_format', true ) );
	}

	public function test_an_in_article_ad_keeps_its_fluid_markup(): void {
		$ad_id = $this->legacy_ad(
			array(
				'ad_format'    => 'in-article',
				'responsive'   => true,
				'fixed_width'  => 0,
				'fixed_height' => 0,
			)
		);
		$before = $this->ins( $ad_id );

		$this->save_from_editor( $ad_id, array( 'ad_format' => 'in-article' ) );

		$this->assertSame( $before, $this->ins( $ad_id ) );
	}

	public function test_the_sizing_box_shows_the_old_fixed_size(): void {
		$ad_id = $this->legacy_ad(
			array(
				'ad_format'    => 'fixed',
				'responsive'   => false,
				'fixed_width'  => 333,
				'fixed_height' => 111,
			)
		);

		ob_start();
		Admin::get_instance()->render_sizing_metabox( get_post( $ad_id ) );
		$html = ob_get_clean();

		$this->assertMatchesRegularExpression( '/<option value="custom"\s+selected/', $html, 'An odd size shows as Custom.' );
		$this->assertStringContainsString( 'name="wbam_ad_width" min="0" step="1" value="333"', $html );
		$this->assertStringContainsString( 'name="wbam_ad_height" min="0" step="1" value="111"', $html );
		$this->assertStringContainsString( 'Update the ad to keep it here.', $html );
	}

	public function test_a_new_ad_takes_a_fixed_size_from_the_sizing_box(): void {
		$ad_id = self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish' ) );
		$saved = ( new AdSense_Ad() )->save(
			$ad_id,
			array(
				'slot_id'      => '1234567890',
				'publisher_id' => 'ca-pub-1234567890123456',
				'ad_format'    => 'auto',
				'responsive'   => '1',
			)
		);
		$this->assertArrayNotHasKey( 'fixed_width', $saved, 'Size lives in one place now.' );
		update_post_meta( $ad_id, '_wbam_ad_data', array_merge( array( 'type' => 'adsense' ), $saved ) );
		update_post_meta( $ad_id, '_wbam_ad_format', 'leaderboard' );

		$this->assertStringContainsString( 'width:728px;height:90px;', $this->ins( $ad_id ) );

		update_post_meta( $ad_id, '_wbam_ad_format', 'responsive' );
		$this->assertStringContainsString( 'data-ad-format="auto"', $this->ins( $ad_id ) );
	}

	public function test_wording_uses_ad_unit_id(): void {
		$ad = new AdSense_Ad();
		ob_start();
		$ad->render_metabox( 0, array() );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'AdSense ad unit ID', $html );
		$this->assertStringNotContainsString( 'Slot', $html );
		$this->assertStringNotContainsString( 'wbam_data[fixed_width]', $html, 'No second place to set the size.' );
		$this->assertStringNotContainsString( 'Slot', $ad->missing_setting( array() ) );
	}
}
