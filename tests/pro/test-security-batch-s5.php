<?php
/**
 * Security batch S5 (card 10578423189): retired plans, SSRF-safe link
 * checks, one upload guard, gallery ownership, dead code gone.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Upload_Guard;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Classifieds\Classified_Manager;
use WBAM_Pro\Modules\Memberships\Membership_Manager;

class Test_Security_Batch_S5 extends Pro_Test_Case {

	private $tmp = array();

	public function tear_down(): void {
		foreach ( $this->tmp as $f ) {
			@unlink( $f ); // phpcs:ignore
		}
		remove_all_filters( 'wbam_pro_upload_max_bytes' );
		parent::tear_down();
	}

	private function file( string $name, string $bytes ): array {
		$path        = wp_tempnam( $name );
		$this->tmp[] = $path;
		file_put_contents( $path, $bytes ); // phpcs:ignore
		return array( 'name' => $name, 'tmp_name' => $path, 'size' => strlen( $bytes ), 'error' => UPLOAD_ERR_OK );
	}

	private function png(): string {
		return base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=' ); // phpcs:ignore
	}

	public function test_a_retired_plan_cannot_be_bought(): void {
		$manager = Membership_Manager::get_instance();
		$plan_id = $manager->save_plan( array( 'name' => 'Old plan', 'price' => 0, 'billing_cycle' => 'monthly', 'max_listings' => 5, 'status' => 'active' ) );
		$this->assertNotNull( $manager->get_purchasable_plan( $plan_id ), 'Negative case: an active plan is buyable.' );
		$manager->delete_plan( $plan_id );
		$this->assertNull( $manager->get_purchasable_plan( $plan_id ) );

		$user       = (int) self::factory()->user->create();
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );
		$result     = $manager->subscribe( $advertiser->id, $plan_id );
		$this->assertWPError( $result );
		$this->assertSame( 'invalid_plan', $result->get_error_code() );
		$this->assertStringStartsWith( 'This plan is no longer available', $result->get_error_message() );
	}

	public function test_internal_addresses_are_refused_before_any_request(): void {
		foreach ( array( 'http://169.254.169.254/latest/meta-data/', 'http://127.0.0.1/', 'http://10.0.0.5/', 'http://[::1]/', 'http://[fe80::1]/', 'http://[fd00::1]/' ) as $url ) {
			$this->assertTrue( \WBAM_Pro\Modules\Links\Link_Health_Checker::is_internal_address( $url ), $url );
		}
		$this->assertFalse( \WBAM_Pro\Modules\Links\Link_Health_Checker::is_internal_address( 'http://8.8.8.8/' ), 'Negative case: a public address is checked.' );
	}

	public function test_link_checks_use_the_safe_http_api(): void {
		$src = (string) file_get_contents( WBAM_PRO_PATH . 'includes/Modules/Links/class-link-health-checker.php' );
		$this->assertDoesNotMatchRegularExpression( '/(?<!safe_)wp_remote_(head|get|request)\(/', $src, 'Every request and redirect hop goes through wp_safe_remote_*().' );
	}

	public function test_upload_guard_reads_the_real_type_and_size(): void {
		$this->assertTrue( Upload_Guard::check( $this->file( 'ad.png', $this->png() ), 'image' ), 'Negative case: a real PNG passes.' );
		$this->assertWPError( Upload_Guard::check( $this->file( 'ad.jpg', "%PDF-1.4\n%fake" ), 'image' ), 'A PDF named .jpg is refused.' );
		$this->assertWPError( Upload_Guard::check( $this->file( 'song.mp3', 'ID3' ), 'image' ), 'Audio is not an image ad.' );

		add_filter( 'wbam_pro_upload_max_bytes', static fn() => 10 );
		$too_big = Upload_Guard::check( $this->file( 'ad.png', $this->png() ), 'image' );
		$this->assertWPError( $too_big );
		$this->assertSame( 'wbam_upload_size', $too_big->get_error_code() );
	}

	public function test_a_seller_can_only_attach_their_own_images(): void {
		$seller = (int) self::factory()->user->create();
		$other  = (int) self::factory()->user->create();
		$mine   = self::factory()->attachment->create( array( 'post_author' => $seller, 'post_mime_type' => 'image/png' ) );
		$theirs = self::factory()->attachment->create( array( 'post_author' => $other, 'post_mime_type' => 'image/png' ) );
		update_post_meta( $mine, '_wp_attached_file', 'mine.png' );
		update_post_meta( $theirs, '_wp_attached_file', 'theirs.png' );
		wp_set_current_user( $seller );

		$this->assertSame( array( $mine ), Classified_Manager::own_image_ids( array( $mine, $theirs, 999999 ) ) );
	}

	public function test_dead_code_is_gone(): void {
		$this->assertStringNotContainsString( 'get_inline_taxonomy_wrapper', (string) file_get_contents( WBAM_PRO_PATH . 'includes/Modules/Classifieds/class-classified-shortcodes.php' ) );
		$this->assertStringNotContainsString( 'function get_post_links', (string) file_get_contents( WBAM_PRO_PATH . 'includes/Modules/Links/class-link-manager-pro.php' ) );
	}
}
