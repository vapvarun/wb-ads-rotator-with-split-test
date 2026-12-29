<?php
/**
 * Every setting as data: what the settings abilities read, check and save.
 *
 * @package WB_Ad_Manager
 * @since   3.2.2
 */

namespace WBAM\Core;

use WBAM\Admin\Settings;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Settings screen's fields, by ID. Free's rows come from the form itself (Settings::field_rows()); Pro adds its own
 * through the `wbam_settings_rows` filter and saves them through `wbam_save_settings_{group}`.
 */
class Settings_Registry {

	/** Shown instead of a stored key or password. */
	const MASK = '********';

	/**
	 * Every setting of the sections this site shows.
	 *
	 * @return array<string, array<string, mixed>> Setting ID => row.
	 */
	public static function rows() {
		/**
		 * Filter the settings the abilities can read and change.
		 *
		 * A row holds label, description, section (slug on the Settings screen), type (boolean, integer, number, string
		 * or array), value, default and group; and when needed choices (value => label), min, max, format and secret.
		 *
		 * @since 3.2.2
		 * @param array<string, array<string, mixed>> $rows Setting ID => row.
		 */
		$rows     = (array) apply_filters( 'wbam_settings_rows', Settings::get_instance()->field_rows() );
		$sections = Settings::get_instance()->section_labels();
		$out      = array();

		foreach ( $rows as $id => $row ) {
			// A section the screen hides (its module is off) has no settings here either.
			if ( isset( $sections[ $row['section'] ] ) ) {
				$out[ $id ] = $row + array(
					'id'    => $id,
					'where' => implode( ' > ', array( __( 'Ad Manager', 'wb-ads-rotator-with-split-test' ), __( 'Settings', 'wb-ads-rotator-with-split-test' ), $sections[ $row['section'] ] ) ),
					'link'  => Admin_Links::settings( $row['section'] ),
				);
			}
		}
		return $out;
	}

	/**
	 * The settings, as the ability answers them.
	 *
	 * @param string $search  Words to look for.
	 * @param string $section Section slug.
	 * @return array<int, array<string, mixed>>
	 */
	public static function read( $search = '', $section = '' ) {
		$words = preg_split( '/\s+/', (string) $search, -1, PREG_SPLIT_NO_EMPTY );
		$out   = array();

		foreach ( self::rows() as $id => $row ) {
			if ( '' !== $section && $section !== $row['section'] ) {
				continue;
			}
			$text = implode( ' ', array( $id, $row['label'], $row['description'], $row['where'] ) );
			foreach ( $words ? $words : array() as $word ) {
				if ( false === stripos( $text, $word ) ) {
					continue 2;
				}
			}

			$choices = array();
			foreach ( $row['choices'] ?? array() as $value => $label ) {
				$choices[] = array(
					'value' => (string) $value,
					'label' => (string) $label,
				);
			}
			$out[] = array(
				'id'          => $id,
				'label'       => $row['label'],
				'description' => wp_strip_all_tags( $row['description'] ),
				'section'     => $row['section'],
				'where'       => $row['where'],
				'link'        => $row['link'],
				'type'        => $row['type'],
				'value'       => self::shown( $row, $row['value'] ),
				'default'     => $row['default'],
				'choices'     => $choices,
				'secret'      => ! empty( $row['secret'] ),
			);
		}
		return $out;
	}

