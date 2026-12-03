# SALO Audit Progress

| Item | Value |
|---|---|
| Started | 2026-12-03 |
| Commit | adb323c65333 |
| Environment | Frontend http://localhost:5173; Backend http://localhost:8000; MySQL salo_db |
| Frontend probe | HTTP 200 |
| Backend probe | HTTP 200 |
| Database backup | C:\xampp\salo-audit-backups\salo_db_before_audit_2026-12-03.sql (206689 bytes) |

## Reconnaissance

- Seeded customer account `cass` / `12345678` successfully signed in and redirected to `/customer`.
- The customer explore page returned five live restaurant records.
- The seeded 12-user matrix is visible in the database; the current primary admin is `cassy` (`cvph2006@gmail.com`, user_id 13).
- No source code, migrations, schema, configuration, or seed data has been modified by the audit.

## Browser test log

| ID | Role | Scenario | Steps | Expected | Actual | Result | Evidence | Severity |
|---|---|---|---|---|---|---|---|---|
| CUST-001 | Customer | Login and exploration | Login as `cass`; open explore page | Login succeeds; live restaurants load | Login succeeded; 5 live restaurants loaded | PASS | `/customer` browser snapshot | Low |
| CUST-002 | Customer | Restaurant menu and cart | Open Daily Grind, add Spanish Latte, open cart | Item, quantity, fee and total persist | Item persisted; qty 1; subtotal ₱115; fee ₱49; total ₱164 | PASS | Cart UI and database cart state | Low |
| CUST-003 | Customer | COD checkout | Confirm COD checkout for ₱164 | Single order returned with success; UI and DB consistent | Checkout returned HTTP 500, but order and item persisted as pending | FAIL | `/api/customer/checkout` 500; `orders` row 1; `order_items` row 1 | Critical |
| CUST-004 | Customer | Order detail/list | Open My Orders and Track Order | Order detail visible and status timeline works | Order appeared in Upcoming with pending status; Track Order changed URL to `/customer/orders/1` but displayed the list view | FAIL | Browser `/customer/orders/1` snapshot | High |
| CUST-005 | Customer | Character rendering | Browse restaurant and checkout | Names render UTF-8 correctly | `Café` renders as `CafÃ©` across public, cart and checkout UI | FAIL | Browser screenshots/snapshots | Medium |
| OWN-001 | Owner | Switch workspace and dashboard | Login `mikmik`; Switch Account -> Restaurant | Owner dashboard loads with live data | `/owner` loaded an unexpected-server-error page; 2 dashboard API calls returned 500 | FAIL | Browser `/owner`; console 500 responses | High |
| RIDER-001 | Rider | Switch workspace and dashboard | Login `isaac`; Switch Account -> Rider | Rider dashboard and APIs load | Rider dashboard rendered; two API calls returned 403 while offline/onboarding | FAIL/PARTIAL | Browser `/rider`; console 403 responses | High |
| RIDER-002 | Rider | Verify activation status | Check riders table for `isaac` and `ivler` | Expected status can explain 403 | Both riders are already `rider_status = active` | PASS | MySQL `riders` rows 1 and 2 | Low |
| ADMIN-001 | Admin | Admin login | Login `cassy` with supplied password | Admin dashboard loads | Login succeeded; `/admin` showed ₱164 GMV and 1 order | PASS | Browser `/admin` | Low |
| ADMIN-002 | Admin | Restricted admin modules | Open applications/riders/accounts/reservations/service areas/fees/activity | Authorized admin modules load | Direct routes returned `403 · ACCESS RESTRICTED / Administrator access required` | FAIL/PARTIAL | Browser direct-route snapshots | High |
| AUTH-001 | Auth | Google sign-in | Click Continue with Google | OAuth starts | HTTP 503; message says GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET are not configured | NOT IMPLEMENTED | Browser login snapshot | Medium |
| AUTH-002 | Auth | Weak password | Submit weak registration password | Password rejected | Rejected at least 8-character requirement | PASS | Browser registration snapshot | Low |
| AUTH-003 | Auth | Valid registration | Submit unique account | Account created and customer session starts | Created `qa_audit_20261203`, user_id 14, active; redirected to `/customer` | PASS | DB user row; browser `/customer` | Low |
| AUTH-004 | Auth | Forgot password | Submit existing and nonexistent addresses | Responses must not reveal account existence | Existing and nonexistent submissions produced the same generic check-inbox message | PASS | Browser forgot-password snapshot | Low |
| AUTH-005 | Auth | Logout with onboarding | Open logout confirmation for QA account | Logout completes | Onboarding overlay intercepted the logout confirmation button | FAIL | Browser alertdialog/overlay snapshot | High |
| CUST-006 | Customer | Cart isolation | Register QA account in same browser origin | New account should have an empty cart | QA account showed Spanish Latte × 1 inherited from prior customer session | FAIL | Browser cart count for user_id 14 | Critical |
| CUST-007 | Customer | Checkout retry | Submit the same COD checkout twice | Duplicate submit prevented or existing order returned | Second retry returned HTTP 500 but created order ID 2, checkout ID 2; cart remained 1 item | FAIL | `/api/customer/checkout` 500; `orders` rows 1 and 2 | Critical |
| CUST-008 | Customer | Address and checkout validation | Open checkout after saved address exists | Address selection and server fee calculate | Address dropdown restored; selecting Home yielded ₱49 fee and ₱164 total | PASS | Browser checkout snapshot | Medium |
| SEC-001 | Security | Direct role URLs | Customer opens `/admin`, `/owner`, `/rider` | Unauthorized role routes blocked | `/admin` and `/rider` redirected to `/customer`; `/owner` showed a blank route state | PARTIAL | Browser direct route navigation | High |
| SEC-002 | Security | Unauthenticated APIs | Probe protected customer/admin/rider APIs | Protected APIs reject anonymous users | Customer/admin/rider APIs returned HTTP 401; guessed owner route returned 404 | PASS/PARTIAL | curl HTTP responses | Medium |

