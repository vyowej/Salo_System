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

### Step 3 post-fix verification (2026-12-04)

- Order detail recheck: `GET /api/customer/orders/3` returned HTTP 200 with `success=true` and order 3. After the page finished loading, `/customer/orders/3` rendered Live Order Tracking, Daily Grind Cafe, and the Spanish Latte line item; `Loading order details...` was absent. The StrictMode guard lifecycle test passed.
- Cart isolation recheck: in one browser context, Cass's Spanish Latte cart was stored under user 8, Ivan saw an empty cart after switching accounts, and Cass's item was restored on return. After verification, the five test-created user 8 cart keys were removed and the customer cart showed 0 items. The test-created owner skip key was also removed; the pre-existing rider onboarding key was preserved.
- Logout/onboarding: owner logout opened the shared confirmation above onboarding (confirmation z-index 420; onboarding z-index 401). Owner "Maybe later" remained dismissed after reload/navigation. Rider logout was usable after dismissing the rider's separate offline notice; the logout confirmation opened above onboarding. Customer logout confirmation also opened and cancelled successfully.
- Rider availability: while `ivler` was offline, a dashboard reload made zero requests to `/api/rider/deliveries/available`.
- Encoding repair: backup `C:\xampp\salo-audit-backups\salo_db_before_step3_fixes_2026-12-04.sql` was taken before targeted repair. Ten double-encoded cells were corrected: restaurant 3 name/registered name, restaurant 5 reservation notes, category 4 name, orders 1-3 restaurant names, and notifications 1-3 bodies. Seed SQL now sets `utf8mb4`; import instructions use `--default-character-set=utf8mb4`. No schema changes were made.
- Test run: `php artisan test` reported 509/531 passing and 22 unrelated failures (16 application workflow cases returned 422 instead of expected 201; six SALO Connect cases returned 409 instead of expected 200). `npm test` reported 272/273 passing; the remaining existing reservation checkout assertion expects "Unified Reservation Checkout". Focused frontend regressions passed 15/15; `php artisan test --filter CheckoutOrderTest` passed 12 tests/136 assertions. `npm run lint` and `npm run build` passed.
- No new production orders or accounts were created. Existing orders 1-3 and `qa_audit_20261203` remain untouched. Commit `bdbc4f2` contains only the approved items 2-7 fixes and was pushed to `main`; this progress entry and the handoff-code changes remain uncommitted.

#### Encoding repair values from backup and live DB

| Row | Before | After |
|---|---|---|
| `restaurants` 3 `restaurant_name` | `Daily Grind CafÃ©` | `Daily Grind Café` |
| `restaurants` 3 `registered_name` | `Daily Grind CafÃ© & Roastery` | `Daily Grind Café & Roastery` |
| `restaurants` 5 `reservation_notes` | `Group seafood boil tables require a â‚±300 deposit applied to your final bill.` | `Group seafood boil tables require a ₱300 deposit applied to your final bill.` |
| `restaurant_categories` 4 `category_name` | `CafÃ© & Coffee` | `Café & Coffee` |
| `orders` 1-3 `restaurant_name` | `Daily Grind CafÃ©` | `Daily Grind Café` |
| `notifications` 1 | `Cassidy placed a delivery order (SALO-ORD-20261203-8285) at Daily Grind CafÃ©.` | `Cassidy placed a delivery order (SALO-ORD-20261203-8285) at Daily Grind Café.` |
| `notifications` 2 | `Cassidy placed a delivery order (SALO-ORD-20261203-6761) at Daily Grind CafÃ©.` | `Cassidy placed a delivery order (SALO-ORD-20261203-6761) at Daily Grind Café.` |
| `notifications` 3 | `Cassidy placed a delivery order (SALO-ORD-20261203-8773) at Daily Grind CafÃ©.` | `Cassidy placed a delivery order (SALO-ORD-20261203-8773) at Daily Grind Café.` |

## System Test, Batch A continuation (2026-12-04)

No application code was changed. Testing used fresh Playwright browser contexts for each role with the shared demo password. Existing orders 1-3 were not modified.

### Delivery chain: order 4

| Time / actor | UI action and visible state | HTTP result | Persisted state |
|---|---|---|---|
| Cass | Placed one Spanish Latte from Daily Grind for delivery to saved Home address, COD. Confirmation displayed the order. | Checkout returned HTTP 201. | Created order 4, checkout 4, payment 4; subtotal 115, fee 49, total 164. |
| Vonny | Accepted order 4, then set Preparing, then Ready. Each action required the confirmation dialog. | Each owner transition returned HTTP 200. | Order moved pending -> accepted -> preparing -> ready; `ready_at` was set. |
| Isaac | The initial offline dashboard made an available-deliveries request while offline. After going online, the dashboard showed order 4, 0.8 km away, Collect COD 164. | Offline `GET /api/rider/deliveries/available?page=1&per_page=15` returned HTTP 403 with `Forbidden: go online to view available deliveries.` Online `PATCH /api/rider/availability` returned HTTP 200; available-deliveries GET returned HTTP 200. | Rider availability became online in Zamboanga City. |
| Isaac | Accepted order 4. Active delivery displayed the pickup/drop-off stops, total 164, COD 164, and GPS-stale warning. | `POST /api/rider/deliveries/4/accept` returned HTTP 200. | Delivery 1 assigned to rider 1; status accepted; batch 1 created. |
| Isaac | Marked arrival at Daily Grind; UI instructed rider to ask staff for the 4-digit pickup code. Entered code 3423 obtained from Vonny's owner order UI. | `POST /api/rider/route/stops/1/arrive` and `POST /api/rider/route/stops/1/pickup` returned HTTP 200. | Pickup stop completed; order advanced to out_for_delivery; delivery became picked_up. |
| Isaac | Marked arrival at Cass's drop-off, entered customer PIN 4140 shown on Cass's order detail, then checked the exact-COD confirmation and completed delivery. | `POST /api/rider/route/stops/2/arrive`, `POST /api/rider/orders/4/verify-pin`, and `POST /api/rider/deliveries/4/delivered` returned HTTP 200. | Order/delivery became delivered; COD payment became paid; `cod_amount_collected=164.00`, `cod_collected_at` and `paid_at` were set; remittance status is pending. POD recipient was Cassidy Himodo; no photo was uploaded. |

### Cross-role final-state verification

- Cass's `/customer/orders/4` detail showed Delivered, rider Isaac, the 164 COD total, payment Paid, and the delivery timeline. The page still showed `Loading order details...` at 2.5 seconds, but rendered the order and delivery PIN after about 4.5 seconds. `GET /api/customer/orders/4`, `/tracking`, and `/reviews` returned HTTP 200. The detail API body showed order 4 and payment 4 paid for 164.
- Vonny's direct `/owner/orders` page listed order 4 as Delivered. `GET /api/restaurant/orders?page=1&per_page=15&restaurant_id=3` returned HTTP 200 with order 4 delivered and payment paid. The owner UI also showed the existing onboarding overlay after navigation in this fresh context; order row was visible beneath it.
- Isaac's rider dashboard showed Online, 1 completed today, no active delivery and no available deliveries. Rider dashboard API returned HTTP 200. The GPS warning remained visible while the browser had no GPS permission/location.
- Cassy's `/admin/orders` listed order 4 delivered, paid COD, total 164. `GET /api/admin/orders?page=1&per_page=15&direction=desc` and `/api/admin/dashboard` returned HTTP 200. Admin dashboard metrics showed one completed order and one online rider.
- Read-only DB query confirmed `orders.order_id=4` is delivered, total 164.00, and `deliveries.delivery_id=1` is delivered, rider 1, COD collected 164.00, remittance pending. No separate cash-record row was inspected; COD collection is confirmed in the delivery row and API response.
- Final unread-notification counts were Cass 7, Vonny 5, Isaac 0, and Cassy 0. These are aggregate unread counts; individual notification contents for each intermediate transition were not re-opened.

### Current test data created in Batch A

- Order 4 / checkout 4 / payment 4: reference `SALO-ORD-20261204-8728`, Cass -> Daily Grind, Spanish Latte, delivery COD, total 164.00. Now delivered and paid.
- Delivery 1 / route batch 1: rider Isaac; COD collected 164.00; remittance pending.
- Existing orders 1-3 and account `qa_audit_20261203` remain untouched. No new accounts were created.

### Not yet tested in Batch A

Pickup chain; restaurant rejection; customer cancellation before/after acceptance; three-restaurant checkout; rider race/active-delivery/offline-mid-delivery/wrong-COD/own-order cases; additional delivery-distance comparisons; admin fee change during checkout; outside-Zamboanga address creation and service-area response; no-address, deleted-address, closed-restaurant, sold-out/changed-price, owner-self-order, empty-cart, and throttled double-submit cases. Read-only restrictions mean no restaurant/menu/configuration or existing address data will be edited to manufacture edge cases.

### Batch A continuation — remaining chain and edge-case results (2026-12-04)

This append supersedes the earlier “Not yet tested in Batch A” checklist above. Testing remained read-only except for orders and the temporary address created through the customer UI. No application code or existing orders 1-3 were changed. Each role used a separate browser context; seeded-account password was the shared demo password.

#### Order lifecycle, cancellation, multi-restaurant checkout

| Scenario / actor | Screen or action observed | HTTP evidence | Resulting record |
|---|---|---|---|
| Pickup completion, Cass / restaurant | Order 5 was completed through the pickup flow. | Customer detail `GET /api/customer/orders/5` returned HTTP 200. The earlier transition-by-transition response codes were not retained in this continuation’s trace. | Order 5 is `completed`; COD payment is `paid`; total 115. |
| Restaurant rejection, Cass / Vonny | Vonny rejected order 6 with reason “Test rejection: kitchen unavailable for the selected item.” Cass’s order detail displayed “Order Rejected by Restaurant” and that exact reason. | `GET /api/customer/orders/6` returned HTTP 200. | Order 6 is `rejected`; COD payment is `cancelled`; amount 164. |
| Customer cancellation while pending, Cass | Order 7 was cancelled while pending. | `GET /api/customer/orders/7` returned HTTP 200. The transition response was not retained here. | Order 7 is `cancelled`; COD payment is `cancelled`; amount 164. |
| Customer cancellation after acceptance, Cass | Order 8 was accepted by Daily Grind. The loaded detail page showed status `Accepted` and the timeline through Delivered, but no customer cancel action/button. No cancellation request was sent. | `GET /api/customer/orders/8` and `/tracking` returned HTTP 200; no cancellation endpoint was called. | Order 8 remains `accepted`; COD payment remains `pending`; amount 164. Whether cancellation is intentionally disallowed after acceptance needs the approved policy to confirm. |
| Three-restaurant checkout, Cass | Daily Grind, Coastal Pot and Nori House were selected for the same destination; fee quotes were 49 each. Nori House was closed, so checkout could not proceed. | Checkout returned HTTP 422 with the closed-restaurant validation; no three-order checkout was created. | No three-restaurant checkout/order set was created. |
| Two-restaurant checkout, Cass | Checkout across Daily Grind and Coastal Pot succeeded with different saved addresses. Daily Grind/Home fee was 49; Coastal Pot/School fee was 69. Vonny rejected the Daily Grind order; the Coastal Pot order continued independently. | Checkout succeeded; transition-level response codes for this earlier flow were not retained here. Customer detail GETs for orders 9 and 10 returned HTTP 200. | Order 9 is `rejected`, COD `cancelled`, total 164. Order 10 completed delivery and is `delivered`, COD `paid`, total 398. |

#### Rider edge cases and delivery completion

| Scenario / actor | Screen or action observed | HTTP evidence | Resulting record |
|---|---|---|---|
| Two riders race to accept order 10 | Ivler won the concurrent accept attempt; Isaac saw that another rider had claimed the delivery. | Winner accepted; losing request returned HTTP 409. The exact losing response body was not retained. | One rider assignment only; order 10 was subsequently delivered by Ivler. |
| Rider with active delivery views other work | While Ivler had active order 10, the available-deliveries screen was blocked. | `GET /api/rider/deliveries/available` returned HTTP 403: “finish your current delivery before viewing new deliveries.” | No second delivery was accepted while order 10 was active. |
| Rider tries to go offline mid-delivery | Ivler’s UI showed “Cannot go offline”; no availability request was sent. | No availability API call occurred for the blocked attempt. | Active delivery remained assigned. After completing order 10, Ivler was returned offline through the UI; `PATCH /api/rider/availability` returned HTTP 200 with `status: offline`. |
| Order 10 delivery/COD | Ivler completed the pickup and customer handoff flow using pickup code 2916, customer PIN 1212, and the exact COD amount 398. | Delivery completion API returned HTTP 200. | Order 10 is delivered; payment is paid; `cod_amount_collected=398`. |
| Rider accepts own order, Ivler | Order 12 appeared in Ivler’s available list with an Accept action, but the backend refused his attempt. | Accept returned HTTP 403: “riders cannot accept their own orders.” | Order 12 stayed `ready`, unassigned, and payment pending. Backend protection works; showing the rider their own order/action is a UX defect. |
| Wrong COD amount | The rider screen offered an exact-amount confirmation, not an amount-entry control. No crafted API request was made. | NOT TESTED. | No test data changed. |

#### Fees, coverage, addresses, cart and double-submit

