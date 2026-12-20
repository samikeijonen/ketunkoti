# Lainalaskuri Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A standalone block `ketunkoti/loan-calculator` that shows the monthly payment, the total cost including bank fees, the todellinen vuosikorko, a 6 % stress row and a full repayment schedule, live as the reader types.

**Architecture:** The loan maths (schedule + APR) is a PHP/JS twin in `ketunkoti-features` next to the existing investment maths. A calculator layer twin in `ketunkoti-blocks` turns typed fields into display strings; `render.php` paints them server-side and an Interactivity API store recalculates in the browser, exactly like `investment-calculator`. The shareable URL logic is first extracted to shared helpers so both calculators use it.

**Tech Stack:** PHP 8.2, WordPress 7.2 (block apiVersion 3, Interactivity API with server-side `data-wp-each`), `@wordpress/scripts` (Jest via `test:unit`), PHP checks via `wp eval-file`.

**Spec:** `docs/superpowers/specs/2026-12-20-loan-calculator-design.md`

## Global Constraints

- PHP style: plain WPCS as in the existing files (tabs, short arrays allowed); `npm run lint:php` must pass. JS: `npm run lint:js`.
- Strings Finnish, text domain `ketunkoti-blocks` (features maths has no strings).
- PHP and JS twins produce **identical strings** for the same inputs; every PHP test file mirrors its JS test file one to one.
- No rounding inside calculations; display only. Monthly figures (payments, monthly total, stress, month rows) 2 decimals; totals and year rows 0 decimals; APR 2 decimals; payment count integer.
- Field keys: `loanAmount`, `years`, `rate`, `method`, `setupFee`, `monthlyFee`. Methods: `annuity`, `straight`.
- URL params: `laina`, `vuodet`, `lainakorko`, `lyhennys` (`annuiteetti` / `tasalyhennys`), `toimitus`, `kkmaksu`.
- Defaults: loanAmount `150000`, years `25`, rate `format_field_number( get_default_interest_rate() )`, method `annuity`, setupFee `400`, monthlyFee `5`.
- Years: whole numbers 1–40, anything else is missing. Empty fees count as 0. Stress rate 6 %, row hidden when rate ≥ 6.
- Styles via theme.json presets only (`var(--wp--preset--...)`), no wrapper box styles, no heading inside the block.
- Sami commits himself: no commit steps; leave changes uncommitted.
- PHP tests: `npx wp-env run tests-cli wp eval-file <path>`; they print PASS/FAIL lines and "All checks passed." JS tests: `npm run test:unit --workspace=plugins/<plugin> -- <pattern>`. Run `nvm use` first.
- wp-env core is now `null` (latest, 7.2); run `npx wp-env start --update` once before the first PHP test.

## Review Focus

1. **Emptied field mid-typing** (loan amount or rate cleared): every figure `—`, one notice, empty schedule, no exception. Tested in Task 3.
2. **Fee ≥ loan** (e.g. loan 300 €, toimitusmaksu 400 €): APR `—`, every other figure still shown. Tested in Tasks 1 and 3.
3. **Years out of range or fractional** (`0`, `41`, `2.5`): notice "Syötä korko ja laina-aika.", not a broken schedule. Tested in Task 3.
4. **Investment calculator link on the same page** (`?korko=5&tapa=tasaera`): loan calculator keeps its defaults; garbage values (`laina=abc`, `lyhennys=x`) keep defaults. Tested in Task 3.
5. **Rate 0 % and rate exactly 6 %**: 0 % gives an exact schedule (payment = loan / n) and APR 0,00 % with no fees; 6 % hides the stress row. Tested in Tasks 1 and 3.

---

### Task 1: Loan schedule and APR twins in ketunkoti-features

**Files:**
- Modify: `plugins/ketunkoti-features/includes/investment.php` (after `calculate_first_year_loan()`)
- Modify: `plugins/ketunkoti-features/src/investment.js` (after `calculateFirstYearLoan`)
- Test: `plugins/ketunkoti-features/tests/php/test-investment.php`, `plugins/ketunkoti-features/src/investment.test.js`

