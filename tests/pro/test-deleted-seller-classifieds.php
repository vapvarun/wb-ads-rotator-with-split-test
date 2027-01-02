<?php
/**
 * Deleting an advertiser takes their classifieds off the site and keeps the records.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Classifieds\Classified;
use WBAM_Pro\Modules\Classifieds\Classified_Manager;

/**
 * @group pro
 */
class Test_Deleted_Seller_Classifieds extends Pro_Test_Case {

	private function seller(): object {
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( (int) self::factory()->user->create() );
		Advertiser_Manager::get_instance()->update_status( (int) $advertiser->id, 'active' );
		return Advertiser_Manager::get_instance()->get( (int) $advertiser->id );
	}

	private function listing( object $seller, string $status ): Classified {
		$classified = Classified_Manager::get_instance()->create(
			array(
				'title'         => 'Blue bike ' . $status,
				'description'   => 'Test.',
				'advertiser_id' => $seller->id,
				'status'        => 'sold' === $status ? 'active' : $status,
				'contact_email' => 'gone@example.test',
				'contact_phone' => '555-0100',
				'contact_method' => 'both',
			)
		);
		if ( 'pending' !== $status ) {
			Classified_Manager::get_instance()->approve( $classified->id );
			$classified = Classified_Manager::get_instance()->get( $classified->id );
		}
		if ( 'sold' === $status ) {
			$classified->status = 'sold';
			$classified->save();
		}
		return $classified;
	}

	public function test_only_the_deleted_sellers_listings_leave_the_site(): void {
		$seller  = $this->seller();
		$active  = $this->listing( $seller, 'active' );
		$second  = $this->listing( $seller, 'active' );
		$pending = $this->listing( $seller, 'pending' );
		$sold    = $this->listing( $seller, 'sold' );
		$other   = $this->listing( $this->seller(), 'active' );
		$mails   = 0;
		add_filter( 'pre_wp_mail', static function () use ( &$mails ) { ++$mails; return true; } );

		$this->assertNotWPError( Advertiser_Manager::get_instance()->delete( $seller->id ) );

		foreach ( array( $active, $second, $pending ) as $item ) {
			$this->assertSame( 'draft', get_post_status( $item->post_id ) );
			$this->assertSame( 'draft', ( new Classified( $item->id ) )->status );
		}
		$this->assertSame( 'draft', get_post_status( $sold->post_id ) );
		$this->assertSame( 'sold', ( new Classified( $sold->id ) )->status );
		$this->assertSame( 'publish', get_post_status( $other->post_id ) );
		$this->assertSame( 0, $mails );
	}

	public function test_a_listing_without_its_seller_has_no_seller_and_takes_no_message(): void {
		global $wpdb;
		$seller = $this->seller();
		$item   = $this->listing( $seller, 'active' );
		$public = static fn() => (array) rest_do_request( new \WP_REST_Request( 'GET', '/wbam-pro/v1/classifieds/' . $item->id ) )->get_data();
		$this->assertStringContainsString( 'gone@example.test', wp_json_encode( $public() ), 'A seller who is there can be reached.' );
		$wpdb->delete( $wpdb->prefix . 'wbam_advertisers', array( 'id' => $seller->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_flush();

		$item = new Classified( $item->id );
		$this->assertNull( $item->get_advertiser() );
		$sent = Classified_Manager::get_instance()->submit_inquiry( $item, array( 'name' => 'Buyer', 'email' => 'buyer@example.test', 'message' => 'Is it available?' ) );
		$this->assertWPError( $sent );
		$this->assertSame( 'wbam_seller_gone', $sent->get_error_code() );
		$answer = wp_json_encode( $public() );
		$this->assertStringContainsString( 'Blue bike', $answer );
		$this->assertStringNotContainsString( 'gone@example.test', $answer );
		$this->assertStringNotContainsString( '555-0100', $answer );
	}
}
