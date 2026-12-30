<?php
/**
 * Display Options Admin
 *
 * @package WB_Ad_Manager
 * @since   1.0.0
 */

namespace WBAM\Admin;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
use WBAM\Core\Settings_Helper;
use WBAM\Core\Singleton;
use WBAM\Modules\GeoTargeting\Geo_Engine;

/**
 * Display Options class.
 */
class Display_Options {

	use Singleton;

	/**
	 * Initialize.
	 */
	public function init() {
		add_action( 'add_meta_boxes', array( $this, 'add_metaboxes' ), 20 );
		add_action( 'save_post', array( $this, 'save_meta' ), 10, 2 );
	}

	/**
	 * Add metaboxes.
	 */
	public function add_metaboxes() {
		add_meta_box(
			'wbam-display-rules',
			__( 'Display rules', 'wb-ads-rotator-with-split-test' ),
			array( $this, 'render_display_rules' ),
			'wbam-ad',
			'normal',
			'default'
		);

		add_meta_box(
			'wbam-schedule',
			__( 'Schedule', 'wb-ads-rotator-with-split-test' ),
			array( $this, 'render_schedule' ),
			'wbam-ad',
			'side',
			'default'
		);

		add_meta_box(
			'wbam-visitor-conditions',
			__( 'Visitor conditions', 'wb-ads-rotator-with-split-test' ),
			array( $this, 'render_visitor_conditions' ),
			'wbam-ad',
			'normal',
			'default'
		);

		add_meta_box(
			'wbam-geo-targeting',
			__( 'Geo targeting', 'wb-ads-rotator-with-split-test' ),
			array( $this, 'render_geo_targeting' ),
			'wbam-ad',
			'normal',
			'default'
		);
	}

