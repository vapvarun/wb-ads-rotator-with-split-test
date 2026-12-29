<?php
/**
 * Classifieds money paths from the 3.2.0 code review (card 10579111511).
 * Each test fails on the code before the fix:
 * - a seller's custom_field_<key> must never write the listing's own billing meta;
 * - fund_awaiting() funds the listing a payment named first and skips one it cannot cover;
 * - reject refunds once when two rejects race;
 * - a rejected and refunded listing that is resubmitted pays again, never live unpaid;
 * - a renewal paid now drops the one waiting for a payment;
 * - held edits never come back after expiry, sale or a direct edit, and approve deletes by value;
 * - expire() re-checks the status, and the Featured-expiry cron takes its lock;
 * - a short Promote or Renew on a manual-payment site waits and applies once, as a new listing does;
 * - approve() re-validates a held edit's custom fields, and an admin edit (update(), the editor's meta box,
 *   REST field, post fields, terms, image or gallery) drops the held edit it replaces, only on a real change;
 * - a funded resubmission fires the resubmitted notice, not the new-listing one.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Admin\Classified_Meta_Box;
use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Core\Cron_Manager;
use WBAM_Pro\Core\Pay_Target;
use WBAM_Pro\Core\Revenue_Ledger;
use WBAM_Pro\Core\Revenue_Query;
use WBAM_Pro\Core\Settings_Helper;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Classifieds\Classified_Manager;
use WBAM_Pro\Modules\Classifieds\Shortcodes\Ajax_Handler;

/**
 * @group pro
 */
class Test_Classified_Money_Paths_Review extends Pro_Test_Case {

	private int $user;
	private object $advertiser;
	private array $post;

	public function set_up(): void {
		$this->snapshot_options( array( 'wbam_credits_payment_method', 'wbcom_credits_gateway_settings_wbam-pro', 'wbam_credit_price_cents', 'wbam_pro_classifieds_settings' ) );
		parent::set_up();
		global $wpdb;
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}wbam_revenue" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_classifieds" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		update_option( 'wbam_credit_price_cents', 100 );
		update_option( 'wbcom_credits_gateway_settings_wbam-pro', array( 'stripe' => array( 'enabled' => 1, 'mode' => 'test', 'secret_key_test' => 'sk_test_placeholder' ) ) );
		add_filter( 'wbcom_credits_active_slug', array( $this, 'slug' ) );
		add_filter( 'wbam_pro_can_purchase_credits', '__return_true' );
		$enabled                  = Settings_Helper::get( 'enabled_modules', array() );
		$enabled['classifieds']   = true;
		$enabled['custom_fields'] = true;
		Settings_Helper::update( 'enabled_modules', $enabled );
		$this->set_review( true );

