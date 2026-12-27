# Receipt Edit Feature — Investigation Report

## Executive Summary

The cashier history tab shows a minimal read-only list of receipts with no view button, no detail expansion, and no print option. The owner page (`index.html`) has a full view/print modal that can be reused. `api/receipts.php` supports `GET` (list + single by id), `POST` (create), and `DELETE` (admin-only) but has **no PUT or PATCH handler** — a new update endpoint must be added. Receipt items can be surgically updated (the delete path already shows how to restore stock item-by-item), so the right design is a PUT that accepts the full new item list, diffs it against the original, restores stock for removed/reduced items, deducts for added/increased items, and replaces the `receipt_items` rows. The cashier page already has a full product grid + unit picker that can be reused inside the edit flow with no new product-fetching code.

---

## Q1 — cashier.html: History Tab

**How receipts are currently displayed**

`cashier.html` lines 294–301 define the tab container. The `loadHistory()` function (lines 937–965) fetches `api/receipts.php` (GET, no params) and renders each receipt as a `.receipt-card` div.

Each card shows:
- Payment icon (emoji) + invoice number (`r.invoice_number`)
- Total amount (`r.total`)
- Customer name (`r.customer_name || 'Walk-in'`)
- Payment method
- Relative timestamp (`fmtRelative(r.created_at)`)

**Is there a view/detail button?** No. The card is a plain `<div>` with no button, no click handler, and no expand/modal logic.

