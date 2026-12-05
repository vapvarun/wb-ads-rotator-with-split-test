<?php
/**
 * QA matrix C17 (bounce): a CSV row whose link_type the plugin does not know
 * was saved as "affiliate" without a word. It is a failed row now, named
 * with its value and the accepted ones.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\Links\Link_Importer;

class Test_Link_Import_Unknown_Type extends Pro_Test_Case {

	public function test_unknown_type_is_a_row_error(): void {
		$file = wp_tempnam( 'links.csv' );
		file_put_contents( $file, "name,destination_url,link_type\nGood,https://good.example.com/,paid_link\nTypo,https://typo.example.com/,afiliate\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		$results = Link_Importer::get_instance()->import_csv( $file );
		unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		$this->assertSame( 1, $results['imported'] );
		$this->assertCount( 1, $results['errors'] );
		$this->assertStringContainsString( 'Row 3: Unknown link type "afiliate"', $results['errors'][0] );
	}
}