	/**
	 * Render display rules metabox.
	 *
	 * @param \WP_Post $post Post.
	 */
	public function render_display_rules( $post ) {
		$rules      = get_post_meta( $post->ID, '_wbam_display_rules', true );
		$rules      = is_array( $rules ) ? $rules : array();
		$display_on = isset( $rules['display_on'] ) ? $rules['display_on'] : 'all';

		// Category/tag/post IDs are numeric; normalise to int on read so a
		// strict in_array() below matches regardless of whether they were
		// saved as ints or (older/legacy) strings — see sanitize_display_rules().
		$post_types     = isset( $rules['post_types'] ) ? $rules['post_types'] : array();
		$categories     = isset( $rules['categories'] ) ? array_map( 'absint', $rules['categories'] ) : array();
		$tags           = isset( $rules['tags'] ) ? array_map( 'absint', $rules['tags'] ) : array();
		$page_types     = isset( $rules['page_types'] ) ? $rules['page_types'] : array();
		$specific_posts = isset( $rules['posts'] ) ? array_map( 'absint', $rules['posts'] ) : array();
		$exclude_posts  = isset( $rules['exclude_posts'] ) ? array_map( 'absint', $rules['exclude_posts'] ) : array();
		$exclude_cats   = isset( $rules['exclude_categories'] ) ? array_map( 'absint', $rules['exclude_categories'] ) : array();
		$exclude_tags   = isset( $rules['exclude_tags'] ) ? array_map( 'absint', $rules['exclude_tags'] ) : array();
		$exclude_pages  = isset( $rules['exclude_page_types'] ) ? $rules['exclude_page_types'] : array();
		?>
		<div class="wbam-display-rules">
			<div class="wbam-rule-section">
				<label class="wbam-section-label"><?php esc_html_e( 'Show this ad on:', 'wb-ads-rotator-with-split-test' ); ?></label>
				<div class="wbam-radio-group">
					<label class="wbam-radio-option">
						<input type="radio" name="wbam_display_rules[display_on]" value="all" <?php checked( $display_on, 'all' ); ?> />
						<span><?php esc_html_e( 'All pages', 'wb-ads-rotator-with-split-test' ); ?></span>
						<span class="wbam-option-hint"><?php esc_html_e( 'Show everywhere, with optional exclusions below', 'wb-ads-rotator-with-split-test' ); ?></span>
					</label>
					<label class="wbam-radio-option">
						<input type="radio" name="wbam_display_rules[display_on]" value="specific" <?php checked( $display_on, 'specific' ); ?> />
						<span><?php esc_html_e( 'Specific pages', 'wb-ads-rotator-with-split-test' ); ?></span>
						<span class="wbam-option-hint"><?php esc_html_e( 'Only show on selected pages below', 'wb-ads-rotator-with-split-test' ); ?></span>
					</label>
				</div>
			</div>

			<div class="wbam-rule-section wbam-conditional-section" data-show-when="specific">
				<label class="wbam-section-label"><?php esc_html_e( 'Target by:', 'wb-ads-rotator-with-split-test' ); ?></label>
				<p class="description"><?php esc_html_e( 'The ad shows where ANY of these match. Pick at least one, or it shows nowhere.', 'wb-ads-rotator-with-split-test' ); ?></p>

				<?php // Specific Pages - Most specific targeting first. ?>
				<div class="wbam-rule-row">
					<label for="wbam_rules_posts"><?php esc_html_e( 'Selected pages', 'wb-ads-rotator-with-split-test' ); ?></label>
					<select id="wbam_rules_posts" name="wbam_display_rules[posts][]" multiple class="wbam-select2" data-rest="wp/v2/pages" data-placeholder="<?php esc_attr_e( 'Search pages...', 'wb-ads-rotator-with-split-test' ); ?>">
						<?php
						// The first 50 pages plus whatever is already selected; the
						// picker searches the rest over REST, so 2000+ pages stay cheap.
						$first_pages = get_pages(
							array(
								'sort_column' => 'post_title',
								'sort_order'  => 'ASC',
								'post_status' => 'publish',
								'number'      => 50,
							)
						);
						// Any status: get_pages() defaults to published, which dropped a
						// saved private or draft page from the select, so the next save
						// removed it from the rules.
						$selected_pages = $specific_posts
							? get_pages(
								array(
									'include'     => array_map( 'absint', $specific_posts ),
									'post_status' => array( 'publish', 'private', 'draft', 'pending', 'future' ),
								)
							)
							: array();
						$all_pages      = array();
						// get_pages() returns false on DB error.
						foreach ( array_merge( is_array( $selected_pages ) ? $selected_pages : array(), is_array( $first_pages ) ? $first_pages : array() ) as $page_item ) {
							$all_pages[ $page_item->ID ] = $page_item;
						}
						foreach ( $all_pages as $page_item ) :
							?>
							<option value="<?php echo esc_attr( $page_item->ID ); ?>" <?php selected( in_array( $page_item->ID, $specific_posts, true ) ); ?>>
								<?php echo esc_html( $page_item->post_title ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'Pick individual pages where this ad should appear.', 'wb-ads-rotator-with-split-test' ); ?></p>
				</div>

				<?php // Special Page Types - Front page, blog, archives, etc. ?>
				<div class="wbam-rule-row">
					<label><?php esc_html_e( 'Special templates', 'wb-ads-rotator-with-split-test' ); ?></label>
					<div class="wbam-checkbox-list">
						<?php
						$available_page_types = array(
							'front_page' => __( 'Front page', 'wb-ads-rotator-with-split-test' ),
							'blog'       => __( 'Blog page', 'wb-ads-rotator-with-split-test' ),
							'archive'    => __( 'Archives', 'wb-ads-rotator-with-split-test' ),
							'search'     => __( 'Search results', 'wb-ads-rotator-with-split-test' ),
							'404'        => __( '404 Page', 'wb-ads-rotator-with-split-test' ),
						);
						foreach ( $available_page_types as $key => $label ) :
							?>
							<label>
								<input type="checkbox" name="wbam_display_rules[page_types][]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $page_types, true ) ); ?> />
								<?php echo esc_html( $label ); ?>
							</label>
						<?php endforeach; ?>
					</div>
				</div>

				<?php // Content Types. ?>
				<div class="wbam-rule-row">
					<label><?php esc_html_e( 'Content types', 'wb-ads-rotator-with-split-test' ); ?></label>
					<div class="wbam-checkbox-list">
						<?php
						$available_types = get_post_types( array( 'public' => true ), 'objects' );
						foreach ( $available_types as $type ) :
							if ( 'wbam-ad' === $type->name || 'attachment' === $type->name ) {
								continue;
							}
							?>
							<label>
								<input type="checkbox" name="wbam_display_rules[post_types][]" value="<?php echo esc_attr( $type->name ); ?>" <?php checked( in_array( $type->name, $post_types, true ) ); ?> />
								<?php echo esc_html( $type->labels->singular_name ); ?>
							</label>
						<?php endforeach; ?>
					</div>
					<p class="description"><?php esc_html_e( 'Show on all content of these types.', 'wb-ads-rotator-with-split-test' ); ?></p>
				</div>

				<?php // Categories. ?>
				<div class="wbam-rule-row">
					<label for="wbam_rules_categories"><?php esc_html_e( 'Categories', 'wb-ads-rotator-with-split-test' ); ?></label>
					<select id="wbam_rules_categories" name="wbam_display_rules[categories][]" multiple class="wbam-select2" data-rest="wp/v2/categories" data-placeholder="<?php esc_attr_e( 'Select categories...', 'wb-ads-rotator-with-split-test' ); ?>">
						<?php
						$all_categories = self::term_choices( 'category', array_merge( $categories, $exclude_cats ) );
						foreach ( $all_categories as $cat ) :
							?>
							<option value="<?php echo esc_attr( $cat->term_id ); ?>" <?php selected( in_array( $cat->term_id, $categories, true ) ); ?>>
								<?php echo esc_html( $cat->name ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>

				<?php // Tags. ?>
				<div class="wbam-rule-row">
					<label for="wbam_rules_tags"><?php esc_html_e( 'Tags', 'wb-ads-rotator-with-split-test' ); ?></label>
					<select id="wbam_rules_tags" name="wbam_display_rules[tags][]" multiple class="wbam-select2" data-rest="wp/v2/tags" data-placeholder="<?php esc_attr_e( 'Select tags...', 'wb-ads-rotator-with-split-test' ); ?>">
						<?php
						$all_tags = self::term_choices( 'post_tag', array_merge( $tags, $exclude_tags ) );
						foreach ( $all_tags as $tag ) :
							?>
							<option value="<?php echo esc_attr( $tag->term_id ); ?>" <?php selected( in_array( $tag->term_id, $tags, true ) ); ?>>
								<?php echo esc_html( $tag->name ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>
			</div>

			<div class="wbam-rule-section wbam-conditional-section" data-show-when="all">
				<label class="wbam-section-label"><?php esc_html_e( 'Exclude from:', 'wb-ads-rotator-with-split-test' ); ?></label>

				<div class="wbam-rule-row">
					<label><?php esc_html_e( 'Special templates', 'wb-ads-rotator-with-split-test' ); ?></label>
					<div class="wbam-checkbox-list">
						<?php foreach ( $available_page_types as $key => $label ) : ?>
							<label>
								<input type="checkbox" name="wbam_display_rules[exclude_page_types][]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $exclude_pages, true ) ); ?> />
								<?php echo esc_html( $label ); ?>
							</label>
						<?php endforeach; ?>
					</div>
				</div>

				<div class="wbam-rule-row">
					<label for="wbam_rules_exclude_posts"><?php esc_html_e( 'Pages and posts', 'wb-ads-rotator-with-split-test' ); ?></label>
					<select id="wbam_rules_exclude_posts" name="wbam_display_rules[exclude_posts][]" multiple class="wbam-select2" data-rest="wp/v2/search" data-placeholder="<?php esc_attr_e( 'Search pages and posts to exclude...', 'wb-ads-rotator-with-split-test' ); ?>">
						<?php
						// The saved ones, any type and status, then the first pages and the
						// newest of every other type; the picker searches or scrolls to the rest.
						_prime_post_caches( $exclude_posts, false, false );
						$exclude_choices = array();
						$first_others    = get_posts(
							array(
								'post_type'      => array_diff(
									get_post_types(
										array(
											'public'       => true,
											'show_in_rest' => true,
										)
									),
									array( 'page', 'attachment', 'wbam-ad' )
								),
								'post_status'    => 'publish',
								'posts_per_page' => 50,
							)
						);
						foreach ( array_merge( array_filter( array_map( 'get_post', $exclude_posts ) ), is_array( $first_pages ) ? $first_pages : array(), $first_others ) as $page_item ) {
							$exclude_choices[ $page_item->ID ] = $page_item;
						}
						foreach ( $exclude_choices as $page_item ) :
							?>
							<option value="<?php echo esc_attr( (string) $page_item->ID ); ?>" <?php selected( in_array( $page_item->ID, $exclude_posts, true ) ); ?>>
								<?php echo esc_html( $page_item->post_title ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>

				<div class="wbam-rule-row">
					<label for="wbam_rules_exclude_categories"><?php esc_html_e( 'Categories', 'wb-ads-rotator-with-split-test' ); ?></label>
					<select id="wbam_rules_exclude_categories" name="wbam_display_rules[exclude_categories][]" multiple class="wbam-select2" data-rest="wp/v2/categories" data-placeholder="<?php esc_attr_e( 'Select categories to exclude...', 'wb-ads-rotator-with-split-test' ); ?>">
						<?php foreach ( $all_categories as $cat ) : ?>
							<option value="<?php echo esc_attr( $cat->term_id ); ?>" <?php selected( in_array( $cat->term_id, $exclude_cats, true ) ); ?>>
								<?php echo esc_html( $cat->name ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>

				<div class="wbam-rule-row">
					<label for="wbam_rules_exclude_tags"><?php esc_html_e( 'Tags', 'wb-ads-rotator-with-split-test' ); ?></label>
					<select id="wbam_rules_exclude_tags" name="wbam_display_rules[exclude_tags][]" multiple class="wbam-select2" data-rest="wp/v2/tags" data-placeholder="<?php esc_attr_e( 'Select tags to exclude...', 'wb-ads-rotator-with-split-test' ); ?>">
						<?php foreach ( $all_tags as $tag ) : ?>
							<option value="<?php echo esc_attr( $tag->term_id ); ?>" <?php selected( in_array( $tag->term_id, $exclude_tags, true ) ); ?>>
								<?php echo esc_html( $tag->name ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Terms for a rules picker: the 50 most used plus every saved one. The
	 * picker searches the rest over REST, so a site with thousands of tags
	 * does not print them all into the edit screen.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param int[]  $selected Saved term IDs.
	 * @return \WP_Term[]
	 */
	private static function term_choices( $taxonomy, array $selected ) {
		$terms = array();
		$sets  = array(
			array(
				'number'  => 50,
				'orderby' => 'count',
				'order'   => 'DESC',
			),
		);
		if ( $selected ) {
			$sets[] = array( 'include' => array_values( array_unique( $selected ) ) );
		}

		foreach ( $sets as $args ) {
			$found = get_terms(
				array_merge(
					array(
						'taxonomy'   => $taxonomy,
						'hide_empty' => false,
					),
					$args
				)
			);
			// get_terms() returns WP_Error if the taxonomy is missing.
			foreach ( is_array( $found ) ? $found : array() as $term ) {
				$terms[ $term->term_id ] = $term;
			}
		}

		uasort(
			$terms,
			static function ( $a, $b ) {
				return strcasecmp( $a->name, $b->name );
			}
		);

		return array_values( $terms );
	}

	/**
	 * Render schedule metabox.
	 *
	 * @param \WP_Post $post Post.
	 */
	public function render_schedule( $post ) {
		$schedule = get_post_meta( $post->ID, '_wbam_schedule', true );
		$schedule = is_array( $schedule ) ? $schedule : array();

		// Dates live in _wbam_start_date / _wbam_end_date, the keys the PRO
		// advertiser dashboard writes and Targeting_Engine::check_schedule()
		// reads first. Dates inside _wbam_schedule are the pre-3.2.0 store,
		// shown only when the standalone key is empty - the same precedence
		// the delivery check uses, so this box never shows a stale date.
		$start_date = (string) get_post_meta( $post->ID, '_wbam_start_date', true );
		$end_date   = (string) get_post_meta( $post->ID, '_wbam_end_date', true );
		if ( '' === $start_date && ! empty( $schedule['start_date'] ) ) {
			$start_date = $schedule['start_date'];
		}
		if ( '' === $end_date && ! empty( $schedule['end_date'] ) ) {
			$end_date = $schedule['end_date'];
		}

		$days       = isset( $schedule['days'] ) ? (array) $schedule['days'] : array();
		$time_start = isset( $schedule['time_start'] ) ? $schedule['time_start'] : '';
		$time_end   = isset( $schedule['time_end'] ) ? $schedule['time_end'] : '';

		// Total impression cap lives in its own meta rather than inside the
		// serialised schedule array so the delivery path can read it cheaply.
		$frequency        = \WBAM\Modules\Targeting\Frequency_Manager::get_instance();
		$impression_cap   = $frequency->get_cap( $post->ID );
		$impressions_done = $frequency->get_delivered( $post->ID );

		$weekdays = array(
			'mon' => __( 'Mon', 'wb-ads-rotator-with-split-test' ),
			'tue' => __( 'Tue', 'wb-ads-rotator-with-split-test' ),
			'wed' => __( 'Wed', 'wb-ads-rotator-with-split-test' ),
			'thu' => __( 'Thu', 'wb-ads-rotator-with-split-test' ),
			'fri' => __( 'Fri', 'wb-ads-rotator-with-split-test' ),
			'sat' => __( 'Sat', 'wb-ads-rotator-with-split-test' ),
			'sun' => __( 'Sun', 'wb-ads-rotator-with-split-test' ),
		);
		?>
		<div class="wbam-schedule">
			<div class="wbam-schedule-field">
				<label for="wbam_start_date"><?php esc_html_e( 'Start date', 'wb-ads-rotator-with-split-test' ); ?></label>
				<input type="date" id="wbam_start_date" name="wbam_schedule[start_date]" value="<?php echo esc_attr( $start_date ); ?>" />
				<p class="description"><?php esc_html_e( 'Leave empty to start immediately.', 'wb-ads-rotator-with-split-test' ); ?></p>
			</div>
			<div class="wbam-schedule-field">
				<label for="wbam_end_date"><?php esc_html_e( 'End date', 'wb-ads-rotator-with-split-test' ); ?></label>
				<input type="date" id="wbam_end_date" name="wbam_schedule[end_date]" value="<?php echo esc_attr( $end_date ); ?>" />
				<p class="description"><?php esc_html_e( 'Leave empty to run indefinitely.', 'wb-ads-rotator-with-split-test' ); ?></p>
			</div>
			<div class="wbam-schedule-field">
				<label><?php esc_html_e( 'Days of week', 'wb-ads-rotator-with-split-test' ); ?></label>
				<div class="wbam-days-selector">
					<?php foreach ( $weekdays as $day_key => $day_label ) : ?>
						<label class="wbam-day-checkbox">
							<input type="checkbox" name="wbam_schedule[days][]" value="<?php echo esc_attr( $day_key ); ?>" <?php checked( in_array( $day_key, $days, true ) ); ?> />
							<span><?php echo esc_html( $day_label ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
				<p class="description"><?php esc_html_e( 'Leave all unchecked to show every day.', 'wb-ads-rotator-with-split-test' ); ?></p>
			</div>
			<div class="wbam-schedule-field">
				<label><?php esc_html_e( 'Time of day', 'wb-ads-rotator-with-split-test' ); ?></label>
				<div class="wbam-time-range">
					<input type="time" name="wbam_schedule[time_start]" value="<?php echo esc_attr( $time_start ); ?>" aria-label="<?php esc_attr_e( 'Start time', 'wb-ads-rotator-with-split-test' ); ?>" />
					<span><?php esc_html_e( 'to', 'wb-ads-rotator-with-split-test' ); ?></span>
					<input type="time" name="wbam_schedule[time_end]" value="<?php echo esc_attr( $time_end ); ?>" aria-label="<?php esc_attr_e( 'End time', 'wb-ads-rotator-with-split-test' ); ?>" />
				</div>
				<p class="description"><?php esc_html_e( 'Leave empty to show all day. Uses site timezone.', 'wb-ads-rotator-with-split-test' ); ?></p>
			</div>
			<div class="wbam-schedule-field">
				<label for="wbam_impression_cap"><?php esc_html_e( 'Total views', 'wb-ads-rotator-with-split-test' ); ?></label>
				<input type="number" id="wbam_impression_cap" name="wbam_impression_cap" min="0" step="1" value="<?php echo esc_attr( $impression_cap > 0 ? (string) $impression_cap : '' ); ?>" placeholder="<?php esc_attr_e( 'Unlimited', 'wb-ads-rotator-with-split-test' ); ?>" />
				<p class="description">
					<?php esc_html_e( 'Stop showing this ad once it has been displayed this many times in total, across every visitor and placement. Leave empty for unlimited.', 'wb-ads-rotator-with-split-test' ); ?>
				</p>
				<?php if ( $impression_cap > 0 ) : ?>
					<p class="description">
						<?php
						printf(
							/* translators: 1: impressions delivered, 2: total cap, 3: percentage used. */
							esc_html__( 'Delivered: %1$s of %2$s (%3$s%% used).', 'wb-ads-rotator-with-split-test' ),
							esc_html( number_format_i18n( $impressions_done ) ),
							esc_html( number_format_i18n( $impression_cap ) ),
							esc_html( number_format_i18n( min( 100, round( ( $impressions_done / $impression_cap ) * 100 ) ) ) )
						);
						?>
						<?php if ( $impressions_done >= $impression_cap ) : ?>
							<strong><?php esc_html_e( 'Cap reached - this ad is no longer being shown.', 'wb-ads-rotator-with-split-test' ); ?></strong>
						<?php endif; ?>
					</p>
					<label class="wbam-day-checkbox">
						<input type="checkbox" name="wbam_impression_cap_reset" value="1" />
						<span><?php esc_html_e( 'Reset the delivered count on save', 'wb-ads-rotator-with-split-test' ); ?></span>
					</label>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render visitor conditions metabox.
	 *
	 * @param \WP_Post $post Post.
	 */
	public function render_visitor_conditions( $post ) {
		$conditions  = get_post_meta( $post->ID, '_wbam_visitor_conditions', true );
		$conditions  = is_array( $conditions ) ? $conditions : array();
		$devices     = isset( $conditions['devices'] ) ? $conditions['devices'] : array();
		$user_status = isset( $conditions['user_status'] ) ? $conditions['user_status'] : '';
		$user_roles  = isset( $conditions['user_roles'] ) ? $conditions['user_roles'] : array();
		?>
		<div class="wbam-visitor-conditions">
			<div class="wbam-condition-row">
				<label class="wbam-section-label"><?php esc_html_e( 'Devices', 'wb-ads-rotator-with-split-test' ); ?></label>
				<p class="description"><?php esc_html_e( 'Show on selected devices. Leave all unchecked to show on all devices. With a page cache, turn on your cache plugin\'s separate mobile cache, or one saved copy goes to every device.', 'wb-ads-rotator-with-split-test' ); ?></p>
				<div class="wbam-device-options">
					<label class="wbam-device-option">
						<input type="checkbox" name="wbam_visitor_conditions[devices][]" value="desktop" <?php checked( in_array( 'desktop', $devices, true ) ); ?> />
						<?php echo wbam_icon( 'monitor', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?>
						<span><?php esc_html_e( 'Desktop', 'wb-ads-rotator-with-split-test' ); ?></span>
					</label>
					<label class="wbam-device-option">
						<input type="checkbox" name="wbam_visitor_conditions[devices][]" value="tablet" <?php checked( in_array( 'tablet', $devices, true ) ); ?> />
						<?php echo wbam_icon( 'tablet', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?>
						<span><?php esc_html_e( 'Tablet', 'wb-ads-rotator-with-split-test' ); ?></span>
					</label>
					<label class="wbam-device-option">
						<input type="checkbox" name="wbam_visitor_conditions[devices][]" value="mobile" <?php checked( in_array( 'mobile', $devices, true ) ); ?> />
						<?php echo wbam_icon( 'smartphone', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?>
						<span><?php esc_html_e( 'Mobile', 'wb-ads-rotator-with-split-test' ); ?></span>
					</label>
				</div>
			</div>

			<div class="wbam-condition-row">
				<label class="wbam-section-label"><?php esc_html_e( 'User status', 'wb-ads-rotator-with-split-test' ); ?></label>
				<div class="wbam-radio-group wbam-inline">
					<label>
						<input type="radio" name="wbam_visitor_conditions[user_status]" value="" <?php checked( $user_status, '' ); ?> />
						<?php esc_html_e( 'All visitors', 'wb-ads-rotator-with-split-test' ); ?>
					</label>
					<label>
						<input type="radio" name="wbam_visitor_conditions[user_status]" value="logged_in" <?php checked( $user_status, 'logged_in' ); ?> />
						<?php esc_html_e( 'Logged in only', 'wb-ads-rotator-with-split-test' ); ?>
					</label>
					<label>
						<input type="radio" name="wbam_visitor_conditions[user_status]" value="logged_out" <?php checked( $user_status, 'logged_out' ); ?> />
						<?php esc_html_e( 'Logged out only', 'wb-ads-rotator-with-split-test' ); ?>
					</label>
				</div>
			</div>

			<div class="wbam-condition-row">
				<label class="wbam-section-label"><?php esc_html_e( 'User roles', 'wb-ads-rotator-with-split-test' ); ?></label>
				<p class="description"><?php esc_html_e( 'Limit to specific roles. Leave all unchecked to show to all roles.', 'wb-ads-rotator-with-split-test' ); ?></p>
				<div class="wbam-checkbox-list wbam-inline">
					<?php
					// translate_user_role() is what core's own Users list and
					// the Pro role-picker (Pro_Admin::render_role_chip_grid())
					// both use - wp_roles()->get_names() alone returns the
					// name exactly as add_role() registered it, in whatever
					// language the plugin that added the role was written
					// in, not this site's admin language.
					$available_roles = array_map( 'translate_user_role', wp_roles()->get_names() );

					// A4 fix: two role SLUGS can register the same display
					// NAME - e.g. a companion plugin's own role labeled
					// "Subscriber" alongside WordPress core's own
					// 'subscriber' role (confirmed on this install: Learnomy
					// registers 'lrn_student' with name => 'Subscriber').
					// wp_roles()->get_names() is keyed by slug, so both are
					// real, independently-assignable roles - rendering only
					// one checkbox would silently drop the other from
					// `_wbam_visitor_conditions.user_roles` on the next save
					// of any ad that already targets it (no checkbox = never
					// posted = the sanitizer treats it as unticked). Instead
					// of dropping a role, disambiguate: append the slug to
					// every label that collides with another role's label,
					// so two checkboxes never read identically.
					$label_counts = array_count_values( $available_roles );

					foreach ( $available_roles as $role_key => $role_name ) :
						$role_label = $label_counts[ $role_name ] > 1
							? sprintf(
								/* translators: 1: role display name, 2: role slug (shown only when two roles share the same display name). */
								__( '%1$s (%2$s)', 'wb-ads-rotator-with-split-test' ),
								$role_name,
								$role_key
							)
							: $role_name;
						?>
						<label>
							<input type="checkbox" name="wbam_visitor_conditions[user_roles][]" value="<?php echo esc_attr( $role_key ); ?>" <?php checked( in_array( $role_key, $user_roles, true ) ); ?> />
							<?php echo esc_html( $role_label ); ?>
						</label>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render geo targeting metabox.
	 *
	 * @param \WP_Post $post Post.
	 */
	public function render_geo_targeting( $post ) {
		$geo_rules         = get_post_meta( $post->ID, '_wbam_geo_targeting', true );
		$geo_rules         = is_array( $geo_rules ) ? $geo_rules : array();
		$enabled           = isset( $geo_rules['enabled'] ) ? $geo_rules['enabled'] : false;
		$include_countries = isset( $geo_rules['include_countries'] ) ? $geo_rules['include_countries'] : array();
		$exclude_countries = isset( $geo_rules['exclude_countries'] ) ? $geo_rules['exclude_countries'] : array();
		$show_unknown      = isset( $geo_rules['show_unknown'] ) ? $geo_rules['show_unknown'] : true;

		// Determine the mode based on existing data.
		// If include_countries has values, mode is 'include'.
		// If exclude_countries has values, mode is 'exclude'.
		// Default to 'include' (show only in selected).
		$mode               = 'include';
		$selected_countries = array();

		if ( ! empty( $include_countries ) ) {
			$mode               = 'include';
			$selected_countries = $include_countries;
		} elseif ( ! empty( $exclude_countries ) ) {
			$mode               = 'exclude';
			$selected_countries = $exclude_countries;
		}

		// Get mode from saved data if available.
		if ( isset( $geo_rules['mode'] ) ) {
			$mode = $geo_rules['mode'];
		}

		$geo_engine = Geo_Engine::get_instance();
		$countries  = $geo_engine->get_countries_list();

		// Owner decision 8: geolocation is off by default and needs a
		// provider chosen before any country lookup runs. This ad's rules
		// below are saved either way (never silently discarded) but won't
		// take effect - or block/hide the ad - until both are true, so say
		// so plainly instead of leaving the toggle looking broken.
		$geo_active  = Settings_Helper::is_enabled( 'geo_enabled' ) && '' !== Settings_Helper::get( 'geo_primary_provider', '' );
		$geo_problem = $geo_active ? \WBAM\Modules\GeoTargeting\Geo_Engine::provider_problem() : '';
		?>
		<div class="wbam-geo-targeting">
			<?php if ( '' !== $geo_problem ) : ?>
				<div class="notice notice-warning inline">
					<p>
						<?php
						printf(
							/* translators: 1: what the location provider still needs, 2: link to the settings */
							esc_html__( 'Location lookups are not working: %1$s Rules below have no effect until this is fixed. %2$s', 'wb-ads-rotator-with-split-test' ),
							esc_html( $geo_problem ),
							'<a href="' . esc_url( \WBAM\Core\Admin_Links::settings( 'location' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Fix it in Settings', 'wb-ads-rotator-with-split-test' ) . '</a>'
						);
						?>
					</p>
				</div>
			<?php endif; ?>
			<div class="wbam-geo-toggle">
				<label class="wbam-toggle-label">
					<input type="checkbox" name="wbam_geo_targeting[enabled]" value="1" <?php checked( $enabled ); ?> class="wbam-geo-enable" />
					<span><?php esc_html_e( 'Enable geo targeting for this ad', 'wb-ads-rotator-with-split-test' ); ?></span>
				</label>
			</div>

			<div class="wbam-geo-options" <?php echo ! $enabled ? 'style="display:none;"' : ''; ?>>
				<?php
				// Only where the owner sets location rules for this ad: an ad
				// without them never needs it (card 10578437019).
				if ( ! $geo_active ) :
					?>
				<div class="notice notice-warning inline">
					<p>
						<?php
						printf(
							/* translators: %s: link to the Geo Targeting settings. */
							esc_html__( 'Geolocation is off site-wide, so any rules below have no effect yet. %s', 'wb-ads-rotator-with-split-test' ),
							'<a href="' . esc_url( \WBAM\Core\Admin_Links::settings( 'location' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Turn it on in Settings', 'wb-ads-rotator-with-split-test' ) . '</a>'
						);
						?>
					</p>
				</div>
			<?php endif; ?>
				<div class="wbam-geo-row">
					<label class="wbam-section-label"><?php esc_html_e( 'Targeting mode', 'wb-ads-rotator-with-split-test' ); ?></label>
					<div class="wbam-geo-mode-selector" style="margin-bottom: 12px;">
						<label style="display: inline-block; margin-right: 20px; cursor: pointer;">
							<input type="radio" name="wbam_geo_targeting[mode]" value="include" <?php checked( $mode, 'include' ); ?> class="wbam-geo-mode-radio" />
							<?php esc_html_e( 'Show only in selected countries', 'wb-ads-rotator-with-split-test' ); ?>
						</label>
						<label style="display: inline-block; cursor: pointer;">
							<input type="radio" name="wbam_geo_targeting[mode]" value="exclude" <?php checked( $mode, 'exclude' ); ?> class="wbam-geo-mode-radio" />
							<?php esc_html_e( 'Show everywhere except selected countries', 'wb-ads-rotator-with-split-test' ); ?>
						</label>
					</div>
				</div>

				<div class="wbam-geo-row">
					<label class="wbam-section-label wbam-geo-countries-label" for="wbam_geo_countries" data-include="<?php esc_attr_e( 'Countries to show in', 'wb-ads-rotator-with-split-test' ); ?>" data-exclude="<?php esc_attr_e( 'Countries to exclude', 'wb-ads-rotator-with-split-test' ); ?>">
						<?php
						if ( 'exclude' === $mode ) {
							esc_html_e( 'Countries to exclude', 'wb-ads-rotator-with-split-test' );
						} else {
							esc_html_e( 'Countries to show in', 'wb-ads-rotator-with-split-test' );
						}
						?>
					</label>
					<p class="description wbam-geo-countries-desc" data-include="<?php esc_attr_e( 'The ad will only be shown to visitors in these countries. Leave empty to show in all countries.', 'wb-ads-rotator-with-split-test' ); ?>" data-exclude="<?php esc_attr_e( 'The ad will be hidden from visitors in these countries.', 'wb-ads-rotator-with-split-test' ); ?>">
						<?php
						if ( 'exclude' === $mode ) {
							esc_html_e( 'The ad will be hidden from visitors in these countries.', 'wb-ads-rotator-with-split-test' );
						} else {
							esc_html_e( 'The ad will only be shown to visitors in these countries. Leave empty to show in all countries.', 'wb-ads-rotator-with-split-test' );
						}
						?>
					</p>
					<select id="wbam_geo_countries" name="wbam_geo_targeting[countries][]" multiple class="wbam-select2 wbam-country-select wbam-geo-countries-select" data-placeholder="<?php esc_attr_e( 'Search and select countries...', 'wb-ads-rotator-with-split-test' ); ?>" style="width: 100%;">
						<?php foreach ( $countries as $code => $name ) : ?>
							<option value="<?php echo esc_attr( $code ); ?>" <?php selected( in_array( $code, $selected_countries, true ) ); ?>>
								<?php echo esc_html( $name ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>

				<div class="wbam-geo-row" style="margin-top: 15px;">
					<label>
						<input type="checkbox" name="wbam_geo_targeting[show_unknown]" value="1" <?php checked( $show_unknown ); ?> />
						<?php esc_html_e( 'Show ad to visitors with unknown location', 'wb-ads-rotator-with-split-test' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'When location cannot be determined (e.g., VPN, local IP).', 'wb-ads-rotator-with-split-test' ); ?></p>
				</div>
			</div>
		</div>

		<?php
	}

	/**
	 * Save meta.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 */
	public function save_meta( $post_id, $post ) {
		if ( 'wbam-ad' !== $post->post_type ) {
			return;
		}

		// Verify nonce (created by Admin class).
		if ( ! isset( $_POST['wbam_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wbam_nonce'] ) ), 'wbam_save_ad' ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Save display rules.
		if ( isset( $_POST['wbam_display_rules'] ) ) {
			$rules = $this->sanitize_display_rules( wp_unslash( $_POST['wbam_display_rules'] ) ); // phpcs:ignore
			update_post_meta( $post_id, '_wbam_display_rules', wp_slash( $rules ) );
		}

		// Save schedule.
		if ( isset( $_POST['wbam_schedule'] ) ) {
			$schedule = $this->sanitize_schedule( wp_unslash( $_POST['wbam_schedule'] ) ); // phpcs:ignore

			// Days and hours stay in _wbam_schedule; the dates have one store,
			// the standalone keys below (see render_schedule()).
			$schedule_rules = $schedule;
			unset( $schedule_rules['start_date'], $schedule_rules['end_date'] );
			update_post_meta( $post_id, '_wbam_schedule', $schedule_rules );

			if ( ! empty( $schedule['start_date'] ) ) {
				update_post_meta( $post_id, '_wbam_start_date', $schedule['start_date'] );
			} else {
				delete_post_meta( $post_id, '_wbam_start_date' );
			}
			if ( ! empty( $schedule['end_date'] ) ) {
				update_post_meta( $post_id, '_wbam_end_date', $schedule['end_date'] );
			} else {
				delete_post_meta( $post_id, '_wbam_end_date' );
			}
		}

		// Save total impression cap. Empty or 0 means unlimited, in which case
		// the key is removed so the delivery path skips counting entirely.
		if ( isset( $_POST['wbam_impression_cap'] ) ) {
			$cap = absint( wp_unslash( $_POST['wbam_impression_cap'] ) );

			if ( $cap > 0 ) {
				update_post_meta( $post_id, \WBAM\Modules\Targeting\Frequency_Manager::CAP_META, $cap );

				// Seed the counter from recorded history the first time a cap is
				// set, so an ad that has already been running does not get a
				// fresh full allowance on top of what it already served.
				\WBAM\Modules\Targeting\Frequency_Manager::get_instance()->seed_delivered( $post_id );
			} else {
				delete_post_meta( $post_id, \WBAM\Modules\Targeting\Frequency_Manager::CAP_META );
			}
		}

		// Reset the delivered count on request — lets an advertiser renew a
		// finished ad without recreating it. Written as an explicit 0 rather
		// than deleted: an absent counter is the signal to seed from history,
		// so deleting it here would silently undo the reset on the next save.
		if ( ! empty( $_POST['wbam_impression_cap_reset'] ) ) {
			update_post_meta( $post_id, \WBAM\Modules\Targeting\Frequency_Manager::COUNT_META, 0 );
		}

		// Save visitor conditions.
		if ( isset( $_POST['wbam_visitor_conditions'] ) ) {
			$conditions = $this->sanitize_visitor_conditions( wp_unslash( $_POST['wbam_visitor_conditions'] ) ); // phpcs:ignore
			update_post_meta( $post_id, '_wbam_visitor_conditions', wp_slash( $conditions ) );
		}

		// Save geo targeting.
		$geo_rules = $this->sanitize_geo_targeting( isset( $_POST['wbam_geo_targeting'] ) ? wp_unslash( $_POST['wbam_geo_targeting'] ) : array() ); // phpcs:ignore
		update_post_meta( $post_id, '_wbam_geo_targeting', wp_slash( $geo_rules ) );
	}

	/**
	 * Sanitize display rules.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	private function sanitize_display_rules( $input ) {
		$sanitized = array();

		$sanitized['display_on'] = isset( $input['display_on'] ) && in_array( $input['display_on'], array( 'all', 'specific' ), true )
			? $input['display_on']
			: 'all';

		$array_fields = array(
			'post_types',
			'categories',
			'tags',
			'page_types',
			'posts',
			'exclude_posts',
			'exclude_categories',
			'exclude_tags',
			'exclude_page_types',
		);

		// Category/tag/post ID fields must be stored as ints — the render
		// side compares them with a strict in_array() against term_id/post
		// ID ints. Storing them as strings (sanitize_text_field) made every
		// previously-saved choice show unticked on reload, and a second save
		// silently dropped them (BC#10339874175 item 3).
		$id_fields = array( 'categories', 'tags', 'posts', 'exclude_categories', 'exclude_tags', 'exclude_posts' );

		foreach ( $array_fields as $field ) {
			if ( ! empty( $input[ $field ] ) && is_array( $input[ $field ] ) ) {
				$sanitized[ $field ] = in_array( $field, $id_fields, true )
					? array_map( 'absint', $input[ $field ] )
					: array_map( 'sanitize_text_field', $input[ $field ] );
			}
		}

		return $sanitized;
	}

	/**
	 * Sanitize schedule.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	private function sanitize_schedule( $input ) {
		$sanitized = array();

		if ( ! empty( $input['start_date'] ) ) {
			$sanitized['start_date'] = sanitize_text_field( $input['start_date'] );
		}

		if ( ! empty( $input['end_date'] ) ) {
			$sanitized['end_date'] = sanitize_text_field( $input['end_date'] );
		}

		// Days of week.
		$valid_days = array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' );
		if ( ! empty( $input['days'] ) && is_array( $input['days'] ) ) {
			$sanitized['days'] = array_intersect( $input['days'], $valid_days );
		}

		// Time range.
		if ( ! empty( $input['time_start'] ) ) {
			$sanitized['time_start'] = sanitize_text_field( $input['time_start'] );
		}

		if ( ! empty( $input['time_end'] ) ) {
			$sanitized['time_end'] = sanitize_text_field( $input['time_end'] );
		}

		return $sanitized;
	}

	/**
	 * Sanitize visitor conditions.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	private function sanitize_visitor_conditions( $input ) {
		$sanitized = array();

		if ( ! empty( $input['devices'] ) && is_array( $input['devices'] ) ) {
			$sanitized['devices'] = array_intersect( $input['devices'], array( 'desktop', 'tablet', 'mobile' ) );
		}

		if ( ! empty( $input['user_status'] ) ) {
			$sanitized['user_status'] = in_array( $input['user_status'], array( 'logged_in', 'logged_out' ), true )
				? $input['user_status']
				: '';
		}

		if ( ! empty( $input['user_roles'] ) && is_array( $input['user_roles'] ) ) {
			$sanitized['user_roles'] = array_map( 'sanitize_key', $input['user_roles'] );
		}

		return $sanitized;
	}

	/**
	 * Sanitize geo targeting.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	private function sanitize_geo_targeting( $input ) {
		$sanitized = array();

		$sanitized['enabled']      = ! empty( $input['enabled'] );
		$sanitized['show_unknown'] = ! empty( $input['show_unknown'] );

		// Handle new unified mode + countries structure.
		$mode      = isset( $input['mode'] ) ? sanitize_text_field( $input['mode'] ) : 'include';
		$countries = array();

		if ( ! empty( $input['countries'] ) && is_array( $input['countries'] ) ) {
			$countries = array_map( 'sanitize_text_field', $input['countries'] );
		}

		// Validate mode.
		if ( ! in_array( $mode, array( 'include', 'exclude' ), true ) ) {
			$mode = 'include';
		}

		$sanitized['mode'] = $mode;

		// Map countries to the appropriate field based on mode.
		// This maintains backward compatibility with the geo engine logic.
		if ( 'include' === $mode ) {
			$sanitized['include_countries'] = $countries;
			$sanitized['exclude_countries'] = array();
		} else {
			$sanitized['include_countries'] = array();
			$sanitized['exclude_countries'] = $countries;
		}

		// Legacy support: if old separate fields are submitted, merge them.
		if ( ! empty( $input['include_countries'] ) && is_array( $input['include_countries'] ) ) {
			$sanitized['include_countries'] = array_map( 'sanitize_text_field', $input['include_countries'] );
		}
		if ( ! empty( $input['exclude_countries'] ) && is_array( $input['exclude_countries'] ) ) {
			$sanitized['exclude_countries'] = array_map( 'sanitize_text_field', $input['exclude_countries'] );
		}

		return $sanitized;
	}
}
