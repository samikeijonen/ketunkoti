# Salkun yhteenveto block: the portfolio summary on the public site

Date: 2026-12-19
Status: Design agreed in conversation. Awaiting approval.
Builds on: `2026-11-22-salkku-design.md` (Salkku post type, calculator,
Yhteenveto page) and `2026-11-22-salkku-snapshots-design.md` (monthly
snapshots).

## Why

Sami wants to show the apartment portfolio publicly, as a showcase and proof
that Ketun koti really owns and runs apartments. Later he may want to share a
page with banks, possibly with an Excel download; that is future work, but this
block should not make it harder.

Sami's rule for the figures: **exact and transparent.** The public numbers are
the real euros, to the same rounding as wp-admin, never rounded further or
replaced by ratios.

## Change to an earlier decision

The Salkku design listed "no public output of any kind" as a non-goal and data
leaks as its anti-goal. Sami now opens exactly one path: the **summary
totals** of the latest monthly snapshot, through this block. Everything else
in that anti-goal still holds: per-apartment data, addresses, live data and the
post types themselves stay closed.

Sami's decisions on this path (2026-12-19):

- **All owner rows are public**, including his personally owned apartments,
  next to the company and the total.
- **A one-apartment owner row is accepted.** When an owner group holds a single
  counted apartment, its row equals that apartment's totals. That is allowed;
  no hiding or merging of small groups.
- **Rounding gaps are accepted, without a note.** Cells are whole euros, as in
  wp-admin; stored figures have cents, so owner rows can differ from the
  rounded Yhteensä by about 1 € per group. No footnote is shown.

## Goals

- A block "Salkun yhteenveto" that renders the same columns as the Yhteenveto
  page's summary: one row per owner group and a Yhteensä row; columns
  Asuntoja, Velat, Nettovarallisuus, Asuntojen arvo, Velkavipu.
  Vapaata vakuutta is left off for now (Sami, 2026-12-19): it is not shown
  and not in the public allowlist.
- Figures come from the **latest published snapshot**, with the date it was
  taken shown ("Tilanne 1.12.2026").
- Formatting identical to wp-admin's snapshot views, so the euros match to the
  euro. The reference is the snapshot's "Tilannekuvan yhteenveto" meta box
  (`get_portfolio_snapshot_summary_html()`) and the newest Kehitys row, not the
  live Yhteenveto summary, which changes with every edit after the snapshot.

## Non-goals

- The bank page and Excel download (future).
- A Kehitys chart or history table on the public site (future; snapshots
  already support it).
- Bindings for single figures in running text (possible later on top of this).
- Any per-apartment column, title or address. (An owner row that happens to
  hold one apartment is accepted; see above.)
- Live (unsnapshotted) data.
- Block attributes to choose rows or columns. The block shows the whole
  summary; transparency is the point.
  The one attribute is `caption` (Sami, 2026-12-19): the table caption text,
  default "Salkun yhteenveto", edited in the block sidebar (`TextControl`);
  empty falls back to the default so the table always has a name. The editor
  keeps `ServerSideRender` (Sami chose it over a client-rendered table).
- Creating or editing the page the block goes on. Sami places it.

## Anti-goals

- **Leaking more than the summary.** The snapshot also stores per-apartment
  figures, titles and owners. If anything outside the summary allowlist reaches the front-end HTML, the editor preview, a
  REST response or a feed through this block, the design has failed.
- **Numbers that differ from wp-admin.** Every cell must show exactly what the
  snapshot stored, formatted as the wp-admin snapshot views format it. (The
  ±1 € rounding gap between rows and Yhteensä is accepted, see above.)
- **Real data in git.** Tests use invented numbers and owner names only.

## Approaches

**A. Custom dynamic block in `ketunkoti-blocks` (picked by Sami).** A
server-rendered block printing a real `<table>`. Correct table semantics for
rows by columns, one block to place, and the later bank page/Excel can reuse
the same accessor.

**B. Bindings source + pattern of core paragraphs.** Sami's usual preference
(core over custom), rejected here: core table cells can't be bound, so 3 × 6
figures would be 18 bound paragraphs that only look like a table: hard to edit
and poor semantics. Good later for a single figure in text.

**C. Showing live overview data.** Rejected: half-finished edits would go
public at once, and figures would not match any stored month.

## Design

### Data accessor (ketunkoti-features)

New function in `plugins/ketunkoti-features/includes/portfolio-snapshots.php`:

```php
get_portfolio_public_summary(): ?array
```

- Takes the last entry of `get_portfolio_snapshots()` (newest month; that
  function already ignores trashed snapshots and resolves duplicates).
- Returns `null` when there is no snapshot.
- Otherwise returns a **new array built from an allowlist**, never the stored
  array:

