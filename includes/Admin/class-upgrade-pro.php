<?php
/**
 * Upgrade to PRO Admin Page
 *
 * Only shown when PRO plugin is not active.
 *
 * @package WB_Ad_Manager
 * @since   2.2.0
 */

namespace WBAM\Admin;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Upgrade_Pro class.
 */
class Upgrade_Pro {

	/**
	 * Instance.
	 *
	 * @var Upgrade_Pro
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return Upgrade_Pro
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		// Only show when PRO is not active.
		if ( defined( 'WBAM_PRO_VERSION' ) ) {
			return;
		}

		add_action( 'admin_menu', array( $this, 'add_menu' ), 100 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );
	}

	/**
	 * Add admin menu.
	 */
	public function add_menu() {
		add_submenu_page(
			'edit.php?post_type=wbam-ad',
			__( 'Upgrade to Pro', 'wb-ads-rotator-with-split-test' ),
			__( 'Upgrade to Pro', 'wb-ads-rotator-with-split-test' ),
			'manage_options',
			'wbam-upgrade',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueue styles.
	 *
	 * @param string $hook Page hook.
	 */
	public function enqueue_styles( $hook ) {
		if ( 'wbam-ad_page_wbam-upgrade' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'wbam-upgrade-pro',
			wbam_asset_url( 'css/upgrade-pro.css' ),
			array( 'wbam-admin-tokens' ),
			WBAM_VERSION
		);
	}

	/**
	 * Render page.
	 */
	public function render_page() {
		?>
		<div class="wrap wbam-upgrade-wrap">
			<div class="wbam-upgrade-header">
				<h1><?php esc_html_e( 'Upgrade to WB Ad Manager Pro', 'wb-ads-rotator-with-split-test' ); ?></h1>
				<p class="wbam-tagline"><?php esc_html_e( 'Sell ad space to advertisers and run a classifieds marketplace', 'wb-ads-rotator-with-split-test' ); ?></p>
			</div>

			<div class="wbam-comparison-section">
				<h2><?php esc_html_e( 'Compare Free and Pro', 'wb-ads-rotator-with-split-test' ); ?></h2>

				<table class="wbam-comparison-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Feature', 'wb-ads-rotator-with-split-test' ); ?></th>
							<th class="wbam-free-col"><?php esc_html_e( 'Free', 'wb-ads-rotator-with-split-test' ); ?></th>
							<th class="wbam-pro-col"><?php esc_html_e( 'Pro', 'wb-ads-rotator-with-split-test' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<!-- Ad Management -->
						<tr class="wbam-section-header">
							<td colspan="3"><?php esc_html_e( 'Ad management', 'wb-ads-rotator-with-split-test' ); ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Image, HTML/code, AdSense and rich content ads', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Email capture forms', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( '11 placements (Header, Footer, Before/After Content, After Paragraph, Before/After Archive, Popup, Sticky, Widget, Comments, Shortcode), plus BuddyPress and bbPress placements when those plugins are active', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'BuddyPress, bbPress and Jetonomy integration', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Display rules (pages, categories, post types)', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Device targeting (desktop, tablet, mobile)', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Geo-targeting by country', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Scheduling (dates, days, times)', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'User role targeting', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Frequency control (limit impressions)', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Ad rotation with weighted priority', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>

						<!-- Link Management -->
						<tr class="wbam-section-header">
							<td colspan="3"><?php esc_html_e( 'Link management', 'wb-ads-rotator-with-split-test' ); ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Short links', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Click tracking', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Link categories', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Broken link detection', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Keyword auto-linking', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Link scanner (finds places to add paid links)', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Link partnership requests (request form, accept or reject)', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'CSV import (links and keywords)', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Advanced link analytics', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>

						<!-- Advertiser Portal -->
						<tr class="wbam-section-header">
							<td colspan="3"><?php esc_html_e( 'Advertiser portal', 'wb-ads-rotator-with-split-test' ); ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Advertiser registration', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Advertiser dashboard', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Self-service ad submission', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Balance and payments', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Campaign management', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Advertising packages', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>

						<!-- Payments -->
						<tr class="wbam-section-header">
							<td colspan="3"><?php esc_html_e( 'Payments', 'wb-ads-rotator-with-split-test' ); ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'WooCommerce', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Stripe', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'PayPal', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'CPM, CPC and flat-rate billing', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>

						<!-- Analytics & Testing -->
						<tr class="wbam-section-header">
							<td colspan="3"><?php esc_html_e( 'Analytics and testing', 'wb-ads-rotator-with-split-test' ); ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Impression and click tracking', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'CTR and revenue reports', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Geo and device analytics', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'A/B testing with statistics', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Share of voice reports', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Export to CSV', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>

						<!-- Classifieds Marketplace -->
						<tr class="wbam-section-header">
							<td colspan="3"><?php esc_html_e( 'Classifieds marketplace', 'wb-ads-rotator-with-split-test' ); ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Classified listings', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Categories and locations', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Image galleries', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Buyer inquiries', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Favorites and saved listings', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Seller profiles', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Paid upgrades (featured, bump to top)', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Price types (fixed, negotiable, free)', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>

						<!-- Developer & Admin -->
						<tr class="wbam-section-header">
							<td colspan="3"><?php esc_html_e( 'Developer and admin', 'wb-ads-rotator-with-split-test' ); ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'REST API access', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Audit logs', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Ad review queue', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>

						<!-- Support -->
						<tr class="wbam-section-header">
							<td colspan="3"><?php esc_html_e( 'Support and updates', 'wb-ads-rotator-with-split-test' ); ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Community support', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Priority support', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-cross"><?php echo wbam_icon( 'minus', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Regular updates', 'wb-ads-rotator-with-split-test' ); ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
							<td class="wbam-check"><?php echo wbam_icon( 'check-circle', array( 'size' => 'sm' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?></td>
						</tr>
					</tbody>
				</table>
			</div>

			<div class="wbam-pro-highlights">
				<h2><?php esc_html_e( 'Why upgrade to Pro?', 'wb-ads-rotator-with-split-test' ); ?></h2>

				<div class="wbam-highlights-grid">
					<div class="wbam-highlight-card">
						<?php echo wbam_icon( 'id-card', array( 'size' => 'lg' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?>
						<h3><?php esc_html_e( 'Advertiser portal', 'wb-ads-rotator-with-split-test' ); ?></h3>
						<p><?php esc_html_e( 'Complete self-service dashboard for advertisers to register, submit ads, manage campaigns, and track performance.', 'wb-ads-rotator-with-split-test' ); ?></p>
					</div>

					<div class="wbam-highlight-card">
						<?php echo wbam_icon( 'shuffle', array( 'size' => 'lg' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?>
						<h3><?php esc_html_e( 'A/B testing', 'wb-ads-rotator-with-split-test' ); ?></h3>
						<p><?php esc_html_e( 'Test ad variations automatically and let statistics determine the winner. Optimize your ad performance with data.', 'wb-ads-rotator-with-split-test' ); ?></p>
					</div>

					<div class="wbam-highlight-card">
						<?php echo wbam_icon( 'banknote', array( 'size' => 'lg' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?>
						<h3><?php esc_html_e( 'Earn from your site', 'wb-ads-rotator-with-split-test' ); ?></h3>
						<p><?php esc_html_e( 'Accept payments via Stripe, PayPal, or WooCommerce. Offer CPM, CPC, or flat-rate ad packages to advertisers.', 'wb-ads-rotator-with-split-test' ); ?></p>
					</div>

					<div class="wbam-highlight-card">
						<?php echo wbam_icon( 'megaphone', array( 'size' => 'lg' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?>
						<h3><?php esc_html_e( 'Classifieds marketplace', 'wb-ads-rotator-with-split-test' ); ?></h3>
						<p><?php esc_html_e( 'Full classified listings with categories, locations, seller profiles, image galleries, and paid upgrades.', 'wb-ads-rotator-with-split-test' ); ?></p>
					</div>

					<div class="wbam-highlight-card">
						<?php echo wbam_icon( 'link', array( 'size' => 'lg' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?>
						<h3><?php esc_html_e( 'Keyword auto-linking', 'wb-ads-rotator-with-split-test' ); ?></h3>
						<p><?php esc_html_e( 'Set up keywords once and they become affiliate links across your whole site.', 'wb-ads-rotator-with-split-test' ); ?></p>
					</div>

					<div class="wbam-highlight-card">
						<?php echo wbam_icon( 'area-chart', array( 'size' => 'lg' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Helper returns pre-escaped markup. ?>
						<h3><?php esc_html_e( 'Advanced analytics', 'wb-ads-rotator-with-split-test' ); ?></h3>
						<p><?php esc_html_e( 'Track impressions, clicks, CTR, revenue, geo data, and more. Export reports to CSV for detailed analysis.', 'wb-ads-rotator-with-split-test' ); ?></p>
					</div>
				</div>
			</div>

			<div class="wbam-cta-section">
				<h2><?php esc_html_e( 'Ready to grow your revenue?', 'wb-ads-rotator-with-split-test' ); ?></h2>
				<p><?php esc_html_e( 'Pro lets advertisers sign up, pay and manage their own ads, on top of everything in the free plugin.', 'wb-ads-rotator-with-split-test' ); ?></p>

				<div class="wbam-cta-buttons">
					<a href="https://wbcomdesigns.com/downloads/wb-ad-manager-pro/" target="_blank" class="button button-primary button-hero">
						<?php esc_html_e( 'Get Pro', 'wb-ads-rotator-with-split-test' ); ?>
					</a>
				</div>
			</div>
		</div>
		<?php
	}
}
