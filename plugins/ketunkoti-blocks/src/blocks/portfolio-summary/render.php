<?php
/**
 * Server render of the Salkun yhteenveto block.
 *
 * Shows the summary of the newest Salkku snapshot: one row per owner, or per
 * apartment type when `groupBy` is `type`, then Yhteensä. Reads only the summary allowlist from ketunkoti-features, never
 * apartment data. Renders nothing when there is no snapshot or when
 * ketunkoti-features is not active.
 *
 * @package Ketunkoti\Blocks
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Block content.
 * @var WP_Block $block      Block instance.
 */

namespace Ketunkoti\Blocks;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'Ketunkoti\get_portfolio_public_summary' ) ) {
	return;
}

$ketunkoti_summary = \Ketunkoti\get_portfolio_public_summary();

if ( null === $ketunkoti_summary ) {
	return;
}

// Only the two known groupings; anything else shows the owners.
$ketunkoti_group_by = 'type' === ( $attributes['groupBy'] ?? '' ) ? 'type' : 'owner';
$ketunkoti_table    = get_portfolio_summary_table_html( $ketunkoti_summary, wp_unique_id( 'ketunkoti-portfolio-summary-' ), (string) ( $attributes['caption'] ?? '' ), $ketunkoti_group_by );

if ( '' === $ketunkoti_table ) {
	return;
}

printf(
	'<div %1$s>%2$s</div>',
	get_block_wrapper_attributes(), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core escapes the attributes.
	$ketunkoti_table // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the function.
);
