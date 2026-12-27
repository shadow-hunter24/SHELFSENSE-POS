# Dashboard Branding Investigation Report

## Summary Answer

**All three pages (`owner.html`, `cashier.html`, `index.html`) load company name and logo dynamically from the database via `api/company-settings.php` — nothing is hardcoded in the HTML. The branding problem is entirely in the SQLite database**, which still holds `C F TRADING ENTERPRISE` as `company_name` and `assets/cf-trading-ent-logo.jpeg` as `company_logo`. Every page load fetches those values and overwrites the ShelfSense defaults the HTML starts with.

The desktop app's Electron launcher (`desktop/main.js`) is a separate issue: it has "C F Trading ENT" hardcoded in its tray menu, About dialog, error dialogs, and log messages — these are unrelated to the PHP/HTML branding and only visible in the desktop shell UI.

---

## Evidence

### 1. `owner.html` — How branding is set

**Static HTML defaults** (never shown to users, immediately overwritten):
- Login screen logo — `<img src="assets/shelfsense-logo.jpeg">` (line ~86)
- Login screen title — `<h2>ShelfSense POS</h2>` (line ~88)
- Top bar — `<img src="assets/shelfsense-logo.jpeg">` (line ~116)
- Top bar name — `<span id="company-name-bar">Owner Dashboard</span>` (line ~102)

**JS startup IIFE** (lines 932–955): runs before anything else, calls `api/company-settings.php` unauthenticated GET, then:
```js
const name = s.company_name || 'ShelfSense';          // → "C F TRADING ENTERPRISE" from DB
const logo = s.company_logo || 'assets/shelfsense-logo.jpeg';  // → "assets/cf-trading-ent-logo.jpeg"

document.querySelector('#pin-screen img').src = logo;
document.querySelector('#pin-screen h2').textContent = name;
document.getElementById('company-name-bar').textContent = name;
document.title = name + ' — Owner Dashboard';
```

The top bar logo is also updated: `document.querySelector('#app .top-bar img').src = logo` (line ~950).

**Result:** Every field visible to the user is set from the DB. The hardcoded ShelfSense defaults are never seen.

---

### 2. `cashier.html` — How branding is set

**Static HTML defaults:**
- Login logo — `<img id="login-logo" src="assets/shelfsense-logo.jpeg">` (line ~242)
- Login company name — `<h2 id="login-company">ShelfSense POS</h2>` (line ~243)
- Top bar logo — `<img id="topbar-logo" src="assets/shelfsense-logo.jpeg">` (line ~203)
- JS object default — `let companyInfo = { name:'ShelfSense', logo:'assets/shelfsense-logo.jpeg', ... }` (line ~332)

**`loadBranding()` function** (lines 400–416), called on page load before auth check (line 998):
```js
async function loadBranding() {
  const d = await api('api/company-settings.php');
  const s = d.settings;
  if (s.company_name) companyInfo.name = s.company_name;   // → "C F TRADING ENTERPRISE"
  if (s.company_logo) companyInfo.logo = s.company_logo;   // → "assets/cf-trading-ent-logo.jpeg"
  document.getElementById('login-company').textContent = companyInfo.name;
  document.getElementById('login-logo').src = companyInfo.logo;
  document.getElementById('topbar-logo').src = companyInfo.logo;
  document.title = companyInfo.name + ' — Cashier POS';
}
```

The top bar `<h1 id="top-title">` is set to `companyInfo.name` when the user is on the "sell" tab (line ~964).

**Result:** Identical situation to `owner.html` — all visible branding is overwritten from the DB on every load.

---

### 3. `index.html` (Desktop App Dashboard) — How branding is set

**Static HTML navbar** (line ~552–556): logo only, no text brand name in the navbar:
```html
<a class="navbar-brand ...">
  <img src="assets/shelfsense-logo.jpeg" ...>   <!-- hardcoded, not updated at runtime -->
</a>
```

**`COMPANY_INFO` JS object** (line ~3860): defaults to `{ name: "ShelfSense", logo: "assets/shelfsense-logo.jpeg", ... }`.

