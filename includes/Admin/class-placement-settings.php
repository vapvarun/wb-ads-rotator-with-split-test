<?php
/**
 * Placements settings table.
 *
 * Renders the two-gate placement matrix on the Settings screen and counts
 * how many live creatives each slot carries, so an admin closing a slot
 * can see what it costs before they save.
 *
 * @package WB_Ad_Manager
 * @since   2.11.0
 */

namespace WBAM\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Placements settings table.
 */
class Placement_Settings {

	/**
	 * Enabled-ad count per placement ID.
	 *
	 * One grouped pass over the ad meta rather than a query per row — the
	 * settings screen lists every registered placement, and a per-row
	 * query would be an N+1 that grows with every integration module.
	 *
	 * `_wbam_placements` is a serialized array, so it cannot be GROUP BY'd
	 * in SQL. We fetch the enabled ads' meta in one IN() query and tally
	 * in PHP. Ad counts are in the hundreds at most, never the thousands.
	 *
	 * Only published ads count. This number is what the close-a-slot
	 * confirm quotes ("N active ad(s) will stop rendering"), and delivery
	 * runs through Placement_Engine::get_ads_for_placement(), whose
	 * get_posts() call defaults to post_status=publish. Counting drafts,
	 * pending, private or scheduled ads here would overstate the damage and
	 * make the warning untrustworthy. The same goes for a published ad that
	 * cannot show (ended, scheduled, no image, no live campaign in Pro) or
	 * whose size does not fit the placement: only Ad_Status "Live" counts,
	 * and only in the placements its size fits (card 10344383905).
	 *
	 * @since 2.11.0
	 * @return array<string,int> Placement ID => live ad count.
	 */
	public static function get_ad_counts() {
		return array_map( 'count', self::live_ads_by_placement() );
	}

