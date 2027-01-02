<?php
/**
 * Two notes kept so nothing is undone or lost:
 * - an ad the site owner switched off stays off when its campaign, or its
 *   advertiser's account, is paused and resumed;
 * - a classified's days run from the moment it goes live, not from when it
 *   was sent.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Admin\Classified_Meta_Box;
use WBAM_Pro\Core\Site_Mode;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Campaigns\Campaign_Manager;
use WBAM_Pro\Modules\Classifieds\Classified;
use WBAM_Pro\Modules\Classifieds\Classified_Manager;

class Test_Owner_Off_And_Review_Days extends Pro_Test_Case {

	private object $advertiser;

	public function set_up(): void {
		parent::set_up();
		$this->snapshot_options( array( 'wbam_pro_settings', 'wbam_pro_classifieds_settings' ) );
		Site_Mode::apply( Site_Mode::FULL );
		update_option( 'wbam_pro_classifieds_settings', array_merge( (array) get_option( 'wbam_pro_classifieds_settings', array() ), array( 'require_approval' => true ) ) );

		$user             = (int) self::factory()->user->create();
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );
		Advertiser_Manager::get_instance()->update_status( $this->advertiser->id, 'active' );
		$this->advertiser = Advertiser_Manager::get_instance()->get( $this->advertiser->id );
	}

	/** @return int[] Ad ID and campaign ID. */
	private function running_ad(): array {
		global $wpdb;
		$ad_id = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish' ) );
		update_post_meta( $ad_id, '_wbam_advertiser_id', (int) $this->advertiser->id );
		update_post_meta( $ad_id, '_wbam_enabled', '1' );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->prefix . 'wbam_campaigns',
			array(
				'advertiser_id' => $this->advertiser->id,
				'ad_id'         => $ad_id,
				'name'          => 'Probe campaign',
				'status'        => 'active',
				'pricing_model' => 'flat',
				'budget'        => 0,
				'spent'         => 0,
				'start_date'    => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
				'end_date'      => gmdate( 'Y-m-d H:i:s', time() + 29 * DAY_IN_SECONDS ),
			)
		);
		return array( $ad_id, (int) $wpdb->insert_id );
	}

	private function pause_and_resume( int $campaign_id ): void {
		$this->assertTrue( Campaign_Manager::get_instance()->pause( $campaign_id ) );
		$this->assertTrue( Campaign_Manager::get_instance()->update_status( $campaign_id, 'active' ) );
	}

	private function is_on( int $ad_id ): bool {
		return '1' === get_post_meta( $ad_id, '_wbam_enabled', true );
	}

	public function test_a_resumed_campaign_leaves_an_ad_the_owner_switched_off(): void {
		list( $ad_id, $campaign_id ) = $this->running_ad();

		$this->pause_and_resume( $campaign_id );
		$this->assertTrue( $this->is_on( $ad_id ), 'A normal pause and resume brings the ad back.' );

		update_post_meta( $ad_id, '_wbam_enabled', '0' );
		$this->pause_and_resume( $campaign_id );
		$this->assertFalse( $this->is_on( $ad_id ), 'Off by the owner: stays off.' );

		Campaign_Manager::get_instance()->pause( $campaign_id );
		$state = Ad_Submission_Manager::get_instance()->ad_states( $this->advertiser, array( get_post( $ad_id ) ) )[ $ad_id ];
		$this->assertStringContainsString( 'only the site owner', $state['next'] ?? wp_json_encode( $state ), 'Not "resume it".' );
		Campaign_Manager::get_instance()->update_status( $campaign_id, 'active' );
		$this->pause_and_resume( $campaign_id );
		$this->assertFalse( $this->is_on( $ad_id ), 'And off the second time.' );

		update_post_meta( $ad_id, '_wbam_enabled', '1' );
		$this->pause_and_resume( $campaign_id );
		$this->assertTrue( $this->is_on( $ad_id ), 'Switched on again by the owner: back to normal.' );
	}

	public function test_a_suspension_does_not_hand_the_switch_to_the_advertiser(): void {
		list( $off_id )     = $this->running_ad();
		list( $running_id ) = $this->running_ad();
		update_post_meta( $off_id, '_wbam_enabled', '0' );

		Advertiser_Manager::get_instance()->update_status( $this->advertiser->id, 'suspended' );
		Advertiser_Manager::get_instance()->update_status( $this->advertiser->id, 'active' );

		$this->assertTrue( Ad_Submission_Manager::is_switched_off( $off_id ), 'Only the owner can switch it on.' );
		$this->assertFalse( Ad_Submission_Manager::is_switched_off( $running_id ), 'The advertiser can resume this one.' );
	}

	private function send(): Classified {
		$term = wp_insert_term( 'Days ' . wp_generate_password( 6, false ), Classified_Manager::TAXONOMY_CATEGORY );
		$sent = Classified_Manager::get_instance()->submit( $this->advertiser, array( 'title' => 'Blue bike', 'categories' => array( (int) $term['term_id'] ) ) );
		$this->assertNotWPError( $sent );
		return $this->listing( (int) $sent->id );
	}

	private function listing( int $id ): Classified {
		return Classified_Manager::get_instance()->get( $id );
	}

	/** Let $days pass: everything stored about the listing moves back. */
	private function pass_days( int $id, int $days ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}wbam_classifieds SET expires_at = expires_at - INTERVAL %d DAY, created_at = created_at - INTERVAL %d DAY, updated_at = updated_at - INTERVAL %d DAY WHERE id = %d", $days, $days, $days, $id ) ); // phpcs:ignore WordPress.DB
		$listing = $this->listing( $id );
		$since   = $listing->get_meta( 'review_since' );
		if ( $since ) {
			$listing->update_meta( 'review_since', gmdate( 'Y-m-d H:i:s', strtotime( $since . ' UTC' ) - $days * DAY_IN_SECONDS ) );
		}
	}

	private function days_left( int $id ): float {
		return round( ( strtotime( $this->listing( $id )->expires_at . ' UTC' ) - time() ) / DAY_IN_SECONDS, 1 );
	}

	public function test_days_run_from_approval(): void {
		$manager = Classified_Manager::get_instance();
		$id      = (int) $this->send()->id;
		$paid    = $this->days_left( $id );

		$this->pass_days( $id, 5 );
		$this->assertTrue( $manager->approve( $id ) );
		$this->assertSame( $paid, $this->days_left( $id ) );

		// Live days count, and approving an edit of a live listing adds none.
		$this->pass_days( $id, 3 );
		$manager->update_by_seller( $id, array( 'title' => 'Red bike' ) );
		$this->pass_days( $id, 2 );
		$this->assertTrue( $manager->approve( $id ) );
		$this->assertSame( $paid - 5, $this->days_left( $id ) );

		// Taken down, then put back: the days it was down are not lost.
		$manager->reject( $id, 'Check', false );
		$this->pass_days( $id, 4 );
		$this->assertTrue( $manager->approve( $id ) );
		$this->assertSame( $paid - 5, $this->days_left( $id ) );
	}

	public function test_a_rejected_listing_gets_its_full_days_once_approved(): void {
		$manager = Classified_Manager::get_instance();
		$id      = (int) $this->send()->id;
		$paid    = $this->days_left( $id );

		$this->pass_days( $id, 2 );
		$manager->reject( $id, 'Blurred photo', false );
		$this->pass_days( $id, 3 );
		$manager->update_by_seller( $id, array( 'title' => 'Blue bike, new photo' ) );
		$this->pass_days( $id, 1 );
		$this->assertTrue( $manager->approve( $id ) );
		$this->assertSame( $paid, $this->days_left( $id ) );
	}

	public function test_a_renewed_listing_in_review_keeps_its_new_days(): void {
		$manager = Classified_Manager::get_instance();
		$id      = (int) $this->send()->id;
		$manager->approve( $id );
		$manager->expire( $id );
		$this->assertTrue( $manager->renew( $id, 30, 'pending' ) );
		$this->pass_days( $id, 6 );
		$this->assertTrue( $manager->approve( $id ) );
		$this->assertSame( 30.0, $this->days_left( $id ) );
	}

	public function test_a_listing_sent_before_the_note_existed_gets_its_days_too(): void {
		$id   = (int) $this->send()->id;
		$paid = $this->days_left( $id );
		$this->listing( $id )->delete_meta( 'review_since' );
		$this->pass_days( $id, 5 );
		$this->assertTrue( Classified_Manager::get_instance()->approve( $id ) );
		$this->assertSame( $paid, $this->days_left( $id ) );
	}

	public function test_saving_the_editor_keeps_the_end_date(): void {
		update_option( 'timezone_string', 'Asia/Kolkata' );
		$listing = $this->send();
		$id      = (int) $listing->id;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_POST = array(
			'wbam_classified_nonce' => wp_create_nonce( 'wbam_classified_meta_box' ),
			'wbam_expires_at'       => wbam_format_datetime( $listing->expires_at, 'Y-m-d\TH:i' ),
		);
		$box   = Classified_Meta_Box::get_instance();
		$box->save_meta_box( (int) $listing->post_id, get_post( $listing->post_id ) );
		$this->assertSame( $listing->expires_at, $this->listing( $id )->expires_at );

		// A date the owner sets while it waits is the date it ends.
		$this->pass_days( $id, 5 );
		$_POST['wbam_expires_at'] = wp_date( 'Y-m-d\TH:i', time() + 10 * DAY_IN_SECONDS );
		$box->save_meta_box( (int) $listing->post_id, get_post( $listing->post_id ) );
		Classified_Manager::get_instance()->approve( $id );
		$_POST = array();
		$this->assertSame( 10.0, $this->days_left( $id ) );
	}
}
