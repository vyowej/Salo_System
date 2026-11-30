# SALO Responsive UI Guide

This guide documents the responsive layout system, breakpoints, shell behavior, table patterns, and overflow-prevention rules across all SALO interfaces (Public/Auth, Customer, Restaurant Owner, Rider, and Admin).

## 1. Canonical Breakpoints

Defined in `src/styles/variables.css` and `src/styles/responsive.css` (mobile-first):

| Tier | Width Range | Layout Behavior |
|---|---|---|
| Base (Small Phone) | `320px – 479px` | Single-column grids, off-canvas sidebar drawer, bottom-sheet modals/popovers, 44×44px touch targets |
| Large Mobile / Landscape | `480px – 767px` | Single-column or 2-up stat grids, off-canvas sidebar drawer, compact mobile bottom nav (Customer/Rider) |
| Tablet | `768px – 1023px` | Persistent collapsible icon-rail sidebar (`72px`), 2-column card/stat grids, horizontal table scrolling |
| Laptop / Small Desktop | `1024px – 1279px` | Persistent sidebar (`240px` or `72px` collapsed), 3–4 column grids, side-by-side detail/order panels |
| Desktop | `1280px+` | Full desktop spacing and `1200px` content max-width |

## 2. Global Safeguards (`reset.css`, `global.css`, `layout.css`)

- **Box sizing**: `box-sizing: border-box` on all elements.
- **Media scaling**: `img, video, svg { max-width: 100%; height: auto; }` (brand icons opt out only with explicit fixed dimensions and `flex-shrink: 0`).
- **Viewport height**: Full-height shells use `min-height: 100vh; min-height: 100dvh;` so mobile browser toolbars do not clip content.
- **Safe areas**: Fixed bottom bars, mobile navs, toast viewports, and bottom-sheet footers respect `env(safe-area-inset-bottom)`.
- **iOS Zoom Prevention**: Inputs, selects, and textareas enforce `font-size: max(16px, 1rem)` below `768px`.
- **Long Text Safety**: Emails, addresses, and IDs use `overflow-wrap: anywhere; word-break: break-word;` (`.wrap-anywhere`, `.email-text`, `.address-text`, `.id-text`).
- **Touch Targets**: Interactive buttons, nav items, pagination buttons, and modal close buttons maintain at least `44×44px` on touch/mobile viewports.

## 3. Navigation Shells (Navbar, Sidebar, ProfileMenu)

- **TopBar (`TopBar.css`, `AdminLayout.css`, `CustomerLayout.css`)**:
  - Logo (`BrandMark`) uses `flex-shrink: 0` so it never distorts.
  - Secondary controls (search, address selector, branch switcher) wrap cleanly on `<= 1023px` with `min-width: 0`.
  - Hamburger menu button appears below `768px` (on `768px–1023px`, the sidebar remains visible as a collapsible icon rail).
  - **Customer mobile topbar (`< 768px`)**: streamlined to hamburger, small SALO icon, `"Deliver to / Set address"` selector, and search trigger; Favorites, Cart, Alerts, Profile avatar, and Theme toggle move to the bottom navbar and mobile sidebar profile card.
- **Customer & Rider Mobile Bottom Navbar (`NavigationShell.css`, `CustomerLayout.jsx`, `RiderLayout.jsx`)**:
  - Fixed `72px` + `env(safe-area-inset-bottom)` bar shown only `< 768px`, hidden when the mobile sidebar drawer or a modal/sheet is open.
  - Customer bottom bar provides 4 `44px+` items: Explore, Favorites, Cart (with count badge), and Alerts (with unread badge).