```
[
  'month'    => 'YYYY-MM',
  'taken_at' => ISO 8601 UTC (as stored),
  'groups'   => [ [ 'name', 'totals' => SUMMARY_TOTALS ] ],  // stored order
  'combined' => SUMMARY_TOTALS,
]
SUMMARY_TOTALS = count, debts, net_worth, value, leverage
```

  `apartments` and the other totals keys (rent, charges, debt_free_price) are
  dropped. A missing or non-numeric stored figure becomes `null` (never 0, so
  no figure is shown that was never stored); the renderer prints "–" for it,
  as the snapshot admin views do. The accessor also checks shape:
  `get_portfolio_snapshots()` only checks that `month` and `combined` exist,
  so `combined` must be an array and `groups` an array of arrays with a
  string `name`, or the snapshot is treated as missing (return null) / the
  bad group is skipped.
- Groups keep the stored order and include "Ei omistajaa" when the snapshot
  has it, so no counted apartment is left out of the rows.
- Pure read: no capability check (the output is public by decision), no
  writes, no REST route.

The allowlist lives in this function so the blocks plugin never touches the
full snapshot.

### Block `ketunkoti/portfolio-summary` (ketunkoti-blocks)

Folder `plugins/ketunkoti-blocks/src/blocks/portfolio-summary/`, following
the existing blocks (`yield-calculator` for structure):

- `block.json`: apiVersion 3, title "Salkun yhteenveto", category `ketunkoti`,
  icon `portfolio`, textdomain `ketunkoti-blocks`, `"example": {}`, one attribute `caption`
  (string, default "Salkun yhteenveto"). Supports:
  `html: false`, `align: [ "wide" ]`, `color` (background, text),
  `spacing` (margin, padding), `typography.fontSize`.
- `render.php`: calls `get_portfolio_public_summary()` (guarded with
  `function_exists`, so a disabled ketunkoti-features renders nothing). No
  snapshot: renders nothing on the front end.
  Output, wrapped in `get_block_wrapper_attributes()`:
  - a scroll region (`tabindex="0"`, `role="region"`, `aria-labelledby` the
    caption), as in wp-admin, so the wide table scrolls on mobile and stays
    keyboard reachable;
  - `<table>` with `<caption>` from the `caption` attribute (empty falls back to
    "Salkun yhteenveto") and, after a space, a second line
    "Tilanne j.n.Y" from `taken_at` in the site timezone (`wp_date()`);
  - `<thead>` with the five column headers (`scope="col"`), first header cell
    with screen-reader-only "Omistaja";
  - one `<tr>` per group with `<th scope="row">` owner name, then the Yhteensä
    row with a total-row class.
  - Cells formatted the way `get_portfolio_snapshot_summary_html()` in
    `portfolio-snapshot-admin.php` does for stored data
    (`format_portfolio_snapshot_euros()`, `format_portfolio_snapshot_leverage()`,
    "–" for a missing count), not the live `get_portfolio_summary_html()`,
    which casts without checks. Reuse those helpers directly. All output
    escaped.
  - Caption id made unique per render (`wp_unique_id()`), in case the block is
    placed twice.
- `edit.js`: `useBlockProps` + core `ServerSideRender`, so the editor shows the
  real table (WYSIWYG). With no snapshot, the empty render shows a core
  `Placeholder`/`Notice` "Salkusta ei ole vielä tilannekuvaa. Tallenna
  tilannekuva Salkku → Yhteenveto -sivulla." Only core components.
- `style.scss`: theme.json tokens only (colours, spacing, font sizes); numbers
  right-aligned with `font-variant-numeric: tabular-nums`; total row bold with
  a top border; owner names left-aligned. `editor.scss` only if
  ServerSideRender needs a fix.
- `index.js`: registration, as in the other blocks.

The block reads no post context, so it works on any page, post or template.

### Editor preview and access

ServerSideRender uses the core block-renderer REST endpoint, which requires
`edit_posts`. Editors (including the AI user if it were an Editor) therefore
see the summary in the preview. That is acceptable: the same figures are public
on the page.

### Updating

The block always shows the newest snapshot, so the public figures change once
a month when the cron saves the 1st, or when Sami presses "save now". No extra
cache; the read is at most 12 small posts a year. If a full-page cache is used
on production, the page updates when that cache expires.

### Tests (invented numbers only)

`plugins/ketunkoti-features/tests/php/test-portfolio-snapshots.php`:

- No snapshots: `get_portfolio_public_summary()` returns null.
- Two months: returns the newer one.
- Output keys are exactly the allowlist; `apartments`, `rent`, `charges`,
  `debt_free_price` and any apartment title or figure are absent.
- A trashed newest snapshot is skipped.
- "Ei omistajaa" group is kept.

`plugins/ketunkoti-blocks/tests/php/`: render test that the HTML contains the
caption, date, owner rows, Yhteensä and the formatted euros, and contains none
of the invented apartment titles stored in the snapshot.

### Docs

Add a line to the Salkku design's anti-goal pointing to this document, so the
earlier "no public output" is not read as still absolute.

## Left to the builder

- Exact SCSS and spacing tokens, within the theme.json palette.
- Whether the "Tilanne" line sits inside the caption or right below the table
  (caption preferred, so it is read with the table).
- Test harness details, following the existing PHP tests.
