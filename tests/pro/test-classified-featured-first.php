<?php
/**
 * The Featured upgrade promises priority placement (card 10579111511): the
 * browse page's default sort (newest) and search put live Featured listings
 * first, the rest newest first as before; a Featured whose days ran out is
 * not placed first. The edit form names its steps Package and Upgrades, as
 * the new form does.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Settings_Helper;
use WBAM_Pro\Modules\Classifieds\Classified_Manager;

/**
 * @group pro
 */
class Test_Classified_Featured_First extends Pro_Test_Case {

	private function listing( string $title, string $type, string $created, ?string $featured_until = null ): int {
		global $wpdb;
		$post = (int) self::factory()->post->create( array( 'post_type' => Classified_Manager::POST_TYPE, 'post_title' => $title, 'post_status' => 'publish' ) );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'wbam_classifieds',
			array(
				'post_id'             => $post,
				'advertiser_id'       => 1,
				'status'              => 'active',
				'listing_type'        => $type,
				'featured_expires_at' => $featured_until,
				'created_at'          => $created,
				'expires_at'          => gmdate( 'Y-m-d H:i:s', time() + WEEK_IN_SECONDS ),
			)
		);
		return (int) $wpdb->insert_id;
	}

	public function test_live_featured_listings_come_first_in_the_default_sort_and_search(): void {
		global $wpdb;
		$enabled                = Settings_Helper::get( 'enabled_modules', array() );
		$enabled['classifieds'] = true;
		Settings_Helper::update( 'enabled_modules', $enabled );
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_classifieds" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$old_featured = $this->listing( 'Lamp featured', 'featured', gmdate( 'Y-m-d H:i:s', time() - 3 * DAY_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) );
		$ran_out      = $this->listing( 'Lamp ran out', 'featured', gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) );
		$newest       = $this->listing( 'Lamp newest', 'standard', gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) );

		$manager = Classified_Manager::get_instance();
		$ids     = static fn( array $r ) => array_map( static fn( $c ) => (int) $c->id, $r['items'] );

		$this->assertSame( array( $old_featured, $newest, $ran_out ), $ids( $manager->get_active( array( 'orderby' => 'date' ) ) ) );
		$this->assertSame( array( $old_featured, $newest, $ran_out ), $ids( $manager->get_active( array( 'orderby' => 'date', 'search' => 'Lamp' ) ) ), 'Search too.' );
		// Without featured_first (owner and seller lists) newest stays first.
		$this->assertSame( array( $newest, $ran_out, $old_featured ), $ids( $manager->get_classifieds( array( 'status' => 'active', 'orderby' => 'date' ) ) ) );
	}

	public function test_edit_form_names_its_steps_package_and_upgrades(): void {
		$form = (string) file_get_contents( WBAM_PRO_PATH . 'templates/portal/classified-form.php' );
		$this->assertStringNotContainsString( "esc_html__( 'Length'", $form );
		$this->assertStringNotContainsString( "'Promotions'", $form );
	}

	public function test_card_without_photo_upgrade_length_and_sent_notice_read_plainly(): void {
		$card = (string) file_get_contents( WBAM_PRO_PATH . 'templates/classifieds/content.php' );
		$this->assertStringContainsString( "'No photo'", $card, 'A listing with no photo shows a labelled placeholder, not a blank box.' );
		$css = (string) file_get_contents( WBAM_PRO_PATH . 'assets/css/classified.css' );
		$this->assertMatchesRegularExpression( '/\.wbam-card-image \.wbam-no-image \{[^}]*background: var\(--wbam-surface-alt\);/s', $css, 'Token-driven, so dark mode follows.' );

		$cards = (string) file_get_contents( WBAM_PRO_PATH . 'templates/portal/partials/classified-upgrades.php' );
		$this->assertStringContainsString( 'then listed as normal until it ends', $cards, 'The upgrade card says what happens after its days.' );

		$handler = (string) file_get_contents( WBAM_PRO_PATH . 'includes/Modules/Classifieds/Shortcodes/class-ajax-handler.php' );
		$this->assertStringContainsString( '"%s" sent. Waiting for the site owner to review it.', $handler );
		$this->assertStringContainsString( "'\"%s\" is live.'", $handler );
	}
}
