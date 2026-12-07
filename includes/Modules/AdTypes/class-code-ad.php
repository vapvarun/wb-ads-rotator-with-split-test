<?php
/**
 * Code Ad Type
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
 * Code Ad class.
 */
class Code_Ad implements Ad_Type_Interface {

	/**
	 * Get ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'code';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'HTML/JS code', 'wb-ads-rotator-with-split-test' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Paste HTML or a script from an ad network. For Google AdSense, use the AdSense type.', 'wb-ads-rotator-with-split-test' );
	}

	/**
	 * Get icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'dashicons-editor-code';
	}

	/**
	 * Render ad.
	 *
	 * @param int   $ad_id   Ad ID.
	 * @param array $options Options.
	 * @return string
	 */
	public function render( $ad_id, $options = array() ) {
		$data = get_post_meta( $ad_id, '_wbam_ad_data', true );
		$code = isset( $data['code'] ) ? $data['code'] : '';

		if ( empty( $code ) ) {
			return '';
		}

		/**
		 * Filter code ad content before rendering.
		 *
		 * Allows developers to apply custom sanitization or processing
		 * to code ads for additional security measures.
		 *
		 * @since 1.2.0
		 *
		 * @param string $code    The raw ad code.
		 * @param int    $ad_id   The ad post ID.
		 * @param array  $options Rendering options.
		 */
		$code = apply_filters( 'wbam_code_ad_content', $code, $ad_id, $options );

		// Links in the pasted code are ad links too: rel="sponsored" like every other ad.
		$code = \WBAM\Modules\Placements\Placement_Engine::get_instance()->qualify_ad_links( $code, $ad_id );

		$classes = array( 'wbam-ad', 'wbam-ad-code' );
		if ( ! empty( $options['class'] ) ) {
			$classes[] = sanitize_html_class( $options['class'] );
		}

		$placement = isset( $options['placement'] ) ? $options['placement'] : '';

		// Check if sandbox mode is enabled for this ad.
		$use_sandbox = get_post_meta( $ad_id, '_wbam_code_sandbox', true );

		/**
		 * Filter whether to use iframe sandbox for this code ad.
		 *
		 * When enabled, the ad code will be rendered in a sandboxed iframe
		 * for additional security isolation.
		 *
		 * @since 1.2.0
		 *
		 * @param bool   $use_sandbox Whether to use sandbox mode.
		 * @param int    $ad_id       The ad post ID.
		 * @param string $code        The ad code.
		 */
		$use_sandbox = apply_filters( 'wbam_code_ad_use_sandbox', (bool) $use_sandbox, $ad_id, $code );

		$html = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" data-ad-id="' . esc_attr( $ad_id ) . '" data-placement="' . esc_attr( $placement ) . '">';

		if ( $use_sandbox ) {
			// Render in sandboxed iframe for security isolation.
			$html .= $this->render_sandboxed( $code, $ad_id );
		} else {
			// Direct output for maximum compatibility with ad networks.
			$html .= $code; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Intentional: Ad code must be output unmodified. Access restricted via unfiltered_html capability check in save().
		}

		$html .= '</div>';

		return $html;
	}

	/**
	 * Render code in a sandboxed iframe for security isolation.
	 *
	 * The code runs with scripts but WITHOUT allow-same-origin: a srcdoc
	 * frame inherits the page's origin, so the two flags together let the
	 * framed script reach into the page and remove its own sandbox. It gets
	 * an opaque origin instead, and may open its click-through in a new tab
	 * or, on a click, in the top window.
	 *
	 * Sandbox mode is the place for code the site owner does not fully
	 * trust. Code that needs the page's origin (AdSense and most network
	 * tags) runs with sandbox mode off, as direct output - and code with
	 * scripts only reaches direct output when the user who saved it had
	 * unfiltered_html: save() here and PRO's advertiser portal both run
	 * wp_kses_post() on code from anyone else.
	 *
	 * Click tracking binds to the links in the ad container and never saw
	 * links inside the frame, so a sandboxed ad's clicks are not counted -
	 * unchanged by this.
	 *
	 * @since 1.2.0
	 *
	 * @param string $code  The ad code.
	 * @param int    $ad_id The ad post ID.
	 * @return string
	 */
	private function render_sandboxed( $code, $ad_id ) {
		// Generate unique ID for this iframe.
		$iframe_id = 'wbam-sandbox-' . $ad_id . '-' . wp_rand( 1000, 9999 );

		// The frame's origin is opaque, so the page cannot read its height;
		// the frame reports it instead.
		// Inline by necessity: it runs inside the frame's own document, which
		// cannot load the page's enqueued scripts.
		$resize = wp_get_inline_script_tag( '(function(){function r(){parent.postMessage({wbamSandboxHeight:document.body.scrollHeight},"*");}addEventListener("load",r);if(window.ResizeObserver){new ResizeObserver(r).observe(document.body);}})();' );

		// Build srcdoc content with proper HTML structure.
		$srcdoc = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body style="margin:0;padding:0;overflow:hidden;">' . $code . $resize . '</body></html>';

		$sandbox_attrs = 'allow-scripts allow-popups allow-popups-to-escape-sandbox allow-top-navigation-by-user-activation';

		/**
		 * Filter the sandbox attributes for code ad iframes.
		 *
		 * allow-same-origin is dropped whenever allow-scripts is present.
		 *
		 * @since 1.2.0
		 *
		 * @param string $sandbox_attrs The sandbox attribute values.
		 * @param int    $ad_id         The ad post ID.
		 */
		$sandbox_attrs = self::without_sandbox_escape( apply_filters( 'wbam_code_ad_sandbox_attrs', $sandbox_attrs, $ad_id ) );

		$html  = '<iframe id="' . esc_attr( $iframe_id ) . '" ';
		$html .= 'class="wbam-code-sandbox" ';
		$html .= 'sandbox="' . esc_attr( $sandbox_attrs ) . '" ';
		$html .= 'srcdoc="' . esc_attr( $srcdoc ) . '" ';
		$html .= 'style="width:100%;border:none;overflow:hidden;" ';
		$html .= 'scrolling="no" ';
		$html .= 'loading="lazy">';
		$html .= '</iframe>';

		// Size the frame from the height it reports - only its own messages.
		// Inline, right after the frame, so the listener exists before the
		// frame's first report (an enqueued footer script can arrive later),
		// and it works where the ad HTML is inserted after the page loaded.
		$html .= wp_get_inline_script_tag(
			'(function(){'
			. 'var f=document.getElementById("' . esc_js( $iframe_id ) . '");'
			. 'if(f){addEventListener("message",function(e){if(e.source===f.contentWindow&&e.data&&e.data.wbamSandboxHeight>0){f.style.height=Math.ceil(e.data.wbamSandboxHeight)+"px";}});}'
			. '})();'
		);

		return $html;
	}

