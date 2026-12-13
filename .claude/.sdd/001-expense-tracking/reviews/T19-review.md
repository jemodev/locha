# T19 Review — Desktop two-column layout

- **Diff:** `git diff develop...feature/T19` (commit `f972a47`)
- **Context:** `tasks/T19.md`, `spec.md` Pantalla 6, CA-T.3, `.ai/docs/architecture/services.md`, T08 "resolve today once per request" rule
- **Reviewer:** ponytail-review (read-only; no code changed)
- **Load assumed:** single owner; one month of expenses (tens to low hundreds of rows).

## What this change does

Extracts the per-category month summary from `MonthSummaryController` into `CategoryTotalsService::forMonth()`, which Mes and Anotar both use now, so the logic exists once. `RecordExpenseController` adds two deferred props for the current month: `monthTotals` (category totals) and `recentExpenses` (the month's expenses with their category, newest first, eager-loaded so there is no N+1). The UI factors out `category-totals.tsx` (bar + list, now also used by `month.tsx`) and `expenses-table.tsx` (Fecha / Renglón / Bs / Tasa / USD). `record.tsx` becomes a `lg:grid-cols-2` grid: form on the left, `<Deferred>` totals + table with skeletons on the right. Below `lg` it stacks.

## Spec conformance

| Spec                                                                                                       | Status                                                                                                                             |
| ---------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------- |
| CA-T.3 desktop: form left, category totals + table (Bs, rate, USD) right                                   | OK — `lg:grid-cols-2`; browser test checks 2 columns on desktop                                                                    |
| CA-T.3 below the breakpoint it stacks                                                                      | OK — browser test checks 1 column on mobile                                                                                        |
| Deferred props with skeleton                                                                               | OK — `Inertia::defer` + `<Deferred fallback>`; the feature test checks they are absent on first load and present on partial reload |
| No N+1                                                                                                     | OK — `with('category')`; totals are one grouped SQL query                                                                          |
| Reuse without duplication (task)                                                                           | OK — `month.tsx` and Mes use the same component and service; `MonthSummaryController` shrank by 24 lines                           |
| services.md (read logic used from several contexts → `final readonly` Service in `app/Services/{Dominio}`) | OK                                                                                                                                 |

I checked three things against the code:

- **The T08 rule holds.** The deferred partial reload asks only for `monthTotals` / `recentExpenses`, so the `todayRate` closure (which can call BCV) does not run a second time.
- **The data refreshes after saving.** `@inertiajs/core` runs `loadDeferredProps()` on every page response that lists deferred props (`dist/index.js:3568`, `:4133-4140`). That includes the redirect back to Anotar after a save, so the totals and the table show the new expense without a manual reload.
- **The T16 blocker fix moved over intact.** The service keeps `$totals->get(...)`, the single summed total and the percentages, and `MonthSummaryTest` still passes.

`vendor/bin/pest tests/Feature/Expense/RecordExpenseTest.php tests/Feature/Expense/MonthSummaryTest.php` → 16 passed.

## Issues

**No issues found.** No blocker, major or minor findings.

## Verdict

Ship.

**Not checked:** I did not run the browser suite, `npm run types` or `npm run build` (my `public/build` is stale; the author reports QA 223/223). Visual spacing of the two columns at intermediate widths was not reviewed.
