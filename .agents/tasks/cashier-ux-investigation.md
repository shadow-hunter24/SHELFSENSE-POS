# Cashier UX Investigation — ShelfSense POS
**File investigated:** `cashier.html` (1 456 lines, single-file PWA)
**Date:** 2025

---

## Summary

The cashier page is functional but has several friction points that slow a busy cashier down. The two most serious are: (1) the **category tabs are permanently hidden** — the DOM has the `#cat-scroll` div but it carries `style="display:none"` and no code ever removes it, so cashiers can only find products by scrolling or typing; and (2) completing a **cash sale requires a tab switch** to reach checkout and then manually typing the cash amount before the "Complete Sale" button enables. For a MoMo or credit sale the tab switch alone is unavoidable but the button unlocks immediately, which is good. The product cards themselves are adequately sized (88 px minimum height on mobile, full-width 2-column grid), the +/− quantity controls exist and work, and tapping a single-unit product adds it to cart in one tap with a visible confirmation pill. The main cost is in the **cart tab workflow**: every sale requires leaving the product grid, switching to cart, scrolling past customer fields to reach payment, entering cash, and then tapping Complete.

---

## 1. Product Selection End-to-End

### Data load
`loadProducts()` (line 605) fires after login via `showApp()`. It issues two parallel requests:
- `api/stock.php?page_size=500` — up to 500 products
- `api/product-units.php` — all unit definitions

Products are sorted: in-stock first, then alphabetical (lines 613–618). Unit definitions are grouped by `product_id` into `unitGroups` (lines 620–623).

### Category tabs — built but invisible
`buildCategories()` (line 633) derives category labels from the first word of each product name, keeps only words that appear on ≥ 2 products, takes the top 8, and writes `<button>` elements into `#cat-scroll`.

**Critical bug / incomplete feature:** `#cat-scroll` has `style="display:none"` hardcoded in the HTML (line 271) and no JavaScript ever removes that style or sets `display` to anything else. The tabs are built, but the cashier never sees them.

Additionally, `renderGrid()` (line 670) **never reads `activeCategory`** — the variable is set by `setCat()` and `filterProducts()` but the filter block `if (q)` only checks the search string, never the active category. So even if the tab strip were made visible, tapping a category tab would not filter the grid. `activeCategory` is written to (lines 421, 651, 662) but never read.

### Search
The search input at lines 265–268 fires `filterProducts()` on every keystroke (`oninput`). `filterProducts()` resets `activeCategory` to `'all'` and calls `renderGrid()`. Inside `renderGrid()`, the query filters by `p.name.toLowerCase().includes(q)` or SKU match (lines 672–673). **This works correctly and is live-as-you-type.**

### Product grid render
`renderGrid()` renders every in-stock and out-of-stock product in a 2-column CSS grid (line 79). Each card shows:
- Product name (`pname`, 13 px, 2-line clamp, line 87)
- Price (`pprice`, 15 px bold green, line 88); "from GH₵X.XX" for multi-unit products
- Stock label (`pstock`, 10 px grey, line 89): "N in stock", "⚠ N left" (amber), or "Out of stock" (red)
- A blue quantity pill in the top-right corner when the item is already in the cart

Out-of-stock cards have no `onclick` and 40% opacity (line 85). In-cart cards get a blue border (line 86).

### `addToCart()` paths (line 736)
1. **No units defined** → implicit base unit, adds directly, qty++ if already in cart.
2. **Exactly 1 unit defined** → adds directly, same as above.
3. **2+ units defined** → calls `openUnitSheet(productId)` and returns; the cashier must pick a unit before the item is added.

After adding: flashes the card green, updates the blue cart pill on the card, increments the bottom-nav badge, shows a 1-second toast "Unit of Product added".

---

## 2. Tap Count Per Task

### (a) Find a product — 1–3 taps
- **Scroll and tap** the visible card: 1 tap.
- **Type to search** (live filter): 1 tap to focus the search bar, then type. Technically 0 taps if the bar is already focused.
- Category tabs: **not available** — always 0 taps, because the tab strip is hidden.

### (b) Add a single-unit product to cart — 1 tap
Tap the card → item added immediately.

### (b) Add a multi-unit product to cart — 2 taps minimum
Tap card → unit sheet slides up → tap a unit button = 2 taps.

