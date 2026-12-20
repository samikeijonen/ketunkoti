/**
 * Tests for the shared shareable URL helpers.
 *
 * Both calculators write their fields into the address bar with these, so a
 * copied link reopens the same calculation.
 */

import { describe, expect, test } from 'vitest';

import { buildUrlWithParams, toQueryPairs } from './share-url';

describe( 'buildUrlWithParams', () => {
	test( 'adds the pairs, keeps other parameters and drops the fragment', () => {
		expect(
			buildUrlWithParams( 'https://x.fi/s/?a=1#top', [ [ 'b', '2' ] ] )
		).toBe( 'https://x.fi/s/?a=1&b=2' );
	} );

	test( 'overwrites an existing parameter', () => {
		expect(
			buildUrlWithParams( 'https://x.fi/s/?b=1', [ [ 'b', '2' ] ] )
		).toBe( 'https://x.fi/s/?b=2' );
	} );
} );

describe( 'toQueryPairs', () => {
	test( 'maps fields in key order, the method through its Finnish names', () => {
		expect(
			toQueryPairs(
				{ method: 'annuity', n: 5 },
				{ n: 'n', method: 'm' },
				{ annuity: 'a' }
			)
		).toEqual( [
			[ 'n', '5' ],
			[ 'm', 'a' ],
		] );
	} );

	test( 'writes missing values and unknown methods as empty', () => {
		expect(
			toQueryPairs(
				{ method: 'zz', n: undefined },
				{ n: 'n', method: 'm' },
				{ annuity: 'a' }
			)
		).toEqual( [
			[ 'n', '' ],
			[ 'm', '' ],
		] );
	} );
} );
