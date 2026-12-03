# C F Trading ENT POS — Client Setup Guide

Complete setup from scratch after installing the desktop app on a client's shop PC.

**Estimated time:** 20–30 minutes

---

## Step 1 — First Login on the Desktop App

1. Launch **C F Trading ENT POS** from the desktop shortcut or Start Menu
2. On the **very first launch**, the app creates an admin account with a
   randomly generated password and writes it to a file in the app's data folder.
   Open **File Explorer** and navigate to:
   ```
   C:\Users\[username]\AppData\Roaming\C F Trading ENT POS\
   ```
   > **Tip:** Paste this into the File Explorer address bar:
   > `%APPDATA%\C F Trading ENT POS\`

3. Open the file `FIRST_RUN_PASSWORD.txt` — it contains:
   ```
   Username : admin
   Password : (16-character random password)
   ```
4. Log in to the desktop app with **admin** and that password
5. Go to **System Settings → Change Password** and set a permanent password
   the shop owner will remember
6. The `FIRST_RUN_PASSWORD.txt` file is **deleted automatically** after
   the password is successfully changed

> **If the file doesn't exist:** An admin account was already created
> (e.g. during a previous install or test run). Reset by opening the
> database or reinstalling fresh — or contact the developer.

---

## Step 2 — Set Up Company Branding

1. Go to **System Settings** in the desktop app
2. Fill in the client's details:
   - **Company Name** — appears on receipts and mobile login screens
   - **Services/Subtitle** — e.g. "Wholesale & Retail"
   - **Location** — e.g. "Shop 4, Main Market, Accra"
   - **Phone** — e.g. "0244 123 456"
   - **Email** and **Website** — optional
3. Click **Save Company Information**
4. All pages (desktop, cashier, owner) update immediately

---

## Step 3 — Add Employee Accounts

1. Go to **User Management** in the desktop app
2. For each cashier, click **Add User**:
   - Username (e.g. `kwame`, `ama`) — lowercase, no spaces
   - Temporary password (at least 8 characters)
   - Role: **User**
3. Click **Add User** — the account is created immediately
4. Tell each employee their username and temporary password verbally

> **To force a password change on first login:**
> Edit the user → check **"Force password change on next login"** → Save.
> The employee will be prompted to set a new password before they can use the app.
> This is optional — by default employees keep the password you set.

5. The admin account itself can also have a second admin created for the owner
   (optional — they can share the main admin account)

---

## Step 4 — Add Products

**Option A — Bulk Import (fastest for large catalogues)**
1. Go to **Product Management → Bulk Import**
2. Click **Download Template** to get the CSV format
3. Fill in columns: `Product Name, Cost Price, Selling Price, Quantity, Expiry Date`
   - Expiry Date is optional — leave blank for non-perishables
4. Upload the filled CSV file
5. Review the preview → click **Import**

**Option B — Add Individually**
1. Go to **Product Management → Add New Product**
2. Enter name, cost price, selling price, reorder point, initial quantity
3. Tick **Has expiry date** for perishable products and fill in the first batch details
4. Click **Add Product**

---

## Step 5 — Install Tailscale on the Shop PC

1. Download from **tailscale.com/download** (Windows)
2. Install and launch Tailscale
3. Click **Sign in** — create a new account with the **client's email address**
   > Each client must have their own Tailscale account — do not use your personal account
4. Complete email verification
5. Run `tailscale serve` to get the HTTPS URL (see Step 6)

---

## Step 6 — Enable HTTPS Serve and Get the Mobile URL

1. Open **PowerShell** on the shop PC
2. Run this command **once**:
   ```powershell
   & "C:\Program Files\Tailscale\tailscale.exe" serve --bg 8000
   ```
3. It prints the HTTPS URL:
   ```
   https://[machine-name].[tailnet].ts.net (tailnet only)
   |-- / proxy http://127.0.0.1:8000
   ```
4. **Note down this URL** — this is the base for all mobile access

5. Enable HTTPS certificates so Android install works:
   - Go to **https://login.tailscale.com/admin/dns**
   - Scroll to **HTTPS Certificates** → toggle **ON**

**The mobile links for this client will be:**
```
Cashier: https://[machine-name].[tailnet].ts.net/cashier.html
Owner:   https://[machine-name].[tailnet].ts.net/owner.html
```

> **To get the URL any time later**, run on the shop PC:
> ```powershell
> & "C:\Program Files\Tailscale\tailscale.exe" serve status
> ```

> **`tailscale serve` persists across reboots** — you only run it once per PC.

---

## Step 7 — Set Up Staff Tailscale Access

One Tailscale account for the whole shop. Staff devices join using a
**pre-auth key** — they never need the account password, and removing
a leaving employee takes 30 seconds.

**Generate a reusable pre-auth key:**
1. Go to **https://login.tailscale.com/admin/settings/keys**
2. Click **Generate auth key**
3. Set options:
   - ✅ **Reusable** — same key works for every employee phone
   - ✅ **Ephemeral** — device auto-removes after long inactivity
   - Expiry: **90 days** (maximum on free plan)
   - Tags: leave empty
4. Click **Generate key** and copy it — looks like `tskey-auth-kXXXXXXXXX`
5. Save it securely — use this for every new employee phone

> Existing connected devices are **not** affected when the key expires.
> You only need a new key when adding a new device after expiry.

---

## Step 8 — Connect Employee Phones to Tailscale

The pre-auth key option is in the **browser sign-in page**, not the app UI.

**On Android (Chrome) or iPhone (Safari):**
1. Install **Tailscale** from Play Store / App Store
2. Open Tailscale → tap **Sign in**
   — the app opens a browser page
3. On that browser page, **scroll to the bottom**
4. Tap **"Sign in with auth key"** (small link at the bottom)
5. Paste the pre-auth key → tap **Sign in**
6. The phone joins the tailnet — appears in admin panel by device name

> **When an employee leaves:**
> Go to **https://login.tailscale.com/admin/machines** →
> find their device by name → click **Remove**.
> Their access ends in seconds. No password change. Everyone else stays connected.

**Owner's phone:** sign in normally with the account email and password
(not the pre-auth key) for full account access.

---

## Step 9 — Install the Cashier PWA on Staff Phones

1. Make sure Tailscale is connected on the phone (green icon)
2. Open **Chrome** (Android) or **Safari** (iPhone) and go to:
   ```
   https://[machine-name].[tailnet].ts.net/cashier.html
   ```
3. Log in with the employee's username and password
4. **Android:** Chrome shows an install banner, or tap ⋮ → **Add to Home Screen**
5. **iPhone:** Tap the Share button → **Add to Home Screen** → Add
6. The **Cashier** app icon appears on the home screen

---

## Step 10 — Install the Owner Dashboard PWA

1. Connect owner's phone to Tailscale (sign in with account credentials)
2. Open **Chrome** / **Safari** and go to:
   ```
   https://[machine-name].[tailnet].ts.net/owner.html
   ```
3. Log in with the **admin** account
4. Add to Home Screen as **Owner**

---

## Step 11 — Test Everything

Before leaving the client, verify:

- [ ] Desktop app opens showing correct company name and logo
- [ ] Can add a product and set stock quantity
- [ ] Can create a receipt on the desktop — appears in Receipt History
- [ ] Cashier page loads on a staff phone with correct branding
- [ ] A test sale from the cashier page appears in desktop Receipt History
- [ ] Owner dashboard shows the test sale on the phone
- [ ] Tailscale URL works with the app running, fails when app is closed (expected)

---

## Handover — Leave This With the Client

Fill in and print/send to the shop owner after setup:

| Item | Value |
|---|---|
| Desktop shortcut | C F Trading ENT POS (desktop / Start Menu) |
| Admin username | `admin` |
| Admin password | *(set in Step 1)* |
| Cashier page URL | `https://[machine-name].[tailnet].ts.net/cashier.html` |
| Owner page URL | `https://[machine-name].[tailnet].ts.net/owner.html` |
| Tailscale account | *(client's email)* |
| Tailscale password | *(owner keeps this — do not share)* |
| Staff pre-auth key | `tskey-auth-kXXXXXXXXX` |
| Tailscale admin | `https://login.tailscale.com/admin/machines` |
| Data folder | `%APPDATA%\C F Trading ENT POS\` |

> **Important for the owner:**
> The desktop app must be running on the shop PC for mobile access to work.
> Keep the shop PC on during business hours with the app always open.

---

## Common Issues

**"Not Found" or "404" on the mobile URL**
- Make sure the **C F Trading ENT POS** desktop app is running on the shop PC
- The app must be open — it runs the server. Closed app = dead URL

**"Connection error" on the cashier/owner page**
- Check Tailscale is connected on the phone (green icon in the Tailscale app)
- Check the desktop app is running on the shop PC

**"Session expired" on cashier page**
- Sessions last 8 hours — normal after a full day
- Just log in again

**Can't find FIRST_RUN_PASSWORD.txt**
- Navigate to `%APPDATA%\C F Trading ENT POS\` in File Explorer
- If the file is not there, the password was already changed or the admin
  already existed — contact the developer to reset

**New employee phone won't connect via Tailscale**
- Follow Step 8 exactly — the auth key option is in the **browser page**
  that opens, not the Tailscale app itself
- Scroll to the bottom of the browser page to find "Sign in with auth key"

**Employee left — revoke access**
- Go to `https://login.tailscale.com/admin/machines`
- Find their device by name → click **Remove**
- Access ends in seconds — no password change, no effect on others

**Price changed on desktop not showing on cashier page**
- The cashier page refreshes stock after each sale
- Pull-to-refresh or reload the page to see latest prices immediately

**Tailscale URL changed / stopped working**
- Run on the shop PC: `& "C:\Program Files\Tailscale\tailscale.exe" serve status`
- If serve is not running, re-run: `& "C:\Program Files\Tailscale\tailscale.exe" serve --bg 8000`

---

## Support

**Developer:** Ahmed Manuel Boateng
**GitHub:** https://github.com/shadow-hunter24/SHELFSENSE-POS

---

*C F Trading ENT POS v1.2.1*
