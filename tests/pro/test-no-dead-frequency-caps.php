<?php
/**
 * Only the per-ad daily cap exists, and its help text says only that.
 *
 * Pro read advertiser and campaign "session" caps (session_cap columns,
 * per_advertiser_session_cap) that no screen or REST route could set, and
 * the per-ad tooltip promised they paired with it. No new setting was
 * approved, so the dead read path is gone; the stored columns stay.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM\Admin\Field_Tooltips;

/**
 * @group pro
 */
class Test_No_Dead_Frequency_Caps extends Pro_Test_Case {

	public function test_no_advertiser_or_campaign_cap_hooks_the_display_decision(): void {
		$this->assertFalse( class_exists( '\\WBAM_Pro\\Modules\\Targeting\\Frequency_Cap_Pro', false ) );
		global $wp_filter;
		$callbacks = isset( $wp_filter['wbam_should_display_ad'] ) ? $wp_filter['wbam_should_display_ad']->callbacks : array();
		foreach ( $callbacks as $priority => $hooked ) {
			foreach ( $hooked as $cb ) {
				$this->assertStringNotContainsString( 'Frequency_Cap', is_array( $cb['function'] ) && is_string( $cb['function'][0] ) ? $cb['function'][0] : '' );
			}
		}
	}

	public function test_per_ad_cap_help_says_per_day_and_promises_nothing_from_pro(): void {
		$tip = Field_Tooltips::copy()['session_limit'];
		$this->assertStringContainsString( 'per day', $tip );
		$this->assertStringContainsString( 'midnight', $tip );
		$this->assertStringNotContainsString( 'Pro', $tip );
		$this->assertStringNotContainsString( 'session', strtolower( $tip ) );
	}
}
