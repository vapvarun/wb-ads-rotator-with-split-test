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

	public function test_clear_button_takes_the_callers_classes(): void {
		update_option( 'wbam_demo_data_ids', array( 'ads' => array( 1, 2 ) ), false );
		ob_start();
		\WBAM\Admin\Demo_Data_Cleaner::render_clear_button( 'Remove sample ads', 'wbam-setup-wizard-btn wbam-setup-wizard-btn--secondary' );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'class="wbam-setup-wizard-btn wbam-setup-wizard-btn--secondary"', $html );
	}
}
