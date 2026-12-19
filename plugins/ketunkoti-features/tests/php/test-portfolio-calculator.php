<?php
/**
 * Tests for the Salkku portfolio calculations.
 *
 * Run inside the wp-env CLI container:
 *
 *     wp eval-file wp-content/plugins/ketunkoti-features/tests/php/test-portfolio-calculator.php
 *
 * Prints one PASS/FAIL line per check and exits with status 1 if any failed.
 * The apartments below are invented.
 *
 * @package Ketunkoti\Features
 */

namespace Ketunkoti\Tests;

use function Ketunkoti\calculate_portfolio_apartment;
use function Ketunkoti\calculate_portfolio_totals;
use function Ketunkoti\format_portfolio_euros;
use function Ketunkoti\get_portfolio_apartment_charges;
use function Ketunkoti\is_portfolio_charge_split_known;
use function Ketunkoti\get_portfolio_cash_flow;
use function Ketunkoti\get_portfolio_operating_cash_flow;
use function Ketunkoti\format_portfolio_percent;

// Only runnable through WP-CLI, never over HTTP.
if ( ! defined( 'WP_CLI' ) ) {
	exit;
}

// wp eval-file runs this file inside a method, so the counter lives in
// $GLOBALS rather than in a file-level variable.
$GLOBALS['ketunkoti_test_failures'] = 0;

/**
 * Compares an expected and an actual value and prints the result.
 *
 * Null and booleans are compared strictly, floats rounded to two decimals and
 * everything else exactly.
 *
 * @param string $name     Check name.
 * @param mixed  $expected Expected value.
 * @param mixed  $actual   Actual value.
 * @return void
 */
function check( string $name, $expected, $actual ): void {
	if ( is_float( $expected ) && ( is_float( $actual ) || is_int( $actual ) ) ) {
		$passed = round( $expected, 2 ) === round( (float) $actual, 2 );
	} else {
		$passed = $expected === $actual;
	}

	if ( $passed ) {
		echo 'PASS ', $name, PHP_EOL;
		return;
	}

	++$GLOBALS['ketunkoti_test_failures'];
	echo 'FAIL ', $name, ': expected ', var_export( $expected, true ), ', got ', var_export( $actual, true ), PHP_EOL;
}

$a = [
	'portfolio_estimated_value' => 200000,
	'portfolio_company_loan'    => 100000,
	'portfolio_bank_loan'       => 20000,
	'portfolio_used_collateral' => 5000,
	'portfolio_collateral_rate' => '',
	'portfolio_rent'            => 900,
	'portfolio_charges'         => 400,
	'portfolio_debt_free_price' => 180000,
];
$b = [
	'portfolio_estimated_value' => 100000,
	'portfolio_company_loan'    => 80000,
	'portfolio_collateral_rate' => 80,
];
$c = [
	'portfolio_estimated_value' => 100000,
	'portfolio_company_loan'    => 76000,
	'portfolio_collateral_rate' => 75,
];

check( 'a debts', 120000.0, calculate_portfolio_apartment( $a )['debts'] );
check( 'a net', 80000.0, calculate_portfolio_apartment( $a )['net_value'] );
check( 'a collateral default 75', 150000.0, calculate_portfolio_apartment( $a )['collateral_value'] );
check( 'a free', 25000.0, calculate_portfolio_apartment( $a )['free_collateral'] );
check( 'b collateral 80', 80000.0, calculate_portfolio_apartment( $b )['collateral_value'] );
check( 'b free zero', 0.0, calculate_portfolio_apartment( $b )['free_collateral'] );
check( 'c free floored at zero', 0.0, calculate_portfolio_apartment( $c )['free_collateral'] );
check(
	'zero rate means 75',
	75000.0,
	calculate_portfolio_apartment(
		[
			'portfolio_estimated_value' => 100000,
			'portfolio_collateral_rate' => 0,
		]
	)['collateral_value']
);

$t = calculate_portfolio_totals( [ $a, $c ] );
check( 'totals free floors each apartment', 25000.0, $t['free_collateral'] );
check( 'totals debts', 196000.0, $t['debts'] );
check( 'totals net worth', 104000.0, $t['net_worth'] );
check( 'totals value', 300000.0, $t['value'] );
check( 'totals leverage', 0.65, round( $t['leverage'], 2 ) );
check( 'totals rent', 900.0, $t['rent'] );
check( 'totals count', 2, $t['count'] );
check( 'empty leverage null', null, calculate_portfolio_totals( [] )['leverage'] );
check( 'empty value zero', 0.0, calculate_portfolio_totals( [] )['value'] );

