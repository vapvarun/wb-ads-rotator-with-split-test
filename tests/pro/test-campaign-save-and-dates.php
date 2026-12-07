<?php
/**
 * Campaign save (matrix C1, C2): the admin form saves before any output so
 * its redirect works (it rendered a blank screen), and no door accepts an
 * end date before the start.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\Campaigns\Campaign_Manager;

class Test_Campaign_Save_And_Dates extends Pro_Test_Case {

	public function test_save_runs_on_admin_init_not_inside_the_page(): void {
		$admin = new \WBAM_Pro\Core\Pro_Admin();
		$this->assertNotFalse( has_action( 'admin_init', array( $admin, 'maybe_save_campaign_form' ) ), 'The campaign form is saved on admin_init, before the admin header prints.' );
	}

	public function test_end_before_start_is_refused_on_create_and_update(): void {
		$m    = Campaign_Manager::get_instance();
		$user = (int) self::factory()->user->create();
		$adv  = \WBAM_Pro\Modules\Advertisers\Advertiser_Manager::get_instance()->get_or_create( $user );
		$made = $m->create(
			array(
				'advertiser_id' => (int) $adv->id,
				'name'          => 'Backwards',
				'start_date'    => '2026-12-06',
				'end_date'      => '2026-12-01',
			)
		);
		$this->assertWPError( $made );
		$this->assertSame( 'campaign_end_before_start', $made->get_error_code() );

		$ok = $m->create(
			array(
				'advertiser_id' => (int) $adv->id,
				'name'          => 'Forwards',
				'start_date'    => '2026-12-01',
				'end_date'      => '2026-12-06',
			)
		);
		$this->assertNotWPError( $ok );
		$moved = $m->update( (int) $ok->id, array( 'end_date' => '2026-11-20' ) );
		$this->assertWPError( $moved );
		$this->assertSame( 'campaign_end_before_start', $moved->get_error_code() );
	}
}
