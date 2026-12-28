<?php
/**
 * Small portal and admin fixes from the 3.2.0 QA pass.
 *
 * - Card 10578380202: "Cancel and return to My Ads" kept action=new and
 *   reopened the Create Ad form.
 * - Card 10578257477: a pending advertiser ad on All Ads offers "Review in
 *   Submissions" and its status names where the review happens.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;

class Test_Portal_Small_Fixes extends Pro_Test_Case {

	public function test_create_ad_cancel_link_goes_to_my_ads(): void {
		$src = (string) file_get_contents( WBAM_PRO_PATH . 'templates/portal/ad-form.php' );
		$this->assertStringContainsString( "add_query_arg( 'tab', 'ads', wbam_get_portal_url() )", $src );
		$this->assertStringNotContainsString( "esc_url( add_query_arg( 'tab', 'ads' ) )", $src, 'A base-less link keeps action=new.' );
	}

	public function test_pending_ad_row_offers_review_in_submissions(): void {
		global $wpdb;
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$ad_id = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'pending' ) );
		$seller     = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$advertiser = \WBAM_Pro\Modules\Advertisers\Advertiser_Manager::get_instance()->get_or_create( $seller );
		$wpdb->insert( $wpdb->prefix . 'wbam_ad_submissions', array( 'ad_id' => $ad_id, 'advertiser_id' => (int) $advertiser->id, 'status' => 'pending', 'submitted_at' => current_time( 'mysql', true ) ) ); // phpcs:ignore
		$submission_id = (int) $wpdb->insert_id;

		$manager = Ad_Submission_Manager::get_instance();
		$actions = $manager->pending_ad_row_actions( array( 'wbam_publish' => 'Publish' ), get_post( $ad_id ) );
		$this->assertArrayHasKey( 'wbam_review', $actions );
		$this->assertArrayNotHasKey( 'wbam_publish', $actions, 'Approval happens in Submissions, one place.' );
		$this->assertStringContainsString( 'submission_id=' . $submission_id, $actions['wbam_review'] );

		$status = $manager->pending_ad_status( array( 'state' => \WBAM\Core\Ad_Status::PENDING, 'label' => '', 'reason' => 'Waiting for review.' ), $ad_id );
		$this->assertStringContainsString( 'Submissions', $status['reason'] );
	}

	public function test_pending_ad_without_a_submission_says_publish(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$ad_id   = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'pending' ) );
		$manager = Ad_Submission_Manager::get_instance();

		$actions = $manager->pending_ad_row_actions( array( 'wbam_publish' => 'Publish' ), get_post( $ad_id ) );
		$this->assertArrayHasKey( 'wbam_publish', $actions, 'Old 3.1 pending ads with no submission keep Publish.' );
		$status = $manager->pending_ad_status( array( 'state' => \WBAM\Core\Ad_Status::PENDING, 'label' => '', 'reason' => '' ), $ad_id );
		$this->assertStringContainsString( 'publish it to make it live', $status['reason'] );
	}

	public function test_placement_cards_name_their_sizes_for_the_chosen_shape(): void {
		$tpl = (string) file_get_contents( WBAM_PRO_PATH . 'templates/portal/ad-form.php' );
		$css = (string) file_get_contents( WBAM_PRO_PATH . 'assets/css/portal.css' );
		$this->assertStringContainsString( 'class="wbam-placement-size" data-shape=', $tpl, 'Each card carries a size line per shape (card 10578257526).' );
		$this->assertStringNotContainsString( '.wbam-shape-picker ~ .wbam-placements-grid .wbam-placement-size {', $css, 'Card sizes must not be hidden wholesale.' );
	}

	public function test_step_header_never_wraps_and_follows_the_form_width(): void {
		$css = (string) file_get_contents( WBAM_PRO_PATH . 'assets/css/portal.css' );
		$this->assertMatchesRegularExpression( '/\.wbam-wizard-form \.wbam-steps \{[^}]*flex-flow:\s*row nowrap/', $css );
		$this->assertStringContainsString( '@container wbam-wizard', $css, 'A theme sidebar narrows the form, not the viewport.' );
	}

	public function test_my_ads_grid_fits_its_column(): void {
		// My Ads rows (card 10578491753): actions sit in a fixed column and wrap on phones.
		$shell = (string) file_get_contents( WBAM_PRO_PATH . 'assets/css/dashboard/shell.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertMatchesRegularExpression( '/@container \(max-width: 760px\)[^@]*\.wbam-ad-row \.wbam-ad-actions \{[^}]*flex-wrap:\s*wrap/s', $shell, 'Row actions wrap in a narrow column (phone or a theme sidebar), card 10578491753.' );
		$this->assertMatchesRegularExpression( '/\.wbam-portal-content \{[^}]*container-type:\s*inline-size/', $shell, 'The tab column is the size container the row queries.' );
	}

	/** Bulk Approve on Advertisers used the campaigns' text, and Activate had none. */
	public function test_every_bulk_action_on_advertisers_says_what_changed(): void {
		$show = new \ReflectionMethod( \WBAM_Pro\Core\Pro_Admin::class, 'display_admin_notices' );
		$page = ( new \ReflectionClass( \WBAM_Pro\Core\Pro_Admin::class ) )->newInstanceWithoutConstructor();
		foreach ( array( 'approved', 'activated', 'suspended' ) as $word ) {
			$_GET = array( 'message' => 'advertisers_' . $word, 'count' => '2' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			ob_start();
			$show->invoke( $page );
			$this->assertStringContainsString( "2 advertisers $word.", (string) ob_get_clean() );
		}
		$_GET = array();
	}

	/** PHP 8.5 refuses null as an array key, and the message landed in the CSV. */
	public function test_a_classified_without_a_condition_has_an_empty_label(): void {
		$classified            = new \WBAM_Pro\Modules\Classifieds\Classified();
		$classified->condition = null;
		$notice                = '';
		set_error_handler( static function ( $no, $text ) use ( &$notice ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
			$notice = $text;
			return true;
		} );
		$label = $classified->get_condition_label();
		restore_error_handler();
		$this->assertSame( array( '', '' ), array( $label, $notice ) );
	}
}
