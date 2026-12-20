<?php
/**
 * Shareable URL parameters shared by the calculator blocks.
 *
 * The PHP twin of `src/shared/share-url.js`: a calculator's fields are written
 * into the address bar under short Finnish names, and the server reads them
 * back here when a shared link is opened, so the first paint shows the same
 * calculation.
 *
 * @package Ketunkoti\Blocks
 */

namespace Ketunkoti\Blocks;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns a calculator's fields from a shared link's URL parameters.
 *
 * Starts from the defaults and takes every parameter that is valid: a number
 * (comma or dot decimal) or an empty value for the number fields, one of the
 * Finnish method names for the `method` field. Anything else keeps the
 * default, so a mangled link still shows a working calculator. Parameters the
 * calculator does not own are ignored.
 *
 * @param array                 $query         URL parameters, unslashed, for example from $_GET.
 * @param array<string, string> $defaults      Field name => default value.
 * @param array<string, string> $query_keys    Field name => URL parameter.
 * @param array<string, string> $query_methods Finnish URL value => method value.
 * @return array<string, string> Field name => value, as $defaults.
 */
function get_fields_from_query( array $query, array $defaults, array $query_keys, array $query_methods ): array {
	$fields = $defaults;

	foreach ( $query_keys as $field => $param ) {
		if ( ! isset( $query[ $param ] ) || ! is_string( $query[ $param ] ) ) {
			continue;
		}

		$value = trim( $query[ $param ] );

		if ( 'method' === $field ) {
			$fields['method'] = $query_methods[ $value ] ?? $fields['method'];
			continue;
		}

		if ( '' === $value ) {
			$fields[ $field ] = '';
			continue;
		}

		$number = parse_decimal( $value );

		if ( null !== $number && is_finite( $number ) ) {
			$fields[ $field ] = format_field_number( $number );
		}
	}

	return $fields;
}
