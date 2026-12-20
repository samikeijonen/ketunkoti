# Loan calculator (lainalaskuri)

Date: 2026-12-20
Status: Design agreed in conversation. Awaiting builder check and Sami's approval.

A new block in `plugins/ketunkoti-blocks/`, `ketunkoti/loan-calculator`
("Lainalaskuri"): a standalone loan calculator that Sami places on a page. Like
the investment calculator it is not tied to a listing. It opens with example
numbers and the reader types in their own.

## Why

Sami asked for a loan calculator like
[prosenttilaskuri.fi/lainalaskuri](https://prosenttilaskuri.fi/lainalaskuri) and
asked for a comparison with the banks' calculators (OP, S-Pankki, Nordea, Danske
Bank; see *Prior art*). The reader's question, in Sami's words: **how much do I
pay per month and in total, plus the repayment schedule.** Comparing loan types
is not the point.

## Goals

- One block that works on any page without post data.
- The answer to "how much per month" and "how much in total", **including the
  bank's fees**, so the total matches what a bank's own example calculation
  says (Sami's decision).
- A full repayment schedule (maksusuunnitelma) over the whole loan term.
- Results update live as the reader types. The first paint is already
  calculated, also from a shared link and without JavaScript.

## Non-goals (for now)

- Loan amount from price minus savings (OP's "asunnon hinta" + "käytettävät
  säästöt"). The reader enters the loan amount directly. A later addition.
- Payment intervals other than monthly. (*Claude's call*: the question is "per
  month".)
- Rate changes during the term, extra repayments, lyhennysvapaa, ASP loans,
  taloyhtiölaina.
- Comparing loan types side by side; "how much loan can I get".
- A chart, a print button (the browser prints the page), OP-style bonuses.
- Changing the investment calculator's own first-year loan maths.

## Anti-goals

- **Turning into a bank application form.** Every field must earn its place.
- **The same formula in two places that can drift.** The loan maths lives in the
  existing `ketunkoti-features` investment twin (`includes/investment.php`,
  `src/investment.js`), PHP and JS run the same test cases.
- A total that disagrees with the bank's for no visible reason: that is why
  fees are included.

## Prior art (checked 2026-12-20)

- **prosenttilaskuri.fi:** loan amount, rate, payment interval (1–12 kk), loan
  type (three), term. Compares how payments behave per type and the total
  interest.
- **OP kuukausierälaskuri** (seen live): asunnon hinta + säästöt → loan amount;
  laina-aika and korko as a **slider with a number field**. Results: kuukausierä
  large (e.g. 536 €/kk for 100 000 €, 25 v, 4,15 %), then todellinen vuosikorko,
  arvioitu kokonaiskustannus, toimitusmaksu 400 €, two monthly fees of 2,50 €,
  number of payments. Annuity only, no schedule. The page recommends a "stress
  test" at about 6 %.
- **S-Pankki:** all three repayment types; a schedule table with columns #,
  vuosi/kk, lyhennys, korko, erä, lainaa jäljellä.
- **All banks:** the total includes toimitusmaksu and monthly fees, and the
  statutory example states the todellinen vuosikorko.

## Approaches

1. **Same model as the investment calculator (chosen by Sami).** PHP and JS twins
   of all the maths; the server renders the first paint with example values or a
   shared link's values, the Interactivity API recalculates as the reader types.
   Correct numbers on first paint and without JS, consistent with the neighbour
   blocks. Cost: the maths is written twice, the APR solver being the hardest
   part.
2. JS-only maths with an empty result area on first paint. Less code, but empty
   results flash on load, nothing without JS, breaks the pattern.
3. PHP only for the headline figures, schedule in JS only. A mix with the
   downsides of both.

## Inputs

| Field | Default | Notes |
|---|---|---|
| Lainan määrä € | 150 000 | (*Claude's call*.) Empty counts as missing. `min="0"`. |
| Laina-aika, years | 25 | Whole years. Slider 1–40 + number field (*Claude's call*: banks go up to 40). Under one year counts as missing. |
| Korko % | `get_default_interest_rate()` (12 kk Euribor + 0,6, one decimal, fallback 3 % Euribor) | Slider 0–10 + number field (*Claude's call*). Number field step `0.01` so a bank's exact rate (e.g. 3,89) is valid. |
| Lyhennystapa | Annuiteetti | Radio buttons in a fieldset with the legend "Lyhennystapa": annuiteetti / kiinteä tasaerä / tasalyhennys. (Sami's decision after the first build: with two choices both stay visible.) |
| Toimitusmaksu € | 400 | One-off, paid at drawdown, not added to the loan. (*Claude's call*: OP's figure.) |
| Kuukausimaksut €/kk | 5 | Luotonhoitomaksu + account fee per payment. (*Claude's call*: OP's 2,50 + 2,50.) |

- Slider and number field show the same value and update each other. Both have
  a label (the slider's can be visually hidden if the number field's label is
  visible; the builder decides, as long as both are named).
- Other fields `type="number"`, defaults with a dot decimal, `<form>` with Enter
  prevented, as in the investment calculator.

## Maths

Nominal monthly rate (annual / 12). Months n = years × 12. No rounding inside
the calculation; display only is rounded.

- **Annuiteetti:** payment = existing `calculate_annuity_payment()`, the same
  every month. Repayment = payment − interest.
- **Tasalyhennys:** repayment = loan / n every month; payment = repayment +
  interest on the remaining balance; falls every month.
- The last month leaves a balance of 0 (floating-point residue clamped to 0).

New twin functions in `ketunkoti-features` (PHP + JS, the same test cases), next
to the existing ones; the builder names them:

- **Schedule:** for loan, rate, years and method, the monthly rows
  (month number, repayment, interest, payment, remaining balance). Null when the
  inputs are not enough, an empty schedule without a loan.
- **Todellinen vuosikorko:** solve the monthly rate i in
  `loan − toimitusmaksu = Σₖ (paymentₖ + kuukausimaksut) / (1 + i)^k`, k = 1…n,
  and return `(1 + i)^12 − 1` in percent. Equal months (k/12 years), which is
  the usual simplification; banks' day-count figures may differ in the second
  decimal. Bisection or Newton, builder's choice; it must converge for 0 %
  rate and 0 € fees (APR = nominal effective rate). Null when loan −
  toimitusmaksu ≤ 0.

## Outputs

**Headline (large):**
- **Kuukausierä €/kk** = loan payment. For tasalyhennys show **first and last**
  month's payment ("ensimmäinen erä X €, viimeinen Y €").
- **Kuukaudessa yhteensä €/kk** = kuukausierä + kuukausimaksut (tasalyhennys:
  first month). (*Claude's call*: "how much do I pay per month" honestly means
  with fees; the bare kuukausierä is still shown, as banks do.)
- **Maksat yhteensä €** = loan + korot yhteensä + kulut yhteensä.

**Details:**
- Korot yhteensä €
- Kulut yhteensä € = toimitusmaksu + kuukausimaksut × n
- Todellinen vuosikorko %, two decimals, as the banks' examples show, e.g.
  4,08 %. (*Claude's call*.)
- Maksuerien lukumäärä (n)

**Stress test row:** "6 %:n korolla kuukausierä olisi X €/kk" (tasalyhennys:
first payment). 6 % because OP and the Finnish stress-test convention use it.
Hidden when the entered rate is already 6 % or more. (*Claude's call*.)

**Maksusuunnitelma:** a table by year, with each year expandable to its months.

- Year row columns: vuosi, maksettu yhteensä (payments), lyhennykset, korot,
  lainaa jäljellä (at year end). Month row columns: kk, erä, lyhennys, korko,
  lainaa jäljellä. (S-Pankki's columns, grouped by year.)
- Fees are not in the schedule rows; they are in the totals. (*Claude's call*:
  keeps the table the loan's own story.)
- The year's months are revealed with a button in the year row
  (`aria-expanded`, `aria-controls`), all collapsed on first paint. A `<table>`
  with a `<caption>`; month rows are real table rows so columns line up.
- 40 years = 480 month rows in the DOM; acceptable.

"Not available": missing loan amount, rate or term → every figure `—` with one
notice and an empty schedule, as in the other calculators. Loan 0 → zeros and
an empty schedule. APR null → `—`.

## Kiinteä tasaerä (added after the first build, Sami's decision)

Offered as a third choice and calculated as an annuity: with a constant rate the
two are identical. When it is chosen, a note under the results says so: "Kun
korko pysyy samana, kiinteä tasaerä ja annuiteetti maksavat saman verran. Ero
syntyy koron muuttuessa: kiinteässä tasaerässä erä pysyy samana ja laina-aika
pitenee tai lyhenee." URL value `tasaera`. A rate-change scenario that would
make the difference visible is a separate, later feature.

## Shareable URL

As in the investment calculator: every input change writes all fields into the
address bar with `history.replaceState`; the server reads them back for the
first paint; invalid values keep the default; a "Kopioi laskurin linkki" button
with the same status messages.

`?laina=150000&vuodet=25&lainakorko=3.6&lyhennys=annuiteetti&toimitus=400&kkmaksu=5`

`lyhennys` is `annuiteetti`, `tasaera` or `tasalyhennys`. (Parameter names are *Claude's
call*.) None of them is used by the investment calculator (`korko`, `aika`,
`tapa` are), so the two blocks can share a page without reading each other's
link; each keeps the parameters it does not own, as `buildShareUrl()` already
does.

## Where the code goes

- `ketunkoti-features`: schedule + APR twins in `includes/investment.php` and
  `src/investment.js`, tests in `tests/php/test-investment.php` and
  `src/investment.test.js`.
- `ketunkoti-blocks/includes/loan-calculator.php`: defaults, fields from query,
  messages, results (PHP twin of the block's calculator layer), as
  `investment-calculator.php` does.
- `ketunkoti-blocks/src/blocks/loan-calculator/`: `block.json`
  (category `ketunkoti`, `interactivity`, align wide), `render.php`, `view.js`,
  `calculator.js` + test, `url.js` + test, `edit.js` (ServerSideRender inside
  `Disabled`, as the investment calculator), `index.js`, `style.scss`.
- Reuse `parseDecimal` / `parse_decimal`, the formatting helpers, the Euribor
  helper and, where it fits, the URL helpers. Don't copy; move to `src/shared`
  if two blocks need the same thing.
- No heading in the block; Sami adds one above it. No wrapper box styles; theme
  colours and spacing via theme.json presets.
- A short note inside the block, in the site's dry tone, stating that the
  figures are indicative, the rate is assumed constant for the whole term, and
  the bank's offer decides.

## Settled after the builder check (*Claude's calls*)

- Laina-aika is whole years 1–40; the number field has `max="40"`, other values
  count as missing.
- Empty toimitusmaksu or kuukausimaksut count as 0.
- "Vuosi" in the schedule is the loan year 1…n, not a calendar year.
- Without JavaScript the month rows stay collapsed; the year rows and all
  totals are still there.
- With the defaults at a 3,6 % rate (Euribor fallback 3 % + 0,6): kuukausierä
  759,00 €/kk, APR 3,75 %. The bank examples
  under *Test expectations* agree with the formula (OP 4,07 %, Danske 4,085 %,
  OP payment 536,15 €/kk).

## Left to the builder

- Exact layout of inputs, headline, details, stress row and schedule within the
  theme, mobile included.
- Function names; APR solver method.
- Notice and note wording within the site's tone.

## Test expectations

- Schedule twins: annuity and tasalyhennys at a normal rate, 0 % and a vanishing
  rate, 1 year, 40 years, no loan, missing inputs. Sums: repayments = loan,
  payments = loan + interest, last balance 0.
- APR twins: 0 € fees → equals `(1 + r/12)^12 − 1`; fee ≥ loan → null; bank
  examples as sanity checks within ±0,05 pp: OP (170 000 €, 20 v, 3,891 %,
  680 €, 5 €/kk → about 4,1 %) and Danske (170 000 €, 25 v, 3,943 %, 680 €,
  2,70 €/kk → 4,084 %).
- OP's live example as a payment check: 100 000 €, 25 v, 4,15 % → about 536 €/kk.
- Calculator-layer twin tests with the defaults, plus tasalyhennys, stress row
  hidden at ≥ 6 %, and every "not available" case.
- URL twin tests as in the investment calculator.
- Browser check: first paint equals the hydrated paint, slider and number field
  stay in sync, expanding a year works by keyboard, no console warnings.
