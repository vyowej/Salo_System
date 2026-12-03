# SALO System Test Report

**Audit date:** 2026-12-03
**Commit tested:** `adb323c65333`
**Environment:** React/Vite at `http://localhost:5173`; Laravel at `http://localhost:8000`; MySQL database `salo_db`
**Database backup:** `C:\xampp\salo-audit-backups\salo_db_before_audit_2026-12-03.sql`

## 1. Executive Summary

The system was partially audited through the real browser with read-only database confirmation. Critical transactional inconsistency was found: a COD checkout returned HTTP 500 after persisting an order and order item. As a result, the customer can receive an error while an actual pending order exists.

Overall grade: **32/100**

Continuation-pass bug count:

- Critical: 3
- High: 6
- Medium: 3
- Low: 0

| Module | Grade | Status |
|---|---:|---|
| Public | 65 | Partial |
| Auth | 60 | Partially tested; Google sign-in missing |
| Customer | 30 | Critical checkout duplicate and cart-isolation defects |
| Restaurant Owner | 20 | Direct pages partially reachable; dashboard/server failures |
| Staff | NOT TESTED | No fresh staff invitation test environment/account |
| Rider | 35 | Active DB status confirmed; workspace/API failures remain |
| Admin | 35 | Admin login/dashboard pass; module routes fail authorization |
| Payments/Fees | 15 | Retry duplicated orders; fee value was consistent at ₱49 |
| Reservations | NOT TESTED | No reservation data workflow completed |
| Security | 25 | Basic unauthenticated and role redirect checks only |
| UI/Responsive | 35 | Mojibake, overlays, route and loading defects |

## 2. Test Account Matrix

| Role | Identifier | Used for |
|---|---|---|
| Customer | `cass` / `cassidy.himodo@gmail.com` | Customer login, menu, cart, checkout |
| Owner | `mikmik` / `mikylla.delosreyes@gmail.com` | Restaurant workspace switch |
| Rider | `isaac` / `isaac.gallela@gmail.com` | Rider workspace switch |
| Admin | `cassy` / `cvph2006@gmail.com` | Identified but not tested; password unavailable |

Demo password recorded by the seed specification: `12345678`.

## 3. Test Data Created

- Two pending COD orders:
  - `SALO-ORD-20261203-8285`, order ID 1, checkout ID 1.
  - `SALO-ORD-20261203-6761`, order ID 2, checkout ID 2.
- Two order items (Spanish Latte × 1) with ₱115.00 line totals.
- One registration account: `qa_audit_20261203`, user ID 14.
- No reservation, application, staff invite, menu record, branch, upload or address was newly created during the continuation pass.

## 4. Step-by-Step Test Log

### Public and Authentication

- Landing page loaded over the real browser.
- Seeded customer `cass` signed in successfully with username `cass` and was redirected to `/customer`.
- Five seeded restaurants were returned through the live UI; no mock restaurant cards were observed.
- The restaurant browser exposed delivery, pickup, dine-in, categories and menu items.

### Customer Cart and Checkout

- Opened `/customer/restaurants/3` for Daily Grind Café.
- Added Spanish Latte; cart count changed to 1.
- Cart showed ₱115 food subtotal, ₱49 delivery fee, and ₱164 total, including 0.8 km.
- Checkout showed COD as selected and an estimated server-confirmed total.
- Confirming the order returned an HTTP 500 to `/api/customer/checkout`.
- Database still contained order 1 and order item 1 in `pending` status.
- My Orders showed the pending order and ₱164, but the Track Order route `/customer/orders/1` remained on the order list instead of opening order detail.

### Owner

- Owner `mikmik` switched from Customer to Restaurant workspace.
- `/owner` loaded a restaurant shell and onboarding dialog but the dashboard body showed "Something went wrong".
- Two owner API requests returned HTTP 500.

### Rider

