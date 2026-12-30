<?php
/**
 * The Short Links screen prints its status tabs above the list.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Modules\Links\Links_Admin;
use WP_UnitTestCase;

class Test_Short_Links_Status_Tabs extends WP_UnitTestCase {

	public function tear_down(): void {
		unset( $_GET['status'] );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	public function test_the_list_offers_active_inactive_and_expired(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'wbam-ad_page_wbam-links' );
		$_GET['status'] = 'inactive';

		$render = new \ReflectionMethod( Links_Admin::class, 'render_links_list' );
		ob_start();
		$render->invoke( ( new \ReflectionClass( Links_Admin::class ) )->newInstanceWithoutConstructor() );
		$html = (string) ob_get_clean();

		foreach ( array( 'active', 'inactive', 'expired' ) as $status ) {
			$this->assertStringContainsString( 'page=wbam-links&#038;status=' . $status, $html );
		}
		$this->assertMatchesRegularExpression( '/status=inactive" class="current"/', $html );
	}

	public function test_a_link_past_its_date_is_under_expired_only(): void {
		$links = \WBAM\Modules\Links\Link_Manager::get_instance();
		foreach ( array( 'Open' => null, 'Later' => '+1 day', 'Past' => '-1 day' ) as $name => $when ) {
			$links->create(
				array(
					'name'            => $name,
					'destination_url' => 'https://example.com/' . $name,
					'expires_at'      => $when ? gmdate( 'Y-m-d H:i:s', strtotime( $when ) ) : null,
				)
			);
		}
		foreach ( array( 'active' => array( 'Later', 'Open' ), 'expired' => array( 'Past' ) ) as $status => $names ) {
			$found = wp_list_pluck( $links->get_links( array( 'status' => $status ) ), 'name' );
			sort( $found );
			$this->assertSame( $names, $found, $status );
			$this->assertSame( count( $names ), $links->count_links( array( 'status' => $status ) ), $status );
		}
	}
}
