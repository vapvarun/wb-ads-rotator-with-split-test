<?php
/**
 * Demo importer seeds the Credits SDK ledger, not the legacy column.
 *
 * Regression guard for Basecamp card 10163569637: the importer wrote
 * only the legacy wbam_advertisers.balance column (its transaction
 * seeder targeted a table removed in the SDK migration and always
 * skipped), so demo advertisers were promised wallet balances the
 * portal showed as 0 credits with no history. create_transactions()
 * now seeds the SDK ledger — the source of truth every wallet surface
 * reads — netting to the promised balance, idempotently.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;

class Test_Demo_Import_Ledger_Seed extends Pro_Test_Case {

	private function seed_via_generator( int $advertiser_id, float $promised_balance ): void {
		if ( ! defined( 'WBAM_DEMO_DATA_INCLUDED' ) ) {
			define( 'WBAM_DEMO_DATA_INCLUDED', true );
		}
		require_once WBAM_PRO_PATH . 'demo-data-setup.php';

		$generator = new \WBAM_Demo_Data_Generator();

		$advertisers = new \ReflectionProperty( \WBAM_Demo_Data_Generator::class, 'advertisers' );
		$advertisers->setValue( $generator, array( 0 => array( 'balance' => $promised_balance ) ) );

		$ids = new \ReflectionProperty( \WBAM_Demo_Data_Generator::class, 'advertiser_ids' );
		$ids->setValue( $generator, array( 0 => $advertiser_id ) );

		// Credits are seeded only onto accounts the importer created.
		$register = new \ReflectionMethod( \WBAM_Demo_Data_Generator::class, 'register_demo_id' );
		$register->invoke( $generator, 'advertisers', $advertiser_id );
		$register->invoke( $generator, 'users', Credits_Bridge::get_user_id( $advertiser_id ) );

		$method = new \ReflectionMethod( \WBAM_Demo_Data_Generator::class, 'create_transactions' );
		ob_start();
		$method->invoke( $generator );
		ob_end_clean();
	}

	public function test_seed_lands_the_promised_balance_in_the_sdk_ledger(): void {
		$user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );

		$this->seed_via_generator( (int) $advertiser->id, 500.0 );

		$this->assertSame(
			500.0,
			(float) Credits_Bridge::get_balance( (int) $advertiser->id ),
			'The wallet reads the SDK ledger, so the promised demo balance must live there.'
		);
	}

	public function test_no_credits_for_an_account_the_importer_did_not_create(): void {
		if ( ! defined( 'WBAM_DEMO_DATA_INCLUDED' ) ) {
			define( 'WBAM_DEMO_DATA_INCLUDED', true );
		}
		require_once WBAM_PRO_PATH . 'demo-data-setup.php';

		$user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );

		$generator = new \WBAM_Demo_Data_Generator();
		foreach ( array( 'advertisers' => array( 0 => array( 'balance' => 500.0 ) ), 'advertiser_ids' => array( 0 => (int) $advertiser->id ) ) as $prop => $value ) {
			$ref = new \ReflectionProperty( \WBAM_Demo_Data_Generator::class, $prop );
			$ref->setValue( $generator, $value );
		}
		$method = new \ReflectionMethod( \WBAM_Demo_Data_Generator::class, 'create_transactions' );
		ob_start();
		$method->invoke( $generator );
		ob_end_clean();

		$this->assertSame( 0.0, (float) Credits_Bridge::get_balance( (int) $advertiser->id ), 'A reused real account must not be handed demo credits.' );
	}

	public function test_reseed_does_not_double_the_balance(): void {
		$user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );

		$this->seed_via_generator( (int) $advertiser->id, 500.0 );
		$this->seed_via_generator( (int) $advertiser->id, 500.0 );

		$this->assertSame( 500.0, (float) Credits_Bridge::get_balance( (int) $advertiser->id ), 'Re-import must not stack another top-up on an advertiser with ledger history.' );
	}

	/**
	 * A flat package is charged once, in full, against its ad, as a real
	 * purchase is, so Balance and My Ads read the same amount (QA :8908:
	 * "Professional" read -$50.66 on Balance and $149.00 on My Ads).
	 */
	public function test_flat_campaign_is_charged_its_full_price_against_its_ad(): void {
		global $wpdb;
		$user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );
		$ad_id      = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_title' => 'Seeded flat ad' ) );
		$wpdb->insert( $wpdb->prefix . 'wbam_packages', array( 'name' => 'Professional', 'price' => 149, 'pricing_model' => 'flat' ) );
		$wpdb->insert(
			$wpdb->prefix . 'wbam_campaigns',
			array(
				'advertiser_id' => (int) $advertiser->id,
				'ad_id'         => $ad_id,
				'package_id'    => (int) $wpdb->insert_id,
				'name'          => 'Seeded flat ad, Professional',
				'budget'        => 149,
				'spent'         => 0,
				'pricing_model' => 'flat',
				'status'        => 'active',
			)
		);

		$this->seed_via_generator( (int) $advertiser->id, 500.0 );

		$this->assertSame( 500.0, (float) Credits_Bridge::get_balance( (int) $advertiser->id ) );
		$this->assertSame( 149.0, \WBAM_Pro\Core\Revenue_Ledger::net_charged( (int) $advertiser->id, 'ad', $ad_id ), 'The ad paid its package price, as My Ads shows.' );
		$charges = array_filter(
			Credits_Bridge::get_ledger( (int) $advertiser->id, 10 ),
			static function ( $row ) {
				return ! $row->is_credit();
			}
		);
		$this->assertCount( 1, $charges );
		$this->assertSame( -149.0, (float) reset( $charges )->get_amount() );
	}

	/**
	 * QA B9: a seeded pay-per-click campaign showed 436 clicks and Spent
	 * $0.00. A metered campaign is seeded with the budget a purchase gets
	 * and has spent what its clicks cost.
	 */
	public function test_seeded_pay_per_click_campaign_spent_matches_its_clicks(): void {
		global $wpdb;
		if ( ! defined( 'WBAM_DEMO_DATA_INCLUDED' ) ) {
			define( 'WBAM_DEMO_DATA_INCLUDED', true );
		}
		require_once WBAM_PRO_PATH . 'demo-data-setup.php';

		$user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );
		$ad_id      = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_title' => 'Seeded CPC ad' ) );
		update_post_meta( $ad_id, '_wbam_advertiser_id', (int) $advertiser->id );
		$wpdb->insert( $wpdb->prefix . 'wbam_packages', array( 'name' => 'Pay per click', 'price' => 0, 'pricing_model' => 'cpc', 'price_per_unit' => 0.5, 'clicks_limit' => 500, 'duration_days' => 30 ) );
		$package_id = (int) $wpdb->insert_id;

		$generator = new \WBAM_Demo_Data_Generator();
		foreach ( array( 'ad_post_ids' => array( $ad_id ), 'package_ids' => array( $package_id ) ) as $prop => $value ) {
			$ref = new \ReflectionProperty( \WBAM_Demo_Data_Generator::class, $prop );
			$ref->setValue( $generator, $value );
		}
		$method = new \ReflectionMethod( \WBAM_Demo_Data_Generator::class, 'create_campaigns' );
		ob_start();
		$method->invoke( $generator );
		ob_end_clean();

		$campaign = $wpdb->get_row( $wpdb->prepare( "SELECT budget, spent, clicks FROM {$wpdb->prefix}wbam_campaigns WHERE ad_id = %d", $ad_id ) );
		$this->assertNotNull( $campaign );
		$this->assertEqualsWithDelta( 250.0, (float) $campaign->budget, 0.001, 'Rate x click limit, as a purchase gets.' );
		$this->assertGreaterThan( 0, (int) $campaign->clicks );
		$this->assertEqualsWithDelta( (int) $campaign->clicks * 0.5, (float) $campaign->spent, 0.001 );
	}
}
