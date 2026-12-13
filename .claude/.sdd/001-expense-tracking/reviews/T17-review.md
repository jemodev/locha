# T17 Review — Edit expense

- **Diff:** `git diff develop...feature/T17` (commit `3f242e3`)
- **Context:** `tasks/T17.md`, `spec.md` HU-6, RN-1, RN-5, RN-6, CA-6.1–6.4, §8.3, T10/T11/T12/T13 review carry-overs
- **Reviewer:** ponytail-review (read-only; no code changed)
- **Load assumed:** single owner.

## What this change does

Adds `GET /expenses/{expense}/edit` and `PUT /expenses/{expense}`. The Store and Update requests share their rules, comma normalization and DTO helpers through `ValidatesExpenseFields`, so the T10 precision rules and the T11 `date_format` rule now apply to both. `UpdateExpenseAction` picks the rate:

- `manual` / `last_known` go through `ResolveExpenseRateAction`;
- `auto` with a changed date resolves the effective rate (RN-6);
- `auto` with the same date keeps the stored `exchange_rate` / `rate_source`.

It then recomputes `amount_usd` with `ExpenseAmountService` and updates only that row. The controller maps `RateUnavailableException` to the same generic `exchange_rate` error, flashes a toast and redirects to the expense's month in Gastos. `edit.tsx` reuses `DateRateSheet` and the new shared `ExpenseFields`. It starts in `auto`, shows the stored rate until the date changes, and does not offer "last known" (consistent with the T12 fix). Gastos gets an Editar link per row.

## Spec conformance

| Spec                                                                    | Status                                                                                                                                |
| ----------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------- |
| CA-6.1 245,60 VES, manual 40,0000 → `6.14`, `manual`                    | OK — tested                                                                                                                           |
| CA-6.2 date change → effective rate proposed, recomputed on save        | OK — partial reload of `proposedRate` with the T13 `loadingRate` guard; server re-resolves; tested (see issue 2 for the "today" edge) |
| CA-6.3 no other expense changes                                         | OK — single-row `update`; tested                                                                                                      |
| CA-6.4 amount/currency/etc. edits recompute with the expense's own rate | OK — tested                                                                                                                           |
| §8.3 every field editable                                               | OK                                                                                                                                    |
| RN-1 snapshot recomputed only on edit of that expense                   | OK                                                                                                                                    |
| Shared rules without duplication (task requirement)                     | OK — `StoreExpenseRequest` shrank to `...$this->expenseRules()` + `client_uuid`                                                       |

Tests: `UpdateExpenseActionTest` + `UpdateExpenseTest` → 13/14 pass locally. The one failure is **environmental**: `ViteException: Unable to locate file in Vite manifest: resources/js/pages/expenses/edit.tsx`. My checkout's `public/build` is stale; it comes from a build on another branch. The author reports QA 205/205 after `npm run build`, so this is not a code finding.

## Issues

1. **minor — An update without `spent_on` silently moves the expense to today** (`app/Http/Requests/Expense/Concerns/ValidatesExpenseFields.php:29` and `:83-88`, used by `UpdateExpenseRequest`)
    - **What this is:** The shared rule is `'spent_on' => ['nullable', …]`, and `spentOnDate()` falls back to `now()`. That default is right for **creating** (CA-5.5: untouched calendar → today).
    - **Problem:** For **updating**, a missing `spent_on` is not "today". Concrete case: any `PUT /expenses/{id}` without `spent_on` (a future client, a script, a bug in the form) passes validation. The expense is moved to today and, because the date "changed", its rate is re-resolved, so a past expense gets today's `amount_usd`. That is an RN-1 snapshot change nobody asked for. Today's `edit.tsx` always sends the date, so it is latent.
    - **Fix:** In `UpdateExpenseRequest::rules()`, override that one key: `return [...$this->expenseRules(), 'spent_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']];`. Add a validation dataset row "missing spent_on" → `assertInvalid(['spent_on'])`.

2. **minor — Moving an expense to today can save a different rate than the one shown** (`resources/js/pages/expenses/edit.tsx:44-49` with `app/Http/Concerns/ResolvesExpenseFormProps.php:20-36` and `UpdateExpenseAction.php:47-48`)
    - **Problem:** When the new date is today, the page shows `proposedRate`, which is `effectiveOn(today)` from the DB only, with no fetch. On save, `auto` goes through `ResolveExpenseRateAction`, which for today calls `ResolveTodayExchangeRateAction` and **fetches BCV/DolarApi** if today is not cached yet. Concrete case: the owner has not opened Anotar today and edits yesterday's expense to today. The screen proposes "Tasa del 2026-12-10: 36,5000", but the save fetches and stores today's 36,9000, and `amount_usd` differs from the estimate shown.
    - **Fix (smallest):** In the trait's `proposedRate()`, when the requested date is today, resolve it the same way the save will: inject `ResolveTodayExchangeRateAction` and use it for today. This is still at most once per request (the T08 rule), and only on that partial reload. Alternatively, accept it as a known limit and note it in the task. The save is still correct per RN-5; only the preview differs.

3. **minor (convention) — New base folder `app/Http/Concerns` without approval** (`app/Http/Concerns/ResolvesExpenseFormProps.php`)
    - **Problem:** `AGENTS.md` says "don't create new base folders without approval". `app/Http/Concerns/` is new on this branch (`app/Http/Requests/Concerns/` already existed). It also holds request-reading logic (`proposedRate` parses the query string) next to catalog builders.
    - **Fix:** Either confirm the folder with the owner, or move the trait under `app/Http/Controllers/Expense/Concerns/` (it is used only by the two Expense controllers). No behaviour change.

No blocker or major issues.

## Verdict

Ship after 1 (one rule override plus a test row). Decide 2 (fix or accept as a known limit) and 3 (approve or move).

**Not checked:** I did not run `npm run build` / `npm run types` (that would overwrite build artifacts in my checkout; reported green by the author). I reviewed `expense-fields.tsx` and the `record.tsx` refactor only through the diff structure, not in a browser.
