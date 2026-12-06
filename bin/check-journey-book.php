<?php
/**
 * Journey-book gate (card 10579116540). The same file ships in Free and Pro.
 *
 * QA and developer self-checks start at docs/qa/JOURNEYS.md. This keeps the
 * book, the journey files, the coverage matrix, CORE_PATHS.md and
 * audit/escapes.json in step, in this repo and in the sibling repo of the
 * pair when its checkout is next to this one (or at WBAM_PAIR_DIR).
 *
 * Fails (exit 1) when:
 *   a. a journey file is not listed in the book, or the book lists a missing file;
 *   b. a coverage-matrix cell names no journey (J1, J2, ...);
 *   c. an audit/escapes.json row has no step tagged card:<id> in its journey's file;
 *   d. a CORE_PATHS.md row names no journey id;
 *   e. Free's and Pro's JOURNEYS.md differ.
 * A missing sibling checkout is a warning, not a failure (CI has one repo).
 *
 * Usage: php bin/check-journey-book.php
 *
 * @package WBAM
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.YodaConditions.NotYoda -- CLI tool, no WordPress loaded.

$root = dirname( __DIR__ );

/**
 * Which half of the pair a checkout is, or '' when it is neither.
 *
 * @param string $dir Plugin root.
 * @return string 'Pro', 'Free' or ''.
 */
function wbam_jb_side( $dir ) {
	if ( is_file( $dir . '/wb-ad-manager-pro.php' ) ) {
		return 'Pro';
	}
	if ( is_file( $dir . '/wb-ads-rotator-with-split-test.php' ) ) {
		return 'Free';
	}
	return '';
}

/**
 * Journey files on disk under audit/journeys, relative to the plugin root.
 *
 * @param string $dir Plugin root.
 * @return string[]
 */
function wbam_jb_files_on_disk( $dir ) {
	$found = array();
	if ( ! is_dir( $dir . '/audit/journeys' ) ) {
		return $found;
	}
	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir . '/audit/journeys', FilesystemIterator::SKIP_DOTS ) );
	foreach ( $it as $file ) {
		$name = $file->getFilename();
		if ( 'md' !== $file->getExtension() || 'README.md' === $name || '.template.md' === $name ) {
			continue;
		}
		$found[] = ltrim( str_replace( $dir, '', $file->getPathname() ), '/' );
	}
	sort( $found );
	return $found;
}

/**
 * Whether the journey file's step (a "### " heading containing $step) holds
 * a line tagged card:<id>.
 *
 * @param string $text Journey file.
 * @param string $step Step name from escapes.json, e.g. "6. Review and pay".
 * @param string $card Card id.
 * @return bool
 */
function wbam_jb_step_has_card( $text, $step, $card ) {
	foreach ( preg_split( '/^(?=### )/m', $text ) as $section ) {
		if ( 0 === strpos( $section, '### ' ) && false !== stripos( strtok( $section, "\n" ), $step ) && false !== strpos( $section, 'card:' . $card ) ) {
			return true;
		}
	}
	return false;
}

$side = wbam_jb_side( $root );
if ( '' === $side ) {
	fwrite( STDERR, "check-journey-book: not run from WB Ad Manager Free or Pro.\n" );
	exit( 1 );
}
$other   = 'Pro' === $side ? 'Free' : 'Pro';
$roots   = array( $side => $root );
// The sibling checkout: WBAM_PAIR_DIR, else next to this one under its repo
// or plugin folder name (CI checks Free out as wb-ads-rotator-with-split-test).
$candidates = getenv( 'WBAM_PAIR_DIR' ) ? array( (string) getenv( 'WBAM_PAIR_DIR' ) ) : ( 'Pro' === $side ? array( 'wb-ad-manager', 'wb-ads-rotator-with-split-test' ) : array( 'wb-ad-manager-pro' ) );
foreach ( $candidates as $candidate ) {
	$sibling = 0 === strpos( $candidate, '/' ) ? $candidate : dirname( $root ) . '/' . $candidate;
	if ( is_dir( $sibling ) && wbam_jb_side( $sibling ) === $other ) {
		$roots[ $other ] = realpath( $sibling );
		break;
	}
}

$fail = array();
$warn = array();

$book_path = $root . '/docs/qa/JOURNEYS.md';
if ( ! is_file( $book_path ) ) {
	fwrite( STDERR, "FAIL docs/qa/JOURNEYS.md is missing.\n" );
	exit( 1 );
}
$book = (string) file_get_contents( $book_path );

// The book's file list: "- Pro `audit/journeys/...md` J2".
$listed  = array(
	'Free' => array(),
	'Pro'  => array(),
);
$by_id   = array();
$in_list = false;
foreach ( preg_split( '/\R/', $book ) as $line ) {
	if ( preg_match( '/^## /', $line ) ) {
		$in_list = (bool) preg_match( '/^## Journey files\b/', $line );
		continue;
	}
	if ( $in_list && preg_match( '/^- (Free|Pro) `([^`]+)`(.*)$/', $line, $m ) ) {
		$listed[ $m[1] ][] = $m[2];
		preg_match_all( '/\bJ\d+\b/', $m[3], $ids );
		foreach ( $ids[0] as $id ) {
			$by_id[ $id ][] = array( $m[1], $m[2] );
		}
	}
}
if ( ! $listed['Free'] && ! $listed['Pro'] ) {
	$fail[] = 'a. JOURNEYS.md has no "## Journey files" list.';
}