- Read-only fee implementation: [DeliveryFeeCalculator.php](../../backend/app/Features/Orders/Services/DeliveryFeeCalculator.php) uses straight-line Haversine distance. Defaults observed in the calculator are base fee 4,900 cents through 2 km, 1,000 cents for each additional whole kilometre (fractional excess rounds up), capped at 15,000 cents. Delivery uses the configured settings supplied to the calculator; non-delivery fulfillment has zero fee. The distance shown is rounded to one decimal, while fee tiers use the unrounded distance.
- Observed fees: 0.8 km and 1.2 km were 49; 3.0/3.3 km observations were 69. A 3-restaurant quote showed 49 per restaurant. Order 10 had subtotal 329 + fee 69 = total 398; order 12 had subtotal 115 + fee 69 = total 184. Fee is itemized, and the observed checkout totals match subtotal plus delivery fee.
- Admin changing the fee while checkout is open, and whether an existing order retains its original fee after a configuration change: NOT TESTED. This would require changing platform configuration, which was outside the read-only test scope.
- Outside coverage: the location lookup exposed nationwide choices. A read-only validation for Quezon City, Metro Manila returned HTTP 200 with `supported=false` and “currently outside SALO’s active service areas.” No unsupported address was saved because address resolution may create geography rows. Checkout checks active platform and restaurant coverage.
- No-address checkout: Vonny had no saved customer address. The delivery cart showed “Select Delivery Addresses First”; no checkout POST occurred.
- Empty cart: Cass’s fresh customer cart showed “Your Multi-Cart is Empty”; no order was submitted.
- Closed restaurant: three-restaurant checkout was rejected with HTTP 422 because Nori House was closed. Its listing/API simultaneously exposed `is_open=false` while `accepting_orders=true` and `not_accepting_orders=false`. Checkout enforcement works, but the exposed availability flags are contradictory and can mislead customers.
- Menu sold-out and price-changed-after-add-to-cart cases: NOT TESTED; changing menu data was outside the read-only scope.
- Owner self-order: Vonny attempted pickup at Daily Grind, which he owns. Checkout returned HTTP 422: “You cannot place an order from Daily Grind Café because you own or work at it.” No order was created.
- Address deleted after ordering: Ivler created a temporary test address (address ID 14; user-address ID 7) and placed order 12. `DELETE /api/customer/addresses/7` returned HTTP 200. The saved customer address was removed, but `GET /api/customer/orders/12` returned HTTP 200 and the order still showed its delivery-address snapshot, status `ready`, COD pending, total 184. The order detail UI also rendered the snapshot.
- Double-click/throttled checkout: Cass double-clicked pickup checkout under simulated 3G latency. Exactly one checkout POST was observed; it returned HTTP 201 and created order 13, COD 115, pending. This verifies the UI’s in-flight duplicate-submit guard. A separate replay of a second POST was not performed, so server-side idempotency under duplicated network requests remains NOT TESTED.

#### Test data inventory and final scenario grading

- Orders created in Batch A: 4-13. Order 4 delivered/paid COD 164; order 5 completed/paid COD 115; order 6 rejected/cancelled COD 164; order 7 cancelled/cancelled COD 164; order 8 accepted/pending COD 164; order 9 rejected/cancelled COD 164; order 10 delivered/paid COD 398; order 11 ready/unassigned/pending COD 164; order 12 ready/unassigned/pending COD 184; order 13 pending pickup/pending COD 115.
- Test delivery records: order 4 was delivered by Isaac with COD 164; order 10 was delivered by Ivler with COD 398. Order 11 and 12 remain ready and unassigned. No accounts were created. Existing orders 1-3 and `qa_audit_20261203` were not touched.
- Temporary Ivler address ID 14 / user-address ID 7 was created through the UI and then removed from his saved-address list. Its snapshot remains attached to order 12.

| Scenario | Grade | Evidence / limitation |
|---|---|---|
| Delivery chain, including COD and rider completion | PASS | Order 4 full chain documented above; order 10 also delivered and paid exact COD. |
| Per-transition visibility for Cass, Vonny, Isaac and admin Cassy | PARTIAL | Order 4 has cross-role final-state checks, but not a retained screen/notification snapshot for every role after every transition. Orders 5-13 likewise have final API states and selected actor screens, not a complete four-role transition matrix. |
| Pickup completion | PASS | Order 5 completed and payment paid; final customer detail API returned 200. |
| Restaurant rejection, reason and COD cancellation | PASS | Cass’s order 6 page displayed the reason; API detail 200 and payment cancelled. |
| Customer cancellation while pending | PASS | Order 7 ended cancelled with COD payment cancelled. |
| Customer cancellation after acceptance | PARTIAL | Order 8 remained accepted and the detail UI offered no cancel action; no cancellation request sent and policy intent is unconfirmed. |
| Multi-restaurant checkout and independent rejection | PARTIAL | Two-restaurant checkout succeeded and orders diverged correctly; three-restaurant checkout was blocked by closed Nori House. |
| Rider simultaneous acceptance | PASS | One winner, one HTTP 409 loser; no duplicate assignment observed. |
| Active rider / offline-mid-delivery restrictions | PASS | Active rider’s available list returned 403; Go Offline was blocked during delivery. |
| Rider accepting own order | PARTIAL | API correctly returned 403; own order still appeared with an Accept action. |
| Wrong COD amount | NOT TESTED | UI has no amount-entry control; no direct API manipulation attempted. |
| Distance-based delivery fees and fee totals | PASS | Multiple distances and fee/item-total arithmetic matched observations. |
| Admin fee change during checkout / old fee preservation | NOT TESTED | Would require a platform configuration mutation. |
| Outside-city address and service coverage | PARTIAL | API validation rejected Quezon City; no unsupported saved address was created. |
| No address / deleted address / empty cart | PASS | No-address checkout blocked; deleted address did not erase order snapshot; empty cart had no items. |
| Closed restaurant at checkout | PARTIAL | Checkout returned 422, but listing availability flags contradicted the closed state. |
| Sold-out or changed-price cart item | NOT TESTED | Requires changing menu data. |
| Owner ordering from own restaurant | PASS | Checkout returned 422; no order created. |
| Double-click checkout | PASS | One POST and one order 13 under simulated latency; duplicate network replay not tested. |

#### Findings and limits

- **Medium (1):** Restaurant availability contract is inconsistent for Nori House: `is_open=false` while `accepting_orders=true`/`not_accepting_orders=false`, yet checkout returns HTTP 422 because it is closed. Reproduce by selecting the closed restaurant with another restaurant and submitting checkout; the customer can reach checkout, then receives the rejection.
- **Low (1):** A rider’s own ready order appears in available deliveries with an Accept action although the accept endpoint returns HTTP 403. Reproduce with Ivler on order 12; backend prevents assignment, but the UI presents an impossible action.
- No confirmed payment-integrity or duplicate-order defect was observed in the tested UI flows. No app code was changed.
- Not tested: wrong-COD API tampering, admin fee mutation during checkout/old-order fee retention, menu sold-out/price-change races, unsupported address saving, and server-side duplicate-POST replay. Three-restaurant checkout could not complete because Nori House was closed.
- The requested per-role status/timeline/notification snapshot after every individual transition was not fully captured. Exact notification contents and intermediate screens should not be inferred from aggregate unread counts or final states.

### Batch A2 addendum — read-only checks completed

No application code was changed. No address, order, account, menu, or fee-setting data was created or modified during this addendum.

| Item | Result | Evidence |
|---|---|---|
| Outside-area validation: Quezon City | PARTIAL | As Ivan, `POST /api/locations/validate-service-area` returned HTTP 200 with `supported=false`, `platform_supported=false`, `matched_level=null`, `matched_area_id=null`; message: `Brgy. South Triangle, Quezon City, Metro Manila is currently outside SALO's active service areas.` |
| Outside-area validation: Dumingag, Zamboanga del Sur | PARTIAL | As Ivan, the same endpoint returned HTTP 200 with `supported=false`, `platform_supported=false`, `matched_level=null`, `matched_area_id=null`; message: `Brgy. San Pedro, Dumingag, Zamboanga Del Sur is currently outside SALO's active service areas.` Neither address was saved. Earlier UI exploration showed the outside-area warning but left Save Address enabled. |
| Outside address checkout / pickup | NOT TESTED | No unsupported address was saved because address creation can leave a persistent address row even when the user association is deleted. |
| Service-area policy | PASS (code/config review) | Platform coverage matches active `platform_service_areas` at barangay/city/province level. A restaurant may additionally define city-wide or barangay-level coverage using `service_areas`; no restaurant-specific coverage rows were found for restaurants 1–5, so platform coverage governs them. The active platform area is Zamboanga City. |
| Delivery fee quotes | PASS | Authenticated quote requests to `POST /api/customer/delivery-fee/quote` returned HTTP 200: Jojojo, saved address 11, 0.2 km => 49.00; Cass, address 9, 2.9 km => 59.00; Ivy, address 12, 3.4 km => 69.00. All had `used_fallback=false`. |
| Fee formula | PASS (code review plus three quotes) | Haversine distance; 49.00 base covers through 2 km; each additional whole kilometre adds 10.00 (round up); maximum 150.00. Non-delivery is zero-fee; missing coordinates use the base fee. The three quotes matched this calculation. |
| Accepted-order cancellation | PASS (policy response observed) | As Cass, `POST /api/customer/orders/8/cancel` returned HTTP 409: `{"success":false,"message":"Only pending orders can be cancelled (current status: accepted)."}` Order 8 was not changed. |
| Closed restaurant availability contradiction | PARTIAL | Previously observed for The Coastal Pot: `is_open=false`, `accepting_orders=true`, `not_accepting_orders=false`, `temporarily_unavailable=false`, `closure_reason=null`, while Monday hours had `is_closed=true`. Batch A checkout against a closed restaurant returned HTTP 422; prior code review found checkout checks both accepting state and computed open state. |
| Three-restaurant checkout, same/different address allocation, rejection independence | NOT TESTED | No new checkout was submitted in this addendum. |
| Fee change during checkout / old-order fee retention | NOT TESTED | Admin fee changes persist platform settings and audit-history rows even when the effective config-default values are restored; no setting was changed. |
| Sold-out / price-change cart races | NOT TESTED | No menu values were changed. |
| Notifications after every order transition | NOT TESTED | No fresh lifecycle order was created; no per-role notification title/body or unread-count snapshots were captured. |
| Leftover orders 8, 11, 12, 13 cleanup | NOT TESTED | The requested UI finish/cancel actions were not performed. Order 8 cancellation was only attempted and correctly refused with HTTP 409. No rows were deleted. |

#### Batch A2 limits and test data

- The direct address validation requests were sent with Ivan's authenticated browser session and CSRF token. They were validation-only; no address POST was made.
- Three fee quotes used existing saved addresses belonging to three separate seeded customer accounts. No new test orders or accounts were created.
- The address/UI, service-area, and fee quote checks do not prove checkout coverage enforcement or fee behavior during a live settings change.
- Cleanup remains outstanding for orders 8, 11, 12, and 13. No database rows were deleted.

### Batch A2a — authorized UI/API test-data follow-up

No application code was changed. All address, checkout, cancellation, and rider-availability changes below were made through the UI or authenticated application APIs; no database rows were deleted.

#### 1. Outside-Zamboanga addresses

Ivan had one original saved address before testing: user-address ID 3 / address ID 10, Home, default, Zamboanga City. Both new addresses were first attempted through the address UI. Save Address was clickable, but the requests returned HTTP 422 with `The given data was invalid.` and required `latitude` and `longitude`; the form displayed `No map pin placed yet — click the map or use GPS`.

Following the requested API fallback, the authenticated `POST /api/customer/addresses` requests succeeded:

| Test location | API result | Delivery-fee quote | Checkout result |
|---|---|---|---|
| South Triangle, Quezon City, Metro Manila | HTTP 201, `Address saved.`; user-address ID 8 / address ID 15; `is_service_area_supported=false` | HTTP 200; straight-line distance 867.7 km, fee 150.00, `used_fallback=false` | HTTP 422; `groups.0.address_id`: `Brgy. South Triangle, Quezon City, Metro Manila is currently outside SALO's active service areas.` |
| San Pedro, Dumingag, Zamboanga Del Sur | HTTP 201, `Address saved.`; user-address ID 9 / address ID 16; `is_service_area_supported=false` | HTTP 200; distance 196.3 km, fee 150.00, `used_fallback=false` | HTTP 422; `groups.0.address_id`: `Brgy. San Pedro, Dumingag, Zamboanga Del Sur is currently outside SALO's active service areas.` |

Pickup remained available while those addresses were saved. Ivan's Daily Grind pickup checkout returned HTTP 201 and created order 14 for Spanish Latte, total 115.00, COD pending. Customer cancellation returned HTTP 200, `Order cancelled.`; final order status was cancelled and its payment status was cancelled.

Both temporary addresses were removed through the address UI: `DELETE /api/customer/addresses/8` and `/9` each returned HTTP 200, `Address deleted.`. A subsequent address-list request returned only Ivan's original Home address (user-address ID 3 / address ID 10), still default and service-area supported. Read-only DB verification found no `user_addresses` rows for IDs 8/9 or address IDs 15/16; the address records 15/16 remain in `addresses`, as authorized.

