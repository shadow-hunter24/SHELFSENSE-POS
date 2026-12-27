# Branding Revert Investigation Report

## Summary Answer

The revert-on-reload is caused entirely by **stale data in the SQLite database**, not by the service worker. The `company_settings` table in `data/stocktracker.sqlite` still holds `C F TRADING ENTERPRISE` as `company_name` and `assets/cf-trading-ent-logo.jpeg` as `company_logo`. Every time `owner.html` or `cashier.html` loads, it calls `api/company-settings.php` (unauthenticated GET), gets back those old values, and overwrites the ShelfSense defaults the HTML was written with.

The service workers do **not** cache `owner.html`, `cashier.html`, or any `.php` file — they explicitly let those through to the network — so the SW is not the cause of the revert. The "refresh fixes it" effect is a coincidence of timing: the first load reads the old DB values; a manual hard-refresh does not change the DB, so the page would show the same old values again on the very next load. The apparent "fix on refresh" is likely because a previous manual DB update was performed via the desktop settings UI, and that session was not followed by a browser-cache clear, making it appear as if refresh worked.

---

## Evidence

### 1. Service Worker Cache Lists

**`sw-cashier.js`** (precache list):
```
assets/css/bootstrap.min.css
assets/css/bootstrap-icons.css
assets/js/bootstrap.bundle.min.js
assets/icon-192.png
assets/icon-512.png
assets/shelfsense-logo.jpeg          ← ShelfSense logo, not CF Trading
```

**`sw-owner.js`** (precache list): identical to above.

**`sw.js`** (main service worker): identical list, same `assets/shelfsense-logo.jpeg`.

**Cache names:** `shelfsense-cashier-v1`, `shelfsense-owner-v1`, `shelfsense-v1`.

**Fetch handler bypass** (all three workers, e.g. `sw-cashier.js` line ~12):
```js
if (url.pathname.startsWith('/api/') || url.pathname.endsWith('.html') || url.pathname.endsWith('.php')) return;
```
`owner.html`, `cashier.html`, `api/company-settings.php`, and `manifest-*.php` are all **excluded from caching**. The service workers are not the cause.

**Conclusion:** Old CF Trading assets (`cf-trading-ent-logo.jpeg`) are not in any precache list. The service workers are correctly configured.

---

### 2. `owner.html` and `cashier.html` — Hardcoded Defaults

**`owner.html`** — login screen logo (line ~86):
```html
<img src="assets/shelfsense-logo.jpeg" alt="ShelfSense" ...>
```

**`owner.html`** — login screen title (line ~88):
```html
<h2 ...>ShelfSense POS</h2>
```

**`owner.html`** — top bar logo (line ~116):
```html
<img src="assets/shelfsense-logo.jpeg" alt="ShelfSense POS" ...>
```

**`cashier.html`** — login card logo (`id="login-logo"`, line ~242):
```html
<img id="login-logo" src="assets/shelfsense-logo.jpeg" alt="Company Logo" ...>
```

**`cashier.html`** — login company name (`id="login-company"`, line ~243):
```html
<h2 class="login-company" id="login-company">ShelfSense POS</h2>
```

**`cashier.html`** — JS default state (line ~327):
```js
let companyInfo = { name:'ShelfSense', subtitle:'POS & Inventory', ..., logo:'assets/shelfsense-logo.jpeg' };
```

**Conclusion:** Both HTML files are clean. No hardcoded "C F Trading" anywhere in the HTML or inline JS defaults.

---

### 3. The Branding Load Flow — Where the Revert Actually Happens

**`cashier.html` startup sequence** (lines 991–1000):
```js
// 1. Register service worker
navigator.serviceWorker.register('sw-cashier.js').catch(() => {});

// 2. Load branding — overwrites all defaults with DB values
await loadBranding();
```

**`cashier.html` `loadBranding()` function** (lines 400–416):
```js
async function loadBranding() {
  const d = await api('api/company-settings.php');   // unauthenticated GET
  const s = d.settings;
  if (s.company_name) companyInfo.name = s.company_name;   // → "C F TRADING ENTERPRISE"
  if (s.company_logo) companyInfo.logo = s.company_logo;   // → "assets/cf-trading-ent-logo.jpeg"
  document.getElementById('login-company').textContent = companyInfo.name;
  document.getElementById('login-logo').src = companyInfo.logo;
  document.getElementById('topbar-logo').src = companyInfo.logo;
  document.title = companyInfo.name + ' — Cashier POS';
}
```

