# Stock Deduction Bug — Investigation Report

## Summary

**Root cause:** When a cashier edits an existing receipt and adds a product that has a non-base unit (e.g. a "Dozen" with `conversion_factor = 12`), the PUT handler in `api/receipts.php` deducts `quantity_in_base_unit` from the stock table (correct), but records the `stock_movements` row with `quantity = $qib2` — which is `qty × conversion_factor` — not the display quantity. This is correct for the actual stock deduction. The bug is that the variance audit in `api/stock-variance.php` counts `sold_qty` only from movements with `movement_type = "deduction" AND reference_type = "receipt"`, **but the PUT handler writes** `movement_type = "receipt_edit_addition"` — a completely different value. The edit-added-item movement is therefore **not counted as a sale** in the variance formula.

As a result, the variance formula computes:

```
expected = initial_qty + restocked - sold_qty - manual - expiry
```

It sees `sold_qty` missing the edit-added quantity. The actual stock was correctly decremented by `qib2` (e.g. 12 base units for 1 dozen), but the variance formula did not subtract those 12 from the expected side. So `expected` stays 12 higher than `actual`, and the report shows **12 missing stocks**.

---

## Evidence

### Bug 1 — Wrong `movement_type` in PUT handler means the sale is invisible to the variance audit

**File:** `api/receipts.php`  
**Line (approx.):** inside the `if ($method === 'PUT')` block, final loop over `$preparedItems`

The PUT handler inserts a stock movement with this call:

```php
$recMov2->execute([
    $pid2,
    'receipt_edit_addition',   // ← movement_type
    $qib2,
    $qtyBefore2,
    $qtyAfter2,
    'receipt',
    $receiptId,
    "Added to receipt #{$receipt['invoice_number']} via edit",
    $_SESSION['user_id']
]);
```

The `movement_type` is `"receipt_edit_addition"`.

**File:** `api/stock-variance.php` lines 35–37, the `sold_qty` sub-query:

```sql
COALESCE((SELECT SUM(quantity) FROM stock_movements
          WHERE product_id = p.id AND movement_type = "deduction"
            AND reference_type = "receipt"), 0) AS sold_qty,
```

This query matches only `movement_type = "deduction"`. The edit movement type `"receipt_edit_addition"` never matches, so the quantity is excluded from `sold_qty`. The expected stock is not reduced by the edit sale, while the actual stock was reduced, producing a positive variance equal to exactly the quantity deducted — 12 base units for a Dozen.

---

### Bug 2 (secondary) — The POST handler uses `movement_type = "deduction"` but the PUT handler does not

**File:** `api/receipts.php`, POST handler, `$recordMovement->execute(...)` call:

```php
$movementParams = [
    $pid,
    'deduction',           // ← movement_type
    $quantityInBaseUnit,
    ...
];
```

The POST path records `movement_type = "deduction"`, which the variance query picks up correctly. The PUT path records `movement_type = "receipt_edit_addition"`, which the variance query ignores entirely. This asymmetry is the full bug.

---

### Why the variance shows exactly 12

A Dozen unit has `conversion_factor = 12`. Selling 1 Dozen:

```
qib2 = qty * conversion_factor = 1 * 12 = 12
```

The stock table is decremented by 12 (correct). The movement records `quantity = 12` with `movement_type = "receipt_edit_addition"`. The variance formula sees:

```
expected = initial - sold_qty(0 edit movements counted) = initial
actual   = initial - 12
variance = expected - actual = 12   →  "12 missing"
```

If the cashier had sold 2 Dozen in an edit, the variance would show 24.

---

### The variance formula itself is correct

**File:** `api/stock-variance.php` lines 50–56:

```php
$expected = (int)$r['initial_qty']
          + (int)$r['total_restocked']
          - (int)$r['sold_qty']
          - (int)$r['manual_deductions']
          - (int)$r['expiry_removed'];
$variance = $expected - $actual; // positive = missing
```

The formula is sound. It simply never receives edit-sale quantities in `sold_qty` because the movement type does not match.

---

### No double-deduction from stock table

The PUT handler deducts stock exactly once per item:

```php
$updS2->execute([$qib2, $pid2]);
```

There is no loop that calls `$updS2` multiple times for the same item (unlike the POST handler's FIFO batch loop, which also calls `$updS->execute([$quantityInBaseUnit, $pid])` once outside the batch loop — that is also correct). The actual stock count is accurate; the problem is entirely in audit accounting.

---

### No misuse of conversion factor in quantity calculation

Both handlers compute `quantityInBaseUnit` correctly:

```php
$quantityInBaseUnit = $qty * (float)$unitInfo['conversion_factor'];
```

Selling 1 Dozen (conversion_factor=12) → deducts 12. This is the intended behavior. The displayed quantity (`qty = 1`) and the deduction (`qib2 = 12`) are both correct. The discrepancy is purely in which `movement_type` string is written, not in the quantity arithmetic.

---

## Conclusions

| Question | Answer |
|---|---|
| Does the PUT handler deduct stock correctly? | **Yes** — deducts `qty × conversion_factor` once per item |
| Does the PUT handler deduct stock multiple times? | **No** |
| Is the wrong quantity used (base vs sold unit)? | **No** |
| Is conversion_factor applied incorrectly? | **No** |
| Does the stock_movements row record the correct quantity? | **Yes** — `$qib2 = qty × conversion_factor` |
| Is the variance "12 missing" caused by over-deduction? | **No** — the actual stock is correct |
| What causes the "12 missing" audit result? | The edit movement uses `movement_type = "receipt_edit_addition"`, which the variance `sold_qty` sub-query never counts (it filters for `movement_type = "deduction"`) |

---

## Recommended Fix

**Option A — Change the PUT handler's `movement_type` to `"deduction"`** (minimal, single-line fix):

In `api/receipts.php`, PUT handler, change:

```php
// Before:
$recMov2->execute([$pid2, 'receipt_edit_addition', $qib2, ...]);

// After:
$recMov2->execute([$pid2, 'deduction', $qib2, ...]);
```

This makes edit-added sales count identically to original sales in the variance audit. The `reference_type = "receipt"` and the `notes` field still identify it as an edit-addition for traceability.

**Option B — Extend the variance `sold_qty` sub-query to also sum `receipt_edit_addition` movements:**

In `api/stock-variance.php`, change the `sold_qty` sub-query from:

```sql
WHERE product_id = p.id AND movement_type = "deduction"
  AND reference_type = "receipt"
```

to:

```sql
WHERE product_id = p.id
  AND (
    (movement_type = "deduction" AND reference_type = "receipt")
    OR movement_type = "receipt_edit_addition"
  )
```

**Recommendation:** Option A is simpler and keeps the variance query unchanged. If audit logs need to distinguish original vs edit sales, prefer Option B — it preserves the descriptive `movement_type` while fixing the count. Both fix the bug fully. Option B is safer if any other report or future query relies on `receipt_edit_addition` as a distinct movement type.

> **Do not implement either fix without reviewing existing movement records** — if older `receipt_edit_addition` movements already exist in the database, applying Option A going forward leaves old records still unaccounted for in `sold_qty`. A one-time SQL `UPDATE stock_movements SET movement_type = 'deduction' WHERE movement_type = 'receipt_edit_addition'` would reconcile historical data, or Option B naturally handles both old and new records without any data migration.
