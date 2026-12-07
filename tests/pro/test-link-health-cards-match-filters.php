<?php
/**
 * Link Health (card 10578521932, group H): the Redirects card said 3 while
 * the Redirect filter said 1, because the card counted redirecting links
 * that are also broken (those sit under Broken). The Broken card likewise
 * counted Blocked rows. Each card now shows its filter's own count, and
 * get_statistics() counts only working redirects.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\Links\Link_Health_Checker;
use WBAM_Pro\Modules\Links\Links_Pro_Module;

class Test_Link_Health_Cards_Match_Filters extends Pro_Test_Case {

	public function set_up(): void {
		parent::set_up();
		global $wpdb;
		$table = $wpdb->prefix . 'wbam_link_health';
		$wpdb->query( "DELETE FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = array(
			array( 1, 1, '' ),                           // Redirect that ends broken: Broken.
			array( 1, 1, '' ),                           // Another: Broken.
			array( 1, 0, '' ),                           // Working redirect: Redirect.
			array( 0, 1, 'Blocked: internal address' ),  // Blocked.
			array( 0, 0, '' ),                           // OK.
		);
		foreach ( $rows as $i => $row ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$table,
				array(
					'url'           => 'https://example.com/r' . $i,
					'url_hash'      => md5( 'r' . $i ),
					'is_redirect'   => $row[0],
					'is_broken'     => $row[1],
					'error_message' => $row[2],
				)
			);
		}
		wp_cache_delete( 'health_stats', 'wbam_pro_link_health' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		wp_cache_delete( 'health_stats', 'wbam_pro_link_health' );
		parent::tear_down();
	}

	public function test_statistics_count_only_working_redirects(): void {
		$checker = Link_Health_Checker::get_instance();
		$this->assertSame( 1, $checker->get_view_counts()['redirect'] );
		$this->assertSame( $checker->get_view_counts()['redirect'], $checker->get_statistics()['redirect_count'] );
	}

	public function test_page_cards_show_the_filter_counts(): void {
		ob_start();
		Links_Pro_Module::get_instance()->render_health_page();
		$html = (string) ob_get_clean();

		// The shared admin stat card (card 10578521932).
		$this->assertMatchesRegularExpression( '#Redirects</span>\s*<span class="wbam-stat-card__value">1</span>#', $html, 'Redirects card = Redirect filter (1).' );
		$this->assertMatchesRegularExpression( '#Broken links</span>\s*<span class="wbam-stat-card__value">2</span>#', $html, 'Broken card = Broken filter (2, Blocked not included).' );
		$this->assertStringNotContainsString( 'wbam-stat-box', $html, 'No second stat-card system.' );
		$this->assertStringContainsString( 'Redirect <span class="count">(1)</span>', $html );
		$this->assertStringContainsString( 'Broken <span class="count">(2)</span>', $html );
	}
}
