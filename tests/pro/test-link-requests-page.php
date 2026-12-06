<?php
/**
 * Link Partnerships page (card 10578491753): the member's requests as the
 * shared item row, the site owner's "Reply to requester" as the row notice
 * and in the accepted / not accepted email, internal notes never shown or
 * sent, and the list bar (status pills with counts, search by site or
 * anchor, 20 a page) with a no-results state.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM\Modules\Links\Partnership_Manager;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Advertisers\Advertiser_Shortcodes;

class Test_Link_Requests_Page extends Pro_Test_Case {

	private int $user;
	private object $advertiser;
	private string $email;

	/** @var array[] */
	private array $mail = array();

	public function set_up(): void {
		parent::set_up();
		// The requests here are seeded just now; the wait between two
		// requests (QA matrix B12) is covered by its own test.
		add_filter( 'wbam_partnership_form_duplicate_hours', '__return_zero' );
		if ( ! class_exists( Partnership_Manager::class ) || ! class_exists( '\WBAM\Modules\Links\Partnership_Form' ) ) {
			$this->markTestSkipped( 'Links module not loaded.' );
		}

		$this->user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->email      = (string) get_userdata( $this->user )->user_email;
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $this->user );
		wp_set_current_user( $this->user );

		add_filter( 'pre_wp_mail', array( $this, 'catch_mail' ), 10, 2 );
	}

	public function tear_down(): void {
		remove_filter( 'pre_wp_mail', array( $this, 'catch_mail' ), 10 );
		unset( $_GET['links_status'], $_GET['links_search'], $_GET['links_page'], $_GET['links_new'] );
		parent::tear_down();
	}

	/**
	 * Keep every email instead of sending it.
	 *
	 * @param null|bool $short Short-circuit value.
	 * @param array     $atts  wp_mail() arguments.
	 */
	public function catch_mail( $short, $atts ) {
		$this->mail[] = $atts;
		return true;
	}

	private function request( array $data = array() ): int {
		return (int) Partnership_Manager::get_instance()->create(
			$data + array(
				'name'        => 'Me',
				'email'       => $this->email,
				'website_url' => 'https://mine.example',
			)
		)->id;
	}

	private function render(): string {
		$shortcodes = new Advertiser_Shortcodes();
		$render     = new \ReflectionMethod( $shortcodes, 'render_tab_links' );
		ob_start();
		$render->invoke( $shortcodes, $this->advertiser );
		return (string) ob_get_clean();
	}

	public function test_a_first_timer_sees_the_form_and_a_member_with_requests_sees_the_list_first(): void {
		$html = $this->render();
		$this->assertStringNotContainsString( 'wbam-links-new', $html );
		$this->assertMatchesRegularExpression( '#id="wbam-links-form">#', $html, 'Form open at once.' );

		$this->request();
		$html = $this->render();
		$this->assertStringContainsString( 'New request', $html );
		$this->assertStringContainsString( 'id="wbam-links-form" hidden', $html );
		$this->assertLessThan( strpos( $html, 'id="wbam-link-requests"' ), strpos( $html, 'id="wbam-links-form"' ), 'New request opens above the list.' );

		$_GET['links_new'] = '1';
		$this->assertMatchesRegularExpression( '#id="wbam-links-form">#', $this->render(), 'Without JavaScript, New request opens the form.' );
	}

	public function test_the_member_sees_only_the_reply_escaped_with_its_line_breaks_never_the_internal_notes(): void {
		$manager = Partnership_Manager::get_instance();
		$yes     = $this->request( array( 'website_url' => 'https://yes.example' ) );
		$no      = $this->request( array( 'website_url' => 'https://no.example' ) );

		$manager->set_status( $yes, 'accepted', 'SECRET-NOTE cheap', "Agreed price 100.\n<script>x</script>Send by Friday & thanks" );
		$manager->set_status( $no, 'rejected', 'SECRET-NOTE skip', 'Fitness sites only. Price < 50' );

		$html = $this->render();
		$this->assertStringNotContainsString( 'SECRET-NOTE', $html, 'Internal notes never reach the member.' );
		$this->assertStringNotContainsString( '<script>x', $html );
		$this->assertStringContainsString( "Site owner: Agreed price 100.\nSend by Friday &amp; thanks", $html, 'Escaped, line break kept.' );
		$this->assertStringContainsString( 'Price &lt; 50', $html, 'A stored "<" reads as "<", escaped once.' );
		$this->assertMatchesRegularExpression( '#wbam-row-notice--success[^>]*>.*?Agreed price#s', $html );
		$this->assertMatchesRegularExpression( '#wbam-row-notice--warning[^>]*>.*?Fitness sites only.*?links_new=1#s', $html, 'Not accepted links to a new request.' );
		$this->assertStringContainsString( '>Not accepted<', $html );
	}

	public function test_the_decision_email_carries_the_reply_and_never_the_internal_notes(): void {
		$manager = Partnership_Manager::get_instance();
		$yes     = $this->request();
		$no      = $this->request( array( 'website_url' => 'https://other.example' ) );
		$this->mail = array(); // The owner's new-request notices.

		$manager->set_status( $yes, 'accepted', 'SECRET-NOTE one', "Line one.\nLine two." );
		$manager->set_status( $no, 'rejected', 'SECRET-NOTE two', 'Not this time.' );

		$this->assertCount( 2, $this->mail );
		$this->assertStringContainsString( 'Line one.', $this->mail[0]['message'] );
		$this->assertStringContainsString( 'Line two.', $this->mail[0]['message'] );
		$this->assertStringContainsString( 'Not this time.', $this->mail[1]['message'] );
		foreach ( $this->mail as $mail ) {
			$this->assertStringNotContainsString( 'SECRET-NOTE', $mail['message'] );
		}

		// A reply saved later never re-sends; no reply means no reply block.
		$manager->set_status( $yes, '', null, 'Changed' );
		$this->assertCount( 2, $this->mail );
		$plain      = $this->request( array( 'website_url' => 'https://plain.example' ) );
		$this->mail = array();
		$manager->set_status( $plain, 'accepted' );
		$this->assertStringNotContainsString( 'Reply from the site owner', $this->mail[0]['message'] );
	}

	public function test_the_rest_route_saves_and_returns_the_reply(): void {
		$id         = $this->request();
		$this->mail = array();
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$request = new \WP_REST_Request( 'PUT', '/wbam/v1/partnerships/' . $id );
		$request->set_param( 'status', 'accepted' );
		$request->set_param( 'owner_reply', 'From the API' );
		$data = rest_do_request( $request )->get_data();

		$this->assertSame( 'From the API', $data['owner_reply'] ?? null );
		$this->assertStringContainsString( 'From the API', $this->mail[0]['message'] ?? '' );
	}

	public function test_pills_count_search_by_site_or_anchor_and_no_results_offers_clear(): void {
		$manager = Partnership_Manager::get_instance();
		$this->request( array( 'anchor_text' => 'home workouts' ) );
		$manager->set_status( $this->request( array( 'website_url' => 'https://gymgear.example' ) ), 'rejected' );
		$manager->set_status( $this->request( array( 'website_url' => 'https://spammy.example' ) ), 'spam' );
		// Someone else's request never counts.
		$manager->create(
			array(
				'name'        => 'Other',
				'email'       => 'other-person@example.org',
				'website_url' => 'https://gymgear-other.example',
			)
		);

		$html = $this->render();
		$this->assertMatchesRegularExpression( '#All\s*<span class="count">3</span>#', $html );
		$this->assertMatchesRegularExpression( '#Not accepted\s*<span class="count">2</span>#', $html, 'Spam reads as Not accepted.' );
		$this->assertMatchesRegularExpression( '#Accepted\s*<span class="count">0</span>#', $html, 'Zero-count pill stays.' );

		$_GET['links_status'] = 'rejected';
		$this->assertSame( 2, substr_count( $this->render(), 'wbam-link-request--' ) );

		unset( $_GET['links_status'] );
		$_GET['links_search'] = 'workouts';
		$html                 = $this->render();
		$this->assertSame( 1, substr_count( $html, 'wbam-link-request--' ), 'Search by anchor.' );

		$_GET['links_search'] = 'gymgear';
		$html                 = $this->render();
		$this->assertSame( 1, substr_count( $html, 'wbam-link-request--' ), 'Search by site, own requests only.' );
		$this->assertStringNotContainsString( 'gymgear-other', $html );

		$_GET['links_search'] = 'zzzz';
		$html                 = $this->render();
		$this->assertStringContainsString( 'No requests match &quot;zzzz&quot;', $html );
		$this->assertStringContainsString( 'Clear search and filters', $html );
	}

	public function test_requests_page_twenty_at_a_time(): void {
		for ( $i = 1; $i <= 23; $i++ ) {
			$this->request( array( 'website_url' => "https://site{$i}.example" ) );
		}
		$html = $this->render();
		$this->assertSame( 20, substr_count( $html, 'wbam-link-request--' ) );
		$this->assertStringContainsString( '1-20 of 23', $html );

		$_GET['links_page'] = '2';
		$html               = $this->render();
		$this->assertSame( 3, substr_count( $html, 'wbam-link-request--' ) );
		$this->assertStringContainsString( '21-23 of 23', $html );
	}

	public function test_a_row_says_the_type_once_and_the_budget_on_its_own_line(): void {
		$this->request(
			array(
				'partnership_type' => 'paid_link',
				'anchor_text'      => 'home workouts',
				'budget_min'       => 50,
				'budget_max'       => 120,
			)
		);
		$html = $this->render();

		$this->assertMatchesRegularExpression( '#<h4 class="wbam-ad-title"[^>]*>mine\.example</h4>#', $html, 'The title is the site (QA, links card round 3).' );
		$this->assertMatchesRegularExpression( '#<p class="wbam-ad-row__facts"><span class="wbam-ad-row__fact">Paid link</span> &middot; (<span class="wbam-ad-row__fact">)?Anchor#', $html, 'The type is said once, leading the facts; a short fact stays whole (card 10579105069).' );
		$this->assertMatchesRegularExpression( '#<p class="wbam-ad-row__facts">Budget \$50\.00#', $html, 'The budget is its own line.' );
	}
}
