<?php
/**
 * The 3-step new ad and My ads by order (owner design, card 10579111511).
 *
 * - The order box says the order's money in one shared wording
 *   (Campaign_Manager::order_line()), per pricing type, and says the hold
 *   waits for the payment when the Balance does not cover it (D1).
 * - Review names the button and the note for the three Balance cases
 *   (covers, partly, none); the figures are worked out in portal.js, so
 *   the cases are asserted on the shared JS and its strings.
 * - A version adds no money and goes to review: its notice, its form and
 *   its My ads row say no amount (QA 4, 5).
 * - My ads groups versions under their order, with the order's real dates
 *   and an open-version count that leaves rejected versions out (QA 6).
 * - A managed advertiser sees no money anywhere in it.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Template_Loader;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;
use WBAM_Pro\Modules\Campaigns\Campaign_Manager;
use WBAM_Pro\Modules\Packages\Package_Manager;

/**
 * @group pro
 */
class Test_New_Ad_Flow extends Pro_Test_Case {

	private int $user;
	private int $admin;
	private object $advertiser;

	public function set_up(): void {
		parent::set_up();
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_packages WHERE name LIKE 'Flow %'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->admin      = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $this->user );
		Advertiser_Manager::get_instance()->update_status( (int) $this->advertiser->id, 'active' );
		$this->advertiser = Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id );
		wp_set_current_user( $this->user );
	}

	public function tear_down(): void {
		unset( $_GET['order'] );
		parent::tear_down();
	}

	private function package( string $model, int $max_ads = 3 ): object {
		global $wpdb;
		$row = array(
			'name'              => 'Flow ' . $model,
			'pricing_model'     => $model,
			'status'            => 'active',
			'requires_approval' => 1,
			'duration_days'     => 30,
			'max_ads'           => $max_ads,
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
		return Package_Manager::get_instance()->get( (int) $wpdb->insert_id );
	}

	private function send( string $title, int $package_id, int $order_id = 0 ) {
		return Ad_Submission_Manager::get_instance()->submit_ad(
			$this->advertiser->id,
			array(
				'title'     => $title,
				'ad_type'   => 'image',
				'image_url' => self::own_image_url( (int) $this->advertiser->id ),
				'link_url'  => 'https://example.com',
			),
			$package_id,
			$order_id ? array( 'order_id' => $order_id ) : array()
		);
	}

	private function fund( float $amount ): void {
		\WBAM_Pro\Core\Credits_Bridge::topup( (int) $this->advertiser->id, $amount, 'seed' );
		self::flush_credits_balance_cache();
	}

	private function ads_tab(): string {
		$shortcodes = new \WBAM_Pro\Modules\Advertisers\Advertiser_Shortcodes();
		$render     = new \ReflectionMethod( $shortcodes, 'render_tab_ads' );
		ob_start();
		$render->invoke( $shortcodes, Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id ) );
		return (string) ob_get_clean();
	}

	private function ad_form( array $vars = array() ): string {
		return (string) Template_Loader::load_template(
			'portal/ad-form',
			$vars + array(
				'advertiser' => Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id ),
				'ad_id'      => 0,
				'is_edit'    => false,
			),
			true
		);
	}

	/** The order box's line before buying, per pricing type, covered and short (owner design, MoneyLines). */
	public function test_order_line_before_per_pricing_type(): void {
		$flat = Campaign_Manager::package_facts( $this->package( 'flat' ) );
		$cpc  = Campaign_Manager::package_facts( $this->package( 'cpc' ) );
		$cpm  = Campaign_Manager::package_facts( $this->package( 'cpm' ) );

		$this->assertSame( '$25.00 for 30 days. Held when you send, returned in full if it isn\'t approved.', Campaign_Manager::order_line( 'before', $flat ) );
		$this->assertSame( '$0.50 per click, up to 100 clicks. At most $50.00, held when you send. You pay only for clicks; the rest comes back.', Campaign_Manager::order_line( 'before', $cpc ) );
		$this->assertSame( '$4.00 per 1,000 views, up to 10,000 views. At most $40.00, held when you send. You pay only for views; the rest comes back.', Campaign_Manager::order_line( 'before', $cpm ) );

		// Short of funds: nothing is held until the payment lands (D1).
		$this->assertStringContainsString( 'Held when your payment arrives', Campaign_Manager::order_line( 'before', array( 'short' => true ) + $flat ) );
		$this->assertStringContainsString( 'At most $50.00, held when your payment arrives.', Campaign_Manager::order_line( 'before', array( 'short' => true ) + $cpc ) );
	}

	/** While it runs and when it ends, per pricing type (owner design, MoneyLines). */
	public function test_order_line_while_and_after(): void {
		$this->assertSame( 'Paid $25.00. Day 12 of 30.', Campaign_Manager::order_line( 'while', array( 'pricing_model' => 'flat', 'amount' => 25, 'days' => 30, 'day' => 12 ) ) );
		$this->assertSame( 'Used $12.50 of $50.00. $37.50 still held.', Campaign_Manager::order_line( 'while', array( 'pricing_model' => 'cpc', 'amount' => 50, 'used' => 12.5 ) ) );
		$this->assertSame( 'Used $9.60 of $40.00. $30.40 still held.', Campaign_Manager::order_line( 'while', array( 'pricing_model' => 'cpm', 'amount' => 40, 'used' => 9.6 ) ) );
		$this->assertSame( 'Ended Jan 14. Final cost $31.00 for 62 clicks. $19.00 returned to your Balance.', Campaign_Manager::order_line( 'after', array( 'pricing_model' => 'cpc', 'amount' => 50, 'used' => 31, 'clicks' => 62, 'returned' => 19, 'ended' => 'Jan 14' ) ) );
		$this->assertSame( 'Ended Jan 14. Final cost $28.00 for 7,000 views. $12.00 returned to your Balance.', Campaign_Manager::order_line( 'after', array( 'pricing_model' => 'cpm', 'amount' => 40, 'used' => 28, 'views' => 7000, 'returned' => 12, 'ended' => 'Jan 14' ) ) );
		$this->assertSame( 'Ended Jan 14. Final cost $25.00 for 9,870 views and 214 clicks.', Campaign_Manager::order_line( 'after', array( 'pricing_model' => 'flat', 'amount' => 25, 'views' => 9870, 'clicks' => 214, 'ended' => 'Jan 14' ) ) );
	}

	/** The approval money line for a budget reads the same shared words. */
	public function test_approval_money_line_uses_the_shared_words(): void {
		$this->fund( 100 );
		$sent = $this->send( 'Clicks', (int) $this->package( 'cpc' )->id );
		wp_set_current_user( $this->admin );
		$this->assertTrue( Ad_Submission_Manager::get_instance()->approve( (int) $sent->id ) );
		$this->assertStringStartsWith( 'Used $0.00 of $50.00. $50.00 still held.', Ad_Submission_Manager::money_line( (int) $sent->id ) );
	}

	/** Step 1 prints each package's order-box words, covered and short, from the shared function. */
	public function test_ad_form_is_three_steps_with_the_order_box(): void {
		$pkg  = $this->package( 'cpm' );
		$html = $this->ad_form();

		$this->assertSame( 3, preg_match_all( '/class="wbam-wizard-step[^"]*" data-step="/', $html ) );
		$this->assertStringContainsString( 'What you&#039;re buying', $html );
		$this->assertStringContainsString( 'class="wbam-order-box"', $html );
		$this->assertStringContainsString( esc_attr( Campaign_Manager::order_line( 'before', Campaign_Manager::package_facts( $pkg ) ) ), $html );
		$this->assertStringContainsString( esc_attr( Campaign_Manager::order_line( 'before', Campaign_Manager::package_facts( $pkg, true ) ) ), $html );
		// No campaign name and no campaign picker on an advertiser screen (owner design).
		$this->assertStringNotContainsString( 'campaign_name', $html );
		$this->assertStringNotContainsString( 'existing_campaign_id', $html );
	}

	/** The three Balance cases name the button and the note from one place (portal.js wbamOrderBox(), used by the ad and the listing). */
	public function test_review_balance_cases_name_the_button(): void {
		$js = (string) file_get_contents( WBAM_PRO_PATH . 'assets/js/portal.js' ) . file_get_contents( WBAM_PRO_PATH . 'assets/js/portal-wizards.js' );
		$this->assertSame( 2, substr_count( $js, 'wbamOrderBox(this.$wizard.find' ) + substr_count( $js, 'wbamOrderBox($box, {' ), 'The ad and the listing wizards both call the one renderer.' );
		preg_match( '/function wbamOrderBox\(.*?\n    \}/s', $js, $m );
		$body = $m[0] ?? '';
		$this->assertNotSame( '', $body );
		$this->assertStringContainsString( 'sendFromBalance', $body, 'Covers: "Send ad, $25.00 from Balance".' );
		$this->assertStringContainsString( 'noCardNeeded', $body );
		$this->assertStringContainsString( 'payBalanceFirst', $body, 'Partly: what the Balance gives is used first (Credits_Bridge::pay_split()).' );
		$this->assertStringContainsString( 'payAllBack', $body, 'None: all of it comes back if not approved.' );
		$this->assertStringContainsString( 'sendAndPay', $body );
		$this->assertStringContainsString( 'payMinimum', $body, 'Below the smallest online payment: what is over the shortfall stays in the Balance, and is said.' );
		$this->assertStringNotContainsString( 'payRounded', $body, 'Exact cents: no "Online payments are in whole amounts" note.' );

	}

	/** A version: no money in its notice, its form or its row, and it says review (QA 4, 5). */
	public function test_version_shows_no_money_and_says_review(): void {
		$this->fund( 100 );
		$pkg   = $this->package( 'flat' );
		$first = $this->send( 'First', (int) $pkg->id );
		$order = (int) $first->campaign_id;

		$_GET['order'] = $order;
		$form          = $this->ad_form();
		$this->assertStringContainsString( 'name="order_id" value="' . $order . '"', $form );
		$this->assertStringContainsString( 'It adds no money', $form );
		$this->assertStringContainsString( 'data-start-step="2"', $form );
		$this->assertStringNotContainsString( 'wbam-credit-banner', $form, 'A version pays nothing, so there is no pay box.' );
		unset( $_GET['order'] );

		$second = $this->send( 'Second', 0, $order );
		$this->assertNotWPError( $second );
		$next = Ad_Submission_Manager::get_instance()->next_step( $second, 'pending' );
		$this->assertSame( 'Waiting for the site owner to review it. The decision shows here and in Recent Activity.', $next );
		$this->assertStringNotContainsString( '$', $next );
		// The order's first version still says what its order holds.
		$this->assertStringContainsString( '$25.00 is held', Ad_Submission_Manager::get_instance()->next_step( $first, 'pending' ) );

		$html = $this->ads_tab();
		preg_match_all( '/<li class="wbam-ad-row wbam-ad-row--[a-z_]+ wbam-ad-row--version".*?<\/li>/s', $html, $rows );
		$this->assertCount( 2, $rows[0] );
		foreach ( $rows[0] as $row ) {
			$this->assertStringNotContainsString( '$', $row, 'A version row shows no money.' );
		}
	}

	/** My ads: versions under their order, its real dates, open versions only (QA 6). */
	public function test_my_ads_groups_versions_under_their_order(): void {
		$this->fund( 100 );
		$pkg    = $this->package( 'flat' );
		$first  = $this->send( 'First', (int) $pkg->id );
		$order  = (int) $first->campaign_id;
		$second = $this->send( 'Second', 0, $order );
		$third  = $this->send( 'Third', 0, $order );

		wp_set_current_user( $this->admin );
		$manager = Ad_Submission_Manager::get_instance();
		$this->assertTrue( $manager->approve( (int) $first->id ) );
		$this->assertTrue( $manager->reject( (int) $third->id, 'No' ) );
		wp_set_current_user( $this->user );

		$campaign = Campaign_Manager::get_instance()->get( $order );
		$states   = $manager->ad_states( $this->advertiser, array_map( 'get_post', array( (int) $first->ad_id, (int) $second->ad_id, (int) $third->ad_id ) ) );
		$this->assertSame( $states[ (int) $first->ad_id ]['order'], $states[ (int) $second->ad_id ]['order'], 'One order for both versions.' );
		$this->assertSame( 2, $states[ (int) $first->ad_id ]['order']['open'], 'The rejected version is not counted.' );
		$dates = wbam_pro_date_range( (string) $campaign->start_date, (string) $campaign->end_date ); // Both years when they differ (QA step 3).
		$this->assertSame( $dates, $states[ (int) $first->ad_id ]['order']['dates'] );
		$this->assertSame( $dates, $states[ (int) $second->ad_id ]['dates'], 'A waiting version shows its order\'s real dates, not "30 days from approval".' );
		$this->assertStringStartsWith( 'Paid $25.00.', $states[ (int) $first->ad_id ]['order']['money'] );

		$html = $this->ads_tab();
		$this->assertSame( 1, substr_count( $html, 'class="wbam-order ' ), 'One order row.' );
		$this->assertSame( 1, substr_count( $html, 'Paid $25.00.' ), 'The order\'s money is said once.' );
		$this->assertStringContainsString( '2 versions', $html );
		$this->assertStringContainsString( 'order=' . $order, $html, 'Add a version while the order takes one.' );
		$this->assertStringNotContainsString( 'New campaign', $html );
		$this->assertStringNotContainsString( 'Edit campaign', $html );
	}

	/** A managed advertiser never sees money in the new ad or My ads. */
	public function test_managed_sees_no_money(): void {
		Advertiser_Manager::get_instance()->update( (int) $this->advertiser->id, array( 'billing_mode' => 'managed' ) );
		$pkg   = $this->package( 'cpc' );
		$first = $this->send( 'Managed', (int) $pkg->id );
		$this->assertNotWPError( $first );

		$form = $this->ad_form();
		$this->assertStringNotContainsString( 'data-order-line', $form );
		$this->assertStringNotContainsString( 'wbam-credit-banner', $form );
		$this->assertDoesNotMatchRegularExpression( '/>[^<]*\$\d/', $form, 'No amount in the form text.' );

		$html = $this->ads_tab();
		$this->assertStringContainsString( 'class="wbam-order ', $html );
		$this->assertDoesNotMatchRegularExpression( '/>[^<]*\$\d/', $html, 'No amount on My ads.' );
		$this->assertStringNotContainsString( 'no extra cost', $html );
	}
}
