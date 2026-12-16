<?php
/**
 * CSS structure guard (card 10578582735), for Free and Pro together.
 *
 * Fails when, compared with audit/css-structure-baseline.json:
 *   1. a .wbam-* selector is defined in two source stylesheets (same media
 *      context) and that pair is not in the baseline;
 *   2. a stylesheet has more raw hex colours than its baseline (new files: 0).
 *      Only the free token files may hold raw colours;
 *   3. a stylesheet has more !important than its baseline (new files: 0);
 *   4. a stylesheet reads var(--wbam-*) with no fallback for a custom
 *      property that no stylesheet of either plugin defines (the declaration
 *      is dropped and the component silently loses its spacing or colour);
 *   5. an admin stylesheet caps a page wrap (`.wrap` or `.wbam-*-wrap`) with
 *      max-width. Admin screens are full width like WordPress's own lists; a
 *      form keeps its line length on its card (.wbam-card--form), never on
 *      the page. No baseline: the allowed count is zero (card 10578521932);
 *   6. a rule draws a thick left stripe (border-left / border-inline-start,
 *      3px or more) on a card, panel or notice. Owner decision 2026-12-05:
 *      it reads as decoration; status is a tint plus an icon plus words.
 *      Only the "you are here" markers of navigation may use one. No
 *      baseline: the allowed count is zero.
 *
 * The baseline only shrinks: run with --update after removing debt, never to
 * accept new debt.
 *
 * Usage: php bin/check-css-structure.php [--update] [--pro=<path to wb-ad-manager-pro>]
 *
 * @package WB_Ad_Manager
 */

$free_root = dirname( __DIR__ );
$pro_root  = dirname( $free_root ) . '/wb-ad-manager-pro';
$update    = false;
foreach ( array_slice( $argv, 1 ) as $arg ) {
	if ( '--update' === $arg ) {
		$update = true;
	} elseif ( 0 === strpos( $arg, '--pro=' ) ) {
		$pro_root = substr( $arg, 6 );
	}
}

$token_files = array( 'free:assets/css/frontend-tokens.css', 'free:assets/css/admin-tokens.css' );

/**
 * Source stylesheets: no .min.css, no generated -rtl.css.
 *
 * @param string $root  Plugin root.
 * @param string $label free|pro.
 * @return array<string,string> label path => absolute path.
 */
function wbam_css_sources( $root, $label ) {
	$out = array();
	if ( ! is_dir( $root . '/assets/css' ) ) {
		return $out;
	}
	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/assets/css', FilesystemIterator::SKIP_DOTS ) );
	foreach ( $it as $file ) {
		$path = $file->getPathname();
		if ( '.css' !== substr( $path, -4 ) || '.min.css' === substr( $path, -8 ) || '-rtl.css' === substr( $path, -8 ) ) {
			continue;
		}
		$out[ $label . ':' . substr( $path, strlen( $root ) + 1 ) ] = $path;
	}
	ksort( $out );
	return $out;
}

/**
 * Every .wbam-* selector with its at-rule context.
 *
 * @param string $css Stylesheet text.
 * @return string[] "context|selector" keys.
 */
function wbam_css_selectors( $css ) {
	$css   = preg_replace( '#/\*.*?\*/#s', '', $css );
	$keys  = array();
	$stack = array();
	$buf   = '';
	$len   = strlen( $css );
	for ( $i = 0; $i < $len; $i++ ) {
		$ch = $css[ $i ];
		if ( '{' === $ch ) {
			$head = trim( preg_replace( '/\s+/', ' ', $buf ) );
			$buf  = '';
			if ( '' !== $head && '@' === $head[0] ) {
				$stack[] = array( 'at', $head );
				continue;
			}
			$stack[] = array( 'rule', $head );
			$ctx     = implode( ' ', array_column( array_filter( $stack, static fn( $s ) => 'at' === $s[0] ), 1 ) );
			foreach ( explode( ',', $head ) as $sel ) {
				$sel = trim( $sel );
				if ( false !== strpos( $sel, '.wbam-' ) ) {
					$keys[ $ctx . '|' . $sel ] = true;
				}
			}
		} elseif ( '}' === $ch ) {
			array_pop( $stack );
			$buf = '';
		} elseif ( ';' === $ch && ( ! $stack || 'at' === end( $stack )[0] ) ) {
			$buf = '';
		} else {
			$buf .= $ch;
		}
	}
	return array_keys( $keys );
}

$files = wbam_css_sources( $free_root, 'free' ) + wbam_css_sources( $pro_root, 'pro' );

