# T11 Review — Record screen endpoints

- **Diff:** `git diff develop...feature/T11` (commit `8c2991f`)
- **Context:** `tasks/T11.md`, `spec.md` HU-2/3/5/8 and their CA, RN-6, RN-9, §8.1, `.ai/docs/architecture/{controllers,resources,inertia,dtos}.md`, T10 review (precision rules)
- **Reviewer:** ponytail-review (read-only; no code changed)
- **Load assumed:** single owner, PWA (online form now; offline sync later sends the same endpoint), SQLite, app timezone `America/Caracas`.

## What this change does

Makes Anotar the authenticated home (`/` → `RecordExpenseController`). It sends categories, payment methods, today's rate (fetched on demand), the last known rate only when today's is missing, and an optional `proposedRate` for a `date` query (RN-6). `POST /expenses` validates with `StoreExpenseRequest`: it converts comma decimals, enforces 2/4 decimal precision, rejects future dates and ignores `amount_usd`. It then calls `CreateExpenseAction` and redirects back with a flash. It turns `RateUnavailableException` into a generic `exchange_rate` validation error. The starter `dashboard`/`welcome` pages are removed, and navigation, layouts and tests point to the new home.

## Spec conformance

| Spec                                                                               | Status                                                                                    |
| ---------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------- |
| CA-2.1 / 2.2 / 2.5 via HTTP (VES, USD, `amount_usd` ignored)                       | OK — `StoreExpenseTest`                                                                   |
| CA-2.4 / CA-3.2 invalid input → `assertInvalid`                                    | OK — dataset                                                                              |
| CA-2.6 redirect to Anotar + flash                                                  | OK                                                                                        |
| CA-5.4 future date rejected / CA-5.5 no date → today + today's rate                | OK (see issue 1 for non-plain dates)                                                      |
| CA-8.2 both down → `todayRate = null`, `lastKnownRate` with value and date, no row | OK                                                                                        |
| CA-8.5 no raw third-party error                                                    | OK — the fetchers only log; `RateUnavailableException` → fixed Spanish message            |
| RN-6 `proposedRate` Saturday → Friday                                              | OK                                                                                        |
| T10 carry-over: `decimal:0,2` amount, `decimal:0,4` rate after comma normalization | OK — `StoreExpenseRequest.php:31,39`                                                      |
| T08 note: today resolver at most once per request                                  | OK — only inside the `todayRate` closure; partial reloads of `proposedRate` do not run it |

`vendor/bin/pest tests/Feature/Expense` → 29 passed.

### Decisions you asked about

1. **Resource `data` wrapper** — consistent with `inertia.md`'s `orders.data` example. OK. T12 must read `categories.data` / `todayRate.data.rate`.
2. **Deleting `dashboard.tsx`, `welcome.tsx`, `DashboardTest.php`** — authorized and within T11's scope (`tasks/T11.md` lists removing `dashboard`). I found no leftover `dashboard` / `home()` references in `app/`, `routes/` or `resources/js/` (outside generated Wayfinder files). OK.
3. **Nav/layout/test updates to the new home** — consistent. OK.
4. **Dropping the `trait.unused` ignore in `phpstan.neon`** — correct now that `ValidatesAndTransforms` is used. Leaving it would turn into an "unmatched ignore" error. OK.
5. **`lastKnownRate` re-queries the DB instead of memoizing `todayRate`** — correct, because Inertia evaluates the prop closures in array order, so `todayRate` (which may insert today's row) runs first. The one consequence: a partial reload that asks only for `lastKnownRate` does not try to fetch today. That is acceptable and keeps the T08 "once per request" rule. OK.

## Issues

1. **minor — An ISO datetime in `spent_on` is accepted and can store the wrong day** (`app/Http/Requests/Expense/StoreExpenseRequest.php:35` and `:63`; same parse in `RecordExpenseController.php:57`)
    - **What this is:** `spent_on` is validated with `date` + `before_or_equal:today`, then turned into a date with `Date::parse(...)->toDateString()`.
    - **Problem:** The `date` rule accepts full datetimes, and `Date::parse` keeps the string's own timezone instead of Caracas. I reproduced it with the validator at `2026-12-11 21:00` Caracas: `spent_on = "2026-12-11T01:00:00.000Z"` passes validation and is stored as `2026-12-11`. For the owner that moment was **Dec 10, 21:00**, so it was stored one day late (§8.1 says "today" and months are Caracas days). A JS client that sends `new Date().toISOString()` (common in an offline queue, RN-7) would hit this every evening after 20:00. It would also get an "after today" rejection for "now".
    - **Fix:** Make the contract a plain local date: `'spent_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today']`. Then `Date::parse` only ever sees `Y-m-d`, which is read in the app timezone. In `proposedRate()`, apply the same check (`Date::createFromFormat('!Y-m-d', $date)`, or return `null` when it does not match). Add one dataset row to the validation test: `'datetime with timezone' => ['spent_on', ['spent_on' => '2026-12-05T01:00:00.000Z']]`.
    - **If we skip it:** It is safe while the frontend always sends `YYYY-MM-DD`, but nothing enforces that. One `toISOString()` in T12/T19 silently moves evening expenses to the next day and into the wrong month total.

No blocker or major issues.

## Verdict

Ship after fix 1 (one rule change + one test row), or before T12 at the latest, since T12 sets the client's date format.

**Not checked:** did not run `composer qa`, `npm run types` or `npm run build` (the author reports them green). I did not review the visual changes in the nav/auth layouts beyond the route references.
