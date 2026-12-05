<?php
/**
 * Server-side render for the `wb-ads/placement` block.
 *
 * Shares the same rendering path as Before/After Archive Placement
 * (Placement_Engine::render_placement()) - one place decides what a
 * placement slot outputs, whether it's reached via a PHP hook, the
 * block-safe render_block_core/query filter, or this block.
 *
 * @package WB_Ad_Manager
 * @since   3.2.0
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$placement_id = isset( $attributes['placementId'] ) ? sanitize_key( $attributes['placementId'] ) : '';
$engine       = \WBAM\Modules\Placements\Placement_Engine::get_instance();
$html         = '' === $placement_id ? '' : $engine->render_placement( $placement_id );

$wrapper_attributes = get_block_wrapper_attributes( array( 'class' => 'wbam-block-placement' ) );

if ( '' === $html ) {
	// Editor preview only (the block sends wbam_preview): say why the slot
	// is empty instead of core's "Block rendered as empty". Visitors get nothing.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preview flag, gated on edit_posts.
	if ( ! empty( $_GET['wbam_preview'] ) && current_user_can( 'edit_posts' ) ) {
		$wbam_placement = '' === $placement_id ? null : $engine->get_placement( $placement_id );
		printf(
			'<div %1$s><p>%2$s</p></div>',
			$wrapper_attributes, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() escapes its own output.
			esc_html(
				$wbam_placement
					/* translators: %s: placement name, e.g. Widget or Top Sidebar. */
					? sprintf( __( 'No live ad has the %s placement ticked, so this block shows nothing.', 'wb-ads-rotator-with-split-test' ), $wbam_placement->get_name() )
					: __( 'Choose a placement in the block settings.', 'wb-ads-rotator-with-split-test' )
			)
		);
	}
	return;
}

printf(
	'<div %1$s>%2$s</div>',
	$wrapper_attributes, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() escapes its own output.
	$html // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by Placement_Engine::render_placement(), already escaped there.
);
