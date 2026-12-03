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

## Test data created

- 1 order: `SALO-ORD-20261203-8285`, order ID 1, customer ID 8, restaurant ID 3, status `pending`, total ₱164.00.
- 1 order item: Spanish Latte × 1, line total ₱115.00.
- No new account, address, reservation, application, staff invite, or upload was created by this pass.
