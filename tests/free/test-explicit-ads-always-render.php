<?php
/**
 * An ad the owner placed by id always renders; the page cap only
 * arbitrates between automatic placements.
 *
 * Regression guard for Basecamp cards 10469873408 (a [wbam_ad id] shortcode,
 * [wbam_ads], the Ad block and a widget with an ad chosen rendered nothing
 * when the same ad already showed in an automatic placement), 10371281720
 * (BuddyPress and bbPress ad widgets showed nothing with no ad chosen) and
 * the empty placement wrapper seen on TT5.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Modules\Placements\Placement_Engine;

class Test_Explicit_Ads_Always_Render extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		$this->reset_page_cap();
	}

	private function reset_page_cap(): void {
		$engine = Placement_Engine::get_instance();
		$prop   = new \ReflectionProperty( $engine, 'rendered_ad_ids' );
		$prop->setAccessible( true );
		$prop->setValue( $engine, array() );
	}

	private function make_ad( string $title, array $placements = array() ): int {
		$ad_id = (int) self::factory()->post->create(
			array(
				'post_type'   => 'wbam-ad',
				'post_status' => 'publish',
				'post_title'  => $title,
			)
		);
		update_post_meta( $ad_id, '_wbam_enabled', '1' );
		update_post_meta(
			$ad_id,
			'_wbam_ad_data',
			array(
				'type' => 'code',
				'code' => '<span class="explicit-guard">' . $title . '</span>',
			)
		);
		if ( $placements ) {
			update_post_meta( $ad_id, '_wbam_placements', $placements );
		}
		return $ad_id;
	}

	public function test_shortcode_renders_an_ad_already_shown_by_a_placement(): void {
		$ad_id  = $this->make_ad( 'Shown twice' );
		$engine = Placement_Engine::get_instance();

		$auto = $engine->render_ad( $ad_id, array( 'placement' => 'header', 'skip_targeting' => true ) );
		$this->assertNotSame( '', $auto, 'Fixture: the automatic placement renders first.' );

		$this->assertStringContainsString( 'Shown twice', do_shortcode( '[wbam_ad id="' . $ad_id . '"]' ), 'An ad placed by id must show even when a placement already showed it.' );
		$this->assertStringContainsString( 'Shown twice', do_shortcode( '[wbam_ads ids="' . $ad_id . '"]' ), '[wbam_ads] is an explicit placement too.' );
		$this->assertStringContainsString( 'Shown twice', wbam_display_ad( $ad_id ), 'The template function names the ad, so it always shows.' );
	}

	public function test_placement_prefers_an_ad_the_page_has_not_shown(): void {
		$first  = $this->make_ad( 'Variety A', array( 'header', 'footer' ) );
		$second = $this->make_ad( 'Variety B', array( 'header', 'footer' ) );
		$engine = Placement_Engine::get_instance();

		$header = $engine->render_placement( 'header' );
		$footer = $engine->render_placement( 'footer' );
		$this->assertNotSame( '', $header );
		$this->assertNotSame( '', $footer );
		$shown_twice = ( false !== strpos( $header, 'Variety A' ) && false !== strpos( $footer, 'Variety A' ) )
			|| ( false !== strpos( $header, 'Variety B' ) && false !== strpos( $footer, 'Variety B' ) );
		$this->assertFalse( $shown_twice, 'With two eligible ads, two placements must show two different ads.' );
	}

	public function test_explicit_render_is_recorded_so_placements_pick_another_ad(): void {
		$ad_id  = $this->make_ad( 'Pinned first' );
		$engine = Placement_Engine::get_instance();

		$this->assertStringContainsString( 'Pinned first', do_shortcode( '[wbam_ad id="' . $ad_id . '"]' ) );
		$this->assertFalse( $engine->ad_is_renderable( $ad_id ), 'Rotation must pick a different ad once a pinned ad showed.' );
	}

	public function test_widget_with_an_ad_chosen_renders_it_after_a_placement_showed_it(): void {
		$ad_id  = $this->make_ad( 'Widget pinned' );
		$engine = Placement_Engine::get_instance();
		$engine->render_ad( $ad_id, array( 'placement' => 'header', 'skip_targeting' => true ) );

		$this->assertStringContainsString( 'Widget pinned', $engine->render_widget_ad( $ad_id ) );
	}

	public function test_slot_repeats_its_only_ad_rather_than_go_empty(): void {
		$ad_id = $this->make_ad( 'Footer only ad', array( 'footer' ) );
		// The only footer ad already showed in another automatic placement,
		// so the page cap drops it at render time.
		Placement_Engine::get_instance()->render_ad( $ad_id, array( 'placement' => 'header', 'skip_targeting' => true ) );
		$this->assertStringContainsString( 'Footer only ad', Placement_Engine::get_instance()->render_placement( 'footer' ), 'A paid slot repeats its only ad rather than going empty.' );
	}

	public function test_slot_with_a_pinned_only_ad_still_shows_it(): void {
		$ad_id = $this->make_ad( 'Header only ad', array( 'header' ) );
		$this->assertStringContainsString( 'Header only ad', do_shortcode( '[wbam_ad id="' . $ad_id . '"]' ) );
		$this->assertStringContainsString( 'Header only ad', Placement_Engine::get_instance()->render_placement( 'header' ), 'The header must not go empty because the page pinned its only ad.' );
	}

	public function test_every_ad_widget_shares_the_rotating_renderer(): void {
		$files = array(
			'includes/Modules/Placements/class-widget-placement.php',
			'includes/Modules/BuddyPress/class-bp-widgets.php',
			'includes/Modules/bbPress/class-bb-press-module.php',
		);
		$root  = dirname( __DIR__, 2 ) . '/';
		foreach ( $files as $file ) {
			$src = (string) file_get_contents( $root . $file );
			$this->assertStringContainsString( 'render_widget_ad(', $src, $file . ' must use the shared widget renderer (rotation when no ad is chosen).' );
			$this->assertDoesNotMatchRegularExpression( "/if \\( ! \\\$ad_id \\) \\{\\s*return;/", $src, $file . ' must not bail out when no ad is chosen.' );
		}
	}
}
