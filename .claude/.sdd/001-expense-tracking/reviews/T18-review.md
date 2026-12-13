# T18 Review — Delete expense

- **Diff:** `git diff develop...feature/T18` (commit `e3897a6`)
- **Context:** `tasks/T18.md`, `spec.md` HU-7, RN-10, CA-7.1–7.3
- **Reviewer:** ponytail-review (read-only; no code changed)
- **Load assumed:** single owner on a phone, often on a slow mobile network.

## What this change does

Adds `DELETE /expenses/{expense}`. `DeleteExpenseAction` hard-deletes the row (RN-10). The controller reads the month before deleting, flashes a "Gasto borrado." toast and redirects to that month's Gastos. On `edit.tsx`, a red `destructive` "Borrar" button at the end of the form opens a confirmation `Dialog`: "Cancelar" closes it without a request, and "Borrar definitivamente" calls `router.delete`.

## Spec conformance

| Spec                                                                  | Status                                                                                              |
| --------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------- |
| CA-7.1 confirmation; cancel keeps the expense                         | OK — `DialogClose` sends nothing; browser test                                                      |
| CA-7.2 removed from the DB, no longer counted in list, totals and CSV | OK — hard delete; feature test checks `totalsByCategory` and the CSV; browser test checks the toast |
| CA-7.3 button at the end, in red                                      | OK — last element of the form, `variant="destructive"` (visual criterion)                           |
| RN-10 physical delete after explicit confirmation                     | OK                                                                                                  |
| Auth / 404                                                            | OK — route group + model binding; tested                                                            |

`vendor/bin/pest tests/Feature/Expense/DeleteExpenseTest.php` → 4 passed. The browser tests were not run here (my `public/build` is stale, see the T17 review). The author reports them green.

Reading `$month` before `delete()` is correct and needed. Model attributes survive `delete()`, but taking the month first makes the intent obvious.

## Issues

1. **minor — A double tap on "Borrar definitivamente" ends in an error screen** (`resources/js/pages/expenses/edit.tsx:217-223`)
    - **What this is:** The confirm button calls `router.delete(...)` and stays enabled while the request is in flight.
    - **Problem:** On a slow connection the owner taps it twice. The first request deletes the expense and redirects. The second request reaches `DELETE /expenses/{id}` for a row that no longer exists, so model binding returns 404. Inertia then shows the 404 response (its error modal or error page) instead of the "Gasto borrado." toast. No data is lost, but the owner sees an error for a delete that succeeded and may think it failed.
    - **Fix:** Disable the button while the request runs, the same way "Guardar" uses `processing`: `const [deleting, setDeleting] = useState(false)`, pass `onStart: () => setDeleting(true), onFinish: () => setDeleting(false)` to `router.delete`, and set `disabled={deleting}` (optionally showing "Borrando…").

No blocker or major issues.

## Verdict

Ship. Fix 1 is a small UX guard and can go in the same commit or the next one.

**Not checked:** I did not run the browser suite, `npm run types` or `npm run build` (reported green; QA 220/220).
