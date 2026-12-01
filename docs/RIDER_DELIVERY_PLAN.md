# SALO — Rider Delivery Operations, Batching & System-Generated Route Plan

**Document Status:** Approved Architecture & Operational Plan (Product Owner Decisions Applied — PLANNING ONLY)  
**Date:** 2026-12-01  
**Authoritative References:** [SALO_DEVELOPMENT_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_DEVELOPMENT_RULES.md), [SALO_BUSINESS_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_BUSINESS_RULES.md), [RIDER_SIDE.md](file:///c:/xampp/htdocs/Salo_Final/documentation/requirements/RIDER_SIDE.md), [DELIVERY.md](file:///c:/xampp/htdocs/Salo_Final/docs/DELIVERY.md), [salo_db.sql](file:///c:/xampp/htdocs/Salo_Final/database/salo_db.sql)  
**Timezone & Currency:** `Asia/Manila` (`+08:00`) · Philippine Peso (`PHP` / `₱`, integer centavos via `Money`)

---

## Table of Contents

1. [Decisions Log (2026-12-01)](#1-decisions-log-2026-12-01)
2. [Executive Decision Table (D1–D12)](#2-executive-decision-table-d1d12)
3. [Resolved Policy Questions (Q1–Q8)](#3-resolved-policy-questions-q1q8)
4. [Explicit Approval Checklist Before Implementation](#4-explicit-approval-checklist-before-implementation)
5. [Existing Files & Documentation Requiring Updates](#5-existing-files--documentation-requiring-updates)
6. [Context Verification (Repo Truth vs. Initial Assumptions)](#6-context-verification-repo-truth-vs-initial-assumptions)
7. [Step A — Current-State Audit (Read-Only)](#7-step-a--current-state-audit-read-only)
8. [Step B — Operating Model Evaluation & Recommendation (Q1)](#8-step-b--operating-model-evaluation--recommendation-q1)
9. [Step C — Multi-Order Delivery & Batching Rules (Q2)](#9-step-c--multi-order-delivery--batching-rules-q2)
10. [Step D — System-Generated Route Design (Q3)](#10-step-d--system-generated-route-design-q3)
11. [Step E — Status Model, State Machines & API Surface](#11-step-e--status-model-state-machines--api-surface)
12. [Step F — Role-by-Role UI/UX Specification](#12-step-f--role-by-role-uiux-specification)
13. [Step G — Business-Rule Alignment Check](#13-step-g--business-rule-alignment-check)
14. [Step H — Staged Implementation Roadmap (R1–R5 & Follow-Up Tasks)](#14-step-h--staged-implementation-roadmap-r1r5--follow-up-tasks)

---

## 1. Decisions Log (2026-12-01)

| ID | Decision Summary | Status |
|---|---|---|
| **D1** | Hybrid operating model (Option E): online rider in city/zone, system batch + route offer, Admin fallback; staged R1–R5 build | **APPROVED** |
| **D2** | Max batch size: `3` motorcycle, `2` e-bike/e-scooter/bicycle, `1` walking (admin-configurable, hard ceiling `4`); **`ready` orders only** (no `preparing` batching in this release) | **APPROVED WITH CHANGE** |
| **D3** | Batch locked after accept (no mid-trip order insertion; orders can only be removed) | **APPROVED** |
| **D4** | Exact precedence-constrained search; post-accept stop order is **never** re-optimized (cancellations/failures only remove stops, preserving relative order; re-planning only while `offered` or via audited Admin re-sequence) | **APPROVED WITH CLARIFICATION** |
| **D5** | Haversine × road factor `1.35`, no new external routing service | **APPROVED** |
| **D6** | Minimal `delivery_batches` header table + `deliveries` sequence/arrival columns + `orders.ready_at` only (removed `total_stops`, `planned_*`, `origin_*`, `pickup_verified_at`, `*_eta_at`, and `orders.pickup_code`) | **APPROVED WITH TRIMS** |
| **D7** | Generated `active_order_key` unique index replacing `uk_deliveries_order` (verified against XAMPP MariaDB `10.11.16-MariaDB`) | **APPROVED & VERIFIED** |
| **D8** | 4-digit pickup verification code **derived** via HMAC-SHA256 of `order_id` (`APP_KEY` + fixed purpose string), never stored; rate-limited `10/min` + failed attempts audited | **APPROVED WITH DERIVATION** |
| **D9** | Strict stop sequence (`current_stop_seq` only), no rider reordering; structured "Report Issue" instead | **APPROVED** |
| **D10** | `delivered → completed` (customer "Order received" + dispute-safe `24h` auto-complete) | **APPROVED IN PRINCIPLE — MOVED TO SEPARATE TASK** |
| **D11** | Rider compensation formula (`₱35.00` base up to `2.0 km`, `+ ₱8.00/km` rounded up, max `₱120.00`, base-only fallback), snapshotted per delivery, independent of `delivery_fee`, defaults in `config/salo.php` | **APPROVED** |
| **D12** | COD cash-on-hand cap (`₱3,000.00` default, admin-configurable); enforcement moved to **Phase R5** (must not be enabled until rider banner & remit flow are verified) | **APPROVED — DEFERRED TO R5** |
| **Q1** | Shift enforcement: **SOFT** (`dispatch.enforce_rider_schedule = false` default; on-shift riders receive scoring bonus) | **RESOLVED** |
| **Q2** | Coordinates **REQUIRED** on new restaurant apps, new branches, and new/updated customer addresses; legacy `NULL` pin prompt + unreachable fallback to city/barangay center with solo dispatch; block `accepting_orders = 1` without coordinates | **RESOLVED** |
| **Q3** | Customer offline at gate: SALO Connect call primary + **derived 4-digit Delivery PIN** (HMAC-SHA256 with separate purpose string, no new column) shown on customer order page while `out_for_delivery`/`arrived`; rate-limited + audited; 3-strike unreachable rules unchanged | **RESOLVED** |
| **Q4** | Preparing-stage batching excluded from this release (`ready`-only); keep `90s` same-checkout hold for Multi-Cart sibling pairing | **RESOLVED** |
| **Q5** | Exhausted offers: alert Admin immediately AND show whole locked batch in "Urgent unassigned trips" for riders (`dispatch.allow_urgent_pool_fallback = true`); never split | **RESOLVED** |
| **Q6** | Auto-complete after delivery (`24h` dispute-safe + customer confirm) | **MOVED TO SEPARATE TASK** |
| **Q7** | Rider availability in Laravel Cache with `10-minute` sliding TTL refreshed by GPS pings & rider polling + `zone_city_id` in cached payload; no new columns | **RESOLVED** |
| **Q8** | Keep zero-key OSM/Leaflet/Nominatim/OSRM + Haversine fallback; add pre-launch checklist item (bundle Leaflet via `npm` & review OSRM/Nominatim usage limits) | **RESOLVED — FOLLOW-UP TASK** |

---

## 2. Executive Decision Table (D1–D12)

| ID | Decision Topic | Approved Choice | Key Operational & Technical Rules |
|---|---|---|---|
| **D1** | **Operating & Dispatch Model (Q1)** | **Option E (Hybrid Zone Pool + Atomic Batch & Route Offer + Admin Fallback)** | Rider goes online in a city/zone; backend builds a `1–3` order batch of **`ready`** orders + locked stop sequence and offers the **entire batch** (`45s` timer with lazy expiry); escalates to next rider, then alerts Admin + surfaces in Urgent Unassigned Trips. Staged build: R1 → R2 → R3 → R4 → R5. |
| **D2** | **Max Batch Size & Eligibility (Q2)** | **`3` motorcycle · `2` light vehicle · `1` walking (`ADMIN-CONFIGURABLE`, ceiling `4`)** | **`ready` orders only** (`order_type = 'delivery'`, `order_status = 'ready'`, unassigned). No `preparing` batching in this release; `90s` same-checkout hold remains so Multi-Cart siblings can pair once ready. |
| **D3** | **Mid-Trip Order Insertion** | **Locked After Accept** | Once a rider accepts a batch, no new orders can be injected into that trip; orders can only be removed (cancellation, kitchen-delay unbatch, or stop failure). |
| **D4** | **Route Optimization Engine (Q3)** | **Exact Precedence-Constrained Search** | Evaluates all valid pickup-before-dropoff permutations (`1`, `6`, `90` for `1–3` orders in `< 0.2 ms`), pruning routes exceeding freshness/detour limits. **Post-accept invariant:** stop order is **never** re-optimized after accept; removals only prune the cancelled/failed stop while keeping the relative order of remaining stops. Re-planning occurs only while `offered` or via audited Admin re-sequence. |
| **D5** | **Distance & Travel-Time Source** | **Haversine × Road Factor (`1.35`)** | Pure PHP Haversine (`DeliveryFeeCalculator::haversineMeters`) × `1.35` + vehicle speed tiers on XAMPP; zero new external services; external Maps deep-link for turn-by-turn navigation. |
| **D6** | **Route & Batch Persistence Schema** | **Option 2 (Trimmed): `1` `delivery_batches` table + `deliveries` columns + `orders.ready_at`** | `delivery_batches`: `batch_id`, `rider_id`, `zone_city_id`, `batch_status`, `route_version`, `current_stop_seq`, `offer_expires_at`, `accepted_at`, `completed_at`, `cancelled_at`, `created_at`, `updated_at`. `deliveries`: `batch_id`, `pickup_seq`, `dropoff_seq`, `pickup_arrived_at`, `active_order_key`. `orders`: `ready_at` only. All distance/duration/origin metrics go to `audit_logs`; ETAs are computed on read. |
| **D7** | **Reassignment & `uk_deliveries_order`** | **Generated `active_order_key` Unique Index** | Replaces `uk_deliveries_order` with `IF(delivery_status IN ('cancelled','failed'), NULL, order_id) STORED UNIQUE`. Verified compatible with XAMPP's **MariaDB `10.11.16-MariaDB`**. |
| **D8** | **Restaurant Pickup Verification** | **Derived 4-Digit `pickup_code` (HMAC-SHA256, Not Stored)** | Last `4` digits (zero-padded) of `HMAC-SHA256(APP_KEY, "salo:pickup_code:v1:{$orderId}")`. Shown to Restaurant Staff; typed by Rider at pickup; never returned by any rider endpoint; `throttle:10,1` per rider & order + failed attempts logged in `audit_logs`. |
| **D9** | **Rider Stop Deviation Policy** | **Strict System Sequence** | Only `current_stop_seq` exposes action CTAs. Rider cannot reorder stops; structured **"Report Issue"** handles blocked stops or `> 10 min` kitchen delays. |
| **D10** | **`delivered → completed` Lifecycle** | **Moved to Separate Follow-Up Task** | Customer **"Order received"** CTA + dispute-safe `24h` auto-complete approved in principle, excluded from Phases `R1–R5`. |
| **D11** | **Rider Compensation Snapshot** | **Explicit Formula Snapshotted on `deliveries.rider_compensation`** | `base = ₱35.00` up to `2.0 km`, `+ ₱8.00/km` rounded up, `max = ₱120.00`, base-only when coordinates missing. Independent of `delivery_fee`; removes the `delivery_fee` fallback bug; defaults in `config/salo.php`, overrides in `platform_settings`. |
| **D12** | **Max COD Cash-on-Hand Cap** | **`₱3,000.00` Default Cap — Enforced in Phase R5** | `ADMIN-CONFIGURABLE`. Must **not** be switched on until the rider cap banner and remit flow are verified in Phase R5. Note: checkout is COD-only today, so a rider at the cap receives no offers until they remit. |

---

## 3. Resolved Policy Questions (Q1–Q8)

1. **Q1 — Shift Enforcement (`SOFT`):** `dispatch.enforce_rider_schedule` defaults to `false`. Riders can go online anytime, while riders currently inside their approved `available_days` and `preferred_shifts` receive a dispatch scoring bonus. Admin can toggle this in `platform_settings`.
2. **Q2 — Mandatory Coordinates:** `latitude` and `longitude` are **required** on new restaurant applications, new branches, and new/updated customer delivery addresses. Restaurants cannot enable `accepting_orders = 1` while their address lacks coordinates. Legacy customer addresses with `NULL` coordinates prompt the customer to confirm their map pin at checkout; if the map service is unreachable, checkout falls back to the city/barangay center (`platform_service_areas.center_latitude/longitude`) and flags the order for **solo-only dispatch**.
3. **Q3 — Offline Customer at Gate (`Delivery PIN`):** SALO Connect call remains the primary arrival path. In addition, a **derived 4-digit Delivery PIN** (`HMAC-SHA256(APP_KEY, "salo:delivery_pin:v1:{$orderId}")`, last `4` zero-padded digits, no new DB column) is displayed on the customer's Order Detail page while `order_status IN ('out_for_delivery', 'arrived')`. If the customer cannot answer the browser call, the rider enters the customer's Delivery PIN to transition `arrived → customer_reached` (`throttle:10,1` per rider & order, failed attempts audited). The 3-strike unreachable auto-cancel rules remain unchanged.
4. **Q4 — `Preparing`-Stage Batching:** **Not in this release.** Dispatch uses `ready` orders only. Keep the `90-second` same-checkout hold so sibling sub-orders of a Multi-Cart checkout can still batch together once ready.
5. **Q5 — All Riders Decline / Time Out:** Alert Admin immediately **and** surface the whole locked batch in an **"Urgent unassigned trips"** section for online riders in that zone after one full escalation cycle (`dispatch.allow_urgent_pool_fallback = true`). The batch is never split by the rider.
6. **Q6 — Post-Delivery Auto-Complete:** Approved in principle (`24h` dispute-safe + customer confirm button), tracked as a **separate follow-up task** outside `R1–R5`.
7. **Q7 — Rider Availability Storage:** Kept in Laravel Cache with a **sliding `10-minute` TTL** refreshed by `POST /api/rider/location` pings and rider polling, replacing `Cache::forever`. Includes `zone_city_id` in the cached payload. Zero new columns on `riders`.
8. **Q8 — Map Libraries & Usage Limits:** Keep the zero-key OpenStreetMap / Leaflet (`unpkg`) / Nominatim / OSRM setup with Haversine fallback for `R1–R5`. Added to **Pre-Launch Checklist (Separate Follow-Up Task):** bundle `leaflet` via `npm` and review public OSRM/Nominatim usage limits before real riders use the system.

---

## 4. Explicit Approval Checklist Before Implementation

Per [SALO_DEVELOPMENT_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_DEVELOPMENT_RULES.md) §§1.1, 2.1, 5.2, 7.2, and 20, **none** of the items below have been executed in this planning task:

1. **Database Schema Changes (Phase R2 — [SALO_DEVELOPMENT_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_DEVELOPMENT_RULES.md) §7.2):**
   - Create `delivery_batches` (`12` columns, Option 2 trimmed in [§10.9](#109-storage-persistence-options--minimal-sql-proposal)).
   - Alter `deliveries` to add `batch_id`, `pickup_seq`, `dropoff_seq`, `pickup_arrived_at`, generated `active_order_key`, and replace `uk_deliveries_order` with `uk_deliveries_active_order` + `chk_deliveries_stop_precedence`.
   - Alter `orders` to add `ready_at TIMESTAMP NULL` only.
   - Seed the `10` core `R1–R3` keys into `platform_settings` (and `riders.max_cod_cash_on_hand` in `R5`).
2. **Business Rule Updates ([SALO_BUSINESS_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_BUSINESS_RULES.md)):**
   - Document §35 concrete rider compensation formula (`₱35.00` base up to `2.0 km`, `+ ₱8.00/km`, max `₱120.00`).
   - Clarify §36.1 per-sub-order COD confirmation within a batch and document `riders.max_cod_cash_on_hand` in §36.5.
3. **External Services / Network Calls:**
   - **Zero new external APIs or paid services.** Backend optimization uses 100% local PHP Haversine × `1.35`.
   - External navigation opens standard Maps deep-links (`https://www.google.com/maps/dir/...` / `geo:` URI) in the rider's browser/device app.
4. **Packages (`npm` / `composer`):**
   - **None during `R1–R5` (`0` new Composer packages, `0` new npm packages).** Bundling `leaflet` via `npm` is tracked as a separate pre-launch hardening task.
5. **Environment Keys (`config/salo.php` / `.env.example`):**
   - Fallback defaults in `config/salo.php` (`SALO_RIDER_BASE_PAY`, `SALO_RIDER_BASE_DISTANCE_KM`, `SALO_RIDER_PER_EXTRA_KM_PAY`, `SALO_RIDER_MAX_PAY`, `SALO_DISPATCH_OFFER_TIMEOUT_SECONDS=45`, `SALO_ROUTE_ROAD_FACTOR=1.35`, `SALO_RIDER_ONLINE_TTL_SECONDS=600`, `SALO_RIDER_MAX_COD_HAND=3000.00`).
6. **XAMPP / Scheduler:**
   - No `php.ini` or Apache changes. Offer expiry uses **lazy expiry** on read/accept/decline, with Laravel Scheduler (`npm run dev:scheduler`) running a backup sweep only.

---

## 5. Existing Files & Documentation Requiring Updates

| File | Required Updates During Implementation (`R1–R5`) |
|---|---|
| [DELIVERY.md](file:///c:/xampp/htdocs/Salo_Final/docs/DELIVERY.md) | Replace Step 9b free-pick rules with Hybrid Batch Dispatch, `delivery_batches`, stop sequence execution, derived `pickup_code` & `delivery_pin`, rider compensation formula, lazy offer expiry, Admin reassignment, and Phase R5 COD cap. |
| [RESTAURANT_ORDERS.md](file:///c:/xampp/htdocs/Salo_Final/docs/RESTAURANT_ORDERS.md) | Add derived 4-digit `pickup_code` display for `Manager` / `Order Handler` / `Order Staff`, `orders.ready_at` timestamp, and rider-assigned/arrived indicators. |
| [CHECKOUT_ORDERS.md](file:///c:/xampp/htdocs/Salo_Final/docs/CHECKOUT_ORDERS.md) | Document required coordinates on new customer addresses, legacy pin prompt + city/barangay center solo-dispatch fallback, and `90s` Multi-Cart `checkout_id` batch hold. |
| [NOTIFICATIONS.md](file:///c:/xampp/htdocs/Salo_Final/docs/NOTIFICATIONS.md) | Register new notification event codes (`rider_batch_offered`, `rider_batch_expired`, `rider_arrived_pickup`, `delivery_reassigned`, `admin_dispatch_escalation`). |
| [API_CONTRACT.md](file:///c:/xampp/htdocs/Salo_Final/docs/API_CONTRACT.md) | Add `/api/rider/batches/*`, `/api/rider/route/*`, `/api/admin/dispatch/*`, and updated `/api/customer/orders/{id}/tracking` contracts. |
| [RIDER_SIDE.md](file:///c:/xampp/htdocs/Salo_Final/documentation/requirements/RIDER_SIDE.md) | Align §4–§10 functional specs with `ready`-only batch limits, derived `pickup_code` / `delivery_pin`, and locked stop sequences. |
| [SALO_BUSINESS_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_BUSINESS_RULES.md) | Add §35 rider compensation rates, clarify §36.1 per-sub-order COD confirmation, and document `max_cod_cash_on_hand` in §36.5. |
| [salo_db.sql](file:///c:/xampp/htdocs/Salo_Final/database/salo_db.sql) | Reflect approved `delivery_batches` table, `deliveries` sequence/active-key columns, and `orders.ready_at` in Phase R2. |
| [ORDER_COMPLETION.md](file:///c:/xampp/htdocs/Salo_Final/docs/ORDER_COMPLETION.md) | *(Updated in the separate `delivered → completed` follow-up task, not `R1–R5`.)* |

---

## 6. Context Verification (Repo Truth vs. Initial Assumptions)

Every assumption was cross-checked directly against the repository source code, migrations, and SQL definitions:

| # | Initial Assumption | Repo Verification Status | Exact Codebase Truth (Verified Paths & Commits) |
|---|---|---|---|
| **1** | Stack: React + Vite, Laravel, MySQL (`salo_db`; `salo_test`), XAMPP, REST+JSON, cookie-session auth; public images on Google Drive, private docs local. | **Mostly Confirmed — 2 Nuances** | React `19.3` + Vite `8.3` ([package.json](file:///c:/xampp/htdocs/Salo_Final/package.json)), Laravel `13.17` on PHP `8.3` ([composer.json](file:///c:/xampp/htdocs/Salo_Final/backend/composer.json)), XAMPP MariaDB `10.11.16-MariaDB`, cookie-session auth. **Nuance 1:** Laravel Reverb (`laravel/reverb`, `laravel-echo`, `pusher-js`) + DB `jobs` queue are active for SALO Connect. **Nuance 2:** Private delivery confirmation photos (`StoragePurpose::DELIVERY_CONFIRMATION`) also support Google Drive (with local fallback) streamed via authenticated backend routes ([RiderDeliveryService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Riders/Services/RiderDeliveryService.php#L722-L735)). |
| **2** | One order = one restaurant; 3 restaurants = 3 orders under 1 checkout; separate address snapshot, fee, rider, COD. | **Confirmed + Multi-Address Refinement** | `checkouts` (`1`) → `orders` (`N`). Multi-Cart ([CartPage.jsx](file:///c:/xampp/htdocs/Salo_Final/src/features/customer/pages/CartPage.jsx#L446-L460)) splits groups by `(restaurant_id, fulfillment, address_id)`, so each sub-order has its own `orders` row, address snapshot, `delivery_fee`, and `payments` (`cash`/`pending`) row. |
| **3** | Step 9b: `approved → active`; Go Online in Cache; first-come Available list; `accept \| picked-up \| delivered`; `uk_deliveries_order → 409`; 1 unfinished delivery; self/restaurant block; exact COD; first name only. | **Confirmed — Plus SALO Connect Gate & Privacy Bug** | Built in [RiderDeliveryService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Riders/Services/RiderDeliveryService.php) and [RiderService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Riders/Services/RiderService.php). Migration [2026_11_30_000001](file:///c:/xampp/htdocs/Salo_Final/backend/database/migrations/2026_11_30_000001_add_salo_connect_columns_to_orders_and_users_table.php) added `arrived` and `customer_reached`; `markDelivered()` (line 758) **requires `order_status === 'customer_reached'`**. **Privacy bug found:** [RiderTrackingService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Locations/Services/RiderTrackingService.php#L276-L279) currently leaks `rider_last_name` and `plate_number` on customer tracking. |
| **4** | Rider Completion items (`55e46b9`): `RiderSchedulePage`, decline marker in Cache, auto-refresh on `RiderDeliveriesPage`, `RiderMapPage`. | **Corrected Commit Ref & Storage** | Rider completion landed in `e202980`, `cc5bb60`, `580d18d`, `6dcfe73` (`55e46b9` was promo limits). Offer decline already moved **from Cache into MySQL** (`rider_delivery_declines`, `580d18d`). All 4 UI features exist; `RiderMapPage` includes a `useDeliverySimulation` dev simulator. |
| **5** | Order status flow: `Pending → Accepted/Rejected → Preparing → Ready → Out for Delivery / Delivered`. | **Corrected — 12 ENUM Values** | `orders.order_status` ENUM has 12 values: `pending`, `accepted`, `preparing`, `ready`, `out_for_delivery`, `arrived`, `customer_reached`, `delivered`, `completed`, `cancelled`, `failed`, `rejected`. |
| **6** | Delivery fee is flat (`salo.orders.flat_delivery_fee`); fee ≠ rider earnings; COD ≠ income. | **Corrected — Distance Fee; Earnings Bug Found** | `984ffc1` upgraded checkout fees to Haversine base-plus-distance in [DeliveryFeeCalculator.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Orders/Services/DeliveryFeeCalculator.php). **Bug found:** `deliveries.rider_compensation` is never written (`0.00`), so [RiderFinanceService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Riders/Services/RiderFinanceService.php#L42) falls back to `o.delivery_fee` as rider earnings! |
| **7** | Open items from Step 9b: failed delivery, admin reassignment, rider never picks up, POD, `delivered → completed`, rider earnings, admin COD remittance confirmation. | **4 Built/Partial; 3 Open** | **Built:** Failed delivery, POD photo streaming, COD remittance submit & Admin verify. **Partial:** Rider earnings (formula missing), Failed-delivery Admin resolution. **Open:** Admin reassignment, rider never picks up, `delivered → completed` (moved to separate task). |

---

## 7. Step A — Current-State Audit (Read-Only)

### 7.1 Everything That Exists Today for Riders & Deliveries

#### A) Backend Routes ([api.php](file:///c:/xampp/htdocs/Salo_Final/backend/routes/api.php))
- **`/api/rider` (`auth`):** `POST /applications`, `GET /applications/current`, `POST /applications/{id}/documents` ([RiderApplicationController.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Riders/Controllers/RiderApplicationController.php)).
- **`/api/rider` (`auth`, `role:rider`):**
  - Profile & Availability: `GET /dashboard`, `GET|PATCH /profile`, `POST|DELETE /profile/photo`, `PATCH /availability` ([RiderController.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Riders/Controllers/RiderController.php) → [RiderService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Riders/Services/RiderService.php)).
  - GPS: `POST /location` ([TrackingController.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Locations/Controllers/TrackingController.php) → [RiderTrackingService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Locations/Services/RiderTrackingService.php)).
  - Schedule: `GET /schedule`, `POST /schedule/requests`, `POST /schedule/requests/{id}/cancel` ([RiderScheduleController.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Riders/Controllers/RiderScheduleController.php)).
  - Deliveries: `GET /deliveries/available`, `GET /deliveries/current`, `GET /deliveries/history`, `POST /deliveries/{orderId}/accept|decline|picked-up|delivered|fail`, `GET /deliveries/{orderId}/proof|receipt` ([RiderDeliveryController.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Riders/Controllers/RiderDeliveryController.php) → [RiderDeliveryService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Riders/Services/RiderDeliveryService.php)).
  - SALO Connect: `GET /orders/{id}`, `POST /orders/{id}/arrive|call/start|deliver` ([RiderConnectController.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Connect/Controllers/RiderConnectController.php) → [OrderConnectService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Connect/Services/OrderConnectService.php)).
  - Finance, Reviews & Support: `GET /finance`, `POST /finance/remit`, `GET /reviews`, `GET|POST|PATCH /support/tickets*`.
- **`/api/customer` (`auth`):** `GET /orders/{id}/tracking`, `GET /orders/{id}/delivery-proof`, `POST /orders/{id}/call/respond`, `POST /orders/{id}/reviews/rider`.
- **`/api/admin` (`auth`, `role:admin`):** `GET /riders`, `POST /riders/{id}/activate`, `PATCH /riders/{id}/status`, `GET|PATCH /riders/{id}/schedule`, `GET|POST /rider-schedule-requests/*`, `GET /orders/{id}/tracking|delivery-proof`, `POST /finance/cod-remittances/{deliveryId}/verify`.

#### B) Database Tables ([salo_db.sql](file:///c:/xampp/htdocs/Salo_Final/database/salo_db.sql) + Migrations)
- `riders` (`base_city_id`, `preferred_hubs`, `preferred_shifts`, `available_days`, `schedule_effective_date`, `rider_status`, vehicle fields).
- `deliveries` (`order_id` with `uk_deliveries_order`, `rider_id`, `delivery_status`, `rider_compensation`, `cod_*`, `assigned_at`, `accepted_at`, `picked_up_at`, `delivered_at`, `failed_at`, `failure_reason`, `proof_*`).
- `rider_delivery_declines` (`uk_rider_delivery_declines_rider_order`), `rider_locations`, `rider_schedule_change_requests`, `rider_applications`, `rider_reviews`, `rider_support_tickets`.
- SALO Connect: `call_logs`, `waiting_requests`, `conversations`, `messages`, `customer_incidents`.

#### C) Frontend Pages (`src/features/rider/`)
- Operational: [RiderDashboardPage.jsx](file:///c:/xampp/htdocs/Salo_Final/src/features/rider/pages/RiderDashboardPage.jsx), [RiderGoOnlinePage.jsx](file:///c:/xampp/htdocs/Salo_Final/src/features/rider/pages/RiderGoOnlinePage.jsx), [RiderDeliveriesPage.jsx](file:///c:/xampp/htdocs/Salo_Final/src/features/rider/pages/RiderDeliveriesPage.jsx), [RiderActiveDeliveryPage.jsx](file:///c:/xampp/htdocs/Salo_Final/src/features/rider/pages/RiderActiveDeliveryPage.jsx), [RiderMapPage.jsx](file:///c:/xampp/htdocs/Salo_Final/src/features/rider/pages/RiderMapPage.jsx), [RiderHistoryPage.jsx](file:///c:/xampp/htdocs/Salo_Final/src/features/rider/pages/RiderHistoryPage.jsx), [RiderEarningsPage.jsx](file:///c:/xampp/htdocs/Salo_Final/src/features/rider/pages/RiderEarningsPage.jsx), [RiderSchedulePage.jsx](file:///c:/xampp/htdocs/Salo_Final/src/features/rider/pages/RiderSchedulePage.jsx).
- Hooks & Maps: [useRiderGpsTracker.js](file:///c:/xampp/htdocs/Salo_Final/src/features/rider/hooks/useRiderGpsTracker.js), [useDeliverySimulation.js](file:///c:/xampp/htdocs/Salo_Final/src/hooks/useDeliverySimulation.js), [geocodingService.js](file:///c:/xampp/htdocs/Salo_Final/src/services/geocodingService.js), [leafletLoader.js](file:///c:/xampp/htdocs/Salo_Final/src/services/leafletLoader.js).

---

### 7.2 Location Data & Coordinate Audit

| Entity / Table | Address Storage | Coordinates & Current Validation |
|---|---|---|
| `provinces` / `cities` / `barangays` | Normalized hierarchy from `psgc.gitlab.io/api` ([PsgcLocationService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Locations/Services/PsgcLocationService.php)); stores names, not PSGC code columns. | **Absent** on lookup tables; **nullable** `center_latitude`/`center_longitude` on `platform_service_areas`. |
| `addresses` | `barangay_id`, `street`, `house_number`, `building_name`, `landmark`, `postal_code`. | `latitude DECIMAL(10,8) NULL`, `longitude DECIMAL(11,8) NULL`, `gps_accuracy DECIMAL(8,2) NULL`. |
| Restaurants (`restaurants.address_id`) | Linked to `addresses` + `service_areas`. | **Required** in `UpdateRestaurantLocationRequest`, **nullable** in `SubmitRestaurantApplicationRequest` & `StoreBranchRequest` (**gap fixed in R1**). |
| Customer (`user_addresses → addresses`) | Saved via `AddressFormModal.jsx` + `<LocationPicker />`. | **Nullable** in `StoreCustomerAddressRequest` & `UpdateCustomerAddressRequest` (**gap fixed in R1**). |
| Order Snapshot (`orders`) | `delivery_address_id`, `delivery_recipient_name`, `delivery_phone`, `delivery_address_text`, `delivery_notes`. | `delivery_latitude` / `delivery_longitude` copied from `addresses` in `CheckoutService.php`. |
| Rider Live GPS (`rider_locations`) | Telemetry rows. | `latitude` & `longitude` `NOT NULL`. |
| Geocoding | Browser-only Nominatim in `geocodingService.js`. | No backend geocoding. |

---

### 7.3 Current Rider Capabilities & What Breaks Under Batching

- **Current Flow:** `approved` (checklist only) → `active` + `offline` → `online` (unfiltered `available` list) → `accept` (1 unfinished delivery max) → `picked-up` (`order_status = 'out_for_delivery'`) → `arrive` (`arrived`) → SALO Connect `call` (`customer_reached`) → `delivered` (POD + exact COD).
- **What Breaks / Needs Rework:**
  1. `RiderDeliveryService::hasUnfinishedDelivery()` blocks `> 1` order (`403`/`409`) → evolves to one active **batch** per rider (`hasActiveBatch()`).
  2. `GET /api/rider/deliveries/current` returns a single flat delivery → kept as an adapter for the active stop while new `/api/rider/route/current` exposes `stops[]`.
  3. `listAvailable()` shows all cities first-come → replaced by zone-scoped atomic batch offers (plus Urgent Unassigned Trips fallback when `allow_urgent_pool_fallback = true`).
  4. `uk_deliveries_order UNIQUE (order_id)` blocks history-preserving reassignment → replaced with generated `active_order_key` unique index.
  5. `deliveries` rows are currently created only at `accept` → under batch offers, `deliveries` rows are created/linked at `offer` time (see [§11.2](#112-offer-time-deliveries-rows--backward-compatibility)).
  6. `RiderTrackingService` leaks `rider_last_name` + `plate_number` and does not mask upstream customer stops → fixed in R1 (`first_name` only) and R5 (GPS masking).
  7. `useDeliverySimulation.js` must be hidden outside `import.meta.env.DEV` (R1).

---

### 7.4 Rider Schedule & Online Availability Audit

- `RiderSchedulePage` manages `riders.available_days` (`SET`), `preferred_shifts` (`SET`), `preferred_hubs`, `base_city_id`, and `schedule_effective_date` via `rider_schedule_change_requests`.
- `RiderService::updateAvailability()` currently uses `Cache::forever("rider:availability:{rider_id}")` with no zone city.
- **Upgrade (R1):** Switch to `Cache::put(..., now()->addSeconds(600))` (`10-min` sliding TTL refreshed by `POST /api/rider/location` and rider polling), store `zone_city_id` in the cached payload, and map `preferred_shifts` (`breakfast: 06:00–10:00`, `lunch: 10:00–14:00`, `afternoon: 14:00–17:00`, `dinner: 17:00–21:00`, `late_night: 21:00–02:00`, `flexible: 00:00–24:00` in `Asia/Manila`) for soft schedule scoring (`dispatch.enforce_rider_schedule = false`).

---

### 7.5 `SALO_DEVELOPMENT_RULES.md` Constraints

- **§2 & §2.1 (#11–12):** React + Laravel + MySQL + XAMPP only; zero Docker, Redis, Firebase, or unapproved external services/packages.
- **§3.1 & §4:** Backend owns all routing, ETAs, COD math, and statuses; no fake/mock functionality in production.
- **§5.1–§5.4:** Custom PHP dispatch, batching, and route logic (no prebuilt dispatch packages).
- **§6.2–§6.3:** Strict backend RBAC; block self-orders and own/staff restaurant orders inside any batch.
- **§7.1–§7.3:** Minimal normalized schema; no unapproved migrations; preserve historical attempts.
- **§8, §13.2, §14.2–§14.6, §15, §16:** Rate limiting, idempotency, exact centavo COD, Admin-only remittance verification, rider safety first, `notifications` + Reverb events, private POD streaming via `FileStorageService`.

---

## 8. Step B — Operating Model Evaluation & Recommendation (Q1)

### 8.1 Operational Context
SALO serves localized Philippine cities/barangay clusters (`platform_service_areas`) with a small online rider pool, high COD share, hot cooked-to-order food (`<= 25 min` in-bag target), and Multi-Cart checkouts spanning `1–3` restaurants.

### 8.2 Comparison of Options (A–E)

| Dimension | A. Fixed Assignment (Dedicated Rider per Restaurant) | B. Free Pick — Current Step 9b | C. Zone / Area Pool (Free Pick by City) | D. Single-Order System Dispatch | E. Hybrid Zone Pool + Atomic Batch & Route Offer + Admin Fallback *(Approved)* |
|---|---|---|---|---|---|
| **How It Works** | Rider bound to 1 restaurant. | All online riders browse all `ready` orders first-come. | Rider picks `ready` orders inside 1 city. | System offers 1 order (`45s` timer) to best rider. | Rider online in city; system groups `1–3` `ready` orders, plans locked stop sequence, offers whole batch (`45s` lazy-expiry timer); escalates, then Admin + Urgent fallback. |
| **Rider Experience** | High idle wait off-peak. | Screen-camping / fastest-finger stress. | Less clutter, still cherry-picking. | Hands-free 1-order offers. | Hands-free offer with total km, guaranteed pay, COD needed, and exact `Stop 1 → N` list. |
| **Restaurant Experience** | Bottlenecks when 3 orders finish together. | Unattractive orders sit cold. | Same cherry-picking within zone. | Fair coverage, 3 riders for 1 corridor. | Even coverage; co-located orders picked up together with 4-digit `pickup_code`. |
| **Customer Experience** | Cannot combine Multi-Cart orders. | Stranded sub-orders; uncoordinated riders. | Same Multi-Cart fragmentation. | Reliable solo trips, slow during peaks. | Coordinated Multi-Cart drops when nearby; honest stop-aware ETAs. |
| **Admin Effort** | Constant manual shuffling. | High firefighting for ignored orders. | Moderate manual rescue. | Low (exhausted offers only). | Low (automatic grouping, escalation & Admin Dispatch Board fallback). |
| **Fairness & Speed** | Unequal earnings; slow queues at peak. | Fastest-tapper bias; poor tail latency. | Same fastest-tapper bias. | Fair, but fleet starves at dinner peak. | **Best fairness & throughput:** deterministic scoring + multi-drop efficiency. |
| **Idle-Rider Risk** | Very High. | Low–Moderate (clustered). | Low–Moderate. | Low. | **Lowest.** |
| **Complexity & Failure Modes** | Low; single rider absence halts restaurant. | Already built; fails Q2/Q3. | Low; fails Q2/Q3. | Medium; fleet exhaustion at peak. | Medium (pure PHP services); mitigated by R1 coords, `ready`-only scope, and staged R1–R5 rollout. |

### 8.3 Approved Recommendation & Staged Migration
- **Approved Model:** **Option E** (`ready`-only dispatch in this release, `90s` Multi-Cart hold, lazy offer expiry, Urgent Unassigned Trips fallback after 1 full cycle).
- **Migration:** **R1** (coords + zone/TTL + compensation snapshot + privacy fix, zero schema changes) → **R2** (1-order system route + `delivery_batches` + derived codes) → *(real-rider field test)* → **R3** (multi-order batching `1–3` + exact optimizer + lazy offers) → **R4** (Admin board + reassign + emergency) → **R5** (customer batch ETAs + masked GPS + COD cap).

---

## 9. Step C — Multi-Order Delivery & Batching Rules (Q2)

### 9.1 `platform_settings` Keys (Trimmed Core Set vs. Config/Deferred)

Per Decision **C4**, **`platform_settings` is kept lean (~10 core keys for `R1–R3`)**, while structural/secondary thresholds live in `config/salo.php` until Admin UI tuning is needed:

| Phase | `platform_settings` Key | Default | Classification | Purpose |
|---|---|---|---|---|
| **R1** | `riders.base_pay` | `35.00` (`₱`) | `ADMIN-CONFIGURABLE` | Base rider pay up to `base_distance_km` |
| **R1** | `riders.base_distance_km` | `2.0` km | `ADMIN-CONFIGURABLE` | Distance included in base rider pay |
| **R1** | `riders.per_extra_km_pay` | `8.00` (`₱`) | `ADMIN-CONFIGURABLE` | Extra pay per km beyond base (rounded up) |
| **R1** | `riders.max_pay` | `120.00` (`₱`) | `ADMIN-CONFIGURABLE` | Maximum rider compensation per order |
| **R1** | `dispatch.enforce_rider_schedule` | `false` | `ADMIN-CONFIGURABLE` | Soft (`false` = bonus) vs. hard shift gate |
| **R2** | `routing.road_factor` | `1.35` | `ADMIN-CONFIGURABLE` | Haversine-to-road multiplier |
| **R3** | `dispatch.max_orders_motorcycle` | `3` | `ADMIN-CONFIGURABLE` | Max orders per batch (`motorcycle`, ceiling `4`) |
| **R3** | `dispatch.max_orders_light_vehicle` | `2` | `ADMIN-CONFIGURABLE` | Max orders per batch (`e_bike`, `e_scooter`, `bicycle`) |
| **R3** | `dispatch.max_orders_walking` | `1` | `ADMIN-CONFIGURABLE` | Max orders per batch (`walking`) |
| **R3** | `dispatch.offer_timeout_seconds` | `45` sec | `ADMIN-CONFIGURABLE` | Offer response window (lazy expiry) |
| **R5** | `riders.max_cod_cash_on_hand` | `3000.00` (`₱`) | `ADMIN-CONFIGURABLE` *(R5)* | Max unconfirmed COD + batch COD per rider |

**`config/salo.php` Defaults & Deferred Settings (Not in `platform_settings` in R1–R3):**
- `dispatch.max_pickup_spread_km` (`1.5`), `dispatch.max_dropoff_spread_km` (`3.0`), `dispatch.max_dropoff_detour_minutes` (`12`), `dispatch.same_checkout_hold_seconds` (`90`), `dispatch.allow_urgent_pool_fallback` (`true`), `dispatch.walking_max_trip_km` (`1.5`), `dispatch.max_batch_item_qty` (`15`), `freshness.max_restaurant_wait_minutes` (`10`), `freshness.max_in_bag_minutes` (`25`), `freshness.max_total_trip_minutes` (`45`), `dispatch.no_pickup_progress_alert_minutes` (`15`), `dispatch.rider_online_ttl_seconds` (`600`), and scoring weights (`w_dist`, `w_idle`, `w_gps`, `w_sched`).
- **Deferred:** `dispatch.include_preparing_orders` / `preparing_batch_lead_minutes` (revisited after real `ready`-only usage data), `riders.batch_addon_base_pay` (Phase 2 multi-drop adjustment).

---

### 9.2 Detailed Batching, Dispatch & Failure Rules

1. **Batch Size (`ADMIN-CONFIGURABLE`, hard ceiling `4` `FIXED`):** `3` orders (`≤ 6` stops) for `motorcycle`; `2` orders (`≤ 4` stops) for `bicycle` / `e_bike` / `e_scooter`; `1` order (`2` stops, `≤ 1.5 km`) for `walking`. Combined `SUM(order_items.quantity) ≤ 15`.
2. **Eligibility (`FIXED` in this release):** `orders.order_type = 'delivery'`, **`orders.order_status = 'ready'`** (no `preparing` batching), unassigned (`active_order_key` absent), `dist(R1, R2) ≤ 1.5 km`, `dist(D_i, D_j) ≤ 3.0 km`, detour `≤ 12 min`. Orders with missing coordinates force **solo (`max_orders = 1`)** dispatch.
3. **Food-Freshness Protection:** `max_in_bag_minutes = 25 min`, `max_total_trip_minutes = 45 min`, `max_restaurant_wait_minutes = 10 min`. Any candidate combination exceeding these bounds at planning time is rejected and split. Because only `ready` orders are batched, restaurant wait at pickup is normally `~3 min` handoff; if a restaurant still delays handoff `> 10 min` after `pickup_arrived_at` while the rider already holds `≥ 1` `picked_up` order, the rider can trigger **Kitchen Delayed — Request Unbatch** to detach the unpicked order and deliver the hot food on board.
4. **Same-Checkout Multi-Restaurant Orders (`checkout_id` Affinity):**
   - When one sub-order of a Multi-Cart `checkout_id` becomes `ready`, if a sibling sub-order under the same `checkout_id` is `accepted`/`preparing` within `1.5 km` pickup spread, `BatchBuilderService` holds up to **`90 seconds`** (`same_checkout_hold_seconds`) so both ready sub-orders can batch together (`P1 → P2 → Shared Dropoff`, `-8 min` affinity bonus). If the sibling is still not ready after `90s`, is rejected, or uses a different address `> 3.0 km` away, the ready sub-order dispatches independently.
   - Each sub-order remains strictly separate for `orders`, `deliveries`, `delivery_fee`, `rider_compensation`, derived `pickup_code` / `delivery_pin`, `proof_photo`, and `cod_amount_collected`.
5. **COD in a Batch & Phase R5 Cap:**
   - Rider sees per-order COD amounts and the combined total for co-located drops/batch offer; multiple riders on one `checkout_id` see only their own sub-orders.
   - Even at a shared customer doorstep, each sub-order's COD is confirmed per `delivery_id` (`Money::parseStrictCents` exact match) so partial refusal of one sub-order is recorded cleanly.
   - **Phase R5 Cap (`riders.max_cod_cash_on_hand = ₱3,000.00`):** Not enforced until R5 after the rider cap banner and remit flow are verified. Note: because checkout is COD-only today, a rider at or above `₱3,000.00` unconfirmed COD receives **no new offers** until they remit and Admin verifies.
6. **Fees & Rider Compensation (`D11`):**
   - `orders.delivery_fee` is calculated per sub-order at checkout and never altered by batching.
   - `deliveries.rider_compensation` is snapshotted per order in centavos: `min(max_pay, base_pay + ceil(max(0, d_i - base_distance_km)) * per_extra_km_pay)` (`₱35.00` base up to `2.0 km`, `+ ₱8.00/km`, max `₱120.00`, base-only if coordinates missing). Tips (`orders.tip_amount`) pass `100%` separately.
7. **Dispatch Triggers, No-Rider-Online Behavior & Scoring Formula:**
   - **Explicit Dispatch Triggers:**
     1. *Order Ready:* Restaurant marks `ready` (immediate dispatch if no eligible sibling in `checkout_id`, or after `90s` hold expires).
     2. *Rider Available:* Rider goes `online` in `zone_city_id`, or completes/clears an active batch (`stop_after_current_trip = false`).
     3. *Periodic Backup Sweep:* Scheduled command every `1 minute` picks up any unassigned `ready` orders, expires stale offers, and re-evaluates `90s` holds.
   - **When No Rider Is Online:** The order remains unassigned (`orders.order_status = 'ready'`, no active `deliveries` row), appears immediately in Admin's **Unassigned Orders** list, and is picked up automatically by Trigger #2 or #3 as soon as a rider goes online.
   - **Rider Scoring Formula (Deterministic Ranking):**
     $$\text{Score}(R) = - (10 \times d_{\text{pickup1}}) + (1.0 \times \min(\text{idle\_min}, 60)) + \text{GPS\_bonus} + \text{Schedule\_bonus}$$
     - `d_pickup1`: Haversine km from rider's latest GPS to Stop 1 pickup (`w_dist = 10`).
     - `idle_min`: Minutes since rider's last terminal delivery (`w_idle = 1.0`, capped at `60`).
     - `GPS_bonus`: `+15` if GPS age `≤ 60s`, `+5` if `≤ 120s`, `0` otherwise.
     - `Schedule_bonus`: `+15` if current `Asia/Manila` day/time matches `riders.available_days` + `preferred_shifts` (when `enforce_rider_schedule = false`).
     - **Deterministic Tie-Break:** Highest `Score` → shortest `d_pickup1` → longest `idle_min` → lowest `rider_id ASC`.
8. **Mid-Batch Changes & All-Orders-Failed/Cancelled Batch Outcome:**
   - **No post-accept re-optimization (`D4`):** Cancellations/failures only **remove** the affected order's stops and preserve the relative order of remaining stops (`route_version + 1`).
   - **No mid-trip insertion (`D3`):** Accepted batches never accept new orders.
   - **All Orders Terminal (`C6`):** If `≥ 1` order in the batch is `delivered`, `batch_status = 'completed'` (`completed_at = now()`). If **every** order in the batch is `failed` or `cancelled` (`0` `delivered`), `batch_status = 'cancelled'` (`cancelled_at = now()`). In both cases, the rider is immediately freed and returns to `online` & eligible (or `offline` if `stop_after_current_trip` was toggled).
   - **Emergency / Breakdown:** `POST /api/rider/batches/{id}/emergency` sets `batch_status = 'paused_emergency'`, sets rider `temporarily_unavailable`, alerts Admin & customers, pauses timers, and applies zero auto-penalty.
9. **Per-Stop Failure Cases:** Same strict table as Step 9b/Business Rules (customer unreachable after 3 calls + 5m wait; wrong address; COD refused; partial cash rejected `422`; restaurant closed at pickup; damaged food)—each updates only the affected order, advances `current_stop_seq`, and leaves financial remedies to Admin.
10. **Concurrency & Lazy Offer Expiry (`C1`):**
    - **Lazy Expiry:** Whenever `GET /api/rider/batches/offer`, `POST /api/rider/batches/{id}/accept`, `POST /api/rider/batches/{id}/decline`, or `GET /api/admin/dispatch/board` runs, any `offered` batch with `offer_expires_at <= now()` is locked (`FOR UPDATE`) and immediately expired/escalated to the next rider (or `expired` + Admin alert if all riders exhausted). A `1-minute` scheduled sweep acts solely as a background safety net—zero reliance on a queue worker!
    - **Canonical Lock Order:** `delivery_batches` → `orders ASC` → `deliveries ASC` → `payments ASC`, plus `uk_deliveries_active_order` and idempotent same-rider retries (`200 OK`).

---

## 10. Step D — System-Generated Route Design (Q3)

### 10.1 Route Model & Precedence Invariant

A **Route** is an ordered sequence of **Physical Stops** (`seq = 1 … M`, $2 \le M \le 6$ for `1–3` orders):
- `PICKUP` (1 or more assigned sub-orders at one `restaurant_id`),
- `DROPOFF` (1 or more picked-up sub-orders at one `(customer_id, delivery_address_id)`).
- **Hard Precedence (`FIXED`):** $\text{pickup\_seq}(i) < \text{dropoff\_seq}(i)$ for every order $i$.

```mermaid
flowchart LR
    subgraph CaseA["(a) 1 Order — 2 Stops"]
        A0["Rider Origin"] --> A1["Stop 1: PICKUP Sample Rest. A (Ord #101)"] --> A2["Stop 2: DROPOFF Cust. X (Ord #101)"]
    end
```

```mermaid
flowchart LR
    subgraph CaseB["(b) 2 Orders, Same Restaurant — 3 Physical Stops"]
        B0["Rider Origin"] --> B1["Stop 1: PICKUP Sample Rest. A (Ord #101 + Ord #102)"] --> B2["Stop 2: DROPOFF Cust. X (Ord #101)"] --> B3["Stop 3: DROPOFF Cust. Y (Ord #102)"]
    end
```

```mermaid
flowchart LR
    subgraph CaseC["(c) 2 Orders, Different Restaurants — 4 Physical Stops"]
        C0["Rider Origin"] --> C1["Stop 1: PICKUP Sample Rest. A (Ord #101)"] --> C2["Stop 2: PICKUP Sample Rest. B (Ord #102)"] --> C3["Stop 3: DROPOFF Cust. X (Ord #101)"] --> C4["Stop 4: DROPOFF Cust. Y (Ord #102)"]
    end
```

```mermaid
flowchart LR
    subgraph CaseD["(d) 3 Orders Mixed (2 Same-Checkout + 1 Corridor — 4 Physical Stops)"]
        D0["Rider Origin"] --> D1["Stop 1: PICKUP Sample Rest. A (Ord #101 - Cust. X, Ord #103 - Cust. Y)"] --> D2["Stop 2: PICKUP Sample Rest. B (Ord #102 - Cust. X)"] --> D3["Stop 3: DROPOFF Cust. X (Ord #101 + Ord #102 Shared Address)"] --> D4["Stop 4: DROPOFF Cust. Y (Ord #103)"]
    end
```

### 10.2 Exact Search Optimization & Post-Accept Stability (`D4`)
- Evaluates all valid pickup-before-dropoff permutations (`1` for 1 order, `6` for 2 orders, `90` for 3 orders in `< 0.20 ms` in PHP 8.3), pruning any route exceeding `max_restaurant_wait_minutes` (`10m`), `max_in_bag_minutes` (`25m`), `max_dropoff_detour_minutes` (`12m`), or `max_total_trip_minutes` (`45m`).
- **Post-Accept Invariant (`D4`):** Once a rider accepts a batch, **the stop order is never re-optimized**. Cancellations, unbatches, or stop failures only **remove** the affected order's stop(s) while preserving the exact relative order of remaining stops (`route_version + 1`). Re-planning occurs **only** before acceptance (while `batch_status = 'offered'`) or via an explicit, audited Admin re-sequence.

### 10.3 Distance & Travel-Time Source (`D5`)
- **Backend (`FIXED`):** Pure PHP `DeliveryFeeCalculator::haversineMeters` × `routing.road_factor` (`1.35`) ÷ vehicle speed (`motorcycle = 22 km/h`, `e_bike/e_scooter = 15 km/h`, `bicycle = 12 km/h`, `walking = 4.5 km/h`). Zero new external services or packages.
- **Turn-by-Turn Navigation:** 1-tap external Maps deep-link (`https://www.google.com/maps/dir/?api=1&destination={lat},{lng}`).

### 10.4 Mandatory Coordinates & Fallback (`Q2`)
- `latitude` and `longitude` are **required** on new restaurant applications, new branches, and new/updated customer delivery addresses.
- Restaurants cannot set `accepting_orders = 1` while their address has `NULL` coordinates.
- Legacy customer addresses with `NULL` coordinates prompt the customer to confirm their map pin in `AddressFormModal` at checkout; if the map service is unreachable, checkout falls back to `platform_service_areas.center_latitude/longitude` and marks the order **solo-dispatch only**.

### 10.5 Route Lifecycle, `route_version` & Derived Verification Codes (`D8`, `Q3`)
- Every stop mutation sends `expected_route_version`; stale versions return `409 Conflict` (`ROUTE_VERSION_CHANGED`).
- **Derived 4-Digit Verification Codes (Zero New DB Columns):**
  - **Restaurant Pickup Code (`D8`):**
    $$\text{pickup\_code}(order\_id) = \text{str\_pad}(\text{hexdec}(\text{substr}(\text{hash\_hmac}('sha256', \text{"salo:pickup\_code:v1:"} . order\_id, \text{config}('app.key')), 0, 8)) \bmod 10000,\; 4,\; '0',\; \text{STR\_PAD\_LEFT})$$
    Displayed to Restaurant Staff on `OwnerOrdersPage`; **never** returned by any rider endpoint. Rider types it at pickup (`throttle:10,1` per rider & order; failed attempts logged to `audit_logs`).
  - **Customer Delivery PIN (`Q3`):**
    $$\text{delivery\_pin}(order\_id) = \text{str\_pad}(\text{hexdec}(\text{substr}(\text{hash\_hmac}('sha256', \text{"salo:delivery\_pin:v1:"} . order\_id, \text{config}('app.key')), 0, 8)) \bmod 10000,\; 4,\; '0',\; \text{STR\_PAD\_LEFT})$$
    Displayed on the Customer's Order Detail page while `order_status IN ('out_for_delivery', 'arrived')`. SALO Connect call remains primary; if the customer cannot answer the browser call at the gate, the rider enters the customer's Delivery PIN to transition `arrived → customer_reached` (`throttle:10,1` per rider & order; failed attempts audited). 3-strike unreachable auto-cancel rules stay unchanged.

### 10.6 Stop-by-Stop Execution & Privacy
```mermaid
stateDiagram-v2
    [*] --> EnRoutePickup: Stop becomes current_stop_seq (PICKUP)
    EnRoutePickup --> ArrivedPickup: Rider taps "Arrived at Restaurant"
    ArrivedPickup --> PickedUp: Order is "ready" + valid derived pickup_code
    ArrivedPickup --> PickupSkipped: Kitchen delay >10m unbatch OR restaurant closed
    PickedUp --> [*]: Advance current_stop_seq

    [*] --> EnRouteDropoff: Stop becomes current_stop_seq (DROPOFF)
    EnRouteDropoff --> ArrivedDropoff: Rider taps "Arrived at Customer" (order_status -> arrived)
    ArrivedDropoff --> CustomerReached: SALO Connect call answered OR valid derived delivery_pin
    ArrivedDropoff --> AutoCancelledUnreachable: 3 call strikes + 5m wait elapsed
    CustomerReached --> Delivered: Proof photo + exact per-order COD collected
    ArrivedDropoff --> FailedDropoff: COD refused / wrong address (reason + evidence)
    CustomerReached --> FailedDropoff: COD refused / damaged food (reason + evidence)
    Delivered --> [*]: Advance current_stop_seq (or complete/cancel batch if last stop)
```

### 10.7 `RiderMapPage` & On-Read ETA Computation
- `RiderMapPage` renders the active leg via `SharedMap.jsx` + `fetchOsmRoute` (graceful dashed straight-line fallback when offline), numbered stop markers, and `current_stop_seq` controls. `useDeliverySimulation.js` is hidden when `!import.meta.env.DEV` (Phase R1).
- **ETAs Computed on Read (No Stored ETA Columns per `D6`):** `RoutePlannerService::computeOnReadEtas($batch, $riderGps)` walks `current_stop_seq … M` using `deliveries.pickup_seq` / `dropoff_seq`, `Haversine × 1.35`, `3 min` pickup dwell, and `4 min` drop-off dwell to return live `eta_at` per stop and `[eta - 2m, eta + 5m]` windows for customers.

### 10.8 Storage: Persistence Options & Trimmed SQL Proposal (`D6`, `D7`)

| Design Option | New Tables | Summary & Verdict |
|---|---:|---|
| **Option 1: Columns on `deliveries` Only** | `0` | **Rejected:** Duplicates `batch_status`, `route_version`, and `offer_expires_at` across 1–3 rows (3NF violation) with no single parent lock row. |
| **Option 2 (Trimmed): `1` `delivery_batches` Table + `deliveries` Sequence Columns + `orders.ready_at`** *(Approved)* | **`1`** | **Approved:** Strictly 3NF; atomic `batch_id` row lock; zero redundant `total_stops`/`planned_*`/`origin_*`/`*_eta_at`/`pickup_verified_at`/`pickup_code` columns; ENUMs over lookup tables. |
| **Option 3: `delivery_batches` + `delivery_batch_stops` + `deliveries`** | `2` | **Rejected:** Unnecessary join table for `≤ 6` deterministic stops. |

#### Verified MariaDB `10.11.16-MariaDB` Compatibility Notes (`D7`)
- Verified against XAMPP's bundled **`10.11.16-MariaDB` (Win64)**:
  - `GENERATED ALWAYS AS (IF(delivery_status IN ('cancelled', 'failed'), NULL, order_id)) STORED` is supported (MariaDB 10.2.1+; already used identically in `salo_db.sql` for `user_addresses.default_user_key` and `service_areas.barangay_key`). Note: MariaDB accepts `PERSISTENT` as a synonym for `STORED`, and `VIRTUAL` is the default if omitted, so keeping `STORED` explicitly matches `salo_db.sql`.
  - `DROP INDEX uk_deliveries_order, ADD UNIQUE KEY uk_deliveries_active_order (active_order_key)` and `ADD CONSTRAINT chk_deliveries_stop_precedence CHECK (...)` are valid in MariaDB 10.11.16.

#### SQL Proposal Sketch (Documentation Only — Do NOT Run Without Approval)

```sql
-- 1. Minimal batch header (12 columns; audit metrics live in audit_logs, ETAs computed on read)
CREATE TABLE delivery_batches (
    batch_id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rider_id         BIGINT UNSIGNED NULL COMMENT 'Offered or assigned rider; NULL only if unassigned',
    zone_city_id     BIGINT UNSIGNED NOT NULL COMMENT 'Dispatch city scope from cities',
    batch_status     ENUM('offered','accepted','in_progress','paused_emergency','completed','cancelled','expired') NOT NULL DEFAULT 'offered',
    route_version    SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    current_stop_seq TINYINT UNSIGNED NOT NULL DEFAULT 1,
    offer_expires_at DATETIME NULL COMMENT 'Lazy-expiry deadline while batch_status = offered',
    accepted_at      TIMESTAMP NULL,
    completed_at     TIMESTAMP NULL,
    cancelled_at     TIMESTAMP NULL,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (batch_id),
    KEY idx_delivery_batches_rider_status (rider_id, batch_status),
    KEY idx_delivery_batches_status_expires (batch_status, offer_expires_at),
    KEY idx_delivery_batches_zone (zone_city_id, batch_status),
    CONSTRAINT fk_delivery_batches_rider FOREIGN KEY (rider_id) REFERENCES riders (rider_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_delivery_batches_city FOREIGN KEY (zone_city_id) REFERENCES cities (city_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT chk_delivery_batches_stop_seq CHECK (current_stop_seq >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Extend deliveries minimally + active-only unique constraint
ALTER TABLE deliveries
    ADD COLUMN batch_id          BIGINT UNSIGNED NULL AFTER order_id,
    ADD COLUMN pickup_seq        TINYINT UNSIGNED NULL AFTER delivery_status,
    ADD COLUMN dropoff_seq       TINYINT UNSIGNED NULL AFTER pickup_seq,
    ADD COLUMN pickup_arrived_at TIMESTAMP NULL AFTER accepted_at,
    ADD COLUMN active_order_key  BIGINT UNSIGNED GENERATED ALWAYS AS (
        IF(delivery_status IN ('cancelled', 'failed'), NULL, order_id)
    ) STORED COMMENT 'At most 1 non-terminal delivery per order; preserves failed/cancelled attempts',
    DROP INDEX uk_deliveries_order,
    ADD UNIQUE KEY uk_deliveries_active_order (active_order_key),
    ADD KEY idx_deliveries_batch_seq (batch_id, pickup_seq, dropoff_seq),
    ADD CONSTRAINT fk_deliveries_batch FOREIGN KEY (batch_id) REFERENCES delivery_batches (batch_id) ON DELETE SET NULL ON UPDATE RESTRICT,
    ADD CONSTRAINT chk_deliveries_stop_precedence CHECK (
        pickup_seq IS NULL OR dropoff_seq IS NULL OR pickup_seq < dropoff_seq
    );

-- 3. Ready timestamp only on orders (pickup_code & delivery_pin are derived via HMAC, not stored)
ALTER TABLE orders
    ADD COLUMN ready_at TIMESTAMP NULL AFTER accepted_at;
```

**Column Justification (Every Column Kept):**
- `delivery_batches`: `batch_id` (PK & lock target), `rider_id` (offered/assigned rider), `zone_city_id` (city scope), `batch_status` (trip lifecycle), `route_version` (optimistic concurrency), `current_stop_seq` (strict stop lock), `offer_expires_at` (lazy expiry), `accepted_at`/`completed_at`/`cancelled_at`/`created_at`/`updated_at` (lifecycle audit).
- `deliveries`: `batch_id` (trip FK), `pickup_seq` & `dropoff_seq` (persisted sequence), `pickup_arrived_at` (kitchen wait timer & restaurant arrival badge), `active_order_key` (multi-attempt reassignment).
- `orders`: `ready_at` (authoritative timestamp for `ready` status & wait reporting).

#### Example JSON Payload (`GET /api/rider/route/current` — Neutral Sample Data)

```json
{
  "success": true,
  "message": "Active batch route retrieved.",
  "data": {
    "batch": {
      "batch_id": 412,
      "batch_status": "in_progress",
      "zone_city": "Sample City",
      "route_version": 1,
      "current_stop_seq": 2,
      "total_stops": 3,
      "order_count": 2,
      "total_rider_compensation": 78.00,
      "total_cod_to_collect": 964.00,
      "accepted_at": "2026-12-01T19:05:12+08:00",
      "stop_new_offers_after_trip": false,
      "stops": [
        {
          "seq": 1,
          "stop_type": "PICKUP",
          "stop_status": "completed",
          "is_current": false,
          "location_name": "Sample Restaurant A — Main Branch",
          "address_text": "123 Sample St, Sample Barangay 1, Sample City",
          "latitude": 14.63500,
          "longitude": 121.03200,
          "eta_at": "2026-12-01T19:10:00+08:00",
          "arrived_at": "2026-12-01T19:09:20+08:00",
          "completed_at": "2026-12-01T19:11:05+08:00",
          "navigation_url": "https://www.google.com/maps/dir/?api=1&destination=14.63500,121.03200",
          "orders": [
            {
              "delivery_id": 801,
              "order_id": 1051,
              "order_reference": "SALO-20261201-1051",
              "order_status": "out_for_delivery",
              "delivery_status": "picked_up",
              "item_count": 3,
              "requires_pickup_code": false,
              "rider_compensation": 35.00
            }
          ]
        },
        {
          "seq": 2,
          "stop_type": "PICKUP",
          "stop_status": "arrived",
          "is_current": true,
          "location_name": "Sample Restaurant B",
          "address_text": "45 Sample Ave, Sample Barangay 1, Sample City",
          "latitude": 14.63750,
          "longitude": 121.03550,
          "eta_at": "2026-12-01T19:15:00+08:00",
          "arrived_at": "2026-12-01T19:14:40+08:00",
          "completed_at": null,
          "kitchen_wait_seconds": 95,
          "unbatch_eligible_at": "2026-12-01T19:24:40+08:00",
          "navigation_url": "https://www.google.com/maps/dir/?api=1&destination=14.63750,121.03550",
          "orders": [
            {
              "delivery_id": 802,
              "order_id": 1052,
              "order_reference": "SALO-20261201-1052",
              "order_status": "ready",
              "delivery_status": "accepted",
              "item_count": 2,
              "requires_pickup_code": true,
              "rider_compensation": 43.00,
              "items": [
                { "item_name": "Sample Rice Meal", "quantity": 2 }
              ]
            }
          ]
        },
        {
          "seq": 3,
          "stop_type": "DROPOFF",
          "stop_status": "pending",
          "is_current": false,
          "location_name": "Sample Customer (Shared Multi-Cart Drop-off)",
          "address_text": "Sample Barangay 2, Sample City",
          "latitude": 14.62900,
          "longitude": 121.04100,
          "eta_at": "2026-12-01T19:27:00+08:00",
          "arrived_at": null,
          "completed_at": null,
          "combined_cod_to_collect": 964.00,
          "customer_contact_unlocked": false,
          "orders": [
            {
              "delivery_id": 801,
              "order_id": 1051,
              "order_reference": "SALO-20261201-1051",
              "restaurant_name": "Sample Restaurant A — Main Branch",
              "payment_method": "cod",
              "requires_cod_collection": true,
              "amount_to_collect": 399.00
            },
            {
              "delivery_id": 802,
              "order_id": 1052,
              "order_reference": "SALO-20261201-1052",
              "restaurant_name": "Sample Restaurant B",
              "payment_method": "cod",
              "requires_cod_collection": true,
              "amount_to_collect": 565.00
            }
          ]
        }
      ]
    },
    "server_now": "2026-12-01T19:16:15+08:00"
  }
}
```

### 10.9 Audit Trail (`audit_logs`)
Log `dispatch_batch_created` (including derived `total_stops`, `planned_distance_meters`, `planned_duration_seconds`, and `origin_latitude`/`longitude` in `new_values`), `dispatch_batch_offered` (with rider score breakdown), `rider_batch_offer_accepted|declined|expired`, `route_version_incremented`, `rider_pickup_arrived`, `rider_pickup_code_failed`, `rider_delivery_pin_failed`, `rider_delivery_pin_verified`, `rider_batch_emergency_paused`, and `admin_delivery_assigned|reassigned`.

---

## 11. Step E — Status Model, State Machines & API Surface

### 11.1 Coordinated State Machines (`Batch` ↔ `Stop` ↔ `Delivery` ↔ `Order`)

```mermaid
sequenceDiagram
    participant Sys as SALO Dispatch & Route Planner
    participant R as Rider App
    participant Rest as Restaurant Staff
    participant C as Customer
    participant Adm as Admin

    Rest->>Sys: Mark Order Ready (sets orders.ready_at)
    Sys->>Sys: Build Ready-Only Batch (1..3) + Exact Route (route_version = 1)
    Sys->>R: Offer Batch (batch_status = offered, 45s lazy-expiry deadline)
    alt Rider Accepts Within 45s
        R->>Sys: POST /api/rider/batches/{id}/accept
        Sys->>Rest: Notify "Rider Assigned + Derived Pickup Code Ready"
        Sys->>C: Notify "Rider Assigned"
    else Rider Declines or Lazy Expiry Triggers
        Sys->>Sys: Escalate to Next Rider -> Alert Admin + Urgent Pool if Exhausted
        Adm->>Sys: Manual Assign Fallback (if needed)
    end
    R->>Sys: POST /api/rider/route/stops/1/arrive (pickup_arrived_at)
    R->>Sys: POST /api/rider/route/stops/1/pickup (derived 4-digit pickup_code)
    Sys->>C: order_status = out_for_delivery + On-Read Batch ETA + Derived Delivery PIN
    R->>Sys: POST /api/rider/route/stops/2/arrive (order_status = arrived)
    alt Customer Answers SALO Connect Call
        C->>Sys: Accept Call (order_status = customer_reached)
    else Customer Offline at Gate
        R->>Sys: POST /api/rider/orders/{id}/verify-pin (derived 4-digit delivery_pin -> customer_reached)
    end
    R->>Sys: POST /api/rider/deliveries/{orderId}/delivered (POD photo + exact COD)
    Sys->>C: order_status = delivered
```

- **Derived `stop_status`:** Computed from `deliveries.delivery_status`, `pickup_arrived_at`, `orders.order_status`, and `batch.current_stop_seq` (no extra column).
- **`orders.order_status` Lifecycle:** `ready` → `out_for_delivery` (upon verified `pickup_code`) → `arrived` → `customer_reached` (via SALO Connect call **or** derived `delivery_pin`) → `delivered` (`deliveries.delivered_at = now()`). *Note: `delivered → completed` is moved to a separate follow-up task per D10.*

### 11.2 Offer-Time `deliveries` Rows & Backward Compatibility (`C5`)
- **Today (Step 9b):** No `deliveries` row exists until a rider calls `POST /api/rider/deliveries/{orderId}/accept`.
- **New Behavior (R2/R3):** When `DispatchOfferService` creates a batch offer (`batch_status = 'offered'`, `delivery_batches.rider_id = $offeredRiderId`), it creates (or reuses) `deliveries` rows with `batch_id`, `pickup_seq`, `dropoff_seq`, `delivery_status = 'offered'`, and `rider_id = NULL` (keeping `deliveries.rider_id` `NULL` until accepted!).
  - On **Accept:** Sets `delivery_batches.batch_status = 'accepted'`, `deliveries.rider_id = $riderId`, `deliveries.delivery_status = 'accepted'`, and snapshots `deliveries.rider_compensation`.
  - On **Decline / Lazy Expiry:** Re-offers to next rider (`delivery_batches.rider_id = $nextRiderId`, `offer_expires_at = now + 45s`), or if exhausted sets `batch_status = 'expired'` and `deliveries.delivery_status = 'pending_assignment'` (`batch_id = NULL`), surfacing the locked batch in Urgent Unassigned Trips if `allow_urgent_pool_fallback = true`.
- **Backward Compatibility:**
  - `hasUnfinishedDelivery($riderId)` checks `delivery_batches` (`batch_status IN ('accepted','in_progress','paused_emergency')`) **and** legacy `deliveries` (`delivery_status IN ('accepted','picked_up')`).
  - `GET /api/rider/deliveries/current` remains an **adapter** returning `{ delivery: <primary order of current_stop_seq>, batch_summary: { batch_id, current_stop_seq, total_stops, route_version } }` so existing hooks/tests continue working.
  - `GET /api/rider/deliveries/available` returns empty during normal auto-dispatch, or returns expired-cycle locked batches when `dispatch.allow_urgent_pool_fallback = true`.

### 11.3 Proposed API Surface (Existing vs. Changed vs. New)

| Status | Method & Endpoint | Auth | Request / Behavior |
|---|---|---|---|
| **Changed** | `PATCH /api/rider/availability` | `role:rider` | `{ status, zone_city_id?, stop_after_current_trip? }` — stored in Cache with `10-min` sliding TTL. |
| **New** | `GET /api/rider/batches/offer` | `role:rider` | Triggers lazy expiry first; returns `{ offer, server_now }`. |
| **New** | `POST /api/rider/batches/{batchId}/accept` | `role:rider` | `{ idempotency_key? }` — lazy-expiry check, locks batch + orders, snapshots `rider_compensation` (`throttle:30,1`). |
| **New** | `POST /api/rider/batches/{batchId}/decline` | `role:rider` | `{ reason? }` — records `rider_delivery_declines` and escalates immediately (`throttle:60,1`). |
| **New** | `GET /api/rider/route/current` | `role:rider` | Returns active batch with `stops[]` and on-read ETAs (see JSON in §10.8). |
| **New** | `POST /api/rider/route/stops/{seq}/arrive` | `role:rider` | `{ expected_route_version, latitude?, longitude? }` — sets `pickup_arrived_at` or delegates to `OrderConnectService::markArrived`. |
| **New** | `POST /api/rider/route/stops/{seq}/pickup` | `role:rider` | `{ order_id, pickup_code, expected_route_version }` — verifies derived HMAC `pickup_code` (`throttle:10,1`, audits failures). |
| **New** | `POST /api/rider/orders/{id}/verify-pin` | `role:rider` | `{ delivery_pin, expected_route_version? }` — verifies derived HMAC `delivery_pin` when customer is offline at gate → `customer_reached` (`throttle:10,1`, audits failures). |
| **New** | `POST /api/rider/route/stops/{seq}/unbatch-delayed` | `role:rider` | `{ order_id, expected_route_version, notes? }` — detaches delayed order (`> 10m` wait + holding picked-up food), removes stop without re-optimizing remaining stops (`route_version + 1`). |
| **New** | `POST /api/rider/batches/{batchId}/emergency` | `role:rider` | `{ type, notes, latitude?, longitude? }` — pauses batch (`paused_emergency`), sets `temporarily_unavailable`, alerts Admin, zero auto-penalty. |
| **Existing *(Adapter)*** | `GET /api/rider/deliveries/current`, `GET /api/rider/deliveries/available`, `POST /api/rider/deliveries/{orderId}/delivered`, `POST /api/rider/deliveries/{orderId}/fail` | `role:rider` | Kept compatible; `/delivered` and `/fail` validate `current_stop_seq` & `expected_route_version` and advance stop/batch. |
| **Changed** | `GET /api/customer/orders/{id}/tracking` | `auth` | Fixes `first_name`-only + no `plate_number` (R1); adds on-read `eta_at`, `stops_ahead_count`, `rider_location_masked` (R5). Customer Order Detail also exposes derived `delivery_pin` while `out_for_delivery`/`arrived`. |
| **New** | `GET /api/admin/dispatch/board`, `POST /api/admin/dispatch/assign`, `POST /api/admin/dispatch/deliveries/{orderId}/reassign` | `role:admin` | Triggers lazy expiry on board read; manual batch/order assignment, history-preserving reassignment via `active_order_key`, and audited re-sequencing. |

---

## 12. Step F — Role-by-Role UI/UX Specification

Follows [RESPONSIVE_GUIDE.md](file:///c:/xampp/htdocs/Salo_Final/docs/RESPONSIVE_GUIDE.md) (`320px+` mobile-first, `44×44px` touch targets, `16px+` mobile inputs, `100dvh`) and [FILIPINO_FIESTA_DESIGN_SYSTEM.md](file:///c:/xampp/htdocs/Salo_Final/docs/frontend/FILIPINO_FIESTA_DESIGN_SYSTEM.md) (`#FFFFFF`/`#171717` neutral surfaces, Fiesta Orange `#F36B2B` primary CTAs, semantic `--card-brand-*` summary cards, English UI with at most one brand greeting: *"Kain tayo — let's get it there!"*).

- **Rider:**
  - *Go Online:* Zone city dropdown + pre-flight checklist + `10-min` heartbeat indicator + **Go Offline After Current Trip** toggle + *(R5)* COD cash-on-hand meter (`₱X / ₱3,000 limit`).
  - *Batch Offer Sheet:* `45s` countdown, guaranteed `rider_compensation`, total km & est. time, total COD needed, locked `Stop 1..N` preview, **Decline** / **Accept Route**. (Also an **Urgent Unassigned Trips** section if an offer completed a full escalation cycle.)
  - *Active Route (`RiderActiveDeliveryPage` + `RiderMapPage`):* Single active stop card (`current_stop_seq`), collapsed read-only upcoming stops, 4-digit `pickup_code` modal at restaurant, SALO Connect call + fallback 4-digit `delivery_pin` entry at customer drop-off, per-order COD confirmation + POD photo, structured **Report Issue** / **Safety Emergency** sheet, and Trip Summary card.
- **Restaurant (`OwnerOrdersPage`):** Displays derived **`Pickup Code: 4829`** on accepted/ready `delivery` cards, `"Rider assigned"` / `"Rider at counter"` (`pickup_arrived_at`) indicator, and **Mark Ready** (`ready_at`).
- **Customer (`OrderDetailPage`):** Shows honest on-read batch ETA window (`R5`), `first_name` + `vehicle_type` only, masked GPS while rider is at upstream customer stops (`R5`), and **Delivery PIN: `XXXX`** card while `out_for_delivery`/`arrived` so offline customers at the gate can read the PIN to the rider.
- **Admin (`AdminDispatchPage` / `AdminOrdersPage`):** Needs Attention queue (expired offers, stalled `> 15m` pickups, `paused_emergency`, `failed` stops), Unassigned Orders batch builder, Live Active Trips with Reassign/Re-sequence modals, and Online Riders table with GPS age + *(R5)* COD cash-on-hand meter.

---

## 13. Step G — Business-Rule Alignment Check

- **Sub-Order Independence (§3.1–§3.6, §87 #2, #19):** Preserved 100%—every sub-order retains its own `orders`, `deliveries`, `delivery_fee`, `rider_compensation`, derived verification codes, `proof_photo`, and `cod_amount_collected`.
- **Delivery Fee ≠ Rider Earnings (§35, §87 #6):** Fixed by computing explicit `deliveries.rider_compensation` (`₱35.00` base + `₱8.00/km`, max `₱120.00`) and removing the `RiderFinanceService` / `RiderDeliveryService` fallback to `orders.delivery_fee`.
- **COD Rules (§36.1–§36.6, §87 #14, #18):** Exact centavo per-order confirmation, Admin-only remittance verification, and Phase R5 `₱3,000` cash-on-hand cap (enabled only after rider banner & remit flow verification).
- **Rider Safety & No Auto-Penalties (§10, §51, §56):** Emergency pause & failed stops never auto-deduct rider earnings; Admin reviews all incidents.
- **No Implicit Financial Mutations (§2.5, §87) & Audit Logs (§69):** Status changes never trigger automatic refunds/payouts; all dispatch, code-failure, unbatch, emergency, and reassignment events write `audit_logs`.

---

## 14. Step H — Staged Implementation Roadmap (R1–R5 & Follow-Up Tasks)

```mermaid
flowchart LR
    R1["R1: Foundations (No Schema Change)"] --> R2["R2: 1-Order System Route & Derived Codes"]
    R2 --> TestGate["Real-Rider Field Test Gate"]
    TestGate --> R3["R3: Multi-Order Batching (1-3, Ready-Only) & Lazy Offers"]
    R3 --> R4["R4: Admin Dispatch Board, Reassign & Emergency"]
    R4 --> R5["R5: Customer Batch ETAs, Masked GPS & COD Cap"]
```

> [!IMPORTANT]
> **Field-Test Gate:** **Phase R3 (`Multi-Order Batching`) must NOT start until Phases R1 and R2 have been tested with real riders.**

### Phase R1 — Foundations (NO New Table, NO Schema Change)
- **Scope:** Mandatory coordinates on new restaurant apps, branches, and new/updated customer addresses; block `accepting_orders = 1` without coords; legacy `NULL` customer address checkout pin prompt + city/barangay center solo-dispatch fallback; `zone_city_id` + `10-min` sliding TTL on cached rider availability; `RiderCompensationCalculator` (`deliveries.rider_compensation` snapshot, removing `delivery_fee` fallback); fix `RiderTrackingService` privacy leak (`first_name` only, no `plate_number`); hide `useDeliverySimulation` outside `import.meta.env.DEV`; seed R1 `platform_settings` keys (`riders.*`, `dispatch.enforce_rider_schedule`) + `config/salo.php` defaults.
- **Schema Changes:** **None.**

### Phase R2 — Single-Order System Route & Stop State Machine
- **Scope:** Create `delivery_batches` table, add `deliveries` sequence/arrival/active-key columns (`uk_deliveries_active_order`), and add `orders.ready_at`; implement `RoutePlannerService` (1-order route + on-read ETAs using `routing.road_factor = 1.35`), `/api/rider/route/*`, derived HMAC `pickup_code` (restaurant display + rider verify, `throttle:10,1` + audit) and derived HMAC `delivery_pin` (customer order page + rider offline-gate verify, `throttle:10,1` + audit), and unified stop-runner UI on `RiderActiveDeliveryPage` / `RiderMapPage` + backward-compatible `/api/rider/deliveries/current` adapter.
- **Schema Changes *(Requires Approval)*:** `delivery_batches`, `deliveries` columns + `active_order_key`, `orders.ready_at`.

### Phase R3 — Multi-Order Batching (`1–3`, `Ready`-Only), Exact Optimizer & Lazy Offers
- **Scope:** *Starts only after R1 + R2 real-rider testing.* Build `BatchBuilderService` (`1–3` `ready`-only orders, vehicle caps `3/2/1`, `90s` Multi-Cart `checkout_id` hold, solo flag for fallback-coord orders), exact precedence-constrained `RoutePlannerService` (`≤ 90` permutations, post-accept order lock), `DispatchOfferService` (dispatch triggers, scoring formula, `45s` **lazy expiry** on read/accept/decline + 1-min backup sweep, Urgent Unassigned Trips fallback), kitchen-delay unbatch (`> 10m` wait), and multi-order pickup/COD UI.
- **Schema Changes:** None beyond R2.

### Phase R4 — Admin Dispatch Board, Reassignment, Emergency Pause & Stalled Alerts
- **Scope:** `AdminDispatchController` / `AdminDispatchService` (`/board`, `/assign`, history-preserving `/deliveries/{orderId}/reassign`), `/api/rider/batches/{id}/emergency`, `15-min` stalled-pickup Admin alerts, and Admin Dispatch Board UI.
- **Schema Changes:** None beyond R2.

### Phase R5 — Customer Batch ETAs, Masked Rider GPS & COD Cash-on-Hand Cap
- **Scope:** Expose on-read batch ETAs (`eta_at`, `stops_ahead_count`) and masked upstream customer GPS (`rider_location_masked = true`) in `RiderTrackingService` + `OrderDetailPage`; enable `riders.max_cod_cash_on_hand` (`₱3,000.00` default) in `DispatchOfferService` **only after** verifying the Rider COD cap banner and remit flow.
- **Schema Changes:** None.

### Separate Follow-Up Tasks (Outside `R1–R5`)
1. **`delivered → completed` Lifecycle (`D10` / `Q6`):** Customer **"Confirm Order Received"** button (`POST /api/customer/orders/{id}/confirm-received`) + dispute-safe `24h` scheduled auto-completion command + parent `checkouts` completion derivation + updating [ORDER_COMPLETION.md](file:///c:/xampp/htdocs/Salo_Final/docs/ORDER_COMPLETION.md).
2. **Pre-Launch Map Hardening (`Q8`):** Bundle `leaflet` via `npm` (removing runtime `unpkg.com` dependency) and review public OSRM / Nominatim usage limits and caching before real-rider launch.