	/**
	 * The live ads in each placement (the ones get_ad_counts() counts), so
	 * a screen can ask which of them are house ads (Pro's Placement
	 * Inventory, card 10579127599).
	 *
	 * @since 3.2.0
	 * @return array<string,int[]> Placement ID => live ad IDs.
	 */
	public static function live_ads_by_placement() {
		global $wpdb;

		$key    = 'placement_live_ads:' . wp_cache_get_last_changed( 'posts' ) . ':' . wp_cache_get_last_changed( \WBAM\Core\Ad_Serving::GROUP );
		$cached = wp_cache_get( $key, \WBAM\Core\Ad_Serving::GROUP );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- aggregate for an
		// admin screen, cached below and invalidated on wbam_save_ad_meta.
		$rows = $wpdb->get_results(
			"SELECT pm.post_id, pm.meta_value
			   FROM {$wpdb->postmeta} pm
			   JOIN {$wpdb->postmeta} en
			     ON en.post_id = pm.post_id
			    AND en.meta_key = '_wbam_enabled'
			    AND en.meta_value = '1'
			   JOIN {$wpdb->posts} p
			     ON p.ID = pm.post_id
			    AND p.post_type = 'wbam-ad'
			    AND p.post_status = 'publish'
			  WHERE pm.meta_key = '_wbam_placements'"
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery

		\WBAM\Core\Ad_Status::prime( wp_list_pluck( (array) $rows, 'post_id' ) );

		$by_slug = array();
		foreach ( (array) $rows as $row ) {
			if ( \WBAM\Core\Ad_Status::LIVE !== \WBAM\Core\Ad_Status::get( (int) $row->post_id )['state'] ) {
				continue;
			}
			$slugs = array_values( array_filter( (array) maybe_unserialize( $row->meta_value ) ) );
			if ( $slugs && function_exists( 'wbam_split_placements_by_fit' ) ) {
				$slugs = wbam_split_placements_by_fit( (int) $row->post_id, $slugs )['kept'];
			}
			foreach ( $slugs as $slug ) {
				$slug = sanitize_key( (string) $slug );
				if ( '' === $slug ) {
					continue;
				}
				$by_slug[ $slug ][] = (int) $row->post_id;
			}
		}

		wp_cache_set( $key, $by_slug, \WBAM\Core\Ad_Serving::GROUP, HOUR_IN_SECONDS );

		return $by_slug;
	}

	/**
	 * Drop the cached counts when an ad's placements change.
	 *
	 * @since 2.11.0
	 * @return void
	 */
	public static function clear_count_cache() {
		wp_cache_set_last_changed( \WBAM\Core\Ad_Serving::GROUP );
	}

	/**
	 * Render the two-gate placement matrix.
	 *
	 * Lists EVERY registered placement, not just selectable ones — an
	 * admin must be able to re-open a slot the site gate has closed, and
	 * a closed slot is absent from get_selectable_placements() by design.
	 *
	 * Emits two transport-only hidden fields after the table:
	 * `placement_gates_submitted` says the matrix was part of this request,
	 * and `placement_gates_offered` lists the exact rows it drew. Without
	 * them Settings::sanitize_settings() cannot tell "the admin unticked
	 * everything" from "this POST never contained the matrix" — an
	 * unticked checkbox posts nothing either way. Neither field is stored;
	 * see Settings_Helper::GATE_NONE for the encoding they feed.
	 *
	 * @since 2.11.0
	 * @return void
	 */
	public static function render_table() {
		$engine     = \WBAM\Modules\Placements\Placement_Engine::get_instance();
		$counts     = self::get_ad_counts();
		$site       = \WBAM\Core\Settings_Helper::enabled_placements();
		$advertiser = \WBAM\Core\Settings_Helper::advertiser_placements();
		$all_open   = empty( $site );
		$grouped    = $engine->get_placements_grouped();
		$option     = \WBAM\Admin\Settings::OPTION_NAME;
		$offered    = array();

		// The Advertisers column gates which slots may be SOLD, which only
		// means anything once the Pro advertiser portal exists. Free has no
		// portal, packages, or submissions, so the column is three clicks of
		// confusion with nothing behind it. Drawing it is Pro's call.
		$show_adv = defined( 'WBAM_PRO_VERSION' );

		// Extra column(s) an active add-on wants in this same matrix - e.g.
		// Pro's rotation module adds "Max ads at once" here instead of repeating
		// every placement in its own separate card (owner decision, admin
		// polish audit item 3b). Gated on has_action() so a bare Free
		// install draws no empty column.
		$show_extra = has_action( 'wbam_placement_matrix_cell' );

		// The owner's own placements: what keeps each one sold (one query),
		// and the forms their buttons submit, printed outside the settings
		// <form> (forms cannot nest).
		$own  = \WBAM\Modules\Placements\Slot_Placement::stored();
		$uses = \WBAM\Modules\Placements\Slot_Placement::uses( array_map( array( '\WBAM\Modules\Placements\Slot_Placement', 'id_for' ), array_keys( $own ) ) );
		add_action(
			'admin_footer',
			static function () use ( $own ) {
				self::render_forms( array_keys( $own ) );
			}
		);
		self::render_notice();

		// Column header text is reused as the mobile card's row label (via
		// the `data-label` attribute + a CSS `content: attr()` rule below
		// 782px — see .wbam-placement-matrix in assets/css/admin.css).
		// Fetched once so the <thead> and every stacked row agree.
		$label_site = __( 'On', 'wb-ads-rotator-with-split-test' );
		$label_adv  = __( 'Advertisers', 'wb-ads-rotator-with-split-test' );
		$label_ads  = __( 'Live ads', 'wb-ads-rotator-with-split-test' );
		?>
		<div class="wbam-placement-matrix__scroll">
		<table class="widefat wbam-placement-matrix" role="table">
			<thead role="rowgroup">
				<tr role="row">
					<th scope="col" role="columnheader"><?php esc_html_e( 'Placement', 'wb-ads-rotator-with-split-test' ); ?></th>
					<th scope="col" role="columnheader"><?php echo esc_html( $label_site ); ?></th>
					<?php if ( $show_adv ) : ?>
						<th scope="col" role="columnheader"><?php echo esc_html( $label_adv ); ?></th>
					<?php endif; ?>
					<th scope="col" role="columnheader"><?php echo esc_html( $label_ads ); ?></th>
					<?php if ( $show_extra ) : ?>
						<?php
						/**
						 * Fires inside the placement matrix's <thead> row, after the
						 * built-in columns, when an active add-on has registered a
						 * wbam_placement_matrix_cell callback. Echo one <th> per
						 * extra column added in the row below.
						 *
						 * @since 3.2.0
						 */
						do_action( 'wbam_placement_matrix_head' );
						?>
					<?php endif; ?>
				</tr>
			</thead>
			<tbody role="rowgroup">
			<?php foreach ( $grouped as $group => $placements ) : ?>
				<tr class="wbam-placement-matrix__group" role="row">
					<th colspan="<?php echo (int) ( 3 + $show_adv + $show_extra ); ?>" scope="colgroup" role="columnheader"><?php echo esc_html( \WBAM\Modules\Placements\Placement_Engine::group_label( (string) $group ) ); ?></th>
				</tr>
				<?php
				foreach ( $placements as $id => $placement ) :
					if ( ! $placement->show_in_selector() ) {
						continue;
					}
					$offered[]   = (string) $id;
					$count       = isset( $counts[ $id ] ) ? (int) $counts[ $id ] : 0;
					$site_on     = $all_open || in_array( $id, $site, true );
					$adv_on      = empty( $advertiser ) || in_array( $id, $advertiser, true );
					$unavailable = ! $placement->is_available();
					?>
					<tr role="row"<?php echo $unavailable ? ' class="wbam-placement-matrix__row--unavailable"' : ''; ?>>
						<td role="cell">
							<strong><?php echo esc_html( $placement->get_name() ); ?></strong>
							<span class="description"><?php echo esc_html( $placement->get_description() ); ?></span>
							<?php if ( $unavailable ) : ?>
								<em><?php esc_html_e( 'Integration inactive', 'wb-ads-rotator-with-split-test' ); ?></em>
							<?php endif; ?>
							<?php
							if ( \WBAM\Modules\Placements\Slot_Placement::is_slot_id( $id ) ) {
								self::render_own_row_tools( (string) $id, $placement->get_name(), $uses[ $id ] ?? array() );
							} elseif ( 'between_posts' === $id ) {
								self::render_between_posts_fields();
							}
							?>
						</td>
						<td role="cell" data-label="<?php echo esc_attr( $label_site ); ?>">
							<label>
								<span class="screen-reader-text">
									<?php
									/* translators: %s: placement name. */
									echo esc_html( sprintf( __( 'Use %s on this site', 'wb-ads-rotator-with-split-test' ), $placement->get_name() ) );
									?>
								</span>
								<input type="checkbox"
									class="wbam-gate-site"
									data-placement="<?php echo esc_attr( $id ); ?>"
									data-count="<?php echo esc_attr( (string) $count ); ?>"
									name="<?php echo esc_attr( $option . '[enabled_placements][]' ); ?>"
									value="<?php echo esc_attr( $id ); ?>"
									<?php checked( $site_on ); ?> />
							</label>
						</td>
						<?php if ( $show_adv ) : ?>
							<td role="cell" data-label="<?php echo esc_attr( $label_adv ); ?>">
								<label>
									<span class="screen-reader-text">
										<?php
										/* translators: %s: placement name. */
										echo esc_html( sprintf( __( 'Sell %s to advertisers', 'wb-ads-rotator-with-split-test' ), $placement->get_name() ) );
										?>
									</span>
									<input type="checkbox"
										class="wbam-gate-advertiser"
										data-placement="<?php echo esc_attr( $id ); ?>"
										name="<?php echo esc_attr( $option . '[advertiser_placements][]' ); ?>"
										value="<?php echo esc_attr( $id ); ?>"
										<?php checked( $adv_on ); ?>
										<?php disabled( ! $site_on ); ?> />
								</label>
							</td>
						<?php endif; ?>
						<td role="cell" data-label="<?php echo esc_attr( $label_ads ); ?>"><?php echo esc_html( (string) $count ); ?></td>
						<?php if ( $show_extra ) : ?>
							<?php
							/**
							 * Fires once per placement row in the matrix, after the
							 * built-in "Live ads" cell, when an active add-on has
							 * registered a callback here (see wbam_placement_matrix_head
							 * for the matching header cell). Echo one <td> matching the
							 * extra header column.
							 *
							 * @since 3.2.0
							 * @param string                                        $id        Placement slug.
							 * @param \WBAM\Modules\Placements\Placement_Interface $placement Placement instance for this row.
							 */
							do_action( 'wbam_placement_matrix_cell', $id, $placement );
							?>
						<?php endif; ?>
					</tr>
				<?php endforeach; ?>
			<?php endforeach; ?>
			</tbody>
		</table>
		</div>
		<?php if ( ! $show_adv ) : ?>
			<p class="description wbam-placement-matrix__upsell">
				<?php
				printf(
					/* translators: %s: link to the Upgrade to PRO screen. */
					esc_html__( 'Want to sell these placements to advertisers and take submissions? That needs %s.', 'wb-ads-rotator-with-split-test' ),
					'<a href="' . esc_url( admin_url( 'edit.php?post_type=wbam-ad&page=wbam-upgrade' ) ) . '">' . esc_html__( 'WB Ad Manager Pro', 'wb-ads-rotator-with-split-test' ) . '</a>'
				);
				?>
			</p>
		<?php endif; ?>
		<?php self::render_add_fields(); ?>
		<input type="hidden" name="<?php echo esc_attr( $option . '[placement_gates_submitted]' ); ?>" value="1" />
		<input type="hidden" name="<?php echo esc_attr( $option . '[placement_gates_offered]' ); ?>" value="<?php echo esc_attr( implode( ',', $offered ) ); ?>" />
		<?php if ( $show_adv ) : ?>
			<?php // Says the Advertisers column was on screen. Without it a free-side save reads as "every sell box unticked" and stores GATE_NONE. ?>
			<input type="hidden" name="<?php echo esc_attr( $option . '[placement_gates_adv_submitted]' ); ?>" value="1" />
		<?php endif; ?>
		<?php
	}

	/**
	 * Where the owner adds a placement (the field under the matrix).
	 *
	 * @since 3.2.0
	 * @return string
	 */
	public static function add_url() {
		return \WBAM\Core\Admin_Links::settings( 'ads-display' ) . '#wbam-add-placement';
	}

	/**
	 * Rename / remove tools on an own placement's matrix row. A placement in
	 * use has no Remove button: the row says what uses it.
	 *
	 * @since 3.2.0
	 * @param string   $id   Placement id.
	 * @param string   $name Current name.
	 * @param string[] $uses What keeps it sold.
	 * @return void
	 */
	private static function render_own_row_tools( $id, $name, array $uses ) {
		$field = 'wbam-placement-name-' . $id;
		?>
		<span class="description"><?php esc_html_e( 'Shows where a WB Ad widget (Rotate ads from) or the WB Ad Placement block is set to it.', 'wb-ads-rotator-with-split-test' ); ?></span>
		<details class="wbam-own-placement">
			<summary><?php esc_html_e( 'Rename or remove', 'wb-ads-rotator-with-split-test' ); ?></summary>
			<div class="wbam-own-placement__body">
				<div class="wbam-own-placement__field">
					<label for="<?php echo esc_attr( $field ); ?>"><?php esc_html_e( 'Name', 'wb-ads-rotator-with-split-test' ); ?></label>
					<input type="text" id="<?php echo esc_attr( $field ); ?>" name="name" maxlength="60" value="<?php echo esc_attr( $name ); ?>" form="<?php echo esc_attr( 'wbam-rename-' . $id ); ?>" />
					<button type="submit" class="button" form="<?php echo esc_attr( 'wbam-rename-' . $id ); ?>">
						<?php echo wbam_icon( 'pencil', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wbam_icon() escapes its own markup. ?>
						<?php esc_html_e( 'Rename', 'wb-ads-rotator-with-split-test' ); ?>
					</button>
				</div>
				<?php if ( $uses ) : ?>
					<p class="wbam-own-placement__in-use"><?php esc_html_e( 'Sold, so it cannot be removed. Take it off these first:', 'wb-ads-rotator-with-split-test' ); ?></p>
					<ul class="wbam-own-placement__uses">
						<?php foreach ( $uses as $use ) : ?>
							<li><?php echo esc_html( $use ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php else : ?>
					<button type="submit" class="button wbam-own-placement__remove" form="<?php echo esc_attr( 'wbam-remove-' . $id ); ?>">
						<?php echo wbam_icon( 'trash-2', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wbam_icon() escapes its own markup. ?>
						<?php
						/* translators: %s: placement name. */
						echo esc_html( sprintf( __( 'Remove %s', 'wb-ads-rotator-with-split-test' ), $name ) );
						?>
					</button>
				<?php endif; ?>
			</div>
		</details>
		<?php
	}

	/**
	 * Where the Between Posts slot sits, set once for the whole site so it
	 * is the same sellable position on every page (owner decision 7, card
	 * 10342761510). Both fields always post a value.
	 *
	 * @since 3.2.0
	 * @return void
	 */
	private static function render_between_posts_fields() {
		$option = \WBAM\Admin\Settings::OPTION_NAME;
		$every  = \WBAM\Modules\Placements\Between_Posts_Placement::every();
		$max    = \WBAM\Modules\Placements\Between_Posts_Placement::per_page();
		?>
		<span class="wbam-placement-position">
			<span class="wbam-placement-position__field">
				<label for="wbam-between-posts-every"><?php esc_html_e( 'After every', 'wb-ads-rotator-with-split-test' ); ?></label>
				<input type="number" id="wbam-between-posts-every" name="<?php echo esc_attr( $option . '[between_posts_every]' ); ?>" value="<?php echo esc_attr( (string) $every ); ?>" min="1" max="20" step="1" />
				<span><?php esc_html_e( 'posts', 'wb-ads-rotator-with-split-test' ); ?></span>
			</span>
			<span class="wbam-placement-position__field">
				<label for="wbam-between-posts-max"><?php esc_html_e( 'Up to', 'wb-ads-rotator-with-split-test' ); ?></label>
				<select id="wbam-between-posts-max" name="<?php echo esc_attr( $option . '[between_posts_max]' ); ?>">
					<?php for ( $i = 1; $i <= \WBAM\Modules\Placements\Between_Posts_Placement::MAX_PER_PAGE; $i++ ) : ?>
						<option value="<?php echo esc_attr( (string) $i ); ?>" <?php selected( $max, $i ); ?>><?php echo esc_html( (string) $i ); ?></option>
					<?php endfor; ?>
				</select>
				<span><?php esc_html_e( 'per page', 'wb-ads-rotator-with-split-test' ); ?></span>
			</span>
		</span>
		<?php
	}

	/**
	 * "Add a placement": name and size, under the matrix.
	 *
	 * @since 3.2.0
	 * @return void
	 */
	private static function render_add_fields() {
		?>
		<div class="wbam-own-placements" id="wbam-add-placement">
			<h3><?php esc_html_e( 'Add a placement', 'wb-ads-rotator-with-split-test' ); ?></h3>
			<p class="description"><?php esc_html_e( 'Name a spot you sell on its own, like "Top Sidebar" and "Bottom Sidebar". Then set a WB Ad widget (Rotate ads from) or the WB Ad Placement block to it.', 'wb-ads-rotator-with-split-test' ); ?></p>
			<div class="wbam-own-placements__form">
				<div class="wbam-own-placements__field">
					<label for="wbam-new-placement-name"><?php esc_html_e( 'Name', 'wb-ads-rotator-with-split-test' ); ?></label>
					<input type="text" id="wbam-new-placement-name" name="name" maxlength="60" form="wbam-add-placement-form" />
				</div>
				<div class="wbam-own-placements__field">
					<label for="wbam-new-placement-shape"><?php esc_html_e( 'Size', 'wb-ads-rotator-with-split-test' ); ?></label>
					<select id="wbam-new-placement-shape" name="shape" form="wbam-add-placement-form">
						<?php foreach ( \WBAM\Core\Placement_Format_Map::shape_labels() as $shape => $label ) : ?>
							<option value="<?php echo esc_attr( $shape ); ?>" <?php selected( 'box', $shape ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<button type="submit" class="button" form="wbam-add-placement-form">
					<?php echo wbam_icon( 'plus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wbam_icon() escapes its own markup. ?>
					<?php esc_html_e( 'Add placement', 'wb-ads-rotator-with-split-test' ); ?>
				</button>
			</div>
		</div>
		<?php
	}

	/**
	 * The forms the add / rename / remove buttons submit, outside the
	 * settings form. Fields join them through their `form` attribute.
	 *
	 * @since 3.2.0
	 * @param string[] $slugs Stored slugs.
	 * @return void
	 */
	private static function render_forms( array $slugs ) {
		$url = admin_url( 'admin-post.php' );
		?>
		<form id="wbam-add-placement-form" method="post" action="<?php echo esc_url( $url ); ?>" hidden>
			<input type="hidden" name="action" value="wbam_add_placement" />
			<?php wp_nonce_field( 'wbam_add_placement', '_wpnonce', false ); ?>
		</form>
		<?php foreach ( $slugs as $slug ) : ?>
			<?php $id = \WBAM\Modules\Placements\Slot_Placement::id_for( $slug ); ?>
			<?php foreach ( array( 'rename', 'remove' ) as $op ) : ?>
				<form id="<?php echo esc_attr( 'wbam-' . $op . '-' . $id ); ?>" method="post" action="<?php echo esc_url( $url ); ?>" hidden>
					<input type="hidden" name="action" value="<?php echo esc_attr( 'wbam_' . $op . '_placement' ); ?>" />
					<input type="hidden" name="placement" value="<?php echo esc_attr( $id ); ?>" />
					<?php wp_nonce_field( 'wbam_' . $op . '_placement_' . $id, '_wpnonce', false ); ?>
				</form>
			<?php endforeach; ?>
		<?php endforeach; ?>
		<?php
	}

	/**
	 * Result of the last add / rename / remove.
	 *
	 * @since 3.2.0
	 * @return void
	 */
	private static function render_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only message key mapped to fixed strings.
		$code     = isset( $_GET['wbam_placement'] ) ? sanitize_key( wp_unslash( $_GET['wbam_placement'] ) ) : '';
		$messages = array(
			'added'   => array( 'success', __( 'Placement added. Set a WB Ad widget or the WB Ad Placement block to it to start showing ads there.', 'wb-ads-rotator-with-split-test' ) ),
			'renamed' => array( 'success', __( 'Placement renamed. Ads, packages and widgets using it keep working.', 'wb-ads-rotator-with-split-test' ) ),
			'removed' => array( 'success', __( 'Placement removed.', 'wb-ads-rotator-with-split-test' ) ),
			'in_use'  => array( 'error', __( 'That placement is sold, so it was not removed. Take it off the ads and packages listed under it first.', 'wb-ads-rotator-with-split-test' ) ),
			'taken'   => array( 'error', __( 'A placement with that name already exists. Pick another name.', 'wb-ads-rotator-with-split-test' ) ),
			'invalid' => array( 'error', __( 'Enter a name and pick a size.', 'wb-ads-rotator-with-split-test' ) ),
		);
		// A later settings save returns to the same URL: its own notice wins.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flag.
		if ( ! isset( $messages[ $code ] ) || isset( $_GET['settings-updated'] ) ) {
			return;
		}
		printf( '<div class="notice notice-%1$s inline"><p>%2$s</p></div>', esc_attr( $messages[ $code ][0] ), esc_html( $messages[ $code ][1] ) );
	}

	/**
	 * Add an own placement.
	 *
	 * @since 3.2.0
	 * @return void
	 */
	public static function handle_add() {
		self::guard( 'wbam_add_placement' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$name  = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$shape = isset( $_POST['shape'] ) ? sanitize_key( wp_unslash( $_POST['shape'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$slots = \WBAM\Modules\Placements\Slot_Placement::stored();

		if ( '' === $name || ! isset( \WBAM\Core\Placement_Format_Map::shape_labels()[ $shape ] ) ) {
			self::done( 'invalid' );
		}
		if ( self::name_taken( $name, '' ) ) {
			self::done( 'taken' );
		}
		$slots[ \WBAM\Modules\Placements\Slot_Placement::new_slug( $name, $slots ) ] = array(
			'name'  => $name,
			'shape' => $shape,
		);
		\WBAM\Core\Settings_Helper::update( \WBAM\Modules\Placements\Slot_Placement::SETTING, $slots );
		self::done( 'added' );
	}

	/**
	 * Rename an own placement. The id stays, so nothing using it breaks.
	 *
	 * @since 3.2.0
	 * @return void
	 */
	public static function handle_rename() {
		$slug  = self::posted_slug( 'rename' );
		$slots = \WBAM\Modules\Placements\Slot_Placement::stored();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in posted_slug().
		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';

		if ( '' === $name ) {
			self::done( 'invalid' );
		}
		if ( self::name_taken( $name, \WBAM\Modules\Placements\Slot_Placement::id_for( $slug ) ) ) {
			self::done( 'taken' );
		}
		$slots[ $slug ]['name'] = $name;
		\WBAM\Core\Settings_Helper::update( \WBAM\Modules\Placements\Slot_Placement::SETTING, $slots );
		self::done( 'renamed' );
	}

	/**
	 * Remove an own placement, refused while anything uses it.
	 *
	 * @since 3.2.0
	 * @return void
	 */
	public static function handle_remove() {
		$slug  = self::posted_slug( 'remove' );
		$id    = \WBAM\Modules\Placements\Slot_Placement::id_for( $slug );
		$slots = \WBAM\Modules\Placements\Slot_Placement::stored();

		if ( \WBAM\Modules\Placements\Slot_Placement::uses( array( $id ) )[ $id ] ) {
			self::done( 'in_use' );
		}
		unset( $slots[ $slug ] );
		\WBAM\Core\Settings_Helper::update( \WBAM\Modules\Placements\Slot_Placement::SETTING, $slots );
		self::done( 'removed' );
	}

	/**
	 * Capability and nonce check for the three handlers.
	 *
	 * @param string $action Nonce action.
	 * @return void
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'wb-ads-rotator-with-split-test' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * The stored slug a rename/remove request is for, after its checks.
	 *
	 * @param string $op 'rename' or 'remove'.
	 * @return string
	 */
	private static function posted_slug( $op ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked below, bound to this id.
		$id = isset( $_POST['placement'] ) ? sanitize_key( wp_unslash( $_POST['placement'] ) ) : '';
		self::guard( 'wbam_' . $op . '_placement_' . $id );
		$slug = substr( $id, strlen( \WBAM\Modules\Placements\Slot_Placement::PREFIX ) );
		if ( ! \WBAM\Modules\Placements\Slot_Placement::is_slot_id( $id ) || ! isset( \WBAM\Modules\Placements\Slot_Placement::stored()[ $slug ] ) ) {
			// Already removed in another tab: nothing left to do.
			self::done( 'removed' );
		}

		return $slug;
	}

	/**
	 * Whether another placement already has this name (built-in or own).
	 *
	 * @param string $name    Name to check.
	 * @param string $exclude Placement id being renamed, '' when adding.
	 * @return bool
	 */
	private static function name_taken( $name, $exclude ) {
		foreach ( \WBAM\Modules\Placements\Placement_Engine::get_instance()->get_placements() as $id => $placement ) {
			if ( $id !== $exclude && 0 === strcasecmp( $placement->get_name(), $name ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Back to the placements matrix with a message.
	 *
	 * @param string $code Message key (see render_notice()).
	 * @return void
	 */
	private static function done( $code ) {
		wp_safe_redirect( add_query_arg( 'wbam_placement', $code, \WBAM\Core\Admin_Links::settings( 'ads-display' ) ) . '#wbam-jump-wbam_placements' );
		exit;
	}
}
