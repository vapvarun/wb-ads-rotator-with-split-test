<?php
/**
 * Matrix B1-B6 (one gate): a managed advertiser is billed with their
 * agreement, so no dashboard screen shows a price, a Balance or a way to pay.
 * Renders every portal screen as a managed advertiser and looks for money.
 *
 * Fails on the old code: the classified Review cost summary, the Promote
 * page ("Your balance", "Add funds", prices) and the Create campaign Budget
 * field all showed for a managed account.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;

class Test_Managed_Sees_No_Money extends Pro_Test_Case {

	private int $user;
	private int $advertiser;
	private int $classified = 0;

	public function set_up(): void {
		parent::set_up();
		global $wpdb;
		$this->user       = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$row              = Advertiser_Manager::get_instance()->get_or_create( $this->user );
		$this->advertiser = (int) $row->id;
		Advertiser_Manager::get_instance()->update_status( $this->advertiser, 'active' );
		Credits_Bridge::topup( $this->advertiser, 750, 'Seed' );
		$wpdb->update( $wpdb->prefix . 'wbam_advertisers', array( 'billing_mode' => 'managed' ), array( 'id' => $this->advertiser ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_flush();
		wp_set_current_user( $this->user );
		// A live listing to promote; its own price is left out so only billing money could show.
		$listing          = \WBAM_Pro\Modules\Classifieds\Classified_Manager::get_instance()->create(
			array(
				'title'          => 'Managed listing',
				'description'    => 'Promote me.',
				'advertiser_id'  => $this->advertiser,
				'status'         => 'active',
				'contact_method' => 'form',
			)
		);
		$this->classified = is_object( $listing ) ? (int) $listing->id : 0;
	}

	public function tear_down(): void {
		$_GET = array();
		parent::tear_down();
	}

	/**
	 * Every dashboard screen a managed member can open.
	 *
	 * @return array<string, array<string, string>>
	 */
	public function screens(): array {
		return array(
			'overview'        => array( 'tab' => 'overview' ),
			'my ads'          => array( 'tab' => 'ads' ),
			'new ad'          => array(
				'tab'    => 'ads',
				'action' => 'new',
			),
			'campaigns'       => array( 'tab' => 'campaigns' ),
			'new campaign'    => array(
				'tab'    => 'campaigns',
				'action' => 'new',
			),
			'analytics'       => array( 'tab' => 'analytics' ),
			'balance'         => array( 'tab' => 'wallet' ),
			'membership'      => array( 'tab' => 'membership' ),
			'classifieds'     => array( 'tab' => 'classifieds' ),
			'new classified'  => array(
				'tab'    => 'classifieds',
				'action' => 'new',
			),
			'profile'         => array( 'tab' => 'profile' ),
			'promote'         => array(
				'tab'           => 'classifieds',
				'action'        => 'promote',
				'classified_id' => (string) $this->classified,
			),
		);
	}

	/**
	 * The text a member sees: no scripts, templates or [hidden] elements.
	 *
	 * @param string $html Rendered screen.
	 * @return string
	 */
	private function visible_text( string $html ): string {
		$doc = new \DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><div>' . $html . '</div>' );
		libxml_clear_errors();
		$xpath = new \DOMXPath( $doc );
		foreach ( iterator_to_array( $xpath->query( '//script|//style|//template|//*[@hidden]' ) ) as $node ) {
			$node->parentNode->removeChild( $node );
		}
		return (string) $doc->textContent;
	}

	public function test_no_screen_shows_money_to_a_managed_advertiser(): void {
		$this->assertGreaterThan( 0, $this->classified );
		foreach ( $this->screens() as $name => $query ) {
			$_GET = $query;
			$html = do_shortcode( '[wbam_advertiser_dashboard]' );
			$text = $this->visible_text( $html );
			preg_match_all( '/.{0,60}\$\s?\d[\d.,]*.{0,30}/', $text, $found );
			$this->assertSame( array(), $found[0], "No price on $name." );
			$this->assertStringNotContainsString( 'Balance', $text, "No Balance on $name." );
			$this->assertStringNotContainsString( 'Add funds', $text, "No Add funds on $name." );
			if ( 'promote' === $name ) {
				$this->assertStringContainsString( 'billed with your agreement', $text, 'The Promote page rendered and says how it is billed.' );
			}
		}
	}
}
