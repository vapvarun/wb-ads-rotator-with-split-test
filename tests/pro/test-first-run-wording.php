<?php
/**
 * First-run wording and notices (card 10578839097): the "Pro is ready"
 * reminder shows once, on All Ads, in the one-reminder slot; the demo
 * import says what it added; mode names are sentence case; the inventory
 * pointer no longer opens from the menu over the page's controls.
 *
 * @package WB_Ad_Manager_Pro
 */

class Test_First_Run_Wording extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		set_current_screen( 'front' );
		delete_transient( 'wbam_pro_activation_notice' );
		parent::tear_down();
	}

	/** A live portal page that no menu links, so the reminder has something to say. */
	private function page_missing_from_menus(): void {
		update_option( 'wbam_page_advertiser_dashboard', self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) ) );
		$menu = wp_create_nav_menu( 'Main ' . wp_generate_password( 6, false ) );
		set_theme_mod( 'nav_menu_locations', array( 'primary' => $menu ) );
		set_transient( 'wbam_pro_activation_notice', 1 );
	}

	private function activation_notice_on( string $screen ): string {
		set_current_screen( $screen );
		if ( class_exists( '\\WBAM\\Admin\\Notice_Suppressor' ) ) {
			\WBAM\Admin\Notice_Suppressor::reset_advisory_slot();
		}
		ob_start();
		( new ReflectionClass( \WBAM_Pro\Core\Pro_Admin::class ) )->newInstanceWithoutConstructor()->show_activation_notice();
		return (string) ob_get_clean();
	}

	public function test_pro_ready_notice_shows_on_all_ads_only(): void {
		$this->page_missing_from_menus();

		$this->assertStringContainsString( 'WB Ad Manager Pro is ready.', $this->activation_notice_on( 'edit-wbam-ad' ) );
		$this->assertSame( '', $this->activation_notice_on( 'wb-ad-manager_page_wbam-packages' ), 'Not repeated on Packages.' );
		$this->assertSame( '', $this->activation_notice_on( 'wbam-ad_page_wbam-settings' ), 'Not repeated on Settings.' );
	}

	public function test_pro_ready_notice_waits_when_the_reminder_slot_is_taken(): void {
		if ( ! class_exists( '\\WBAM\\Admin\\Notice_Suppressor' ) ) {
			$this->markTestSkipped( 'Free without the reminder slot.' );
		}
		$this->page_missing_from_menus();
		set_current_screen( 'edit-wbam-ad' );
		\WBAM\Admin\Notice_Suppressor::reset_advisory_slot();
		\WBAM\Admin\Notice_Suppressor::claim_advisory_slot();

		ob_start();
		( new ReflectionClass( \WBAM_Pro\Core\Pro_Admin::class ) )->newInstanceWithoutConstructor()->show_activation_notice();
		$this->assertSame( '', (string) ob_get_clean() );
	}

	public function test_demo_import_message_says_what_was_added(): void {
		$message = \WBAM_Pro\Core\Pro_Admin::demo_import_summary(
			array( 'ads' => 3 ),
			array(
				'ads'         => 15,
				'advertisers' => 1,
				'packages'    => 0,
			)
		);
		$this->assertSame( 'Sample content added: 1 advertiser, 12 ads.', $message );
		$this->assertStringNotContainsString( '!', $message );
		$this->assertStringContainsString( 'Nothing new was added', \WBAM_Pro\Core\Pro_Admin::demo_import_summary( array( 'ads' => 2 ), array( 'ads' => 2 ) ) );
	}

	public function test_site_mode_names_are_sentence_case(): void {
		foreach ( \WBAM_Pro\Core\Site_Mode::labels() as $label ) {
			$words = explode( ' ', $label );
			array_shift( $words );
			foreach ( $words as $word ) {
				$this->assertSame( strtolower( $word ), $word, $label . ' is Title Case.' );
			}
		}
	}

	public function test_inventory_pointer_sits_on_its_tab_not_over_the_page(): void {
		$method = new ReflectionMethod( \WBAM_Pro\Admin\First_Install_Pointers::class, 'get_pointer_definitions' );
		$pointer = $method->invoke( ( new ReflectionClass( \WBAM_Pro\Admin\First_Install_Pointers::class ) )->newInstanceWithoutConstructor() )['slot_inventory_menu'];

		$this->assertSame( '.wbam-tabs a[href*="page=wbam-inventory"]:not([aria-current])', $pointer['target'] );
		$this->assertSame( '', $pointer['content'], 'Title only, so it fits the header band.' );
		$this->assertGreaterThan( 0, $pointer['minWidth'], 'Stays closed on narrow screens.' );
	}

	public function test_tools_list_counts_come_from_the_importer(): void {
		ob_start();
		( new \WBAM_Pro\Core\Pro_Admin() )->render_tools_page( true );
		$html = (string) ob_get_clean();

		$planned = \WBAM_Demo_Data_Generator::planned_counts();
		$this->assertStringContainsString( '<li>' . $planned['ads'] . ' ads</li>', $html );
		$this->assertStringContainsString( '<li>' . $planned['campaigns'] . ' campaigns</li>', $html );
		$this->assertStringContainsString( '<li>' . $planned['advertisers'] . ' advertisers</li>', $html );
		// Everything the importer makes is listed (card 10578792825): packages, partnership requests, A/B tests.
		$this->assertStringContainsString( $planned['packages'] . ' packages', $html );
		$this->assertStringContainsString( $planned['partnerships'] . ' partnership requests', $html );
		$this->assertStringContainsString( $planned['ab_tests'] . ' A/B tests', $html );
		$this->assertSame( 15, $planned['ads'], 'Twelve approved ads plus three waiting for review.' );
		$this->assertSame( 12, $planned['campaigns'], 'One campaign per approved ad.' );
		$this->assertStringNotContainsString( 'Sample Ads', $html );
		$this->assertStringNotContainsString( 'demo data', strtolower( $html ), 'One word in Tools: sample content.' );
	}

	public function test_done_step_links_classifieds_only_while_the_module_is_on(): void {
		if ( ! function_exists( 'wbam_setup_wizard_render_step_3_done' ) ) {
			ob_start();
			$current_step = 1;
			$settings     = array();
			include WBAM_PRO_PATH . 'templates/admin/setup-wizard.php';
			ob_end_clean();
		}
		$page = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		update_option( 'wbam_page_classifieds', $page );
		$modules = (array) \WBAM_Pro\Core\Settings_Helper::get( 'enabled_modules', array() );
		$url     = get_permalink( $page );

		\WBAM_Pro\Core\Settings_Helper::update( 'enabled_modules', array_merge( $modules, array( 'classifieds' => false ) ) );
		ob_start();
		wbam_setup_wizard_render_step_3_done();
		$off = (string) ob_get_clean();

		\WBAM_Pro\Core\Settings_Helper::update( 'enabled_modules', array_merge( $modules, array( 'classifieds' => true ) ) );
		ob_start();
		wbam_setup_wizard_render_step_3_done();
		$on = (string) ob_get_clean();
		\WBAM_Pro\Core\Settings_Helper::update( 'enabled_modules', $modules );

		$this->assertStringNotContainsString( esc_url( $url ), $off, 'Portal mode: no link to a module that is off.' );
		$this->assertStringContainsString( esc_url( $url ), $on );
	}

	public function test_classifieds_mode_says_featured_and_bump(): void {
		$this->assertStringContainsString( 'Featured and bump upgrades', \WBAM_Pro\Core\Site_Mode::descriptions()[ \WBAM_Pro\Core\Site_Mode::CLASSIFIEDS ] );
	}

	public function test_off_module_shortcodes_never_print_the_raw_tag(): void {
		global $shortcode_tags;
		$saved = $shortcode_tags;
		$tags = array_merge( \WBAM_Pro\Modules\Classifieds\Classified_Shortcodes::TAGS, \WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Shortcodes::TAGS );
		foreach ( $tags as $tag ) {
			remove_shortcode( $tag );
		}
		\WBAM_Pro\Core\Pro_Plugin::register_off_module_shortcodes( \WBAM_Pro\Modules\Classifieds\Classified_Shortcodes::TAGS, 'classifieds' );
		\WBAM_Pro\Core\Pro_Plugin::register_off_module_shortcodes( \WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Shortcodes::TAGS, 'ad_submissions' );

		foreach ( $tags as $tag ) {
			$admin = do_shortcode( '[' . $tag . ']' );
			$this->assertStringNotContainsString( '[' . $tag, $admin, $tag . ' printed raw.' );
			$this->assertStringContainsString( 'module is turned off', $admin, $tag . ': the site admin is told why.' );
		}

		wp_set_current_user( 0 );
		foreach ( $tags as $tag ) {
			$this->assertSame( '', do_shortcode( '[' . $tag . ']' ), $tag . ': visitors get nothing.' );
		}
		$shortcode_tags = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restore the real handlers for later tests.
	}

	public function test_demo_import_plans_no_classifieds_while_the_module_is_off(): void {
		$modules = (array) \WBAM_Pro\Core\Settings_Helper::get( 'enabled_modules', array() );
		\WBAM_Pro\Core\Settings_Helper::update( 'enabled_modules', array_merge( $modules, array( 'classifieds' => false ) ) );
		$off = \WBAM_Demo_Data_Generator::planned_counts();
		ob_start();
		( new \WBAM_Pro\Core\Pro_Admin() )->render_tools_page( true );
		$html = (string) ob_get_clean();
		\WBAM_Pro\Core\Settings_Helper::update( 'enabled_modules', array_merge( $modules, array( 'classifieds' => true ) ) );
		$on = \WBAM_Demo_Data_Generator::planned_counts();
		\WBAM_Pro\Core\Settings_Helper::update( 'enabled_modules', $modules );

		$this->assertSame( 0, $off['classifieds'] );
		$this->assertGreaterThan( 0, $on['classifieds'] );
		$this->assertStringNotContainsString( 'with images and category filters', $html, 'The Tools list follows planned_counts().' );
	}

	public function test_planned_packages_skip_names_already_on_the_site(): void {
		global $wpdb;
		if ( ! defined( 'WBAM_DEMO_DATA_INCLUDED' ) ) {
			define( 'WBAM_DEMO_DATA_INCLUDED', true );
		}
		require_once WBAM_PRO_PATH . 'demo-data-setup.php';
		$before = \WBAM_Demo_Data_Generator::planned_counts()['packages'];
		$prop   = new ReflectionProperty( \WBAM_Demo_Data_Generator::class, 'packages' );
		$first = $prop->getValue( new \WBAM_Demo_Data_Generator( false ) )[0]['name'];
		$wpdb->insert( $wpdb->prefix . 'wbam_packages', array( 'name' => $first, 'status' => 'active' ) );

		$this->assertSame( $before - 1, \WBAM_Demo_Data_Generator::planned_counts()['packages'], 'The import reuses that package, so the promise drops it too.' );
	}

	public function test_planned_ads_skip_only_ads_an_earlier_import_created(): void {
		if ( ! defined( 'WBAM_DEMO_DATA_INCLUDED' ) ) {
			define( 'WBAM_DEMO_DATA_INCLUDED', true );
		}
		require_once WBAM_PRO_PATH . 'demo-data-setup.php';
		$generator = new \WBAM_Demo_Data_Generator( false );
		$title     = ( new ReflectionProperty( \WBAM_Demo_Data_Generator::class, 'ads' ) )->getValue( $generator )[0]['title'];
		$before    = \WBAM_Demo_Data_Generator::planned_counts();

		$ad_id = self::factory()->post->create(
			array(
				'post_type'   => 'wbam-ad',
				'post_title'  => $title,
				'post_status' => 'publish',
			)
		);
		$this->assertSame( $before['ads'], \WBAM_Demo_Data_Generator::planned_counts()['ads'], 'A same-titled ad of the site is not reused, so it is still added.' );

		( new ReflectionMethod( \WBAM_Demo_Data_Generator::class, 'register_demo_id' ) )->invoke( $generator, 'ads', $ad_id );
		update_post_meta( $ad_id, '_wbam_campaign_id', 1 );
		$after = \WBAM_Demo_Data_Generator::planned_counts();
		$this->assertSame( $before['ads'] - 1, $after['ads'], 'An ad the last import created is reused, not added.' );
		$this->assertSame( $before['campaigns'] - 1, $after['campaigns'], 'Its campaign is reused too.' );
	}

	public function test_sample_import_plan_and_removal_read_by_kind(): void {
		if ( ! defined( 'WBAM_DEMO_DATA_INCLUDED' ) ) {
			define( 'WBAM_DEMO_DATA_INCLUDED', true );
		}
		require_once WBAM_PRO_PATH . 'demo-data-setup.php';
		$planned = \WBAM_Demo_Data_Generator::planned_counts();
		$items   = implode( ' | ', \WBAM_Pro\Core\Pro_Admin::demo_planned_items() );
		$this->assertGreaterThan( 0, $planned['users'] );
		$this->assertStringContainsString( $planned['users'] . ' logins for the sample advertisers', $items, 'The plan names the logins it makes.' );

		$summary = \WBAM_Pro\Core\Pro_Admin::demo_removal_summary(
			array(
				'ads'         => 15,
				'advertisers' => 5,
				'users'       => 5,
				'attachments' => 12,
				'ledger'      => 40,
				'terms'       => 0,
				'analytics'   => 30,
				'money'       => 5,
			),
			77
		);
		$this->assertSame( 'Sample content removed: 5 advertisers, 5 logins for the sample advertisers, 15 ads, 12 images, 30 days of analytics data, 5 advertisers with sample top-ups and charges (shown in Balance and Revenue). Nothing else was touched.', $summary, 'Images, money and analytics reported as planned; zero counts left out.' );
		if ( $planned['money'] ) {
			$this->assertStringContainsString( $planned['money'] . ' advertisers with sample top-ups and charges', $items, 'The plan says what the import adds to money.' );
		}
		$this->assertGreaterThan( 0, $planned['attachments'] );
		$this->assertStringContainsString( $planned['attachments'] . ' images', $items, 'The plan names the images the removal lists.' );
		$this->assertStringContainsString( '30 days of analytics data', $items, 'The plan promises the analytics the same way.' );
	}

	public function test_help_classifieds_sections_follow_the_module(): void {
		$modules = (array) \WBAM_Pro\Core\Settings_Helper::get( 'enabled_modules', array() );
		$render  = static function ( string $tab ): string {
			$help = ( new ReflectionClass( \WBAM\Admin\Help_Docs::class ) )->newInstanceWithoutConstructor();
			$prop = new ReflectionProperty( \WBAM\Admin\Help_Docs::class, 'is_pro_active' );
			$prop->setValue( $help, true );
			ob_start();
			( new ReflectionMethod( \WBAM\Admin\Help_Docs::class, $tab ) )->invoke( $help );
			return (string) ob_get_clean();
		};
		\WBAM_Pro\Core\Settings_Helper::update( 'enabled_modules', array_merge( $modules, array( 'classifieds' => false ) ) );
		$pro_off = $render( 'render_pro_features_tab' );
		$faq_off = $render( 'render_faq_tab' );
		\WBAM_Pro\Core\Settings_Helper::update( 'enabled_modules', array_merge( $modules, array( 'classifieds' => true ) ) );
		$pro_on = $render( 'render_pro_features_tab' );
		\WBAM_Pro\Core\Settings_Helper::update( 'enabled_modules', $modules );

		$this->assertStringNotContainsString( 'on your site; visitors browse them', $pro_off, 'No Classifieds section with the module off.' );
		$this->assertStringNotContainsString( 'How do members post', $faq_off );
		$this->assertStringContainsString( 'on your site; visitors browse them', $pro_on );
	}

	public function test_old_demo_top_up_note_reads_as_sample(): void {
		$this->assertSame( 'Sample top-up', \WBAM_Pro\Core\Ledger_Row::display_note( 'Demo top-up' ), 'Rows written before the rename read the new word.' );
		$this->assertSame( 'Sample top-up', \WBAM_Pro\Core\Ledger_Row::display_note( 'Sample top-up' ) );
	}
}
