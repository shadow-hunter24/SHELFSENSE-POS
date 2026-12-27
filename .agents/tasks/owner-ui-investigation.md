# Owner Dashboard UI Investigation Report

**File:** `owner.html` (55,770 bytes, ~1,050 lines)  
**Target device:** 390 px wide mobile screen

---

## Summary

The owner page has **six distinct categories of UX problems**:

1. **The 4-column stat card row (`col-3`) is the worst issue** — each card is ~88 px wide on a 390 px screen. With `padding:12px` on `.card-dark` and `font-size:18px` on `.stat-val`, values like `GH₵0.00` (6 characters + currency symbol) overflow or force the text to wrap/break mid-character. The `word-break:break-all` escape hatch makes it technically visible but visually broken.
2. **Font sizes below 10 px exist** — `.stat-label` is 10 px, `.list-item .sub` is 11 px, `.badge-pill` is 11 px, weekly bar labels are 9 px, the bottom-nav labels are 10 px. These are unreadable on mobile, especially for a 40+ year-old owner.
3. **Bottom nav label text is 10 px** — below any usable threshold; the "Stock & Prices" label will wrap to two lines on small buttons.
4. **Stat card content alignment is inconsistent** — the two large cards (`col-6`) have no explicit alignment (left-aligned by default), while the four small cards (`col-3`) have `text-center` applied via HTML class. The `stat-label` and `stat-val` elements are plain `div`s with no flexbox; there is no vertical centering inside the cards.
5. **The P&L 3-column layout (`col-4`) repeats the same overflow problem** — `GH₵0.00` in a ~110 px card with `padding:12px` will squeeze values.
6. **Live Receipts card right column** stacks three items (amount, profit label, delete button) in a narrow right-aligned `div` with no min-width, so the delete button can be pushed off-screen on very narrow content.

---

## Evidence by Issue

### Issue 1 — 4-column stat row wraps/truncates currency values

**HTML (lines ~160–170):**
```html
<div class="col-3"><div class="card-dark text-center">
  <div class="stat-label">Sales</div>
  <div class="stat-val" id="ov-receipts">0</div>
</div></div>
<div class="col-3"><div class="card-dark text-center">
  <div class="stat-label">Margin</div>
  <div class="stat-val text-warning" id="ov-margin">0%</div>
</div></div>
<div class="col-3"><div class="card-dark text-center">
  <div class="stat-label">Cost</div>
  <div class="stat-val text-danger" id="ov-cost">GH₵0</div>
</div></div>
<div class="col-3"><div class="card-dark text-center">
  <div class="stat-label">Debt</div>
  <div class="stat-val" style="color:#f97316;" id="ov-debt">GH₵0</div>
</div></div>
```

**Root cause calculation:**
- Viewport: 390 px
- Container padding (`div[style="padding:14px"]`): 14 px × 2 = 28 px
- Bootstrap `.row.g-2` gutter: 4 px per side per column = 8 px × 4 columns = 32 px
- Usable width per `col-3`: (390 − 28 − 32) / 4 ≈ **82 px**
- `.card-dark` padding: 12 px × 2 = 24 px
- Text area per card: 82 − 24 = **58 px**

A value like `GH₵0.00` rendered at `font-size:18px; font-weight:800` in 'Segoe UI' needs approximately 72–80 px. That is **wider than the available 58 px**, forcing `word-break:break-all` to split it as `GH₵0.` on line 1 and `00` on line 2. When real data loads (e.g. `GH₵1,234.00`), the break is even worse.

**CSS selectors involved:**
| Selector | Current value | Problem |
|---|---|---|
| `.stat-val` | `font-size:18px; font-weight:800; word-break:break-all` | 18 px is too large for a 58 px card; `break-all` is a symptom fix that makes it look broken |
| `.card-dark` | `padding:12px` | Eats 24 px from the already-tiny card |
| `.stat-label` | `font-size:10px` | Below readable minimum |
| Bootstrap `.col-3` | 25% of container | Four across is simply too tight for currency values |

