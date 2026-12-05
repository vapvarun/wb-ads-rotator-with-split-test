<?php
/**
 * Member dashboard rework, Lane B (card 10578491753): Balance history pages
 * 20 at a time with a COUNT total, Share of Voice is an Analytics section
 * that the old ?tab=share-of-voice link opens, the menu order, Link
 * Partnerships puts the member's inquiries first, and Membership offers no
 * "Upgrade plan" when there is nothing else to pick.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Advertisers\Advertiser_Shortcodes;
use WBAM_Pro\Modules\Advertisers\Dashboard_Tabs;
use WBAM_Pro\Modules\Memberships\Membership_Manager;

class Test_Member_Dashboard_Lane_B extends Pro_Test_Case {

	private int $user;
	private object $advertiser;

	/** @var mixed */
	private $analytics_was;

	public function set_up(): void {
		parent::set_up();

		$this->user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $this->user );
		Advertiser_Manager::get_instance()->update_status( (int) $this->advertiser->id, 'active' );
		$this->advertiser = Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id );
		wp_set_current_user( $this->user );

		// The Analytics tab (and its Share of Voice section) shows only with analytics on.
		$this->analytics_was = \WBAM_Pro\Core\Settings_Helper::get( 'enable_analytics', null );
		\WBAM_Pro\Core\Settings_Helper::update( 'enable_analytics', true );
	}

	public function tear_down(): void {
		unset( $_GET['tab'], $_GET['balance_page'], $_GET['fav_page'], $_GET['follow_page'], $_GET['paged'], $_GET['listing_status'], $_GET['listing_q'] );
		remove_all_filters( 'wbam_pro_show_share_of_voice_tab' );
		\WBAM_Pro\Core\Settings_Helper::update( 'advertiser_hide_share_of_voice', false );
		\WBAM_Pro\Core\Settings_Helper::update( 'enable_analytics', $this->analytics_was );
		parent::tear_down();
	}

	private function render_tab( string $method ): string {
		$shortcodes = new Advertiser_Shortcodes();
		$render     = new \ReflectionMethod( $shortcodes, $method );
		ob_start();
		$render->invoke( $shortcodes, $this->advertiser );
		return (string) ob_get_clean();
	}

	public function test_balance_history_pages_twenty_at_a_time_with_a_count_total(): void {
		for ( $i = 1; $i <= 43; $i++ ) {
			Credits_Bridge::topup( $this->advertiser->id, 1, "Row {$i}" );
		}

		$this->assertSame( 43, Credits_Bridge::count_ledger( $this->advertiser->id ) );
		$this->assertCount( 3, Credits_Bridge::get_ledger( $this->advertiser->id, 20, 40 ) );

		$_GET['balance_page'] = '3';
		$html                 = $this->render_tab( 'render_tab_wallet' );
		$this->assertSame( 3, substr_count( $html, 'class="wbam-history__row"' ), 'The last page holds the last 3 rows.' );
		$this->assertStringContainsString( '41-43 of 43', $html );
		$this->assertStringContainsString( 'balance_page=2', $html, 'Previous links back.' );

		$_GET['balance_page'] = '99';
		$this->assertStringContainsString( '41-43 of 43', $this->render_tab( 'render_tab_wallet' ), 'A page past the end shows the last page.' );

		$_GET['balance_page'] = '1';
		$html                 = $this->render_tab( 'render_tab_wallet' );
		$this->assertSame( 20, substr_count( $html, 'class="wbam-history__row"' ) );
		$this->assertStringContainsString( 'Funds added: Row 43', $html, 'Newest first, one sentence per row.' );
	}

	public function test_old_share_of_voice_link_opens_analytics_with_the_plain_section(): void {
		$_GET['tab'] = 'share-of-voice';
		$html        = ( new Advertiser_Shortcodes() )->render_dashboard( array() );

		$this->assertMatchesRegularExpression( '#<h2>\s*Analytics\s*</h2>#', $html );
		$this->assertStringContainsString( 'How often your ads were shown', $html );
		$this->assertStringNotContainsString( 'Fairness', $html );
		$this->assertStringNotContainsString( 'Fair Share', $html );
		$this->assertStringNotContainsString( 'tab=share-of-voice', $html, 'No menu item for it any more.' );
	}

	public function test_share_of_voice_follows_the_owner_setting_and_the_filter(): void {
		$this->assertTrue( Dashboard_Tabs::shows_share_of_voice( $this->advertiser ) );

		\WBAM_Pro\Core\Settings_Helper::update( 'advertiser_hide_share_of_voice', true );
		$this->assertFalse( Dashboard_Tabs::shows_share_of_voice( $this->advertiser ) );
		$this->assertStringNotContainsString( 'How often your ads were shown', $this->render_tab( 'render_tab_analytics' ) );

		add_filter( 'wbam_pro_show_share_of_voice_tab', '__return_true' );
		$this->assertTrue( Dashboard_Tabs::shows_share_of_voice( $this->advertiser ), 'The filter has the last word.' );
	}

	public function test_menu_order_is_the_owners(): void {
		$this->assertSame(
			array( 'overview', 'ads', 'analytics', 'links', 'classifieds', 'favorites', 'following', 'inbox', 'wallet', 'membership', 'profile', 'custom' ),
			Dashboard_Tabs::in_menu_order( array( 'overview', 'classifieds', 'favorites', 'following', 'inbox', 'custom', 'ads', 'links', 'wallet', 'membership', 'analytics', 'profile' ) )
		);
	}

	public function test_links_tab_shows_the_form_first_only_to_a_first_timer(): void {
		if ( ! class_exists( '\WBAM\Modules\Links\Partnership_Manager' ) || ! class_exists( '\WBAM\Modules\Links\Partnership_Form' ) ) {
			$this->markTestSkipped( 'Links module not loaded.' );
		}

		$html = $this->render_tab( 'render_tab_links' );
		$this->assertStringNotContainsString( 'wbam-links-new', $html );
		$this->assertMatchesRegularExpression( '#id="wbam-links-form">#', $html, 'Form open at once.' );
		$this->assertLessThan( strpos( $html, 'id="wbam-inquiries"' ), strpos( $html, 'id="wbam-links-form"' ) );

		\WBAM\Modules\Links\Partnership_Manager::get_instance()->create(
			array(
				'name'        => 'Me',
				'email'       => get_userdata( $this->user )->user_email,
				'website_url' => 'https://mine.example',
			)
		);
		$html = $this->render_tab( 'render_tab_links' );
		$this->assertStringContainsString( 'New inquiry', $html );
		$this->assertStringContainsString( 'id="wbam-links-form" hidden', $html );
		$this->assertLessThan( strpos( $html, 'id="wbam-links-form"' ), strpos( $html, 'id="wbam-inquiries"' ), 'Inquiries come first.' );
	}

	public function test_membership_offers_no_upgrade_when_on_the_only_plan(): void {
		$memberships = Membership_Manager::get_instance();
		$plan        = $memberships->save_plan(
			array(
				'name'  => 'Only Plan',
				'price' => 0,
			)
		);
		$this->assertNotWPError( $memberships->subscribe( (int) $this->advertiser->id, (int) $plan ) );

		$html = $this->render_tab( 'render_tab_membership' );
		$this->assertStringNotContainsString( 'Upgrade Plan', $html );
		$this->assertStringContainsString( 'wbam-link-button wbam-cancel-subscription', $html );
		$this->assertStringContainsString( 'Your plan stays active until', $html );

		$memberships->save_plan(
			array(
				'name'  => 'Bigger Plan',
				'price' => 0,
			)
		);
		$this->assertStringContainsString( 'Upgrade Plan', $this->render_tab( 'render_tab_membership' ), 'A second plan brings the block back.' );
	}

	private function listing( string $title, string $status = 'active' ): int {
		global $wpdb;
		$wpdb->insert(
			$wpdb->prefix . 'wbam_classifieds',
			array(
				'post_id'       => self::factory()->post->create(
					array(
						'post_type'   => 'wbam-classified',
						'post_title'  => $title,
						'post_status' => 'publish',
					)
				),
				'advertiser_id' => (int) $this->advertiser->id,
				'status'        => $status,
			)
		);
		return (int) $wpdb->insert_id;
	}

	public function test_inbox_puts_unread_conversations_first(): void {
		global $wpdb;
		$messages = \WBAM_Pro\Modules\Messaging\Message_Manager::get_instance();
		$other    = (int) self::factory()->user->create();
		$third    = (int) self::factory()->user->create();

		$thread = static function ( int $other_user, string $last ) use ( $wpdb ) {
			$wpdb->insert(
				$wpdb->prefix . 'wbam_message_threads',
				array(
					'participant_a'   => $other_user,
					'participant_b'   => 0,
					'status'          => 'active',
					'last_message_at' => $last,
				)
			);
			return (int) $wpdb->insert_id;
		};
		$message = static function ( int $thread_id, int $sender, int $read ) use ( $wpdb ) {
			$wpdb->insert(
				$wpdb->prefix . 'wbam_messages',
				array(
					'thread_id' => $thread_id,
					'sender_id' => $sender,
					'content'   => 'Hello',
					'is_read'   => $read,
				)
			);
		};
		$old_unread = $thread( $other, '2026-01-01 00:00:00' );
		$new_read   = $thread( $third, '2026-06-01 00:00:00' );
		$wpdb->update( $wpdb->prefix . 'wbam_message_threads', array( 'participant_b' => $this->user ), array( 'id' => $old_unread ) );
		$wpdb->update( $wpdb->prefix . 'wbam_message_threads', array( 'participant_b' => $this->user ), array( 'id' => $new_read ) );
		$message( $old_unread, $other, 0 );
		$message( $new_read, $third, 1 );

		$ids = array_map( 'intval', wp_list_pluck( $messages->get_threads( $this->user, 20, 0 ), 'id' ) );
		// Only this test's two conversations: custom-table rows from earlier tests survive the rollback.
		$ids = array_values( array_intersect( $ids, array( $old_unread, $new_read ) ) );
		$this->assertSame( array( $old_unread, $new_read ), $ids, 'The older unread conversation leads the newer read one.' );
	}

	public function test_favorites_page_twenty_at_a_time(): void {
		$ids = array();
		for ( $i = 1; $i <= 23; $i++ ) {
			$ids[] = $this->listing( "Fav {$i}" );
		}
		$ids[] = $this->listing( 'Sold one', 'sold' );
		update_user_meta( $this->user, '_wbam_favorite_classifieds', $ids );

		$html = $this->render_tab( 'render_tab_favorites' );
		$this->assertStringContainsString( '1-20 of 23', $html, 'Only live favourites count.' );

		$_GET['fav_page'] = '2';
		$html             = $this->render_tab( 'render_tab_favorites' );
		$this->assertStringContainsString( '21-23 of 23', $html );
		$this->assertStringNotContainsString( 'Sold one', $html );
		$this->assertStringContainsString( 'Remove from favorites', $html, 'Remove sits in the row\'s More menu.' );
		$this->assertStringContainsString( 'name="fav_q"', $html, 'Search past 20 favourites.' );

		// The standalone shortcode is the same paged list.
		$this->assertStringContainsString( '21-23 of 23', do_shortcode( '[wbam_my_favorites]' ) );
	}

	public function test_share_of_voice_log_downloads_for_this_advertiser_only(): void {
		global $wpdb;
		$this->assertStringContainsString( 'wbam-sov-export', $this->render_tab( 'render_tab_analytics' ) );

		$table = $wpdb->prefix . 'wbam_rotation_stats';
		$mine  = self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_title' => 'Mine' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$other = self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_title' => 'Theirs' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$today = wp_date( 'Y-m-d' );
		$slot  = 'laneb_' . wp_generate_password( 6, false ); // Unique: rows here can outlive a test's rollback.
		$wpdb->insert( $table, array( 'placement' => $slot, 'ad_id' => $mine, 'advertiser_id' => (int) $this->advertiser->id, 'date' => $today, 'impressions' => 5 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$wpdb->insert( $table, array( 'placement' => $slot, 'ad_id' => $other, 'advertiser_id' => (int) $this->advertiser->id + 999, 'date' => $today, 'impressions' => 7 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		wp_cache_flush(); // Rows inserted directly; no stale advertiser-by-user lookup.
		$request = new \WP_REST_Request( 'GET', '/wbam-pro/v1/rotation/export' );
		$request->set_param( 'date_range', '30' );
		$data = rest_do_request( $request )->get_data();
		$csv  = wp_json_encode( $data['csv_data'] ?? array() );
		$this->assertStringContainsString( 'Mine', $csv );
		$this->assertStringNotContainsString( 'Theirs', $csv, 'Another advertiser\'s rows never export.' );

		\WBAM_Pro\Core\Settings_Helper::update( 'advertiser_hide_share_of_voice', true );
		$this->assertStringNotContainsString( 'wbam-sov-export', $this->render_tab( 'render_tab_analytics' ), 'Hidden with the section.' );
	}

	public function test_following_pages_twenty_at_a_time(): void {
		$sellers = array();
		for ( $i = 1; $i <= 21; $i++ ) {
			$seller = Advertiser_Manager::get_instance()->get_or_create_member( (int) self::factory()->user->create() );
			global $wpdb;
			$wpdb->insert(
				$wpdb->prefix . 'wbam_classifieds',
				array(
					'post_id'       => self::factory()->post->create( array( 'post_type' => 'wbam-classified' ) ),
					'advertiser_id' => (int) $seller->id,
					'status'        => 'active',
				)
			);
			$sellers[] = (int) $seller->id;
		}
		update_user_meta( $this->user, '_wbam_following_sellers', $sellers );

		$html = $this->render_tab( 'render_tab_following' );
		$this->assertSame( 20, substr_count( $html, 'class="wbam-ad-row"' ) );
		$this->assertStringContainsString( '1-20 of 21', $html );

		$_GET['follow_page'] = '2';
		$this->assertSame( 1, substr_count( $this->render_tab( 'render_tab_following' ), 'class="wbam-ad-row"' ) );

		// The standalone shortcode is the same paged list.
		$_GET['follow_page'] = '1';
		$this->assertStringContainsString( '1-20 of 21', do_shortcode( '[wbam_my_following]' ) );
	}

	public function test_classifieds_tab_has_status_pills_pages_of_twenty_and_search_past_twenty(): void {
		for ( $i = 1; $i <= 20; $i++ ) {
			$this->listing( "Bike {$i}" );
		}
		$html = $this->render_tab( 'render_tab_classifieds' );
		$this->assertStringContainsString( 'wbam-filter-tabs', $html );
		$this->assertStringNotContainsString( 'name="listing_q"', $html, 'No search at 20 listings.' );

		$this->listing( 'Lamp', 'sold' );
		$this->listing( 'Chair' );
		$html = $this->render_tab( 'render_tab_classifieds' );
		$this->assertStringContainsString( 'name="listing_q"', $html, 'Search once there are more than 20.' );
		$this->assertStringContainsString( '1-20 of 22', $html );
		$this->assertStringContainsString( 'listing_status=sold', $html, 'A pill per status in use.' );

		$_GET['listing_status'] = 'sold';
		$html                   = $this->render_tab( 'render_tab_classifieds' );
		$this->assertSame( 1, substr_count( $html, 'class="wbam-ad-row wbam-ad-row--' ) );

		unset( $_GET['listing_status'] );
		$_GET['listing_q'] = 'Chair';
		$html              = $this->render_tab( 'render_tab_classifieds' );
		$this->assertSame( 1, substr_count( $html, 'class="wbam-ad-row wbam-ad-row--' ) );
		$this->assertStringContainsString( 'Chair', $html );
	}
}
