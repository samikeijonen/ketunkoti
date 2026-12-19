# Salkun yhteenveto block Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A public block that renders the latest Salkku snapshot's summary table (owner rows + Yhteensä) in exact euros.

**Architecture:** A read-only allowlist accessor in `ketunkoti-features` turns the newest snapshot into summary-only data. A table-HTML function in `ketunkoti-blocks/includes/` renders it with the existing snapshot formatters, and a dynamic block (`render.php` + `ServerSideRender` in the editor) outputs it.

**Tech Stack:** PHP 8.2, WordPress 7.2 block API (apiVersion 3), `@wordpress/scripts`, `@wordpress/server-side-render`, PHP checks via `wp eval-file`.

**Spec:** `docs/superpowers/specs/2026-12-19-salkku-summary-block-design.md`

**Change during execution (2026-12-19):** Sami left the Vapaata vakuutta column off for now. `free_collateral` is out of the allowlist and the table; the tests below were adjusted (five columns, a check that `free_collateral` is absent).
Also added: an editable `caption` attribute (default "Salkun yhteenveto", sidebar `TextControl`, empty falls back to the default) and `"example": {}` in block.json.

## Global Constraints

- PHP style: plain WPCS as in the existing files (tabs, short arrays allowed); `npm run lint:php` must pass.
- Strings: Finnish. Text domain `ketunkoti-features` in the features plugin, `ketunkoti-blocks` in the blocks plugin.
- Only summary keys leave the accessor: `count`, `free_collateral`, `debts`, `net_worth`, `value`, `leverage`, plus group `name`, `month`, `taken_at`.
- Missing or non-numeric figure → `null` → rendered "–", never 0.
- Cell formatting via `Ketunkoti\format_portfolio_snapshot_euros()` / `Ketunkoti\format_portfolio_snapshot_leverage()`; count as `(string) (int)` or "–".
- All owner rows public, including one-apartment groups; no rounding note.
- Tests use invented names and numbers only. Never real figures, addresses or apartment names.
- Styles use theme.json tokens only (`var(--wp--preset--...)`).
- Sami commits himself: no commit steps; leave changes uncommitted at the end of each task.
- Tests run in the tests env: `npx wp-env run tests-cli wp eval-file <path>`; each prints PASS/FAIL lines and "All checks passed."

## Review Focus

1. Newest snapshot trashed → the block shows the previous month, not nothing. (Task 1 check.)
2. Snapshot with `groups` missing or not an array, or one group not an array / with no string `name` → accessor returns null (groups missing) or skips that group, never a PHP warning. (Task 1 checks.)
3. Owner name containing `<`, `&` or quotes → escaped in the HTML. (Task 2 check.)
4. `taken_at` missing or unparseable → caption without the "Tilanne" line, no "1.1.1970". (Task 2 check.)
5. Block placed twice on a page → two different caption IDs, each `aria-labelledby` pointing at its own. (Task 2 check.)

---

### Task 1: Summary-only accessor

**Files:**
- Modify: `plugins/ketunkoti-features/includes/portfolio-snapshots.php` (add after `get_portfolio_snapshots()`)
- Test: `plugins/ketunkoti-features/tests/php/test-portfolio-snapshots.php` (new "Checks: public summary" section before "Teardown")

**Interfaces:**
- Produces: `Ketunkoti\get_portfolio_public_summary(): ?array` returning
  `array{month: string, taken_at: string|null, groups: list<array{name: string, totals: array}>, combined: array}`,
  where each totals array has exactly the keys `count` (`int|null`), `free_collateral`, `debts`, `net_worth`, `value`, `leverage` (`float|null`).
- Also produces (private helper, same file): `Ketunkoti\get_portfolio_public_totals( mixed $totals ): array`. Takes a stored totals value and returns the six-key array. A non-array input gives all nulls.

- [ ] **Step 1: Write the failing checks**

Add `use function Ketunkoti\get_portfolio_public_summary;`. Make sure no published snapshot from earlier sections remains: trash them first, then insert test snapshots with `wp_insert_post` (`post_type` `portfolio_snapshot`, `post_status` `publish`, past `post_date`) and meta `portfolio_snapshot_month` / `portfolio_snapshot_data`. Push the IDs to `$GLOBALS['ketunkoti_test_posts']`. Base data: `make_history_snapshot()`, plus `groups` and `apartments` set by hand:

