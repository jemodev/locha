# T14 Review — Monthly expenses list

- **Diff:** `git diff develop...feature/T14` (commit `7180d77`)
- **Context:** `tasks/T14.md`, `spec.md` Pantalla 2, RN-6, CA-T.1, CA-T.2, CA-T.4
- **Reviewer:** ponytail-review (read-only; no code changed)
- **Load assumed:** single owner, tens to low hundreds of expenses per month.

## What this change does

Adds the Gastos screen at `GET /expenses?month=YYYY-MM`. The default is the current month; the month is validated with `date_format:Y-m`. The controller loads the month's expenses with their category, newest first with an `id` tie-break. It builds `dayRates`, a map from each day that has expenses to the effective rate for that day (RN-6). It needs only two queries: the last rate before the 1st plus the month's rates. Each day is then resolved in memory, so there is no N+1. `ExpenseResource` exposes the snapshot fields, the payment method label and `paid_in_usd`. The React page groups by day (newest first), shows the day's rate in each group header, a "PAGADO EN $" badge, prev/next month links (Wayfinder) and an empty state. Gastos is added to the sidebar and header nav.

## Spec conformance

| Spec                                                                                     | Status                                                                                                                                                     |
| ---------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------- |
| CA-T.1 grouped by day, newest first, effective rate in each header, "PAGADO EN $" on USD | OK — `recentFirst()` + `Map` keeps insertion order; weekend and pre-month rate cases tested                                                                |
| CA-T.2 month navigation, current month by default                                        | OK — `prevMonth`/`nextMonth` from `startOfMonth`, so no Jan-31 overflow; default tested                                                                    |
| Empty month → empty state                                                                | OK — tested + `data-test="empty-month"`                                                                                                                    |
| CA-T.4 Venezuelan format                                                                 | OK — `formatVeAmount` / `formatVeRate`                                                                                                                     |
| RN-6 day rate = newest `date ≤ day`                                                      | OK — `effectiveOn(last day of previous month)` + `between(month)` covers every day of the month; string compare on `Y-m-d` is correct with the T05 storage |
| Invalid `month` (`2026-13`, garbage, full date) → validation                             | OK — `date_format` checks the round trip, so `2026-13` does not overflow to `2027-01`                                                                      |

`vendor/bin/pest tests/Feature/Expense/IndexExpenseTest.php` → 9 passed, 95 assertions.

`new CategoryResource($this->whenLoaded('category'))` is safe: Laravel drops a resource wrapping a missing value. `dayRates` serializes as `[]` when empty, and the page only indexes it by key, so that is harmless.

## Issues

**No blocker or major issues.** One optional lean note:

1. **minor (lean) — The rate list is sorted again although it is already in order** (`app/Http/Controllers/Expense/ExpenseController.php:47-50`)
    - **Problem:** `between()` already returns the month's rates ordered by `date` ascending (T05). The pre-month rate is strictly earlier than all of them. So `[$beforeMonth, ...$monthRates]` is already sorted, and `->sortBy(...)->values()` is dead work that a reader must check to trust. In the same method, `->copy()` on a `CarbonImmutable` is unnecessary (`:45`, `:48`, and `:31-32` in `index`).
    - **Fix:** Drop the `sortBy(...)->values()` lines and the `copy()` calls. About 3 lines less, no behaviour change; the existing weekend/pre-month tests keep guarding it.

## Verdict

Ship. Item 1 is optional.

**Not checked:** I did not run `composer qa`, `npm run types` or `npm run build` (reported green). `nextMonth` lets the owner page into future (empty) months. The spec does not forbid it, so I did not treat it as an issue. The CSV button (Pantalla 2, "always visible") arrives with the export task, not T14.
