<?php
/**
 * Salkun yhteenveto block: the summary table HTML.
 *
 * Renders the public summary from `Ketunkoti\get_portfolio_public_summary()`
 * (ketunkoti-features) as a table: one row per owner group or apartment type
 * group, then Yhteensä.
 * Cells use the same formatters as the snapshot views in wp-admin, so the
 * figures match them to the euro. A missing figure shows as "–".
 *
 * @package Ketunkoti\Blocks
 */

namespace Ketunkoti\Blocks;

use function Ketunkoti\format_portfolio_snapshot_euros;
use function Ketunkoti\format_portfolio_snapshot_leverage;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the summary table, wrapped in a keyboard-reachable scroll region.
 *
 * @param array<string, mixed> $summary    Public summary: `taken_at`, `groups` and `type_groups` (name + totals) and `combined`.
 * @param string               $caption_id Unique ID of the caption, which labels the scroll region.
 * @param string               $caption    Caption text (plain text). Empty falls back to "Salkun yhteenveto", or
 *                                         "Asuntotyypeittäin" for the type grouping, so the table and its region
 *                                         always have a name and two tables on one page do not share it.
 * @param string               $group_by   `type` lists the apartment type groups; anything else the owner groups.
 * @return string Escaped HTML, or an empty string for `type` when the snapshot has no type groups.
 */
function get_portfolio_summary_table_html( array $summary, string $caption_id, string $caption = '', string $group_by = 'owner' ): string {
	$class   = 'wp-block-ketunkoti-portfolio-summary';
	$rows    = [];
	$caption = trim( $caption );
	$by_type = 'type' === $group_by;
	$groups  = (array) ( $summary[ $by_type ? 'type_groups' : 'groups' ] ?? [] );

	// Snapshots taken before apartment types existed have no type groups: show nothing rather than a lone total row.
	if ( $by_type && empty( $groups ) ) {
		return '';
	}

	if ( '' === $caption ) {
		$caption = $by_type ? __( 'Asuntotyypeittäin', 'ketunkoti-blocks' ) : __( 'Salkun yhteenveto', 'ketunkoti-blocks' );
	}

	foreach ( $groups as $group ) {
		$rows[] = [ (string) ( $group['name'] ?? '' ), (array) ( $group['totals'] ?? [] ), false ];
	}

	$rows[] = [ __( 'Yhteensä', 'ketunkoti-blocks' ), (array) ( $summary['combined'] ?? [] ), true ];

	$header = [
		__( 'Asuntoja', 'ketunkoti-blocks' ),
		__( 'Velat', 'ketunkoti-blocks' ),
		__( 'Nettovarallisuus', 'ketunkoti-blocks' ),
		__( 'Asuntojen arvo', 'ketunkoti-blocks' ),
		__( 'Velkavipu', 'ketunkoti-blocks' ),
		__( 'Kassavirta ennen pääomavastiketta / kk', 'ketunkoti-blocks' ),
		__( 'Kassavirta / kk', 'ketunkoti-blocks' ),
	];

	$taken_at  = is_string( $summary['taken_at'] ?? null ) ? strtotime( $summary['taken_at'] ) : false;
	$date_html = '';

	if ( false !== $taken_at ) {
		// The leading space keeps caption and date apart where CSS is not applied (feeds, reader views).
		/* translators: %s: date the snapshot was taken, e.g. 1.12.2026. */
		$date_html = ' <span class="' . esc_attr( $class . '__date' ) . '">' . esc_html( sprintf( __( 'Tilanne %s', 'ketunkoti-blocks' ), wp_date( 'j.n.Y', $taken_at ) ) ) . '</span>';
	}

	$html  = '<div class="' . esc_attr( $class . '__scroll' ) . '" tabindex="0" role="region" aria-labelledby="' . esc_attr( $caption_id ) . '">';
	$html .= '<table class="' . esc_attr( $class . '__table' ) . '">';
	$html .= '<caption id="' . esc_attr( $caption_id ) . '">' . esc_html( $caption ) . $date_html . '</caption>';
	$html .= '<thead><tr><td><span class="screen-reader-text">' . esc_html( $by_type ? __( 'Asuntotyyppi', 'ketunkoti-blocks' ) : __( 'Omistaja', 'ketunkoti-blocks' ) ) . '</span></td>';

	foreach ( $header as $label ) {
		$html .= '<th scope="col">' . esc_html( $label ) . '</th>';
	}

	$html .= '</tr></thead><tbody>';

	foreach ( $rows as [ $name, $totals, $is_total ] ) {
		$count = isset( $totals['count'] ) && is_numeric( $totals['count'] ) ? (string) (int) $totals['count'] : '–';

		$html .= '<tr' . ( $is_total ? ' class="' . esc_attr( $class . '__total' ) . '"' : '' ) . '><th scope="row">' . esc_html( $name ) . '</th>';
		$html .= '<td>' . esc_html( $count ) . '</td>';
		$html .= '<td>' . esc_html( format_portfolio_snapshot_euros( $totals, 'debts' ) ) . '</td>';
		$html .= '<td>' . esc_html( format_portfolio_snapshot_euros( $totals, 'net_worth' ) ) . '</td>';
		$html .= '<td>' . esc_html( format_portfolio_snapshot_euros( $totals, 'value' ) ) . '</td>';
		$html .= '<td>' . esc_html( format_portfolio_snapshot_leverage( $totals ) ) . '</td>';
		$html .= '<td>' . esc_html( format_portfolio_snapshot_euros( $totals, 'operating_cash_flow' ) ) . '</td>';
		$html .= '<td>' . esc_html( format_portfolio_snapshot_euros( $totals, 'cash_flow' ) ) . '</td></tr>';
	}

	return $html . '</tbody></table></div>';
}
