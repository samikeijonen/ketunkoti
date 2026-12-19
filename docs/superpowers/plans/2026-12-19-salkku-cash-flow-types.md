# Salkku cash flow and apartment types Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add monthly cash flow (rent − charges) to every Salkku summary and a private apartment type, so wp-admin and the public Salkun yhteenveto block can show the portfolio per apartment type.

**Architecture:** Cash flow is one more total from `calculate_portfolio_totals()`, with a reader helper that also derives it from rent and charges in old snapshots. A private `portfolio-type` taxonomy mirrors `portfolio-owner`; `get_portfolio_overview()` adds `type_groups`, snapshots store them (shape version 2), the public allowlist passes them on, and the block picks owner or type groups with a `groupBy` attribute. The MCP abilities read and write the type.

**Tech Stack:** PHP 8.2 / WordPress 7.2 (plugins ketunkoti-features, ketunkoti-blocks, ketunkoti-ai), block apiVersion 3 with ServerSideRender, `wp eval-file` PASS/FAIL test scripts in wp-env.

**Spec:** `docs/superpowers/specs/2026-12-19-salkku-cash-flow-types-design.md`

## Global Constraints

- Cash flow = rent − charges of the counted apartments, per month. No bank loan payments. Rent excludes water: field label "Vuokra (€/kk)" (changed mid-build, see the ledger).
- Column label exactly **"Kassavirta / kk"**; amounts through `format_portfolio_euros()` (real minus U+2212).
- Taxonomy slug `portfolio-type`, labels "Asuntotyypit" / "Asuntotyyppi", not public, not in REST, `manage_options` for all four term caps, `show_admin_column` true, `meta_box_cb` false.
- No-type group label exactly **"Ei tyyppiä"**, always last. Type groups ordered by term ID, oldest first.
- Types are never created from the apartment form or the abilities: unknown type is refused.
- Public data never carries rent, charges, free collateral or any apartment data. `cash_flow` is the only new public figure.
- Block attribute `groupBy`: `"owner"` (default) or `"type"`; sidebar SelectControl label "Ryhmittely", options "Omistajittain" / "Asuntotyypeittäin".
- Repo is public: no real figures, addresses or apartment names in code, tests, docs or commits.
- PHP style: plain WPCS, tabs, short arrays (see `.phpcs.xml.dist`). Run `nvm use` before npm.
- Test commands run from the repo root: `npx wp-env run tests-cli wp eval-file wp-content/plugins/<plugin>/tests/php/<file>.php`.

## Review Focus

- A type term deleted after snapshots were taken: old snapshot type names still render, current overview puts its apartments in "Ei tyyppiä".
- An owner filter on `get-portfolio`: `type_groups` must be computed from that owner's apartments only, not the whole portfolio.
- A snapshot with `type_groups` that is not an array, or groups with non-string names: public summary skips them like owner groups.
- Cash flow for totals stored without `cash_flow` (version 1 snapshots): derived from rent − charges; missing either gives a dash, never 0.
- A tampered `portfolio_type` POST value (array) refuses the whole meta box save, like the owner.

---

### Task 1: Cash flow total

**Files:**
- Modify: `plugins/ketunkoti-features/includes/portfolio-calculator.php` (`calculate_portfolio_totals`, new helper)
- Test: `plugins/ketunkoti-features/tests/php/test-portfolio-calculator.php`

**Interfaces:**
- Produces: totals array key `cash_flow` (float); `Ketunkoti\get_portfolio_cash_flow( $totals ): ?float` — returns `cash_flow` when numeric, else `rent − charges` when both numeric, else null; non-array input gives null.

- [ ] **Step 1: Write the failing checks** in test-portfolio-calculator.php:
  - two apartments rent 700/900, charges 500/1 400 → `cash_flow` === -300.0
  - empty list → `cash_flow` === 0.0
  - `get_portfolio_cash_flow(['cash_flow' => -12.5])` === -12.5
  - `get_portfolio_cash_flow(['rent' => 1000, 'charges' => 1200])` === -200.0 (version 1 totals)
  - `get_portfolio_cash_flow(['rent' => 1000])` === null; `get_portfolio_cash_flow('x')` === null
