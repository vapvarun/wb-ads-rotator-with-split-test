<?php
/**
 * Partnership Manager Class
 *
 * Handles CRUD operations for link partnerships.
 *
 * @package WB_Ad_Manager
 * @since   2.2.0
 */

namespace WBAM\Modules\Links;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
use WBAM\Core\Singleton;
use WBAM\Core\Privacy_Helper;

/**
 * Partnership Manager class.
 */
class Partnership_Manager {

	use Singleton;

	/**
	 * Table name.
	 *
	 * @var string
	 */
	private $table;

	/**
	 * Constructor.
	 */
	protected function __construct() {
		global $wpdb;
		$this->table = $wpdb->prefix . 'wbam_link_partnerships';
	}

	/**
	 * Create a new partnership inquiry.
	 *
	 * @param array $data Partnership data.
	 * @return Partnership|false Partnership object on success, false on failure.
	 */
	public function create( $data ) {
		global $wpdb;

		$defaults = array(
			'name'             => '',
			'email'            => '',
			'website_url'      => '',
			'partnership_type' => 'paid_link',
			'target_post_id'   => null,
			'anchor_text'      => '',
			'message'          => '',
			'budget_min'       => null,
			'budget_max'       => null,
			'status'           => 'pending',
			'admin_notes'      => '',
			'ip_address'       => $this->get_client_ip(),
		);

		$data = wp_parse_args( $data, $defaults );

		// Sanitize data.
		$data = $this->sanitize_data( $data );

		// Validate required fields.
		if ( empty( $data['name'] ) || empty( $data['email'] ) || empty( $data['website_url'] ) ) {
			return false;
		}

		// Validate email.
		if ( ! is_email( $data['email'] ) ) {
			return false;
		}

		// "Budget from" above "Budget up to" is a typo, never a range.
		if ( self::budget_is_reversed( $data ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$result = $wpdb->insert(
			$this->table,
			array(
				'name'             => $data['name'],
				'email'            => $data['email'],
				'website_url'      => $data['website_url'],
				'partnership_type' => $data['partnership_type'],
				'target_post_id'   => $data['target_post_id'],
				'anchor_text'      => $data['anchor_text'],
				'message'          => $data['message'],
				'budget_min'       => $data['budget_min'],
				'budget_max'       => $data['budget_max'],
				'status'           => $data['status'],
				'admin_notes'      => $data['admin_notes'],
				'ip_address'       => $data['ip_address'],
				// Site time, like responded_at. The column default is the DB
				// server's clock, which is hours off on most hosts.
				'created_at'       => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%f', '%f', '%s', '%s', '%s', '%s' )
		);

		if ( false === $result ) {
			return false;
		}

		$partnership_id = $wpdb->insert_id;
		$partnership    = $this->get( $partnership_id );

		/**
		 * Fires after a new partnership inquiry is inserted.
		 *
		 * @since 2.0.0
		 * @param Partnership $partnership Newly created partnership object.
		 */
		do_action( 'wbam_partnership_created', $partnership );

		return $partnership;
	}

	/**
	 * Get a partnership by ID.
	 *
	 * @param int $id Partnership ID.
	 * @return Partnership|null
	 */
	public function get( $id ) {
		global $wpdb;

		// $this->table from $wpdb->prefix (ctor).
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table} WHERE id = %d",
				$id
			)
		);
		// phpcs:enable

		if ( ! $row ) {
			return null;
		}

		return new Partnership( $row );
	}

	/**
	 * Get partnerships with optional filters.
	 *
	 * @param array $args Query arguments.
	 * @return array Array of Partnership objects.
	 */
	public function get_partnerships( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'status'           => '',
			'partnership_type' => '',
			'search'           => '',
			'email'            => '',
			'orderby'          => 'created_at',
			'order'            => 'DESC',
			'limit'            => 20,
			'offset'           => 0,
		);

		$args = wp_parse_args( $args, $defaults );

		list( $where, $values ) = $this->build_where( $args );

		$allowed_orderby = array( 'id', 'name', 'email', 'created_at', 'responded_at', 'status', 'partnership_type' );
		$orderby         = in_array( $args['orderby'], $allowed_orderby, true ) ? $args['orderby'] : 'created_at';
		$order           = 'ASC' === strtoupper( $args['order'] ) ? 'ASC' : 'DESC';

		$sql  = "SELECT * FROM {$this->table} WHERE " . implode( ' AND ', $where );
		$sql .= " ORDER BY {$orderby} {$order}";
		$sql .= ' LIMIT %d OFFSET %d';

