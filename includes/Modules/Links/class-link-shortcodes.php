<?php
/**
 * Link Shortcodes Class
 *
 * Handles shortcodes for displaying links.
 *
 * @package WB_Ad_Manager
 * @since   2.1.0
 */

namespace WBAM\Modules\Links;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
use WBAM\Core\Singleton;

/**
 * Link Shortcodes class.
 */
class Link_Shortcodes {

	use Singleton;

	/**
	 * Whether assets have been enqueued.
	 *
	 * @var bool
	 */
	private static $assets_enqueued = false;

	/**
	 * Initialize shortcodes.
	 */
	public function init() {
		add_shortcode( 'wbam_link', array( $this, 'render_link' ) );
		add_shortcode( 'wbam_links', array( $this, 'render_links_list' ) );
		add_shortcode( 'wbam_link_url', array( $this, 'render_link_url' ) );

		// Register frontend assets.
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
	}

	/**
	 * Register frontend assets.
	 */
	public function register_assets() {
		wp_register_style(
			'wbam-links-frontend',
			wbam_asset_url( 'css/links-frontend.css' ),
			array( 'wbam-frontend-tokens' ),
			WBAM_VERSION
		);
	}

	/**
	 * Enqueue assets if not already enqueued.
	 */
	private function maybe_enqueue_assets() {
		if ( self::$assets_enqueued ) {
			return;
		}

		wp_enqueue_style( 'wbam-links-frontend' );
		self::$assets_enqueued = true;
	}

	/**
	 * Render a single link.
	 *
	 * Shortcode: [wbam_link id="123" text="Click here"]
	 * Shortcode: [wbam_link slug="my-affiliate" text="Click here"]
	 *
	 * @param array  $atts    Shortcode attributes.
	 * @param string $content Shortcode content.
	 * @return string
	 */
	public function render_link( $atts, $content = '' ) {
		$this->maybe_enqueue_assets();

		/**
		 * Filter default attributes for the wbam_link shortcode.
		 *
		 * @since 2.3.0
		 * @param array $defaults Default shortcode attributes.
		 */
		$defaults = apply_filters(
			'wbam_link_shortcode_defaults',
			array(
				'id'        => 0,
				'slug'      => '',
				'text'      => '',
				'class'     => '',
				'nofollow'  => '',
				'sponsored' => '',
				'new_tab'   => '',
			)
		);

		$atts = shortcode_atts( $defaults, $atts, 'wbam_link' );

		$link_manager = Link_Manager::get_instance();

		// Get link by ID or slug.
		$link = null;
		if ( ! empty( $atts['id'] ) ) {
			$link = $link_manager->get( (int) $atts['id'] );
		} elseif ( ! empty( $atts['slug'] ) ) {
			$link = $link_manager->get_by_slug( sanitize_title( $atts['slug'] ) );
		}

		// No link to point at: the words still read as plain text, and
		// people who can edit say why there is no link.
		if ( ! $link || ! $link->is_active() ) {
			$hint = '';
			if ( current_user_can( 'edit_posts' ) ) {
				$hint = \WBAM\Core\Ad_Status::note(
					empty( $atts['id'] ) && empty( $atts['slug'] )
						? __( 'Add the link to show, for example [wbam_link id="12"]your text[/wbam_link].', 'wb-ads-rotator-with-split-test' )
						/* translators: %s: link ID or slug from the shortcode */
						: sprintf( __( 'There is no active link "%s", so the text shows without a link.', 'wb-ads-rotator-with-split-test' ), ! empty( $atts['id'] ) ? (string) $atts['id'] : (string) $atts['slug'] ),
					'span'
				);
			}
			return wp_kses_post( (string) $content ) . $hint;
		}

		// Use shortcode content or text attribute or link name.
		$text = ! empty( $content ) ? $content : ( ! empty( $atts['text'] ) ? $atts['text'] : $link->name );

		// Get link attributes.
		$link_attrs = $link->get_attributes();

		// Add custom class.
		if ( ! empty( $atts['class'] ) ) {
			$link_attrs['class'] .= ' ' . esc_attr( $atts['class'] );
		}

		// Override rel attributes if specified.
		if ( '' !== $atts['nofollow'] || '' !== $atts['sponsored'] ) {
			$rel = array();

			$nofollow  = '' !== $atts['nofollow'] ? filter_var( $atts['nofollow'], FILTER_VALIDATE_BOOLEAN ) : $link->nofollow;
			$sponsored = '' !== $atts['sponsored'] ? filter_var( $atts['sponsored'], FILTER_VALIDATE_BOOLEAN ) : Link::is_paid( $link->sponsored, $link->link_type );

			if ( $nofollow ) {
				$rel[] = 'nofollow';
			}
			if ( $sponsored ) {
				$rel[] = 'sponsored';
			}
			if ( $link->new_tab ) {
				$rel[] = 'noopener';
			}

			$link_attrs['rel'] = implode( ' ', $rel );
		}

		// Override target if specified.
		if ( '' !== $atts['new_tab'] ) {
			$new_tab              = filter_var( $atts['new_tab'], FILTER_VALIDATE_BOOLEAN );
			$link_attrs['target'] = $new_tab ? '_blank' : '_self';
		}

		/**
		 * Filter link HTML attributes before rendering.
		 *
		 * @since 2.3.0
		 * @param array $link_attrs HTML attributes for the link.
		 * @param Link  $link       Link object.
		 * @param array $atts       Shortcode attributes.
		 */
		$link_attrs = apply_filters( 'wbam_link_shortcode_attributes', $link_attrs, $link, $atts );

		// Build HTML.
		$html_attrs = array();
		foreach ( $link_attrs as $name => $value ) {
			if ( '' !== $value ) {
				$html_attrs[] = sprintf( '%s="%s"', esc_attr( $name ), esc_attr( $value ) );
			}
		}

		$output = sprintf( '<a %s>%s</a>', implode( ' ', $html_attrs ), esc_html( $text ) );

		/**
		 * Filter the final link shortcode output.
		 *
		 * @since 2.3.0
		 * @param string $output Link HTML output.
		 * @param Link   $link   Link object.
		 * @param array  $atts   Shortcode attributes.
		 * @param string $text   Link text.
		 */
		return apply_filters( 'wbam_link_shortcode_output', $output, $link, $atts, $text );
	}

