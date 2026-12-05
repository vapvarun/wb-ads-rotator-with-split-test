<?php
/**
 * Partnership Data Model
 *
 * @package WB_Ad_Manager
 * @since   2.2.0
 */

namespace WBAM\Modules\Links;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Partnership class.
 */
class Partnership {

	/**
	 * Partnership ID.
	 *
	 * @var int
	 */
	public $id = 0;

	/**
	 * Contact name.
	 *
	 * @var string
	 */
	public $name = '';

	/**
	 * Contact email.
	 *
	 * @var string
	 */
	public $email = '';

	/**
	 * Partner's website URL.
	 *
	 * @var string
	 */
	public $website_url = '';

	/**
	 * Partnership type (paid_link, exchange, sponsored_post).
	 *
	 * @var string
	 */
	public $partnership_type = 'paid_link';

	/**
	 * Target post ID for link placement.
	 *
	 * @var int|null
	 */
	public $target_post_id = null;

	/**
	 * Proposed anchor text.
	 *
	 * @var string
	 */
	public $anchor_text = '';

	/**
	 * Message/notes from requester.
	 *
	 * @var string
	 */
	public $message = '';

	/**
	 * Minimum budget (for paid links).
	 *
	 * @var float|null
	 */
	public $budget_min = null;

	/**
	 * Maximum budget (for paid links).
	 *
	 * @var float|null
	 */
	public $budget_max = null;

	/**
	 * Status (pending, accepted, rejected, spam).
	 *
	 * @var string
	 */
	public $status = 'pending';

	/**
	 * Admin notes.
	 *
	 * @var string
	 */
	public $admin_notes = '';

	/**
	 * The site owner's reply to the requester: shown on the requester's
	 * dashboard and in the accepted / not accepted email. Plain text, line
	 * breaks kept. admin_notes, unlike this, is never shown to them.
	 *
	 * @since 3.2.0
	 * @var string|null
	 */
	public $owner_reply = '';

	/**
	 * IP address of requester.
	 *
	 * @var string
	 */
	public $ip_address = '';

	/**
	 * Created date.
	 *
	 * @var string
	 */
	public $created_at = '';

	/**
	 * Response date.
	 *
	 * @var string|null
	 */
	public $responded_at = null;

	/**
	 * Constructor.
	 *
	 * @param object|array $data Partnership data.
	 */
	public function __construct( $data = null ) {
		if ( $data ) {
			$this->populate( $data );
		}
	}

	/**
	 * Populate partnership from data.
	 *
	 * @param object|array $data Partnership data.
	 */
	public function populate( $data ) {
		$data = (object) $data;

		foreach ( get_object_vars( $this ) as $key => $value ) {
			if ( isset( $data->$key ) ) {
				$this->$key = $data->$key;
			}
		}

		// Cast integer fields.
		$this->id             = (int) $this->id;
		$this->target_post_id = $this->target_post_id ? (int) $this->target_post_id : null;

		// Cast float fields.
		$this->budget_min = null !== $this->budget_min ? (float) $this->budget_min : null;
		$this->budget_max = null !== $this->budget_max ? (float) $this->budget_max : null;
	}

	/**
	 * Get partnership type label.
	 *
	 * @return string
	 */
	public function get_type_label() {
		$types = self::get_partnership_types();
		return isset( $types[ $this->partnership_type ] ) ? $types[ $this->partnership_type ] : $this->partnership_type;
	}

	/**
	 * Get status label.
	 *
	 * @return string
	 */
	public function get_status_label() {
		$statuses = self::get_statuses();
		return isset( $statuses[ $this->status ] ) ? $statuses[ $this->status ] : $this->status;
	}

	/**
	 * The site owner's reply to the requester as plain text, line breaks
	 * kept. sanitize_textarea_field() stores a lone "<" (and the rest of
	 * that line) entity-encoded, so it is decoded here once; every reader
	 * (dashboard, email, owner screen) escapes for its own output.
	 *
	 * @since 3.2.0
	 * @return string
	 */
	public function get_reply_text() {
		return trim( wp_specialchars_decode( (string) $this->owner_reply, ENT_QUOTES ) );
	}

	/**
	 * Get target post title.
	 *
	 * @return string
	 */
	public function get_target_post_title() {
		if ( ! $this->target_post_id ) {
			return __( 'Any page', 'wb-ads-rotator-with-split-test' );
		}

		$post = get_post( $this->target_post_id );
		return $post ? $post->post_title : __( 'Unknown', 'wb-ads-rotator-with-split-test' );
	}

	/**
	 * Get formatted budget range.
	 *
	 * @return string
	 */
	public function get_budget_range() {
		if ( null === $this->budget_min && null === $this->budget_max ) {
			return __( 'Not specified', 'wb-ads-rotator-with-split-test' );
		}

		// The site currency (Pro sets it through wbam_currency_code).
		$symbol = \WBAM\Core\Formatter::get_currency_symbol();

		if ( null !== $this->budget_min && null !== $this->budget_max ) {
			if ( $this->budget_min === $this->budget_max ) {
				return $symbol . number_format( $this->budget_min, 2 );
			}
			return $symbol . number_format( $this->budget_min, 2 ) . ' - ' . $symbol . number_format( $this->budget_max, 2 );
		}

		if ( null !== $this->budget_min ) {
			return $symbol . number_format( $this->budget_min, 2 ) . '+';
		}

		return __( 'Up to ', 'wb-ads-rotator-with-split-test' ) . $symbol . number_format( $this->budget_max, 2 );
	}

	/**
	 * Check if partnership is pending.
	 *
	 * @return bool
	 */
	public function is_pending() {
		return 'pending' === $this->status;
	}

	/**
	 * Check if partnership is accepted.
	 *
	 * @return bool
	 */
	public function is_accepted() {
		return 'accepted' === $this->status;
	}

	/**
	 * Check if partnership is rejected.
	 *
	 * @return bool
	 */
	public function is_rejected() {
		return 'rejected' === $this->status;
	}

	/**
	 * Get available partnership types.
	 *
	 * @return array
	 */
	public static function get_partnership_types() {
		return array(
			'paid_link'      => __( 'Paid link', 'wb-ads-rotator-with-split-test' ),
			'exchange'       => __( 'Link exchange', 'wb-ads-rotator-with-split-test' ),
			'sponsored_post' => __( 'Sponsored or guest post', 'wb-ads-rotator-with-split-test' ),
		);
	}

	/**
	 * Get available statuses.
	 *
	 * @return array
	 */
	public static function get_statuses() {
		return array(
			'pending'  => __( 'Waiting for a reply', 'wb-ads-rotator-with-split-test' ),
			'accepted' => __( 'Accepted', 'wb-ads-rotator-with-split-test' ),
			// Admin word. The requester's dashboard says "Not accepted" (Pro Status_Labels).
			'rejected' => __( 'Rejected', 'wb-ads-rotator-with-split-test' ),
			'spam'     => __( 'Spam', 'wb-ads-rotator-with-split-test' ),
		);
	}

	/**
	 * Get time since creation.
	 *
	 * @return string
	 */
	public function get_time_ago() {
		// created_at is stored in UTC (docs/standards/dates.md).
		$created = '' !== (string) $this->created_at ? date_create_immutable( (string) $this->created_at, new \DateTimeZone( 'UTC' ) ) : false;
		if ( false === $created ) {
			return '';
		}
		return human_time_diff( $created->getTimestamp(), time() );
	}

	/**
	 * Convert to array.
	 *
	 * @return array
	 */
	public function to_array() {
		return get_object_vars( $this );
	}
}
