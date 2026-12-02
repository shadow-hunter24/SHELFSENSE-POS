# C F Trading ENT POS — Client Setup Guide

This guide covers everything you need to do after installing the desktop app
on a client's shop PC to get the full system running — desktop app, mobile
cashier pages, owner dashboard, and remote access via Tailscale.

Estimated time: **20–30 minutes**

---

## Prerequisites

- The desktop installer has been run on the shop PC
  (`C F Trading ENT POS-Setup-1.1.0.exe`)
- The shop PC is connected to the internet
- You have access to the client's email address to create a Tailscale account

---

## Step 1 — First Login on the Desktop App

1. Launch **C F Trading ENT POS** from the desktop shortcut
2. The app generates a random first-run password and writes it to:
   ```
   C:\Users\[username]\AppData\Roaming\C F Trading ENT POS\FIRST_RUN_PASSWORD.txt
   ```
   Open that file and note the password
3. Log in with username **admin** and that password
4. You are immediately prompted to **change the password** — set something
   the shop owner will remember
5. The file is deleted automatically after the password is changed

---

## Step 2 — Set Up Company Branding

1. In the desktop app, go to **System Settings**
2. Fill in the client's details:
   - **Company Name** (appears on receipts and mobile login screens)
   - **Services/Subtitle** (e.g. "Wholesale & Retail")
   - **Location** (e.g. "Shop 4, Main Market, Accra")
   - **Phone** (e.g. "0244 123 456")
   - **Email** and **Website** (optional)
3. Click **Save Company Information**
4. The logo on the login screen and receipts updates immediately

---

## Step 3 — Add Employee Accounts

1. Go to **User Management** in the desktop app
2. For each cashier, click **Add User**:
   - Username (e.g. `kwame`, `ama`) — no spaces, lowercase
   - Temporary password (at least 8 characters)
   - Role: **User**
3. Check **Force password change on next login** so each employee sets
   their own password on first sign-in
4. Add the owner as a second **Admin** account if they want their own
   desktop login separate from the master admin

---

## Step 4 — Add Products

Use one of these methods:

**Option A — Bulk Import (fastest for large catalogues)**
1. Go to **Product Management → Bulk Import**
2. Download the CSV template
3. Fill in: Product Name, Cost Price, Selling Price, Quantity, Expiry Date
4. Upload the file — products and opening stock are created in one step

**Option B — Add Individually**
1. Go to **Product Management → Add New Product**
2. Enter name, cost price, selling price, reorder point
3. Set initial quantity and expiry details if applicable
4. Click **Add Product**

---

## Step 5 — Install Tailscale on the Shop PC

1. Download Tailscale from **tailscale.com/download** (Windows)
2. Install and launch it
3. Click **Sign in** — create a new account using the **client's email address**
   (each client must have their own Tailscale account)
4. Verify the email and complete sign-in
5. Note the machine name shown in the Tailscale tray icon, e.g.:
   ```
   shop-pc.tailcde656.ts.net
   ```

---

## Step 6 — Enable HTTPS Serve (required for Android PWA install)

1. Open **PowerShell** on the shop PC (search "PowerShell" in Start)
2. Run this command **once**:
   ```powershell
   & "C:\Program Files\Tailscale\tailscale.exe" serve --bg 8000
   ```
3. You should see:
   ```
   Available within your tailnet:
   https://shop-pc.tailcde656.ts.net/
   |-- proxy http://127.0.0.1:8000
   Serve started and running in the background.
   ```
4. This persists across reboots — you only do this once per PC

5. Enable HTTPS certificates in the Tailscale admin:
   - Go to **https://login.tailscale.com/admin/dns**
   - Scroll to **HTTPS Certificates** and toggle it ON

---

## Step 7 — Set Up Staff Tailscale Access

The recommended approach is **two Tailscale accounts** — one for the owner
and one shared among all staff. This avoids sharing the owner's credentials
and makes it easy to rotate access when an employee leaves.

**Create a second Tailscale account for staff:**
1. Go to **https://tailscale.com** → Sign up with a new email
   (e.g. `shopname.staff@gmail.com` — a Gmail created for the shop)
2. Add the shop PC to this account as well:
   - Open Tailscale on the shop PC
   - Go to tray icon → **Switch account** → add the staff account
   - The shop PC now appears in both tailnets

   > **Alternative:** Use only one tailnet (the owner's). Add the shop PC
   > to the owner's account, then share it with the staff account using
   > Tailscale's **node sharing** feature (admin panel → Machines →
   > Share). Staff can then reach the shop PC from their own sign-in.

