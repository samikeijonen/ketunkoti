<?php
/**
 * Tests for the investment calculations and the related meta registration.
 *
 * Run inside the wp-env CLI container:
 *
 *     wp eval-file wp-content/plugins/ketunkoti-features/tests/php/test-investment.php
 *
 * Prints one PASS/FAIL line per check and exits with status 1 if any failed.
 * The expected values come from the design document
 * `docs/superpowers/specs/2026-10-25-vuokrakodit-ja-tuottolaskelmat-design.md`
 * and must match the JS twin, `src/investment.test.js`.
 *
 * @package Ketunkoti\Features
 */

namespace Ketunkoti\Tests;

use function Ketunkoti\calculate_annual_percentage_rate;
use function Ketunkoti\calculate_annuity_payment;
use function Ketunkoti\calculate_cash_flow;
use function Ketunkoti\calculate_equity_return;
use function Ketunkoti\calculate_first_year_interest;
use function Ketunkoti\calculate_first_year_loan;
use function Ketunkoti\calculate_leveraged_cash_flow;
use function Ketunkoti\calculate_leveraged_equity_return;
use function Ketunkoti\calculate_loan_schedule;
use function Ketunkoti\calculate_rental_yield;
use function Ketunkoti\format_cash_flow;
use function Ketunkoti\format_interest_rate;
use function Ketunkoti\normalise_interest_rate;
use function Ketunkoti\sanitize_positive_number;

// Only runnable through WP-CLI, never over HTTP.
if ( ! defined( 'WP_CLI' ) ) {
	exit;
}

// number_format_i18n() must use the Finnish decimal comma.
switch_to_locale( 'fi' );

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

// Lahti, worked by hand on 25.10.2026.
check( 'lahti interest', 4800.07, calculate_first_year_interest( 112725, 4.3, 600.72 ) );
check( 'lahti cash flow', 27.98, calculate_cash_flow( 780, 151.30, 600.72 ) );
check( 'lahti equity', 10.56, calculate_equity_return( 780, 151.30, 600.72, 26000, 138725, 4.3 ) );
check( 'lahti cash flow fmt', "+28\u{00A0}€/kk", format_cash_flow( 27.98 ) );

// Finnoo kulmayksiö, post 358.
check( 'finnoo cash flow', -304.30, calculate_cash_flow( 675, 106.40, 872.90 ) );
check( 'finnoo cash flow fmt', "\u{2212}304\u{00A0}€/kk", format_cash_flow( -304.30 ) );
check( 'finnoo equity null', null, calculate_equity_return( 675, 106.40, 872.90, 22000, 166000, null ) );

// No loan: korko is irrelevant whether set or not.
check( 'no loan equity', 7.2, calculate_equity_return( 800, 200, 0, 100000, 100000, null ) );
check( 'no loan equity w/ rate', 7.2, calculate_equity_return( 800, 200, 0, 100000, 100000, 4.3 ) );
check( 'no loan cash flow', 600.0, calculate_cash_flow( 800, 200, 0 ) );

// No rent.
check( 'no rent cash flow', null, calculate_cash_flow( 0, 150, 600 ) );
check( 'no rent equity', null, calculate_equity_return( 0, 150, 600, 26000, 138725, 4.3 ) );

// No selling price.
check( 'no price equity', null, calculate_equity_return( 780, 151.30, 600.72, 0, 138725, 4.3 ) );

// Rounding and zero.
check( 'zero cash flow fmt', "0\u{00A0}€/kk", format_cash_flow( 0.4 ) );
check( 'half away from zero', "\u{2212}1\u{00A0}€/kk", format_cash_flow( -0.5 ) );

// Interest rate format.
check( 'rate 4.3', "4,3\u{00A0}%", format_interest_rate( 4.3 ) );
check( 'rate 4.25', "4,25\u{00A0}%", format_interest_rate( 4.25 ) );
check( 'rate 4', "4\u{00A0}%", format_interest_rate( 4.0 ) );

// Stored korko: the editor saves 0 for an empty field, which must read as
// "not entered", never as 0 %.
check( 'korko 0 is not entered', null, normalise_interest_rate( 0 ) );
check( 'korko "0" is not entered', null, normalise_interest_rate( '0' ) );
check( 'korko empty is not entered', null, normalise_interest_rate( '' ) );
check( 'korko 4.3 is kept', 4.3, normalise_interest_rate( '4.3' ) );

