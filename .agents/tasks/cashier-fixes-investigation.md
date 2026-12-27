# Cashier UX Fixes — Investigation Report

**File investigated:** `cashier.html` (all line numbers are approximate, counted from offset blocks)
**API investigated:** `api/receipts.php`

---

## Summary Answers

| # | Problem | Root Cause | Fixable? |
|---|---------|------------|---------|
| 1 | Adding quantity needs multiple taps | `addToCart()` always increments by 1; there is no quantity-picker step before the item enters the cart | Yes — add a bottom-sheet picker that fires on first tap |
| 2 | Edit-receipt Save button does nothing | `saveEditReceipt()` references `document.getElementById('edit-save-print-btn')` but that element **does not exist** in the HTML — only `edit-save-btn` exists — causing a JS crash before the `api()` call is ever reached | Yes — remove the dead reference |
| 3 | History shows only Edit, no View | `loadHistory()` renders exactly one button per card (`btn-edit-receipt`); no View button is generated | Yes — add a View button alongside Edit |

---

## Problem 1 — Adding quantity is still multiple taps

### What was implemented (the R2 inline strip)

`renderGrid()` (cashier.html ~line 735–770) renders each product card. When the product is **already in the cart** (`inCart.length > 0`), it injects a `card-qty-strip` overlay:

```html
<div class="card-qty-strip" onclick="event.stopPropagation()">
  <button class="card-qty-btn" onclick="cardChangeQty(${p.id},-1)">−</button>
  <span class="card-qty-num">${pillQty}</span>
  <button class="card-qty-btn" onclick="cardChangeQty(${p.id},1)">+</button>
</div>
```

When the product is **not yet in the cart**, `stripOrPill` is an empty string — no controls at all.

### What `addToCart()` does on the first tap

`addToCart(productId, unitId)` (cashier.html ~line 790–825):
- If the product has >1 unit, opens the unit-picker sheet (correct).
- If the product has exactly 1 unit (or falls through to the implicit base unit), it immediately calls `cart.push(…, qty: 1)`.

There is no quantity-entry step between the tap and the item landing in the cart at qty = 1. To change the quantity the cashier must then tap the small `+` button in the `card-qty-strip`, which only appears *after* the item is already in the cart.

### Why it still requires multiple taps

The design intention of R2 was to surface +/− controls on the card once the item is added. That works, but it means:

- **Tap 1** → item added at qty 1 (possibly behind a unit-picker sheet which is a second tap if multi-unit).
- **Taps 2…N** → tap `+` once per additional unit needed.

A cashier selling "5 × Mineral Water" must tap 5 times. On a busy shop floor that is too slow.

### Recommended fix (simplest approach)

Replace the first-tap behaviour with a **quantity-picker bottom sheet**. When the cashier taps a card for the first time (product not in cart, single-unit product):

1. Open a small bottom sheet showing the product name, price, and a numeric input pre-filled with `1`, plus − and + buttons and a single **"Add to Cart"** confirmation button.
2. The cashier adjusts the number (or just confirms 1) and taps "Add to Cart" once.
3. The sheet calls `addToCart(productId, unitId, qty)` with the chosen quantity.

For multi-unit products the existing unit-picker sheet can get the same numeric input appended after the user picks the unit — or simply combine both into one sheet (pick unit → then quantity, one confirm tap).

**Files to change:** `cashier.html` only.
**What to add:**
- A `qty-picker-sheet` HTML section (mirror the existing `.unit-sheet` pattern — backdrop + slide-up sheet).
- CSS for the sheet (reuse `.unit-sheet` styles with minor additions for the number input).
- A JS function `openQtyPickerSheet(productId, unitId)` that populates and shows the sheet.
- Modify `addToCart()`: when `unitId` is resolved and the item is not yet in cart, call `openQtyPickerSheet` instead of immediately pushing to cart.
- An "Add to Cart" handler inside the sheet that reads the numeric input and calls the existing push logic.

This keeps the full R2 inline strip intact for *adjusting* quantity after the fact — it just moves the initial quantity decision before the item enters the cart.

---

## Problem 2 — Edit Receipt: Save button not working

### Root cause — JavaScript crash on a non-existent element

`saveEditReceipt()` (cashier.html ~line 1455–1490):

```js
async function saveEditReceipt(andPrint) {
  if (editCart.length === 0) { toast('No items to add', 'info'); return; }

  const saveBtn      = document.getElementById('edit-save-btn');
  const savePrintBtn = document.getElementById('edit-save-print-btn');   // ← LINE THAT CRASHES
  saveBtn.disabled      = true;
  savePrintBtn.disabled = true;    // TypeError: Cannot set properties of null
  ...
}
```

`document.getElementById('edit-save-print-btn')` returns `null` because there is no element with that id in the HTML. The edit-actions section of the HTML (cashier.html ~line 400) is:

