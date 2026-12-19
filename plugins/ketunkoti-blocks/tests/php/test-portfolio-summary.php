<?php
/**
 * Tests for the Salkun yhteenveto block: table HTML and the rendered block.
 *
 * Run inside the wp-env tests CLI container:
 *
 *     npx wp-env run tests-cli wp eval-file wp-content/plugins/ketunkoti-blocks/tests/php/test-portfolio-summary.php
 *
 * Uses invented owners, apartments and figures only. Prints one PASS/FAIL line
 * per check and exits with status 1 if any failed.
 *
 * @package Ketunkoti\Blocks
 */

namespace Ketunkoti\Blocks\Tests;

use function Ketunkoti\Blocks\get_portfolio_summary_table_html;

// Only runnable through WP-CLI, never over HTTP.
if ( ! defined( 'WP_CLI' ) ) {
	exit;
}

// Finnish number formatting, and the site timezone the date is shown in.
switch_to_locale( 'fi' );
$GLOBALS['ketunkoti_blocks_test_failures'] = 0;
$GLOBALS['ketunkoti_blocks_old_timezone']  = get_option( 'timezone_string' );
update_option( 'timezone_string', 'Europe/Helsinki' );

/**
 * Compares an expected and an actual value strictly and prints the result.
 *
 * @param string $name     Check name.
 * @param mixed  $expected Expected value.
 * @param mixed  $actual   Actual value.
 * @return void
 */
function check( string $name, $expected, $actual ): void {
	if ( $expected === $actual ) {
		echo 'PASS ', $name, PHP_EOL;
		return;
	}

	++$GLOBALS['ketunkoti_blocks_test_failures'];
	echo 'FAIL ', $name, ': expected ', var_export( $expected, true ), ', got ', var_export( $actual, true ), PHP_EOL;
}

/**
 * Returns summary totals in the public summary shape.
 *
 * @param int|null   $count           Apartment count.
 * @param float|null $value           Apartment value.
 * @param float|null $debts           Debts.
 * @param float|null $net_worth       Net worth.
 * @param float|null $leverage        Leverage ratio.
 * @param float|null $cash_flow       Monthly cash flow.
 * @param float|null $operating_cash_flow Cash flow before the capital charge, or null.
 * @return array<string, int|float|null> Totals.
 */
function make_totals( ?int $count, ?float $value, ?float $debts, ?float $net_worth, ?float $leverage, ?float $cash_flow = null, ?float $operating_cash_flow = null ): array {
	return [
		'count'               => $count,
		'debts'               => $debts,
		'net_worth'           => $net_worth,
		'value'               => $value,
		'leverage'            => $leverage,
		'cash_flow'           => $cash_flow,
		'operating_cash_flow' => $operating_cash_flow,
	];
}

// Tests for get_portfolio_summary_table_html.
$summary = [
	'month'       => '2026-12',
	'taken_at'    => '2026-11-30T22:30:00Z',
	'groups'      => [
		[
			'name'   => 'Owner <A> & Co',
			'totals' => make_totals( 2, 400000.0, 150000.0, 250123.75, 0.375, -1234.4, 845.0 ),
		],
		[
			'name'   => 'Owner B',
			'totals' => make_totals( null, null, null, null, null ),
		],
	],
	'type_groups' => [
		[
			'name'   => 'Type One',
			'totals' => make_totals( 1, 150000.0, 50000.0, 100000.0, 0.333, 312.0 ),
		],
	],
	'combined'    => make_totals( 2, 400000.0, 150000.0, 250123.75, 0.375, -1234.4 ),
];

