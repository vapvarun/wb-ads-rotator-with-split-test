<?php
/**
 * QA matrix 2026-12 (links journey and ad rendering):
 * - C4/B12/D3: a partnership budget "from" above "up to" is refused, and the
 *   rate-limit answer can say when the next request is allowed.
 * - D3: partnership emails are built from parts (no "---------" layout).
 * - A1: Rich Content drops <script>/<style> with their content, not just the tags.
 * - A3: a before-content ad and an after-content ad both show on one page.
 * - A14: every ad link is rel="sponsored", links inside a Code ad too; a house
 *   ad that points at this site is not.
 * - E7: [wbam_link] with no usable link keeps its words as plain text.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Modules\AdTypes\Rich_Content_Ad;
use WBAM\Modules\Links\Partnership_Emails;
use WBAM\Modules\Links\Partnership_Manager;
use WBAM\Modules\Placements\Placement_Engine;
use WBAM\Tests\Helpers\Factory;

class Test_Journey_Links_And_Rendering extends \WP_UnitTestCase {

	public function tear_down(): void {
		Factory::reset_page_ads();
		parent::tear_down();
	}

	private function request( array $extra = array() ) {
		return Partnership_Manager::get_instance()->create(
			array_merge(
				array(
					'name'        => 'Budget probe',
					'email'       => 'budget-' . wp_generate_password( 6, false ) . '@example.org',
					'website_url' => 'https://example.org/' . wp_generate_password( 6, false ),
				),
				$extra
			)
		);
	}

	public function test_reversed_budget_is_refused(): void {
		$this->assertFalse( $this->request( array( 'budget_min' => 500, 'budget_max' => 100 ) ), 'From 500 up to 100 is not a range.' );
		$this->assertNotFalse( $this->request( array( 'budget_min' => 100, 'budget_max' => 500 ) ) );
		$this->assertNotFalse( $this->request( array( 'budget_min' => 100, 'budget_max' => '' ) ), 'One side only is fine.' );

		$ok = $this->request( array( 'budget_min' => 50, 'budget_max' => 80 ) );
		$this->assertFalse( Partnership_Manager::get_instance()->update( (int) $ok->id, array( 'budget_min' => 200 ) ), 'An edit cannot reverse it either.' );
	}

	public function test_next_request_time_is_known(): void {
		$manager = Partnership_Manager::get_instance();
		$request = $this->request();

		$next = $manager->get_next_submission_time( $request->email, '', 24 );
		$this->assertGreaterThan( time() + 23 * HOUR_IN_SECONDS, $next );
		$this->assertSame( 0, $manager->get_next_submission_time( 'nobody@example.org', '', 24 ) );
		$this->assertTrue( $manager->has_recent_submission( $request->email, '', 24 ) );
	}

	public function test_email_parts_have_no_ascii_layout(): void {
		$request = $this->request( array( 'budget_min' => 50, 'budget_max' => 120 ) );
		$emails  = Partnership_Emails::get_instance();

		$admin = Partnership_Emails::to_plain_text( $emails->get_email_parts( 'admin_new', $request ) );
		$this->assertStringNotContainsString( '---------', $admin );
		$this->assertStringNotContainsString( 'Best regards', $admin );
		$this->assertStringContainsString( 'admin.php?page=wbam-partnerships&view=' . $request->id, $admin );

		$parts = $emails->get_email_parts( 'accepted', $request );
		$this->assertSame( 'Hi Budget probe,', $parts['greeting'] );
		$this->assertNotSame( '', $parts['button_url'], 'Every email has one next step.' );
	}

	public function test_rich_content_drops_script_text(): void {
		$clean = Rich_Content_Ad::remove_code_blocks( '<h3>Sale</h3><script>window.qaRich=1</script><style>.x{}</style><p>Now</p>' );
		$this->assertStringNotContainsString( 'qaRich', $clean );
		$this->assertStringNotContainsString( '.x{}', $clean );
		$this->assertStringContainsString( '<h3>Sale</h3>', $clean );

		$ad_id = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish' ) );
		update_post_meta( $ad_id, '_wbam_ad_data', array( 'type' => 'rich-content', 'content' => '<p>Hi</p><script>window.qaRich=1</script>' ) );
		$this->assertStringNotContainsString( 'qaRich', ( new Rich_Content_Ad() )->render( $ad_id ), 'Content saved before the fix renders clean too.' );
	}

	private function content_ad( string $position, string $text ): int {
		$ad_id = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish' ) );
		update_post_meta( $ad_id, '_wbam_enabled', '1' );
		update_post_meta( $ad_id, '_wbam_placements', array( 'content' ) );
		update_post_meta( $ad_id, '_wbam_ad_data', array( 'type' => 'rich-content', 'content' => $text, 'content_position' => $position ) );
		Placement_Engine::get_instance()->clear_placement_cache( $ad_id );
		return $ad_id;
	}

	public function test_before_and_after_ads_show_together(): void {
		$this->content_ad( 'before', 'Before probe' );
		$this->content_ad( 'after', 'After probe' );

		$this->go_to( get_permalink( self::factory()->post->create() ) );
		add_filter( 'wbam_skip_content_injection', '__return_false' );
		add_filter( 'wbam_enforce_page_cap', '__return_false' );
		$GLOBALS['wp_query']->in_the_loop = true;

		for ( $i = 0; $i < 5; $i++ ) {
			Factory::reset_page_ads();
			$html = Placement_Engine::get_instance()->get_placement( 'content' )->filter_content( '<p>Body</p>' );
			$this->assertStringContainsString( 'Before probe', $html );
			$this->assertStringContainsString( 'After probe', $html );
			$this->assertLessThan( strpos( $html, '<p>Body</p>' ), strpos( $html, 'Before probe' ) );
			$this->assertGreaterThan( strpos( $html, '<p>Body</p>' ), strpos( $html, 'After probe' ) );
		}
	}

	public function test_ad_links_are_sponsored(): void {
		$engine = Placement_Engine::get_instance();
		$ad_id  = (int) self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish' ) );

		$this->assertSame( 'sponsored noopener', $engine->get_ad_link_rel( $ad_id, 'https://advertiser.example.com/' ), 'A house ad to another site is still an ad.' );
		$this->assertSame( 'noopener', $engine->get_ad_link_rel( $ad_id, home_url( '/shop/' ) ), 'A house ad to this site is an internal link.' );

		$code = $engine->qualify_ad_links( '<a href="https://net.example.com/x">Go</a><a href="https://y.example.com" rel="nofollow">Y</a>', $ad_id );
		$this->assertStringContainsString( 'rel="sponsored noopener"', $code );
		$this->assertStringContainsString( 'rel="nofollow"', $code, 'An owner\'s own qualifier is kept.' );
	}

	public function test_missing_link_keeps_its_words(): void {
		$this->assertSame( 'plain words', do_shortcode( '[wbam_link id="99999"]plain words[/wbam_link]' ), 'Visitors get the text, no hint.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$html = do_shortcode( '[wbam_link id="99999"]plain words[/wbam_link]' );
		$this->assertStringStartsWith( 'plain words<span class="wbam-editor-hint"', $html );
		$this->assertStringContainsString( 'wbam-editor-hint', do_shortcode( '[wbam_ads]' ) );
	}

	public function test_an_old_backwards_row_can_still_be_answered(): void {
		global $wpdb;
		$request = $this->request( array( 'budget_min' => 100, 'budget_max' => 500 ) );
		// A row saved before the range was checked.
		$wpdb->update( $wpdb->prefix . 'wbam_link_partnerships', array( 'budget_min' => 500, 'budget_max' => 100 ), array( 'id' => $request->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$this->assertTrue( Partnership_Manager::get_instance()->set_status( (int) $request->id, 'accepted' ), 'Accepting does not touch the budget, so the old range cannot block it.' );
		$this->assertSame( 'accepted', Partnership_Manager::get_instance()->get( (int) $request->id )->status );
	}

	public function test_emails_carry_the_anchor_text(): void {
		$request = $this->request( array( 'anchor_text' => 'home workouts' ) );
		$emails  = Partnership_Emails::get_instance();

		foreach ( array( 'admin_new', 'accepted', 'rejected' ) as $kind ) {
			$this->assertStringContainsString( 'Anchor text: home workouts', Partnership_Emails::to_plain_text( $emails->get_email_parts( $kind, $request ) ), $kind );
		}
	}
}
