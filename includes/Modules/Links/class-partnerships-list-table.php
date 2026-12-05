<?php
/**
 * Partnership requests list table.
 *
 * @package WB_Ad_Manager
 * @since   3.2.0
 */

namespace WBAM\Modules\Links;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Partnership inquiries as a standard WordPress list table.
 *
 * Grows with every form submission, so it gets the full owner-list set:
 * status views with counts, search, bulk actions, sortable date, paging
 * with COUNT(*) and the per-page Screen Option. Reads through
 * Partnership_Manager (status and created_at are indexed).
 *
 * @since 3.2.0
 */
class Partnerships_List_Table extends \WP_List_Table {

	/**
	 * Admin page base URL.
	 */
	const BASE = 'admin.php?page=wbam-partnerships';

	/**
	 * Manager.
	 *
	 * @var Partnership_Manager
	 */
	private $manager;

	/**
	 * Status counts, read once per request.
	 *
	 * @var array<string, int>
	 */
	private $counts = array();

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'partnership',
				'plural'   => 'partnerships',
				'ajax'     => false,
			)
		);
		$this->manager = Partnership_Manager::get_instance();
	}

	/**
	 * Table classes, with the shared admin-family class.
	 *
	 * @return string[]
	 */
	protected function get_table_classes() {
		return \WBAM\Admin\Table_Classes::get( 'partnerships' );
	}

	/**
	 * Columns.
	 *
	 * @return array<string, string>
	 */
	public function get_columns() {
		return array(
			'cb'      => '<input type="checkbox" />',
			'contact' => __( 'Contact', 'wb-ads-rotator-with-split-test' ),
			'website' => __( 'Website', 'wb-ads-rotator-with-split-test' ),
			'type'    => __( 'Type', 'wb-ads-rotator-with-split-test' ),
			'budget'  => __( 'Budget', 'wb-ads-rotator-with-split-test' ),
			'status'  => __( 'Status', 'wb-ads-rotator-with-split-test' ),
			'date'    => __( 'Date', 'wb-ads-rotator-with-split-test' ),
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array<string, array<int, string|bool>>
	 */
	protected function get_sortable_columns() {
		// Date only: created_at is indexed, name is not.
		return array( 'date' => array( 'created_at', true ) );
	}

	/**
	 * Contact stays visible when rows collapse on phones.
	 *
	 * @return string
	 */
	protected function get_primary_column_name() {
		return 'contact';
	}

	/**
	 * Checkbox.
	 *
	 * @param Partnership $item Row.
	 * @return string
	 */
	public function column_cb( $item ) {
		return sprintf(
			'<label class="screen-reader-text" for="wbam-partnership-%1$d">%2$s</label><input type="checkbox" id="wbam-partnership-%1$d" name="partnership_ids[]" value="%1$d" />',
			(int) $item->id,
			/* translators: %s: name of the person who sent the inquiry */
			esc_html( sprintf( __( 'Select %s', 'wb-ads-rotator-with-split-test' ), $item->name ) )
		);
	}

	/**
	 * Name, email and the row actions.
	 *
	 * @param Partnership $item Row.
	 * @return string
	 */
	public function column_contact( $item ) {
		$id      = (int) $item->id;
		$view    = admin_url( self::BASE . '&view=' . $id );
		$actions = array( 'view' => sprintf( '<a href="%s">%s</a>', esc_url( $view ), esc_html__( 'View', 'wb-ads-rotator-with-split-test' ) ) );

		$single = array();
		if ( $item->is_pending() ) {
			$single['accept'] = __( 'Accept', 'wb-ads-rotator-with-split-test' );
			$single['reject'] = __( 'Reject', 'wb-ads-rotator-with-split-test' );
		}
		if ( 'spam' !== $item->status ) {
			$single['spam'] = __( 'Mark as spam', 'wb-ads-rotator-with-split-test' );
		}
		$single['delete'] = __( 'Delete', 'wb-ads-rotator-with-split-test' );

		foreach ( $single as $action => $label ) {
			$url = wp_nonce_url( admin_url( self::BASE . '&action=' . $action . '&partnership_id=' . $id ), 'wbam_partnership_' . $action . '_' . $id );
			// Not the key 'spam'/'delete' alone: core CSS colours .row-actions .delete red, which is right here.
			$actions[ 'wbam_' . $action ] = sprintf(
				'<a href="%s"%s>%s</a>',
				esc_url( $url ),
				'delete' === $action ? ' class="submitdelete" data-wbam-confirm="' . esc_attr__( 'Are you sure you want to delete this request?', 'wb-ads-rotator-with-split-test' ) . '" data-wbam-confirm-tone="danger"' : '',
				esc_html( $label )
			);
		}

		return sprintf(
			'<strong><a class="row-title" href="%1$s">%2$s</a></strong><br><a href="mailto:%3$s">%4$s</a>%5$s',
			esc_url( $view ),
			esc_html( $item->name ),
			esc_attr( $item->email ),
			esc_html( $item->email ),
			$this->row_actions( $actions )
		);
	}

	/**
	 * Website host, linked.
	 *
	 * @param Partnership $item Row.
	 * @return string
	 */
	public function column_website( $item ) {
		if ( empty( $item->website_url ) ) {
			return '&mdash;';
		}

		return sprintf(
			'<a href="%s" target="_blank" rel="noopener">%s</a>',
			esc_url( $item->website_url ),
			esc_html( (string) wp_parse_url( $item->website_url, PHP_URL_HOST ) )
		);
	}

	/**
	 * Partnership type.
	 *
	 * @param Partnership $item Row.
	 * @return string
	 */
	public function column_type( $item ) {
		return sprintf( '<span class="wbam-type-badge wbam-type-%s">%s</span>', esc_attr( $item->partnership_type ), esc_html( $item->get_type_label() ) );
	}

	/**
	 * Budget range.
	 *
	 * @param Partnership $item Row.
	 * @return string
	 */
	public function column_budget( $item ) {
		return esc_html( $item->get_budget_range() );
	}

	/**
	 * Status badge.
	 *
	 * @param Partnership $item Row.
	 * @return string
	 */
	public function column_status( $item ) {
		return wp_kses_post( \WBAM\Admin\UX::status_badge( $item->status, $item->get_status_label() ) );
	}

	/**
	 * Received, as "x ago" with the full date on hover.
	 *
	 * @param Partnership $item Row.
	 * @return string
	 */
	public function column_date( $item ) {
		$ago = $item->get_time_ago();

		return sprintf(
			'<span title="%s">%s</span>',
			esc_attr( wbam_format_datetime( $item->created_at ) ),
			'' !== $ago
				/* translators: %s: human-readable time diff, e.g. "3 hours" */
				? esc_html( sprintf( __( '%s ago', 'wb-ads-rotator-with-split-test' ), $ago ) )
				: esc_html( wbam_format_datetime( $item->created_at ) )
		);
	}

	/**
	 * Status views with counts.
	 *
	 * @return array<string, string>
	 */
	protected function get_views() {
		$current = $this->current_status();
		$views   = array();

		foreach ( array_merge( array( '' => __( 'All', 'wb-ads-rotator-with-split-test' ) ), Partnership::get_statuses() ) as $status => $label ) {
			$views[ '' === $status ? 'all' : $status ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
				esc_url( '' === $status ? admin_url( self::BASE ) : add_query_arg( 'status', $status, admin_url( self::BASE ) ) ),
				$status === $current ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				esc_html( number_format_i18n( isset( $this->counts[ '' === $status ? 'all' : $status ] ) ? $this->counts[ '' === $status ? 'all' : $status ] : 0 ) )
			);
		}

		return $views;
	}

	/**
	 * Bulk actions; handled by Partnership_Admin::handle_actions().
	 *
	 * @return array<string, string>
	 */
	protected function get_bulk_actions() {
		return array(
			'accept' => __( 'Accept', 'wb-ads-rotator-with-split-test' ),
			'reject' => __( 'Reject', 'wb-ads-rotator-with-split-test' ),
			'spam'   => __( 'Mark as spam', 'wb-ads-rotator-with-split-test' ),
			'delete' => __( 'Delete', 'wb-ads-rotator-with-split-test' ),
		);
	}

	/**
	 * Current status view, '' for All.
	 *
	 * @return string
	 */
	private function current_status() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';

		return isset( Partnership::get_statuses()[ $status ] ) ? $status : '';
	}

	/**
	 * Current search term.
	 *
	 * @return string
	 */
	public function search_term() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
		return isset( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : '';
	}

	/**
	 * Read one page of requests.
	 *
	 * @return void
	 */
	public function prepare_items() {
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );

		$per_page = $this->get_items_per_page( 'wbam_partnerships_per_page', 20 );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list sort.
		$order = isset( $_GET['order'] ) && 'asc' === sanitize_key( wp_unslash( $_GET['order'] ) ) ? 'ASC' : 'DESC';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$args = array(
			'status'  => $this->current_status(),
			'search'  => $this->search_term(),
			'orderby' => 'created_at',
			'order'   => $order,
			'limit'   => $per_page,
			'offset'  => ( $this->get_pagenum() - 1 ) * $per_page,
		);

		$this->counts = $this->manager->get_status_counts();
		$this->items  = $this->manager->get_partnerships( $args );
		$total        = $this->manager->count_partnerships( $args );

		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
				'total_pages' => (int) ceil( $total / $per_page ),
			)
		);
	}

	/**
	 * Empty state: nothing yet, or nothing for this filter.
	 *
	 * @return void
	 */
	public function no_items() {
		echo wp_kses_post(
			\WBAM\Admin\UX::empty_state(
				Partnership_Admin::get_instance()->partnerships_empty_state_args( $this->current_status(), $this->search_term(), (int) ( $this->counts['all'] ?? 0 ) )
			)
		);
	}
}
