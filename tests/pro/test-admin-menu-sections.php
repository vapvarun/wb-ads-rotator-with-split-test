<?php
/**
 * Classifieds, Advertisers and Links folded into the one WB Ad Manager menu
 * in 3.2.0 must land in their own labelled sections, not trail after
 * Settings in the header-less catch-all.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Pro_Plugin;

class Test_Admin_Menu_Sections extends Pro_Test_Case {

	public function test_pro_pages_get_their_own_sections_after_campaigns(): void {
		$parent   = 'edit.php?post_type=wbam-ad';
		$groups   = apply_filters( 'wbam_admin_menu_section_map', array(), $parent );
		$sections = apply_filters(
			'wbam_admin_menu_sections',
			array(
				'ads'       => '',
				'campaigns' => 'Campaigns',
				'links'     => 'Links',
				'reports'   => 'Reports',
			),
			$parent
		);

		$this->assertSame( 'campaigns', $groups['wbam-transactions'] );
		$this->assertSame( 'settings', $groups['wbam-packages'], 'Set-up-once screens sit in the Settings hub (card 10580841780).' );
		$this->assertSame( 'settings', $groups['wbam-custom-fields'] );
		$this->assertArrayNotHasKey( 'wbam-email-captures', $groups, 'Card 10344383905: Pro leaves Email Captures in Free\'s ads section.' );
		$this->assertSame( 'classifieds', $groups['wbam-classified-reports'] );
		$this->assertSame( 'classifieds', $groups['edit-tags.php?taxonomy=wbam-classified-cat&amp;post_type=wbam-classified'] );
		$this->assertSame( array( 'ads', 'campaigns', 'classifieds', 'links', 'reports' ), array_keys( $sections ) );

		// Another menu is left alone.
		$this->assertSame( array(), apply_filters( 'wbam_admin_menu_section_map', array(), 'some-other-menu' ) );
	}

	public function test_email_captures_sits_under_add_new_with_pro_active(): void {
		global $submenu;

		// The order pages register in on a Pro site: WordPress's two, Pro's
		// pages, then Free's Email Captures (QA wave 10 saw it at 16 of 24).
		$pro_pages = array( 'wbam-advertisers', 'wbam-packages', 'wbam-transactions', 'wbam-membership-plans', 'wbam-classifieds', 'wbam-campaigns', 'wbam-analytics' );
		$items     = array(
			array( 'All Ads', 'edit_posts', 'edit.php?post_type=wbam-ad' ),
			array( 'Add New Ad', 'edit_posts', 'post-new.php?post_type=wbam-ad' ),
		);
		foreach ( $pro_pages as $slug ) {
			$items[] = array( $slug, 'manage_options', $slug );
		}
		$items[] = array( 'Email Captures', 'manage_options', 'wbam-email-captures' );
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- test fixture.
		$submenu = array( 'edit.php?post_type=wbam-ad' => $items );

		( new \WBAM\Admin\Admin() )->reorder_submenu_into_sections();

		$slugs = array_values(
			array_filter(
				array_map( static fn ( $item ) => $item[2] ?? '', $submenu['edit.php?post_type=wbam-ad'] ),
				static fn ( $slug ) => false === strpos( $slug, '#' )
			)
		);
		$this->assertSame( array( 'edit.php?post_type=wbam-ad', 'post-new.php?post_type=wbam-ad', 'wbam-email-captures' ), array_slice( $slugs, 0, 3 ) );
		$this->assertCount( count( $items ), $slugs, 'Nothing dropped.' );
	}

	/**
	 * Run the menu the way WordPress does: regroup on admin_menu, drop what
	 * the user cannot open, then collapse on submenu_file.
	 *
	 * @param array  $items   Submenu rows.
	 * @param string $current The screen's submenu file / plugin page.
	 * @return array{0:\WBAM\Admin\Admin,1:array,2:string}
	 */
	private function render_menu( array $items, string $current ): array {
		global $submenu, $plugin_page;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- test fixture.
		$submenu = array( 'edit.php?post_type=wbam-ad' => $items );
		$admin   = new \WBAM\Admin\Admin();
		$admin->reorder_submenu_into_sections();
		$plugin_page = $current; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- test fixture.
		$file        = (string) $admin->collapse_into_hubs( null );
		$plugin_page = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- test fixture.
		return array( $admin, $submenu['edit.php?post_type=wbam-ad'], $file );
	}

	private static function visible( array $rows ): array {
		$out = array();
		foreach ( $rows as $row ) {
			if ( false === strpos( (string) ( $row[4] ?? '' ), 'wbam-menu-hub-member' ) ) {
				$out[] = wp_strip_all_tags( $row[0] );
			}
		}
		return $out;
	}

	public function test_each_hub_is_one_sidebar_item_with_its_screens_as_tabs(): void {
		$items = array(
			array( 'All Ads', 'edit_posts', 'edit.php?post_type=wbam-ad' ),
			array( 'Add New Ad', 'edit_posts', 'post-new.php?post_type=wbam-ad' ),
			array( 'Placement Inventory', 'manage_options', 'wbam-inventory' ),
			array( 'Ad Submissions <span class="awaiting-mod">2</span>', 'manage_options', 'wbam-submissions' ),
			array( 'Advertisers <span class="awaiting-mod count-1"><span class="pending-count">1</span></span>', 'manage_options', 'wbam-advertisers' ),
			array( 'All Links', 'manage_options', 'wbam-links' ),
			array( 'Settings', 'manage_options', 'wbam-settings' ),
			array( 'Packages', 'manage_options', 'wbam-packages' ),
			array( 'Help & Docs', 'manage_options', 'wbam-help' ),
		);

		list( $admin, $rows, $file ) = $this->render_menu( $items, 'wbam-advertisers' );

		$this->assertCount( count( $items ), $rows, 'Nothing is removed: hidden screens keep their access checks and old links.' );
		$this->assertSame( array( 'Ads', 'Campaigns &amp; Billing 3', 'Short Links', 'Settings', 'Help &amp; Docs' ), self::visible( $rows ) );
		$this->assertSame( 'wbam-submissions', $file, 'The hub item is current on any of its screens.' );

		$tabs = $admin->hub_tabs();
		$this->assertStringContainsString( 'Ad Submissions</a>', $tabs, 'Tab labels drop the count badge.' );
		$this->assertMatchesRegularExpression( '/aria-current="page"\s*>Advertisers</', $tabs );
		$this->assertStringContainsString( 'page=wbam-submissions', $tabs );

		// Add New Ad is in the Ads hub but not a tab; the core list keeps its own URL.
		list( $admin ) = $this->render_menu( $items, 'edit.php?post_type=wbam-ad' );
		$tabs          = $admin->hub_tabs();
		$this->assertStringNotContainsString( 'Add New Ad', $tabs );
		$this->assertStringContainsString( 'wp-admin/edit.php?post_type=wbam-ad"', $tabs );

		// A hub of one prints no tab row.
		list( $admin ) = $this->render_menu( $items, 'wbam-links' );
		$this->assertSame( '', $admin->hub_tabs() );
	}

	public function test_hub_opens_on_the_first_screen_this_user_can_open(): void {
		// A reviewer: WordPress has already dropped the screens they cannot
		// open, so Submissions is gone and Advertisers leads the hub.
		$items = array(
			array( 'Advertisers', 'wbam_review_ads', 'wbam-advertisers' ),
			array( 'Transactions', 'wbam_review_ads', 'wbam-transactions' ),
		);
		list( , $rows, $file ) = $this->render_menu( $items, 'wbam-transactions' );
		$this->assertSame( array( 'Campaigns &amp; Billing' ), self::visible( $rows ) );
		$this->assertSame( 'wbam-advertisers', $rows[0][2] );
		$this->assertSame( 'wbam-advertisers', $file );
	}

	public function test_a_site_can_turn_a_hub_back_into_plain_items(): void {
		$items = array(
			array( 'All Links', 'manage_options', 'wbam-links' ),
			array( 'Link Health', 'manage_options', 'wbam-link-health' ),
		);
		$off   = static function ( $hubs ) {
			unset( $hubs['links'] );
			return $hubs;
		};
		add_filter( 'wbam_admin_menu_hubs', $off );
		list( , $rows ) = $this->render_menu( $items, 'wbam-links' );
		remove_filter( 'wbam_admin_menu_hubs', $off );
		$this->assertSame( array( 'All Links', 'Link Health' ), self::visible( $rows ) );
	}
}
