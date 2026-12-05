<?php
/**
 * Between Posts placement (card 10469873337, plan D-ARCH).
 *
 * The slot sits after every N posts of the page's main post list (blog,
 * archives, search), at most 3 per page, N set once per site. Classic
 * themes get it through `the_post` of the main query; block themes through
 * the inherited `core/post-template` block. Never in secondary loops, feeds,
 * admin or singular views.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Core\Settings_Helper;
use WBAM\Modules\Placements\Between_Posts_Placement;
use WBAM\Modules\Placements\Placement_Engine;
use WBAM\Tests\Helpers\Factory;
use WP_UnitTestCase;

class Test_Between_Posts_Placement extends WP_UnitTestCase {

	/**
	 * Fresh placement wired to `the_post` the way register() does on a
	 * classic theme.
	 *
	 * @var Between_Posts_Placement
	 */
	private $placement;

	public function set_up(): void {
		parent::set_up();

		// The engine's own instance may already be hooked; test one instance.
		remove_all_actions( 'the_post' );
		$this->placement = new Between_Posts_Placement();
		add_action( 'the_post', array( $this->placement, 'display_before_post' ), 10, 2 );

		$this->reset_engine_page_state();
		Factory::reset_page_ads();

		$ad_id = Factory::make_ad();
		update_post_meta( $ad_id, '_wbam_enabled', '1' );
		update_post_meta( $ad_id, '_wbam_placements', array( 'between_posts' ) );
		update_post_meta( $ad_id, '_wbam_ad_data', array( 'type' => 'rich-content', 'content' => 'Between probe' ) );
		Placement_Engine::get_instance()->clear_placement_cache( $ad_id );

		self::factory()->post->create_many( 10, array( 'post_title' => 'Loop post' ) );
	}

	public function tear_down(): void {
		Factory::reset_page_ads();
		$this->reset_engine_page_state();
		parent::tear_down();
	}

	private function reset_engine_page_state(): void {
		$engine = Placement_Engine::get_instance();
		foreach ( array( 'rendered_ad_ids', 'repeat_allowed' ) as $prop ) {
			$ref = new \ReflectionProperty( Placement_Engine::class, $prop );
			$ref->setValue( $engine, array() );
		}
	}

	/**
	 * Run the global main loop like a classic template, marking each post.
	 */
	private function run_main_loop(): string {
		ob_start();
		while ( have_posts() ) {
			the_post();
			echo '[P]';
		}
		return (string) ob_get_clean();
	}

	private function slots( string $html ): int {
		return substr_count( $html, 'class="wbam-placement wbam-placement-between-posts"' );
	}

	public function test_engine_registers_the_placement(): void {
		$this->assertNotNull( Placement_Engine::get_instance()->get_placement( 'between_posts' ) );
	}

	public function test_classic_main_loop_gets_a_slot_after_every_third_post(): void {
		$this->go_to( home_url( '/' ) );
		$this->assertTrue( is_home() );

		$html = $this->run_main_loop();

		$this->assertSame( 3, $this->slots( $html ), 'Ten posts, every 3: after posts 3, 6 and 9.' );
		$this->assertStringStartsWith( '[P][P][P]<div class="wbam-placement wbam-placement-between-posts">', $html, 'The first slot follows post 3.' );
		$this->assertStringContainsString( 'Between probe', $html );
	}

	public function test_cap_and_per_page_setting(): void {
		Settings_Helper::update( 'between_posts_every', 2 );
		$this->go_to( home_url( '/' ) );
		$this->assertSame( 3, $this->slots( $this->run_main_loop() ), 'Every 2 posts would be 4 slots; capped at 3.' );

		Settings_Helper::update( 'between_posts_max', 1 );
		$this->reset_engine_page_state();
		$this->placement = new Between_Posts_Placement();
		remove_all_actions( 'the_post' );
		add_action( 'the_post', array( $this->placement, 'display_before_post' ), 10, 2 );
		$this->go_to( home_url( '/' ) );
		$this->assertSame( 1, $this->slots( $this->run_main_loop() ), 'Up to 1 per page: no repeat.' );
	}

	public function test_search_results_get_slots(): void {
		$this->go_to( home_url( '/?s=Loop' ) );
		$this->assertTrue( is_search() );

		$this->assertSame( 3, $this->slots( $this->run_main_loop() ) );
	}

	public function test_rewound_main_loop_prints_each_position_once(): void {
		$this->go_to( home_url( '/' ) );

		$first = $this->run_main_loop();
		rewind_posts();
		$second = $this->run_main_loop();

		$this->assertSame( 3, $this->slots( $first . $second ) );
	}

	public function test_secondary_loop_gets_nothing(): void {
		$this->go_to( home_url( '/' ) );

		$query = new \WP_Query( array( 'posts_per_page' => 10 ) );
		ob_start();
		while ( $query->have_posts() ) {
			$query->the_post();
			echo '[P]';
		}
		$html = (string) ob_get_clean();
		wp_reset_postdata();

		$this->assertSame( 0, $this->slots( $html ) );
	}

	public function test_feed_singular_and_admin_get_nothing(): void {
		$this->go_to( get_feed_link() );
		$this->assertTrue( is_feed() );
		$this->assertSame( 0, $this->slots( $this->run_main_loop() ), 'Feed.' );

		$post_id = self::factory()->post->create();
		$this->go_to( get_permalink( $post_id ) );
		$this->assertSame( 0, $this->slots( $this->run_main_loop() ), 'Singular.' );

		$this->go_to( home_url( '/' ) );
		set_current_screen( 'edit.php' );
		$html = $this->run_main_loop();
		set_current_screen( 'front' );
		$this->assertSame( 0, $this->slots( $html ), 'Admin.' );
	}

	public function test_fewer_posts_than_the_position_leaves_no_wrapper(): void {
		Settings_Helper::update( 'between_posts_every', 12 );
		$this->go_to( home_url( '/' ) );

		$this->assertStringNotContainsString( 'wbam-placement', $this->run_main_loop() );
	}

	private function post_template( bool $inherit ): \WP_Block {
		return new \WP_Block(
			array(
				'blockName'    => 'core/post-template',
				'attrs'        => array(),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			),
			array( 'query' => array( 'inherit' => $inherit ) )
		);
	}

	private function list_html( int $items ): string {
		$html = '<ul class="wp-block-post-template">';
		for ( $i = 1; $i <= $items; $i++ ) {
			// Core adds interactivity directives before class on enhanced pagination.
			$attrs = 2 === $i ? ' data-wp-key="post-template-item-2"' : '';
			$html .= '<li' . $attrs . ' class="wp-block-post post-' . $i . '">Item ' . $i . '</li>';
		}
		return $html . '</ul>';
	}

	public function test_block_post_template_inherit_gets_list_item_slots(): void {
		$this->go_to( home_url( '/' ) );

		$html = $this->placement->inject_into_post_template( $this->list_html( 7 ), array(), $this->post_template( true ) );

		$this->assertSame( 2, substr_count( $html, '<li class="wbam-placement wbam-placement-between-posts">' ), 'Seven items, every 3: after items 3 and 6.' );
		$this->assertMatchesRegularExpression( '#Item 3</li><li class="wbam-placement wbam-placement-between-posts">.*?</li><li class="wp-block-post post-4">#s', $html );
		$this->assertMatchesRegularExpression( '#Item 6</li><li class="wbam-placement wbam-placement-between-posts">.*?</li><li class="wp-block-post post-7">#s', $html );
	}

	public function test_block_post_template_without_inherit_is_untouched(): void {
		$this->go_to( home_url( '/' ) );
		$list = $this->list_html( 7 );

		$this->assertSame( $list, $this->placement->inject_into_post_template( $list, array(), $this->post_template( false ) ) );
	}
}
