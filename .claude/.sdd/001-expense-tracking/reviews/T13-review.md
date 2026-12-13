# T13 Review — Date and rate override on the record screen

- **Diff:** `git diff develop...feature/T13` (commit `4cebb71`)
- **Context:** `tasks/T13.md`, `spec.md` HU-5, HU-8, RN-6, CA-5.1–5.5, CA-8.2, CA-8.3, T12 review fixes
- **Reviewer:** ponytail-review (read-only; no code changed)
- **Load assumed:** single owner on a phone, often on a slow mobile network.

## What this change does

Moves the date out of the form into a bottom `Sheet` opened by a calendar icon (HU-5: "without getting in the way"). The Sheet shows the date picker (max today), the proposed rate for that date with its source (partial reload of `proposedRate`), and a manual-rate toggle with a comma-friendly input. The "no rate" notice is now its own component (`NoRateNotice`); the last-known option appears only for today (T12 fix kept). `Guardar` is disabled while there is no resolved rate, or while manual mode has an empty rate (CA-5.3). There are 4 new browser tests, and the T12 test now drives the Sheet.

## Spec conformance

| Spec                                                                       | Status                                                                                                         |
| -------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- |
| CA-5.1 Saturday → Friday's rate with source, saved with it                 | OK — browser test                                                                                              |
| CA-5.2 manual from the Sheet → `rate_source = manual`                      | OK — browser test                                                                                              |
| CA-5.3 date before every rate → manual required                            | OK — `missingRate` / `missingManualRate` disable save; browser test checks disabled, then enabled after typing |
| CA-5.4 no future date                                                      | OK — `max={localToday()}` in the Sheet; the backend rejects it (T11)                                           |
| CA-5.5 untouched calendar → today + today's rate                           | OK — default state unchanged                                                                                   |
| CA-8.2 / CA-8.3 notice with both options, each saves with the right source | OK — last-known browser test asserts the original source                                                       |
| T12 fixes (reset to auto on date change, label by `quote.date`)            | Kept                                                                                                           |

## Issues

1. **minor — A server rate error is invisible outside manual mode, and a slow `proposedRate` reload opens a window for it** (`resources/js/pages/expenses/record.tsx:52-57`, `:144`; `onDateChange` `:61-66`)
    - **What this is:** `errors.exchange_rate` is now rendered only inside the manual-mode block (`:144`). Before T13 it was also rendered in the "no rate" branch, and that one was removed. Meanwhile `quote` for a past date is `proposedRate`, which keeps the **previous** date's value until the partial reload returns.
    - **Problem:** Concrete case on a slow connection: the owner picks D1 (it has a rate), then D2 (before every stored rate), closes the Sheet and taps Guardar before the reload finishes. `quote` is still D1's, so `missingRate` is false and the button is enabled. The form posts `rate_mode = auto` for D2. The server answers with the T11 `RateUnavailableException` error on `exchange_rate`, and nothing shows it, because the mode is not manual. The tap seems to do nothing. In the same window, the header shows "Tasa del D1" and an estimate based on D1's rate under "Fecha: D2".
    - **Fix:** (a) Render `<InputError message={errors.exchange_rate} />` once in the header, outside the `manualMode` block, so every rate error is visible. (b) Treat a pending reload as "no rate yet": in `onDateChange`, pass `onStart: () => setLoadingRate(true), onFinish: () => setLoadingRate(false)` to `router.reload`, and add `loadingRate` to the `disabled` condition. One `useState` and two callbacks.
    - **If we skip it:** Rare, but when it happens the owner sees a dead button and a wrong estimate, with no hint why.

2. **minor (lean) — Two manual-rate inputs and two toggles for the same state, and duplicate `sourceLabels`** (`record.tsx:130-154` vs `date-rate-sheet.tsx:86-112`; `sourceLabels` in `record.tsx` and `date-rate-sheet.tsx:28-32`)
    - **Problem:** Manual mode now renders a rate input both in the header and in the Sheet, bound to the same `exchange_rate`, each with its own "Usar tasa manual / Volver a la tasa automática" button. That is two code paths and two UIs to keep consistent. The source-label map is copied in two files, so a new source or a label change must be made twice.
    - **Fix:** Keep the manual input only in the Sheet, which is the place HU-5 defines for overriding. In the header, keep just the rate line and the (now unconditional) `InputError` from fix 1, and let "Escribir tasa manual" in `NoRateNotice` open the Sheet or switch the mode. Move `sourceLabels` to one place (for example `lib/money.ts` or `types/expenses.ts`) and import it in both. Net deletion of about 25 lines.

3. **minor (test) — A fixed `wait(1)` to dodge the Radix close animation** (`tests/Browser/RecordExpenseTest.php`, the `->wait(1)` added at the end of the Sheet cycle)
    - **Problem:** A fixed sleep adds 1 s to every run. It is still a race on a slower CI machine, where the animation may take longer, so it can flake. It can also hide a real re-open bug.
    - **Fix:** Wait for state instead of time: assert the Sheet content is gone before re-opening (for example `->assertMissing('[data-test="sheet-close"]')`, or the plugin's equivalent "not visible" assertion), then click the trigger again.

No blocker or major issues.

## Verdict

Fix 1 (small, and it removes a silent failure). 2 and 3 can go in the same commit or be dropped consciously.

**Not checked:** I did not run the browser suite, `npm run types` or `npm run build` (reported green; QA 177/177). I did not check visual layout or a11y of the Sheet on real devices beyond the markup (it has a `SheetTitle`/`SheetDescription` and the trigger has an `aria-label`).