// Plot taxonomy: homes for sale only, bindable as "home_plot".
check( 'plot taxonomy on home', [ 'home' ], get_taxonomy( 'home-plot' ) ? get_taxonomy( 'home-plot' )->object_type : null );
check( 'plot binding key', 'home-plot', \Ketunkoti\TAXONOMY_FIELDS['home_plot'] ?? null );

// Rental fields: lease type, water charge basis, elevator.
check( 'rental has lease type', true, registered_meta_key_exists( 'post', 'home_lease_type', 'rental' ) );
check( 'rental has elevator', true, registered_meta_key_exists( 'post', 'home_elevator', 'rental' ) );
check( 'rental has water basis', true, registered_meta_key_exists( 'post', 'home_water_charge_basis', 'rental' ) );
check( 'home has lease type', true, registered_meta_key_exists( 'post', 'home_lease_type', 'home' ) );
check( 'home has elevator', true, registered_meta_key_exists( 'post', 'home_elevator', 'home' ) );
check( 'home has water basis', true, registered_meta_key_exists( 'post', 'home_water_charge_basis', 'home' ) );
check( 'water basis month kept', 'month', \Ketunkoti\sanitize_water_charge_basis( 'month' ) );
check( 'water basis junk dropped', '', \Ketunkoti\sanitize_water_charge_basis( 'weekly' ) );
check( 'yes kept', 'yes', \Ketunkoti\sanitize_yes_no( 'yes' ) );
check( 'yes/no junk dropped', '', \Ketunkoti\sanitize_yes_no( 'maybe' ) );
check( 'water per person (default)', '25,00 €/hlö/kk', \Ketunkoti\format_water_charge( 25, '' ) );
check( 'water per month', '20,00 €/kk', \Ketunkoti\format_water_charge( 20, 'month' ) );
check( 'water by consumption', '20,00 €/kk, kulutuksen mukaan', \Ketunkoti\format_water_charge( 20, 'consumption' ) );
check( 'water empty', null, \Ketunkoti\format_water_charge( 0, 'month' ) );
check( 'elevator yes', 'Kyllä', \Ketunkoti\format_yes_no( 'yes' ) );
check( 'elevator no', 'Ei', \Ketunkoti\format_yes_no( 'no' ) );
check( 'elevator empty', null, \Ketunkoti\format_yes_no( '' ) );

// Meta registration.
check( 'korko finnish comma', 4.3, sanitize_positive_number( '4,3' ) );
check( 'rental has rent meta', true, registered_meta_key_exists( 'post', 'home_rent', 'rental' ) );
check( 'rental has pets meta', true, registered_meta_key_exists( 'post', 'home_pets', 'rental' ) );
check( 'home has no pets meta', false, registered_meta_key_exists( 'post', 'home_pets', 'home' ) );
check( 'home has loan interest', true, registered_meta_key_exists( 'post', 'home_loan_interest', 'home' ) );
check( 'rental has no selling price', false, registered_meta_key_exists( 'post', 'home_selling_price', 'rental' ) );

// Vuokratuotto as a plain calculation.
check( 'rental yield lahti', 5.44, calculate_rental_yield( 780, 151.30, 138725 ) );
check( 'rental yield no price', null, calculate_rental_yield( 780, 151.30, 0 ) );
check( 'rental yield no rent', null, calculate_rental_yield( 0, 151.30, 138725 ) );

// Bank loan annuity, 2026-11-01.
check( 'annuity 100k', 519.59, calculate_annuity_payment( 100000, 3.85, 25 ) );
check( 'annuity zero rate', 400.0, calculate_annuity_payment( 120000, 0.0, 25 ) );
check( 'annuity vanishing rate', 400.0, calculate_annuity_payment( 120000, 0.00000000000001, 25 ) );
check( 'annuity no loan', 0.0, calculate_annuity_payment( 0, 3.85, 25 ) );
check( 'annuity zero years', null, calculate_annuity_payment( 19500, 3.85, 0 ) );
check( 'annuity no rate', null, calculate_annuity_payment( 19500, null, 25 ) );

