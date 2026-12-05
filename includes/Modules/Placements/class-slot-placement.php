<?php
/**
 * Owner-named placement ("Top Sidebar", "Bottom Sidebar").
 *
 * A placement the site owner names and sizes on Settings > Ads & Display, so
 * two positions in one sidebar can be sold separately (card 10371281720).
 * It shows nothing by itself: it renders only where a WB Ad widget is set to
 * rotate it, or where the WB Ad Placement block is set to it. Being a real
 * placement, everything that reads the placement registry (packages, the
 * advertiser placement step, the size map, the block, the matrix) gets it
 * with no code of its own.
 *
 * Stored as one key, `ad_slots`, inside the `wbam_settings` option:
 * `{ "<slug>": { "name": "Top Sidebar", "shape": "box" } }`. The id is
 * `slot_<slug>`, made once from the first name, so a rename changes only the
 * label and every ad, package and widget keeps working.
 *
 * @package WB_Ad_Manager
 * @since   3.2.0
 */

namespace WBAM\Modules\Placements;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owner-named placement.
 */
class Slot_Placement implements Placement_Interface {

	/**
	 * Id prefix; keeps an owner's slug from ever matching a built-in id.
	 */
	const PREFIX = 'slot_';

	/**
	 * Key inside the wbam_settings option.
	 */
	const SETTING = 'ad_slots';

	/**
	 * Stored slug (id without the prefix).
	 *
	 * @var string
	 */
	private $slug;

	/**
	 * Owner's name.
	 *
	 * @var string
	 */
	private $name;

	/**
	 * Shape key: banner, billboard, box or tower.
	 *
	 * @var string
	 */
	private $shape;

	/**
	 * Constructor.
	 *
	 * @param string $slug  Stored slug.
	 * @param string $name  Owner's name.
	 * @param string $shape Shape key.
	 */
	public function __construct( $slug, $name, $shape ) {
		$this->slug  = (string) $slug;
		$this->name  = (string) $name;
		$this->shape = (string) $shape;
	}

	/**
	 * Placement id.
	 *
	 * @return string
	 */
	public function get_id() {
		return self::PREFIX . $this->slug;
	}

	/**
	 * Owner's name.
	 *
	 * @return string
	 */
	public function get_name() {
		return $this->name;
	}

	/**
	 * Shape. Advertisers read this too, so it says nothing about widgets.
	 *
	 * @return string
	 */
	public function get_description() {
		$labels = \WBAM\Core\Placement_Format_Map::shape_labels();

		return sprintf(
			/* translators: %s: shape name, e.g. Box. */
			__( 'A %s-shaped spot that this site places on its pages.', 'wb-ads-rotator-with-split-test' ),
			strtolower( (string) ( $labels[ $this->shape ] ?? $this->shape ) )
		);
	}

	/**
	 * Shape key.
	 *
	 * @return string
	 */
	public function get_shape() {
		return $this->shape;
	}

	/**
	 * Group: with Widget, the other placement the owner puts in place.
	 *
	 * @return string
	 */
	public function get_group() {
		return 'WordPress';
	}

	/**
	 * Always available: it needs no integration.
	 *
	 * @return bool
	 */
	public function is_available() {
		return true;
	}

	/**
	 * Offered in every placement picker.
	 *
	 * @return bool
	 */
	public function show_in_selector() {
		return true;
	}

	/**
	 * No hooks: widgets and the placement block render it.
	 *
	 * @return void
	 */
	public function register() {}

	/**
	 * Whether an id is an owner-named placement.
	 *
	 * @param string $placement_id Placement id.
	 * @return bool
	 */
	public static function is_slot_id( $placement_id ) {
		return 0 === strpos( (string) $placement_id, self::PREFIX );
	}

	/**
	 * The stored placements, cleaned.
	 *
	 * @return array<string, array{name:string, shape:string}> Slug => data.
	 */
	public static function stored() {
		return self::clean( \WBAM\Core\Settings_Helper::get( self::SETTING, array() ) );
	}

	/**
	 * Clean a list: valid slugs, a name, and a known shape.
	 *
	 * @param mixed $slots Raw list (slug => array{name, shape}).
	 * @return array<string, array{name:string, shape:string}>
	 */
	public static function clean( $slots ) {
		// Keys only: this runs while plugins load (register_placements), where
		// shape_labels() would translate too early (QA bounce on 10371281720).
		$shapes = \WBAM\Core\Placement_Format_Map::SHAPE_KEYS;
		$out    = array();

		foreach ( (array) $slots as $slug => $slot ) {
			$slug  = sanitize_key( (string) $slug );
			$name  = is_array( $slot ) ? sanitize_text_field( (string) ( $slot['name'] ?? '' ) ) : '';
			$shape = is_array( $slot ) ? sanitize_key( (string) ( $slot['shape'] ?? '' ) ) : '';
			if ( '' === $slug || '' === $name || ! in_array( $shape, $shapes, true ) ) {
				continue;
			}
			$out[ $slug ] = array(
				'name'  => $name,
				'shape' => $shape,
			);
		}

		return $out;
	}

