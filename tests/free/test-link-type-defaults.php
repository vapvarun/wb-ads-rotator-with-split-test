<?php
/**
 * New link rel / target defaults follow the link type (card 10578521932,
 * group H). Every link used to start nofollow + sponsored + new tab, which
 * is wrong for a link to your own site. Internal links now start followed,
 * not sponsored, same tab; every other type keeps nofollow, sponsored and a
 * new tab. Explicit values still win (the form posts every box).
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Modules\Links\Link;
use WBAM\Modules\Links\Link_Manager;

class Test_Link_Type_Defaults extends \WP_UnitTestCase {

	private function create( array $data ): Link {
		$id = Link_Manager::get_instance()->create(
			$data + array(
				'name'            => 'Type default ' . wp_generate_password( 6, false ),
				'destination_url' => 'https://example.com/',
			)
		);
		$this->assertIsInt( $id );
		return Link_Manager::get_instance()->get( $id );
	}

	public function test_internal_link_starts_followed_not_sponsored_same_tab(): void {
		$link = $this->create( array( 'link_type' => 'internal' ) );

		$this->assertFalse( $link->nofollow );
		$this->assertFalse( $link->sponsored );
		$this->assertFalse( $link->new_tab );
		$this->assertSame( '_self', $link->get_attributes()['target'] );
	}

	public function test_affiliate_and_unset_type_keep_nofollow_sponsored_new_tab(): void {
		foreach ( array( array( 'link_type' => 'affiliate' ), array( 'link_type' => 'sponsored_post' ), array() ) as $data ) {
			$link = $this->create( $data );
			$this->assertTrue( $link->nofollow );
			$this->assertTrue( $link->sponsored );
			$this->assertTrue( $link->new_tab );
		}
	}

	public function test_explicit_flags_win_over_the_type_default(): void {
		$link = $this->create(
			array(
				'link_type' => 'internal',
				'nofollow'  => 1,
				'new_tab'   => 1,
			)
		);
		$this->assertTrue( $link->nofollow );
		$this->assertFalse( $link->sponsored );
		$this->assertTrue( $link->new_tab );
	}

	public function test_add_form_starts_from_the_same_defaults(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_GET['action'] = 'add';
		$method         = new \ReflectionMethod( \WBAM\Modules\Links\Links_Admin::class, 'render_edit_form' );
		ob_start();
		$method->invoke( new \WBAM\Modules\Links\Links_Admin() );
		$html = (string) ob_get_clean();
		unset( $_GET['action'] );

		$this->assertStringContainsString( 'data-flag-defaults=', $html );
		$this->assertStringContainsString( esc_attr( (string) wp_json_encode( Link::default_flags( 'internal' ) ) ), $html );
	}
}