		$values[] = $args['limit'];
		$values[] = $args['offset'];

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- WBAM custom table name from $wpdb->prefix, not user input.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $values ) );

		$partnerships = array();
		foreach ( $rows as $row ) {
			$partnerships[] = new Partnership( $row );
		}

		return $partnerships;
	}

	/**
	 * Count partnerships with optional filters.
	 *
	 * @param array $args Query arguments.
	 * @return int
	 */
	public function count_partnerships( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'status'           => '',
			'partnership_type' => '',
			'search'           => '',
			'email'            => '',
		);

		$args = wp_parse_args( $args, $defaults );

		list( $where, $values ) = $this->build_where( $args );

		$sql = "SELECT COUNT(*) FROM {$this->table} WHERE " . implode( ' AND ', $where );

		if ( ! empty( $values ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- WBAM custom table name from $wpdb->prefix, not user input.
			return (int) $wpdb->get_var( $wpdb->prepare( $sql, $values ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- WBAM custom table name from $wpdb->prefix, not user input.
		return (int) $wpdb->get_var( $sql );
	}

	/**
	 * The WHERE clause shared by get_partnerships() and count_partnerships(),
	 * so a page and its total always agree. Every filter is an indexed column
	 * except the LIKE search.
	 *
	 * @since 3.2.0
	 * @param array<string,mixed> $args status (a key, or several keys for an IN), partnership_type, email, search.
	 * @return array{0: string[], 1: array<int,mixed>} WHERE parts and their prepare() values.
	 */
	private function build_where( array $args ) {
		global $wpdb;

		$where  = array( '1=1' );
		$values = array();

		$statuses = array_values( array_filter( array_map( 'strval', (array) ( $args['status'] ?? '' ) ) ) );
		if ( $statuses ) {
			$where[] = 'status IN (' . implode( ', ', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
			$values  = array_merge( $values, $statuses );
		}

		if ( ! empty( $args['partnership_type'] ) ) {
			$where[]  = 'partnership_type = %s';
			$values[] = $args['partnership_type'];
		}

		// Exact address: one requester's own requests (Pro's advertiser
		// dashboard lists them). Indexed column.
		if ( ! empty( $args['email'] ) ) {
			$where[]  = 'email = %s';
			$values[] = $args['email'];
		}

		// By who sent it, their site, or the anchor text they asked for.
		if ( ! empty( $args['search'] ) ) {
			$where[]  = '(name LIKE %s OR email LIKE %s OR website_url LIKE %s OR anchor_text LIKE %s)';
			$search   = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$values[] = $search;
			$values[] = $search;
			$values[] = $search;
			$values[] = $search;
		}

		return array( $where, $values );
	}

	/**
	 * Get status counts.
	 *
	 * @param string $email Optional: count only the requests sent from this address (indexed).
	 * @return array
	 */
	public function get_status_counts( $email = '' ) {
		global $wpdb;

		// $this->table from $wpdb->prefix (ctor).
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$results = '' === (string) $email
			? $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) as count FROM %i GROUP BY status', $this->table ) )
			: $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) as count FROM {$this->table} WHERE email = %s GROUP BY status", $email ) );
		// phpcs:enable

		$counts = array(
			'all'      => 0,
			'pending'  => 0,
			'accepted' => 0,
			'rejected' => 0,
			'spam'     => 0,
		);

		foreach ( $results as $row ) {
			$counts[ $row->status ] = (int) $row->count;
			$counts['all']         += (int) $row->count;
		}

		return $counts;
	}

	/**
	 * Update a partnership.
	 *
	 * @param int   $id   Partnership ID.
	 * @param array $data Partnership data.
	 * @return bool
	 */
	public function update( $id, $data ) {
		global $wpdb;

		$existing = $this->get( $id );
		if ( ! $existing ) {
			return false;
		}

		// Sanitize data.
		$data = $this->sanitize_data( $data );

		$update_data   = array();
		$update_format = array();

		$allowed_fields = array(
			'name'             => '%s',
			'email'            => '%s',
			'website_url'      => '%s',
			'partnership_type' => '%s',
			'target_post_id'   => '%d',
			'anchor_text'      => '%s',
			'message'          => '%s',
			'budget_min'       => '%f',
			'budget_max'       => '%f',
			'status'           => '%s',
			'admin_notes'      => '%s',
			'owner_reply'      => '%s',
			'responded_at'     => '%s',
		);

		foreach ( $allowed_fields as $field => $format ) {
			if ( isset( $data[ $field ] ) ) {
				$update_data[ $field ] = $data[ $field ];
				$update_format[]       = $format;
			}
		}

		if ( empty( $update_data ) ) {
			return true;
		}

		// The range as it would be after this update, half of it possibly
		// unchanged. Only when this update touches the budget: a status
		// change on an old row saved backwards must still go through.
		if ( ( array_key_exists( 'budget_min', $update_data ) || array_key_exists( 'budget_max', $update_data ) ) && self::budget_is_reversed(
			array(
				'budget_min' => array_key_exists( 'budget_min', $update_data ) ? $update_data['budget_min'] : $existing->budget_min,
				'budget_max' => array_key_exists( 'budget_max', $update_data ) ? $update_data['budget_max'] : $existing->budget_max,
			)
		) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->update(
			$this->table,
			$update_data,
			array( 'id' => $id ),
			$update_format,
			array( '%d' )
		);

		if ( false !== $result ) {
			$updated_partnership = $this->get( $id );
			/**
			 * Fires after a partnership inquiry is updated.
			 *
			 * @since 2.0.0
			 * @param Partnership $updated_partnership Partnership object after the update.
			 * @param Partnership $existing            Partnership object before the update.
			 */
			do_action( 'wbam_partnership_updated', $updated_partnership, $existing );
		}

		return false !== $result;
	}

	/**
	 * Change a partnership's status: the one path every screen and route uses.
	 *
	 * Writes the status and responded_at only when the status really changes,
	 * so the requester is emailed (via the accepted/rejected hooks) exactly once
	 * per change. Notes and the reply are written only when passed; null
	 * leaves them as saved. The reply is saved before the accepted/rejected
	 * hooks fire, so the email carries it.
	 *
	 * @since 3.2.0
	 * @param int         $id     Partnership ID.
	 * @param string      $status New status (a Partnership::get_statuses() key), or '' to keep the current one.
	 * @param string|null $notes  Internal admin notes to save, or null to leave them untouched.
	 * @param string|null $reply  Reply to the requester (shown to them and emailed), or null to leave it untouched.
	 * @return bool False when the partnership is missing, the status is unknown or the write failed.
	 */
	public function set_status( $id, $status, $notes = null, $reply = null ) {
		$existing = $this->get( $id );
		if ( ! $existing ) {
			return false;
		}

		$status = '' === $status ? $existing->status : $status;
		if ( ! array_key_exists( $status, Partnership::get_statuses() ) ) {
			return false;
		}

		$data = array();
		if ( null !== $notes ) {
			$data['admin_notes'] = $notes;
		}
		if ( null !== $reply ) {
			$data['owner_reply'] = $reply;
		}

		$changed = $status !== $existing->status;
		if ( $changed ) {
			$data['status'] = $status;
			if ( 'pending' !== $status ) {
				$data['responded_at'] = current_time( 'mysql', true );
			}
		}

		// shortcut: two admins changing the same inquiry in the same second can both email; add a status-guarded UPDATE if that ever shows up.
		if ( ! $this->update( $id, $data ) ) {
			return false;
		}

		if ( $changed && in_array( $status, array( 'accepted', 'rejected' ), true ) ) {
			$partnership = $this->get( $id );
			if ( 'accepted' === $status ) {
				/**
				 * Fires after a partnership inquiry is accepted. Notifies the
				 * requester by default (see Partnership_Emails::notify_requester_accepted()).
				 *
				 * @since 2.0.0
				 * @param Partnership $partnership Partnership object, now accepted.
				 */
				do_action( 'wbam_partnership_accepted', $partnership );
			} else {
				/**
				 * Fires after a partnership inquiry is rejected. Notifies the
				 * requester by default (see Partnership_Emails::notify_requester_rejected()).
				 *
				 * @since 2.0.0
				 * @param Partnership $partnership Partnership object, now rejected.
				 */
				do_action( 'wbam_partnership_rejected', $partnership );
			}
		}

		return true;
	}

	/**
	 * Accept a partnership.
	 *
	 * @param int         $id    Partnership ID.
	 * @param string|null $notes Admin notes, or null to keep the saved ones.
	 * @return bool
	 */
	public function accept( $id, $notes = null ) {
		return $this->set_status( $id, 'accepted', $notes );
	}

	/**
	 * Reject a partnership.
	 *
	 * @param int         $id    Partnership ID.
	 * @param string|null $notes Admin notes, or null to keep the saved ones.
	 * @return bool
	 */
	public function reject( $id, $notes = null ) {
		return $this->set_status( $id, 'rejected', $notes );
	}

	/**
	 * Mark as spam.
	 *
	 * @param int $id Partnership ID.
	 * @return bool
	 */
	public function mark_as_spam( $id ) {
		return $this->set_status( $id, 'spam' );
	}

	/**
	 * Delete a partnership.
	 *
	 * @param int $id Partnership ID.
	 * @return bool
	 */
	public function delete( $id ) {
		global $wpdb;

		$partnership = $this->get( $id );
		if ( ! $partnership ) {
			return false;
		}

		/**
		 * Fires before a partnership inquiry is deleted, while it still exists.
		 *
		 * @since 2.0.0
		 * @param int         $id          Partnership ID about to be deleted.
		 * @param Partnership $partnership Partnership object about to be deleted.
		 */
		do_action( 'wbam_before_partnership_delete', $id, $partnership );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->delete(
			$this->table,
			array( 'id' => $id ),
			array( '%d' )
		);

		if ( false !== $result ) {
			/**
			 * Fires after a partnership inquiry is deleted.
			 *
			 * @since 2.0.0
			 * @param int $id ID of the deleted partnership.
			 */
			do_action( 'wbam_partnership_deleted', $id );
		}

		return false !== $result;
	}

	/**
	 * Sanitize partnership data.
	 *
	 * @param array $data Raw data.
	 * @return array Sanitized data.
	 */
	private function sanitize_data( $data ) {
		if ( isset( $data['name'] ) ) {
			$data['name'] = sanitize_text_field( $data['name'] );
		}

		if ( isset( $data['email'] ) ) {
			$data['email'] = sanitize_email( $data['email'] );
		}

		if ( isset( $data['website_url'] ) ) {
			$data['website_url'] = esc_url_raw( $data['website_url'] );
		}

		if ( isset( $data['partnership_type'] ) ) {
			$valid_types = array_keys( Partnership::get_partnership_types() );
			if ( ! in_array( $data['partnership_type'], $valid_types, true ) ) {
				$data['partnership_type'] = 'paid_link';
			}
		}

		if ( isset( $data['target_post_id'] ) ) {
			$data['target_post_id'] = $data['target_post_id'] ? absint( $data['target_post_id'] ) : null;
		}

		if ( isset( $data['anchor_text'] ) ) {
			$data['anchor_text'] = sanitize_text_field( $data['anchor_text'] );
		}

		if ( isset( $data['message'] ) ) {
			$data['message'] = sanitize_textarea_field( $data['message'] );
		}

		if ( isset( $data['budget_min'] ) ) {
			$data['budget_min'] = '' !== $data['budget_min'] ? max( 0, (float) $data['budget_min'] ) : null;
		}

		if ( isset( $data['budget_max'] ) ) {
			$data['budget_max'] = '' !== $data['budget_max'] ? max( 0, (float) $data['budget_max'] ) : null;
		}

		if ( isset( $data['status'] ) ) {
			$valid_statuses = array_keys( Partnership::get_statuses() );
			if ( ! in_array( $data['status'], $valid_statuses, true ) ) {
				$data['status'] = 'pending';
			}
		}

		if ( isset( $data['admin_notes'] ) ) {
			$data['admin_notes'] = sanitize_textarea_field( $data['admin_notes'] );
		}

		if ( isset( $data['owner_reply'] ) ) {
			$data['owner_reply'] = sanitize_textarea_field( $data['owner_reply'] );
		}

		return $data;
	}

	/**
	 * Get client IP address.
	 *
	 * @return string
	 */
	private function get_client_ip() {
		// GDPR: Use Privacy_Helper for anonymized IP based on settings.
		return Privacy_Helper::get_storage_ip();
	}

	/**
	 * Whether a request's budget range runs backwards (from above up to).
	 *
	 * @since 3.2.0
	 * @param array<string,mixed> $data Request data with budget_min / budget_max.
	 * @return bool
	 */
	public static function budget_is_reversed( $data ) {
		$min = $data['budget_min'] ?? null;
		$max = $data['budget_max'] ?? null;
		return null !== $min && '' !== $min && null !== $max && '' !== $max && (float) $min > (float) $max;
	}

	/**
	 * When the same email or website may send its next request.
	 *
	 * @since 3.2.0
	 * @param string $email      Email address.
	 * @param string $website    Website URL.
	 * @param int    $hours_back The wait between two requests, in hours.
	 * @return int Unix time the next request is allowed, or 0 when no recent request blocks one.
	 */
	public function get_next_submission_time( $email, $website, $hours_back = 24 ) {
		global $wpdb;

		// $this->table from $wpdb->prefix (ctor).
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$latest = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MAX(created_at) FROM {$this->table}
				WHERE (email = %s OR website_url = %s)
				AND created_at > %s",
				$email,
				$website,
				gmdate( 'Y-m-d H:i:s', time() - ( (int) $hours_back * HOUR_IN_SECONDS ) ) // UTC, like created_at.
			)
		);
		// phpcs:enable

		return $latest ? strtotime( $latest . ' UTC' ) + (int) $hours_back * HOUR_IN_SECONDS : 0;
	}

	/**
	 * Check for duplicate submission (spam prevention).
	 *
	 * @param string $email      Email address.
	 * @param string $website    Website URL.
	 * @param int    $hours_back Hours to look back.
	 * @return bool True if duplicate exists.
	 */
	public function has_recent_submission( $email, $website, $hours_back = 24 ) {
		return $this->get_next_submission_time( $email, $website, $hours_back ) > time();
	}
}
