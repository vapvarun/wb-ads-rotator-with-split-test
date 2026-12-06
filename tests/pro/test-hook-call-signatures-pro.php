<?php
/**
 * Pro hooks pass the same arguments on every path that fires them.
 *
 * - wbam_classified_created passed only array( 'title' ) for a listing paid
 *   later and the full submitted fields for one paid at once.
 * - wbam_pro_keyword_saved said "created" but also fires on update; it now
 *   says which ($is_new).
 * - wbam_ad_submission_resubmitted fires from two paths; one edit fires it once.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Core\Settings_Helper;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;
use WBAM_Pro\Modules\Classifieds\Classified;
use WBAM_Pro\Modules\Classifieds\Classified_Manager;
use WBAM_Pro\Modules\Links\Link_Manager_Pro;

/**
 * @group pro
 */
class Test_Hook_Call_Signatures_Pro extends Pro_Test_Case {

	private int $user;
	private object $advertiser;

	/** @var array<int,array> */
	private array $fired = array();

	public function set_up(): void {
		$this->snapshot_options( array( 'wbam_credits_payment_method', 'wbcom_credits_gateway_settings_wbam-pro', 'wbam_credit_price_cents', 'wbam_pro_classifieds_settings' ) );
		parent::set_up();
		update_option( 'wbam_credit_price_cents', 100 );
		update_option( 'wbcom_credits_gateway_settings_wbam-pro', array( 'stripe' => array( 'enabled' => 1, 'mode' => 'test', 'secret_key_test' => 'sk_test_placeholder' ) ) );
		add_filter( 'wbcom_credits_active_slug', array( $this, 'slug' ) );
		add_filter( 'wbam_pro_can_purchase_credits', '__return_true' );
		$enabled                = Settings_Helper::get( 'enabled_modules', array() );
		$enabled['classifieds'] = true;
		Settings_Helper::update( 'enabled_modules', $enabled );
		$settings                     = (array) get_option( 'wbam_pro_classifieds_settings', array() );
		$settings['require_approval'] = true;
		update_option( 'wbam_pro_classifieds_settings', $settings );
		wp_cache_flush();

		$this->user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $this->user );
		Advertiser_Manager::get_instance()->update_status( (int) $this->advertiser->id, 'active' );
		$this->advertiser = Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id );
	}

	public function tear_down(): void {
		remove_filter( 'wbcom_credits_active_slug', array( $this, 'slug' ) );
		remove_filter( 'wbam_pro_can_purchase_credits', '__return_true' );
		parent::tear_down();
	}

	public function slug(): string {
		return Credits_Bridge::SLUG;
	}

	public function record( ...$args ): void {
		$this->fired[] = $args;
	}

	private function fund( int $minor ): void {
		\Wbcom\Credits\Credits::topup( 'wbam-pro', $this->user, $minor, 'seed' );
		self::flush_credits_balance_cache();
	}

	private function send( string $title, int $term_id ) {
		return Classified_Manager::get_instance()->submit(
			$this->advertiser,
			array(
				'title'           => $title,
				'description'     => 'A lamp that works.',
				'categories'      => array( $term_id ),
				'listing_package' => 1,
			)
		);
	}

	private function assert_created_args( array $args, int $listing_id, string $title, int $term_id, string $path ): void {
		$this->assertCount( 2, $args, $path . ': ($classified, $data).' );
		$this->assertInstanceOf( Classified::class, $args[0], $path );
		$this->assertSame( $listing_id, (int) $args[0]->id, $path );
		$this->assertIsArray( $args[1], $path );
		$this->assertSame( $title, $args[1]['title'], $path . ': title.' );
		$this->assertSame( 'A lamp that works.', wp_strip_all_tags( (string) $args[1]['description'] ), $path . ': description.' );
		$this->assertSame( (int) $this->advertiser->id, (int) $args[1]['advertiser_id'], $path . ': advertiser.' );
		$this->assertContains( $term_id, array_map( 'intval', (array) $args[1]['categories'] ), $path . ': categories.' );
	}

	public function test_classified_created_passes_the_submitted_fields_on_both_paths(): void {
		$term = (int) wp_insert_term( 'Sig ' . wp_generate_password( 6, false ), Classified_Manager::TAXONOMY_CATEGORY )['term_id'];
		add_action( 'wbam_classified_created', array( $this, 'record' ), 10, 5 );

		// Paid at once.
		$this->fund( 10000 );
		$now = $this->send( 'Paid lamp', $term );
		$this->assertNotWPError( $now );
		$this->assertCount( 1, $this->fired );
		$this->assert_created_args( $this->fired[0], (int) $now->id, 'Paid lamp', $term, 'paid at once' );
		$fields = array( 'advertiser_id', 'title', 'description', 'categories', 'location_id', 'location_text', 'price', 'price_type', 'condition', 'contact_email', 'contact_phone', 'contact_method', 'listing_type' );
		$this->assertSame( array(), array_diff( $fields, array_keys( $this->fired[0][1] ) ), 'Paid at once: the listing fields.' );

		// Short of Balance: fires when the payment lands, with the same fields.
		\Wbcom\Credits\Credits::adjust( 'wbam-pro', $this->user, -1 * (int) \Wbcom\Credits\Credits::get_balance( 'wbam-pro', $this->user ), 'empty' );
		self::flush_credits_balance_cache();
		$this->fired = array();
		$later       = $this->send( 'Later lamp', $term );
		$this->assertNotWPError( $later );
		$this->assertSame( 'awaiting_payment', $later->status );
		$this->assertCount( 0, $this->fired, 'Not yet: waiting for payment.' );
		$this->fund( 10000 );
		$this->assertCount( 1, $this->fired, 'Fires once when paid.' );
		$this->assert_created_args( $this->fired[0], (int) $later->id, 'Later lamp', $term, 'paid later' );
		$this->assertSame( array(), array_diff( $fields, array_keys( $this->fired[0][1] ) ), 'Paid later: the same listing fields.' );

		remove_action( 'wbam_classified_created', array( $this, 'record' ), 10 );
	}

	public function test_keyword_saved_says_whether_it_was_a_create_or_an_update(): void {
		add_action( 'wbam_pro_keyword_saved', array( $this, 'record' ), 10, 5 );
		$manager = Link_Manager_Pro::get_instance();

		$id = (int) $manager->add_keyword(
			array(
				'link_id' => 1,
				'keyword' => 'signature-' . wp_generate_password( 6, false ),
			)
		);
		$this->assertGreaterThan( 0, $id );
		$manager->update_keyword( $id, array( 'priority' => 5 ) );

		$this->assertCount( 2, $this->fired );
		$this->assertSame( array( $id, true ), array( (int) $this->fired[0][0], $this->fired[0][2] ), 'Create passes $is_new = true.' );
		$this->assertSame( array( $id, false ), array( (int) $this->fired[1][0], $this->fired[1][2] ), 'Update passes $is_new = false.' );
		$this->assertCount( 3, $this->fired[0] );
		$this->assertCount( 3, $this->fired[1] );

		remove_action( 'wbam_pro_keyword_saved', array( $this, 'record' ), 10 );
	}

	public function test_one_resubmission_fires_resubmitted_once(): void {
		global $wpdb;
		$this->fund( 100000 );
		$wpdb->insert(
			$wpdb->prefix . 'wbam_packages',
			array(
				'name'          => 'Signature Flat',
				'price'         => 49.00,
				'pricing_model' => 'flat',
				'status'        => 'active',
				'created_at'    => current_time( 'mysql' ),
			)
		);
		$manager    = Ad_Submission_Manager::get_instance();
		$submission = $manager->submit_ad(
			$this->advertiser->id,
			array(
				'title'     => 'Signature ad',
				'ad_type'   => 'image',
				'image_url' => self::own_image_url( (int) $this->advertiser->id ),
				'link_url'  => 'https://example.com',
			),
			(int) $wpdb->insert_id
		);
		$this->assertNotWPError( $submission );
		$manager->request_changes( (int) $submission->id, 'Shorter headline' );

		add_action( 'wbam_ad_submission_resubmitted', array( $this, 'record' ), 10, 5 );
		$this->assertTrue( $manager->resubmit( (int) $submission->id ) );
		// The portal's edit runs one path or the other by status; the other is a no-op now.
		$this->assertFalse( $manager->send_back_to_review( (int) $submission->id, array( 'title' => 'Signature ad' ) ) );
		remove_action( 'wbam_ad_submission_resubmitted', array( $this, 'record' ), 10 );

		$this->assertCount( 1, $this->fired, 'Fires once.' );
		$this->assertCount( 1, $this->fired[0], '($submission).' );
		$this->assertSame( (int) $submission->id, (int) $this->fired[0][0]->id );
	}
}
