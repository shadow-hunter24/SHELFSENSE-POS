# C F Trading ENT POS — Developer Notes

Technical reference covering three implemented systems:
PWA installation, subscription licensing, and first-run password setup.

---

## 1. PWA (Progressive Web App) Installation

### What it does
Allows the cashier page and owner dashboard to be installed as native-looking
apps on Android and iPhone home screens — full screen, no browser bar,
app icon on the home screen.

### Files involved
| File | Purpose |
|---|---|
| `manifest-cashier.php` | Web app manifest for the cashier page |
| `manifest-owner.php` | Web app manifest for the owner dashboard |
| `sw-cashier.js` | Service worker for the cashier PWA |
| `sw-owner.js` | Service worker for the owner PWA |
| `assets/icon-192.png` | 192×192 app icon (generated from company logo) |
| `assets/icon-512.png` | 512×512 app icon |
| `assets/apple-touch-icon.png` | 180×180 icon for iPhone |

### How it works

**Manifests (`manifest-cashier.php` / `manifest-owner.php`)**

PHP files served with `Content-Type: application/manifest+json`. Using PHP
instead of static JSON allows future dynamic fields (e.g. reading company
name from the database). All URLs inside the manifest are **relative** so
they resolve correctly over any domain — Tailscale HTTPS, local IP, or
localhost.

```php
echo json_encode([
    'name'      => 'C F Trading POS — Cashier',
    'short_name'=> 'Cashier',
    'start_url' => 'cashier.html',
    'scope'     => 'cashier.html',   // <-- isolates this PWA from owner
    'display'   => 'standalone',
    'icons'     => [...]
]);
```

The `scope` is set to the specific HTML file (not `/`) so the two PWAs
are independent — installing Cashier doesn't interfere with Owner.

**Service workers (`sw-cashier.js` / `sw-owner.js`)**

Each PWA has its own service worker with an isolated cache:
- `cfpos-cashier-v1` for cashier
- `cfpos-owner-v1` for owner

Strategy: **cache-first for static assets** (CSS, JS, icons, logo),
**network-always for API calls and HTML pages**. This gives fast startup
while ensuring sales data is always live.

```js
self.addEventListener('fetch', e => {
  const url = new URL(e.request.url);
  // Never cache: api/ pages, .html, .php
  if (url.pathname.startsWith('/api/') ||
      url.pathname.endsWith('.html') ||
      url.pathname.endsWith('.php')) return;
  // Cache-first for assets
  if (url.pathname.startsWith('/assets/')) { ... }
});
```

**Registration in HTML**

Each page registers its own service worker:
```html
<link rel="manifest" href="manifest-cashier.php">
<meta name="theme-color" content="#1e3c72">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Cashier">
```
```js
if ('serviceWorker' in navigator) {
  navigator.serviceWorker.register('sw-cashier.js').catch(() => {});
}
```

**Icon generation**

Icons were generated from the company JPEG logo using PHP GD:
```php
$src = imagecreatefromjpeg('assets/cf-trading-ent-logo.jpeg');
// square PNG with navy background, 12% padding, logo centred
make_icon($src, $sw, $sh, 192, 'assets/icon-192.png');
make_icon($src, $sw, $sh, 512, 'assets/icon-512.png');
make_icon($src, $sw, $sh, 180, 'assets/apple-touch-icon.png');
```

### Install URLs
```
Cashier: https://[tailscale-name].ts.net/cashier.html
Owner:   https://[tailscale-name].ts.net/owner.html
```

**Android:** Chrome → ⋮ menu → Add to Home Screen (requires HTTPS)
**iPhone:** Safari → Share → Add to Home Screen (works on HTTP too)

### Tailscale HTTPS (required for Android install prompt)
```powershell
& "C:\Program Files\Tailscale\tailscale.exe" serve --bg 8000
```
Run once per PC. Persists across reboots. Creates:
`https://[machine-name].[tailnet].ts.net → http://127.0.0.1:8000`

---

## 2. Subscription Licensing System

### What it does
Allows the developer to deactivate any client installation remotely by
editing a JSON file on GitHub Gist. The app checks the file on startup
and every 5 minutes. If the client's status is `false`, a full-screen
lock screen appears and all functionality is blocked.

### Files involved
| File | Purpose |
|---|---|
| `config.php` | Contains `client_id` and Gist URL per installation |
| `api/license.php` | Fetches Gist, caches result, returns active status |
| `data/license_cache.json` | Local cache (auto-created, not committed) |
| GitHub Gist | Master list of all clients and their active status |

### Architecture

```
GitHub Gist (license.json)
        │
        ▼ fetched on startup + every 5 min
api/license.php ──► data/license_cache.json (3-day grace cache)
        │
        ▼
index.html / cashier.html / owner.html
  if active:false → show lock screen, block everything
```

### The Gist file (license.json)
Hosted at: `https://gist.github.com/SHADOWHUNTER2910/[ID]/raw/license.json`

```json
{
  "clients": {
    "dev": {
      "active": true,
      "name": "Developer (always active)"
    },
    "shop-kofi-accra": {
      "active": true,
      "name": "Kofi Shop Accra"
    },
    "shop-ama-kumasi": {
      "active": false,
      "name": "Ama Shop Kumasi"
    }
  }
}
```

