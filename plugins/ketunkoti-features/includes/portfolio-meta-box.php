<?php
/**
 * Salkku edit screen: the "Asunnon tiedot" meta box.
 *
 * One classic meta box holds every field, grouped under small headings, the
 * owner as radio buttons and a read-only line with the calculated values.
 * Saving is gated by a nonce and `manage_options`.
 *
 * @package Ketunkoti\Features
 */

namespace Ketunkoti;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the "Asunnon tiedot" meta box.
 *
 * @return void
 */
function add_portfolio_meta_box(): void {
	add_meta_box(
		'ketunkoti-portfolio-details',
		__( 'Asunnon tiedot', 'ketunkoti-features' ),
		__NAMESPACE__ . '\render_portfolio_meta_box',
		PORTFOLIO_POST_TYPE,
		'normal',
		'high'
	);
}
add_action( 'add_meta_boxes_' . PORTFOLIO_POST_TYPE, __NAMESPACE__ . '\add_portfolio_meta_box' );

/**
 * Formats a stored number for an input in Finnish notation.
 *
 * A decimal comma, no thousands separator and no trailing zeros: 46.5 becomes
 * "46,5" and 189000.0 becomes "189000".
 *
 * @param float|int|string|null $value Stored value.
 * @return string Input value, empty when nothing is stored.
 */
function format_portfolio_input_number( $value ): string {
	if ( null === $value ) {
		return '';
	}

	$number = (float) $value;

	if ( floor( $number ) === $number ) {
		return (string) (int) $number;
	}

	return rtrim( rtrim( number_format( $number, 2, ',', '' ), '0' ), ',' );
}

/**
 * Returns the transient key that keeps the posted input of a refused save.
 *
 * @return string Transient key for the current user.
 */
function get_portfolio_input_transient_key(): string {
	return 'ketunkoti_portfolio_input_' . get_current_user_id();
}

/**
 * Returns and removes the posted input kept after a refused save.
 *
 * @return array<string, string> Raw posted values keyed by input name, empty when none.
 */
function pull_portfolio_refused_input(): array {
	$key   = get_portfolio_input_transient_key();
	$input = get_transient( $key );

	if ( false === $input ) {
		return [];
	}

	delete_transient( $key );

	return is_array( $input ) ? $input : [];
}

/**
 * Prints the input control of one field.
 *
 * @param string                $meta_key Meta key, also the input name and ID.
 * @param array<string, string> $field    Field definition.
 * @param float|int|string|null $value    Stored value, or the raw posted string when `$raw` is true.
 * @param bool                  $raw      Whether `$value` is a raw posted string to show as it was typed.
 * @param string                $described_by ID of a note that describes the input, or empty.
 * @return void
 */
function render_portfolio_field( string $meta_key, array $field, $value, bool $raw = false, string $described_by = '' ): void {
	if ( 'portfolio_home_id' === $meta_key ) {
		$homes   = get_posts(
			[
				'post_type'      => PORTFOLIO_HOME_POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			]
		);
		$offered = wp_list_pluck( $homes, 'ID' );
		$saved   = get_post( (int) $value );
		?>
		<select name="<?php echo esc_attr( $meta_key ); ?>" id="<?php echo esc_attr( $meta_key ); ?>">
			<option value="0"><?php esc_html_e( 'Ei ilmoitusta', 'ketunkoti-features' ); ?></option>
			<?php foreach ( $homes as $home ) : ?>
				<option value="<?php echo esc_attr( (string) $home->ID ); ?>" <?php selected( (int) $value, $home->ID ); ?>>
					<?php echo esc_html( get_the_title( $home ) ); ?>
				</option>
			<?php endforeach; ?>
			<?php if ( (int) $value > 0 && ! in_array( (int) $value, $offered, true ) && $saved ) : ?>
				<option value="<?php echo esc_attr( (string) $saved->ID ); ?>" selected>
					<?php echo esc_html( get_the_title( $saved ) . ' ' . __( '(roskakorissa)', 'ketunkoti-features' ) ); ?>
				</option>
			<?php endif; ?>
		</select>
		<?php
		return;
	}

	if ( 'date' === $field['type'] ) {
		$type = 'date';
		$mode = '';
	} elseif ( 'number' === $field['type'] ) {
		$type = 'text';
		$mode = ' inputmode="decimal"';
	} else {
		$type = 'text';
		$mode = 'integer' === $field['type'] ? ' inputmode="numeric"' : '';
	}

	if ( $raw ) {
		$display = (string) $value;
	} else {
		$display = 'number' === $field['type'] ? format_portfolio_input_number( $value ) : (string) ( $value ?? '' );
	}
	?>
	<input type="<?php echo esc_attr( $type ); ?>"<?php echo $mode; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed literal. ?><?php echo '' !== $described_by ? ' aria-describedby="' . esc_attr( $described_by ) . '"' : ''; ?> name="<?php echo esc_attr( $meta_key ); ?>" id="<?php echo esc_attr( $meta_key ); ?>" value="<?php echo esc_attr( $display ); ?>" class="regular-text">
	<?php
}

