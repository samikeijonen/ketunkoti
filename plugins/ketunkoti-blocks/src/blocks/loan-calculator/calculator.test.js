/**
 * Tests for the loan calculator layer.
 *
 * Mirror `tests/php/test-loan-calculator.php` one to one: the server renders
 * the first paint with the PHP twin and this file updates it live, so the
 * strings must be identical. Values hand-checked on 2026-12-20.
 */

import { describe, expect, test } from 'vitest';

import { calculateLoanResults } from './calculator';

/**
 * Finnish number formatter, the same as the one in `view.js`.
 *
 * @param {number} value    Number to format.
 * @param {number} decimals Decimal places to show.
 * @return {string} Formatted number.
 */
const formatNumber = ( value, decimals = 0 ) =>
	new Intl.NumberFormat( 'fi', {
		minimumFractionDigits: decimals,
		maximumFractionDigits: decimals,
	} ).format( value );

const N = '\u00a0';
const DASH = '—';

const fields = {
	loanAmount: '150000',
	years: '25',
	rate: '3.6',
	method: 'annuity',
	setupFee: '400',
	monthlyFee: '5',
};

describe( 'calculateLoanResults', () => {
	test( 'annuity defaults', () => {
		const results = calculateLoanResults( fields, formatNumber );

		expect( results ).toMatchObject( {
			paymentLabel: 'Kuukausierä',
			monthlyPayment: `759,00${ N }€/kk`,
			lastPayment: '',
			monthlyTotal: `764,00${ N }€/kk`,
			totalPaid: `229${ N }601${ N }€`,
			totalInterest: `77${ N }701${ N }€`,
			totalFees: `1${ N }900${ N }€`,
			apr: `3,75${ N }%`,
			paymentCount: '300',
			stressLabel: 'Kuukausierä 6 %:n korolla',
			stress: `966,45${ N }€/kk`,
			methodNote: '',
			notice: '',
		} );
		expect( results.schedule ).toHaveLength( 25 );
		expect( results.schedule[ 0 ] ).toMatchObject( {
			year: '1',
			paid: `9${ N }108${ N }€`,
			repayment: `3${ N }770${ N }€`,
			interest: `5${ N }338${ N }€`,
			balance: `146${ N }230${ N }€`,
		} );
		expect( results.schedule[ 0 ].months ).toHaveLength( 12 );
		expect( results.schedule[ 0 ].months[ 0 ] ).toEqual( {
			month: '1',
			payment: `759,00${ N }€`,
			repayment: `309,00${ N }€`,
			interest: `450,00${ N }€`,
			balance: `149${ N }691,00${ N }€`,
		} );
		expect( results.schedule[ 2 ].months[ 0 ].month ).toBe( '25' );
		expect( results.schedule[ 24 ].balance ).toBe( `0${ N }€` );
	} );

	test( 'straight defaults', () => {
		const results = calculateLoanResults(
			{ ...fields, method: 'straight' },
			formatNumber
		);

		expect( results ).toMatchObject( {
			paymentLabel: 'Ensimmäinen erä',
			monthlyPayment: `950,00${ N }€/kk`,
			lastPayment: `501,50${ N }€/kk`,
			monthlyTotal: `955,00${ N }€/kk`,
			totalPaid: `219${ N }625${ N }€`,
			totalInterest: `67${ N }725${ N }€`,
			totalFees: `1${ N }900${ N }€`,
			apr: `3,76${ N }%`,
			stressLabel: 'Ensimmäinen erä 6 %:n korolla',
			stress: `1${ N }250,00${ N }€/kk`,
		} );
		expect( results.schedule[ 0 ] ).toMatchObject( {
			paid: `11${ N }301${ N }€`,
			repayment: `6${ N }000${ N }€`,
			interest: `5${ N }301${ N }€`,
			balance: `144${ N }000${ N }€`,
		} );
	} );

	test( 'fixed instalment equals the annuity and explains why', () => {
		const annuity = calculateLoanResults( fields, formatNumber );
		const fixed = calculateLoanResults(
			{ ...fields, method: 'fixed' },
			formatNumber
		);

		expect( fixed ).toEqual( {
			...annuity,
			methodNote:
				'Kun korko pysyy samana, kiinteä tasaerä ja annuiteetti maksavat saman verran. Ero syntyy koron muuttuessa: kiinteässä tasaerässä erä pysyy samana ja laina-aika pitenee tai lyhenee.',
		} );
	} );

	test( 'straight has no method note', () => {
		expect(
			calculateLoanResults(
				{ ...fields, method: 'straight' },
				formatNumber
			).methodNote
		).toBe( '' );
	} );

	// A tasalyhennys payment that lands on a half cent: the browser must round
	// it like the server's first paint.
	test( 'half cent payment rounds like the server', () => {
		const results = calculateLoanResults(
			{
				...fields,
				loanAmount: '89400',
				rate: '0.86',
				years: '16',
				method: 'straight',
			},
			formatNumber
		);

		expect( results.monthlyPayment ).toBe( `529,70${ N }€/kk` );
	} );

	test( 'a comma decimal rate works', () => {
		expect(
			calculateLoanResults( { ...fields, rate: '3,6' }, formatNumber )
				.monthlyPayment
		).toBe( `759,00${ N }€/kk` );
	} );

	test( 'stress row is hidden at 6 %', () => {
		expect(
			calculateLoanResults( { ...fields, rate: '6' }, formatNumber )
				.stress
		).toBe( '' );
	} );

	test( 'empty fees count as 0', () => {
		expect(
			calculateLoanResults(
				{ ...fields, setupFee: '', monthlyFee: '' },
				formatNumber
			)
		).toMatchObject( {
			totalFees: `0${ N }€`,
			monthlyTotal: `759,00${ N }€/kk`,
			apr: `3,66${ N }%`,
		} );
	} );

	test( 'a setup fee at least the loan gives no APR but everything else', () => {
		const results = calculateLoanResults(
			{ ...fields, loanAmount: '300', years: '1' },
			formatNumber
		);

		expect( results.apr ).toBe( DASH );
		expect( results.monthlyPayment ).not.toBe( DASH );
		expect( results.notice ).toBe( '' );
	} );

	test.each( [
		[ 'loanAmount', '', 'Syötä lainan määrä.' ],
		[ 'loanAmount', '-5', 'Syötä lainan määrä.' ],
		[ 'rate', '', 'Syötä korko ja laina-aika.' ],
		[ 'rate', '-1', 'Syötä korko ja laina-aika.' ],
		[ 'years', '0', 'Syötä korko ja laina-aika.' ],
		[ 'years', '41', 'Syötä korko ja laina-aika.' ],
		[ 'years', '2.5', 'Syötä korko ja laina-aika.' ],
		[ 'years', '', 'Syötä korko ja laina-aika.' ],
	] )( 'missing %s = "%s"', ( key, value, notice ) => {
		expect(
			calculateLoanResults( { ...fields, [ key ]: value }, formatNumber )
		).toEqual( {
			paymentLabel: 'Kuukausierä',
			monthlyPayment: DASH,
			lastPayment: '',
			monthlyTotal: DASH,
			totalPaid: DASH,
			totalInterest: DASH,
			totalFees: DASH,
			apr: DASH,
			paymentCount: DASH,
			stressLabel: 'Kuukausierä 6 %:n korolla',
			stress: '',
			methodNote: '',
			schedule: [],
			notice,
		} );
	} );

	test( 'no loan gives zeros and an empty schedule', () => {
		expect(
			calculateLoanResults( { ...fields, loanAmount: '0' }, formatNumber )
		).toEqual( {
			paymentLabel: 'Kuukausierä',
			monthlyPayment: `0,00${ N }€/kk`,
			lastPayment: '',
			monthlyTotal: `0,00${ N }€/kk`,
			totalPaid: `0${ N }€`,
			totalInterest: `0${ N }€`,
			totalFees: `0${ N }€`,
			apr: DASH,
			paymentCount: '0',
			stressLabel: 'Kuukausierä 6 %:n korolla',
			stress: '',
			methodNote: '',
			schedule: [],
			notice: '',
		} );
	} );
} );
