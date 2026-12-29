<?php
/**
 * Partnership Admin Class
 *
 * Admin interface for managing link partnership requests.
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

/**
 * Partnership Admin class.
 */
class Partnership_Admin {

	use Singleton;

	/**
	 * Manager instance.
	 *
	 * @var Partnership_Manager
	 */
	private $manager;

	/**
	 * The screen's hook suffix, as returned by add_submenu_page() - the
	 * actual value depends on which top-level menu 'edit.php?post_type=wbam-ad'
	 * resolves to (Pro active vs Free-only change it), so a hardcoded
	 * 'links_page_wbam-partnerships' broke enqueue_scripts() with Pro active.
	 *
	 * @since 3.2.0
	 * @var string|false False when add_submenu_page() refused the page.
	 */
	private $page_hook = '';

	/**
	 * Constructor.
	 */
	protected function __construct() {
		$this->manager = Partnership_Manager::get_instance();
	}

	/**
	 * Initialize admin.
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ), 22 ); // After Links Admin (21).
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		\WBAM\Admin\Screen_Options::register( 'wbam-partnerships', 'wbam_partnerships_per_page', 20 );

		// Add pending count to menu.
		add_action( 'admin_menu', array( $this, 'add_pending_count_bubble' ), 99 );
	}

	/**
	 * Add admin menu.
	 */
	public function add_admin_menu() {
		if ( ! \WBAM\Core\Settings_Helper::is_module_enabled( 'links' ) ) {
			return;
		}

		$this->page_hook = add_submenu_page(
			'edit.php?post_type=wbam-ad',
			__( 'Partnership Requests', 'wb-ads-rotator-with-split-test' ),
			// Menu label kept short so the pending-count badge does not wrap.
			__( 'Partnerships', 'wb-ads-rotator-with-split-test' ),
			'manage_options',
			'wbam-partnerships',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Add pending count bubble to menu.
	 */
	public function add_pending_count_bubble() {
		global $menu, $submenu;

		// Bail before the count query when there is no menu to badge.
		if ( ! isset( $submenu['edit.php?post_type=wbam-ad'] ) ) {
			return;
		}

		$pending_count = $this->manager->count_partnerships( array( 'status' => 'pending' ) );

		if ( $pending_count > 0 && isset( $submenu['edit.php?post_type=wbam-ad'] ) ) {
			foreach ( $submenu['edit.php?post_type=wbam-ad'] as $key => $item ) {
				if ( isset( $item[2] ) && 'wbam-partnerships' === $item[2] ) {
					// Mutating $submenu is the standard WP pattern for injecting
					// a pending-count badge onto a submenu item (e.g. Posts → "3").
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Intentional $submenu[label][0] edit to add pending-count badge.
					$submenu['edit.php?post_type=wbam-ad'][ $key ][0] .= sprintf(
						' <span class="awaiting-mod count-%d"><span class="pending-count">%d</span></span>',
						$pending_count,
						$pending_count
					);
					break;
				}
			}
		}
	}

	/**
	 * Enqueue admin scripts.
	 *
	 * @param string $hook Current admin page.
	 */
	public function enqueue_scripts( $hook ) {
		if ( ! $this->page_hook || $this->page_hook !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'wbam-partnership-admin',
			wbam_asset_url( 'css/partnership-admin.css' ),
			array( 'wbam-admin-tokens', 'wbam-components' ),
			WBAM_VERSION
		);
	}

	/**
	 * Handle admin actions.
	 */
	public function handle_actions() {
		if ( ! isset( $_GET['page'] ) || 'wbam-partnerships' !== $_GET['page'] ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Bulk actions from the list + partnership_ids[].
		if ( isset( $_GET['partnership_ids'], $_GET['_wpnonce'] ) ) {
			check_admin_referer( 'bulk-partnerships' );

			// WP_List_Table's two bulk pickers: action (top), action2 (bottom).
			$bulk = isset( $_GET['action'] ) && '-1' !== $_GET['action'] ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
			if ( '' === $bulk && isset( $_GET['action2'] ) ) {
				$bulk = sanitize_key( wp_unslash( $_GET['action2'] ) );
			}
			$methods = array(
				'accept' => 'accept',
				'reject' => 'reject',
				'spam'   => 'mark_as_spam',
				'delete' => 'delete',
			);
			$done    = 0;
			if ( isset( $methods[ $bulk ] ) ) {
				foreach ( array_filter( array_map( 'absint', (array) wp_unslash( $_GET['partnership_ids'] ) ) ) as $id ) {
					$done += $this->manager->{$methods[ $bulk ]}( $id ) ? 1 : 0;
				}
			}

			wp_safe_redirect(
				add_query_arg(
					array(
						'message' => $done ? 'bulk_' . $bulk : 'bulk_none',
						'count'   => $done,
					),
					admin_url( 'admin.php?page=wbam-partnerships' )
				)
			);
			exit;
		}

		// Handle single actions.
		if ( isset( $_GET['action'] ) && isset( $_GET['partnership_id'] ) && isset( $_GET['_wpnonce'] ) ) {
			$action = sanitize_text_field( wp_unslash( $_GET['action'] ) );
			$id     = absint( $_GET['partnership_id'] );

			if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'wbam_partnership_' . $action . '_' . $id ) ) {
				wp_die( esc_html__( 'Security check failed.', 'wb-ads-rotator-with-split-test' ) );
			}

			$redirect_url = admin_url( 'admin.php?page=wbam-partnerships' );
			$message      = '';

			switch ( $action ) {
				case 'accept':
					if ( $this->manager->accept( $id ) ) {
						$message = 'accepted';
					}
					break;

				case 'reject':
					if ( $this->manager->reject( $id ) ) {
						$message = 'rejected';
					}
					break;

				case 'spam':
					if ( $this->manager->mark_as_spam( $id ) ) {
						$message = 'spam';
					}
					break;

				case 'delete':
					if ( $this->manager->delete( $id ) ) {
						$message = 'deleted';
					}
					break;
			}

			if ( $message ) {
				$redirect_url = add_query_arg(
					'deleted' === $message ? array( 'message' => $message ) : array(
						'message' => $message,
						'request' => $id,
					),
					$redirect_url
				);
			}

			wp_safe_redirect( $redirect_url );
			exit;
		}

		// Handle form submission (update notes).
		if ( isset( $_POST['wbam_update_partnership'] ) && isset( $_POST['wbam_partnership_nonce'] ) ) {
			if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wbam_partnership_nonce'] ) ), 'wbam_update_partnership' ) ) {
				wp_die( esc_html__( 'Security check failed.', 'wb-ads-rotator-with-split-test' ) );
			}

			$id         = isset( $_POST['partnership_id'] ) ? absint( $_POST['partnership_id'] ) : 0;
			$notes      = isset( $_POST['admin_notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['admin_notes'] ) ) : null;
			$reply      = isset( $_POST['owner_reply'] ) ? sanitize_textarea_field( wp_unslash( $_POST['owner_reply'] ) ) : null;
			$new_status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
			// Accept / Reject submit this form, so the reply typed above is saved and emailed with the decision.
			$decision = isset( $_POST['wbam_partnership_decision'] ) ? sanitize_key( wp_unslash( $_POST['wbam_partnership_decision'] ) ) : '';
			if ( in_array( $decision, array( 'accepted', 'rejected' ), true ) ) {
				$new_status = $decision;
			}

			// Same path as the list's Accept/Reject links: email once on a real change, Responded date only then.
			$before  = $id ? $this->manager->get( $id ) : null;
			$message = 'update_failed';
			if ( $before && $this->manager->set_status( $id, $new_status, $notes, $reply ) ) {
				$after   = $this->manager->get( $id );
				$message = $after && $after->status !== $before->status && in_array( $after->status, array( 'accepted', 'rejected' ), true ) ? $after->status : 'updated';
			}

			wp_safe_redirect(
				add_query_arg(
					array(
						'page'    => 'wbam-partnerships',
						'message' => $message,
						'request' => $id,
					),
					admin_url( 'admin.php' )
				)
			);
			exit;
		}
	}

	/**
	 * Render admin page.
	 */
	public function render_page() {
		// Read-only admin list view: filter / pagination / single-row view
		// all dispatched from GET; mutation endpoints (accept / reject /
		// spam / delete) are nonce-checked in their own handlers.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list-table filter / view state.
		// Show single view if viewing details.
		if ( isset( $_GET['view'] ) && absint( $_GET['view'] ) ) {
			$this->render_single_view( absint( $_GET['view'] ) );
			return;
		}

		// phpcs:enable

		$list_table = new Partnerships_List_Table();
		$list_table->prepare_items();

		$this->show_notices();
		?>
		<div class="wrap wbam-admin wbam-partnerships-wrap">
			<?php
			\WBAM\Admin\UX::page_header(
				array(
					'title' => __( 'Partnership Requests', 'wb-ads-rotator-with-split-test' ),
					'desc'  => __( 'Requests submitted through your partnership form.', 'wb-ads-rotator-with-split-test' ),
				)
			);
			$list_table->views();
			?>
			<form method="get">
				<input type="hidden" name="post_type" value="wbam-ad">
				<input type="hidden" name="page" value="wbam-partnerships">
				<?php
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view state carried through search/paging.
				$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
				if ( '' !== $status ) {
					printf( '<input type="hidden" name="status" value="%s">', esc_attr( $status ) );
				}
				$list_table->search_box( __( 'Search requests', 'wb-ads-rotator-with-split-test' ), 'partnership' );
				$list_table->display();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Build the UX::empty_state() args for the partnerships table — wording
	 * depends on whether the table is truly empty or just filtered down to
	 * nothing, per the design-system empty-state rule: a filtered-empty
	 * result says "No results match" / "No <status> partnerships", never
	 * "No … yet" (that phrasing implies the site has none at all).
	 *
	 * @param string $status    Active status filter ('' for All).
	 * @param string $search    Active search term ('' when none).
	 * @param int    $total_all Total partnerships regardless of filter.
	 * @return array<string, string>
	 */
	public function partnerships_empty_state_args( $status, $search, $total_all ) {
		if ( 0 === $total_all ) {
			return array(
				'icon'    => 'handshake',
				'title'   => __( 'No partnership requests yet', 'wb-ads-rotator-with-split-test' ),
				'message' => __( 'Requests submitted through your partnership form will show up here.', 'wb-ads-rotator-with-split-test' ),
			);
		}

		if ( '' !== $search ) {
			return array(
				'icon'    => 'search',
				'title'   => __( 'No results match', 'wb-ads-rotator-with-split-test' ),
				'message' => __( 'Try a different search term.', 'wb-ads-rotator-with-split-test' ),
			);
		}

		$status_titles = array(
			'pending'  => __( 'No pending partnerships', 'wb-ads-rotator-with-split-test' ),
			'accepted' => __( 'No accepted partnerships', 'wb-ads-rotator-with-split-test' ),
			'rejected' => __( 'No rejected partnerships', 'wb-ads-rotator-with-split-test' ),
			'spam'     => __( 'No spam partnerships', 'wb-ads-rotator-with-split-test' ),
		);

		return array(
			'icon'  => 'handshake',
			'title' => isset( $status_titles[ $status ] ) ? $status_titles[ $status ] : __( 'No results match', 'wb-ads-rotator-with-split-test' ),
		);
	}

	/**
	 * Render single partnership view.
	 *
	 * @param int $id Partnership ID.
	 */
	private function render_single_view( $id ) {
		$partnership = $this->manager->get( $id );

		if ( ! $partnership ) {
			wp_die( esc_html__( 'Partnership not found.', 'wb-ads-rotator-with-split-test' ) );
		}
		?>
		<div class="wrap wbam-admin wbam-partnerships-wrap wbam-partnership-view">
			<?php
			\WBAM\Admin\UX::page_header(
				array(
					'title'      => __( 'Partnership request', 'wb-ads-rotator-with-split-test' ),
					'back_url'   => admin_url( 'admin.php?page=wbam-partnerships' ),
					'back_label' => __( 'Back to list', 'wb-ads-rotator-with-split-test' ),
				)
			);
			?>

			<div class="wbam-partnership-details">
				<div class="wbam-settings-card">
					<div class="wbam-settings-card__head">
						<h2 class="wbam-settings-card__title"><?php esc_html_e( 'Contact information', 'wb-ads-rotator-with-split-test' ); ?></h2>
						<?php echo wp_kses_post( \WBAM\Admin\UX::status_badge( $partnership->status, $partnership->get_status_label() ) ); ?>
					</div>
					<div class="wbam-settings-card__body">
						<table class="wbam-details-table">
							<tr>
								<th><?php esc_html_e( 'Name', 'wb-ads-rotator-with-split-test' ); ?></th>
								<td><?php echo esc_html( $partnership->name ); ?></td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Email', 'wb-ads-rotator-with-split-test' ); ?></th>
								<td><a href="mailto:<?php echo esc_attr( $partnership->email ); ?>"><?php echo esc_html( $partnership->email ); ?></a></td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Website', 'wb-ads-rotator-with-split-test' ); ?></th>
								<td>
									<a href="<?php echo esc_url( $partnership->website_url ); ?>" target="_blank" rel="noopener">
										<?php echo esc_html( $partnership->website_url ); ?>
										<?php echo wbam_icon( 'external-link', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?>
									</a>
								</td>
							</tr>
							<?php // With IP anonymising on, the stored value is a one-way hash: meaningless to a person, so only a real address is shown. ?>
							<?php if ( filter_var( (string) $partnership->ip_address, FILTER_VALIDATE_IP ) ) : ?>
							<tr>
								<th><?php esc_html_e( 'IP Address', 'wb-ads-rotator-with-split-test' ); ?></th>
								<td><?php echo esc_html( $partnership->ip_address ); ?></td>
							</tr>
							<?php endif; ?>
						</table>
					</div>
				</div>

				<div class="wbam-settings-card">
					<div class="wbam-settings-card__head">
						<h2 class="wbam-settings-card__title"><?php esc_html_e( 'Partnership details', 'wb-ads-rotator-with-split-test' ); ?></h2>
					</div>
					<div class="wbam-settings-card__body">
						<table class="wbam-details-table">
							<tr>
								<th><?php esc_html_e( 'Type', 'wb-ads-rotator-with-split-test' ); ?></th>
								<td>
									<span class="wbam-type-badge wbam-type-<?php echo esc_attr( $partnership->partnership_type ); ?>">
										<?php echo esc_html( $partnership->get_type_label() ); ?>
									</span>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Target page', 'wb-ads-rotator-with-split-test' ); ?></th>
								<td>
									<?php if ( $partnership->target_post_id && get_permalink( $partnership->target_post_id ) ) : ?>
										<a href="<?php echo esc_url( get_permalink( $partnership->target_post_id ) ); ?>" target="_blank">
											<?php echo esc_html( $partnership->get_target_post_title() ); ?>
										</a>
									<?php else : ?>
										<?php echo esc_html( $partnership->get_target_post_title() ); ?>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Anchor text', 'wb-ads-rotator-with-split-test' ); ?></th>
								<td><?php echo esc_html( ! empty( $partnership->anchor_text ) ? $partnership->anchor_text : '-' ); ?></td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Budget range', 'wb-ads-rotator-with-split-test' ); ?></th>
								<td><?php echo esc_html( $partnership->get_budget_range() ); ?></td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Submitted', 'wb-ads-rotator-with-split-test' ); ?></th>
								<td><?php echo esc_html( wbam_format_datetime( $partnership->created_at, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></td>
							</tr>
							<?php if ( $partnership->responded_at ) : ?>
							<tr>
								<th><?php esc_html_e( 'Responded', 'wb-ads-rotator-with-split-test' ); ?></th>
								<td><?php echo esc_html( wbam_format_datetime( $partnership->responded_at, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></td>
							</tr>
							<?php endif; ?>
						</table>
					</div>
				</div>

				<?php if ( $partnership->message ) : ?>
				<div class="wbam-settings-card">
					<div class="wbam-settings-card__head">
						<h2 class="wbam-settings-card__title"><?php esc_html_e( 'Message', 'wb-ads-rotator-with-split-test' ); ?></h2>
					</div>
					<div class="wbam-settings-card__body">
						<div class="wbam-message-content">
							<?php echo nl2br( esc_html( $partnership->message ) ); ?>
						</div>
					</div>
				</div>
				<?php endif; ?>

				<div class="wbam-settings-card">
					<div class="wbam-settings-card__head">
						<h2 class="wbam-settings-card__title"><?php esc_html_e( 'Reply and notes', 'wb-ads-rotator-with-split-test' ); ?></h2>
					</div>
					<div class="wbam-settings-card__body">
						<form method="post">
							<?php wp_nonce_field( 'wbam_update_partnership', 'wbam_partnership_nonce' ); ?>
							<input type="hidden" name="partnership_id" value="<?php echo esc_attr( $partnership->id ); ?>">
							<input type="hidden" name="wbam_update_partnership" value="1">

							<div class="wbam-form-field">
								<label for="owner_reply"><?php esc_html_e( 'Reply to requester', 'wb-ads-rotator-with-split-test' ); ?></label>
								<textarea id="owner_reply" name="owner_reply" rows="4" class="large-text" aria-describedby="owner_reply_help"><?php echo esc_textarea( $partnership->get_reply_text() ); ?></textarea>
								<p class="description" id="owner_reply_help"><?php esc_html_e( 'The requester sees this on their dashboard and in the email that tells them your decision.', 'wb-ads-rotator-with-split-test' ); ?></p>
							</div>

							<div class="wbam-form-field">
								<label for="admin_notes"><?php esc_html_e( 'Internal notes', 'wb-ads-rotator-with-split-test' ); ?></label>
								<textarea id="admin_notes" name="admin_notes" rows="4" class="large-text" aria-describedby="admin_notes_help"><?php echo esc_textarea( $partnership->admin_notes ); ?></textarea>
								<p class="description" id="admin_notes_help"><?php esc_html_e( 'Only you see these. They are never shown or sent to the requester.', 'wb-ads-rotator-with-split-test' ); ?></p>
							</div>

							<div class="wbam-form-field">
								<label for="status"><?php esc_html_e( 'Update status', 'wb-ads-rotator-with-split-test' ); ?></label>
								<select id="status" name="status">
									<option value=""><?php esc_html_e( 'No change', 'wb-ads-rotator-with-split-test' ); ?></option>
									<?php foreach ( Partnership::get_statuses() as $value => $label ) : ?>
										<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $partnership->status, $value ); ?>>
											<?php echo esc_html( $label ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</div>

							<div class="wbam-form-actions">
								<?php // One primary action: Accept while the request waits, Save otherwise. ?>
								<button type="submit" class="button<?php echo $partnership->is_pending() ? '' : ' button-primary'; ?>">
									<?php esc_html_e( 'Save', 'wb-ads-rotator-with-split-test' ); ?>
								</button>

								<?php if ( $partnership->is_pending() ) : ?>
									<button type="submit" name="wbam_partnership_decision" value="accepted" class="button button-primary">
										<?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?>
										<?php esc_html_e( 'Accept', 'wb-ads-rotator-with-split-test' ); ?>
									</button>
									<button type="submit" name="wbam_partnership_decision" value="rejected" class="button wbam-button-reject">
										<?php echo wbam_icon( 'x', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?>
										<?php esc_html_e( 'Reject', 'wb-ads-rotator-with-split-test' ); ?>
									</button>
								<?php endif; ?>

								<a href="mailto:<?php echo esc_attr( $partnership->email ); ?>?subject=<?php echo esc_attr( rawurlencode( __( 'Re: Your partnership request', 'wb-ads-rotator-with-split-test' ) ) ); ?>" class="button">
									<?php echo wbam_icon( 'mail', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?>
									<?php esc_html_e( 'Email requester', 'wb-ads-rotator-with-split-test' ); ?>
								</a>
							</div>
							<p class="description"><?php esc_html_e( 'Accepting or rejecting emails the requester, with your reply.', 'wb-ads-rotator-with-split-test' ); ?></p>
						</form>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Show admin notices.
	 */
	private function show_notices() {
		// Read-only post-redirect message lookup; no state mutation.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read of message key from redirect query to display a notice.
		if ( ! isset( $_GET['message'] ) ) {
			return;
		}

		// Name the request and say what happened, the same outcome the
		// requester reads in their email (accepted / not accepted).
		$request  = isset( $_GET['request'] ) ? $this->manager->get( absint( $_GET['request'] ) ) : null;
		$who      = $request ? (string) $request->name : '';
		$messages = array(
			/* translators: %s: requester name */
			'accepted'      => array( 'success', '' !== $who ? sprintf( __( 'Accepted %s\'s request. They were emailed.', 'wb-ads-rotator-with-split-test' ), $who ) : __( 'Partnership request accepted.', 'wb-ads-rotator-with-split-test' ) ),
			/* translators: %s: requester name */
			'rejected'      => array( 'success', '' !== $who ? sprintf( __( 'Rejected %s\'s request. They were emailed that it was not accepted.', 'wb-ads-rotator-with-split-test' ), $who ) : __( 'Partnership request rejected.', 'wb-ads-rotator-with-split-test' ) ),
			/* translators: %s: requester name */
			'spam'          => array( 'success', '' !== $who ? sprintf( __( 'Marked %s\'s request as spam. No email was sent.', 'wb-ads-rotator-with-split-test' ), $who ) : __( 'Partnership request marked as spam.', 'wb-ads-rotator-with-split-test' ) ),
			'deleted'       => array( 'success', __( 'Partnership request deleted.', 'wb-ads-rotator-with-split-test' ) ),
			/* translators: %s: requester name */
			'updated'       => array( 'success', '' !== $who ? sprintf( __( 'Saved %s\'s request. No email was sent, because the status did not change.', 'wb-ads-rotator-with-split-test' ), $who ) : __( 'Partnership request saved.', 'wb-ads-rotator-with-split-test' ) ),
			'update_failed' => array( 'error', __( 'The request could not be saved. Please try again.', 'wb-ads-rotator-with-split-test' ) ),
		);

		$count = isset( $_GET['count'] ) ? absint( $_GET['count'] ) : 0;
		/* translators: %s: number of requests */
		$messages['bulk_accept'] = array( 'success', sprintf( _n( '%s request accepted.', '%s requests accepted.', $count, 'wb-ads-rotator-with-split-test' ), number_format_i18n( $count ) ) );
		/* translators: %s: number of requests */
		$messages['bulk_reject'] = array( 'success', sprintf( _n( '%s request rejected.', '%s requests rejected.', $count, 'wb-ads-rotator-with-split-test' ), number_format_i18n( $count ) ) );
		/* translators: %s: number of requests */
		$messages['bulk_spam'] = array( 'success', sprintf( _n( '%s request marked as spam.', '%s requests marked as spam.', $count, 'wb-ads-rotator-with-split-test' ), number_format_i18n( $count ) ) );
		/* translators: %s: number of requests */
		$messages['bulk_delete'] = array( 'success', sprintf( _n( '%s request deleted.', '%s requests deleted.', $count, 'wb-ads-rotator-with-split-test' ), number_format_i18n( $count ) ) );
		$messages['bulk_none']   = array( 'warning', __( 'Pick a bulk action and at least one request.', 'wb-ads-rotator-with-split-test' ) );

		$message_key = sanitize_text_field( wp_unslash( $_GET['message'] ) );
		// phpcs:enable

		if ( isset( $messages[ $message_key ] ) ) {
			printf(
				'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
				esc_attr( $messages[ $message_key ][0] ),
				esc_html( $messages[ $message_key ][1] )
			);
		}
	}
}
