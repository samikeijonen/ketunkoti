<?php
/**
 * Loan calculator layer: the reader's typed fields in, display strings out.
 *
 * The PHP twin of `src/blocks/loan-calculator/calculator.js` and `url.js`. The
 * block's `render.php` paints the first view with these and `view.js` updates
 * it live with the JS copies, so both must produce identical strings for the
 * same inputs. The loan maths lives in `ketunkoti-features`
 * (calculate_loan_schedule(), calculate_annual_percentage_rate()).
 *
 * Monthly figures are shown with cents, totals and year rows in whole euros.
 * Kiinteä tasaerä is calculated as an annuity: with a constant rate the two
 * are identical, and a note says so.
 *
 * @package Ketunkoti\Blocks
 */

namespace Ketunkoti\Blocks;

use function Ketunkoti\calculate_annual_percentage_rate;
use function Ketunkoti\calculate_loan_schedule;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rate of the stress test row, in percent.
 */
const LOAN_STRESS_RATE = 6.0;

/**
 * Longest loan term the calculator accepts, in years.
 */
const LOAN_MAX_YEARS = 40;

/**
 * Field name => URL parameter. Keep in sync with QUERY_KEYS in the block's `url.js`.
 *
 * The names differ from the investment calculator's (`korko`, `aika`, `tapa`),
 * so the two blocks can share a page without reading each other's link.
 */
const LOAN_QUERY_KEYS = [
	'loanAmount' => 'laina',
	'years'      => 'vuodet',
	'rate'       => 'lainakorko',
	'method'     => 'lyhennys',
	'setupFee'   => 'toimitus',
	'monthlyFee' => 'kkmaksu',
];

/**
 * Finnish URL value => lyhennystapa. Keep in sync with METHOD_QUERY_VALUES in `url.js`.
 */
const LOAN_QUERY_METHODS = [
	'annuiteetti'  => 'annuity',
	'tasaera'      => 'fixed',
	'tasalyhennys' => 'straight',
];

/**
 * Returns the example values the calculator opens with.
 *
 * Strings with dot decimals, as `type="number"` fields need them. The rate is
 * 12 kk Euribor + marginaali, as in the investment calculator.
 *
 * @return array<string, string> Field name => value.
 */
function get_loan_defaults(): array {
	return [
		'loanAmount' => '150000',
		'years'      => '25',
		'rate'       => format_field_number( get_default_interest_rate() ),
		'method'     => 'annuity',
		'setupFee'   => '400',
		'monthlyFee' => '5',
	];
}

/**
 * Returns the calculator's fields from a shared link's URL parameters.
 *
 * @param array $query URL parameters, unslashed, for example from $_GET.
 * @return array<string, string> Field name => value, as get_loan_defaults().
 */
function get_loan_fields_from_query( array $query ): array {
	return get_fields_from_query( $query, get_loan_defaults(), LOAN_QUERY_KEYS, LOAN_QUERY_METHODS );
}

/**
 * Returns the translated notices, labels and copy link feedback.
 *
 * Passed to the JS twin too, so both show the same translated text.
 *
 * @return array<string, string> Key => text.
 */
function get_loan_messages(): array {
	return [
		'loanAmount'      => __( 'Syötä lainan määrä.', 'ketunkoti-blocks' ),
		'loan'            => __( 'Syötä korko ja laina-aika.', 'ketunkoti-blocks' ),
		'paymentAnnuity'  => __( 'Kuukausierä', 'ketunkoti-blocks' ),
		'paymentStraight' => __( 'Ensimmäinen erä', 'ketunkoti-blocks' ),
		'stressAnnuity'   => __( 'Kuukausierä 6 %:n korolla', 'ketunkoti-blocks' ),
		'stressStraight'  => __( 'Ensimmäinen erä 6 %:n korolla', 'ketunkoti-blocks' ),
		'fixedNote'       => __( 'Kun korko pysyy samana, kiinteä tasaerä ja annuiteetti maksavat saman verran. Ero syntyy koron muuttuessa: kiinteässä tasaerässä erä pysyy samana ja laina-aika pitenee tai lyhenee.', 'ketunkoti-blocks' ),
		'linkCopied'      => __( 'Linkki kopioitu.', 'ketunkoti-blocks' ),
		'linkCopyFailed'  => __( 'Kopiointi ei onnistunut. Kopioi linkki osoiteriviltä.', 'ketunkoti-blocks' ),
	];
}

/**
 * Formats euros per month with cents.
 *
 * @param float $value Euros per month.
 * @return string For example "759,00 €/kk".
 */
function format_loan_per_month( float $value ): string {
	return format_euros( $value, 2, '/kk' );
}

/**
 * Calculates every result, the schedule and a notice from the typed fields.
 *
 * @param array<string, string> $fields Typed values, keys as in get_loan_defaults().
 * @return array<string, mixed> Display strings: paymentLabel, monthlyPayment, lastPayment, monthlyTotal, totalPaid, totalInterest, totalFees, apr, paymentCount, stressLabel, stress, methodNote, schedule (years with months) and notice.
 */