**To deactivate:** Change `active` to `false` → save Gist.
Effect within 5 minutes (sooner if client restarts the app).

**To reactivate:** Change back to `true` → save Gist.
Effect on next check (within 5 minutes or on restart).

### config.php — per-build settings
```php
$LICENSE_CONFIG = [
    'client_id'   => 'shop-kofi-accra',  // unique per client
    'gist_url'    => 'https://gist.githubusercontent.com/SHADOWHUNTER2910/[ID]/raw/license.json',
    'cache_hours' => 1,    // re-check every hour when online
    'grace_hours' => 72,   // keep working 3 days if no internet
];
```

**Important:** `client_id = 'dev'` bypasses the license check entirely —
the app always starts, no Gist check. Use this for your own development PC.
Set a real client ID before building for each client.

### api/license.php — how it works
1. If `client_id = 'dev'` → return `active: true` immediately (bypass)
2. Try to fetch the Gist URL (6 second timeout)
3. If fetch succeeds:
   - Find client's entry in the JSON
   - If not found → return `active: false` (unregistered client)
   - Cache result with timestamp to `data/license_cache.json`
   - Return the status
4. If fetch fails (no internet):
   - Read `data/license_cache.json`
   - If cache age < 72 hours → return cached status (grace period)
   - If cache too old → return `active: true` (fail open — avoid false lockout)
   - If no cache at all → return `active: true` (first run)

### How the app checks (index.html / cashier.html / owner.html)
```js
// Runs on startup AND every 5 minutes
async function checkLicense() {
  try {
    const res = await fetch('api/license.php', { credentials: 'same-origin' });
    if (!res.ok) return true; // server error — allow
    const d = await res.json();
    if (d.active === false) {
      document.getElementById('license-screen').classList.add('show');
      return false;  // block the app
    }
    return true;
  } catch(e) { return true; } // network error — allow
}

// In DOMContentLoaded (async):
const licenseOk = await checkLicense();
if (!licenseOk) return; // stop — don't load the app
checkAuth();

// Poll every 5 minutes — locks while app is running
setInterval(checkLicense, 5 * 60 * 1000);
```

### Pre-build workflow for each client
```
1. php reset-for-client.php --confirm   ← wipes dev data
2. Edit config.php: set client_id to something unique
   e.g. 'shop-kofi-accra-2027'
3. Add client to Gist: { "active": true, "name": "..." }
4. Run build-protected.bat
5. Install on client PC
```

### Developer's own machine
Keep `client_id = 'dev'` in `config.php`. This bypasses all license checks
so your development environment is never affected by Gist changes.

---

## 3. First-Run Password System

### What it does
On the very first launch (when no admin account exists), the app automatically
creates an admin account with a **cryptographically random password** and
writes it to a text file so the developer/owner can read it. The file is
deleted automatically after the password is changed.

### Files involved
| File | Purpose |
|---|---|
| `src/db.php` | `seed_admin_if_missing()` — creates admin + writes file |
| `api/change-password.php` | Calls `remove_first_run_file_if_exists()` after change |
| `data/FIRST_RUN_PASSWORD.txt` | Auto-created, auto-deleted (never committed) |

### How it works

**`seed_admin_if_missing()` in `src/db.php`:**
```php
function seed_admin_if_missing(PDO $pdo): void {
    $count = $pdo->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn();
    if ($count === 0) {
        $password = bin2hex(random_bytes(8)); // 16 hex chars — cryptographically random
        
        // Write to file so the operator can read it
        $setupFile = getenv('STOCKTRACKER_DATA_DIR') . '/FIRST_RUN_PASSWORD.txt';
        file_put_contents($setupFile, "Username : admin\nPassword : {$password}\n", LOCK_EX);
        
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $pdo->prepare('INSERT INTO users (username, password_hash, role, must_change_password)
                       VALUES (?, ?, ?, 1)')
            ->execute(['admin', $hash, 'admin']);
    }
}
```

This runs every time the app starts (called from `get_pdo()`), but only
creates the account once — when the `users` table has zero admins.

**`must_change_password = 1`** is set at creation. When the admin logs in,
the app detects this flag and shows a forced password change screen. After
the password is changed:
```php
// api/change-password.php
$pdo->prepare('UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?')
    ->execute([$hash, get_session_user_id()]);

remove_first_run_file_if_exists(); // deletes data/FIRST_RUN_PASSWORD.txt
```

### File location
The file is written to `STOCKTRACKER_DATA_DIR`:
- **Development:** `[project]/data/FIRST_RUN_PASSWORD.txt`
- **Installed app:** `%APPDATA%\C F Trading ENT POS\FIRST_RUN_PASSWORD.txt`

The installed path (`%APPDATA%`) is set by Electron's `app.getPath('userData')`.

