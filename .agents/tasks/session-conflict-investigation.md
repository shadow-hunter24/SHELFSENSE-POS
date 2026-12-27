# Session Conflict Investigation — ShelfSense POS

## Summary Answer

**Root cause: PHP uses a single `PHPSESSID` cookie for the entire origin (`path=/`), so both `cashier.html` and `owner.html` share one server-side session slot.** When admin logs in on `owner.html`, the server overwrites `$_SESSION['user_id']`, `['username']`, and `['role']` with the admin's values. Because the browser sends the same `PHPSESSID` cookie on every request to that origin, the next call `cashier.html` makes to `api/me.php` reads the admin session and treats the cashier tab as admin-logged-in.

The remember-me feature (`shelfsense_cashier_remember` / `shelfsense_owner_remember` localStorage keys) is **not** the cause of the cross-tab bleed. Those keys are distinct and correctly namespaced. They only pre-fill the login form on the _next_ page load; they do not share any runtime session identity. They are a separate (minor) concern about storing plaintext passwords in `localStorage`, discussed at the end.

---

## Evidence

### 1. The PHP session mechanism — one cookie, one slot

**File:** `src/session.php`, lines 23–35

```php
function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',      // ← covers the entire origin
        'httponly' => true,
        'samesite' => 'Strict',
        'secure'   => false,
    ]);
    session_start();
}
```

The cookie path is `/`. The session name is the PHP default `PHPSESSID` — confirmed in `desktop/php/php.ini` line 1412:

```
session.name=PHPSESSID
```

No `session_name()` call appears anywhere in the application code. This means every page served from the same host/port shares the exact same cookie: `PHPSESSID=<token>`. Two browser tabs pointing to the same origin send the identical cookie.

### 2. Login overwrites the shared session slot

**File:** `api/login.php`, lines 65–70

```php
start_secure_session();
session_regenerate_id(true);            // ← new ID, same cookie name
$_SESSION['user_id']       = (int)$u['id'];
$_SESSION['username']      = $u['username'];
$_SESSION['role']          = $u['role'];
$_SESSION['last_activity'] = time();
```

When the **owner tab** calls `api/login.php` with admin credentials, `session_regenerate_id(true)` deletes the old session file and creates a new one, then sends `Set-Cookie: PHPSESSID=<new-id>; path=/` to the browser. Because both tabs are in the same browser window (same cookie jar), the browser **replaces the shared cookie** with the new admin session ID. The cashier tab's session file is gone; its cookie now points to the admin session file.

### 3. `api/me.php` — the trigger for the visible symptom

**File:** `api/me.php`, lines 10–16

```php
start_secure_session();

if (!refresh_session_activity() || !isset($_SESSION['user_id'])) {
    echo json_encode(['authenticated' => false, 'reason' => 'session_expired']);
    exit;
}
```

The cashier page calls `api/me.php` on startup and after any 403 response:

- **cashier.html line 1012**: `const d = await api('api/me.php');`
- **cashier.html line 1013–1014**: reads `d.username` and `d.role` to set `currentUser`

After the owner has logged in and taken over `PHPSESSID`, this call returns `{ authenticated: true, username: 'admin', role: 'admin' }`. The cashier page has no way to detect the impersonation; it just sees a valid authenticated response and shows the admin user.

### 4. Owner startup session-restore uses `me.php` without role-namespacing

**File:** `owner.html`, lines 970–979

```js
const res = await fetch('api/me.php');
const d = await res.json();
if (d.authenticated && d.role === 'admin') {
    document.getElementById('pin-screen').style.display = 'none';
    document.getElementById('app').style.display = 'block';
    loadCurrentTab();
```

Owner.html correctly checks `d.role === 'admin'`. The cashier page (`cashier.html` line 1013) does **not** check the role at all — it just accepts any authenticated session. So even before the owner logs in, the relationship is asymmetric, but the deeper problem is that both pages share the same session storage regardless.

### 5. Remember-me localStorage keys are correctly namespaced (not the culprit)

| Page | Key |
|------|-----|
| `cashier.html` | `shelfsense_cashier_remember` |
| `owner.html` | `shelfsense_owner_remember` |

The keys are different, so they cannot overwrite each other. However, both store `{ username, password }` as plain JSON in `localStorage`, which persists indefinitely and is readable by any JS on the same origin. This is a separate security concern (see Recommendations §3).

---

## Exact Origin of the Conflict

| Layer | File | Line(s) | Detail |
|-------|------|---------|--------|
| Session cookie config | `src/session.php` | 28 | `'path' => '/'` — single shared cookie |
| Session name | `desktop/php/php.ini` | 1412 | `session.name=PHPSESSID` — no per-page namespacing |
| Login overwrites slot | `api/login.php` | 65–70 | `session_regenerate_id(true)` replaces shared cookie |
| Cashier blindly trusts response | `cashier.html` | 1012–1016 | Accepts any authenticated `me.php` response |

---

## Recommendations

### Fix 1 — Use separate session names per interface (minimal, server-side)

Before calling `session_start()`, each entry point sets a distinct session cookie name so the two interfaces maintain independent cookies.

In `api/login.php` (and in `start_secure_session()` where it is relevant):

```php
// Detect which interface is logging in.
// Owner dashboard sends a header or query param; adjust to your routing.
$interface = $_SERVER['HTTP_X_APP_INTERFACE'] ?? 'cashier'; // 'owner' | 'cashier'

session_name($interface === 'owner' ? 'SHELFSENSE_OWNER' : 'SHELFSENSE_CASHIER');
```

Then in `start_secure_session()` in `src/session.php`, apply the same logic so every API call in both pages looks up the right session. This keeps the two sessions completely independent because they are stored in separate server-side session files and in separate browser cookies.

**Alternative (simpler routing approach):** Put the owner API calls under a path prefix like `api/owner/` and the cashier calls under `api/cashier/`. Use `.htaccess` or a PHP router to call `session_name('SHELFSENSE_OWNER')` for the `owner` prefix and `session_name('SHELFSENSE_CASHIER')` for the `cashier` prefix before any session is started.

### Fix 2 — Cashier page should validate role, not just `authenticated`

Even after Fix 1, add a defensive check in `cashier.html`'s startup IIFE and in `showApp()` so that an admin session cannot silently appear as a cashier:

```js
// cashier.html ~line 1013
if (d && d.authenticated) {
    if (d.role === 'admin') {
        // Admin should not be using the cashier interface
        showLogin();
        document.getElementById('l-error').textContent =
            'Admin accounts must use the Owner Dashboard.';
        return;
    }
    csrfToken   = d.csrf_token || '';
    currentUser = { username: d.username, role: d.role };
    showApp();
}
```

This is a defence-in-depth measure. It does not fix the root cause but prevents the symptom from silently degrading into an admin acting as a cashier.

### Fix 3 — Replace plaintext remember-me with a token (security improvement)

Storing `{ username, password }` as plain JSON in `localStorage` means any XSS vulnerability — or any JS loaded from the same origin — can read full credentials. Replace the stored payload with a server-issued "remember token" (a random string stored in the database with an expiry), and clear credentials from `localStorage` immediately after login succeeds. This is independent of the session-sharing bug.

---

## Conclusions

The session-sharing bug is structural, not a code typo. PHP's default behaviour is one session per origin, and the app relies on a single shared `PHPSESSID` cookie for both interfaces. The fix requires either distinct session names or distinct cookie scopes (separate paths or subdomains) so each interface maintains its own independent server-side session. Fix 1 (separate session names, applied in `start_secure_session()` and `api/login.php`) is the most direct change with the least surface area.