/**
 * Renders the "Asunnon tiedot" meta box.
 *
 * @param \WP_Post $post Portfolio post being edited.
 * @return void
 */
function render_portfolio_meta_box( \WP_Post $post ): void {
	$values = get_portfolio_field_values( $post->ID );
	$posted = pull_portfolio_refused_input();
	$groups = [];

	// A total saved before the split, still counted until hoitovastike or pääomavastike is entered.
	$legacy_note = is_portfolio_charge_split_known( $values ) ? '' : 'portfolio_maintenance_charge-legacy';

	// Collect by group in first-seen order, so each heading appears once.
	foreach ( get_portfolio_fields() as $meta_key => $field ) {
		$groups[ $field['group'] ][ $meta_key ] = $field;
	}

	wp_nonce_field( 'ketunkoti_portfolio_save', 'ketunkoti_portfolio_nonce' );

	foreach ( $groups as $group => $fields ) {
		?>
		<h3><?php echo esc_html( $group ); ?></h3>
		<table class="form-table" role="presentation">
			<?php foreach ( $fields as $meta_key => $field ) : ?>
				<tr>
					<th scope="row"><label for="<?php echo esc_attr( $meta_key ); ?>"><?php echo esc_html( $field['label'] ); ?></label></th>
					<td>
						<?php
						$described_by = 'portfolio_maintenance_charge' === $meta_key ? $legacy_note : '';

						if ( isset( $posted[ $meta_key ] ) ) {
							render_portfolio_field( $meta_key, $field, $posted[ $meta_key ], true, $described_by );
						} else {
							render_portfolio_field( $meta_key, $field, $values[ $meta_key ], false, $described_by );
						}

						if ( '' !== $described_by ) {
							printf(
								'<p class="description" id="%1$s">%2$s</p>',
								esc_attr( $described_by ),
								esc_html(
									sprintf(
										/* translators: %s: total monthly charges saved before the split, e.g. 1 235 €. */
										__( 'Vanha vastikkeet yhteensä: %s. Jaa se hoito- ja pääomavastikkeeseen. Siihen asti kassavirta lasketaan tällä summalla.', 'ketunkoti-features' ),
										format_portfolio_euros( (float) $values['portfolio_charges'] )
									)
								)
							);
						}
						?>
					</td>
				</tr>
			<?php endforeach; ?>
		</table>
		<?php

		if ( array_key_first( $groups ) === $group ) {
			render_portfolio_owner_fieldset( $post->ID, $posted );
			render_portfolio_type_fieldset( $post->ID, $posted );
		}
	}

	$results = calculate_portfolio_apartment( $values );
	?>
	<p class="ketunkoti-portfolio-results">
		<strong><?php esc_html_e( 'Nettoarvo', 'ketunkoti-features' ); ?>:</strong>
		<?php echo esc_html( format_portfolio_euros( $results['net_value'] ) ); ?>
		&middot;
		<strong><?php esc_html_e( 'Vakuusarvo', 'ketunkoti-features' ); ?>:</strong>
		<?php echo esc_html( format_portfolio_euros( $results['collateral_value'] ) ); ?>
		&middot;
		<strong><?php esc_html_e( 'Vapaata vakuutta', 'ketunkoti-features' ); ?>:</strong>
		<?php echo esc_html( format_portfolio_euros( $results['free_collateral'] ) ); ?>
	</p>
	<?php
}

/**
 * Prints the owner radio buttons and the "new owner" input.
 *
 * Existing owner terms are radio buttons, so an apartment can only have one.
 * A typed new owner wins over the radio selection on save.
 *
 * @param int                   $post_id Portfolio post ID.
 * @param array<string, string> $posted  Raw input kept after a refused save, to pre-fill the owner inputs.
 * @return void
 */
