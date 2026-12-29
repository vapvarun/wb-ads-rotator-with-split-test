<?php
/**
 * One click on a placed link counts once: a short address by its redirect, a
 * direct address by the page script. And the links list filters by category.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Modules\Links\Link_Manager;
use WBAM\Modules\Links\Links_Module;

class Test_Short_Link_Counts_Once extends \WP_Ajax_UnitTestCase {

	private function make_link( array $data ): int {
		return (int) Link_Manager::get_instance()->create( $data + array( 'destination_url' => 'https://example.com/dest', 'status' => 'active' ) );
	}

	private function clicks_after_the_script_reports( int $id ): int {
		$_POST = array(
			'nonce'   => wp_create_nonce( 'wbam_track_click' ),
			'link_id' => $id,
		);
		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 Chrome/120';
		add_action( 'wp_ajax_wbam_track_link_click', array( Links_Module::get_instance(), 'ajax_track_click' ) );
		try {
			$this->_handleAjax( 'wbam_track_link_click' );
		} catch ( \WPAjaxDieContinueException $e ) {
			$this->assertTrue( json_decode( $this->_last_response )->success );
		}
		$_POST = array();
		return (int) Link_Manager::get_instance()->get( $id )->click_count;
	}

	public function test_the_script_leaves_short_addresses_to_the_redirect(): void {
		$short = $this->make_link( array( 'name' => 'Short', 'cloaking_enabled' => 1 ) );
		$this->assertSame( 0, $this->clicks_after_the_script_reports( $short ) );
	}

	public function test_the_script_counts_a_direct_address(): void {
		$direct = $this->make_link( array( 'name' => 'Direct', 'cloaking_enabled' => 0 ) );
		$this->assertSame( 1, $this->clicks_after_the_script_reports( $direct ) );
	}

	public function test_the_links_list_takes_a_category_slug_or_id(): void {
		$manager = Link_Manager::get_instance();
		$tents   = (int) $manager->create_category( array( 'name' => 'Tents' ) );
		$this->make_link( array( 'name' => 'Big tent', 'category_id' => $tents ) );
		$this->make_link( array( 'name' => 'Gas stove' ) );

		foreach ( array( 'tents', (string) $tents ) as $category ) {
			$html = do_shortcode( '[wbam_links category="' . $category . '"]' );
			$this->assertStringContainsString( 'Big tent', $html );
			$this->assertStringNotContainsString( 'Gas stove', $html );
		}
		$this->assertSame( '', do_shortcode( '[wbam_links category="boats"]' ) );
		$this->assertStringContainsString( 'Gas stove', do_shortcode( '[wbam_links]' ) );
	}
}
