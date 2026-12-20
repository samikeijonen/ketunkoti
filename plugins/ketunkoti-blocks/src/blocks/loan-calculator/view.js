/**
 * Front-end behaviour of the loan calculator.
 *
 * The server renders the first paint (`render.php`); this store recalculates
 * the results whenever the reader types, moves a slider or picks a
 * lyhennystapa, with the same calculator layer, and opens and closes the
 * schedule's years.
 */

import { getContext, store, withSyncEvent } from '@wordpress/interactivity';

import { debounce } from '../../shared/debounce';
import { calculateLoanResults } from './calculator';
import { buildShareUrl } from './url';

/**
 * Formats a number the Finnish way, as number_format_i18n() does on the server.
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

/**
 * Writes the fields into the address bar, so the URL can be copied and shared.
 *
 * Replaces the current history entry instead of adding one per keystroke, and
 * keeps any other parameters the page has.
 *
 * @param {Object} fields Typed values.
 */
const updateUrl = ( fields ) => {
	try {
		window.history.replaceState(
			window.history.state,
			'',
			buildShareUrl( window.location.href, fields )
		);
	} catch {
		// A browser that rate-limits replaceState may throw; the copy button
		// still builds the link from the fields.
	}
};

/**
 * Writes the fields into the address bar once the reader pauses.
 *
 * A slider fires an input event per step, up to 200 in one drag, and Safari
 * throws after 100 replaceState() calls in 30 seconds.
 */
const updateUrlSoon = debounce( updateUrl, 250 );

const { state } = store( 'ketunkoti/loan-calculator', {
	state: {
		/**
		 * Whether the schedule year in context is open.
		 *
		 * @return {boolean} True when the year's months are shown.
		 */
		get isYearExpanded() {
			const context = getContext();

			return context.expandedYears.includes( context.year.year );
		},

		/**
		 * Id of the schedule year in context, for the toggle's aria-controls.
		 *
		 * @return {string} Element id, unique per block.
		 */
		get yearId() {
			const context = getContext();

			return `${ context.idPrefix }-year-${ context.year.year }`;
		},
	},
	actions: {
		/**
		 * Keeps Enter in a field from submitting the form and reloading the page.
		 *
		 * Wrapped in withSyncEvent() because preventDefault() needs synchronous
		 * access to the event.
		 *
		 * @param {SubmitEvent} event Submit event.
		 */
		preventSubmit: withSyncEvent( ( event ) => {
			event.preventDefault();
		} ),

		/**
		 * Copies the shareable link of the current calculation.
		 *
		 * A generator, as the Interactivity API wants for async actions.
		 */
		*copyLink() {
			const context = getContext();
			const link = buildShareUrl( window.location.href, context.fields );

			updateUrl( context.fields );

			try {
				yield window.navigator.clipboard.writeText( link );
				context.copyStatus = state.messages.linkCopied;
			} catch {
				context.copyStatus = state.messages.linkCopyFailed;
			}
		},

		/**
		 * Opens or closes the months of the schedule year in context.
		 */
		toggleYear() {
			const context = getContext();
			const { year } = context.year;

			context.expandedYears = context.expandedYears.includes( year )
				? context.expandedYears.filter( ( open ) => open !== year )
				: [ ...context.expandedYears, year ];
		},

		/**
		 * Stores the typed or selected value, recalculates the results and
		 * updates the shareable URL.
		 *
		 * A slider and its number field share the field name, so updating the
		 * field keeps both in step.
		 *
		 * @param {Event} event Input event from one of the fields.
		 */
		update( event ) {
			const context = getContext();
			const { name, value } = event.target;

			context.fields[ name ] = value;
			context.copyStatus = '';
			context.results = calculateLoanResults(
				context.fields,
				formatNumber,
				state.messages
			);
			updateUrlSoon( context.fields );
		},
	},
} );
