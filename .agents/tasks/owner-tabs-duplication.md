# Owner Page Tab Content Map & Duplication Report

**Scope:** `owner.html` (925 lines, ~56 KB, single file: markup + inline CSS + inline JS), backend endpoints in `api/owner-dashboard.php`, plus two external feeds consumed by the owner page: `api/batches.php?status=expiring` and `api/analytics.php?type=inventory_predictions`.
**Related prior report:** `.agents/tasks/owner-ui-investigation.md` covers visual/layout sizing; this report covers content duplication only. The two are complementary.

---

## Summary answer

The owner page renders the same business data two or three times across tabs. Four families of content are duplicated:

1. **Today's P&L numbers** appear twice — Dashboard "Today Snapshot" cards and Sales → P&L summary cards — computed by two separate backend queries over the same `receipts` table for the same day.
2. **Per-staff sales performance** appears three times — Dashboard "Staff Performance Today", Sales → P&L "By Staff", and Team & Finance "Staff Activity Log" — backed by three endpoints that each aggregate `receipts GROUP BY created_by` for a date.
3. **Top products** appear twice — Dashboard "Top Products Today" and Sales → P&L "Top Products".
4. **Outstanding debts** appear twice — Dashboard "Outstanding Debts" (read-only, top 5) and Team & Finance "Outstanding Debts" (full list + credit-limit editing) — both from the same `action=customers` endpoint.

Additional duplication: Dashboard shows two overlapping restock sections ("Stock Alerts" and "Running Out Soon"); the P&L "Payment Breakdown" and Team & Finance "Cash Reconciliation" both break a day's revenue down by payment method; and the team tab fetches `staff_activity` twice on every visit due to a redundant call in `loadCurrentTab()`.

The backend also returns payload the page never renders: `recent_receipts` from the dashboard action and `movements` from `staff_activity`.

**Recommended restructure:** make the Dashboard a pure overview (alerts + today snapshot + 7-day trend + restock alerts + WhatsApp share), make Sales the home of all date-scoped financial detail (Live Feed + P&L summary, payment breakdown/reconciliation, By Staff, Top Products), and make Team & Finance the home of interactive management (team accounts, staff activity log, debtor/credit-limit management). Delete the Dashboard copies of staff performance, top products, and debtors; merge the two dashboard restock sections into one; move Cash Reconciliation under the P&L view; and drop the dead backend fields. Details and exact removals below.

---

## Content map (what lives in each tab)

All element IDs and function names below are from `owner.html`; endpoint behavior from `api/owner-dashboard.php`.

### 1. Dashboard tab — `<div id="tab-dashboard">`

| Section (label / container ID) | Data shown | Source |
|---|---|---|
| Live Alerts (`#alerts-list`) | Alert cards: large sale, credit sale, no-sale gap, stock variance, overdue debt, debt paid, with severity badges | `api('alerts')` → `action=alerts` (owner-dashboard.php line ~136) |
| Today Snapshot (cards `#ov-revenue`, `#ov-profit`, `#ov-receipts`, `#ov-margin`, `#ov-cost`, `#ov-debt`, trend divs `#ov-rev-trend`/`#ov-prof-trend`) | Today's revenue, profit (each with vs-yesterday %), receipt count, margin %, cost, total shop debt | dashboard default action (`api('')`) — `today`, `yesterday`, `total_debt` fields |
| 7-Day Trend (`#weekly-bars`, `#weekly-labels`, `#weekly-profit-row`) | Revenue bars with profit overlay, weekday labels, per-day profit figures | dashboard default action — `weekly_trend` |
| Expiring Soon (`#ov-expiring`) | Up to 8 batches with product, batch number, quantity, days-to-expiry badge | `api/batches.php?status=expiring` |
| Stock Alerts (`#ov-stock-alerts`) | Out-of-stock products and low-stock products with quantity left | dashboard default action — `out_of_stock`, `low_stock` |
| Running Out Soon (`#ov-predictions`) | Predicted restock urgency: critical/urgent/out_of_stock items with current stock and reorder qty | `api/analytics.php?type=inventory_predictions` |
| Outstanding Debts (`#ov-debtors`) | Top 5 debtors: name, phone, amount (read-only) | `api('customers')` → `action=customers` |
| Staff Performance Today (`#ov-staff`) | Per-staff username, receipt count, sales amount for today | dashboard default action — `staff_today` |
| Top Products Today (`#ov-top-products`) | Top 5 products by units today: rank, name, qty, revenue | dashboard default action — `top_products` |
| Share Summary (`#whatsapp-summary` + `copySummary()`) | Editable-free textarea composing a WhatsApp message from revenue/profit/cost/receipts/debt/expiring/out-of-stock/low-stock/debtors | composed in `loadOverview()` from the same dashboard + customers payloads |

