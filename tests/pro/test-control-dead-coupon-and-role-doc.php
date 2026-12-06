<?php
/**
 * Card 10579127697 (J8 control): the dead discount-code (coupon) logic is
 * gone from Pricing_Calculator (it read a wbam_discounts table that was
 * never created and nothing called it), the classified upgrade price it
 * still serves is unchanged, and the role matrix names only capabilities
 * the code checks.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Pricing_Calculator;
use WBAM_Pro\Core\Settings_Helper;

/**
 * @group pro
 */
class Test_Control_Dead_Coupon_And_Role_Doc extends Pro_Test_Case {

	public function test_no_coupon_code_is_left(): void {
		foreach ( array( 'calculate_discount', 'validate_discount_code', 'get_discount_by_code', 'get_discount_description', 'get_campaign_quote', 'get_classified_quote', 'calculate_campaign_cost', 'calculate_classified_cost' ) as $method ) {
			$this->assertFalse( method_exists( Pricing_Calculator::class, $method ), "{$method} is gone." );
		}
		$source = (string) file_get_contents( WBAM_PRO_PATH . 'includes/Core/class-pricing-calculator.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertStringNotContainsString( 'discount_code', $source );
	}

	public function test_the_upgrade_price_it_still_serves_is_unchanged(): void {
		$calculator = new Pricing_Calculator();
		$this->assertEqualsWithDelta(
			Settings_Helper::classified_upgrade_price( 'urgent' ) + Settings_Helper::classified_upgrade_price( 'bump' ),
			$calculator->calculate_upgrades_cost( array( 'urgent', 'bump', 'unknown' ) ),
			0.001
		);
		$this->assertSame( 0, $calculator->calculate_upgrades_cost( array() ) );
	}

	public function test_role_matrix_names_only_checked_capabilities(): void {
		$doc = (string) file_get_contents( WBAM_PRO_PATH . 'audit/ROLE_MATRIX.md' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		// Old doc: "one custom capability (`manage_wbam_ads`)", checked nowhere in the code.
		// 3.2.0: the one custom capability is the moderation one the code checks (card 10579127697).
		$this->assertStringContainsString( '`' . \WBAM_Pro\Core\Installer::REVIEW_CAP . '`', $doc );
		$this->assertStringNotContainsString( '(or `manage_wbam_ads`)', $doc );
		$this->assertStringContainsString( '`manage_options`', $doc );
	}
}
