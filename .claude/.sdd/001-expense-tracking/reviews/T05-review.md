# T05 Review — ExchangeRate model and effective rate by date

- **Diff:** `git diff develop...feature/T05` (commit `474a589`)
- **Context:** `tasks/T05.md`, `spec.md` §3.3, RN-5, RN-6, CA-5.1, CA-5.3, CA-5.5
- **Reviewer:** ponytail-review (read-only; no code changed)
- **Load assumed:** single owner, SQLite (`database.default = sqlite`; tests use in-memory SQLite per `phpunit.xml:29-30`).

## What this change does

Adds the `exchange_rates` table (unique `date`, `rate` decimal(15,4), `source` string), the final `ExchangeRate` model with `date` / `decimal:4` / `RateSource` casts, and `ExchangeRateBuilder` with `effectiveOn()` (latest rate on or before a date), `latestKnown()` and `between()`. Includes a factory with `bcv()` / `fallback()` states and 6 feature tests.

## Spec conformance

| Spec          | Requirement                                                      | Status                                                                                                                               |
| ------------- | ---------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------ |
| §3.3          | `date` unique, `rate` decimal(15,4), `source` bcv\|fallback      | OK at schema level — migration `:18-20`                                                                                              |
| CA-5.1        | Saturday with no rate → Friday's rate + source                   | OK — test `ExchangeRateBuilderTest.php:9-17`                                                                                         |
| CA-5.3        | date before every rate → `null`                                  | OK — test `:26-30`                                                                                                                   |
| RN-6          | rate with `date ≤ spent_on` (**including the same day**)         | **FAILS on SQLite** — see issue 1                                                                                                    |
| T04 deviation | tests in `tests/Feature/Models/` instead of `tests/Unit/Models/` | Accepted. `tests/Pest.php` only binds `TestCase` + `RefreshDatabase` to `Feature`, so DB-backed scope tests cannot run under `Unit`. |

## Issues

1. **blocker — Same-day rate is never found** (`app/Models/ExchangeRate.php:40`, consumed by `app/Models/Builders/ExchangeRateBuilder.php:18` and `:28`)
    - **What this is:** `effectiveOn($date)` must return the rate whose `date` is on or before `$date`. RN-6 says `date ≤ spent_on`.
    - **Problem:** The plain `'date'` cast makes Eloquent store dates with the model's full datetime format, so SQLite (which has no real DATE type) stores `2026-12-04 00:00:00`. The builder compares against `'2026-12-04'` as text, and `'2026-12-04 00:00:00' <= '2026-12-04'` is false. Reproduced with an in-memory SQLite probe against this branch's migration and model:
        ```
        stored: 2026-12-04 00:00:00
        effectiveOn same day: NULL
        between ending same day: 0
        ```
        Consequences: today's cached rate is never proposed (breaks CA-5.5 and RN-6 — it falls back to yesterday's or to "manual required"); `between()` drops the last day of the range (T14 rate map); any later "is there an `ExchangeRate` for today?" check (RN-5) will miss the cached row, call BCV again and then hit the unique index on insert.
    - **Fix:** Store date-only values: change the cast to `'date' => 'date:Y-m-d'` (verified on this Laravel version: it stores `2026-12-04` and the `<=` comparison then works). One line, no builder change, keeps the index usable (unlike switching to `whereDate`).
    - **Test to add (why the suite missed it):** No test queries the exact day of a stored rate. Add one for `effectiveOn` on the same day (expect that rate), and make `between()`'s range end on a stored date (expect it included). Both fail today and pass after the fix.
    - **If we skip it:** Every expense entered on a day with a cached rate gets the previous day's rate, `amount_usd` is wrong, and RN-5 refetching will crash on the unique `date` index.

No other issues.

## Verdict

Fix 1 first, then ship.

**Not checked:** did not run `composer qa` / the test suite (read-only review). Behaviour on MySQL/PostgreSQL (a real DATE column truncates the time, so the bug is SQLite-specific — which is what this project uses in both app and tests).