- Rider `isaac` switched from Customer to Rider workspace.
- `/rider` rendered dashboard, offline state, onboarding dialog and rider navigation.
- Two rider API calls returned HTTP 403.
- No delivery lifecycle was tested because no available delivery was presented and the rider was offline.

## 4A. Continuation Pass

### Auth and Account

- Weak registration password `weak` was rejected with a clear 8-character requirement.
- Valid unique account `qa_audit_20261203` was created and became active user ID 14.
- Clicking Continue with Google returned HTTP 503 and explicitly reported missing `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET`.
- Existing and nonexistent forgot-password emails produced the same generic inbox message.
- Logout was blocked by overlapping customer onboarding/logout overlays.

### Duplicate Checkout and Cart Isolation

- A fresh browser session as `qa_audit_20261203` inherited Spanish Latte × 1 in the cart despite having a new account.
- The original `cass` account submitted a COD checkout a second time after selecting the saved Home address.
- The API again returned HTTP 500, but order ID 2 and checkout ID 2 were persisted; both orders remained pending at ₱164.00.
- The browser cart still showed 1 item after the retry.

### Rider and Admin

- Database inspection found both seeded riders already `rider_status = active`; they did not need activation.
- Admin `cassy` logged in successfully and `/admin` rendered live dashboard totals.
- Direct navigation to admin applications, riders, accounts, reservations, service areas, fees and activity returned `403 · ACCESS RESTRICTED`.
- Direct owner URLs for menu, reservations, inventory, promotions, reports and settings were reachable, but onboarding and loading states interrupted many flows.

### Security and Role Routing

- Customer role access to `/admin` and `/rider` redirected to `/customer`; `/owner` showed a blank route state.
- Unauthenticated customer, admin and rider API probes returned HTTP 401.
- A guessed unauthenticated owner dashboard route returned 404 rather than 401.

## 5. BUGS

### Critical

1. **Checkout returns 500 after persisting order**
   - Reproduction: customer adds item → checkout → select COD → Confirm & Place Order.
   - Expected: 200/201 response and a successful confirmation only after the transaction commits.
   - Actual: API returns 500, UI shows "An unexpected server error occurred", while `orders` and `order_items` contain a pending ₱164 order.
   - Evidence: `/api/customer/checkout` 500; order ID 1.
   - Suggested fix: move response construction outside or inside a rollback-safe transaction boundary, eliminate the post-commit serialization error, and add response/idempotency tests.

2. **Retry creates a second pending order**
   - Reproduction: complete checkout once → receive HTTP 500/persisted order → retry confirm.
   - Expected: duplicate submit is rejected or mapped to the existing checkout/order.
   - Actual: retry created order ID 2 and checkout ID 2 with the same ₱164.00 value.
   - Evidence: `SALO-ORD-20261203-8285` and `SALO-ORD-20261203-6761`.
   - Suggested fix: require a server-generated idempotency key and atomically return the original result.

3. **Cart state leaks across customer accounts**
   - Reproduction: add Spanish Latte as `cass`, register or sign in as `qa_audit_20261203`.
   - Expected: the new account has no cart.
   - Actual: the new account immediately showed 1 cart item.
   - Evidence: browser cart count for user ID 14.
   - Suggested fix: isolate browser cart state by authenticated customer ID and clear/validate it on account switching.

### High

1. **Owner overview dashboard returns server errors**
   - Reproduction: login as `mikmik`, Switch Account → Restaurant.
   - Actual: `/owner` shows server error and two API calls return 500.
   - Suggested fix: trace owner dashboard endpoint exceptions and restore live dashboard data.

2. **Rider protected API calls return 403**
   - Reproduction: login as `isaac`, Switch Account → Rider.
   - Actual: dashboard loads but two API requests return 403.
   - Suggested fix: verify rider role capability/permission resolution and API authorization middleware.