### 2. Sales tab — `<div id="tab-sales">`

Pill toggle `salesToggle('live'|'pnl')` switches two sub-views.

**Live Feed view (`#sales-view-live`):**
- Live Receipt Feed (`#live-receipts-list`): each receipt's customer/invoice, item lines, timestamp, cashier username, payment method, total, profit, and a Delete button (inline confirm banner → `action=delete_receipt`, restores stock). Source: `api('live_receipts')` (owner-dashboard.php line ~18, default limit 20).

**P&L view (`#sales-view-pnl`):**
- Date picker (`#pnl-date`) + search button → `loadPnl()` calls `api('pnl&date=...')` (owner-dashboard.php line ~41).
- Summary cards: Revenue, Profit, Receipts, Margin, Discounts (`#pnl-content`).
- Payment Breakdown: Cash / MoMo / Credit sums (`cash_sales`, `momo_sales`, `credit_sales`; the endpoint also computes `card_sales`, which the UI does not render).
- By Staff: username, receipts, sales, profit per cashier for the chosen date (`by_staff`).
- Top Products: rank, name, qty, revenue for the chosen date (`top_products`).

### 3. Stock & Prices tab — `<div id="tab-stock")`

- Search box `#price-search` (debounced `searchProducts()`) → `action=products` (owner-dashboard.php line ~83).
- `#price-list`: one card per product with name + SKU, and per-unit rows (unit name, editable price input, Save button → `action=update_price` POST, owner-dashboard.php line ~100).

This is the only tab with no other sections — it is purely price editing, despite the nav label "Prices" and the tab comment "STOCK & PRICES".

### 4. Team & Finance tab — `<div id="tab-team">`

| Section | Data shown | Source |
|---|---|---|
| Cash Reconciliation (`#cash-recon-content`) | Expected cash in till, Mobile Money, Credit owed, Total Revenue, receipts count for today | `action=cash_recon` (owner-dashboard.php line ~212) |
| Outstanding Debts (`#customers-debt-list`) | Full debtor list: name, phone, amount, plus editable credit-limit input and Set button (`action=update_credit_limit` POST) | `action=customers` (owner-dashboard.php line ~229) |
| Staff Activity Log (`#staff-activity-content` + date picker `#activity-date`) | Per-staff first sale, last sale, receipts, total sales for the picked date | `action=staff_activity` (owner-dashboard.php line ~287; also returns a `movements` array the UI never renders) |
| Team (`#staff-list`) | All user accounts with role badge and Active/Disabled status, Enable/Disable buttons (`action=toggle_staff` POST) | `action=staff` (owner-dashboard.php line ~113) |

---

## Duplications and near-duplications

### A. Today's P&L summary — Dashboard vs Sales → P&L (near-exact)

- Dashboard cards: Revenue, Profit, Sales (receipt count), Margin, Cost, Debt (`owner.html`, `loadOverview()`, ids `ov-revenue` … `ov-debt`).
- P&L cards: Revenue, Profit, Receipts, Margin, Discounts (`loadPnl()`).
- Revenue, profit, receipts and margin are rendered in both places with identical definitions. Backend duplicates the work: the dashboard default action (bottom of owner-dashboard.php) runs `SELECT COUNT(*), SUM(total), SUM(total_profit), SUM(total_cost), margin … WHERE DATE(created_at)=today`, while `action=pnl` runs the same aggregate (plus discounts and payment-method splits) for its date, which defaults to today. Cost and Debt are dashboard-only; Discounts is P&L-only.
- The P&L view defaults its date input to today (`#pnl-date` set at script init), so "Sales tab → P&L" already shows exactly the Dashboard's numbers plus more detail.

