<?php
/**
 * Browse filters list only terms with listings; posting forms list all.
 *
 * Regression guard for card 10516721340: the browse sidebar listed every
 * category with "(0)" badges (a buyer could pick an empty one and get an
 * empty page), and the list was clipped by a 250px inner scroll box.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Settings_Helper;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Classifieds\Classified_Manager;

class Test_Classified_Browse_Filters extends Pro_Test_Case {

	private int $full_cat;
	private int $empty_cat;

	public function set_up(): void {
		parent::set_up();
		$enabled                = Settings_Helper::get( 'enabled_modules', array() );
		$enabled['classifieds'] = true;
		Settings_Helper::update( 'enabled_modules', $enabled );
		$classifieds                     = get_option( 'wbam_pro_classifieds_settings', array() );
		$classifieds['require_approval'] = false;
		update_option( 'wbam_pro_classifieds_settings', $classifieds );

		$this->full_cat  = (int) wp_insert_term( 'Browse Bikes', 'wbam-classified-cat' )['term_id'];
		$this->empty_cat = (int) wp_insert_term( 'Browse Services', 'wbam-classified-cat' )['term_id'];
		unset( $_GET['category'] );
	}

	public function tear_down(): void {
		unset( $_GET['category'] );
		parent::tear_down();
	}

	private function listing_in( int $term_id ): void {
		$user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );
		$classified = Classified_Manager::get_instance()->create(
			array(
				'title'         => 'Browse listing',
				'description'   => 'Browse filter test.',
				'advertiser_id' => $advertiser->id,
				'status'        => 'active',
			)
		);
		wp_set_object_terms( (int) $classified->post_id, array( $term_id ), 'wbam-classified-cat' );
	}

	private function browse_ids(): array {
		return array_map( 'intval', wp_list_pluck( Classified_Manager::get_instance()->get_categories_with_counts(), 'term_id' ) );
	}

	public function test_browse_hides_empty_categories(): void {
		$this->listing_in( $this->full_cat );
		$ids = $this->browse_ids();
		$this->assertContains( $this->full_cat, $ids );
		$this->assertNotContains( $this->empty_cat, $ids, 'A buyer must not be offered a category with no listings.' );
	}

	public function test_selected_category_stays_even_when_empty(): void {
		$_GET['category'] = (string) $this->empty_cat;
		$this->assertContains( $this->empty_cat, $this->browse_ids(), 'The category the URL filters by keeps its radio.' );
	}

	public function test_owner_can_list_every_category_by_filter(): void {
		add_filter( 'wbam_pro_classifieds_browse_hide_empty_terms', '__return_false' );
		$this->assertContains( $this->empty_cat, $this->browse_ids() );
	}

	public function test_posting_forms_still_offer_empty_categories(): void {
		$ids = array_map( 'intval', wp_list_pluck( Classified_Manager::get_instance()->get_categories_hierarchical(), 'term_id' ) );
		$this->assertContains( $this->empty_cat, $ids, 'A seller must be able to post in a category that has no listings yet.' );
		$src = (string) file_get_contents( WBAM_PRO_PATH . 'includes/Modules/Classifieds/class-classified-shortcodes.php' );
		$this->assertStringNotContainsString( "get_categories_with_counts();\n\t\t\$locations  = \$manager->get_locations_with_counts();\n\n\t\t// Get advertiser.", $src, 'The submit form must not use the browse helpers.' );
	}

	public function test_counts_refresh_after_a_new_listing(): void {
		$this->assertNotContains( $this->empty_cat, $this->browse_ids(), 'Fixture: empty and cached.' );
		$this->listing_in( $this->empty_cat );
		$this->assertContains( $this->empty_cat, $this->browse_ids(), 'A cached count must not hide a category that just got its first listing.' );
	}

	public function test_filter_list_has_no_clipping_scroll_box(): void {
		$css = (string) file_get_contents( WBAM_PRO_PATH . 'assets/css/classified.css' );
		$this->assertDoesNotMatchRegularExpression( '/\.wbam-filter-list \{[^}]*max-height:\s*250px/', $css );
	}
}
