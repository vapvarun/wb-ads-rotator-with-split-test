<?php
/**
 * Membership Plans admin (card 10578521932): an inactive plan stays in the
 * admin list (All / Active / Inactive views) so it can be edited and set
 * active again, members still only see active plans, and the row actions sit
 * under the plan name instead of under an empty "Actions" column.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\Memberships\Membership_Manager;

class Test_Membership_Plans_Admin_Views extends Pro_Test_Case {

	public function test_inactive_plans_stay_in_admin_and_out_of_member_lists(): void {
		$m      = Membership_Manager::get_instance();
		$live   = (int) $m->save_plan( array( 'name' => 'Live plan', 'price' => 5, 'billing_cycle' => 'monthly', 'status' => 'active' ) );
		$retire = (int) $m->save_plan( array( 'name' => 'Retired plan', 'price' => 9, 'billing_cycle' => 'monthly', 'status' => 'active' ) );
		$m->delete_plan( $retire );

		$ids = static fn( array $plans ) => array_map( 'intval', wp_list_pluck( $plans, 'id' ) );
		$this->assertContains( $live, $ids( $m->get_plans() ) );
		$this->assertNotContains( $retire, $ids( $m->get_plans() ), 'Members never see a retired plan.' );
		$this->assertContains( $retire, $ids( $m->get_plans( 'all' ) ), 'Admin still lists it.' );
		$this->assertSame( array( $retire ), array_values( array_intersect( array( $live, $retire ), $ids( $m->get_plans( 'inactive' ) ) ) ) );

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_GET['page'] = 'wbam-membership-plans';
		$admin        = new \WBAM_Pro\Core\Pro_Admin();
		$render       = new \ReflectionMethod( $admin, 'render_membership_plans_page' );
		ob_start();
		$render->invoke( $admin );
		$html = (string) ob_get_clean();
		unset( $_GET['page'] );

		$this->assertStringContainsString( 'Retired plan', $html );
		$this->assertMatchesRegularExpression( '#Inactive <span class="count">\(\d+\)</span>#', $html );
		$this->assertStringNotContainsString( '>Actions</th>', $html, 'No header over an empty column.' );
		$this->assertStringContainsString( '>Deactivate</a>', $html );
		$this->assertStringNotContainsString( '>Delete</a>', $html, 'The action deactivates; it says so.' );
	}
}
