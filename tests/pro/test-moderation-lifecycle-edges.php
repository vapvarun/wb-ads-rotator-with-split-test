<?php
/**
 * Regression guards for Basecamp card 10340186779 "[Pro] Moderation
 * lifecycle edges: orphans, suspend, re-moderation, REST paths" - the
 * status paths around the 3.2.0 moderation loop that skipped a notice, a
 * guard or a side effect.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Settings_Helper;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;
use WBAM_Pro\Modules\Campaigns\Campaign_Manager;
use WBAM_Pro\Modules\Classifieds\Classified_Manager;

class Test_Moderation_Lifecycle_Edges extends Pro_Test_Case {

	private int $user;
	private object $advertiser;

	public function set_up(): void {
		parent::set_up();

		$enabled                = Settings_Helper::get( 'enabled_modules', array() );
		$enabled['classifieds'] = true;
		$enabled['campaigns']   = true;
		$enabled['messaging']   = true;
		Settings_Helper::update( 'enabled_modules', $enabled );

		$this->user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $this->user );
		Advertiser_Manager::get_instance()->update_status( (int) $this->advertiser->id, 'active' );
		$this->advertiser = Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id );
		\Wbcom\Credits\Credits::topup( 'wbam-pro', $this->user, 100000, 'seed' );
	}

	private function balance(): int {
		return (int) \Wbcom\Credits\Credits::get_balance( 'wbam-pro', $this->user );
	}

	/**
	 * A pending submission with a $49 flat package that requires review.
	 */
	private function submit_flat_package_ad( string $title ): object {
		global $wpdb;
		$wpdb->insert(
			$wpdb->prefix . 'wbam_packages',
			array(
				'name'              => $title . ' package',
				'price'             => 49.00,
				'pricing_model'     => 'flat',
				'requires_approval' => 1,
				'status'            => 'active',
				'created_at'        => current_time( 'mysql' ),
			)
		);

		$submission = Ad_Submission_Manager::get_instance()->submit_ad(
			$this->advertiser->id,
			array(
				'title'     => $title,
				'ad_type'   => 'image',
				'image_url' => self::own_image_url( (int) $this->advertiser->id ),
				'link_url'  => 'https://example.com',
			),
			(int) $wpdb->insert_id
		);
		$this->assertNotWPError( $submission );

		return $submission;
	}

	// ---------------------------------------------------------------------
	// Ad submissions.
	// ---------------------------------------------------------------------

	/**
	 * Steps "Replaying an ad reject re-sends the email" and "Replayed ad
	 * reject also overwrites admin_notes and writes a second audit row".
	 */
	public function test_replayed_reject_is_refused_and_keeps_the_first_reason(): void {
		$manager    = Ad_Submission_Manager::get_instance();
		$submission = $this->submit_flat_package_ad( 'Replay reject ad' );

		$fired = 0;
		add_action(
			'wbam_pro_ad_submission_rejected',
			function () use ( &$fired ) {
				++$fired;
			}
		);

		$this->assertTrue( $manager->reject( (int) $submission->id, 'first reason' ) );
		$this->assertWPError( $manager->reject( (int) $submission->id, 'replayed reason' ), 'A second reject on a rejected submission must be refused.' );

		$this->assertSame( 1, $fired, 'The "not approved" email hook must fire once.' );
		$this->assertSame( 'first reason', $manager->get( (int) $submission->id )->admin_notes );
	}

	/**
	 * Reject on an approved submission is the takedown path and must keep
	 * working behind the new guard.
	 */
	public function test_reject_still_takes_down_an_approved_submission(): void {
		$manager    = Ad_Submission_Manager::get_instance();
		$submission = $this->submit_flat_package_ad( 'Takedown ad' );
		$this->assertTrue( $manager->approve( (int) $submission->id ) );

		$this->assertTrue( $manager->reject( (int) $submission->id, 'takedown' ) );
		$this->assertSame( 'rejected', $manager->get( (int) $submission->id )->status );
	}

	/**
	 * Step "Advertiser deletes a pending ad: the submission stays pending
	 * and its Starter Campaign shows Pending $49.00".
	 */
	public function test_deleting_a_pending_ad_cancels_its_submission_and_campaign(): void {
		$submission = $this->submit_flat_package_ad( 'Deleted pending ad' );
		$this->assertNotEmpty( $submission->campaign_id );

		wp_delete_post( (int) $submission->ad_id, true );

		$this->assertSame( 'cancelled', Ad_Submission_Manager::get_instance()->get( (int) $submission->id )->status );
		$this->assertSame( 'cancelled', Campaign_Manager::get_instance()->get( (int) $submission->campaign_id )->status );
	}

	/**
	 * Same step, money side: a live CPM campaign's reservation comes back
	 * when its ad is deleted.
	 */
	public function test_deleting_a_live_cpm_ad_returns_the_reserved_budget(): void {
		global $wpdb;
		$submission = $this->submit_flat_package_ad( 'Deleted cpm ad' );
		// An order runs only its own ads (D5): free the ad from its package order first.
		delete_post_meta( (int) $submission->ad_id, '_wbam_campaign_id' );

		$campaign = Campaign_Manager::get_instance()->create(
			array(
				'advertiser_id'  => $this->advertiser->id,
				'ad_id'          => (int) $submission->ad_id,
				'name'           => 'CPM reservation',
				'pricing_model'  => 'cpm',
				'price_per_unit' => 1.0,
				'budget'         => 25.0,
				'status'         => 'draft',
			)
		);
		$this->assertNotWPError( $campaign );
		$wpdb->update( $wpdb->prefix . 'wbam_ad_submissions', array( 'campaign_id' => (int) $campaign->id ), array( 'id' => (int) $submission->id ) );
		update_post_meta( (int) $submission->ad_id, '_wbam_campaign_id', (int) $campaign->id );

		$before = $this->balance();
		$this->assertTrue( Campaign_Manager::get_instance()->activate( (int) $campaign->id ) );
		$this->assertSame( $before - 2500, $this->balance(), 'Activation reserves the budget.' );

		wp_delete_post( (int) $submission->ad_id, true );

		// The package's own order (D5) is a separate campaign this test unlinked; the
		// submission's order is the CPM one, and deleting its last ad returns its budget.
		$this->assertSame( $before, $this->balance(), 'Deleting the ad must release the reservation.' );
	}

	/**
	 * Step "An advertiser editing a live approved ad skips re-moderation".
	 */
	public function test_editing_a_live_ad_sends_it_back_to_review_without_a_second_charge(): void {
		$manager    = Ad_Submission_Manager::get_instance();
		$before     = $this->balance();
		$submission = $this->submit_flat_package_ad( 'Live edit ad' );

		$this->assertTrue( $manager->approve( (int) $submission->id ) );
		$this->assertSame( $before - 4900, $this->balance() );

		$this->assertTrue(
			$manager->send_back_to_review(
				(int) $submission->id,
				array(
					'title'   => 'Swapped creative',
					'ad_type' => 'image',
				)
			)
		);

		$this->assertSame( 'pending', $manager->get( (int) $submission->id )->status );
		$this->assertSame( 'pending', get_post_status( (int) $submission->ad_id ), 'The edited ad must leave the air until reviewed.' );
		$this->assertSame( '0', get_post_meta( (int) $submission->ad_id, '_wbam_enabled', true ) );

		$this->assertTrue( $manager->approve( (int) $submission->id ) );
		$this->assertSame( $before - 4900, $this->balance(), 'Re-approving an edited ad must not charge the package again.' );
		$this->assertSame( 'publish', get_post_status( (int) $submission->ad_id ) );
	}

	/**
	 * Package set up without review: an edit stays live, same rule as a new
	 * submission.
	 */
	public function test_editing_an_auto_approved_package_ad_stays_live(): void {
		global $wpdb;
		$manager    = Ad_Submission_Manager::get_instance();
		$submission = $this->submit_flat_package_ad( 'Auto package edit ad' );
		$wpdb->update( $wpdb->prefix . 'wbam_packages', array( 'requires_approval' => 0 ), array( 'id' => (int) $submission->package_id ) );
		$this->assertTrue( $manager->approve( (int) $submission->id ) );

		$this->assertFalse(
			$manager->send_back_to_review(
				(int) $submission->id,
				array(
					'title'   => 'Edited',
					'ad_type' => 'image',
				)
			)
		);
		$this->assertSame( 'approved', $manager->get( (int) $submission->id )->status );
	}

	private function edit_form( int $ad_id ): string {
		$GLOBALS['wp_styles'] = null; // The editor needs core's own styles.
		return \WBAM_Pro\Core\Template_Loader::get_template(
			'portal/ad-form',
			array(
				'advertiser' => $this->advertiser,
				'ad_id'      => $ad_id,
				'is_edit'    => true,
			)
		);
	}

	public function test_the_edit_form_says_what_saving_does_and_opens_on_the_ads_shape(): void {
		global $wpdb;
		$manager    = Ad_Submission_Manager::get_instance();
		$submission = $this->submit_flat_package_ad( 'Billboard edit ad' );
		$ad_id      = (int) $submission->ad_id;
		$this->assertTrue( $manager->approve( (int) $submission->id ) );
		update_post_meta( $ad_id, '_wbam_is_responsive', '' );
		update_post_meta( $ad_id, '_wbam_ad_format', 'billboard' );
		update_post_meta( $ad_id, '_wbam_placements', array( 'content' ) );

		$html = $this->edit_form( $ad_id );
		$this->assertStringContainsString( 'does not show again until the site owner approves it', $html );
		$this->assertStringNotContainsString( 'take effect on the live site immediately', $html );
		$this->assertMatchesRegularExpression( '/name="wbam_ad_shape" value="billboard"\s+checked/', $html );

		$wpdb->update( $wpdb->prefix . 'wbam_packages', array( 'requires_approval' => 0 ), array( 'id' => (int) $submission->package_id ) );
		wp_cache_flush();
		$this->assertStringContainsString( 'take effect on the live site immediately', $this->edit_form( $ad_id ) );
	}

	public function test_the_order_does_not_say_live_while_its_only_ad_is_in_review(): void {
		$manager    = Ad_Submission_Manager::get_instance();
		$submission = $this->submit_flat_package_ad( 'Order badge ad' );
		$ad_id      = (int) $submission->ad_id;
		$this->assertTrue( $manager->approve( (int) $submission->id ) );
		$order      = fn() => $manager->ad_states( $this->advertiser, array( get_post( $ad_id ) ) )[ $ad_id ]['order'];
		$this->assertSame( 'active', $order()['status'] );

		$this->assertTrue( $manager->send_back_to_review( (int) $submission->id, array( 'title' => 'New', 'ad_type' => 'image' ) ) );
		$this->assertSame( 'pending', $order()['status'] );
	}

	/**
	 * Step "Editor Publish on a pending portal ad with a short wallet shows
	 * 'Post submitted.' while the ad silently stays pending".
	 */
	public function test_failed_editor_publish_replaces_post_submitted_with_the_reason(): void {
		// Not held at submit (billing was offline then), so approval must charge.
		Advertiser_Manager::get_instance()->update( (int) $this->advertiser->id, array( 'billing_mode' => 'managed' ) );
		$submission = $this->submit_flat_package_ad( 'Short wallet publish ad' );
		Advertiser_Manager::get_instance()->update( (int) $this->advertiser->id, array( 'billing_mode' => 'self_serve' ) );
		$admin      = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );

		// Drain the wallet so approve() cannot charge the package.
		\Wbcom\Credits\Credits::adjust( 'wbam-pro', $this->user, -1 * $this->balance(), 'drain' );
		self::flush_credits_balance_cache();

		wp_update_post(
			array(
				'ID'          => (int) $submission->ad_id,
				'post_status' => 'publish',
			)
		);
		$this->assertSame( 'pending', get_post_status( (int) $submission->ad_id ) );

		$location = apply_filters( 'redirect_post_location', admin_url( 'post.php?post=' . $submission->ad_id . '&action=edit&message=8' ), (int) $submission->ad_id );
		$this->assertStringNotContainsString( 'message=8', $location, '"Post submitted." must not be shown for a Publish that failed.' );
		$this->assertStringContainsString( 'wbam_publish_failed=1', $location );

		$_GET['wbam_publish_failed'] = '1';
		ob_start();
		Ad_Submission_Manager::get_instance()->render_publish_failed_notice();
		$notice = (string) ob_get_clean();
		unset( $_GET['wbam_publish_failed'] );

		$this->assertStringContainsString( 'Not published', $notice );
		$this->assertStringContainsString( 'short by $49.00', $notice, 'The notice must carry the approval failure reason, with the amounts.' );
	}

	/**
	 * Step "Dead code: render_edit_ad_form()/process_ad_update() have zero
	 * callers; hook wbam_ad_submission_changes_requested has no listener".
	 */
	public function test_dead_edit_form_and_duplicate_hook_are_gone(): void {
		$this->assertFalse( method_exists( \WBAM_Pro\Modules\Advertisers\Advertiser_Shortcodes::class, 'process_ad_update' ) );
		$this->assertFalse( method_exists( \WBAM_Pro\Modules\Advertisers\Advertiser_Shortcodes::class, 'render_edit_ad_form' ) );

		$source = (string) file_get_contents( WBAM_PRO_PATH . 'includes/Modules/AdSubmissions/class-ad-submission-manager.php' );
		$this->assertStringNotContainsString( "do_action( 'wbam_ad_submission_changes_requested'", $source );
	}

	// ---------------------------------------------------------------------
	// Advertisers.
	// ---------------------------------------------------------------------

	/**
	 * Step "Suspending or banning an advertiser does not pause their
	 * campaigns or disable their ads".
	 */
	public function test_suspending_an_advertiser_pauses_campaigns_and_switches_ads_off(): void {
		$ad_id = (int) self::factory()->post->create(
			array(
				'post_type'   => 'wbam-ad',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $ad_id, '_wbam_advertiser_id', (int) $this->advertiser->id );
		update_post_meta( $ad_id, '_wbam_enabled', '1' );

		$campaign = Campaign_Manager::get_instance()->create(
			array(
				'advertiser_id' => $this->advertiser->id,
				'ad_id'         => $ad_id,
				'name'          => 'Suspend me',
				'pricing_model' => 'flat',
				'status'        => 'draft',
			)
		);
		$this->assertNotWPError( $campaign );
		$this->assertTrue( Campaign_Manager::get_instance()->activate( (int) $campaign->id ) );

		$this->assertTrue( Advertiser_Manager::get_instance()->update_status( (int) $this->advertiser->id, 'suspended' ) );

		$this->assertSame( 'paused', Campaign_Manager::get_instance()->get( (int) $campaign->id )->status );
		$this->assertSame( '0', get_post_meta( $ad_id, '_wbam_enabled', true ), 'A suspended advertiser\'s ads must stop serving.' );
		$this->assertSame( 'paused', get_post_meta( $ad_id, '_wbam_status', true ) );
	}

	/**
	 * Same step: the portal Resume button must not undo the suspension.
	 */
	public function test_suspended_advertiser_cannot_resume_ads_from_the_portal(): void {
		$source = (string) file_get_contents( WBAM_PRO_PATH . 'includes/Modules/AdSubmissions/class-ad-submission-shortcodes.php' );
		$start  = strpos( $source, 'public function handle_toggle_ad_status()' );
		$body   = substr( $source, $start, strpos( $source, 'public function handle_delete_ad()' ) - $start );
		$this->assertStringContainsString( '! $advertiser->can_sell()', $body );
	}

	/**
	 * Step "Setting an advertiser back to Pending keeps the wbam_advertiser
	 * role added by Approve".
	 */
	public function test_back_to_pending_removes_the_advertiser_role(): void {
		$this->assertContains( 'wbam_advertiser', get_userdata( $this->user )->roles );

		Advertiser_Manager::get_instance()->update_status( (int) $this->advertiser->id, 'pending' );

		clean_user_cache( $this->user );
		$this->assertNotContains( 'wbam_advertiser', get_userdata( $this->user )->roles );
	}

	/**
	 * Step "REST GET advertiser/profile and POST /campaigns call
	 * get_or_create(): any logged-in subscriber becomes an advertiser".
	 */
	public function test_rest_profile_and_campaign_create_do_not_enrol_a_subscriber(): void {
		$enabled                = Settings_Helper::get( 'enabled_modules', array() );
		$enabled['classifieds'] = false;
		Settings_Helper::update( 'enabled_modules', $enabled );

		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server();
		do_action( 'rest_api_init' );

		global $wpdb;
		$visitor = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		// User IDs are reused after rollback; drop a row an earlier test's
		// DDL-committed transaction may have left for this ID.
		$wpdb->delete( $wpdb->prefix . 'wbam_advertisers', array( 'user_id' => $visitor ) );
		wp_set_current_user( $visitor );

		$profile = rest_do_request( new \WP_REST_Request( 'GET', '/wbam-pro/v1/advertiser/profile' ) );
		$this->assertSame( 404, $profile->get_status() );

		$request = new \WP_REST_Request( 'POST', '/wbam-pro/v1/campaigns' );
		$request->set_param( 'name', 'Sneaky' );
		$created = rest_do_request( $request );
		$this->assertSame( 403, $created->get_status() );

		$this->assertNull( Advertiser_Manager::get_instance()->get_by_user( $visitor ), 'Neither call may create an advertiser record.' );
	}

	/**
	 * Step "user_register auto-create runs before registration's
	 * create(status=...), so the chosen status and company/website/phone are
	 * ignored when auto_create_advertisers is on".
	 */
	public function test_registration_keeps_its_own_profile_fields_with_auto_create_on(): void {
		$enabled                = Settings_Helper::get( 'enabled_modules', array() );
		$enabled['classifieds'] = false;
		Settings_Helper::update( 'enabled_modules', $enabled );
		Settings_Helper::update( 'auto_create_advertisers', true );
		Settings_Helper::update( 'auto_approve_advertisers', false );

		$_POST = array(
			'reg_username' => 'edge_registrant',
			'reg_email'    => 'edge_registrant@example.com',
			'reg_company'  => 'Edge Co',
			'reg_website'  => 'https://edge.example.com',
			'reg_phone'    => '555-0100',
		);
		// Reused user ID: clear a leftover row before any profile is made.
		add_action(
			'user_register',
			static function ( $user_id ) {
				global $wpdb;
				$wpdb->delete( $wpdb->prefix . 'wbam_advertisers', array( 'user_id' => $user_id ) );
			},
			1
		);
		$shortcodes = ( new \ReflectionClass( \WBAM_Pro\Modules\Advertisers\Advertiser_Shortcodes::class ) )->newInstanceWithoutConstructor();
		$method     = new \ReflectionMethod( $shortcodes, 'process_advertiser_registration' );
		$user_id    = $method->invoke( $shortcodes );
		$_POST      = array();

		$this->assertIsInt( $user_id );
		$profile = Advertiser_Manager::get_instance()->get_by_user( $user_id );
		$this->assertSame( 'Edge Co', $profile->company_name );
		$this->assertSame( '555-0100', $profile->phone );
		$this->assertSame( 'pending', $profile->status );
	}

	/**
	 * Step "Decline asks no reason": the reason reaches the application
	 * status email hook, and Approve on an advertiser says so.
	 */
	public function test_decline_reason_reaches_the_applicant_and_approve_names_the_advertiser(): void {
		$applicant = Advertiser_Manager::get_instance()->get_or_create( (int) self::factory()->user->create() );
		Advertiser_Manager::get_instance()->update_status( (int) $applicant->id, 'pending' );

		$reason = null;
		add_action(
			'wbam_advertiser_rejected',
			function ( $advertiser, $why ) use ( &$reason ) {
				$reason = $why;
			},
			10,
			2
		);
		Advertiser_Manager::get_instance()->update_status( (int) $applicant->id, 'member', 'Website does not match the company.' );
		$this->assertSame( 'Website does not match the company.', $reason );

		$source = (string) file_get_contents( WBAM_PRO_PATH . 'includes/Core/class-pro-admin.php' );
		$this->assertStringContainsString( "'decline_form' === \$action", $source );
		$this->assertStringContainsString( "\$redirect_args['message'] = 'advertiser_approved';", $source );
	}

	// ---------------------------------------------------------------------
	// Classifieds.
	// ---------------------------------------------------------------------

	private function set_require_approval( bool $on ): void {
		$settings                     = get_option( 'wbam_pro_classifieds_settings', array() );
		$settings['require_approval'] = $on;
		update_option( 'wbam_pro_classifieds_settings', $settings );
	}

	private function listing( string $title, bool $approve = true ): object {
		$this->set_require_approval( true );
		$term       = wp_insert_term( 'Edges ' . wp_generate_password( 6, false ), Classified_Manager::TAXONOMY_CATEGORY );
		$classified = Classified_Manager::get_instance()->submit(
			$this->advertiser,
			array(
				'title'      => $title,
				'categories' => array( (int) $term['term_id'] ),
			)
		);
		$this->assertNotWPError( $classified );
		if ( $approve ) {
			$this->assertTrue( Classified_Manager::get_instance()->approve( (int) $classified->id ) );
		}
		return Classified_Manager::get_instance()->get( (int) $classified->id );
	}

	private function mail_subjects(): \ArrayObject {
		$subjects = new \ArrayObject();
		add_filter(
			'pre_wp_mail',
			function ( $short, $atts ) use ( $subjects ) {
				$subjects[] = $atts['subject'];
				return true;
			},
			10,
			2
		);
		return $subjects;
	}

	/**
	 * Steps "An active classified has no single Reject row action; bulk
	 * Reject on it reports 0 Classifieds rejected" and "meta-box status
	 * change active->rejected or rejected->active sends no email".
	 */
	public function test_a_live_listing_can_be_rejected_and_reinstated_with_notices(): void {
		$manager    = Classified_Manager::get_instance();
		$classified = $this->listing( 'Takedown listing' );
		$this->assertSame( 'active', $classified->status );

		$rejected = 0;
		$approved = 0;
		add_action(
			'wbam_classified_rejected',
			function () use ( &$rejected ) {
				++$rejected;
			}
		);
		add_action(
			'wbam_classified_approved',
			function () use ( &$approved ) {
				++$approved;
			}
		);

		$this->assertTrue( $manager->moderate( (int) $classified->id, 'rejected', 'Counterfeit item' ) );
		$this->assertSame( 'rejected', $manager->get( (int) $classified->id )->status );
		$this->assertSame( 'draft', get_post_status( (int) $classified->post_id ), 'A rejected live listing must leave the site.' );
		$this->assertSame( 1, $rejected, 'The seller gets the rejection email.' );
		$this->assertWPError( $manager->reject( (int) $classified->id, 'again' ), 'A replayed reject stays refused.' );

		$this->assertTrue( $manager->moderate( (int) $classified->id, 'active' ) );
		$this->assertSame( 'active', $manager->get( (int) $classified->id )->status );
		$this->assertSame( 1, $approved, 'Reinstating tells the seller it is live.' );

		$this->assertNull( $manager->moderate( (int) $classified->id, 'sold' ), 'Non-moderation changes are left to the caller.' );

		$meta_box = (string) file_get_contents( WBAM_PRO_PATH . 'includes/Admin/class-classified-meta-box.php' );
		$this->assertStringContainsString( '$manager->moderate(', $meta_box );
		$list = (string) file_get_contents( WBAM_PRO_PATH . 'includes/Admin/class-classifieds-list-table.php' );
		$this->assertSame( 3, substr_count( $list, "\$actions['reject_classified']" ), 'Pending and active rows offer Reject; a live row with a waiting edit offers Reject edit.' );
	}

	/**
	 * Step "Wording": a bulk action that processed nothing is an error with
	 * the reason, and the label follows the count.
	 */
	public function test_bulk_result_is_an_error_when_nothing_was_processed(): void {
		$method = new \ReflectionMethod( \WBAM_Pro\Core\Pro_Admin::class, 'bulk_result_args' );
		$this->assertSame( array( 'error' => 'bulk_failed' ), $method->invoke( null, 'bulk_reject_classified', 0, 'Only pending or active classifieds can be rejected.' ) );
		$this->assertSame(
			array(
				'message' => 'bulk_reject_classified',
				'count'   => 1,
			),
			$method->invoke( null, 'bulk_reject_classified', 1, '' )
		);

		$source = (string) file_get_contents( WBAM_PRO_PATH . 'includes/Core/class-pro-admin.php' );
		$this->assertStringContainsString( "get_classifieds_label( 1 === \$count ? 'singular' : 'plural' )", $source );
		$this->assertStringContainsString( 'confirmBulkDelete', $source );
	}

	/**
	 * Step "REST seller update never moves a rejected listing to pending;
	 * REST mark-sold skips the active-only check and wbam_classified_sold".
	 */
	public function test_rest_seller_update_resubmits_and_mark_sold_uses_the_manager(): void {
		$manager = Classified_Manager::get_instance();
		$api     = new \WBAM_Pro\Modules\Classifieds\Classified_API();
		wp_set_current_user( $this->user );

		$rejected = $this->listing( 'REST rejected listing', false );
		$manager->reject( (int) $rejected->id, 'Fix the photos' );

		$resubmitted = 0;
		add_action(
			'wbam_classified_resubmitted',
			function () use ( &$resubmitted ) {
				++$resubmitted;
			}
		);

		$request = new \WP_REST_Request( 'PUT' );
		$request->set_param( 'id', (int) $rejected->id );
		$request->set_param( 'title', 'Fixed photos' );
		$this->assertFalse( is_wp_error( $api->update_classified( $request ) ) );
		$this->assertSame( 'pending', $manager->get( (int) $rejected->id )->status );
		$this->assertSame( 1, $resubmitted );

		$pending = new \WP_REST_Request( 'POST' );
		$pending->set_param( 'id', (int) $rejected->id );
		$this->assertWPError( $api->mark_as_sold( $pending ), 'Only an active listing can be sold.' );

		$sold_fired = 0;
		add_action(
			'wbam_classified_sold',
			function () use ( &$sold_fired ) {
				++$sold_fired;
			}
		);
		$live = $this->listing( 'REST sold listing' );
		$sold = new \WP_REST_Request( 'POST' );
		$sold->set_param( 'id', (int) $live->id );
		$this->assertFalse( is_wp_error( $api->mark_as_sold( $sold ) ) );
		$this->assertSame( 'sold', $manager->get( (int) $live->id )->status );
		$this->assertSame( 1, $sold_fired );
	}

	/**
	 * Step "An advertiser editing a live approved listing skips
	 * re-moderation".
	 */
	public function test_seller_edit_of_a_live_listing_goes_back_to_review_when_review_is_on(): void {
		$manager    = Classified_Manager::get_instance();
		$classified = $this->listing( 'Live listing edit' );
		$subjects   = $this->mail_subjects();

		$updated = $manager->update_by_seller( (int) $classified->id, array( 'title' => 'Swapped title' ) );

		// Owner decision (card 10579111511): it stays live; the edit waits for review.
		$this->assertSame( 'active', $updated->status );
		$this->assertSame( 'publish', get_post_status( (int) $classified->post_id ) );
		$this->assertSame( 'Live listing edit', $manager->get( (int) $classified->id )->get_title() );
		$this->assertNotEmpty( preg_grep( '/" to review$/', (array) $subjects ), 'The admin is told it needs review.' );
		$this->assertEquals( 1, $updated->get_meta( 'followers_notified' ), 'Followers were told at first approval; re-approval must not tell them again.' );

		$this->set_require_approval( false );
		$other = Classified_Manager::get_instance()->submit(
			$this->advertiser,
			array(
				'title'      => 'No review site listing',
				'categories' => array( (int) wp_insert_term( 'Edges nr ' . wp_generate_password( 6, false ), Classified_Manager::TAXONOMY_CATEGORY )['term_id'] ),
			)
		);
		$this->assertSame( 'active', $manager->update_by_seller( (int) $other->id, array( 'title' => 'Edited' ) )->status, 'Without review an edit stays live.' );
	}

	/**
	 * Step "Admin receives 'New classified listing requires review' for
	 * listings that auto-publish".
	 */
	public function test_auto_published_listing_sends_no_requires_review_email(): void {
		$this->set_require_approval( false );
		$subjects = $this->mail_subjects();
		$term     = wp_insert_term( 'Edges auto ' . wp_generate_password( 6, false ), Classified_Manager::TAXONOMY_CATEGORY );

		$classified = Classified_Manager::get_instance()->submit(
			$this->advertiser,
			array(
				'title'      => 'Auto published listing',
				'categories' => array( (int) $term['term_id'] ),
			)
		);

		$this->assertSame( 'active', $classified->status );
		$this->assertEmpty( preg_grep( '/" to review$/', (array) $subjects ), 'Emails: ' . implode( ' | ', (array) $subjects ) );
	}

	/**
	 * Step "A seller renewing an expired listing into moderation sends no
	 * 'requires review' email to the admin".
	 */
	public function test_renewal_into_review_emails_the_admin(): void {
		$manager    = Classified_Manager::get_instance();
		$classified = $this->listing( 'Renew into review' );
		$manager->expire( (int) $classified->id );
		$subjects = $this->mail_subjects();

		$days = $manager->renew_by_seller( (int) $classified->id, (int) $this->advertiser->id );

		$this->assertNotWPError( $days );
		$this->assertSame( 'pending', $manager->get( (int) $classified->id )->status );
		$this->assertNotEmpty( preg_grep( '/" to review$/', (array) $subjects ), 'Emails: ' . implode( ' | ', (array) $subjects ) );
	}

	/**
	 * Step "Deleting a listing leaves orphan rows in
	 * wbam_classified_locations and wbam_message_threads/messages".
	 */
	public function test_deleting_a_listing_removes_its_location_and_conversations(): void {
		global $wpdb;
		foreach ( array( true, false ) as $force ) {
			$classified = $this->listing( 'Orphan listing ' . (int) $force );
			$id         = (int) $classified->id;

			$wpdb->insert(
				$wpdb->prefix . 'wbam_classified_locations',
				array(
					'classified_id' => $id,
					'city'          => 'Pune',
				)
			);
			$thread_id = \WBAM_Pro\Modules\Messaging\Message_Manager::get_instance()->get_or_create_thread( (int) self::factory()->user->create(), $this->user, $id );
			$this->assertIsInt( $thread_id );
			$wpdb->insert(
				$wpdb->prefix . 'wbam_messages',
				array(
					'thread_id' => $thread_id,
					'sender_id' => $this->user,
					'content'   => 'Still available?',
				)
			);

			$this->assertTrue( Classified_Manager::get_instance()->delete( $id, $force ) );

			$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}wbam_classified_locations WHERE classified_id = %d", $id ) ) );
			$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}wbam_message_threads WHERE classified_id = %d", $id ) ) );
			$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}wbam_messages WHERE thread_id = %d", $thread_id ) ) );
		}
	}

	/**
	 * Step "Classified::save() nulls any past expires_at, so an expired
	 * listing loses its end date".
	 */
	public function test_saving_an_expired_listing_keeps_its_end_date(): void {
		$classified             = $this->listing( 'Expired keeps date' );
		$classified->expires_at = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
		$classified->status     = 'expired';
		$classified->save();

		$this->assertNotEmpty( Classified_Manager::get_instance()->get( (int) $classified->id )->expires_at );
	}

	// ---------------------------------------------------------------------
	// Campaigns.
	// ---------------------------------------------------------------------

	/**
	 * Step "Expired campaigns email 'Campaign completed' and 'ad paused'
	 * although the status is Expired".
	 */
	public function test_expiry_sends_one_campaign_ended_email_and_no_ad_paused_email(): void {
		global $wpdb;
		$ad_id = (int) self::factory()->post->create(
			array(
				'post_type'   => 'wbam-ad',
				'post_status' => 'publish',
				'post_author' => $this->user,
			)
		);
		$campaign = Campaign_Manager::get_instance()->create(
			array(
				'advertiser_id' => $this->advertiser->id,
				'ad_id'         => $ad_id,
				'name'          => 'Runs out',
				'pricing_model' => 'flat',
				'status'        => 'draft',
			)
		);
		$this->assertTrue( Campaign_Manager::get_instance()->activate( (int) $campaign->id ) );
		$wpdb->update( $wpdb->prefix . 'wbam_campaigns', array( 'end_date' => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ), array( 'id' => (int) $campaign->id ) );

		$subjects = $this->mail_subjects();
		Campaign_Manager::get_instance()->check_expired_campaigns();

		$this->assertSame( 'expired', Campaign_Manager::get_instance()->get( (int) $campaign->id )->status );
		$this->assertNotEmpty( preg_grep( '/Campaign ended/', (array) $subjects ), 'Emails: ' . implode( ' | ', (array) $subjects ) );
		$this->assertEmpty( preg_grep( '/completed|paused/i', (array) $subjects ), 'Emails: ' . implode( ' | ', (array) $subjects ) );
	}

	/**
	 * Same step: an admin cannot put a campaign live with its end date
	 * already behind it.
	 */
	public function test_a_campaign_past_its_end_date_cannot_be_activated(): void {
		$campaign = Campaign_Manager::get_instance()->create(
			array(
				'advertiser_id' => $this->advertiser->id,
				'name'          => 'Already over',
				'pricing_model' => 'flat',
				'start_date'    => gmdate( 'Y-m-d H:i:s', time() - 10 * DAY_IN_SECONDS ),
				'end_date'      => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
				'status'        => 'draft',
			)
		);

		$result = Campaign_Manager::get_instance()->activate( (int) $campaign->id );

		$this->assertWPError( $result );
		$this->assertSame( 'end_date_passed', $result->get_error_code() );
		$this->assertSame( 'draft', Campaign_Manager::get_instance()->get( (int) $campaign->id )->status );
	}

	// ---------------------------------------------------------------------
	// Messaging, upgrades, copy.
	// ---------------------------------------------------------------------

	/**
	 * Step "Message thread creation accepts any recipient_id/classified_id:
	 * no check the listing belongs to the recipient or is live/unsold,
	 * classified_id=0 allows DMs to any user".
	 */
	public function test_a_new_conversation_needs_a_live_listing_owned_by_the_recipient(): void {
		$messages = \WBAM_Pro\Modules\Messaging\Message_Manager::get_instance();
		$buyer    = (int) self::factory()->user->create();
		$stranger = (int) self::factory()->user->create();
		$live     = $this->listing( 'Message me listing' );

		$this->assertWPError( $messages->get_or_create_thread( $buyer, $stranger, 0 ), 'No listing: no direct message to an arbitrary user.' );
		$this->assertWPError( $messages->get_or_create_thread( $buyer, $stranger, (int) $live->id ), 'The recipient must own the listing.' );
		$this->assertWPError( $messages->get_or_create_thread( $this->user, $this->user, (int) $live->id ), 'No thread with yourself.' );

		$thread = $messages->get_or_create_thread( $buyer, $this->user, (int) $live->id );
		$this->assertIsInt( $thread );

		Classified_Manager::get_instance()->mark_sold( (int) $live->id );
		$this->assertSame( $thread, $messages->get_or_create_thread( $buyer, $this->user, (int) $live->id ), 'An existing conversation continues after the sale.' );
		$this->assertWPError( $messages->get_or_create_thread( (int) self::factory()->user->create(), $this->user, (int) $live->id ), 'A sold listing takes no new conversations.' );
	}

	/**
	 * Step "4.3.2 message-time migration is a non-idempotent UPDATE on
	 * admin_init with no lock - concurrent admin requests can shift every
	 * message time twice".
	 */
	public function test_upgrades_do_not_rerun_when_another_request_already_finished_them(): void {
		update_option( 'wbam_pro_db_version', \WBAM_Pro\Core\Installer::DB_VERSION );

		// This request still holds the pre-upgrade value in its options cache,
		// exactly like a second admin request that loaded before the first
		// finished upgrading.
		$all                        = wp_load_alloptions();
		$all['wbam_pro_db_version'] = '4.3.1';
		wp_cache_set( 'alloptions', $all, 'options' );
		wp_cache_set( 'wbam_pro_db_version', '4.3.1', 'options' );

		// Count the 4.3.2 message-time shift, the step that must never run
		// twice. DDL is swapped for a no-op: it would commit the test
		// transaction.
		$shifts = 0;
		add_filter(
			'query',
			function ( $query ) use ( &$shifts ) {
				if ( false !== strpos( $query, 'wbam_messages SET created_at' ) ) {
					++$shifts;
				}
				return preg_match( '/^\s*(CREATE|ALTER|DROP)\s/i', $query ) ? 'SELECT 1' : $query;
			}
		);

		\WBAM_Pro\Core\Pro_Plugin::get_instance()->maybe_run_upgrades();
		wp_cache_delete( 'alloptions', 'options' );

		$this->assertSame( 0, $shifts, 'A finished upgrade must not run again from a stale options cache.' );
	}

	/**
	 * "Plan plan" copy: a plan named "Capped plan" read "...on the Capped
	 * plan plan".
	 */
	public function test_plan_names_are_not_followed_by_the_word_plan(): void {
		$enabled                = Settings_Helper::get( 'enabled_modules', array() );
		$enabled['memberships'] = true;
		Settings_Helper::update( 'enabled_modules', $enabled );

		$members = \WBAM_Pro\Modules\Memberships\Membership_Manager::get_instance();
		$members->save_plan(
			array(
				'name'          => 'Capped plan',
				'price'         => 0,
				'billing_cycle' => 'monthly',
				'max_listings'  => 1,
				'max_featured'  => 0,
				'status'        => 'active',
			)
		);
		$plans = $members->get_plans();
		$this->assertNotWPError( $members->subscribe( $this->advertiser->id, end( $plans )->id ) );
		$this->set_require_approval( false );
		$this->listing( 'Uses the one slot', false );

		$blocked = $members->can_post_listing( (int) $this->advertiser->id );
		$this->assertWPError( $blocked );
		$this->assertStringNotContainsStringIgnoringCase( 'plan plan', $blocked->get_error_message() );

		foreach ( array( 'subscription-created', 'subscription-switched', 'subscription-payment-failed' ) as $template ) {
			$this->assertDoesNotMatchRegularExpression( '/%(\d\\?\$)?s plan\b/', (string) file_get_contents( WBAM_PRO_PATH . 'templates/emails/' . $template . '.php' ), $template );
		}
	}

	// ---------------------------------------------------------------------
	// Next-step banner and demo import (QA additions).
	// ---------------------------------------------------------------------

	/**
	 * Step "Next-step banner: dismissing the top step returns early in
	 * maybe_render() and hides every lower step".
	 */
	public function test_dismissing_the_top_banner_step_shows_the_next_one(): void {
		$admin = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$applicant = Advertiser_Manager::get_instance()->get_or_create( (int) self::factory()->user->create() );
		Advertiser_Manager::get_instance()->update_status( (int) $applicant->id, 'pending' );
		update_option( 'wbam_pro_demo_data_ids', array( 'ads' => array( 10 ) ) );

		$top = \WBAM_Pro\Core\Next_Step_Banner::resolve_next_step( true );
		$this->assertStringStartsWith( 'demo-data-', $top['slug'] );

		update_user_meta( $admin, \WBAM_Pro\Core\Next_Step_Banner::DISMISS_META, array( $top['slug'] ) );

		$next = \WBAM_Pro\Core\Next_Step_Banner::resolve_next_step( true );
		$this->assertStringStartsWith( 'review-applications-', $next['slug'], 'Dismissing the demo step must not hide pending approvals.' );

		delete_option( 'wbam_pro_demo_data_ids' );
	}

	private function demo_generator(): \WBAM_Demo_Data_Generator {
		if ( ! defined( 'WBAM_DEMO_DATA_INCLUDED' ) ) {
			define( 'WBAM_DEMO_DATA_INCLUDED', true );
		}
		require_once WBAM_PRO_PATH . 'demo-data-setup.php';

		return new \WBAM_Demo_Data_Generator();
	}

	private function run_demo_step( \WBAM_Demo_Data_Generator $generator, string $step ): void {
		$method = new \ReflectionMethod( \WBAM_Demo_Data_Generator::class, $step );
		ob_start();
		$method->invoke( $generator );
		ob_end_clean();
	}

	/**
	 * Step "Demo re-import adds 6 more inquiries each time".
	 */
	public function test_demo_reimport_does_not_duplicate_inquiries(): void {
		global $wpdb;
		$post_ids = array();
		foreach ( array( 'Demo inquiry A', 'Demo inquiry B', 'Demo inquiry C' ) as $title ) {
			$post_ids[] = (int) $this->listing( $title )->post_id;
		}
		$ids_in = implode( ',', array_map( 'intval', $wpdb->get_col( "SELECT id FROM {$wpdb->prefix}wbam_classifieds WHERE post_id IN (" . implode( ',', $post_ids ) . ')' ) ) );

		$generator = $this->demo_generator();
		( new \ReflectionProperty( \WBAM_Demo_Data_Generator::class, 'classified_post_ids' ) )->setValue( $generator, $post_ids );

		$this->run_demo_step( $generator, 'create_classified_inquiries' );
		$first = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wbam_classified_inquiries WHERE classified_id IN ({$ids_in})" );
		$this->run_demo_step( $generator, 'create_classified_inquiries' );
		$this->run_demo_step( $generator, 'create_classified_inquiries' );
		$after = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wbam_classified_inquiries WHERE classified_id IN ({$ids_in})" );

		$this->assertGreaterThan( 0, $first );
		$this->assertSame( $first, $after, 'Re-import must reuse the seeded inquiries, not add them again.' );
	}

	/**
	 * Step "demo ads attach to leftover demo-email advertisers from older
	 * imports, which Remove now keeps forever".
	 */
	public function test_demo_data_attaches_only_to_advertisers_the_importer_created(): void {
		$leftover            = (int) self::factory()->user->create(
			array(
				'user_login' => 'techstartup_old',
				'user_email' => 'ads@techstartup.demo',
			)
		);
		$leftover_advertiser = Advertiser_Manager::get_instance()->get_or_create( $leftover );

		$generator = $this->demo_generator();
		$this->run_demo_step( $generator, 'create_advertisers' );

		$user_ids       = array_map( 'intval', (array) ( new \ReflectionProperty( \WBAM_Demo_Data_Generator::class, 'user_ids' ) )->getValue( $generator ) );
		$advertiser_ids = array_map( 'intval', (array) ( new \ReflectionProperty( \WBAM_Demo_Data_Generator::class, 'advertiser_ids' ) )->getValue( $generator ) );
		$registry       = (array) get_option( \WBAM_Demo_Data_Generator::DEMO_IDS_OPTION, array() );

		$this->assertNotContains( $leftover, $user_ids );
		$this->assertNotContains( (int) $leftover_advertiser->id, $advertiser_ids );
		foreach ( $advertiser_ids as $index => $advertiser_id ) {
			$this->assertContains( $advertiser_id, array_map( 'intval', (array) $registry['advertisers'] ), 'Every advertiser demo rows attach to is one Remove will delete.' );
			$this->assertSame( $advertiser_id, (int) get_user_meta( $user_ids[ $index ], \WBAM_Demo_Data_Generator::ADVERTISER_MARKER, true ) );
		}

		// A second import reuses the importer's own fallback user.
		$again = $this->demo_generator();
		$this->run_demo_step( $again, 'create_advertisers' );
		$this->assertSame( $user_ids, array_map( 'intval', (array) ( new \ReflectionProperty( \WBAM_Demo_Data_Generator::class, 'user_ids' ) )->getValue( $again ) ) );
	}

	/**
	 * Step "Widget/bbPress/BP slots are buyable while no widget or
	 * integration is placed". bbPress and BuddyPress slots already drop out
	 * when their plugin is inactive (is_available()), and serve on their own
	 * hooks when it is active; the Widget slot needed the fix.
	 */
	public function test_widget_slot_is_not_for_sale_until_the_widget_is_placed(): void {
		$registry = array(
			'header' => array( 'name' => 'Header' ),
			'widget' => array( 'name' => 'Widget' ),
		);
		$saved    = get_option( 'sidebars_widgets' );
		// wp_get_sidebars_widgets() prefers this request cache over the option.
		$GLOBALS['_wp_sidebars_widgets'] = array();

		update_option( 'sidebars_widgets', array( 'sidebar-1' => array( 'search-2' ) ) );
		$this->assertArrayNotHasKey( 'widget', \WBAM_Pro\Core\Advertiser_Placement_Gate::apply( $registry ) );

		update_option( 'sidebars_widgets', array( 'sidebar-1' => array( 'wbam_ad_widget-2' ) ) );
		$GLOBALS['_wp_sidebars_widgets'] = array();
		$this->assertArrayHasKey( 'widget', \WBAM_Pro\Core\Advertiser_Placement_Gate::apply( $registry ) );

		update_option( 'sidebars_widgets', $saved );
	}

	/**
	 * Step "Submission rejection email says 'Your ad requires changes /
	 * Status: Changes Required' for an ad that was taken down; submission
	 * reject summary has no advertiser line".
	 */
	public function test_rejection_email_names_a_rejection_or_a_takedown_and_the_form_names_the_advertiser(): void {
		$mails = array();
		add_filter(
			'pre_wp_mail',
			function ( $short, $atts ) use ( &$mails ) {
				$mails[] = $atts;
				return true;
			},
			10,
			2
		);
		$manager = Ad_Submission_Manager::get_instance();

		$pending = $this->submit_flat_package_ad( 'Rejected before review ad' );
		$manager->reject( (int) $pending->id, 'Wrong size' );
		$rejected = end( $mails );
		$this->assertStringContainsString( 'not approved', $rejected['subject'] );
		$this->assertStringNotContainsString( 'Changes Required', $rejected['message'] );

		$live = $this->submit_flat_package_ad( 'Taken down ad' );
		$manager->approve( (int) $live->id );
		$manager->reject( (int) $live->id, 'Landing page changed' );
		$takedown = end( $mails );
		$this->assertStringContainsString( 'taken down', $takedown['subject'] );
		$this->assertStringContainsString( 'taken down', $takedown['message'] );

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$form = new \ReflectionMethod( \WBAM_Pro\Core\Pro_Admin::class, 'render_submission_action_form' );
		ob_start();
		$form->invoke( ( new \ReflectionClass( \WBAM_Pro\Core\Pro_Admin::class ) )->newInstanceWithoutConstructor(), (int) $live->id, 'reject' );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Advertiser:', $html );
	}

	/**
	 * Step "Portal: end-date clamp is silent and moving start resets stored
	 * times; portal ads always target=_self; flat package campaign shows an
	 * editable Budget with an 'unlimited' hint".
	 */
	public function test_portal_campaign_and_ad_form_edges(): void {
		$manager = Campaign_Manager::get_instance();

		$draft = $manager->create(
			array(
				'advertiser_id' => $this->advertiser->id,
				'name'          => 'Timed draft',
				'pricing_model' => 'flat',
				'start_date'    => '2030-01-10 17:21:00',
				'end_date'      => '2030-02-10 17:21:00',
				'status'        => 'draft',
			)
		);
		// A running campaign's start does not move, and keeps its time.
		global $wpdb;
		$wpdb->update( $wpdb->prefix . 'wbam_campaigns', array( 'status' => 'active' ), array( 'id' => (int) $draft->id ) );
		$running = $manager->update( (int) $draft->id, array( 'start_date' => '2030-01-20' ) );
		$this->assertSame( '2030-01-10 17:21:00', $running->start_date );


		// The portal's own campaign create/edit forms are gone (owner decision, 6 Dec 2026): orders are bought in the 3-step new ad.
		$source = (string) file_get_contents( WBAM_PRO_PATH . 'includes/Modules/Advertisers/class-advertiser-shortcodes.php' );
		$this->assertStringNotContainsString( 'wbam-campaign-form', $source );
		$form = (string) file_get_contents( WBAM_PRO_PATH . 'templates/portal/ad-form.php' );
		// Each type shows the box under its own Click URL; both carry the marker
		// portal.js uses to keep them one setting, so a hidden panel never
		// disagrees with the visible one.
		$this->assertSame( 2, substr_count( $form, 'name="new_tab"' ) );
		$this->assertSame( 2, substr_count( $form, 'data-wbam-new-tab' ) );
		$js = (string) file_get_contents( WBAM_PRO_PATH . 'assets/js/portal.js' ) . file_get_contents( WBAM_PRO_PATH . 'assets/js/portal-wizards.js' );
		$this->assertStringContainsString( "self.\$wizard.find('input[data-wbam-new-tab]').prop('checked', this.checked)", $js );
	}

	/**
	 * Step "Two different 'listing live' email subjects".
	 */
	public function test_listing_live_email_has_one_subject_for_approval_and_auto_publish(): void {
		// Card 10343726476 (Item decision): the item word is the site's
		// classifieds label, default "classified", not a hard-coded "listing".
		$subjects = $this->mail_subjects();
		$this->listing( 'Approved live listing' );
		$this->assertNotEmpty( preg_grep( '/Your classified "Approved live listing" is live/', (array) $subjects ), 'Emails: ' . implode( ' | ', (array) $subjects ) );
		$this->assertEmpty( preg_grep( '/classified listing is now live/', (array) $subjects ) );
	}
}