function render_portfolio_owner_fieldset( int $post_id, array $posted = [] ): void {
	$terms   = get_terms(
		[
			'taxonomy'   => PORTFOLIO_OWNER_TAXONOMY,
			'hide_empty' => false,
		]
	);
	$current = wp_get_object_terms( $post_id, PORTFOLIO_OWNER_TAXONOMY, [ 'fields' => 'ids' ] );
	$current = is_array( $current ) ? array_map( 'intval', $current ) : [];
	$terms   = is_array( $terms ) ? $terms : [];

	// After a refused save the posted owner choice wins over the stored one.
	$posted_slug = $posted['portfolio_owner'] ?? null;
	$new_owner   = $posted['portfolio_owner_new'] ?? '';
	?>
	<fieldset class="ketunkoti-portfolio-owner">
		<legend><strong><?php esc_html_e( 'Omistaja', 'ketunkoti-features' ); ?></strong></legend>
		<?php foreach ( $terms as $term ) : ?>
			<p>
				<label>
					<input type="radio" name="portfolio_owner" value="<?php echo esc_attr( $term->slug ); ?>" <?php checked( null !== $posted_slug ? $posted_slug === $term->slug : in_array( (int) $term->term_id, $current, true ) ); ?>>
					<?php echo esc_html( $term->name ); ?>
				</label>
			</p>
		<?php endforeach; ?>
		<p>
			<label for="portfolio_owner_new"><?php esc_html_e( 'Uusi omistaja', 'ketunkoti-features' ); ?></label>
			<input type="text" name="portfolio_owner_new" id="portfolio_owner_new" value="<?php echo esc_attr( $new_owner ); ?>" class="regular-text">
		</p>
	</fieldset>
	<?php
}

/**
 * Prints the apartment type radio buttons.
 *
 * One radio per existing type plus "Ei tyyppiä", which clears the type. There
 * is no free text input: types are created under Salkku → Asuntotyypit.
 *
 * @param int                   $post_id Portfolio post ID.
 * @param array<string, string> $posted  Raw input kept after a refused save, to pre-fill the choice.
 * @return void
 */
function render_portfolio_type_fieldset( int $post_id, array $posted = [] ): void {
	$terms   = get_terms(
		[
			'taxonomy'   => PORTFOLIO_TYPE_TAXONOMY,
			'hide_empty' => false,
			'orderby'    => 'term_id',
		]
	);
	$current = wp_get_object_terms( $post_id, PORTFOLIO_TYPE_TAXONOMY, [ 'fields' => 'ids' ] );
	$current = is_array( $current ) ? array_map( 'intval', $current ) : [];
	$terms   = is_array( $terms ) ? $terms : [];

	// After a refused save the posted choice wins over the stored one.
	$posted_slug = $posted['portfolio_type'] ?? null;
	?>
	<fieldset class="ketunkoti-portfolio-type">
		<legend><strong><?php esc_html_e( 'Asuntotyyppi', 'ketunkoti-features' ); ?></strong></legend>
		<?php foreach ( $terms as $term ) : ?>
			<p>
				<label>
					<input type="radio" name="portfolio_type" value="<?php echo esc_attr( $term->slug ); ?>" <?php checked( null !== $posted_slug ? $posted_slug === $term->slug : in_array( (int) $term->term_id, $current, true ) ); ?>>
					<?php echo esc_html( $term->name ); ?>
				</label>
			</p>
		<?php endforeach; ?>
		<p>
			<label>
				<input type="radio" name="portfolio_type" value="" <?php checked( null !== $posted_slug ? '' === $posted_slug : empty( $current ) ); ?>>
				<?php echo esc_html( PORTFOLIO_NO_TYPE ); ?>
			</label>
		</p>
	</fieldset>
	<?php
}

/**
 * Saves the meta box fields, the owner and the type.
 *
 * Returns early on autosaves, revisions, a missing or invalid nonce and users
 * without `manage_options`. All posted fields are validated first: on an error
 * nothing is written and the message is kept for one notice on the next load.
 *
 * @param int $post_id Portfolio post ID.
 * @return void
 */
