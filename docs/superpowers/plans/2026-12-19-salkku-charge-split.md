# Salkku Charge Split Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Split each Salkku apartment's charges into hoitovastike and pääomavastike, and show the cash flow before the capital charge in wp-admin, the public block and the abilities.

**Architecture:** Two new apartment fields replace "Vastikkeet (€/kk)". One helper derives an apartment's total charges from them, falling back to the legacy `portfolio_charges` meta, so `charges` and `cash_flow` keep their meaning everywhere. Totals gain `maintenance_charges`, `capital_charges` and `operating_cash_flow`, which are null when any apartment's split is unknown. Snapshot shape version 3 stores them; the public allowlist adds `operating_cash_flow` only.

**Tech Stack:** WordPress 7.2 plugins (ketunkoti-features, ketunkoti-blocks, ketunkoti-ai), PHP 8.2, WPCS (tabs), `wp eval-file` PASS/FAIL test scripts.

**Spec:** `docs/superpowers/specs/2026-12-19-salkku-charge-split-design.md`

## Global Constraints

- The repo is public: tests, docs and commits use invented figures only, never real rents, charges, addresses or apartment names.
- Copy: "Hoitovastike (€/kk)", "Pääomavastike (€/kk)", column headers "Kassavirta ennen pääomavastiketta / kk", "Pääomavastike / kk", "Kassavirta / kk". Text domains: `ketunkoti-features`, `ketunkoti-blocks`, `ketunkoti-ai`.
- An unknown split shows "–" (null), never a partial sum.
- `charges` and `cash_flow` keep their meaning (all charges); old snapshots and history keep working.
- Maintenance and capital charges never reach the public output; only `operating_cash_flow` is added to it.
- Test command, per file: `npx wp-env run tests-cli wp eval-file wp-content/plugins/<plugin>/tests/php/<file>.php`. Expected: no `FAIL` lines.
- Lint: `npm run lint:php` exits 0; `npx wp-scripts lint-js src/blocks/portfolio-summary` in plugins/ketunkoti-blocks if JS changes.

## Review Focus

1. Apartment saved in the meta box with neither new field set (e.g. only the rent edited after deploy): the legacy total stays and is still counted. Test in Task 1.
2. Both new fields cleared after the split was entered: the charges become empty, and the old legacy total does not come back. Test in Task 1.
3. A group mixing a split apartment with a legacy one: `maintenance_charges`, `capital_charges` and `operating_cash_flow` are null, while `charges` and `cash_flow` are still complete. Test in Task 2.
4. Only one of the two new fields entered (the other empty): the split counts as known, and the empty one is 0. Test in Task 2.
5. Version 2 snapshot read by the public block, the Kehitys table and the history ability: "–" or null for the new figure, never 0, and no error. Tests in Tasks 3, 4, 5 and 6.

---

### Task 1: Fields and the charges helper

**Files:**
- Modify: `plugins/ketunkoti-features/includes/portfolio.php` (field list, `get_portfolio_field_values`, `write_portfolio_fields`)
- Modify: `plugins/ketunkoti-features/includes/portfolio-calculator.php` (new helpers)
- Test: `plugins/ketunkoti-features/tests/php/test-portfolio.php`, `plugins/ketunkoti-features/tests/php/test-portfolio-calculator.php`

**Interfaces:**
- Produces: constant `PORTFOLIO_LEGACY_CHARGES_KEY = 'portfolio_charges'`.
- Produces: `get_portfolio_apartment_charges( array $fields ): ?float`. Returns maintenance + capital when either is numeric (the other counts as 0). Otherwise returns the legacy `portfolio_charges` when numeric. Otherwise returns null.
- Produces: `is_portfolio_charge_split_known( array $fields ): bool`. True when either new field is numeric, or when the legacy value is missing or 0.
- Produces: `get_portfolio_field_values()` also returns the key `portfolio_charges`, derived with `get_portfolio_apartment_charges()` from the stored new fields and the legacy meta.

- [ ] **Step 1: Write the failing tests.**
  - test-portfolio.php:
    - `field count` becomes 15.
    - `charge fields replace Vastikkeet`: `portfolio_maintenance_charge` and `portfolio_capital_charge` exist with labels "Hoitovastike (€/kk)" and "Pääomavastike (€/kk)", type `number`, in the same group as `portfolio_rent`. `portfolio_charges` is not in `get_portfolio_fields()`.
    - `finnish number` uses `portfolio_maintenance_charge => '1 285,50'` and expects 1285.5.
    - `legacy charges read`: a post with only `portfolio_charges` meta 500 gives `get_portfolio_field_values()['portfolio_charges'] === 500.0`.
    - `split charges summed`: maintenance 300 and capital 150 give `portfolio_charges` 450.0.
    - `meta box save without split keeps legacy`: `write_portfolio_fields( $id, [ 'portfolio_rent' => 700.0, 'portfolio_maintenance_charge' => null, 'portfolio_capital_charge' => null ] )` leaves the legacy meta at '500'.
    - `split save removes legacy`: writing maintenance 300 removes the legacy meta. Writing both new fields as null afterwards gives `portfolio_charges` null.
  - test-portfolio-calculator.php: `get_portfolio_apartment_charges` cases:
    - maintenance 300 only gives 300.0;
    - capital 0 + maintenance 0 with legacy 900 gives 0.0;
    - legacy 900 only gives 900.0;
    - nothing gives null.
  - `is_portfolio_charge_split_known` cases:
    - legacy 900 only gives false;
    - legacy 0 gives true;
    - nothing gives true;
    - capital 150 with legacy 900 gives true.