**`initializeCompanySettings()`** (line 3872), called on login (line 8692): fetches `api/company-settings.php` and overwrites every `COMPANY_INFO` field. The loaded `COMPANY_INFO.name` is used in:
- Receipt headers (lines 6624, 6978)
- Receipt preview (line 7837)
- Receipt data sent to backend (line 8916)

**Gap:** The navbar logo in `index.html` (`<img src="assets/shelfsense-logo.jpeg">`) is **not updated at runtime** when branding loads. The logo is permanently hardcoded to `assets/shelfsense-logo.jpeg` in the navbar. The company name does not appear in the navbar at all — only in receipts and the settings preview. This is a minor gap but means the navbar logo would not change even if the DB logo path changed.

**Result:** `index.html` reads `company_name` and `company_logo` from the DB into `COMPANY_INFO`, but only uses them for receipts. The navbar logo is static (ShelfSense).

---

### 4. `api/company-settings.php` — What it returns and how it is consumed

GET handler (lines 14–24): no authentication required. CSRF is explicitly bypassed for GET (`src/csrf.php` lines 56–59: `if (in_array($method, ['GET', 'HEAD', 'OPTIONS'])) return;`). Reads all rows from `company_settings` table as a flat `{key: value}` map and returns `{"success":true,"settings":{...}}`.

POST handler (lines 26–50): requires admin role. Upserts each key-value pair using `INSERT OR IGNORE ... ON CONFLICT DO UPDATE`.

The API is correctly structured. The data it returns is the problem.

---

### 5. The Database — Root Cause

Current live values in `data/stocktracker.sqlite`, `company_settings` table (confirmed via binary extraction):

| `setting_key`  | `setting_value`                   | `updated_at`         |
|----------------|-----------------------------------|----------------------|
| `company_name` | `C F TRADING ENTERPRISE`          | 2026-12-03 13:02:34  |
| `company_logo` | `assets/cf-trading-ent-logo.jpeg` | 2026-05-20 14:16:48  |

The old logo file `assets/cf-trading-ent-logo.jpeg` is still physically present on disk, so no broken-image fallback fires — the browser loads the old logo successfully.

Every page load reads these two values and displays them. The database has not been updated since the previous investigation.

---

### 6. `desktop/main.js` — Old Branding in Electron Shell

The following lines still contain "C F Trading ENT" in the Electron process (not in the web pages):

| Line | Location | Content |
|------|----------|---------|
| 352 | Startup log | `'C F Trading ENT application started'` |
| 599 | VC++ error dialog detail text | `'4. Launch C F Trading ENT POS again'` |
| 635 | VC++ error dialog detail text | `'4. Launch C F Trading ENT POS again'` |
| 643 | Antivirus error dialog path example | `'C:\\Users\\[...]\\AppData\\Local\\Programs\\C F Trading ENT POS'` |
| 786 | System tray context menu | `label: 'Open C F Trading ENT POS'` |
| 889 | Console log in renderer fix | `console.log('C F Trading ENT: Input stability fix active')` |
| 1122 | App menu item | `label: 'About C F Trading ENT POS'` |
| 1127 | About dialog title | `title: 'About C F Trading ENT POS'` |
| 1135 | About dialog detail | `'© 2026 C F Trading ENT. All rights reserved.'` |
| 1178 | App close log | `'C F Trading ENT application closed'` |

These are visible in the system tray right-click menu (line 786) and the Help → About dialog (lines 1122–1135). Lines 352, 889, 1178 go to the log file and console only.

---

## Why the "Refresh Appears to Fix It" Symptom Occurs

It doesn't actually fix it. What the user observed:
1. First load: `loadBranding()` calls the API, DB returns old CF Trading values, page shows old branding.
2. Manual page refresh: same thing happens again — the DB has not changed.

The apparent "fix" after refresh was most likely caused by a moment when the company settings were updated via the System Settings screen, overwriting the DB. After that session ended (or the DB was reset/replaced), the old values came back. The service workers do not cache `owner.html`, `cashier.html`, or any `.php` file, so they play no role.