### (c) Set quantity > 1 — N additional taps in the cart tab
There is no way to set quantity on the product grid. The only quantity control is the **+/−** pair in the cart tab (lines 860–862, `qty-btn`: 34 × 34 px). To reach quantity 3, the cashier must:
1. Add the item (1 tap on the grid)
2. Switch to cart tab (1 tap)
3. Tap + twice (2 taps)

**Total for qty 3: 4 taps, requiring a tab switch.** There is no long-press, hold-to-increment, or direct type-in for quantity on the product card.

The quantity display is a plain `<span class="qty-num">` (not an `<input>`), so there is no way to type a number directly into the cart.

### (d) Complete a cash sale (1 product, qty 1) — minimum 5 taps + typing
1. Tap product card to add → (1)
2. Tap "Cart" in bottom nav → (2)
3. Scroll past customer fields (no tap, but physical friction)
4. Tap "Cash Received" input field → (3), type the amount (keyboard involvement)
5. The "Complete Sale" button is **disabled** until `cashRecv >= sub` (line 902). It enables once the correct amount is entered.
6. Tap "Complete Sale" → (4)
7. After a 1-second delay, the app auto-switches back to the sell tab.

**For MoMo or credit**: the button enables immediately on tab switch (line 902: `payMethod !== 'cash'`), so the flow is 3 taps (add, switch to cart, tap Complete Sale). Cash requires the extra typing step.

---

## 3. Product Card Layout

**CSS (lines 79–92):**
- Grid: 2 columns on screens < 480 px wide, 3 columns ≥ 480 px, 4 columns ≥ 700 px. On a typical 390 px phone (iPhone 14), cards are ~(390 − 24 − 10) / 2 ≈ **178 px wide**.
- Minimum height: `min-height: 88px` (line 82). Padding: 12 px on all sides.
- Actual usable tap target on a typical phone: roughly 178 × 88 px — well above the 44 × 44 px minimum recommended for touch, so card tapping is not a problem.
- Name: 13 px, 2-line clamp — legible but tight for long names.
- Price: 15 px bold green — easy to scan.
- Stock: 10 px grey — small and easy to miss.

The cart pill (blue badge in the top-right of the card) is 10 px font on a small rounded background — provides at-a-glance "already in cart" feedback without blocking the card text.

---

## 4. Unit Picker Sheet

**When it appears:** only when a product has 2 or more unit definitions (line 743: `units.length > 1`). Single-unit and no-unit products skip it entirely.

**What it shows (lines 703–724):**
- Product name as the sheet title
- "How are you selling it?" as subtitle
- One `unit-btn` per unit, sorted base-unit-first, each showing:
  - Unit name and abbreviation (15 px bold)
  - Sub-label: "Base unit" or "= N base units" (11 px grey)
  - Price (16 px bold green, right-aligned)
- A "Cancel" button at the bottom

**Tap count to pick a unit:** 2 total — tap the product card, then tap a unit button. The sheet slides up with a 0.25 s animation (line 99).

**Sizing:** Each `unit-btn` has `padding: 13px 14px` (line 102) with no explicit height, so the tap target is approximately 48 px tall — acceptable.

---

## 5. Quantity Editing in the Cart

**CSS (lines 121–124):**
- `qty-btn`: exactly 34 × 34 px with `border-radius: 8px`. **This is below the 44 × 44 px minimum recommended touch target size.**
- The quantity display `qty-num` is a plain `<span>` — not an input. The cashier cannot tap it to type a number.

**Behavior (`changeQty`, lines 803–822):**
- Tap `−` decrements by 1; if it reaches 0 the item is removed from the cart.
- Tap `+` increments by 1, up to available stock.
- No hold-to-repeat, no long-press fast-increment, no direct text entry.

**Friction:** To set quantity 10 on an item, the cashier must tap `+` nine times after adding the item. There is no shortcut.

---

## 6. Search Bar Behavior

The search input (line 265) uses `oninput="filterProducts()"` — it filters on every keystroke. `filterProducts()` resets the active category to "all" and calls `renderGrid()`, which does a case-insensitive `includes()` check against `p.name` and `p.sku` (line 672).