- [ ] **Step 2: Run** `npx wp-env run tests-cli wp eval-file wp-content/plugins/ketunkoti-features/tests/php/test-portfolio-calculator.php` — Expected: FAIL (undefined key / function).
- [ ] **Step 3: Implement** `cash_flow` = `rent − charges` after the loop, and `get_portfolio_cash_flow()` with a docblock.
- [ ] **Step 4: Run** the same command — Expected: all PASS.
- [ ] **Step 5: Commit** — `git commit -m "Add monthly cash flow to the portfolio totals"`

### Task 2: Apartment type taxonomy and meta box

**Files:**
- Modify: `plugins/ketunkoti-features/includes/portfolio.php` (constants, `register_taxonomy`, new `set_portfolio_type`)
- Modify: `plugins/ketunkoti-features/includes/portfolio-meta-box.php` (fieldset + save)
- Test: `plugins/ketunkoti-features/tests/php/test-portfolio.php` (teardown also deletes `portfolio-type` terms)

**Interfaces:**
- Produces: `const PORTFOLIO_TYPE_TAXONOMY = 'portfolio-type'`, `const PORTFOLIO_NO_TYPE = 'Ei tyyppiä'`; `set_portfolio_type( int $post_id, string $type ): int|\WP_Error` — `''` clears and returns 0; name or slug of an existing term sets it and returns the term ID; unknown returns `WP_Error( 'ketunkoti_portfolio_unknown_type' )` and changes nothing; never creates a term. `render_portfolio_type_fieldset( int $post_id, array $posted = [] ): void`. POST key `portfolio_type` (term slug, `''` = Ei tyyppiä).

- [ ] **Step 1: Write the failing checks** (new section "Checks: type"):
  - taxonomy registered, `public` false, `show_in_rest` false, `cap->assign_terms` === 'manage_options'
  - `set_portfolio_type` by name and by slug sets the term; `''` clears (no terms); unknown → WP_Error and the earlier term stays; term count unchanged after unknown
  - meta box markup has a radio per type plus an "Ei tyyppiä" radio (`value=""`), checked by the stored term; no text input named `portfolio_type_new`
  - save with valid nonce and `portfolio_type` = slug sets it; `''` clears; unknown slug keeps the old term and stores the error transient; `portfolio_type` = array refuses the whole save (fields untouched)
- [ ] **Step 2: Run** `npx wp-env run tests-cli wp eval-file wp-content/plugins/ketunkoti-features/tests/php/test-portfolio.php` — Expected: FAIL.
- [ ] **Step 3: Implement** the taxonomy (copy the owner args, own labels), `set_portfolio_type`, the fieldset (legend "Asuntotyyppi", printed after the owner fieldset; posted value wins after a refused save, as with the owner), and the save: read `portfolio_type` like the owner keys (non-string → `WP_Error` refusing the save, kept in the refused-input transient), call `set_portfolio_type` after the fields are written, error → the existing error transient.
- [ ] **Step 4: Run** the same command — Expected: all PASS.
- [ ] **Step 5: Commit** — `git commit -m "Add the private apartment type to Salkku"`

### Task 3: Type groups and cash flow in the wp-admin overview

**Files:**
- Modify: `plugins/ketunkoti-features/includes/portfolio-admin.php`
- Test: `plugins/ketunkoti-features/tests/php/test-portfolio.php`, `plugins/ketunkoti-features/tests/php/test-portfolio-snapshots.php` (history table)

**Interfaces:**
- Consumes: Task 1 `cash_flow`, `get_portfolio_cash_flow`; Task 2 constants.
- Produces: overview apartments (counted and drafts) gain `'type' => string` (term name or `PORTFOLIO_NO_TYPE`); overview gains `'type_groups' => list<array{name: string, totals: array}>`; `get_portfolio_type_groups( array $apartments ): array` — takes counted apartment arrays with `type` and `fields`, returns groups ordered by term ID with "Ei tyyppiä" last and only types that have apartments; `get_portfolio_summary_html( array $overview, string $groups_key = 'groups' ): string` (caption "Asuntotyypeittäin" and screen-reader header "Asuntotyyppi" for `type_groups`).

- [ ] **Step 1: Write the failing checks:**
  - three types created in order A-tyyppi, C-tyyppi, B-tyyppi; apartments with B, A, none → `type_groups` names `[A-tyyppi, B-tyyppi, Ei tyyppiä]` (term ID order, not name order; C missing because empty)
  - type group totals: count and `cash_flow` match the fixtures; sum of type group counts === combined count
  - `get_portfolio_type_groups` with apartments of one owner only returns only their types
  - summary HTML has header `Kassavirta / kk` and the combined cash flow cell (`−300 €` with U+2212 and NBSPs)
  - overview HTML contains caption `Asuntotyypeittäin` right after the summary table
  - history HTML: header `Kassavirta / kk`; a version-1 style snapshot with rent/charges and no `cash_flow` shows the derived amount; missing rent shows `–`; the change cell is shown like other euro columns