**Recommended fix:**  
Switch the 4-card row to a 2×2 grid: use `col-6` for all four (Sales, Margin, Cost, Debt), giving each ~175 px. Drop `font-size` on `.stat-val` inside `col-6` down to `15px` and remove `word-break:break-all`. Alternatively, keep `col-3` but set `font-size:12px` and `word-break:normal` for the value, accepting that it shows fewer decimal places or abbreviate with `K`/`M`.

---

### Issue 2 — Font sizes below readable minimum

| Selector / location | Current value | WCAG / mobile min | Problem |
|---|---|---|---|
| `.stat-label` | `font-size:10px` | 12 px min | Label under every stat card is illegible at arm's length |
| `.list-item .sub` | `font-size:11px` | 12 px min | Secondary info (phone, date, batch) disappears |
| `.badge-pill` | `font-size:11px` | 12 px min | Danger/warning badges hard to read |
| `.section-title` | `font-size:12px` | 12 px (borderline) | Acceptable but tight for uppercase text |
| Weekly bar labels (`#weekly-labels`) | `font-size:9px` (inline style) | 10 px absolute min | Day labels (Mon, Tue…) are essentially invisible |
| Weekly profit row (`#weekly-profit-row`) | `font-size:9px` (inline style) | — | Profit figures unreadable |
| `.bottom-nav button` | `font-size:10px` | 12 px min | Nav tab labels are illegible; "Stock & Prices" wraps |
| `#last-updated` (top bar sub-line) | `font-size:10px` (inline style) | 11 px min | Barely visible |

**Recommended fixes:**
- `.stat-label` → `font-size:12px`
- `.list-item .sub` → `font-size:12px`
- `.badge-pill` → `font-size:12px`
- `.bottom-nav button` → `font-size:11px` (or remove labels for two of the tabs and rely on icons + a tooltip)
- Weekly bar inline styles → `font-size:10px` minimum

---

### Issue 3 — Bottom nav "Stock & Prices" label wraps

**CSS:**
```css
.bottom-nav button {
  flex: 1;
  font-size: 10px;
  padding: 10px 4px;
}
```

On a 390 px screen, each of 4 buttons is ~97 px wide. At 10 px font size "Stock & Prices" (14 characters with space) measures ~83 px — it barely fits but collapses badly on 360 px devices (iPhone SE). The label wraps to two lines, stretching the nav bar height and misaligning all four button icons.

**Recommended fix:** Shorten the label to `Prices` or `Stock` (single word). Keep the icon as the primary affordance and the word as a micro-label. This matches the pattern of `Dashboard`, `Sales`, `Team` (all one word) — only "Stock & Prices" breaks the pattern.

---

### Issue 4 — Stat card content alignment is inconsistent

**Large cards (`col-6` — Revenue, Profit):** `card-dark` has `padding:12px` with no `display:flex`. Content is block-level, left-aligned. No `text-center` on the HTML element.

**Small cards (`col-3` — Sales, Margin, Cost, Debt):** `text-center` class applied directly on the HTML wrapper div, centering `.stat-label` and `.stat-val`.

This creates a visual inconsistency: the top two cards show values left-aligned, the bottom four show values centered. On a card that is only 82 px wide, centering a long value like `GH₵1,234.00` while it's trying to break makes the layout look chaotic.

**Recommended fix:** Choose one alignment for all stat cards. Left-align all of them (remove `text-center` from `col-3` cards) and add `overflow:hidden; text-overflow:ellipsis; white-space:nowrap` to `.stat-val` to prevent wrapping. Or switch to 2×2 and use left-align on all.

---

### Issue 5 — P&L 3-column layout has the same overflow problem

**HTML (in `loadPnl()` JS, line ~615):**
```html
<div class="col-4"><div class="card-dark text-center">
  <div class="stat-label">Receipts</div>
  <div class="stat-val">${s.receipts||0}</div>
</div></div>
<div class="col-4"><div class="card-dark text-center">
  <div class="stat-label">Margin</div>
  <div class="stat-val text-warning">${s.margin||0}%</div>
</div></div>
<div class="col-4"><div class="card-dark text-center">
  <div class="stat-label">Discounts</div>
  <div class="stat-val text-danger">${fmt(s.total_discount)}</div>
</div></div>
```

**Usable width per `col-4`:** (390 − 28 − gutter) / 3 ≈ **110 px** minus 24 px padding = **86 px** for text. `GH₵1,234.00` at 18 px bold is ~100 px — still overflows.