3. **Track Order does not open order detail**
   - Reproduction: My Orders → Track Order for order 1.
   - Actual: browser URL changes to `/customer/orders/1`, but order-list content remains.
   - Suggested fix: implement/restore detail route rendering and add route regression coverage.

### Medium

1. **UTF-8 mojibake in café names**
   - Reproduction: browse public/customer/checkout pages.
   - Actual: `Café` and similar text render as `CafÃ©`.
   - Suggested fix: verify database, Laravel JSON headers, React rendering and source literals use UTF-8 consistently.

## 6. NOT CONNECTED

No standalone mock/localStorage-only UI was identified during the tested customer/public path. The public restaurant data, menu data and cart/checkout flow reached backend/database state. This conclusion is limited to tested pages.

## 7. NOT IMPLEMENTED / MISSING

- Google sign-in is not implemented/configured: the button returns HTTP 503 and asks for missing OAuth credentials.
- OTP/email verification could not be tested because seeded accounts bypass verification.
- Reservation CRUD/lifecycle, rider delivery lifecycle, refunds, partner/rider application review and staff permission testing were not completed.

## 8. IMPROVEMENTS

- Replace generic 500 alert with clear, recoverable transaction feedback.
- Add an explicit "order placed" confirmation keyed by order reference.
- Refresh or clear cart consistently after success and never leave stale cart state.
- Fix UTF-8 output end-to-end.
- Make order detail routing reliable and test direct URL access.
- Improve owner/rider API error logging and authorization diagnostics.

## 9. ADDITIONS

- End-to-end checkout idempotency key.
- Automated role/capability matrix tests.
- Database-backed order detail and timeline.
- Delivery, reservation and payment integration test fixtures.

## 10. REMOVE / SIMPLIFY

- No removal is recommended until the failing owner and rider dashboards are repaired.
- Remove or clearly label duplicate estimated/final totals if the final server-confirmed total workflow is not consistent.

## 11. Business-Rule Violations

- A customer can see an error despite a real pending order existing.
- The UI can remain on an old cart state after a server operation involving checkout.
- Delivery fee UI showed ₱49 and the database preserved ₱49; no mismatch was found for the one tested path.

## 12. Prioritized Fix Roadmap

### Fix now

1. Fix checkout HTTP 500/persistence inconsistency and add duplicate-submit protection.
2. Repair owner dashboard API 500s.
3. Repair rider authorization 403s.
4. Fix order detail route and UTF-8 rendering.

### Fix next

1. Complete reservation, staff, admin, refund and delivery end-to-end tests.
2. Add transaction and authorization integration tests.
3. Validate payment-provider success through backend webhooks.

### Nice to have

1. Improve dashboard loading/error states.
2. Consolidate estimated and final checkout total presentation.
3. Expand accessibility and responsive regression coverage.

## 13. What Was Not Tested

Not tested or only partially tested:

- OTP/email verification was not tested as seeded accounts and new registration bypass behavior was not fully exercised.
- Logout needs a retest after onboarding is dismissed or fixed.
- Reservations and dine-in pre-order flows were not completed.
- Restaurant menu CRUD, inventory mutations, staff invitations/permissions and owner order lifecycle were not completed.
- Rider online/accept/pickup/delivery/COD lifecycle was not completed.
- Admin application approval/rejection/activate actions could not be completed because direct admin module routes were restricted.
- Service-area restrictions outside Zamboanga, fee changes mid-checkout and free-delivery rules were not completed.
- Payment-provider success, refunds and COD remittance were not completed.
- Full IDOR, XSS, SQL injection, upload abuse, CSRF and mass-assignment testing was not completed.
- Responsive testing was attempted, but the automation snapshot remained at the desktop layout; no claim is made for 375px/768px/1440px verification.
- Multi-restaurant checkout and 3-restaurant chain were not completed.

The continuation pass stopped after the checkout retry, role/auth smoke tests and direct-route checks. Remaining gaps are explicitly marked NOT TESTED rather than inferred.