	/**
	 * Render just the link URL.
	 *
	 * Shortcode: [wbam_link_url id="123"]
	 * Shortcode: [wbam_link_url slug="my-affiliate"]
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_link_url( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'   => 0,
				'slug' => '',
			),
			$atts,
			'wbam_link_url'
		);

		$link_manager = Link_Manager::get_instance();

		// Get link by ID or slug.
		if ( ! empty( $atts['id'] ) ) {
			$link = $link_manager->get( (int) $atts['id'] );
		} elseif ( ! empty( $atts['slug'] ) ) {
			$link = $link_manager->get_by_slug( sanitize_title( $atts['slug'] ) );
		} else {
			return '';
		}

		if ( ! $link || ! $link->is_active() ) {
			return '';
		}

		$url = esc_url( $link->get_url() );

		/**
		 * Filter the link URL shortcode output.
		 *
		 * @since 2.3.0
		 * @param string $url  The link URL.
		 * @param Link   $link Link object.
		 * @param array  $atts Shortcode attributes.
		 */
		return apply_filters( 'wbam_link_url_shortcode_output', $url, $link, $atts );
	}

	/**
	 * Render a list of links.
	 *
	 * Shortcode: [wbam_links category="affiliates" type="affiliate" limit="10"]
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_links_list( $atts ) {
		$this->maybe_enqueue_assets();

		/**
		 * Filter default attributes for the wbam_links shortcode.
		 *
		 * @since 2.3.0
		 * @param array $defaults Default shortcode attributes.
		 */
		$defaults = apply_filters(
			'wbam_links_shortcode_defaults',
			array(
				'category'   => 0,
				'type'       => '',
				'limit'      => 10,
				'orderby'    => 'name',
				'order'      => 'ASC',
				'class'      => '',
				'item_class' => '',
				'format'     => 'list',
			)
		);

		$atts = shortcode_atts( $defaults, $atts, 'wbam_links' );

		$link_manager = Link_Manager::get_instance();

		// A category is named by its ID or its slug; one that does not exist lists nothing.
		$category    = trim( (string) $atts['category'] );
		$category_id = 0;
		if ( '' !== $category && '0' !== $category ) {
			$categories  = $link_manager->get_categories();
			$category_id = (int) ( array_column( $categories, 'id', 'id' )[ $category ] ?? array_column( $categories, 'id', 'slug' )[ sanitize_title( $category ) ] ?? 0 );
			if ( ! $category_id ) {
				return '';
			}
		}

		$args = array(
			'status'      => 'active',
			'category_id' => $category_id,
			'link_type'   => sanitize_text_field( $atts['type'] ),
			'limit'       => (int) $atts['limit'],
			'orderby'     => sanitize_text_field( $atts['orderby'] ),
			'order'       => sanitize_text_field( $atts['order'] ),
		);

		/**
		 * Filter query arguments for the wbam_links shortcode.
		 *
		 * @since 2.3.0
		 * @param array $args Query arguments.
		 * @param array $atts Shortcode attributes.
		 */
		$args = apply_filters( 'wbam_links_shortcode_query_args', $args, $atts );

		$links = $link_manager->get_links( $args );

		if ( empty( $links ) ) {
			return '';
		}

		$container_class = 'wbam-links-list';
		if ( ! empty( $atts['class'] ) ) {
			$container_class .= ' ' . esc_attr( $atts['class'] );
		}

		$item_class = 'wbam-links-item';
		if ( ! empty( $atts['item_class'] ) ) {
			$item_class .= ' ' . esc_attr( $atts['item_class'] );
		}

		$output = '';

		switch ( $atts['format'] ) {
			case 'inline':
				$output .= '<span class="' . esc_attr( $container_class ) . '">';
				$items   = array();
				foreach ( $links as $link ) {
					$items[] = '<span class="' . esc_attr( $item_class ) . '">' . $link->get_html() . '</span>';
				}
				$output .= implode( ', ', $items );
				$output .= '</span>';
				break;

			case 'grid':
				$output .= '<div class="' . esc_attr( $container_class ) . ' wbam-links-grid">';
				foreach ( $links as $link ) {
					$output .= '<div class="' . esc_attr( $item_class ) . '">';
					$output .= $link->get_html();
					if ( ! empty( $link->description ) ) {
						$output .= '<p class="wbam-link-description">' . esc_html( $link->description ) . '</p>';
					}
					$output .= '</div>';
				}
				$output .= '</div>';
				break;

			case 'list':
			default:
				$output .= '<ul class="' . esc_attr( $container_class ) . '">';
				foreach ( $links as $link ) {
					$output .= '<li class="' . esc_attr( $item_class ) . '">' . $link->get_html() . '</li>';
				}
				$output .= '</ul>';
				break;
		}

		/**
		 * Filter the links list shortcode output.
		 *
		 * @since 2.3.0
		 * @param string $output Links list HTML output.
		 * @param array  $links  Array of Link objects.
		 * @param array  $atts   Shortcode attributes.
		 */
		return apply_filters( 'wbam_links_shortcode_output', $output, $links, $atts );
	}
}