$owners  = array();
$hex     = array();
$imp     = array();
$defined = array();
$reads   = array();
foreach ( $files as $label => $path ) {
	$css = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- CLI tool.
	if ( preg_match_all( '/(--wbam-[a-z0-9-]+)\s*:/', $css, $m ) ) {
		$defined += array_fill_keys( $m[1], true );
	}
	// var(--wbam-x) closed straight away: no fallback.
	if ( preg_match_all( '/var\(\s*(--wbam-[a-z0-9-]+)\s*\)/', $css, $m ) ) {
		foreach ( array_unique( $m[1] ) as $name ) {
			$reads[ $label ][] = $name;
		}
	}
	// Token sheets only scope custom properties; they own no component.
	if ( ! in_array( $label, $token_files, true ) ) {
		foreach ( wbam_css_selectors( $css ) as $key ) {
			$owners[ $key ][] = $label;
		}
	}
	$plain = preg_replace( '#/\*.*?\*/#s', '', $css );
	if ( ! in_array( $label, $token_files, true ) ) {
		// Every hex in a declaration value (a colon run that ends in ; or }),
		// so an #id selector is not counted as a colour.
		$hex[ $label ] = 0;
		if ( preg_match_all( '/:([^;{}]*)(?=[;}])/', $plain, $vals ) ) {
			$hex[ $label ] = preg_match_all( '/#[0-9a-fA-F]{3,8}\b/', implode( ';', $vals[1] ) );
		}
	}
	$imp[ $label ] = substr_count( $plain, '!important' );
}