$html = get_portfolio_summary_table_html( $summary, 'cap-1' );
check( 'caption text', true, str_contains( $html, '<caption id="cap-1">Salkun yhteenveto' ) );
check( 'region labelled by caption', true, str_contains( $html, 'tabindex="0" role="region" aria-labelledby="cap-1"' ) );
check( 'space between caption and date', true, str_contains( $html, 'Salkun yhteenveto <span' ) );
check( 'date in site timezone', true, str_contains( $html, 'Tilanne 1.12.2026' ) );
check( 'owner name escaped', true, str_contains( $html, '<th scope="row">Owner &lt;A&gt; &amp; Co</th>' ) );
check( 'euros whole, nbsp', true, str_contains( $html, "<td>250\u{00A0}124\u{00A0}€</td>" ) );
check( 'leverage percent', true, str_contains( $html, "<td>37,5\u{00A0}%</td>" ) );
check( 'missing figures are dashes', 7, preg_match( '/Owner B<\/th>(.*?)<\/tr>/s', $html, $owner_b ) ? substr_count( $owner_b[1], '<td>–</td>' ) : 0 );
check( 'no free collateral column', false, str_contains( $html, 'Vapaata vakuutta' ) );
check( 'total row last', true, strrpos( $html, 'Yhteensä' ) > strrpos( $html, 'Owner B' ) );
check( 'total row class', true, str_contains( $html, 'class="wp-block-ketunkoti-portfolio-summary__total"><th scope="row">Yhteensä</th>' ) );
check( 'seven column headers', 7, substr_count( $html, '<th scope="col">' ) );
check( 'cash flow is the last column', true, str_contains( $html, '<th scope="col">Kassavirta / kk</th></tr>' ) );
check( 'operating cash flow before cash flow', true, str_contains( $html, '<th scope="col">Kassavirta ennen pääomavastiketta / kk</th><th scope="col">Kassavirta / kk</th>' ) );
check( 'operating cash flow cell', true, str_contains( $html, "<td>845\u{00A0}€</td><td>\u{2212}1\u{00A0}234\u{00A0}€</td></tr>" ) );
check( 'rows have seven cells', 7, preg_match( '/Owner &lt;A&gt; &amp; Co<\/th>(.*?)<\/tr>/s', $html, $owner_a ) ? substr_count( $owner_a[1], '<td>' ) : 0 );
check( 'cash flow cell with minus sign', true, str_contains( $html, "<td>\u{2212}1\u{00A0}234\u{00A0}€</td></tr>" ) );
check( 'owner table has no type rows', false, str_contains( $html, 'Type One' ) );
check( 'owner header for screen readers', true, str_contains( $html, '<td><span class="screen-reader-text">Omistaja</span></td>' ) );

check( 'custom caption escaped', true, str_contains( get_portfolio_summary_table_html( $summary, 'cap-4', 'Oma <otsikko>' ), '<caption id="cap-4">Oma &lt;otsikko&gt; <span' ) );
check( 'empty caption falls back to default', true, str_contains( get_portfolio_summary_table_html( $summary, 'cap-5', '  ' ), '<caption id="cap-5">Salkun yhteenveto <span' ) );

$type_html = get_portfolio_summary_table_html( $summary, 'cap-6', '', 'type' );
check( 'type table default caption', true, str_contains( $type_html, '<caption id="cap-6">Asuntotyypeittäin <span' ) );
check( 'type table custom caption wins', true, str_contains( get_portfolio_summary_table_html( $summary, 'cap-9', 'Tyypit', 'type' ), '<caption id="cap-9">Tyypit <span' ) );
check( 'type table lists types', true, str_contains( $type_html, '<th scope="row">Type One</th>' ) );
check( 'type table has no owners', false, str_contains( $type_html, 'Owner B' ) );
check( 'type table keeps total row', true, str_contains( $type_html, '<th scope="row">Yhteensä</th>' ) );
check( 'type header for screen readers', true, str_contains( $type_html, '<td><span class="screen-reader-text">Asuntotyyppi</span></td>' ) );
check( 'type cash flow cell', true, str_contains( $type_html, "<td>312\u{00A0}€</td>" ) );
$no_types                = $summary;
$no_types['type_groups'] = [];
check( 'type table empty without type groups', '', get_portfolio_summary_table_html( $no_types, 'cap-7', '', 'type' ) );
unset( $no_types['type_groups'] );
check( 'type table empty when type groups missing', '', get_portfolio_summary_table_html( $no_types, 'cap-8', '', 'type' ) );

$no_date             = $summary;
$no_date['taken_at'] = null;
check( 'no date line without taken_at', false, str_contains( get_portfolio_summary_table_html( $no_date, 'cap-2' ), 'Tilanne' ) );

$bad_date             = $summary;
$bad_date['taken_at'] = 'not a date';
check( 'no date line for bad taken_at', false, str_contains( get_portfolio_summary_table_html( $bad_date, 'cap-3' ), 'Tilanne' ) );