**Recommended fix:** Use `col-6` for the first two (Revenue + Profit) and keep `col-4` only for the three smaller metrics that show short values (count, %, amount). Or reduce `.stat-val` font-size to `15px` for the P&L section specifically.

---

### Issue 6 — Live Receipts card right column has no min-width

**HTML (in `loadLiveReceipts()` JS, line ~570):**
```html
<div style="text-align:right;">
  <div style="color:#22c55e;font-weight:700;">${fmt(r.total)}</div>
  <div style="color:#94a3b8;font-size:11px;">profit: ${fmt(r.total_profit)}</div>
  <button class="btn-sm-dark mt-1" style="font-size:11px;color:#ef4444;" onclick="deleteReceipt(...)">
    <i class="bi bi-trash"></i> Delete
  </button>
</div>
```

The right column has no explicit width or `min-width`, so when the left column (customer name, invoice number, item list, timestamp, payment method) is long, the right column collapses. The `profit: GH₵0.00` label at `font-size:11px` is also below readable minimum.

**Recommended fix:** Add `min-width:90px` to the right column `div`. Increase `font-size` of the profit label to `12px`. Move the Delete button below the card (outside the flex row) or give it enough tap target size (minimum 44 px height per Apple HIG).

---

### Issue 7 — Alerts card badge alignment

**HTML (in `loadAlerts()` JS, line ~745):**
```html
<div class="list-item" style="border-left:3px solid ...;">
  <div class="d-flex justify-content-between align-items-start">
    <div>
      <div class="name">...</div>
      <div class="sub">...</div>
    </div>
    <span class="badge-pill" style="background:...">danger</span>
  </div>
</div>
```

`align-items-start` is correct here (badge stays at top-right when the detail text is long). However, `.badge-pill` at `font-size:11px; padding:3px 9px` is a small tap target. The color contrast of the warning badge (yellow `#f59e0b` background, black text) is fine, but the danger badge (red `#ef4444` background, white text) needs to be verified — the small font size reduces effective contrast.

**Recommended fix:** Increase `.badge-pill` to `font-size:12px; padding:4px 10px`. No structural change needed.

---

### Issue 8 — Prices list layout

**HTML (in `searchProducts()` JS, line ~650):**
```html
<div class="card-dark mb-2">
  <div class="name mb-1">${p.name} <small style="color:#64748b;">${p.sku}</small></div>
  <div class="d-flex align-items-center gap-2 mb-1">
    <span style="color:#94a3b8;font-size:12px;flex:1;">${u.name}</span>
    <input type="number" ... class="input-dark" style="width:90px;padding:5px 8px;">
    <button class="btn-dark-success" ... style="padding:5px 10px;font-size:12px;">Save</button>
  </div>
</div>
```

This layout is relatively solid — `flex:1` on the unit name label lets the price input and Save button stay fixed-width. The Save button at 12 px is a touch small. The unit label `font-size:12px` is at the minimum acceptable threshold.

**Minor issue:** The `input-dark` input has `width:90px` hardcoded. On very long product names (20+ chars) with multiple units, the row is visually noisy but functionally OK on 390 px.

**Recommended fix:** Bump the Save button to `font-size:13px; padding:7px 12px` to make it easier to tap. Minimal change.

---

### Issue 9 — Staff list layout

**HTML (in `loadStaff()` JS, line ~700):**
```html
<div class="list-item d-flex justify-content-between align-items-center">
  <div>
    <div class="name"><i class="bi bi-person-circle"></i> ${u.username}
      <span class="badge-pill ms-1" style="background:...">admin</span>
    </div>
    <div class="sub">${active?'🟢 Active':'🔴 Disabled'}</div>
  </div>
  <button class="${active?'btn-dark-danger':'btn-dark-success'}" ...>
    Disable / Enable
  </button>
</div>
```

Layout is clean. Main concern: `.sub` at `font-size:11px` (inherited from `.list-item .sub` rule) makes the Active/Disabled status text below minimum readable size. The Disable/Enable button is properly sized at 13 px.

**Recommended fix:** Only `.list-item .sub` font-size fix (see Issue 2) needed here.

---