**Positive:** Live-as-you-type, no need to tap a search button.  
**Friction:** The search bar is at the top of the sell tab, requiring a scroll up to reach it if the cashier has scrolled down the product grid. There is no "clear" button in the input (the `type="search"` browser-native clear icon may appear on some browsers, but nothing is styled for it). After typing, the cashier must delete the query or tap a category to reset the grid.

---

## 7. Cart Tab Flow

The cart lives in `#tab-cart` (line 278). The app uses a three-tab bottom nav (Products / Cart / History, lines 395–405). **Products and Cart are separate tabs.** There is no slide-out drawer, no persistent mini-cart summary, and no inline checkout overlay on the product grid.

To see the cart, the cashier must tap "Cart" in the bottom nav. The cart tab shows the item list at the top, then customer fields, then payment method selector, then cash input, then the Complete Sale button — all in a single scrolling page.

The cart badge on the bottom-nav Cart button shows the item count in red (line 401, `cart-badge`). This provides at-a-glance feedback on how many items are in the cart without switching tabs.

After a sale completes, the app calls `setTimeout(() => switchTab('sell'), 1000)` (line 1013), which auto-returns to the product grid 1 second after success — this is a reasonable post-sale reset.

**There is no way to review or interact with the cart without leaving the product grid.** A cashier adding a large order (10+ products) must switch tabs to verify or adjust quantities, then switch back to add more products.

---

## 8. CSS Layout Constraints on Mobile

### Product grid (line 79)
```
grid-template-columns: repeat(2, 1fr)   — default (< 480 px)
repeat(3, 1fr)                          — ≥ 480 px
repeat(4, 1fr)                          — ≥ 700 px
gap: 10px; padding: 0 12px 12px
```
On a 390 px screen: (390 − 24 − 10) / 2 ≈ 178 px per card, 88 px min height.

### Bottom nav (lines 49–53)
```
height: auto; padding: 9px 4px
icon: font-size 22px; label: font-size 10px
```
No explicit height set. Each button is flex:1 of the full-width nav. Approximate touch target: (screen width / 3) wide × ~52 px tall. The 10 px label font is small but readable.

The `body` has `padding-bottom: 72px` (line 18) to clear the nav bar.

### Cart items (lines 116–124)
```
.cart-item: padding 12px; display flex; align-items center
.qty-btn: 34 × 34 px   ← below 44 px minimum touch target
.del-btn: font-size 20px; padding 4px — tap target ~28 px square (also small)
```

### Top bar (line 36)
```
padding: 11px 14px; position: sticky; top: 0; z-index: 100
```
Consumes approximately 52 px at the top of every tab.

---

## Friction Points (with file/line)

| # | Friction | File | Lines |
|---|---|---|---|
| F1 | Category tabs built but permanently hidden (`style="display:none"` never removed) | cashier.html | 271 |
| F2 | `renderGrid()` never reads `activeCategory` — category filter is dead even if shown | cashier.html | 670–701 |
| F3 | No quantity input on the product card — cashier must switch to Cart tab and tap + repeatedly for qty > 1 | cashier.html | 736–799, 859–863 |
| F4 | Cash payment requires manually typing the amount before "Complete Sale" enables | cashier.html | 901–902 |
| F5 | Completing a sale always requires a tab switch to Cart | cashier.html | 395–405 |
| F6 | `qty-btn` tap targets are 34 × 34 px — below the 44 px minimum recommended for touch | cashier.html | 122 |
| F7 | `del-btn` (remove item) tap target is ~28 × 28 px — too small and placed right next to qty-btn | cashier.html | 124 |
| F8 | No way to quickly set an exact quantity — only single-step +/− available | cashier.html | 803–822 |
| F9 | Product name is 13 px and clamped to 2 lines — may truncate long names, forcing cashier to guess | cashier.html | 87 |
| F10 | Search bar is at the top; after scrolling down the grid the cashier must scroll back up to reach it | cashier.html | 261–270 |
| F11 | Stock count is 10 px grey text — the smallest text on the card, easy to miss | cashier.html | 89–90 |
| F12 | After a sale, `loadProducts()` refetches the full 500-product list — introduces a brief loading delay before the next sale can start | cashier.html | 1009 |
| F13 | Customer name and phone fields appear above payment in the cart tab, adding scroll distance on the most common path (walk-in cash sale) | cashier.html | 281–291 |