- **SideBar (`SideBar.jsx`, `SideBar.css`, `NavigationShell.css`)**:
  - Desktop (`>= 1024px`): persistent expanded or collapsed rail.
  - Tablet (`768px – 1023px`): persistent collapsible icon rail (`72px`).
  - Mobile (`< 768px`): off-canvas drawer (`min(85vw, 320px)`) with `100dvh` internal scroll, Escape-key close, route-change auto-close, resize auto-close at `>= 768px`, background scroll lock (`acquireBodyScrollLock()`), and keyboard focus trapping.
  - **Drawer stacking rule**: `.sidebar-backdrop` is rendered via `createPortal(..., document.body)` at `z-index: calc(var(--z-overlay) - 1)` so it never gets trapped inside `.navigation-sidebar`'s `transform` stacking context or paints over the drawer (`z-index: var(--z-overlay)`).
- **ProfileMenu & Popovers (`ProfileMenu.css`, `AdminLayout.css`, `CustomerLayout.css`, `OwnerLayout.css`)**:
  - Desktop/tablet: positioned floating popover clamped within viewport bounds.
  - Mobile (`< 768px`): renders as a full-width bottom sheet or viewport-inset panel with `44px` menu items.

## 4. Table Patterns

### A) Wide Data Tables (`DataTable.jsx`, `admin-datatable.css`, `RiderUI.css`)
- Wrapped in `.admin-dt-scroll` / `.rider-table-wrap` (`overflow-x: auto; -webkit-overflow-scrolling: touch;`) so only the table scrolls, never the page.
- First column (`th:first-child`, `td:first-child`) is sticky on mobile with a subtle right-edge shadow (`box-shadow: 2px 0 6px -2px rgba(0, 0, 0, 0.08)`).
- Filter bars in `DataTable.jsx` collapse behind a `Filters (N)` toggle button below `768px` while search inputs span `100%`.

### B) Record-Style Tables (`OwnerDashboard`, `AdminApplications.css`, `OwnerReservationsPage.css`, `TeamAndStaffPage.css`)
- Below `768px` (or `640px` for Team & Staff), desktop `<table>` / multi-column grid wrappers hide headers and render stacked cards (`r7-live-row` on Owner Dashboard, `admin-app-mobile-list`, `owner-mgmt-mobile-cards`, `team-mobile-cards`) with primary info and status at the top, key-value pairs in the middle, and accessible action buttons at the bottom.
- At `768px–1023px` (tablet), record grids that exceed the container width wrap in an `overflow-x: auto` container (`.r7-live-table-scroll`) so only the table scrolls, never the page.

### C) Footers & Bottom Bars (`LandingPage.css`, `NavigationShell.css`, `Modal.css`)
- Public/auth legal footers (`.salo-auth-legal`) and modal/drawer footers (`.modal-footer`, `.admin-app-table-footer`) wrap items cleanly on mobile, enforce `44×44px` minimum tap targets on buttons/links, and respect `env(safe-area-inset-bottom)`.
- Fixed mobile bottom navigation bars (`.navigation-mobile-bottom-nav` for Customer and Rider) sit at `72px` + `env(safe-area-inset-bottom)` with matching bottom padding on `.customer-content`, `.owner-content`, and `.rider-content` so page footers and final cards are never overlapped.

## 5. Modals, Drawers, Menus, Cart & Auth

- **Modals & Drawers**: `Modal.css`, `modal.css`, and `AdminComponents.css` (`.admin-detail-drawer`) convert to bottom sheets or full-height (`96dvh` / `92dvh`) sheets below `768px` with sticky headers/footers and `44×44px` close buttons.
- **Forms & Tabs**: Two-column form grids (`.admin-modal-form--two-col`, `.branding-upload-grid`, `.grid-cols-2`) collapse to `minmax(0, 1fr)` on mobile. Tab bars (`.admin-tabs`) scroll horizontally (`overflow-x: auto; flex-wrap: nowrap;`) on mobile without awkward wrapping.
- **Restaurant Detail & Menu Grid (`RestaurantDetailPage.css`, `MenuItemCard.css`)**:
  - Restaurant header description clamps to 3 lines below `768px` with a `44px`-tall `"See more"` / `"See less"` toggle rendered only when truncated.
  - Menu cards render in a 2-column grid (`repeat(2, minmax(0, 1fr))`) below `768px` (3 columns at `>= 768px`) with `1:1` photos, prominent name (2-line clamp) + orange price, hidden description on the card, `44×44px` quick-add `+` button (`stopPropagation`), and tap-to-open bottom-sheet detail modal (`ItemModal`).
