# T04 Review — Category model and seeder

- **Diff:** `git diff develop...feature/T04` (commit `ae13ba6`)
- **Context:** `tasks/T04.md`, `spec.md` §3.1, CA-3.3, `.ai/docs/architecture/models.md`
- **Reviewer:** ponytail-review (read-only; no code changed)

## What this change does

Adds the `categories` table (`name` and `slug` unique, indexed `position`), the final `Category` model wired to a final `CategoryBuilder` with an `ordered()` scope, and its factory. `CategorySeeder` upserts the 9 spec categories by `slug`, so running it again does not duplicate rows. `DatabaseSeeder` now calls `CategorySeeder` before the owner early return, so categories get seeded even when the owner already exists.

## Spec conformance

| Spec      | Requirement                                                                               | Status                                                                                           |
| --------- | ----------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------ |
| §3.1      | `name` required + unique                                                                  | OK — `create_categories_table.php:18`                                                            |
| §3.1      | `slug` required + unique, derived from `name`                                             | OK — migration `:19`, `Str::slug($name)` in `CategorySeeder.php:37`                              |
| §3.1      | 9 categories, exact names/slugs, in order                                                 | OK — `CategorySeeder.php:23-33`, asserted name+slug+order in `CategorySeederTest.php:8-22`       |
| CA-3.3    | seeding twice does not duplicate                                                          | OK — `upsert(..., ['slug'], ...)` `CategorySeeder.php:41`, tested `CategorySeederTest.php:24-29` |
| T04       | `down()` symmetric                                                                        | OK — `dropIfExists('categories')`                                                                |
| models.md | Model and Builder `final`, `#[UseEloquentBuilder]`, `@property`, index on ORDER BY column | OK                                                                                               |

Ordering of the `DatabaseSeeder` call is correct: placed before `if (User::query()->exists()) return;`, so a re-seed on a database that already has the owner still syncs categories. The owner regression is covered (`DatabaseSeederTest.php:16-21`). Upsert updates `name`, `position`, `updated_at` but not `created_at` — correct.

## Issues

1. **minor — `ordered()` has no tiebreak** (`app/Models/Builders/CategoryBuilder.php:17`)
    - **Problem:** `position` is not unique, and `CategoryFactory` assigns `fake()->numberBetween(1, 1000)` (`database/factories/CategoryFactory.php:26`). Two factory-made categories can share a position; then `ordered()` returns them in an order the database is free to change, and any later test that asserts order on factory data can flake. Seeded data is unaffected (positions 1–9 are distinct).
    - **Fix:** `return $this->orderBy('position')->orderBy('id');` — one line, deterministic order everywhere.

No blocker or major issues.

## Verdict

Ship after (or alongside) fix 1 — it is minor and does not block T04's acceptance criteria.

**Not checked:** did not run `composer qa` / the test suite (read-only review); did not verify `upsert` behaviour on the production DB driver (conflict target `slug` is a unique index, so it is valid on SQLite, MySQL and PostgreSQL).
