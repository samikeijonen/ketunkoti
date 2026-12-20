<?php
/**
 * Tests for the loan calculator layer and its shareable URL parameters.
 *
 * Run inside the wp-env CLI container:
 *
 *     wp eval-file wp-content/plugins/ketunkoti-blocks/tests/php/test-loan-calculator.php
 *
 * Mirrors `src/blocks/loan-calculator/calculator.test.js` and `url.test.js`
 * one to one: the server's first paint and the live JS updates must produce
 * identical strings. Values hand-checked on 2026-12-20.
 *
 * @package Ketunkoti\Blocks
 */

namespace Ketunkoti\Blocks\Tests;

use function Ketunkoti\Blocks\calculate_loan_results;
use function Ketunkoti\Blocks\get_loan_defaults;
use function Ketunkoti\Blocks\get_loan_fields_from_query;

// Only runnable through WP-CLI, never over HTTP.
if ( ! defined( 'WP_CLI' ) ) {
	exit;
}

// number_format_i18n() must use the Finnish separators.
switch_to_locale( 'fi' );

$GLOBALS['ketunkoti_blocks_test_failures'] = 0;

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
 * Checks that every expected key of a result has the expected value.
 *
 * The PHP counterpart of Vitest's toMatchObject().
 *
 * @param string $name     Check name.
 * @param array  $expected Expected subset.
 * @param array  $actual   Actual result.
 * @return void
 */
function check_subset( string $name, array $expected, array $actual ): void {
	$subset = array_intersect_key( $actual, $expected );

	ksort( $expected );
	ksort( $subset );
	check( $name, $expected, $subset );
}

$n      = "\u{00A0}";
$dash   = '—';
$fields = [
	'loanAmount' => '150000',
	'years'      => '25',
	'rate'       => '3.6',
	'method'     => 'annuity',
	'setupFee'   => '400',
	'monthlyFee' => '5',
];

// Annuity defaults.
$r = calculate_loan_results( $fields );
check_subset(
	'annuity defaults',
	[
		'paymentLabel'   => 'Kuukausierä',
		'monthlyPayment' => "759,00{$n}€/kk",
		'lastPayment'    => '',
		'monthlyTotal'   => "764,00{$n}€/kk",
		'totalPaid'      => "229{$n}601{$n}€",
		'totalInterest'  => "77{$n}701{$n}€",
		'totalFees'      => "1{$n}900{$n}€",
		'apr'            => "3,75{$n}%",
		'paymentCount'   => '300',
		'stressLabel'    => 'Kuukausierä 6 %:n korolla',
		'stress'         => "966,45{$n}€/kk",
		'methodNote'     => '',
		'notice'         => '',
	],
	$r
);
check( 'annuity years', 25, count( $r['schedule'] ) );
check_subset(
	'annuity year 1',
	[
		'year'      => '1',
		'paid'      => "9{$n}108{$n}€",
		'repayment' => "3{$n}770{$n}€",
		'interest'  => "5{$n}338{$n}€",
		'balance'   => "146{$n}230{$n}€",
	],
	$r['schedule'][0]
);
check( 'annuity year 1 months', 12, count( $r['schedule'][0]['months'] ) );
check(
	'annuity month 1',
	[
		'month'     => '1',
		'payment'   => "759,00{$n}€",
		'repayment' => "309,00{$n}€",
		'interest'  => "450,00{$n}€",
		'balance'   => "149{$n}691,00{$n}€",
	],
	$r['schedule'][0]['months'][0]
);
check( 'annuity year 3 starts at month 25', '25', $r['schedule'][2]['months'][0]['month'] );
check( 'annuity ends at 0', "0{$n}€", $r['schedule'][24]['balance'] );

// Straight defaults.
$r = calculate_loan_results( array_merge( $fields, [ 'method' => 'straight' ] ) );
check_subset(
	'straight defaults',
	[
		'paymentLabel'   => 'Ensimmäinen erä',
		'monthlyPayment' => "950,00{$n}€/kk",
		'lastPayment'    => "501,50{$n}€/kk",
		'monthlyTotal'   => "955,00{$n}€/kk",
		'totalPaid'      => "219{$n}625{$n}€",
		'totalInterest'  => "67{$n}725{$n}€",
		'totalFees'      => "1{$n}900{$n}€",
		'apr'            => "3,76{$n}%",
		'stressLabel'    => 'Ensimmäinen erä 6 %:n korolla',
		'stress'         => "1{$n}250,00{$n}€/kk",
	],
	$r
);
check_subset(
	'straight year 1',
	[
		'paid'      => "11{$n}301{$n}€",
		'repayment' => "6{$n}000{$n}€",
		'interest'  => "5{$n}301{$n}€",
		'balance'   => "144{$n}000{$n}€",
	],
	$r['schedule'][0]
);

