<?php
/**
 * QA's owner decisions for cards 10579127697, 10579127821 and 10579127496:
 * a review capability for moderation only, blocked words and domains, the
 * "ends in 3 days" email once per order, the weekly report on for new
 * accounts with a signed turn-off, Send test for each email, top-up limits
 * as one rule, and a managed order's amount due with Mark paid.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Core\Installer;
use WBAM_Pro\Core\Revenue_Ledger;
use WBAM_Pro\Core\Settings_Helper;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;
use WBAM_Pro\Modules\Campaigns\Campaign_Manager;
use WBAM_Pro\Modules\Classifieds\Classified_Manager;
use WBAM_Pro\Modules\Notifications\Email_Notifications;

/**
 * @group pro
 */
class Test_Owner_Decisions_3_2_0 extends Pro_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->snapshot_options( array( 'wbam_pro_settings', 'wbam_page_advertiser_dashboard' ) );
		add_filter( 'wbcom_credits_active_slug', array( $this, 'slug' ) );
	}

	public function tear_down(): void {
		remove_filter( 'wbcom_credits_active_slug', array( $this, 'slug' ) );
		parent::tear_down();
	}

	public function slug(): string {
		return Credits_Bridge::SLUG;
	}

	private function advertiser( string $mode = 'self_serve' ): object {
		$user       = (int) self::factory()->user->create( array( 'user_email' => wp_generate_password( 6, false ) . '@example.com' ) );
		$manager    = Advertiser_Manager::get_instance();
		$advertiser = $manager->get_or_create( $user );
		$manager->update( (int) $advertiser->id, array( 'billing_mode' => $mode ) );
		$manager->update_status( (int) $advertiser->id, 'active' );
		return $manager->get( (int) $advertiser->id );
	}

	private function order( object $advertiser, array $over = array() ): object {
		global $wpdb;
		$ad = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_title' => 'Order ad' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'wbam_campaigns',
			array_merge(
				array(
					'advertiser_id'  => (int) $advertiser->id,
					'ad_id'          => $ad,
					'name'           => 'Order ' . $ad,
					'status'         => 'active',
					'pricing_model'  => 'flat',
					'budget'         => 100,
					'price_per_unit' => 0,
					'start_date'     => gmdate( 'Y-m-d H:i:s', time() - 10 * DAY_IN_SECONDS ),
					'end_date'       => gmdate( 'Y-m-d H:i:s', time() + 2 * DAY_IN_SECONDS ),
				),
				$over
			)
		);
		return Campaign_Manager::get_instance()->get( (int) $wpdb->insert_id );
	}

	// 1. Review capability (card 10579127697).

	public function test_review_capability_gates_moderation_only(): void {
		$this->assertTrue( get_role( 'administrator' )->has_cap( Installer::REVIEW_CAP ), 'Administrator gets it on install/upgrade.' );

		$editor = (int) self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor );
		$this->assertFalse( current_user_can( Installer::REVIEW_CAP ), 'Editor has no review rights until given them.' );

		get_user_by( 'id', $editor )->add_cap( Installer::REVIEW_CAP );
		wp_set_current_user( 0 );
		wp_set_current_user( $editor );
		$this->assertTrue( current_user_can( Installer::REVIEW_CAP ) );
		global $submenu;
		$submenu = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- test rebuilds the menu.
		set_current_screen( 'dashboard' );
		( new \WBAM_Pro\Core\Pro_Admin() )->add_menu_items();
		$slugs = wp_list_pluck( (array) ( $submenu['edit.php?post_type=wbam-ad'] ?? array() ), 2 );
		$this->assertContains( 'wbam-submissions', $slugs, 'A reviewer reaches Ad Submissions.' );
		$this->assertNotContains( 'wbam-campaigns', $slugs, 'Money screens stay manage_options.' );
		$this->assertNotContains( 'wbam-settings', $slugs );
		$this->assertFalse( current_user_can( 'manage_options' ) );
	}

	// 2. Blocked words and domains (card 10579127697).

	public function test_blocked_words_and_domains_send_ads_and_listings_to_review(): void {
		Settings_Helper::update( 'blocked_terms', "casino\nrival.com" );

		$this->assertSame( 'casino', Settings_Helper::blocked_term( array( 'Best CASINO deals' ) ) );
		$this->assertSame( 'rival.com', Settings_Helper::blocked_term( array( 'https://www.rival.com/sale' ) ) );
		$this->assertSame( '', Settings_Helper::blocked_term( array( 'Casinos-free text about casinoland' ) ), 'Whole words only.' );
		$this->assertSame( '', Settings_Helper::blocked_term( array( 'Plain ad' ) ) );

		// An ad that would be approved on its own (house rule off, package without approval) waits.
		$this->assertSame( 'rival.com', Ad_Submission_Manager::blocked_term_in( array( 'title' => 'Hi', 'click_url' => 'https://rival.com' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$decide     = new \ReflectionMethod( Ad_Submission_Manager::class, 'determine_approval_status' );
		$advertiser = $this->advertiser();
		$package    = (object) array( 'requires_approval' => 0, 'price' => 10 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertSame( 'pending', $decide->invoke( Ad_Submission_Manager::get_instance(), $advertiser, $package, array( 'title' => 'casino night', 'ad_type' => 'image' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertSame( 'approved', $decide->invoke( Ad_Submission_Manager::get_instance(), $advertiser, $package, array( 'title' => 'Bake sale', 'ad_type' => 'image' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		// A listing too, with auto-approve on; the owner sees why, the seller is not told.
		update_option( 'wbam_pro_classifieds_settings', array_merge( Settings_Helper::get_classifieds(), array( 'require_approval' => false ) ) );
		$held = Classified_Manager::get_instance()->create( array( 'advertiser_id' => (int) $advertiser->id, 'title' => 'Sofa', 'description' => 'Also on rival.com' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertNotWPError( $held );
		$this->assertSame( 'pending', get_post_status( $held->post_id ) );
		$this->assertStringContainsString( 'rival.com', Settings_Helper::blocked_note( (int) $held->post_id ) );
		$this->assertSame( '', (string) $held->moderation_notes );
		$live = Classified_Manager::get_instance()->create( array( 'advertiser_id' => (int) $advertiser->id, 'title' => 'Chair', 'description' => 'Oak' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertSame( 'publish', get_post_status( $live->post_id ), 'No match: auto-approve still works.' );
	}

	// 3. "Ends in 3 days" (card 10579127821).

	public function test_ending_soon_email_goes_once_per_order_with_run_it_again(): void {
		update_option( 'wbam_page_advertiser_dashboard', (int) self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$advertiser = $this->advertiser();
		$soon       = $this->order( $advertiser );
		$later      = $this->order( $advertiser, array( 'end_date' => gmdate( 'Y-m-d H:i:s', time() + 10 * DAY_IN_SECONDS ) ) );

		$sent = array();
		$grab = static function ( $short, $atts ) use ( &$sent ) {
			$sent[] = $atts;
			return true;
		};
		add_filter( 'pre_wp_mail', $grab, 10, 2 );
		Email_Notifications::get_instance()->send_campaigns_ending_soon();
		Email_Notifications::get_instance()->send_campaigns_ending_soon(); // Once per order.
		remove_filter( 'pre_wp_mail', $grab, 10 );

		$this->assertCount( 1, $sent );
		$this->assertStringContainsString( 'ends on', $sent[0]['subject'] );
		$this->assertStringContainsString( 'Run it again', $sent[0]['message'] );
		$this->assertStringContainsString( 'ad_id=' . (int) $soon->ad_id, $sent[0]['message'] );
		$this->assertSame( '', (string) get_post_meta( (int) $later->ad_id, '_wbam_ending_notice', true ), 'Ten days out: not yet.' );
	}

	// 4. Weekly report on for new accounts, one-click off (card 10579127821).

	public function test_weekly_report_is_on_for_new_accounts_and_the_signed_link_turns_it_off(): void {
		$advertiser = $this->advertiser();
		$this->assertTrue( (bool) $advertiser->notification_settings['weekly_report'] );
		$this->assertContains( (int) $advertiser->id, Advertiser_Manager::get_instance()->get_weekly_report_subscribers() );

		parse_str( (string) wp_parse_url( Email_Notifications::weekly_report_off_url( (int) $advertiser->id ), PHP_URL_QUERY ), $query );
		$this->assertFalse( Email_Notifications::turn_off_weekly_report( (int) $query['advertiser'], 'forged' ), 'A forged link changes nothing.' );
		$this->assertTrue( (bool) Advertiser_Manager::get_instance()->get( (int) $advertiser->id )->notification_settings['weekly_report'] );

		$this->assertTrue( Email_Notifications::turn_off_weekly_report( (int) $query['advertiser'], (string) $query['sig'] ) );
		$this->assertFalse( (bool) Advertiser_Manager::get_instance()->get( (int) $advertiser->id )->notification_settings['weekly_report'] );
	}

	// 6. Send test for each email (card 10579127821).

	public function test_every_email_row_has_a_test_with_sample_content(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		foreach ( array_keys( Email_Notifications::test_emails() ) as $key ) {
			$email = Email_Notifications::test_email( $key );
			$this->assertIsArray( $email, $key );
			$this->assertStringContainsString( '<html', strtolower( $email['message'] ), $key );
			$this->assertStringContainsString( 'Send test', Email_Notifications::test_email_link( $key ) );
		}
		$this->assertNull( Email_Notifications::test_email( 'no_such_email' ) );
	}

	// 7. Top-up limits are one rule (card 10579127821).

	public function test_topup_limits_come_from_settings_then_the_filter(): void {
		$this->assertSame( array( 'min' => 10, 'max' => 1000000 ), Credits_Bridge::topup_limits(), 'Defaults unchanged.' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		Settings_Helper::update( 'topup_min_credits', 25 );
		Settings_Helper::update( 'topup_max_credits', 5 );
		$this->assertSame( array( 'min' => 25, 'max' => 25 ), Credits_Bridge::topup_limits(), 'Max never below min.' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$cap = static fn() => array( 'min' => 50, 'max' => 900 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		add_filter( 'wbam_pro_topup_limits', $cap );
		$this->assertSame( array( 'min' => 50, 'max' => 900 ), Credits_Bridge::topup_limits(), 'The filter sits on top.' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		remove_filter( 'wbam_pro_topup_limits', $cap );
	}

	// 8. A managed order's amount due and Mark paid (card 10579127496).

	public function test_managed_order_amount_due_and_mark_paid_records_offline_revenue_once(): void {
		global $wpdb;
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}wbam_revenue" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		add_filter( 'pre_wp_mail', '__return_true' );
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$managed = $this->advertiser( 'managed' );
		$flat    = $this->order( $managed );
		$per_cpm = $this->order( $managed, array( 'pricing_model' => 'cpm', 'price_per_unit' => 4, 'impressions' => 2500 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertSame( 100.0, $flat->amount_due() );
		$this->assertSame( 10.0, $per_cpm->amount_due(), 'Per 1,000 views: from delivery.' );

		self::flush_credits_balance_cache();
		$before = (float) Credits_Bridge::get_balance( (int) $managed->id );
		$this->assertTrue( Campaign_Manager::get_instance()->mark_paid_offline( (int) $flat->id ) );
		$again = Campaign_Manager::get_instance()->mark_paid_offline( (int) $flat->id );
		$this->assertWPError( $again, 'Twice records nothing.' );
		$this->assertSame( 'wbam_order_already_paid', $again->get_error_code() );

		// Paying a debt leaves the Balance where it was: no spendable credit.
		self::flush_credits_balance_cache();
		$this->assertSame( $before, (float) Credits_Bridge::get_balance( (int) $managed->id ) );

		// Revenue counts it once (offline payment); the settle against the order is usage.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT source, amount, item_id FROM {$wpdb->prefix}wbam_revenue WHERE advertiser_id = %d ORDER BY id", (int) $managed->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertCount( 2, $rows );
		$this->assertSame( Revenue_Ledger::SOURCE_OFFLINE_PAYMENT, $rows[0]->source );
		$this->assertSame( 10000, (int) $rows[0]->amount );
		$this->assertSame( Revenue_Ledger::SOURCE_CAMPAIGN_SPEND, $rows[1]->source );
		$this->assertSame( (int) $flat->id, (int) $rows[1]->item_id );
		$this->assertSame( 'revenue', Revenue_Ledger::counts_as( $rows[0]->source ) );
		$this->assertSame( 'usage', Revenue_Ledger::counts_as( $rows[1]->source ) );
		wp_cache_flush();
		$this->assertArrayNotHasKey( (int) $managed->id, \WBAM_Pro\Core\Revenue_Query::billing_mismatches(), 'Billing records stays clean.' );
		$this->assertSame( 100.0, (float) Campaign_Manager::offline_payment( $flat )['amount'] );

		// Negative: a self-serve order pays through the site, not here.
		$self = $this->order( $this->advertiser() );
		$this->assertWPError( Campaign_Manager::get_instance()->mark_paid_offline( (int) $self->id ) );
		remove_filter( 'pre_wp_mail', '__return_true' );
	}
}
