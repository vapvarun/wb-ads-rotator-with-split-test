<?php
/**
 * First-run journey (card 10578839097): the Free wizard's Ready step names
 * placements in plain words and the sample names match step 2; the clear
 * button takes the caller's classes.
 *
 * @package WB_Ad_Manager
 */

class Test_First_Run_Journey extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	private function sample( $title, array $placements ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'   => 'wbam-ad',
				'post_status' => 'publish',
				'post_title'  => $title,
			)
		);
		update_post_meta( $id, '_wbam_sample_ad', true );
		update_post_meta( $id, '_wbam_placements', $placements );
		return $id;
	}

	public function test_ready_step_names_placements_not_slugs(): void {
		add_filter(
			'wbam_get_placements',
			static function ( $placements ) {
				$placements['header'] = array( 'name' => 'Header' );
				return $placements;
			}
		);
		$this->sample( 'Sample header banner', array( 'header' ) );

		$method = new ReflectionMethod( \WBAM\Admin\Setup_Wizard::class, 'render_sample_places' );
		ob_start();
		$method->invoke( null );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Sample header banner', $html );
		$this->assertDoesNotMatchRegularExpression( '/<\/strong>: header\b/', $html, 'A raw slug, not the placement name.' );
	}

	public function test_sample_titles_are_sentence_case_and_match_step_two(): void {
		$definitions = \WBAM\Admin\Setup_Wizard::sample_ad_definitions();
		foreach ( $definitions as $definition ) {
			$words = explode( ' ', $definition['title'] );
			array_shift( $words );
			foreach ( $words as $word ) {
				$this->assertSame( strtolower( $word ), $word, $definition['title'] . ' is Title Case.' );
			}
		}

		ob_start();
		( new ReflectionClass( \WBAM\Admin\Setup_Wizard::class ) )->newInstanceWithoutConstructor()->step_sample();
		$html = (string) ob_get_clean();
		foreach ( $definitions as $definition ) {
			$this->assertStringContainsString( '<strong>' . esc_html( $definition['title'] ) . '</strong>', $html );
		}
		$this->assertStringNotContainsString( 'Text ad', $html, 'The sidebar sample is a rich content ad.' );
	}

	public function test_empty_placement_block_explains_itself_in_the_editor_only(): void {
		$render = static function () {
			$attributes = array( 'placementId' => 'nosuchslot' );
			ob_start();
			include WBAM_PATH . 'blocks/wb-ad-placement/render.php';
			return (string) ob_get_clean();
		};

		$this->assertSame( '', $render(), 'Outside the editor preview: nothing.' );

		$_GET['wbam_preview'] = '1';
		$html                 = $render();
		unset( $_GET['wbam_preview'] );
		$this->assertStringContainsString( 'Choose a placement in the block settings.', $html );

		wp_set_current_user( 0 );
		$_GET['wbam_preview'] = '1';
		$this->assertSame( '', $render(), 'Visitors never get the hint.' );
		unset( $_GET['wbam_preview'] );
	}

	public function test_one_reminder_notice_at_a_time(): void {
		update_option( 'wbam_purge_cache_notice', 1 );
		delete_option( 'wbam_setup_complete' );
		delete_option( 'wbam_setup_dismissed' );
		set_current_screen( 'edit-wbam-ad' );

		// Free hooks these on is_admin() requests only (Plugin::init_components); the
		// test boot is not one, so hook them as an admin request does. Undone at tear_down.
		( new \WBAM\Admin\Notice_Suppressor() )->init();
		( new \WBAM\Admin\Setup_Wizard() )->init();
		add_action( 'admin_notices', array( \WBAM\Admin\Admin::get_instance(), 'render_purge_cache_notice' ) );

		ob_start();
		do_action( 'admin_notices' );
		$html = (string) ob_get_clean();
		set_current_screen( 'front' );

		// Each notice's class attribute once; the setup notice's own script names its class again.
		$shown = preg_match_all( '/wbam-setup-notice is-dismissible"|wbam-next-step-banner"|Purge your page cache/', $html );
		$this->assertSame( 1, $shown, 'Setup, next step and purge cache all want to show; one does.' );
		$this->assertStringNotContainsString( 'Purge your page cache', $html, 'The leftover reminder waits its turn.' );
	}

	public function test_widget_form_has_no_one_option_select(): void {
		$engine = \WBAM\Modules\Placements\Placement_Engine::get_instance();
		$owner  = array_filter( array_keys( $engine->get_placements() ), array( \WBAM\Modules\Placements\Placement_Engine::class, 'is_placed_by_owner' ) );
		ob_start();
		( new \WBAM\Modules\Placements\WBAM_Ad_Widget() )->form( array() );
		$html = (string) ob_get_clean();

		$this->assertStringNotContainsString( 'Title (optional):', $html );
		if ( 1 === count( $owner ) ) {
			$this->assertStringNotContainsString( '[placement]" >', $html );
			$this->assertStringContainsString( 'Rotates the ads that have the Sidebar widget placement ticked.', $html );
			$this->assertSame( 1, substr_count( $html, '<select' ), 'Only the Ad picker is a list.' );
		}
	}

	public function test_clear_button_takes_the_callers_classes(): void {
		update_option( 'wbam_demo_data_ids', array( 'ads' => array( 1, 2 ) ), false );
		ob_start();
		\WBAM\Admin\Demo_Data_Cleaner::render_clear_button( 'Remove sample ads', 'wbam-setup-wizard-btn wbam-setup-wizard-btn--secondary' );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'class="wbam-setup-wizard-btn wbam-setup-wizard-btn--secondary"', $html );
	}

	public function test_block_theme_ready_step_gives_the_site_editor_next_step_in_step_two_order(): void {
		$original = get_stylesheet();
		switch_theme( 'twentytwentyfive' );
		$first  = $this->sample( 'Sample header banner', array( 'header' ) );
		$widget = $this->sample( 'Sample sidebar ad', array( 'widget' ) );
		// Same post date for both, as the wizard creates them in one request.
		wp_update_post( array( 'ID' => $first, 'post_date' => '2026-01-01 00:00:00' ) );
		wp_update_post( array( 'ID' => $widget, 'post_date' => '2026-01-01 00:00:00' ) );

		$method = new ReflectionMethod( \WBAM\Admin\Setup_Wizard::class, 'render_sample_places' );
		ob_start();
		$method->invoke( null );
		$html = (string) ob_get_clean();
		switch_theme( $original );

		$this->assertStringContainsString( 'site-editor.php', $html, 'A block theme has no sidebar, so the line says where to add the block.' );
		$this->assertStringContainsString( 'add the WB Ad block', $html );
		$this->assertStringNotContainsString( 'no WB Ad widget or WB Ad Placement block is placed', $html, 'The next step, not only the reason.' );
		$this->assertLessThan( strpos( $html, 'Sample sidebar ad' ), strpos( $html, 'Sample header banner' ), 'Step 2 order, stable between loads.' );
	}

	public function test_ad_list_and_first_run_say_add_new_ad_like_the_menu(): void {
		set_current_screen( 'edit-wbam-ad' );
		ob_start();
		( new ReflectionClass( \WBAM\Admin\Admin::class ) )->newInstanceWithoutConstructor()->render_core_screen_header();
		$html = (string) ob_get_clean();
		set_current_screen( 'front' );

		$this->assertStringContainsString( '>Add New Ad</a>', $html );
		$this->assertSame( 'Add New Ad', get_post_type_object( 'wbam-ad' )->labels->add_new );
	}

	public function test_widget_uses_the_blocks_registered_title(): void {
		$block = json_decode( (string) file_get_contents( WBAM_PATH . 'blocks/wb-ad/block.json' ), true );
		$this->assertSame( $block['title'], ( new \WBAM\Modules\Placements\WBAM_Ad_Widget() )->name );
	}
}