**Interfaces:**
- Produces (PHP, namespace `Ketunkoti`):
  - `calculate_loan_schedule( float $loan, ?float $annual_rate_percent, int $years, string $method ): ?array` → list of `array{month: int, payment: float, repayment: float, interest: float, balance: float}`; `[]` when `$loan <= 0`; `null` when rate is null, `$years < 1`, or method not `annuity`/`straight`.
  - `calculate_annual_percentage_rate( float $loan, array $schedule, float $setup_fee, float $monthly_fee ): ?float` → percent; `null` when `$loan - $setup_fee <= 0` or the schedule is empty.
- Produces (JS, same file exports): `calculateLoanSchedule( loan, annualRatePercent, years, method )` → array of `{ month, payment, repayment, interest, balance }` | `[]` | `null`; `calculateAnnualPercentageRate( loan, schedule, setupFee, monthlyFee )` → number | `null`.

- [ ] **Step 1: Write the failing tests (JS, mirrored in PHP with `check()` and a ±0.005 tolerance helper)**

```js
describe( 'calculateLoanSchedule', () => {
	test( 'annuity 150 000 €, 3,6 %, 25 v', () => {
		const s = calculateLoanSchedule( 150000, 3.6, 25, 'annuity' );
		expect( s ).toHaveLength( 300 );
		expect( s[ 0 ].payment ).toBeCloseTo( 759.0041, 4 );
		expect( s[ 0 ].interest ).toBeCloseTo( 450, 6 );
		expect( s[ 0 ].repayment ).toBeCloseTo( 309.0041, 4 );
		expect( s[ 0 ].balance ).toBeCloseTo( 149690.9959, 4 );
		expect( s[ 299 ].balance ).toBe( 0 );
		expect( sum( s, 'repayment' ) ).toBeCloseTo( 150000, 6 );
		expect( sum( s, 'interest' ) ).toBeCloseTo( 77701.2206, 3 );
	} );
	test( 'straight 150 000 €, 3,6 %, 25 v', () => {
		const s = calculateLoanSchedule( 150000, 3.6, 25, 'straight' );
		expect( s[ 0 ].payment ).toBeCloseTo( 950, 6 );
		expect( s[ 299 ].payment ).toBeCloseTo( 501.5, 6 );
		expect( sum( s, 'interest' ) ).toBeCloseTo( 67725, 4 );
		expect( s[ 299 ].balance ).toBe( 0 );
	} );
	test( 'OP check: 100 000 €, 4,15 %, 25 v', () =>
		expect( calculateLoanSchedule( 100000, 4.15, 25, 'annuity' )[ 0 ].payment ).toBeCloseTo( 536.1543, 4 ) );
	test( '0 % rate, both methods: payment 1000 every month', () => { /* 12000, 0, 1 → 12 rows, payment 1000, interest 0 */ } );
	test( 'vanishing rate 1e-12 is finite and ≈ loan / n', () => { /* 12000, 1e-12, 1, annuity → payment ≈ 1000 */ } );
	test( '40 years gives 480 rows ending at 0', () => { /* 150000, 3.6, 40, both methods */ } );
	test( 'no loan → []', () => expect( calculateLoanSchedule( 0, 3.6, 25, 'annuity' ) ).toEqual( [] ) );
	test( 'missing inputs → null', () => {
		expect( calculateLoanSchedule( 1000, null, 25, 'annuity' ) ).toBeNull();
		expect( calculateLoanSchedule( 1000, 3.6, 0, 'annuity' ) ).toBeNull();
		expect( calculateLoanSchedule( 1000, 3.6, 25, 'fixed' ) ).toBeNull();
	} );
} );

describe( 'calculateAnnualPercentageRate', () => {
	const apr = ( loan, rate, years, fee, monthly ) =>
		calculateAnnualPercentageRate( loan, calculateLoanSchedule( loan, rate, years, 'annuity' ), fee, monthly );
	test( 'no fees = effective rate', () => expect( apr( 150000, 3.6, 25, 0, 0 ) ).toBeCloseTo( 3.66, 2 ) );
	test( 'defaults', () => expect( apr( 150000, 3.6, 25, 400, 5 ) ).toBeCloseTo( 3.7497, 3 ) );
	test( 'straight defaults', () => { /* straight schedule, 400, 5 → 3.7609 ±0.001 */ } );
	test( 'OP example', () => expect( apr( 170000, 3.891, 20, 680, 5 ) ).toBeCloseTo( 4.067, 2 ) );
	test( 'Danske example', () => expect( apr( 170000, 3.943, 25, 680, 2.7 ) ).toBeCloseTo( 4.0847, 3 ) );
	test( '0 % and no fees → 0', () => expect( apr( 12000, 0, 1, 0, 0 ) ).toBeCloseTo( 0, 6 ) );
	test( 'fee ≥ loan → null', () => expect( apr( 300, 3.6, 1, 400, 0 ) ).toBeNull() );
	test( 'empty schedule → null', () => expect( calculateAnnualPercentageRate( 0, [], 0, 0 ) ).toBeNull() );
} );
```