$annuity = calculate_loan_results( $fields );
check(
	'fixed equals annuity and explains why',
	array_merge( $annuity, [ 'methodNote' => 'Kun korko pysyy samana, kiinteä tasaerä ja annuiteetti maksavat saman verran. Ero syntyy koron muuttuessa: kiinteässä tasaerässä erä pysyy samana ja laina-aika pitenee tai lyhenee.' ] ),
	calculate_loan_results( array_merge( $fields, [ 'method' => 'fixed' ] ) )
);
check( 'straight has no method note', '', calculate_loan_results( array_merge( $fields, [ 'method' => 'straight' ] ) )['methodNote'] );
check(
	'half cent payment rounds like the browser',
	"529,70{$n}€/kk",
	calculate_loan_results(
		array_merge(
			$fields,
			[
				'loanAmount' => '89400',
				'rate'       => '0.86',
				'years'      => '16',
				'method'     => 'straight',
			]
		)
	)['monthlyPayment']
);
check( 'comma decimal rate', "759,00{$n}€/kk", calculate_loan_results( array_merge( $fields, [ 'rate' => '3,6' ] ) )['monthlyPayment'] );
check( 'stress hidden at 6', '', calculate_loan_results( array_merge( $fields, [ 'rate' => '6' ] ) )['stress'] );
check_subset(
	'empty fees',
	[
		'totalFees'    => "0{$n}€",
		'monthlyTotal' => "759,00{$n}€/kk",
		'apr'          => "3,66{$n}%",
	],
	calculate_loan_results(
		array_merge(
			$fields,
			[
				'setupFee'   => '',
				'monthlyFee' => '',
			]
		)
	)
);

$r = calculate_loan_results(
	array_merge(
		$fields,
		[
			'loanAmount' => '300',
			'years'      => '1',
		]
	)
);
check( 'fee over loan: no apr', $dash, $r['apr'] );
check( 'fee over loan: payment shown', true, $dash !== $r['monthlyPayment'] );
check( 'fee over loan: no notice', '', $r['notice'] );

$missing_cases = [
	[ 'loanAmount', '', 'Syötä lainan määrä.' ],
	[ 'loanAmount', '-5', 'Syötä lainan määrä.' ],
	[ 'rate', '', 'Syötä korko ja laina-aika.' ],
	[ 'rate', '-1', 'Syötä korko ja laina-aika.' ],
	[ 'years', '0', 'Syötä korko ja laina-aika.' ],
	[ 'years', '41', 'Syötä korko ja laina-aika.' ],
	[ 'years', '2.5', 'Syötä korko ja laina-aika.' ],
	[ 'years', '', 'Syötä korko ja laina-aika.' ],
];

foreach ( $missing_cases as [ $key, $value, $notice ] ) {
	check(
		"missing $key = \"$value\"",
		[
			'paymentLabel'   => 'Kuukausierä',
			'monthlyPayment' => $dash,
			'lastPayment'    => '',
			'monthlyTotal'   => $dash,
			'totalPaid'      => $dash,
			'totalInterest'  => $dash,
			'totalFees'      => $dash,
			'apr'            => $dash,
			'paymentCount'   => $dash,
			'stressLabel'    => 'Kuukausierä 6 %:n korolla',
			'stress'         => '',
			'methodNote'     => '',
			'schedule'       => [],
			'notice'         => $notice,
		],
		calculate_loan_results( array_merge( $fields, [ $key => $value ] ) )
	);
}