**Which API endpoint?** `api/receipts.php` via GET with no query params (returns the calling user's own receipts because the API filters by `created_by = session user_id` for non-admin roles — lines 342–344 of `receipts.php`).

**Response shape (list):**
```json
{
  "items": [
    {
      "id": 12,
      "invoice_number": "INV-20250601-143022",
      "customer_name": "Walk-in Customer",
      "customer_phone": "",
      "customer_address": "",
      "dealer_name": "",
      "company_name": "...",
      "company_location": "...",
      "subtotal": 45.00,
      "discount": 0.00,
      "total": 45.00,
      "total_cost": 30.00,
      "total_profit": 15.00,
      "profit_margin": 33.33,
      "cash_received": 50.00,
      "change_given": 5.00,
      "payment_method": "cash",
      "payment_reference": "",
      "created_by": 3,
      "created_by_username": "alice",
      "created_at": "2025-06-01 14:30:22",
      "products": "Milo 500g, Sugar 1kg"   /* GROUP_CONCAT from JOIN */
    }
  ]
}
```

The list response does **not** include `items[]` (line items). That requires a separate GET by id.

---

## Q2 — api/receipts.php: Supported Actions

| Method | Params | Action |
|--------|--------|--------|
| GET | (none) | List receipts; non-admin filtered to `created_by` = session user |
| GET | `?id=N` | Single receipt with `items[]` array attached |
| POST | JSON body | Create receipt + deduct stock |
| DELETE | `?id=N` | Admin-only: delete receipt, restore stock, delete linked credit sale |
| PUT / PATCH | — | **Not implemented** |

**Single receipt response shape (GET ?id=N):**
```json
{
  "id": 12,
  "invoice_number": "INV-...",
  "customer_name": "...",
  "customer_phone": "...",
  "customer_address": "...",
  "dealer_name": "...",
  "company_name": "...",
  "company_location": "...",
  "subtotal": 45.00,
  "discount": 0.00,
  "total": 45.00,
  "total_cost": 30.00,
  "total_profit": 15.00,
  "profit_margin": 33.33,
  "cash_received": 50.00,
  "change_given": 5.00,
  "payment_method": "cash",
  "payment_reference": "",
  "created_by": 3,
  "created_by_username": "alice",
  "created_at": "2025-06-01 14:30:22",
  "items": [
    {
      "id": 55,
      "receipt_id": 12,
      "product_id": 7,
      "product_name": "Milo 500g",
      "sku": "MIL500",
      "quantity": 2,
      "unit_price": 15.00,
      "total_price": 30.00,
      "cost_price": 10.00,
      "profit": 10.00,
      "batch_id": null,
      "expiry_date": null,
      "unit_id": 4,
      "unit_name": "Tin",
      "unit_abbreviation": "tin",
      "quantity_in_base_unit": 2.0
    }
  ]
}
```

The `items` query (`receipts.php` lines 326–333) does a LEFT JOIN to `products` and uses `COALESCE(ri.product_name, p.name, 'Deleted Product')` so deleted products are handled gracefully.

**Existing update endpoint:** None. The PHP file falls through to a 405 `Method not allowed` for anything that isn't GET, POST, or DELETE.

---

## Q3 — Database Schema

### `receipts` table (all columns from db.php + ALTER TABLE additions)

| Column | Type | Notes |
|--------|------|-------|
| id | INTEGER PK AUTOINCREMENT | |
| invoice_number | TEXT UNIQUE NOT NULL | |
| customer_name | TEXT | |
| customer_phone | TEXT | |
| customer_address | TEXT | |
| dealer_name | TEXT | |
| company_name | TEXT | |
| company_location | TEXT | |
| subtotal | REAL DEFAULT 0 | sum of item totals before discount |
| discount | REAL DEFAULT 0 | receipt-level discount |
| total | REAL DEFAULT 0 | subtotal − discount |
| total_cost | REAL DEFAULT 0 | sum of item cost_price × qty |
| total_profit | REAL DEFAULT 0 | total − total_cost |
| profit_margin | REAL DEFAULT 0 | (total_profit / total) × 100 |
| cash_received | REAL DEFAULT 0 | |
| change_given | REAL DEFAULT 0 | |
| payment_method | TEXT DEFAULT 'cash' | cash / mobile_money / credit / card |
| payment_reference | TEXT | |
| created_by | INTEGER | FK → users.id |
| created_by_username | TEXT | denormalised copy |
| created_at | TEXT DEFAULT CURRENT_TIMESTAMP | |

### `receipt_items` table

| Column | Type | Notes |
|--------|------|-------|
| id | INTEGER PK AUTOINCREMENT | |
| receipt_id | INTEGER NOT NULL | FK → receipts.id CASCADE DELETE |
| product_id | INTEGER | FK → products.id SET NULL on delete |
| product_name | TEXT | denormalised; survives product deletion |
| quantity | INTEGER NOT NULL | selling unit qty |
| unit_price | REAL NOT NULL | per selling unit |
| total_price | REAL NOT NULL | quantity × unit_price |
| cost_price | REAL DEFAULT 0 | per selling unit cost |
| profit | REAL DEFAULT 0 | discount-adjusted item profit |
| batch_id | INTEGER | FK → stock_batches.id |
| expiry_date | TEXT | FIFO-resolved expiry |
| unit_id | INTEGER | FK → product_units.id |
| unit_name | TEXT | denormalised |
| unit_abbreviation | TEXT | denormalised |
| quantity_in_base_unit | REAL | qty × conversion_factor |

### Can items be added/removed from an existing receipt?

There is no existing mechanism for this. However the DELETE path (lines 455–510) already demonstrates exactly the needed stock-restore logic (loop over `receipt_items`, restore `stock.quantity`, write `stock_movements` with type `receipt_delete_restore`). A PUT endpoint can reuse that pattern: diff old items vs new items, restore stock for removed/reduced items, deduct for added/increased items, then DELETE + re-INSERT the `receipt_items` rows and UPDATE the `receipts` totals.

---

## Q4 — index.html: Owner Receipt View/Edit UI

The owner page has two relevant UI surfaces:

**1. Receipt history list (`renderReceiptHistoryPage`, line 6871)**  
A Bootstrap table with columns: invoice number, products, customer, total, (profit for admin), date, cashier, and an action column with **View** (`viewReceipt`) and **Print** (`viewAndPrintReceipt`) buttons. No edit button.

**2. `receiptModal` (lines 1988–2010)**  
A `modal.fade` Bootstrap modal with `id="receiptModal"`. Its body (`id="receipt-print-content"`) is populated by `displayReceiptModal(receipt)` (lines 6975–7095). That function renders the full thermal-style receipt (company header, dividers, items table with all borders, totals, payment method, change, thank-you footer) entirely as inline-HTML injected into the modal body.

The print button in the footer calls `printReceipt()` which opens a print window using the modal body's HTML.

**There is no edit form for receipts in `index.html`** — only view + print. The owner page does have a full *create* receipt form (`form-receipt`, section `section-receipts`, lines ~6203–6808) with product autocomplete, unit picker, customer autofill, discount logic, and payment method selection. But this is a full creation form, not a per-receipt editor.

**What we can reuse in cashier.html:**
- The `displayReceiptModal` HTML template (the receipt rendering logic) — adapt it to the cashier's dark theme.
- The `GET ?id=N` fetch pattern (`viewReceipt` lines 6953–6957).

---

## Q5 — Stock Impact

### On create (POST)
`receipts.php` lines 174–310:
1. Checks `stock.quantity >= requested qty` before proceeding.
2. For products with `has_expiry = 1`: deducts from `stock_batches` FIFO (oldest expiry first), deletes a batch when it hits 0.
3. Always: `UPDATE stock SET quantity = quantity - quantity_in_base_unit WHERE product_id = ?`
4. Writes a `stock_movements` row with `movement_type = 'deduction'`, `reference_type = 'receipt'`, `reference_id = receipt_id`.

### On delete (DELETE)
`receipts.php` lines 497–510:
- Loops `receipt_items` for the receipt.
- `UPDATE stock SET quantity = quantity + qty WHERE product_id = ?`
- Writes `stock_movements` with `movement_type = 'receipt_delete_restore'`.
- **Does not restore `stock_batches`** — batch entries that were deleted are not recreated (by design; expiry FIFO depletion is irreversible at the batch level).

### For the new edit/update endpoint

When a cashier adds a new item to an existing receipt:
1. **Deduct stock** for the new item (same as create: check availability, deduct `stock.quantity`, record movement type `'receipt_edit_addition'`).
2. For products with expiry: apply FIFO batch deduction.

When a cashier removes an item or reduces quantity:
1. **Restore stock** using the same logic as DELETE: `UPDATE stock SET quantity = quantity + qty`.
2. Write movement with type `'receipt_edit_removal'`.
3. **Do not attempt to restore `stock_batches`** — this is consistent with the delete path and avoids expiry accounting errors.

When quantity is changed (increase or decrease), compute the delta and apply it directionally.

**Constraint:** The PUT endpoint must be accessible to the `user` role (not admin-only). The existing DELETE is admin-only; the PUT should not be.

---

## Q6 — cashier.html: Cart/Product Selection UI Structure

The sell tab (lines 227–241) has:
- A search bar (`#prod-search`) calling `filterProducts()` on input.
- An auto-generated category scroll bar (`#cat-scroll`) built by `buildCategories()` (lines 547–561) from the first word of product names appearing ≥2 times. Only shown when >0 categories exist.
- A product grid (`#prod-grid`) rendered by `renderGrid()` (lines 579–618).

**Product card click flow:**
1. `onclick="addToCart(productId)"` on each non-OOS card.
2. `addToCart(productId, unitId?)` (lines 631–698):
   - If product has >1 unit: calls `openUnitSheet(productId)` which shows a bottom sheet.
   - If only 1 unit or unitId supplied: adds directly to `cart[]`.
3. Cart state is `let cart = []` — array of `{id, unit_id, unitName, unitAbbr, price, conv, qty}`.
4. Product data comes from `let allProducts = []` and `let unitGroups = {}` loaded at startup via `api/products.php` and `api/product-units.php`.

**The unit picker sheet** (`.unit-sheet`, lines 303–312) is a fixed bottom drawer listing all units for a product. It's self-contained with `openUnitSheet()` / `closeUnitSheet()`.

**Reuse strategy for edit mode:** The same `allProducts`, `unitGroups`, `renderGrid()`, `addToCart()`, and unit sheet can drive adding items to an existing receipt. No new product-fetching code needed. The edit view should maintain a separate `editCart[]` state rather than clobbering the active `cart[]`.

---

## Conclusions & Recommendations

### What to build

**A. `api/receipts.php` — add PUT handler**

Accepts:
```json
{
  "customer_name": "...",
  "customer_phone": "...",
  "items": [
    { "product_id": 7, "unit_id": 4, "quantity": 3, "unit_price": 15.00 }
  ],
  "payment_method": "cash",
  "cash_received": 50.00,
  "change_given": 5.00,
  "discount": 0.00
}
```

Steps:
1. Fetch old `receipt_items` for the receipt.
2. Diff old vs new: for each product+unit pair, compute qty delta.
3. For removed or reduced items: restore `stock.quantity` (write movement `receipt_edit_removal`).
4. For added or increased items: check stock, deduct (write movement `receipt_edit_addition`), handle FIFO for expiry products.
5. DELETE old `receipt_items` for this receipt, INSERT new rows.
6. UPDATE `receipts` row (subtotal, total, discount, total_cost, total_profit, profit_margin, cash_received, change_given, payment_method).
7. The `invoice_number` and `created_at` are **not changed** — the receipt retains its original identity.
8. Role: allow `user` role (not admin-only). Cashiers need this.
9. Linked credit sales: if `payment_method` changes to/from `credit`, update or create/delete the linked `credit_sales` row. If staying as credit, update `amount_owed`.

**B. cashier.html — view button on history cards**

Add a small "View / Edit" button to each `.receipt-card`. On tap:
1. Fetch `api/receipts.php?id=N`.
2. Show a bottom sheet (same style as the unit picker sheet — full-height variant) with:
   - Receipt summary at the top (invoice #, customer, date).
   - Items list with editable quantities (+ / − buttons, same as cart items).
   - "Add Item" action that opens the product grid in a selection mode.
   - Totals section (auto-recalculated).
   - "Save & Print" button that calls PUT then opens the print flow.
   - "Print Only" button (no changes).

**C. cashier.html — reuse `renderGrid()` for adding items in edit mode**

Introduce a boolean flag `editMode = false` and `editCart = []`. When in edit mode, `addToCart()` pushes to `editCart` instead of `cart`. The sell tab grid switches behaviour when this flag is on. After picking items, return to the edit sheet.

### Key risks / things to be careful about

1. **FIFO batch restoration is not possible** — if an item added during edit later gets removed, the batch depletion is permanent. This is acceptable and consistent with how DELETE already works.

2. **Credit sales linkage** — if the edited receipt was a credit sale, `credit_sales.amount_owed` and `balance` need updating. The PUT should recompute this.

3. **`invoice_number` uniqueness** — do not regenerate the invoice number on edit; keep the original.

4. **Receipt date** — do not change `created_at` on edit. Keep the original timestamp.

5. **Concurrency** — wrap the entire PUT in a `beginTransaction()` / `commit()` same as POST, with rollback on error.

6. **Role check** — cashiers (`role = 'user'`) must be able to edit their own receipts. The PUT should enforce `created_by = session user_id` for non-admin roles (same pattern as the GET list at lines 342–344).