**`owner.html` startup sequence** (lines 920–950):
```js
navigator.serviceWorker.register('sw-owner.js').catch(() => {});
// Then fetches api/company-settings.php directly and sets logo + title
const res = await fetch('api/company-settings.php');
const name = s.company_name || 'ShelfSense';    // → "C F TRADING ENTERPRISE"
const logo = s.company_logo || 'assets/shelfsense-logo.jpeg'; // → "assets/cf-trading-ent-logo.jpeg"
document.querySelector('#pin-screen img').src = logo;
document.querySelector('#pin-screen h2').textContent = name;
```

---

### 4. The Root Cause: SQLite Database `company_settings` Table

Binary-string extraction from `data/stocktracker.sqlite` reveals these live records:

| `setting_key`    | `setting_value`                         | `updated_at`         |
|------------------|-----------------------------------------|----------------------|
| `company_name`   | `C F TRADING ENTERPRISE`                | 2026-12-03 13:02:34  |
| `company_logo`   | `assets/cf-trading-ent-logo.jpeg`       | 2026-05-20 14:16:48  |
| `company_email`  | `ahmedmanuelboateng@gmail.com`          | 2026-12-03 13:02:34  |
| `company_phone`  | `TEL: +233 59 417 9030`                 | 2026-12-03 13:02:34  |
| `company_location` | `Location: NKAWKAW`                   | 2026-12-03 13:02:34  |
| `company_subtitle` | `POS & Inventory`                     | 2026-12-03 13:02:34  |
| `company_website`  | `https://www.shadowtechnologies.com`   | 2026-12-03 13:02:34  |

There is also an older record `assets/logo.png` from 2026-04-16 (superseded). The **live** logo value is `assets/cf-trading-ent-logo.jpeg` — the old logo file, which still exists at `assets/cf-trading-ent-logo.jpeg`.

The `api/company-settings.php` GET handler (lines 14–24) is unauthenticated (CSRF is bypassed for GET per `src/csrf.php` lines 56–58) and returns all rows directly. Every page load reads these values and displays them.

---

### 5. Assets Directory

Files present in `assets/`:
```
cf-trading-ent.ico         ← old CF Trading icon (still present)
cf-trading-ent-logo.jpeg   ← old CF Trading logo (still present — referenced by DB)
shelfsense.ico             ← new logo
shelfsense.jpeg            ← new logo variant
shelfsense-256.png         ← new logo
shelfsense-logo.jpeg       ← new logo (what HTML defaults to)
icon-192.png               ← PWA icon (ShelfSense)
icon-512.png               ← PWA icon (ShelfSense)
apple-touch-icon.png       ← PWA icon (ShelfSense)
```

The old file `cf-trading-ent-logo.jpeg` is still physically present, so when the DB value is returned, the browser successfully loads it (no broken image fallback is triggered).

---

### 6. `manifest-cashier.php` and `manifest-owner.php`

Both manifests are fully updated to ShelfSense branding:
- `name`: `ShelfSense POS — Cashier` / `ShelfSense POS — Owner`
- `short_name`: `Cashier` / `Owner`
- Icons: `assets/icon-192.png`, `assets/icon-512.png` (ShelfSense)

No old branding found.

---

### 7. `src/db.php`

Line 356: comment-only reference to old branding:
```php
// This function previously migrated C F Trading ENT branding.
// Now that ShelfSense POS is a generic product, company settings
// are set by each client via System Settings. No migration needed.
```
This is a code comment, not live data. No functional old branding code.

Default settings seeded for new installs (lines 334–342) use `'company_name' => 'Your Business Name'` and `'company_logo' => 'assets/shelfsense-logo.jpeg'` — clean. But these defaults only apply when a row doesn't already exist (`INSERT OR IGNORE`). The database already has the old CF Trading rows, so these defaults never fire.

---

### 8. `config.php`

Line 24 (comment in `$LICENSE_CONFIG`):
```php
// 'cf-trading-ent-dev', etc.
```
This is a comment illustrating example values. No functional branding impact.

---

### 9. `desktop/main.js` — Old Branding (Desktop App, Not Mobile PWA)

The Electron desktop launcher contains old branding in log messages and system tray/dialog labels (lines 352, 599, 635, 643, 786, 889, 1122, 1127, 1135, 1178). Examples:

- Line 352: `'C F Trading ENT app...'` (log message)
- Line 786: `label: 'Open C F Trading ENT POS'` (system tray menu label)
- Line 1122: `label: 'About C F Trading ENT POS'` (menu item)
- Line 1127: `title: 'About C F Trading ENT POS'` (dialog title)
- Line 1135: `'© 2026 C F Trading ENT. All rights reserved.'` (about dialog)
- Line 889: `console.log('C F Trading ENT: Input stability fix active')` (console log)

