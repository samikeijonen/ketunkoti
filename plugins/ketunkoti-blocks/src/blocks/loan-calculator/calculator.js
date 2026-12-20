/**
 * Loan calculator layer: the reader's typed fields in, display strings out.
 *
 * The JS twin of `includes/loan-calculator.php`. The server renders the first
 * paint with the PHP copy and `view.js` updates it live with this one, so both
 * must produce identical strings for the same inputs. The loan maths lives in
 * `ketunkoti-features` (`calculateLoanSchedule`, `calculateAnnualPercentageRate`).
 *
 * Monthly figures are shown with cents, totals and year rows in whole euros.
 * Kiinteä tasaerä is calculated as an annuity: with a constant rate the two
 * are identical, and a note says so.
 */

import {
	calculateAnnualPercentageRate,
	calculateLoanSchedule,
} from '../../../../ketunkoti-features/src/investment';
import {
	DASH,
	formatEuros,
	parseDecimal,
	roundLikePhp,
} from '../../shared/numbers';

/**
 * Notices and labels in Finnish. The block passes translated copies from PHP.
 */
export const DEFAULT_MESSAGES = {
	loanAmount: 'Syötä lainan määrä.',
	loan: 'Syötä korko ja laina-aika.',
	paymentAnnuity: 'Kuukausierä',
	paymentStraight: 'Ensimmäinen erä',
	stressAnnuity: 'Kuukausierä 6 %:n korolla',
	stressStraight: 'Ensimmäinen erä 6 %:n korolla',
	fixedNote:
		'Kun korko pysyy samana, kiinteä tasaerä ja annuiteetti maksavat saman verran. Ero syntyy koron muuttuessa: kiinteässä tasaerässä erä pysyy samana ja laina-aika pitenee tai lyhenee.',
};

/**
 * Rate of the stress test row, in percent.
 */
export const STRESS_RATE = 6;

/**
 * Longest loan term the calculator accepts, in years.
 */
export const MAX_YEARS = 40;

/**
 * Sums one column of schedule rows.
 *
 * @param {Array<Object>} rows Schedule rows.
 * @param {string}        key  Column.
 * @return {number} Sum.
 */
const sum = ( rows, key ) =>
	rows.reduce( ( total, row ) => total + row[ key ], 0 );

/**
 * Calculates every result and a notice from the typed fields.
 *
 * @param {Object}                                       fields       Typed values, see get_loan_defaults() in PHP.
 * @param {(value: number, decimals?: number) => string} formatNumber Locale number formatter.
 * @param {Object}                                       messages     Notices and labels, see DEFAULT_MESSAGES.
 * @return {Object} Display strings and the schedule, see calculate_loan_results() in PHP.
 */
export const calculateLoanResults = (
	fields,
	formatNumber,
	messages = DEFAULT_MESSAGES
) => {
	const straight = 'straight' === fields.method;
	const method = straight ? 'straight' : 'annuity';
	const loanAmount = parseDecimal( fields.loanAmount );
	const rate = parseDecimal( fields.rate );
	const years = parseDecimal( fields.years );

	const labels = {
		paymentLabel: straight
			? messages.paymentStraight
			: messages.paymentAnnuity,
		stressLabel: straight
			? messages.stressStraight
			: messages.stressAnnuity,
	};

	let missing = '';

	if ( ! ( loanAmount >= 0 ) ) {
		missing = messages.loanAmount;
	} else if (
		! ( rate >= 0 ) ||
		! Number.isInteger( years ) ||
		years < 1 ||
		years > MAX_YEARS
	) {
		missing = messages.loan;
	}

	if ( missing ) {
		return {
			paymentLabel: labels.paymentLabel,
			monthlyPayment: DASH,
			lastPayment: '',
			monthlyTotal: DASH,
			totalPaid: DASH,
			totalInterest: DASH,
			totalFees: DASH,
			apr: DASH,
			paymentCount: DASH,
			stressLabel: labels.stressLabel,
			stress: '',
			methodNote: '',
			schedule: [],
			notice: missing,
		};
	}

	const schedule = calculateLoanSchedule( loanAmount, rate, years, method );
	const setupFee = Math.max( 0, parseDecimal( fields.setupFee ) ?? 0 );
	const monthlyFee = Math.max( 0, parseDecimal( fields.monthlyFee ) ?? 0 );
	const hasLoan = schedule.length > 0;
	const firstPayment = hasLoan ? schedule[ 0 ].payment : 0;
	const lastPayment = hasLoan ? schedule[ schedule.length - 1 ].payment : 0;
	const totalInterest = sum( schedule, 'interest' );
	const totalFees = hasLoan ? setupFee + monthlyFee * schedule.length : 0;
	const apr = calculateAnnualPercentageRate(
		loanAmount,
		schedule,
		setupFee,
		monthlyFee
	);
	const stress =
		hasLoan && rate < STRESS_RATE
			? calculateLoanSchedule(
					loanAmount,
					STRESS_RATE,
					years,
					method
			  )[ 0 ].payment
			: undefined;

	/**
	 * Formats euros per month with cents.
	 *
	 * @param {number} value Euros per month.
	 * @return {string} For example "759,00 €/kk".
	 */
	const perMonth = ( value ) => formatEuros( value, formatNumber, 2, '/kk' );

	const yearRows = [];

	for ( let start = 0; start < schedule.length; start += 12 ) {
		const months = schedule.slice( start, start + 12 );

		yearRows.push( {
			year: String( start / 12 + 1 ),
			paid: formatEuros( sum( months, 'payment' ), formatNumber ),
			repayment: formatEuros( sum( months, 'repayment' ), formatNumber ),
			interest: formatEuros( sum( months, 'interest' ), formatNumber ),
			balance: formatEuros(
				months[ months.length - 1 ].balance,
				formatNumber
			),
			months: months.map( ( row ) => ( {
				month: String( row.month ),
				payment: formatEuros( row.payment, formatNumber, 2 ),
				repayment: formatEuros( row.repayment, formatNumber, 2 ),
				interest: formatEuros( row.interest, formatNumber, 2 ),
				balance: formatEuros( row.balance, formatNumber, 2 ),
			} ) ),
		} );
	}

	return {
		paymentLabel: labels.paymentLabel,
		monthlyPayment: perMonth( firstPayment ),
		lastPayment: straight && hasLoan ? perMonth( lastPayment ) : '',
		monthlyTotal: perMonth( hasLoan ? firstPayment + monthlyFee : 0 ),
		totalPaid: formatEuros(
			loanAmount + totalInterest + totalFees,
			formatNumber
		),
		totalInterest: formatEuros( totalInterest, formatNumber ),
		totalFees: formatEuros( totalFees, formatNumber ),
		apr:
			undefined === apr
				? DASH
				: `${ formatNumber( roundLikePhp( apr, 2 ), 2 ) }\u00a0%`,
		paymentCount: String( schedule.length ),
		stressLabel: labels.stressLabel,
		stress: undefined === stress ? '' : perMonth( stress ),
		methodNote: 'fixed' === fields.method ? messages.fixedNote : '',
		schedule: yearRows,
		notice: '',
	};
};
