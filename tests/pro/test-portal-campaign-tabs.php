<?php
/**
 * Portal Campaigns tabs: Ended counts and lists completed and expired
 * campaigns, the same as the admin list (card 10578412372 bounce).
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Campaigns\Campaign_Manager;

class Test_Portal_Campaign_Tabs extends Pro_Test_Case {

	private function render( $advertiser, string $status = '' ): string {
		$_GET = '' === $status ? array() : array( 'status' => $status );
		ob_start();
		include WBAM_PRO_PATH . 'templates/portal/tabs/campaigns.php';
		$_GET = array();
		return (string) ob_get_clean();
	}

	public function test_ended_tab_counts_and_lists_expired_campaigns_too(): void {
		$user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );
		$manager    = Campaign_Manager::get_instance();
		global $wpdb;
		foreach ( array( 'completed', 'expired', 'active' ) as $status ) {
			$c = $manager->create( array( 'advertiser_id' => $advertiser->id, 'name' => 'C ' . $status, 'pricing_model' => 'flat', 'budget' => 0, 'status' => 'draft' ) );
			$wpdb->update( $wpdb->prefix . 'wbam_campaigns', array( 'status' => $status ), array( 'id' => $c->id ) ); // phpcs:ignore
		}
		set_transient( 'wbam_pro_campaign_catch_up', 1, 300 ); // Keep the fixture as stored.
		wp_set_current_user( $user );

		$html = $this->render( $advertiser );
		$this->assertMatchesRegularExpression( '/Ended\s*<span class="count">2</', $html, 'Expired is Ended too.' );

		foreach ( array( 'ended', 'completed' ) as $status ) {
			$this->assertSame( 2, substr_count( $this->render( $advertiser, $status ), 'class="wbam-campaign-card' ), "?status={$status} lists both." );
		}
	}
}
