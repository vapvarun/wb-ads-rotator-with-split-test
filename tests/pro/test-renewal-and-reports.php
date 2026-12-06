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
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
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
}
