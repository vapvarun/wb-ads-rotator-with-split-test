<?php
/**
 * Seller and buyer classified journeys (QA matrix 2026-12, cards
 * 10578838932 and 10578838978): price sort puts "Contact for price" last,
 * the single listing never repeats its city, a guest cannot report the
 * same listing twice, a listing's inquiry count is its conversations, and
 * a conversation opened on the page is already read in the menu badge.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Settings_Helper;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Classifieds\Classified_Manager;
use WBAM_Pro\Modules\Classifieds\Report;
use WBAM_Pro\Modules\Messaging\Message_Manager;

class Test_Classifieds_Buyer_Seller_Journeys extends Pro_Test_Case {

	/** @var int[] Thread rows this test made: custom-table rows can outlive the rollback. */
	private array $threads = array();

	public function set_up(): void {
		parent::set_up();
		$enabled                = Settings_Helper::get( 'enabled_modules', array() );
		$enabled['classifieds'] = true;
		Settings_Helper::update( 'enabled_modules', $enabled );
		$classifieds                     = get_option( 'wbam_pro_classifieds_settings', array() );
		$classifieds['require_approval'] = false;
		update_option( 'wbam_pro_classifieds_settings', $classifieds );
	}

	public function tear_down(): void {
		global $wpdb;
		foreach ( $this->threads as $thread ) {
			$wpdb->delete( $wpdb->prefix . 'wbam_messages', array( 'thread_id' => $thread ) );
			$wpdb->delete( $wpdb->prefix . 'wbam_message_threads', array( 'id' => $thread ) );
		}
		unset( $_GET['tab'], $_GET['thread'] );
		parent::tear_down();
	}

	private function seller(): object {
		return Advertiser_Manager::get_instance()->get_or_create( (int) self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
	}

	private function listing( object $seller, array $data = array() ): object {
		$classified = Classified_Manager::get_instance()->create(
			array_merge(
				array(
					'title'         => 'Journey listing ' . wp_generate_password( 6, false ),
					'description'   => 'Journey test.',
					'advertiser_id' => $seller->id,
					'status'        => 'active',
				),
				$data
			)
		);
		$this->assertNotWPError( $classified );
		return $classified;
	}

	private function guest_thread( int $seller_user, int $listing, bool $unread ): int {
		global $wpdb;
		$wpdb->insert(
			$wpdb->prefix . 'wbam_message_threads',
			array(
				'participant_a'   => 0,
				'participant_b'   => $seller_user,
				'classified_id'   => $listing,
				'guest_name'      => 'Pat Guest',
				'guest_email'     => 'pat-' . wp_generate_password( 6, false ) . '@example.test',
				'status'          => 'active',
				'last_message_at' => '2026-06-01 10:00:00',
			)
		);
		$thread          = (int) $wpdb->insert_id;
		$this->threads[] = $thread;
		foreach ( array( 1, 2, 3 ) as $n ) {
			$wpdb->insert(
				$wpdb->prefix . 'wbam_messages',
				array(
					'thread_id'   => $thread,
					'sender_id'   => 0,
					'sender_type' => 'guest',
					'content'     => "Message {$n}",
					'is_read'     => $unread ? 0 : 1,
					'created_at'  => '2026-06-01 10:00:00',
				)
			);
		}
		return $thread;
	}

	public function test_price_low_to_high_puts_contact_for_price_last(): void {
		$seller  = $this->seller();
		$contact = $this->listing( $seller, array( 'price_type' => 'contact' ) );
		$cheap   = $this->listing(
			$seller,
			array(
				'price'      => 50,
				'price_type' => 'fixed',
			)
		);
		$dear    = $this->listing(
			$seller,
			array(
				'price'      => 900,
				'price_type' => 'fixed',
			)
		);

		foreach ( array(
			'price_low'  => array( $cheap->id, $dear->id, $contact->id ),
			'price_high' => array( $dear->id, $cheap->id, $contact->id ),
		) as $orderby => $expected ) {
			$result = Classified_Manager::get_instance()->get_classifieds(
				array(
					'advertiser_id' => $seller->id,
					'status'        => 'active',
					'orderby'       => $orderby,
				)
			);
			$items  = $result['items'] ?? $result;
			$this->assertSame( array_map( 'intval', $expected ), array_map( 'intval', wp_list_pluck( $items, 'id' ) ), "{$orderby}: no-price listings sort last." );
		}
	}

	public function test_single_location_never_repeats_the_area(): void {
		$area = wp_insert_term( 'Austin', 'wbam-classified-loc' );
		$this->assertNotWPError( $area );

		$listing = $this->listing( $this->seller(), array( 'location_text' => 'Austin, TX' ) );
		wp_set_object_terms( (int) $listing->post_id, array( (int) $area['term_id'] ), 'wbam-classified-loc' );
		$this->assertSame( 'Austin, TX', $listing->get_display_location(), 'The address already names Austin.' );

		$listing->location_text = '5th Street';
		$this->assertSame( '5th Street, Austin', $listing->get_display_location() );

		$listing->location_text = '';
		$this->assertSame( 'Austin', $listing->get_display_location() );
	}

	public function test_a_guest_email_reports_a_listing_once(): void {
		$listing = $this->listing( $this->seller() );

		$this->assertFalse( Report::has_user_reported( $listing->id, 0, 'guest@example.test' ) );

		$report                   = new Report();
		$report->classified_id    = $listing->id;
		$report->reporter_user_id = 0;
		$report->reporter_name    = 'Guest';
		$report->reporter_email   = 'guest@example.test';
		$report->reason           = 'spam';
		$this->assertNotEmpty( $report->save() );

		$this->assertTrue( Report::has_user_reported( $listing->id, 0, 'guest@example.test' ), 'The same guest email cannot report it again.' );
		$this->assertFalse( Report::has_user_reported( $listing->id, 0, 'other@example.test' ) );
		$this->assertFalse( Report::has_user_reported( $listing->id, 0, '' ), 'No email, nothing to match.' );
	}

	public function test_inquiry_count_is_the_listing_conversations(): void {
		if ( ! Settings_Helper::is_module_enabled( 'messaging' ) ) {
			$this->markTestSkipped( 'Messaging module not enabled.' );
		}
		$seller  = $this->seller();
		$listing = $this->listing( $seller );
		$this->guest_thread( (int) $seller->user_id, (int) $listing->id, false );

		$counts = Message_Manager::get_instance()->count_threads_by_listing( (int) $seller->user_id, array( (int) $listing->id ) );
		$this->assertSame( array( (int) $listing->id => 1 ), $counts, 'Three messages in one conversation count once, as the Inbox lists it.' );
		$this->assertSame( array(), Message_Manager::get_instance()->count_threads_by_listing( (int) $seller->user_id, array() ) );
	}

	public function test_the_conversation_opened_on_the_page_is_not_in_the_menu_badge(): void {
		Settings_Helper::update( 'enable_messaging', true );
		if ( ! Settings_Helper::is_module_enabled( 'messaging' ) ) {
			$this->markTestSkipped( 'Messaging module not enabled.' );
		}
		$seller  = $this->seller();
		$listing = $this->listing( $seller );
		$thread  = $this->guest_thread( (int) $seller->user_id, (int) $listing->id, true );
		wp_set_current_user( (int) $seller->user_id );

		$_GET['tab']    = 'inbox';
		$_GET['thread'] = (string) $thread;
		$html           = do_shortcode( '[wbam_advertiser_dashboard]' );

		$this->assertStringContainsString( 'wbam-messages-layout--thread', $html, 'The conversation opens.' );
		$nav = (string) strstr( $html, 'wbam-portal-nav' );
		$nav = substr( $nav, 0, (int) strpos( $nav, '</nav>' ) );
		$this->assertStringNotContainsString( 'wbam-unread-badge', $nav, 'The open conversation is read before the menu counts unread.' );
	}

	public function test_favorites_and_following_open_by_url_before_first_use(): void {
		$member = $this->seller();
		wp_set_current_user( (int) $member->user_id );
		foreach ( array( 'favorites', 'following' ) as $tab ) {
			$_GET['tab'] = $tab;
			$html        = do_shortcode( '[wbam_advertiser_dashboard]' );
			$this->assertStringNotContainsString( 'not available to your account', $html, $tab . ': its own empty state, not "not available".' );
			$this->assertStringContainsString( 'wbam-empty-state', $html, $tab );
		}

		$_GET['tab'] = 'not-a-tab';
		$this->assertStringContainsString( 'not available to your account', do_shortcode( '[wbam_advertiser_dashboard]' ), 'Unknown tabs are still refused.' );

		$enabled                = Settings_Helper::get( 'enabled_modules', array() );
		$enabled['classifieds'] = false;
		Settings_Helper::update( 'enabled_modules', $enabled );
		$_GET['tab'] = 'favorites';
		$this->assertStringContainsString( 'not available to your account', do_shortcode( '[wbam_advertiser_dashboard]' ), 'Classifieds off: no favorites.' );

		$enabled['classifieds'] = true;
		Settings_Helper::update( 'enabled_modules', $enabled );
		wp_set_current_user( 0 );
		$this->assertStringNotContainsString( 'No favorites yet', do_shortcode( '[wbam_advertiser_dashboard]' ), 'A guest gets the log-in screen.' );
	}

	public function test_favorites_all_gone_shows_the_empty_state(): void {
		$member = $this->seller();
		wp_set_current_user( (int) $member->user_id );
		update_user_meta( (int) $member->user_id, '_wbam_favorite_classifieds', array( 99999991, 99999992 ) );
		$_GET['tab'] = 'favorites';
		$html        = do_shortcode( '[wbam_advertiser_dashboard]' );
		$this->assertStringContainsString( 'No favorites to show', $html, 'Every saved favourite gone: the empty state.' );
		$this->assertStringNotContainsString( 'may no longer be available', $html );
	}
}
