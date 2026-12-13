# T03 Review — Domain enums and business timezone

- **Diff:** `git diff develop...feature/T03` (commit `e103290`)
- **Context:** `tasks/T03.md`, `spec.md` §3.2–3.5, §8.1
- **Reviewer:** ponytail-review (read-only; no code changed)

## What this change does

Adds three backed enums (`Currency`, `RateSource`, `PaymentMethod`) whose values fix the closed domain vocabulary of the expense spec, plus `PaymentMethod::label()` and `RateSource::isCacheable()`. Sets the app timezone to `America/Caracas` so "today" and month boundaries follow the business zone. Includes unit tests for both helpers and a feature test for the timezone.

## Spec conformance

| Spec                      | Requirement                                    | Status                                                                                                     |
| ------------------------- | ---------------------------------------------- | ---------------------------------------------------------------------------------------------------------- |
| §3.2 `currency`           | `VES` \| `USD`                                 | OK — `app/Enums/Currency.php:9-10`                                                                         |
| §3.2 / §3.5 `rate_source` | `bcv` \| `fallback` \| `manual`                | OK — `app/Enums/RateSource.php:9-11`                                                                       |
| §3.3 `source`             | only `bcv`/`fallback` stored in `ExchangeRate` | OK — `RateSource::isCacheable()` `app/Enums/RateSource.php:13-19`                                          |
| §3.4                      | 5 technical values + exact labels              | OK — `app/Enums/PaymentMethod.php:9-24`, labels match byte for byte (incl. `Pago móvil`, `USDT (Binance)`) |
| §8.1                      | business timezone `America/Caracas`            | OK — `config/app.php:70`                                                                                   |

T03 acceptance criteria: all met. Required tests (`PaymentMethodTest` dataset, `RateSourceTest`) present and cover every case. `match` without `default` means a new enum case fails static analysis / throws `UnhandledMatchError` instead of silently returning a wrong value — correct choice.

## Issues

**No issues found.** No blocker, major or minor findings.

## Notes (not issues, no action required for T03)

1. **Existing rows written under UTC.** Changing `config/app.php` timezone from `UTC` to `America/Caracas` means timestamps already stored (e.g. the owner row from T02's `owner:create`, sessions, password-reset tokens) will now be read as Caracas time, shifting them by 4 h. For a fresh, pre-production app this is harmless; if any production data already exists, be aware of it. Not verified: database driver / connection timezone settings (shell access to `config/database.php` and `phpunit.xml` was denied during review).
2. **`Currency` has no test.** It has no logic (two backed cases), so no test is needed; mentioned only for completeness.

## Verdict

Ship. Lean: nothing to remove.

**Not checked:** did not run `composer qa` / the test suite (read-only review); DB connection timezone config not inspected.
