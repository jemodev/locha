# T21 Review — Idempotent sync endpoint

- **Diff:** `git diff develop...feature/T21` (commit `1e1d31e`)
- **Context:** `tasks/T21.md`, `spec.md` RN-6, RN-7, CA-10.3–10.5, CA-8.5; T08/T10 reviews (race, idempotency)
- **Reviewer:** ponytail-review (read-only; no code changed)
- **Load assumed:** single owner; after a reconnect, the device queue sends a burst of pending expenses.

## What this change does

Adds `POST /expenses/sync`, a JSON endpoint (not Inertia) for the offline queue. It reuses `StoreExpenseRequest` (same rules, comma normalization, `Y-m-d` dates, 2/4 decimal precision) and `CreateExpenseAction` (an early return for a known `client_uuid` plus `createOrFirst` for races). It answers with an `ExpenseResource`: 201 when the row was created, 200 when the `client_uuid` already existed (`wasRecentlyCreated`). `RateUnavailableException` → 422 JSON with the generic message under `errors.exchange_rate`. Validation failures → Laravel's automatic 422 with field errors. The route sits in the `auth`+`verified` group.

## Spec conformance

| Spec                                                                                       | Status                                                                                                                                                                                                                     |
| ------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| CA-10.3 same `client_uuid` twice → one `Expense`, second response successful and unchanged | OK — 200 on replay; test sends a different amount the second time and asserts the stored row did not change. A concurrent replay also gets 200: `createOrFirst` returns the winner, whose `wasRecentlyCreated` is `false`. |
| CA-10.4 no manual rate → RN-6 on `spent_on`; manual → kept with `manual`                   | OK — both tested                                                                                                                                                                                                           |
| CA-10.5 invalid data → 422 with per-field errors (client marks it, no retry loop)          | OK on the server side — the shape is the standard Laravel `{message, errors}`                                                                                                                                              |
| CA-8.5 no raw third-party error                                                            | OK — generic message only                                                                                                                                                                                                  |
| No session → 401                                                                           | OK — tested with `postJson`                                                                                                                                                                                                |

`vendor/bin/pest tests/Feature/Expense/SyncExpenseTest.php` → 6 passed.

## Issues

1. **minor (lean) — The "no rate" message is now written in three controllers, in two shapes** (`app/Http/Controllers/Expense/SyncExpenseController.php:20-27`; same text in `StoreExpenseController.php:23` and `ExpenseController.php:66`)
    - **Problem:** Each controller catches `RateUnavailableException` and hand-writes the same Spanish sentence. The sync one also builds the 422 JSON body by hand. Changing the wording (or translating it) now means three edits, and the JSON shape is a copy of what Laravel already produces.
    - **Fix:** Use the same line as `StoreExpenseController`: `throw ValidationException::withMessages(['exchange_rate' => '…'])`. For a JSON request (`postJson` / `Accept: application/json`), Laravel renders exactly `{"message": …, "errors": {"exchange_rate": […]}}` with 422 by itself, so the hand-built `response()->json(...)` goes away. Better still, map it once in `bootstrap/app.php` (`$exceptions->map(RateUnavailableException::class, fn () => ValidationException::withMessages([...]))`) and delete the three try/catch blocks. Net deletion, same responses; the existing 422 tests keep guarding it.

No blocker or major issues.

## Notes for T22 (client queue) — not issues in T21

- **Not every 4xx is a "validation" rejection.** Only `422` should mark a pending item as failed (CA-10.5). `401` (session expired), `419` (CSRF/session token expired after a long offline period) and `5xx`/network errors must keep the item pending and retry later. Otherwise an expired session would turn every pending expense into a permanent error.
- **Send `Accept: application/json`** (and the `X-XSRF-TOKEN` header from the cookie) so auth failures come back as 401 JSON instead of a redirect to `/login`.
- **Send the queue one item at a time** (sequentially). When the sources are down, each item dated today may wait for both rate fetches (about 30 s, see T08 note) before falling back to RN-6. Parallel sends would multiply outbound calls without speeding anything up.

## Verdict

Ship. Item 1 is optional cleanup.

**Not checked:** I did not run `composer qa` (reported 231/231). CSRF on this route is enforced by the normal web middleware and skipped in tests (`runningUnitTests`). The real cookie/XSRF round trip is T22's browser test.
