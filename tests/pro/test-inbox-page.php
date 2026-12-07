<?php
/**
 * Inbox page (card 10578491753): the newest unread conversation is
 * highlighted and offered ("Start with <name>") but never opened, so it stays
 * unread; All / Unread pills with counts, search by name or listing, the
 * listing filter the Classifieds "See inquiries" link sets, 20 at a time,
 * and an open conversation names its listing and price.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Advertisers\Advertiser_Shortcodes;
use WBAM_Pro\Modules\Messaging\Message_Manager;

class Test_Inbox_Page extends Pro_Test_Case {

	private int $user;
	private object $advertiser;

	/** @var mixed */
	private $messaging_was;

	/** @var int[] Threads this test made: custom-table rows can outlive the rollback. */
	private array $threads = array();

	public function set_up(): void {
		parent::set_up();
		$this->messaging_was = \WBAM_Pro\Core\Settings_Helper::get( 'enable_messaging', null );
		\WBAM_Pro\Core\Settings_Helper::update( 'enable_messaging', true );
		if ( ! \WBAM_Pro\Core\Settings_Helper::is_module_enabled( 'messaging' ) ) {
			$this->markTestSkipped( 'Messaging module not enabled.' );
		}

		$this->user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $this->user );
		wp_set_current_user( $this->user );

		// A brand-new user owns no conversation. Rows a DDL-committed earlier
		// test left on this reused user id would skew every count here.
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}wbam_message_threads WHERE participant_a = %d OR participant_b = %d", $this->user, $this->user ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	}

	public function tear_down(): void {
		global $wpdb;
		foreach ( $this->threads as $thread ) {
			$wpdb->delete( $wpdb->prefix . 'wbam_messages', array( 'thread_id' => $thread ) );
			$wpdb->delete( $wpdb->prefix . 'wbam_message_threads', array( 'id' => $thread ) );
		}
		unset( $_GET['inbox_filter'], $_GET['inbox_q'], $_GET['inbox_listing'], $_GET['inbox_page'], $_GET['thread'] );
		\WBAM_Pro\Core\Settings_Helper::update( 'enable_messaging', $this->messaging_was );
		parent::tear_down();
	}

	private function render(): string {
		$shortcodes = new Advertiser_Shortcodes();
		$render     = new \ReflectionMethod( $shortcodes, 'render_tab_inbox' );
		ob_start();
		$render->invoke( $shortcodes, $this->advertiser );
		return (string) ob_get_clean();
	}

	private function listing( string $title, float $price ): int {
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
				'status'        => 'active',
				'price'         => $price,
			)
		);
		return (int) $wpdb->insert_id;
	}

	/** A guest thread with one message; returns the thread id. */
	private function guest_thread( string $name, string $when, bool $unread, int $listing = 0 ): int {
		global $wpdb;
		$wpdb->insert(
			$wpdb->prefix . 'wbam_message_threads',
			array(
				'participant_a'   => 0,
				'participant_b'   => $this->user,
				'classified_id'   => $listing,
				'guest_name'      => $name,
				'guest_email'     => sanitize_title( $name ) . '-' . wp_generate_password( 6, false ) . '@example.test',
				'status'          => 'active',
				'last_message_at' => $when,
			)
		);
		$thread          = (int) $wpdb->insert_id;
		$this->threads[] = $thread;
		$wpdb->insert(
			$wpdb->prefix . 'wbam_messages',
			array(
				'thread_id'  => $thread,
				'sender_id'   => 0,
				'sender_type' => 'guest',
				'content'     => "Hello from {$name}",
				'is_read'     => $unread ? 0 : 1,
				'created_at'  => $when,
			)
		);
		return $thread;
	}

	private function unread( int $thread ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}wbam_messages WHERE thread_id = %d AND is_read = 0", $thread ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function test_the_newest_unread_conversation_is_highlighted_offered_and_stays_unread(): void {
		$sofa  = $this->listing( 'Leather Sofa', 1200 );
		$old   = $this->guest_thread( 'Old Unread', '2026-01-01 10:00:00', true, $sofa );
		$new   = $this->guest_thread( 'New Unread', '2026-06-01 10:00:00', true, $sofa );
		$read  = $this->guest_thread( 'Newest Read', '2026-07-01 10:00:00', false, $sofa );

		$html = $this->render();
		$this->assertMatchesRegularExpression( '#class="wbam-thread-item has-unread is-next" data-thread-id="' . $new . '"#', $html, 'The newest unread leads and is highlighted.' );
		$this->assertSame( 1, substr_count( $html, 'is-next' ) );
		$this->assertStringContainsString( 'Start with New Unread', $html );
		$this->assertStringContainsString( 'thread=' . $new, $html );
		$this->assertStringNotContainsString( 'wbam-messages-layout--thread', $html, 'Nothing opens by itself.' );
		$this->assertSame( 1, $this->unread( $new ), 'Loading the tab does not mark it read.' );
		$this->assertSame( 1, $this->unread( $old ) );
		$this->assertStringContainsString( 'unread message', $html, 'Unread is said in words, not colour only.' );
		$this->assertMatchesRegularExpression( '#Unread\s*<span class="count">2</span>#', $html );
		$this->assertMatchesRegularExpression( '#All\s*<span class="count">3</span>#', $html );
		unset( $read );
	}

	public function test_opening_a_conversation_marks_it_read_and_names_the_listing_and_price(): void {
		$sofa   = $this->listing( 'Leather Sofa', 1200 );
		$thread = $this->guest_thread( 'Pat Guest', '2026-06-01 10:00:00', true, $sofa );

		$_GET['thread'] = (string) $thread;
		$html           = $this->render();
		$this->assertSame( 0, $this->unread( $thread ) );
		$this->assertStringContainsString( 'wbam-messages-layout--thread', $html );
		$this->assertMatchesRegularExpression( '#about <a [^>]+>Leather Sofa</a> · [^<]*1,200#', $html );
		$this->assertStringContainsString( 'guest, replies go by email', $html );
		$this->assertStringContainsString( '>Guest<', $html );
		$this->assertStringContainsString( '>Back<', str_replace( array( "\t", "\n" ), '', $html ) );
		$this->assertDoesNotMatchRegularExpression( '#data-thread-id="' . $thread . '"[^>]*>.*?wbam-unread-badge#s', explode( '</li>', $html )[0], 'The open one counts as read in the list.' );
	}

	public function test_filters_search_and_listing_from_the_classifieds_link(): void {
		$sofa = $this->listing( 'Leather Sofa', 1200 );
		$lamp = $this->listing( 'Brass Lamp', 40 );
		$this->guest_thread( 'Alice Buyer', '2026-06-01 10:00:00', true, $sofa );
		$this->guest_thread( 'Bob Buyer', '2026-06-02 10:00:00', false, $lamp );

		$_GET['inbox_filter'] = 'unread';
		$this->assertStringContainsString( 'Alice Buyer', $this->render() );
		$this->assertStringNotContainsString( 'Bob Buyer', $this->render() );

		unset( $_GET['inbox_filter'] );
		$_GET['inbox_q'] = 'Bob';
		$this->assertStringNotContainsString( 'Alice Buyer', $this->render(), 'Search by name.' );
		$_GET['inbox_q'] = 'Sofa';
		$html            = $this->render();
		$this->assertStringContainsString( 'Alice Buyer', $html, 'Search by listing.' );
		$this->assertStringNotContainsString( 'Bob Buyer', $html );

		unset( $_GET['inbox_q'] );
		$_GET['inbox_listing'] = (string) $lamp;
		$html                  = $this->render();
		$this->assertStringContainsString( 'Bob Buyer', $html );
		$this->assertStringNotContainsString( 'Alice Buyer', $html );
		$this->assertMatchesRegularExpression( '#<option value="' . $lamp . '"\s+selected#', $html, 'Any listing shows the one the Classifieds link set.' );

		$_GET['inbox_q'] = 'zzzz';
		$html            = $this->render();
		$this->assertStringContainsString( 'No conversations match &quot;zzzz&quot;', $html );
		$this->assertStringContainsString( 'Clear search and filters', $html );
	}

	public function test_conversations_load_twenty_at_a_time(): void {
		for ( $i = 1; $i <= 23; $i++ ) {
			$this->guest_thread( "Buyer {$i}", gmdate( 'Y-m-d H:i:s', strtotime( "2026-01-01 +{$i} hours" ) ), false );
		}
		$html = $this->render();
		$this->assertSame( 20, substr_count( $html, 'class="wbam-thread-item' ) );
		$this->assertStringContainsString( 'Showing 20 of 23', $html );
		$this->assertStringContainsString( 'inbox_page=2', $html );

		$_GET['inbox_page'] = '2';
		$html               = $this->render();
		$this->assertSame( 3, substr_count( $html, 'class="wbam-thread-item' ) );
		$this->assertStringContainsString( 'Showing 23 of 23', $html );
		$this->assertStringNotContainsString( 'data-wbam-inbox-more', $html );
	}
}