// a. Listed files exist; files on disk are listed.
foreach ( $roots as $who => $dir ) {
	foreach ( $listed[ $who ] as $rel ) {
		if ( ! is_file( $dir . '/' . $rel ) ) {
			$fail[] = "a. JOURNEYS.md lists {$who} {$rel}, which does not exist.";
		}
	}
	foreach ( wbam_jb_files_on_disk( $dir ) as $rel ) {
		if ( ! in_array( $rel, $listed[ $who ], true ) ) {
			$fail[] = "a. {$who} {$rel} is not listed in JOURNEYS.md (## Journey files).";
		}
	}
}
if ( ! isset( $roots[ $other ] ) ) {
	$warn[] = "{$other} checkout not found next to this repo (set WBAM_PAIR_DIR): its files and the pair check were skipped.";
}

// b. Coverage matrix: every cell names a journey.
if ( ! preg_match( '/^## Coverage matrix.*?\R(.*?)(?=^## |\z)/ms', $book, $section ) ) {
	$fail[] = 'b. JOURNEYS.md has no "## Coverage matrix" table.';
} else {
	$rows = array_values( array_filter( preg_split( '/\R/', $section[1] ), static fn ( $l ) => 0 === strpos( trim( $l ), '|' ) ) );
	foreach ( array_slice( $rows, 2 ) as $row ) {
		$cells = array_map( 'trim', explode( '|', trim( trim( $row ), '|' ) ) );
		$label = array_shift( $cells );
		foreach ( $cells as $i => $cell ) {
			if ( ! preg_match( '/\bJ\d+\b/', $cell ) ) {
				$fail[] = 'b. Coverage matrix row "' . $label . '", column ' . ( $i + 2 ) . ' names no journey.';
			}
		}
	}
}

// c. Every escape has its card:<id> step in its journey's file.
$escapes_path = $root . '/audit/escapes.json';
if ( ! is_file( $escapes_path ) ) {
	$fail[] = 'c. audit/escapes.json is missing (use [] when there are none).';
} else {
	$escapes = json_decode( (string) file_get_contents( $escapes_path ), true );
	if ( ! is_array( $escapes ) ) {
		$fail[] = 'c. audit/escapes.json is not a JSON array.';
		$escapes = array();
	}
	foreach ( $escapes as $n => $row ) {
		$card    = isset( $row['card'] ) ? (string) $row['card'] : '';
		$journey = isset( $row['journey'] ) ? (string) $row['journey'] : '';
		if ( '' === $card || '' === $journey || empty( $row['step'] ) || empty( $row['check'] ) ) {
			$fail[] = "c. audit/escapes.json row {$n} needs card, journey, step and check.";
			continue;
		}
		if ( empty( $by_id[ $journey ] ) ) {
			$fail[] = "c. Escape {$card} names {$journey}, which JOURNEYS.md does not list.";
			continue;
		}
		$found   = false;
		$skipped = false;
		foreach ( $by_id[ $journey ] as list( $who, $rel ) ) {
			if ( ! isset( $roots[ $who ] ) ) {
				$skipped = true;
				continue;
			}
			if ( is_file( $roots[ $who ] . '/' . $rel ) && wbam_jb_step_has_card( (string) file_get_contents( $roots[ $who ] . '/' . $rel ), (string) $row['step'], $card ) ) {
				$found = true;
				break;
			}
		}
		if ( ! $found && $skipped ) {
			$warn[] = "c. Escape {$card} ({$journey}): its journey file is in the {$other} checkout, not checked.";
		} elseif ( ! $found ) {
			$fail[] = "c. Escape {$card} ({$journey} {$row['step']}) has no step tagged card:{$card} in its journey file.";
		}
	}
}

// d. Every CORE_PATHS row names a journey.
foreach ( $roots as $who => $dir ) {
	$core = $dir . '/docs/qa/CORE_PATHS.md';
	if ( ! is_file( $core ) ) {
		continue;
	}
	$col = -1;
	foreach ( preg_split( '/\R/', (string) file_get_contents( $core ) ) as $line ) {
		if ( 0 !== strpos( trim( $line ), '|' ) ) {
			$col = -1;
			continue;
		}
		$cells = array_map( 'trim', explode( '|', trim( trim( $line ), '|' ) ) );
		if ( -1 === $col ) {
			$col = (int) array_search( 'Journey', $cells, true );
			$col = $col > 0 ? $col : -2;
			continue;
		}
		if ( $col > 0 && preg_match( '/^\d+$/', $cells[0] ) && ! preg_match( '/\bJ\d+\b/', $cells[ $col ] ?? '' ) ) {
			$fail[] = "d. {$who} CORE_PATHS.md row {$cells[0]} names no journey id.";
		}
	}
}

// e. Free and Pro carry the same book.
if ( isset( $roots[ $other ] ) ) {
	$theirs = $roots[ $other ] . '/docs/qa/JOURNEYS.md';
	if ( ! is_file( $theirs ) ) {
		$fail[] = "e. {$other} has no docs/qa/JOURNEYS.md.";
	} elseif ( (string) file_get_contents( $theirs ) !== $book ) {
		$fail[] = "e. Free's and Pro's docs/qa/JOURNEYS.md differ: change both in the same release.";
	}
}

foreach ( $warn as $line ) {
	fwrite( STDERR, "WARN {$line}\n" );
}
if ( $fail ) {
	foreach ( $fail as $line ) {
		fwrite( STDERR, "FAIL {$line}\n" );
	}
	fwrite( STDERR, count( $fail ) . " journey-book problem(s). The book is docs/qa/JOURNEYS.md.\n" );
	exit( 1 );
}
echo 'OK: journey book, ' . count( $listed['Free'] ) . ' Free + ' . count( $listed['Pro'] ) . " Pro journey files, coverage, escapes, core paths and pair in step.\n";
exit( 0 );
