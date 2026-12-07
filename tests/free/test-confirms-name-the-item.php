<?php
/**
 * Every per-item confirm names the item it acts on (QA class: "confirms and
 * notices that don't name the item" bounced four cards). Scans Free and Pro
 * for confirm strings with no %s placeholder. A confirm that is genuinely
 * not about one row (remove all demo data, a fallback default, a dialog that
 * lists the item in its own rows) is allowed by its exact text below, with
 * the reason.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

class Test_Confirms_Name_The_Item extends \WP_UnitTestCase {

	/**
	 * Reviewed confirms that are not about a single row.
	 *
	 * @var array<string, string> text => reason
	 */
	private const ALLOWED = array(
		'Remove all sample content? Your real content will not be touched. This cannot be undone.' => 'site-wide action',
		'Delete this item?'                         => 'toast.js fallback when a caller passes no text',
		'Are you sure?'                             => 'generic key used for the uninstall-data setting, not a row',
		'Are you sure you want to deactivate this license?' => 'one licence per plugin',
		'Update this link to use the redirect URL?' => 'asked inside the one link being edited',
		'Subscribe to this plan?'                   => 'dialog headline; the plan name is a row in the dialog',
		'Switch your plan?'                         => 'dialog headline; both plan names are rows in the dialog',
		'Reactivate this subscription? Your current paid period picks back up with no extra charge.' => 'a member has one subscription',
		'Subscribe'                                 => 'confirm button label, not a confirm text',
		'Switch plan'                               => 'confirm button label, not a confirm text',
		'Mark this item as sold?'                   => 'seller card 10578838932 owns this string (in progress)',
		'Are you sure you want to delete this package?' => 'pending: class-pro-admin.php is mid-edit by another writer',
	);

	public function test_per_item_confirms_name_the_item(): void {
		$roots = array( dirname( __DIR__, 2 ) );
		if ( defined( 'WBAM_PRO_PATH' ) ) {
			$roots[] = rtrim( WBAM_PRO_PATH, '/' );
		}
		$patterns = array(
			"/data-wbam-confirm=\"[^\"]*?(?:esc_attr__|esc_attr\\(\\s*__)\\(\\s*'([^']*)'/",
			"/'confirm[A-Za-z_]*'\\s*=>\\s*(?:esc_html__|__)\\(\\s*'([^']*)'/",
			// A confirm built with sprintf over several lines: "Delete this X?" with no name.
			"/(?:esc_attr__|esc_html__|__)\\(\\s*'((?:Delete|Remove|Dismiss|Trash) this [^']*\\?[^']*)'/",
		);
		$bad = array();
		foreach ( $roots as $root ) {
			$it = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . '/includes' ) );
			$files = iterator_to_array( $it );
			if ( is_dir( $root . '/templates' ) ) {
				$files = array_merge( $files, iterator_to_array( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . '/templates' ) ) ) );
			}
			foreach ( $files as $file ) {
				if ( 'php' !== $file->getExtension() ) {
					continue;
				}
				foreach ( file( $file->getPathname() ) as $n => $line ) {
					foreach ( $patterns as $pattern ) {
						if ( ! preg_match_all( $pattern, $line, $m ) ) {
							continue;
						}
						foreach ( $m[1] as $text ) {
							if ( false !== strpos( $text, '%' ) || false !== strpos( $line, 'sprintf' ) || isset( self::ALLOWED[ $text ] ) ) {
								continue;
							}
							$bad[] = basename( $file->getPathname() ) . ':' . ( $n + 1 ) . ' ' . $text;
						}
					}
				}
			}
		}
		$this->assertSame( array(), $bad, "Confirms that don't name their item:\n" . implode( "\n", $bad ) );
	}

	/**
	 * The same rule for the confirm texts written in the portal and admin
	 * scripts, fallbacks included (QA round 3: the portal's ad delete
	 * fallback "Delete this ad permanently?" named nothing).
	 */
	public function test_script_confirms_name_the_item(): void {
		$roots = array( dirname( __DIR__, 2 ) );
		if ( defined( 'WBAM_PRO_PATH' ) ) {
			$roots[] = rtrim( WBAM_PRO_PATH, '/' );
		}
		$patterns = array(
			// A literal handed to confirm() / wbamToast.confirm().
			"/confirm\\(\\s*'([^']*)'/",
			// A fallback or literal that asks about "this" one row.
			"/'((?:Delete|Remove|Dismiss|Trash|Cancel|Reject|Approve) this [^']*\\?[^']*)'/",
		);
		$bad = array();
		foreach ( $roots as $root ) {
			foreach ( (array) glob( $root . '/assets/js/*.js' ) as $file ) {
				if ( str_ends_with( $file, '.min.js' ) ) {
					continue;
				}
				foreach ( file( $file ) as $n => $line ) {
					foreach ( $patterns as $pattern ) {
						if ( ! preg_match_all( $pattern, $line, $m ) ) {
							continue;
						}
						foreach ( $m[1] as $text ) {
							if ( '' === $text || false !== strpos( $text, '%' ) || isset( self::ALLOWED[ $text ] ) ) {
								continue;
							}
							$bad[] = basename( $file ) . ':' . ( $n + 1 ) . ' ' . $text;
						}
					}
				}
			}
		}
		$this->assertSame( array(), $bad, "Script confirms that don't name their item:\n" . implode( "\n", $bad ) );
	}

	/**
	 * A row action that approves, deletes or trashes asks first (QA: an
	 * Approve with no confirm sent a submission live by accident). A link
	 * that opens a form (reject with a reason) is its own confirm step.
	 */
	/**
	 * Row actions that open their own confirm screen instead of a dialog.
	 */
	private const ROW_OPENS_A_CONFIRM_SCREEN = array(
		'class-advertisers-list-table.php approve_advertiser' => 'opens the advertiser page at its Approve form, with the billing mode (card 10579127496)',
		'class-advertisers-list-table.php delete'             => 'opens the warning screen: what runs and is held, then Delete (card 10579127496)',
	);

	public function test_destructive_row_actions_ask_first(): void {
		$roots = array( dirname( __DIR__, 2 ) );
		if ( defined( 'WBAM_PRO_PATH' ) ) {
			$roots[] = rtrim( WBAM_PRO_PATH, '/' );
		}
		$bad = array();
		foreach ( $roots as $root ) {
			foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . '/includes' ) ) as $file ) {
				if ( 'php' !== $file->getExtension() ) {
					continue;
				}
				$lines = file( $file->getPathname() );
				foreach ( $lines as $n => $line ) {
					if ( ! preg_match( "/\\\$actions\\[\\s*'((?:approve|delete|trash)[a-z_]*)'\\s*\\]\\s*=\\s*sprintf\\(/", $line, $m ) ) {
						continue;
					}
					$format = $line . ( $lines[ $n + 1 ] ?? '' );
					if ( false === strpos( $format, 'data-wbam-confirm' ) && false === strpos( $format, '<button' ) && ! isset( self::ROW_OPENS_A_CONFIRM_SCREEN[ basename( $file->getPathname() ) . ' ' . $m[1] ] ) ) {
						$bad[] = basename( $file->getPathname() ) . ':' . ( $n + 1 ) . ' ' . $m[1];
					}
				}
			}
		}
		$this->assertSame( array(), $bad, "Approve/delete row actions with no confirm:\n" . implode( "\n", $bad ) );
	}

	/**
	 * A delete dialog's button says Delete, never the generic "Yes, proceed"
	 * (QA round 6): toast.js gives every danger confirm and every
	 * data-wbam-confirm link that default, and each delete call is a danger one.
	 */
	public function test_delete_dialogs_say_delete(): void {
		$toast = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/toast.js' );
		$this->assertStringContainsString( "'error' === options.type ? __( 'Delete'", $toast );
		$this->assertStringContainsString( "label.length <= 30 ? label : undefined", $toast );

		$roots = array( dirname( __DIR__, 2 ) );
		if ( defined( 'WBAM_PRO_PATH' ) ) {
			$roots[] = rtrim( WBAM_PRO_PATH, '/' );
		}
		$bad = array();
		foreach ( $roots as $root ) {
			foreach ( (array) glob( $root . '/assets/js/*.js' ) as $file ) {
				// admin-placement-settings.js asks before a setting is ticked (delete data on uninstall), not a delete.
				if ( str_ends_with( $file, '.min.js' ) || str_ends_with( $file, 'toast.js' ) || str_ends_with( $file, 'admin-placement-settings.js' ) ) {
					continue;
				}
				$lines = file( $file );
				foreach ( $lines as $n => $line ) {
					if ( false === strpos( $line, 'wbamToast.confirm(' ) || ! preg_match( '/delete/i', $line ) ) {
						continue;
					}
					$call = implode( '', array_slice( $lines, $n, 30 ) );
					if ( ! preg_match( "/type:\\s*'error'|confirmText/", $call ) ) {
						$bad[] = basename( $file ) . ':' . ( $n + 1 );
					}
				}
			}
		}
		$this->assertSame( array(), $bad, "Delete confirms without a Delete button:\n" . implode( "\n", $bad ) );
	}
}
