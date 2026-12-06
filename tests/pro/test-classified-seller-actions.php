<?php
/**
 * Seller actions on a classified (QA bounce on card 10578838932): Mark sold
 * and Delete run before output and redirect (Post/Redirect/Get), so a reload
 * or the next link never repeats them; notices name the listing; an edit
 * keeps the published slug; promotions show only while the listing is live;
 * an ended date is never in the future; charges name the listing.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Settings_Helper;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Advertisers\Advertiser_Shortcodes;
use WBAM_Pro\Modules\Classifieds\Classified_Manager;

class Test_Classified_Seller_Actions extends Pro_Test_Case {

	private int $user;
	private object $advertiser;

	public function set_up(): void {
		parent::set_up();
		$enabled                = Settings_Helper::get( 'enabled_modules', array() );
		$enabled['classifieds'] = true;
		Settings_Helper::update( 'enabled_modules', $enabled );
		// create() derives the status from require_approval: start live.
		$settings                     = get_option( 'wbam_pro_classifieds_settings', array() );
		$settings['require_approval'] = false;
		update_option( 'wbam_pro_classifieds_settings', $settings );

		$this->user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $this->user );
		wp_set_current_user( $this->user );
	}

	public function tear_down(): void {
		unset( $_GET['tab'], $_GET['action'], $_GET['classified_id'], $_GET['_wpnonce'] );
		delete_transient( 'wbam_pro_flash_' . $this->user );
		parent::tear_down();
	}

	private function listing( string $title, string $status = 'active' ): object {
		$classified = Classified_Manager::get_instance()->create(
			array(
				'title'         => $title,
				'description'   => 'Seller action test.',
				'advertiser_id' => $this->advertiser->id,
				'status'        => $status,
			)
		);
		$this->assertNotWPError( $classified );
		return $classified;
	}

	private function render_list(): string {
		$shortcodes = new Advertiser_Shortcodes();
		$render     = new \ReflectionMethod( $shortcodes, 'render_tab_classifieds' );
		ob_start();
		$render->invoke( $shortcodes, $this->advertiser );
		return (string) ob_get_clean();
	}

	public function test_mark_sold_runs_once_before_output_and_redirects_to_a_clean_url(): void {
		$listing                = $this->listing( 'Kettlebell set' );
		$_SERVER['REQUEST_URI'] = '/dashboard/?tab=classifieds&action=sold&classified_id=' . $listing->id . '&_wpnonce=x';
		$_GET                   = array(
			'tab'           => 'classifieds',
			'action'        => 'sold',
			'classified_id' => (string) $listing->id,
			'_wpnonce'      => wp_create_nonce( 'mark_sold_' . $listing->id ),
		);

		// Rendering the list with the action still in the URL changes nothing:
		// this is what made a reload, or Relist's reload, mark it sold again.
		$this->render_list();
		$this->assertSame( 'active', Classified_Manager::get_instance()->get( $listing->id )->status, 'The list never runs an action while it renders.' );

		$redirect = ( new Advertiser_Shortcodes() )->run_classified_action();
		$this->assertSame( 'sold', Classified_Manager::get_instance()->get( $listing->id )->status );
		$this->assertStringNotContainsString( 'action=', $redirect, 'Redirect drops the action.' );
		$this->assertStringNotContainsString( 'classified_id=', $redirect );
		$this->assertStringNotContainsString( '_wpnonce=', $redirect );
		$this->assertStringContainsString( 'tab=classifieds', $redirect );

		$flash = wbam_pro_take_flash();
		$this->assertSame( '"Kettlebell set" is marked sold.', $flash['text'], 'The notice names the listing.' );
		$this->assertNull( wbam_pro_take_flash(), 'Shown once.' );
	}

	public function test_a_bad_nonce_or_someone_elses_listing_changes_nothing(): void {
		$listing = $this->listing( 'Lamp' );
		$_GET    = array(
			'action'        => 'delete',
			'classified_id' => (string) $listing->id,
			'_wpnonce'      => 'nope',
		);
		( new Advertiser_Shortcodes() )->run_classified_action();
		$this->assertNotNull( Classified_Manager::get_instance()->get( $listing->id ), 'Bad nonce: not deleted.' );

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		Advertiser_Manager::get_instance()->get_or_create( get_current_user_id() );
		$_GET['_wpnonce'] = wp_create_nonce( 'delete_classified_' . $listing->id );
		( new Advertiser_Shortcodes() )->run_classified_action();
		$this->assertNotNull( Classified_Manager::get_instance()->get( $listing->id ), 'Not the owner: not deleted.' );
	}

	public function test_an_edit_that_goes_back_to_review_keeps_the_published_slug(): void {
		$listing = $this->listing( 'Original title' );
		wp_update_post(
			array(
				'ID'          => $listing->post_id,
				'post_status' => 'publish',
				'post_name'   => 'original-title',
			)
		);
		$settings                     = get_option( 'wbam_pro_classifieds_settings', array() );
		$settings['require_approval'] = true;
		update_option( 'wbam_pro_classifieds_settings', $settings );

		Classified_Manager::get_instance()->update_by_seller( $listing->id, array( 'title' => 'Renamed title' ) );
		clean_post_cache( $listing->post_id );
		// Owner decision (card 10579111511): a live listing stays live while its edit is reviewed.
		$this->assertSame( 'publish', get_post_status( $listing->post_id ) );
		$this->assertSame( 'original-title', get_post_field( 'post_name', $listing->post_id ), 'While the edit waits, the address is kept.' );

		Classified_Manager::get_instance()->approve( $listing->id );
		clean_post_cache( $listing->post_id );
		$this->assertSame( 'original-title', get_post_field( 'post_name', $listing->post_id ), 'Approval does not build a new address from the new title.' );
	}

	public function test_promotions_show_only_while_live_and_ended_dates_are_never_ahead(): void {
		global $wpdb;
		$sold = $this->listing( 'Old sofa' );
		$wpdb->update(
			$wpdb->prefix . 'wbam_classifieds',
			array(
				'status'       => 'sold',
				'listing_type' => 'featured',
			),
			array( 'id' => $sold->id )
		);
		$ended = $this->listing( 'Taken down early' );
		$wpdb->update(
			$wpdb->prefix . 'wbam_classifieds',
			array(
				'status'     => 'expired',
				'expires_at' => gmdate( 'Y-m-d H:i:s', strtotime( '+60 days' ) ),
				'updated_at' => gmdate( 'Y-m-d H:i:s', strtotime( '-1 day' ) ),
			),
			array( 'id' => $ended->id )
		);

		$html = $this->render_list();
		$rows = explode( '<li class="wbam-ad-row', $html );
		$row  = static function ( string $title ) use ( $rows ): string {
			foreach ( $rows as $r ) {
				if ( false !== strpos( $r, $title ) ) {
					return $r;
				}
			}
			return '';
		};

		$this->assertStringNotContainsString( '>Featured<', $row( 'Old sofa' ), 'A sold listing is not featured any more.' );
		$this->assertStringContainsString( 'Ended ' . wbam_format_datetime( gmdate( 'Y-m-d H:i:s', strtotime( '-1 day' ) ), 'M j' ), $row( 'Taken down early' ), 'The day it ended, not its future end date.' );
	}
}
