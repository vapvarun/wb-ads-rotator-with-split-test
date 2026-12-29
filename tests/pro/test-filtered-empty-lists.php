<?php
/**
 * A search/filter with no matches must not read like an empty product
 * ("No advertisers yet") when 20+ rows exist - it should say the filter
 * matched nothing and offer a way to clear it (10339876480 step 15).
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Admin\Advertisers_List_Table;
use WBAM_Pro\Admin\List_Empty_States;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;

require_once WBAM_PRO_PATH . 'includes/Admin/class-list-empty-states.php';

class Test_Filtered_Empty_Lists extends Pro_Test_Case {

	/**
	 * The site-wide test bootstrap sets $_SERVER['REQUEST_URI'] once; other
	 * tests rely on it staying set for the rest of the run, so this restores
	 * the original value instead of unsetting it.
	 *
	 * @var string|null
	 */
	private $original_request_uri;

	public function set_up(): void {
		parent::set_up();
		$this->original_request_uri = $_SERVER['REQUEST_URI'] ?? null;
	}

	public function tear_down(): void {
		$_GET = array();
		if ( null === $this->original_request_uri ) {
			unset( $_SERVER['REQUEST_URI'] );
		} else {
			$_SERVER['REQUEST_URI'] = $this->original_request_uri;
		}
		parent::tear_down();
	}

	public function test_is_filtered_is_false_with_no_query_args(): void {
		$this->assertFalse( List_Empty_States::is_filtered() );
	}

	public function test_is_filtered_is_true_for_a_search_term(): void {
		$_GET['s'] = 'nothing matches this';
		$this->assertTrue( List_Empty_States::is_filtered() );
	}

	public function test_is_filtered_ignores_the_all_status(): void {
		$_GET['status'] = 'all';
		$this->assertFalse( List_Empty_States::is_filtered() );

		$_GET['status'] = 'pending';
		$this->assertTrue( List_Empty_States::is_filtered() );
	}

	public function test_advertisers_list_says_no_results_when_a_search_matches_nothing(): void {
		require_once WBAM_PRO_PATH . 'includes/Admin/class-advertisers-list-table.php';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'toplevel_page_wbam-advertisers' );

		// 20+ real advertisers exist, but the search matches none of them.
		foreach ( range( 1, 20 ) as $i ) {
			$user = self::factory()->user->create( array( 'display_name' => "Advertiser {$i}" ) );
			Advertiser_Manager::get_instance()->get_or_create( $user );
		}
		$_GET['s']              = 'zzz-no-such-advertiser';
		$_SERVER['REQUEST_URI'] = '/wp-admin/admin.php?page=wbam-advertisers&s=zzz-no-such-advertiser';

		$table = new Advertisers_List_Table();
		$table->prepare_items();
		$this->assertCount( 0, $table->items );

		ob_start();
		$table->no_items();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'No results for this filter', $html );
		$this->assertStringContainsString( 'Clear filters', $html );
		$this->assertStringNotContainsString( 'No advertisers yet', $html );

		set_current_screen( 'front' );
	}

	/**
	 * Every filter counts, on every list: "none yet" only when nothing is filtered.
	 *
	 * @dataProvider filtered_lists
	 */
	public function test_a_filter_without_a_match_never_says_none_yet( string $table, string $arg, string $value, string $none_yet ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'wbam-ad_page_wbam-lists' );
		$class  = '\\WBAM_Pro\\Admin\\' . $table;
		$render = static function () use ( $class ) {
			ob_start();
			( new $class() )->no_items();
			return (string) ob_get_clean();
		};

		$this->assertStringContainsString( $none_yet, $render() );

		$_GET[ $arg ]           = $value;
		$_SERVER['REQUEST_URI'] = '/wp-admin/admin.php?page=wbam-lists&' . $arg . '=' . $value;
		$html                   = $render();
		set_current_screen( 'front' );

		$this->assertStringNotContainsString( $none_yet, $html );
		$this->assertStringContainsString( 'Clear filters', $html );
		$this->assertStringNotContainsString( $arg . '=', $html, 'Clear filters drops the filter.' );
	}

	public function filtered_lists(): array {
		return array(
			'campaigns by package'   => array( 'Campaigns_List_Table', 'package_id', '99', 'No campaigns yet' ),
			'campaigns by end date'  => array( 'Campaigns_List_Table', 'end_to', '2020-01-01', 'No campaigns yet' ),
			'submissions by package' => array( 'Ad_Submissions_List_Table', 'package_id', '99', 'No ad submissions yet' ),
			'classifieds by place'   => array( 'Classifieds_List_Table', 'location', '99', 'yet' ),
			'transactions by type'   => array( 'Transactions_List_Table', 'entry_type', 'refund', 'No transactions yet' ),
			'audit log by person'    => array( 'Audit_Log_List_Table', 'user_id', '99', 'No audit log entries yet' ),
			'reviews by status'      => array( 'Reviews_List_Table', 'status', 'rejected', 'No reviews yet' ),
			'inquiries of one'       => array( 'Inquiries_List_Table', 'advertiser_id', '99', 'No inquiries yet' ),
			'reports by reason'      => array( 'Reports_List_Table', 'reason', 'spam', 'No flagged' ),
			'A/B tests by status'    => array( 'AB_Tests_List_Table', 'status', 'paused', 'No A/B tests yet' ),
			'keywords by status'     => array( 'Keywords_List_Table', 'status', 'paused', 'No keywords yet' ),
		);
	}
}