## Test data created

- 2 pending COD orders: `SALO-ORD-20261203-8285` (order ID 1, checkout ID 1) and `SALO-ORD-20261203-6761` (order ID 2, checkout ID 2); both customer ID 8, restaurant ID 3, ₱164.00.
- 2 order items: one Spanish Latte × 1 for each order, line total ₱115.00 each.
- 1 new account: `qa_audit_20261203`, user ID 14.
- No reservation, application, staff invite, upload, menu record, branch, address, or rider activation was created by this pass.

## Post-migration browser re-verification

- Migration state before browser work: `backend/database/migrations/2026_12_02_000001_add_r2_route_batches_and_ready_at.php` is tracked and committed. The HEAD checkout/owner/rider code references for `delivery_batches` and `orders.ready_at` are committed; the working tree separately contains pre-existing modifications to `OrderConnectService.php`.
- Customer and rider sessions were logged out before re-verification. The browser then showed the existing Spanish Latte cart item while logged in as `cass`, confirming the cart was not cleared/scoped by logout and account switching. The item was emptied in the cart UI before setting up the intentional checkout test.
- `isaac` authenticated successfully (`GET /api/auth/me` 200; `rider_status: active`; availability `offline`). `GET /api/rider/dashboard` returned 200. `GET /api/rider/deliveries/available?page=1&per_page=5` returned 403 twice with `{"success":false,"message":"Forbidden: go online to view available deliveries."}`. This is the offline guard, not an activation failure.
- Logout while the rider onboarding dialog was open: the first click was intercepted by `.salo-onboarding-backdrop`; after dismissing onboarding and the offline confirmation, logout completed and returned to `/login`.
- Checkout and the remaining account-specific checks are pending the reset cart/address setup and authenticated `mikmik`, `ivler`, and `cassy` sessions. No order was submitted in this re-verification segment.

## Post-migration browser re-verification - final continuation

This section supersedes the pending items above with the completed browser checks. Each role used a fresh Playwright browser context with empty cookies and storage before login. No application code was changed.

