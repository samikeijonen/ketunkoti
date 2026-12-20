/**
 * Shareable URL parameters for the loan calculator.
 *
 * The JS twin of get_loan_fields_from_query() in `includes/loan-calculator.php`.
 * The names differ from the investment calculator's (`korko`, `aika`, `tapa`),
 * so the two blocks can share a page without reading each other's link.
 */

import { buildUrlWithParams, toQueryPairs } from '../../shared/share-url';

/**
 * Field name => URL parameter, in the order the parameters are written.
 */
export const QUERY_KEYS = {
	loanAmount: 'laina',
	years: 'vuodet',
	rate: 'lainakorko',
	method: 'lyhennys',
	setupFee: 'toimitus',
	monthlyFee: 'kkmaksu',
};

/**
 * Lyhennystapa value => its Finnish URL value.
 */
export const METHOD_QUERY_VALUES = {
	annuity: 'annuiteetti',
	fixed: 'tasaera',
	straight: 'tasalyhennys',
};

/**
 * Builds the shareable link for the current fields.
 *
 * @param {string} href   The page's current address.
 * @param {Object} fields Typed values, keys as in QUERY_KEYS.
 * @return {string} The link.
 */
export const buildShareUrl = ( href, fields ) =>
	buildUrlWithParams(
		href,
		toQueryPairs( fields, QUERY_KEYS, METHOD_QUERY_VALUES )
	);