(`sum( rows, key )` is a two-line local helper in each test file.)

- [ ] **Step 2: Run, expect FAIL** — `npm run test:unit --workspace=plugins/ketunkoti-features -- investment` (not a function) and `npx wp-env run tests-cli wp eval-file wp-content/plugins/ketunkoti-features/tests/php/test-investment.php` (undefined function).

- [ ] **Step 3: Implement both twins.** Schedule: nominal monthly rate `rate / 100 / 12`, n = years × 12; annuity payment via the existing `calculate_annuity_payment()` / `calculateAnnuityPayment()`; straight repayment `loan / n`; on the last row set balance to `max( 0, balance )` and to exactly `0` when `abs( balance ) < 1e-6`. APR: solve with bisection, identical in both languages so results match:

```
net = loan − setupFee;  if net <= 0 or schedule empty → null
f(i) = Σ (row.payment + monthlyFee) / (1 + i)^row.month − net
lo = 0, hi = 1; repeat 200 times: mid = (lo + hi) / 2; if f(mid) > 0 then lo = mid else hi = mid
return ((1 + (lo + hi) / 2)^12 − 1) × 100
```

- [ ] **Step 4: Run both test commands, expect PASS** (Jest green; PHP "All checks passed.").

---

### Task 2: Shared URL helpers (refactor, investment calculator unchanged)

**Files:**
- Create: `plugins/ketunkoti-blocks/src/shared/share-url.js`, `plugins/ketunkoti-blocks/src/shared/share-url.test.js`, `plugins/ketunkoti-blocks/includes/query-fields.php`
- Modify: `plugins/ketunkoti-blocks/src/blocks/investment-calculator/url.js` (`buildShareUrl` delegates), `plugins/ketunkoti-blocks/includes/investment-calculator.php` (`get_investment_fields_from_query()` delegates), `plugins/ketunkoti-blocks/ketunkoti-blocks.php` (require `includes/query-fields.php` before the calculators)

**Interfaces:**
- Produces (JS): `buildUrlWithParams( href: string, params: Array<[string, string]> ): string` — sets every pair on `new URL( href )`, keeps other params, drops the hash. `toQueryPairs( fields, queryKeys, methodValues ): Array<[string, string]>` — generic form of investment `toQueryParams` (`method` mapped through `methodValues`, unknown → `''`, others `String( value ?? '' )`).
- Produces (PHP, namespace `Ketunkoti\Blocks`): `get_fields_from_query( array $query, array $defaults, array $query_keys, array $query_methods ): array` — the body of today's `get_investment_fields_from_query()`, parameterised.
- Investment `toQueryParams`, `buildShareUrl( href, fields )` and `get_investment_fields_from_query( $query )` keep their signatures and become one-line wrappers.

- [ ] **Step 1: Write `share-url.test.js`**: `buildUrlWithParams( 'https://x.fi/s/?a=1#top', [ [ 'b', '2' ] ] )` → `'https://x.fi/s/?a=1&b=2'`; an existing key is overwritten; `toQueryPairs( { method: 'zz', n: undefined }, { n: 'n', method: 'm' }, { annuity: 'a' } )` → `[ [ 'n', '' ], [ 'm', '' ] ]`.
- [ ] **Step 2: Run, expect FAIL** — `npm run test:unit --workspace=plugins/ketunkoti-blocks -- share-url`.
- [ ] **Step 3: Implement the shared helpers and switch the investment wrappers to them.**
- [ ] **Step 4: Run, expect PASS** — `npm run test:unit --workspace=plugins/ketunkoti-blocks` (all, investment `url.test.js` included) and `npx wp-env run tests-cli wp eval-file wp-content/plugins/ketunkoti-blocks/tests/php/test-investment-calculator.php`.