function calculate_loan_results( array $fields ): array {
	$messages    = get_loan_messages();
	$straight    = 'straight' === ( $fields['method'] ?? '' );
	$method      = $straight ? 'straight' : 'annuity';
	$loan_amount = parse_decimal( (string) ( $fields['loanAmount'] ?? '' ) );
	$rate        = parse_decimal( (string) ( $fields['rate'] ?? '' ) );
	$years       = parse_decimal( (string) ( $fields['years'] ?? '' ) );
	$setup_fee   = max( 0.0, parse_decimal( (string) ( $fields['setupFee'] ?? '' ) ) ?? 0.0 );
	$monthly_fee = max( 0.0, parse_decimal( (string) ( $fields['monthlyFee'] ?? '' ) ) ?? 0.0 );

	$payment_label = $straight ? $messages['paymentStraight'] : $messages['paymentAnnuity'];
	$stress_label  = $straight ? $messages['stressStraight'] : $messages['stressAnnuity'];

	$missing = '';

	if ( null === $loan_amount || $loan_amount < 0 ) {
		$missing = $messages['loanAmount'];
	} elseif ( null === $rate || $rate < 0 || null === $years || floor( $years ) !== $years || $years < 1 || $years > LOAN_MAX_YEARS ) {
		$missing = $messages['loan'];
	}

	if ( '' !== $missing ) {
		return [
			'paymentLabel'   => $payment_label,
			'monthlyPayment' => CALCULATOR_DASH,
			'lastPayment'    => '',
			'monthlyTotal'   => CALCULATOR_DASH,
			'totalPaid'      => CALCULATOR_DASH,
			'totalInterest'  => CALCULATOR_DASH,
			'totalFees'      => CALCULATOR_DASH,
			'apr'            => CALCULATOR_DASH,
			'paymentCount'   => CALCULATOR_DASH,
			'stressLabel'    => $stress_label,
			'stress'         => '',
			'methodNote'     => '',
			'schedule'       => [],
			'notice'         => $missing,
		];
	}

	$schedule       = calculate_loan_schedule( $loan_amount, $rate, (int) $years, $method ) ?? [];
	$has_loan       = [] !== $schedule;
	$first_payment  = $has_loan ? $schedule[0]['payment'] : 0.0;
	$last_payment   = $has_loan ? $schedule[ count( $schedule ) - 1 ]['payment'] : 0.0;
	$total_interest = (float) array_sum( array_column( $schedule, 'interest' ) );
	$total_fees     = $has_loan ? $setup_fee + $monthly_fee * count( $schedule ) : 0.0;
	$apr            = calculate_annual_percentage_rate( $loan_amount, $schedule, $setup_fee, $monthly_fee );
	$stress         = $has_loan && $rate < LOAN_STRESS_RATE
		? calculate_loan_schedule( $loan_amount, LOAN_STRESS_RATE, (int) $years, $method )[0]['payment']
		: null;

	$year_rows = [];

	foreach ( array_chunk( $schedule, 12 ) as $index => $months ) {
		$year_rows[] = [
			'year'      => (string) ( $index + 1 ),
			'paid'      => format_euros( (float) array_sum( array_column( $months, 'payment' ) ) ),
			'repayment' => format_euros( (float) array_sum( array_column( $months, 'repayment' ) ) ),
			'interest'  => format_euros( (float) array_sum( array_column( $months, 'interest' ) ) ),
			'balance'   => format_euros( $months[ count( $months ) - 1 ]['balance'] ),
			'months'    => array_map(
				static fn( array $row ): array => [
					'month'     => (string) $row['month'],
					'payment'   => format_euros( $row['payment'], 2 ),
					'repayment' => format_euros( $row['repayment'], 2 ),
					'interest'  => format_euros( $row['interest'], 2 ),
					'balance'   => format_euros( $row['balance'], 2 ),
				],
				$months
			),
		];
	}

	return [
		'paymentLabel'   => $payment_label,
		'monthlyPayment' => format_loan_per_month( $first_payment ),
		'lastPayment'    => $straight && $has_loan ? format_loan_per_month( $last_payment ) : '',
		'monthlyTotal'   => format_loan_per_month( $has_loan ? $first_payment + $monthly_fee : 0.0 ),
		'totalPaid'      => format_euros( $loan_amount + $total_interest + $total_fees ),
		'totalInterest'  => format_euros( $total_interest ),
		'totalFees'      => format_euros( $total_fees ),
		'apr'            => null === $apr ? CALCULATOR_DASH : normalise_formatted_number( number_format_i18n( $apr, 2 ) ) . "\u{00A0}%",
		'paymentCount'   => (string) count( $schedule ),
		'stressLabel'    => $stress_label,
		'stress'         => null === $stress ? '' : format_loan_per_month( $stress ),
		'methodNote'     => 'fixed' === ( $fields['method'] ?? '' ) ? $messages['fixedNote'] : '',
		'schedule'       => $year_rows,
		'notice'         => '',
	];
}
