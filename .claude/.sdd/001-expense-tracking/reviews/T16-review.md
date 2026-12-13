# T16 Review — Monthly summary

- **Diff:** `git diff develop...feature/T16` (commit `fcbd69b`)
- **Context:** `tasks/T16.md`, `spec.md` HU-4, RN-2, RN-9, CA-4.1–4.5, CA-T.4
- **Reviewer:** ponytail-review (read-only; no code changed)
- **Load assumed:** single owner; the real database always has the 9 seeded categories (T04).

## What this change does

Adds the Mes screen at `GET /month?month=YYYY-MM` (default: current month). `ExpenseBuilder::totalsByCategory()` sums the stored `amount_usd` per category in SQL (RN-2). The controller adds the month total, then walks the categories in seeder order and builds `{name, total, percentage}` for those that have expenses. The React page shows the big total, a stacked proportion bar, the per-category list, the CA-4.5 note, an empty state and a link to that month's Gastos. Mes is added to the nav.

## Spec conformance

| Spec                                                          | Status                                                |
| ------------------------------------------------------------- | ----------------------------------------------------- |
| CA-4.1 6.73 + 10.00 + 3.27 → `20,00`                          | OK in tests — but see issue 1 for real data           |
| CA-4.2 per-category total and proportion                      | OK in tests — same caveat                             |
| CA-4.3 a new rate does not change a closed month              | OK — totals read only the stored `amount_usd`; tested |
| CA-4.4 empty month → `0,00` + empty state, **without errors** | **FAILS with seeded categories** — issue 1            |
| CA-4.5 explanatory note                                       | OK                                                    |

## Issues

1. **blocker — `/month` returns 500 whenever any category has no expenses that month** (`app/Http/Controllers/Expense/MonthSummaryController.php:30`)
    - **What this is:** `$row = $totals[$category->id];` reads the per-category totals by key, for every category in the table.
    - **Problem:** `Collection::offsetGet()` is a plain `$this->items[$key]` (`Collections/Collection.php:2003-2006`). A category with no expenses in the month has no key, so PHP raises "Undefined array key", and Laravel turns that into an `ErrorException`. The `=== null` check on the next line is never reached. In the real app all 9 seeded categories always exist, so almost every month breaks, **including the empty month (CA-4.4 "sin errores")**. I reproduced it with an in-memory SQLite DB, `CategorySeeder` and one expense in "Mercado":
        ```
        2026-11 => HTTP 500 ErrorException: Undefined array key 2
        2026-10 => HTTP 500 ErrorException: Undefined array key 1
        ```
        The tests miss it because each test creates only the categories that have expenses, never the seeded set.
    - **Fix:** `$row = $totals->get($category->id);` — `get()` returns `null` for a missing key, so the existing `null` check works. One line.
    - **Test to add:** In `MonthSummaryTest`, `$this->seed(CategorySeeder::class)` in the CA-4.1 and CA-4.4 tests (or a dedicated test "a category without expenses is omitted"). It fails with the 500 today and passes after the fix.
    - **If we skip it:** The Mes screen does not work in production.

2. **minor (lean) — The month total is a second query that can drift from the list** (`MonthSummaryController.php:23`)
    - **Problem:** `total` is computed with a separate `SUM` over the same rows that `totalsByCategory()` already summed. That is two queries for one number. Each side rounds on its own (SQLite stores the decimals as REAL), so the big total and the sum of the shown category totals can in principle differ by 0.01.
    - **Fix:** Derive it from the per-category totals: `$total = number_format($totals->sum(fn ($row) => (float) $row->total), 2, '.', '');` (or `bcadd` over the 2-dp strings for exactness), and drop the extra query. The total then always equals the sum of what is listed.

3. **minor — Percentages are shown with a dot decimal** (`resources/js/pages/expenses/month.tsx` list item, `{category.percentage}% ·`)
    - **Problem:** A value like `33.33` renders as `33.33%`, while every other number on the screen uses the Venezuelan comma (RN-9; CA-T.4's spirit). That is inconsistent on the same row (`33.33% · 6,73 $`).
    - **Fix:** Format with the existing Intl approach, for example a `formatVePercent` in `lib/money.ts` (`es-VE`, max 2 decimals) used in the list and in the bar's `title`. Leave the CSS `width` numeric.

## Verdict

Fix 1 first (one line plus seeding the categories in the test). 2 and 3 are small and can go in the same commit.

**Not checked:** I did not run `composer qa`, `npm run types` or `npm run build` (reported green). I did not check the bar's colours or contrast visually.
