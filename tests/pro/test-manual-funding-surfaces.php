<?php
/**
 * A site that funds advertisers by hand: the owner can reach their requests on
 * a classifieds-only site, and the advertiser is told to request funds.
 *
 * @package WBAM\Tests\Pro
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Pro_Admin;
use WBAM_Pro\Core\Site_Mode;
use WBAM_Pro\Core\Template_Loader;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;

/**
 * @group pro
 */
class Test_Manual_Funding_Surfaces extends Pro_Test_Case {

	private function has_advertisers_menu( string $mode, string $method ): bool {
		global $submenu;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- test fixture.
		$submenu = array();
		Site_Mode::apply( $mode );
		update_option( 'wbam_credits_payment_method', $method );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		( new Pro_Admin() )->add_menu_items();
		return in_array( 'wbam-advertisers', array_column( $submenu['edit.php?post_type=wbam-ad'] ?? array(), 2 ), true );
	}

	public function test_a_classifieds_site_funded_by_hand_has_the_advertisers_screen(): void {
		$this->assertTrue( $this->has_advertisers_menu( Site_Mode::CLASSIFIEDS, 'manual' ), 'The funds request email and dashboard row link here.' );
		$this->assertFalse( $this->has_advertisers_menu( Site_Mode::CLASSIFIEDS, '' ) );
		$this->assertFalse( $this->has_advertisers_menu( Site_Mode::PUBLISHER, 'manual' ), 'Publisher site: no advertisers.' );
		$this->assertTrue( $this->has_advertisers_menu( Site_Mode::PAID, '' ) );
	}

	public function test_the_first_step_names_the_real_way_to_get_funds(): void {
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( self::factory()->user->create() );
		$advertiser->status = 'active';
		$overview   = static function () use ( $advertiser ) {
			return (string) Template_Loader::load_template( 'portal/tabs/overview', array( 'advertiser' => $advertiser ), true );
		};

		update_option( 'wbam_credits_payment_method', 'manual' );
		$html = $overview();
		$this->assertStringContainsString( 'Request funds from the site owner', $html );
		$this->assertStringNotContainsString( 'when your contract is agreed', $html );

		update_option( 'wbam_credits_payment_method', '' );
		$this->assertStringContainsString( 'when your contract is agreed', $overview() );
	}
}
