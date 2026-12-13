# T07 Review — Fetch rates from BCV and DolarApi

- **Diff:** `git diff develop...feature/T07` (commit `3a30039`)
- **Context:** `tasks/T07.md`, `spec.md` §3.5, RN-5, CA-8.1, CA-8.5, CA-T.5, `.ai/docs/architecture/external-services.md`
- **Reviewer:** ponytail-review (read-only; no code changed)
- **Load assumed:** single owner; at most one fetch per day per source (RN-5 cache, built in a later task).

## What this change does

Adds two HTTP adapters that return the official USD rate as a 4-decimal string, or `null` on any failure. They never throw to the caller and log a warning with context. `FetchBcvRateAction` scrapes `div#dolar > strong` from bcv.org.ve and converts the Venezuelan number format (comma decimal, 8 decimals). `FetchDolarApiRateAction` reads `promedio` from the DolarApi JSON. Both round half-up to 4 decimals with BcMath. URLs and timeouts come from `config/services.php`, and `env()` is used only there.

## Spec / convention conformance

| Requirement                                                 | Status                                                                                                                                                                                                                                                                                                                  |
| ----------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Correct response → `'36.5000'`, half-up from 8 decimals     | OK — `bcadd($rate, '0.00005', 4)` truncates at scale 4, which is exact half-up for positive values (guaranteed by the `> 0` check). Tested `36,50005000 → 36.5001`.                                                                                                                                                     |
| 5xx, `failedConnection()`, malformed → `null`, no exception | OK. I also checked the transport path: Laravel's `PendingRequest` (`:1122-1127`, `marshalTransportException`) turns every Guzzle `TransferException` into `ConnectionException`, including TLS errors (cURL 60, which Guzzle classes as a connect error). The single `catch (ConnectionException)` is therefore enough. |
| Explicit timeouts, read from config                         | OK — `timeout()` + `connectTimeout()` from `services.*`, matching `external-services.md:12,39-40`                                                                                                                                                                                                                       |
| `Factory` / `LoggerInterface` injected, no Facades          | OK                                                                                                                                                                                                                                                                                                                      |
| CA-8.5 raw error never reaches the owner                    | OK — errors only go to the log; the actions return `null`                                                                                                                                                                                                                                                               |
| CA-T.5 tests fake HTTP: ok / 5xx / connection failure       | OK — 14 tests, `assertSent` on URL; `vendor/bin/pest tests/Unit/Actions/Rates` → 14 passed                                                                                                                                                                                                                              |

## Issues

1. **minor — The BCV parser silently accepts a dot-decimal number as a huge rate** (`app/Actions/Rates/FetchBcvRateAction.php:48` and `:54`)
    - **What this is:** The regex captures `[0-9.,]+`, then every `.` is removed as a thousands separator and `,` becomes the decimal point.
    - **Problem:** If the BCV page ever renders the value with a dot decimal (for example `36.50000000`, or a different number of decimals), the dot is removed. The result is `3650000000`, which passes `is_numeric` and `> 0`, so it is returned as the rate and later cached for the whole day. Every VES expense would then get `amount_usd ≈ 0.00`. This is a scraper against third-party HTML, so "the format changed" is exactly the failure it must turn into `null`.
    - **Fix:** Accept only the Venezuelan format in the regex, so anything else falls into the existing "could not be parsed" branch: replace `([0-9.,]+)` with `(\d{1,3}(?:\.\d{3})*,\d+)`. Add one dataset row to the malformed test: `'dot decimal' => ['<div id="dolar"><strong>36.50000000</strong></div>']` → `null`.
    - **If we skip it:** A cosmetic change on bcv.org.ve stores a wrong rate for the day, with no error and no log.

2. **minor — `ext-bcmath` is used but not declared** (`composer.json:12`; used in `FetchBcvRateAction.php:54,64`, `FetchDolarApiRateAction.php:58`)
    - **Problem:** `bcadd` / `bccomp` need the bcmath extension. It is installed locally, but `composer.json` does not require it. On a server without bcmath, the call fails with `Error: Call to undefined function bcadd()`. That is not a `ConnectionException`, so it escapes the action as a raw 500 when the rate is needed.
    - **Fix:** Add `"ext-bcmath": "*"` to `require` in `composer.json`, so `composer install` refuses to deploy without it. One line, no code change.

No blocker or major issues.

## Verdict

Ship after fixing 1 and 2. Both are small; 1 protects stored data.

**Not checked:** I made no real request to bcv.org.ve or DolarApi (outside network, not authorized), so the fixture's match to the live HTML and the live DolarApi field are not confirmed. bcv.org.ve is known to have served an incomplete TLS chain at times. If it does, every BCV call becomes `null` (caught as `ConnectionException`), and DolarApi becomes the de facto source. Worth one manual check before T08. Timeouts are not asserted in tests (Laravel's `Request` does not expose them), as noted by the author.