```php
$public_nov               = make_history_snapshot( '2026-11', 300000.0, 0.4 );
$public_dec               = make_history_snapshot( '2026-12', 310000.0, 0.4 );
$public_dec['groups']     = [
	[ 'name' => 'Owner A', 'totals' => [ 'count' => 1, 'value' => 310000.0, 'debts' => 100000.0, 'net_worth' => 210000.0, 'free_collateral' => 5000.5, 'leverage' => 0.4, 'rent' => 900.0, 'charges' => 200.0, 'debt_free_price' => 250000.0 ] ],
	[ 'name' => 'Ei omistajaa', 'totals' => [ 'count' => 0 ] ],
	'not a group',
	[ 'totals' => [ 'count' => 1 ] ],
];
$public_dec['apartments'] = [ [ 'title' => 'Secret Flat', 'estimated_value' => 310000.0 ] ];
```

Checks:

```php
check( 'public summary null without snapshots', null, get_portfolio_public_summary() );
// … insert $public_nov and $public_dec …
$public = get_portfolio_public_summary();
check( 'public summary newest month', '2026-12', $public['month'] );
check( 'public summary top keys', [ 'month', 'taken_at', 'groups', 'combined' ], array_keys( $public ) );
check( 'public totals keys', [ 'count', 'free_collateral', 'debts', 'net_worth', 'value', 'leverage' ], array_keys( $public['combined'] ) );
check( 'public group totals keys', array_keys( $public['combined'] ), array_keys( $public['groups'][0]['totals'] ) );
check( 'public groups skip malformed, keep Ei omistajaa', [ 'Owner A', 'Ei omistajaa' ], wp_list_pluck( $public['groups'], 'name' ) );
check( 'public missing figure is null', null, $public['groups'][1]['totals']['debts'] );
check( 'public cents kept', 5000.5, $public['groups'][0]['totals']['free_collateral'] );
check( 'public no apartment data', false, str_contains( wp_json_encode( $public ), 'Secret Flat' ) );
check( 'public no rent', false, str_contains( wp_json_encode( $public ), 'rent' ) );
// Trash the December post:
check( 'public falls back to previous month', '2026-11', get_portfolio_public_summary()['month'] );
// Store a snapshot whose 'groups' key is unset (newest month, e.g. 2027-01):
check( 'public null when groups missing', null, get_portfolio_public_summary() );
```

- [ ] **Step 2: Run and see it fail**

Run: `npx wp-env run tests-cli wp eval-file wp-content/plugins/ketunkoti-features/tests/php/test-portfolio-snapshots.php`
Expected: fatal "Call to undefined function Ketunkoti\get_portfolio_public_summary".

- [ ] **Step 3: Implement**

Write `get_portfolio_public_summary()`, which takes `end( get_portfolio_snapshots() )`. It returns null when there is no snapshot, when `combined` is not an array, or when `groups` is not an array. Groups that aren't arrays, or whose `name` is not a string, are skipped. `taken_at` is a string or null. Build every array fresh from the allowlist; never copy the stored array. In `get_portfolio_public_totals()`, `count` is an `int` when numeric and the other keys are `float` when numeric; anything else is null. Write a PHPDoc on both functions. It must say this is the only public path to Salkku data and point to the spec.

- [ ] **Step 4: Run and see it pass**

Same command. Expected: every check PASS, "All checks passed."

---

### Task 2: Summary table HTML

**Files:**
- Create: `plugins/ketunkoti-blocks/includes/portfolio-summary.php`
- Modify: `plugins/ketunkoti-blocks/ketunkoti-blocks.php` (add `require_once` after `investment-calculator.php`)
- Test: `plugins/ketunkoti-blocks/tests/php/test-portfolio-summary.php` (new; harness copied from `test-yield-calculator.php`: `check()`, failure counter, `switch_to_locale( 'fi' )`, exit code)

**Interfaces:**
- Consumes: the summary array shape from Task 1.
- Produces: `Ketunkoti\Blocks\get_portfolio_summary_table_html( array $summary, string $caption_id ): string`. This is the escaped scroll region plus the table, without the block wrapper.

Markup (class prefix `wp-block-ketunkoti-portfolio-summary`):

```
<div class="…__scroll" tabindex="0" role="region" aria-labelledby="{caption_id}">
  <table class="…__table">
    <caption id="{caption_id}">Salkun yhteenveto<span class="…__date">Tilanne j.n.Y</span></caption>
    <thead><tr><td><span class="screen-reader-text">Omistaja</span></td><th scope="col">Asuntoja</th> … Vapaata vakuutta, Velat, Nettovarallisuus, Asuntojen arvo, Velkavipu</tr></thead>
    <tbody>
      <tr><th scope="row">{group name}</th><td>…</td>×6</tr>   (one per group, stored order)
      <tr class="…__total"><th scope="row">Yhteensä</th>…</tr>
    </tbody>
  </table>
</div>
```

