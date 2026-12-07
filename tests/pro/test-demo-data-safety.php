<?php
/**
 * "Remove All Demo Data" removes demo data and nothing else (card 10217449688).
 *
 * QA's run of Import -> Import -> Remove on a site with real content lost
 * the installer's Advertiser Dashboard and Classifieds pages, every term in
 * both classified taxonomies (one used by 17 real listings), and three real
 * users plus their advertiser rows - all of which the importer had matched
 * and recorded. It also left behind links, ledger, revenue and attachments
 * it did create, and wrote 30 days of analytics onto real ads.
 *
 * The rule under test: the importer records only what it CREATED, and
 * removal deletes only recorded ids.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Next_Step_Banner;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;

class Test_Demo_Data_Safety extends Pro_Test_Case {

	/**
	 * Real content seeded before the import.
	 *
	 * @var array
	 */
	private $real = array();

	public function set_up(): void {
		parent::set_up();

		if ( ! defined( 'WBAM_DEMO_DATA_INCLUDED' ) ) {
			define( 'WBAM_DEMO_DATA_INCLUDED', true );
		}
		require_once WBAM_PRO_PATH . 'demo-data-setup.php';

		foreach ( array( 'wbam-classified-cat', 'wbam-classified-loc' ) as $taxonomy ) {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				register_taxonomy( $taxonomy, 'wbam-classified', array( 'hierarchical' => true ) );
			}
		}

		delete_option( \WBAM_Demo_Data_Generator::DEMO_IDS_OPTION );
		delete_option( \WBAM_Demo_Data_Generator::LEGACY_IDS_OPTION );

		// Advertiser rows left by other suites survive their rollback (see
		// Pro_Test_Case::truncate_credits_ledger()) and would pair with the
		// ids of users this test creates.
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_advertisers" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * The Credits SDK creates its tables lazily, and that DDL commits the
	 * test transaction - so rows written after it survive the rollback.
	 * Remove this test's rows explicitly so later runs start clean.
	 */
	public function tear_down(): void {
		( new \WBAM_Demo_Data_Generator() )->delete_tracked_demo_data();

		global $wpdb;
		if ( ! function_exists( 'wp_delete_user' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}
		foreach ( $this->real['users'] ?? array() as $user_id ) {
			wp_delete_user( $user_id );
		}
		foreach ( $this->real['posts'] ?? array() as $post_id ) {
			wp_delete_post( $post_id, true );
		}
		foreach ( $this->real['terms'] ?? array() as $term_id => $taxonomy ) {
			wp_delete_term( $term_id, $taxonomy );
		}
		foreach ( array( 'wbam_links' => 'links', 'wbam_packages' => 'packages', 'wbam_advertisers' => 'advertisers', 'wbam_campaigns' => 'campaigns' ) as $table => $key ) {
			foreach ( $this->real[ $key ] ?? array() as $id ) {
				$wpdb->delete( $wpdb->prefix . $table, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			}
		}
		foreach ( array( 'wbam_page_advertiser_dashboard', 'wbam_page_classifieds', \WBAM_Demo_Data_Generator::DEMO_IDS_OPTION, \WBAM_Demo_Data_Generator::LEGACY_IDS_OPTION ) as $option ) {
			delete_option( $option );
		}

		parent::tear_down();
	}

	/**
	 * Seed what a live site has before anyone clicks Import Demo Data.
	 */
	private function seed_real_content(): void {
		global $wpdb;

		// The installer's option-backed pages, at the importer's slugs.
		$dashboard = (int) self::factory()->post->create( array( 'post_type' => 'page', 'post_name' => 'advertiser-dashboard', 'post_title' => 'Advertiser Dashboard', 'post_content' => '[wbam_advertiser_dashboard]' ) );
		$browse    = (int) self::factory()->post->create( array( 'post_type' => 'page', 'post_name' => 'classifieds', 'post_title' => 'Classifieds', 'post_content' => '[wbam_browse_classifieds]' ) );
		update_option( 'wbam_page_advertiser_dashboard', $dashboard );
		update_option( 'wbam_page_classifieds', $browse );

		// A real category at a slug the importer seeds, plus a real one of
		// its own, both filed on a real listing.
		// The Credits SDK commits its own transaction, so a term from an
		// earlier test can survive the rollback: reuse it rather than fail.
		$term        = static function ( string $name, string $taxonomy, string $slug ): array {
			$found = term_exists( $slug, $taxonomy );
			return is_array( $found ) ? $found : (array) wp_insert_term( $name, $taxonomy, array( 'slug' => $slug ) );
		};
		$electronics = $term( 'Electronics', 'wbam-classified-cat', 'electronics' );
		$qa_cat      = $term( 'QA Electronics', 'wbam-classified-cat', 'qa-electronics' );
		$real_loc    = $term( 'Miami', 'wbam-classified-loc', 'miami' );
		$listing     = (int) self::factory()->post->create( array( 'post_type' => 'wbam-classified', 'post_title' => 'Real listing' ) );
		wp_set_object_terms( $listing, array( (int) $electronics['term_id'], (int) $qa_cat['term_id'] ), 'wbam-classified-cat' );
		wp_set_object_terms( $listing, array( (int) $real_loc['term_id'] ), 'wbam-classified-loc' );

		// A real account that happens to use a demo advertiser's email.
		$user       = (int) self::factory()->user->create( array( 'user_login' => 'techstartup_real', 'user_email' => 'ads@techstartup.demo', 'role' => 'subscriber' ) );
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );

		// Real ads, one sharing a demo ad's title.
		$ad_a    = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_title' => 'Real ad A' ) );
		$ad_same = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_title' => 'Summer Tech Sale - 50% Off' ) );

		// A real link on a demo slug and a real package with a demo name.
		$wpdb->insert( $wpdb->prefix . 'wbam_links', array( 'name' => 'Real Amazon', 'destination_url' => 'https://example.com/real', 'slug' => 'amazon-best', 'status' => 'active' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$link = (int) $wpdb->insert_id;
		$wpdb->insert( $wpdb->prefix . 'wbam_packages', array( 'name' => 'Starter', 'status' => 'active' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$package = (int) $wpdb->insert_id;

		$this->real = array(
			'pages'       => array( $dashboard, $browse ),
			'posts'       => array( $dashboard, $browse, $listing, $ad_a, $ad_same ),
			'ads'         => array( $ad_a, $ad_same ),
			'listing'     => $listing,
			'terms'       => array(
				(int) $electronics['term_id'] => 'wbam-classified-cat',
				(int) $qa_cat['term_id']      => 'wbam-classified-cat',
				(int) $real_loc['term_id']    => 'wbam-classified-loc',
			),
			'users'       => array( $user ),
			'advertisers' => array( (int) $advertiser->id ),
			'links'       => array( $link ),
			'packages'    => array( $package ),
			'campaigns'   => array(),
		);
	}

	private function import(): \WBAM_Demo_Data_Generator {
		$generator = new \WBAM_Demo_Data_Generator();
		ob_start();
		$generator->run();
		ob_end_clean();

		return $generator;
	}

	private function registry(): array {
		return (array) get_option( \WBAM_Demo_Data_Generator::DEMO_IDS_OPTION, array() );
	}

	private function row_exists( string $table, int $id, string $column = 'id' ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$column} = %d", $id ) );
	}

	private function assert_real_content_survives(): void {
		global $wpdb;

		foreach ( $this->real['posts'] as $post_id ) {
			$this->assertNotNull( get_post( $post_id ), "Real post {$post_id} must survive." );
		}
		foreach ( $this->real['terms'] as $term_id => $taxonomy ) {
			$this->assertInstanceOf( \WP_Term::class, get_term( $term_id, $taxonomy ), "Real term {$term_id} must survive." );
		}
		$this->assertCount( 2, wp_get_object_terms( $this->real['listing'], 'wbam-classified-cat', array( 'fields' => 'ids' ) ), 'The real listing keeps its categories.' );
		foreach ( $this->real['users'] as $user_id ) {
			$this->assertNotFalse( get_userdata( $user_id ), "Real user {$user_id} must survive." );
		}
		foreach ( array( 'advertisers', 'links', 'packages' ) as $key ) {
			foreach ( $this->real[ $key ] as $id ) {
				$this->assertTrue( $this->row_exists( $wpdb->prefix . 'wbam_' . $key, $id ), "Real {$key} row {$id} must survive." );
			}
		}
		$this->assertSame( $this->real['pages'][0], (int) get_option( 'wbam_page_advertiser_dashboard' ) );
	}

	public function test_import_records_only_what_it_created(): void {
		global $wpdb;
		$this->seed_real_content();

		$this->import();
		$this->import();
		$ids = $this->registry();

		$this->assertSame( \WBAM_Demo_Data_Generator::REGISTRY_VERSION, $ids['version'] );
		$this->assertNotEmpty( $ids['ads'], 'The import created demo ads.' );
		$this->assertNotEmpty( $ids['terms'], 'The import created demo terms.' );
		$this->assertNotEmpty( $ids['attachments'], 'The import sideloaded demo images.' );
		$this->assertNotEmpty( $ids['links'], 'The import created demo links.' );

		$this->assertEmpty( array_intersect( $this->real['pages'], $ids['pages'] ), 'Option-backed pages are never recorded.' );
		$this->assertEmpty( array_intersect( $this->real['ads'], $ids['ads'] ), 'A real ad sharing a demo title is never recorded.' );
		$this->assertEmpty( array_intersect( array_keys( $this->real['terms'] ), $ids['terms'] ), 'Terms found by slug are never recorded.' );
		$this->assertEmpty( array_intersect( $this->real['users'], $ids['users'] ), 'A user matched by email is never recorded.' );
		$this->assertEmpty( array_intersect( $this->real['advertisers'], $ids['advertisers'] ), 'An advertiser row the site had is never recorded.' );
		$this->assertEmpty( array_intersect( $this->real['links'], $ids['links'] ), 'A link on a demo slug is never recorded.' );
		$this->assertEmpty( array_intersect( $this->real['packages'], $ids['packages'] ), 'A package matched by name is never recorded.' );

		foreach ( $this->real['ads'] as $ad_id ) {
			$this->assertFalse( $this->row_exists( $wpdb->prefix . 'wbam_analytics_daily', $ad_id, 'ad_id' ), "No invented analytics on real ad {$ad_id}." );
		}

		foreach ( $ids['users'] as $user_id ) {
			$this->assertSame( '1', (string) get_user_meta( $user_id, \WBAM_Demo_Data_Generator::USER_MARKER, true ), 'Created users carry the creation marker.' );
		}

		if ( \WBAM_Pro\Core\Credits_Bridge::is_enabled() ) {
			$this->assertNotEmpty( $ids['ledger'], 'Ledger rows the import wrote are recorded.' );
		}
	}

	public function test_import_reuses_the_wizards_packages_instead_of_near_duplicates(): void {
		global $wpdb;
		$wpdb->insert( $wpdb->prefix . 'wbam_packages', array( 'name' => 'Starter', 'status' => 'active' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the wizard's default package.
		$this->real['packages'] = array( (int) $wpdb->insert_id );

		$this->import();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$names = $wpdb->get_col( "SELECT name FROM {$wpdb->prefix}wbam_packages" );
		$this->assertSame( 1, count( array_keys( $names, 'Starter', true ) ), 'One Starter: the wizard\'s.' );
		$this->assertSame( array(), preg_grep( '/ Package$/', $names ), 'No "Starter Package" beside "Starter".' );
	}

	public function test_remove_deletes_every_created_row_and_nothing_real(): void {
		global $wpdb;
		$this->seed_real_content();

		$this->import();
		$ids = $this->registry();

		// Capture what child rows and files exist before removal.
		$files = array();
		foreach ( $ids['attachments'] as $attachment_id ) {
			$files[] = get_attached_file( $attachment_id );
		}
		$files = array_filter( $files );
		$this->assertNotEmpty( $files );
		foreach ( $files as $file ) {
			$this->assertFileExists( $file );
		}
		$classified_rows = array();
		if ( ! empty( $ids['classifieds'] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$classified_rows = array_map( 'intval', $wpdb->get_col( "SELECT id FROM {$wpdb->prefix}wbam_classifieds WHERE post_id IN (" . implode( ',', $ids['classifieds'] ) . ')' ) );
		}

		$generator = new \WBAM_Demo_Data_Generator();
		$generator->delete_tracked_demo_data();

		$this->assert_real_content_survives();

		foreach ( array( 'pages', 'ads', 'classifieds', 'attachments' ) as $bucket ) {
			foreach ( $ids[ $bucket ] as $post_id ) {
				$this->assertNull( get_post( $post_id ), "Demo {$bucket} post {$post_id} must be gone." );
			}
		}
		foreach ( $files as $file ) {
			$this->assertFileDoesNotExist( $file, 'Sideloaded demo files are deleted with their attachment.' );
		}
		foreach ( $ids['terms'] as $term_id ) {
			$this->assertNull( get_term( $term_id ), "Demo term {$term_id} must be gone." );
		}
		foreach ( $ids['users'] as $user_id ) {
			$this->assertFalse( get_userdata( $user_id ), "Demo user {$user_id} must be gone." );
		}

		$tables = array(
			'advertisers'  => 'wbam_advertisers',
			'packages'     => 'wbam_packages',
			'campaigns'    => 'wbam_campaigns',
			'links'        => 'wbam_links',
			'ab_tests'     => 'wbam_ab_tests',
			'partnerships' => 'wbam_link_partnerships',
		);
		foreach ( $tables as $bucket => $table ) {
			foreach ( $ids[ $bucket ] as $id ) {
				$this->assertFalse( $this->row_exists( $wpdb->prefix . $table, $id ), "Demo {$bucket} row {$id} must be gone." );
			}
		}
		foreach ( $ids['ab_tests'] as $test_id ) {
			$this->assertFalse( $this->row_exists( $wpdb->prefix . 'wbam_ab_test_stats', $test_id, 'test_id' ) );
		}
		foreach ( $ids['links'] as $link_id ) {
			$this->assertFalse( $this->row_exists( $wpdb->prefix . 'wbam_link_clicks_daily', $link_id, 'link_id' ) );
			$this->assertFalse( $this->row_exists( $wpdb->prefix . 'wbam_link_clicks_detailed', $link_id, 'link_id' ) );
		}
		foreach ( $ids['ads'] as $ad_id ) {
			$this->assertFalse( $this->row_exists( $wpdb->prefix . 'wbam_analytics_daily', $ad_id, 'ad_id' ), "Analytics of demo ad {$ad_id} must be gone." );
		}
		foreach ( $classified_rows as $row_id ) {
			$this->assertFalse( $this->row_exists( $wpdb->prefix . 'wbam_classifieds', $row_id ) );
			$this->assertFalse( $this->row_exists( $wpdb->prefix . 'wbam_classified_inquiries', $row_id, 'classified_id' ) );
		}
		if ( ! empty( $ids['ledger'] ) ) {
			$ledger = \Wbcom\Credits\Ledger::table_name( \WBAM_Pro\Core\Credits_Bridge::PREFIX );
			foreach ( $ids['ledger'] as $ledger_id ) {
				$this->assertFalse( $this->row_exists( $ledger, $ledger_id ), "Demo ledger row {$ledger_id} must be gone." );
				$this->assertFalse( $this->row_exists( $wpdb->prefix . 'wbam_revenue', $ledger_id, 'ledger_id' ), "Revenue mirroring ledger row {$ledger_id} must be gone." );
			}
		}

		$this->assertFalse( get_option( \WBAM_Demo_Data_Generator::DEMO_IDS_OPTION ), 'The registry is cleared.' );
		$this->assertSame( 0, $generator->skipped_count, 'A version-2 registry holds only created rows, so nothing is kept.' );
		$this->assertGreaterThan( 0, $generator->removed_count );
	}

	public function test_legacy_registry_never_deletes_essential_pages_or_adopted_accounts(): void {
		global $wpdb;
		$this->seed_real_content();

		// What an older importer or the 3.6.0 migration left: the essential
		// pages flagged as demo, the email-matched user and their advertiser
		// row, a name-matched package, a slug-matched link - plus one real
		// demo ad it did create.
		foreach ( $this->real['pages'] as $page_id ) {
			update_post_meta( $page_id, '_wbam_is_demo', 1 );
		}
		$legacy_ad = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_title' => 'Old demo ad' ) );
		update_post_meta( $legacy_ad, '_wbam_is_demo', 1 );
		update_option(
			\WBAM_Demo_Data_Generator::DEMO_IDS_OPTION,
			array(
				'pages'       => $this->real['pages'],
				'ads'         => array( $legacy_ad ),
				'users'       => $this->real['users'],
				'advertisers' => $this->real['advertisers'],
				'packages'    => $this->real['packages'],
				'links'       => $this->real['links'],
			)
		);

		// A new import on top parks the legacy registry instead of mixing it.
		$this->import();
		$this->assertSame( \WBAM_Demo_Data_Generator::REGISTRY_VERSION, $this->registry()['version'] );
		$legacy = (array) get_option( \WBAM_Demo_Data_Generator::LEGACY_IDS_OPTION );
		$this->assertSame( $this->real['users'], $legacy['users'] );

		$generator = new \WBAM_Demo_Data_Generator();
		$generator->delete_tracked_demo_data();

		$this->assert_real_content_survives();
		$this->assertNull( get_post( $legacy_ad ), 'A flagged legacy demo ad is still removed.' );
		$this->assertGreaterThanOrEqual( 5, $generator->skipped_count, 'Pages, user (with its advertiser row), package and link are kept and reported.' );
		$this->assertSame( count( $generator->kept ), $generator->skipped_count, 'One count per named line.' );
		$this->assertFalse( get_option( \WBAM_Demo_Data_Generator::LEGACY_IDS_OPTION ), 'The parked registry is cleared too.' );
	}

	/**
	 * How the installer's pages got into the registry in the first place:
	 * install() creates them, then runs the 3.6.0 migration, which recorded
	 * any page at a demo slug.
	 */
	public function test_install_migration_does_not_record_the_plugins_own_pages(): void {
		$this->seed_real_content();
		delete_option( 'wbam_pro_demo_migration_360_done' );

		$migrate = new \ReflectionMethod( \WBAM_Pro\Core\Installer::class, 'upgrade_to_3_6_0' );
		$migrate->invoke( null );

		$ids = (array) get_option( \WBAM_Demo_Data_Generator::DEMO_IDS_OPTION );
		$this->assertEmpty( array_intersect( $this->real['pages'], (array) ( $ids['pages'] ?? array() ) ) );
		$this->assertSame( '', (string) get_post_meta( $this->real['pages'][0], '_wbam_is_demo', true ) );
	}

	public function test_banner_demo_step_outranks_pending_applications(): void {
		$applicant = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		Advertiser_Manager::get_instance()->get_or_create( $applicant );
		$this->assertGreaterThan( 0, Next_Step_Banner::collect_state()['pending_advertisers'] );

		update_option( \WBAM_Demo_Data_Generator::DEMO_IDS_OPTION, array( 'ads' => array( 10 ) ) );

		$step = Next_Step_Banner::resolve_next_step();
		$this->assertStringStartsWith( 'demo-data-', $step['slug'], 'The go-live blocker is not hidden by pending applications.' );

		delete_option( \WBAM_Demo_Data_Generator::DEMO_IDS_OPTION );
		$this->assertStringStartsWith( 'review-applications-', Next_Step_Banner::resolve_next_step()['slug'] );
	}

	public function test_banner_slug_changes_on_every_import_even_with_the_same_count(): void {
		$generator = new \WBAM_Demo_Data_Generator();
		$begin     = new \ReflectionMethod( \WBAM_Demo_Data_Generator::class, 'begin_import' );
		$register  = new \ReflectionMethod( \WBAM_Demo_Data_Generator::class, 'register_demo_id' );

		$begin->invoke( $generator );
		$register->invoke( $generator, 'ads', 101 );
		$first = Next_Step_Banner::resolve_next_step()['slug'];

		$begin->invoke( $generator );
		$second = Next_Step_Banner::resolve_next_step()['slug'];

		$this->assertSame( 1, Next_Step_Banner::collect_state()['demo_data_count'], 'Same demo count on both imports.' );
		$this->assertStringStartsWith( 'demo-data-', $first );
		$this->assertNotSame( $first, $second, 'A dismissed demo banner returns after a re-import.' );
	}

	/** 4.3.4: existing installs get their own pages un-flagged and dropped from the demo registry. */
	public function test_upgrade_4_3_4_unflags_essential_pages(): void {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$demo = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'wbam_page_advertiser_dashboard', $page );
		update_post_meta( $page, '_wbam_is_demo', '1' );
		update_post_meta( $demo, '_wbam_is_demo', '1' );
		update_option( 'wbam_pro_demo_data_ids', array( 'pages' => array( $page, $demo ) ) );

		$method = new \ReflectionMethod( \WBAM_Pro\Core\Installer::class, 'upgrade_to_4_3_4' );
		$method->invoke( null );

		$this->assertSame( '', get_post_meta( $page, '_wbam_is_demo', true ), 'The plugin page is no longer flagged as demo.' );
		$this->assertSame( '1', get_post_meta( $demo, '_wbam_is_demo', true ), 'A real demo page keeps its flag.' );
		$this->assertSame( array( $demo ), get_option( 'wbam_pro_demo_data_ids' )['pages'] );
	}

	/**
	 * 3.1.x seeded sample money but its registry kept no ledger ids, so a
	 * 3.2 removal left those ledger and revenue rows behind for good. Every
	 * row of an account the import created goes; a real account's, or an
	 * existing account a demo login was matched to, stays.
	 */
	public function test_removal_takes_31_sample_money_and_accounts_and_nothing_real(): void {
		global $wpdb;
		if ( ! \WBAM_Pro\Core\Credits_Bridge::is_enabled() ) {
			$this->markTestSkipped( 'Credits ledger not available.' );
		}
		$bridge  = \WBAM_Pro\Core\Credits_Bridge::class;
		$ledger  = \Wbcom\Credits\Ledger::table_name( $bridge::PREFIX );
		$account = static function ( string $login, string $pass ) {
			$user_id = (int) wp_create_user( $login, $pass, $login . '@example.com' );
			return array( $user_id, Advertiser_Manager::get_instance()->get_or_create( $user_id ) );
		};

		list( $demo_user, $demo_adv )       = $account( 'legacy_demo_' . wp_generate_password( 4, false ), 'demo123!' );
		list( $adopted_user, $adopted_adv ) = $account( 'legacy_adopted_' . wp_generate_password( 4, false ), wp_generate_password( 20 ) );
		list( $real_user, $real_adv )       = $account( 'real_buyer_' . wp_generate_password( 4, false ), wp_generate_password( 20 ) );
		$demo_rows  = array( (int) $bridge::topup( $demo_adv->id, 500, 'Demo credits top-up' ), (int) $bridge::charge( $demo_adv->id, 50, 0, 'Campaign: Old demo', false, \WBAM_Pro\Core\Revenue_Ledger::SOURCE_CAMPAIGN_SPEND ) );
		$kept_rows  = array( (int) $bridge::topup( $adopted_adv->id, 70, 'Demo credits top-up' ), (int) $bridge::topup( $real_adv->id, 90, 'Demo credits top-up' ) );

		// A 3.1.x registry: users recorded, no ledger key.
		update_option( \WBAM_Demo_Data_Generator::LEGACY_IDS_OPTION, array( 'users' => array( $demo_user, $adopted_user ) ) );

		$in = static fn( array $ids ) => implode( ',', array_map( 'intval', $ids ) );
		$this->assertGreaterThan( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wbam_revenue WHERE ledger_id IN (" . $in( $demo_rows ) . ')' ), 'The sample money wrote revenue rows.' ); // phpcs:ignore WordPress.DB
		$installed = \WBAM_Demo_Data_Generator::count_tracked_demo_data();
		$this->assertSame( 1, $installed['money'], 'Currently installed counts the 3.1 sample money.' );
		$this->assertSame( 1, $installed['users'], 'And the one account 3.1 made, not the matched one.' );

		$generator = new \WBAM_Demo_Data_Generator();
		$generator->delete_tracked_demo_data();

		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$ledger} WHERE id IN (" . $in( $demo_rows ) . ')' ), 'The 3.1 sample ledger rows go.' ); // phpcs:ignore WordPress.DB
		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wbam_revenue WHERE ledger_id IN (" . $in( $demo_rows ) . ')' ), 'Their revenue rows go too.' ); // phpcs:ignore WordPress.DB
		$this->assertSame( 2, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$ledger} WHERE id IN (" . $in( $kept_rows ) . ')' ), 'Matched and real accounts keep their money, even with the same note.' ); // phpcs:ignore WordPress.DB
		$this->assertSame( 1, $generator->removed_by_kind['money'] ?? 0 );
		$this->assertFalse( get_userdata( $demo_user ), 'The 3.1-made account, still on the published password, is removed.' );
		$this->assertNotFalse( get_userdata( $adopted_user ), 'A matched account with its own password stays.' );
		$this->assertNotFalse( get_userdata( $real_user ), 'A real account stays.' );
		$this->assertSame( 1, $generator->removed_by_kind['users'] ?? 0 );
	}

	/**
	 * The real upgrade order: 3.1.x data, then the 3.2 upgrade (which rotates
	 * the sample logins off 'demo123!'), then Remove all sample content. The
	 * upgrade marks the accounts it made first, so they still go; a real
	 * account at a demo login, and links or packages the owner changed, stay.
	 */
	public function test_31_sample_content_is_removed_after_the_32_upgrade(): void {
		global $wpdb;
		$made    = (int) wp_create_user( 'fashionbrand', 'demo123!', 'fashion@example.com' );
		$adopted = (int) wp_create_user( 'localshop', 'owners-own-pass-' . wp_generate_password( 8, false ), 'shop@example.com' );
		$real    = (int) self::factory()->user->create();

		$link    = static function ( $slug, $url ) use ( $wpdb ) {
			$wpdb->insert( $wpdb->prefix . 'wbam_links', array( 'name' => $slug, 'slug' => $slug, 'destination_url' => $url, 'status' => 'active' ) ); // phpcs:ignore WordPress.DB
			return (int) $wpdb->insert_id;
		};
		$package = static function ( $name, $description ) use ( $wpdb ) {
			$wpdb->insert( $wpdb->prefix . 'wbam_packages', array( 'name' => $name, 'description' => $description, 'status' => 'active' ) ); // phpcs:ignore WordPress.DB
			return (int) $wpdb->insert_id;
		};
		$sample_link     = $link( 'amazon-best', 'https://amazon.com/bestsellers?tag=demo-20' );
		$owner_link      = $link( 'wp-guide', 'https://example.com/our-own-guide' );
		$sample_package  = $package( 'Starter Package', 'Perfect for small businesses testing the waters. Get started with basic banner advertising.' );
		$owner_package   = $package( 'Basic Package', 'Our own basic plan.' );

		// What 3.1.x left: a registry with no version and no ledger key.
		update_option(
			\WBAM_Demo_Data_Generator::DEMO_IDS_OPTION,
			array(
				'users'    => array( $made, $adopted ),
				'links'    => array( $sample_link, $owner_link ),
				'packages' => array( $sample_package, $owner_package ),
			)
		);

		( new \ReflectionMethod( \WBAM_Pro\Core\Installer::class, 'upgrade_to_4_3_1' ) )->invoke( null );

		$this->assertFalse( wp_check_password( 'demo123!', get_userdata( $made )->user_pass, $made ), 'The upgrade still rotates the published password.' );
		$this->assertSame( '1', (string) get_user_meta( $made, \WBAM_Demo_Data_Generator::MARKER_31, true ), 'It marks the account first.' );
		$this->assertSame( '', (string) get_user_meta( $adopted, \WBAM_Demo_Data_Generator::MARKER_31, true ), 'A real account at a demo login is not marked.' );

		$installed = \WBAM_Demo_Data_Generator::count_tracked_demo_data();
		$this->assertSame( array( 1, 1, 1 ), array( $installed['users'], $installed['links'], $installed['packages'] ), 'Currently installed counts what Remove will take.' );

		$generator = new \WBAM_Demo_Data_Generator();
		$generator->delete_tracked_demo_data();

		$this->assertFalse( get_userdata( $made ), 'The 3.1-made account goes after the upgrade.' );
		$this->assertNotFalse( get_userdata( $adopted ) );
		$this->assertNotFalse( get_userdata( $real ) );
		$row = static fn( $table, $id ) => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}{$table} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( array( 0, 1, 0, 1 ), array( $row( 'wbam_links', $sample_link ), $row( 'wbam_links', $owner_link ), $row( 'wbam_packages', $sample_package ), $row( 'wbam_packages', $owner_package ) ), 'Unchanged sample link and package go; changed ones stay.' );
		$this->assertSame( 3, $generator->skipped_count, 'Only the matched account and the changed link and package are reported as kept.' );
	}

	/**
	 * A kept 3.1 account (the owner's, at a demo login) loses only the money
	 * 3.1.x seeded on it: its "Demo credits top-up" and the "Campaign: ..."
	 * charges for sample campaigns this removal deleted. Its own top-up and
	 * its charge for a real ad stay. An account that has spent past its own
	 * money keeps the sample top-up, so its balance never goes negative.
	 */
	public function test_kept_accounts_lose_only_seeded_money_and_never_go_negative(): void {
		global $wpdb;
		if ( ! \WBAM_Pro\Core\Credits_Bridge::is_enabled() ) {
			$this->markTestSkipped( 'Credits ledger not available.' );
		}
		$bridge = \WBAM_Pro\Core\Credits_Bridge::class;
		$spend  = \WBAM_Pro\Core\Revenue_Ledger::SOURCE_CAMPAIGN_SPEND;
		$ledger = \Wbcom\Credits\Ledger::table_name( $bridge::PREFIX );
		$owner  = static function ( string $login, string $email ) {
			$user_id = (int) wp_create_user( $login . wp_generate_password( 4, false ), 'own-' . wp_generate_password( 12, false ), $email );
			return array( $user_id, Advertiser_Manager::get_instance()->get_or_create( $user_id ) );
		};
		list( $fit, $fit_adv )   = $owner( 'fitness', 'coach@realmail.test' );
		// The owner's own account, there long before any import.
		wp_update_user( array( 'ID' => $fit, 'user_registered' => '2025-01-01 10:00:00' ) );
		// Still on the address 3.1.x seeded: a sample account the owner took over.
		list( $shop, $shop_adv ) = $owner( 'shop', 'marketing@localshop.demo' );

		$sample_ad = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_title' => 'Old sample ad' ) );
		update_post_meta( $sample_ad, '_wbam_is_demo', 1 );
		$real_ad   = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_title' => 'Their real ad' ) );
		$campaign  = static function ( $adv, $ad ) use ( $wpdb ) {
			$wpdb->insert( $wpdb->prefix . 'wbam_campaigns', array( 'advertiser_id' => $adv, 'ad_id' => $ad, 'name' => 'Sample run' ) ); // phpcs:ignore WordPress.DB
			return (int) $wpdb->insert_id;
		};
		$fit_camp  = $campaign( $fit_adv->id, $sample_ad );
		$shop_camp = $campaign( $shop_adv->id, $sample_ad );

		// What 3.1.x seeded, then what each owner did themselves.
		$fit_seed  = array( (int) $bridge::topup( $fit_adv->id, 250, 'Demo credits top-up' ), (int) $bridge::charge( $fit_adv->id, 50, $fit_camp, 'Campaign: Sample run', false, $spend ) );
		$fit_own   = array( (int) $bridge::topup( $fit_adv->id, 30, 'Card payment' ), (int) $bridge::charge( $fit_adv->id, 20, $real_ad, 'Package purchase: Their real ad', false, \WBAM_Pro\Core\Revenue_Ledger::SOURCE_AD_PACKAGE ) );
		$shop_seed = array( (int) $bridge::topup( $shop_adv->id, 100, 'Demo credits top-up' ), (int) $bridge::charge( $shop_adv->id, 20, $shop_camp, 'Campaign: Sample run', false, $spend ) );
		(int) $bridge::charge( $shop_adv->id, 70, $real_ad, 'Package purchase: Their real ad', false, \WBAM_Pro\Core\Revenue_Ledger::SOURCE_AD_PACKAGE );

		update_option(
			\WBAM_Demo_Data_Generator::DEMO_IDS_OPTION,
			array(
				'users'     => array( $fit, $shop ),
				'ads'       => array( $sample_ad ),
				'campaigns' => array( $fit_camp, $shop_camp ),
			)
		);

		$generator = new \WBAM_Demo_Data_Generator();
		$generator->delete_tracked_demo_data();

		$left = static fn( array $ids ) => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$ledger} WHERE id IN (" . implode( ',', array_map( 'intval', $ids ) ) . ')' ); // phpcs:ignore WordPress.DB
		$this->assertSame( 0, $left( $fit_seed ), 'The seeded top-up and sample charge go.' );
		$this->assertSame( 2, $left( $fit_own ), 'Their own top-up and real-ad charge stay.' );
		$this->assertSame( 2, $left( $shop_seed ), 'An account that spent past its own money keeps the sample top-up.' );
		$this->assertGreaterThanOrEqual( 0, $bridge::get_balance_minor( $shop_adv->id ) );
		$this->assertNotFalse( get_userdata( $fit ) );

		$lines = array_map( array( \WBAM_Pro\Core\Pro_Admin::class, 'demo_kept_line' ), $generator->kept );
		$this->assertContains( get_userdata( $fit )->user_login . ' (the import did not create it). Its sample top-up and charges were removed.', $lines );
		$this->assertContains( get_userdata( $shop )->user_login . ' (a sample account you changed). It has spent the sample top-up on its own ads, so the sample top-up was kept.', $lines );
		$this->assertSame( count( $generator->kept ), $generator->skipped_count, 'The kept count is the named list.' );
	}

	/**
	 * Tools lists as sample logins, and counts, only the accounts Remove
	 * takes: never an existing account at a demo login.
	 */
	public function test_tools_lists_only_the_sample_logins_remove_takes(): void {
		$made    = (int) wp_create_user( 'made31_' . wp_generate_password( 4, false ), 'demo123!', 'made@example.com' );
		$adopted = (int) wp_create_user( 'adopted_' . wp_generate_password( 4, false ), 'own-' . wp_generate_password( 12, false ), 'adopted@realmail.test' );
		update_option( \WBAM_Demo_Data_Generator::DEMO_IDS_OPTION, array( 'users' => array( $made, $adopted ) ) );

		$this->assertSame( array( $made ), wp_list_pluck( \WBAM_Demo_Data_Generator::sample_logins(), 'ID' ) );
		$this->assertSame( 1, \WBAM_Demo_Data_Generator::count_tracked_demo_data()['users'] );
	}

	/**
	 * Re-import after a removal that kept real accounts at the demo logins:
	 * they are neither duplicated nor overwritten; the import uses its own
	 * fallback logins.
	 */
	public function test_reimport_leaves_kept_accounts_at_demo_logins_alone(): void {
		$fitness = (int) wp_create_user( 'fitnessguru', 'their-own-pass-123', 'coach@realmail.test' );
		$shop    = (int) wp_create_user( 'localshop', 'their-own-pass-456', 'shop@realmail.test' );
		$before  = array( get_userdata( $fitness )->user_pass, get_userdata( $shop )->user_pass );

		$this->import();

		$this->assertSame( $before, array( get_userdata( $fitness )->user_pass, get_userdata( $shop )->user_pass ), 'Not overwritten.' );
		$this->assertSame( array( 'coach@realmail.test', 'shop@realmail.test' ), array( get_userdata( $fitness )->user_email, get_userdata( $shop )->user_email ) );
		$this->assertNotContains( $fitness, array_map( 'intval', $this->registry()['users'] ), 'Not recorded as sample.' );
		$this->assertNotContains( $shop, array_map( 'intval', $this->registry()['users'] ) );
		$this->assertNotFalse( get_user_by( 'login', 'fitnessguru_wbamdemo' ), 'The import used its own login instead.' );
		$this->assertSame( '', (string) get_user_meta( $fitness, \WBAM_Demo_Data_Generator::USER_MARKER, true ) );
	}

	/**
	 * 3.1.x attached its sample images to the sample ads and recorded none
	 * of them. Removing those ads takes their images too, and the count is
	 * what is really gone; an image on a real post stays (card 10579048295).
	 */
	public function test_removal_takes_31_images_of_deleted_sample_posts_only(): void {
		$sample_ad = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_title' => 'Old sample ad' ) );
		update_post_meta( $sample_ad, '_wbam_is_demo', 1 );
		$real_post = (int) self::factory()->post->create( array( 'post_title' => 'A real post' ) );
		$sample_image = (int) self::factory()->attachment->create( array( 'post_parent' => $sample_ad, 'post_mime_type' => 'image/jpeg' ) );
		$real_image   = (int) self::factory()->attachment->create( array( 'post_parent' => $real_post, 'post_mime_type' => 'image/jpeg' ) );
		update_option( \WBAM_Demo_Data_Generator::DEMO_IDS_OPTION, array( 'ads' => array( $sample_ad ) ) );

		$generator = new \WBAM_Demo_Data_Generator();
		$generator->delete_tracked_demo_data();

		$this->assertNull( get_post( $sample_image ), 'The sample ad\'s image goes with it.' );
		$this->assertNotNull( get_post( $real_image ), 'An image on a real post stays.' );
		$this->assertSame( 1, $generator->removed_by_kind['attachments'] ?? 0, 'The count is what is gone.' );
	}

	/**
	 * 3.1.1 uploaded each ad image with no parent and linked it only by
	 * _thumbnail_id and _wbam_ad_image_id. Removing the sample ad takes the
	 * image; one another post still shows stays.
	 */
	public function test_removal_takes_311_meta_linked_ad_images_not_shared_ones(): void {
		$ad      = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_title' => '3.1.1 sample ad' ) );
		update_post_meta( $ad, '_wbam_is_demo', 1 );
		$own     = (int) self::factory()->attachment->create( array( 'post_parent' => 0, 'post_mime_type' => 'image/jpeg' ) );
		$shared  = (int) self::factory()->attachment->create( array( 'post_parent' => 0, 'post_mime_type' => 'image/jpeg' ) );
		update_post_meta( $ad, '_thumbnail_id', $own );
		update_post_meta( $ad, '_wbam_ad_image_id', $shared );
		$real    = (int) self::factory()->post->create( array( 'post_title' => 'Real post using the same image' ) );
		update_post_meta( $real, '_thumbnail_id', $shared );
		update_option( \WBAM_Demo_Data_Generator::DEMO_IDS_OPTION, array( 'ads' => array( $ad ) ) );

		$generator = new \WBAM_Demo_Data_Generator();
		$generator->delete_tracked_demo_data();

		$this->assertNull( get_post( $own ), 'The 3.1.1 ad image goes with the ad.' );
		$this->assertNotNull( get_post( $shared ), 'An image a real post shows stays.' );
		$this->assertSame( 1, $generator->removed_by_kind['attachments'] ?? 0 );
	}

	/**
	 * A sample account whose email the owner changed is still recognised:
	 * it was registered while the import ran.
	 */
	public function test_sample_account_with_a_changed_email_reads_as_changed(): void {
		$made    = (int) wp_create_user( 'techstartup_x' . wp_generate_password( 3, false ), 'demo123!', 'made@example.com' );
		$changed = (int) wp_create_user( 'fooddelivery_x' . wp_generate_password( 3, false ), 'their-own-' . wp_generate_password( 8, false ), 'owner@realmail.test' );
		$real    = (int) wp_create_user( 'owner_x' . wp_generate_password( 3, false ), 'their-own-' . wp_generate_password( 8, false ), 'boss@realmail.test' );
		wp_update_user( array( 'ID' => $real, 'user_registered' => '2025-01-01 10:00:00' ) );
		update_option( \WBAM_Demo_Data_Generator::DEMO_IDS_OPTION, array( 'users' => array( $made, $changed, $real ) ) );

		$generator = new \WBAM_Demo_Data_Generator();
		$generator->delete_tracked_demo_data();

		$reasons = wp_list_pluck( $generator->kept, 'reason', 'label' );
		$this->assertSame( 'sample_changed', $reasons[ get_userdata( $changed )->user_login ] );
		$this->assertSame( 'not_created', $reasons[ get_userdata( $real )->user_login ] );
		$this->assertStringContainsString( '(a sample account you changed).', \WBAM_Pro\Core\Pro_Admin::demo_kept_line( array( 'label' => 'x', 'reason' => 'sample_changed' ) ) );
	}

	/**
	 * A sample classified's own delete (cascade_delete_classified_data())
	 * takes its images first; they still count, so the notice equals the
	 * images actually gone (card 10579048295).
	 */
	public function test_images_a_classifieds_own_delete_takes_are_counted(): void {
		global $wpdb;
		$post_id = (int) self::factory()->post->create( array( 'post_type' => 'wbam-classified', 'post_title' => 'Sample classified' ) );
		update_post_meta( $post_id, '_wbam_is_demo', 1 );
		$seller  = Advertiser_Manager::get_instance()->get_or_create( (int) self::factory()->user->create() );
		$wpdb->insert( $wpdb->prefix . 'wbam_classifieds', array( 'post_id' => $post_id, 'advertiser_id' => $seller->id, 'created_at' => gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB
		$row    = (int) $wpdb->insert_id;
		$images = array(
			(int) self::factory()->attachment->create( array( 'post_parent' => $post_id, 'post_mime_type' => 'image/jpeg' ) ),
			(int) self::factory()->attachment->create( array( 'post_parent' => $post_id, 'post_mime_type' => 'image/jpeg' ) ),
		);
		update_option( \WBAM_Demo_Data_Generator::DEMO_IDS_OPTION, array( 'classifieds' => array( $post_id ) ) );
		$manager = \WBAM_Pro\Modules\Classifieds\Classified_Manager::get_instance();
		if ( false === has_action( 'before_delete_post', array( $manager, 'cascade_delete_classified_data' ) ) ) {
			add_action( 'before_delete_post', array( $manager, 'cascade_delete_classified_data' ), 10, 2 );
		}
		$this->assertGreaterThan( 0, $row, 'The classified row exists, so its own delete takes the images.' );

		$generator = new \WBAM_Demo_Data_Generator();
		$generator->delete_tracked_demo_data();

		$this->assertSame( array( null, null ), array_map( 'get_post', $images ) );
		$this->assertSame( 2, $generator->removed_by_kind['attachments'] ?? 0, 'Both images are counted.' );
	}
}
