<?php
/**
 * wp-admin dashboard widget (card 10578521932, group C): first in the left
 * column by default, at most five "What is stopping sales" rows with the rest
 * one link away, no first-run checklist on a working site, and one sellable
 * slot lookup however many packages there are.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Admin\Dashboard_Widget;
use WBAM_Pro\Core\Sales_Blockers;
use WBAM_Pro\Modules\Packages\Package;

class Test_Dashboard_Widget_Attention extends Pro_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$this->snapshot_options( array( 'wbam_pro_setup_complete' ) );
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Sales_Blockers::reset();
	}

	public function tear_down(): void {
		remove_all_filters( 'wbam_pro_sales_blockers', 99 );
		Sales_Blockers::reset();
		parent::tear_down();
	}

	/**
	 * Adds $count blocker rows.
	 *
	 * @param int $count Rows.
	 */
	private function add_blockers( $count ): void {
		add_filter(
			'wbam_pro_sales_blockers',
			static function ( $rows ) use ( $count ) {
				for ( $i = 1; $i <= $count; $i++ ) {
					$rows[] = array(
						'id'           => 'test-' . $i,
						'message'      => 'Test blocker ' . $i,
						'action_label' => 'Fix ' . $i,
						'action_url'   => admin_url( 'index.php' ),
					);
				}
				return $rows;
			},
			99
		);
	}

	public function test_widget_sits_first_in_the_left_column(): void {
		global $wp_meta_boxes;
		require_once ABSPATH . 'wp-admin/includes/dashboard.php';
		set_current_screen( 'dashboard' );

		Dashboard_Widget::register_widget();

		$this->assertArrayHasKey( 'wbam_setup_progress', $wp_meta_boxes['dashboard']['normal']['high'] ?? array(), 'Normal context, high priority: above Site Health and At a Glance.' );
		$this->assertArrayNotHasKey( 'wbam_setup_progress', $wp_meta_boxes['dashboard']['normal']['core'] ?? array() );
	}

	public function test_widget_shows_five_blockers_and_links_to_the_full_list(): void {
		$total = count( Sales_Blockers::collect() ) + 7;
		Sales_Blockers::reset();
		$this->add_blockers( 7 );

		$widget = Sales_Blockers::render_list( Dashboard_Widget::BLOCKER_LIMIT );
		$full   = Sales_Blockers::render_list();

		$this->assertSame( 5, substr_count( $widget, '<li' ), 'Five rows in the widget.' );
		$this->assertStringContainsString( 'and ' . ( $total - 5 ) . ' more', $widget );
		$this->assertStringContainsString( 'page=wbam-submissions', $widget, 'The rest are on the Submissions screen.' );
		$this->assertSame( $total, substr_count( $full, '<li' ), 'The Submissions notice lists every row of the same list.' );
		$this->assertStringNotContainsString( 'more</a>', $full );
	}

	public function test_working_site_has_no_checklist_and_setup_has_no_default_on_row(): void {
		update_option( 'wbam_pro_setup_complete', 1 );
		ob_start();
		Dashboard_Widget::render();
		$working = (string) ob_get_clean();
		$this->assertStringNotContainsString( 'First ad created', $working, 'The first-run list lives on the wizard Done screen.' );
		$this->assertStringNotContainsString( 'wbam-dashboard-widget__setup', $working );

		delete_option( 'wbam_pro_setup_complete' );
		ob_start();
		Dashboard_Widget::render();
		$fresh = (string) ob_get_clean();
		$this->assertStringContainsString( 'First ad created', $fresh );
		$this->assertStringNotContainsString( 'Size matching enabled', $fresh, 'A default-on setting is not a setup step.' );
		$this->assertStringNotContainsString( 'Members can add funds', $fresh );
		$this->assertStringContainsString( 'Advertisers can add funds', $fresh );
		$this->assertStringNotContainsString( 'tab=credits', $fresh, 'Links the Payments section, not the legacy tab.' );
	}

	public function test_package_blocker_check_reads_sellable_slots_once(): void {
		for ( $i = 1; $i <= 3; $i++ ) {
			( new Package(
				(object) array(
					'name'          => 'Package ' . $i,
					'status'        => 'active',
					'pricing_model' => 'flat',
					'price'         => 0,
					'placements'    => array( 'no-such-slot-' . $i ),
				)
			) )->save();
		}
		$calls   = 0;
		$counter = static function ( $registry ) use ( &$calls ) {
			++$calls;
			return $registry;
		};
		add_filter( 'wbam_pro_selectable_placements', $counter, 999 );
		\WBAM_Pro\Core\Advertiser_Placement_Gate::sales_blocker_rows( array() );
		remove_filter( 'wbam_pro_selectable_placements', $counter, 999 );

		$this->assertSame( 1, $calls, 'One lookup for every package, not one per package.' );
	}
}
