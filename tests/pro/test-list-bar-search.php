<?php
/**
 * The list bar's search (card 10578491753): each list searches under its own
 * prefixed query arg (never WordPress's `s`, which turns a page into a
 * search-results 404), a real search filters the rows in the query, and a
 * search with no hits shows the empty state with Clear. My Ads and Balance.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Advertisers\Advertiser_Shortcodes;

class Test_List_Bar_Search extends Pro_Test_Case {

	private object $advertiser;

	public function set_up(): void {
		parent::set_up();
		$user             = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );
		Advertiser_Manager::get_instance()->update_status( (int) $this->advertiser->id, 'active' );
		$this->advertiser = Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id );
		wp_set_current_user( $user );
	}

	public function tear_down(): void {
		unset( $_GET['tab'], $_GET['ads_search'], $_GET['history_search'], $_GET['s'] );
		parent::tear_down();
	}

	private function render_tab( string $method ): string {
		$shortcodes = new Advertiser_Shortcodes();
		$render     = new \ReflectionMethod( $shortcodes, $method );
		ob_start();
		$render->invoke( $shortcodes, $this->advertiser );
		return (string) ob_get_clean();
	}

	private function ad( string $title ): void {
		$id = (int) self::factory()->post->create(
			array(
				'post_type'   => 'wbam-ad',
				'post_status' => 'draft',
				'post_title'  => $title,
			)
		);
		update_post_meta( $id, '_wbam_advertiser_id', (string) $this->advertiser->id );
	}

	public function test_my_ads_search_filters_and_no_results_offers_clear(): void {
		$this->ad( 'Mail campaign A' );
		$this->ad( 'Mail campaign B' );
		$this->ad( 'Spring sale' );

		$_GET['ads_search'] = 'Mail';
		$html               = $this->render_tab( 'render_tab_ads' );
		$this->assertStringContainsString( 'name="ads_search"', $html );
		$this->assertStringNotContainsString( 'name="s"', $html, 'Never WordPress\'s own search var.' );
		$this->assertSame( 2, substr_count( $html, 'class="wbam-ad-row ' ) );
		$this->assertMatchesRegularExpression( '#<a class="wbam-btn wbam-btn-link" href="[^"]*">Clear</a>#', $html, 'Clear beside an active search.' );
		$this->assertStringNotContainsString( 'Spring sale', $html );

		$_GET['ads_search'] = 'zzzz';
		$html               = $this->render_tab( 'render_tab_ads' );
		$this->assertStringContainsString( 'No ads match &quot;zzzz&quot;', $html );
		$this->assertStringContainsString( 'Clear search and filters', $html );
	}

	public function test_balance_search_filters_and_no_results_offers_clear(): void {
		Credits_Bridge::topup( $this->advertiser->id, 10, 'Bank transfer WBAM-ALPHA' );
		Credits_Bridge::topup( $this->advertiser->id, 20, 'Bank transfer WBAM-BETA' );

		$_GET['history_search'] = 'ALPHA';
		$html                   = $this->render_tab( 'render_tab_wallet' );
		$this->assertStringContainsString( 'name="history_search"', $html );
		$this->assertStringNotContainsString( 'name="s"', $html );
		$this->assertStringContainsString( 'WBAM-ALPHA', $html );
		unset( $_GET['history_search'] );
		$this->assertStringNotContainsString( '>Clear</a>', $this->render_tab( 'render_tab_wallet' ), 'No Clear on the plain list.' );
		$_GET['history_search'] = 'ALPHA';
		$this->assertStringNotContainsString( 'WBAM-BETA', $html );

		$_GET['history_search'] = 'zzzz';
		$html                   = $this->render_tab( 'render_tab_wallet' );
		$this->assertStringContainsString( 'Nothing in your history matches &quot;zzzz&quot;', $html );
		$this->assertStringContainsString( 'Clear search and filters', $html );
	}
}
