<?php
/**
 * Custom Fields rebuild: a field's key locks once a listing stores a value
 * under it, a field scoped to a parent category shows on its children and
 * nowhere else, and every submit door enforces required fields and drops
 * unknown keys.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Modules\Classifieds\Classified_Manager;
use WBAM_Pro\Modules\CustomFields\Custom_Field_Manager;

class Test_Custom_Fields_Rebuild extends Pro_Test_Case {

	private Custom_Field_Manager $m;

	public function set_up(): void {
		parent::set_up();
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->prefix}wbam_custom_field_definitions" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->m = Custom_Field_Manager::get_instance();
	}

	private function cat( string $name, int $parent = 0 ): int {
		return (int) wp_insert_term( $name . wp_generate_password( 4, false ), Classified_Manager::TAXONOMY_CATEGORY, array( 'parent' => $parent ) )['term_id'];
	}

	public function test_key_locks_once_a_listing_stores_a_value(): void {
		global $wpdb;
		$id = (int) $this->m->save_field( array( 'field_key' => 'make', 'field_label' => 'Make' ) );

		// No values yet: the key can still change.
		$this->assertSame( $id, $this->m->save_field( array( 'id' => $id, 'field_key' => 'brand', 'field_label' => 'Brand' ) ) );

		$wpdb->insert( $wpdb->prefix . 'wbam_classified_meta', array( 'classified_id' => 999, 'meta_key' => 'brand', 'meta_value' => 'Toyota' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( array( 'brand' => 1 ), $this->m->value_counts( array( 'brand' ) ) );

		$locked = $this->m->save_field( array( 'id' => $id, 'field_key' => 'maker', 'field_label' => 'Maker' ) );
		$this->assertWPError( $locked );
		$this->assertSame( 'wbam_custom_field_key_locked', $locked->get_error_code() );

		// A label rename on the same key is fine, so saved values survive it.
		$this->assertSame( $id, $this->m->save_field( array( 'id' => $id, 'field_key' => 'brand', 'field_label' => 'Car brand' ) ) );
		$this->assertSame( 'Car brand', $this->m->get_field( $id )->field_label );

		$taken = $this->m->save_field( array( 'field_key' => 'brand', 'field_label' => 'Other' ) );
		$this->assertSame( 'wbam_custom_field_key_taken', $taken->get_error_code(), 'One key per field.' );
	}

	public function test_parent_scope_covers_children_only(): void {
		$vehicles = $this->cat( 'Vehicles' );
		$cars     = $this->cat( 'Cars', $vehicles );
		$fashion  = $this->cat( 'Fashion' );

		$this->m->save_field( array( 'field_key' => 'year', 'field_label' => 'Year', 'required' => 1, 'category_ids' => array( $vehicles ) ) );
		$this->m->save_field( array( 'field_key' => 'note', 'field_label' => 'Note' ) );

		$keys = static fn( array $fields ) => wp_list_pluck( $fields, 'field_key' );
		$this->assertSame( array( 'year', 'note' ), $keys( $this->m->get_fields( array( 'category_id' => $cars ) ) ), 'Parent scope reaches the child.' );
		$this->assertSame( array( 'note' ), $keys( $this->m->get_fields( array( 'category_id' => $fashion ) ) ), 'And nowhere else.' );

		$year = $this->m->get_fields( array( 'category_id' => $cars ) )[0];
		$this->assertContains( $cars, $this->m->expanded_category_ids( $year ), 'The form switch knows the child.' );

		// Required blocks submit for Cars; Fashion never asks for it; unknown keys are dropped.
		$this->assertSame( 'missing_custom_field', $this->m->validate_values( array( $cars ), array( 'note' => 'x' ) )->get_error_code() );
		$this->assertSame( array( 'note' => 'x' ), $this->m->validate_values( array( $fashion ), array( 'note' => 'x', 'year' => '1999', 'hack' => 'y' ) ) );
	}
}