---

### Task 3: Loan calculator layer twins (fields, URL, results)

**Files:**
- Create: `plugins/ketunkoti-blocks/includes/loan-calculator.php` (require it in `ketunkoti-blocks.php`)
- Create: `plugins/ketunkoti-blocks/src/blocks/loan-calculator/calculator.js`, `calculator.test.js`, `url.js`, `url.test.js`
- Test: `plugins/ketunkoti-blocks/tests/php/test-loan-calculator.php` (copy the header, `check()` and exit-code footer of `test-investment-calculator.php`; mirrors both JS test files)

**Interfaces:**
- Consumes: Task 1 schedule/APR twins; Task 2 `get_fields_from_query`, `toQueryPairs`, `buildUrlWithParams`; existing `parse_decimal`/`parseDecimal`, `format_euros`/`formatEuros`, `CALCULATOR_DASH`/`DASH`, `get_default_interest_rate()`, `format_field_number()`.
- Produces (PHP): `get_loan_defaults(): array`, `get_loan_fields_from_query( array $query ): array`, `get_loan_messages(): array`, `calculate_loan_results( array $fields ): array`. Constants `LOAN_QUERY_KEYS`, `LOAN_QUERY_METHODS`, `LOAN_STRESS_RATE = 6.0`.
- Produces (JS): `calculateLoanResults( fields, formatNumber, messages = DEFAULT_MESSAGES )`, `DEFAULT_MESSAGES`, `STRESS_RATE = 6`; `url.js`: `QUERY_KEYS`, `METHOD_QUERY_VALUES`, `buildShareUrl( href, fields )`.
- Results shape (both twins, all strings):
  `{ paymentLabel, monthlyPayment, lastPayment, monthlyTotal, totalPaid, totalInterest, totalFees, apr, paymentCount, stressLabel, stress, schedule: [ { year, paid, repayment, interest, balance, months: [ { month, payment, repayment, interest, balance } ] } ], notice }`
  `lastPayment` is `''` for annuity; `stress` is `''` when hidden; `month` is the running number 1…n; `notice` is `''` when all is well.
- Messages (exact copy): `loanAmount` "Syötä lainan määrä.", `loan` "Syötä korko ja laina-aika.", `paymentAnnuity` "Kuukausierä", `paymentStraight` "Ensimmäinen erä", `stressAnnuity` "Kuukausierä 6 %:n korolla", `stressStraight` "Ensimmäinen erä 6 %:n korolla", `linkCopied` "Linkki kopioitu.", `linkCopyFailed` "Kopiointi ei onnistunut. Kopioi linkki osoiteriviltä."

- [ ] **Step 1: Write the failing tests** (`n` = U+00A0; fields `{ loanAmount: '150000', years: '25', rate: '3.6', method: 'annuity', setupFee: '400', monthlyFee: '5' }`):

