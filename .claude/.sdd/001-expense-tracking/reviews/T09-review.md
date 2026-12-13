# T09 Review — Calculate USD amount

- **Diff:** `git diff develop...feature/T09` (commit `446ea5c`)
- **Context:** `tasks/T09.md`, `spec.md` RN-3, RN-4, CA-2.1, CA-2.2, CA-6.1, `.ai/docs/architecture/services.md`
- **Reviewer:** ponytail-review (read-only; no code changed)

## What this change does

Adds `ExpenseAmountService::usdAmount()`, the single place that computes `amount_usd`. For USD it returns the amount with 2 decimals (RN-3). For VES it divides by the rate at scale 8, then rounds half-up to 2 decimals (RN-4), using `BcMath\Number`, so no floats are involved. Six dataset tests cover the spec examples and rounding edges.

## Spec conformance

| Spec          | Case                                                          | Status                                                                                                                              |
| ------------- | ------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------- |
| CA-2.1        | 245.60 VES @ 36.5000 → `6.73`                                 | OK                                                                                                                                  |
| CA-6.1        | 245.60 VES @ 40.0000 → `6.14`                                 | OK                                                                                                                                  |
| CA-2.2 / RN-3 | 10 USD → `10.00`, rate ignored                                | OK                                                                                                                                  |
| RN-4          | half-up on exact `.xx5` (245.00 / 40 = 6.125 → `6.13`)        | OK — `Number::round()` defaults to `RoundingMode::HalfAwayFromZero`, which equals half-up for the positive amounts this app accepts |
| services.md   | `final readonly`, `app/Services/{Dominio}/`, `Service` suffix | OK                                                                                                                                  |

**Precision check:** dividing at scale 8 truncates, then rounding to 2 cannot flip a result. Truncation only lowers the quotient, and it can never push a true value at or above `.xx5` below `.xx500000`. So `div(…, 8)->round(2)` equals exact half-up of the true quotient.

`vendor/bin/pest tests/Unit/Services` → 6 passed.

## Issues

1. **minor — `composer.json` still allows PHP 8.3, but `BcMath\Number` exists only from PHP 8.4** (`composer.json:12`; used in `app/Services/Expense/ExpenseAmountService.php:8,18,24`)
    - **Problem:** The `BcMath\Number` class was added in PHP 8.4. `"php": "^8.3"` lets `composer install` succeed on an 8.3 server, and the first expense save then fails with `Class "BcMath\Number" not found`, a raw 500 on CA-2.1. Locally this is hidden because Herd runs PHP 8.5.
    - **Fix:** Raise the constraint to `"php": "^8.4"` (or `^8.5` to match the runtime in `AGENTS.md`), then run `composer update --lock`. One line, no code change. Same idea as the `ext-bcmath` fix in T07: let the install fail instead of production.

No blocker or major issues.

## Notes (not issues)

- `usdAmount()` throws `DivisionByZeroError` for a VES amount with rate `0`. That is fine as long as T10/T17 validate `exchange_rate > 0` (§3.2) before calling it. Make sure those FormRequests have that rule.
- `0.01 VES → 0.00 USD` is stored as `amount_usd = 0.00`. The spec has no lower bound on `amount_usd`, so this is correct as specified.

## Verdict

Ship after fix 1 (one line in `composer.json`).

**Not checked:** did not run `composer qa` (only `tests/Unit/Services`).
