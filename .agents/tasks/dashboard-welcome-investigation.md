# Dashboard Welcome Text — Investigation Report

## Summary Answer

All three strings on the desktop app dashboard welcome banner are **hardcoded directly in `index.html`**. None of them are fetched from the database or driven by the system settings API. The `COMPANY_INFO` object is loaded from `api/company-settings.php` on startup, but `initializeCompanySettings()` only populates that JS object — it **never writes the values back into the welcome banner DOM elements**. The banner stays static from the moment the page loads.

---

## Evidence

### String 1 — "Welcome to ShelfSense"

**File:** `index.html`  
**Line:** 639 (hardcoded in HTML)

```html
<!-- Welcome Banner -->
<div class="card mb-4" style="background: linear-gradient(135deg, #00b4db 0%, #0083b0 100%); color: white;">
  <div class="card-body">
    <div class="row align-items-center">
      <div class="col-md-2 text-center">
        <img src="assets/shelfsense-logo.jpeg" alt="Company Logo" ...>
      </div>
      <div class="col-md-10">
        <h3 class="mb-1">Welcome to ShelfSense</h3>        <!-- LINE 639 — hardcoded -->
        <p class="mb-0">POS & Inventory System</p>         <!-- LINE 640 — hardcoded -->
        <small class="opacity-75">Track Stock. Prevent Loss. Grow Profit.</small>  <!-- LINE 641 — hardcoded -->
      </div>
    </div>
  </div>
</div>
```

The `<h3>` has no `id` attribute, so there is no DOM handle that JavaScript could use to update it.

---

### String 2 — "POS & Inventory System"

**File:** `index.html`  
**Line:** 640 (hardcoded in HTML, same block as above)

This is a plain `<p>` with no `id`. It is never referenced in JavaScript.

> Note: the database table `company_settings` stores a related key `company_subtitle` (default value `'POS & Inventory'`), but that value is loaded into `COMPANY_INFO.subtitle` only — it is used in receipts and the company-settings form, **not** in this banner paragraph.

---

### String 3 — "Track Stock. Prevent Loss. Grow Profit."

**File:** `index.html`  
**Lines:** 508, 641, 3659 (all hardcoded)

Three separate occurrences, all literal strings:

| Line | Context |
|------|---------|
| 508  | Login screen tagline (`<p class="text-muted mb-1">`) |
| 641  | Dashboard welcome banner (`<small>`) |
| 3659 | Sidebar footer branding block (`<div>`) |

Also appears in `desktop/main.js` at line 1134, inside the "About" dialog string — also hardcoded.

---

## The COMPANY_INFO / API Path (Why It Doesn't Help Here)

`index.html` does load company name from the database:

```js
// index.html line 3860
let COMPANY_INFO = {
  name: "ShelfSense",
  subtitle: "POS & Inventory",
  ...
};

// index.html line 3871
async function initializeCompanySettings() {
  const data = await apiCall('api/company-settings.php');
  if (data.success && data.settings) {
    COMPANY_INFO.name = data.settings.company_name || COMPANY_INFO.name;
    COMPANY_INFO.subtitle = data.settings.company_subtitle || COMPANY_INFO.subtitle;
    // ...
  }
}

// Called at startup, index.html line 8692
initializeCompanySettings();
```

**API endpoint:** `GET api/company-settings.php`  
**Database table:** `company_settings`  
**Relevant keys:** `company_name`, `company_subtitle`

`COMPANY_INFO.name` is used in receipts, the company settings form, the About dialog, and the owner/cashier pages — but it is **never injected into the dashboard welcome banner** (`<h3>` or `<p>` at lines 639–641). The `loadDashboard()` function (line 4636) only updates the five stat-card elements (`total-products`, `total-stock`, etc.) and the low-stock alert list; it does not touch the banner at all.

---

## Conclusions

| String | Source | Dynamic? | File / Line |
|--------|--------|----------|-------------|
| `Welcome to ShelfSense` | Hardcoded HTML | ❌ No | `index.html:639` |
| `POS & Inventory System` | Hardcoded HTML | ❌ No | `index.html:640` |
| `Track Stock. Prevent Loss. Grow Profit.` | Hardcoded HTML | ❌ No | `index.html:641` (also 508, 3659) |

The user asked whether the desktop app dashboard heading should take the company name from system settings (as the owner/cashier pages already do). Currently it does not — the banner text is static HTML that will always read "Welcome to ShelfSense" regardless of what is saved in System Settings.

---

## Recommended Fix (not implemented)

**To make the banner dynamic:**

1. Add `id` attributes to the two banner elements in `index.html` (lines 639–641):

   ```html
   <h3 class="mb-1" id="dashboard-welcome-heading">Welcome to ShelfSense</h3>
   <p class="mb-0" id="dashboard-welcome-subtitle">POS & Inventory System</p>
   ```

2. After `initializeCompanySettings()` resolves, update the DOM with the loaded values:

   ```js
   async function initializeCompanySettings() {
     // ... existing fetch code ...
     // After updating COMPANY_INFO:
     const heading = document.getElementById('dashboard-welcome-heading');
     const subtitle = document.getElementById('dashboard-welcome-subtitle');
     if (heading) heading.textContent = `Welcome to ${COMPANY_INFO.name}`;
     if (subtitle) subtitle.textContent = COMPANY_INFO.subtitle;
   }
   ```

   This keeps "Welcome to ShelfSense" as the visible default while the page loads, then replaces it with the value stored in `company_settings.company_name` once the API responds.

3. The tagline "Track Stock. Prevent Loss. Grow Profit." appears three times in `index.html` and once in `desktop/main.js`. Since this is an application tagline rather than a business-specific setting, it is reasonable to leave it hardcoded — but if the user wants it configurable, a `company_tagline` key should be added to the `company_settings` table and exposed in the System Settings form.