// Lahti with the calculator defaults: 25 % omarahoitus, 3,85 %, 25 years.
check( 'lahti bank payment', 101.32, calculate_annuity_payment( 19500, 3.85, 25 ) );
check( 'lahti leveraged cash flow', -73.34, calculate_leveraged_cash_flow( 780, 151.30, 600.72, 101.32 ) );
$lahti = [
	'rent'            => 780.0,
	'maintenance'     => 151.30,
	'capital'         => 600.72,
	'selling_price'   => 26000.0,
	'debt_free_price' => 138725.0,
	'interest_rate'   => 4.3,
	'own_capital'     => 6500.0,
	'bank_rate'       => 3.85,
	'years'           => 25.0,
];
check( 'lahti leveraged equity', 30.80, calculate_leveraged_equity_return( $lahti ) );
check(
	'no bank loan equals listing',
	10.56,
	calculate_leveraged_equity_return(
		array_merge(
			$lahti,
			[
				'own_capital' => 26000.0,
				'bank_rate'   => null,
			]
		)
	)
);
check( 'overfunded', round( ( ( 780 - 151.30 ) * 12 - calculate_first_year_interest( 112725, 4.3, 600.72 ) ) / 52000 * 100, 2 ), calculate_leveraged_equity_return( array_merge( $lahti, [ 'own_capital' => 52000.0 ] ) ) );
check( 'leveraged equity no own capital', null, calculate_leveraged_equity_return( array_merge( $lahti, [ 'own_capital' => 0.0 ] ) ) );
check( 'leveraged equity no bank rate', null, calculate_leveraged_equity_return( array_merge( $lahti, [ 'bank_rate' => null ] ) ) );
check( 'leveraged equity no company rate', null, calculate_leveraged_equity_return( array_merge( $lahti, [ 'interest_rate' => null ] ) ) );
check( 'leveraged cash flow no rent', null, calculate_leveraged_cash_flow( 0, 151.30, 600.72, 101.32 ) );

// First-year loan per lyhennystapa, 2026-11-01: 63 000 €, 3,8 %, 25 years.
$y = calculate_first_year_loan( 63000, 3.8, 25, 'annuity' );
check( 'loan annuity monthly payment', 325.62, $y['payments'] / 12 );
check( 'loan annuity interest', 2367.36, $y['interest'] );
$y = calculate_first_year_loan( 63000, 3.8, 25, 'fixed', 3.8 );
check( 'loan fixed equals annuity at base', 2367.36, $y['interest'] );
$y = calculate_first_year_loan( 63000, 3.8, 25, 'fixed' );
check( 'loan fixed without base uses rate', 325.62, $y['payments'] / 12 );
$y = calculate_first_year_loan( 63000, 3.8, 25, 'straight' );
check( 'loan straight payments', 4870.11, $y['payments'] );
check( 'loan straight interest', 2350.11, $y['interest'] );
$y = calculate_first_year_loan( 63000, 7.8, 25, 'fixed', 3.8 );
check( 'fixed payment below interest keeps payment', 325.62, $y['payments'] / 12 );
check( 'fixed payment below interest grows balance', true, is_finite( $y['interest'] ) && $y['interest'] > 63000 * 0.078 );
check(
	'loan none',
	[
		'payments' => 0.0,
		'interest' => 0.0,
	],
	calculate_first_year_loan( 0, 3.8, 25, 'annuity' )
);
check( 'loan short term', null, calculate_first_year_loan( 63000, 3.8, 0.5, 'annuity' ) );
check( 'loan no rate', null, calculate_first_year_loan( 63000, null, 25, 'annuity' ) );
check( 'loan unknown method', null, calculate_first_year_loan( 63000, 3.8, 25, 'bullet' ) );
check( 'loan zero rate straight', 2520.0, calculate_first_year_loan( 63000, 0.0, 25, 'straight' )['payments'] );

// Loan schedule and todellinen vuosikorko; mirrors investment.test.js.
$ketunkoti_sum = static fn( array $rows, string $key ): float => array_sum( array_column( $rows, $key ) );

$s = calculate_loan_schedule( 150000, 3.6, 25, 'annuity' );
check( 'schedule annuity rows', 300, count( $s ) );
check( 'schedule annuity first month', 1, $s[0]['month'] );
check( 'schedule annuity payment', 759.0, $s[0]['payment'] );
check( 'schedule annuity interest', 450.0, $s[0]['interest'] );
check( 'schedule annuity repayment', 309.0, $s[0]['repayment'] );
check( 'schedule annuity balance', 149690.996, $s[0]['balance'] );
check( 'schedule annuity last month', 300, $s[299]['month'] );
check( 'schedule annuity ends at 0', 0.0, $s[299]['balance'] );
check( 'schedule annuity repayments', 150000.0, $ketunkoti_sum( $s, 'repayment' ) );
check( 'schedule annuity interest total', 77701.22, $ketunkoti_sum( $s, 'interest' ) );

