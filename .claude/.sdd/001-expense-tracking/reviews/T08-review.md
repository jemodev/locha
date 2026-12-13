# T08 Review — Resolve today's rate on demand

- **Diff:** `git diff develop...feature/T08` (commits `a6888d6` BCV parser fix, `1ff5623` feature)
- **Context:** `tasks/T08.md`, `spec.md` RN-5, CA-8.1, CA-8.2, CA-8.4
- **Reviewer:** ponytail-review (read-only; no code changed)
- **Load assumed:** single owner, but a PWA: more than one tab or device, plus RN-7 offline sync that can send several requests at once when the connection comes back.

## What this change does

`ResolveTodayExchangeRateAction` returns today's rate (Caracas date) as a `RateQuoteData` DTO. If an `ExchangeRate` exists for today it returns it with no HTTP call. Otherwise it tries BCV, then DolarApi (`source = fallback`), stores the result and returns it. If both fail it returns `null` and stores nothing. The extra commit fixes the BCV regex so it accepts `<strong class="strong-tb">`, which the live page uses, and updates the fixture to the real markup.

## Spec conformance

| Spec           | Requirement                                                     | Status                                                                                                            |
| -------------- | --------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| CA-8.4         | cached today → zero HTTP                                        | OK — test with `Http::assertNothingSent()`                                                                        |
| CA-8.1         | BCV 5xx/connection + DolarApi ok → today cached with `fallback` | OK — dataset covers both failure kinds                                                                            |
| CA-8.2         | both fail → `null`, no row                                      | OK — `assertDatabaseCount('exchange_rates', 0)`                                                                   |
| RN-5           | one external fetch per day                                      | OK — second call sends nothing (`assertSentCount(1)`); BCV success does not call DolarApi                         |
| RN-5 / §8.1    | "today" in `America/Caracas`                                    | OK — `now()` uses the app timezone set in T03; lookup by `Y-m-d` string matches the `date:Y-m-d` storage from T05 |
| BCV parser fix | `<strong[^>]*>`                                                 | OK — minimal change, still anchored by the T07 boundary lookarounds; fixture now mirrors the live structure       |

`vendor/bin/pest tests/Unit/Actions/Rates` → 22 passed.

## Issues

1. **minor — Two first-of-day requests at the same time crash with a raw 500** (`app/Actions/Rates/ResolveTodayExchangeRateAction.php:41-45`)
    - **What this is:** The action reads today's row, and if it is missing, fetches and then inserts. `exchange_rates.date` is unique (T05).
    - **Problem:** This is a check-then-write race. Concrete case: the owner reconnects and RN-7 sync sends two pending expenses at once, or two tabs open Anotar at the same time, before today's rate is cached. Both requests see no row, both fetch, and the second `create()` hits the unique index. The result is an uncaught `UniqueConstraintViolationException` (a 500) instead of the rate that is now in the table. Rare at this load, but the failure is a hard error on the main screen.
    - **Fix:** Let Eloquent handle the collision. Replace the `create([...])` with `ExchangeRate::query()->createOrFirst(['date' => $today->toDateString()], ['rate' => $rate, 'source' => $source])`. Laravel's `createOrFirst` (`Eloquent/Builder.php:771-777`) catches the unique violation and returns the row the other request stored. One statement changes and there is no new code. The loser's fetched value is dropped, which is correct: the first stored rate is the day's rate.
    - **If we skip it:** Now and then, the first sync or page load of the day fails with a server error and has to be retried.

No blocker or major issues.

## Notes (not issues)

- While both sources are down, every call retries both of them, by design (CA-8.2 forbids storing a row). With the T07 timeouts (10 s + 5 s connect per source), one Anotar load can wait about 30 s in that state. This is acceptable per spec; remember it when T09+ decides where this action is called (avoid calling it more than once per request).

## Verdict

Ship after fix 1, or accept it explicitly as a known limit for a single-owner app.

**Not checked:** did not run `composer qa` (only `tests/Unit/Actions/Rates`). I did not re-check the live BCV / DolarApi responses; I relied on the author's live check (BCV 200 `939,32330000`, DolarApi `promedio` 939.3233).
