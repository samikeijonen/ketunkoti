<?php
/**
 * The Salkku (portfolio) abilities.
 *
 * @package Ketunkoti\AI
 */

namespace Ketunkoti\AI;

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the portfolio abilities: read the portfolio, add an apartment,
 * change an apartment. They are MCP-only (never a chat or REST ability) and
 * limited to administrators, because the portfolio is private.
 *
 * Validation of values lives in Ketun koti Features
 * (`Ketunkoti\validate_portfolio_fields()`); this class only shapes input
 * and output, checks locks and logs writes.
 */
final class Portfolio_Abilities {

	/**
	 * Post meta that holds the write log: one list, one row per write.
	 */
	public const LOG_META = '_ketunkoti_ai_portfolio_log';

	/**
	 * Whether the features plugin can read snapshots.
	 *
	 * A hand-copied rollout may run an older features plugin without them.
	 *
	 * @return bool True when `Ketunkoti\get_portfolio_snapshots` exists.
	 */
	public static function has_history_support(): bool {
		return function_exists( 'Ketunkoti\get_portfolio_snapshots' );
	}

	/**
	 * Registers every ability. Runs on `wp_abilities_api_init`.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( ! function_exists( 'Ketunkoti\get_portfolio_fields' ) ) {
			return;
		}

		Registrar::register(
			'ketunkoti/get-portfolio',
			[
				'label'               => __( 'Get portfolio', 'ketunkoti-ai' ),
				'description'         => __( 'Returns the private apartment portfolio (Salkku): per owner the published and private apartments with every field (label and value) and the calculated results, the drafts, pending and scheduled apartments (each with a status) that are left out of the totals, and the totals per owner (groups), per apartment type (type_groups) and combined. Totals include cash_flow: rent minus charges per month, and operating_cash_flow: rent minus maintenance charges (hoitovastike), null when the charge split of an apartment is not entered. The portfolio_charges of each apartment is its total charges, derived from the hoitovastike and pääomavastike fields (not writable). Pass owner (name or slug) to get one owner only; combined is then that owner\'s totals. Read-only.', 'ketunkoti-ai' ),
				'input_schema'        => [
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => [
						'owner' => [
							'type'        => 'string',
							'description' => __( 'Owner name or slug. Default: every owner.', 'ketunkoti-ai' ),
						],
					],
				],
				'execute_callback'    => [ self::class, 'get_portfolio' ],
				'permission_callback' => [ self::class, 'can_manage' ],
				'annotations'         => [
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				],
			],
			'mcp_tool'
		);

		Registrar::register(
			'ketunkoti/create-portfolio-apartment',
			[
				'label'               => __( 'Create portfolio apartment', 'ketunkoti-ai' ),
				'description'         => __( 'Adds an apartment to the private portfolio (Salkku) with a title, one owner (created when new), an optional apartment type (an existing type such as Yksiö; an unknown type is refused, never created), an optional status (publish by default; a draft is saved but stays out of the totals) and optional fields. Numbers may use Finnish formatting (150 000, 1 285,50). One invalid value refuses the whole call and nothing is created. Before calling, show the user the title, owner, type and each field as "label: value", and call only after the user agrees. Every write is logged on the apartment. Returns the apartment as saved.', 'ketunkoti-ai' ),
				'input_schema'        => self::create_schema(),
				'execute_callback'    => [ self::class, 'create_apartment' ],
				'permission_callback' => [ self::class, 'can_manage' ],
				'annotations'         => [
					'readonly'    => false,
					'destructive' => false,
					'idempotent'  => false,
				],
			],
			'mcp_tool'
		);

		Registrar::register(
			'ketunkoti/update-portfolio-apartment',
			[
				'label'               => __( 'Update portfolio apartment', 'ketunkoti-ai' ),
				'description'         => __( 'Changes the title, the owner, the apartment type or portfolio fields of an apartment in the private portfolio (Salkku) and saves at once. Before calling, read the portfolio with ketunkoti/get-portfolio and show the user each change as "label: before → after", and call only after the user agrees. null or an empty string clears a field. The owner must already exist (name or slug); an unknown owner is refused, so a typo cannot create a new owner. The type must be an existing type (name or slug); an empty string clears it and an unknown type is refused. An apartment in the trash is refused. One invalid value refuses the whole call. Refused while another user has the apartment open in the editor. Every change is logged on the apartment with its before and after values. Returns the values as saved.', 'ketunkoti-ai' ),
				'input_schema'        => self::update_schema(),
				'execute_callback'    => [ self::class, 'update_apartment' ],
				'permission_callback' => [ self::class, 'can_manage' ],
				'annotations'         => [
					'readonly'    => false,
					'destructive' => true,
					'idempotent'  => true,
				],
			],
			'mcp_tool'
		);

		// An older hand-copied features plugin has no snapshots to read.
		if ( self::has_history_support() ) {
			Registrar::register(
				'ketunkoti/get-portfolio-history',
				[
					'label'               => __( 'Get portfolio history', 'ketunkoti-ai' ),
					'description'         => __( 'Returns the monthly frozen snapshots of the private apartment portfolio (Salkku), oldest month first: month, taken_at, trigger, combined totals, the totals per owner (groups) and, from December 2026 on, per apartment type (type_groups, left out with owner). Figures are as they were when the snapshot was saved. Totals carry cash_flow (rent minus charges) and operating_cash_flow (rent minus maintenance charges), the latter null for months saved before the charge split (December 2026). Pass from and/or to (YYYY-MM) to limit the months, owner (name or slug, also a name an owner had earlier) to get that owner only; combined is then that owner\'s totals, zero when the owner had no apartments that month. Pass include_apartments to add the apartments of each month (large). Read-only.', 'ketunkoti-ai' ),
					'input_schema'        => [
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => [
							'from'               => [
								'type'        => 'string',
								'pattern'     => '^\\d{4}-(0[1-9]|1[0-2])$',
								'description' => __( 'First month to include, YYYY-MM. Default: from the first snapshot.', 'ketunkoti-ai' ),
							],
							'to'                 => [
								'type'        => 'string',
								'pattern'     => '^\\d{4}-(0[1-9]|1[0-2])$',
								'description' => __( 'Last month to include, YYYY-MM. Default: up to the latest snapshot.', 'ketunkoti-ai' ),
							],
							'owner'              => [
								'type'        => 'string',
								'description' => __( 'Owner name or slug, also a name used in an earlier snapshot. Default: every owner.', 'ketunkoti-ai' ),
							],
							'include_apartments' => [
								'type'        => 'boolean',
								'description' => __( 'Add the apartments of each month. Default: false.', 'ketunkoti-ai' ),
							],
						],
					],
					'execute_callback'    => [ self::class, 'get_portfolio_history' ],
					'permission_callback' => [ self::class, 'can_manage' ],
					'annotations'         => [
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					],
				],
				'mcp_tool'
			);
		}
	}

	/**
	 * Whether the current user may use the portfolio abilities.
	 *
	 * @return bool
	 */
	public static function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Executes ketunkoti/get-portfolio.
	 *
	 * @param array $input Ability input: optional `owner`.
	 * @return array|\WP_Error The overview with labelled fields, or an error for an unknown owner.
	 */
	public static function get_portfolio( array $input = [] ) {
		$overview = \Ketunkoti\get_portfolio_overview();
		$owner    = isset( $input['owner'] ) ? trim( (string) $input['owner'] ) : '';

		if ( '' !== $owner ) {
			$name = self::resolve_owner_name( $owner );
			if ( null === $name ) {
				return new \WP_Error(
					'ketunkoti_ai_unknown_owner',
					/* translators: %s: owner name given by the client. */
					sprintf( __( 'There is no portfolio owner "%s". Call ketunkoti/get-portfolio without owner to see the owners.', 'ketunkoti-ai' ), $owner )
				);
			}

			$groups = array_values(
				array_filter(
					$overview['groups'],
					static fn( array $group ): bool => $group['name'] === $name
				)
			);

			$overview = [
				'combined'    => $groups ? $groups[0]['totals'] : \Ketunkoti\calculate_portfolio_totals( [] ),
				'groups'      => $groups,
				// The type split of this owner's apartments only.
				'type_groups' => \Ketunkoti\get_portfolio_type_groups( $groups ? $groups[0]['apartments'] : [] ),
			];
		}

		$labels = \Ketunkoti\get_portfolio_fields();

		// Derived from the charge split, not a field: labelled so a client can read it.
		$labels['portfolio_charges'] = [ 'label' => __( 'Vastikkeet yhteensä (€/kk)', 'ketunkoti-ai' ) ];

		foreach ( $overview['groups'] as &$group ) {
			foreach ( $group['apartments'] as &$apartment ) {
				$apartment['fields'] = self::label_fields( $apartment['fields'], $labels );
			}
			unset( $apartment );

			// Drafts are read in full too, so a client can read before it updates one.
			foreach ( $group['drafts'] as &$draft ) {
				$draft_fields     = \Ketunkoti\get_portfolio_field_values( (int) $draft['id'] );
				$draft['results'] = \Ketunkoti\calculate_portfolio_apartment( $draft_fields );
				$draft['fields']  = self::label_fields( $draft_fields, $labels );
			}
			unset( $draft );
		}
		unset( $group );

		return $overview;
	}

