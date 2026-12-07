<?php
/**
 * Image Ad Type
 *
 * @package WB_Ad_Manager
 * @since   1.0.0
 */

namespace WBAM\Modules\AdTypes;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Image Ad class.
 */
class Image_Ad implements Ad_Type_Interface {

	/**
	 * Get ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'image';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Image ad', 'wb-ads-rotator-with-split-test' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Display an image with optional link.', 'wb-ads-rotator-with-split-test' );
	}

	/**
	 * Get icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'dashicons-format-image';
	}

	/**
	 * Render ad.
	 *
	 * @param int   $ad_id   Ad ID.
	 * @param array $options Options.
	 * @return string
	 */
	/**
	 * Cheap creative-health probe: does this ad have a renderable image?
	 *
	 * No rendering, no HTTP - just the required field plus, when the ad
	 * tracks a media-library attachment, that the attachment still exists.
	 * Deleting an image from the media library while an ad points at it is
	 * the realistic way an enabled, published, healthy-looking ad silently
	 * blanks its slot.
	 *
	 * @param int $ad_id Ad ID.
	 * @return bool
	 */
	public function has_creative( $ad_id ) {
		$data      = get_post_meta( $ad_id, '_wbam_ad_data', true );
		$image_url = isset( $data['image_url'] ) ? $data['image_url'] : '';
		if ( empty( $image_url ) ) {
			return false;
		}

		$attachment_id = (int) get_post_meta( $ad_id, '_wbam_ad_image_id', true );
		if ( $attachment_id && ! wp_get_attachment_url( $attachment_id ) ) {
			return false;
		}

		return true;
	}

	public function render( $ad_id, $options = array() ) {
		$data      = get_post_meta( $ad_id, '_wbam_ad_data', true );
		$image_url = isset( $data['image_url'] ) ? $data['image_url'] : '';
		$link_url  = isset( $data['link_url'] ) ? $data['link_url'] : '';
		$alt_text  = isset( $data['alt_text'] ) ? $data['alt_text'] : get_the_title( $ad_id );
		$target    = isset( $data['target'] ) ? $data['target'] : '_blank';

		if ( empty( $image_url ) ) {
			return '';
		}

		$classes = array( 'wbam-ad', 'wbam-ad-image' );
		if ( ! empty( $options['class'] ) ) {
			$classes[] = sanitize_html_class( $options['class'] );
		}

		$placement = isset( $options['placement'] ) ? $options['placement'] : '';

		$html = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" data-ad-id="' . esc_attr( $ad_id ) . '" data-placement="' . esc_attr( $placement ) . '">';

		if ( ! empty( $link_url ) ) {
			$html .= '<a href="' . esc_url( $link_url ) . '" target="' . esc_attr( $target ) . '" rel="' . esc_attr( \WBAM\Modules\Placements\Placement_Engine::get_instance()->get_ad_link_rel( $ad_id, $link_url ) ) . '">';
		}

		// Known dimensions reserve the slot's space before the image loads
		// (no layout shift); CSS keeps it fluid with height:auto. A named
		// format's own size wins, so a 2x/3x export renders in its 1x box.
		$dims = \WBAM\Core\Ad_Formats::get_resolved_dimensions( $ad_id );
		if ( ! $dims['width'] || ! $dims['height'] ) {
			$dims = \WBAM\Core\Ad_Formats::get_ad_dimensions( $ad_id );
		}
		$size = $dims['width'] > 0 && $dims['height'] > 0 ? sprintf( ' width="%d" height="%d"', $dims['width'], $dims['height'] ) : '';

		$html .= '<img src="' . esc_url( $image_url ) . '" alt="' . esc_attr( $alt_text ) . '"' . $size . ' />';

		if ( ! empty( $link_url ) ) {
			$html .= '</a>';
		}

		$html .= '</div>';

		return $html;
	}