### B. Per-staff sales performance — three places, three endpoints

1. Dashboard "Staff Performance Today" — `staff_today` from the dashboard action (`GROUP BY created_by`, today: username, receipts, sales).
2. Sales → P&L "By Staff" — `by_staff` from `action=pnl` (chosen date: username, receipts, sales, profit).
3. Team & Finance "Staff Activity Log" — `activity` from `action=staff_activity` (chosen date: username, receipts, total sales, plus first/last sale times, which only this view has).

All three aggregate `receipts` per cashier for a single date. Only #3 adds unique columns (first/last sale) and a date picker; #2 adds profit per staff.

### C. Top products — Dashboard vs P&L

Dashboard "Top Products Today" (`top_products` from the dashboard action) and P&L "Top Products" (`top_products` from `action=pnl`) render the same list shape (rank, name, qty, revenue) with the same `LIMIT 5` query pattern against `receipt_items`. The P&L version is strictly more capable because its date is selectable.

### D. Outstanding debts — Dashboard vs Team & Finance

- Dashboard `#ov-debtors`: filters `api('customers')` items to debtors, slices to 5, renders name/phone/amount. Read-only.
- Team & Finance `#customers-debt-list`: same endpoint, same filter, full list (endpoint caps at 50), plus credit-limit editing.

The dashboard copy is a truncated, non-interactive preview of the Team & Finance section. It also costs an extra HTTP request: `loadOverview()` calls `api('customers')` solely to fill this preview and the WhatsApp summary's debtor lines.

### E. Payment-method revenue split — P&L "Payment Breakdown" vs Team "Cash Reconciliation"

- P&L Payment Breakdown renders `cash_sales`, `momo_sales`, `credit_sales` (endpoint also returns unused `card_sales`).
- Team Cash Reconciliation renders `expected_cash`, `momo`, `credit`, `total_revenue`, `total_receipts` from `action=cash_recon`.

Both are day-scoped breakdowns of receipts by payment method. Cash Reconciliation's only unique framing is "expected cash in till" and the receipts count (which the Dashboard snapshot and P&L summary also show).

### F. Restock urgency inside the Dashboard — two overlapping sections

"Stock Alerts" (`out_of_stock` + `low_stock`, threshold `quantity <= reorder_point`) and "Running Out Soon" (prediction statuses critical/urgent/out_of_stock with days-left and reorder qty) are two views of "what needs restocking". An out-of-stock or low-stock product routinely appears in both lists. Both feed the same WhatsApp summary block too.

### G. Debt-related numbers in three shapes