	/**
	 * Executes ketunkoti/get-portfolio-history.
	 *
	 * @param array $input Ability input: optional `from`, `to`, `owner`, `include_apartments`.
	 * @return array|\WP_Error The months oldest first, or an error for a bad range or unknown owner.
	 */
	public static function get_portfolio_history( array $input = [] ) {
		$from = isset( $input['from'] ) ? trim( (string) $input['from'] ) : '';
		$to   = isset( $input['to'] ) ? trim( (string) $input['to'] ) : '';

		foreach ( [ $from, $to ] as $month ) {
			if ( '' !== $month && ! preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $month ) ) {
				return new \WP_Error(
					'ketunkoti_ai_invalid_range',
					__( 'from and to must be months in the format YYYY-MM.', 'ketunkoti-ai' )
				);
			}
		}

		if ( '' !== $from && '' !== $to && $from > $to ) {
			return new \WP_Error(
				'ketunkoti_ai_invalid_range',
				__( 'from must not be after to.', 'ketunkoti-ai' )
			);
		}

		$owner_input = isset( $input['owner'] ) ? trim( (string) $input['owner'] ) : '';
		$owner       = null;

		if ( '' !== $owner_input ) {
			$owner = self::resolve_history_owner( $owner_input );
			if ( null === $owner ) {
				return new \WP_Error(
					'ketunkoti_ai_unknown_owner',
					/* translators: %s: owner name given by the client. */
					sprintf( __( 'There is no portfolio owner "%s" in the history or among the current owners. Call ketunkoti/get-portfolio-history without owner to see the owners.', 'ketunkoti-ai' ), $owner_input )
				);
			}
		}

