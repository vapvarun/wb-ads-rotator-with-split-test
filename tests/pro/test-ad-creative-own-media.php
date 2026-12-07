<?php
/**
 * An ad creative only takes the advertiser's own media (QA security review,
 * 3.2.0). Every write path for an ad creative (the portal submit and edit,
 * a new version of an order, a draft finished and sent) goes through
 * Ad_Submission_Manager::submit_ad() or update_ad_meta(), which keep an
 * image only when the advertiser uploaded it.
 *
 * Fails on the old code: the posted image_id (absint only) and image_url
 * were stored as they came, so a hand-made request could put another
 * member's upload, or any URL, on an ad.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;

/**
 * @group ad-submission
 */
class Test_Ad_Creative_Own_Media extends Pro_Test_Case {

	private object $advertiser;

	private int $user;

	private int $theirs;

	private int $package_id;

	public function set_up(): void {
		parent::set_up();
		$this->user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $this->user );
		Advertiser_Manager::get_instance()->update_status( (int) $this->advertiser->id, 'active' );
		wp_set_current_user( $this->user );

		global $wpdb;
		$wpdb->insert(
			$wpdb->prefix . 'wbam_packages',
			array(
				'name'              => 'Own media package',
				'price'             => 0,
				'pricing_model'     => 'flat',
				'status'            => 'active',
				'requires_approval' => 1,
				'duration_days'     => 30,
				'created_at'        => current_time( 'mysql' ),
			)
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->package_id = (int) $wpdb->insert_id;

		$other        = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->theirs = (int) self::factory()->attachment->create_object(
			'someone-else.png',
			0,
			array(
				'post_mime_type' => 'image/png',
				'post_author'    => $other,
			)
		);
	}

	private function submit( array $image ) {
		return Ad_Submission_Manager::get_instance()->submit_ad(
			(int) $this->advertiser->id,
			array_merge(
				array(
					'title'    => 'Own media probe',
					'ad_type'  => 'image',
					'link_url' => 'https://example.com',
				),
				$image
			),
			$this->package_id
		);
	}

	public function test_someone_elses_attachment_or_url_is_refused(): void {
		$cases = array(
			'Another member\'s attachment id is dropped, so the ad has no image.' => array( 'image_id' => $this->theirs ),
			'Another member\'s upload URL is dropped.'                           => array( 'image_url' => wp_get_attachment_url( $this->theirs ) ),
			'A URL that is not an upload is dropped.'                            => array( 'image_url' => 'https://elsewhere.example/hotlinked.png' ),
		);
		foreach ( $cases as $why => $image ) {
			$result = $this->submit( $image );
			$this->assertWPError( $result, $why );
			$this->assertSame( 'missing_ad_image', $result->get_error_code(), $why );
		}
	}

	public function test_own_upload_works_and_a_foreign_url_beside_it_is_replaced(): void {
		$own_url = self::own_image_url( (int) $this->advertiser->id );
		$own_id  = (int) attachment_url_to_postid( $own_url );

		$submission = $this->submit(
			array(
				'image_id'  => $own_id,
				'image_url' => wp_get_attachment_url( $this->theirs ),
			)
		);
		$this->assertNotWPError( $submission );
		$this->assertSame( $own_id, (int) get_post_meta( $submission->ad_id, '_wbam_image_id', true ) );
		$this->assertSame( $own_url, get_post_meta( $submission->ad_id, '_wbam_ad_data', true )['image_url'], 'The URL is the advertiser\'s own image, not the one posted.' );
	}

	public function test_an_edit_keeps_the_current_image_and_drops_someone_elses(): void {
		$own_url    = self::own_image_url( (int) $this->advertiser->id );
		$submission = $this->submit( array( 'image_url' => $own_url ) );
		$this->assertNotWPError( $submission );
		$ad_id = (int) $submission->ad_id;

		Ad_Submission_Manager::get_instance()->update_ad_meta(
			$ad_id,
			array(
				'ad_type'   => 'image',
				'image_id'  => $this->theirs,
				'image_url' => wp_get_attachment_url( $this->theirs ),
			)
		);
		$this->assertNotSame( $this->theirs, (int) get_post_meta( $ad_id, '_wbam_image_id', true ), 'Another member\'s attachment never lands on the ad.' );
		$this->assertSame( $own_url, get_post_meta( $ad_id, '_wbam_ad_data', true )['image_url'], 'The current image stays.' );

		// The edit form posts the current image back untouched: still fine.
		Ad_Submission_Manager::get_instance()->update_ad_meta(
			$ad_id,
			array(
				'ad_type'   => 'image',
				'image_url' => $own_url,
			)
		);
		$this->assertSame( $own_url, get_post_meta( $ad_id, '_wbam_ad_data', true )['image_url'] );
	}
}
