<?php
/**
 * One form layout for every member form.
 *
 * The member forms (Link Partnerships, Profile, Post classified, Create/Edit
 * ad, Request funds) take their widths, pairs and gaps from one component in
 * the free plugin's components.css. Each form's own stylesheet used to set
 * them too, so single fields were 400px next to full-width pairs, gaps ran
 * 15/20/22/25px and a hint floated 40px under its row. Card 10578491753.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

class Test_Member_Form_Layout extends Pro_Test_Case {

	/**
	 * Innermost rules of a stylesheet as [selector, declarations] pairs.
	 * Rules inside @media / @container come out too, without the wrapper.
	 *
	 * @param string $path Absolute path.
	 * @return array<int,array{0:string,1:string}>
	 */
	private function rules( string $path ): array {
		$css = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$css = preg_replace( '#/\*.*?\*/#s', '', $css );
		preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $css, $m, PREG_SET_ORDER );
		return array_map(
			static function ( $r ) {
				return array( trim( $r[1] ), $r[2] );
			},
			$m
		);
	}

	public function test_component_defines_pair_container_and_hint(): void {
		$css = (string) file_get_contents( WBAM_PATH . 'assets/css/components.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		$this->assertMatchesRegularExpression( '/\n\.wbam-form \{[^}]*container-type:\s*inline-size/', $css, 'The form is a size container.' );
		$this->assertMatchesRegularExpression( '/\n\.wbam-form \.wbam-form-row \{[^}]*margin:\s*0 0 var\(--wbam-form-gap\)/', $css, 'One field-to-field gap, set on the form.' );
		$this->assertMatchesRegularExpression( '/\n\.wbam-form \.wbam-form-row-half \{[^}]*display:\s*grid;[^}]*grid-template-columns:\s*repeat\(2, minmax\(0, 1fr\)\);[^}]*gap:\s*var\(--wbam-form-gap\)/', $css, 'A pair is a two-column grid with the form gap.' );
		$this->assertMatchesRegularExpression( '/@container \(max-width: 560px\) \{\s*\.wbam-form \.wbam-form-row-half \{\s*grid-template-columns:\s*minmax\(0, 1fr\);/', $css, 'A pair stacks under 560px of form width.' );
		$this->assertMatchesRegularExpression( '/\n\.wbam-form \.wbam-field-hint \{\s*margin:\s*var\(--wbam-space-1\) 0 0;/', $css, 'A hint sits directly under its field.' );
		$this->assertMatchesRegularExpression( '/inline-size:\s*100%;/', $css, 'Controls fill their field.' );
	}

	public function test_member_forms_set_no_row_width_or_margin_of_their_own(): void {
		// Stylesheet => selectors scoped to a member form (null: the whole file is one).
		$files = array(
			WBAM_PATH . 'assets/css/partnership-form.css'          => null,
			WBAM_PRO_PATH . 'assets/css/dashboard/links.css'       => null,
			WBAM_PRO_PATH . 'assets/css/dashboard/profile.css'     => null,
			WBAM_PRO_PATH . 'assets/css/classified.css'            => '/\.wbam-classified-form-wrap/',
			WBAM_PRO_PATH . 'assets/css/portal.css'                => '/\.wbam-(wizard-form|ad-wizard|request-funds)/',
		);
		// A selector that lands on a row, pair, field wrapper or hint.
		$row      = '/\.wbam-(form-row(-half|-inline)?|form-col|form-field|field-half|field-hint|field-help|profile-grid(--three)?|request-funds__(row|hint))\s*$/';
		$property = '/(^|;)\s*(margin[\w-]*|(min-|max-)?width|inline-size|gap|row-gap|column-gap|flex[\w-]*|grid-template-columns)\s*:/';

		// A hint inline after a checkbox's text, not under a field.
		$allowed = array( '.wbam-profile-emails .wbam-field-hint' );

		$found = array();
		foreach ( $files as $path => $scope ) {
			foreach ( $this->rules( $path ) as list( $selectors, $body ) ) {
				foreach ( array_map( 'trim', explode( ',', $selectors ) ) as $selector ) {
					if ( ! in_array( $selector, $allowed, true ) && ( null === $scope || preg_match( $scope, $selector ) ) && preg_match( $row, $selector ) && preg_match( $property, $body ) ) {
						$found[] = basename( $path ) . ': ' . $selector;
					}
				}
			}
		}
		$this->assertSame( array(), $found, 'Form rows take width and spacing from components.css only.' );
	}

	public function test_member_forms_use_the_component(): void {
		$forms = array(
			WBAM_PATH . 'includes/Modules/Links/class-partnership-form.php',
			WBAM_PRO_PATH . 'templates/portal/tabs/profile.php',
			WBAM_PRO_PATH . 'templates/portal/classified-form.php',
			WBAM_PRO_PATH . 'templates/classifieds/submit-form.php',
			WBAM_PRO_PATH . 'templates/portal/ad-form.php',
			WBAM_PRO_PATH . 'templates/portal/partials/request-funds.php',
		);
		foreach ( $forms as $path ) {
			$markup = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$this->assertMatchesRegularExpression( '/class="[^"]*\bwbam-form(?![\w-])/', $markup, basename( $path ) . ' renders a .wbam-form.' );
			$this->assertDoesNotMatchRegularExpression( '/wbam-(field-half|form-row-inline|profile-grid|field-help)\b/', $markup, basename( $path ) . ' uses the shared pair and hint classes.' );
		}
	}

	public function test_controls_draw_native_parts_for_a_dark_field(): void {
		$root   = dirname( __DIR__, 2 );
		$tokens = (string) file_get_contents( $root . '/assets/css/frontend-tokens.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertMatchesRegularExpression( '/--wbam-color-scheme:\s*light;/', $tokens );
		$this->assertMatchesRegularExpression( '/--wbam-color-scheme:\s*dark;/', $tokens, 'The dark block flips it (date picker icon on a dark field, card 10578491753).' );
		$components = (string) file_get_contents( $root . '/assets/css/components.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertMatchesRegularExpression( '/\.wbam-form input,\s*\.wbam-form select,\s*\.wbam-form textarea \{\s*color-scheme:\s*var\(--wbam-color-scheme/', $components );
	}
}