		$include_apartments = ! empty( $input['include_apartments'] );
		$months             = [];

		foreach ( \Ketunkoti\get_portfolio_snapshots( '' !== $from ? $from : null, '' !== $to ? $to : null ) as $snapshot ) {
			$groups   = (array) ( $snapshot['groups'] ?? [] );
			$combined = $snapshot['combined'];

			if ( null !== $owner ) {
				$groups   = array_values(
					array_filter(
						$groups,
						static fn( $group ): bool => is_array( $group ) && ( $group['name'] ?? null ) === $owner
					)
				);
				$combined = $groups ? $groups[0]['totals'] : \Ketunkoti\calculate_portfolio_totals( [] );
			}

			$row = [
				'month'    => $snapshot['month'],
				'taken_at' => $snapshot['taken_at'] ?? '',
				'trigger'  => $snapshot['trigger'] ?? '',
				'combined' => self::with_cash_flow( $combined ),
				'groups'   => self::groups_with_cash_flow( $groups ),
			];

			// Type groups cover the whole portfolio, so they are left out of one owner's history.
			if ( null === $owner && isset( $snapshot['type_groups'] ) && is_array( $snapshot['type_groups'] ) ) {
				$row['type_groups'] = self::groups_with_cash_flow( $snapshot['type_groups'] );
			}

			if ( $include_apartments ) {
				$apartments = (array) ( $snapshot['apartments'] ?? [] );
				if ( null !== $owner ) {
					$apartments = array_values(
						array_filter(
							$apartments,
							static fn( $apartment ): bool => is_array( $apartment ) && ( $apartment['owner'] ?? null ) === $owner
						)
					);
				}
				$row['apartments'] = $apartments;
			}

			$months[] = $row;
		}

