<?php
/**
 * Advertise page (owner-approved proposal, 2026-12-06): sizes are listed
 * once per ad shape, package cards never print sizes, flat packages come
 * by price and pay-per-click packages sit in their own row, in "views".
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\Packages\Package_Manager;

class Test_Advertise_Page_Rebuild extends Pro_Test_Case {

	private function package( array $data ): void {
		Package_Manager::get_instance()->create(
			array_merge(
				array(
					'status'        => 'active',
					'duration_days' => 30,
				),
				$data
			)
		);
	}

	public function test_shapes_once_cards_by_price_and_a_click_row(): void {
		$this->package( array( 'name' => 'Zed big', 'pricing_model' => 'flat', 'price' => 300, 'impressions_limit' => 20000 ) );
		$this->package( array( 'name' => 'Alpha small', 'pricing_model' => 'flat', 'price' => 20, 'impressions_limit' => 1000 ) );
		$this->package( array( 'name' => 'Clicks', 'pricing_model' => 'cpc', 'price_per_unit' => 0.5, 'clicks_limit' => 500 ) );

		$html = do_shortcode( '[wbam_advertise]' );

		$this->assertStringContainsString( 'Where your ad can appear', $html );
		$this->assertStringContainsString( 'wbam-adv-shape--banner', $html );

		// Package cards: cheapest first, no size list inside any card, "views" not impressions.
		preg_match_all( '#<article class="wbam-adv-package">(.*?)</article>#s', $html, $cards );
		$this->assertNotEmpty( $cards[1] );
		foreach ( $cards[1] as $card ) {
			$this->assertDoesNotMatchRegularExpression( '/\d+×\d+/u', $card, 'No sizes in a package card.' );
			$this->assertStringNotContainsString( 'impressions', $card );
		}
		$this->assertLessThan( strpos( $html, 'Zed big' ), strpos( $html, 'Alpha small' ), 'Sorted by price.' );
		$this->assertStringContainsString( '1,000 views', $html );

		// Pay per click in its own row with its total.
		$this->assertStringContainsString( 'Pay per result', $html );
		$this->assertMatchesRegularExpression( '/a click, up to 500 clicks \(\S+250\.00\)/', $html );
		$this->assertLessThan( strpos( $html, 'Clicks</h3>' ), strpos( $html, 'Pay per result' ) );
	}
}