	/**
	 * Change settings: all of them, or none when one is wrong.
	 *
	 * @param array<string, mixed> $values  Setting ID => new value.
	 * @param bool                 $dry_run Only say what would change.
	 * @return array{changed: array<int, array<string, mixed>>, notes: string[]}|\WP_Error
	 */
	public static function update( array $values, $dry_run = false ) {
		$rows   = self::rows();
		$groups = array();
		$wrong  = array();
		$kept   = array();

		foreach ( $values as $id => $value ) {
			if ( ! isset( $rows[ $id ] ) ) {
				/* translators: %s: setting ID */
				$wrong[] = sprintf( __( 'There is no setting "%s" on this site now. The settings of a module are here only while it is on.', 'wb-ads-rotator-with-split-test' ), $id );
				continue;
			}
			// The mask sent back is not a new key: storing it would lose the real one.
			if ( ! empty( $rows[ $id ]['secret'] ) && self::MASK === $value ) {
				/* translators: 1: setting name, 2: the stars shown instead of a saved key */
				$kept[] = sprintf( __( '%1$s: the saved key was not touched. %2$s only stands for it and cannot bring back an older one.', 'wb-ads-rotator-with-split-test' ), $rows[ $id ]['label'], self::MASK );
				continue;
			}
			$value = self::clean( $rows[ $id ], $value );
			if ( is_wp_error( $value ) ) {
				$wrong[] = $value->get_error_message();
				continue;
			}
			$groups[ $rows[ $id ]['group'] ][ $id ] = $value;
		}

		// Every group says what it would store before any of them writes.
		$heard  = count( self::messages() );
		$stored = array();
		foreach ( $groups as $group => $new ) {
			$result = self::save( $group, $new, true, $rows );
			if ( is_wp_error( $result ) ) {
				$wrong[] = $result->get_error_message();
			} else {
				$stored += $result;
			}
		}
		if ( $wrong ) {
			return new \WP_Error( 'wbam_settings_invalid', implode( ' ', array_map( static fn( $text ) => rtrim( $text, '.' ) . '.', $wrong ) ) . ' ' . __( 'Nothing was changed.', 'wb-ads-rotator-with-split-test' ), array( 'status' => 400 ) );
		}
		$notes = array_values( array_unique( array_merge( $kept, array_slice( self::messages(), $heard ) ) ) );

		if ( ! $dry_run ) {
			foreach ( $groups as $group => $new ) {
				$result = self::save( $group, $new, false, $rows );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
			}
		}

		$changed = array();
		foreach ( $stored as $id => $value ) {
			if ( isset( $rows[ $id ] ) && $rows[ $id ]['value'] !== $value ) {
				$changed[] = array(
					'id'    => $id,
					'label' => $rows[ $id ]['label'],
					'where' => $rows[ $id ]['where'],
					'old'   => self::shown( $rows[ $id ], $rows[ $id ]['value'] ),
					'new'   => self::shown( $rows[ $id ], $value ),
				);
			}
		}
		return array(
			'changed' => $changed,
			'notes'   => $notes,
		);
	}

	/**
	 * What the form's sanitizer had to say about the last save.
	 *
	 * @return string[]
	 */
	private static function messages() {
		return function_exists( 'get_settings_errors' ) ? array_map( 'wp_strip_all_tags', wp_list_pluck( get_settings_errors( 'wbam_messages' ), 'message' ) ) : array();
	}

	/**
	 * A value as it may be shown.
	 *
	 * @param array<string, mixed> $row   Row.
	 * @param mixed                $value Value.
	 * @return mixed
	 */
	private static function shown( array $row, $value ) {
		return empty( $row['secret'] ) || '' === $value ? $value : self::MASK;
	}

	/**
	 * Check one new value against its row.
	 *
	 * @param array<string, mixed> $row   Row.
	 * @param mixed                $value New value.
	 * @return mixed|\WP_Error
	 */
	private static function clean( array $row, $value ) {
		$schema  = array( 'type' => $row['type'] );
		$choices = array_map( 'strval', array_keys( $row['choices'] ?? array() ) );
		if ( 'array' === $row['type'] ) {
			$schema['items'] = array( 'type' => 'string' );
			if ( $choices ) {
				$schema['items']['enum'] = $choices;
			}
		} elseif ( $choices ) {
			$schema['enum'] = $choices;
		}
		foreach ( array(
			'min'    => 'minimum',
			'max'    => 'maximum',
			'format' => 'format',
		) as $key => $rule ) {
			if ( isset( $row[ $key ] ) ) {
				$schema[ $rule ] = $row[ $key ];
			}
		}

		$valid = rest_validate_value_from_schema( $value, $schema, $row['label'] );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		$value = rest_sanitize_value_from_schema( $value, $schema, $row['label'] );
		if ( ! is_string( $value ) ) {
			return $value;
		}
		return empty( $row['lines'] ) ? sanitize_text_field( $value ) : sanitize_textarea_field( $value );
	}

	/**
	 * Save one group's values, or say what would be stored.
	 *
	 * @param string               $group   Group.
	 * @param array<string, mixed> $values  Setting ID => checked value.
	 * @param bool                 $dry_run Only say what would be stored.
	 * @param array<string, mixed> $rows    The rows the values were checked against.
	 * @return array<string, mixed>|\WP_Error Setting ID => stored value.
	 */
	private static function save( $group, array $values, $dry_run, array $rows ) {
		if ( 'free' === $group ) {
			return Settings::get_instance()->save_field_rows( $values, $dry_run );
		}
		/**
		 * Save the values of an add-on's settings group.
		 *
		 * @since 3.2.2
		 * @param array<string, mixed>|\WP_Error $stored  Setting ID => value that is (or would be) stored. Return an error to refuse the whole change.
		 * @param array<string, mixed>           $values  Setting ID => checked value.
		 * @param bool                           $dry_run Whether to only say what would be stored.
		 * @param array<string, mixed>           $rows    Setting ID => row, as it was before this change: the same call may switch off the module a setting belongs to.
		 */
		return apply_filters( "wbam_save_settings_{$group}", $values, $values, $dry_run, $rows );
	}
}
