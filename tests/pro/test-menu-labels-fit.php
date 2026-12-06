<?php
/**
 * A menu item that carries a pending-count badge must fit the 160px admin
 * menu on one line (card 10579102404: "WB Ad Manager 9", "Flagged
 * Classifieds 2" and "Partnership Requests 3" pushed the badge onto a second
 * line). The menu label is short; the page title keeps the long name.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

/**
 * @group pro
 */
class Test_Menu_Labels_Fit extends Pro_Test_Case {

	/**
	 * Longest label that fits beside a 2-3 digit badge at 160px
	 * ("Ad Submissions", the longest badged item that never wrapped).
	 */
	private const MAX = 14;

	private function submenu_item( string $slug ): array {
		global $submenu;
		foreach ( (array) ( $submenu['edit.php?post_type=wbam-ad'] ?? array() ) as $item ) {
			if ( $slug === $item[2] ) {
				return $item;
			}
		}
		$this->fail( "No submenu item {$slug}." );
	}

	private function plain( string $label ): string {
		return trim( wp_strip_all_tags( preg_replace( '#<span class="awaiting-mod.*$#s', '', $label ) ) );
	}

	public function test_badged_menu_labels_fit_and_page_titles_keep_the_long_name(): void {
		global $submenu;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- test fixture.
		$submenu = array();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter( 'wbam_is_module_enabled', '__return_true' );

		$top = get_post_type_object( 'wbam-ad' )->labels->menu_name;
		$this->assertLessThanOrEqual( self::MAX, mb_strlen( $top ), "Top menu '{$top}' carries the total badge." );

		\WBAM\Modules\Links\Partnership_Admin::get_instance()->add_admin_menu();
		\WBAM_Pro\Modules\Classifieds\Report_Admin::get_instance()->add_menu();

		$partnerships = $this->submenu_item( 'wbam-partnerships' );
		$flagged      = $this->submenu_item( 'wbam-classified-reports' );

		foreach ( array( $partnerships, $flagged ) as $item ) {
			$label = $this->plain( $item[0] );
			$this->assertLessThanOrEqual( self::MAX, mb_strlen( $label ), "Menu label '{$label}' wraps beside its badge." );
		}
		$this->assertSame( 'Partnership Requests', $partnerships[3], 'Page title keeps the full name.' );
		$this->assertStringStartsWith( 'Flagged ', $flagged[3], 'Page title still names what is flagged.' );
		$this->assertNotSame( 'Reports', $this->plain( $flagged[0] ), 'Not "Reports": that is the analytics section.' );

		remove_filter( 'wbam_is_module_enabled', '__return_true' );
	}
}
