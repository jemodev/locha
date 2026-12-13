# T20 Review — Installable PWA with offline shell

- **Diff:** `git diff develop...feature/T20` (commit `f6b1c72`)
- **Context:** `tasks/T20.md`, `spec.md` HU-9, CA-9.1–9.3, RN-7, CA-10.6 (offline scope), §8.4; built `public/sw.js` from the author's build on disk
- **Reviewer:** ponytail-review (read-only; no code changed)
- **Load assumed:** single owner, one phone, sometimes offline.

## What this change does

Adds `vite-plugin-pwa`, with:

- a manifest: Locha, `standalone`, `start_url: '/'`, 192/512 + maskable icons;
- a Workbox `generateSW` worker emitted at `/sw.js` with scope `/`, which precaches the Vite assets (with URLs remapped to `/build/assets/`) plus a `NetworkFirst` runtime cache (`pages`, 3 s timeout, 20 entries / 7 days) for **every navigation request**;
- `navigateFallback: null`, so the default `NavigationRoute` (pointing at a non-existent precached `index.html`) does not shadow the runtime route.

The SW is registered immediately from `app.tsx`. The Blade layout links the manifest and sets `theme-color`. A public `/manifest.webmanifest` route serves the built manifest, because the precache requests it at the root. Tests: a manifest/SW file test and a real offline browser test (online visit → SW controls → warm cache → offline → `/` still shows Anotar with categories).

## Spec conformance

| Spec                                                                                    | Status                                                                            |
| --------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------- |
| CA-9.1 valid manifest (name, icons, `standalone`, `start_url` → Anotar) + SW registered | OK — `ManifestTest` + `<link rel="manifest">` + `registerSW({ immediate: true })` |
| CA-9.2 Lighthouse installable                                                           | Manual, as planned in the task                                                    |
| CA-9.3 offline, the installed app opens Anotar from cache                               | OK — `OfflineShellTest` exercises the real SW offline                             |
| `.gitignore` of generated `sw.js` / `workbox-*.js`                                      | OK — build artifacts                                                              |

I confirmed against the built `public/sw.js`: the manifest is precached as `url:"manifest.webmanifest"`, relative to `/sw.js`, which is why the root route is needed. The navigation route is `request.mode === "navigate"` → `NetworkFirst({cacheName:"pages", networkTimeoutSeconds:3, …})`.

## Issues

1. **minor — Every page the owner visits, with their financial data, is stored offline and stays there after logout** (`vite.config.ts` `runtimeCaching[0].urlPattern`: `({ request }) => request.mode === 'navigate'`)
    - **What this is:** The runtime rule caches the HTML of **any** navigation, not only Anotar.
    - **Problem:** Inertia puts the page props as JSON inside that HTML. So `/expenses?month=…` (every expense of the month), `/month`, `/expenses/{id}/edit` and the settings pages (name, email) are written to the `pages` cache whenever they are visited. Two concrete effects:
      (a) After logout, with the phone offline, opening `/expenses` serves the cached list with no authentication check, so the money data is readable without the password (§8.4 protects access by authentication).
      (b) CA-10.6 says that offline "Editar, Borrar, Mes y CSV indican que requieren conexión". Instead, those pages open offline with stale data, which contradicts the offline scope T21 will build on.
    - **Fix:** Cache only what CA-9.3 asks for, the Anotar shell: `urlPattern: ({ request, url }) => request.mode === 'navigate' && url.pathname === '/'`. Other navigations then go straight to the network and fail offline, which is what CA-10.6 expects. One condition; no new code. Optionally also `caches.delete('pages')` on logout. The pattern change alone already keeps the expense list out of the cache.
    - **If we skip it:** Financial history persists on the device outside the login, and T21 has to undo offline behaviour it did not ask for.

2. **minor (lean) — A dead `modifyURLPrefix` entry hides why the root route exists** (`vite.config.ts` `workbox.modifyURLPrefix['manifest.webmanifest']`)
    - **Problem:** The built `sw.js` still precaches `url:"manifest.webmanifest"` (unchanged). The plugin adds the manifest entry outside the globbed files, so this mapping never applies. That is exactly why `routes/web.php` needs the `/manifest.webmanifest` route. The dead entry tells the next reader the opposite.
    - **Fix:** Delete that line, and put a one-line comment on the route: `// the generated SW precaches the manifest at the root (see vite.config.ts)`.

No blocker or major issues.

## Verdict

Fix 1 before T21 (one condition), so the offline scope matches CA-9.3/CA-10.6 and the expense list is not cached outside the login. Item 2 is optional.

**Not checked:** I did not run the browser suite or the build (I used the author's existing `public/sw.js` only to read the generated routes). Lighthouse (CA-9.2) is manual. iOS Safari install behaviour and `apple-touch-icon` rendering were not checked. I did not test how a cached opaque redirect behaves after logout.