The date comes from `wp_date( 'j.n.Y', strtotime( $taken_at ) )` in the site timezone. The `__date` span is left out when `taken_at` is null or `strtotime()` returns false.

- [ ] **Step 1: Write the failing checks**

Set `timezone_string` to `Europe/Helsinki` (restore it at the end). Build a summary array directly in the Task 1 shape. Use `taken_at` `'2026-11-30T22:30:00Z'`, groups `'Owner <A> & Co'` (count 2, value 400000.0, debts 150000.0, net_worth 250000.0, free_collateral 12345.75, leverage 0.375) and `'Owner B'` (all figures null), and a matching `combined`.

```php
$html = get_portfolio_summary_table_html( $summary, 'cap-1' );
check( 'caption text', true, str_contains( $html, '<caption id="cap-1">Salkun yhteenveto' ) );
check( 'region labelled by caption', true, str_contains( $html, 'aria-labelledby="cap-1"' ) );
check( 'date in site timezone', true, str_contains( $html, 'Tilanne 1.12.2026' ) );
check( 'owner name escaped', true, str_contains( $html, '<th scope="row">Owner &lt;A&gt; &amp; Co</th>' ) );
check( 'euros whole, nbsp', true, str_contains( $html, "<td>12\u{00A0}346\u{00A0}€</td>" ) );
check( 'leverage percent', true, str_contains( $html, "<td>37,5\u{00A0}%</td>" ) );
check( 'missing figures are dashes', 6, preg_match( '/Owner B<\/th>(.*?)<\/tr>/s', $html, $m ) ? substr_count( $m[1], '<td>–</td>' ) : 0 );
check( 'total row last', true, strrpos( $html, 'Yhteensä' ) > strrpos( $html, 'Owner B' ) );
check( 'six column headers', 6, substr_count( $html, '<th scope="col">' ) );
$no_date = $summary; $no_date['taken_at'] = null;
check( 'no date line without taken_at', false, str_contains( get_portfolio_summary_table_html( $no_date, 'cap-2' ), 'Tilanne' ) );
$bad_date = $summary; $bad_date['taken_at'] = 'not a date';
check( 'no date line for bad taken_at', false, str_contains( get_portfolio_summary_table_html( $bad_date, 'cap-3' ), 'Tilanne' ) );
```

- [ ] **Step 2: Run and see it fail**

Run: `npx wp-env run tests-cli wp eval-file wp-content/plugins/ketunkoti-blocks/tests/php/test-portfolio-summary.php`
Expected: fatal "undefined function".

- [ ] **Step 3: Implement** `get_portfolio_summary_table_html()` in the new include file. Use `use function Ketunkoti\format_portfolio_snapshot_euros;` and `…_leverage`, as `yield-calculator.php` does. Escape everything. Add a file docblock and a function PHPDoc.

- [ ] **Step 4: Run and see it pass**

Same command. Expected: "All checks passed."

---

### Task 3: The block

**Files:**
- Create in `plugins/ketunkoti-blocks/src/blocks/portfolio-summary/`: `block.json`, `index.js`, `edit.js`, `render.php`, `style.scss`
- Test: append an end-to-end section to `plugins/ketunkoti-blocks/tests/php/test-portfolio-summary.php`

**Interfaces:**
- Consumes: `Ketunkoti\get_portfolio_public_summary()` (Task 1), `Ketunkoti\Blocks\get_portfolio_summary_table_html()` (Task 2).

`block.json`:
- `"name": "ketunkoti/portfolio-summary"`, `"title": "Salkun yhteenveto"`, `"category": "ketunkoti"`, `"icon": "portfolio"`, `"textdomain": "ketunkoti-blocks"`.
- `"description": "Salkun viimeisimmän tilannekuvan yhteenveto: omistajittain ja yhteensä."`
- `"keywords": [ "salkku", "sijoitukset", "asunnot" ]`, no attributes.
- `"supports": { "html": false, "align": [ "wide" ], "color": { "background": true, "text": true }, "spacing": { "margin": true, "padding": true }, "typography": { "fontSize": true } }`.
- `editorScript` `file:./index.js`, `style` `file:./style-index.css`, `render` `file:./render.php`.

- [ ] **Step 1: Write the failing end-to-end check**

