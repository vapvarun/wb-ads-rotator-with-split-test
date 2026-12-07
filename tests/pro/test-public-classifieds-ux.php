<?php
/**
 * Public classifieds pages UX pass (card 10578515542).
 *
 * Each test fails on the code before the card:
 * - a browse page ran one advertiser query per card and the upgrades query
 *   per featured card, so a page of 24 cost more than a page of 2;
 * - the block templates wrapped the shortcode in core/shortcode, whose
 *   wpautop() dropped <p> tags into the archive grid;
 * - the seller profile stopped at 24 listings and counted only those;
 * - the seller's own visit added a view.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Settings_Helper;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Classifieds\Classified_Manager;
use WBAM_Pro\Modules\Classifieds\Classified_Shortcodes;

class Test_Public_Classifieds_UX extends Pro_Test_Case {

	public function set_up(): void {
		parent::set_up();
		$enabled                = Settings_Helper::get( 'enabled_modules', array() );
		$enabled['classifieds'] = true;
		Settings_Helper::update( 'enabled_modules', $enabled );
		$classifieds                     = get_option( 'wbam_pro_classifieds_settings', array() );
		$classifieds['require_approval'] = false;
		update_option( 'wbam_pro_classifieds_settings', $classifieds );
		unset( $_GET['listings_page'] );
	}

	public function tear_down(): void {
		unset( $_GET['listings_page'] );
		parent::tear_down();
	}

	/**
	 * Active listings, each by its own seller, every other one featured.
	 *
	 * @param int $count Listings to create.
	 * @return \WBAM_Pro\Modules\Advertisers\Advertiser The last seller.
	 */
	private function seed( int $count, $advertiser = null ) {
		for ( $i = 0; $i < $count; $i++ ) {
			$seller = $advertiser ? $advertiser : Advertiser_Manager::get_instance()->get_or_create( (int) self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
			Classified_Manager::get_instance()->create(
				array(
					'title'         => 'UX listing ' . $i,
					'description'   => 'Public pages test.',
					'advertiser_id' => $seller->id,
					'status'        => 'active',
					'listing_type'  => 0 === $i % 2 ? 'featured' : 'standard',
				)
			);
		}
		return $seller;
	}

	private function queries_to_render( int $limit ): int {
		global $wpdb;
		$result = Classified_Manager::get_instance()->get_active( array( 'limit' => $limit ) );
		$this->assertCount( $limit, $result['items'], 'Fixture: a full page.' );
		$before = $wpdb->num_queries;
		foreach ( $result['items'] as $classified ) {
			$advertiser = $classified->get_advertiser();
			$classified->is_highlighted();
			$classified->has_upgrade( 'featured' );
			unset( $advertiser );
		}
		return $wpdb->num_queries - $before;
	}

	public function test_a_page_of_cards_runs_no_query_per_row(): void {
		$this->seed( 12 );
		$this->assertSame( 0, $this->queries_to_render( 2 ), 'Cards must read the primed advertiser and upgrades.' );
		$this->assertSame( 0, $this->queries_to_render( 12 ), 'A page of 12 must cost what a page of 2 costs.' );
	}

	public function test_primed_values_match_the_on_demand_reads(): void {
		$this->seed( 2 );
		$items = Classified_Manager::get_instance()->get_active( array( 'limit' => 2 ) )['items'];
		foreach ( $items as $classified ) {
			$fresh = Classified_Manager::get_instance()->get( $classified->id );
			$this->assertSame( (int) $fresh->get_advertiser()->id, (int) $classified->get_advertiser()->id );
			$this->assertSame( $fresh->get_active_upgrades(), $classified->get_active_upgrades() );
		}
	}

	public function test_block_templates_do_not_wpautop_the_shortcode_output(): void {
		$src = (string) file_get_contents( WBAM_PRO_PATH . 'includes/Core/class-block-theme-templates.php' );
		$this->assertStringContainsString( "'<!-- wp:html -->' . \$shortcode . '<!-- /wp:html -->'", $src );
		$this->assertStringNotContainsString( "'<!-- wp:shortcode -->' . \$shortcode", $src, 'core/shortcode wpautop()s the archive HTML.' );

		// The html block passes the expanded markup through untouched.
		$html = do_blocks( '<!-- wp:html --><div class="a">' . "\n\n<!-- c -->\n\n" . '<aside></aside></div><!-- /wp:html -->' );
		$this->assertStringNotContainsString( '<p>', $html );
	}

	public function test_seller_profile_pages_at_24_with_the_real_total(): void {
		$seller = $this->seed( 26, Advertiser_Manager::get_instance()->get_or_create( (int) self::factory()->user->create( array( 'role' => 'subscriber' ) ) ) );

		$context = Classified_Shortcodes::get_seller_profile_context( $seller );
		$this->assertCount( 24, $context['classifieds'] );
		$this->assertSame( 26, $context['total'], 'The header must count every active listing, not just this page.' );

		$_GET['listings_page'] = '2';
		$context               = Classified_Shortcodes::get_seller_profile_context( $seller );
		$this->assertCount( 2, $context['classifieds'] );

		$html = \WBAM_Pro\Core\Template_Loader::get_template( 'seller-profile-content', $context );
		$this->assertStringContainsString( '25-26 of 26', $html );
		$this->assertStringContainsString( '26 classifieds', $html );
	}

	public function test_older_seller_shortcode_renders_the_same_page(): void {
		$seller = $this->seed( 1, Advertiser_Manager::get_instance()->get_or_create( (int) self::factory()->user->create( array( 'role' => 'subscriber' ) ) ) );
		$html   = ( new \WBAM_Pro\Modules\Advertisers\Advertiser_Shortcodes() )->render_seller_profile( array( 'id' => $seller->id ) );
		$this->assertStringContainsString( 'wbam-seller-profile-page', $html, 'One seller template for both shortcodes.' );
	}

	public function test_the_seller_viewing_their_listing_adds_no_view(): void {
		$user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$seller     = Advertiser_Manager::get_instance()->get_or_create( $user );
		$classified = Classified_Manager::get_instance()->create(
			array(
				'title'         => 'Own listing',
				'description'   => 'Owner view test.',
				'advertiser_id' => $seller->id,
				'status'        => 'active',
			)
		);
		$views = (int) $classified->views_count;

		wp_set_current_user( $user );
		$html = \WBAM_Pro\Core\Template_Loader::get_template( 'classifieds/single', array( 'classified' => $classified ) );

		$this->assertSame( $views, (int) Classified_Manager::get_instance()->get( $classified->id )->views_count, 'An owner visit is not a buyer view.' );
		$this->assertStringContainsString( 'wbam-owner-line', $html );
		$this->assertStringContainsString( \WBAM_Pro\Core\Status_Labels::get_label( 'classified', 'active' ), $html );
		$this->assertStringNotContainsString( 'wbam-meta-favorite', $html, 'No favourite button on your own listing.' );
	}

	public function test_search_form_submits_to_the_classifieds_page_by_default(): void {
		self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '[wbam_browse_classifieds]',
			)
		);
		$this->assertNotSame( '', wbam_get_classifieds_url(), 'Fixture: a classifieds page.' );
		$html = do_shortcode( '[wbam_classified_search]' );
		$this->assertStringContainsString( 'action="' . esc_url( wbam_get_classifieds_url() ) . '"', $html );
		$this->assertStringNotContainsString( 'action=""', $html );
	}
}
