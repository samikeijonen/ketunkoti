<?php
/**
 * Calculations for Salkku, the private apartment portfolio in wp-admin.
 *
 * The calculators take plain field arrays (as stored in post meta) and call no
 * WordPress functions, so they can be tested on their own
 * (`tests/php/test-portfolio-calculator.php`).
 *
 * @package Ketunkoti\Features
 */

namespace Ketunkoti;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Collateral rate in percent used when an apartment has none of its own.
 *
 * @var float
 */
const PORTFOLIO_DEFAULT_COLLATERAL_RATE = 75.0;

/**
 * Calculates the debts, net value and collateral figures of one apartment.
 *
 * - debts: company loan + bank loan.
 * - net_value: estimated value - debts.
 * - collateral_value: estimated value * collateral rate, 75 % when the rate
 *   is empty or not above 0.
 * - free_collateral: collateral value - debts - used collateral, never below
 *   0 (the owner's decision: over-used collateral shows as 0, not negative).
 *
 * Missing numbers count as 0 and string values from meta are cast to float.
 *
 * @param array<string, mixed> $fields Apartment fields keyed by `portfolio_*` meta keys.
 * @return array{debts: float, net_value: float, collateral_value: float, free_collateral: float}
 */
function calculate_portfolio_apartment( array $fields ): array {
	$value           = (float) ( $fields['portfolio_estimated_value'] ?? 0 );
	$company_loan    = (float) ( $fields['portfolio_company_loan'] ?? 0 );
	$bank_loan       = (float) ( $fields['portfolio_bank_loan'] ?? 0 );
	$used_collateral = (float) ( $fields['portfolio_used_collateral'] ?? 0 );
	$rate            = (float) ( $fields['portfolio_collateral_rate'] ?? 0 );

	if ( $rate <= 0 ) {
		$rate = PORTFOLIO_DEFAULT_COLLATERAL_RATE;
	}

	$debts            = $company_loan + $bank_loan;
	$collateral_value = $value * $rate / 100;

	return [
		'debts'            => $debts,
		'net_value'        => $value - $debts,
		'collateral_value' => $collateral_value,
		'free_collateral'  => max( 0.0, $collateral_value - $debts - $used_collateral ),
	];
}

/**
 * Sums the figures of a list of apartments.
 *
 * Leverage is debts / value, or null when the total value is 0. Cash flow is
 * rent minus charges per month (Sami, 2026-12-19): all debt is company loan,
 * whose payments are inside the charges, so no loan payment is subtracted.
 *
 * Charges are split into hoitovastike (maintenance) and pääomavastike
 * (capital); the operating cash flow is rent minus maintenance charges. When
 * any apartment's split is unknown (only a legacy total), the maintenance and
 * capital totals and the operating cash flow are null, never a partial sum;
 * charges and cash flow stay complete.
 *
 * @param array<int, array<string, mixed>> $apartments List of apartment field arrays.
 * @return array{count: int, free_collateral: float, debts: float, net_worth: float, value: float, rent: float, charges: float, maintenance_charges: float|null, capital_charges: float|null, debt_free_price: float, cash_flow: float, operating_cash_flow: float|null, leverage: float|null}
 */
function calculate_portfolio_totals( array $apartments ): array {
	$totals = [
		'count'               => count( $apartments ),
		'free_collateral'     => 0.0,
		'debts'               => 0.0,
		'net_worth'           => 0.0,
		'value'               => 0.0,
		'rent'                => 0.0,
		'charges'             => 0.0,
		'maintenance_charges' => 0.0,
		'capital_charges'     => 0.0,
		'debt_free_price'     => 0.0,
		'cash_flow'           => 0.0,
		'operating_cash_flow' => 0.0,
		'leverage'            => null,
	];

	foreach ( $apartments as $fields ) {
		$apartment = calculate_portfolio_apartment( $fields );

		$totals['free_collateral'] += $apartment['free_collateral'];
		$totals['debts']           += $apartment['debts'];
		$totals['net_worth']       += $apartment['net_value'];
		$totals['value']           += (float) ( $fields['portfolio_estimated_value'] ?? 0 );
		$totals['rent']            += (float) ( $fields['portfolio_rent'] ?? 0 );
		$totals['charges']         += get_portfolio_apartment_charges( $fields ) ?? 0.0;
		$totals['debt_free_price'] += (float) ( $fields['portfolio_debt_free_price'] ?? 0 );

		if ( null === $totals['maintenance_charges'] || ! is_portfolio_charge_split_known( $fields ) ) {
			$totals['maintenance_charges'] = null;
			$totals['capital_charges']     = null;
			continue;
		}

		$totals['maintenance_charges'] += (float) ( $fields['portfolio_maintenance_charge'] ?? 0 );
		$totals['capital_charges']     += (float) ( $fields['portfolio_capital_charge'] ?? 0 );
	}

	$totals['cash_flow']           = $totals['rent'] - $totals['charges'];
	$totals['operating_cash_flow'] = null === $totals['maintenance_charges'] ? null : $totals['rent'] - $totals['maintenance_charges'];

	if ( $totals['value'] > 0 ) {
		$totals['leverage'] = $totals['debts'] / $totals['value'];
	}

	return $totals;
}

