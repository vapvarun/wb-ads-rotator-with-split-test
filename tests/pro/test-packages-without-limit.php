<?php
/**
 * An active per-view package with no view limit (allowed before 3.2.0) cannot
 * be bought: the owner is told, and nobody reads it as "no packages" or "$0.00".
 *
 * @package WBAM\Tests\Pro
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Sales_Blockers;
use WBAM_Pro\Core\Template_Loader;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Packages\Package_Manager;

/**
 * @group pro
 */
class Test_Packages_Without_Limit extends Pro_Test_Case {

	private function package( string $model, int $limit ): int {
		global $wpdb;
		$column  = 'cpm' === $model ? 'impressions_limit' : 'clicks_limit';
		$package = Package_Manager::get_instance()->create(
			array(
				'name'           => "Old $model",
				'pricing_model'  => $model,
				'price_per_unit' => 10,
				$column          => 1000,
				'status'         => 'active',
			)
		);
		$this->assertNotWPError( $package );
		// As an upgraded site has it: the manager refuses such a package today.
		$wpdb->update( $wpdb->prefix . 'wbam_packages', array( $column => $limit ? $limit : null ), array( 'id' => $package->id ) ); // phpcs:ignore WordPress.DB
		wp_cache_flush();
		return (int) $package->id;
	}

	private function row(): ?array {
		Sales_Blockers::reset();
		foreach ( Sales_Blockers::collect() as $row ) {
			if ( 'packages-without-limit' === $row['id'] ) {
				return $row;
			}
		}
		return null;
	}

	public function set_up(): void {
		parent::set_up();
		global $wpdb;
		$wpdb->query( "UPDATE {$wpdb->prefix}wbam_packages SET status = 'inactive'" ); // phpcs:ignore WordPress.DB
		wp_cache_flush();
	}

	public function test_the_owner_sees_one_row_until_every_package_has_a_limit(): void {
		$this->package( 'cpm', 1000 );
		$this->assertNull( $this->row(), 'A capped package is fine.' );

		$cpm = $this->package( 'cpm', 0 );
		$this->package( 'cpc', 0 );
		$row = $this->row();
		$this->assertStringStartsWith( '2 packages', $row['message'] );
		$this->assertStringContainsString( 'page=wbam-packages&status=active', $row['action_url'] );
		$this->assertSame( wbam_format_price( 10 ) . ' per 1,000 views, no limit set', wbam_format_package_terms( Package_Manager::get_instance()->get( $cpm ) ) );

		global $wpdb;
		$wpdb->query( "UPDATE {$wpdb->prefix}wbam_packages SET impressions_limit = 1000, clicks_limit = 1000" ); // phpcs:ignore WordPress.DB
		wp_cache_flush();
		$this->assertNull( $this->row() );
	}

	public function test_the_advertiser_reads_why_there_is_nothing_to_buy(): void {
		$user = self::factory()->user->create();
		$GLOBALS['wp_styles'] = null; // The editor needs core's own styles.
		wp_set_current_user( $user );
		$advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );
		$form       = static function () use ( $advertiser ) {
			return Template_Loader::get_template(
				'portal/ad-form',
				array(
					'advertiser' => $advertiser,
					'ad_id'      => 0,
					'is_edit'    => false,
				)
			);
		};

		$this->assertStringContainsString( 'No packages are available yet', $form(), 'No active package at all: the text stays.' );

		$this->package( 'cpm', 0 );
		$html = $form();
		$this->assertStringContainsString( 'Ad packages are being updated', $html );
		$this->assertStringNotContainsString( 'No packages are available yet', $html );
		$this->assertStringContainsString( 'No packages are for sale right now', $html );
		$this->assertStringNotContainsString( '<form', $html, 'No form nobody can finish.' );

		// Where ads need no package (here a managed account) the form stays.
		$advertiser->billing_mode = 'managed';
		$html                     = $form();
		$this->assertStringContainsString( '<form', $html );
		$this->assertStringNotContainsString( 'No packages are for sale right now', $html );
		$advertiser->billing_mode = 'self';

		$this->package( 'cpm', 1000 );
		$this->assertStringContainsString( '<form', $form(), 'One package to buy is enough.' );
	}
}