// Which pages load each file: the front end, wp-admin, or both. A copy in
// two files that load together is a live conflict; a copy across stacks is
// still debt (same name, two meanings). Both are ratcheted; the split only
// says which to fix first.
// Rule 6: a component components.css owns (its selectors' subject classes)
// is restyled only there. Any other file that targets one, by context
// (.wbam-x .wbam-btn) or through :where(), is listed; new ones fail.
$component_css   = (string) file_get_contents( $free_root . '/assets/css/components.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- CLI tool.
$subject_classes = static function ( $sel ) {
	// Drop spaces inside parentheses so :where(.a .b) stays one compound.
	$sel   = preg_replace_callback( '/\([^()]*\)/', static fn( $m ) => str_replace( ' ', '', $m[0] ), trim( $sel ) );
	$parts = preg_split( '/\s*[>+~]\s*|\s+/', $sel );
	preg_match_all( '/\.(wbam-[a-z0-9_-]+)/', (string) end( $parts ), $m );
	return $m[1];
};
$owned = array();
foreach ( wbam_css_selectors( $component_css ) as $key ) {
	$owned += array_fill_keys( $subject_classes( substr( $key, strpos( $key, '|' ) + 1 ) ), true );
}
$overrides = array();
foreach ( $owners as $key => $labels ) {
	if ( ! array_intersect_key( array_fill_keys( $subject_classes( substr( $key, strpos( $key, '|' ) + 1 ) ), true ), $owned ) ) {
		continue;
	}
	foreach ( $labels as $label ) {
		if ( 'free:assets/css/components.css' !== $label ) {
			$overrides[] = $label . ' ' . $key;
		}
	}
}
sort( $overrides );

$front_files = array( 'frontend', 'frontend-tokens', 'links-frontend', 'partnership-form', 'buddypress', 'classified', 'document', 'geolocation', 'portal', 'tokens' );
$shared      = array( 'components', 'lucide', 'toast' );
$stack_of    = static function ( $label ) use ( $front_files, $shared ) {
	$name = basename( substr( $label, strpos( $label, ':' ) + 1 ), '.css' );
	if ( in_array( $name, $shared, true ) ) {
		return 'both';
	}
	return ( in_array( $name, $front_files, true ) || false !== strpos( $label, '/dashboard/' ) || false !== strpos( $label, '/classifieds/' ) ) ? 'front' : 'admin';
};

// Rule 5: no max-width on an admin page wrap. Innermost rules only (a
// selector holds no brace or semicolon), so a wrap inside @media counts too.
$wrap_caps = array();
foreach ( $files as $label => $path ) {
	if ( 'front' === $stack_of( $label ) ) {
		continue;
	}
	$plain = preg_replace( '#/\*.*?\*/#s', '', (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- CLI tool.
	preg_match_all( '/([^{};]+)\{([^{}]*)\}/', $plain, $rules, PREG_SET_ORDER );
	foreach ( $rules as $rule ) {
		if ( ! preg_match( '/(^|;|\s)max-width\s*:/', $rule[2] ) ) {
			continue;
		}
		foreach ( explode( ',', $rule[1] ) as $sel ) {
			$sel = trim( $sel );
			if ( preg_match( '/^(\.wbam-admin\s+)?(\.wrap|\.wbam-[a-z0-9-]*-wrap)$/', $sel ) ) {
				$wrap_caps[] = $label . ' caps ' . $sel;
			}
		}
	}
}

// Rule 6: no thick left stripe outside navigation's selected-item markers.
$stripe_nav = '/\.wbam-(nav-item|settings-nav__link|thread-item|folder-item)\b/';
$stripes    = array();
foreach ( $files as $label => $path ) {
	$plain = preg_replace( '#/\*.*?\*/#s', '', (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- CLI tool.
	preg_match_all( '/([^{};]+)\{([^{}]*)\}/', $plain, $rules, PREG_SET_ORDER );
	foreach ( $rules as $rule ) {
		if ( ! preg_match( '/border-(left|inline-start)(-width)?\s*:[^;]*?\b([3-9]|[1-9]\d+)px/', $rule[2] ) ) {
			continue;
		}
		$selectors = array_filter( array_map( 'trim', explode( ',', $rule[1] ) ) );
		foreach ( $selectors as $sel ) {
			if ( ! preg_match( $stripe_nav, $sel ) ) {
				$stripes[] = $label . ' ' . $sel;
			}
		}
	}
}

$dupes = array();
$live  = 0;
foreach ( $owners as $key => $labels ) {
	if ( count( $labels ) > 1 ) {
		$dupes[] = $key . '  [' . implode( ', ', $labels ) . ']';
		$stacks  = array_count_values( array_map( $stack_of, $labels ) );
		$both    = $stacks['both'] ?? 0;
		if ( ( $stacks['front'] ?? 0 ) + $both > 1 || ( $stacks['admin'] ?? 0 ) + $both > 1 ) {
			++$live;
		}
	}
}
sort( $dupes );

$undefined = array();
foreach ( $reads as $label => $names ) {
	foreach ( $names as $name ) {
		if ( ! isset( $defined[ $name ] ) ) {
			$undefined[] = $label . ' reads ' . $name;
		}
	}
}
sort( $undefined );

$baseline_file = $free_root . '/audit/css-structure-baseline.json';
$current       = array(
	'duplicates' => $dupes,
	'undefined'  => $undefined,
	'hex'        => array_filter( $hex ),
	'important'  => array_filter( $imp ),
	'components' => $overrides,
);

if ( $update ) {
	file_put_contents( $baseline_file, json_encode( $current, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- CLI tool.
	printf( "CSS baseline written: %d duplicate selectors, %d undefined vars, %d raw hex, %d !important, %d component restyles.\n", count( $dupes ), count( $undefined ), array_sum( $hex ), array_sum( $imp ), count( $overrides ) );
	exit( 0 );
}

$baseline = is_file( $baseline_file ) ? json_decode( (string) file_get_contents( $baseline_file ), true ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions -- CLI tool.
$baseline = is_array( $baseline ) ? $baseline : array();
$errors   = array();

foreach ( array_diff( $dupes, (array) ( $baseline['duplicates'] ?? array() ) ) as $new ) {
	$errors[] = 'Duplicate selector (define it in one file): ' . $new;
}
foreach ( array_diff( $overrides, (array) ( $baseline['components'] ?? array() ) ) as $new ) {
	$errors[] = 'Component restyled outside components.css (style it there, or add a modifier class): ' . $new;
}
foreach ( array_diff( $undefined, (array) ( $baseline['undefined'] ?? array() ) ) as $new ) {
	$errors[] = 'Undefined custom property (define it in a token file or add a fallback): ' . $new;
}
foreach ( array( 'hex' => 'raw hex colours (use a token)', 'important' => '!important' ) as $kind => $what ) {
	foreach ( $current[ $kind ] as $label => $count ) {
		$allowed = (int) ( $baseline[ $kind ][ $label ] ?? 0 );
		if ( $count > $allowed ) {
			$errors[] = sprintf( '%s: %d %s, baseline %d.', $label, $count, $what, $allowed );
		}
	}
}

foreach ( $wrap_caps as $cap ) {
	$errors[] = 'Admin page wrap with max-width (admin screens are full width): ' . $cap;
}

foreach ( $stripes as $stripe ) {
	$errors[] = 'Thick left stripe (use a 1px border, or a tint plus an icon for status): ' . $stripe;
}

if ( $errors ) {
	fwrite( STDERR, "CSS structure check failed:\n  " . implode( "\n  ", $errors ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- CLI tool.
	exit( 1 );
}

printf( "CSS structure OK: %d duplicate selectors (%d in files that load together), %d undefined vars, %d raw hex, %d !important, %d component restyles (baseline only shrinks).\n", count( $dupes ), $live, count( $undefined ), array_sum( $hex ), array_sum( $imp ), count( $overrides ) );
