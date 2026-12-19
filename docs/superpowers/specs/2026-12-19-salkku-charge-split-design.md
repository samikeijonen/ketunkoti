# Salkku: maintenance and capital charge split

Date: 2026-12-19
Status: Approved by Sami 2026-12-19 ("Kyllä, tee suunnitelma").
Builds on: `2026-12-19-salkku-cash-flow-types-design.md` (cash flow, apartment types).

## Why

Cash flow (rent − charges) shows the end result but not where a minus
comes from. The charges are two different things:

- **Hoitovastike** (maintenance charge) is a running cost of the housing
  company. Rent − hoitovastike tells whether the rent carries the
  apartment.
- **Pääomavastike** (capital charge) pays the company loan. Most of it is
  amortisation, which grows net worth: closer to saving than to a cost.

Sami's Instagram post already explained the three-room flats' minus by
their large capital charge. With the split, the figures show it.

## Decisions

- Sami (2026-12-19): split the charges in Salkku like the home listings
  already do (`home_maintenance_charge`, `home_capital_charge`).
- The public block shows both cash flows; the capital charge as its own
  column only in wp-admin (my proposal, approved with the spec).

- Sami (2026-12-19, after the build): the cash flow before the capital
  charge ("Kassavirta ennen pääomavastiketta", `operating_cash_flow`) is
  taken out for now. The capital charge mixes amortisation and interest, and
  without the interest share the figure would look better than it is. It also
  let the capital charge be worked out publicly from the two cash flows. The
  split fields, the capital charge column in wp-admin and the split totals
  stay. The sections below that mention the operating cash flow describe the
  first build and are superseded on this point.

## What gets built

### Fields

- New apartment fields `portfolio_maintenance_charge` "Hoitovastike (€/kk)"
  and `portfolio_capital_charge` "Pääomavastike (€/kk)" in the "Vuokra ja
  vastikkeet" group, replacing "Vastikkeet (€/kk)" in the form and the
  abilities.
- The old `portfolio_charges` meta is read as a fallback: an apartment with
  neither new field set uses it as its total charges, and its split is
  unknown. It is deleted only when a split value is first saved for that
  apartment, because the split then supersedes it; otherwise clearing both
  new fields later would silently bring the old total back. A save that
  leaves both new fields empty (e.g. only the rent edited) keeps it.

### Calculation

- Apartment charges = hoitovastike + pääomavastike when either is set, else
  the old total.
- Totals gain `maintenance_charges` and `capital_charges`, and
  `operating_cash_flow` = rent − maintenance charges. When any apartment of
  a group has an unknown split, the group's maintenance and capital totals
  and its operating cash flow are null (shown "–"), never a partial sum.
- `charges` and `cash_flow` keep their meaning (all charges), so old
  snapshots, the Kehitys table and the history ability keep working.

### Where it shows

- wp-admin summary tables (owners and types): the last three columns are
  "Kassavirta ennen pääomavastiketta / kk", "Pääomavastike / kk" and
  "Kassavirta / kk", so they read as a subtraction; the
  apartment table shows Hoitovastike and Pääomavastike instead of
  Vastikkeet.
- Kehitys table: "Kassavirta ennen pääomavastiketta / kk" with its change;
  "–" for months stored before the split.
- Public block: "Kassavirta ennen pääomavastiketta / kk" before
  "Kassavirta / kk" (7 columns). `operating_cash_flow` joins the public
  allowlist; maintenance and capital charges stay private.
- Abilities: the new fields are writable through the update and create
  abilities (they follow the field list); totals carry the new keys.

### Production

After deploy Sami gives the split per apartment (or enters it himself);
Claude enters it through the update ability after showing each change,
then the December snapshot is saved again.

## Not doing

- Splitting the capital charge further into interest and amortisation
  (needs loan rates).
- Any change to the home listings.

## Anti-goals

- A partial sum shown as if complete: an unknown split shows "–".
- Old snapshots or the history losing their cash flow.