		return $months;
	}

	/**
	 * Executes ketunkoti/create-portfolio-apartment.
	 *
	 * Validates everything before the post is inserted, so a refusal leaves
	 * nothing behind.
	 *
	 * @param array $input Ability input: `title`, `owner`, optional `type`, `status` and `fields`.
	 * @return array|\WP_Error The apartment as saved, or an error.
	 */
	public static function create_apartment( array $input ) {
		$title  = sanitize_text_field( (string) $input['title'] );
		$owner  = sanitize_text_field( (string) $input['owner'] );
		$type   = sanitize_text_field( (string) ( $input['type'] ?? '' ) );
		$status = $input['status'] ?? 'publish';

		if ( '' === $title ) {
			return new \WP_Error( 'ketunkoti_ai_missing_title', __( 'The apartment needs a title.', 'ketunkoti-ai' ) );
		}

		if ( '' === $owner ) {
			return new \WP_Error( 'ketunkoti_portfolio_invalid_owner', __( 'The apartment needs an owner.', 'ketunkoti-ai' ) );
		}

		if ( ! in_array( $status, [ 'publish', 'draft' ], true ) ) {
			return new \WP_Error( 'ketunkoti_ai_invalid_status', __( 'Status must be publish or draft.', 'ketunkoti-ai' ) );
		}

		// Checked before the insert, so a refused type leaves nothing behind.
		if ( '' !== $type && ! self::type_term_exists( $type ) ) {
			return self::unknown_type_error( $type );
		}

		$values = \Ketunkoti\validate_portfolio_fields( (array) ( $input['fields'] ?? [] ) );
		if ( is_wp_error( $values ) ) {
			return $values;
		}

		$post_id = wp_insert_post(
			[
				'post_type'   => \Ketunkoti\PORTFOLIO_POST_TYPE,
				'post_status' => $status,
				'post_title'  => $title,
				'post_author' => get_current_user_id(),
			],
			true
		);
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		$term_id = \Ketunkoti\set_portfolio_owner( $post_id, $owner );
		if ( is_wp_error( $term_id ) ) {
			wp_delete_post( $post_id, true );
			return $term_id;
		}

		if ( '' !== $type ) {
			$type_id = \Ketunkoti\set_portfolio_type( $post_id, $type );
			if ( is_wp_error( $type_id ) ) {
				wp_delete_post( $post_id, true );
				return $type_id;
			}
		}

		\Ketunkoti\write_portfolio_fields( $post_id, $values );

		self::log_write(
			$post_id,
			[],
			array_merge(
				[
					'post_title' => $title,
					'owner'      => self::owner_name( $post_id ),
					'type'       => self::type_name( $post_id ),
				],
				$values
			)
		);

		return self::result( $post_id, array_keys( $values ) );
	}

	/**
	 * Executes ketunkoti/update-portfolio-apartment.
	 *
	 * @param array $input Ability input: `id` and optional `title`, `owner`, `type`, `fields`.
	 * @return array|\WP_Error The apartment as saved, or an error.
	 */
	public static function update_apartment( array $input ) {
		$post_id = (int) $input['id'];

		if ( \Ketunkoti\PORTFOLIO_POST_TYPE !== get_post_type( $post_id ) ) {
			return new \WP_Error(
				'ketunkoti_ai_not_portfolio',
				/* translators: %d: post ID. */
				sprintf( __( 'Post %d is not a portfolio apartment.', 'ketunkoti-ai' ), $post_id )
			);
		}

		if ( 'trash' === get_post_status( $post_id ) ) {
			return new \WP_Error(
				'ketunkoti_ai_trashed',
				/* translators: %d: post ID. */
				sprintf( __( 'Apartment %d is in the trash. Nothing was changed. Ask the user to restore it in wp-admin first.', 'ketunkoti-ai' ), $post_id )
			);
		}

		$title = isset( $input['title'] ) ? sanitize_text_field( (string) $input['title'] ) : null;
		$owner = isset( $input['owner'] ) ? sanitize_text_field( (string) $input['owner'] ) : null;
		$type  = isset( $input['type'] ) ? sanitize_text_field( (string) $input['type'] ) : null;

		if ( null === $title && null === $owner && null === $type && empty( $input['fields'] ) ) {
			return new \WP_Error( 'ketunkoti_ai_nothing_to_update', __( 'Give a title, an owner, a type or fields to change.', 'ketunkoti-ai' ) );
		}

		if ( '' === $title ) {
			return new \WP_Error( 'ketunkoti_ai_missing_title', __( 'The apartment needs a title.', 'ketunkoti-ai' ) );
		}

		if ( '' === $owner ) {
			return new \WP_Error( 'ketunkoti_portfolio_invalid_owner', __( 'The apartment needs an owner.', 'ketunkoti-ai' ) );
		}

		// Update never creates an owner: a typo would silently start a new one.
		if ( null !== $owner && ! self::owner_term_exists( $owner ) ) {
			return new \WP_Error(
				'ketunkoti_ai_unknown_owner',
				/* translators: %s: owner name given by the client. */
				sprintf( __( 'There is no portfolio owner "%s". Nothing was changed. Call ketunkoti/get-portfolio to see the owners.', 'ketunkoti-ai' ), $owner )
			);
		}

		// Types are never created here: an unknown one refuses the whole call.
		if ( null !== $type && '' !== $type && ! self::type_term_exists( $type ) ) {
			return self::unknown_type_error( $type );
		}

		$values = \Ketunkoti\validate_portfolio_fields( (array) ( $input['fields'] ?? [] ) );
		if ( is_wp_error( $values ) ) {
			return $values;
		}

		$locked = self::lock_error( $post_id );
		if ( $locked ) {
			return $locked;
		}

		$stored = \Ketunkoti\get_portfolio_field_values( $post_id );
		$before = array_intersect_key( $stored, $values );
		$after  = $values;

		// The owner goes first: it is the step most likely to fail, and nothing is written before it succeeds.
		if ( null !== $owner ) {
			$before['owner'] = self::owner_name( $post_id );
			$term_id         = \Ketunkoti\set_portfolio_owner( $post_id, $owner );
			if ( is_wp_error( $term_id ) ) {
				return $term_id;
			}
			$after['owner'] = self::owner_name( $post_id );
		}

		if ( null !== $type ) {
			$before['type'] = self::type_name( $post_id );
			$type_id        = \Ketunkoti\set_portfolio_type( $post_id, $type );
			if ( is_wp_error( $type_id ) ) {
				// The owner may already be saved: log it so the write is never invisible.
				self::log_write( $post_id, array_diff_key( $before, [ 'type' => 1 ] ), $after );
				return $type_id;
			}
			$after['type'] = self::type_name( $post_id );
		}

		if ( null !== $title ) {
			$before['post_title'] = (string) get_post_field( 'post_title', $post_id );
			$updated              = wp_update_post(
				[
					'ID'         => $post_id,
					'post_title' => $title,
				],
				true
			);
			if ( is_wp_error( $updated ) ) {
				// The owner may already be saved: log it so the write is never invisible.
				self::log_write( $post_id, array_diff_key( $before, [ 'post_title' => 1 ] ), array_diff_key( $after, [ 'post_title' => 1 ] ) );
				return $updated;
			}
			$after['post_title'] = $title;
		}

		\Ketunkoti\write_portfolio_fields( $post_id, $values );
		self::log_write( $post_id, $before, $after );

		return self::result( $post_id, array_keys( $values ) );
	}

	/**
	 * Builds the result of a write: the apartment's identity and the saved values of the written fields.
	 *
	 * @param int      $post_id Portfolio post ID.
	 * @param string[] $keys    Field keys that were written.
	 * @return array
	 */
	private static function result( int $post_id, array $keys ): array {
		return [
			'id'     => $post_id,
			'title'  => (string) get_post_field( 'post_title', $post_id ),
			'status' => get_post_status( $post_id ),
			'owner'  => self::owner_name( $post_id ),
			'type'   => self::type_name( $post_id ),
			'fields' => array_intersect_key( \Ketunkoti\get_portfolio_field_values( $post_id ), array_flip( $keys ) ),
		];
	}

	/**
	 * Appends one row to the apartment's write log.
	 *
	 * @param int   $post_id Portfolio post ID.
	 * @param array $before  Values before the write.
	 * @param array $after   Values after the write.
	 * @return void
	 */
	private static function log_write( int $post_id, array $before, array $after ): void {
		$log = get_post_meta( $post_id, self::LOG_META, true );
		$log = is_array( $log ) ? $log : [];

		$log[] = [
			'user'   => get_current_user_id(),
			'time'   => gmdate( 'c' ),
			'before' => $before,
			'after'  => $after,
		];

		update_post_meta( $post_id, self::LOG_META, wp_slash( $log ) );
	}

	/**
	 * Name of the apartment's owner, or an empty string.
	 *
	 * @param int $post_id Portfolio post ID.
	 * @return string
	 */
	private static function owner_name( int $post_id ): string {
		$terms = get_the_terms( $post_id, \Ketunkoti\PORTFOLIO_OWNER_TAXONOMY );

		return ( is_array( $terms ) && $terms ) ? $terms[0]->name : '';
	}

	/**
	 * Adds the monthly cash flows to stored totals that were saved before they existed.
	 *
	 * The cash flow is derived from the stored rent and charges, null when
	 * either is missing. The cash flow before the capital charge cannot be
	 * derived, so it is null for totals stored before the charge split. An
	 * older features plugin without the helpers leaves the totals as stored.
	 *
	 * @param mixed $totals Stored totals.
	 * @return mixed The totals with `cash_flow` and `operating_cash_flow`, or the input when it is not an array.
	 */
	private static function with_cash_flow( $totals ) {
		if ( ! is_array( $totals ) || ! function_exists( 'Ketunkoti\get_portfolio_cash_flow' ) ) {
			return $totals;
		}

		$totals['cash_flow'] = \Ketunkoti\get_portfolio_cash_flow( $totals );

		if ( function_exists( 'Ketunkoti\get_portfolio_operating_cash_flow' ) ) {
			$totals['operating_cash_flow'] = \Ketunkoti\get_portfolio_operating_cash_flow( $totals );
		}

		return $totals;
	}

	/**
	 * Adds the cash flow to the totals of each stored group.
	 *
	 * @param array $groups Stored groups (name and totals).
	 * @return array The groups, malformed ones as stored.
	 */
	private static function groups_with_cash_flow( array $groups ): array {
		foreach ( $groups as &$group ) {
			if ( is_array( $group ) && isset( $group['totals'] ) ) {
				$group['totals'] = self::with_cash_flow( $group['totals'] );
			}
		}
		unset( $group );

		return $groups;
	}

	/**
	 * Name of the apartment's type, or an empty string.
	 *
	 * @param int $post_id Portfolio post ID.
	 * @return string
	 */
	private static function type_name( int $post_id ): string {
		$terms = get_the_terms( $post_id, \Ketunkoti\PORTFOLIO_TYPE_TAXONOMY );

		return ( is_array( $terms ) && $terms ) ? $terms[0]->name : '';
	}

	/**
	 * Whether a type term exists with this name or slug.
	 *
	 * @param string $type Type name or slug.
	 * @return bool
	 */
	private static function type_term_exists( string $type ): bool {
		if ( get_term_by( 'name', $type, \Ketunkoti\PORTFOLIO_TYPE_TAXONOMY ) ) {
			return true;
		}

		return (bool) get_term_by( 'slug', sanitize_title( $type ), \Ketunkoti\PORTFOLIO_TYPE_TAXONOMY );
	}

	/**
	 * The refusal for a type that does not exist.
	 *
	 * @param string $type Type name or slug given by the client.
	 * @return \WP_Error
	 */
	private static function unknown_type_error( string $type ): \WP_Error {
		return new \WP_Error(
			'ketunkoti_portfolio_unknown_type',
			/* translators: %s: apartment type given by the client. */
			sprintf( __( 'There is no apartment type "%s". Nothing was changed. Types are added by the user in wp-admin under Salkku → Asuntotyypit.', 'ketunkoti-ai' ), $type )
		);
	}

	/**
	 * Whether an owner term exists with this name or slug.
	 *
	 * @param string $owner Owner name or slug.
	 * @return bool
	 */
	private static function owner_term_exists( string $owner ): bool {
		if ( get_term_by( 'name', $owner, \Ketunkoti\PORTFOLIO_OWNER_TAXONOMY ) ) {
			return true;
		}

		return (bool) get_term_by( 'slug', sanitize_title( $owner ), \Ketunkoti\PORTFOLIO_OWNER_TAXONOMY );
	}

	/**
	 * Resolves an owner given by name or slug to the group name used in the overview.
	 *
	 * @param string $owner Owner name or slug.
	 * @return string|null Group name, or null when there is no such owner.
	 */
	private static function resolve_owner_name( string $owner ): ?string {
		if ( \Ketunkoti\PORTFOLIO_NO_OWNER === $owner ) {
			return $owner;
		}

		$term = get_term_by( 'name', $owner, \Ketunkoti\PORTFOLIO_OWNER_TAXONOMY );
		if ( ! $term ) {
			$term = get_term_by( 'slug', sanitize_title( $owner ), \Ketunkoti\PORTFOLIO_OWNER_TAXONOMY );
		}

		return $term ? $term->name : null;
	}

	/**
	 * Resolves an owner for the history: a name stored in any snapshot
	 * (exact, case-sensitive), else a current owner name or slug.
	 *
	 * @param string $owner Owner name or slug.
	 * @return string|null The name to match in the snapshots, or null when unknown.
	 */
	private static function resolve_history_owner( string $owner ): ?string {
		foreach ( \Ketunkoti\get_portfolio_snapshots() as $snapshot ) {
			foreach ( (array) ( $snapshot['groups'] ?? [] ) as $group ) {
				if ( is_array( $group ) && ( $group['name'] ?? null ) === $owner ) {
					return $owner;
				}
			}
		}

		return self::resolve_owner_name( $owner );
	}

	/**
	 * Turns field values into key => label and value rows.
	 *
	 * @param array $values Field key => value.
	 * @param array $fields Field definitions from `get_portfolio_fields()`.
	 * @return array
	 */
	private static function label_fields( array $values, array $fields ): array {
		$labelled = [];

		foreach ( $values as $key => $value ) {
			$labelled[ $key ] = [
				'label' => $fields[ $key ]['label'] ?? $key,
				'value' => $value,
			];
		}

		return $labelled;
	}

	/**
	 * Builds an error when another user has the apartment open in the editor.
	 *
	 * Uses the editor's own edit lock; the current user's own lock does not count.
	 *
	 * @param int $post_id Post ID.
	 * @return \WP_Error|null The error, or null when the post is free.
	 */
	private static function lock_error( int $post_id ): ?\WP_Error {
		if ( ! function_exists( 'wp_check_post_lock' ) ) {
			require_once ABSPATH . 'wp-admin/includes/post.php';
		}

		$user_id = wp_check_post_lock( $post_id );
		if ( ! $user_id ) {
			return null;
		}

		$user = get_userdata( $user_id );

		return new \WP_Error(
			'ketunkoti_ai_locked',
			sprintf(
				/* translators: %s: display name of the user who is editing the apartment. */
				__( '%s is editing this apartment right now. Nothing was changed. Ask the user to try again after it is closed in the editor.', 'ketunkoti-ai' ),
				$user ? $user->display_name : __( 'Another user', 'ketunkoti-ai' )
			)
		);
	}

	/**
	 * Schema of the `fields` object, built from the registered portfolio fields.
	 *
	 * Numbers also accept strings so Finnish formatting passes; the real
	 * validation stays in `validate_portfolio_fields()`.
	 *
	 * @return array
	 */
	private static function fields_schema(): array {
		$properties = [];

		foreach ( \Ketunkoti\get_portfolio_fields() as $key => $field ) {
			$type = match ( $field['type'] ) {
				'number'  => [ 'number', 'string', 'null' ],
				'integer' => [ 'integer', 'string', 'null' ],
				default   => [ 'string', 'null' ],
			};

			$properties[ $key ] = [
				'type'        => $type,
				'description' => $field['label'],
			];
		}

		return [
			'type'                 => 'object',
			'description'          => __( 'portfolio_* field => value. Numbers may use a decimal comma and spaces. Dates are YYYY-MM-DD. null or "" clears a field.', 'ketunkoti-ai' ),
			'additionalProperties' => false,
			'properties'           => $properties,
		];
	}

	/**
	 * Input schema of the create ability.
	 *
	 * @return array
	 */
	private static function create_schema(): array {
		return [
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => [ 'title', 'owner' ],
			'properties'           => [
				'title'  => [
					'type'      => 'string',
					'minLength' => 1,
				],
				'owner'  => [
					'type'        => 'string',
					'minLength'   => 1,
					'description' => __( 'Owner name or slug. A new name creates the owner.', 'ketunkoti-ai' ),
				],
				'type'   => [
					'type'        => 'string',
					'description' => __( 'Name or slug of an existing apartment type, e.g. Yksiö. An unknown type is refused. Default: no type.', 'ketunkoti-ai' ),
				],
				'status' => [
					'type'        => 'string',
					'enum'        => [ 'publish', 'draft' ],
					'description' => __( 'publish (default) or draft. A draft stays out of the totals.', 'ketunkoti-ai' ),
				],
				'fields' => self::fields_schema(),
			],
		];
	}

	/**
	 * Input schema of the update ability.
	 *
	 * @return array
	 */
	private static function update_schema(): array {
		return [
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => [ 'id' ],
			'properties'           => [
				'id'     => [
					'type'    => 'integer',
					'minimum' => 1,
				],
				'title'  => [ 'type' => 'string' ],
				'owner'  => [
					'type'        => 'string',
					'description' => __( 'Name or slug of an existing owner. An unknown owner is refused.', 'ketunkoti-ai' ),
				],
				'type'   => [
					'type'        => 'string',
					'description' => __( 'Name or slug of an existing apartment type. An empty string clears the type; an unknown type is refused.', 'ketunkoti-ai' ),
				],
				'fields' => self::fields_schema(),
			],
		];
	}
}