- [ ] **Step 2: Run both files.** Expected: FAIL on the new checks (undefined function / count 14).
- [ ] **Step 3: Implement.**
  - Replace the `portfolio_charges` entry with the two new fields, maintenance first.
  - Add the helpers to portfolio-calculator.php, next to `get_portfolio_cash_flow()`.
  - In `get_portfolio_field_values()`, after the loop, read the legacy meta (same empty rule, cast to float) and set `portfolio_charges` from the helper. Docblock: the key is derived, not a field.
  - In `write_portfolio_fields()`, delete the legacy meta when either new key is in `$values` with a non-null value.
- [ ] **Step 4: Run both files.** Expected: no FAIL. Also run test-portfolio-snapshots.php, which reads `portfolio_charges` through the field values. Expected: no FAIL.
- [ ] **Step 5: Commit.** `git commit -m "Split Salkku charges into maintenance and capital charge fields"`

### Task 2: Totals

**Files:**
- Modify: `plugins/ketunkoti-features/includes/portfolio-calculator.php` (`calculate_portfolio_totals`, new reader)
- Test: `plugins/ketunkoti-features/tests/php/test-portfolio-calculator.php`

**Interfaces:**
- Consumes: Task 1 helpers.
- Produces: totals keys `maintenance_charges: float|null`, `capital_charges: float|null`, `operating_cash_flow: float|null` (rent − maintenance charges). `charges` is summed with `get_portfolio_apartment_charges() ?? 0`.
- Produces: `get_portfolio_operating_cash_flow( $totals ): ?float`. Returns the stored `operating_cash_flow` when numeric, else null. No derivation: older totals have no split.

- [ ] **Step 1: Write the failing tests.**
  - Two split apartments: rent 800/1000, maintenance 300/400, capital 100/700. Expected: maintenance_charges 700.0, capital_charges 800.0, charges 1500.0, operating_cash_flow 1100.0, cash_flow 300.0.
  - `mixed group unknown split`: add a legacy apartment (rent 600, legacy charges 500). Expected: the three new keys are null, charges 2000.0, cash_flow 400.0.
  - `one field entered`: maintenance 250 only. Expected: capital_charges 0.0, operating_cash_flow = rent − 250.
  - `empty list`: the three new keys are 0.0.
  - `get_portfolio_operating_cash_flow`:
    - `['operating_cash_flow' => -12.5]` gives -12.5;
    - `['rent' => 1, 'charges' => 2]` gives null;
    - `'x'` gives null.
- [ ] **Step 2: Run test-portfolio-calculator.php.** Expected: FAIL on the new keys.
- [ ] **Step 3: Implement.** The new sums start at 0.0 and become null for good once an apartment fails `is_portfolio_charge_split_known()`. Update the return-shape docblock.
- [ ] **Step 4: Run test-portfolio-calculator.php and test-portfolio.php.** Expected: no FAIL.
- [ ] **Step 5: Commit.** `git commit -m "Add maintenance, capital charge and operating cash flow totals"`

### Task 3: wp-admin tables

**Files:**
- Modify: `plugins/ketunkoti-features/includes/portfolio-admin.php` (`get_portfolio_summary_html`, apartment row and `get_portfolio_group_html` columns, history table)
- Test: `plugins/ketunkoti-features/tests/php/test-portfolio.php`, `plugins/ketunkoti-features/tests/php/test-portfolio-snapshots.php`

**Interfaces:**
- Consumes: Task 2 totals keys and `get_portfolio_operating_cash_flow()`.

- [ ] **Step 1: Write the failing tests.**
  - Summary table (test-portfolio.php, beside `summary has cash flow column`): the headers end with `Kassavirta ennen pääomavastiketta / kk`, `Pääomavastike / kk`, `Kassavirta / kk`, in that order.
  - A legacy-only overview shows "–" in the first two cells and the euro figure in the last.
  - Apartment table: the headers include `Hoitovastike` and `Pääomavastike` and not `Vastikkeet`.
  - Kehitys table (test-portfolio-snapshots.php, beside `history has cash flow column`): it has the column `Kassavirta ennen pääomavastiketta / kk`. A version 2 month shows "–" there, and a month with `operating_cash_flow` shows the euros and the change from the previous month.
