# Branding Investigation Report — ShelfSense POS

## Summary

The user-facing pages (`owner.html`, `cashier.html`) have been **substantially updated** to ShelfSense branding.
However, **one live user-visible reference** to the old "CF Trading ENT" name remains in `owner.html` (the top bar `alt` attribute on the logo image), and **several supporting files** still carry old "C F Trading" branding in comments, cache keys, and asset lists — including the service workers for both PWAs.

The old logo file `assets/cf-trading-ent-logo.jpeg` still exists in the assets folder and is still referenced by all three service workers (`sw.js`, `sw-cashier.js`, `sw-owner.js`), meaning it will be cached by the PWA on first install. `index.html` also contains a hidden CSS fallback icon that renders the text "C F<br>TRADING" if the ShelfSense logo fails to load.

---

## Evidence by File

### 1. `owner.html` — **1 user-visible occurrence**

| Line | Context | Old text |
|------|---------|----------|
| ~99 | `<img>` alt attribute on the top-bar logo in the main app shell | `alt="CF Trading ENT"` |

```html
<!-- owner.html ~line 99 -->
<img src="assets/shelfsense-logo.jpeg" alt="CF Trading ENT"
     style="height:32px;width:auto;border-radius:4px;background:white;padding:2px;"
     onerror="this.style.display='none';">
```

This `alt` text appears in screen readers and when the image fails to load. All other text in `owner.html` correctly reads "ShelfSense".  
Login screen logo, login card heading, and branding loaded from the API all use ShelfSense.

---

### 2. `cashier.html` — **0 occurrences of old name**

All text, logo references, and JavaScript defaults in `cashier.html` already use "ShelfSense". No changes needed here.

---

### 3. `index.html` — **1 hidden fallback occurrence**

| Line | Context | Old text |
|------|---------|----------|
| ~505 | Fallback icon div shown only when `shelfsense-logo.jpeg` fails to load | `C F<br>TRADING` |

```html
<!-- index.html ~line 504-505 -->
<div id="fallback-icon" style="display: none;">
  <div style="...">
    C F<br>TRADING
  </div>
</div>
```

This element is hidden by default (`display:none`) and only appears if the ShelfSense logo image fails to load. It is not normally visible but would reveal the old branding in that error state.

---

### 4. `sw.js` (root service worker) — **2 occurrences**

| Line | Context | Old text |
|------|---------|----------|
| 1 | File header comment | `/* C F Trading ENT POS — Service Worker` |
| 12 | ASSETS array — caches the old logo file | `'./assets/cf-trading-ent-logo.jpeg'` |

The service worker will attempt to cache `cf-trading-ent-logo.jpeg` on every PWA install. That file exists in `assets/` (confirmed) but is never actually displayed; it's a dead cached asset.

---

### 5. `sw-cashier.js` — **2 occurrences**

| Line | Context | Old text |
|------|---------|----------|
| 2 | Cache key name | `const CACHE = 'cfpos-cashier-v1';` |
| 9 | ASSETS array | `'assets/cf-trading-ent-logo.jpeg'` |

---

### 6. `sw-owner.js` — **2 occurrences**

| Line | Context | Old text |
|------|---------|----------|
| 2 | Cache key name | `const CACHE = 'cfpos-owner-v1';` |
| 9 | ASSETS array | `'assets/cf-trading-ent-logo.jpeg'` |

---

### 7. `manifest-cashier.php` — **1 occurrence**

| Line | Context | Old text |
|------|---------|----------|
| 8 | PWA manifest `description` field (shown in browser install prompt) | `'description' => 'Fast mobile point of sale for C F Trading ENT staff'` |

---

### 8. `manifest-owner.php` — **1 occurrence**

| Line | Context | Old text |
|------|---------|----------|
| 8 | PWA manifest `description` field | `'description' => 'Owner dashboard for C F Trading ENT — sales, alerts, staff and prices'` |

---

### 9. `start_server.bat` — **1 occurrence**

| Line | Context | Old text |
|------|---------|----------|
| 4 | Console banner printed when starting the server | `echo C F Trading ENT POS` |

Not user-facing in the app UI, but visible to anyone who runs the server manually.

---

### 10. `src/db.php` — **1 occurrence (comment only)**

| Line | Context | Old text |
|------|---------|----------|
| ~357 | PHP comment in `migrate_branding_settings()` | `// This function previously migrated C F Trading ENT branding.` |

Comment only; no effect on runtime behaviour.

