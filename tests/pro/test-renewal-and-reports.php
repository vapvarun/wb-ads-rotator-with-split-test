<?php
/**
 * Card 10579127821 (J6/J8 renewal and reports): the owner sees an order
 * that will not deliver what was sold ("At risk: behind pace"), can preview
 * an advertiser's weekly report and send it to themselves, and the cron
 * warning watches the Credits SDK money jobs too.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Cron_Manager;
use WBAM_Pro\Core\Template_Loader;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Campaigns\Campaign_Manager;
use WBAM_Pro\Modules\Notifications\Email_Notifications;
use WBAM_Pro\Modules\Targeting\Campaign_Pacing;

/**
 * @group pro
 */
class Test_Renewal_And_Reports extends Pro_Test_Case {

	/** A per-view order 10 days long, half way through. */
	private function order( array $over = array() ): object {
		$start = 1_800_000_000;
		return (object) array_merge(
			array(
				'status'            => 'active',
				'pricing_model'     => 'cpm',
				'price_per_unit'    => 5.0,
				'budget'            => 50.0,
				'impressions_limit' => 0,
				'clicks_limit'      => 0,
				'impressions'       => 0,
				'clicks'            => 0,
				'start_date'        => gmdate( 'Y-m-d H:i:s', $start ),
				'end_date'          => gmdate( 'Y-m-d H:i:s', $start + 10 * DAY_IN_SECONDS ),
			),
			$over
		);
	}

	public function test_behind_pace_flags_only_an_order_that_will_not_deliver(): void {
		$half = 1_800_000_000 + 5 * DAY_IN_SECONDS;
		// $50 at $5 per 1,000 views is 10,000 views; half way it should have about 5,000.
		$this->assertTrue( Campaign_Pacing::behind_pace( $this->order( array( 'impressions' => 1000 ) ), $half ) );
		$this->assertFalse( Campaign_Pacing::behind_pace( $this->order( array( 'impressions' => 4500 ) ), $half ), 'Within 80% of pace.' );

		// Per click: the sold limit is the goal.
		$this->assertTrue( Campaign_Pacing::behind_pace( $this->order( array( 'pricing_model' => 'cpc', 'clicks_limit' => 100, 'clicks' => 10 ) ), $half ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		// Negative cases: too early, ended, not running, nothing countable sold.
		$this->assertFalse( Campaign_Pacing::behind_pace( $this->order(), 1_800_000_000 + DAY_IN_SECONDS ) );
		$this->assertFalse( Campaign_Pacing::behind_pace( $this->order(), 1_800_000_000 + 11 * DAY_IN_SECONDS ) );
		$this->assertFalse( Campaign_Pacing::behind_pace( $this->order( array( 'status' => 'paused' ) ), $half ) );
		$this->assertFalse( Campaign_Pacing::behind_pace( $this->order( array( 'pricing_model' => 'flat', 'budget' => 0 ) ), $half ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertFalse( Campaign_Pacing::behind_pace( $this->order( array( 'end_date' => null ) ), $half ) );
	}

	public function test_weekly_report_builds_for_the_owner_even_when_it_would_not_be_sent(): void {
		$user       = (int) self::factory()->user->create( array( 'user_email' => 'weekly@example.com' ) );
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );
		Advertiser_Manager::get_instance()->update_status( (int) $advertiser->id, 'active' );

		$mail = Email_Notifications::get_instance();
		// Not opted in, no ads: never sent to the advertiser (unchanged).
		$this->assertNull( $mail->weekly_report_email( (int) $advertiser->id ) );

		// The owner's preview and test send still get the real email.
		$email = $mail->weekly_report_email( (int) $advertiser->id, true );
		$this->assertIsArray( $email );
		$this->assertSame( 'weekly@example.com', $email['to'] );
		$this->assertStringContainsString( 'weekly performance report', $email['subject'] );
		$this->assertStringContainsString( '<html', strtolower( $email['message'] ) );

		$this->assertNull( $mail->weekly_report_email( 99999999, true ), 'No advertiser, nothing to show.' );
	}

	public function test_cron_warning_watches_the_sdk_money_jobs_without_owning_them(): void {
		$cron = Cron_Manager::get_instance();
		$this->assertContains( 'wbcom_credits_reconcile_checkouts', $cron->watched_hooks() );
		$this->assertContains( 'wbcom_credits_expire_lots', $cron->watched_hooks() );
		// Deactivation only removes what Pro owns: another plugin may bundle the same SDK.
		$this->assertNotContains( 'wbcom_credits_reconcile_checkouts', $cron->owned_hooks() );
		foreach ( $cron->owned_hooks() as $hook ) {
			$this->assertContains( $hook, $cron->watched_hooks() );
		}
	}

	public function test_run_it_again_opens_a_new_ad_filled_from_the_ended_order(): void {
		$page = (int) self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Advertiser dashboard' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		update_option( 'wbam_page_advertiser_dashboard', $page );
		$user       = (int) self::factory()->user->create();
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );
		$ad         = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_title' => 'Spring sale banner' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		update_post_meta( $ad, '_wbam_advertiser_id', (int) $advertiser->id );
		update_post_meta( $ad, '_wbam_click_url', 'https://example.com/spring' );

		$url = Campaign_Manager::renew_url( (object) array( 'ad_id' => $ad ) );
		$this->assertStringContainsString( 'action=renew', $url );
		$this->assertStringContainsString( 'ad_id=' . $ad, $url );
		$this->assertStringContainsString( 'tab=ads', $url );
		// Negative: an order with no ad, or an ad that is gone, has no Run it again.
		$this->assertSame( '', Campaign_Manager::renew_url( (object) array( 'ad_id' => 0 ) ) );
		$this->assertSame( '', Campaign_Manager::renew_url( (object) array( 'ad_id' => 99999999 ) ) );

		// The ended email carries it.
		$email = Email_Notifications::get_template(
			'advertiser-campaign-ended',
			array(
				'user'     => get_user_by( 'id', $user ),
				'campaign' => (object) array( 'id' => 1, 'ad_id' => $ad, 'name' => 'Spring', 'end_date' => '2026-12-01 00:00:00', 'status' => 'completed', 'spent' => 0, 'budget' => 0, 'impressions' => 0, 'clicks' => 0, 'start_date' => '2026-11-01 00:00:00', 'pricing_model' => 'flat', 'updated_at' => '2026-12-01 00:00:00' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				'spent'    => 0,
			)
		);
		$this->assertStringContainsString( 'Run it again', $email );
		$this->assertStringContainsString( esc_url( $url ), $email );

		// The wizard is filled from the old ad but posts a new ad: no ad_id or draft_id field.
		wp_set_current_user( $user );
		ob_start();
		Template_Loader::load_template( 'portal/ad-form', array( 'advertiser' => $advertiser, 'ad_id' => $ad, 'is_edit' => false, 'send_draft' => false, 'renew' => true ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$form = (string) ob_get_clean();
		$this->assertStringContainsString( 'value="Spring sale banner"', $form );
		$this->assertStringContainsString( 'value="wbam_submit_ad"', $form );
		$this->assertStringNotContainsString( 'name="ad_id"', $form );
		$this->assertStringNotContainsString( 'name="draft_id"', $form );

		// Negative: without renew the new-ad wizard is empty.
		ob_start();
		Template_Loader::load_template( 'portal/ad-form', array( 'advertiser' => $advertiser, 'ad_id' => 0, 'is_edit' => false, 'send_draft' => false ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertStringNotContainsString( 'Spring sale banner', (string) ob_get_clean() );
	}
}