These affect the **desktop app UI** (tray icon, About dialog, error dialogs, console logs), not the mobile PWA. They are a separate branding issue.

---

### 10. `data/stocktracker.sqlite` — Receipt Records

Existing receipt records in the database contain `C F TRADING ENTERPRISE` in the `company_name` column of saved receipts (lines 314, 317 in binary scan). These are historical records and do not affect the live display — they only appear on receipt reprints.

---

## Why the Revert-on-Reload Happens

1. The HTML files default to "ShelfSense" branding in their static markup.
2. On every page load, the startup IIFE immediately calls `api/company-settings.php` (unauthenticated GET).
3. The DB returns `company_name = "C F TRADING ENTERPRISE"` and `company_logo = "assets/cf-trading-ent-logo.jpeg"`.
4. `loadBranding()` replaces the default text and logo `src` with the old values.
5. The page displays old CF Trading branding.
6. The service worker is completely irrelevant — it never caches the HTML or PHP endpoints.

The "refresh appears to fix it" observation is most likely from a moment when the company settings were updated via the desktop app's System Settings screen, but that change was subsequently overwritten (or the DB was replaced/reset). It is also possible that a brief network failure caused `loadBranding()` to silently catch its error and leave the HTML defaults in place — which would look like "refresh fixed it" until the next successful load.

---

## Recommended Fixes

### Fix 1 (Root Cause — Required): Update the database

Run the following SQL against `data/stocktracker.sqlite` to update the live company settings:

```sql
UPDATE company_settings SET setting_value = 'ShelfSense POS', updated_at = CURRENT_TIMESTAMP WHERE setting_key = 'company_name';
UPDATE company_settings SET setting_value = 'assets/shelfsense-logo.jpeg', updated_at = CURRENT_TIMESTAMP WHERE setting_key = 'company_logo';
```

This can be done via:
- The desktop app's System Settings screen (if functional), or
- A one-time PHP script, or
- Directly via `sqlite3` CLI or DB Browser for SQLite.

### Fix 2 (Recommended): Delete the old logo file

Remove `assets/cf-trading-ent-logo.jpeg` and `assets/cf-trading-ent.ico` to prevent any stale path from resolving:
```
assets/cf-trading-ent-logo.jpeg  → delete
assets/cf-trading-ent.ico        → delete
```

### Fix 3 (Desktop App): Update `desktop/main.js`

Replace all occurrences of "C F Trading ENT" in log messages, tray labels, and dialog strings (lines 352, 599, 635, 643, 786, 889, 1122, 1127, 1135, 1178) with "ShelfSense POS".

### Fix 4 (Optional Hardening): Cache-bust the company settings response

Add a no-cache header to `api/company-settings.php` GET responses to prevent any proxy or Electron WebContents HTTP cache from serving a stale branding response:
```php
header('Cache-Control: no-store, no-cache, must-revalidate');
```

### Fix 5 (Optional): Clean up `src/db.php` comment

Line 356 still mentions "C F Trading ENT branding" in a comment inside `migrate_branding_settings()`. It is harmless but can be updated to remove the reference.

---

## Files With Old Branding — Summary Table

| File | Line(s) | Content | Severity |
|------|---------|---------|----------|
| `data/stocktracker.sqlite` | `company_settings` table | `company_name = C F TRADING ENTERPRISE`, `company_logo = assets/cf-trading-ent-logo.jpeg` | **CRITICAL — root cause** |
| `assets/cf-trading-ent-logo.jpeg` | — | Old CF Trading logo file still present | High |
| `assets/cf-trading-ent.ico` | — | Old CF Trading icon file still present | Low |
| `desktop/main.js` | 352, 599, 635, 643, 786, 889, 1122, 1127, 1135, 1178 | "C F Trading ENT" in tray/dialog/log strings | Medium (desktop UI only) |
| `src/db.php` | 356 | Comment referencing "C F Trading ENT branding" | Negligible (comment only) |
| `config.php` | 24 | Comment example using `cf-trading-ent-dev` | Negligible (comment only) |
| `CLIENT-SETUP.md` / `DEVELOPER-NOTES.md` | Multiple | Documentation references | Negligible (docs only) |

The service workers, HTML files, manifests, PHP API files, and `src/` PHP source files are **all clean** — no functional old branding exists outside the database and the desktop Electron launcher.