/**
 * Reads the monthly cash flow before the capital charge from stored totals.
 *
 * Never derived: totals stored before the charge split have no split to
 * derive it from, so a missing or non-numeric figure gives null.
 *
 * @param mixed $totals Stored totals array; anything else gives null.
 * @return float|null Rent minus maintenance charges per month, or null when unknown.
 */
function get_portfolio_operating_cash_flow( $totals ): ?float {
	if ( ! is_array( $totals ) || ! isset( $totals['operating_cash_flow'] ) || ! is_numeric( $totals['operating_cash_flow'] ) ) {
		return null;
	}

	return (float) $totals['operating_cash_flow'];
}

/**
 * Returns the total monthly charges of one apartment.
 *
 * Hoitovastike + pääomavastike when either is entered (the other counts as
 * 0), otherwise the legacy total saved before the split existed, otherwise
 * null.
 *
 * @param array<string, mixed> $fields Apartment fields keyed by `portfolio_*` meta keys.
 * @return float|null Charges in euros per month, or null when none is entered.
 */
function get_portfolio_apartment_charges( array $fields ): ?float {
	$maintenance = $fields['portfolio_maintenance_charge'] ?? null;
	$capital     = $fields['portfolio_capital_charge'] ?? null;

	if ( is_numeric( $maintenance ) || is_numeric( $capital ) ) {
		return ( is_numeric( $maintenance ) ? (float) $maintenance : 0.0 ) + ( is_numeric( $capital ) ? (float) $capital : 0.0 );
	}

	$legacy = $fields[ PORTFOLIO_LEGACY_CHARGES_KEY ] ?? null;

	return is_numeric( $legacy ) ? (float) $legacy : null;
}

/**
 * Tells whether an apartment's charges are known as hoitovastike and pääomavastike.
 *
 * Unknown only when neither part is entered but a legacy total above 0 is:
 * then the total is known, its split is not.
 *
 * @param array<string, mixed> $fields Apartment fields keyed by `portfolio_*` meta keys.
 * @return bool Whether the split is known.
 */
function is_portfolio_charge_split_known( array $fields ): bool {
	if ( is_numeric( $fields['portfolio_maintenance_charge'] ?? null ) || is_numeric( $fields['portfolio_capital_charge'] ?? null ) ) {
		return true;
	}

	$legacy = $fields[ PORTFOLIO_LEGACY_CHARGES_KEY ] ?? null;

	return ! is_numeric( $legacy ) || 0.0 === (float) $legacy;
}

/**
 * Reads the monthly cash flow from stored totals.
 *
 * Totals saved before cash flow existed (snapshot shape version 1) still hold
 * rent and charges, so the cash flow is derived from them. A missing or
 * non-numeric figure gives null, never 0, so nothing is shown that was not
 * stored.
 *
 * @param mixed $totals Stored totals array; anything else gives null.
 * @return float|null Cash flow in euros per month, or null when unknown.
 */
function get_portfolio_cash_flow( $totals ): ?float {
	if ( ! is_array( $totals ) ) {
		return null;
	}

	if ( isset( $totals['cash_flow'] ) && is_numeric( $totals['cash_flow'] ) ) {
		return (float) $totals['cash_flow'];
	}

	if ( isset( $totals['rent'], $totals['charges'] ) && is_numeric( $totals['rent'] ) && is_numeric( $totals['charges'] ) ) {
		return (float) $totals['rent'] - (float) $totals['charges'];
	}

	return null;
}

/**
 * Formats an amount as whole euros.
 *
 * Non-breaking spaces as the thousands separator and before the euro sign, and
 * a real minus sign (U+2212) for negatives: "1 234 567 €", "−25 €".
 *
 * @param float $amount Amount in euros.
 * @return string Formatted amount.
 */
function format_portfolio_euros( float $amount ): string {
	$rounded = round( $amount );
	$sign    = $rounded < 0 ? "\u{2212}" : '';

	return $sign . number_format( abs( $rounded ), 0, ',', "\u{00A0}" ) . "\u{00A0}€";
}

/**
 * Formats a ratio as a percentage with one decimal.
 *
 * @param float|null $ratio Ratio, 0.65 for 65 %, or null when unknown.
 * @return string Formatted percentage such as "65,3 %", or an en dash for null.
 */
function format_portfolio_percent( ?float $ratio ): string {
	if ( null === $ratio ) {
		return '–';
	}

	return number_format( $ratio * 100, 1, ',', '' ) . "\u{00A0}%";
}
