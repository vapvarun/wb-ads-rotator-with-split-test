<?php
/**
 * Step 4 of the advertiser order (card 10579111511): the QA gaps from the
 * real Stripe/PayPal walks (steps 2 and 3, J7, J8) and the owner's 6 Dec
 * 2026 decisions.
 *
 * - The pay note is true in every Balance case (Credits_Bridge::pay_split(),
 *   mirrored by portal.js wbamPaySplit()), and a waiting order says its
 *   amount once.
 * - A payment notice leaves with its deleted ad; the delete confirm of an
 *   unpaid ad says nothing was charged.
 * - An order that ever touched money is cancelled, never hard-deleted.
 * - The old Campaigns-tab create/edit forms are gone.
 * - Owner and advertiser words: Held, views, versions add no money, takedowns.
 * - One receipt for a card payment; managed advertisers see no money.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Core\Revenue_Ledger;
use WBAM_Pro\Core\Revenue_Query;
use WBAM_Pro\Core\Template_Loader;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;
use WBAM_Pro\Modules\Campaigns\Campaign_Manager;

/**
 * @group pro
 */
class Test_Order_Step4 extends Pro_Test_Case {

	private int $user;
	private int $admin;
	private object $advertiser;
	private int $package_id;

	/** @var array<int,array> Emails sent in the test. */
	private array $mail = array();

	public function set_up(): void {
		parent::set_up();
		$this->snapshot_options( array( 'wbam_credits_payment_method', 'wbcom_credits_gateway_settings_wbam-pro', 'wbam_credit_price_cents' ) );
		global $wpdb;
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}wbam_revenue" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_packages WHERE name LIKE 'Step4 %'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		update_option( 'wbam_credit_price_cents', 100 );
		$this->online( true );
		add_filter( 'wbcom_credits_active_slug', array( $this, 'slug' ) );
		add_filter( 'wbam_pro_can_purchase_credits', '__return_true' );
		add_filter( 'pre_wp_mail', array( $this, 'catch_mail' ), 10, 2 );
		wp_cache_flush();