Insert a published snapshot with a past date. Its data comes from `build_portfolio_snapshot_data()` or a hand-built array, and it must contain an apartment titled `'Hidden Test Flat'` with address `'Testikatu 99'`. Then:

```php
$rendered = do_blocks( '<!-- wp:ketunkoti/portfolio-summary /-->' . '<!-- wp:ketunkoti/portfolio-summary /-->' );
check( 'block registered', true, \WP_Block_Type_Registry::get_instance()->is_registered( 'ketunkoti/portfolio-summary' ) );
check( 'block renders table', true, str_contains( $rendered, 'wp-block-ketunkoti-portfolio-summary' ) && str_contains( $rendered, '<table' ) );
check( 'block leaks no apartment title', false, str_contains( $rendered, 'Hidden Test Flat' ) );
check( 'block leaks no address', false, str_contains( $rendered, 'Testikatu 99' ) );
preg_match_all( '/<caption id="([^"]+)"/', $rendered, $ids );
check( 'two blocks, unique caption ids', 2, count( array_unique( $ids[1] ) ) );
// Trash the snapshot:
check( 'no snapshot renders nothing', '', trim( do_blocks( '<!-- wp:ketunkoti/portfolio-summary /-->' ) ) );
```

Delete the posts the test created at the end.

- [ ] **Step 2: Run and see it fail**

Run: `npm run build --workspace=plugins/ketunkoti-blocks`, then the Task 2 command.
Expected: FAIL on "block registered".

- [ ] **Step 3: Implement the block files**

- `render.php`: namespace `Ketunkoti\Blocks`, ABSPATH guard, docblock like `yield-calculator/render.php`. If `function_exists( 'Ketunkoti\get_portfolio_public_summary' )` is false, or the summary is null, `return;`. Otherwise echo `<div …get_block_wrapper_attributes()>` + `get_portfolio_summary_table_html( $summary, wp_unique_id( 'ketunkoti-portfolio-summary-' ) )` + `</div>`.
- `index.js`: same as `yield-calculator/index.js`, with `save: () => null`.
- `edit.js`: same as `investment-calculator/edit.js` (`useBlockProps`, `Disabled`, `ServerSideRender`). Add `EmptyResponsePlaceholder`, which returns a core `Placeholder` with icon `portfolio`, label "Salkun yhteenveto" and instructions "Salkusta ei ole vielä tilannekuvaa. Tallenna tilannekuva Salkku → Yhteenveto -sivulla." (`__()` with `ketunkoti-blocks`).
- `style.scss`:
  - `__scroll` gets `overflow-x: auto` and a visible `:focus-visible` outline.
  - The table is `width: 100%`, `border-collapse: collapse`.
  - The caption is left-aligned, with heading-weight text from tokens.
  - `__date` is `display: block`, at a smaller preset font size.
  - `td` are right-aligned with `font-variant-numeric: tabular-nums` and `white-space: nowrap`.
  - Row `th` are left-aligned.
  - Cells get border-bottom and padding from spacing presets.
  - `__total` is bold, with a stronger top border.
  - Only theme.json palette, spacing and font-size tokens.

- [ ] **Step 4: Build, run and see it pass**

Run: `npm run build --workspace=plugins/ketunkoti-blocks`, then `npx wp-env run tests-cli wp eval-file wp-content/plugins/ketunkoti-blocks/tests/php/test-portfolio-summary.php`
Expected: "All checks passed."

- [ ] **Step 5: Check in the browser (local wp-env)**

Insert the block on a draft page in the local site. The local DB has snapshots, so the editor preview shows the table. On the front end, check three things: the table scrolls inside its region at 375 px width, Tab reaches the region with a visible focus ring, and the figures equal the newest Kehitys row on Salkku → Yhteenveto. Then delete the draft page.

---

### Task 4: Docs and lint

**Files:**
- Modify: `docs/superpowers/specs/2026-11-22-salkku-design.md` (the "Leaking the data" anti-goal)

- [ ] **Step 1:** Under that anti-goal, add: "Exception (2026-12-19): the summary totals of the latest snapshot are public through the `ketunkoti/portfolio-summary` block; see `2026-12-19-salkku-summary-block-design.md`."
- [ ] **Step 2:** Run `nvm use && npm run lint`. Expected: no errors. Fix anything flagged in the new or changed files.
- [ ] **Step 3:** Run all three test files once more (the features snapshots test and the blocks summary test from Tasks 1–3, plus `test-portfolio.php`). Expected: "All checks passed." in each.