// Cash flow: rent minus charges, per month.
$cash = calculate_portfolio_totals(
	[
		[
			'portfolio_rent'    => 700,
			'portfolio_charges' => 500,
		],
		[
			'portfolio_rent'    => 900,
			'portfolio_charges' => 1400,
		],
	]
);
check( 'cash flow is rent minus charges', -300.0, $cash['cash_flow'] );
check( 'empty cash flow zero', 0.0, calculate_portfolio_totals( [] )['cash_flow'] );
check( 'stored cash flow read as is', -12.5, get_portfolio_cash_flow( [ 'cash_flow' => -12.5 ] ) );
check(
	'cash flow derived from rent and charges',
	-200.0,
	get_portfolio_cash_flow(
		[
			'rent'    => 1000,
			'charges' => 1200,
		]
	)
);
check( 'cash flow null without charges', null, get_portfolio_cash_flow( [ 'rent' => 1000 ] ) );
check( 'cash flow null for non-array', null, get_portfolio_cash_flow( 'x' ) );

// Charge split totals: hoitovastike, pääomavastike and the cash flow before the capital charge.
$split_a = [
	'portfolio_rent'               => 800,
	'portfolio_maintenance_charge' => 300,
	'portfolio_capital_charge'     => 100,
];
$split_b = [
	'portfolio_rent'               => 1000,
	'portfolio_maintenance_charge' => 400,
	'portfolio_capital_charge'     => 700,
];
$split   = calculate_portfolio_totals( [ $split_a, $split_b ] );
check( 'maintenance charges summed', 700.0, $split['maintenance_charges'] ?? null );
check( 'capital charges summed', 800.0, $split['capital_charges'] ?? null );
check( 'split charges total', 1500.0, $split['charges'] );
check( 'operating cash flow', 1100.0, $split['operating_cash_flow'] ?? null );
check( 'cash flow after capital charge', 300.0, $split['cash_flow'] );

$mixed = calculate_portfolio_totals(
	[
		$split_a,
		$split_b,
		[
			'portfolio_rent'    => 600,
			'portfolio_charges' => 500,
		],
	]
);
check( 'mixed group unknown split', [ true, null, null, null ], [ array_key_exists( 'operating_cash_flow', $mixed ), $mixed['maintenance_charges'] ?? null, $mixed['capital_charges'] ?? null, $mixed['operating_cash_flow'] ?? null ] );
check( 'mixed group charges complete', 2000.0, $mixed['charges'] );
check( 'mixed group cash flow complete', 400.0, $mixed['cash_flow'] );

$one_field = calculate_portfolio_totals(
	[
		[
			'portfolio_rent'               => 700,
			'portfolio_maintenance_charge' => 250,
		],
	]
);
check( 'one field entered capital zero', 0.0, $one_field['capital_charges'] ?? null );
check( 'one field entered operating', 450.0, $one_field['operating_cash_flow'] ?? null );

$empty = calculate_portfolio_totals( [] );
check( 'empty split totals zero', [ 0.0, 0.0, 0.0 ], [ $empty['maintenance_charges'] ?? null, $empty['capital_charges'] ?? null, $empty['operating_cash_flow'] ?? null ] );

check( 'stored operating cash flow', -12.5, get_portfolio_operating_cash_flow( [ 'operating_cash_flow' => -12.5 ] ) );
check(
	'operating cash flow not derived',
	null,
	get_portfolio_operating_cash_flow(
		[
			'rent'    => 1,
			'charges' => 2,
		]
	)
);
check( 'operating cash flow non-array', null, get_portfolio_operating_cash_flow( 'x' ) );

// Charges of one apartment: the split, else the legacy total.
check( 'charges maintenance only', 300.0, get_portfolio_apartment_charges( [ 'portfolio_maintenance_charge' => 300 ] ) );
check(
	'charges zero split wins over legacy',
	0.0,
	get_portfolio_apartment_charges(
		[
			'portfolio_maintenance_charge' => 0,
			'portfolio_capital_charge'     => 0,
			'portfolio_charges'            => 900,
		]
	)
);
check( 'charges legacy only', 900.0, get_portfolio_apartment_charges( [ 'portfolio_charges' => 900 ] ) );
check( 'charges nothing', null, get_portfolio_apartment_charges( [] ) );
check( 'split unknown with legacy only', false, is_portfolio_charge_split_known( [ 'portfolio_charges' => 900 ] ) );
check( 'split known with legacy 0', true, is_portfolio_charge_split_known( [ 'portfolio_charges' => 0 ] ) );
check( 'split known with nothing', true, is_portfolio_charge_split_known( [] ) );
check(
	'split known with capital and legacy',
	true,
	is_portfolio_charge_split_known(
		[
			'portfolio_capital_charge' => 150,
			'portfolio_charges'        => 900,
		]
	)
);

check( 'euros', "1\u{00A0}234\u{00A0}567\u{00A0}€", format_portfolio_euros( 1234567.4 ) );
check( 'euros negative', "\u{2212}25\u{00A0}€", format_portfolio_euros( -24.57 ) );
check( 'percent', "65,3\u{00A0}%", format_portfolio_percent( 0.65333 ) );
check( 'percent null', '–', format_portfolio_percent( null ) );

if ( $GLOBALS['ketunkoti_test_failures'] > 0 ) {
	echo $GLOBALS['ketunkoti_test_failures'], ' check(s) failed.', PHP_EOL;
	exit( 1 );
}

echo 'All checks passed.', PHP_EOL;
