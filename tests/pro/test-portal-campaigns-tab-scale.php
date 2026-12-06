<?php
/**
 * The portal Campaigns tab at scale (house rule: every list works at 2000+
 * rows): it pages with a COUNT and prev/next, and reads the billing proof's
 * events for the whole page in one query, not one per campaign.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Settings_Helper;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Analytics\Inventory_Dashboard;

class Test_Portal_Campaigns_Tab_Scale extends Pro_Test_Case {

	private object $advertiser;

	public function set_up(): void {
		parent::set_up();
		$enabled              = Settings_Helper::get( 'enabled_modules', array() );
		$enabled['campaigns'] = true;
		Settings_Helper::update( 'enabled_modules', $enabled );

		$user             = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );

		global $wpdb;
		for ( $i = 1; $i <= 25; $i++ ) {
			$wpdb->insert(
				$wpdb->prefix . 'wbam_campaigns',
				array(
					'advertiser_id'  => $this->advertiser->id,
					'name'           => sprintf( 'Campaign %02d', $i ),
					'pricing_model'  => 'cpm',
					'price_per_unit' => 2,
					'impressions'    => 10,
					'status'         => 'paused',
					'created_at'     => gmdate( 'Y-m-d H:i:s', time() - ( 100 - $i ) * MINUTE_IN_SECONDS ),
				)
			);
			$wpdb->insert(
				$wpdb->prefix . 'wbam_analytics',
				array(
					'ad_id'       => 900000 + $i,
					'campaign_id' => (int) $wpdb->insert_id,
					'event_type'  => 'impression',
					'created_at'  => current_time( 'mysql', true ),
				)
			);
		}
	}

	public function tear_down(): void {
		unset( $_GET['campaigns_page'] );
		parent::tear_down();
	}

	private function render(): string {
		$advertiser = $this->advertiser;
		ob_start();
		include WBAM_PRO_PATH . 'templates/portal/tabs/campaigns.php';
		return (string) ob_get_clean();
	}

	public function test_the_tab_pages_and_reads_the_proof_once_per_page(): void {
		global $wpdb;
		$_GET['campaigns_page'] = '3';

		$reads = 0;
		$count = static function ( $query ) use ( &$reads, $wpdb ) {
			if ( false !== strpos( $query, "{$wpdb->prefix}wbam_analytics " ) && 0 === stripos( ltrim( $query ), '(' ) ) {
				++$reads;
			}
			return $query;
		};
		add_filter( 'query', $count );
		$html = $this->render();
		remove_filter( 'query', $count );

		$this->assertSame( 5, substr_count( $html, 'class="wbam-campaign-card"' ), 'Page 3 of 25 at 10 a page holds 5.' );
		$this->assertStringContainsString( '21-25 of 25', $html );
		$this->assertStringContainsString( 'campaigns_page=2', $html, 'Previous goes to page 2.' );
		$this->assertStringContainsString( 'Campaign 05', $html, 'Newest first: page 3 holds the oldest five.' );
		$this->assertSame( 1, $reads, 'One events read for the page, not one per campaign.' );
		$this->assertSame( 5, substr_count( $html, 'wbam-billing-proof__event--impression' ), 'Each card still lists its own event.' );
	}

	public function test_batched_ledgers_match_the_single_read(): void {
		global $wpdb;
		$ids  = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}wbam_campaigns WHERE advertiser_id = %d ORDER BY id LIMIT 3", $this->advertiser->id ) ) );
		$rows = array_map(
			static fn( $id ) => (object) array(
				'id'            => $id,
				'pricing_model' => 'cpm',
			),
			$ids
		);
		$batch = Inventory_Dashboard::get_campaign_ledgers( $rows, 50, 30 );
		foreach ( $ids as $id ) {
			$this->assertSame( Inventory_Dashboard::get_campaign_ledger( $id, 50, 30 ), $batch[ $id ] );
			$this->assertCount( 1, $batch[ $id ] );
		}
		$this->assertSame( array(), Inventory_Dashboard::get_campaign_ledgers( array( (object) array( 'id' => $ids[0], 'pricing_model' => 'flat' ) ) ), 'A flat campaign bills no events.' );
	}
}
