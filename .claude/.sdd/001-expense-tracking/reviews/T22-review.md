# T22 Review — Offline expense queue

- **Diff:** `git diff develop...feature/T22` (commit `39bfdd0`)
- **Context:** `tasks/T22.md`, `spec.md` HU-10, RN-6, RN-7, CA-10.1, CA-10.2, CA-10.5, CA-10.6, `reviews/T21-review.md` notes
- **Reviewer:** ponytail-review (read-only; no code changed)
- **Load assumed:** single owner on a phone with intermittent signal; a handful of queued expenses per offline period.

## What this change does

- **Queue:** `offline-queue.ts` keeps pending expenses in IndexedDB (`pendingExpenses`, keyed by `client_uuid`) plus the device's last known rate (`meta`).
- **Sync:** `use-offline-sync.ts` sends pending items one at a time to `POST /expenses/sync` (Wayfinder) with `Accept: application/json`, `X-Requested-With` and `X-XSRF-TOKEN`. 200/201 → remove. 422 → mark rejected, never retried. 401/419/5xx/network → stay pending, stop the loop. It syncs on mount, on the `online` event, and from a manual "retry" in the banner.
- **Record screen:** `record.tsx` queues the expense when offline or on an Inertia `onNetworkError`, shows an estimate using the device's last known rate, and confirms with a toast.
- **Banner and offline guards:** `offline-banner.tsx` shows "N gastos por sincronizar", the list with status/errors, and lets the owner dismiss rejected items. Mes, CSV, Editar and Borrar are disabled with "Requiere conexión" while offline.

## Spec conformance

| Spec                                                                                         | Status                                                        |
| -------------------------------------------------------------------------------------------- | ------------------------------------------------------------- |
| CA-10.1 offline save → IndexedDB with `client_uuid`, banner with count + list                | OK — browser test (2 queued, checks IndexedDB)                |
| CA-10.2 back online → sent automatically, accepted removed, counter drops                    | OK — browser test checks IndexedDB and DB                     |
| CA-10.5 422 → marked with the error, no retry loop                                           | OK — only `status === 'pending'` items are sent; browser test |
| CA-10.6 Editar, Borrar, Mes, CSV say they need a connection                                  | OK — browser test                                             |
| T21 notes: only 422 rejects; 401/419/5xx keep pending; JSON accept + XSRF header; sequential | All applied                                                   |

## Issues

1. **minor — Pending items are sent twice on page load** (`resources/js/hooks/use-offline-sync.ts:68-84` and the two mount effects `:164-185`)
    - **What this is:** `syncNow()` guards against a parallel run with `syncingRef`, but it sets `syncingRef.current = true` only **after** `await list()`. On mount, when the device is online and has pending items, two effects call `syncNow()`: the `online` effect immediately, and the init effect after its own `list()` + `getLastKnownRate()`.
    - **Problem:** Both calls pass the guard while the first is still awaiting `list()`. Both then walk the same pending items. Every pending expense is POSTed twice. The server's idempotency (T10/T21) keeps the data correct, so the second gets 200. But both runs count it as synced, so the owner sees the "N gastos sincronizados" toast twice, and `onSynced` reloads `monthTotals`/`recentExpenses` twice. React StrictMode in dev makes this even more likely.
    - **Fix:** Take the lock before the first `await`: set `syncingRef.current = true` right after the guard, and release it in `finally` (including the early "nothing pending" return). Then drop the `syncNow()` call from the init effect, because the `online` effect already runs on mount. About two lines.

2. **minor — A queued "last known" expense can be stored with a newer rate than RN-6/RN-7 allow** (`resources/js/pages/expenses/record.tsx`, `enqueueCurrentExpense` → `rate_mode: data.rate_mode`; sent as-is by `use-offline-sync.ts`)
    - **Problem:** RN-7: "al sincronizar, el servidor aplica RN-6 sobre `spent_on`, salvo que el owner haya escrito una tasa manual". If the owner chose "Usar última tasa" (both sources down, CA-8.3) and then the save fails on the network, the item is queued with `rate_mode = last_known`. On the server, `last_known` means `latestKnown()`, the newest stored rate **at sync time**, regardless of `spent_on`. Concrete case: an expense from Dec 11 is queued with last_known (it showed the Dec 10 rate) and synced on Dec 13, after the Dec 12–13 rates were cached. It is stored with the Dec 13 rate, not the Dec 10 one RN-6 gives for Dec 11. `amount_usd` changes silently.
    - **Fix:** When queuing, keep only the owner's manual choice: `rate_mode: data.rate_mode === 'manual' ? 'manual' : 'auto'`. On sync, `auto` applies RN-6 to `spent_on`, which is exactly RN-7, and for that day it returns the same last known rate the owner saw. Add one assertion to the offline browser test, or a small unit check on the payload.

No blocker or major issues.

## Verdict

Fix 1 and 2 (a few lines each). Then ship.

**Not checked:** I did not run the browser suite, `npm run types:check` or `npm run build` (reported green; QA 234/234).

- An expense queued after an `onNetworkError` while `navigator.onLine` stays `true` (Wi-Fi without internet) syncs only on the next mount, on an `online` event, or via the banner's manual retry. That matches CA-10.2's "al volver la conexión"; I note it as a known behaviour, not an issue.
- The IndexedDB queue is not cleared on logout. That is acceptable for the single-owner device (§8.4).
