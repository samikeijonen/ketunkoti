/**
 * Shareable URL helpers shared by the calculator blocks.
 *
 * Each calculator writes its fields into the address bar under short Finnish
 * names, so a copied URL reopens the same calculation. The PHP side reads them
 * back with get_fields_from_query() in `includes/query-fields.php`.
 */

/**
 * Turns a calculator's fields into URL parameters.
 *
 * Every field is written, an emptied one as an empty value, so the link
 * reproduces exactly what the visitor sees. The `method` field is written with
 * its Finnish URL name; an unknown method is written as an empty value.
 *
 * @param {Object}                 fields       Typed values.
 * @param {Object<string, string>} queryKeys    Field name => URL parameter, in the order written.
 * @param {Object<string, string>} methodValues Method value => Finnish URL value.
 * @return {Array<[string, string]>} Parameter name and value pairs.
 */
export const toQueryPairs = ( fields, queryKeys, methodValues ) =>
	Object.entries( queryKeys ).map( ( [ field, param ] ) => [
		param,
		'method' === field
			? methodValues[ fields.method ] ?? ''
			: String( fields[ field ] ?? '' ),
	] );

/**
 * Builds a link from the page's address with the given parameters set.
 *
 * Keeps the page's other parameters, so two calculators on one page do not
 * erase each other's values, and drops the fragment.
 *
 * @param {string}                  href   The page's current address.
 * @param {Array<[string, string]>} params Parameter name and value pairs.
 * @return {string} The link.
 */
export const buildUrlWithParams = ( href, params ) => {
	const url = new URL( href );

	params.forEach( ( [ key, value ] ) => url.searchParams.set( key, value ) );
	url.hash = '';

	return url.toString();
};
