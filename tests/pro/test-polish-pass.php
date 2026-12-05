<?php
/**
 * Polish pass (card 10578792825): one casing rule inside pages, one
 * "ended on" rule for the admin and seller lists, Mark sold lands on Sold,
 * placement names never show as slugs or Title Case, one demo-import list.
 *
 * @package WB_Ad_Manager
 */

class Test_Polish_Pass extends WP_UnitTestCase {

	/** Words that stay capitalised inside a sentence-case label. */
	const PROPER = '/^(WordPress|BuddyPress|bbPress|Jetonomy|A\/B|URL|API|ID|IP|CSV|MaxMind|Google|Maps|PayPal|Stripe|WooCommerce|Balance)$/';

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	private function assert_sentence_case( string $label ): void {
		$words = explode( ' ', trim( preg_replace( '/\s+/', ' ', $label ) ) );
		array_shift( $words );
		foreach ( $words as $word ) {
			$bare = preg_replace( '/[^A-Za-z\/]/', '', $word );
			if ( '' === $bare || preg_match( self::PROPER, $bare ) ) {
				continue;
			}
			$this->assertSame( lcfirst( $bare ), $bare, '"' . $label . '" is Title Case.' );
		}
	}

	public function test_placement_group_headings_are_sentence_case(): void {
		foreach ( array( 'wordpress', 'advanced', 'content', 'buddypress', 'bbpress' ) as $group ) {
			$heading = \WBAM\Modules\Placements\Placement_Engine::group_heading( $group );
			$this->assertStringEndsWith( ' placements', $heading );
			$this->assert_sentence_case( $heading );
		}
		$this->assertSame( 'BuddyPress placements', \WBAM\Modules\Placements\Placement_Engine::group_heading( 'buddypress' ), 'Not "Buddypress".' );
	}

	public function test_module_names_and_unknown_placement_labels_are_sentence_case(): void {
		foreach ( \WBAM_Pro\Core\Settings_Helper::get_available_modules() as $module ) {
			$this->assert_sentence_case( (string) $module['name'] );
		}
		$this->assertSame( 'Multiple placements', wbam_pro_get_placement_label( 'Multiple placements' ) );
		$this->assertSame( 'Not placement based', wbam_pro_get_placement_label( 'Not placement-based' ) );
	}

	public function test_an_ended_listing_never_shows_its_future_end_date(): void {
		$future = gmdate( 'Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS );
		$ended  = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
		$row    = (object) array(
			'status'     => 'expired',
			'expires_at' => $future,
			'updated_at' => $ended,
			'created_at' => $ended,
		);
		$this->assertSame( $ended, \WBAM_Pro\Modules\Classifieds\Classified::ended_on( $row ), 'Ended early: the day it ended.' );

		$table = ( new ReflectionClass( \WBAM_Pro\Admin\Classifieds_List_Table::class ) )->newInstanceWithoutConstructor();
		$cell  = $table->column_expires_at( $row );
		$this->assertStringContainsString( 'Ended', $cell );
		$this->assertStringNotContainsString( wbam_format_datetime( $future, 'M j, Y' ), $cell );

		$row->status = 'active';
		$this->assertSame( '', \WBAM_Pro\Modules\Classifieds\Classified::ended_on( $row ) );
	}

	public function test_demo_import_list_names_every_kind_it_creates(): void {
		$items = implode( ' | ', \WBAM_Pro\Core\Pro_Admin::demo_planned_items() );
		$this->assertStringContainsString( 'packages', $items );
		$this->assertStringContainsString( 'partnership requests', $items );
		$this->assertStringContainsString( 'A/B tests', $items );
		$this->assertDoesNotMatchRegularExpression( '/\b1 (packages|ads|links|campaigns|advertisers)\b/', $items, 'Singular for one.' );
	}

	public function test_listing_post_dates_use_one_rule_on_every_surface(): void {
		$this->assertSame( '5 hours ago', wbam_posted_day( gmdate( 'Y-m-d H:i:s', time() - 5 * HOUR_IN_SECONDS ) ) );
		$old = gmdate( 'Y-m-d H:i:s', time() - 3 * DAY_IN_SECONDS );
		$this->assertSame( wbam_short_day( $old ), wbam_posted_day( $old ) );
		$this->assertSame( '', wbam_posted_day( '' ) );

		$pro = WBAM_PRO_PATH . 'templates/';
		foreach ( array( 'classifieds/content.php', 'classifieds/single.php', 'portal/tabs/classifieds.php', 'portal/tabs/favorites.php' ) as $file ) {
			$this->assertStringContainsString( 'wbam_posted_day( $classified->created_at )', (string) file_get_contents( $pro . $file ), $file );
		}
	}
}