```html
<div class="edit-actions">
  <button class="edit-btn-cancel" onclick="closeEditSheet()">Cancel</button>
  <button class="edit-btn-save" id="edit-save-btn" onclick="saveEditReceipt(false)">
    <i class="bi bi-floppy"></i> Save
  </button>
</div>
```

There is no `edit-save-print-btn` element. It was removed from the HTML (per user message 7: "remove the save and print, just save is ok") but the JS function was never updated to match. The very first line after the early-return (`savePrintBtn.disabled = true`) throws `TypeError: Cannot set properties of null (setting 'disabled')`, which halts execution before the `api()` call is ever made.

### Secondary issue — API side

The PHP PUT handler (`api/receipts.php` ~line 575–600) is correct and complete: it accepts `{ id, new_items }`, validates ownership, deducts stock, and returns the updated receipt. The backend is not the problem; it never receives the request.

### Fix

In `saveEditReceipt()`, remove the two lines that reference `savePrintBtn`:

```js
// DELETE these two lines:
const savePrintBtn = document.getElementById('edit-save-print-btn');
savePrintBtn.disabled = true;

// And in the catch/finally blocks, also remove:
savePrintBtn.disabled = false;
```

That is the entire fix. The Save button will then work without any other changes.

---

## Problem 3 — Edit Receipt: No View button, only Edit

### Root cause — View button was never added

`loadHistory()` (cashier.html ~line 1200–1230) renders each receipt card with this exact template:

```js
el.innerHTML = items.map(r => `
  <div class="receipt-card">
    <div class="rc-top">
      <span class="rc-inv">${payIcon[r.payment_method] || '💵'} #${esc(r.invoice_number)}</span>
      <span class="rc-total">${fmt(r.total)}</span>
    </div>
    <div class="rc-sub">
      ${esc(r.customer_name || 'Walk-in')} · ${esc(r.payment_method || 'cash')} · ${fmtRelative(r.created_at)}
    </div>
    <div class="rc-actions">
      <button class="btn-edit-receipt" onclick="openEditSheet(${r.id})">
        <i class="bi bi-pencil-square"></i> Edit
      </button>
    </div>                            <!-- ← only one button -->
  </div>
`).join('');
```

No View button exists. The `.rc-actions` div has exactly one child. There is also no `openViewSheet()` function or any read-only receipt detail display anywhere in the file.

### Fix

Add a View button alongside Edit in the `rc-actions` div. It should open a read-only bottom sheet showing the receipt's existing items (using the same `GET api/receipts.php?id=` call already used by `openEditSheet()`). A simple approach:

1. Add a **View button** in the `rc-actions` template:
   ```html
   <button class="btn-view-receipt" onclick="openViewSheet(${r.id})">
     <i class="bi bi-eye"></i> View
   </button>
   ```
2. Add a `.btn-view-receipt` CSS class (similar to `.btn-edit-receipt` but with a neutral/grey accent).
3. Add a `viewReceiptSheet` HTML section (a full-screen slide-up sheet, same pattern as `edit-receipt-sheet`) that is read-only — shows the same items table from `openEditSheet()` but with no product search, no edit cart, and no Save button — just a Close button and optionally a Print button.
4. Add `openViewSheet(receiptId)` JS function that fetches the receipt and renders the read-only view.

---

## Evidence Summary

| Symbol | File | Lines (approx.) | Finding |
|--------|------|-----------------|---------|
| `renderGrid()` | cashier.html | ~735–770 | `stripOrPill` is empty string when product not in cart; no qty picker on first tap |
| `addToCart()` | cashier.html | ~790–825 | Immediately pushes `qty:1` on first tap for single-unit products |
| `cardChangeQty()` | cashier.html | ~830–838 | Correctly delegates to `changeQty()`, but only after first add |
| `.card-qty-strip` CSS | cashier.html | ~215–221 | Styled overlay — only rendered by `renderGrid()` when already in cart |
| `saveEditReceipt()` | cashier.html | ~1455–1495 | `document.getElementById('edit-save-print-btn')` → `null` → crash before API call |
| `edit-actions` HTML | cashier.html | ~395–405 | Only `edit-save-btn` exists; `edit-save-print-btn` does not exist in DOM |
| `loadHistory()` | cashier.html | ~1200–1235 | `rc-actions` has only one `btn-edit-receipt` button; no View button generated |
| PUT handler | api/receipts.php | ~565–760 | Accepts `{id, new_items}`, validates, executes, returns updated receipt — no bugs |

---

## Conclusions

All three problems are in `cashier.html` only. The backend (`api/receipts.php`) is working correctly. No schema changes or new API endpoints are needed.

- **Problem 1** requires a small UI addition (qty-picker sheet) and a one-line change to `addToCart()`.
- **Problem 2** is a 3-line JS fix (remove dead `savePrintBtn` references).
- **Problem 3** requires a new read-only view sheet (HTML + CSS + ~30 lines of JS) and one new button in the `loadHistory()` template.
