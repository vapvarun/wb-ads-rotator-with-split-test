<?php
/**
 * A public hook passes the same arguments on every path that fires it, and
 * the hooks gate fails when the generated developer reference is stale.
 *
 * wbam_link_clicked fired ($id, $link) from the REST track endpoint but only
 * ($id) from the redirect and AJAX paths, so a two-argument listener broke on
 * the most common click. The hooks gate passed while five Pro hooks were
 * missing from the generated page, because nothing compared the page with
 * what the generator would write.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\API\Links_API;
use WBAM\Modules\Links\Link;
use WBAM\Modules\Links\Link_Manager;

class Test_Hook_Call_Signatures extends \WP_UnitTestCase {

	private int $link_id = 0;

	/** @var array<int,array> */
	private array $fired = array();

	public function set_up(): void {
		parent::set_up();
		$this->link_id = (int) Link_Manager::get_instance()->create(
			array(
				'name'            => 'Signature link',
				'destination_url' => 'https://example.com/dest',
			)
		);
		$_SERVER['REQUEST_METHOD']  = 'GET';
		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 Chrome/120';
		add_action( 'wbam_link_clicked', array( $this, 'record' ), 10, 5 );
	}

	public function tear_down(): void {
		remove_action( 'wbam_link_clicked', array( $this, 'record' ), 10 );
		unset( $_SERVER['REQUEST_METHOD'], $_SERVER['HTTP_USER_AGENT'] );
		parent::tear_down();
	}

	public function record( ...$args ): void {
		$this->fired[] = $args;
	}

	private function assert_recorded_once( string $path ): void {
		global $wpdb;
		$this->assertSame( 1, (int) Link_Manager::get_instance()->get( $this->link_id )->click_count, $path . ': click_count +1.' );
		$this->assertSame( 1, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}wbam_link_clicks WHERE link_id = %d", $this->link_id ) ), $path . ': one click row.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	private function assert_fired_with_id_and_link( string $path ): void {
		$this->assertCount( 1, $this->fired, $path . ': fires once.' );
		$args = $this->fired[0];
		$this->assertCount( 2, $args, $path . ': ($id, $link).' );
		$this->assertSame( $this->link_id, (int) $args[0], $path . ': the link ID.' );
		$this->assertInstanceOf( Link::class, $args[1], $path . ': the Link.' );
		$this->assertSame( $this->link_id, (int) $args[1]->id, $path . ': the same link.' );
	}

	public function test_redirect_path_passes_the_link(): void {
		$link = Link_Manager::get_instance()->get( $this->link_id );
		Link_Manager::get_instance()->increment_clicks( $this->link_id, $link );
		$this->assert_fired_with_id_and_link( 'redirect' );
		$this->assert_recorded_once( 'redirect' );
	}

	public function test_ajax_path_without_a_loaded_link_still_passes_it(): void {
		Link_Manager::get_instance()->increment_clicks( $this->link_id );
		$this->assert_fired_with_id_and_link( 'ajax' );
		$this->assert_recorded_once( 'ajax' );
	}

	public function test_rest_path_passes_the_same_arguments(): void {
		$request = new \WP_REST_Request( 'POST', '/wbam/v1/links/' . $this->link_id . '/track' );
		$request->set_param( 'id', $this->link_id );
		$request->set_param( 'referrer', 'https://example.org/from' );
		( new Links_API() )->track_link_click( $request );
		$this->assert_fired_with_id_and_link( 'rest' );
		$this->assert_recorded_once( 'rest' );
		global $wpdb;
		$this->assertSame( 'https://example.org/from', $wpdb->get_var( $wpdb->prepare( "SELECT referrer FROM {$wpdb->prefix}wbam_link_clicks WHERE link_id = %d", $this->link_id ) ), 'rest: the referrer it was sent.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * The gate fails on a stale generated page and passes once the generator
	 * has run, for both the Free and the Pro copy of the scripts.
	 *
	 * @dataProvider plugin_roots
	 */
	public function test_hooks_gate_fails_on_a_stale_reference_page( string $root ): void {
		if ( ! is_file( $root . '/bin/check-hooks-documented.sh' ) ) {
			$this->markTestSkipped( 'Plugin not checked out next to this one: ' . $root );
		}

		$tmp = get_temp_dir() . 'wbam-hooks-gate-' . wp_generate_password( 8, false, false );
		mkdir( $tmp . '/bin/inc', 0777, true );
		mkdir( $tmp . '/includes', 0777, true );
		mkdir( $tmp . '/audit', 0777, true );
		mkdir( $tmp . '/docs/website/developer-guide', 0777, true );
		foreach ( array( 'bin/check-hooks-documented.sh', 'bin/check-hooks-documented.php', 'bin/generate-hooks-reference.php', 'bin/inc/hooks-scanner.php' ) as $file ) {
			copy( $root . '/' . $file, $tmp . '/' . $file );
		}
		file_put_contents( $tmp . '/audit/manifest.json', "{}\n" );
		$hook = static function ( string $name ): string {
			return "\t/**\n\t * Fires for the gate test (card 10579111511) \u{2014} on purpose.\n\t *\n\t * @param int|null \$id Something.\n\t */\n\tdo_action( '{$name}', \$id );\n";
		};
		file_put_contents( $tmp . '/includes/a.php', "<?php\n" . $hook( 'wbam_gate_one' ) );

		$gate = static function () use ( $tmp ): int {
			exec( 'bash ' . escapeshellarg( $tmp . '/bin/check-hooks-documented.sh' ) . ' 2>&1', $out, $code );
			return $code;
		};
		$generate = static function () use ( $tmp ): void {
			exec( 'php ' . escapeshellarg( $tmp . '/bin/generate-hooks-reference.php' ) . ' 2>&1' );
		};

		$generate();
		$this->assertSame( 0, $gate(), 'Freshly generated: the gate passes.' );

		$page = (string) file_get_contents( $tmp . '/docs/website/developer-guide/010-hooks-and-filters.md' );
		$this->assertStringContainsString( '| `wbam_gate_one` | `int\|null $id` | Fires for the gate test - on purpose. |', $page, 'Typed args, no card id, no em dash.' );
		$this->assertStringNotContainsString( "\u{2014}", $page );

		// A new documented hook, page not regenerated: the gate must fail.
		file_put_contents( $tmp . '/includes/b.php', "<?php\n" . $hook( 'wbam_gate_two' ) );
		exec( 'php ' . escapeshellarg( $tmp . '/bin/check-hooks-documented.php' ) . ' > /dev/null 2>&1', $unused, $docs_only );
		$this->assertSame( 1, $docs_only, 'Manifest out of sync is caught by the docblock check too.' );
		$this->assertSame( 1, $gate(), 'Stale page: the gate fails.' );

		$generate();
		$this->assertSame( 0, $gate(), 'Regenerated: the gate passes again.' );
		$this->assertStringContainsString( '`wbam_gate_two`', (string) file_get_contents( $tmp . '/docs/website/developer-guide/010-hooks-and-filters.md' ) );

		exec( 'rm -rf ' . escapeshellarg( $tmp ) );
	}

	public function plugin_roots(): array {
		$free = dirname( __DIR__, 2 );
		return array(
			'free' => array( $free ),
			'pro'  => array( dirname( $free ) . '/wb-ad-manager-pro' ),
		);
	}
}
