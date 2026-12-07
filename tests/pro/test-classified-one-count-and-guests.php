<?php
/**
 * QA re-verify on cards 10578838932 / 10578838978: one inquiry count (the
 * conversations the seller sees) on every screen, no dash prefix before a
 * term name in any dropdown or filter, and a guest card instead of a blank
 * or a redirect on the member-only ad shortcodes.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Settings_Helper;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Classifieds\Classified_Manager;
use WBAM_Pro\Modules\Messaging\Message_Manager;

class Test_Classified_One_Count_And_Guests extends Pro_Test_Case {

	/** @var int[] */
	private array $threads = array();

	public function tear_down(): void {
		global $wpdb;
		foreach ( $this->threads as $thread ) {
			$wpdb->delete( $wpdb->prefix . 'wbam_message_threads', array( 'id' => $thread ) );
		}
		parent::tear_down();
	}

	public function test_admin_and_seller_read_one_conversation_count(): void {
		global $wpdb;
		$enabled                = Settings_Helper::get( 'enabled_modules', array() );
		$enabled['classifieds'] = true;
		Settings_Helper::update( 'enabled_modules', $enabled );

		$user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$seller     = Advertiser_Manager::get_instance()->get_or_create( $user );
		$listing    = Classified_Manager::get_instance()->create(
			array(
				'title'         => 'Counted sofa',
				'description'   => 'One count.',
				'advertiser_id' => $seller->id,
			)
		);
		// Twenty messages counted on the row, one conversation in the Inbox.
		$wpdb->update( $wpdb->prefix . 'wbam_classifieds', array( 'inquiries_count' => 20 ), array( 'id' => $listing->id ) );
		$wpdb->insert(
			$wpdb->prefix . 'wbam_message_threads',
			array(
				'participant_a' => 0,
				'participant_b' => $user,
				'classified_id' => $listing->id,
				'guest_name'    => 'Pat',
				'guest_email'   => 'pat-' . wp_generate_password( 6, false ) . '@example.test',
				'status'        => 'active',
			)
		);
		$this->threads[] = (int) $wpdb->insert_id;

		$listing = Classified_Manager::get_instance()->get( $listing->id );
		$seller_count = Message_Manager::get_instance()->count_threads_by_listing( $user, array( (int) $listing->id ) );
		$admin_count  = Message_Manager::get_instance()->count_threads_by_listing( 0, array( (int) $listing->id ) );
		$this->assertSame( 1, $seller_count[ (int) $listing->id ] );
		$this->assertSame( $seller_count, $admin_count, 'The admin screens read the same query.' );
		$this->assertSame( 1, $listing->get_conversation_count(), 'Not the message counter (20).' );

		// The admin Classifieds list column.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'edit-post' );
		$table = new \WBAM_Pro\Admin\Classifieds_List_Table();
		$table->prepare_items();
		$this->assertStringContainsString( '>1</a>', $table->column_inquiries( $listing ), 'The admin list shows the conversations.' );
	}

	public function test_no_dropdown_or_filter_prefixes_a_term_with_a_dash(): void {
		$this->assertSame( "\u{00A0}\u{00A0}\u{00A0}\u{00A0}\u{00A0}\u{00A0}Cameras", wbam_pro_term_indent( 2 ) . 'Cameras' );
		$this->assertSame( '', wbam_pro_term_indent( 0 ) );

		$bad = array();
		foreach ( array( 'includes', 'templates' ) as $dir ) {
			foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( WBAM_PRO_PATH . $dir ) ) as $file ) {
				if ( 'php' !== $file->getExtension() ) {
					continue;
				}
				foreach ( file( $file->getPathname() ) as $n => $line ) {
					if ( preg_match( "/str_repeat\\(\\s*['\"](?:—|&mdash;|&#8212;|-)/u", $line ) ) {
						$bad[] = basename( $file->getPathname() ) . ':' . ( $n + 1 );
					}
				}
			}
		}
		$this->assertSame( array(), $bad, "Term lists indent with wbam_pro_term_indent(), never a dash prefix:\n" . implode( "\n", $bad ) );
	}

	public function test_member_only_ad_shortcodes_show_the_guest_card(): void {
		wp_set_current_user( 0 );
		foreach ( array( '[wbam_advertiser_stats]', '[wbam_submit_ad]' ) as $shortcode ) {
			$html = do_shortcode( $shortcode );
			$this->assertStringContainsString( 'wbam-guest-card', $html, "{$shortcode}: a guest sees what the page is for." );
			$this->assertStringContainsString( '>Log in<', $html, $shortcode );
			$this->assertStringNotContainsString( 'Redirecting', $html, $shortcode );
		}
	}

	public function test_a_relisted_or_renewed_listing_emails_the_owner_in_its_own_words(): void {
		$user    = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$seller  = Advertiser_Manager::get_instance()->get_or_create( $user );
		$listing = Classified_Manager::get_instance()->create(
			array(
				'title'         => 'Relist mail sofa',
				'description'   => 'Mail wording.',
				'advertiser_id' => $seller->id,
				'status'        => 'pending',
			)
		);
		$listing->status = 'pending';

		$sent = array();
		$grab = static function ( $short, $atts ) use ( &$sent ) {
			$sent[] = $atts;
			return true;
		};
		add_filter( 'pre_wp_mail', $grab, 10, 2 );
		$mailer = \WBAM_Pro\Modules\Notifications\Email_Notifications::get_instance();
		$mailer->send_classified_resubmitted_admin( $listing, array( 'wbam_reason' => 'relisted' ) );
		$mailer->send_classified_resubmitted_admin( $listing, array( 'wbam_reason' => 'renewed' ) );
		remove_filter( 'pre_wp_mail', $grab, 10 );

		$this->assertCount( 2, $sent );
		$this->assertStringContainsString( 'Relisted', $sent[0]['subject'] );
		$this->assertStringContainsString( 'relisted', $sent[0]['message'] );
		$this->assertStringNotContainsString( 'A new', $sent[0]['message'], 'Not worded as a new submission.' );
		$this->assertStringContainsString( 'Renewed', $sent[1]['subject'] );
	}

	public function test_the_guest_dashboard_speaks_in_sentence_case(): void {
		wp_set_current_user( 0 );
		$html = do_shortcode( '[wbam_advertiser_dashboard]' );
		foreach ( array( 'Why Advertise With Us', 'Real-time Analytics', 'Username or Email', 'Remember Me', 'Member Dashboard', '>Login<', 'Create Account', 'Email Address' ) as $title_case ) {
			$this->assertStringNotContainsString( $title_case, $html );
		}
		$this->assertStringContainsString( 'Log in to your dashboard', $html );
	}
}