| Issue | Before migration | After migration: actual browser/API result | Still broken? |
|---|---|---|---|
| Checkout and retry | Checkout returned HTTP 500 after saving orders 1 and 2; retry created another order. | As `cass`, Daily Grind Café, one Spanish Latte, COD, Home address: `POST /api/customer/checkout` returned HTTP 201. Body fields: `success=true`, order 3, checkout 3, reference `SALO-ORD-20261203-8773`, pending COD, `ready_at=null`. Double-click generated one checkout request. Replaying with the same idempotency key returned HTTP 201 for the same order 3; no duplicate. Cart was empty after success. | No for checkout/idempotency. |
| Owner dashboard | First pass recorded two HTTP 500s on the owner dashboard. | As `mikmik`, `/owner`, `/owner/orders`, and `/owner/menu` loaded after dismissing onboarding; the observed profile, setup-status, orders, menu item/category and publish-status APIs returned HTTP 200. Nori House belongs to `mikmik`, so its restaurant orders API returned `{"success":true,"message":"Restaurant orders retrieved.","data":{"restaurant_id":1,"orders":[]...}}`. Daily Grind's owner saw order 3 in their orders UI/API (HTTP 200). | No for dashboard/API errors. |
| Rider dashboard and available deliveries | First pass recorded HTTP 403s while both seeded riders were active but offline. | `GET /api/rider/dashboard` returned HTTP 200 for `ivler` and `isaac`. Offline available-deliveries requests returned HTTP 403 with `{"success":false,"message":"Forbidden: go online to view available deliveries."}`. After Isaac selected Go Online, `PATCH /api/rider/availability` returned HTTP 200 and available deliveries returned HTTP 200 with an empty list. | No for dashboard/online access; offline 403 is expected. |
| Rider accept flow | Not reached. | Order 3 remained `pending` with `ready_at=null`; online available deliveries returned an empty list, so no accept action was available. | NOT TESTED: no ready delivery existed. |
| Admin modules | First pass recorded restricted-module HTTP 403s for `cassy`. | As `cassy`, applications, riders, accounts, reservations, fees, service areas and activity pages loaded. Their observed API requests returned HTTP 200; no 403 response or 403 body occurred. | No. |
| Customer orders and order detail | `/customer/orders/:id` showed the order list instead of the selected order. | `GET /api/customer/orders/1`, `/2`, and `/3` each returned HTTP 200. For order 3 the body began `{"success":true,"message":"Order details retrieved.","data":{"order":{"order_id":3,...}}}`. The My Orders API returned HTTP 200 and listed orders 3, 2 and 1; the UI also listed all three. Navigating to each detail URL rendered the Order Details shell but remained at `Loading order details...`. | Yes, detail UI. |
| Cart isolation | Cart contents leaked from `cass` into the newly registered QA account. | In one context, `cass` added Spanish Latte, logged out, then `ivan` logged in; Ivan still saw the same cart item. The shared storage key is `salo_multi_cart` in CartContext, without a user ID scope. | Yes. |
| Logout/onboarding | Onboarding overlay intercepted the logout confirmation. | With the rider onboarding dialog open, the first logout click was intercepted by `.salo-onboarding-backdrop`. After dismissing onboarding, logout completed and returned to `/login`. | Yes while onboarding is open. |
| Café text encoding | Browser displayed mojibake. | Order APIs still returned `restaurant_name":"Daily Grind Caf\u00c3\u00a9"` and the UI displayed `Daily Grind CafÃ©`. This establishes the bad value is already in the API response, not introduced only by UI rendering. Database HEX/seed-import verification remains for Step 3. | Yes; storage/seed origin not yet verified. |

### Remaining-failure evidence and root-cause indicators

- Order detail API responses are HTTP 200, but the page remains loading. In the current frontend, `OrderDetailPage` cleanup calls `guard.unmount()`; the guard permanently sets `mounted=false`. The app is rendered under React `StrictMode`, whose development effect cleanup/setup cycle can invoke this cleanup before the fetch completes. Subsequent guard checks reject the fetch result and the guarded `finally` path does not clear `orderLoading`. This is a frontend issue; Laravel returned successful detail bodies.
- Cart leakage is reproduced in the browser and the unscoped key `salo_multi_cart` is visible in CartContext. The cart and its companion state use shared browser storage keys, not account-scoped keys.
- The logout dialog is blocked by the onboarding backdrop while onboarding is open, as reproduced. Dismissing onboarding permits logout.
- Mojibake is present in the API response itself. No `HEX()` query or seed-file edit was performed in this browser-only step.

### Browser response and data record

- Customer order list: `GET /api/customer/orders?per_page=10` returned HTTP 200 and included orders 3, 2 and 1.
- Order detail: `GET /api/customer/orders/3` returned HTTP 200, `success=true`, `message="Order details retrieved."`, order ID 3, payment method `cod`, payment status `pending`.
- Owner order visibility: `mikmik`/Nori House (`restaurant_id=1`) correctly had no Daily Grind order; Daily Grind's owner (`restaurant_id=3`) saw order 3. Both API requests returned HTTP 200.
- Admin module checks: no 403s; all observed module API responses were HTTP 200, so there is no 403 response body to report.
- Isaac's rider panel displayed `Offline` at the end of this verification; no account or rider status record was created.

### Test data

- New test order: order ID 3, checkout ID 3, reference `SALO-ORD-20261203-8773`, customer `cass`, Daily Grind Café, one Spanish Latte, COD, total ₱164.00. The same order was returned by retry; no fourth order was created.
- No new accounts were created during this continuation. Seeded account `qa_audit_20261203` and orders 1 and 2 remain untouched.
- Owner onboarding persistence caveat: a prior post-migration navigation run observed the onboarding overlay again on a later owner page after dismissal. This was not consistently reproducible in the final dashboard reload check; persistence remains unresolved.