### Issue 10 — Top bar layout and font sizes

**CSS:**
```css
.top-bar h1 { font-size: 17px; font-weight: 700; margin: 0; }
#last-updated { font-size: 10px; color: #93c5fd; }  /* inline style */
```

**HTML:**
```html
<div class="d-flex align-items-center gap-2">
  <img style="height:32px; ...">
  <div>
    <h1><span id="company-name-bar">Owner Dashboard</span></h1>
    <small id="last-updated" style="font-size:10px;">...</small>
  </div>
</div>
<div class="d-flex gap-1">
  <button class="btn-sm-dark">Refresh</button>
  <button class="btn-sm-dark">Sign Out</button>
</div>
```

The `h1` at 17 px is reasonable. The `last-updated` label at 10 px is too small. The right-side buttons use `btn-sm-dark` at `font-size:12px; padding:5px 10px` — the tap target is roughly 32×22 px, below the 44×44 px Apple HIG minimum. If the company name from the API is long (e.g., "Osei Brothers Trading Co."), the `h1` will wrap and the right buttons may be forced off-screen since there's no `min-width` or `flex-shrink` protection.

**Recommended fix:**
- `#last-updated` → `font-size:11px`
- Add `min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; max-width:160px` to the company name `div` so long names don't push the buttons off-screen.
- Increase `btn-sm-dark` padding to `7px 12px` for better tap target.

---

## Consolidated Fix List (Priority Order)

| Priority | Selector | Current | Recommended |
|---|---|---|---|
| 🔴 Critical | `.col-3` stat cards (Sales, Margin, Cost, Debt) | 4 across, 82 px each | Change to `col-6` (2×2 layout) |
| 🔴 Critical | `.stat-val` | `font-size:18px; word-break:break-all` | `font-size:15px; word-break:normal; overflow:hidden; text-overflow:ellipsis; white-space:nowrap` |
| 🔴 Critical | `.stat-label` | `font-size:10px` | `font-size:12px` |
| 🟠 High | `.bottom-nav button` | `font-size:10px` | `font-size:11px`; rename "Stock & Prices" → "Prices" |
| 🟠 High | `.list-item .sub` | `font-size:11px` | `font-size:12px` |
| 🟠 High | Weekly bar labels (inline `font-size:9px`) | 9 px | 10 px |
| 🟡 Medium | `.badge-pill` | `font-size:11px; padding:3px 9px` | `font-size:12px; padding:4px 10px` |
| 🟡 Medium | Live Receipts right column | no `min-width` | `min-width:90px` |
| 🟡 Medium | Profit label in Receipts | `font-size:11px` (inline) | `font-size:12px` |
| 🟡 Medium | P&L `col-4` Discounts card | same overflow as `col-3` | Use `col-6` for Revenue+Profit, `col-4` for the three smaller stats |
| 🟢 Low | `#last-updated` | `font-size:10px` | `font-size:11px` |
| 🟢 Low | `.btn-sm-dark` tap target | `padding:5px 10px` → ~32×22 px | `padding:7px 12px` |
| 🟢 Low | Large stat cards alignment | left-aligned (default) | Explicitly `text-left`; add `overflow:hidden; text-overflow:ellipsis` to `.stat-val` |
| 🟢 Low | Prices Save button | `font-size:12px; padding:5px 10px` | `font-size:13px; padding:7px 12px` |

---

## Files to Change

Only `owner.html` needs changes — all CSS is in the `<style>` block (lines 17–51) and all card HTML templates are in JS functions within the same file. No external CSS files are used for these components.

**Specific locations:**
- CSS block: lines 17–51 (`.stat-val`, `.stat-label`, `.list-item .sub`, `.badge-pill`, `.bottom-nav button`, `.card-dark`, `.btn-sm-dark`)
- Dashboard stat grid HTML: lines ~158–172 (change `col-3` → `col-6`)
- `loadLiveReceipts()` JS function: right-column `div` (add `min-width:90px`)
- `loadPnl()` JS function: 3-column row (adjust column widths)
- `loadOverview()` JS function: `weekly-labels` and `weekly-profit-row` inline `font-size:9px` → `10px`
- Bottom nav HTML: lines ~253–264 (rename "Stock & Prices", bump `font-size`)