---

## Conclusions

1. **The HTML files are clean.** `owner.html`, `cashier.html`, and `index.html` all default to ShelfSense branding and have no hardcoded "C F Trading" strings.
2. **The API is correct.** `api/company-settings.php` faithfully reads and returns whatever is in the database.
3. **The database is the problem.** `company_settings` still has `C F TRADING ENTERPRISE` and `assets/cf-trading-ent-logo.jpeg`. This is the sole cause of the visible branding revert.
4. **`desktop/main.js` has a secondary problem** — old branding in the Electron tray and About dialog — but this does not affect what users see in the web UI.
5. **`index.html` navbar logo is not dynamically updated**, but it already points to `assets/shelfsense-logo.jpeg` as a static default, so it shows the correct logo regardless of the DB.

---

## Recommended Fixes

### Fix 1 — REQUIRED: Update the database (root cause)

Execute against `data/stocktracker.sqlite`:
```sql
UPDATE company_settings
SET setting_value = 'ShelfSense POS', updated_at = CURRENT_TIMESTAMP
WHERE setting_key = 'company_name';

UPDATE company_settings
SET setting_value = 'assets/shelfsense-logo.jpeg', updated_at = CURRENT_TIMESTAMP
WHERE setting_key = 'company_logo';
```

Do this via the System Settings screen in the running desktop app, or via a one-time PHP/CLI script. After this update, every page load will display ShelfSense branding immediately.

### Fix 2 — RECOMMENDED: Delete the old logo file

Remove `assets/cf-trading-ent-logo.jpeg` and `assets/cf-trading-ent.ico`. Once Fix 1 is applied the files are unreferenced, but deleting them prevents any stale path from accidentally resolving in the future.

### Fix 3 — MEDIUM: Update `desktop/main.js`

Replace all 10 occurrences of "C F Trading ENT" with "ShelfSense POS" (lines 352, 599, 635, 643, 786, 889, 1122, 1127, 1135, 1178). The system tray label and About dialog title are user-visible. The log strings and console.log are not user-visible but are inconsistent.

### Fix 4 — OPTIONAL: Make `index.html` navbar logo dynamic

The `<img>` in the `navbar-brand` block (line ~554) is hardcoded to `assets/shelfsense-logo.jpeg`. Add an `id` to it and update `initializeCompanySettings()` to set its `src` from `COMPANY_INFO.logo`. This matters if the customer ever uploads a custom logo path.

### Fix 5 — OPTIONAL: Add no-cache header to `api/company-settings.php`

Add `header('Cache-Control: no-store, no-cache, must-revalidate');` to the GET branch to prevent Electron's HTTP cache from serving a stale response after a DB update.

---

## Files With Old Branding — Summary

| File | Location | Content | Severity |
|------|----------|---------|----------|
| `data/stocktracker.sqlite` | `company_settings` table | `company_name = C F TRADING ENTERPRISE`, `company_logo = assets/cf-trading-ent-logo.jpeg` | **CRITICAL — root cause** |
| `assets/cf-trading-ent-logo.jpeg` | — | Old logo file still on disk, still referenced by DB | High |
| `assets/cf-trading-ent.ico` | — | Old icon file still on disk | Low |
| `desktop/main.js` | Lines 786, 1122, 1127, 1135 | "C F Trading ENT" in tray menu and About dialog (user-visible) | Medium |
| `desktop/main.js` | Lines 352, 599, 635, 643, 889, 1178 | "C F Trading ENT" in logs/console (not user-visible) | Low |
| `src/db.php` | Line 356 | Comment mentioning "C F Trading ENT branding" | Negligible |
| `CLIENT-SETUP.md`, `DEVELOPER-NOTES.md` | Multiple | Documentation references only | Negligible |

The service workers, all `.html` files, all `.php` API files, `src/` PHP source, and `manifest-*.php` files are **clean** — no functional old branding.