```js
test( 'annuity defaults', () => {
	const r = calculateLoanResults( fields, formatNumber );
	expect( r ).toMatchObject( {
		paymentLabel: 'Kuukausierä', monthlyPayment: `759,00${ n }€/kk`, lastPayment: '',
		monthlyTotal: `764,00${ n }€/kk`, totalPaid: `229${ n }601${ n }€`, totalInterest: `77${ n }701${ n }€`,
		totalFees: `1${ n }900${ n }€`, apr: `3,75${ n }%`, paymentCount: '300',
		stressLabel: 'Kuukausierä 6 %:n korolla', stress: `966,45${ n }€/kk`, notice: '',
	} );
	expect( r.schedule ).toHaveLength( 25 );
	expect( r.schedule[ 0 ] ).toMatchObject( { year: '1', paid: `9${ n }108${ n }€`, repayment: `3${ n }770${ n }€`, interest: `5${ n }338${ n }€`, balance: `146${ n }230${ n }€` } );
	expect( r.schedule[ 0 ].months[ 0 ] ).toEqual( { month: '1', payment: `759,00${ n }€`, repayment: `309,00${ n }€`, interest: `450,00${ n }€`, balance: `149${ n }691,00${ n }€` } );
	expect( r.schedule[ 2 ].months[ 0 ].month ).toBe( '25' );
} );
test( 'straight defaults', () => expect( calculateLoanResults( { ...fields, method: 'straight' }, formatNumber ) ).toMatchObject( {
	paymentLabel: 'Ensimmäinen erä', monthlyPayment: `950,00${ n }€/kk`, lastPayment: `501,50${ n }€/kk`,
	monthlyTotal: `955,00${ n }€/kk`, totalPaid: `219${ n }625${ n }€`, totalInterest: `67${ n }725${ n }€`,
	apr: `3,76${ n }%`, stressLabel: 'Ensimmäinen erä 6 %:n korolla', stress: `1${ n }250,00${ n }€/kk`,
} ) );
test( 'stress hidden at 6 %', () => expect( calculateLoanResults( { ...fields, rate: '6' }, formatNumber ).stress ).toBe( '' ) );
test( 'empty fees count as 0', () => { /* setupFee '', monthlyFee '' → totalFees `0${ n }€`, monthlyTotal `759,00${ n }€/kk`, apr `3,66${ n }%` */ } );
test( 'fee ≥ loan → apr dash, rest shown', () => { /* loanAmount '300', years '1' → apr '—', monthlyPayment not '—' */ } );
test.each( [ [ 'loanAmount', '', 'Syötä lainan määrä.' ], [ 'rate', '', 'Syötä korko ja laina-aika.' ], [ 'years', '0', 'Syötä korko ja laina-aika.' ], [ 'years', '41', 'Syötä korko ja laina-aika.' ], [ 'years', '2.5', 'Syötä korko ja laina-aika.' ] ] )(
	'missing %s=%s', ( key, value, notice ) => { /* every scalar result '—' (lastPayment/stress ''), schedule [], notice as given */ } );
test( 'loan 0 → zeros, empty schedule, apr dash', () => { /* monthlyPayment `0,00${ n }€/kk`, schedule [], apr '—' */ } );
```

`url.test.js` / PHP query checks: `get_loan_fields_from_query( [] )` = defaults; `[ 'laina' => '200000', 'lyhennys' => 'tasalyhennys', 'lainakorko' => '3,89' ]` → `loanAmount '200000'`, `method 'straight'`, `rate '3.89'`; `[ 'korko' => '5', 'tapa' => 'tasaera', 'laina' => 'abc', 'lyhennys' => 'x' ]` → defaults; `[ 'toimitus' => '' ]` → `setupFee ''`; `buildShareUrl( 'https://ketunkoti.fi/laina/?korko=5', fields )` keeps `korko=5` and writes all six loan params in `QUERY_KEYS` order.

- [ ] **Step 2: Run, expect FAIL** — `npm run test:unit --workspace=plugins/ketunkoti-blocks -- loan-calculator` and `npx wp-env run tests-cli wp eval-file wp-content/plugins/ketunkoti-blocks/tests/php/test-loan-calculator.php`.
- [ ] **Step 3: Implement both twins.** Validation order: loanAmount (`undefined`/`null` or < 0 → `loanAmount` notice), then rate missing or years not an integer in 1–40 → `loan` notice. Year rows sum the year's 12 months (balance = last month's). Stress uses `calculate_loan_schedule( loan, 6, years, method )[0].payment` when rate < 6. APR formatted as `formatNumber( apr, 2 ) + NBSP + '%'` (PHP: `number_format_i18n` + `normalise_formatted_number`).
- [ ] **Step 4: Run both, expect PASS.**

---

### Task 4: The block

**Files:**
- Create in `plugins/ketunkoti-blocks/src/blocks/loan-calculator/`: `block.json`, `index.js`, `edit.js`, `render.php`, `view.js`, `style.scss`
- Test: `plugins/ketunkoti-blocks/tests/php/test-loan-calculator.php` (add a render check)