- [ ] **Step 2: Run** test-portfolio.php and test-portfolio-snapshots.php — Expected: FAIL.
- [ ] **Step 3: Implement**: type lookup next to the owner lookup in `get_portfolio_overview()`; `get_portfolio_type_groups()` (order list from `get_terms( [ 'taxonomy' => PORTFOLIO_TYPE_TAXONOMY, 'hide_empty' => false, 'orderby' => 'term_id' ] )`, a type name not in the list sorts before "Ei tyyppiä"); cash flow column in the summary (last column); the second summary table in `get_portfolio_overview_html()`; in the history, `get_portfolio_history_money_cell_html` gets a cash-flow aware path: build `['cash_flow' => get_portfolio_cash_flow(...)]` arrays for current and previous and reuse the money cell.
- [ ] **Step 4: Run** both test files — Expected: all PASS.
- [ ] **Step 5: Commit** — `git commit -m "Show cash flow and apartment types on the Salkku overview"`

### Task 4: Snapshots and the public summary

**Files:**
- Modify: `plugins/ketunkoti-features/includes/portfolio-snapshots.php`
- Test: `plugins/ketunkoti-features/tests/php/test-portfolio-snapshots.php`

**Interfaces:**
- Consumes: Task 3 overview `type`, `type_groups`; Task 1 `get_portfolio_cash_flow`.
- Produces: snapshot `version` 2, each stored apartment `type`, data `type_groups` (`[{name, totals}]`, totals as stored by the overview). `get_portfolio_public_summary()` gains `type_groups` (list, empty when missing or not an array; same skip rules as `groups`); `get_portfolio_public_totals()` gains `cash_flow` (via `get_portfolio_cash_flow`).

- [ ] **Step 1: Write the failing checks:**
  - built snapshot: `version` === 2, apartments carry `type`, `type_groups` names match the overview
  - public summary: `type_groups` present with names; totals keys are exactly `count, debts, net_worth, value, leverage, cash_flow` (6, update the old 5-key check); `cash_flow` derived for a snapshot stored without it; no `rent`/`charges`/`free_collateral` key anywhere in the JSON-encoded summary
  - snapshot without `type_groups` → `type_groups` === []; `type_groups` = 'x' → []; malformed type group skipped
- [ ] **Step 2: Run** test-portfolio-snapshots.php — Expected: FAIL.
- [ ] **Step 3: Implement** in `build_portfolio_snapshot_apartment` (new `string $type` parameter after `$owner`), `build_portfolio_snapshot_data`, and the two public functions (share the group-skipping loop in a small private helper `get_portfolio_public_groups( $groups ): array`).
- [ ] **Step 4: Run** test-portfolio-snapshots.php and test-portfolio.php — Expected: all PASS.
- [ ] **Step 5: Commit** — `git commit -m "Store apartment types in snapshots and publish cash flow"`

### Task 5: Block grouping and cash flow column

**Files:**
- Modify: `plugins/ketunkoti-blocks/includes/portfolio-summary.php`
- Modify: `plugins/ketunkoti-blocks/src/blocks/portfolio-summary/{block.json,render.php,edit.js}`
- Test: `plugins/ketunkoti-blocks/tests/php/test-portfolio-summary.php`

**Interfaces:**
- Consumes: Task 4 public summary `type_groups`, totals `cash_flow`.
- Produces: `get_portfolio_summary_table_html( array $summary, string $caption_id, string $caption = '', string $group_by = 'owner' ): string` — `'type'` lists `type_groups` with screen-reader header "Asuntotyyppi"; returns `''` when `type` and `type_groups` is empty. block.json attribute `groupBy` `{ "type": "string", "enum": ["owner","type"], "default": "owner" }`.

- [ ] **Step 1: Write the failing checks:**
  - header row has 6 `th scope="col"`, last `Kassavirta / kk`; cash flow cell `−1 234 €` style (U+2212, NBSP) and `–` for null
  - `group_by = 'type'` renders type group rows and the Yhteensä row, screen-reader "Asuntotyyppi"; owner names absent
  - `group_by = 'type'` with empty `type_groups` → `''`
  - block end-to-end: `groupBy: "type"` renders the type rows; an unknown `groupBy` value falls back to owner
