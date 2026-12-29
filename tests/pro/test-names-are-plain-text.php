<?php
/**
 * A name with "&" arrives as typed wherever it is plain text: email subjects,
 * the owner's notice address, balance descriptions and CSV files.
 *
 * @package WBAM\Tests\Pro
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Pro_Admin;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;
use WBAM_Pro\Modules\Classifieds\Classified_Manager;
use WBAM_Pro\Modules\Notifications\Email_Notifications;

/**
 * @group pro
 */
class Test_Names_Are_Plain_Text extends Pro_Test_Case {

	private function classified( string $stored ) {
		$user = self::factory()->user->create();
		$adv  = Advertiser_Manager::get_instance()->get_or_create( $user );
		$new  = Classified_Manager::get_instance()->create(
			array(
				'title'         => 'x',
				'description'   => 'd',
				'advertiser_id' => (int) $adv->id,
				'status'        => 'pending',
			)
		);
		$this->assertNotWPError( $new );
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_title' => $stored ), array( 'ID' => (int) $new->post_id ) );
		clean_post_cache( (int) $new->post_id );
		return Classified_Manager::get_instance()->get( (int) $new->id );
	}

	/** Every Pro email goes through deliver(). */
	public function test_subject_and_site_name_are_plain(): void {
		update_option( 'blogname', 'Bine & Co' );
		update_option( 'wbam_pro_email_settings', array( 'from_name' => 'Bine &amp; Co' ) + (array) get_option( 'wbam_pro_email_settings', array() ) ); // As the installer stores it.
		$seen = null;
		add_filter(
			'pre_wp_mail',
			static function ( $sent, $mail ) use ( &$seen ) {
				$seen = $mail;
				return true;
			},
			10,
			2
		);
		Email_Notifications::deliver( 'a@example.org', 'Your ad "Boat show &amp; open day" is live', '<html>Boat &amp; day</html>' );
		$this->assertSame( '[Bine & Co] Your ad "Boat show & open day" is live', $seen['subject'] );
		$this->assertStringContainsString( 'Boat &amp; day', $seen['message'], 'The HTML body keeps its escaping.' );
		$this->assertStringContainsString( 'From: Bine & Co <', implode( "\n", (array) $seen['headers'] ) );
	}

	public function test_listing_title_is_plain_and_still_escaped_once(): void {
		$listing = $this->classified( 'Oak table &amp; six chairs' );
		$this->assertSame( 'Oak table & six chairs', $listing->get_title() );
		$this->assertSame( 'Oak table &amp; six chairs', esc_html( $listing->get_title() ) );
	}

	/** The rejected listing's name stays one value in the owner's address. */
	public function test_owner_notice_address_keeps_the_whole_name(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$listing = $this->classified( 'Oak &amp; page=evil' );
		$_POST   = array(
			'wbam_classified_reject' => $listing->id,
			'notes'                  => 'no',
		);
		$_REQUEST = $_POST + array( '_wpnonce' => wp_create_nonce( 'wbam_classified_reject_' . $listing->id ) );
		$_GET     = array( 'page' => 'wbam-classifieds' );
		$to       = '';
		add_filter(
			'wp_redirect',
			static function ( $url ) use ( &$to ) {
				$to = $url;
				throw new \Exception( 'stop' );
			}
		);
		$method = new \ReflectionMethod( Pro_Admin::class, 'handle_classified_actions' );
		try {
			$method->invoke( ( new \ReflectionClass( Pro_Admin::class ) )->newInstanceWithoutConstructor() );
		} catch ( \Exception $e ) {
			unset( $e );
		}
		wp_parse_str( (string) wp_parse_url( $to, PHP_URL_QUERY ), $args );
		$this->assertSame( 'wbam-classifieds', $args['page'] ?? '' );
		$this->assertSame( 'Oak & page=evil', $args['wbam_item'] ?? '' );
	}

	public function test_csv_cell_is_plain_and_a_formula_stays_text(): void {
		$this->assertSame( 'Oak table & six', wbam_csv_safe( 'Oak table &amp; six' ) );
		$this->assertSame( "'=1+1", wbam_csv_safe( '=1+1' ) );
	}
}
