/**
 * Tests for the loan calculator's shareable URL parameters.
 *
 * Mirror the query checks in `tests/php/test-loan-calculator.php`: what the
 * browser writes, the server must read back to the same fields.
 */

import { describe, expect, test } from 'vitest';

import { buildShareUrl } from './url';

const fields = {
	loanAmount: '150000',
	years: '25',
	rate: '3.6',
	method: 'straight',
	setupFee: '400',
	monthlyFee: '5',
};

describe( 'buildShareUrl', () => {
	test( 'writes every field and keeps other parameters', () => {
		expect(
			buildShareUrl( 'https://ketunkoti.fi/laina/?korko=5#x', fields )
		).toBe(
			'https://ketunkoti.fi/laina/?korko=5&laina=150000&vuodet=25&lainakorko=3.6&lyhennys=tasalyhennys&toimitus=400&kkmaksu=5'
		);
	} );

	test( 'writes the fixed instalment as tasaera', () => {
		expect(
			buildShareUrl( 'https://ketunkoti.fi/laina/', {
				...fields,
				method: 'fixed',
			} )
		).toContain( 'lyhennys=tasaera' );
	} );

	test( 'writes an emptied field as empty', () => {
		expect(
			buildShareUrl( 'https://ketunkoti.fi/laina/', {
				...fields,
				method: 'annuity',
				setupFee: '',
			} )
		).toBe(
			'https://ketunkoti.fi/laina/?laina=150000&vuodet=25&lainakorko=3.6&lyhennys=annuiteetti&toimitus=&kkmaksu=5'
		);
	} );
} );
