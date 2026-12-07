<?php
/**
 * Page-cache support (card 10579127365): when an ad starts or stops serving,
 * WordPress's caches drop the old pick, `wbam_ad_serving_changed` fires once,
 * and the active page-cache plugin is asked to purge, behind one filter.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Core\Ad_Serving;
use WBAM\Modules\Placements\Placement_Engine;
use WP_UnitTestCase;

class Test_Ad_Serving_Page_Cache extends WP_UnitTestCase {

	/** @var array<int,array{0:int,1:string}> */
	private $events = array();

	/** @var int */
	private $purges = 0;

	public function set_up(): void {
		parent::set_up();
		$this->events = array();
		$this->purges = 0;
		$this->forget();
		add_action(
			'wbam_ad_serving_changed',
			function ( $ad_id, $reason ) {
				$this->events[] = array( (int) $ad_id, $reason );
			},
			10,
			2
		);
		// Stands in for a cache plugin's purge action (LiteSpeed's here).
		add_action(
			'litespeed_purge_all',
			function () {
				++$this->purges;
			}
		);
	}

	/** A new request: nothing announced yet. */
	private function forget(): void {
		$this->events = array();
		( new \ReflectionProperty( Ad_Serving::class, 'announced' ) )->setValue( null, array() );
		( new \ReflectionProperty( Ad_Serving::class, 'purge_queued' ) )->setValue( null, false );
	}

	private function live_ad(): int {
		$ad_id = self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'publish' ) );
		update_post_meta( $ad_id, '_wbam_enabled', '1' );
		update_post_meta( $ad_id, '_wbam_placements', array( 'footer' ) );
		update_post_meta( $ad_id, '_wbam_ad_data', array( 'type' => 'code', 'code' => '<span>Ad</span>' ) );
		return (int) $ad_id;
	}

	private function footer_ads(): array {
		return array_map( 'intval', Placement_Engine::get_instance()->get_ads_for_placement( 'footer' ) );
	}

	public function test_a_new_live_ad_is_not_hidden_by_the_cached_placement_list(): void {
		// Every eligible ad, not one rotated winner.
		add_filter( 'wbam_placement_ad_count', '__return_zero' );
		$first = $this->live_ad();
		$this->assertContains( $first, $this->footer_ads() );

		// Written straight to meta (REST, abilities, Pro), no wbam_save_ad_meta.
		$second = $this->live_ad();

		$this->assertContains( $second, $this->footer_ads(), 'The cached list must not outlive a write.' );
	}

	public function test_pausing_and_resuming_fire_the_action_and_one_purge(): void {
		$ad_id = $this->live_ad();
		$this->forget();

		update_post_meta( $ad_id, '_wbam_enabled', '0' );
		update_post_meta( $ad_id, '_wbam_enabled', '1' );

		$this->assertSame( array( array( $ad_id, 'paused' ), array( $ad_id, 'live' ) ), $this->events );
		$this->assertNotFalse( has_action( 'shutdown', array( Ad_Serving::class, 'purge_page_cache' ) ), 'The purge waits for the end of the request.' );

		Ad_Serving::purge_page_cache();
		$this->assertSame( 1, $this->purges );
	}

	public function test_the_filter_turns_the_purge_off(): void {
		add_filter( 'wbam_purge_page_cache', '__return_false' );
		Ad_Serving::purge_page_cache();
		$this->assertSame( 0, $this->purges );
	}

	public function test_unpublishing_trashing_and_cap_reached_are_serving_changes(): void {
		$ad_id = $this->live_ad();
		$this->forget();

		wp_update_post( array( 'ID' => $ad_id, 'post_status' => 'draft' ) );
		$this->assertSame( array( array( $ad_id, 'unpublished' ) ), $this->events );
		$this->forget();
		wp_publish_post( $ad_id );
		do_action( 'wbam_ad_cap_reached', $ad_id, 100 );
		wp_trash_post( $ad_id );

		$this->assertSame(
			array( array( $ad_id, 'live' ), array( $ad_id, 'used_up' ), array( $ad_id, 'unpublished' ) ),
			$this->events
		);
		$this->assertNotContains( $ad_id, $this->footer_ads(), 'A trashed ad leaves the cached list.' );
	}

	public function test_draft_ads_and_other_meta_are_not_serving_changes(): void {
		$draft = self::factory()->post->create( array( 'post_type' => 'wbam-ad', 'post_status' => 'draft' ) );
		update_post_meta( $draft, '_wbam_enabled', '0' );
		$live  = $this->live_ad();
		$this->forget();
		update_post_meta( $live, '_wbam_priority', 7 );

		$this->assertSame( array(), $this->events );
	}

	public function test_saving_dates_sets_an_event_at_the_start_and_the_end(): void {
		$ad_id    = $this->live_ad();
		$tomorrow = wp_date( 'Y-m-d', time() + DAY_IN_SECONDS );
		update_post_meta( $ad_id, '_wbam_start_date', $tomorrow );
		update_post_meta( $ad_id, '_wbam_end_date', $tomorrow );

		do_action( 'wbam_save_ad_meta', $ad_id );

		$day = date_create_immutable( $tomorrow . ' 00:00:00', wp_timezone() )->getTimestamp();
		$this->assertSame( $day, wp_next_scheduled( Ad_Serving::EDGE_HOOK, array( $ad_id, 'start' ) ) );
		$this->assertSame( $day + DAY_IN_SECONDS, wp_next_scheduled( Ad_Serving::EDGE_HOOK, array( $ad_id, 'end' ) ) );

		// Clearing the dates clears the events.
		delete_post_meta( $ad_id, '_wbam_start_date' );
		delete_post_meta( $ad_id, '_wbam_end_date' );
		do_action( 'wbam_save_ad_meta', $ad_id );
		$this->assertFalse( wp_next_scheduled( Ad_Serving::EDGE_HOOK, array( $ad_id, 'start' ) ) );
		$this->assertFalse( wp_next_scheduled( Ad_Serving::EDGE_HOOK, array( $ad_id, 'end' ) ) );

		$this->forget();
		do_action( Ad_Serving::EDGE_HOOK, $ad_id, 'end' );
		$this->assertSame( array( array( $ad_id, 'end' ) ), $this->events );
	}
}