Total debt appears as the Dashboard "Debt" card (`total_debt`, sum of unpaid `credit_sales.balance`), as Team "Cash Reconciliation → Credit (Owed)" (same day's credit sales), and as individual debtors in both the Dashboard preview (D) and the Team list. The `alerts` feed adds `overdue_debt`/`debt_paid` items on the Dashboard as well.

### H. Redundant fetches and dead payload

- `loadCurrentTab()` for the team tab runs `loadFinancial(); loadStaff(); loadStaffActivity();` while `loadFinancial()` itself is `Promise.all([loadCashRecon(), loadCustomersDebt(), loadStaffActivity()])`. `staff_activity` is therefore fetched and rendered twice on every visit to the Team & Finance tab (and on every header Refresh while on that tab).
- Dashboard default action returns `recent_receipts` (last 10 receipts) — `owner.html` never reads it; the Sales Live Feed covers that content.
- `action=staff_activity` returns `movements` (stock movements per staff) — never rendered.
- `action=pnl` returns `card_sales` — never rendered in the Payment Breakdown.
- `api('customers')` is fetched once for the Dashboard (debtor preview + WhatsApp text) and again for the Team tab.

### I. Naming mismatch

The tab container is commented "TAB: STOCK & PRICES" and holds only price editing; the bottom nav labels the button "Prices" (`nav-stock`). There is no stock-level browsing or editing in this tab — stock state is only surfaced as alerts on the Dashboard.

---

## What is genuinely unique per tab

- **Dashboard:** Live Alerts feed; Expiring Soon batches; the today-vs-yesterday trend percentages; 7-Day Trend chart; WhatsApp share summary; the aggregated Debt total card.
- **Sales:** Live receipt feed with per-receipt item lines and Delete-receipt (stock-restore) action; date-scoped Discounts total; per-staff profit (P&L By Staff).
- **Stock & Prices:** product/unit search and price editing.
- **Team & Finance:** staff account list with enable/disable; credit-limit editing; per-staff first/last sale times; "expected cash in till" framing.

Nothing unique is lost under the restructure below — every unique item stays in exactly one place.

---

## Recommended restructure

Guiding rule: Dashboard = read-only "how is today going" overview; Sales = all financial/reporting detail for any date; Team & Finance = management actions over people and credit.

### Tab-by-tab target

**Dashboard (keep):** Live Alerts, Today Snapshot (6 cards incl. Debt), 7-Day Trend, one merged restock section, Expiring Soon, WhatsApp Share Summary.
- Merge "Stock Alerts" + "Running Out Soon" into a single "Restock Alerts" section in `#ov-stock-alerts`: render out-of-stock and low-stock items first, then prediction-only items (those whose statuses are critical/urgent but which are not already listed from `low_stock`/`out_of_stock`), deduplicated by product name. Remove the `#ov-predictions` section title and container.
- Remove sections: "Staff Performance Today" (`#ov-staff` block + its `staff_today` rendering in `loadOverview()`), "Top Products Today" (`#ov-top-products` block + rendering), "Outstanding Debts" (`#ov-debtors` block + rendering). The Debt total card and the alerts feed already surface debt at a glance.
- In `loadOverview()`, drop the `api('customers')` request (it existed only for the debtor preview and WhatsApp debtor lines) and drop the debtor block from the WhatsApp summary text (keep the "Total Debt" line, which comes from `total_debt`).

**Sales (keep both sub-views; absorb reconciliation):**
- Live Feed unchanged.
- P&L view: keep summary cards, Payment Breakdown (optionally add the missing Card row using the already-returned `s.card_sales`), By Staff, Top Products. This becomes the single home for date-scoped revenue/profit/margin/discounts/staff/products detail — i.e. the content deleted from the Dashboard is still reachable here, with a date picker.
- Move the Cash Reconciliation card from Team & Finance to the bottom of the P&L sub-view (or render it directly below the Payment Breakdown); since `cash_recon` is already parameterized by date, drive it from `#pnl-date` instead of hardcoding today, and drop its "Total Revenue"/"receipts" rows in favor of the P&L summary cards above it.

**Stock & Prices:** keep as-is functionally (search + price edit). Rename the tab comment/label consistently — either label everything "Prices" (matches the nav button) or "Stock & Prices" everywhere; "Prices" is the honest name since no stock data lives here.

**Team & Finance (keep):** Team accounts with enable/disable, Staff Activity Log (date-scoped, with first/last sale — the surviving per-staff performance view), Outstanding Debts with credit-limit editing (the surviving debtor view).
- Remove the Cash Reconciliation section title and container once moved to P&L (item above).
- Fix the double fetch: in `loadCurrentTab()`, call `loadFinancial()` and `loadStaff()` only, since `loadFinancial()` already includes `loadStaffActivity()`.

### Backend cleanups (api/owner-dashboard.php) matching the frontend removals

- Dashboard default action: stop selecting/returning `recent_receipts` (never rendered) and `staff_today` (section removed). Keep `top_products` only if another consumer needs it — `owner.html` will no longer; `action=pnl` supplies the same data date-scoped. Keep `today`, `yesterday`, `weekly_trend`, `low_stock`, `out_of_stock`, `total_debt`, `company`.
- `action=staff_activity`: keep returning `movements` only if a future UI will show stock-movement counts per staff; otherwise drop the second query. Note it is currently dead payload.
- `action=pnl`: no change required except (optionally) nothing — `card_sales` is already returned; the UI change adds its row.

These are recommendations only; nothing has been implemented in this investigation.