	/**
	 * Sanitize a list about to be stored. A placement that is in use (see
	 * uses()) is never dropped, whichever way the write came in (the admin
	 * screen, the settings REST route): removing a sold placement is blocked.
	 *
	 * @param mixed $slots New list.
	 * @return array<string, array{name:string, shape:string}>
	 */
	public static function sanitize_list( $slots ) {
		$new     = self::clean( $slots );
		$dropped = array_diff_key( self::stored(), $new );

		if ( $dropped ) {
			$ids  = array_map( array( __CLASS__, 'id_for' ), array_keys( $dropped ) );
			$uses = self::uses( $ids );
			foreach ( $dropped as $slug => $slot ) {
				if ( ! empty( $uses[ self::id_for( $slug ) ] ) ) {
					$new[ $slug ] = $slot;
				}
			}
		}

		return $new;
	}

	/**
	 * Placement id for a stored slug.
	 *
	 * @param string $slug Stored slug.
	 * @return string
	 */
	public static function id_for( $slug ) {
		return self::PREFIX . $slug;
	}

	/**
	 * A new slug for a name, unique in the stored list.
	 *
	 * @param string               $name  Owner's name.
	 * @param array<string, mixed> $taken Stored list (slug => data).
	 * @return string
	 */
	public static function new_slug( $name, array $taken ) {
		// A name in a non-Latin script can sanitize to nothing.
		$base = substr( sanitize_key( sanitize_title( $name ) ), 0, 40 );
		$base = '' !== trim( $base, '-_' ) ? $base : 'placement';
		$slug = $base;
		for ( $i = 2; isset( $taken[ $slug ] ); $i++ ) {
			$slug = $base . '-' . $i;
		}

		return $slug;
	}

	/**
	 * What keeps each placement sold: running ads (published, scheduled or
	 * awaiting review, not ended or switched off) and, through the
	 * `wbam_placement_uses` filter, Pro's active packages. One query for all
	 * the ids.
	 *
	 * @param string[] $placement_ids Placement ids.
	 * @return array<string, string[]> Placement id => what uses it (empty when free to remove).
	 */
	public static function uses( array $placement_ids ) {
		global $wpdb;

		$uses = array_fill_keys( array_map( 'strval', $placement_ids ), array() );
		if ( ! $uses ) {
			return $uses;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- admin-only read when an owner manages placements; one query for every row.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_title, pm.meta_value
				   FROM {$wpdb->posts} p
				   JOIN {$wpdb->postmeta} pm
				     ON pm.post_id = p.ID
				    AND pm.meta_key = '_wbam_placements'
				  WHERE p.post_type = 'wbam-ad'
				    AND p.post_status IN ( 'publish', 'future', 'pending' )
				    AND pm.meta_value LIKE %s",
				'%' . $wpdb->esc_like( '"' . self::PREFIX ) . '%'
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery

		\WBAM\Core\Ad_Status::prime( wp_list_pluck( (array) $rows, 'ID' ) );
		$done = array( \WBAM\Core\Ad_Status::ENDED, \WBAM\Core\Ad_Status::OFF, \WBAM\Core\Ad_Status::DRAFT );

		foreach ( (array) $rows as $row ) {
			$assigned = array_intersect( array_map( 'strval', (array) maybe_unserialize( $row->meta_value ) ), array_keys( $uses ) );
			if ( ! $assigned || in_array( \WBAM\Core\Ad_Status::get( (int) $row->ID )['state'], $done, true ) ) {
				continue;
			}
			foreach ( $assigned as $placement_id ) {
				/* translators: %s: ad title. */
				$uses[ $placement_id ][] = sprintf( __( 'Ad: %s', 'wb-ads-rotator-with-split-test' ), '' !== $row->post_title ? $row->post_title : '#' . (int) $row->ID );
			}
		}

		/**
		 * Filter what keeps each placement sold. Add one line per use (e.g.
		 * Pro adds each active package that sells the placement). A placement
		 * with any use cannot be removed.
		 *
		 * @since 3.2.0
		 * @param array<string, string[]> $uses          Placement id => uses, one line each.
		 * @param string[]                $placement_ids Placement ids asked about.
		 */
		$uses = (array) apply_filters( 'wbam_placement_uses', $uses, $placement_ids );

		return array_map( 'array_values', array_map( 'array_filter', array_map( 'array_values', $uses ) ) );
	}
}