function save_portfolio_meta_box( int $post_id ): void {
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
		return;
	}

	$nonce = isset( $_POST['ketunkoti_portfolio_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ketunkoti_portfolio_nonce'] ) ) : '';

	if ( ! wp_verify_nonce( $nonce, 'ketunkoti_portfolio_save' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$raw = [];

	foreach ( array_keys( get_portfolio_fields() ) as $meta_key ) {
		if ( isset( $_POST[ $meta_key ] ) ) {
			$raw[ $meta_key ] = wp_unslash( $_POST[ $meta_key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by validate_portfolio_fields().
		}
	}

	$values = validate_portfolio_fields( $raw );
	$owner  = '';

	foreach ( [ 'portfolio_owner_new', 'portfolio_owner' ] as $owner_key ) {
		if ( ! isset( $_POST[ $owner_key ] ) ) {
			continue;
		}

		// A tampered non-scalar owner refuses the whole save.
		if ( ! is_string( $_POST[ $owner_key ] ) ) {
			$values = new \WP_Error( 'ketunkoti_portfolio_invalid_owner', __( 'Omistajan arvo ei kelpaa.', 'ketunkoti-features' ) );
			break;
		}

		if ( '' === $owner ) {
			$owner = sanitize_text_field( wp_unslash( $_POST[ $owner_key ] ) );
		}
	}

	$type = null;

	if ( isset( $_POST['portfolio_type'] ) ) {
		if ( is_string( $_POST['portfolio_type'] ) ) {
			$type = sanitize_text_field( wp_unslash( $_POST['portfolio_type'] ) );
		} else {
			// A tampered non-scalar type refuses the whole save, like the owner.
			$values = new \WP_Error( 'ketunkoti_portfolio_invalid_type', __( 'Asuntotyypin arvo ei kelpaa.', 'ketunkoti-features' ) );
		}
	}

	if ( is_wp_error( $values ) ) {
		set_transient( 'ketunkoti_portfolio_error_' . get_current_user_id(), $values->get_error_message(), 5 * MINUTE_IN_SECONDS );

		// Keep what was typed, so the next edit screen load can pre-fill it.
		$input = [];

		foreach ( array_merge( array_keys( get_portfolio_fields() ), [ 'portfolio_owner', 'portfolio_owner_new', 'portfolio_type' ] ) as $input_key ) {
			if ( isset( $_POST[ $input_key ] ) && is_string( $_POST[ $input_key ] ) ) {
				$input[ $input_key ] = wp_unslash( $_POST[ $input_key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Shown only through esc_attr().
			}
		}

		set_transient( get_portfolio_input_transient_key(), $input, 5 * MINUTE_IN_SECONDS );
		return;
	}

	write_portfolio_fields( $post_id, $values );

	if ( '' !== $owner ) {
		$owner_result = set_portfolio_owner( $post_id, $owner );

		if ( is_wp_error( $owner_result ) ) {
			set_transient( 'ketunkoti_portfolio_error_' . get_current_user_id(), $owner_result->get_error_message(), 5 * MINUTE_IN_SECONDS );
		}
	}

	if ( null !== $type ) {
		$type_result = set_portfolio_type( $post_id, $type );

		if ( is_wp_error( $type_result ) ) {
			set_transient( 'ketunkoti_portfolio_error_' . get_current_user_id(), $type_result->get_error_message(), 5 * MINUTE_IN_SECONDS );
		}
	}
}
add_action( 'save_post_' . PORTFOLIO_POST_TYPE, __NAMESPACE__ . '\save_portfolio_meta_box' );

/**
 * Shows the stored save error once on the portfolio edit screen.
 *
 * @return void
 */
function show_portfolio_save_error(): void {
	$screen = get_current_screen();

	if ( ! $screen || PORTFOLIO_POST_TYPE !== $screen->post_type || ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$key     = 'ketunkoti_portfolio_error_' . get_current_user_id();
	$message = get_transient( $key );

	if ( ! is_string( $message ) || '' === $message ) {
		return;
	}

	delete_transient( $key );
	?>
	<div class="notice notice-error">
		<p>
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: validation error message. */
					__( 'Asunnon tietoja ei tallennettu: %s', 'ketunkoti-features' ),
					$message
				)
			);
			?>
		</p>
	</div>
	<?php
}
add_action( 'admin_notices', __NAMESPACE__ . '\show_portfolio_save_error' );
