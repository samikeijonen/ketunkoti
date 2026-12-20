/**
 * Number helpers shared by the calculator blocks.
 *
 * The JS twin of `includes/numbers.php`: parsing what Finnish visitors type,
 * and formatting results the same way as the PHP copy renders the first paint.
 */

import { formatPercentage } from '../../../ketunkoti-features/src/investment';

/**
 * Shown in place of a result that cannot be calculated, as the listing does.
 */
export const DASH = '—';

/**
 * Parses a number the way Finnish visitors type it.
 *
 * Spaces (including non-breaking ones) are thousands separators and a comma is
 * the decimal point: "6 500" is 6500 and "3,85" is 3.85.
 *
 * @param {string} value Typed value.
 * @return {number|undefined} The number, or undefined when empty or not a number.
 */
export const parseDecimal = ( value ) => {
	const normalised = String( value ?? '' )
		.replace( /[\s\u00a0\u202f]/g, '' )
		.replace( ',', '.' );

	if ( '' === normalised ) {
		return undefined;
	}

	const number = Number( normalised );

	return Number.isFinite( number ) ? number : undefined;
};

/**
 * Drops a value that is not a finite number, so Infinity never reaches the screen.
 *
 * A vanishingly small rate can round the annuity's denominator to zero.
 *
 * @param {number|undefined} value Calculated value.
 * @return {number|undefined} The value, or undefined when not finite.
 */
export const finiteOrUndefined = ( value ) =>
	Number.isFinite( value ) ? value : undefined;

/**
 * Formats a percentage with a real minus sign for negative values.
 *
 * @param {number|undefined}                             value        Percentage, or undefined.
 * @param {(value: number, decimals?: number) => string} formatNumber Locale number formatter.
 * @return {string} Formatted percentage, or a dash.
 */
export const formatPercentageOrDash = ( value, formatNumber ) =>
	undefined === value
		? DASH
		: formatPercentage( value, formatNumber ).replace( '-', '−' );

/**
 * Rounds half away from zero, as PHP's php_round_helper() does.
 *
 * @param {number} value Number to round.
 * @return {number} Rounded number.
 */
const roundHalfUp = ( value ) =>
	value >= 0 ? Math.floor( value + 0.5 ) : Math.ceil( value - 0.5 );

/**
 * Rounds a number exactly as PHP 8.3's number_format() and round() do.
 *
 * PHP pre-rounds the value to 15 significant digits with a float
 * multiplication, then rounds that to the requested decimals, so a float just
 * below a half (34848.22499999999) still rounds up where Intl.NumberFormat
 * rounds the exact binary value down. This mirrors _php_math_round() step by
 * step, so the server's first paint and the live update stay identical. Adding
 * 0 turns a negative zero into a plain one, so no "−0,00" appears.
 *
 * @param {number} value    Number to round.
 * @param {number} decimals Decimal places to keep, 0–22.
 * @return {number} Rounded number.
 */
export const roundLikePhp = ( value, decimals = 0 ) => {
	if ( ! Number.isFinite( value ) || 0 === value ) {
		return 0;
	}

	const precisionPlaces = 14 - Math.floor( Math.log10( Math.abs( value ) ) );
	let scaled;

	if ( precisionPlaces > decimals && precisionPlaces - 15 < decimals ) {
		const preRounded = roundHalfUp(
			precisionPlaces >= 0
				? value * 10 ** precisionPlaces
				: value / 10 ** -precisionPlaces
		);

		scaled = preRounded / 10 ** ( precisionPlaces - decimals );
	} else {
		scaled = value * 10 ** decimals;

		// Beyond float precision rounding changes nothing.
		if ( Math.abs( scaled ) >= 1e15 ) {
			return value;
		}
	}

	return roundHalfUp( scaled ) / 10 ** decimals + 0;
};

/**
 * Formats a sum in euros, or a dash when there is none.
 *
 * @param {number|undefined}                             value        Euros.
 * @param {(value: number, decimals?: number) => string} formatNumber Locale number formatter.
 * @param {number}                                       decimals     Decimal places to show.
 * @param {string}                                       suffix       Unit after the euro sign, for example "/kk".
 * @return {string} For example "27 000 €" or "22,69 €/m²/kk".
 */
export const formatEuros = (
	value,
	formatNumber,
	decimals = 0,
	suffix = ''
) =>
	undefined === finiteOrUndefined( value )
		? DASH
		: `${ formatNumber(
				roundLikePhp( value, decimals ),
				decimals
		  ) }\u00a0€${ suffix }`.replace( '-', '\u2212' );
