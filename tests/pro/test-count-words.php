<?php
/**
 * Delivery lines say "1 view, 1 click", never "1 views, 1 clicks" (QA, My ads
 * version row): every line builds its counts through wbam_pro_count_words().
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

class Test_Count_Words extends Pro_Test_Case {

	public function test_one_is_singular_and_more_is_plural(): void {
		$this->assertSame( '1 view', wbam_pro_count_words( 1, 'view' ) );
		$this->assertSame( '1 click', wbam_pro_count_words( 1, 'click' ) );
		$this->assertSame( '9,870 views', wbam_pro_count_words( 9870 ) );
		$this->assertSame( '0 clicks', wbam_pro_count_words( 0, 'click' ) );
	}

	public function test_no_delivery_template_hard_codes_a_plural_count(): void {
		$root = dirname( __DIR__, 3 ) . '/wb-ad-manager-pro/';
		foreach ( array( 'templates/portal/tabs/ads.php', 'templates/portal/campaign-statement.php', 'templates/portal/tabs/campaigns.php', 'templates/portal/ad-form.php' ) as $file ) {
			$this->assertDoesNotMatchRegularExpression( "/__\\(\\s*'[^']*%(\\d\\\$)?s (views|clicks)/", (string) file_get_contents( $root . $file ), $file );
		}
	}
}
