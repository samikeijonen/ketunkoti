# Salkku: cash flow and apartment types

Date: 2026-12-19
Status: Direction agreed in conversation. Awaiting approval.
Builds on: `2026-11-22-salkku-design.md`, `2026-11-22-salkku-snapshots-design.md`
and `2026-12-19-salkku-summary-block-design.md` (the public Salkun yhteenveto block).

## Why

The summary shows value, debts, net worth and leverage, but not whether the
portfolio pays for itself. Sami has already published the cash flow on
Instagram (salkku series 6/7) and broke it down by apartment type there: the
one-room and two-room flats are positive, the three-room flats carry the
minus. He wants the same figures in wp-admin and on the public page, kept up
to date by the monthly snapshots instead of counted by hand.

Sami's rule still holds: **exact and transparent**, same euros as wp-admin.

## Decisions (Sami, 2026-12-19)

- **Cash flow = rent − charges**, per month. Bank loan payments are not
  counted for now: all debt today is company loan, which is already inside
  the charges. A bank loan payment field is future work.
- **No water fee in the figures** (Sami, mid-build): the water fee is always
  settled, so it is a pass-through. The rent field becomes "Vuokra (€/kk)"
  (was "Vuokra + vesi"), the stored rents exclude water (corrected by Sami),
  and the home listings do not include water either.
- **Apartment type is real data**: a new private taxonomy, not parsed from
  the title, and not the public Huoneita taxonomy of the homes for sale.
- **One block, not two.** The Salkun yhteenveto block gets a grouping
  setting, by owner (default) or by apartment type. The page holds the block
  twice when both tables are wanted.
- **Cash flow is a new column** in every summary table, public and admin.

## What gets built

### Apartment type

- Private taxonomy `portfolio-type` on the `portfolio` post type, set up like
  `portfolio-owner`: not public, not in REST, `manage_options` for every
  term capability, admin column shown, own UI instead of the default box.
  Labels "Asuntotyypit" / "Asuntotyyppi".
- One type per apartment, chosen in the apartment meta box with radio
  buttons, like the owner. **No "new type" input**: types are created under
  Salkku → Asuntotyypit, so a typo cannot start a new type. A "Ei tyyppiä"
  option clears the type.
- An apartment without a type falls into the group **"Ei tyyppiä"**, last,
  like "Ei omistajaa".
- Group order: types in term name order is wrong for this data (Kaksio,
  Kolmio, Yksiö), so groups are ordered by **term ID, oldest first**. The
  terms are created in the order Yksiö, Kaksio, Kolmio. (My call; a later
  type such as Neliö then lands last, which is also right.)
- Sami corrected the rents on production himself on 2026-12-19.
- The three terms are created on production and set on the ten apartments
  through the MCP abilities (below), after showing Sami the list.

### Cash flow

- `calculate_portfolio_totals()` gains `cash_flow` = rent − charges of the
  counted apartments. Stored snapshot totals already hold `rent` and
  `charges`, so cash flow is also derived for every old snapshot, no
  rewrite of stored data.
- Shown as monthly euros with the real minus sign, column label
  **"Kassavirta / kk"**.

### Snapshots

- Each stored apartment gains `type` (name or "Ei tyyppiä").
- Snapshot data gains `type_groups`: a list of `{ name, totals }`, same shape
  as `groups`. Shape version goes to 2.
- Older snapshots have no `type_groups`. December 2026 can be saved again
  with "Tallenna tilannekuva" once the types are set, since its figures are
  unchanged.

### Public block

- `get_portfolio_public_summary()` gains `type_groups` (same allowlist as
  owner groups; an empty list for old snapshots), and the public totals gain
  `cash_flow` (rent − charges when both are stored numbers, else null). Rent
  and charges themselves stay out of the public data.
- Block attribute `groupBy`: `owner` (default) or `type`, set with a
  SelectControl "Ryhmittely" in the sidebar. The type table lists the type
  groups and the same Yhteensä row.
- When `groupBy` is `type` and the newest snapshot has no type groups, the
  block renders nothing; the editor shows a placeholder telling to set the
  types and save a snapshot.
- Columns: Asuntoja, Velat, Nettovarallisuus, Asuntojen arvo, Velkavipu,
  Kassavirta / kk.

### wp-admin Yhteenveto

- Salkun yhteenveto table: new Kassavirta / kk column.
- New table **"Asuntotyypeittäin"** right after it, same columns.
- Kehitys table: new Kassavirta / kk column with its change, like the other
  euro columns.

### MCP abilities (ketunkoti-ai)

- `create-portfolio-apartment` and `update-portfolio-apartment` take an
  optional `type`: name or slug of an existing type, an unknown type is
  refused (also on create), an empty string clears it. Logged like the
  owner.
- `get-portfolio` returns `type` per apartment and `type_groups` with their
  totals; totals everywhere include `cash_flow`.
- `get-portfolio-history` returns `type_groups` when the snapshot has them.

## Not doing

- Bank loan payments, taxes, maintenance reserves or vacancy in the cash flow.
- Grouping by owner and type at once (owner × type matrix).
- Using the public Huoneita taxonomy.
- Rewriting stored snapshots.

## Anti-goals

- Any per-apartment figure leaving through the public block. A type group or
  owner group of one apartment shows that apartment's figures, including its
  cash flow; Sami accepted this for owner rows on 2026-12-19, and the same
  holds for type rows.
- A type appearing by typo: types are created only on purpose.

## Left to the builder

Markup and class names follow the existing summary block and admin tables;
test files extend the existing ones.
