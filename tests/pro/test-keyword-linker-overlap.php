<?php
/**
 * Overlapping auto-link keywords give one link each, never a link inside a
 * link or inside another tag's attribute.
 *
 * @package WBAM\Tests\Pro
 */

namespace WBAM\Tests\Pro;

use WBAM\Modules\Links\Link_Manager;
use WBAM_Pro\Modules\Links\Keyword_Linker;
use WBAM_Pro\Modules\Links\Link_Manager_Pro;

/**
 * @group pro
 */
class Test_Keyword_Linker_Overlap extends Pro_Test_Case {

	/**
	 * @param array<string,int> $keywords Keyword => priority.
	 * @param string            $content  Article text.
	 */
	private function article( array $keywords, string $content ): string {
		foreach ( $keywords as $keyword => $priority ) {
			$link = Link_Manager::get_instance()->create(
				array(
					'name'             => $keyword,
					'slug'             => sanitize_title( $keyword ) . '-offer',
					'destination_url'  => 'https://example.com/' . sanitize_title( $keyword ),
					'cloaking_enabled' => 1,
					'status'           => 'active',
				)
			);
			$this->assertNotWPError( $link );
			Link_Manager_Pro::get_instance()->add_keyword(
				array(
					'link_id'  => is_object( $link ) ? $link->id : (int) $link,
					'keyword'  => $keyword,
					'priority' => $priority,
				)
			);
		}

		$linker = ( new \ReflectionClass( Keyword_Linker::class ) )->newInstanceWithoutConstructor();
		( new \ReflectionProperty( $linker, 'manager' ) )->setValue( $linker, Link_Manager_Pro::get_instance() );

		$this->go_to( get_permalink( self::factory()->post->create() ) );
		the_post();
		return $linker->process_content( $content );
	}

	public function test_a_keyword_inside_another_gives_one_link(): void {
		$html = $this->article(
			array(
				'camp stove' => 20,
				'stove'      => 5,
			),
			'<p>Take a camp stove along. A stove is heavy. <img src="x.jpg" alt="my stove"></p>'
		);

		$this->assertSame( 2, substr_count( $html, '<a ' ) );
		$this->assertStringContainsString( '>camp stove</a>', $html );
		$this->assertStringContainsString( 'A <a ', $html );
		$this->assertStringContainsString( 'alt="my stove"', $html );
		$this->assertSame( 'Take a camp stove along. A stove is heavy.', trim( wp_strip_all_tags( $html ) ) );
		$this->assertStringNotContainsString( 'WBAM_PROTECTED', $html );
	}

	public function test_the_higher_priority_wins_the_overlap(): void {
		$html = $this->article(
			array(
				'camp stove' => 5,
				'stove'      => 20,
			),
			'<p>Take a camp stove along.</p>'
		);

		$this->assertSame( 1, substr_count( $html, '<a ' ) );
		$this->assertStringContainsString( 'camp <a ', $html );
	}
}