---

## Recommendations

These are ordered by impact. None require a redesign — most are small, targeted changes.

### R1 — Fix and activate the category tabs *(F1, F2)*
Remove `style="display:none"` from `#cat-scroll` (line 271). Add a one-line check inside `renderGrid()` to filter by `activeCategory`:
```js
if (activeCategory !== 'all')
  items = items.filter(p => p.name.trim().split(/\s+/)[0].toLowerCase() === activeCategory);
```
This gives cashiers one-tap access to browse by product type without typing, covering the case where someone asks for "rice" or "sugar" and the cashier can tap a category to see only those products.

### R2 — Add a quantity selector on the product card *(F3, F8)*
When a cashier taps a product that is already in the cart, instead of silently incrementing qty by 1 (the current behaviour), show a compact quantity strip (−, number, +) **inline on the card** or as a small popover. Alternatively, add a long-press to open a simple numeric input ("How many?"). This eliminates the tab-switch requirement for multi-quantity items.

A simpler version: make the `qty-num` span in the cart a tappable `<input type="number">` so the cashier can tap the number and type the target quantity directly.

### R3 — Increase qty-btn and del-btn tap targets *(F6, F7)*
Change `.qty-btn` to `width: 44px; height: 44px` and `.del-btn` to `padding: 10px`. This matches the 44 × 44 px minimum and reduces mis-taps in a hurried environment.

### R4 — Add "exact amount" and "round up" quick buttons for cash *(F4)*
Below the cash input, add two buttons: **"Exact (GH₵N.NN)"** and common round-up values (e.g. the next GH₵5 or GH₵10 above the total). Tapping "Exact" fills the input with the total and enables the Complete Sale button in one tap, eliminating the need to type for the most common cash scenario (customer hands over exact change).

### R5 — Make the cart accessible without a tab switch *(F5)*
Add a persistent **"View Cart (N items) → GH₵X.XX"** button that appears at the bottom of the product grid (above the bottom nav) whenever the cart is non-empty. Tapping it jumps directly to the cart tab. This keeps the cashier on the product grid for multi-item orders and provides a one-tap path to checkout without hunting for the bottom nav.

### R6 — Reorder the cart tab: payment first, customer last *(F13)*
On the cart tab, move the payment method buttons and cash input above the customer name/phone fields. The vast majority of sales are walk-in cash — the cashier needs payment first, not customer details. Customer fields can collapse under a "Add customer details (optional)" toggle.

### R7 — Sticky search bar or floating search button *(F10)*
Make the search bar `position: sticky; top: 56px` (below the top bar) so it stays visible while the cashier scrolls the product grid. Currently `.search-bar` scrolls away with the page content.

### R8 — Suppress full product reload after sale *(F12)*
Instead of calling `loadProducts()` (full re-fetch) after each sale, only update the stock quantities of the products that were in the cart. This removes the loading flicker between sales and allows the next customer's order to start immediately.

### R9 — Make quantity number tappable in the cart *(F8)*
Replace `<span class="qty-num">` with `<input type="number" class="qty-num" inputmode="numeric">`. On tap, the cashier can type the exact quantity. Add a `min=1` and clamp to available stock on change. This reduces a 10-tap `+` sequence to a 2-tap "tap number, type 10".

### R10 — Increase product name and stock text size *(F9, F11)*
Bump `.pname` from 13 px to 14 px and `.pstock` from 10 px to 12 px. On a 2-column grid with 178 px wide cards there is room for the extra pixel. At 10 px the stock label is barely readable under retail lighting conditions.

---

## Summary of Tap Counts (Current vs. Improved)

| Task | Current | After R1–R5 |
|---|---|---|
| Find product by category | Not possible (tab hidden) | 1 tap |
| Add single-unit product | 1 tap | 1 tap (unchanged) |
| Add multi-unit product | 2 taps | 2 taps (unchanged) |
| Set qty = 3 | 4 taps + tab switch | 2 taps inline (R2 / R9) |
| Complete cash sale (exact) | 4 taps + typing | 3 taps (R4 exact button) |
| Complete MoMo/credit sale | 3 taps + tab switch | 2 taps (R5 cart button) |