- [ ] **Step 2: Run both files.** Expected: FAIL on the new checks.
- [ ] **Step 3: Implement.**
  - Format the null-able cells with `format_portfolio_cell_euros()`.
  - In the history table, use `get_portfolio_history_money_cell_html( [ 'operating_cash_flow' => get_portfolio_operating_cash_flow( $totals ) ], …, 'operating_cash_flow' )`, the same as the cash flow cell.
- [ ] **Step 4: Run both files.** Expected: no FAIL.
- [ ] **Step 5: Commit.** `git commit -m "Show the charge split and operating cash flow in Salkku admin"`

### Task 4: Snapshots and the public allowlist

**Files:**
- Modify: `plugins/ketunkoti-features/includes/portfolio-snapshots.php` (`build_portfolio_snapshot_apartment`, version, `get_portfolio_public_totals`)
- Test: `plugins/ketunkoti-features/tests/php/test-portfolio-snapshots.php`

**Interfaces:**
- Consumes: Task 1 field values, Task 2 totals and `get_portfolio_operating_cash_flow()`.
- Produces: snapshot `version` 3. Each apartment row gains `maintenance_charge` and `capital_charge`; `charges` stays the derived total.
- Produces: `get_portfolio_public_totals()` adds `operating_cash_flow` (7 keys).

- [ ] **Step 1: Write the failing tests.**
  - `version` is 3.
  - The stored apartment has `maintenance_charge` and `capital_charge`.
  - Stored combined totals have `operating_cash_flow`.
  - The public key count is 7, and the keys include `operating_cash_flow`.
  - `public no charges` still passes. Extend it: the public JSON has neither `maintenance` nor `capital`.
  - A version 2 stored summary gives public `operating_cash_flow` null.
- [ ] **Step 2: Run test-portfolio-snapshots.php.** Expected: FAIL on the new checks.
- [ ] **Step 3: Implement.** Docblocks name version 3 (2026-12-19: charge split).
- [ ] **Step 4: Run test-portfolio-snapshots.php and test-portfolio.php.** Expected: no FAIL.
- [ ] **Step 5: Commit.** `git commit -m "Store the charge split in Salkku snapshots"`

### Task 5: Public block column

**Files:**
- Modify: `plugins/ketunkoti-blocks/includes/portfolio-summary.php` (`get_portfolio_summary_table_html`)
- Test: `plugins/ketunkoti-blocks/tests/php/test-portfolio-summary.php`

**Interfaces:**
- Consumes: Task 4 public key `operating_cash_flow`.

- [ ] **Step 1: Write the failing tests.**
  - Extend the `make_totals` test helper with an `$operating_cash_flow` param, using invented values (e.g. 845.0).
  - `cash flow is the last column` stays as it is.
  - New `operating cash flow before cash flow`: the header `<th scope="col">Kassavirta ennen pääomavastiketta / kk</th><th scope="col">Kassavirta / kk</th>` appears.
  - Each row has 7 cells, and a null value shows "–".
- [ ] **Step 2: Run test-portfolio-summary.php.** Expected: FAIL.
- [ ] **Step 3: Implement.** Add the column with `format_portfolio_snapshot_euros( $totals, 'operating_cash_flow' )`.
- [ ] **Step 4: Run test-portfolio-summary.php.** Expected: no FAIL. No JS change, so no build needed.
- [ ] **Step 5: Commit.** `git commit -m "Show cash flow before capital charge in the Salkun yhteenveto block"`

### Task 6: Abilities

**Files:**
- Modify: `plugins/ketunkoti-ai/includes/class-portfolio-abilities.php` (get-portfolio labels and description, history `with_cash_flow`)
- Test: `plugins/ketunkoti-ai/tests/php/test-portfolio.php`, `plugins/ketunkoti-ai/tests/php/test-portfolio-history.php`

**Interfaces:**
- Consumes: Tasks 1, 2 and 4.

- [ ] **Step 1: Write the failing tests.**
  - The update ability writes `portfolio_capital_charge` and refuses `portfolio_charges`, because additionalProperties is false.
  - get-portfolio labels the derived `portfolio_charges` "Vastikkeet yhteensä (€/kk)", and the totals carry `operating_cash_flow`.
  - History: the version 2 month from the existing cash flow test gets `operating_cash_flow` null in both combined and group totals.
- [ ] **Step 2: Run both files.** Expected: FAIL on the new checks.
- [ ] **Step 3: Implement.**
  - In get-portfolio, add the label for `portfolio_charges` to `$labels`.
  - `with_cash_flow()` also sets `operating_cash_flow` from `get_portfolio_operating_cash_flow()`, guarded with `function_exists` like the cash flow.
  - The get-portfolio and history descriptions name `operating_cash_flow`: rent minus maintenance charges, null when an apartment's split is not entered.
- [ ] **Step 4: Run every test file of all three plugins and `npm run lint:php`.** Expected: no FAIL and exit 0.
- [ ] **Step 5: Commit.** `git commit -m "Expose the charge split through the Salkku abilities"`
