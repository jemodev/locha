# T12 Review — Record expense screen (UI)

- **Diff:** `git diff develop...feature/T12` (commit `9f6cf01`)
- **Context:** `tasks/T12.md`, `spec.md` HU-2, HU-3, HU-5, HU-8, RN-6, RN-9, CA-2.3, CA-2.6, CA-3.1, CA-5.3, CA-8.2, CA-8.3, CA-T.4
- **Reviewer:** ponytail-review (read-only; no code changed)
- **Load assumed:** single owner on a phone in Venezuela; sometimes both rate sources are down.

## What this change does

Builds the Anotar screen:

- a rate header that is always visible, with a "no rate" state offering last known or manual (CA-8.2);
- a large amount input that accepts comma decimals, a Bs/$ toggle and a live USD estimate (`lib/money.ts`, visual only);
- 9 category buttons and 5 payment method buttons;
- a date input capped at today, which partially reloads `proposedRate` for past dates;
- `useForm` submit with a `client_uuid` from `crypto.randomUUID()`, kept on errors and regenerated after a successful save;
- reset and a toast after saving.

The controller now also sends `Inertia::flash('toast', …)`, because a plain session flash does not fire Inertia v3's flash event. Adds `pest-plugin-browser` + Playwright and a real browser test for the main flow.

## Spec conformance

| Spec                                                       | Status                                                                                                          |
| ---------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- |
| CA-2.3 live equivalent + rate always visible in the header | OK — browser test: `245,60` → `6,73`                                                                            |
| CA-3.1 9 category + 5 method buttons                       | OK — `assertCount` in the browser test                                                                          |
| CA-2.6 clean form with today's date + confirmation         | OK — `reset()` + new uuid + `spent_on = today`; toast asserted                                                  |
| CA-T.4 / RN-9 Venezuelan format, comma input               | OK — `Intl` `es-VE`, `parseVeNumber` matches the server's normalization                                         |
| RN-7 idempotency groundwork                                | OK — `client_uuid` survives validation/network errors and changes only `onSuccess`, so a retry cannot duplicate |
| T11 contract (`data` wrapper, `YYYY-MM-DD` dates)          | OK — `types/expenses.ts`, `localToday()` builds `YYYY-MM-DD`                                                    |

The browser test passes, as reported (QA 172/172).

## Issues

1. **minor — "Use last known rate" bypasses RN-6 and CA-5.3 for past dates** (`resources/js/pages/expenses/record.tsx:58-64` and `:118-134`)
    - **What this is:** `lastKnownRate` arrives whenever today's rate is missing (CA-8.2). The "Usar última tasa" button is shown whenever `quote === null`, for any date. Changing the date does not reset `rate_mode`.
    - **Problem:** Two concrete cases while both sources are down today:
      (a) The owner picks a date before every stored rate. `proposedRate` is `null`, so the button appears. Clicking it saves with the **newest** stored rate. CA-5.3 says that date requires a manual rate.
      (b) The owner clicks "Usar última tasa" for today, then changes the date to last week. `rate_mode` stays `last_known`, so the expense is saved with the newest rate instead of that date's effective rate (RN-6: "changing the date proposes the effective rate for that date").
    - **Fix:** In `onDateChange`, go back to auto unless the owner typed a manual rate: `if (data.rate_mode === 'last_known') setData('rate_mode', 'auto');`. Show the last-known button only for today: `{isToday && lastKnownRate !== null && (…)}`. Two small edits, no new state.
    - **If we skip it:** On a day with no sources, back-dated expenses can be stored with the wrong rate, so `amount_usd` and the month total are wrong.

2. **minor — The header calls the last known rate "Tasa de hoy"** (`resources/js/pages/expenses/record.tsx:88`)
    - **Problem:** The label is chosen by `isToday` (the form's date), not by the quote's date. In the CA-8.2 case the owner clicks "Usar última tasa: 36,5000 Bs/$ del 2026-12-10". The header then shows "Tasa de hoy: 36,5000 Bs/$ · BCV", which hides that it is yesterday's rate. CA-8.2 asks to show the value **and date** of the last known rate.
    - **Fix:** Label from the quote itself: `quote.date === localToday() ? 'Tasa de hoy' : \`Tasa del ${quote.date}\``.

3. **minor — Playwright is not actually pinned** (`package.json:54`)
    - **Problem:** You fixed Playwright at 1.63.0 because 1.66 kills `run-server` when stdin closes, but `package.json` says `"^1.63.0"`, which allows 1.66. Today only `package-lock.json` holds it at 1.63.0. Any `npm update`, a lock regeneration or a dependency bot will move it to the broken version, and the browser suite will fail in a confusing way.
    - **Fix:** `"playwright": "1.63.0"` (exact), with the reason in the commit message. One character change.

4. **minor (lean) — Two flash messages for one event** (`app/Http/Controllers/Expense/StoreExpenseController.php:27-29`)
    - **Problem:** `Inertia::flash('toast', …)` is now what the UI shows. `->with('status', 'Gasto guardado.')` is kept only because `StoreExpenseTest.php:38` asserts `assertSessionHas('status')`. That means two copies of the same message to keep in sync, one of them unused by the app.
    - **Fix:** Drop `->with('status', …)`. In the test, assert the Inertia flash instead (for example `$response->assertSessionHas('inertia.flash_data.toast')` or the plugin's flash assertion — check the key the installed `inertia-laravel` version uses).

No blocker or major issues.

## Verdict

Fix 1 and 2 (both small, both about showing or saving the right rate). 3 and 4 can go in the same commit.

**Not checked:**

- I did not run the browser suite or `npm run types` / `npm run build` (reported green).
- The new `Browser` testsuite now runs inside `composer test` / `composer qa`, so any CI must have Playwright browsers installed (`npx playwright install`). I did not check the CI config.
- `localToday()` uses the device timezone. That is correct for an owner in Venezuela, but it diverges from the server's Caracas "today" if the phone is set to another zone.
