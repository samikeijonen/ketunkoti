<?php
/**
 * Server render of the loan calculator.
 *
 * Renders the reader's fields with example values (or the values of a shared
 * link's URL parameters), the monthly payment, the totals with the bank's
 * fees, the stress row and the repayment schedule by year. The Interactivity
 * API store in `view.js` recalculates everything as the reader types. Needs no
 * post data.
 *
 * @package Ketunkoti\Blocks
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Block content.
 * @var WP_Block $block      Block instance.
 */

namespace Ketunkoti\Blocks;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// A shared link carries the fields in the URL; read-only display, so no nonce.
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only, every value is validated.
$ketunkoti_fields  = get_loan_fields_from_query( wp_unslash( $_GET ) );
$ketunkoti_results = calculate_loan_results( $ketunkoti_fields );
$ketunkoti_prefix  = wp_unique_id( 'loan-calculator-' );

wp_interactivity_state(
	'ketunkoti/loan-calculator',
	[
		'messages'       => get_loan_messages(),
		// Every year starts collapsed; the browser's getter takes over.
		'isYearExpanded' => false,
		'yearId'         => static function (): string {
			$context = wp_interactivity_get_context();

			return $context['idPrefix'] . '-year-' . $context['year']['year'];
		},
	]
);

/*
 * The reader's fields in visual groups: group title => [ field => settings ].
 * Settings: label, number field min, max and step, and the range slider's
 * min, max and step when the field has one. `method` is a set of radio
 * buttons, so every choice stays visible.
 */
$ketunkoti_groups = [
	__( 'Laina', 'ketunkoti-blocks' )        => [
		'loanAmount' => [ __( 'Lainan määrä (€)', 'ketunkoti-blocks' ), '0', '', 'any', null ],
		'years'      => [ __( 'Laina-aika (vuotta)', 'ketunkoti-blocks' ), '1', (string) LOAN_MAX_YEARS, '1', [ '1', (string) LOAN_MAX_YEARS, '1' ] ],
		'rate'       => [ __( 'Korko (%)', 'ketunkoti-blocks' ), '0', '', '0.01', [ '0', '10', '0.05' ] ],
		'method'     => null,
	],
	__( 'Pankin kulut', 'ketunkoti-blocks' ) => [
		'setupFee'   => [ __( 'Toimitusmaksu (€)', 'ketunkoti-blocks' ), '0', '', 'any', null ],
		'monthlyFee' => [ __( 'Kuukausimaksut (€/kk)', 'ketunkoti-blocks' ), '0', '', 'any', null ],
	],
];

$ketunkoti_methods = [
	'annuity'  => __( 'Annuiteetti', 'ketunkoti-blocks' ),
	'fixed'    => __( 'Kiinteä tasaerä', 'ketunkoti-blocks' ),
	'straight' => __( 'Tasalyhennys', 'ketunkoti-blocks' ),
];

// The headline: result key => label. The payment label follows the method.
$ketunkoti_headline = [
	'monthlyPayment' => null,
	'lastPayment'    => __( 'Viimeinen erä', 'ketunkoti-blocks' ),
	'monthlyTotal'   => __( 'Kuukaudessa yhteensä kuluineen', 'ketunkoti-blocks' ),
	'totalPaid'      => __( 'Maksat yhteensä', 'ketunkoti-blocks' ),
];

$ketunkoti_details = [
	'totalInterest' => __( 'Korot yhteensä', 'ketunkoti-blocks' ),
	'totalFees'     => __( 'Kulut yhteensä', 'ketunkoti-blocks' ),
	'apr'           => __( 'Todellinen vuosikorko', 'ketunkoti-blocks' ),
	'paymentCount'  => __( 'Maksuerien lukumäärä', 'ketunkoti-blocks' ),
];

// Schedule columns, the same for year and month rows.
$ketunkoti_columns = [
	__( 'Vuosi / kk', 'ketunkoti-blocks' ),
	__( 'Maksettu', 'ketunkoti-blocks' ),
	__( 'Lyhennykset', 'ketunkoti-blocks' ),
	__( 'Korot', 'ketunkoti-blocks' ),
	__( 'Lainaa jäljellä', 'ketunkoti-blocks' ),
];