check(
	'no loan',
	[
		'paymentLabel'   => 'Kuukausierä',
		'monthlyPayment' => "0,00{$n}€/kk",
		'lastPayment'    => '',
		'monthlyTotal'   => "0,00{$n}€/kk",
		'totalPaid'      => "0{$n}€",
		'totalInterest'  => "0{$n}€",
		'totalFees'      => "0{$n}€",
		'apr'            => $dash,
		'paymentCount'   => '0',
		'stressLabel'    => 'Kuukausierä 6 %:n korolla',
		'stress'         => '',
		'methodNote'     => '',
		'schedule'       => [],
		'notice'         => '',
	],
	calculate_loan_results( array_merge( $fields, [ 'loanAmount' => '0' ] ) )
);

// Shareable URL parameters.
check( 'no query gives defaults', get_loan_defaults(), get_loan_fields_from_query( [] ) );
check_subset(
	'query values',
	[
		'loanAmount' => '200000',
		'method'     => 'straight',
		'rate'       => '3.89',
	],
	get_loan_fields_from_query(
		[
			'laina'      => '200000',
			'lyhennys'   => 'tasalyhennys',
			'lainakorko' => '3,89',
		]
	)
);
check(
	'investment and garbage parameters keep defaults',
	get_loan_defaults(),
	get_loan_fields_from_query(
		[
			'korko'    => '5',
			'tapa'     => 'tasaera',
			'aika'     => '10',
			'laina'    => 'abc',
			'lyhennys' => 'x',
		]
	)
);
check( 'query tasaera', 'fixed', get_loan_fields_from_query( [ 'lyhennys' => 'tasaera' ] )['method'] );
check( 'emptied fee', '', get_loan_fields_from_query( [ 'toimitus' => '' ] )['setupFee'] );

// Server render of the block.
$html = do_blocks( '<!-- wp:ketunkoti/loan-calculator /-->' );
check( 'render is interactive', true, false !== strpos( $html, 'data-wp-interactive="ketunkoti/loan-calculator"' ) );
check( 'render shows the default payment', true, false !== strpos( $html, calculate_loan_results( get_loan_defaults() )['monthlyPayment'] ) );
check( 'render has one tbody per year', 25, substr_count( $html, '<tbody data-wp-each-child' ) );
check( 'render has every month, collapsed', 300, substr_count( $html, 'context.year.months" hidden' ) );
check( 'render years start collapsed', true, false !== strpos( $html, 'aria-expanded="false"' ) );
check( 'render has three method radios', 3, substr_count( $html, 'type="radio" name="method"' ) );
check( 'render checks annuity by default', 1, preg_match( '/value="annuity"[^>]*checked/', $html ) );
check( 'render groups the radios under a legend', true, false !== strpos( $html, '<legend class="loan-calculator__label">Lyhennystapa</legend>' ) );
check( 'render has no method select', false, strpos( $html, '<select' ) );
check( 'render has a caption', true, 1 === preg_match( '/<caption id="[^"]+">Maksusuunnitelma<\/caption>/', $html ) );

$_GET = [
	'laina'      => '100000',
	'lainakorko' => '4.15',
];
$html = do_blocks( '<!-- wp:ketunkoti/loan-calculator /-->' );
check( 'render reads a shared link', true, false !== strpos( $html, "536,15{$n}€/kk" ) );

$_GET = [ 'lyhennys' => 'tasalyhennys' ];
$html = do_blocks( '<!-- wp:ketunkoti/loan-calculator /-->' );
check( 'render checks straight from a shared link', 1, preg_match( '/value="straight"[^>]*checked/', $html ) );
check( 'render leaves annuity unchecked then', 0, preg_match( '/value="annuity"[^>]*checked/', $html ) );
$_GET = [];

// Defaults.
$defaults = get_loan_defaults();
check( 'default amount', '150000', $defaults['loanAmount'] );
check( 'default years', '25', $defaults['years'] );
check( 'default method', 'annuity', $defaults['method'] );
check( 'default setup fee', '400', $defaults['setupFee'] );
check( 'default monthly fee', '5', $defaults['monthlyFee'] );
set_transient( 'ketunkoti_euribor_12m', 'none', MINUTE_IN_SECONDS );
check( 'default rate without euribor uses fallback', '3.6', get_loan_defaults()['rate'] );
delete_transient( 'ketunkoti_euribor_12m' );

if ( $GLOBALS['ketunkoti_blocks_test_failures'] > 0 ) {
	echo $GLOBALS['ketunkoti_blocks_test_failures'], ' check(s) failed.', PHP_EOL;
	exit( 1 );
}

echo 'All checks passed.', PHP_EOL;
