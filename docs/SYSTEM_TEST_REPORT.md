# SALO System Test Report

**Audit date:** 2026-12-03
**Commit tested:** `adb323c65333`
**Environment:** React/Vite at `http://localhost:5173`; Laravel at `http://localhost:8000`; MySQL database `salo_db`
**Database backup:** `C:\xampp\salo-audit-backups\salo_db_before_audit_2026-12-03.sql`

## 1. Executive Summary

The system was partially audited through the real browser with read-only database confirmation. Critical transactional inconsistency was found: a COD checkout returned HTTP 500 after persisting an order and order item. As a result, the customer can receive an error while an actual pending order exists.

Overall grade: **35/100**

| Module | Grade | Status |
|---|---:|---|
| Public | 65 | Partial |
| Auth | 70 | Pass for seeded login |
| Customer | 45 | Partial; critical checkout defect |
| Restaurant Owner | 20 | Dashboard server failures |
| Staff | 0 | Not tested |
| Rider | 35 | Workspace renders; protected API calls return 403 |
| Admin | 0 | Not tested; admin password unavailable |
| Payments/Fees | 20 | Fee calculation visible; checkout transaction inconsistent |
| Reservations | 0 | Not tested |
| Security | 0 | Not tested |
| UI/Responsive | 40 | Mojibake and route stability defects |

## 2. Test Account Matrix

| Role | Identifier | Used for |
|---|---|---|
| Customer | `cass` / `cassidy.himodo@gmail.com` | Customer login, menu, cart, checkout |
| Owner | `mikmik` / `mikylla.delosreyes@gmail.com` | Restaurant workspace switch |
| Rider | `isaac` / `isaac.gallela@gmail.com` | Rider workspace switch |
| Admin | `cassy` / `cvph2006@gmail.com` | Identified but not tested; password unavailable |

Demo password recorded by the seed specification: `12345678`.

## 3. Test Data Created

- One COD order and one order item as described above.
- No additional account or uploaded file was created.
- Existing cart content remained visible after the failed checkout response.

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

## 5. BUGS

### Critical

1. **Checkout returns 500 after persisting order**
   - Reproduction: customer adds item → checkout → select COD → Confirm & Place Order.
   - Expected: 200/201 response and a successful confirmation only after the transaction commits.
   - Actual: API returns 500, UI shows "An unexpected server error occurred", while `orders` and `order_items` contain a pending ₱164 order.
   - Evidence: `/api/customer/checkout` 500; order ID 1.
   - Suggested fix: move response construction outside or inside a rollback-safe transaction boundary, eliminate the post-commit serialization error, and add response/idempotency tests.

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

- Full Google sign-in was only a visible button; end-to-end OAuth was not tested and could not be verified.
- OTP/email verification could not be tested because seeded accounts bypass verification.
- Reservation, rider delivery lifecycle, refund, admin application review and staff permission testing were not completed.
- Admin login was not available with a known password.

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

- Full registration, password reset, OTP, Google OAuth and logout/session behavior.
- Reservations and pre-order reservations.
- Restaurant menu CRUD, inventory, staff permissions and owner order lifecycle.
- Rider online/accept/pickup/delivery/COD lifecycle.
- Admin application and account management.
- Service-area restrictions, fee edge cases, payment provider flows and refunds.
- IDOR, XSS, SQL injection, upload abuse, CSRF and mass-assignment.
- Mobile/tablet/desktop responsive coverage and full console/network audit.
- Multi-restaurant checkout and 3-restaurant chain.

The pass was stopped after the central customer checkout/role smoke tests because of the critical checkout inconsistency and owner/rider server failures.