	/**
	 * Render metabox.
	 *
	 * @param int   $ad_id Ad ID.
	 * @param array $data  Data.
	 */
	public function render_metabox( $ad_id, $data ) {
		$image_url = isset( $data['image_url'] ) ? $data['image_url'] : '';
		$link_url  = isset( $data['link_url'] ) ? $data['link_url'] : '';
		// Sample ads were seeded with '#', which the URL field rejects, so the
		// ad could not be saved until the owner found the field. Show it empty.
		if ( '#' === $link_url ) {
			$link_url = '';
		}
		$alt_text = isset( $data['alt_text'] ) ? $data['alt_text'] : '';
		$target   = isset( $data['target'] ) ? $data['target'] : '_blank';
		?>
		<div class="wbam-field">
			<label for="wbam_image_url"><?php esc_html_e( 'Image URL', 'wb-ads-rotator-with-split-test' ); ?></label>
			<div class="wbam-field-input">
				<input type="url" id="wbam_image_url" name="wbam_data[image_url]" value="<?php echo esc_url( $image_url ); ?>" class="regular-text" />
				<button type="button" class="button wbam-upload-image"><?php esc_html_e( 'Upload', 'wb-ads-rotator-with-split-test' ); ?></button>
				<button type="button" class="button wbam-remove-image" <?php echo empty( $image_url ) ? 'style="display:none;"' : ''; ?>><?php esc_html_e( 'Remove', 'wb-ads-rotator-with-split-test' ); ?></button>
				<div class="wbam-image-preview">
					<?php if ( ! empty( $image_url ) ) : ?>
						<img src="<?php echo esc_url( $image_url ); ?>" alt="" />
					<?php endif; ?>
				</div>
			</div>
		</div>

		<div class="wbam-field">
			<label for="wbam_link_url"><?php esc_html_e( 'Link URL', 'wb-ads-rotator-with-split-test' ); ?></label>
			<div class="wbam-field-input">
				<input type="url" id="wbam_link_url" name="wbam_data[link_url]" value="<?php echo esc_url( $link_url ); ?>" class="regular-text" placeholder="https://" />
				<p class="description"><?php esc_html_e( 'Where users go when clicking the ad.', 'wb-ads-rotator-with-split-test' ); ?></p>
			</div>
		</div>

		<div class="wbam-field">
			<label for="wbam_alt_text"><?php esc_html_e( 'Alt text', 'wb-ads-rotator-with-split-test' ); ?></label>
			<div class="wbam-field-input">
				<input type="text" id="wbam_alt_text" name="wbam_data[alt_text]" value="<?php echo esc_attr( $alt_text ); ?>" class="regular-text" />
			</div>
		</div>

		<div class="wbam-field">
			<label for="wbam_target"><?php esc_html_e( 'Link target', 'wb-ads-rotator-with-split-test' ); ?></label>
			<div class="wbam-field-input">
				<select id="wbam_target" name="wbam_data[target]">
					<option value="_blank" <?php selected( $target, '_blank' ); ?>><?php esc_html_e( 'New tab', 'wb-ads-rotator-with-split-test' ); ?></option>
					<option value="_self" <?php selected( $target, '_self' ); ?>><?php esc_html_e( 'Same tab', 'wb-ads-rotator-with-split-test' ); ?></option>
				</select>
			</div>
		</div>
		<?php
	}

	/**
	 * Save data.
	 *
	 * @param int   $ad_id Ad ID.
	 * @param array $data  Data.
	 * @return array
	 */
	public function save( $ad_id, $data ) {
		return array(
			'image_url' => isset( $data['image_url'] ) ? esc_url_raw( $data['image_url'] ) : '',
			'link_url'  => isset( $data['link_url'] ) ? esc_url_raw( $data['link_url'] ) : '',
			'alt_text'  => isset( $data['alt_text'] ) ? sanitize_text_field( $data['alt_text'] ) : '',
			'target'    => isset( $data['target'] ) ? sanitize_text_field( $data['target'] ) : '_blank',
		);
	}
}