**Simpler single-account approach (most practical for small shops):**
- Create **one Tailscale account** with an email like `shopname.pos@gmail.com`
- Share the **email and password** only with the shop owner
- Each employee phone signs into this same account
- When an employee leaves: change the account password → all phones log out
  → reconnect remaining employees with the new password (takes ~2 minutes)

---

## Step 8 — Connect Employee Phones to Tailscale

For **each employee phone**:

1. Install **Tailscale** from the Play Store (Android) or App Store (iPhone)
2. Open Tailscale → tap **Sign in**
3. Enter the **staff Tailscale account** email and password
   (this is the shared `shopname.pos@gmail.com` account — not the owner's)
4. The phone joins the tailnet and can reach the shop PC

> **When an employee leaves:** Change the staff account password →
> all phones get logged out → reconnect remaining employees by signing
> in again with the new password. Takes about 2 minutes.

---

## Step 9 — Install the Cashier PWA on Staff Phones

The HTTPS domain from Step 6 will be:
```
https://[machine-name].[tailnet].ts.net
```
For example: `https://shop-pc.tailcde656.ts.net`

**On each cashier's phone (Android — Chrome):**
1. Make sure Tailscale is connected (green icon)
2. Open Chrome and go to:
   ```
   https://[machine-name].ts.net/cashier.html
   ```
3. Log in with the employee's username and password
4. Tap Chrome menu **⋮ → Add to Home Screen**
5. Confirm — the **Cashier** app icon appears on the home screen

**On iPhone (Safari):**
1. Open Safari and go to the same URL
2. Tap the **Share** button (box with arrow)
3. Scroll down → **Add to Home Screen** → Add

---

## Step 10 — Install the Owner Dashboard PWA

**On the owner's phone:**
1. Install Tailscale and sign in with the **account credentials** (the owner
   knows the password — employees use the pre-auth key)
2. Open Chrome/Safari and go to:
   ```
   https://[machine-name].ts.net/owner.html
   ```
3. Log in with the **admin** account
4. Add to Home Screen as **Owner**

The owner dashboard shows live sales, alerts, staff performance, P&L,
and price controls — admin access only.

---

## Step 11 — Test Everything

Before leaving the client, verify:

- [ ] Desktop app opens and shows the correct company name/logo
- [ ] Can add a product and set stock
- [ ] Can create a receipt and print it
- [ ] Cashier page loads on a staff phone with correct branding
- [ ] A test sale from the cashier page appears in desktop Receipt History
- [ ] Owner dashboard shows the test sale
- [ ] Removing and re-adding a Tailscale device works (test with one phone)

---

## Handover Checklist — Leave With the Client

Print or send this to the shop owner after setup:

| Item | Details |
|---|---|
| Desktop app URL | Installed on shop PC |
| Admin username | `admin` |
| Admin password | *(set in Step 1)* |
| Cashier page | `https://[name].ts.net/cashier.html` |
| Owner page | `https://[name].ts.net/owner.html` |
| Tailscale account | *(client's email)* |
| Tailscale password | *(owner keeps this)* |
| Staff Tailscale account | `shopname.pos@gmail.com` |
| Staff Tailscale password | *(share with cashiers)* |
| Tailscale admin | `https://login.tailscale.com/admin/machines` |

---

## Common Issues

**"Connection error" on the cashier page**
- Check Tailscale is connected on the phone (green icon)
- Check the desktop app is running on the shop PC
- Verify the URL is correct

**"Session expired" on cashier page**
- Sessions last 8 hours — normal after a full day if the app was idle
- Just log in again

**New employee phone won't connect**
- Use the pre-auth key (Step 8) — not the account password
- Make sure Tailscale is installed and the key is pasted correctly

**Employee left — revoke access**
- Change the staff Tailscale account password
- All employee phones are signed out automatically
- Reconnect remaining employees by signing in with the new password
- Takes about 2 minutes

**Price changed on desktop but not on cashier page**
- The cashier page refreshes stock after each sale
- Pull-to-refresh or reload the page to see the latest prices

**Shop PC IP changed and local access broke**
- Use the Tailscale HTTPS URL instead — it always works regardless of local IP
- Or set a static local IP in the router admin panel

---

## Support Contact

For technical issues with the POS system, contact:

**Developer:** Ahmed Manuel Boateng  
**GitHub:** https://github.com/shadow-hunter24/SHELFSENSE-POS

---

*C F Trading ENT POS v1.1.0*