		$this->admin      = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $this->user );
		Advertiser_Manager::get_instance()->update_status( (int) $this->advertiser->id, 'active' );
		$this->advertiser = Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id );
		$this->package_id = $this->package( 'flat' );
		wp_set_current_user( $this->user );
	}

	public function tear_down(): void {
		remove_filter( 'wbcom_credits_active_slug', array( $this, 'slug' ) );
		remove_filter( 'wbam_pro_can_purchase_credits', '__return_true' );
		remove_filter( 'pre_wp_mail', array( $this, 'catch_mail' ), 10 );
		$_GET = array();
		parent::tear_down();
	}

	public function slug(): string {
		return Credits_Bridge::SLUG;
	}

	public function catch_mail( $short, $atts ) {
		$this->mail[] = $atts;
		return true;
	}

	private function online( bool $on ): void {
		update_option( 'wbcom_credits_gateway_settings_wbam-pro', $on ? array( 'stripe' => array( 'enabled' => 1, 'mode' => 'test', 'secret_key_test' => 'sk_test_placeholder' ) ) : array() );
		wp_cache_flush();
	}

	private function package( string $model ): int {
		global $wpdb;
		$row = array(
			'name'              => 'Step4 ' . $model,
			'pricing_model'     => $model,
			'status'            => 'active',
			'requires_approval' => 1,
			'duration_days'     => 30,
			'max_ads'           => 3,
			'created_at'        => current_time( 'mysql' ),
		);
		$row += 'cpc' === $model
			? array(
				'price'          => 0,
				'price_per_unit' => 0.50,
				'clicks_limit'   => 100,
			)
			: array( 'price' => 25.00 );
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

	private function send( string $title = 'Step4 ad', int $order_id = 0, int $package_id = 0 ) {
		return Ad_Submission_Manager::get_instance()->submit_ad(
			$this->advertiser->id,
			array(
				'title'     => $title,
				'ad_type'   => 'image',
				'image_url' => self::own_image_url( (int) $this->advertiser->id ),
				'link_url'  => 'https://example.com',
			),
			$order_id ? 0 : ( $package_id ? $package_id : $this->package_id ),
			$order_id ? array( 'order_id' => $order_id ) : array()
		);
	}

	private function ads_tab(): string {
		$shortcodes = new \WBAM_Pro\Modules\Advertisers\Advertiser_Shortcodes();
		$render     = new \ReflectionMethod( $shortcodes, 'render_tab_ads' );
		ob_start();
		$render->invoke( $shortcodes, Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id ) );
		return (string) ob_get_clean();
	}

	private function as_admin( callable $fn ) {
		wp_set_current_user( $this->admin );
		$out = $fn();
		wp_set_current_user( $this->user );
		return $out;
	}

	/** The words of every split, the same rule PHP and portal.js use (QA step 2 gap 1). */
	public function split_cases(): array {
		return array(
			// due, balance, amount, minimum, from, after.
			'no Balance, exact cents'         => array( 99.99, 0.00, 99.99, false, 0.00, 0.00 ),
			'partly, exact cents'             => array( 40.00, 10.01, 29.99, false, 10.01, 0.00 ),
			'partly, exact'                   => array( 40.00, 10.00, 30.00, false, 10.00, 0.00 ),
			'minimum top-up'                  => array( 3.00, 1.00, 10.00, true, 0.00, 8.00 ),
			'minimum, Balance left alone'     => array( 5.00, 0.01, 10.00, true, 0.00, 5.01 ),
			'minimum, $95.00 and $99.99'      => array( 99.99, 95.00, 10.00, true, 89.99, 5.01 ),
		);
	}

	/** Gap 1: the Review note never says a Balance is used that the charge leaves alone. */
	public function test_pay_note_is_true_in_every_balance_case(): void {
		// A minimum charge that covers the order leaves a tiny Balance alone: never "used first".
		$tiny = Credits_Bridge::pay_split( 5.00, 0.01, 10.00, true );
		$this->assertSame( 'If the ad isn\'t approved, all $5.00 comes back to your Balance. The smallest online payment is $10.00, so $5.01 stays in your Balance.', $tiny['note'] );
		$this->assertStringNotContainsString( 'used first', $tiny['note'], 'The old note: "Your $0.01 is used first ... $0.01 stays in your Balance".' );

		// Exact cents: the whole Balance is used and nothing is left over to explain.
		$partly = Credits_Bridge::pay_split( 40.00, 10.01, 29.99, false );
		$this->assertSame( '$10.01 of your Balance is used first. If the ad isn\'t approved, all $40.00 comes back to your Balance.', $partly['note'] );
		$this->assertSame( '$89.99 of your Balance is used first. If the ad isn\'t approved, all $99.99 comes back to your Balance. The smallest online payment is $10.00, so $5.01 stays in your Balance.', Credits_Bridge::pay_split( 99.99, 95.00, 10.00, true )['note'] );
		$this->assertStringNotContainsString( 'whole amounts', Credits_Bridge::pay_split( 99.99, 0.00, 100.00, false )['note'], 'An older SDK\'s rounding is said plainly.' );
		$this->assertSame( '', Credits_Bridge::pay_split( 40.00, 10.00, 30.00, false )['rest'], 'Nothing left over: no leftover line.' );
		$this->assertSame( 'The smallest online payment is $10.00, so $8.00 stays in your Balance.', Credits_Bridge::pay_split( 3.00, 1.00, 10.00, true )['rest'] );

		// The SDK minimum is the one it charges by.
		$this->assertSame( Credits_Bridge::MIN_TOPUP_CREDITS, Credits_Bridge::online_checkout_config()['min_credits'] );

		foreach ( $this->split_cases() as $name => $c ) {
			$split = Credits_Bridge::pay_split( $c[0], $c[1], $c[2], $c[3] );
			$this->assertEqualsWithDelta( $c[4], $split['from'], 0.001, $name );
			$this->assertEqualsWithDelta( $c[5], $split['after'], 0.001, $name );
			// The Balance used plus the charge is exactly the order; only the minimum leaves money over.
			$this->assertEqualsWithDelta( $c[0], $split['from'] + $c[2] - ( $split['after'] - ( $c[1] - $split['from'] ) ), 0.001, $name );
		}
	}

	/** Gap 1: portal.js works the split out by the same rule (run in node). */
	public function test_portal_js_split_matches_php(): void {
		$node = trim( (string) shell_exec( 'command -v node' ) );
		if ( '' === $node ) {
			$this->markTestSkipped( 'node is not installed.' );
		}
		$js = (string) file_get_contents( WBAM_PRO_PATH . 'assets/js/portal.js' ) . file_get_contents( WBAM_PRO_PATH . 'assets/js/portal-wizards.js' );
		$this->assertSame( 1, preg_match( '/function wbamPaySplit\(.*?\n    \}/s', $js, $m ), 'portal.js has wbamPaySplit().' );
		$cases  = array_values( $this->split_cases() );
		$script = $m[0] . ';console.log(JSON.stringify(' . wp_json_encode( $cases ) . '.map(function(c){return wbamPaySplit(c[0],c[1],c[2]);})));';
		$file   = wp_tempnam( 'split.js' );
		file_put_contents( $file, $script ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$out = json_decode( (string) shell_exec( escapeshellarg( $node ) . ' ' . escapeshellarg( $file ) ), true );
		unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		foreach ( $cases as $i => $c ) {
			$php = Credits_Bridge::pay_split( $c[0], $c[1], $c[2], $c[3] );
			$this->assertEqualsWithDelta( $php['from'], $out[ $i ]['from'], 0.001 );
			$this->assertEqualsWithDelta( $php['after'], $out[ $i ]['after'], 0.001 );
		}
		$this->assertStringNotContainsString( 'payUsedFirst', $js, 'The old "Your %s is used first" note is gone.' );
	}

	/** Gap 3: a waiting order says its amount once, on the Pay button; manual sites keep "Short by". */
	public function test_waiting_order_says_its_amount_once(): void {
		$this->fund( 2 ); // $0.02.
		$sent = $this->send();
		$this->assertSame( Ad_Submission::AWAITING_PAYMENT, $sent->status );

		$html = $this->ads_tab();
		$this->assertStringContainsString( 'Pay $24.98 now', $html, 'The exact shortfall, to the cent.' );
		$this->assertStringNotContainsString( 'Short by', $html, 'The old row: "Short by $24.98" beside "Pay $25.00 now".' );
		$this->assertStringNotContainsString( 'stays in your Balance', $html, 'Old: "Online payments are in whole amounts, so $0.02 stays in your Balance."' );

		// Negative: a manual-payment site has no Pay button, so the shortfall is the line.
		$this->online( false );
		$this->assertStringContainsString( 'Short by $24.98', $this->ads_tab() );
	}

	/** Gap 2: a payment notice leaves with its deleted ad, and no link carries the pay-return args. */
	public function test_payment_notice_leaves_with_a_deleted_ad(): void {
		$sent    = $this->send();
		$manager = Ad_Submission_Manager::get_instance();
		$_GET    = array(
			'wbam_pay' => 'pending',
			'wbam_ad'  => (string) $sent->ad_id,
		);
		$_SERVER['REQUEST_URI'] = '/dashboard/?tab=ads&wbam_pay=pending&wbam_ad=' . (int) $sent->ad_id;
		$html                   = $this->ads_tab();
		$this->assertStringContainsString( 'wbam-portal-notice" data-ad-id="' . (int) $sent->ad_id . '"', $html, 'The notice is removable in place.' );
		$this->assertStringContainsString( 'Payment sent.', $html );
		preg_match_all( '/href="[^"]*wbam_pay=[^"]*"/', $html, $links );
		$this->assertSame( array(), $links[0], 'No link keeps the pay-return args (Add a version, Edit, Stats).' );

		wp_delete_post( (int) $sent->ad_id, true );
		$this->assertSame( array(), $manager->pay_return_notice( (int) $this->advertiser->id, (int) $sent->ad_id, 'pending' ), 'Old code said "Payment received" for a deleted ad.' );
		$this->assertStringNotContainsString( 'Payment sent', $this->ads_tab() );

		$js = (string) file_get_contents( WBAM_PRO_PATH . 'assets/js/portal.js' ) . file_get_contents( WBAM_PRO_PATH . 'assets/js/portal-wizards.js' );
		$this->assertStringContainsString( "here.searchParams.delete('wbam_pay')", $js, 'Delete drops the pay-return args from the address.' );
	}

	/** Gap 4: deleting an unpaid ad says nothing was charged. */
	public function test_unpaid_delete_confirm_says_nothing_was_charged(): void {
		$this->send();
		$html = $this->ads_tab();
		$this->assertMatchesRegularExpression( '/wbam-delete-ad[^>]*data-unpaid="1"/', $html );
		$js = (string) file_get_contents( WBAM_PRO_PATH . 'assets/js/portal.js' ) . file_get_contents( WBAM_PRO_PATH . 'assets/js/portal-wizards.js' );
		$this->assertStringContainsString( "attr('data-unpaid')", $js );

		// Negative: a held ad says what comes back, not "nothing was charged".
		$this->fund( 2500 );
		$this->send( 'Held one' );
		$this->assertSame( 1, preg_match_all( '/data-unpaid="1"/', $this->ads_tab() ) );
	}

	/** B: an order that held money is cancelled, never deleted; one that never did is deleted. */
	public function test_order_with_money_is_cancelled_not_deleted(): void {
		$this->fund( 2500 );
		$sent     = $this->send();
		$order_id = (int) $sent->campaign_id;
		$manager  = Campaign_Manager::get_instance();
		$this->assertTrue( Campaign_Manager::keeps_on_delete( $manager->get( $order_id ) ) );
		$this->assertSame( 0, $this->balance(), 'The order holds $25.00.' );

		$this->assertTrue( $this->as_admin( fn() => $manager->delete( $order_id ) ) );
		$kept = $manager->get( $order_id );
		$this->assertNotNull( $kept, 'The record stays for the money trail (old code deleted the row).' );
		$this->assertSame( 'cancelled', $kept->status );
		$this->assertSame( 2500, $this->balance(), 'What it held came back, once.' );

		// A second Delete: it has ended, so it is refused and nothing moves.
		$again = $this->as_admin( fn() => $manager->delete( $order_id ) );
		$this->assertWPError( $again );
		$this->assertSame( 'campaign_kept', $again->get_error_code() );
		$this->assertSame( 2500, $this->balance() );
		$this->assertSame( array(), Revenue_Query::billing_mismatches() );

		// Negative: an order that never touched money (waiting for payment) is deleted.
		$other  = Advertiser_Manager::get_instance()->get_or_create( (int) self::factory()->user->create() );
		Advertiser_Manager::get_instance()->update_status( (int) $other->id, 'active' );
		$unpaid = Ad_Submission_Manager::get_instance()->submit_ad( (int) $other->id, array( 'title' => 'Unpaid', 'ad_type' => 'image', 'image_url' => self::own_image_url( (int) $other->id ), 'link_url' => 'https://example.com' ), $this->package_id ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertSame( Ad_Submission::AWAITING_PAYMENT, $unpaid->status );
		$this->assertFalse( Campaign_Manager::keeps_on_delete( $manager->get( (int) $unpaid->campaign_id ) ) );
		$this->assertTrue( $this->as_admin( fn() => $manager->delete( (int) $unpaid->campaign_id ) ) );
		$this->assertNull( $manager->get( (int) $unpaid->campaign_id ) );

		// The batch read agrees with the single one.
		$map = Campaign_Manager::keeps_on_delete_map( array( $kept ) );
		$this->assertTrue( $map[ $order_id ] );
	}

	/** B: REST says cancelled; deleting the advertiser keeps every order and ledger row (card 10579127496). */
	public function test_rest_and_advertiser_delete_keep_the_money_trail(): void {
		$this->fund( 2500 );
		$order_id = (int) $this->send()->campaign_id;
		$response = $this->as_admin(
			function () use ( $order_id ) {
				$request = new \WP_REST_Request( 'DELETE', '/wbam-pro/v1/campaigns/' . $order_id );
				return rest_get_server()->dispatch( $request );
			}
		);
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'deleted' => false, 'cancelled' => true ), $response->get_data() ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertNotNull( Campaign_Manager::get_instance()->get( $order_id ), 'REST kept it.' );

		// Deleting the advertiser keeps every order (card 10579127496: the cascade is gone, records stay).
		$this->assertTrue( $this->as_admin( fn() => Advertiser_Manager::get_instance()->delete( (int) $this->advertiser->id ) ) );
		$this->assertNull( Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id ) );
		$this->assertNotNull( Campaign_Manager::get_instance()->get( $order_id ), 'No purge: the order stays.' );

		$this->assertEqualsWithDelta( 0.0, Revenue_Ledger::net_charged( (int) $this->advertiser->id, 'campaign', $order_id ), 0.001 );
		$this->assertNotEmpty( Revenue_Ledger::charges_by_item( (int) $this->advertiser->id, 'campaign', array( $order_id ) ), 'Its ledger rows stay.' );
	}

	/** C: the old Campaigns-tab create/edit forms are gone; their URLs show the list. */
	public function test_campaign_forms_are_gone(): void {
		foreach ( array( 'render_campaign_form', 'process_campaign_submission', 'render_edit_campaign_form', 'process_campaign_update', 'process_campaign_delete' ) as $method ) {
			$this->assertFalse( method_exists( \WBAM_Pro\Modules\Advertisers\Advertiser_Shortcodes::class, $method ), $method );
		}
		$_GET       = array(
			'tab'    => 'campaigns',
			'action' => 'new',
		);
		$shortcodes = new \WBAM_Pro\Modules\Advertisers\Advertiser_Shortcodes();
		$render     = new \ReflectionMethod( $shortcodes, 'render_tab_campaigns' );
		ob_start();
		$render->invoke( $shortcodes, $this->advertiser );
		$html = (string) ob_get_clean();
		$this->assertStringNotContainsString( 'campaign_name', $html );
		$this->assertStringNotContainsString( 'wbam-campaign-form', $html );
		$this->assertStringNotContainsString( 'action=new&amp;tab=campaigns', $html );
		$this->assertStringNotContainsString( "'action' => 'new'", (string) file_get_contents( WBAM_PRO_PATH . 'templates/portal/tabs/campaigns.php' ) );
	}

	/** D: no member- or owner-facing string says "Reserved" or "impressions". */
	public function test_money_and_delivery_words_say_held_and_views(): void {
		$bad = array();
		foreach ( array( WBAM_PRO_PATH, WBAM_PATH ) as $root ) {
			foreach ( array( 'includes', 'templates' ) as $dir ) {
				if ( ! is_dir( $root . $dir ) ) {
					continue;
				}
				$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . $dir ) );
				foreach ( $files as $file ) {
					// AI ability descriptions name the API's own fields.
					if ( '.php' !== substr( (string) $file, -4 ) || false !== strpos( (string) $file, 'abilities' ) ) {
						continue;
					}
					foreach ( file( (string) $file ) as $n => $line ) {
						if ( preg_match( "/(?:__|_e|_n|_x|esc_html__|esc_html_e|esc_attr__|esc_attr_e)\(\s*'[^']*\b(?:Reserved|[Ii]mpressions?)\b/", $line ) ) {
							$bad[] = basename( (string) $file ) . ':' . ( $n + 1 );
						}
					}
				}
			}
		}
		$this->assertSame( array(), $bad );
	}

	/** Step 3 bug 1: approving a later version says it adds no money. */
	public function test_version_approve_confirm_says_no_money(): void {
		$this->fund( 2500 );
		$first   = $this->send( 'V1' );
		$version = $this->send( 'V2', (int) $first->campaign_id );
		$manager = Ad_Submission_Manager::get_instance();
		$confirm = $manager->approve_confirm( $version, false, \WBAM_Pro\Modules\Packages\Package_Manager::get_instance()->get( $this->package_id ), $this->advertiser, '' );
		$this->assertStringContainsString( 'It adds no money', $confirm );
		$this->assertStringNotContainsString( '$25.00', $confirm, 'Old: "the advertiser pays the $25.00 package price".' );
		// Negative: the order's first version still names its money.
		$this->assertStringContainsString( '$25.00', $manager->approve_confirm( $first, false, \WBAM_Pro\Modules\Packages\Package_Manager::get_instance()->get( $this->package_id ), $this->advertiser, '' ) );
	}

	/** Step 3 bugs 2, 3, 4: takedown words, the order's after-state and its own status. */
	public function test_takedown_words(): void {
		$this->fund( 2500 );
		$manager = Ad_Submission_Manager::get_instance();
		$first   = $this->send( 'V1' );
		$second  = $this->send( 'V2', (int) $first->campaign_id );
		$this->as_admin(
			function () use ( $manager, $first, $second ) {
				$manager->approve( (int) $first->id );
				$manager->approve( (int) $second->id );
			}
		);

		// V1 taken down while V2 runs: nothing back yet, and the reason is said.
		$this->assertSame( 'This order paid $25.00. "V2" is still live, so nothing comes back yet.', $manager->order_still_open_line( $manager->get( (int) $first->id ) ) );
		$this->as_admin( fn() => $manager->reject( (int) $first->id, 'Old artwork' ) );
		$this->assertSame( 'This order paid $25.00. "V2" is still live, so nothing comes back yet.', Ad_Submission_Manager::money_line( (int) $first->id ), 'Old: "Nothing was charged for this ad."' );
		$states = $manager->ad_states( $this->advertiser, array( get_post( (int) $first->ad_id ) ) );
		$this->assertSame( 'taken_down', $states[ (int) $first->ad_id ]['key'] );
		$this->assertSame( 'ended', $states[ (int) $first->ad_id ]['group'], 'Not counted under Not approved.' );
		$this->assertSame( 'Taken down by the site owner', \WBAM_Pro\Core\Status_Labels::get_label( 'ad', 'taken_down' ) );
		$this->assertSame( 0, $manager->ad_group_counts( (int) $this->advertiser->id )['not_approved'], 'The SQL count agrees.' );

		// V2, the last version, taken down: the order says what came back.
		$this->as_admin( fn() => $manager->reject( (int) $second->id, 'Season over' ) );
		$this->assertSame( 2500, $this->balance() );
		$html = $this->ads_tab();
		$this->assertStringContainsString( '$25.00 returned to your Balance.', $html );
		$this->assertStringNotContainsString( 'Not charged', $html );
		$this->assertStringContainsString( 'Taken down by the site owner: &quot;Season over&quot;', $html );
		$notes = wp_list_pluck( Credits_Bridge::get_ledger( (int) $this->advertiser->id, 5, 0 ), 'note' );
		$this->assertContains( 'Released: V2 taken down', $notes, 'Old: "Refund for rejected ad submission #84".' );

		// Negative: an ad rejected before it ever ran is still "Not approved".
		$never = $this->send( 'Never ran' );
		$this->as_admin( fn() => $manager->reject( (int) $never->id, 'No' ) );
		$this->assertSame( 'rejected', $manager->ad_states( $this->advertiser, array( get_post( (int) $never->ad_id ) ) )[ (int) $never->ad_id ]['key'] );
	}

	/** Polish: dates across years name both years; a waiting order shows no empty bar. */
	public function test_date_range_and_no_empty_bar(): void {
		$this->assertSame( 'Dec 6, 2026 - Jan 5, 2027', wbam_pro_date_range( '2026-12-06 12:00:00', '2027-01-05 12:00:00' ) );
		$this->assertSame( 'Mar 1 - Mar 31, 2027', wbam_pro_date_range( '2027-03-01 12:00:00', '2027-03-31 12:00:00' ) );
		$this->fund( 2500 );
		$this->send();
		$this->assertStringNotContainsString( '<progress', $this->ads_tab(), 'Old: an empty bar under "Starts when approved".' );
	}

	/** J8 gap 6: a card payment sends one receipt, never "waiting for payment" plus "funds added". */
	public function test_card_payment_sends_one_receipt(): void {
		$this->fund( 1 ); // $0.01.
		$email      = get_userdata( $this->user )->user_email;
		$this->mail = array();
		$sent       = $this->send();
		$this->assertSame( array(), array_values( array_filter( $this->mail, fn( $m ) => $email === $m['to'] ) ), 'At "Send and pay" the advertiser is at the checkout: no "Waiting for payment" email.' );

		$this->mail = array();
		$this->fund( 2499 ); // The card payment lands: the exact $24.99 shortfall.
		$mine = array_values( array_filter( $this->mail, fn( $m ) => $email === $m['to'] ) );
		$this->assertCount( 1, $mine, 'Old: "Funds added" as well.' );
		$this->assertStringContainsString( 'Payment received', $mine[0]['subject'] );
		$this->assertStringContainsString( 'Payment received. $25.00 is held until the ad is reviewed.', $mine[0]['message'] );
		$this->assertStringNotContainsString( 'stays in your Balance', $mine[0]['message'], 'Old: "and $0.01 stays in your Balance" after a rounded-up $25.00.' );
		$this->assertSame( 'pending', Ad_Submission_Manager::get_instance()->get( (int) $sent->id )->status );

		// Negative: a plain top-up with nothing waiting still says "Funds added".
		$this->mail = array();
		$this->fund( 500 );
		$this->assertStringContainsString( 'Funds added', $this->mail[0]['subject'] ?? '' );
	}

	/** J8 gap 7: a version's receipt says it adds no money. */
	public function test_version_receipt_adds_no_money(): void {
		$this->fund( 2500 );
		$first      = $this->send( 'V1' );
		$this->mail = array();
		$this->send( 'V2', (int) $first->campaign_id );
		$message = (string) ( $this->mail[ count( $this->mail ) - 1 ]['message'] ?? '' );
		$this->assertStringContainsString( 'It adds no money', $message );
		$this->assertStringNotContainsString( 'Held:', $message );
	}

	/** J8 gap 9: one ad count, the one My ads shows. */
	public function test_one_ad_count_rule(): void {
		$this->fund( 2500 );
		$first = $this->send( 'V1' );
		$this->send( 'V2', (int) $first->campaign_id );
		$this->assertSame( $this->as_admin( fn() => Ad_Submission_Manager::get_instance()->ad_group_counts( (int) $this->advertiser->id )['all'] ), Ad_Submission_Manager::ad_totals( array( (int) $this->advertiser->id ) )[ (int) $this->advertiser->id ] );
	}

	/** J7: a managed advertiser is never told to add funds, and the owner is told it is billed offline. */
	public function test_managed_sees_no_money_steps(): void {
		Advertiser_Manager::get_instance()->update( (int) $this->advertiser->id, array( 'billing_mode' => 'managed' ) );
		$managed  = Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id );
		$overview = (string) Template_Loader::load_template( 'portal/tabs/overview', array( 'advertiser' => $managed ), true );
		$this->assertStringNotContainsString( 'Add funds', $overview );
		$this->assertStringNotContainsString( 'Top up your Balance', $overview );

		$form = (string) Template_Loader::load_template( 'portal/ad-form', array( 'advertiser' => $managed, 'ad_id' => 0, 'is_edit' => false ), true ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertStringContainsString( 'Each option says where your ad shows and for how long.', $form );
		$this->assertStringNotContainsString( 'what it costs', $form );

		$sent    = $this->send( 'Managed ad' );
		$confirm = Ad_Submission_Manager::get_instance()->approve_confirm( $sent, false, \WBAM_Pro\Modules\Packages\Package_Manager::get_instance()->get( $this->package_id ), $managed, '' );
		$this->assertStringContainsString( 'billed offline', $confirm );
		$this->assertStringNotContainsString( 'kept as payment', $confirm );
	}

	/** J7 gap 5: a per-click statement counts clicks and dates the run as the order row does. */
	public function test_per_click_statement_counts_clicks(): void {
		$this->fund( 5000 );
		$sent = $this->send( 'Clicks', 0, $this->package( 'cpc' ) );
		$data = \WBAM_Pro\Modules\Advertisers\Advertiser_Documents::statement_data( Campaign_Manager::get_instance()->get( (int) $sent->campaign_id ) );
		$this->assertSame( 'click', $data['unit'] );
		$this->assertSame( 100, $data['promised'] );
		$this->assertSame( '30 days from approval', $data['dates'] );
		$html = $this->as_admin( fn() => \WBAM_Pro\Modules\Advertisers\Advertiser_Documents::render_admin_statement( (int) $sent->campaign_id ) );
		$this->assertStringContainsString( '0 of 100 clicks', $html );
		$this->assertStringNotContainsString( 'views counted, no limit', $html );
	}
}
