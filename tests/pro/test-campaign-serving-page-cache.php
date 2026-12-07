<?php
/**
 * Page-cache support (card 10579127365), Pro side: a campaign going live or
 * pausing changes what its ad serves even when the ad's own switch does not
 * move, and its start and end dates pass with no write, so each gets an
 * event.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM\Core\Ad_Serving;
use WBAM_Pro\Modules\Campaigns\Campaign_Manager;

class Test_Campaign_Serving_Page_Cache extends Pro_Test_Case {

	public function test_resuming_a_campaign_announces_its_ad_and_schedules_its_dates(): void {
		global $wpdb;

		$ad_id = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish' ) );
		update_post_meta( $ad_id, '_wbam_enabled', '1' );

		$wpdb->insert(
			$wpdb->prefix . 'wbam_advertisers',
			array(
				'user_id' => (int) self::factory()->user->create(),
				'status'  => 'active',
			)
		);
		$advertiser_id = (int) $wpdb->insert_id;

		$start = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );
		$end   = gmdate( 'Y-m-d H:i:s', time() + WEEK_IN_SECONDS );
		$wpdb->insert(
			$wpdb->prefix . 'wbam_campaigns',
			array(
				'advertiser_id' => $advertiser_id,
				'ad_id'         => $ad_id,
				'name'          => 'Cache',
				'status'        => 'paused',
				'pricing_model' => 'flat',
				'start_date'    => $start,
				'end_date'      => $end,
			)
		);
		$campaign_id = (int) $wpdb->insert_id;
		$this->assertGreaterThan( 0, $campaign_id, (string) $wpdb->last_error );

		( new \ReflectionProperty( Ad_Serving::class, 'announced' ) )->setValue( null, array() );
		$events = array();
		add_action(
			'wbam_ad_serving_changed',
			function ( $id, $reason ) use ( &$events ) {
				$events[] = array( (int) $id, $reason );
			},
			10,
			2
		);

		$this->assertTrue( Campaign_Manager::get_instance()->update_status( $campaign_id, 'active' ) );

		$this->assertSame( array( array( $ad_id, 'campaign_active' ) ), $events, 'The ad switch stayed on, so only the campaign says it changed.' );
		$this->assertSame( strtotime( $start . ' UTC' ), wp_next_scheduled( Ad_Serving::EDGE_HOOK, array( $ad_id, 'campaign_start' ) ) );
		$this->assertSame( strtotime( $end . ' UTC' ), wp_next_scheduled( Ad_Serving::EDGE_HOOK, array( $ad_id, 'campaign_end' ) ) );
	}

	public function test_suspending_an_advertiser_announces_each_live_ad(): void {
		global $wpdb;

		$wpdb->insert(
			$wpdb->prefix . 'wbam_advertisers',
			array(
				'user_id' => (int) self::factory()->user->create(),
				'status'  => 'active',
			)
		);
		$advertiser_id = (int) $wpdb->insert_id;

		$ad_id = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish' ) );
		update_post_meta( $ad_id, '_wbam_enabled', '1' );
		update_post_meta( $ad_id, '_wbam_advertiser_id', $advertiser_id );
		$other = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish' ) );
		update_post_meta( $other, '_wbam_enabled', '1' );

		( new \ReflectionProperty( Ad_Serving::class, 'announced' ) )->setValue( null, array() );
		$events = array();
		add_action(
			'wbam_ad_serving_changed',
			function ( $id, $reason ) use ( &$events ) {
				$events[] = array( (int) $id, $reason );
			},
			10,
			2
		);

		$result = \WBAM_Pro\Modules\Advertisers\Advertiser_Manager::get_instance()->update_status( $advertiser_id, 'suspended' );
		$this->assertNotWPError( $result );

		$this->assertSame( array( array( $ad_id, 'paused' ) ), $events, 'Only the suspended advertiser\'s ad stops serving.' );
	}
}
