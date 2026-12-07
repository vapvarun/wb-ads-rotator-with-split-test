<?php
/**
 * The new-listing form in the ad's three steps (owner decision, card
 * 10579111511): what you're selling, details and price, then package,
 * upgrades and pay, with the ad's order box beside them. The edit form
 * keeps the same three steps. A short Balance is paid with "Send and pay"
 * on step 3, worded by the one order box renderer both wizards use.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Core\Settings_Helper;
use WBAM_Pro\Core\Template_Loader;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Campaigns\Campaign_Manager;
use WBAM_Pro\Modules\Classifieds\Classified_Manager;

class Test_Classified_Three_Step_Form extends Pro_Test_Case {

	private int $user;
	private object $advertiser;

	public function set_up(): void {
		$this->snapshot_options( array( 'wbam_credits_payment_method', 'wbcom_credits_gateway_settings_wbam-pro', 'wbam_credit_price_cents', 'wbam_pro_classifieds_settings' ) );
		parent::set_up();
		update_option( 'wbam_credit_price_cents', 100 );
		update_option( 'wbcom_credits_gateway_settings_wbam-pro', array( 'stripe' => array( 'enabled' => 1, 'mode' => 'test', 'secret_key_test' => 'sk_test_placeholder' ) ) );
		add_filter( 'wbcom_credits_active_slug', array( $this, 'slug' ) );
		add_filter( 'wbam_pro_can_purchase_credits', '__return_true' );
		$enabled                = Settings_Helper::get( 'enabled_modules', array() );
		$enabled['classifieds'] = true;
		Settings_Helper::update( 'enabled_modules', $enabled );
		$settings                     = (array) get_option( 'wbam_pro_classifieds_settings', array() );
		$settings['require_approval'] = true;
		update_option( 'wbam_pro_classifieds_settings', $settings );
		wp_cache_flush();

		$this->user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $this->user );
		Advertiser_Manager::get_instance()->update_status( (int) $this->advertiser->id, 'active' );
		$this->advertiser = Advertiser_Manager::get_instance()->get( (int) $this->advertiser->id );
	}

	public function tear_down(): void {
		remove_filter( 'wbcom_credits_active_slug', array( $this, 'slug' ) );
		remove_filter( 'wbam_pro_can_purchase_credits', '__return_true' );
		parent::tear_down();
	}

	public function slug(): string {
		return Credits_Bridge::SLUG;
	}

	private function form( int $classified_id = 0 ): string {
		return (string) Template_Loader::load_template(
			'portal/classified-form',
			array(
				'advertiser'    => $this->advertiser,
				'classified_id' => $classified_id,
				'is_edit'       => $classified_id > 0,
			),
			true
		);
	}

	/** The part of the form from step $n's content to the next step (or the end). */
	private function step( string $html, int $n ): string {
		$from = (int) strpos( $html, '<div class="wbam-wizard-step' . ( 1 === $n ? ' active' : '' ) . '" data-step="' . $n . '">' );
		$to   = strpos( $html, '<div class="wbam-wizard-step" data-step="' . ( $n + 1 ) . '">' );
		return false === $to ? substr( $html, $from ) : substr( $html, $from, $to - $from );
	}

	public function test_new_form_is_three_steps_with_the_order_box(): void {
		$html = $this->form();

		$this->assertSame( 3, preg_match_all( '/class="wbam-wizard-step[^"]*" data-step="/', $html ), 'Three steps, not six.' );
		$this->assertSame( 3, preg_match_all( '/<li class="wbam-step[^"]*" data-step="/', $html ), 'One numbered list for the step bar.' );
		$this->assertStringContainsString( 'What you&#039;re selling', $html );
		$this->assertStringContainsString( 'Details and price', $html );
		$this->assertStringContainsString( 'Package, upgrades and pay', $html );

		// Each step holds its own fields.
		$this->assertStringContainsString( 'name="category"', $this->step( $html, 1 ) );
		$this->assertStringContainsString( 'name="title"', $this->step( $html, 1 ) );
		$this->assertStringContainsString( 'id="add-image-btn"', $this->step( $html, 1 ) );
		$this->assertStringContainsString( 'name="description"', $this->step( $html, 2 ) );
		$this->assertStringContainsString( 'name="price"', $this->step( $html, 2 ) );
		$this->assertStringContainsString( 'name="contact_email"', $this->step( $html, 2 ) );
		$step3 = $this->step( $html, 3 );
		$this->assertStringContainsString( 'name="listing_package"', $step3 );
		$this->assertStringContainsString( 'name="upgrades[]"', $step3 );

		// The ad's order box, with the ad's hold words (Campaign_Manager::hold_words()).
		$this->assertStringContainsString( 'class="wbam-order-box"', $html );
		$this->assertStringContainsString( 'data-line="' . esc_attr( Campaign_Manager::hold_words( false ) ) . '"', $html );
		$this->assertStringContainsString( 'data-line-short="' . esc_attr( Campaign_Manager::hold_words( true ) ) . '"', $html );
		// The old cost summary (a second copy of the money) is gone.
		$this->assertStringNotContainsString( 'wbam-cost-summary', $html );
		$this->assertStringNotContainsString( 'id="total-cost"', $html );
	}

	/** A short Balance pays the rest from step 3: the pay box is there, and the button says "Send and pay $X" only on that step. */
	public function test_short_balance_shows_send_and_pay_in_step_3(): void {
		$html = $this->form();

		$step3 = $this->step( $html, 3 );
		$this->assertStringContainsString( 'data-online-pay=', $step3, 'Stripe or PayPal from step 3, as for an ad.' );
		$this->assertStringContainsString( 'data-allow-unfunded="1"', $step3, 'A short listing may wait for payment.' );
		$this->assertStringContainsString( 'data-wbam-pay ', $step3 );
		$this->assertStringNotContainsString( 'data-online-pay=', $this->step( $html, 1 ) . $this->step( $html, 2 ) );

		$node = trim( (string) shell_exec( 'command -v node' ) );
		if ( '' === $node ) {
			$this->markTestSkipped( 'node is not installed.' );
		}
		$js = (string) file_get_contents( WBAM_PRO_PATH . 'assets/js/portal.js' ) . file_get_contents( WBAM_PRO_PATH . 'assets/js/portal-wizards.js' );
		$this->assertStringContainsString( "words: \$.extend({}, (typeof wbamPortal !== 'undefined' && wbamPortal.i18n) ? wbamPortal.i18n : {}, words.pay || {})", $js, 'The listing box uses the ad renderer with the item word.' );
		$src = '';
		foreach ( array( 'wbamMoney', 'wbamPaySplit', 'wbamOrderBox' ) as $fn ) {
			$this->assertSame( 1, preg_match( '/function ' . $fn . '\(.*?\n    \}/s', $js, $m ), "portal.js has {$fn}()." );
			$src .= $m[0] . "\n";
		}
		// A stand-in for the box: find() hands back one recorder per selector.
		$stub  = 'function el(){var o={t:"",h:false};o.text=function(v){o.t=v;return o;};o.prop=function(k,v){o.h=v;return o;};o.empty=function(){return o;};o.append=function(){return o;};o.find=function(){return el();};return o;}';
		$stub .= 'function box(){var els={};return {find:function(s){return els[s]||(els[s]=el());}};}';
		$words = array(
			'sendFromBalance' => 'Send classified, %s from Balance',
			'sendAndPay'      => 'Send and pay %s',
			'noCardNeeded'    => 'No card needed.',
		);
		$cases = array(
			// due, balance, quote amount (null = covered), on step 3.
			array( 8, 2, 10, true ),
			array( 8, 2, 10, false ),
			array( 5, 20, null, true ),
		);
		$run   = 'var w=' . wp_json_encode( $words ) . ';console.log(JSON.stringify(' . wp_json_encode( $cases ) . '.map(function(c){return wbamOrderBox(box(),{hasItem:true,price:c[0],due:c[0],balance:c[1],quote:c[2]===null?null:{amount:c[2],minimum:c[2]>c[0]-c[1]},onReview:c[3],unfunded:true,online:true,label:"Send classified",words:w});})));';
		$file  = wp_tempnam( 'orderbox.js' );
		file_put_contents( $file, $stub . $src . $run ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$out = json_decode( (string) shell_exec( escapeshellarg( $node ) . ' ' . escapeshellarg( $file ) ), true );
		unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		$this->assertSame( 'Send and pay $10.00', $out[0]['label'], 'Short on step 3: Send and pay the rest (at least the $10 minimum).' );
		$this->assertStringContainsString( 'The smallest online payment is $10.00, so $4.00 stays in your Balance.', $out[0]['note'] );
		$this->assertSame( 'Send classified', $out[1]['label'], 'Before step 3 the button is not offered with money.' );
		$this->assertSame( 'Send classified, $5.00 from Balance', $out[2]['label'], 'Covered: the Balance pays it.' );
		$this->assertSame( 'No card needed.', $out[2]['note'] );
	}

	public function test_edit_keeps_the_three_steps_and_buys_nothing(): void {
		$term    = wp_insert_term( 'Three ' . wp_generate_password( 6, false ), Classified_Manager::TAXONOMY_CATEGORY );
		$listing = Classified_Manager::get_instance()->submit(
			$this->advertiser,
			array(
				'title'      => 'Oak table',
				'categories' => array( (int) $term['term_id'] ),
			)
		);
		$this->assertNotWPError( $listing );
		$this->assertTrue( Classified_Manager::get_instance()->approve( (int) $listing->id ) );

		$html = $this->form( (int) $listing->id );
		$this->assertSame( 3, preg_match_all( '/class="wbam-wizard-step[^"]*" data-step="/', $html ), 'The edit form has the same three steps.' );
		$this->assertStringContainsString( 'What you&#039;re selling', $html );
		$this->assertStringContainsString( 'Package and upgrades', $html, 'Step 3 is named Package and Upgrades, with nothing to pay.' );
		$this->assertStringNotContainsString( 'Package, upgrades and pay', $html );
		$this->assertStringContainsString( 'value="Oak table"', $this->step( $html, 1 ) );
		$step3 = $this->step( $html, 3 );
		$this->assertStringContainsString( 'Saving your changes costs nothing.', $step3 );
		$this->assertStringContainsString( 'buyers see &quot;Oak table&quot; as it is now', $step3, 'An edited live listing stays live (owner decision).' );
		$this->assertStringNotContainsString( 'name="listing_package"', $html, 'An edit never re-buys its length.' );
		$this->assertStringNotContainsString( 'wbam-credit-banner', $html );
		$this->assertMatchesRegularExpression( '/<aside class="wbam-order-box"[^>]*hidden>/', $html, 'No order box on an edit.' );
		$this->assertStringContainsString( 'wbam-wizard-layout--no-box', $html );
	}

	/** The server is the final word on each step's fields, and names the field so the form opens its step. */
	public function test_server_names_the_field_it_refuses(): void {
		$term  = wp_insert_term( 'Field ' . wp_generate_password( 6, false ), Classified_Manager::TAXONOMY_CATEGORY );
		$error = Classified_Manager::get_instance()->submit( $this->advertiser, array( 'categories' => array( (int) $term['term_id'] ) ) );
		$this->assertWPError( $error );
		$this->assertSame( 'title', $error->get_error_data()['field'] ?? '' );

		$error = Classified_Manager::get_instance()->submit( $this->advertiser, array( 'title' => 'No category' ) );
		$this->assertWPError( $error );
		$this->assertSame( 'category', $error->get_error_data()['field'] ?? '' );

		$handler = (string) file_get_contents( WBAM_PRO_PATH . 'includes/Modules/Classifieds/Shortcodes/class-ajax-handler.php' );
		$this->assertStringContainsString( "'field'   => 'title'", $handler, 'An edit cannot blank the title either.' );
	}

	/** QA polish on step 3: the bundle is an upgrade card like the rest, the terms sit in one text block, and an empty banner hides. */
	public function test_step_3_polish(): void {
		$page = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		update_option( 'wbam_page_terms', $page );
		$step3 = $this->step( $this->form(), 3 );
		delete_option( 'wbam_page_terms' );

		$this->assertSame( 1, preg_match( '/<label class="wbam-upgrade-card wbam-upgrade-card--bundle">.*?class="wbam-upgrade-details".*?class="wbam-duration"/s', $step3 ), 'The bundle has the upgrade card parts.' );
		$this->assertStringContainsString( 'wbam-bundle-badge', $step3 );
		$this->assertStringNotContainsString( 'wbam-bundle-option', $step3 );
		$this->assertSame( 1, preg_match( '/<input type="checkbox" name="agree_terms"[^>]*>\s*<span class="wbam-checkbox__text">\s*I agree to the <a [^>]*>terms of service<\/a> and confirm this /', $step3 ), 'The whole terms sentence is one text block beside the box.' );

		$ad_form = (string) file_get_contents( WBAM_PRO_PATH . 'templates/portal/ad-form.php' );
		$this->assertStringContainsString( "partials/terms-checkbox.php'", $ad_form, 'The ad wizard prints the same terms partial.' );

		$js = (string) file_get_contents( WBAM_PRO_PATH . 'assets/js/portal.js' ) . file_get_contents( WBAM_PRO_PATH . 'assets/js/portal-wizards.js' );
		$this->assertSame( 1, preg_match( '/function wbamUpdateCreditBanner\(.*?\$banner\.toggle\(cost > 0 && \$banner\.children\(\)\.filter/s', $js ), 'A banner with nothing showing inside is hidden, not an empty box.' );
	}

	/** One upgrade list: step 3 of a new listing and Promote offer the same upgrades, names, prices and days; Promote adds Bump for a live listing. */
	public function test_new_listing_and_promote_offer_the_same_upgrades(): void {
		$cards = static function ( string $html ): array {
			$out = array();
			foreach ( array_slice( explode( '<label class="wbam-upgrade-card', $html ), 1 ) as $card ) {
				preg_match( '/value="([a-z]+)"/', $card, $key );
				preg_match( '/<h5>(.*?)<\/h5>/', $card, $name );
				preg_match( '/<div class="wbam-upgrade-price">(.*?)<\/div>/s', $card, $price );
				$out[ $key[1] ] = array( $name[1], trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $price[1] ) ) ) );
			}
			return $out;
		};
		$form = $cards( $this->step( $this->form(), 3 ) );

		$listing = Classified_Manager::get_instance()->create(
			array(
				'title'         => 'Same upgrades',
				'advertiser_id' => $this->advertiser->id,
			)
		);
		Classified_Manager::get_instance()->update( (int) $listing->id, array( 'status' => 'active' ) );
		ob_start();
		\WBAM_Pro\Modules\Classifieds\Classified_Shortcodes::get_instance()->render_promote( $this->advertiser, (int) $listing->id, home_url( '/' ) );
		$promote = $cards( (string) ob_get_clean() );

		$this->assertSame( array( 'featured', 'highlight', 'top', 'urgent', 'bundle' ), array_keys( $form ) );
		$this->assertSame( array( 'bump' ), array_keys( array_diff_key( $promote, $form ) ), 'Promote adds only Bump, which moves a live listing.' );
		unset( $promote['bump'] );
		$this->assertSame( $form, $promote, 'The same names, prices and duration words on both.' );
	}

	/** The photo limit follows Settings > Classifieds > Max images: the hint (singular and plural), the JS limit and the server check. */
	public function test_photo_limit_follows_the_max_images_setting(): void {
		$settings = (array) get_option( 'wbam_pro_classifieds_settings', array() );
		foreach ( array( 3 => 'Upload up to 3 images.', 1 => 'Upload up to 1 image.' ) as $max => $hint ) {
			$settings['max_images'] = $max;
			update_option( 'wbam_pro_classifieds_settings', $settings );
			$step1 = $this->step( $this->form(), 1 );
			$this->assertStringContainsString( 'data-max="' . $max . '"', $step1 );
			$this->assertStringContainsString( $hint, $step1 );
		}
		$this->assertStringNotContainsString( 'up to 10 images', (string) file_get_contents( WBAM_PRO_PATH . 'templates/portal/classified-form.php' ) );
		$this->assertStringContainsString( "this.maxImages = parseInt($('#image-upload').attr('data-max'), 10)", (string) file_get_contents( WBAM_PRO_PATH . 'assets/js/portal.js' ) . file_get_contents( WBAM_PRO_PATH . 'assets/js/portal-wizards.js' ) );

		// The server counts against the same setting (1 now).
		$ids = array();
		foreach ( array( 1, 2 ) as $n ) {
			$ids[] = self::factory()->attachment->create_object(
				"photo-{$n}.jpg",
				0,
				array(
					'post_mime_type' => 'image/jpeg',
					'post_author'    => $this->user,
				)
			);
		}
		$term = wp_insert_term( 'Photos ' . wp_generate_password( 6, false ), Classified_Manager::TAXONOMY_CATEGORY );
		$sent = Classified_Manager::get_instance()->submit(
			$this->advertiser,
			array(
				'title'      => 'Two photos',
				'categories' => array( (int) $term['term_id'] ),
				'image_ids'  => $ids,
			)
		);
		$this->assertWPError( $sent );
		$this->assertSame( 'too_many_images', $sent->get_error_code() );
	}
}
