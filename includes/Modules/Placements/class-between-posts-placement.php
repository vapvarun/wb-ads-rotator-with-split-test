<?php
/**
 * Between Posts Placement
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
 * Between Posts Placement class.
 *
 * Shows the placement's ads inside the blog, archive and search result
 * lists: after every N posts, at most M times per page. N and M are set
 * once for the whole site (Settings > Ads & Display > Placements), not per
 * ad, so the slot is a fixed position an owner can sell ("after post 3").
 *
 * Classic themes: the `the_post` action of the main query, echoing before
 * the theme prints post N+1. Block themes: the `core/post-template` block of
 * the page's own (inherited) query, inserting an <li> before item N+1.
 */
class Between_Posts_Placement implements Placement_Interface {

	/**
	 * Hard ceiling on ads per page (owner decision 7, card 10342761510).
	 */
	const MAX_PER_PAGE = 3;

	/**
	 * Positions (posts shown before the slot) already handled this request,
	 * so a theme that loops the main query twice or rewinds it prints each
	 * position once.
	 *
	 * @var array<int,bool>
	 */
	private $done = array();

	/**
	 * Get placement ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'between_posts';
	}

	/**
	 * Get placement name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Between posts', 'wb-ads-rotator-with-split-test' );
	}

	/**
	 * Get placement description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Display ads between posts on blog, archive and search result pages.', 'wb-ads-rotator-with-split-test' );
	}

	/**
	 * Get placement group.
	 *
	 * @return string
	 */
	public function get_group() {
		return 'WordPress';
	}

	/**
	 * Check if placement is available.
	 *
	 * @return bool
	 */
	public function is_available() {
		return true;
	}

	/**
	 * Check if placement should appear in the admin selector.
	 *
	 * @return bool
	 */
	public function show_in_selector() {
		return true;
	}

	/**
	 * Register placement hooks.
	 *
	 * @return void
	 */
	public function register() {
		// A block theme builds the page before the doctype is printed (see
		// Before_Archive_Placement::register()), and its Query Loop also
		// fires `the_post`, so it only ever gets the return-value path.
		if ( wp_is_block_theme() ) {
			add_filter( 'render_block_core/post-template', array( $this, 'inject_into_post_template' ), 10, 3 );
			return;
		}

		add_action( 'the_post', array( $this, 'display_before_post' ), 10, 2 );
	}

	/**
	 * Classic themes: print the slot before the post the theme is about to
	 * render, when enough posts of the main query came before it.
	 *
	 * @param \WP_Post  $post  Post being set up (unused).
	 * @param \WP_Query $query Query it belongs to.
	 * @return void
	 */
	// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- the_post passes the post first.
	public function display_before_post( $post, $query = null ) {
		if ( ! $query instanceof \WP_Query || ! $query->is_main_query() || ! $query->in_the_loop ) {
			return;
		}

		$markup = $this->slot_markup( (int) $query->current_post, 'div' );
		if ( '' === $markup ) {
			return;
		}

		// Isotope / Masonry grids position only their own items; the script
		// adds the slot to the grid as a full-width item.
		wp_enqueue_script(
			'wbam-between-posts',
			wbam_asset_url( 'js/between-posts.js' ),
			array(),
			WBAM_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by Placement_Engine::render_placement(), escaped there.
	}

	/**
	 * Block themes: insert the slot as a list item into the page's own
	 * Query Loop. A secondary Query Loop (related posts, latest posts on a
	 * page) does not inherit the query and is left alone.
	 *
	 * @param string              $block_content Rendered `core/post-template` HTML.
	 * @param array<string,mixed> $parsed_block  Parsed block (unused).
	 * @param \WP_Block           $instance      Block instance carrying the query context.
	 * @return string
	 */
	// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- filter signature.
	public function inject_into_post_template( $block_content, $parsed_block = array(), $instance = null ) {
		if ( ! $instance instanceof \WP_Block || empty( $instance->context['query']['inherit'] ) || ! $this->should_display() ) {
			return $block_content;
		}

		// Split before each post item, keeping the item. Core prints
		// `<li[ directives] class="wp-block-post ...">` (post-template.php).
		// shortcut: a Query Loop nested inside a post's own content also
		// matches and counts as items; rare on archives, upgrade to depth
		// tracking with WP_HTML_Processor if a theme needs it.
		$items = preg_split( '/(?=<li\b[^>]*\bclass="wp-block-post\b)/', (string) $block_content );
		if ( ! is_array( $items ) || count( $items ) < 3 ) {
			return $block_content;
		}

		$html = array_shift( $items );
		foreach ( $items as $shown => $item ) {
			$html .= ( $shown ? $this->slot_markup( $shown, 'li' ) : '' ) . $item;
		}

		return $html;
	}

	/**
	 * The slot for the gap after `$shown` posts, or '' when that gap is not
	 * a slot position, was already handled, or has no ad.
	 *
	 * @param int    $shown Posts of the loop already shown.
	 * @param string $tag   Wrapper element: 'div', or 'li' inside a list.
	 * @return string
	 */
	private function slot_markup( $shown, $tag ) {
		$every = self::every();

		if ( $shown < 1 || 0 !== $shown % $every || $shown / $every > self::per_page() || isset( $this->done[ $shown ] ) ) {
			return '';
		}

		if ( ! $this->should_display() ) {
			return '';
		}

		$this->done[ $shown ] = true;

		return Placement_Engine::get_instance()->render_placement( $this->get_id(), $tag );
	}

	/**
	 * Whether the current request is a main post list a visitor reads.
	 *
	 * @return bool
	 */
	private function should_display() {
		if ( is_admin() || is_feed() || wp_is_serving_rest_request() || is_singular() ) {
			return false;
		}

		return is_home() || is_archive() || is_search();
	}

	/**
	 * Posts between two slots (the site setting, default 3).
	 *
	 * @return int At least 1.
	 */
	public static function every() {
		return max( 1, absint( \WBAM\Core\Settings_Helper::get( 'between_posts_every', 3 ) ) );
	}

	/**
	 * Slots per page (the site setting, default and ceiling 3).
	 *
	 * @return int 1 to MAX_PER_PAGE.
	 */
	public static function per_page() {
		return min( self::MAX_PER_PAGE, max( 1, absint( \WBAM\Core\Settings_Helper::get( 'between_posts_max', self::MAX_PER_PAGE ) ) ) );
	}
}
