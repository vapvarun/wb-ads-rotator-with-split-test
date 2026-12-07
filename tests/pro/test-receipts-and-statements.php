<?php
/**
 * Card 10578412387: a receipt per money event and a delivery statement per
 * campaign, opened by the owner, an admin or a signed share link only.
 *
 * Fails on the old code: there was no receipt, no statement and no link.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM\Core\Analytics_Rollup;
use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Core\Revenue_Ledger;
use WBAM_Pro\Core\Settings_Helper;
use WBAM_Pro\Modules\Advertisers\Advertiser_Documents;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Analytics\Analytics_Scope;
use WBAM_Pro\Modules\Campaigns\Campaign_Manager;

/**
 * @group pro
 */
class Test_Receipts_And_Statements extends Pro_Test_Case {

	private int $user;
	private int $other_user;
	private int $advertiser;
	private string $email;

	public function set_up(): void {
		parent::set_up();
		$this->snapshot_options( array( 'wbam_pro_settings' ) );
		Settings_Helper::update( 'payment_instructions', 'Pay to Example Bank 1234.' );

		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_revenue" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_analytics" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_analytics_daily" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		delete_option( Analytics_Rollup::ROLLED_OPTION );
		wp_cache_flush();

		$this->email      = 'buyer-' . wp_generate_password( 8, false ) . '@example.com';
		$this->user       = (int) self::factory()->user->create(
			array(
				'role'       => 'subscriber',
				'user_email' => $this->email,
			)
		);
		$this->other_user = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$manager          = Advertiser_Manager::get_instance();
		$this->advertiser = (int) $manager->get_or_create( $this->user )->id;
		$manager->get_or_create( $this->other_user );
		$manager->update_status( $this->advertiser, 'active' );
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'wbam_advertisers',
			array(
				'company_name' => 'Acme Ltd',
				// The Profile's "About your business" text lives in this column; a receipt never prints it (matrix B21).
				'address'      => 'We sell widgets.',
			),
			array( 'id' => $this->advertiser )
		);
		update_user_meta(
			$this->user,
			'wbam_profile_extra',
			array(
				'address_line1' => '1 Main St',
				'city'          => 'Springfield',
				'country'       => 'US',
			)
		);
		Credits_Bridge::save_billing(
			$this->user,
			array(
				'billing_first_name' => 'Ann',
				'billing_last_name'  => 'Buyer',
			)
		);
	}

	public function tear_down(): void {
		unset( $_GET['tab'], $_GET['receipt'], $_GET['statement'], $_GET['expires'], $_GET['sig'] );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	private function last_entry_id(): int {
		$rows = Credits_Bridge::query_ledger(
			array(
				'user_id' => $this->user,
				'limit'   => 1,
			)
		);
		return (int) $rows[0]->id;
	}

	private function receipt( int $id ): array {
		return Advertiser_Documents::receipt_data( Credits_Bridge::get_ledger_entry( $id ) );
	}

	public function test_receipt_for_every_ledger_shape(): void {
		$ad = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad' ) );

		// Paid top-up through a gateway.
		\Wbcom\Credits\Credits::topup( 'wbam-pro', $this->user, 5000, 'gateway:stripe:cs_test_1' );
		$topup = $this->last_entry_id();
		Revenue_Ledger::record( $topup, $this->advertiser, Revenue_Ledger::SOURCE_TOPUP, 0, 5000 );

		// Bank transfer the owner marked paid (card H).
		$this->assertTrue( Advertiser_Manager::get_instance()->adjust_balance( $this->advertiser, 100, 'Bank transfer WBAM-1-ABCD', Revenue_Ledger::SOURCE_OFFLINE_PAYMENT ) );
		$offline = $this->last_entry_id();

		// Complimentary grant.
		Advertiser_Manager::get_instance()->adjust_balance( $this->advertiser, 10, 'Welcome gift', Revenue_Ledger::SOURCE_COMPLIMENTARY_CREDIT );
		$gift = $this->last_entry_id();

		// Package held at submit, then released.
		$this->assertNotWPError( Credits_Bridge::charge( $this->advertiser, 49, $ad, 'Held for review: Spring ad', false, Revenue_Ledger::SOURCE_AD_PACKAGE ) );
		$held = $this->last_entry_id();
		$this->assertNotWPError( Credits_Bridge::credit( $this->advertiser, 49, $ad, 'Released: Spring ad not approved', Revenue_Ledger::SOURCE_AD_PACKAGE ) );
		$released = $this->last_entry_id();

		$cases = array(
			$topup    => array( 'Card payment (Stripe)', 'Stripe', '$50.00', 'Added to your Balance' ),
			$offline  => array( 'Bank transfer WBAM-1-ABCD', 'Bank transfer', '$100.00', 'Added to your Balance' ),
			$gift     => array( 'Welcome gift', 'Complimentary', '$10.00', 'Added to your Balance' ),
			// The title says Held / Released; the line is what it was for (QA Z2).
			$held     => array( 'Spring ad', 'Your Balance', '$49.00', 'Held from your Balance' ),
			$released => array( 'Spring ad not approved', 'Your Balance', '$49.00', 'Back to your Balance' ),
		);

		foreach ( $cases as $id => list( $line, $method, $amount, $total ) ) {
			$r = $this->receipt( $id );
			$this->assertSame( 'R-' . $id, $r['number'] );
			$this->assertSame( $line, $r['description'], "Line for R-$id says what it was for." );
			$this->assertSame( $method, $r['method'], "Method for R-$id." );
			$this->assertSame( $amount, $r['amount'] );
			$this->assertSame( $total, $r['total_label'] );
			$this->assertSame( 'Acme Ltd', $r['buyer']['name'] );
			$this->assertSame( "Ann Buyer\n1 Main St\nSpringfield\nUnited States", $r['buyer']['address'], 'The To block is the billing details, not the business blurb.' );
			$this->assertSame( $this->email, $r['buyer']['email'] );
			$this->assertArrayNotHasKey( 'note', $r, 'A receipt has no note (owner decision: instructions only where someone pays).' );
			$this->assertNotSame( '', $r['date'] );
		}

		// The date is the site's time zone, not UTC.
		update_option( 'timezone_string', 'Asia/Kolkata' );
		$entry = Credits_Bridge::get_ledger_entry( $offline );
		$this->assertSame( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $entry->get_created_at() . ' UTC' ) ), $this->receipt( $offline )['date'] );
		update_option( 'timezone_string', '' );

		// Seller block and the rendered page.
		wp_set_current_user( $this->user );
		$_GET = array(
			'tab'     => 'wallet',
			'receipt' => (string) $offline,
		);
		$html = Advertiser_Documents::render_in_dashboard( false, 'wbam_advertiser_dashboard' );
		$this->assertStringContainsString( 'R-' . $offline, $html );
		$this->assertStringContainsString( esc_html( get_bloginfo( 'name' ) ), $html );
		$this->assertStringContainsString( esc_html( get_option( 'admin_email' ) ), $html );
		$this->assertStringContainsString( 'Bank transfer WBAM-1-ABCD', $html );
		$this->assertStringNotContainsString( 'Pay to Example Bank 1234.', $html, 'Payment instructions are not on a receipt.' );
	}

	/**
	 * Card 10579127387: a receipt is a usable invoice. The seller block
	 * prints the business name, address and VAT number from the SDK's
	 * checkout settings; the buyer block prints the VAT number checkout
	 * collected; an address given at checkout (Review's billing block, no
	 * Profile address yet) is the Profile's and the receipt's. Fails on the
	 * old code: none of the three were read.
	 */
	public function test_receipt_prints_seller_and_buyer_tax_details_and_the_checkout_address(): void {
		delete_user_meta( $this->user, 'wbam_profile_extra' );
		update_option(
			\Wbcom\Credits\Gateways\Checkout_Settings::option_name( Credits_Bridge::SLUG ),
			array(
				'seller_name'    => 'Example Media Ltd',
				'seller_address' => "5 Market St\nAustin TX",
				'seller_tax_id'  => 'GB123456789',
			)
		);
		// What the SDK checkout saves from Review's billing block.
		\Wbcom\Credits\Billing::save(
			$this->user,
			array(
				'billing_gst'       => 'DE999',
				'billing_address_1' => '9 Oak Ave',
				'billing_city'      => 'Austin',
				'billing_postcode'  => '73301',
				'billing_country'   => 'US',
			),
			Credits_Bridge::SLUG
		);

		$details = Credits_Bridge::billing_details( $this->user );
		$this->assertSame( '9 Oak Ave', $details['billing_address_1'], 'The checkout address is the Profile address.' );

		\Wbcom\Credits\Credits::topup( 'wbam-pro', $this->user, 5000, 'gateway:stripe:cs_test_2' );
		$id = $this->last_entry_id();
		$r  = $this->receipt( $id );
		$this->assertSame( 'DE999', $r['buyer']['tax_id'] );
		$this->assertStringContainsString( '9 Oak Ave', $r['buyer']['address'] );

		wp_set_current_user( $this->user );
		$_GET = array(
			'tab'     => 'wallet',
			'receipt' => (string) $id,
		);
		$html = Advertiser_Documents::render_in_dashboard( false, 'wbam_advertiser_dashboard' );
		$this->assertStringContainsString( 'Example Media Ltd', $html );
		$this->assertStringContainsString( '5 Market St', $html );
		$this->assertStringContainsString( 'VAT / GST number: GB123456789', $html );
		$this->assertStringContainsString( 'VAT / GST number: DE999', $html );
		delete_option( \Wbcom\Credits\Gateways\Checkout_Settings::option_name( Credits_Bridge::SLUG ) );
	}

	/**
	 * Card 10579127387, QA's receipt address fix: with no Profile address
	 * the billing block asks for it (optional, posted with the checkout);
	 * with one, it goes as hidden fields and is never asked twice.
	 */
	public function test_billing_block_asks_for_the_address_only_when_the_profile_has_none(): void {
		$advertiser = Advertiser_Manager::get_instance()->get( $this->advertiser );
		$render     = static function () use ( $advertiser ) {
			ob_start();
			include WBAM_PRO_PATH . 'templates/portal/partials/billing-fields.php';
			return (string) ob_get_clean();
		};

		$with = $render();
		$this->assertMatchesRegularExpression( '/type="hidden" name="billing\[billing_address_1\]" value="1 Main St"/', $with );
		$this->assertStringNotContainsString( 'id="wbam-billing-address-1"', $with );

		delete_user_meta( $this->user, 'wbam_profile_extra' );
		$without = $render();
		$this->assertStringContainsString( 'id="wbam-billing-address-1" name="billing[billing_address_1]"', $without );
		$this->assertStringContainsString( 'name="billing[billing_postcode]"', $without );
		$this->assertStringContainsString( ' open>', $without, 'The block opens so the address is seen.' );
	}

	/**
	 * QA's rule (card 10579127387): the address is required only when the
	 * seller has a VAT number. The SDK checkout refuses what
	 * Billing::missing() lists, so the server and the form agree.
	 */
	public function test_address_is_required_only_when_the_seller_has_a_vat_number(): void {
		delete_user_meta( $this->user, 'wbam_profile_extra' );
		$option     = \Wbcom\Credits\Gateways\Checkout_Settings::option_name( Credits_Bridge::SLUG );
		$advertiser = Advertiser_Manager::get_instance()->get( $this->advertiser );
		$render     = static function () use ( $advertiser ) {
			ob_start();
			include WBAM_PRO_PATH . 'templates/portal/partials/billing-fields.php';
			return (string) ob_get_clean();
		};
		$no_address = array(
			'billing_first_name' => 'Ann',
			'billing_last_name'  => 'Buyer',
			'billing_email'      => 'a@example.com',
			'billing_country'    => 'US',
		);

		delete_option( $option );
		$this->assertSame( array(), \Wbcom\Credits\Billing::missing( $no_address, Credits_Bridge::SLUG ), 'No seller VAT number: checkout takes no address.' );
		$this->assertStringNotContainsString( 'name="billing[billing_address_1]" value="" autocomplete="address-line1" required', $render() );

		update_option( $option, array( 'seller_tax_id' => 'GB123' ) );
		$missing = \Wbcom\Credits\Billing::missing( $no_address, Credits_Bridge::SLUG );
		$this->assertSame( array( 'billing_address_1', 'billing_city', 'billing_postcode' ), array_values( array_intersect( $missing, array( 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state', 'billing_postcode' ) ) ) );
		$html = $render();
		$this->assertStringContainsString( 'name="billing[billing_address_1]" value="" autocomplete="address-line1" required', $html );
		$this->assertStringContainsString( 'name="billing[billing_state]" value="" autocomplete="address-level1">', $html, 'State stays optional.' );

		// A Profile address is sent hidden, not asked again, and satisfies the rule.
		update_user_meta( $this->user, 'wbam_profile_extra', array( 'address_line1' => '1 Main St', 'city' => 'Springfield', 'postal_code' => '62701', 'country' => 'US' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertMatchesRegularExpression( '/type="hidden" name="billing\[billing_postcode\]" value="62701"/', $render() );
		$this->assertSame( array(), Credits_Bridge::billing_missing( $this->user ) );
		delete_option( $option );
	}

	/**
	 * Invoice numbers (card 10579127387): one per-site sequence, issued
	 * when a receipt is first shown, never reassigned when shown again.
	 */
	public function test_invoice_numbers_are_sequential_unique_and_kept(): void {
		delete_option( Advertiser_Documents::INVOICE_SEQ_OPTION );
		\Wbcom\Credits\Credits::topup( 'wbam-pro', $this->user, 1000, 'one' );
		$first = $this->last_entry_id();
		\Wbcom\Credits\Credits::topup( 'wbam-pro', $this->user, 2000, 'two' );
		$second = $this->last_entry_id();

		$a = $this->receipt( $first )['invoice'];
		$b = $this->receipt( $second )['invoice'];
		$this->assertSame( 'INV-1', $a );
		$this->assertSame( 'INV-2', $b, 'Two receipts issued one after the other never share a number.' );
		$this->assertSame( $a, $this->receipt( $first )['invoice'], 'Shown again, a receipt keeps its number.' );
		wp_cache_flush();
		$this->assertSame( $b, $this->receipt( $second )['invoice'] );
		$this->assertSame( '2', (string) get_option( Advertiser_Documents::INVOICE_SEQ_OPTION ), 'Re-renders do not move the counter.' );

		wp_set_current_user( $this->user );
		$_GET = array(
			'tab'     => 'wallet',
			'receipt' => (string) $first,
		);
		$html = Advertiser_Documents::render_in_dashboard( false, 'wbam_advertiser_dashboard' );
		$this->assertStringContainsString( 'INV-1', $html );
		$this->assertStringContainsString( 'No tax charged.', $html );
	}

	public function test_only_the_owner_and_admins_open_documents_by_id(): void {
		$this->assertTrue( Advertiser_Manager::get_instance()->adjust_balance( $this->advertiser, 100, 'Bank transfer WBAM-1-ABCD', Revenue_Ledger::SOURCE_OFFLINE_PAYMENT ) );
		$id       = $this->last_entry_id();
		$campaign = $this->campaign();

		wp_set_current_user( 0 );
		$this->assertSame( 'login', Advertiser_Documents::access( 'receipt', $id )[0] );

		wp_set_current_user( $this->other_user );
		$this->assertSame( array( 'denied', null ), Advertiser_Documents::access( 'receipt', $id ) );
		$this->assertSame( array( 'denied', null ), Advertiser_Documents::access( 'statement', $campaign ) );
		$_GET = array(
			'tab'     => 'wallet',
			'receipt' => (string) $id,
		);
		$html = Advertiser_Documents::render_in_dashboard( false, 'wbam_advertiser_dashboard' );
		$this->assertStringNotContainsString( 'WBAM-1-ABCD', $html, 'Another advertiser never sees the receipt.' );
		$this->assertStringContainsString( 'This page is not available', $html );

		wp_set_current_user( $this->user );
		$this->assertSame( 'ok', Advertiser_Documents::access( 'receipt', $id )[0] );
		$this->assertSame( 'ok', Advertiser_Documents::access( 'statement', $campaign )[0] );

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 'ok', Advertiser_Documents::access( 'receipt', $id )[0] );
		$this->assertSame( 'ok', Advertiser_Documents::access( 'statement', $campaign )[0] );
	}

	public function test_share_link_valid_expired_and_forged(): void {
		$page = (int) self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '[wbam_advertiser_dashboard]',
			)
		);
		update_option( 'wbam_page_advertiser_dashboard', $page );
		wp_cache_flush(); // The page lookup is cached once per request.
		$this->assertTrue( Advertiser_Manager::get_instance()->adjust_balance( $this->advertiser, 100, 'Bank transfer WBAM-1-ABCD', Revenue_Ledger::SOURCE_OFFLINE_PAYMENT ) );
		$id = $this->last_entry_id();

		wp_parse_str( (string) wp_parse_url( Advertiser_Documents::share_url( 'receipt', $id ), PHP_URL_QUERY ), $q );
		$this->assertSame( (string) $id, $q['receipt'] );
		$expires = (int) $q['expires'];
		$this->assertEqualsWithDelta( time() + 30 * DAY_IN_SECONDS, $expires, 5 );

		wp_set_current_user( 0 );
		$this->assertSame( 'ok', Advertiser_Documents::access( 'receipt', $id, $expires, $q['sig'] )[0], 'Valid link, nobody signed in.' );

		// Forged: wrong signature, another id, a later expiry, the statement type.
		$this->assertSame( 'expired', Advertiser_Documents::access( 'receipt', $id, $expires, str_repeat( 'a', 64 ) )[0] );
		$this->assertSame( 'expired', Advertiser_Documents::access( 'receipt', $id + 1, $expires, $q['sig'] )[0] );
		$this->assertSame( 'expired', Advertiser_Documents::access( 'receipt', $id, $expires + 60, $q['sig'] )[0] );
		$this->assertSame( 'expired', Advertiser_Documents::access( 'statement', $id, $expires, $q['sig'] )[0] );

		// Expired: correctly signed, but in the past.
		$sign = new \ReflectionMethod( Advertiser_Documents::class, 'signature' );
		$past = time() - 10;
		$this->assertSame( 'expired', Advertiser_Documents::access( 'receipt', $id, $past, $sign->invoke( null, 'receipt', $id, $past ) )[0] );

		$_GET = array(
			'tab'     => 'wallet',
			'receipt' => (string) $id,
			'expires' => (string) $past,
			'sig'     => $sign->invoke( null, 'receipt', $id, $past ),
		);
		$html = Advertiser_Documents::render_in_dashboard( false, 'wbam_advertiser_dashboard' );
		$this->assertStringContainsString( 'This link is not valid or has expired', $html );
		$this->assertStringNotContainsString( 'WBAM-1-ABCD', $html );
	}

	private function campaign(): int {
		$ad = (int) self::factory()->post->create(
			array(
				'post_type'   => 'wbam-ad',
				'post_author' => $this->user,
				'post_status' => 'publish',
			)
		);
		update_post_meta( $ad, '_wbam_advertiser_id', $this->advertiser );
		update_post_meta( $ad, '_wbam_placements', array( 'sidebar' ) );

		$campaign = Campaign_Manager::get_instance()->create(
			array(
				'advertiser_id' => $this->advertiser,
				'name'          => 'Spring',
				'pricing_model' => 'flat',
				'budget'        => 0,
				'status'        => 'draft',
				'ad_id'         => $ad,
			)
		);
		$this->assertNotWPError( $campaign );
		update_post_meta( $ad, '_wbam_campaign_id', (int) $campaign->id );

		return (int) $campaign->id;
	}

	public function test_statement_equals_the_rollup_and_the_campaign_counter(): void {
		global $wpdb;
		$id       = $this->campaign();
		$campaign = Campaign_Manager::get_instance()->get( $id );
		$ad       = (int) $campaign->ad_id;

		// Ran from 6 days ago to 2 days ago; one event 9 days ago is outside.
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'wbam_campaigns',
			array(
				'start_date'        => gmdate( 'Y-m-d H:i:s', time() - 6 * DAY_IN_SECONDS ),
				'end_date'          => gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ),
				'status'            => 'completed',
				// Billing counted one view analytics did not record (S-15).
				'impressions'       => 8,
				'clicks'            => 2,
				'impressions_limit' => 1000,
			),
			array( 'id' => $id )
		);
		foreach ( array( 5 => array( 3, 1 ), 3 => array( 4, 1 ), 9 => array( 50, 9 ) ) as $days_ago => list( $imp, $clk ) ) {
			foreach ( array_merge( array_fill( 0, $imp, 'impression' ), array_fill( 0, $clk, 'click' ) ) as $i => $type ) {
				$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$wpdb->prefix . 'wbam_analytics',
					array(
						'ad_id'       => $ad,
						'campaign_id' => $id,
						'event_type'  => $type,
						'placement'   => 'sidebar',
						'ip_hash'     => md5( $days_ago . $type . $i ),
						'created_at'  => gmdate( 'Y-m-d 12:00:00', time() - $days_ago * DAY_IN_SECONDS ),
					)
				);
			}
		}
		\Wbcom\Credits\Credits::topup( 'wbam-pro', $this->user, 10000, 'seed' );
		$this->assertNotWPError( Credits_Bridge::charge( $this->advertiser, 49, $ad, 'Held for review: Spring', false, Revenue_Ledger::SOURCE_AD_PACKAGE ) );
		wp_cache_flush();

		$campaign = Campaign_Manager::get_instance()->get( $id );
		$data     = Advertiser_Documents::statement_data( $campaign );
		list( $start, $end ) = Advertiser_Documents::statement_days( $campaign );
		$rollup   = Analytics_Rollup::totals( $start, $end, array( 'scope_sql' => Analytics_Scope::campaign_where( $id ) ) );

		// One source: the headline equals the daily table (QA bounce, S-15 read 6 over a table of 5).
		$this->assertSame( $data['daily_total']['impressions'], $data['delivered'], 'Headline impressions equal the daily total.' );
		$this->assertSame( $data['daily_total']['clicks'], $data['clicks'] );
		$this->assertSame( $data['daily_total']['ctr'], $data['ctr'] );
		$this->assertSame( 7, $data['delivered'] );
		$this->assertSame( 28.57, $data['ctr'] );
		$this->assertSame( 8, $data['billed'], 'What billing counted toward the package is its own figure.' );
		$this->assertSame( 1000, $data['promised'] );
		$this->assertSame( $rollup['impressions'], $data['daily_total']['impressions'], 'Daily table equals the Analytics reader.' );
		$this->assertSame( $rollup['clicks'], $data['daily_total']['clicks'] );
		$this->assertSame( 7, $data['daily_total']['impressions'], 'The event outside the run is not counted.' );
		$this->assertSame( 2, $data['daily_total']['clicks'] );
		$this->assertSame( 7, array_sum( array_column( $data['daily'], 'impressions' ) ) );
		$this->assertCount( 2, $data['daily'] );
		$this->assertSame( Campaign_Manager::get_instance()->money( array( $campaign ) )[ $id ]['paid'], $data['charged'] );
		$this->assertSame( 49.0, $data['charged'], 'Amount charged is what the ledger held for the package.' );
		$this->assertSame( array( wbam_pro_get_placement_label( 'sidebar' ) ), $data['placements'] );
		$this->assertSame( 'S-' . $id, $data['number'] );

		wp_set_current_user( $this->user );
		$_GET = array(
			'tab'       => 'campaigns',
			'statement' => (string) $id,
		);
		$html = Advertiser_Documents::render_in_dashboard( false, 'wbam_advertiser_dashboard' );
		$this->assertStringContainsString( 'S-' . $id, $html );
		$this->assertStringContainsString( '$49.00', $html );
		$this->assertStringContainsString( 'Acme Ltd', $html );
		$this->assertStringContainsString( '8 of 1,000 views counted', $html );
		$this->assertStringContainsString( 'The package count is what billing counted.', $html, 'The two figures are labelled when they differ.' );
		$this->assertStringNotContainsString( 'Amount charged', $html, 'The list words: Paid and Held (matrix D6).' );
		$this->assertSame( 49.0, $data['spent'] );

		// Still waiting for review: a flat package is Held, not charged (matrix D6).
		global $wpdb;
		$wpdb->update( $wpdb->prefix . 'wbam_campaigns', array( 'status' => 'pending', 'pricing_model' => 'flat' ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_flush();
		$pending = Advertiser_Documents::statement_data( Campaign_Manager::get_instance()->get( $id ) );
		$this->assertSame( array( 0.0, 49.0 ), array( $pending['spent'], $pending['held'] ) );
		$html = Advertiser_Documents::render_in_dashboard( false, 'wbam_advertiser_dashboard' );
		$this->assertMatchesRegularExpression( '#Held</dt>\s*<dd[^>]*>\$49\.00#', $html );

		// A managed account's statement carries no money at all (matrix B4).
		$wpdb->update( $wpdb->prefix . 'wbam_advertisers', array( 'billing_mode' => 'managed' ), array( 'id' => $this->advertiser ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_flush();
		$html = Advertiser_Documents::render_in_dashboard( false, 'wbam_advertiser_dashboard' );
		$this->assertStringNotContainsString( '$49.00', $html );
	}
}
