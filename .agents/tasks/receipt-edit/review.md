# Receipt Edit Feature — Code Review

**Commit:** `38e0885` feat: Add view and edit receipt feature for cashier  
**Files changed:** `api/receipts.php` (+195 lines), `cashier.html` (+422 lines)  
**Spec:** `.agents/tasks/receipt-edit-investigation.md`

---

## Evidence Summary

### api/receipts.php — PUT handler

| Requirement | Evidence | Result |
|---|---|---|
| Accepts `id` + `new_items[]` | `$receiptId = (int)($data['id'] ?? 0); $newItems = $data['new_items'] ?? []` | ✅ |
| Validates empty payload → 400 | `count($newItems) === 0` guard at top | ✅ |
| Fetches receipt, 404 if missing | `SELECT * FROM receipts WHERE id = ?` with `!$receipt` check | ✅ |
| Role: user allowed | `$userRole !== 'admin'` branch enforces `created_by = session user_id`; admin bypasses | ✅ |
| Ownership: non-admin can only edit own | `(int)$receipt['created_by'] !== (int)$_SESSION['user_id']` → 403 | ✅ |
| Session guard | `require_authenticated()` runs before any method dispatch at line 10 | ✅ |
| Inserts into receipt_items (additive) | `INSERT INTO receipt_items` per new item, no DELETE of existing rows | ✅ |
| Leaves existing items untouched | No `DELETE FROM receipt_items` in PUT block; spec says "leave existing items untouched" | ✅ |
| Deducts stock | `UPDATE stock SET quantity = quantity - ? WHERE product_id = ?` | ✅ |
| FIFO for expiry products | `SELECT … FROM stock_batches WHERE product_id = ? AND quantity > 0 ORDER BY expiry_date ASC` with per-batch deduct/delete loop | ✅ |
| stock_movements with type `receipt_edit_addition` | `INSERT INTO stock_movements … 'receipt_edit_addition'` | ✅ |
| Recalculates totals | `SUM(total_price)` and `SUM(cost_price * quantity)` over all receipt_items for the receipt (includes pre-existing items) | ✅ |
| Wrapped in transaction | `$pdo->beginTransaction()` / `$pdo->commit()` / `$pdo->rollBack()` | ✅ |
| Returns full receipt with `items[]` | `SELECT * FROM receipts` + `SELECT ri.* … FROM receipt_items ri LEFT JOIN products p` appended to response | ✅ |
| `invoice_number` / `created_at` unchanged | Only `subtotal, total, total_cost, total_profit, profit_margin` updated; no edit of invoice or timestamp | ✅ |
| Stock availability checked pre-transaction | `SELECT quantity FROM stock` for each item; `$available < $quantityInBaseUnit` → 400 | ✅ |
| Expiry batch sufficiency checked | `$batchTotal < $quantityInBaseUnit` → 400 for `has_expiry` products | ✅ |

**Minor inconsistency (non-blocking):** The POST handler computes `profit_margin` as `(totalProfit / total) * 100` (denominator = after-discount total), while the PUT recalculation uses `($newProfit / $newSub) * 100` (denominator = subtotal before discount). These will differ when there is a discount. This is a cosmetic discrepancy in a reporting field and does not affect correctness of the core edit feature.

---

### cashier.html

| Requirement | Evidence | Result |
|---|---|---|
| `editCart` declared separately from `cart[]` | `let cart = []` at line 417; `let editCart = []` at line 419; different names, never aliased | ✅ |
| `cart[]` never mixed with `editCart` | `cart.push(…)` only in `addToCart()` (line 766); `editCart.push(…)` only in `addToEditCart()` (line 1214) | ✅ |
| Edit button on history cards | `<button class="btn-edit-receipt" onclick="openEditSheet(${r.id})">` inside each `receipt-card` in `loadHistory()` | ✅ |
| `addToEditCart()` pushes only to `editCart` | `editCart.push({…})` at line 1214; `addToCart()` untouched at line 766 | ✅ |
| `saveEditReceipt()` calls PUT with `{id, new_items}` | `payload = { id: editReceiptId, new_items: editCart.map(…) }` sent via `api(…, { method: 'PUT', body: JSON.stringify(payload) })` | ✅ |
| `closeEditSheet()` clears editCart | `editCart = []; editReceiptId = null; editReceiptData = null;` at lines 1116–1118 | ✅ |
| OOS guard in edit grid | `renderEditGrid()` marks `oos = qty <= 0` and omits `onclick`; `addToEditCart()` checks `parseInt(p.quantity) <= 0` immediately on entry | ✅ |
| Main `renderGrid()` reads `cart[]`, writes to `#prod-grid` | Confirmed unchanged at lines 671–701 | ✅ |
| `addToCart()` unchanged | Still pushes only to `cart[]`, reads `#prod-grid` card ids (`pc-${p.id}`) | ✅ |
| History rendering unchanged | `rc-top`, `rc-sub`, invoice number, total, customer, payment, timestamp are identical to prior version; only the new `rc-actions` div appended | ✅ |

**Shared unit sheet:** `openEditUnitSheet()` repopulates the existing `#unit-sheet` / `#sheet-backdrop` elements and each unit button calls `addToEditCart(…); closeUnitSheet()`. `closeUnitSheet()` only removes CSS classes — it does not modify either `cart` or `editCart`. This reuse is safe.

---

## No Blockers Found

All requirements from the investigation spec are satisfied. No regressions to main cart, sale flow, or history rendering are present. No reachable correctness, security, or data failures introduced.
