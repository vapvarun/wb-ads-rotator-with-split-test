<?php
/**
 * One order, one hold (card 10579111511, owner decisions D1, D4, D5): a
 * package purchase is one order (the campaign). Its whole cost (one-time
 * price, or per-click / per-view budget) is held on the order once, when
 * its first ad version is sent; later versions take no money; the money
 * comes back exactly once, only when the order's last version leaves.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Core\Revenue_Ledger;
use WBAM_Pro\Core\Revenue_Query;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;
use WBAM_Pro\Modules\Campaigns\Campaign_Manager;

/**
 * @group pro
 */
class Test_Order_Hold extends Pro_Test_Case {

	private int $user;
	private object $advertiser;

	/** Cost of each order, minor units, by pricing type. */
	private const COST = array(
		'flat' => 2500,
		'cpc'  => 5000,
		'cpm'  => 4000,
	);

	public function set_up(): void {
		parent::set_up();
		$this->snapshot_options( array( 'wbam_credits_payment_method' ) );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}wbam_revenue" );
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_packages WHERE name LIKE 'Order hold %'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_flush();

		$this->user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $this->user );
		Advertiser_Manager::get_instance()->update_status( (int) $this->advertiser->id, 'active' );
		$this->advertiser = Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id );
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	private function package( string $model, int $max_ads = 0 ): int {
		global $wpdb;
		$row = array(
			'name'              => 'Order hold ' . $model,
			'pricing_model'     => $model,
			'status'            => 'active',
			'requires_approval' => 1,
			'duration_days'     => 30,
			'max_ads'           => $max_ads ? $max_ads : null,
			'created_at'        => current_time( 'mysql' ),
		);
		if ( 'flat' === $model ) {
			$row['price'] = 25.00;
		} elseif ( 'cpc' === $model ) {
			$row += array(
				'price'          => 0,
				'price_per_unit' => 0.50,
				'clicks_limit'   => 100,
			);
		} else {
			$row += array(
				'price'             => 0,
				'price_per_unit'    => 4.00,
				'impressions_limit' => 10000,
			);
		}
		$wpdb->insert( $wpdb->prefix . 'wbam_packages', $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->insert_id;
	}

	private function fund( int $minor ): void {
		\Wbcom\Credits\Credits::topup( 'wbam-pro', $this->user, $minor, 'seed' );
		self::flush_credits_balance_cache();
	}

	private function balance(): int {
		self::flush_credits_balance_cache();
		return (int) \Wbcom\Credits\Credits::get_balance( 'wbam-pro', $this->user );
	}

	/** Send an ad: a new order from the package, or a version of $order_id. */
	private function send( string $title, int $package_id, int $order_id = 0 ) {
		return Ad_Submission_Manager::get_instance()->submit_ad(
			$this->advertiser->id,
			array(
				'title'     => $title,
				'ad_type'   => 'image',
				'image_url' => 'https://example.com/x.png',
				'link_url'  => 'https://example.com',
			),
			$package_id,
			$order_id ? array( 'order_id' => $order_id ) : array()
		);
	}

	private function order_net( int $campaign_id ): float {
		return Revenue_Ledger::net_charged( (int) $this->advertiser->id, 'campaign', $campaign_id );
	}

	private function assert_reconciles(): void {
		$this->assertSame( array(), Revenue_Query::billing_mismatches(), 'Revenue rows equal ledger rows per advertiser.' );
	}

	/** @return array<string,array{0:string}> */
	public function pricing_types(): array {
		return array(
			'one-time' => array( 'flat' ),
			'per click' => array( 'cpc' ),
			'per view' => array( 'cpm' ),
		);
	}

	/**
	 * @dataProvider pricing_types
	 */
	public function test_send_holds_once_and_a_version_adds_no_money( string $model ): void {
		$cost = self::COST[ $model ];
		$this->fund( 10000 );
		$first = $this->send( 'First', $this->package( $model ) );
		$this->assertNotWPError( $first );
		$this->assertSame( 'pending', $first->status );
		$this->assertSame( 10000 - $cost, $this->balance(), 'The whole cost is held when the first ad is sent.' );
		$this->assertEqualsWithDelta( $cost / 100, $this->order_net( (int) $first->campaign_id ), 0.001, 'Held on the order.' );
		$this->assertSame( 0.0, Revenue_Ledger::net_charged( (int) $this->advertiser->id, 'ad', (int) $first->ad_id ), 'Nothing on the ad.' );
		$this->assertEqualsWithDelta( $cost / 100, Credits_Bridge::get_held_for_review( (int) $this->advertiser->id ), 0.001 );

		$second = $this->send( 'Second', 0, (int) $first->campaign_id );
		$this->assertNotWPError( $second );
		$this->assertSame( 'pending', $second->status, 'A version goes to review.' );
		$this->assertSame( (int) $first->campaign_id, (int) $second->campaign_id, 'Same order.' );
		$this->assertSame( 10000 - $cost, $this->balance(), 'A second version takes no money.' );
		$this->assertSame( 0.0, Ad_Submission_Manager::get_instance()->submission_cost( $second ) );

		// Approving either version takes nothing new.
		$manager = Ad_Submission_Manager::get_instance();
		$this->assertTrue( $manager->approve( (int) $first->id ) );
		$this->assertTrue( $manager->approve( (int) $second->id ) );
		$this->assertSame( 10000 - $cost, $this->balance(), 'Approval takes nothing new.' );
		$this->assertSame( 0.0, Credits_Bridge::get_held_for_review( (int) $this->advertiser->id ), 'Not waiting for review any more.' );
		if ( 'flat' !== $model ) {
			$this->assertEqualsWithDelta( $cost / 100, Credits_Bridge::get_reserved( (int) $this->advertiser->id ), 0.001, 'Now held for a running order, counted once.' );
		}
		$this->assert_reconciles();
	}

	/**
	 * @dataProvider pricing_types
	 */
	public function test_rejecting_one_version_moves_nothing_the_last_returns_all_once( string $model ): void {
		$cost  = self::COST[ $model ];
		$this->fund( 10000 );
		$first  = $this->send( 'First', $this->package( $model ) );
		$second = $this->send( 'Second', 0, (int) $first->campaign_id );
		$manager = Ad_Submission_Manager::get_instance();

		$this->assertSame( 0.0, $manager->rejection_refund( $manager->get( (int) $second->id ) ), 'The preview says nothing comes back.' );
		$this->assertTrue( $manager->reject( (int) $second->id, 'No' ) );
		$this->assertSame( 10000 - $cost, $this->balance(), 'Rejecting one version while another waits moves nothing.' );
		$this->assertSame( 'pending', Campaign_Manager::get_instance()->get( (int) $first->campaign_id )->status, 'The order runs on.' );

		$this->assertEqualsWithDelta( $cost / 100, $manager->rejection_refund( $manager->get( (int) $first->id ) ), 0.001, 'The preview matches.' );
		$this->assertTrue( $manager->reject( (int) $first->id, 'No' ) );
		$this->assertSame( 10000, $this->balance(), 'The last version before it ran returns the whole hold.' );
		$this->assertSame( 'cancelled', Campaign_Manager::get_instance()->get( (int) $first->campaign_id )->status );

		// Exactly once: a replayed reject, a cancel and a delete move nothing.
		$this->assertWPError( $manager->reject( (int) $first->id, 'Again' ) );
		Campaign_Manager::get_instance()->cancel( (int) $first->campaign_id );
		wp_delete_post( (int) $first->ad_id, true );
		$this->assertSame( 10000, $this->balance(), 'Returned exactly once.' );
		$this->assertSame( 0.0, Credits_Bridge::get_held_for_review( (int) $this->advertiser->id ) );
		$this->assert_reconciles();
	}

	/**
	 * @dataProvider pricing_types
	 */
	public function test_deleting_the_last_version_returns_once_and_cancelling_the_order_too( string $model ): void {
		$cost  = self::COST[ $model ];
		$this->fund( 10000 );
		$first  = $this->send( 'First', $this->package( $model ) );
		$second = $this->send( 'Second', 0, (int) $first->campaign_id );

		wp_delete_post( (int) $first->ad_id, true );
		$this->assertSame( 10000 - $cost, $this->balance(), 'Deleting a version while another waits moves nothing.' );

		$this->assertTrue( Campaign_Manager::get_instance()->cancel( (int) $second->campaign_id ) );
		$this->assertSame( 10000, $this->balance(), 'Cancelling the order before it ran returns the whole hold.' );
		wp_delete_post( (int) $second->ad_id, true );
		$this->assertSame( 10000, $this->balance(), 'Once.' );
		$this->assert_reconciles();
	}

	public function test_a_one_time_order_that_ran_returns_nothing_when_a_later_version_is_rejected(): void {
		$this->fund( 10000 );
		$first   = $this->send( 'First', $this->package( 'flat' ) );
		$manager = Ad_Submission_Manager::get_instance();
		$this->assertTrue( $manager->approve( (int) $first->id ) );
		$later = $this->send( 'Later', 0, (int) $first->campaign_id );
		$this->assertSame( 7500, $this->balance() );

		$this->assertTrue( $manager->reject( (int) $later->id, 'No' ) );
		$this->assertSame( 7500, $this->balance(), 'The order ran: a rejected later version returns nothing.' );

		$this->assertSame( 'active', Campaign_Manager::get_instance()->get( (int) $first->campaign_id )->status, 'The order runs on.' );

		// Taking down its only live version refunds the package, as before D5, once.
		$this->assertTrue( $manager->reject( (int) $first->id, 'Taken down' ) );
		$this->assertSame( 10000, $this->balance() );
		Campaign_Manager::get_instance()->cancel( (int) $first->campaign_id );
		$this->assertSame( 10000, $this->balance(), 'Once.' );
		$this->assert_reconciles();
	}

	/**
	 * @dataProvider pricing_types
	 */
	public function test_last_version_rejected_after_running_returns_the_unused_part_once( string $model ): void {
		if ( 'flat' === $model ) {
			$this->assertTrue( true, 'One-time: covered by the test above.' );
			return;
		}
		global $wpdb;
		$cost    = self::COST[ $model ];
		$used    = 'cpc' === $model ? 1250 : 960;
		$this->fund( 10000 );
		$first   = $this->send( 'First', $this->package( $model ) );
		$manager = Ad_Submission_Manager::get_instance();
		$this->assertTrue( $manager->approve( (int) $first->id ) );
		$wpdb->update( $wpdb->prefix . 'wbam_campaigns', array( 'spent' => $used / 100 ), array( 'id' => (int) $first->campaign_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_flush();

		$this->assertEqualsWithDelta( ( $cost - $used ) / 100, $manager->rejection_refund( $manager->get( (int) $first->id ) ), 0.001 );
		$this->assertTrue( $manager->reject( (int) $first->id, 'Taken down' ) );
		$this->assertSame( 10000 - $used, $this->balance(), 'The unused part comes back; what it used stays paid.' );
		Campaign_Manager::get_instance()->cancel( (int) $first->campaign_id );
		$this->assertSame( 10000 - $used, $this->balance(), 'Once.' );
		$this->assertSame( 0.0, Credits_Bridge::get_reserved( (int) $this->advertiser->id ) );
		$this->assert_reconciles();
	}

	/**
	 * @dataProvider pricing_types
	 */
	public function test_awaiting_payment_then_funded_holds_the_whole_cost_once( string $model ): void {
		update_option( 'wbam_credits_payment_method', 'manual' );
		$cost  = self::COST[ $model ];
		$this->fund( 1000 );
		$first = $this->send( 'Short', $this->package( $model ) );
		$this->assertSame( Ad_Submission::AWAITING_PAYMENT, $first->status );
		$this->assertSame( 1000, $this->balance(), 'Nothing held before the payment (no part-hold).' );

		// A version sent while the order waits for payment waits with it and needs nothing more.
		$second = $this->send( 'Version', 0, (int) $first->campaign_id );
		$this->assertSame( Ad_Submission::AWAITING_PAYMENT, $second->status );
		$this->assertSame( 0.0, Ad_Submission_Manager::get_instance()->submission_cost( $second ) );

		$this->fund( $cost - 1000 );
		$manager = Ad_Submission_Manager::get_instance();
		$this->assertSame( 'pending', $manager->get( (int) $first->id )->status, 'Funded: to review on its own.' );
		$this->assertSame( 'pending', $manager->get( (int) $second->id )->status, 'Its version too, with no new money.' );
		$this->assertSame( 0, $this->balance(), 'The whole cost is held once.' );
		$this->assertEqualsWithDelta( $cost / 100, $this->order_net( (int) $first->campaign_id ), 0.001 );

		$this->fund( 5000 );
		$this->assertSame( 5000, $this->balance(), 'A later top-up holds nothing more.' );
		$this->assert_reconciles();
	}

	public function test_versions_respect_max_ads_ownership_and_ended_orders(): void {
		$this->fund( 10000 );
		$first = $this->send( 'First', $this->package( 'flat', 2 ) );
		$this->assertNotWPError( $this->send( 'Second', 0, (int) $first->campaign_id ) );
		$full = $this->send( 'Third', 0, (int) $first->campaign_id );
		$this->assertWPError( $full );
		$this->assertSame( 'wbam_order_full', $full->get_error_code() );

		// A rejected version leaves the order, so a new one fits.
		$manager = Ad_Submission_Manager::get_instance();
		$this->assertTrue( $manager->approve( (int) $first->id ) );
		$second = $manager->get_by_ad( (int) get_posts( array( 'post_type' => 'wbam-ad', 'post_status' => 'any', 'title' => 'Second', 'fields' => 'ids' ) )[0] );
		$this->assertTrue( $manager->reject( (int) $second->id, 'No' ) );
		$this->assertNotWPError( $this->send( 'Third', 0, (int) $first->campaign_id ) );

		// Someone else's order is not found.
		$other_user = (int) self::factory()->user->create();
		$other      = Advertiser_Manager::get_instance()->get_or_create( $other_user );
		Advertiser_Manager::get_instance()->update_status( (int) $other->id, 'active' );
		$theirs = Ad_Submission_Manager::get_instance()->submit_ad( (int) $other->id, array( 'title' => 'X', 'ad_type' => 'image', 'image_url' => 'https://example.com/x.png', 'link_url' => 'https://example.com' ), 0, array( 'order_id' => (int) $first->campaign_id ) );
		$this->assertWPError( $theirs );
		$this->assertSame( 'wbam_order_not_found', $theirs->get_error_code() );

		// An ended order takes no new versions; a new order is a new charge.
		Campaign_Manager::get_instance()->complete( (int) $first->campaign_id );
		$ended = $this->send( 'Late', 0, (int) $first->campaign_id );
		$this->assertWPError( $ended );
		$this->assertSame( 'wbam_order_ended', $ended->get_error_code() );
		$this->assert_reconciles();
	}

	public function test_no_low_balance_alert_for_an_order_hold_but_spend_still_warns(): void {
		$fired = 0;
		$count = static function () use ( &$fired ) {
			++$fired;
		};
		add_action( 'wbam_advertiser_low_balance', $count );
		$this->fund( 5000 );
		$this->assertNotWPError( $this->send( 'Exact', $this->package( 'cpc' ) ) );
		$this->assertSame( 0, $this->balance() );
		$this->assertSame( 0, $fired, 'A budget held at send is the advertiser\'s own choice.' );

		$this->fund( 500 );
		Credits_Bridge::charge( (int) $this->advertiser->id, 1.00, 1, 'spend', false, Revenue_Ledger::SOURCE_CAMPAIGN_SPEND );
		$this->assertSame( 1, $fired, 'Spending still warns.' );
		remove_action( 'wbam_advertiser_low_balance', $count );
	}
}