	/**
	 * Remove allow-same-origin from a sandbox token list that has
	 * allow-scripts: with both, the framed script can remove its own sandbox.
	 *
	 * @since 3.2.0
	 *
	 * @param string $sandbox_attrs Space-separated sandbox tokens.
	 * @return string
	 */
	public static function without_sandbox_escape( $sandbox_attrs ) {
		$tokens = preg_split( '/\s+/', strtolower( trim( (string) $sandbox_attrs ) ), -1, PREG_SPLIT_NO_EMPTY );
		if ( false === $tokens ) {
			// A failed split leaves no tokens: the strictest sandbox.
			return '';
		}

		if ( in_array( 'allow-scripts', $tokens, true ) ) {
			$tokens = array_diff( $tokens, array( 'allow-same-origin' ) );
		}

		return implode( ' ', array_unique( $tokens ) );
	}

	/**
	 * Render metabox.
	 *
	 * @param int   $ad_id Ad ID.
	 * @param array $data  Data.
	 */
	public function render_metabox( $ad_id, $data ) {
		$code        = isset( $data['code'] ) ? $data['code'] : '';
		$use_sandbox = get_post_meta( $ad_id, '_wbam_code_sandbox', true );
		?>
		<div class="wbam-field wbam-field-full">
			<label for="wbam_code"><?php esc_html_e( 'Ad code', 'wb-ads-rotator-with-split-test' ); ?></label>
			<div class="wbam-field-input">
				<p class="description"><?php esc_html_e( 'Paste HTML or a script from an ad network (Media.net, Ezoic and others). For Google AdSense, use the AdSense type: it fills in the right size for you.', 'wb-ads-rotator-with-split-test' ); ?></p>
				<textarea id="wbam_code" name="wbam_data[code]" rows="12" class="large-text code wbam-code-input"><?php echo esc_textarea( $code ); ?></textarea>
			</div>
		</div>

		<div class="wbam-field">
			<label>
				<input type="checkbox" name="wbam_code_sandbox" value="1" <?php checked( $use_sandbox, '1' ); ?>>
				<?php esc_html_e( 'Run in a sandbox (isolated frame)', 'wb-ads-rotator-with-split-test' ); ?>
			</label>
			<p class="description">
				<?php esc_html_e( 'Shows the code inside its own frame, so it cannot change the rest of the page. Some ad networks do not work in a frame.', 'wb-ads-rotator-with-split-test' ); ?>
			</p>
		</div>

		<div class="wbam-notice wbam-notice-warning wbam-security-notice" role="note">
			<p><strong><?php echo wbam_icon( 'shield', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php esc_html_e( 'Only paste code you trust', 'wb-ads-rotator-with-split-test' ); ?></strong></p>
			<p><?php esc_html_e( 'Code ads run on every page they show on. Use code from your ad network, not from an email or a stranger. Scripts are kept only when an administrator or editor saves the ad; for anyone else they are removed.', 'wb-ads-rotator-with-split-test' ); ?></p>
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
		$code = isset( $data['code'] ) ? $data['code'] : '';

		// Allow unfiltered HTML for admins.
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			$code = wp_kses_post( $code );
		}

		// Save sandbox mode setting.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in the parent save handler.
		$use_sandbox = isset( $_POST['wbam_code_sandbox'] ) ? '1' : '';
		update_post_meta( $ad_id, '_wbam_code_sandbox', $use_sandbox );

		return array(
			'code' => $code,
		);
	}
}