- [ ] **Step 2: Run** `npx wp-env run tests-cli wp eval-file wp-content/plugins/ketunkoti-blocks/tests/php/test-portfolio-summary.php` — Expected: FAIL.
- [ ] **Step 3: Implement** the helper, render.php passes `$attributes['groupBy']` (anything other than `'type'` → `'owner'`), block.json attribute, edit.js `SelectControl` ("Ryhmittely", `__next40pxDefaultSize`, `__nextHasNoMarginBottom`) in the existing PanelBody; the empty placeholder text for type grouping: "Asuntotyypeistä ei ole vielä tilannekuvaa. Aseta asunnoille tyypit ja tallenna tilannekuva Salkku → Yhteenveto -sivulla."
- [ ] **Step 4: Run** the test, then `cd plugins/ketunkoti-blocks && nvm use && npm run build` — Expected: all PASS, build succeeds.
- [ ] **Step 5: Commit** — `git commit -m "Group the Salkun yhteenveto block by apartment type"`

### Task 6: Abilities read and write the type

**Files:**
- Modify: `plugins/ketunkoti-ai/includes/class-portfolio-abilities.php`
- Test: `plugins/ketunkoti-ai/tests/php/test-portfolio.php`, `plugins/ketunkoti-ai/tests/php/test-portfolio-history.php`

**Interfaces:**
- Consumes: Task 2 `set_portfolio_type`, Task 3 `type_groups` and `get_portfolio_type_groups`.
- Produces: optional input `type` (string) on create and update: existing name or slug, `''` clears (update only; on create `''` = no type); unknown refused before anything is written (create: before insert). Write result gains `type` (name or `''`); log before/after carries `type`. `get-portfolio` output: apartments and drafts carry `type`, `type_groups` present; with an owner filter, `type_groups` = `get_portfolio_type_groups()` of that owner's counted apartments. `get-portfolio-history` months carry `type_groups` when stored, and omit it when an owner filter is given.

- [ ] **Step 1: Write the failing checks:**
  - create with `type` sets it, result `type` matches; unknown type → error and no post created; no new term created
  - update `type` changes it and logs before/after; `''` clears; unknown → error, nothing written (title in the same call unchanged)
  - get-portfolio: `type_groups` present, apartment `type`; with owner filter the type group counts sum to that owner's count
  - history: a version 2 month includes `type_groups`; with owner filter no `type_groups` key
  - descriptions mention the type (input schema has `type`)
- [ ] **Step 2: Run** `npx wp-env run tests-cli wp eval-file wp-content/plugins/ketunkoti-ai/tests/php/test-portfolio.php` and `.../test-portfolio-history.php` — Expected: FAIL.
- [ ] **Step 3: Implement**: schemas, a private `type_name( int $post_id ): string`, validation before writes (resolve the term first; on update the type goes right after the owner), descriptions updated to tell to show the type in the confirmation.
- [ ] **Step 4: Run** both — Expected: all PASS.
- [ ] **Step 5: Commit** — `git commit -m "Read and write the apartment type through the Salkku abilities"`

### Task 7: Lint and local check

- [ ] **Step 1:** `npm run lint:php` in the repo root and `npm run lint:js` + `npm run lint:css` in `plugins/ketunkoti-blocks` — Expected: exit 0 for the touched files (the known pre-existing failures in ketunkoti-features/src/faq-schema.js and meom-ai-assistant stay as they are).
- [ ] **Step 2:** All test files of Tasks 1–6 once more — Expected: all PASS.
- [ ] **Step 3:** Local dev site: create types Yksiö, Kaksio, Kolmio, set them on the local apartments, save a snapshot, check in the browser the Yhteenveto page (two tables, Kassavirta column, Kehitys) and the Asuntosalkku page with a second block set to Asuntotyypeittäin (desktop and 375 px).
- [ ] **Step 4:** Commit any lint fixes — `git commit -m "Fix lint findings"` (only if there were any).

Production steps after deploy (not part of this branch): create the three types in Salkku → Asuntotyypit, set them on the apartments through the update ability after showing Sami the list, save the December snapshot again, add the second block to the Asuntosalkku page.
