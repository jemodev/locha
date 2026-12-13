# T10 Review — Create expense action (with rate resolution)

- **Diff:** `git diff develop...feature/T10` (commit `f973ef5`)
- **Context:** `tasks/T10.md`, `tasks/T11.md` (its boundary), `spec.md` §3.2, §3.3, RN-1, RN-5, RN-6, RN-7, CA-5.1–5.3, CA-8.3, CA-10.3, CA-10.4
- **Reviewer:** ponytail-review (read-only; no code changed)
- **Load assumed:** single owner, PWA with offline sync (RN-7) that can replay the same `client_uuid`; SQLite.

## What this change does

`ResolveExpenseRateAction` turns a `RateMode` into a `RateQuoteData`:

- **manual:** returns the given rate with `source = manual`.
- **last_known:** returns the newest stored rate and keeps its source.
- **auto:** for today, calls `ResolveTodayExchangeRateAction` once. Otherwise, or when today cannot be fetched, it uses `effectiveOn(spent_on)` (RN-6). It throws `RateUnavailableException` when there is no rate.

`CreateExpenseAction` returns the existing expense untouched for a known `client_uuid` (CA-10.3). Otherwise it resolves the rate, computes `amount_usd` with `ExpenseAmountService` (T09) and inserts with `createOrFirst`, so a concurrent replay returns the winner (T08 lesson).

## Spec conformance

| Spec             | Requirement                                                                    | Status                                                                                                        |
| ---------------- | ------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------- |
| CA-10.3 / RN-7   | same `client_uuid` twice → one `Expense`, the second call returns it unchanged | OK — early return + `createOrFirst` on the unique `client_uuid` covers both sequential and concurrent replays |
| CA-5.1 / CA-10.4 | auto, past date → RN-6 effective rate with its source, no HTTP                 | OK — tested                                                                                                   |
| CA-5.2           | manual → `rate_source = manual`, `amount_usd` with that rate                   | OK — tested                                                                                                   |
| CA-5.3           | auto with no effective rate → `RateUnavailableException`                       | OK — tested, for both today and a past date                                                                   |
| CA-8.3           | last_known keeps the original rate and source                                  | OK — tested                                                                                                   |
| RN-1             | snapshot stored once, existing expense never modified on replay                | OK                                                                                                            |
| RN-3             | USD stored at face value, rate kept as reference                               | OK — tested                                                                                                   |
| T08 note         | today's resolver called at most once per request                               | OK — one call, only when `spent_on` is today                                                                  |

Auto mode for today with both sources down falls back to `effectiveOn(today)`, which is the last known rate with its source. That is RN-6 applied to today, and it matches what RN-7 requires for offline sync (CA-10.4). The online "choose last known or manual" prompt (CA-8.2) stays the frontend's job: it must send `last_known` / `manual` in that state.

`vendor/bin/pest tests/Unit/Actions` → 40 passed (15 new).

## Issues

1. **minor — Stored amount/rate can differ from the values used for `amount_usd`** (`app/Actions/Expense/CreateExpenseAction.php:33-37`; boundary rule in `tasks/T11.md:10`)
    - **What this is:** The action stores `amount` and `exchange_rate` exactly as received and computes `amount_usd` from those same raw strings.
    - **Problem:** Eloquent's `decimal:N` cast rounds only on read (`HasAttributes::asDecimal`); it does not round on write. SQLite's `decimal` column also stores whatever it gets. T11's planned rules check `> 0` but not the number of decimals. Concrete case: a manual rate `36,12345` passes validation, is stored as `36.12345`, read and shown as `36,1235`, while `amount_usd` was computed from `36.12345`. The same happens for an amount like `245,605`. Then the stored snapshot (RN-1) and what the owner sees do not agree, and recomputing from the shown values can differ by 0.01.
    - **Fix:** Enforce the spec precision at the trust boundary, in T11's `StoreExpenseRequest` (after comma normalization): `amount` → `decimal:0,2`, `exchange_rate` → `decimal:0,4`. No change to T10 code is needed. Mirror the same rules in T17's update request.
    - **If we skip it:** Occasional 0.01 mismatches between the shown rate × amount and the stored `amount_usd`, and decimal values in the CSV (T-export) that do not match the screen.

No blocker or major issues.

## Verdict

Ship T10 as is. Carry fix 1 into T11 (and T17) validation rules.

**Not checked:** did not run `composer qa` (only `tests/Unit/Actions`). The translation of `RateUnavailableException` / `InvalidArgumentException` into validation errors is T11's scope; T11 must make sure neither reaches the owner raw (CA-8.5).