$ketunkoti_caption_id = $ketunkoti_prefix . '-caption';
?>
<div
	<?php echo get_block_wrapper_attributes( [ 'class' => 'loan-calculator' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>
	data-wp-interactive="ketunkoti/loan-calculator"
	<?php
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core.
	echo wp_interactivity_data_wp_context(
		[
			'fields'        => $ketunkoti_fields,
			'results'       => $ketunkoti_results,
			'copyStatus'    => '',
			'expandedYears' => [],
			'idPrefix'      => $ketunkoti_prefix,
		]
	);
	?>
>
	<div class="loan-calculator__grid">
		<form class="loan-calculator__form" data-wp-on--submit="actions.preventSubmit">
			<?php foreach ( $ketunkoti_groups as $ketunkoti_group_title => $ketunkoti_inputs ) : ?>
				<div class="loan-calculator__group">
					<p class="loan-calculator__group-title"><?php echo esc_html( $ketunkoti_group_title ); ?></p>
					<?php foreach ( $ketunkoti_inputs as $ketunkoti_key => $ketunkoti_input ) : ?>
						<?php
						$ketunkoti_input_id = $ketunkoti_prefix . '-' . $ketunkoti_key;
						$ketunkoti_label_id = $ketunkoti_input_id . '-label';
						?>
						<div class="loan-calculator__field">
							<?php if ( 'method' === $ketunkoti_key ) : ?>
								<fieldset class="loan-calculator__choices">
									<legend class="loan-calculator__label"><?php esc_html_e( 'Lyhennystapa', 'ketunkoti-blocks' ); ?></legend>
									<?php foreach ( $ketunkoti_methods as $ketunkoti_value => $ketunkoti_label ) : ?>
										<label class="loan-calculator__choice">
											<input type="radio" name="method" value="<?php echo esc_attr( $ketunkoti_value ); ?>" <?php checked( $ketunkoti_fields['method'], $ketunkoti_value ); ?> data-wp-on--change="actions.update" />
											<?php echo esc_html( $ketunkoti_label ); ?>
										</label>
									<?php endforeach; ?>
								</fieldset>
							<?php else : ?>
								<?php [ $ketunkoti_label, $ketunkoti_min, $ketunkoti_max, $ketunkoti_step, $ketunkoti_range ] = $ketunkoti_input; ?>
								<label class="loan-calculator__label" id="<?php echo esc_attr( $ketunkoti_label_id ); ?>" for="<?php echo esc_attr( $ketunkoti_input_id ); ?>">
									<?php echo esc_html( $ketunkoti_label ); ?>
								</label>
								<div class="loan-calculator__control<?php echo null === $ketunkoti_range ? '' : ' loan-calculator__control--range'; ?>">
									<?php if ( null !== $ketunkoti_range ) : ?>
										<?php // The slider and the number field edit the same value; both are named by the label. ?>
										<input
											class="loan-calculator__range"
											name="<?php echo esc_attr( $ketunkoti_key ); ?>"
											type="range"
											min="<?php echo esc_attr( $ketunkoti_range[0] ); ?>"
											max="<?php echo esc_attr( $ketunkoti_range[1] ); ?>"
											step="<?php echo esc_attr( $ketunkoti_range[2] ); ?>"
											aria-labelledby="<?php echo esc_attr( $ketunkoti_label_id ); ?>"
											value="<?php echo esc_attr( $ketunkoti_fields[ $ketunkoti_key ] ); ?>"
											data-wp-bind--value="context.fields.<?php echo esc_attr( $ketunkoti_key ); ?>"
											data-wp-on--input="actions.update"
										/>
									<?php endif; ?>
									<input
										class="loan-calculator__input"
										id="<?php echo esc_attr( $ketunkoti_input_id ); ?>"
										name="<?php echo esc_attr( $ketunkoti_key ); ?>"
										type="number"
										min="<?php echo esc_attr( $ketunkoti_min ); ?>"
										step="<?php echo esc_attr( $ketunkoti_step ); ?>"
										<?php if ( '' !== $ketunkoti_max ) : ?>
											max="<?php echo esc_attr( $ketunkoti_max ); ?>"
										<?php endif; ?>
										inputmode="decimal"
										autocomplete="off"
										value="<?php echo esc_attr( $ketunkoti_fields[ $ketunkoti_key ] ); ?>"
										data-wp-bind--value="context.fields.<?php echo esc_attr( $ketunkoti_key ); ?>"
										data-wp-on--input="actions.update"
									/>
								</div>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endforeach; ?>
		</form>

		<div class="loan-calculator__summary">
			<div aria-live="polite">
				<dl class="loan-calculator__list loan-calculator__list--headline">
					<?php foreach ( $ketunkoti_headline as $ketunkoti_key => $ketunkoti_label ) : ?>
						<?php if ( 'monthlyPayment' === $ketunkoti_key ) : ?>
							<div class="loan-calculator__row">
								<dt data-wp-text="context.results.paymentLabel"><?php echo esc_html( $ketunkoti_results['paymentLabel'] ); ?></dt>
								<dd data-wp-text="context.results.monthlyPayment"><?php echo esc_html( $ketunkoti_results['monthlyPayment'] ); ?></dd>
							</div>
						<?php elseif ( 'lastPayment' === $ketunkoti_key ) : ?>
							<div
								class="loan-calculator__row"
								data-wp-bind--hidden="!context.results.lastPayment"
								<?php echo '' === $ketunkoti_results['lastPayment'] ? 'hidden' : ''; ?>
							>
								<dt><?php echo esc_html( $ketunkoti_label ); ?></dt>
								<dd data-wp-text="context.results.lastPayment"><?php echo esc_html( $ketunkoti_results['lastPayment'] ); ?></dd>
							</div>
						<?php else : ?>
							<div class="loan-calculator__row">
								<dt><?php echo esc_html( $ketunkoti_label ); ?></dt>
								<dd data-wp-text="context.results.<?php echo esc_attr( $ketunkoti_key ); ?>"><?php echo esc_html( $ketunkoti_results[ $ketunkoti_key ] ); ?></dd>
							</div>
						<?php endif; ?>
					<?php endforeach; ?>
				</dl>

				<dl class="loan-calculator__list loan-calculator__list--details">
					<?php foreach ( $ketunkoti_details as $ketunkoti_key => $ketunkoti_label ) : ?>
						<div class="loan-calculator__row">
							<dt><?php echo esc_html( $ketunkoti_label ); ?></dt>
							<dd data-wp-text="context.results.<?php echo esc_attr( $ketunkoti_key ); ?>"><?php echo esc_html( $ketunkoti_results[ $ketunkoti_key ] ); ?></dd>
						</div>
					<?php endforeach; ?>
					<div
						class="loan-calculator__row loan-calculator__row--stress"
						data-wp-bind--hidden="!context.results.stress"
						<?php echo '' === $ketunkoti_results['stress'] ? 'hidden' : ''; ?>
					>
						<dt data-wp-text="context.results.stressLabel"><?php echo esc_html( $ketunkoti_results['stressLabel'] ); ?></dt>
						<dd data-wp-text="context.results.stress"><?php echo esc_html( $ketunkoti_results['stress'] ); ?></dd>
					</div>
				</dl>

				<p
					class="loan-calculator__method-note"
					data-wp-text="context.results.methodNote"
					data-wp-bind--hidden="!context.results.methodNote"
					<?php echo '' === $ketunkoti_results['methodNote'] ? 'hidden' : ''; ?>
				><?php echo esc_html( $ketunkoti_results['methodNote'] ); ?></p>

				<p
					class="loan-calculator__notice"
					data-wp-text="context.results.notice"
					data-wp-bind--hidden="!context.results.notice"
					<?php echo '' === $ketunkoti_results['notice'] ? 'hidden' : ''; ?>
				><?php echo esc_html( $ketunkoti_results['notice'] ); ?></p>
			</div>

			<p class="loan-calculator__note">
				<?php esc_html_e( 'Luvut ovat suuntaa antava arvio. Laskuri olettaa koron pysyvän samana koko laina-ajan. Lopulliset luvut näet pankin lainatarjouksesta.', 'ketunkoti-blocks' ); ?>
			</p>

			<div class="loan-calculator__share">
				<button type="button" class="wp-element-button loan-calculator__copy" data-wp-on--click="actions.copyLink">
					<?php esc_html_e( 'Kopioi laskurin linkki', 'ketunkoti-blocks' ); ?>
				</button>
				<p class="loan-calculator__copy-status" role="status" data-wp-text="context.copyStatus"></p>
			</div>
		</div>
	</div>

	<?php // A focusable region, so keyboard users can scroll a wide table on a phone. ?>
	<div class="loan-calculator__schedule-wrap" role="region" tabindex="0" aria-labelledby="<?php echo esc_attr( $ketunkoti_caption_id ); ?>">
		<table class="loan-calculator__schedule">
			<caption id="<?php echo esc_attr( $ketunkoti_caption_id ); ?>"><?php esc_html_e( 'Maksusuunnitelma', 'ketunkoti-blocks' ); ?></caption>
			<thead>
				<tr>
					<?php foreach ( $ketunkoti_columns as $ketunkoti_column ) : ?>
						<th scope="col"><?php echo esc_html( $ketunkoti_column ); ?></th>
					<?php endforeach; ?>
				</tr>
			</thead>
			<template data-wp-each--year="context.results.schedule" data-wp-each-key="context.year.year">
				<tbody class="loan-calculator__year" data-wp-bind--id="state.yearId">
					<tr class="loan-calculator__year-row">
						<th scope="row">
							<button
								type="button"
								class="loan-calculator__toggle"
								data-wp-on--click="actions.toggleYear"
								data-wp-bind--aria-expanded="state.isYearExpanded"
								data-wp-bind--aria-controls="state.yearId"
							>
								<?php esc_html_e( 'Vuosi', 'ketunkoti-blocks' ); ?> <span data-wp-text="context.year.year"></span>
							</button>
						</th>
						<td data-wp-text="context.year.paid"></td>
						<td data-wp-text="context.year.repayment"></td>
						<td data-wp-text="context.year.interest"></td>
						<td data-wp-text="context.year.balance"></td>
					</tr>
					<template data-wp-each--month="context.year.months" data-wp-each-key="context.month.month">
						<tr class="loan-calculator__month-row" data-wp-bind--hidden="!state.isYearExpanded">
							<th scope="row"><?php esc_html_e( 'kk', 'ketunkoti-blocks' ); ?> <span data-wp-text="context.month.month"></span></th>
							<td data-wp-text="context.month.payment"></td>
							<td data-wp-text="context.month.repayment"></td>
							<td data-wp-text="context.month.interest"></td>
							<td data-wp-text="context.month.balance"></td>
						</tr>
					</template>
				</tbody>
			</template>
		</table>
	</div>
</div>