---

### 11. `reset-for-client.php` — **1 occurrence**

| Line | Context | Old text |
|------|---------|----------|
| ~26 | CLI script header echo | `echo "=== C F Trading ENT POS — Client Reset ===\n";` |

Developer-only CLI tool, not user-facing.

---

### 12. `license.json` — **1 occurrence**

| Line | Context | Old text |
|------|---------|----------|
| 2 | JSON comment key | `"_comment": "C F Trading ENT POS — License file."` |

---

### 13. `DEVELOPER-NOTES.md` and `CLIENT-SETUP.md` — **multiple occurrences**

Both documentation files still use "C F Trading ENT POS" throughout as the product name. These are developer/client-facing docs, not in the app UI.

---

### 14. `desktop/main.js` — **7 occurrences**

Old name appears in:
- Log message on startup (~line 352)
- Error dialog messages (~lines 599, 635, 643)
- System tray context menu label (~line 786)
- About dialog title and label (~lines 1127–1135)
- Log message on close (~line 1178)

These affect what users see in the Windows taskbar tray menu, error dialogs, and About box.

---

### 15. `desktop/launcher.nsi` — **1 occurrence**

| Line | Context | Old text |
|------|---------|----------|
| 58 | NSIS password-gate dialog label | `"C F Trading ENT POS$\n$\nThis is licensed software…"` |

Visible during installer setup.

---

### 16. `desktop/start.bat` and `desktop/build-admin.bat` — **3 occurrences combined**

Developer build/launch scripts; not user-facing.

---

## Logo Files in `assets/`

| File | Status |
|------|--------|
| `assets/shelfsense-logo.jpeg` | ✅ New ShelfSense logo — used in all three HTML pages |
| `assets/shelfsense.ico` | ✅ New ShelfSense favicon — used in all three HTML pages |
| `assets/shelfsense-256.png` | ✅ New ShelfSense icon |
| `assets/shelfsense.jpeg` | ✅ New ShelfSense image |
| `assets/cf-trading-ent-logo.jpeg` | ❌ Old C F Trading logo — still present, referenced by all three service workers |
| `assets/cf-trading-ent.ico` | ❌ Old C F Trading favicon — present but not referenced by any HTML file |
| `assets/icon-192.png` | ⚠️ Generic PWA icon — referenced by all service workers; generated from old logo per DEVELOPER-NOTES.md |
| `assets/icon-512.png` | ⚠️ Generic PWA icon — same as above |

---

## Conclusions

**User-visible problems (highest priority):**

1. **`owner.html` line ~99**: The top-bar logo `alt="CF Trading ENT"` is visible to screen-reader users and appears as text if the image fails. Fix: change to `alt="ShelfSense"`.

2. **`index.html` line ~505**: The hidden fallback icon renders "C F TRADING" if the logo image fails. Fix: replace the text content with "ShelfSense".

3. **`manifest-cashier.php` and `manifest-owner.php`**: The `description` field in PWA manifests still names "C F Trading ENT". This text appears in the browser's "Add to Home Screen" install prompt. Fix: update both descriptions to reference ShelfSense.

4. **`sw-cashier.js` and `sw-owner.js`**: Cache key names `cfpos-cashier-v1` / `cfpos-owner-v1` are not visible to users but carry the old brand abbreviation. The asset lists also cache the old `cf-trading-ent-logo.jpeg` file. Fix: rename cache keys to `shelfsense-cashier-v1` / `shelfsense-owner-v1` and replace the old logo asset reference with `assets/shelfsense-logo.jpeg`.

5. **`desktop/main.js`**: About dialog, tray menu, and error dialogs all show "C F Trading ENT POS" to Windows desktop app users. Fix: replace with "ShelfSense POS".

**Lower-priority (developer-facing only):**

- `sw.js` header comment and ASSETS list
- `start_server.bat` echo
- `desktop/start.bat`, `desktop/build-admin.bat` echoes
- `src/db.php` comment
- `reset-for-client.php` echo
- `license.json` comment
- `desktop/launcher.nsi` NSIS dialog
- `DEVELOPER-NOTES.md`, `CLIENT-SETUP.md` documentation

**Asset to remove or retire:** `assets/cf-trading-ent-logo.jpeg` and `assets/cf-trading-ent.ico` are no longer referenced by any HTML page but still sit in the assets folder and are cached by service workers. They should be removed from the ASSETS arrays in the service workers; the files themselves can be deleted or left as inert dead files.
