# T06 Review — Expense model

- **Diff:** `git diff develop...feature/T06` (commit `34cb33e`)
- **Context:** `tasks/T06.md`, `spec.md` §3.2, §8.4, RN-1, RN-2, RN-3, RN-4, `.ai/docs/architecture/models.md`
- **Reviewer:** ponytail-review (read-only; no code changed)
- **Load assumed:** single owner, SQLite (app and tests; `foreign_key_constraints = true`).

## What this change does

Adds the `expenses` table with the snapshot fields from §3.2 (amount, currency, rate, rate source, `amount_usd`), a restricted FK to `categories`, an indexed `spent_on` and a unique `client_uuid`. It adds no `user_id` (§8.4). Adds the final `Expense` model with enum/decimal casts and `spent_on` as `date:Y-m-d`, the `HasRelations` concern (`category()`), `Category::expenses()`, `ExpenseBuilder` (`inMonth`, `chronological`, `recentFirst`), and a factory whose `amount_usd` follows RN-3/RN-4.

## Spec conformance

| Spec          | Requirement                                                           | Status                                                                                                 |
| ------------- | --------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------ |
| §3.2          | `amount` / `amount_usd` decimal(15,2), `exchange_rate` decimal(15,4)  | OK — migration `:18-22`, casts `decimal:2` / `decimal:4` (`Expense.php:54-58`)                         |
| §3.2          | `currency`, `rate_source`, `payment_method` closed enums              | OK — enum casts `Expense.php:55-59`                                                                    |
| §3.2          | `category_id` FK, `notes` ≤ 500 nullable, `client_uuid` unique        | OK — migration `:23,26,27`                                                                             |
| §3.2 / §8.1   | `spent_on` date                                                       | OK — `date:Y-m-d` cast (T05 lesson applied), so `whereBetween` on `Y-m-d` strings is correct on SQLite |
| §8.4          | no `user_id`                                                          | OK                                                                                                     |
| T06 AC        | `inMonth(2026-11)` includes 1st and 30th, excludes 31-Oct and 1-Dec   | OK — `ExpenseBuilderTest.php:10-19`                                                                    |
| T06 AC        | duplicate `client_uuid` fails                                         | OK — `:41-45`                                                                                          |
| T06 AC        | deleting a category with expenses fails (FK restrict)                 | OK — `:47-51`; relies on SQLite FK enforcement, which is on                                            |
| T06           | `chronological()` / `recentFirst()` tie on `id`                       | OK — `ExpenseBuilder.php:27,32`, with tie-break tests `:21-39`                                         |
| models.md     | Model and Builder final, relations in `Concerns/Expense/HasRelations` | OK. `Category::expenses()` stays inline, which `models.md:5-6` allows for a small model                |
| Test location | `tests/Feature/Models/` instead of `tests/Unit/Models/`               | Accepted (same reason as T05: `Pest.php` binds DB only to `Feature`)                                   |

`vendor/bin/pest tests/Feature/Models` → 13 passed (includes T04/T05 model tests).

RN-1/RN-2 (immutable snapshot, totals over stored `amount_usd`) are not enforced at model level, and they do not need to be. The model stores `amount_usd` as a column, so later Actions are the place to compute it once. No model event recomputes it, which is the correct shape for RN-1.

## Issues

**No issues found.** No blocker, major or minor findings.

## Verdict

Ship.

**Not checked:** did not run `composer qa` (only the model test folder). The `decimal:2` / `decimal:4` casts do not enforce `> 0` or RN-4 half-up rounding; that belongs to the FormRequest/Action tasks, not T06.
