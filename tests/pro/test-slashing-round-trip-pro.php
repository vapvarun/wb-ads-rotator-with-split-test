<?php
/**
 * Pro save paths keep backslashes and apostrophes exactly (card 10578423154):
 * the advertiser submission (title + code), a classified's array custom
 * field, and the link CSV importer's uploaded file path.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Settings_Helper;
use WBAM_Pro\Modules\AdSubmissions\Ad_Submission_Manager;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Classifieds\Classified_Manager;
use WBAM_Pro\Modules\Classifieds\Shortcodes\Ajax_Handler;

class Test_Slashing_Round_Trip_Pro extends Pro_Test_Case {

	const CODE  = '<div class=\"x\">\d+</div><!-- C:\Users\ad -->';
	const TITLE = 'O\'Brien C:\Users\ad';

	private int $user;
	private object $advertiser;

	public function set_up(): void {
		parent::set_up();

		$this->user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $this->user );
		Advertiser_Manager::get_instance()->update_status( (int) $this->advertiser->id, 'active' );
		$this->advertiser = Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id );
	}

	public function tear_down(): void {
		$_POST    = array();
		$_REQUEST = array();
		remove_all_filters( 'wp_doing_ajax' );
		remove_all_filters( 'wp_die_ajax_handler' );
		parent::tear_down();
	}

	private function stored( int $ad_id ): array {
		wp_cache_delete( $ad_id, 'post_meta' );
		return (array) get_post_meta( $ad_id, '_wbam_ad_data', true );
	}

	public function test_submission_keeps_title_and_code_across_five_saves(): void {
		global $wpdb;
		\Wbcom\Credits\Credits::topup( 'wbam-pro', $this->user, 100000, 'seed' );
		$wpdb->insert(
			$wpdb->prefix . 'wbam_packages',
			array(
				'name'          => 'Slashing Flat',
				'price'         => 1.00,
				'pricing_model' => 'flat',
				'status'        => 'active',
				'created_at'    => current_time( 'mysql' ),
			)
		);

		$submission = Ad_Submission_Manager::get_instance()->submit_ad(
			$this->advertiser->id,
			array(
				'title'   => self::TITLE,
				'ad_type' => 'code',
				'ad_code' => self::CODE,
			),
			(int) $wpdb->insert_id
		);
		$this->assertNotWPError( $submission );
		$ad_id = (int) $submission->ad_id;

		$this->assertSame( self::TITLE, get_post( $ad_id )->post_title, 'The submitted title keeps its backslash and apostrophe.' );
		$this->assertSame( self::CODE, $this->stored( $ad_id )['code'] ?? null, 'The submitted code is stored unchanged.' );
		$this->assertSame( self::CODE, get_post_meta( $ad_id, '_wbam_ad_code', true ) );

		for ( $i = 0; $i < 5; $i++ ) {
			Ad_Submission_Manager::get_instance()->update_ad_meta(
				$ad_id,
				array(
					'ad_type' => 'code',
					'ad_code' => $this->stored( $ad_id )['code'],
				)
			);
		}
		$this->assertSame( self::CODE, $this->stored( $ad_id )['code'] ?? null, 'Five portal re-saves change nothing.' );
	}

	public function test_classified_array_custom_field_is_unslashed_once(): void {
		$enabled                  = Settings_Helper::get( 'enabled_modules', array() );
		$enabled['classifieds']   = true;
		$enabled['custom_fields'] = true;
		Settings_Helper::update( 'enabled_modules', $enabled );
		$this->assertTrue( Settings_Helper::is_module_enabled( 'custom_fields' ) );
		// An edit stores only the fields the owner defined (Classified_Manager::update_by_seller()).
		$fields = \WBAM_Pro\Modules\CustomFields\Custom_Field_Manager::get_instance();
		$fields->save_field( array( 'field_key' => 'seller', 'field_label' => 'Seller', 'field_type' => 'checkbox' ) );
		$fields->save_field( array( 'field_key' => 'note', 'field_label' => 'Note' ) );

		$term       = wp_insert_term( 'Slash ' . wp_generate_password( 6, false ), Classified_Manager::TAXONOMY_CATEGORY );
		$classified = Classified_Manager::get_instance()->submit(
			$this->advertiser,
			array(
				'title'      => self::TITLE,
				'categories' => array( (int) $term['term_id'] ),
			)
		);
		$this->assertNotWPError( $classified );
		$this->assertSame( self::TITLE, get_post( (int) $classified->post_id )->post_title, 'The classified title keeps its backslash and apostrophe.' );

		wp_set_current_user( $this->user );
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () {
				return static function () {
					throw new \RuntimeException( 'wp_die' );
				};
			}
		);
		// A real request arrives slashed (wp_magic_quotes()).
		$_POST    = wp_slash(
			array(
				'wbam_classified_nonce' => wp_create_nonce( 'wbam_classified' ),
				'classified_id'         => (int) $classified->id,
				'title'                 => self::TITLE,
				'custom_field_seller'   => array( 'O\'Brien' ),
				'custom_field_note'     => 'O\'Brien',
				'contact_name'          => 'O\'Brien',
			)
		);
		$_REQUEST = $_POST;
		$handler  = ( new \ReflectionClass( Ajax_Handler::class ) )->newInstanceWithoutConstructor();
		ob_start();
		try {
			$handler->update_classified();
		} catch ( \RuntimeException $e ) {
			unset( $e );
		}
		$reply = (array) json_decode( (string) ob_get_clean(), true );
		$this->assertTrue( (bool) ( $reply['success'] ?? false ), 'The edit saves: ' . wp_json_encode( $reply ) );

		$fresh = Classified_Manager::get_instance()->get( (int) $classified->id );
		$this->assertSame( array( 'O\'Brien' ), $fresh->get_meta( 'seller' ), 'An array custom field is stored as O\'Brien, not O\\\'Brien.' );
		$this->assertSame( 'O\'Brien', $fresh->get_meta( 'note' ) );
		$this->assertSame( 'O\'Brien', $fresh->contact_name, 'A seller edit saves the contact name.' );
		clean_post_cache( (int) $classified->post_id );
		$this->assertSame( self::TITLE, get_post( (int) $classified->post_id )->post_title, 'The edited title keeps its backslash and apostrophe.' );
	}

	/**
	 * $_FILES is never slashed by WordPress, so unslashing it strips the
	 * backslashes of a Windows temp path. The importer can only be driven
	 * through a real upload, so this asserts the source.
	 */
	public function test_link_importer_never_unslashes_files(): void {
		$source = (string) file_get_contents( WBAM_PRO_PATH . 'includes/Modules/Links/class-link-importer.php' );
		$this->assertDoesNotMatchRegularExpression( '/wp_unslash\(\s*\$_FILES/', $source, 'The importer reads $_FILES without wp_unslash().' );
		$this->assertMatchesRegularExpression( "/'tmp_name' => \(string\) \\\$_FILES\['wbam_import_file'\]\['tmp_name'\]/", $source, 'tmp_name is passed through unchanged.' );
	}
}
