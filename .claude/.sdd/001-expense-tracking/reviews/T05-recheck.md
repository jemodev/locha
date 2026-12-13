# T05 Recheck — Issue 1 (same-day rate not found)

- **Branch:** `feature/T05`, fix commit `6a8e0d2` (`fix(rates): store exchange rate dates as date-only values`)
- **Fix reviewed:** `app/Models/ExchangeRate.php:39` — `'date' => 'date'` → `'date' => 'date:Y-m-d'`. Only app change in the fix commit; the rest is `tests/Feature/Models/ExchangeRateBuilderTest.php`.

## SQLite probe (in-memory, this branch's migration + model, no repo changes)

| Check                                                             | Before fix            | After fix    |
| ----------------------------------------------------------------- | --------------------- | ------------ |
| Stored `date` value                                               | `2026-12-04 00:00:00` | `2026-12-04` |
| `effectiveOn(2026-12-04)` (same day)                              | `NULL`                | `'36.5000'`  |
| `effectiveOn(2026-12-05)` (next day, CA-5.1)                      | `'36.5000'`           | `'36.5000'`  |
| `effectiveOn(2026-12-03)` (before every rate, CA-5.3)             | `NULL`                | `NULL`       |
| `between(2026-12-01, 2026-12-04)` count (range end = stored date) | `0`                   | `1`          |
| `$rate->date` still a Carbon date                                 | —                     | `2026-12-04` |

## Tests

`vendor/bin/pest tests/Feature/Models/ExchangeRateBuilderTest.php` → 7 passed, 10 assertions.

## Result

Issue 1 is **resolved**. Same-day lookup and inclusive range end both work on SQLite; CA-5.1 and CA-5.3 behaviour is unchanged. No new issues found.