**Interfaces:**
- Consumes: Task 3 PHP functions and JS `calculateLoanResults`, `buildShareUrl`.
- `block.json`: name `ketunkoti/loan-calculator`, title "Lainalaskuri", category `ketunkoti`, icon `calculator`, keywords `[ "laina", "asuntolaina", "kuukausierä", "laskuri" ]`, `example: {}`, supports `html: false`, `interactivity: true`, `align: [ "wide" ]`, same script/style/render keys as `investment-calculator/block.json`. `index.js`, `edit.js` as in investment calculator.
- Context: `{ fields, results, copyStatus: '', expandedYears: [] }`. Server state: `wp_interactivity_state( 'ketunkoti/loan-calculator', [ 'messages' => get_loan_messages(), 'isYearExpanded' => false ] )`.
- Store actions: `preventSubmit` (withSyncEvent), `update( event )` (as investment, using `calculateLoanResults`; slider and number field share `name`, so one action keeps both in sync), `copyLink()` (as investment), `toggleYear()` (adds/removes `getContext().year.year` in `context.expandedYears`). Getter `state.isYearExpanded` reads `getContext().year.year` against `expandedYears`.

- [ ] **Step 1: Add a failing render check to the PHP test**: `do_blocks( '<!-- wp:ketunkoti/loan-calculator /-->' )` contains `759,00` , contains 25 `<tbody` year groups, contains `aria-expanded="false"`, and with `$_GET = [ 'laina' => '100000', 'lainakorko' => '4.15' ]` contains `536,15`.
- [ ] **Step 2: Run, expect FAIL** (block not registered) — `npm run build --workspace=plugins/ketunkoti-blocks`, then the PHP test command.
- [ ] **Step 3: Implement `render.php`, `view.js`, `style.scss`.** Markup follows `investment-calculator/render.php` (form + summary grid, BEM `loan-calculator__*`, `aria-live="polite"` around results). Specifics:
  - Years and rate: `<input type="range">` (years 1–40 step 1; rate 0–10 step 0.05) plus `<input type="number">` (years `min=1 max=40 step=1`; rate `min=0 step=0.01`), both `name` = field, both labelled (range label may be `screen-reader-text`).
  - Headline `dl`: dt bound to `results.paymentLabel`; monthly payment; last payment row `hidden` when `''`; "Kuukaudessa yhteensä"; "Maksat yhteensä". Details `dl`: "Korot yhteensä", "Kulut yhteensä", "Todellinen vuosikorko", "Maksuerien lukumäärä". Stress row: dt `results.stressLabel`, hidden when `stress` is `''`.
  - Schedule `<table>` with `<caption>Maksusuunnitelma</caption>`, header row: Vuosi / Maksettu / Lyhennykset / Korot / Lainaa jäljellä. `<template data-wp-each--year="context.results.schedule" data-wp-each-key="context.year.year">` renders one `<tbody>` per year: year row with a `<button type="button" aria-expanded aria-controls>` (bound to `state.isYearExpanded`, controls the tbody's bound id) showing "Vuosi N", then a nested `<template data-wp-each--month="context.year.months">` rendering month rows (kk, erä, lyhennys, korko, lainaa jäljellä) with `data-wp-bind--hidden="!state.isYearExpanded"`. Month column headers appear as a visually hidden or first month-row header as the builder sees fit.
  - Note paragraph, Finnish, site's dry tone, stating: the figures are indicative, the rate is assumed constant for the whole term, the bank's offer decides.
  - Copy link button and `role="status"` paragraph as in the investment calculator.
- [ ] **Step 4: Build and run, expect PASS** — `npm run build --workspace=plugins/ketunkoti-blocks`, PHP test command, `npm run test:unit --workspace=plugins/ketunkoti-blocks`.
- [ ] **Step 5: Browser check on a local test page** (add the block to a draft page in wp-env): first paint equals hydrated paint; typing in the number field moves the slider and vice versa; switching to tasalyhennys shows the last payment row and changes labels; rate 6 hides the stress row; a year opens and closes with Enter/Space and `aria-expanded` flips; the URL updates and a copied link reproduces the calculation; no console warnings; mobile width: the schedule table scrolls horizontally rather than overflowing the page.

---

### Task 5: Final verification

- [ ] **Step 1:** `npm run test:unit --workspace=plugins/ketunkoti-features` and `--workspace=plugins/ketunkoti-blocks`: all green.
- [ ] **Step 2:** All PHP test files of both plugins via `npx wp-env run tests-cli wp eval-file ...`: "All checks passed." in each.
- [ ] **Step 3:** Ask Sami whether to run `npm run lint` (JS + PHP); run and fix if yes.
