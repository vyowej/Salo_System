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