- **Multi-Cart (`CartPage.jsx`, `CartPage.css`)**:
  - Below `768px`, `.salo-cart-layout` collapses from 2 columns (`1.25fr 0.75fr`) to a single vertical column with clear card separation, `overflow-wrap: anywhere` on restaurant/item names, `44px` stepper/remove targets, and a sticky mobile bottom checkout bar (`.salo-cart-mobile-checkout-bar`) positioned above the `72px` bottom navbar.
- **Mobile Auth (`LandingPage.css`, `AuthLayout.css`)**:
  - Below `768px`, Sign in, Create account, Forgot password, and Reset password render over a full-screen food-photo background with dark gradient overlay, centered `BrandMark` + tagline above, and a centered rounded card (`max-width: 420px`) inside a `100dvh` scrollable container.
- **Anchored Suggestion Dropdowns (`useAnchoredDropdown.js`, `SearchableLocationInput.jsx`, `LocationPicker.jsx`, `PhilippineAddressFields.jsx`)**:
  - **Positioning**: Suggestion lists render via `createPortal(..., document.body)` with `position: fixed; z-index: 1200;` computed from `anchorRef.current.getBoundingClientRect()` so modal `overflow-y: auto` containers never clip them.
  - **Collision / Flip**: When `spaceBelow < 160px` and `spaceAbove > spaceBelow` (e.g. mobile keyboard open or near a sticky modal footer), the dropdown flips above the input (`bottom: window.innerHeight - rect.top + 4`), capped at `45%` of `visualViewport.height` with internal scroll. Positions recompute on capture-phase `scroll`, `window.resize`, and `visualViewport` `resize`/`scroll`.
  - **Keyboard & Autofill**: Focused fields call `scrollIntoView({ block: 'center' })` after `120ms`; comboboxes support `ArrowUp`/`ArrowDown`/`Enter`/`Escape` with `role="listbox"`/`role="option"`, `aria-expanded`, and `aria-controls`; address inputs use unique `name` attributes + `autoComplete="off"` + global `:-webkit-autofill` inset shadow overrides to prevent misaligned native autofill popups and bluish backgrounds.

## 6. How to Avoid Reintroducing Horizontal Overflow

1. Never use `100vw` on elements inside a scrolling container or beside a scrollbar; use `100%` or `calc(100% - 24px)`.
2. Always include `min-width: 0` on flex and grid children that contain text, inputs, or tables.
3. Use `minmax(min(100%, <min-px>), 1fr)` instead of `minmax(<min-px>, 1fr)` for `auto-fill` / `auto-fit` card grids so `320px` viewports never overflow.
4. Keep `html, body { max-width: 100%; overflow-x: hidden; }` as a safety net only — always fix the offending child element's width.


## Customer Mobile UX Conventions (Updated)
- **Checkout (`src/features/customer/pages/CheckoutPage.css`)**: `.salo-checkout-layout` stacks into a single column (`minmax(0, 1fr)`) below `1024px` (Delivery & Fulfillment Allocations first, Payment Summary below) and uses `minmax(0, 1.2fr) minmax(0, 0.8fr)` on desktop (`>= 1024px`).
- **Multi-Cart (`src/features/customer/pages/CartPage.jsx`)**: Uses the single Consolidated Summary card + checkout button without a duplicate mobile sticky checkout bar, keeping `.customer-mobile-nav` unobstructed.
- **Customer TopBar & Search (`src/layouts/CustomerLayout.jsx`, `src/features/customer/pages/SearchPage.jsx`)**: Passes `showMobileBrand={false}` to `TopBar` to avoid duplicate SALO branding on mobile, and routes mobile search triggers to the dedicated `/customer/search` and `/customer/search/history` pages with user-scoped search history.