		$this->user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $this->user );
		Advertiser_Manager::get_instance()->update_status( (int) $this->advertiser->id, 'active' );
		$this->advertiser = Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id );
		$this->post       = $_POST;
	}

	public function tear_down(): void {
		remove_filter( 'wbcom_credits_active_slug', array( $this, 'slug' ) );
		remove_filter( 'wbam_pro_can_purchase_credits', '__return_true' );
		remove_filter( 'wbam_pro_can_purchase_credits', '__return_false' );
		remove_all_filters( 'wp_doing_ajax' );
		remove_all_filters( 'wp_die_ajax_handler' );
		$_POST = $this->post;
		parent::tear_down();
	}

	public function slug(): string {
		return Credits_Bridge::SLUG;
	}

	private function set_review( bool $on ): void {
		$settings                     = (array) get_option( 'wbam_pro_classifieds_settings', array() );
		$settings['require_approval'] = $on;
		update_option( 'wbam_pro_classifieds_settings', $settings );
		wp_cache_flush();
	}

	private function fund( int $minor ): void {
		\Wbcom\Credits\Credits::topup( 'wbam-pro', $this->user, $minor, 'seed' );
		self::flush_credits_balance_cache();
	}

	/** Balance in without the wbam_credits_added funding pass (an admin grant seen before the hook). */
	private function fund_quietly( int $minor ): void {
		remove_action( 'wbam_credits_added', array( Pay_Target::class, 'fund' ), 20 );
		$this->fund( $minor );
		add_action( 'wbam_credits_added', array( Pay_Target::class, 'fund' ), 20, 3 );
	}

	private function drain(): void {
		Credits_Bridge::charge( (int) $this->advertiser->id, $this->balance() / 100, 0, 'drain', true, Revenue_Ledger::SOURCE_UNCLASSIFIED );
	}

	/** A site that takes payment by hand: no online gateway, no checkout. */
	private function go_manual(): void {
		remove_filter( 'wbam_pro_can_purchase_credits', '__return_true' );
		add_filter( 'wbam_pro_can_purchase_credits', '__return_false' );
		delete_option( 'wbcom_credits_gateway_settings_wbam-pro' );
		update_option( 'wbam_credits_payment_method', 'manual' );
		$this->assertSame( 'manual', Credits_Bridge::payment_method_status() );
	}

	private function balance(): int {
		self::flush_credits_balance_cache();
		return (int) \Wbcom\Credits\Credits::get_balance( 'wbam-pro', $this->user );
	}

	private function send( string $title, int $package = 1 ) {
		$term = wp_insert_term( 'Money ' . wp_generate_password( 6, false ), Classified_Manager::TAXONOMY_CATEGORY );
		return Classified_Manager::get_instance()->submit(
			$this->advertiser,
			array(
				'title'           => $title,
				'categories'      => array( (int) $term['term_id'] ),
				'listing_package' => $package, // 1: $5 for 30 days, 2: $15 for 90 days.
			)
		);
	}

	private function live( string $title ) {
		global $wpdb;
		$this->fund( 10000 );
		$listing = $this->send( $title );
		$wpdb->update( $wpdb->prefix . 'wbam_classifieds', array( 'status' => 'active', 'expires_at' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ), array( 'id' => (int) $listing->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return Classified_Manager::get_instance()->get( (int) $listing->id );
	}

	private function edit_by_ajax( int $id, array $post ): array {
		wp_set_current_user( $this->user );
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () {
				return static function () {
					throw new \RuntimeException( 'wp_die' );
				};
			}
		);
		$_POST    = array_merge(
			array(
				'wbam_classified_nonce' => wp_create_nonce( 'wbam_classified' ),
				'classified_id'         => $id,
			),
			$post
		);
		$_REQUEST = array_merge( $_REQUEST, $_POST );
		ob_start();
		try {
			( new Ajax_Handler() )->update_classified();
		} catch ( \RuntimeException $e ) {
			unset( $e );
		}
		return (array) json_decode( (string) ob_get_clean(), true );
	}

	private function forged_fields(): array {
		return array(
			'title'                                => 'Edited title',
			'custom_field_pending_renewal'         => array(
				'price' => '0',
				'days'  => '3650',
			),
			'custom_field_pending_upgrades'        => array( 'featured' ),
		);
	}

	/** Item 1: a live listing's edit saved straight (no review) writes no billing meta. */
	public function test_custom_fields_cannot_write_billing_meta_on_a_direct_edit(): void {
		$this->set_review( false );
		$listing  = $this->live( 'Direct edit lamp' );
		$response = $this->edit_by_ajax( (int) $listing->id, $this->forged_fields() );

		$this->assertTrue( $response['success'] ?? false, wp_json_encode( $response ) );
		$after = Classified_Manager::get_instance()->get( (int) $listing->id );
		$this->assertSame( 'Edited title', $after->get_title() );
		$this->assertEmpty( $after->get_meta( 'pending_renewal' ), 'A posted custom_field_pending_renewal must not become a free renewal.' );
		$this->assertEmpty( $after->get_meta( 'pending_upgrades' ), 'A posted custom_field_pending_upgrades must not become free Featured.' );
	}

	/** Item 1: a held edit carries no billing meta either, so approving it grants nothing. */
	public function test_custom_fields_cannot_write_billing_meta_through_a_held_edit(): void {
		$listing  = $this->live( 'Held edit lamp' );
		$response = $this->edit_by_ajax( (int) $listing->id, $this->forged_fields() );
		$this->assertTrue( $response['success'] ?? false, wp_json_encode( $response ) );

		$edit = Classified_Manager::get_instance()->get( (int) $listing->id )->get_meta( Classified_Manager::PENDING_EDIT );
		$this->assertIsArray( $edit );
		$this->assertArrayNotHasKey( 'pending_renewal', (array) ( $edit['custom_fields'] ?? array() ) );
		$this->assertArrayNotHasKey( 'pending_upgrades', (array) ( $edit['custom_fields'] ?? array() ) );

		$this->assertTrue( Classified_Manager::get_instance()->approve( (int) $listing->id ) );
		$after = Classified_Manager::get_instance()->get( (int) $listing->id );
		$this->assertSame( 'Edited title', $after->get_title() );
		$this->assertEmpty( $after->get_meta( 'pending_renewal' ) );
		$this->assertEmpty( $after->get_meta( 'pending_upgrades' ) );
	}

	/** Item 4: an older listing the Balance cannot cover does not block a paid one. */
	public function test_an_unaffordable_listing_does_not_block_a_paid_one(): void {
		$old = $this->send( 'Abandoned sofa', 2 ); // $15.
		$new = $this->send( 'Paid lamp', 1 );      // $5.
		$this->assertSame( 'awaiting_payment', $old->status );
		$this->assertSame( 'awaiting_payment', $new->status );

		$this->fund( 500 );

		$manager = Classified_Manager::get_instance();
		$this->assertSame( 'pending', $manager->get( (int) $new->id )->status, 'The paid listing is sent for review.' );
		$this->assertSame( 'awaiting_payment', $manager->get( (int) $old->id )->status, 'The unaffordable one keeps waiting.' );
		$this->assertSame( 0, $this->balance() );
	}

	/** Item 4: the payment names its listing, so an older, cheaper one does not take the money. */
	public function test_the_listing_a_payment_names_is_funded_first(): void {
		$manager = Classified_Manager::get_instance();
		$old     = $this->send( 'Old cheap chair', 1 ); // $5.
		$named   = $this->send( 'Named bike', 2 );      // $15.

		// The seller's checkout from Named bike's Pay now (Pay_Target keeps it against its session).
		$this->assertSame( array( 'type' => 'listing', 'id' => (int) $named->id ), Pay_Target::from_url( $manager->pay_now( $named )['return_url'] ) );
		add_user_meta( $this->user, Pay_Target::META, array( 'session' => 'cs_test_named', 'type' => 'listing', 'id' => (int) $named->id, 'time' => time() ) );

		\Wbcom\Credits\Credits::topup( 'wbam-pro', $this->user, 1500, 'gateway:stripe:cs_test_named' );

		$this->assertSame( 'pending', $manager->get( (int) $named->id )->status, 'The listing that was paid for is sent.' );
		$this->assertSame( 'awaiting_payment', $manager->get( (int) $old->id )->status );
		$this->assertSame( array(), get_user_meta( $this->user, Pay_Target::META ), 'Used once.' );
	}

	/** Item 7: two rejects racing refund once. */
	public function test_concurrent_rejects_refund_once(): void {
		global $wpdb;
		$this->fund( 500 );
		$listing = $this->send( 'Race lamp' );
		$this->assertSame( 'pending', $listing->status );
		$this->assertSame( 0, $this->balance() );

		$manager = Classified_Manager::get_instance();
		$load    = $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}wbam_classifieds WHERE id = %d", (int) $listing->id );
		// The second request read the listing while it was still pending.
		$stale  = static function ( $query ) use ( $load ) {
			return trim( $query ) === $load ? str_replace( 'SELECT *', "SELECT *, 'pending' AS status", $query ) : $query;
		};
		$nested = null;
		$race   = function ( $query ) use ( &$race, &$nested, $manager, $listing, $wpdb, $stale ) {
			// It reaches its refund while the first is writing its own.
			if ( null === $nested && false !== stripos( $query, 'INSERT' ) && false !== strpos( $query, $wpdb->prefix . 'wbam_revenue' ) ) {
				remove_filter( 'query', $race );
				add_filter( 'query', $stale );
				$nested = $manager->reject( (int) $listing->id, 'second' );
				remove_filter( 'query', $stale );
			}
			return $query;
		};
		add_filter( 'query', $race );
		$manager->reject( (int) $listing->id, 'first' );
		remove_filter( 'query', $race );

		$this->assertNotNull( $nested, 'The race was staged.' );
		$this->assertSame( 500, $this->balance(), 'Refunded once, not twice.' );
		$this->assertWPError( $nested, 'The second reject finds the status taken.' );
		$this->assertSame( array(), Revenue_Query::billing_mismatches() );
	}

	/** Item 8: a rejected and refunded listing that is resubmitted pays again. */
	public function test_a_refunded_listing_resubmitted_pays_again(): void {
		$manager = Classified_Manager::get_instance();
		$this->fund( 500 );
		$listing = $this->send( 'Refund lamp' );
		$this->assertTrue( $manager->reject( (int) $listing->id, 'Photos' ) );
		$this->assertSame( 500, $this->balance(), 'Refunded.' );

		// Balance covers it: charged at once, back in review, paid.
		$resent = $manager->update_by_seller( (int) $listing->id, array( 'title' => 'Refund lamp, new photos' ) );
		$this->assertNotWPError( $resent );
		$this->assertSame( 'pending', $resent->status );
		$this->assertSame( 0, $this->balance(), 'Charged again for the resubmission.' );
		$this->assertEqualsWithDelta( 5.0, Revenue_Ledger::net_charged( (int) $this->advertiser->id, 'classified', (int) $listing->id ), 0.001 );

		// Refunded again and the Balance spent: it waits for payment, never live or in review unpaid.
		$this->assertTrue( $manager->reject( (int) $listing->id, 'Still wrong' ) );
		Credits_Bridge::charge( (int) $this->advertiser->id, 5, 0, 'drain', true, Revenue_Ledger::SOURCE_UNCLASSIFIED );
		$waiting = $manager->update_by_seller( (int) $listing->id, array( 'title' => 'Refund lamp, third try' ) );
		$this->assertSame( 'awaiting_payment', $waiting->status );
		$this->assertSame( 'draft', get_post_status( (int) $waiting->post_id ) );
		$this->assertNotNull( $manager->pay_now( $waiting ), 'Pay now is offered.' );
		$this->assertSame( 0.0, Revenue_Ledger::net_charged( (int) $this->advertiser->id, 'classified', (int) $listing->id ) );
	}

	/** Item 10: a renewal paid now drops the one waiting for a payment, so a later top-up renews nothing. */
	public function test_a_renewal_paid_now_drops_the_waiting_one(): void {
		$manager = Classified_Manager::get_instance();
		$listing = $this->live( 'Renew twice lamp' );
		Credits_Bridge::charge( (int) $this->advertiser->id, $this->balance() / 100, 0, 'drain', true, Revenue_Ledger::SOURCE_UNCLASSIFIED );

		$short = $manager->renew_by_seller( (int) $listing->id, (int) $this->advertiser->id, 1 );
		$this->assertSame( 'awaiting_payment', $short->get_error_code() );
		$this->assertIsArray( $manager->get( (int) $listing->id )->get_meta( 'pending_renewal' ) );

		// The seller adds funds another way and renews from the Balance.
		$this->fund_quietly( 500 );
		$this->assertSame( 60, $manager->renew_by_seller( (int) $listing->id, (int) $this->advertiser->id, 1 ) );
		$this->assertEmpty( $manager->get( (int) $listing->id )->get_meta( 'pending_renewal' ) );
		$expires = $manager->get( (int) $listing->id )->expires_at;

		$this->fund( 1000 );
		$this->assertSame( 1000, $this->balance(), 'The next top-up renews nothing unasked.' );
		$this->assertSame( $expires, $manager->get( (int) $listing->id )->expires_at );
	}

	/** Manual-payment site: a short Promote waits like a short new listing and applies once when the funds arrive. */
	public function test_manual_site_promote_waits_and_applies_once(): void {
		$manager = Classified_Manager::get_instance();
		$listing = $this->live( 'Manual promote lamp' );
		$this->drain();
		$this->go_manual();
		$cost = (float) Classified_Manager::price_upgrades( array( 'urgent' ), false, $listing )['cost'];
		$this->assertGreaterThan( 0, $cost );

		$waiting = $manager->promote_by_seller( (int) $listing->id, (int) $this->advertiser->id, array( 'urgent' ) );
		$this->assertWPError( $waiting );
		$this->assertSame( 'awaiting_payment', $waiting->get_error_code(), 'Accepted and waiting, not refused.' );
		$this->assertNull( $waiting->get_error_data()['pay'], 'No online checkout on a manual site.' );
		$this->assertIsArray( $manager->get( (int) $listing->id )->get_meta( 'pending_promotion' ) );
		$this->assertFalse( $manager->get( (int) $listing->id )->has_upgrade( 'urgent' ) );

		// The site owner adds the funds: applied and charged once.
		$minor = (int) round( $cost * 100 );
		$this->fund( $minor + 500 );
		$this->assertTrue( $manager->get( (int) $listing->id )->has_upgrade( 'urgent' ) );
		$this->assertSame( 500, $this->balance() );
		$this->assertEmpty( $manager->get( (int) $listing->id )->get_meta( 'pending_promotion' ) );

		$this->fund( $minor );
		$this->assertSame( 500 + $minor, $this->balance(), 'A second top-up applies nothing more.' );
	}

	/** A doubled renew request: the second one waits, then charges and renews nothing. */
	public function test_two_renewals_at_once_charge_once(): void {
		$manager = Classified_Manager::get_instance();
		$listing = $this->live( 'Double click lamp' );
		$this->fund_quietly( 5000 );
		$id     = (int) $listing->id;
		$seller = (int) $this->advertiser->id;

		// The first request renews while the second waits for the listing's lock.
		$after = null;
		$first = function ( $query ) use ( &$first, &$after, $manager, $id, $seller ) {
			if ( false !== strpos( $query, 'GET_LOCK' ) && false !== strpos( $query, 'wbam_classified_renew_' . $id ) ) {
				remove_filter( 'query', $first );
				$this->assertSame( 60, $manager->renew_by_seller( $id, $seller, 1 ) );
				$after = array( $this->balance(), $manager->get( $id )->expires_at );
			}
			return $query;
		};
		add_filter( 'query', $first );
		$second = $manager->renew_by_seller( $id, $seller, 1 );
		$this->assertNotNull( $after );
		$this->assertSame( $after, array( $this->balance(), $manager->get( $id )->expires_at ) );
		$this->assertWPError( $second );
		$this->assertSame( 'already_renewed', $second->get_error_code() );

		// Renewing again on purpose, later, still works.
		$this->assertSame( 60, $manager->renew_by_seller( $id, $seller, 1 ) );
		$this->assertLessThan( $after[0], $this->balance() );
	}

	/** Manual-payment site: a short Renew waits the same way and renews once when the funds arrive. */
	public function test_manual_site_renew_waits_and_applies_once(): void {
		$manager = Classified_Manager::get_instance();
		$listing = $this->live( 'Manual renew lamp' );
		$this->drain();
		$this->go_manual();
		$before = $manager->get( (int) $listing->id )->expires_at;

		$waiting = $manager->renew_by_seller( (int) $listing->id, (int) $this->advertiser->id, 1 );
		$this->assertWPError( $waiting );
		$this->assertSame( 'awaiting_payment', $waiting->get_error_code(), 'Accepted and waiting, not refused.' );
		$this->assertNull( $waiting->get_error_data()['pay'], 'No online checkout on a manual site.' );
		$this->assertIsArray( $manager->get( (int) $listing->id )->get_meta( 'pending_renewal' ) );

		// The site owner adds the funds: renewed and charged once.
		$this->fund( 800 );
		$renewed = $manager->get( (int) $listing->id );
		$this->assertGreaterThan( strtotime( $before ), strtotime( $renewed->expires_at ) );
		$this->assertSame( 300, $this->balance() );
		$this->assertEmpty( $renewed->get_meta( 'pending_renewal' ) );

		$this->fund( 500 );
		$this->assertSame( 800, $this->balance(), 'A second top-up renews nothing more.' );
		$this->assertSame( $renewed->expires_at, $manager->get( (int) $listing->id )->expires_at );
		$this->assertSame( array(), Revenue_Query::billing_mismatches() );
	}

	/** A held edit saved before the custom-field rule (or forged) is re-validated on approve. */
	public function test_approve_revalidates_a_held_edits_custom_fields(): void {
		$manager = Classified_Manager::get_instance();
		$listing = $this->live( 'Old held edit lamp' );
		$listing->update_meta(
			Classified_Manager::PENDING_EDIT,
			array(
				'title'         => 'Approved title',
				'custom_fields' => array(
					'pending_renewal'  => array(
						'price' => 0,
						'days'  => 3650,
					),
					'pending_upgrades' => array( 'featured' ),
				),
			)
		);

		$this->assertTrue( $manager->approve( (int) $listing->id ) );
		$after = $manager->get( (int) $listing->id );
		$this->assertSame( 'Approved title', $after->get_title() );
		$this->assertEmpty( $after->get_meta( 'pending_renewal' ), 'Approving must not grant a free renewal.' );
		$this->assertEmpty( $after->get_meta( 'pending_upgrades' ), 'Approving must not grant free Featured.' );
	}

	/** An admin edit replacing a held edit's fields drops it; one to other fields leaves it waiting. */
	public function test_an_admin_edit_drops_the_held_edit_it_replaces(): void {
		$manager = Classified_Manager::get_instance();

		$fixed = $this->live( 'Admin fix lamp' );
		$manager->update_by_seller( (int) $fixed->id, array( 'title' => 'Seller version' ) );
		$this->assertNotWPError( $manager->update( (int) $fixed->id, array( 'title' => 'Admin version' ) ) );
		$after = $manager->get( (int) $fixed->id );
		$this->assertEmpty( $after->get_meta( Classified_Manager::PENDING_EDIT ), 'An approve later must not bring "Seller version" back.' );
		$this->assertSame( 'Admin version', $after->get_title() );

		$other = $this->live( 'Admin other lamp' );
		$manager->update_by_seller( (int) $other->id, array( 'title' => 'Seller version' ) );
		$this->assertNotWPError( $manager->update( (int) $other->id, array( 'contact_name' => 'Front desk' ) ) );
		$this->assertSame( array( 'title' => 'Seller version' ), $manager->get( (int) $other->id )->get_meta( Classified_Manager::PENDING_EDIT ) );
	}

	/** The wp-admin editor posts every field: only a real change to a field the held edit sets drops it. */
	public function test_the_admin_editor_drops_the_held_edit_only_on_a_real_change(): void {
		$manager = Classified_Manager::get_instance();
		$listing = $this->live( 'Editor lamp' );
		$manager->update_by_seller( (int) $listing->id, array( 'title' => 'Seller version', 'price' => 40, 'contact_name' => 'Seller' ) );
		$held   = $manager->get( (int) $listing->id )->get_meta( Classified_Manager::PENDING_EDIT );
		$stored = $manager->get( (int) $listing->id );
		$form   = array(
			'wbam_price'          => null === $stored->price ? '' : (string) $stored->price,
			'wbam_currency'       => (string) $stored->currency,
			'wbam_price_type'     => (string) $stored->price_type,
			'wbam_condition'      => (string) $stored->condition,
			'wbam_location_text'  => (string) $stored->location_text,
			'wbam_contact_name'   => (string) $stored->contact_name,
			'wbam_contact_email'  => (string) $stored->contact_email,
			'wbam_contact_phone'  => (string) $stored->contact_phone,
			'wbam_contact_method' => (string) $stored->contact_method,
		);
		$admin = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$save  = function ( array $fields ) use ( $listing, $admin ) {
			wp_set_current_user( $admin );
			$_POST = array_merge( array( 'wbam_classified_nonce' => wp_create_nonce( 'wbam_classified_meta_box' ) ), $fields );
			Classified_Meta_Box::get_instance()->save_meta_box( (int) $listing->post_id, get_post( (int) $listing->post_id ) );
			wp_set_current_user( 0 );
		};

		// Untouched fields and a note: the seller's edit still waits.
		$save( $form + array( 'wbam_moderation_notes' => 'Checked' ) );
		$this->assertSame( $held, $manager->get( (int) $listing->id )->get_meta( Classified_Manager::PENDING_EDIT ) );

		// The admin changes the price the held edit also sets: it must not come back on approve.
		$save( array_merge( $form, array( 'wbam_price' => '55' ) ) );
		$this->assertEmpty( $manager->get( (int) $listing->id )->get_meta( Classified_Manager::PENDING_EDIT ) );

		// The block editor's REST field: same rule.
		$rest = $this->live( 'Rest lamp' );
		$manager->update_by_seller( (int) $rest->id, array( 'title' => 'Seller version', 'contact_name' => 'Seller' ) );
		Classified_Meta_Box::get_instance()->update_classified_rest_data( array( 'contact_name' => (string) $rest->contact_name ), get_post( (int) $rest->post_id ) );
		$this->assertIsArray( $manager->get( (int) $rest->id )->get_meta( Classified_Manager::PENDING_EDIT ), 'Unchanged: still waits.' );
		Classified_Meta_Box::get_instance()->update_classified_rest_data( array( 'contact_name' => 'Front desk' ), get_post( (int) $rest->post_id ) );
		$this->assertEmpty( $manager->get( (int) $rest->id )->get_meta( Classified_Manager::PENDING_EDIT ) );

		// A title change in the post editor: same rule; approve() swapping an edit in is exempt.
		$titled = $this->live( 'Title lamp' );
		$manager->update_by_seller( (int) $titled->id, array( 'title' => 'Seller version' ) );
		wp_update_post( array( 'ID' => (int) $titled->post_id, 'post_title' => 'Admin title' ) );
		$this->assertEmpty( $manager->get( (int) $titled->id )->get_meta( Classified_Manager::PENDING_EDIT ) );
		$approved = $this->live( 'Approved lamp' );
		$manager->update_by_seller( (int) $approved->id, array( 'title' => 'Seller version' ) );
		$this->assertTrue( $manager->approve( (int) $approved->id ) );
		$this->assertSame( 'Seller version', $manager->get( (int) $approved->id )->get_title() );
	}

	/** The post editor's category, location, image and gallery saves follow the same rule. */
	public function test_the_post_editor_terms_and_image_drop_the_held_edit_only_on_a_real_change(): void {
		$manager = Classified_Manager::get_instance();
		$cat     = (int) wp_insert_term( 'Editor cat ' . wp_generate_password( 6, false ), Classified_Manager::TAXONOMY_CATEGORY )['term_id'];
		$loc     = (int) wp_insert_term( 'Editor loc ' . wp_generate_password( 6, false ), Classified_Manager::TAXONOMY_LOCATION )['term_id'];
		$held    = array(
			'title'       => 'Seller version',
			'categories'  => array( $cat ),
			'location_id' => $loc,
			'image_id'    => 7,
			'gallery_ids' => array( 7 ),
		);
		$waiting = function ( string $title ) use ( $manager, $held ) {
			$listing = $this->live( $title );
			$listing->update_meta( Classified_Manager::PENDING_EDIT, $held );
			return $listing;
		};
		$edit    = static fn( $listing ) => $manager->get( (int) $listing->id )->get_meta( Classified_Manager::PENDING_EDIT );

		// The same categories saved again: still waits. A new one: dropped.
		$terms = $waiting( 'Terms lamp' );
		$same  = wp_get_object_terms( (int) $terms->post_id, Classified_Manager::TAXONOMY_CATEGORY, array( 'fields' => 'ids' ) );
		wp_set_object_terms( (int) $terms->post_id, array_reverse( array_map( 'intval', $same ) ), Classified_Manager::TAXONOMY_CATEGORY );
		$this->assertSame( $held, $edit( $terms ), 'Unchanged categories: still waits.' );
		wp_set_object_terms( (int) $terms->post_id, array( $cat ), Classified_Manager::TAXONOMY_CATEGORY );
		$this->assertEmpty( $edit( $terms ), 'Category changed: an approve must not bring the seller\'s back.' );

		$location = $waiting( 'Location lamp' );
		wp_set_object_terms( (int) $location->post_id, array( $loc ), Classified_Manager::TAXONOMY_LOCATION );
		$this->assertEmpty( $edit( $location ) );

		// The same image saved again is no change (WordPress fires nothing); a new one drops it.
		$image = $waiting( 'Image lamp' );
		update_post_meta( (int) $image->post_id, '_thumbnail_id', 3 );
		$this->assertEmpty( $edit( $image ) );
		$image->update_meta( Classified_Manager::PENDING_EDIT, $held );
		update_post_meta( (int) $image->post_id, '_thumbnail_id', 3 );
		$this->assertSame( $held, $edit( $image ), 'Same image again: still waits.' );

		$gallery = $waiting( 'Gallery lamp' );
		update_post_meta( (int) $gallery->post_id, '_wbam_gallery_ids', array( 3, 4 ) );
		$this->assertEmpty( $edit( $gallery ) );

		// approve() applying the held edit's terms, image and gallery is not an admin change.
		$approved = $waiting( 'Approved terms lamp' );
		$seen     = null;
		$look     = static function ( $classified ) use ( &$seen ) {
			$seen = $classified->get_meta( Classified_Manager::PENDING_EDIT );
		};
		add_action( 'wbam_classified_updated', $look ); // After update() set the terms, image and gallery.
		$this->assertTrue( $manager->approve( (int) $approved->id ) );
		remove_action( 'wbam_classified_updated', $look );
		$this->assertSame( $held, $seen, 'Applying the edit did not drop it mid-way; approve() deletes it by value.' );
		$after = $manager->get( (int) $approved->id );
		$this->assertSame( 'Seller version', $after->get_title() );
		$this->assertSame( array( $cat ), array_map( 'intval', wp_get_object_terms( (int) $after->post_id, Classified_Manager::TAXONOMY_CATEGORY, array( 'fields' => 'ids' ) ) ) );
		$this->assertEmpty( $after->get_meta( Classified_Manager::PENDING_EDIT ) );
	}

	/** A rejected, refunded listing paid for again is a resubmission, not a new listing. */
	public function test_a_funded_resubmission_fires_the_resubmitted_notice(): void {
		$manager = Classified_Manager::get_instance();
		$this->fund( 500 );
		$listing = $this->send( 'Resubmit lamp' );
		$this->assertTrue( $manager->reject( (int) $listing->id, 'Photos' ) );
		$this->drain();
		$this->assertSame( 'awaiting_payment', $manager->update_by_seller( (int) $listing->id, array( 'title' => 'Resubmit lamp, new photos' ) )->status );

		$created     = did_action( 'wbam_classified_created' );
		$resubmitted = did_action( 'wbam_classified_resubmitted' );
		$this->fund( 500 );

		$this->assertSame( 'pending', $manager->get( (int) $listing->id )->status );
		$this->assertSame( $created, did_action( 'wbam_classified_created' ), 'Not announced as a new listing.' );
		$this->assertSame( $resubmitted + 1, did_action( 'wbam_classified_resubmitted' ), 'The owner is told it is back for review, once.' );
		$this->assertSame( array(), Revenue_Query::billing_mismatches() );
	}

	/** Item 11: approving v1 keeps a v2 the seller saved meanwhile. */
	public function test_approve_deletes_only_the_edit_it_approved(): void {
		$manager = Classified_Manager::get_instance();
		$listing = $this->live( 'Version bike' );
		$manager->update_by_seller( (int) $listing->id, array( 'title' => 'Version bike v1' ) );

		$v2   = array( 'title' => 'Version bike v2' );
		$save = static function ( $classified ) use ( &$save, $v2 ) {
			remove_action( 'wbam_classified_updated', $save );
			$classified->update_meta( Classified_Manager::PENDING_EDIT, $v2 );
		};
		add_action( 'wbam_classified_updated', $save );
		$this->assertTrue( $manager->approve( (int) $listing->id ) );

		$after = $manager->get( (int) $listing->id );
		$this->assertSame( 'Version bike v1', $after->get_title() );
		$this->assertSame( $v2, $after->get_meta( Classified_Manager::PENDING_EDIT ), 'v2 still waits for review.' );
	}

	/** Item 11: expiry, sale and a direct edit drop a held edit. */
	public function test_held_edits_do_not_come_back(): void {
		$manager = Classified_Manager::get_instance();

		$expired = $this->live( 'Held expire' );
		$manager->update_by_seller( (int) $expired->id, array( 'title' => 'Stale' ) );
		$this->assertTrue( $manager->expire( (int) $expired->id ) );
		$this->assertEmpty( $manager->get( (int) $expired->id )->get_meta( Classified_Manager::PENDING_EDIT ) );

		$sold = $this->live( 'Held sold' );
		$manager->update_by_seller( (int) $sold->id, array( 'title' => 'Stale' ) );
		$this->assertNotWPError( $manager->mark_sold( (int) $sold->id ) );
		$this->assertEmpty( $manager->get( (int) $sold->id )->get_meta( Classified_Manager::PENDING_EDIT ) );

		$direct = $this->live( 'Held direct' );
		$manager->update_by_seller( (int) $direct->id, array( 'title' => 'Stale' ) );
		$this->set_review( false );
		$manager->update_by_seller( (int) $direct->id, array( 'title' => 'Fresh' ) );
		$after = $manager->get( (int) $direct->id );
		$this->assertSame( 'Fresh', $after->get_title() );
		$this->assertEmpty( $after->get_meta( Classified_Manager::PENDING_EDIT ), 'An approve later must not bring "Stale" back.' );
	}

	/** Item 12: expire() leaves a sold listing alone. */
	public function test_expire_rechecks_the_status(): void {
		$manager = Classified_Manager::get_instance();
		$listing = $this->live( 'Sold before expiry' );
		$this->assertNotWPError( $manager->mark_sold( (int) $listing->id ) );

		$this->assertWPError( $manager->expire( (int) $listing->id ) );
		$this->assertSame( 'sold', $manager->get( (int) $listing->id )->status );
	}

	/** Item 12: the Featured-expiry cron waits for the lock its page-load path holds. */
	public function test_featured_expiry_cron_takes_the_lock(): void {
		global $wpdb;
		$listing = $this->live( 'Featured lock' );
		$this->assertTrue( Classified_Manager::get_instance()->add_upgrades( (int) $listing->id, array( 'featured' ) ) );
		$wpdb->update( $wpdb->prefix . 'wbam_classified_upgrades', array( 'expires_at' => gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) ), array( 'classified_id' => (int) $listing->id ) ); // phpcs:ignore WordPress.DB

		$other = new \wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$lock  = substr( $wpdb->prefix . 'wbam_cron_wbam_expire_upgrades', 0, 64 );
		$this->assertSame( '1', (string) $other->get_var( $other->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) );

		( new \ReflectionClass( Cron_Manager::class ) )->newInstanceWithoutConstructor()->expire_upgrades();
		$this->assertSame( 'featured', Classified_Manager::get_instance()->get( (int) $listing->id )->listing_type, 'Another worker holds the lock: this run does nothing.' );

		$other->query( $other->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		$other->close();
		( new \ReflectionClass( Cron_Manager::class ) )->newInstanceWithoutConstructor()->expire_upgrades();
		$this->assertSame( 'standard', Classified_Manager::get_instance()->get( (int) $listing->id )->listing_type );
	}
}
