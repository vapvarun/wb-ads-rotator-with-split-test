<?php
/**
 * Owner lists, one WordPress list-table standard (card 10578497311):
 * Link Health and Keywords page with COUNT(*) instead of capping at 20 or
 * loading everything, the keyword link picker reads an admin-only route,
 * A/B tests search, reviews filter by seller, and every list's per-page
 * Screen Option saves through core.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM\Admin\Screen_Options;
use WBAM_Pro\Modules\ABTesting\AB_Test;
use WBAM_Pro\Modules\ABTesting\AB_Test_Manager;
use WBAM_Pro\Modules\Links\Link_Health_Checker;
use WBAM_Pro\Modules\Links\Link_Manager_Pro;
use WP_REST_Request;

class Test_Owner_List_Tables extends Pro_Test_Case {

	public function set_up(): void {
		parent::set_up();
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_link_health" );
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_link_keywords" );
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_ab_tests" );
	}

	private function health_row( array $row ): void {
		global $wpdb;
		$url = $row['url'];
		$wpdb->insert(
			$wpdb->prefix . 'wbam_link_health',
			array_merge(
				array(
					'url_hash'     => md5( $url ),
					'last_checked' => gmdate( 'Y-m-d H:i:s' ),
				),
				$row
			)
		);
	}

	public function test_link_health_pages_past_twenty_and_counts_each_view(): void {
		foreach ( range( 1, 60 ) as $i ) {
			$this->health_row(
				array(
					'url'          => "https://broken.example/{$i}",
					'is_broken'    => 1,
					'status_code'  => 404,
					'last_checked' => gmdate( 'Y-m-d H:i:s', time() - $i ),
				)
			);
		}
		$this->health_row( array( 'url' => 'http://169.254.169.254/', 'is_broken' => 1, 'error_message' => 'Blocked: internal address' ) );
		$this->health_row( array( 'url' => 'https://moved.example/', 'is_redirect' => 1, 'redirect_url' => 'https://new.example/' ) );
		$this->health_row( array( 'url' => 'https://fine.example/' ) );

		$checker = Link_Health_Checker::get_instance();
		$counts  = $checker->get_view_counts();
		$this->assertSame(
			array( 'all' => 63, 'broken' => 60, 'blocked' => 1, 'redirect' => 1, 'ok' => 1 ),
			$counts
		);

		$page_3 = $checker->query_admin( array( 'view' => 'broken', 'limit' => 20, 'offset' => 40 ) );
		$this->assertSame( 60, $page_3['total'] );
		$this->assertCount( 20, $page_3['items'] );
		// Newest check first: the 60th (oldest) broken link is the last row of page 3.
		$this->assertSame( 'https://broken.example/60', end( $page_3['items'] )->url );

		$found = $checker->query_admin( array( 'search' => 'broken.example/60' ) );
		$this->assertSame( 1, $found['total'] );

		$blocked = $checker->query_admin( array( 'view' => 'blocked' ) );
		$this->assertSame( 'http://169.254.169.254/', $blocked['items'][0]->url, 'Blocked is its own view, not mixed into Broken.' );
	}

	public function test_keywords_page_count_and_filter(): void {
		$manager = Link_Manager_Pro::get_instance();
		foreach ( range( 1, 300 ) as $i ) {
			$manager->add_keyword(
				array(
					'link_id' => 1,
					'keyword' => sprintf( 'kw-%03d', $i ),
					'status'  => 0 === $i % 3 ? 'inactive' : 'active',
				)
			);
		}

		$this->assertSame( array( 'all' => 300, 'active' => 200, 'inactive' => 100 ), $manager->keyword_status_counts() );

		$page = $manager->query_keywords( array( 'limit' => 20, 'offset' => 280 ) );
		$this->assertSame( 300, $page['total'] );
		$this->assertCount( 20, $page['items'] );

		$this->assertSame( 100, $manager->query_keywords( array( 'status' => 'inactive' ) )['total'] );
		$hit = $manager->query_keywords( array( 'search' => 'kw-300' ) );
		$this->assertSame( 1, $hit['total'] );
		$this->assertSame( 'kw-300', $hit['items'][0]->keyword );
	}

	public function test_keyword_link_can_be_changed_on_edit(): void {
		$manager = Link_Manager_Pro::get_instance();
		$id      = $manager->add_keyword( array( 'link_id' => 1, 'keyword' => 'move-me' ) );
		$manager->update_keyword( $id, array( 'link_id' => 2 ) );

		$this->assertSame( 2, (int) $manager->get_keyword( $id )->link_id, 'Editing a keyword must save its new link (it was silently dropped).' );
	}

	public function test_link_picker_route_is_admin_only(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$request = new WP_REST_Request( 'GET', '/wbam/v1/links' );
		$request->set_param( 'search', 'a' );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );

		wp_set_current_user( 0 );
		$this->assertContains( rest_do_request( $request )->get_status(), array( 401, 403 ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertArrayHasKey( 'links', $response->get_data() );
	}

	public function test_ab_tests_search_by_name(): void {
		foreach ( array( 'Header banner', 'Sidebar banner', 'Footer text' ) as $name ) {
			$test                 = new AB_Test();
			$test->name           = $name;
			$test->status         = 'running';
			$test->original_ad_id = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad' ) );
			$test->variant_ad_ids = array();
			$test->save();
		}

		$manager = AB_Test_Manager::get_instance();
		$this->assertSame( 2, $manager->get_test_count( '', 'banner' ) );
		$this->assertCount( 2, $manager->get_tests( array( 'search' => 'banner' ) ) );
		$this->assertSame( 0, $manager->get_test_count( 'paused', 'banner' ) );
	}

	public function test_per_page_screen_option_saves_only_registered_names(): void {
		Screen_Options::register( 'wbam-link-health', 'wbam_link_health_per_page', 20 );

		$this->assertSame( 50, apply_filters( 'set-screen-option', false, 'wbam_link_health_per_page', '50' ) );
		$this->assertFalse( apply_filters( 'set-screen-option', false, 'someone_elses_per_page', '50' ) );
	}

	public function test_keyword_bulk_delete_needs_the_list_nonce(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$id = Link_Manager_Pro::get_instance()->add_keyword( array( 'link_id' => 1, 'keyword' => 'keep-me' ) );

		$_GET = array(
			'page'        => 'wbam-link-keywords',
			'action'      => 'delete',
			'keyword_ids' => array( (string) $id ),
			'_wpnonce'    => 'forged',
		);
		$_REQUEST = $_GET;
		add_filter( 'wp_die_handler', static fn() => static function () {
			throw new \RuntimeException( 'died' );
		} );

		try {
			\WBAM_Pro\Modules\Links\Links_Pro_Module::get_instance()->handle_list_bulk_actions();
			$this->fail( 'A forged nonce must stop the bulk action.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'died', $e->getMessage() );
		} finally {
			$_GET     = array();
			$_REQUEST = array();
		}

		$this->assertNotNull( Link_Manager_Pro::get_instance()->get_keyword( $id ) );
	}

	public function test_waiting_words_are_one_set(): void {
		$this->assertSame( 'Waiting for approval', \WBAM_Pro\Core\Status_Labels::get_label( 'advertiser', 'pending' ) );
		$this->assertSame( 'Waiting for review', \WBAM_Pro\Core\Status_Labels::get_label( 'review', 'pending' ) );
		$this->assertSame( 'Waiting for review', \WBAM_Pro\Core\Status_Labels::get_label( 'report', 'pending' ) );
		$this->assertSame( 'Waiting for a reply', \WBAM_Pro\Core\Status_Labels::get_label( 'partnership', 'pending' ) );
		$this->assertSame( 'Waiting for a reply', \WBAM\Modules\Links\Partnership::get_statuses()['pending'] );
	}

	public function test_report_counts_and_seller_filter(): void {
		global $wpdb;
		$seller_a = (int) self::factory()->user->create();
		$seller_b = (int) self::factory()->user->create();
		$wpdb->insert( $wpdb->prefix . 'wbam_advertisers', array( 'user_id' => $seller_a, 'status' => 'active' ) );
		$adv_a = (int) $wpdb->insert_id;
		$wpdb->insert( $wpdb->prefix . 'wbam_advertisers', array( 'user_id' => $seller_b, 'status' => 'active' ) );
		$adv_b = (int) $wpdb->insert_id;
		$wpdb->insert( $wpdb->prefix . 'wbam_classifieds', array( 'post_id' => 900001, 'advertiser_id' => $adv_a, 'status' => 'active' ) );
		$cls_a = (int) $wpdb->insert_id;
		$wpdb->insert( $wpdb->prefix . 'wbam_classifieds', array( 'post_id' => 900002, 'advertiser_id' => $adv_b, 'status' => 'active' ) );
		$cls_b = (int) $wpdb->insert_id;
		foreach ( array( array( $cls_a, 'pending' ), array( $cls_a, 'dismissed' ), array( $cls_b, 'pending' ) ) as $r ) {
			$wpdb->insert(
				$wpdb->prefix . 'wbam_classified_reports',
				array(
					'classified_id'  => $r[0],
					'reporter_name'  => 'T',
					'reporter_email' => 't@example.test',
					'reason'         => 'spam',
					'status'         => $r[1],
					'created_at'     => gmdate( 'Y-m-d H:i:s' ),
				)
			);
		}

		$counts = \WBAM_Pro\Modules\Classifieds\Report::count_by_status( $adv_a );
		$this->assertSame( 2, $counts['all'] );
		$this->assertSame( 1, $counts['pending'] );
		$this->assertSame( 2, \WBAM_Pro\Modules\Classifieds\Report::get_all( array( 'seller' => $adv_a ) )['total'] );
		$this->assertSame( 1, \WBAM_Pro\Modules\Classifieds\Report::get_all( array( 'seller' => $adv_b ) )['total'] );
	}

	public function test_campaign_pricing_and_end_date_filters(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'wbam_campaigns';
		$wpdb->query( "DELETE FROM {$table}" );
		$wpdb->insert( $wpdb->prefix . 'wbam_advertisers', array( 'user_id' => (int) self::factory()->user->create(), 'status' => 'active' ) );
		$owner = (int) $wpdb->insert_id;
		$rows  = array(
			array( 'flat', '2026-03-01 00:00:00' ),
			array( 'cpc', '2026-06-01 00:00:00' ),
			array( 'cpc', null ),
		);
		foreach ( $rows as $i => $r ) {
			$wpdb->insert( $table, array( 'name' => 'C' . $i, 'advertiser_id' => $owner, 'pricing_model' => $r[0], 'end_date' => $r[1], 'status' => 'active' ) );
		}
		$manager = \WBAM_Pro\Modules\Campaigns\Campaign_Manager::get_instance();

		$this->assertSame( 2, (int) $manager->get_count( array( 'pricing_model' => 'cpc' ) ) );
		$this->assertSame( 1, (int) $manager->get_count( array( 'end_from' => '2026-05-01 00:00:00', 'end_to' => '2026-07-01 00:00:00' ) ) );

		// Ending soonest: no end date goes last.
		$names = wp_list_pluck( $manager->get_campaigns( array( 'orderby' => 'end_date', 'order' => 'ASC' ) ), 'name' );
		$this->assertSame( array( 'C0', 'C1', 'C2' ), $names );
	}

	/**
	 * Render a list table's rows and collect any PHP deprecation raised.
	 *
	 * @param \WP_List_Table $table Prepared table.
	 * @return array{0: string, 1: string[]}
	 */
	private function render_rows_catching_deprecations( $table ): array {
		$deprecations = array();
		set_error_handler(
			static function ( $errno, $errstr, $file, $line ) use ( &$deprecations ) {
				$deprecations[] = $errstr . ' @ ' . basename( $file ) . ':' . $line;
				return true;
			},
			E_DEPRECATED | E_USER_DEPRECATED
		);
		ob_start();
		$table->display_rows();
		$html = (string) ob_get_clean();
		restore_error_handler();

		return array( $html, $deprecations );
	}

	public function test_campaign_with_a_deleted_ad_renders_without_deprecation(): void {
		global $wpdb;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'wbam-ad_page_wbam-campaigns' );
		$wpdb->insert( $wpdb->prefix . 'wbam_advertisers', array( 'user_id' => (int) self::factory()->user->create(), 'status' => 'active' ) );
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_campaigns" );
		$wpdb->insert(
			$wpdb->prefix . 'wbam_campaigns',
			array(
				'name'          => 'Orphan campaign',
				'advertiser_id' => (int) $wpdb->insert_id,
				'ad_id'         => 987654,
				'status'        => 'paused',
			)
		);

		$table = new \WBAM_Pro\Admin\Campaigns_List_Table();
		$table->prepare_items();
		list( $html, $deprecations ) = $this->render_rows_catching_deprecations( $table );
		set_current_screen( 'front' );

		$this->assertSame( array(), $deprecations, 'A deleted ad must not feed null into esc_url().' );
		$this->assertStringContainsString( 'Ad #987654 (ad deleted)', $html );
	}

	public function test_review_and_classified_rows_with_deleted_posts_render_without_deprecation(): void {
		global $wpdb;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'wbam-ad_page_wbam-classifieds' );
		$wpdb->insert( $wpdb->prefix . 'wbam_advertisers', array( 'user_id' => (int) self::factory()->user->create(), 'status' => 'active' ) );
		$adv = (int) $wpdb->insert_id;
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_classifieds" );
		$wpdb->insert( $wpdb->prefix . 'wbam_classifieds', array( 'post_id' => 987655, 'advertiser_id' => $adv, 'status' => 'active' ) );

		$table = new \WBAM_Pro\Admin\Classifieds_List_Table();
		$table->prepare_items();
		list( , $deprecations ) = $this->render_rows_catching_deprecations( $table );
		set_current_screen( 'front' );

		$this->assertSame( array(), $deprecations, 'A deleted listing post must not feed null/false into esc_url().' );
	}

	public function test_classified_rows_show_their_upgrades_and_what_was_paid(): void {
		global $wpdb;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'wbam-ad_page_wbam-classifieds' );
		$wpdb->insert( $wpdb->prefix . 'wbam_advertisers', array( 'user_id' => (int) self::factory()->user->create(), 'status' => 'active' ) );
		$adv = (int) $wpdb->insert_id;
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_classifieds" );
		$post = (int) self::factory()->post->create( array( 'post_type' => 'wbam_classified', 'post_title' => 'Old lamp' ) );
		$wpdb->insert( $wpdb->prefix . 'wbam_classifieds', array( 'post_id' => $post, 'advertiser_id' => $adv, 'status' => 'active', 'listing_type' => 'featured' ) );
		$paid_id = (int) $wpdb->insert_id;
		$wpdb->insert( $wpdb->prefix . 'wbam_classified_upgrades', array( 'classified_id' => $paid_id, 'upgrade_type' => 'urgent', 'status' => 'active', 'starts_at' => gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ), 'expires_at' => gmdate( 'Y-m-d H:i:s', time() + WEEK_IN_SECONDS ) ) );
		\WBAM_Pro\Core\Credits_Bridge::topup( $adv, 50, 'Funds' );
		\WBAM_Pro\Core\Credits_Bridge::charge( $adv, 12.5, $paid_id, 'Listing fee', false, \WBAM_Pro\Core\Revenue_Ledger::SOURCE_CLASSIFIED_LISTING );
		// A free listing: no upgrades, nothing paid.
		$free_post = (int) self::factory()->post->create( array( 'post_type' => 'wbam_classified', 'post_title' => 'Free chair' ) );
		$wpdb->insert( $wpdb->prefix . 'wbam_classifieds', array( 'post_id' => $free_post, 'advertiser_id' => $adv, 'status' => 'active', 'listing_type' => 'standard' ) );
		$free_id = (int) $wpdb->insert_id;

		$table = new \WBAM_Pro\Admin\Classifieds_List_Table();
		$table->prepare_items();
		set_current_screen( 'front' );
		$rows = array();
		foreach ( $table->items as $item ) {
			$rows[ (int) $item->id ] = $item;
		}

		$this->assertSame( '$12.50', $table->column_paid( $rows[ $paid_id ] ) );
		$this->assertStringContainsString( 'Urgent', $table->column_listing_type( $rows[ $paid_id ] ) );
		$this->assertSame( 1, substr_count( $table->column_listing_type( $rows[ $paid_id ] ), 'Featured' ), 'Featured is the type, not repeated as an upgrade.' );
		$this->assertSame( '—', $table->column_paid( $rows[ $free_id ] ) );
		$this->assertStringNotContainsString( '<br>', $table->column_listing_type( $rows[ $free_id ] ) );
	}

	public function test_featured_count_and_submission_package_filter(): void {
		global $wpdb;
		$wpdb->insert( $wpdb->prefix . 'wbam_advertisers', array( 'user_id' => (int) self::factory()->user->create(), 'status' => 'active' ) );
		$adv = (int) $wpdb->insert_id;
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_classifieds" );
		foreach ( array( 'featured', 'featured', 'standard' ) as $i => $type ) {
			$wpdb->insert( $wpdb->prefix . 'wbam_classifieds', array( 'post_id' => 900100 + $i, 'advertiser_id' => $adv, 'status' => 'active', 'listing_type' => $type ) );
		}
		$this->assertSame( 2, \WBAM_Pro\Modules\Classifieds\Classified_Manager::get_instance()->get_stats()['featured'] );

		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_ad_submissions" );
		foreach ( array( 11, 11, 12 ) as $package ) {
			$wpdb->insert( $wpdb->prefix . 'wbam_ad_submissions', array( 'advertiser_id' => $adv, 'ad_id' => 0, 'package_id' => $package, 'status' => 'pending' ) );
		}
		$manager = \WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager::get_instance();
		$this->assertSame( 2, (int) $manager->get_count( array( 'package_id' => 11, 'status' => 'pending', 'exclude_deleted' => false ) ) );
		$this->assertSame( 1, (int) $manager->get_count( array( 'package_id' => 12, 'advertiser_id' => $adv, 'exclude_deleted' => false ) ) );
	}
}