$s = calculate_loan_schedule( 150000, 3.6, 25, 'straight' );
check( 'schedule straight first', 950.0, $s[0]['payment'] );
check( 'schedule straight last', 501.5, $s[299]['payment'] );
check( 'schedule straight interest total', 67725.0, $ketunkoti_sum( $s, 'interest' ) );
check( 'schedule straight ends at 0', 0.0, $s[299]['balance'] );

check( 'schedule OP check', 536.15, calculate_loan_schedule( 100000, 4.15, 25, 'annuity' )[0]['payment'] );

foreach ( [ 'annuity', 'straight' ] as $ketunkoti_method ) {
	$s = calculate_loan_schedule( 12000, 0.0, 1, $ketunkoti_method );
	check( "schedule zero rate $ketunkoti_method rows", 12, count( $s ) );
	check( "schedule zero rate $ketunkoti_method payments", true, 12 === count( array_filter( $s, static fn( $row ) => abs( $row['payment'] - 1000 ) < 1e-9 && 0.0 === (float) $row['interest'] ) ) );
	check( "schedule zero rate $ketunkoti_method ends at 0", 0.0, $s[11]['balance'] );

	$s = calculate_loan_schedule( 150000, 3.6, 40, $ketunkoti_method );
	check( "schedule 40 years $ketunkoti_method rows", 480, count( $s ) );
	check( "schedule 40 years $ketunkoti_method ends at 0", 0.0, $s[479]['balance'] );
	check( "schedule 40 years $ketunkoti_method repayments", 150000.0, $ketunkoti_sum( $s, 'repayment' ) );
}

$s = calculate_loan_schedule( 12000, 1e-12, 1, 'annuity' );
check( 'schedule vanishing rate', 1000.0, $s[0]['payment'] );
check( 'schedule vanishing rate ends at 0', 0.0, $s[11]['balance'] );
check( 'schedule no loan', [], calculate_loan_schedule( 0, 3.6, 25, 'annuity' ) );
check( 'schedule no rate', null, calculate_loan_schedule( 1000, null, 25, 'annuity' ) );
check( 'schedule no years', null, calculate_loan_schedule( 1000, 3.6, 0, 'annuity' ) );
check( 'schedule unknown method', null, calculate_loan_schedule( 1000, 3.6, 25, 'fixed' ) );

$ketunkoti_apr = static fn( float $loan, float $rate, int $years, float $fee, float $monthly, string $method = 'annuity' ): ?float => calculate_annual_percentage_rate( $loan, calculate_loan_schedule( $loan, $rate, $years, $method ), $fee, $monthly );

check( 'apr no fees', 3.66, $ketunkoti_apr( 150000, 3.6, 25, 0, 0 ) );
check( 'apr defaults', 3.75, $ketunkoti_apr( 150000, 3.6, 25, 400, 5 ) );
check( 'apr straight defaults', 3.76, $ketunkoti_apr( 150000, 3.6, 25, 400, 5, 'straight' ) );
check( 'apr OP example', 4.07, $ketunkoti_apr( 170000, 3.891, 20, 680, 5 ) );
check( 'apr Danske example', 4.08, $ketunkoti_apr( 170000, 3.943, 25, 680, 2.7 ) );
check( 'apr zero', 0.0, $ketunkoti_apr( 12000, 0.0, 1, 0, 0 ) );
check( 'apr fee over loan', null, $ketunkoti_apr( 300, 3.6, 1, 400, 0 ) );
check( 'apr beyond range: tiny net', null, $ketunkoti_apr( 401, 3.6, 1, 400, 0 ) );
check( 'apr beyond range: absurd rate', null, $ketunkoti_apr( 150000, 1300, 25, 400, 5 ) );
check( 'apr high rate solved', true, abs( $ketunkoti_apr( 150000, 100, 25, 400, 5 ) - 162.05 ) < 0.05 );
check( 'apr empty schedule', null, calculate_annual_percentage_rate( 0, [], 0, 0 ) );

if ( $GLOBALS['ketunkoti_test_failures'] > 0 ) {
	echo $GLOBALS['ketunkoti_test_failures'], ' check(s) failed.', PHP_EOL;
	exit( 1 );
}

echo 'All checks passed.', PHP_EOL;