**Checkout coverage rule:** Checkout does not accept an out-of-area address merely because a fee quote exists. [CheckoutService.php](../../backend/app/Features/Orders/Services/CheckoutService.php#L200) calls `checkRestaurantSupport()` and [adds the returned reason as an address validation error](../../backend/app/Features/Orders/Services/CheckoutService.php#L207). The service [checks active platform coverage first](../../backend/app/Features/Locations/Services/ServiceAreaValidationService.php#L253); if platform coverage passes, it then checks restaurant `service_areas` when configured. With no restaurant-specific rows, platform support alone governs; with rows, the address must also match a restaurant city-wide or barangay-level area. So checkout checks **both**, with restaurant-specific coverage conditional on configuration.

#### 2. Three-open-restaurant checkout

At approximately 11:25 Asia/Manila on Monday, December 7, all three restaurants were open and accepting orders:

| Restaurant | `is_open` | `accepting_orders` | Monday hours |
|---|---:|---:|---|
| Daily Grind (ID 3) | true | true | 00:00–23:59, not closed |
| Siam Street (ID 2) | true | true | 10:30–21:30, not closed |
| Green Habit (ID 4) | true | true | 08:00–20:00, not closed |

Cass submitted one COD checkout, HTTP 201 `Order placed successfully.` Daily Grind and Siam Street used the same saved Home address (address ID 8); Green Habit used Cass's School address (address ID 9).

| Order | Restaurant / item | Subtotal | Delivery fee | Total |
|---:|---|---:|---:|---:|
| 15 | Daily Grind — Spanish Latte | 115.00 | 49.00 | 164.00 |
| 16 | Siam Street — Classic Chicken Pad Thai | 145.00 | 59.00 | 204.00 |
| 17 | Green Habit — Grilled Chicken Caesar | 165.00 | 49.00 | 214.00 |

All three quote endpoints returned HTTP 200. The quotes were 0.8 km / 49.00 for Daily Grind at address 8, 2.4 km / 59.00 for Siam Street at address 8, and 0.3 km / 49.00 for Green Habit at address 9. The checkout response contained all three orders; their combined total was 582.00. In the customer My Orders UI, selecting **All** showed orders 15–17 with all three restaurant names and statuses.

France rejected Siam Street order 16. The owner endpoint returned HTTP 200, `Order rejected.`, with reason `A2a independent restaurant rejection test`; its COD payment became cancelled. Immediately afterward, orders 15 and 17 were still pending while order 16 was rejected. For test cleanup, Vonny rejected order 15 and May rejected order 17 through their owner order endpoints; each returned HTTP 200. Final states: 15/16/17 rejected, each COD payment cancelled. The other restaurant orders were not cancelled by France's rejection.

#### 3. Cleanup of older and new orders

Admin order cancellation was used for the requested leftover orders because the API reported each as cancellable. The admin endpoint returned HTTP 200, `Order cancelled by administrator.` for each; a subsequent admin detail request returned HTTP 200 and `order_status=cancelled`.

| Order | Status before | Final status | Final COD payment status |
|---:|---|---|---|
| 8 | accepted | cancelled | **pending** |
| 11 | ready | cancelled | **pending** |
| 12 | ready | cancelled | **pending** |
| 13 | pending | cancelled | **pending** |
| 14 (A2a pickup test) | pending | cancelled | cancelled |
| 15–17 (three-restaurant checkout) | pending / rejected | rejected | cancelled |

Read-only queries against `salo_db` confirmed the final order and payment statuses above. To verify rider availability, Ivler's original availability was `offline`. It was temporarily set to online (HTTP 200); `GET /api/rider/deliveries/available` returned HTTP 200 with an empty list. Availability was restored to offline (HTTP 200), and a subsequent profile response showed `status=offline`, `is_online=false`. Thus none of orders 8, 11, 12, 13, or 15–17 remained available to riders. The rider availability setting is exposed through the application profile/API; no menu or fee settings were changed.

#### 4. Distance calculation

The fee uses **straight-line Haversine distance**, not road routing. [DeliveryFeeCalculator.php](../../backend/app/Features/Orders/Services/DeliveryFeeCalculator.php#L16) computes the Haversine arc using Earth radius 6,371,000 metres and returns that distance at [line 27](../../backend/app/Features/Orders/Services/DeliveryFeeCalculator.php#L27); `calculate()` calls it at [line 77](../../backend/app/Features/Orders/Services/DeliveryFeeCalculator.php#L77). There is no road-network route calculation in this formula.

#### Finding — medium severity

- **Admin cancellation leaves a COD payment pending.** Reproduce by admin-cancelling an active COD order (for example, order 11 while ready) at `POST /api/admin/orders/{id}/cancel`, then check the customer orders endpoint or `orders`/`payment_allocations`/`payments` rows. The order becomes `cancelled`, but `payment_status` remains `pending`. This was confirmed for orders 8, 11, 12, and 13 in both the customer API and read-only `salo_db` query. By comparison, customer cancellation of order 14 and restaurant rejection of orders 15–17 changed COD payment status to `cancelled`. No fix was made.

#### Test data and restoration

- Temporary Ivan address links 8/9 were removed through the UI; the associated address rows 15/16 remain, as authorized.
- Pickup test order 14 was cancelled by Ivan; its COD payment is cancelled.
- Three-restaurant orders 15–17 were rejected through the owner workflows; their COD payments are cancelled.
- Orders 8, 11, 12, and 13 were cancelled through the admin cancellation API; their COD payment rows remain pending (finding above).
- Ivler was restored to offline after the available-delivery check. No menu, fee setting, existing address, or account values were changed.

### Batch A2b — reversible UI/API mutation follow-up

No application code was changed. All menu, fee, address, and order mutations were made through the normal UI/API and the original effective values were restored immediately and verified.

#### 1. Sold out in cart

**Original:** menu item 41 `Spanish Latte`: base price 115.00, published base price 115.00, availability `available`, draft state `clean`, is_published 1.

**PASS.** Cass added Spanish Latte to the cart in a fresh browser context and the cart showed quantity 1, ₱115 each, and ₱115 line total. Vonny changed the item to `sold_out` through the owner menu availability control. The public menu/cart still showed the item, and Cass could remain on the cart and open checkout. Cass's authenticated checkout POST returned HTTP 422:

`{"success":false,"message":"The given data was invalid.","errors":{"groups.0.items.0.menu_item_id":["Spanish Latte is currently sold_out."]}}`

The UI did not remove the stale cart item after the owner sold it out. Vonny restored availability to `available`. Read-only DB verification showed `base_price=115.00`, `published_base_price=115.00`, `availability_status=available`, `draft_state=clean`, `is_published=1`.

#### 2. Price change in cart

**Original:** 115.00 base/published price.

**PARTIAL — real checkout behavior differs by published state.** Cass first had Spanish Latte in the cart at 115.00. Vonny changed the owner draft price to 125.00 through `PATCH /api/restaurant/menu/items/41`; this returned HTTP 200, but showed `publish_state=modified` and `published.price=115.00`. At that draft-only stage, public checkout still used 115.00, so no stale-total conflict occurred.

Vonny then published the 125.00 change through `POST /api/restaurant/menu/publish`; that returned HTTP 200 `Restaurant menu published.` With the published price 125.00:

- A checkout containing `expected_total=164.00` returned HTTP 409:
  `{"success":false,"message":"Prices or fees changed. Please review the updated totals.","errors":{...}}`
- A checkout without stale `expected_total` returned HTTP 201 `Order placed successfully.` It charged the published 125.00 price and 49.00 fee: total 174.00. This created order 22 for the in-test checkout, later cancelled.
- The checkout UI showed the cart age as ₱115 until server review, then if stale totals are submitted it presents `Prices changed, please review` and server-updated totals.

Vonny restored base/published price to 115.00 and republished. Read-only DB verification: `base_price=115.00`, `published_base_price=115.00`, `availability_status=available`, `draft_state=clean`, `is_published=1`.

**Finding — low severity:** An owner draft price change is not customer-visible until menu publish. The final published price is protected from stale totals: a stale `expected_total` receives HTTP 409, while a new checkout uses the live published price. The cart itself may continue showing the old price until checkout is revalidated.

#### 3. Fee change mid-checkout

**Original effective config:** base fee 49.00, base distance 2 km, per extra km 10.00, maximum 150.00.

**PASS.** Before changing the fee, Cass placed order 24 through checkout with 115.00 subtotal, 49.00 fee, total 164.00.

Cass then kept a second Spanish Latte checkout open. Cassy opened `/admin/fees`, changed base fee to 79.00, kept the other values, provided a required audit reason, and confirmed the save. The admin UI showed the 79.00/2/10/150 configuration. When Cass confirmed the existing checkout, the UI returned:

- Banner: `Prices changed, please review`
- Updated sub-order total: `₱194 (Subtotal ₱115 + Delivery ₱79)`
- Payment summary: subtotal 115.00, fee 79.00, estimated total 194.00
- The Place Order button changed to `Confirm & Place Order · ₱194`

Thus the mid-checkout fee change does not silently charge the old fee; it prompts confirmation/revalidation. Cassy restored every field to 49.00/2/10/150.00 and confirmed the change. Authenticated admin fee retrieval then showed effective base 49.00, base distance 2, extra 10.00, max 150.00, source `platform_settings`.

Read-only DB verification showed the restored platform settings:

| setting_key | setting_value |
|---|---:|
| `orders.delivery_fee_base` | 49.00 |
| `orders.delivery_fee_base_distance_km` | 2 |
| `orders.delivery_fee_per_extra_km` | 10.00 |
| `orders.delivery_fee_max` | 150.00 |
| `orders.flat_delivery_fee` | 49.00 |

Order 24 was verified after the fee change with delivery fee 49.00 and total 164.00, proving an older order retained its original fee.

#### 4. Outside address through browser geolocation

**PASS — UI allows saving, clearly flags unsupported.** Ivan used a fresh browser context geolocation set to 14.6760, 121.0437 and clicked `Use My Current Location`.

The UI returned:

- GPS location detected (±0 m accuracy)
- Coordinates: 14.676000, 121.043700
- Reverse geocoded street: `36D Visayas Avenue`
- Province: `Metro Manila`
- City: `Quezon City`
- Barangay initially reverse geocoded to `Pasong Tamo`; the test then saved as `South Triangle` to match the requested location
- Warning: `Brgy. Pasong Tamo, Quezon City, Metro Manila is currently outside SALO's active service areas.`

`POST /api/customer/addresses` returned HTTP 201 `Address saved.` for user-address ID 10 / address ID 17. The response marked `is_service_area_supported=false` and repeated:
`Brgy. South Triangle, Quezon City, Metro Manila is currently outside SALO's active service areas.`

The address appeared as `Outside Service Area` and was not made default. Ivan removed it through the address UI. `DELETE /api/customer/addresses/10` returned HTTP 200 `Address deleted.`. A subsequent address-list request returned only Ivan's original Zamboanga City default address. Read-only DB verification found no remaining `user_addresses` link for address 17; the address master row remains as authorized test data.

#### 5. Notifications across the delivery lifecycle

**PARTIAL.** One fresh COD delivery order 25 was created, accepted, prepared, marked ready, accepted by rider Isaac, picked up, and delivered. The exact COD amount 164.00 was collected and the payment changed to paid.

Notification results:

| Transition | Cass customer | Vonny owner | Isaac rider | Cassy admin |
|---|---|---|---|---|
| Checkout | No checkout notification observed | `New order SALO-ORD-20261207-1710` — `Cassidy placed a delivery order ... at Daily Grind Café.` | Nothing | Nothing |
| Accept | `Order ... accepted` — `Daily Grind Café accepted your order.` | No new acceptance notification | Nothing | Nothing |
| Prepare | `Order ... is being prepared` — `Daily Grind Café is now preparing your order.` | No preparing notification | Nothing | Nothing |
| Ready | `Order ... is ready for dispatch` — `Your order from ... is ready and waiting for a rider.` | No ready notification | Nothing | Nothing |
| Rider accept | Customer: `Rider assigned ...` — Isaac accepted the delivery. Owner: `Rider assigned ...` — Isaac accepted delivery for the order. | See above | Nothing | Nothing |
| Pickup | Customer: `Order ... is out for delivery` — Isaac picked up the order and is on the way. | No pickup notification | Nothing | Nothing |
| Arrived at drop-off | Customer: `Your rider has arrived for ...` — Isaac has arrived at the drop-off location. | No arrival notification | Nothing | Nothing |
| Delivered | Customer: `Order ... delivered` — `Your order from Daily Grind Café has been delivered by Isaac.` | No delivered notification observed | Nothing | Nothing |

Unread-count evidence:

- Cass customer unread count increased and included 38 unread notifications after later test cleanup/notifications.
- Vonny restaurant unread count included 30 or 35 unread notifications at snapshots, with no rider pickup/delivered notifications found for order 25.
- Isaac rider unread count was 0 after pickup and completion.
- Cassy admin unread count was 0 throughout.

The delivered response was HTTP 200 and confirmed `order_status=delivered`, `delivery_status=delivered`, COD `payment_status=paid`, collected COD 164.00, and paid at 2026-12-07T16:14:24+08:00.

**Delivery finding — medium severity:** The first direct mark-delivered call while at `picked_up/out_for_delivery` correctly returned HTTP 409 and required the route drop-off arrival + delivery PIN flow. During that flow, `POST /api/rider/route/stops/2/arrive` unexpectedly returned HTTP 500 once, but the route was updated and the rider-arrived notification was created; refreshing route version from 2 to 3 and retrying PIN verification succeeded. This should be logged as an intermittent/500 drop-off-arrival defect even though the route state advanced.

**Notification finding — medium severity:** Isaac and Cassy receive no lifecycle notifications for this order. Vonny receives checkout and rider-assignment notifications but not accepted/preparing/ready/picked-up/delivered notifications. Cass receives accepted, preparing, ready, rider-assigned, out-for-delivery, rider-arrived, and delivered notifications.

#### 6. Closed The Coastal Pot

**FAIL — availability contract is contradictory.** The exact API fields for restaurant 5 were:

| Field | API value |
|---|---|
| `availability.is_open` | `false` |
| `availability.accepting_orders` | `true` |
| `availability.accepting_reservations` | `true` |
| `availability.not_accepting_orders` | `false` |
| `availability.not_accepting_reservations` | `false` |
| `availability.temporarily_unavailable` | `false` |
| `availability.closure_reason` | `null` |
| `availability.status_label` | `Closed` |
| Monday `operating_hours.is_closed` | `true` |
| Monday hours | 11:00–23:00 |

The customer restaurant menu/page showed `Closed`, despite `accepting_orders=true`, `accepting_reservations=true`, and no closure reason or temporary-unavailable flag. The checkout-side availability logic computes `is_open` from operating hours and also checks `accepting_orders`; the closed Monday-hours field and computed `is_open=false` are consistent for the customer page, but the positive accepting flags contradict the public closed state.

#### A2b cleanup and restoration summary

- Orders 20, 21, 22, 23, and 24 were cancelled through the admin order-cancellation API. Final states: all five `cancelled`.
- Order 25 was delivered and final COD payment status `paid`.
- The Spanish Latte is restored to 115.00 base/published price, `available`, published, clean draft state.
- The delivery fee effective values are restored to base 49.00, base distance 2, per-extra 10.00, max 150.00.
- Ivan's geolocation address 17 user-address link was removed through the UI; no address 17 link remains in `user_addresses`.
- Ivler and Isaac availability was restored offline after rider testing.

## Batch B1: Owner workspace, staff, and branches (2026-12-07)

Testing used fresh browser contexts for customer, owner, and staff roles. No application code was changed. No database rows were directly deleted. Settings changed during the earlier owner tests were restored and verified.

### 0. Rider arrival 500 and MySQL stop

**FAIL - delivery route arrival returns 500 when the realtime broadcaster is unavailable.** A rider arrival at the customer drop-off (`POST /api/rider/route/stops/2/arrive`) returned HTTP 500. The database/route transition had already committed and the route advanced, so the response did not reflect the persisted state.

`backend/storage/logs/laravel.log` recorded `Illuminate\Broadcasting\BroadcastException`: `Pusher error: cURL error 7: Failed to connect to localhost:8080`. The stack traces the after-commit event dispatch to `backend/app/Features/Connect/Services/OrderConnectService.php:103`, called from `backend/app/Features/Riders/Services/RouteExecutionService.php:59`, then `RiderRouteController.php:37`; the Pusher transport failure is raised at Laravel's `PusherBroadcaster.php:180`. The immediate cause is the unavailable Pusher-compatible service at `localhost:8080`, not a failed route-state transaction.

`C:\xampp\mysql\data\mysql_error.log` shows MariaDB starting at `2026-12-07 15:59:54` and performing InnoDB crash recovery from a checkpoint before becoming ready. It contains no preceding fatal error or explicit shutdown cause. The last earlier note is an aborted connection at 10:56:54; that does not establish why MySQL stopped.

### 1. Owner menu and operating settings

**PASS with a create-flow defect.** Vonny (Daily Grind, restaurant 3) created and published category 22 (`B1 QA Category 20261207`) and menu item 106 (`B1 QA Latte 20261207`, PHP 99) with a photo stored through local application storage. Hide and Available actions returned HTTP 200; the customer storefront hid the item while Hidden and displayed it when Available. Publish returned HTTP 200.

The required add-on group did not appear after initial item creation. Editing and saving the item again created group 11 with minimum 1, maximum 2, and option 31 (`Extra shot`, PHP 15). This is an observed menu-create flow gap; the group could be added on edit.

Deleting Spanish Latte (item 41, with existing order references) returned HTTP 409: `This menu item cannot be deleted because it is referenced by existing orders. Set its availability to Hidden instead.` The item remained present.

Operating-hours and accepting-order settings were changed through the UI and restored. Original hours were 00:00-23:59 each day and accepting orders was true. Monday was temporarily changed to 00:15 and accepting orders toggled off/on; both endpoints returned HTTP 200. Read-only verification confirmed the original values were restored. Saving hours replaces the weekly rows, so row IDs changed although schedule values did not.

### 2. Owner modules

Live page/API checks for Vonny's workspace:

| Module | Result | HTTP/data observation |
|---|---|---|
| Overview | PASS | Restaurant profile, orders, unread-count, delivery-fee, and auth requests returned HTTP 200. No console errors. |
| Inventory | PARTIAL | Menu items, categories, inventory config, and setup-status API requests returned HTTP 200 with backend-backed data. Full stock movement/low-stock workflows were not exercised. |
| Tables | FAIL | Tables list returned HTTP 200 (zero tables). `GET /api/restaurant/table-combinations?restaurant_id=3` returned HTTP 500. The earlier Laravel exception was SQLSTATE 42S02: `salo_db.table_combinations` does not exist; failing query is in `OwnerTableService.php:620`. No migration was run. The repeated 500s were the only browser console errors in this module pass. |
| Promotions | PARTIAL | Promotions API returned HTTP 200 and an empty backend-backed list. Create/edit/activation and performance were not exercised. |
| Reports | PASS for page/data loading | Reviews and sales report APIs returned HTTP 200. The real report snapshot showed PHP 607 net revenue and 4 completed of 23 orders. |
| Activity Logs | NOT IMPLEMENTED | Page renders an unavailable-yet placeholder; only restaurant setup-status was requested, with no activity-log API call. This falls short of `documentation/requirements/RESTAURANT_SIDE.md` sections 14.3-14.5 (actor/role, affected record, timestamp, before/after details, filters, and record details). |
| Settings | PASS for page/data loading | Restaurant settings, account settings, change requests, applications, and setup-status requests returned HTTP 200. |
| Notifications | PASS for page/data loading | Restaurant notification list and unread-count requests returned HTTP 200. |

No console errors were observed on Overview, Inventory, Promotions, Reports, Activity, Settings, or Notifications. Tables showed two console errors corresponding to its two HTTP 500 responses. Module CRUD and responsive behavior were not comprehensively tested.

### 3. Staff invitations, permissions, and order handling

- Unknown email `b1-no-account-20261207@example.invalid`: owner invitation UI returned HTTP 200 with the generic eligible-account message; no unknown-user staff entry was created.
- Ivy invitation: HTTP 200. A duplicate active/pending invite returned HTTP 422 with `This user already has an active or pending staff record for this branch.` Ivy accepted invitation ID 1 through `/customer/invitations`; the accept request returned HTTP 200.
- Position access was checked through direct workspace routes in fresh Ivy contexts. Manager could open menu, orders, reservations, tables, and inventory, but not reports or team; the dashboard was denied. Order Handler and Order Staff opened orders but not menu/reports/team. Reservation Handler and Reservation Staff opened reservations/tables but not orders/menu. Inventory Manager opened inventory/menu but not orders/reports. Menu Manager opened menu but not orders/reports/team. Team management remained owner-only for these positions.
- A new controlled customer pickup order was placed through the UI: Cass ordered one Spanish Latte from Daily Grind, pickup, COD. `POST /api/customer/checkout` returned HTTP 201, checkout 24, order 27 (`SALO-ORD-20261207-4112`), payment 27, order item 27; total PHP 115, COD pending. Ivy as Order Handler accepted it through the staff UI; `POST /api/restaurant/orders/27/accept?restaurant_id=3` returned HTTP 200 and `Order accepted.` Staff then marked it Preparing and Ready, each HTTP 200. It remains Ready for pickup with COD pending; it was not falsely marked picked up/paid.
- Cross-restaurant API probe as active Ivy: `GET /api/restaurant/orders?page=1&per_page=15&restaurant_id=1` returned HTTP 403 with `Forbidden: you are not authorized to manage orders for this restaurant.` Direct UI URL `/owner/orders?restaurant_id=1` remained scoped to Daily Grind and continued showing its own orders; it did not display another restaurant's orders.
- Last-manager removal: Ivy's only active staff assignment was changed to Manager, then Vonny removed her through the UI. `DELETE /api/restaurant/staff/1` returned HTTP 200 with status `inactive`; the UI said historical records would be preserved. In Ivy's already-authenticated browser session, the same restaurant-order API that had returned 200 before removal then returned HTTP 403: `Forbidden: insufficient role permissions.` Thus removal of the last Manager was allowed and access was revoked without requiring logout.
- Vonny sent a second invitation to Ivy; UI/API returned HTTP 200 and it appeared in Ivy's inbox as pending, Order Handler, with a 7-day expiry. Ivy declined it through the inbox; `POST /api/account/staff-invitations/1/decline` returned HTTP 200, `Staff invitation declined.` An unknown invitation ID (`POST /api/account/staff-invitations/999999/accept`, with the browser CSRF token) returned HTTP 404, `Staff invitation not found.` The expired-invitation case was not tested because the invitation had not expired.
- The final staff invitation record is declined; the original active assignment was removed. No new user account was created.

### 4. Branch UI

The branch switcher opened and listed only `Daily Grind Café` / Main as the current branch; with one branch, switching between branches and customer visibility of an additional branch could not be verified.

The Add Branch form was filled through the UI with a temporary Zamboanga del Sur / Zamboanga City / Pasonanca address and a temporary branch name, but was not submitted. Client validation required a Mayor's/Business Permit or a truthful local exemption; no legitimate permit or exemption evidence was available, so no branch was created and no branch API POST occurred. The form also required naming the currently unlabeled main branch before adding another branch. UI copy calls the map pin optional, while `backend/app/Features/Restaurants/Requests/StoreBranchRequest.php:33` requires latitude (and the next rule requires longitude). Since the permit validation stopped submission, the server-side coordinate rule was not exercised through the UI.

### Test data and final state

- Retained: category 22, menu item 106 and its locally stored photo, add-on group 11 / option 31.
- Retained: order 27 / checkout 24 / payment 27 / order item 27. Order 27 is Ready for pickup, COD pending; it was not completed because no actual pickup or cash collection took place.
- Staff row/invitation ID 1 was removed while active, reinvited, and finally declined. No new account was created.
- No branch was created. The unknown `.invalid` email did not create a staff record.
- Existing orders 1-3 and user `qa_audit_20261203` were not touched. Older pending orders 18 and 19 were visible in the owner list and were not changed during this batch.
- No database rows were directly deleted. No code, migration, or schema changes were made.

## Continuation: approved owner-workspace fixes and order 27 cleanup (2026-12-07)

### Changes and verification

- Added guarded post-commit realtime dispatch for order status and Connect-call events. A `BroadcastException` is logged with the order and event details rather than turning an already-committed action into an HTTP 500; unrelated exceptions still surface.
- Replaced the Owner Activity Logs placeholder with a restaurant-scoped, paginated API/UI. Vonny opened `/owner/activity`; `GET /api/restaurant/activity-logs?restaurant_id=3` returned HTTP 200 with 108 records, 20 on page 1. The page showed actor/current restaurant position, module/action, timestamp and reason; expanding a record showed before/after JSON. No data was changed by this check.
- Added server-side activity-log authorization and cross-restaurant scoping. The feature test verifies that another restaurant's history returns HTTP 403.
- Branch creation now requires latitude and longitude in client validation, matching existing backend validation; the form identifies the map pin as required.
- Fixed the admin force-cancel dialog callback to read its `{reason}` argument.

### Order 27 resolution

- Admin Cassidy used the normal order-detail UI to cancel order 27. `POST /api/admin/orders/27/cancel` returned HTTP 200 with `Order cancelled by administrator.` The order is now `cancelled`; its COD payment remains `pending` because no cash was collected, and no refund was created. The audit reason records that this cleanup did not confirm COD receipt.
- No new accounts, orders, or other test records were created in this continuation. Orders 18 and 19 were already cancelled in the earlier continuation; no rows were deleted directly.

### Test results and remaining environment issue

- `php artisan test`: PASS, 534 tests / 7,038 assertions.
- `npm test`: PASS, 275 tests, 0 failures.
- `npm run lint`: PASS.
- `npm run build`: PASS.
- Focused PHP tests: PASS, 9 tests / 118 assertions. Focused frontend tests: PASS, 10 tests.
- No migrations were run. The verified test database `salo_test` has the table-combinations migration applied; the configured application database `salo_db` still has it pending and lacks `table_combinations`. The owner tables endpoint therefore remains blocked on that approved migration; this code change does not mask or alter the schema issue.
- No commit or push was made.

## Approved table-combinations migration (2026-12-07)

- Confirmed the active Laravel connection was local MariaDB `salo_db` at `127.0.0.1:3306`. Several unrelated migrations are still pending; did not run the general `php artisan migrate` command.
- Created and verified a full pre-migration backup: `C:\xampp\salo-audit-backups\salo_db_before_table_combinations_2026-12-07_190226.sql` (298,565 bytes; SHA-256 `640755EB1FC1AD6062914D3AA94D79F284BB224B4A2C7B278E1C5C1CE115BA02`).
- Applied only `2026_11_30_000012_add_table_combinations_and_reservation_tables` with `php artisan migrate --database=mysql --path=database/migrations/2026_11_30_000012_add_table_combinations_and_reservation_tables.php --force`. It completed successfully. `migrate:status` reports it as Ran (batch 4); the other pending migrations remain pending.
- Schema verification: `table_combinations`, `table_combination_items`, and `reservation_tables` exist with their expected unique indexes and foreign keys; `reservations.table_combination_id` is nullable and has the expected `ON DELETE SET NULL` relationship. Row counts after migration: reservations 0, each new table 0. The migration has no data backfill/deletion.
- Owner UI smoke test as Vonny: reservation list `GET /api/restaurant/reservations` returned HTTP 200 with zero items; reservation calendar returned HTTP 200; tables list returned HTTP 200; `GET /api/restaurant/table-combinations?restaurant_id=3` returned HTTP 200, `success: true`, and an empty combinations list. The tables page now loads its empty state instead of the prior 500.
- Added the schema, data-impact, and rollback notes to `docs/OWNER_WORKSPACE.md`. No test data was created, no other pending migration was applied, and no commit or push was made.

## Owner table-combination and reservation-settings follow-up (2026-12-07)

- As Vonny (Daily Grind, restaurant 3), created table `QA-20261207-1909-A` (ID 10) and `QA-20261207-1909-B` (ID 11), each capacity 2 and minimum party size 1. Each owner-UI create request returned HTTP 201.
- Created active combination `QA Combo 20261207 1909` (ID 1) linking tables 10 and 11. The owner-UI request returned HTTP 201; a follow-up GET returned HTTP 200 and showed the persisted combination with combined capacity 4.
- The owner reservations list and calendar returned HTTP 200 with no reservations. No reservation or `reservation_tables` record was created.
- Before testing reservation settings, the existing database values for Daily Grind were `accepts_reservations=0`, `accepting_reservations=0`, and `offers_dine_in=1`. Restaurant operating hours were 00:00–23:59 every day.
- Attempted to enable reservations in the owner settings UI. `PATCH /api/restaurant/settings` returned HTTP 500. Laravel reported `SQLSTATE[42S22]` (unknown column `reservation_duration_tiers`) in `OwnerProfileService.php:912`. The pending migration `2026_11_30_000011_add_duration_tiers_and_turnover_to_reservations.php` adds that column, as well as reservation duration/turnover fields. It was not applied; only migration `000012` had been approved.
- Rechecked the database after the failed save: both reservation flags remained 0. The unsaved UI toggles were discarded; no settings change was persisted.
- The customer-facing `/customer/restaurants/3` page displayed “Reservations unavailable” and “This restaurant is not accepting reservation requests right now.” The active account shown in the page was Vonny. No reservation was submitted.
- Test rows intentionally remain: restaurant tables 10 and 11, combination 1, and its two combination-item links. No rows were deleted or directly modified.
- Reservation booking and table assignment remain untested because the owner settings save fails against the current schema. Applying migration `000011` requires separate approval; do not run the general migration command or bypass the owner UI by directly changing database flags.

## Approved reservation-duration migration and availability retest (2026-12-07)

- After separate approval, re-verified the active Laravel connection as local MariaDB `salo_db` at `127.0.0.1:3306`; before applying, migration `2026_11_30_000011_add_duration_tiers_and_turnover_to_reservations` was Pending and its two target columns were absent.
- Created and verified a fresh backup before migration: `C:\xampp\salo-audit-backups\salo_db_before_reservation_duration_2026-12-07_191855.sql` (305,340 bytes; SHA-256 `64311090E1EF14B122B403E3EB2390059643CCB71B8B5A7F3ED8C58D114990E8`).
- Applied only migration `000011` using `php artisan migrate --database=mysql --path=database/migrations/2026_11_30_000011_add_duration_tiers_and_turnover_to_reservations.php --force`. It completed successfully and is recorded as Ran, batch 5. Verified the four added columns in `salo_db`; all other pending migrations were left untouched.
- As owner Vonny, temporarily enabled both reservation toggles through Settings. `PATCH /api/restaurant/settings` returned HTTP 200 (`Restaurant settings updated.`). The customer-facing reservation-info API then returned HTTP 200 with `bookable=true` and `can_reserve=true`.
- Customer reservation modal opened, but availability could not load: `GET /api/restaurants/3/reservation-availability/month?month=2026-12&party_size=2` and `GET /api/restaurants/3/reservation-availability?date=2026-12-08&party_size=2` each returned HTTP 500 with `An unexpected server error occurred.` The Laravel log at 2026-12-07 19:22:27 reports SQLSTATE[42S22], unknown column `hold_expires_at`; the query is in `ReservationAvailabilityService.php:1506`, called by `getAvailabilityForDate` at line 562 and `ReservationAvailabilityController.php:48`. Pending migration `2026_11_30_000010_add_unified_checkout_to_reservations.php` adds `reservations.hold_expires_at` (as well as checkout, pricing, and payment-allocation enum changes). It was not applied and needs separate approval.
- No reservation was submitted. The owner reservation screen showed 0 reservations and 0 expected covers. The reservation-flow test and assignment to a table combination remain blocked by the missing column.
- Restored both reservation flags to their original values (`accepts_reservations=0`, `accepting_reservations=0`) through the owner Settings UI. The UI had normalized the originally `NULL` duration tiers into default JSON tiers, so restored `reservation_duration_tiers=NULL` through the normal settings API; the response was HTTP 200. Database verification confirmed the original flags and null tiers, duration 90, turnover buffer 15, and other captured settings unchanged; reservation count remains 0.
- Retained audit trail entries produced by the owner settings UI/API updates. Existing test data remains: restaurant tables 10 and 11, combination 1, and its two links; no rows were deleted.

## Approved unified reservation checkout migration and combination assignment (2026-12-07)

- After separate approval, re-verified the active connection as `salo_db` at `127.0.0.1:3306`; migration `2026_11_30_000010_add_unified_checkout_to_reservations` was Pending, its columns were absent, and the `checkouts` table existed.
- Fresh backup before applying: `C:\xampp\salo-audit-backups\salo_db_before_unified_reservations_2026-12-07_192704.sql` (313,719 bytes; SHA-256 `237DF1DB72BDC42C4203ECBA9A66C8E3C87CE9859B165D0F3ECD6E7884A2407E`).
- Applied only migration `000010` with `php artisan migrate --database=mysql --path=database/migrations/2026_11_30_000010_add_unified_checkout_to_reservations.php --force`. It completed successfully and is recorded as Ran, batch 6. Verified the checkout/pricing/hold columns and enum update; reservation count remained 0 and all 27 existing payment-allocation rows remained `order_payment`. Migrations `000011` and `000012` are also Ran (batches 5 and 4); no other pending migration was applied.
- Customer booking test: As owner Vonny, attempting to reserve at their own restaurant returned HTTP 422 `SELF_BOOKING`, “You cannot place a reservation at Daily Grind Café because you own or work at it.” Signed in as customer Cass instead.
- Customer reservation info, month availability, day availability, and slot-table endpoints returned HTTP 200 after `000010`. The reservation modal offered December 8, 2026 at 12:00 PM for 3 guests. The slot-table overview nevertheless returned `bookable:false`, `reason_code:NO_FIT`, and no tables; day availability showed 45 available slots, each with `available:true` but `available_table_count:0`. The customer UI labeled them “Open for booking 0 tables.”
- Submitted through the customer UI: `POST /api/customer/reservations` returned HTTP 201, “Reservation request submitted.” Reference `SALO-RES-20261207-RYTY`, reservation ID 1, customer Cass (ID 8), Daily Grind (restaurant 3), 2026-12-08 12:00–13:30, 3 guests, pending, zero charges, no pre-order. Response assigned table-combination ID 1 with primary table 10 and member tables 10 and 11.
- Customer calendar showed one upcoming/pending booking and the assigned combination. Owner calendar showed one pending reservation and three expected covers; the reservation card showed `QA-20261207-1909-A + QA-20261207-1909-B`. Owner Change Table offered `QA Combo 20261207 1909 (4 seats)`; saving that same combination returned HTTP 200 from `PATCH /api/restaurant/reservations/1/table`. Database verification confirmed `table_combination_id=1` and `reservation_tables` IDs 10 and 11.
- Confirmed mismatch: the slot-table overview reports `NO_FIT` for 3 guests while the month/day availability APIs and reservation submission treat the combination as available. The reservation succeeded, so assignment is implemented, but customer availability display/slot-table endpoint is inconsistent. No code was changed.
- Restored both reservation flags to their original values (`accepts_reservations=0`, `accepting_reservations=0`) through the owner Settings UI, then restored `reservation_duration_tiers=NULL` through the settings API (HTTP 200). Final DB check confirmed flags and tiers restored; turnover buffer remains the migration default 15. The test reservation remains pending and assigned to the combination; no database rows were deleted.
- Test data now retained: tables 10 and 11, combination 1 and its two item links, and reservation 1 (`SALO-RES-20261207-RYTY`) with two `reservation_tables` links. Owner settings audit entries are retained.

## Owner-workspace test continuation (2026-12-08)

- Reopened Daily Grind's Inventory page. Existing menu items were shown as `Not tracked`; `Record usage` was disabled for them. The Add inventory item form collected a name, category, unit, starting quantity, and stock thresholds.
- Submitted a uniquely named QA inventory item through that form. The UI showed an `Inventory Warning` with `ownerService.createInventoryItem is not a function`; the item was not created. The failure occurs in `src/features/restaurant/pages/OwnerInventoryPage.jsx:158`, which calls a method absent from `src/services/ownerService.js` (the service's `getInventoryItems()` and `getInventoryMovements()` methods return empty arrays at lines 1075 and 1079). The exception occurs before an API request, so no inventory row was submitted. Cancelled the unsaved form. No code or database changes were made.
- Opened Promotions. The real-backed page showed the empty state, `No promotions yet`. Submitting the blank Create Promo form was stopped at the required Promo Code field; no promo was created and no data was changed. Closed the unsaved form.
- Staff invitations/permissions and branch-form checks were not repeated: their results are already recorded above. The expired-invitation scenario remains untested because the pending invitation expires after seven days; branch creation remains blocked pending genuine permit or exemption evidence. Inventory CRUD and promotion CRUD are still not comprehensively tested.
- No new accounts, orders, promotions, inventory rows, or other test records were created. No database rows were deleted and no code was changed.

## Log timestamp correction (2026-12-07)

- The preceding owner-workspace continuation heading was dated 2026-12-08 in error. The browser checks were performed on 2026-12-07; the earlier entry's results remain unchanged.

## Inventory UI blocker fix (2026-12-07)

- Removed the unsupported raw-ingredient create/edit form and menu-stock movement-history controls from the owner Inventory page. Those controls depended on service methods or data persistence that do not exist. The page now describes its supported scope and retains backend-backed menu-item stock updates, availability controls, filtering, and deduction settings.
- The attempted QA item from the earlier test was never submitted; no inventory rows or other database data were changed. No migration or backend/API change was needed.
- Verification: `npm test -- src/test/ownerInventoryAndDashboard.test.js` passed (3 tests); targeted ESLint passed; `npm run build` passed. Browser verification of `/owner/inventory` showed the scope description, no Add inventory item or Movement history controls, 21 existing Receive controls, and no inventory warning dialog.
- Raw ingredient/supply tracking and persistent movement history remain unsupported; they are not represented as working features.

## Batch B2 continuation — reservation cleanup and final retests (2026-12-08)

No application code, migrations, or database rows were directly deleted. Reversible test actions below used the owner UI, customer UI, or authenticated settings API. The remaining 24 migrations were not applied.

### Migration state

- `php artisan migrate:status` on `salo_db` lists 24 pending migrations.
- The previously applied reservation migrations `2026_11_30_000010`, `000011`, and `000012` remain Ran.
- Both R3 dispatcher migrations are Pending:
  - `2026_12_07_000001_add_r3_batch1_schema_foundation.php`
  - `2026_12_07_000002_set_r3_dispatch_state_default_to_building.php`
- They are not committed on `main`; they are present in the uncommitted R3/Rider work. The first adds `delivery_batches.dispatch_state` and `dispatch_round`. The second sets dispatch-state defaults. The running application logged `Unknown column 'dispatch_state'` in `RiderDeliveryService.php` during order 28 acceptance, and offline transition also failed for the same missing schema.

### Reservation 9 no-show

- PASS: reservation 9, `SALO-RES-20261208-9BFV`, at 22:15 for 3 guests, was marked No-Show by owner Vonny after the 15-minute grace period.
- The owner UI initially kept the card stale briefly but showed success copy `Reservation ... marked as No-Show`.
- Read-only database verification confirmed `reservation_status=no_show`, `no_show_marked_at=2026-12-08 22:30:19`, and `no_show_marked_by=3`.

### Reservation 1 cleanup

- PARTIAL / cleanup limitation: reservation 1, `SALO-RES-20261207-RYTY`, is expired and the normal owner cancellation endpoint correctly rejected it with HTTP 409 `This reservation request has expired and can no longer be approved or changed.` No direct SQL deletion or state edit was performed.
- Database verification confirmed `reservation_status=expired` and `expired_at=2026-12-08 22:30:44`.

### Ivy staff restoration

- PASS: Ivy's original state was restored to the declined, inactive staff lifecycle:
  - Owner changed Ivy from Reservation Handler to Order Handler.
  - Owner removed the active staff row; UI returned `Removed Ivy from Daily Grind Café — Main`; database verification showed `staff_status=inactive`.
  - Owner reinvited Ivy as Order Handler with original note `B1 second invitation decline test`.
  - Ivy logged in, opened `/customer/invitations`, and declined the invitation.
- Database verification confirmed staff row ID 1 remains, now `staff_status=declined`, position `Order Handler`, note `B1 second invitation decline test`, and responded_at `2026-12-08 22:32:20`.

### Reservation settings restoration

- PASS: the owner API restored `reservation_duration_tiers=NULL`.
- Daily Grind now retains original flags `accepts_reservations=0` and `accepting_reservations=0`, and `reservation_min_notice_hours=2`.
- Turnover remains 15 minutes and the other settings checked during B2 remain unchanged.

### Delivery retest result

- FAIL: WebSocket port 8080 is unreachable (`Test-NetConnection`: `TcpTestSucceeded=False`).
- Cass placed COD order 28, reference `SALO-ORD-20261208-5984`, checkout 26, payment 28, item 28, total PHP 164. Order confirmation cleared the browser cart.
- Vonny accepted, prepared, and marked order 28 ready. Rider Isaac went online and saw it.
- Isaac's rider accept request returned HTTP 500. Database verification showed order 28 still `ready`, `ready_at=2026-12-08 22:21:15`, no `deliveries` row, and COD payment 28 remains `pending`.
- Laravel logged missing `dispatch_state` during the delivery-batch insert, so this is a pending-schema blocker rather than a WebSocket blocker.
- Isaac's restore-offline rider UI action also returned HTTP 500 and referenced missing `dispatch_state`.
- No migration or direct database workaround was applied.

### Branch, add-on, activity-log, and admin retests

- PASS: branch `TEST BRANCH` (ID 6) was retained as active, permit pending_review, and unpublished. The branch switcher works between Main and TEST BRANCH.
- PASS: menu item 128 and required add-on group 15/option 39 were created through the owner UI on the first save and persisted. The item remains unpublished on the test branch.
- PASS: owner Activity Logs show real entries and staff authorization is enforced. Ivy received no-access for `/owner/activity`; API fallback for restaurant 3 returned 403. Vonny also received 403 for restaurant 1 logs.
- FAIL/NOT IMPLEMENTED: admin cancellation of COD order 28 remains blocked. The active admin dashboard loaded, but every `/admin/orders` route returned `403 Administrator access required`. API attempts were not accepted as a successful cancellation: the direct `/api/admin/orders/28/cancel` browser fallback returned 404 through the frontend origin, then direct backend fallback returned 419 CSRF mismatch; no cancellation was persisted.
- Order 28 remains `ready`, COD payment remains `pending`, and no delivery row exists.

### Final B2 status

| Item | Status |
|---|---|
| Pending migration inventory | PARTIAL - listed 24 pending; R3 two migration names recorded, no migration applied |
| Reservation availability bug / party combinations | PARTIAL - prior mismatch remains: slot-table NO_FIT for 3 guests while month/day/submission assign combination capacity 4 |
| Reservation 9 no-show | PASS |
| Reservation 1 cleanup | PARTIAL - expired state prevents normal owner cancel; left as expired test record |
| Staff Ivy restore and decline | PASS |
| Delivery arrive/PIN/delivered with WebSocket stopped | FAIL - pending `dispatch_state` migration blocks acceptance and offline transition |
| Activity Logs real entries and authorization | PASS |
| TEST BRANCH create/switch/menu/hours/staff/orders | PASS/PARTIAL - branch, switcher and fields pass; pending menu/permit remain unpublished and branch staff/orders are empty |
| Required add-on first-save | PASS |
| Admin COD cancellation and payment status | FAIL - admin module route 403; order/payment unchanged |

### Remaining test data

- Order 28 / checkout 26 / payment 28 remains ready, COD pending, no delivery row.
- Reservation 1 remains expired.
- Reservation 9 remains no-show.
- Branch 6 remains active/pending review/unpublished.
- Menu item 128, add-on group 15 and option 39 remain retained.
- Tables 10/11, combination 1 and other historical reservations remain retained.
- Staff row 1 remains declined as Order Handler with the B1 restoration note.
- No database row was directly deleted and no code or migration was changed.

## Batch B2 continuation — live retests and suite verification (2026-12-09)

This entry corrects earlier migration and rider-delivery results in the preceding log. Tests and live workflows were performed without changing application code or deleting rows.

### Migration state correction

- Both R3 migrations are now `Ran` on `salo_db`:
  - `2026_12_07_000001_add_r3_batch1_schema_foundation.php`
  - `2026_12_07_000002_set_r3_dispatch_state_default_to_building.php`
- Twenty-four other migrations remain pending and were not applied. The prior entry stating that the two R3 migrations were still pending is superseded by this result.

### Delivery and admin cancellation retests

- PASS: port 8080 was unreachable. Order 28 (`SALO-ORD-20261208-5984`) completed through the rider UI without WebSockets: rider accepted, arrived at restaurant, verified pickup, arrived at customer, verified the delivery PIN, and completed delivery with COD collection.
- Read-only verification: order 28 is delivered; delivery 5 is delivered; PHP 164.00 COD is collected, payment 28 is paid, and COD remittance remains pending.
- PASS: admin Cassy cancelled separate COD order 29 (`SALO-ORD-20261209-1487`) through the admin UI.
- Finding — Medium: cancelled order 29's payment 29 remains `pending` (PHP 164.00). No payment-state update was made.
- Rider availability is cache-backed rather than a column in `riders`. A read-only check of `rider:availability:1` returned no cache value; `RiderService::getAvailabilityState()` treats a missing value as offline. No availability change was made.

### Reservation availability and no-show display

- PASS — API FALLBACK: for restaurant 3, party size 3, and 2026-12-10, month availability marked the date available with 45 slots; day availability reported 45/45 available; the 12:00 slot response reported `bookable=true` and listed available combination 1 (capacity 4, tables 10 and 11).
- The earlier month/day/slot mismatch did not reproduce after the availability fix.
- PASS: restored the temporary reservation settings through the owner UI/API: `accepts_reservations=0`, `accepting_reservations=0`, `reservation_min_notice_hours=2`, and `reservation_duration_tiers=NULL`.
- PASS for persisted display: owner Vonny's reservation calendar for 2026-12-08 showed reservation 9 (`SALO-RES-20261208-9BFV`) as No-Show. The immediate action was not repeated, so this does not independently verify the stale-card behavior at the instant the action response arrives.

### Automated verification

- `php artisan test` (from `backend`, configured for `salo_test`): 593 passed, 5 failed, 598 total.
  - `AdminApplicationReviewTest::test_multi_branch_application_admin_detail_approval_materialization_rejection_and_rollback` — integrity command returned exit 1 where success was expected.
  - `BranchPermitsSchemaTest::test_check_branch_integrity_detects_permit_anomalies` — integrity command returned 1 where 0 was expected.
  - `MultiBranchAuthorizationMatrixTest::test_hierarchy_rules_and_strategy_b_owner_sync_and_integrity_command` — integrity command returned exit 1 where success was expected.
  - `MultiBranchSchemaBackfillTest::test_schema_columns_and_existing_backfill_values` — integrity command returned 1 where 0 was expected.
  - `NotificationsTest::test_delivery_assignment_notifies_customer_and_restaurant_handlers_with_privacy_and_duplicate_guards` — expected 0 but received 2.
- `npm test`: PASS, 295 tests, 0 failures. The output included warnings that test WebSocket port 24678 was already in use.
- `npm run lint`: PASS.
- `npm run build`: PASS.
- `git diff --check`: PASS.

### Retained test data

- Order 28 remains delivered; payment paid and COD remittance pending.
- Order 29 remains admin-cancelled; payment pending.
- Reservation 1 remains expired; reservation 9 remains No-Show.
- Reservation settings were restored as listed above. No rows were deleted.

## Backend-suite failure diagnosis (2026-12-09)

The five failing tests were rerun by filter and reproduced (0 passed, 5 failed). The test database target was verified as `salo_test` from `phpunit.xml`; the integrity command itself reported `[salo_test]`. No application code was changed.

### Four branch-integrity failures: shared test-database anomaly

- Read-only `salo:check-branch-integrity` output: `brand_restaurant_id IS NULL: 1`; every other reported branch and permit anomaly count was 0.
- The single row is active root restaurant 51018, `R4B Kitchen 6b17e10280441`, created 2026-12-08 18:50:42, with `parent_restaurant_id=NULL` and `brand_restaurant_id=NULL`.
- This explains the failures in `AdminApplicationReviewTest`, `BranchPermitsSchemaTest`, `MultiBranchAuthorizationMatrixTest`, and `MultiBranchSchemaBackfillTest`: their expected global integrity check / zero-null assertions are blocked by that pre-existing row, unrelated to the test's own branch data.
- Its name matches the fixture pattern in `RiderPhaseR4BAdminDispatchTest::createRestaurant()`, which inserts a root restaurant without setting `brand_restaurant_id`. The test class has cleanup code, so why this particular fixture remained in `salo_test` is not established; it may be a prior escaped cleanup. No row was changed or removed.

### Notification test failure: pre-existing orphan records

- `NotificationsTest::test_delivery_assignment_notifies_customer_and_restaurant_handlers_with_privacy_and_duplicate_guards` fails at its initial assertion that there are zero `delivery_rider_assigned` notifications, before its successful-accept behavior is exercised.
- The read-only query found exactly two existing rows, one customer and one restaurant notification for the same `ORD-R3B3-...` order (order ID 23412); that order no longer exists in `salo_test`.
- This matches the R3B3 dispatch-offer test fixture. Its `tearDown()` deletes fixture orders but does not delete notifications by those order IDs, so it can leave these orphan rows and contaminate later tests.
- Conclusion: this failure is test-data cleanup/isolation, not evidence that the tested notification flow emitted two notifications incorrectly.

No cleanup or repair was performed. These findings do not establish that the overall branch-integrity command or notification feature has no other defects; the affected tests need isolated/clean fixture data to verify those behaviors.

## Verification after dispatch fixture cleanup (2026-12-09)

- PASS: `php artisan test --filter="RiderPhaseR3Batch3DispatchOfferTest|RiderPhaseR4BAdminDispatchTest"`: 16 passed, 211 assertions. The three concurrency/conflict failures reported in the earlier run did not reproduce.
- PASS: complete `php artisan test`: 598 passed, 7,979 assertions.
- PASS: post-suite read-only `salo:check-branch-integrity` on `salo_test`: zero anomalies.
- PASS: post-suite read-only count of `delivery_rider_assigned` notifications on `salo_test`: 0.
- No manual database cleanup or application-code changes were performed during this verification. The dispatch fixture/teardown edits remain uncommitted.

## Final Batch B2 report (2026-12-09)

This is the authoritative B2 summary and supersedes earlier B2 status statements where migration counts or delivery results conflict. Historical entries above are retained as an append-only log.

### Overall result

**B2 is PARTIAL.** The delivery retest, post-fix availability parity, Activity Logs authorization, required add-on first-save, and PHP/frontend verification passed. The reservation lifecycle and required what-if matrix were not comprehensively tested. Reservation 1 remains expired because the normal owner API refuses further changes. Admin cancellation succeeds, but a cancelled COD order retains a pending payment.

### Item status

| B2 item | Status | Result / limitation |
|---|---|---|
| 0. Pending migration inventory | PARTIAL | Current `salo_db` status has 22 pending migrations, listed below. Both R3 migrations are Ran and tracked on `main`. No pending migration was applied during final reporting. Earlier log counts of 24 pending / R3 pending are superseded. |
| 1. Availability: party of 3 and 4-seat combination | PASS | **API FALLBACK** for restaurant 3, 2026-12-10: month returned 45 available slots, day 45/45, and noon slot listed combination 1 (capacity 4; tables 10 and 11). The earlier `NO_FIT` mismatch did not reproduce after the availability fix. |
| 1. Party of 5; unavailable table; same slot booked twice | NOT TESTED | No live result recorded for these requested cases. |
| 2. Reservation submission and table assignment | PARTIAL | Cass created reservation 1; owner assigned the same combination successfully. Customer and owner views showed it Pending. It was not approved, arrived, seated, or completed; no deposit was charged. |
| 2. Reject; early/late customer cancel; restaurant cancel/refund; edit after approval | NOT TESTED | No result recorded for these workflows; refund behavior remains unknown. |
| 2. No-show after grace period | PASS / UI retest PARTIAL | Reservation 9 was marked No-Show after the grace period and DB state was confirmed. The owner calendar later displayed No-Show. The immediate post-action stale-card behavior was not independently repeated after the UI change. |
| 3. Double booking; past date; over-capacity party; outside hours/closed day; sold-out pre-order; overlapping same-customer reservations | NOT TESTED | No B2 live results recorded for these cases. |
| 3. Restaurant not accepting reservations | PARTIAL | The customer page showed reservations unavailable with the original disabled settings. A reservation submission against that state was not attempted. |
| 4. Ivy as Reservation Handler: action-level permissions | PARTIAL | Role-based page access was checked earlier: Ivy could open Reservations/Tables and was denied unrelated modules. B2 did not exercise each reservation action and its expected 403 cases. Ivy's final staff invitation is declined/inactive. |
| 5a. Fresh rider delivery with WebSocket server unavailable | PASS | Port 8080 was unreachable. Order 28 completed through rider UI: accept, restaurant arrival, pickup PIN, customer arrival, delivery PIN, delivered, and COD collection. |
| 5b. Activity Logs entries and authorization | PASS | Real owner actions appeared. Staff Ivy lacked access; Vonny's cross-restaurant request returned 403. |
| 5c. TEST BRANCH and branch workspace checks | PARTIAL | Branch 6 was created via the local exemption path and retained active, permit `pending_review`, unpublished. Switcher worked. Branch menu item remains unpublished; branch staff/orders were empty, so their populated workflows were not verified. |
| 5d. Required add-on group first save | PASS | Menu item 128 and required add-on group 15/option 39 persisted on first save. |
| 5e. Admin cancellation of COD order | PASS / payment finding | Cassy cancelled separate order 29 through the admin UI. Order status became cancelled, but payment 29 remained pending. |
| 6. Complete/cancel test reservations and orders | PARTIAL | Order 28 is delivered; order 29 is cancelled; reservation 9 is No-Show. Reservation 1 is expired and the normal owner endpoint returned HTTP 409 when asked to change it, so it remains expired. No production rows were deleted. |

### Defects and severity

| Severity | Finding and reproduction | Final status |
|---|---|---|
| Medium | Admin-cancel a COD order through `/admin/orders/{id}`; verify the order is cancelled while its payment remains `pending`. Reproduced on order 29 (PHP 164.00). Customer cancellation and restaurant rejection set COD payment to `cancelled`, so admin behavior is inconsistent. | Open; no payment-policy change made. |
| Resolved / retest partial | Reservation slot overview previously returned `NO_FIT` for party 3 while month/day and booking accepted the 4-seat combination. Rechecked through **API FALLBACK** after the fix; all three views reported availability. | No longer reproduced; required edge cases remain untested. |
| Resolved | Rider accept/offline transitions previously failed with `Unknown column dispatch_state`. The two R3 migrations were applied; a fresh rider delivery then succeeded with WebSocket port 8080 unavailable. | Retest passed. |
| Retest partial | Owner reservation card could remain stale after marking No-Show. The UI now applies action responses immediately; persisted No-Show display is correct, but the action itself was not repeated for a fresh eligible reservation. | Immediate browser behavior not fully reverified. |

### Fix / retest summary

| Change or dependency | Retest |
|---|---|
| R3 schema migrations `2026_12_07_000001` and `000002` | Both Ran on `salo_db`; order 28 delivery completed with port 8080 unavailable. |
| Combination-aware reservation availability | Month/day/slot parity passed for party 3 on the 4-seat combination; full PHP suite passed. |
| Owner reservation action-state update | Existing no-show displays correctly; immediate action retest remains partial. |
| R3B3/R4B test fixture cleanup | Dispatch suites passed 16/16; full PHP suite passed 598/598; post-suite integrity and orphan-notification checks were clean. |
| Admin COD payment transition | Not fixed; order cancellation passed but payment remains pending. |

### Current pending migrations on `salo_db`

The target was verified as local MySQL `salo_db` at `127.0.0.1:3306` before `migrate:status`. The 22 pending migration files are tracked on `main`; the impact descriptions below are based on their migration contents and names, not separate live tests of every feature. All 22 remain unapplied.

| Pending migration | Schema introduced/changed | Expected impact if absent |
|---|---|---|
| `2026_11_21_000001_extend_reviews_table_for_moderation_and_ratings.php` | Review moderation/rating fields and constraints. | Moderation/rating queries or writes may fail or lack the intended state. |
| `2026_11_21_000002_create_rider_reviews_table.php` | `rider_reviews` and review-related unique constraints. | Rider reviews cannot be persisted/read using the intended schema. |
| `2026_11_21_000003_create_featured_restaurant_weeks_table.php` | `featured_restaurant_weeks`. | Featured-week scheduling/storage is unavailable. |
| `2026_11_21_000004_create_platform_settings_table.php` | `platform_settings`. | Platform settings persistence/configuration can fail where this table is required. |
| `2026_11_21_000005_drop_recipient_columns_from_user_addresses_table.php` | Removes obsolete recipient columns from `user_addresses`. | Legacy columns remain; this is schema cleanup, and a functional break was not established. |
| `2026_11_22_000001_add_menu_publishing_columns.php` | Restaurant/category/item publish and draft metadata. | Menu draft/publish workflows and queries depending on these fields can fail. |
| `2026_11_22_000002_add_multi_branch_support.php` | Restaurant brand/parent fields and `restaurant_application_branches`. | Branch creation, application branch materialization, and hierarchy queries can fail. |
| `2026_11_23_000001_extend_reservations_and_tables.php` | Table dining/capacity metadata; reservation references, status/deposit lifecycle fields; restaurant reservation settings; status history. | Reservation/table lifecycle code relying on those fields or history can fail. |
| `2026_11_24_000001_add_reservation_automation_columns.php` | Reservation automation timestamps/settings. | Automated reservation transitions that use the added fields can fail or be unavailable. |
| `2026_11_24_000001_create_branch_permits_table.php` | `branch_permits`. | Branch permit submission/review and integrity checks cannot use the intended table. |
| `2026_11_25_000001_add_inventory_stock_to_menu_items.php` | Menu stock fields and order stock snapshots. | Stock deduction/availability workflows may fail or lack persistence. |
| `2026_11_26_000001_prepare_payments_table_for_providers.php` | Payment-provider preparation fields. | Provider-specific payment processing/status storage may fail. |
| `2026_11_27_000001_create_customer_favorites_table.php` | `customer_favorites`. | Favorite restaurant/item persistence is unavailable. |
| `2026_11_28_000001_create_rider_schedule_tables.php` | Rider schedule fields and schedule-change requests. | Rider schedule eligibility and schedule-change requests may fail. |
| `2026_11_29_000001_create_rider_delivery_declines_table.php` | `rider_delivery_declines`. | Rider decline tracking/dispatch exclusion cannot persist. |
| `2026_11_30_000001_add_salo_connect_columns_to_orders_and_users_table.php` | SALO Connect fields and order-status enum extension. | Connect workflows and code paths using the added fields/statuses may fail. |
| `2026_11_30_000002_create_call_logs_table.php` | `call_logs`. | Call-log storage and retrieval are unavailable. |
| `2026_11_30_000003_create_customer_incidents_table.php` | `customer_incidents`. | Customer incident reporting/storage is unavailable. |
| `2026_11_30_000004_create_jobs_table.php` | `jobs`. | Database-backed queue jobs cannot be persisted. |
| `2026_11_30_000005_make_customer_was_offline_nullable_in_call_logs.php` | Makes `call_logs.customer_was_offline` nullable. | Calls that legitimately lack this value may fail to save against the stricter column. |
| `2026_11_30_000006_create_conversations_and_messages_table.php` | `conversations` and `messages`. | Connect conversation/message storage is unavailable. |
| `2026_11_30_000007_create_waiting_requests_table.php` | `waiting_requests`. | Waiting-request workflow storage is unavailable. |

The R3 migrations are not pending: `2026_12_07_000001_add_r3_batch1_schema_foundation.php` adds dispatch state/round fields and `batch_offer_attempts`; `2026_12_07_000002_set_r3_dispatch_state_default_to_building.php` changes dispatch-state defaults. Both are Ran and tracked on `main`. The first was the missing schema behind the earlier rider acceptance 500.

### Final test data and repository state

- Order 28: delivered; payment paid; COD collected PHP 164.00; rider remittance remains pending.
- Order 29: admin-cancelled; payment remains pending (finding above).
- Reservation 1: expired; reservation 9: No-Show.
- Retained QA records: branch 6 (unpublished/pending permit), menu item 128/add-on 15/option 39, tables 10/11 and combination 1, plus prior audit records.
- `salo_test` fixture leaks were cleaned during test-failure diagnosis; no production `salo_db` rows were deleted for cleanup.
- Final verification: PHP 598 tests / 7,979 assertions; frontend 295 tests / 0 failures; lint/build passed; post-suite test DB integrity check reported zero anomalies and zero `delivery_rider_assigned` notifications.
- Current branch is `main`; fixture cleanup is committed as `0a38078`. No uncommitted changes were present at report time.
- Report-update clarification: that clean-worktree check was made before appending this final report. This append to `docs/test-run/progress.md` is the only new uncommitted change from this reporting step.

## B2b test baseline and restoration originals (2026-12-10)

Captured before any B2b application mutation. No migration or reservation workflow action has been run.

- Worktree was clean on `main` at the start of this continuation.
- Verified Laravel's `mysql` connection points to local MariaDB `salo_db` on port 3306. `migrate:status` reports 22 pending migrations; no migration was applied.
- Daily Grind (restaurant 3) original settings: `restaurant_status=active`, `is_published=1`, `offers_dine_in=1`, `accepts_reservations=0`, `accepting_reservations=0`, `reservation_min_notice_hours=2`, `reservation_max_party_size=6`, `reservation_duration_minutes=90`, `reservation_max_advance_days=14`, `reservation_cancellation_cutoff_minutes=120`, `reservation_auto_confirm=0`, `reservation_pending_expiry_minutes=120`, `reservation_deposit_required=0`, `reservation_deposit_amount=0.00`, and `reservation_service_fee=0.00`.
- Original operating hours: all seven `operating_hours` rows (IDs 57–63) are open daily from 00:00 to 23:59, `closes_next_day=0`; no closure rows exist for restaurant 3.
- Original test tables: IDs 10 and 11 are active, capacity 2 each, minimum party size 1. Active table combination 1 (`QA Combo 20261207 1909`) links tables 10 and 11. No non-terminal reservation currently exists at restaurant 3.
- Existing reservation rows were retained: 1 expired, 2/10 cancelled, 4 completed, and 9 no-show. These predate B2b.
- Ivy (user 11) original restaurant-staff row: staff ID 1, position `Order Handler`, status `declined`, invitation note `B1 second invitation decline test`, responded 2026-12-08 22:32:20. Any temporary permission test must restore this state without deleting rows.
- Seeded accounts Cass (8), Ivan (9), Vonny (3), Ivy (11), and admin Cassy (13) are active. Reservation deposits are disabled at Daily Grind; no deposit will be marked paid without an actual settlement.

## B2b execution notes (append-only)

- Used fresh Playwright Edge contexts for each tested role. All requests below marked API FALLBACK used those contexts' authenticated request clients; no shared browser context was used.
- Reservation 11 (`SALO-RES-20261210-PM5S`) was approved by Vonny and then cancelled early by Cass through the customer cancellation endpoint. Status history: `pending → confirmed → cancelled`; `cancelled_by=customer`; deposit remained `none` and no refund/payment was created. Cass received `reservation_confirmed`; Vonny received `reservation_requested` and `reservation_cancelled_by_customer`. API FALLBACK.
- Editing the approved reservation time was attempted with `PATCH /api/restaurant/reservations/11`; response was HTTP 405, `The PATCH method is not supported ... Supported methods: GET, HEAD.` No time change occurred. API FALLBACK.
- Reservation 12 (`SALO-RES-20261210-750I`) was created by Cass for Dec 11 at 00:00 with two guests; Vonny approved it and reassigned it from table 10 to table 11. Deposit/booking/service fees were all PHP 0.00; deposit status `none`, no checkout/payment, allowed payment channels empty. Checkout summary returned HTTP 200. Cass's cancellation attempt after approval returned HTTP 409 `CANCELLATION_CUTOFF_PASSED` with the configured 120-minute cutoff message.
- Admin Cassy could retrieve reservation 12 from `/api/admin/reservations/12` (HTTP 200). Owner actions marked it arrived and seated at 23:29 Manila time, within the configured 60-minute early window. Current recorded state is `seated`; reservation is scheduled for 00:00 and must be completed at/after its start. Status history records `pending → confirmed → confirmed` (table reassignment) `→ arrived → seated`. API FALLBACK.
- `reservation_min_notice_hours` was temporarily changed from its recorded original 2 hours to 0 to create reservation 12, then restored to 2 through the owner settings endpoint (HTTP 200). This is a reversible test-only settings change. Other baseline settings and Ivy's staff state remain to be restored/verified at final cleanup.
- Closed-day test: temporarily set Saturday (`day_of_week=6`) closed. Availability returned HTTP 200 with `is_closed=true`, `reason_code=CLOSED`, “The restaurant is closed on the selected date.” A booking attempt returned HTTP 422 `CLOSED`, “The selected time is outside the restaurant's operating hours.” Outside-hours test: temporarily set Saturday to 09:00–17:00; a booking attempt at 18:00 returned the same HTTP 422/code/message. The hours were restored to the original 00:00–23:59, open, for all seven days.
- **Unexpected data-side effect (no further operating-hours changes):** `OwnerProfileService::updateOperatingHours` deletes all existing `operating_hours` rows for the restaurant and reinserts them. The test API calls therefore replaced IDs 57–63 with IDs 85–91 while restoring the exact original day/time/closed values. No operating-hours values or unrelated records were lost, but row identities changed. I will not attempt a direct database repair or call this endpoint again without approval.
- Reservation 13 (`SALO-RES-20261210-TSUM`) was rejected by Vonny with the required reason; after a first request returned 401, a fresh verified Vonny session retried successfully (HTTP 200, status `rejected`, reason persisted). Reservation 14 (`SALO-RES-20261210-N0TM`) was cancelled by the restaurant (HTTP 200, `cancelled_by=restaurant`); deposit remained `none`, no payment/refund existed, so an actual refund could not be verified. Cass received the rejection/cancellation result where applicable; Vonny's owner notifications included the new requests.
- Party 5 and party 7 submissions both returned HTTP 422 `PARTY_TOO_LARGE`, “This restaurant can accommodate up to 4 guests per reservation.” Party-5 day availability returned HTTP 200 with `bookable=false`, `available_slots=0`, `reason_code=PARTY_TOO_LARGE`. A past-date submission returned HTTP 422 `PAST_TIME`, “The selected reservation time has already passed.”
- Table-unavailable test: temporarily archived table 10 through the owner API, then party 3 availability for Dec 13 at noon returned unavailable/0 slots/`PARTY_TOO_LARGE`; submission returned HTTP 422 `PARTY_TOO_LARGE`, maximum 2 guests. Table 10 was reactivated; tables 10/11 and combination 1 were verified active afterward. API FALLBACK.
- Same-table/same-time race: fresh Cass and Ivan contexts simultaneously requested table 10 at Dec 13 14:00. Cass received HTTP 201; Ivan received HTTP 409 `SLOT_TAKEN`, “The selected table has just been reserved for this time slot. Please choose another table or time.” The accepted test reservation was cancelled normally. The initial attempt had an unauthenticated Ivan context and was discarded; the verified-session retest is the result. A same-customer overlap at Dec 12 16:00 / 16:30 returned HTTP 409 `OVERLAPPING_BOOKING`; the first reservation was cancelled normally.
- Pre-order sold-out test: Spanish Latte item 41 was originally `available`. Reservation 18 with one unit created pre-order order 30 for PHP 115.00; item 41 was set `sold_out` before reservation approval. Owner approval still returned HTTP 200 and confirmed the reservation. A second test (reservation 21/order 31) then set the item sold out before calling the pre-order `accept` action; it returned HTTP 200 and changed the order to `accepted`. **Finding: a pre-order can be accepted after its menu item is sold out.** Both reservations and their pre-orders were cancelled through the owner API; order 30 and 31 remain as cancelled records, and item 41 was restored to `available`. No payment was made.
- Pending expiry: setting `reservation_pending_expiry_minutes=5` was rejected with HTTP 422 (minimum is 15; original value stayed 120). A setup reservation (19) was cancelled. Set the value to 15 and created pending reservation 20 (`SALO-RES-20261211-DBCJ`) at 02:25:56 Manila time; computed expiry is 02:40:56. `salo:expire-stale-reservations --dry-run --restaurant=3` before the deadline reported zero candidates. Reservation 20 must be allowed to expire via the scheduled command, then the setting restored to 120.
- Ivy remains in her original declined `Order Handler` state. A fresh Ivy context received HTTP 403, “Forbidden: insufficient role permissions,” for the owner reservations list. The active Reservation Handler action matrix is **NOT TESTED**: accepting Ivy's invitation would create an active staff assignment that cannot be reverted through the available UI/API without deleting the row (prohibited). No staff state was changed.
- Verified the primary lifecycle ended with reservation 12 `completed`; Cass, Vonny, and Cassy each retrieved `completed` via their respective APIs. Cass received `reservation_confirmed` and `reservation_completed`; Vonny received `reservation_requested`; admin visibility returned HTTP 200 but there was no admin notification for the reservation.

## B2b pending-migration drift check (read-only)

Verified the Laravel MySQL connection targets local `salo_db` on port 3306. `php artisan migrate:status` still reports the 22 files below as Pending. Compared the migration definitions with `SHOW TABLES`, `DESCRIBE`, columns, indexes, constraints, key defaults, and relevant row data. No migration was run.

| Pending migration | Live classification / observed difference | Destructive or data-loss effect if run now | Recommendation (approval required) |
|---|---|---|---|
| `2026_11_21_000001_extend_reviews_table_for_moderation_and_ratings.php` | PARTIALLY PRESENT: moderation columns/indexes/checks and actor FKs exist; `fk_reviews_restaurant` is missing. `reviews` has 0 rows and no orphan restaurant references. | Not a data drop, but `up()` first drops a missing FK and fails; subsequent index/constraint adds are already present. No rows lost. | Reconcile the intended restaurant FK and then mark as ran; do not apply as written. |
| `2026_11_21_000002_create_rider_reviews_table.php` | ALREADY PRESENT: table, composite order/customer and delivery/order/rider keys, expected indexes/FKs/checks exist. | No loss; guards skip existing keys/table. | Mark as ran after approval. |
| `2026_11_21_000003_create_featured_restaurant_weeks_table.php` | ALREADY PRESENT: table and expected generated/unique/index/constraint structure present. | No loss; `up()` returns if table exists. | Mark as ran after approval. |
| `2026_11_21_000004_create_platform_settings_table.php` | PARTIALLY PRESENT: table schema exists, but all seven featured/review defaults are absent (only five delivery-fee settings exist). | No destructive operation; `insertOrIgnore` adds defaults without overwriting existing keys. | Apply after approval to add the seven defaults. |
| `2026_11_21_000005_drop_recipient_columns_from_user_addresses_table.php` | ALREADY PRESENT: `recipient_name` and `recipient_phone` are already absent from `user_addresses`. | This migration drops those columns if present; they are absent now, so running it loses no data. | Apply after approval; it should be a no-op on this schema. |
| `2026_11_22_000001_add_menu_publishing_columns.php` | ALREADY PRESENT: restaurant/category/item publish fields, indexes and check exist. Restaurant 3 and its approved items are published. Restaurant 6 / its 22 approved items are the intentionally unpublished TEST BRANCH. | No schema data loss. Its guarded backfill will not run because the marker columns already exist. | Mark as ran after confirming the TEST BRANCH remains intentionally unpublished. |
| `2026_11_22_000002_add_multi_branch_support.php` | ALREADY PRESENT: restaurant branch columns/self-FKs/indexes and application-branch table/FKs exist; no restaurant has a null brand ID. | No loss; existing-column/table guards skip the already-present structures. | Mark as ran after approval. |
| `2026_11_23_000001_extend_reservations_and_tables.php` | ALREADY PRESENT: table/reservation/restaurant fields, status history and expected keys exist; zero blank reservation references. | No loss expected; reference backfill has no candidate rows. | Mark as ran after approval. |
| `2026_11_24_000001_add_reservation_automation_columns.php` | ALREADY PRESENT: reminder/expiry-warning fields and status/start index exist. | No loss; guarded adds skip present objects. | Mark as ran after approval. |
| `2026_11_24_000001_create_branch_permits_table.php` | ALREADY PRESENT: `branch_permits` columns, indexes, FKs and checks exist. | No loss; table guard skips creation. | Mark as ran after approval. |
| `2026_11_25_000001_add_inventory_stock_to_menu_items.php` | ALREADY PRESENT: stock fields and `orders.inventory_deducted_at` exist. | No loss; guarded adds skip present columns. | Mark as ran after approval. |
| `2026_11_26_000001_prepare_payments_table_for_providers.php` | ALREADY PRESENT: all six provider columns and both named indexes exist. | No loss, but `up()` adds the two indexes unconditionally and will fail on duplicate index names. | Mark as ran after approval; do not apply as written. |
| `2026_11_27_000001_create_customer_favorites_table.php` | ALREADY PRESENT: table and expected unique/index/FK structure exist. | No loss; `CREATE TABLE IF NOT EXISTS` does not replace the table. | Mark as ran after approval. |
| `2026_11_28_000001_create_rider_schedule_tables.php` | ALREADY PRESENT: rider effective-date field and schedule-change table/indexes/FKs exist. | No loss; guarded table/column creation skips present objects. | Mark as ran after approval. |
| `2026_11_29_000001_create_rider_delivery_declines_table.php` | ALREADY PRESENT: table and expected unique/index/FK structure exist. | No loss; `CREATE TABLE IF NOT EXISTS` does not replace it. | Mark as ran after approval. |
| `2026_11_30_000001_add_salo_connect_columns_to_orders_and_users_table.php` | ALREADY PRESENT: user/order fields exist and `order_status` already has the migration's enum values. | `up()` modifies the enum to the existing definition and adds no missing fields; no current data loss expected. `down()` would remove enum values and is rollback-sensitive. | Mark as ran after approval rather than rebuild the enum. |
| `2026_11_30_000002_create_call_logs_table.php` | ALREADY PRESENT: call-log table, indexes and FKs exist. | No loss; `CREATE TABLE` is skipped if the table exists. | Mark as ran after approval. |
| `2026_11_30_000003_create_customer_incidents_table.php` | ALREADY PRESENT: table, indexes and FKs exist. | No loss; table creation is skipped if present. | Mark as ran after approval. |
| `2026_11_30_000004_create_jobs_table.php` | ALREADY PRESENT: `jobs` table has the expected queue/payload/attempt/timing columns and queue index. | No loss; table guard skips creation. | Mark as ran after approval. |
| `2026_11_30_000005_make_customer_was_offline_nullable_in_call_logs.php` | ALREADY PRESENT: column is nullable with NULL default; current NULL row count is 0. | `up()` only loosens nullability, so no data loss. `down()` would reinstate NOT NULL and could coerce/fail on future NULLs. | Mark as ran after approval. |
| `2026_11_30_000006_create_conversations_and_messages_tables.php` | ALREADY PRESENT: both tables, indexes, unique order key and FKs exist. | No loss; table guards skip existing structures. | Mark as ran after approval. |
| `2026_11_30_000007_create_waiting_requests_table.php` | ALREADY PRESENT: table, indexes and FKs exist. | No loss; table guard skips creation. | Mark as ran after approval. |

Classification count: **20 ALREADY PRESENT, 2 PARTIALLY PRESENT, 0 MISSING**. Only the recipient-column cleanup migration has a destructive `up()` operation; those columns are already absent, so running it now would not lose data. No database schema or migration status was changed.

## B2b final results and cleanup

This final section supersedes the earlier note that reservation 20 was still awaiting expiry.

| Item | Result | Evidence / limitation |
|---|---|---|
| 0. Migration drift | PASS (read-only) | All 22 pending migrations classified above: 20 ALREADY PRESENT, 2 PARTIALLY PRESENT, 0 MISSING. No migration was run; proposed actions await approval. |
| 1. Reservation lifecycle | PASS | Cass requested reservation 12; Vonny approved and reassigned table 10 to 11; customer cancellation during the 120-minute cutoff returned HTTP 409; Vonny marked arrived, seated, and completed. Cass, Vonny, and Cassy each retrieved `completed` (HTTP 200). Customer notifications: confirmed and completed; owner notification: request received; no admin notification. Deposit/fees were disabled and zero, so no deposit or payment step occurred. API FALLBACK for lifecycle actions. |
| 2. Reject/cancel/edit/expiry paths | PARTIAL | Rejection with reason passed (reservation 13). Early customer cancellation passed (11); late cancellation returned 409 `CANCELLATION_CUTOFF_PASSED` (12). Restaurant cancellation passed (14), but refund is NOT TESTED because no deposit was paid/configured. Time edit after approval is NOT IMPLEMENTED: PATCH returned HTTP 405 (only GET/HEAD supported). Pending expiry passed: reservation 20 expired by the scheduled command; a later approval attempt returned HTTP 409 `RESERVATION_EXPIRED`. |
| 3. What-ifs | PARTIAL | Party 5/no table and party 7 returned `PARTY_TOO_LARGE`; inactive table 10 made party 3 unavailable and table state was restored; same-table race produced one 201 and one 409 `SLOT_TAKEN`; past date returned 422 `PAST_TIME`; closed day and outside hours rejected with 422 `CLOSED`; overlapping Cass reservations returned 409 `OVERLAPPING_BOOKING`; both disabled-reservation flags were tested. **FAIL:** pre-order was accepted after its item became sold out (finding below). |
| 4. Ivy / Reservation Handler permissions | NOT TESTED | Ivy remains declined as Order Handler; owner reservation list correctly returned 403 for her. Accepting the invite would leave an active staff row that cannot be reverted through UI/API without deleting the row, which is prohibited. |
| 5. Cleanup | PASS with terminal-state exceptions | Reservation 12 is completed; 13 rejected; 20 expired; all other B2b reservations (11, 14–19, 21) are cancelled. Rejection/expiry are the requested terminal outcomes and were not overwritten. Pre-order orders 30 and 31 are cancelled. No reservation/order rows were deleted; reservation 1 was not touched. |

### Findings

| Severity | Reproduction | Result |
|---|---|---|
| Medium | Create a reservation pre-order for available Spanish Latte (item 41), set the item to `sold_out`, then approve the reservation and POST `action=accept` to `/api/restaurant/reservations/{id}/pre-order/status`. Both reservation approval and pre-order acceptance returned HTTP 200; the order became `accepted` while its item remained sold out. | Reproduced on reservations 18 and 21 / orders 30 and 31. Test orders/reservations were cancelled and item 41 restored to `available`. |
| Medium | Update a restaurant's operating hours through the owner API, then restore the original values. | API implementation deletes all existing `operating_hours` rows and reinserts them. Values were restored, but IDs 57–63 became 85–91. No direct DB repair was attempted. Avoid this endpoint for future reversible tests until its delete/recreate behavior is addressed. |
| Missing capability | After approval, attempt `PATCH /api/restaurant/reservations/11` with a new start time. | HTTP 405; no reschedule endpoint exists. |

### Final test data and restored state

- Reservations created for B2b: 11 cancelled, 12 completed, 13 rejected, 14–19 cancelled, 20 expired, 21 cancelled. Reservation 1 remains untouched/expired.
- Pre-order test records: orders 30 and 31 remain cancelled; there are no payment allocations for B2b reservations.
- Restored via owner API: `reservation_min_notice_hours=2`, `reservation_pending_expiry_minutes=120`, `accepts_reservations=0`, `accepting_reservations=0`, deposits/fees disabled; tables 10/11 and combination 1 active; menu item 41 available. Original operating-hours values are restored (all days open 00:00–23:59), but their IDs were replaced as described above. Ivy's original staff row/status/note/timestamp is unchanged.
- No code, tests, branches, migrations, or direct database writes were changed/run. The only repository change is this append-only progress log.

Clarification to the sold-out pre-order finding above: reservation 18 verified that reservation approval still succeeds after item 41 is marked sold out; its pre-order was not accepted before cleanup. Reservation 21 verified both approval and the pre-order `accept` action succeed while the item is sold out. Orders 30 and 31 were both cancelled during cleanup.

Verification clarification: no automated PHP/frontend test suite was run because B2b requested live manual workflow checks and no fixes. Fresh-context Playwright API calls were used for the labeled API FALLBACK actions; read-only migration/schema checks used `migrate:status`, `SHOW TABLES`, `DESCRIBE`, and information-schema queries.