**To navigate there:**
Paste `%APPDATA%\C F Trading ENT POS\` into Windows File Explorer address bar.

### Important notes
- The file is **never committed** to git (listed in `.gitignore`)
- It is **deleted automatically** after the first password change
- If you run `reset-for-client.php --confirm` before building, the admin
  account is wiped — a fresh one (with a new random password) is created
  on the client's first launch
- The `must_change_password` flag is **not automatically set** when you
  create regular user accounts — you must explicitly tick
  "Force password change on next login" in User Management

---

## 4. Installer Password Protection (NSIS Wrapper)

### What it does
The setup installer (`C F Trading ENT POS-Setup-X.X.X.exe`) requires a
**password before installation begins**. This prevents anyone from installing
the system without authorisation from you (the developer/vendor). Only
clients who have paid and been given the password can install it.

### How it works

The build produces **two layers**:

```
build-protected.bat
  │
  ├── Step 1: electron-builder → dist/internal/setup-core.exe
  │            (the real NSIS installer — no password)
  │
  ├── Step 2: electron-builder → dist/C F Trading ENT POS-Portable-X.X.X.exe
  │
  └── Step 3: NSIS (launcher.nsi) wraps setup-core.exe
               → dist/C F Trading ENT POS-Setup-X.X.X.exe
                  (password-gated launcher — what you give to clients)
```

The final `Setup-X.X.X.exe` is NOT the real installer. It is a small NSIS
launcher that:
1. Shows a password dialog
2. If correct → extracts `setup-core.exe` to `%TEMP%` and launches it
3. If wrong → shows error, retries or quits

### The password
Defined in `desktop/launcher.nsi`:

```nsi
Function PasswordPageLeave
  ${NSD_GetText} $pwdCtrl $pwdValue

  ${If} $pwdValue != "tHeAnGrYmAn@#$$2910"
    MessageBox MB_RETRYCANCEL|MB_ICONSTOP \
      "Incorrect password. Please contact your software vendor." \
      IDRETRY retry IDCANCEL cancel
    cancel:
      Quit
    retry:
      SendMessage $HWNDPARENT 0x408 -1 0
  ${EndIf}
FunctionEnd
```

**Current password:** `tHeAnGrYmAn@#$$2910`

> ⚠️ Keep this password private. Do not commit it to a public repository.
> Only share it with paying clients at time of installation.

### Changing the password

1. Open `desktop/launcher.nsi`
2. Find the line:
   ```nsi
   ${If} $pwdValue != "tHeAnGrYmAn@#$$2910"
   ```
3. Replace the password string with your new password
4. Note: `$$` in NSIS is an escaped `$` — if your password contains `$`,
   double it. All other characters are literal.
5. Rebuild the installer — the new password takes effect immediately

### Files involved
| File | Purpose |
|---|---|
| `desktop/launcher.nsi` | NSIS script — password check + wrapper logic |
| `desktop/build-protected.bat` | Runs all 4 build steps in sequence |
| `desktop/vc_redist.x64.exe` | VC++ runtime bundled into the setup file |

### Build steps (build-protected.bat)
```
Step 0: Check for / download vc_redist.x64.exe (VC++ runtime)
Step 1: electron-builder --win nsis   → dist/internal/setup-core.exe
Step 2: electron-builder --win portable → dist/internal/*Portable*.exe
Step 3: makensis launcher.nsi         → dist/Setup-X.X.X.exe  (password-gated)
Step 4: Clean up dist/internal/       (remove intermediate files)
```

The portable build (`*Portable*.exe`) has **no password** — it runs directly
without installation. Only share the portable with trusted parties or use
it for your own testing.

### NSIS requirement
NSIS must be installed on the build PC:
- Download from **nsis.sourceforge.io**
- Default install path: `C:\Program Files (x86)\NSIS\`
- `build-protected.bat` auto-detects the NSIS path

### What the client sees
When they run the Setup file:

```
┌─────────────────────────────────────────────┐
│  C F Trading ENT POS                        │
│                                             │
│  This is licensed software. Enter the       │
│  installation password provided by your     │
│  vendor to continue.                        │
│                                             │
│  Installation Password: [____________] [👁] │
│                         [ ] Show password   │
│                                             │
│  [Next >]                                   │
└─────────────────────────────────────────────┘
```

Wrong password → "Incorrect password. Please contact your software vendor."
They can retry or cancel.

---

## Quick Reference

### Activate / deactivate a client
1. Go to: `https://gist.github.com/SHADOWHUNTER2910/1fd75b1595996b2413cf3ff21552be43`
2. Click the pencil icon ✏️ to edit
3. Change the client's `active` value: `true` = active, `false` = suspended
4. Click **Update secret gist**
5. Effect within 5 minutes (or on next app startup)

### Add a new client to the license system
Edit the Gist and add an entry:
```json
"shop-new-client-2027": {
  "active": true,
  "name": "Shop Name Location"
}
```

### Build for a new client
```powershell
# 1. Wipe dev data
php reset-for-client.php --confirm

# 2. Set the client ID in config.php
# Edit: 'client_id' => 'shop-new-client-2027'

# 3. Build
cd desktop
.\build-protected.bat
```

### Developer machine — never lock yourself out
```php
// config.php
'client_id' => 'dev',  // bypasses license check entirely
```

---

*C F Trading ENT POS — Developer Reference*
*Last updated: December 2026*