// Tests for the rendered block. Other published snapshots are trashed first and restored after.
$hidden_snapshots = get_posts(
	[
		'post_type'      => 'portfolio_snapshot',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	]
);

foreach ( $hidden_snapshots as $hidden_id ) {
	wp_trash_post( (int) $hidden_id );
}

$snapshot_id = (int) wp_insert_post(
	[
		'post_type'   => 'portfolio_snapshot',
		'post_status' => 'publish',
		'post_title'  => '2026-12',
		'post_date'   => '2026-01-20 10:00:00',
	]
);
update_post_meta( $snapshot_id, 'portfolio_snapshot_month', '2026-12' );
update_post_meta(
	$snapshot_id,
	'portfolio_snapshot_data',
	[
		'month'       => '2026-12',
		'taken_at'    => '2026-11-30T22:30:00+00:00',
		'trigger'     => 'cron',
		'groups'      => [
			[
				'name'   => 'Owner A',
				'totals' => make_totals( 1, 200000.0, 50000.0, 150000.0, 0.25 ),
			],
		],
		'type_groups' => [
			[
				'name'   => 'Type Kaksio',
				'totals' => make_totals( 1, 200000.0, 50000.0, 150000.0, 0.25 ),
			],
		],
		'combined'    => make_totals( 1, 200000.0, 50000.0, 150000.0, 0.25 ),
		'apartments'  => [
			[
				'title'           => 'Hidden Test Flat',
				'address'         => 'Testikatu 99',
				'estimated_value' => 200000.0,
			],
		],
	]
);

$rendered = do_blocks( '<!-- wp:ketunkoti/portfolio-summary /--><!-- wp:ketunkoti/portfolio-summary /-->' );
check( 'block registered', true, \WP_Block_Type_Registry::get_instance()->is_registered( 'ketunkoti/portfolio-summary' ) );
check( 'block renders table', true, str_contains( $rendered, 'wp-block-ketunkoti-portfolio-summary' ) && str_contains( $rendered, '<table' ) );
check( 'block shows the owner row', true, str_contains( $rendered, '<th scope="row">Owner A</th>' ) );
check( 'block leaks no apartment title', false, str_contains( $rendered, 'Hidden Test Flat' ) );
check( 'block leaks no address', false, str_contains( $rendered, 'Testikatu 99' ) );
preg_match_all( '/<caption id="([^"]+)"/', $rendered, $caption_ids );
check( 'two blocks, unique caption ids', 2, count( array_unique( $caption_ids[1] ) ) );

$custom = do_blocks( '<!-- wp:ketunkoti/portfolio-summary {"caption":"Testisalkku"} /-->' );
check( 'block caption attribute', true, (bool) preg_match( '/<caption id="[^"]+">Testisalkku </', $custom ) );
check( 'block default caption', true, (bool) preg_match( '/<caption id="[^"]+">Salkun yhteenveto </', $rendered ) );

$by_type = do_blocks( '<!-- wp:ketunkoti/portfolio-summary {"groupBy":"type"} /-->' );
check( 'block type default caption', true, (bool) preg_match( '/<caption id="[^"]+">Asuntotyypeittäin </', $by_type ) );
check( 'block groups by type', true, str_contains( $by_type, '<th scope="row">Type Kaksio</th>' ) && ! str_contains( $by_type, 'Owner A' ) );
$bad_group = do_blocks( '<!-- wp:ketunkoti/portfolio-summary {"groupBy":"floor"} /-->' );
check( 'unknown groupBy falls back to owner', true, str_contains( $bad_group, '<th scope="row">Owner A</th>' ) );

wp_trash_post( $snapshot_id );
check( 'no snapshot renders nothing', '', trim( do_blocks( '<!-- wp:ketunkoti/portfolio-summary /-->' ) ) );
wp_delete_post( $snapshot_id, true );

foreach ( $hidden_snapshots as $hidden_id ) {
	wp_untrash_post( (int) $hidden_id );
}

// Teardown.
update_option( 'timezone_string', $GLOBALS['ketunkoti_blocks_old_timezone'] );

if ( $GLOBALS['ketunkoti_blocks_test_failures'] > 0 ) {
	echo $GLOBALS['ketunkoti_blocks_test_failures'], ' check(s) failed.', PHP_EOL;
	exit( 1 );
}

echo 'All checks passed.', PHP_EOL;
