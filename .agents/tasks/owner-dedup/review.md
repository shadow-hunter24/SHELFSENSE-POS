# Review: owner page tab deduplication (.agents/tasks/owner-tabs-duplication.md, "Recommended restructure")

## Commits and verification evidence reviewed

- Reported base `361ab73a14ccf4aa7905d16649eeb9c1890af569`, head `6b4ff715d04c9bceae19dc40a50a68081606b18c`.
- Commit lineage: both `361ab73` and `6b4ff71` are children of `5a5e5551a985bc1b993a24f83f80ec908bc0ef3f` (branch tip `shelfsense/main`). `361ab73` is a dangling duplicate of the same restructure; `main` history is `5a5e555 -> 6b4ff71`. The diff `361ab73..6b4ff71` therefore shows only the review-fix delta (6 deleted lines in owner.html: the `<hr>`, "Total Revenue" row and "<N> receipts today" row in `loadCashRecon()`), while the full effective change is `5a5e555..6b4ff71` (api/owner-dashboard.php 8 deletions; owner.html 26 insertions / 83 deletions).
- Commit message body records the runs: `php -l api/owner-dashboard.php` -> no syntax errors; greps for `ov-staff`, `ov-top-products`, `ov-debtors`, `ov-predictions` -> 0 matches; the cash-recon row removal. Repo has no build/test suite (static PHP + HTML), so lint plus targeted greps is the appropriate verification; no required run is missing.
- Working tree: only `data/license_cache.json` modified (runtime cache, unrelated) and untracked `.agents/` reports. Production code matches the head commit.

## Spec conformance (checked against head tree)

- Dashboard tab (`owner.html` lines 131-193): renders Live Alerts (`#alerts-list`), Today Snapshot cards including the kept Debt card (`#ov-debt`, filled from `d.total_debt` in `loadOverview()`), 7-Day Trend, Expiring Soon, one merged "📦 Restock Alerts" section in `#ov-stock-alerts`, and the WhatsApp Share Summary. The "Running Out Soon", "Outstanding Debts", "Staff Performance Today" and "Top Products Today" section titles/containers are gone.
- Merged Restock Alerts (`loadOverview()`, owner.html ~495-510): out-of-stock rows, then low-stock rows, then prediction-only rows filtered to `critical|urgent|out_of_stock` not already listed, deduplicated by product name via a `restockSeen` set; slice capped at 6 prediction rows as specified.
- WhatsApp summary (`loadOverview()`, ~513-525): keeps the "💳 *Total Debt:*" line from `d.total_debt`; the "Top Debtors" block is removed. `loadOverview()` no longer calls `api('customers')` (only remaining call is inside `loadCustomersDebt()` at owner.html:707, required by the Team tab debtor list).
- Sales tab: Live Feed sub-view unchanged. P&L sub-view (`loadPnl()`, owner.html 549-580) renders summary cards (Revenue, Profit, Receipts, Margin, Discounts), Payment Breakdown, Cash Reconciliation (`#cash-recon-content` now inside the P&L content, owner.html:568-569), By Staff (with profit) and Top Products. `loadCashRecon()` is driven by `#pnl-date` and invoked from `loadPnl()` (owner.html:579), no longer from `loadFinancial()`.
- `loadCashRecon()` card (owner.html 685-704) ends after "Credit (Owed)": Expected Cash in Till, Mobile Money, Credit (Owed) only. The prior review's finding is fixed; `total_revenue`/`total_receipts` rows are gone.
- Team & Finance tab (owner.html 228-242): Outstanding Debts with credit-limit editing (`#customers-debt-list`, `updateCreditLimit()`), Staff Activity Log with date picker and first/last sale times, and Team accounts with enable/disable (`loadStaff()`/`toggle_staff`). The Cash Reconciliation section title/container is removed from this tab.
- `loadCurrentTab()` (owner.html 425-432): team case runs `loadFinancial(); loadStaff();` only; `loadFinancial()` (owner.html 681-684) awaits `loadCustomersDebt()` and `loadStaffActivity()`, so the double `staff_activity` fetch is gone.
- Grep across owner.html: `ov-staff`, `ov-top-products`, `ov-debtors`, `ov-predictions`, `staff_today`, `recent_receipts` -> 0 matches.
- Backend `api/owner-dashboard.php` dashboard default action (line 341) returns exactly `today`, `yesterday`, `weekly_trend`, `low_stock`, `out_of_stock`, `total_debt`, `company` (plus the pre-existing `generated_at` timestamp, retained from before the change, not new dead payload). The `staff_today`, `recent_receipts` and dashboard-action `top_products` queries and payload keys are deleted; the `top_products`/`by_staff` queries at lines 61-78 belong to `action=pnl` and remain intact.
- Kept functions intact and reachable: `loadOverview`, `loadAlerts`, `loadLiveReceipts`, `loadPnl`, `searchProducts`/`updatePrice`, `loadStaff`, `loadCashRecon`, `loadCustomersDebt`/`updateCreditLimit`, `loadStaffActivity`, `deleteReceipt`, `copySummary`, tab switching and init date defaults (`#pnl-date`, `#activity-date` set at script end). CSS classes used by the surviving markup (`.section-title`, `.card-dark`, `.list-item`, `.name`, `.sub`, `.badge-pill`, `.stat-val`, `.stat-label`, `.input-dark`, `.btn-sm-dark`) are all still defined in the unchanged style block; the diff touches no CSS.

## Notes (not blockers)

- The stock-tab case in `loadCurrentTab()` now clears `#price-search` and re-runs the product search on tab visit/refresh, and `searchProducts(immediate=false)` gained an unused `delay` local (the debounce still uses the hardcoded 400 ms). This small change makes refresh visible in the Prices tab, which is what the user reported ("in prices tab ... i tap refresh i dont see the page refreshing"); it adds no failing path and the unused local is cosmetic only.
- Optional items from the report that the spec marks optional were not done: Card row from `card_sales` in Payment Breakdown, and dropping the still-unrendered `movements` payload from `action=staff_activity` (owner-dashboard.php line 312). Both were explicitly optional; `cash_recon`'s now-unrendered `total_revenue`/`total_receipts` keys are backend-only leftovers with no UI impact.

## Verdict

No reachable correctness, security or data failures, no unrequested behavior with user-visible consequence, and all required restructure items are present. APPROVED.
