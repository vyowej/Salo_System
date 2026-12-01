# SALO — Rider Delivery Operations, Batching & System-Generated Route Plan

**Document Status:** Proposed Architecture & Operational Plan (PLANNING ONLY — Awaiting Approval)  
**Date:** 2026-12-01  
**Authoritative References:** [SALO_DEVELOPMENT_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_DEVELOPMENT_RULES.md), [SALO_BUSINESS_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_BUSINESS_RULES.md), [RIDER_SIDE.md](file:///c:/xampp/htdocs/Salo_Final/documentation/requirements/RIDER_SIDE.md), [DELIVERY.md](file:///c:/xampp/htdocs/Salo_Final/docs/DELIVERY.md), [salo_db.sql](file:///c:/xampp/htdocs/Salo_Final/database/salo_db.sql)  
**Timezone & Currency:** `Asia/Manila` (`+08:00`) · Philippine Peso (`PHP` / `₱`, integer centavos via `Money`)

---

## Table of Contents

1. [Executive Decision Table](#1-executive-decision-table)
2. [Questions for Product Owner (Max 10)](#2-questions-for-product-owner-max-10)
3. [Explicit Approval Checklist Before Implementation](#3-explicit-approval-checklist-before-implementation)
4. [Existing Files & Documentation Requiring Updates](#4-existing-files--documentation-requiring-updates)
5. [Context Verification (Repo Truth vs. Initial Assumptions)](#5-context-verification-repo-truth-vs-initial-assumptions)
6. [Step A — Current-State Audit (Read-Only)](#6-step-a--current-state-audit-read-only)
7. [Step B — Operating Model Evaluation & Recommendation (Q1)](#7-step-b--operating-model-evaluation--recommendation-q1)
8. [Step C — Multi-Order Delivery & Batching Rules (Q2)](#8-step-c--multi-order-delivery--batching-rules-q2)
9. [Step D — System-Generated Route Design (Q3)](#9-step-d--system-generated-route-design-q3)
10. [Step E — Status Model, State Machines & API Surface](#10-step-e--status-model-state-machines--api-surface)
11. [Step F — Role-by-Role UI/UX Specification](#11-step-f--role-by-role-uiux-specification)
12. [Step G — Business-Rule Alignment Check](#12-step-g--business-rule-alignment-check)
13. [Step H — Phased Implementation Roadmap (R1–R5)](#13-step-h--phased-implementation-roadmap-r1r5)

---

## 1. Executive Decision Table

Reply `"ok"` to adopt all recommended defaults below, or override specific `D#` IDs. Every recommended default is self-consistent across schema, API, UI, and business rules.

| ID | Decision Topic | Options Evaluated | Recommended Default | Impact if Chosen Differently |
|---|---|---|---|---|
| **D1** | **Rider Operating & Dispatch Model (Q1)** | **A:** Fixed per restaurant · **B:** Free pick (current) · **C:** Zone free pick · **D:** 1-order auto-dispatch · **E:** Hybrid zone pool + atomic batch/route offer + Admin fallback | **Option E (Hybrid Atomic Batch Dispatch):** Rider goes online in an active city/zone; backend builds a 1–3 order batch + fixed stop sequence and offers the **entire batch** to the best rider (`45s` timer); auto-escalates to next rider on decline/expiry, then alerts Admin for manual assignment. | Choosing **B/C** lets riders cherry-pick orders and prevents reliable multi-order batching; choosing **A** wastes scarce riders when a restaurant has slow hours. |
| **D2** | **Max Batch Size & Eligibility (Q2)** | `1` (no batching) · `2` orders · `3` orders (`≤ 6` stops) · `4+` orders | **Max `3` orders (`≤ 6` stops) for motorcycles; `2` orders for e-bike/e-scooter/bicycle; `1` order for walking** (`ADMIN-CONFIGURABLE`). Eligible orders: `order_type = 'delivery'` in `preparing` (within estimated ready window) or `ready`. | Raising above `3` increases hot-food waiting time and COD risk; restricting eligibility strictly to `ready` reduces multi-restaurant batch pairing opportunities. |
| **D3** | **Mid-Trip Dynamic Order Insertion** | **A:** Lock batch once accepted · **B:** Allow adding new orders mid-trip | **Option A (Lock batch once accepted — no mid-trip insertion in Phase 1):** Once a rider accepts a batch, no extra orders are injected into that trip (only cancellations/removals or Admin intervention can alter it). | Allowing mid-trip insertion (**B**) surprises riders while driving, shifts customer ETAs upward after commitment, and complicates COD cap checks. |
| **D4** | **Route Optimization Engine (Q3)** | **A:** Exact precedence-constrained permutation search · **B:** Nearest-neighbor + 2-opt heuristic | **Option A (Exact Search with Freshness Pruning):** Evaluate all valid pickup-before-dropoff permutations (`1` for 1 order, `6` for 2 orders, `90` for 3 orders — `< 0.2 ms` in PHP), pruning any route violating max restaurant wait (`10 min`), max time-in-bag (`25 min`), or max detour (`12 min`). | Heuristics (**B**) save zero meaningful CPU at `≤ 6` stops and can miss optimal interleaved routes (`P1 → P2 → D1 → D2`) or violate precedence if 2-opt swaps are buggy. |
| **D5** | **Distance & Travel-Time Source** | **A:** Haversine × configurable road factor (`1.35`) · **B:** Self-hosted OSRM · **C:** Paid Directions API | **Option A for Backend Dispatch/Optimization + External Maps Deep-Link for Turn-by-Turn:** Pure PHP Haversine (`DeliveryFeeCalculator::haversineMeters`) × `1.35` road factor + vehicle speed tiers on XAMPP; keep existing browser OSM/Leaflet preview on `RiderMapPage` with graceful offline fallback when OSRM/tiles fail. | **B** requires running an external OSRM daemon outside standard XAMPP; **C** requires billing, API keys, and explicit approval under [SALO_DEVELOPMENT_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_DEVELOPMENT_RULES.md) §2.1. |
| **D6** | **Route & Batch Persistence Schema** | **Opt 1:** Columns on `deliveries` only (0 new tables) · **Opt 2:** 1 `delivery_batches` header table + sequence/arrival columns on `deliveries` · **Opt 3:** `delivery_batches` + `delivery_batch_stops` + `deliveries` (2 new tables) | **Option 2 (1 Minimal `delivery_batches` Table + Columns on `deliveries`):** Adds **one** normalized header table (`delivery_batches`) for atomic `lockForUpdate()`, `route_version`, and offer timer, plus `batch_id`, `pickup_seq`, `dropoff_seq`, `pickup_arrived_at`, `pickup_eta_at`, `dropoff_eta_at`, and generated `active_order_key` on `deliveries`. Zero separate stops table. | **Opt 1** duplicates `route_version` and `offer_expires_at` across rows (3NF anomaly) and lacks a single parent lock row; **Opt 3** adds an unnecessary join table for `≤ 6` deterministic stops. |
| **D7** | **Reassignment & `uk_deliveries_order`** | **A:** Overwrite `deliveries.rider_id` in place · **B:** Replace `uk_deliveries_order` with generated `active_order_key` unique index | **Option B (Generated `active_order_key` Unique Constraint):** Mirror `user_addresses.default_user_key` in `salo_db.sql`: `IF(delivery_status IN ('cancelled','failed'), NULL, order_id) STORED UNIQUE`. Terminal failed/cancelled attempts remain intact for rider history & audit while reassigned orders get a clean new `deliveries` row. | **Option A** overwrites the previous rider's `delivery_id` row, losing historical failed/abandoned attempt rows on `RiderHistoryPage` and violating [SALO_BUSINESS_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_BUSINESS_RULES.md) §56. |
| **D8** | **Restaurant Pickup Verification** | **A:** Tap button only (current) · **B:** 4-digit random `pickup_code` on `orders` verified at pickup · **C:** Mandatory pickup photo | **Option B (4-Digit Random `orders.pickup_code`):** Generated via CSPRNG (`random_int(0, 9999)`) when restaurant accepts a `delivery` order; shown to Restaurant Staff on the order card/slip, never shown to the Rider—Rider enters the 4 digits at pickup to transition `accepted → picked_up`. | **A** lets riders tap "Picked Up" remotely or grab the wrong bag during multi-order pickups; **C** adds heavy file-upload friction at noisy counters. |
| **D9** | **Rider Stop Deviation Policy** | **A:** Strict lock; only Admin or structured "Report Issue" can skip/reorder · **B:** Rider can freely reorder stops | **Option A (Strict System Sequence):** Only the current active stop (`current_stop_seq`) exposes action buttons. Rider cannot reorder stops; if blocked (e.g., restaurant delay `> 10 min`, road closure, emergency), rider submits a structured **Report Stop Issue** request which either triggers system re-sequencing (with audit log) or escalates to Admin. | **Option B** defeats system route planning, invalidates customer ETAs, and breaks hot-food freshness guarantees. |
| **D10** | **`delivered → completed` Lifecycle** | **A:** Auto-complete immediately on `delivered` · **B:** Customer confirm button + configurable post-delivery settlement window (`24h`) when no open dispute | **Option B:** Allow customer `POST /api/customer/orders/{id}/confirm-received` immediately after `delivered`, plus scheduled promotion to `completed` after `orders.auto_complete_after_delivery_hours` (`24h` default, `ADMIN-CONFIGURABLE`) **only if** no open dispute/support case exists and payment is `paid`. | **A** closes the order before the customer can inspect the food ([SALO_BUSINESS_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_BUSINESS_RULES.md) §52); leaving `completed` permanently `NULL` leaves parent `checkouts` unresolved forever. |
| **D11** | **Rider Earnings Formula Snapshot** | **A:** Keep current fallback (`rider_compensation == 0 ? delivery_fee : rider_compensation`) · **B:** Compute & snapshot explicit `deliveries.rider_compensation` from configurable formula | **Option B:** Compute authoritative `deliveries.rider_compensation` in centavos at assignment/delivery using `platform_settings` (`riders.base_pay = ₱35.00` up to `2.0 km` + `riders.per_extra_km_pay = ₱8.00/km`, capped or independent of customer `delivery_fee`), fixing the current code fallback that equates `delivery_fee` with rider pay. | Keeping **A** directly violates [SALO_BUSINESS_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_BUSINESS_RULES.md) §35 (*"The customer delivery fee is not automatically equal to rider earnings"*). |
| **D12** | **Max COD Cash-on-Hand Limit** | **A:** Unlimited COD accumulation · **B:** Hard cap (`₱3,000.00` default) on unconfirmed COD (`pending` + `submitted`) + incoming batch COD | **Option B (`₱3,000.00` Default Cap, `ADMIN-CONFIGURABLE`):** Dispatch skips COD batches for riders whose `(unremitted_cod + batch_cod) > max_cod_cash_on_hand` (prepaid online orders remain eligible once online payments are enabled). | **A** exposes a student/small-scale platform to multi-thousand-peso cash loss from a single unremitted rider shift. |

---

## 2. Questions for Product Owner (Max 10)

Only policy decisions that cannot be deduced purely from existing code are listed below, each paired with our concrete recommendation:

1. **Shift Enforcement Gate (`HARD` vs. `SOFT`):** Should a rider be blocked from clicking **Go Online** outside their approved `available_days` / `preferred_shifts` in `riders`, or allowed to go online anytime while scheduled riders get dispatch priority?  
   - *Recommended:* **Admin-configurable (`dispatch.enforce_rider_schedule = false` in Phase R1/R2 for easy solo testing; `true` in production)**, giving priority score bonus (`+15 pts`) to on-schedule riders when `false`.
2. **Coordinate Requirement on Customer Addresses & Restaurant Onboarding:** Currently `StoreCustomerAddressRequest`, `SubmitRestaurantApplicationRequest`, and `StoreBranchRequest` allow `latitude`/`longitude` to be `NULL`. May we require map-pin coordinates on **all new** restaurant locations and customer delivery addresses (while keeping a barangay/city centroid fallback for legacy rows)?  
   - *Recommended:* **Yes** — require `latitude` & `longitude` on new restaurant/branch submissions and new customer delivery addresses, with an edit-address prompt at checkout if a legacy saved address has `NULL` coordinates.
3. **Drop-Off Completion Without In-App Call (Offline Gate Customer):** Today `RiderDeliveryService::markDelivered()` hard-requires `orders.order_status === 'customer_reached'`, which is set **only** when the customer answers a SALO Connect browser call (`OrderConnectService::respondToCall`). If a COD customer meets the rider at the gate with cash in hand (phone indoors/offline), how should the rider complete delivery?  
   - *Recommended:* **Add a 4-digit `delivery_pin` shown on the Customer's Order Detail screen / SMS-free receipt view OR allow `arrived → delivered` when mandatory Proof-of-Delivery photo + exact COD collection (or customer PIN) is submitted**, while keeping the 3-strike SALO Connect call protection mandatory before any *unreachable cancellation*.
4. **Preparing-Stage Batching Window:** Should the dispatcher include `preparing` orders right away (using a configurable default prep estimate, e.g., `15 min`) or wait until the restaurant clicks `ready` in the MVP slice?  
   - *Recommended:* **Phase R2 starts with `ready` orders only**; **Phase R3 enables `preparing` + `ready` pairing** once restaurants have optional `estimated_prep_minutes` (default `15 min`).
5. **Fallback When All Online Riders Decline or Time Out:** After a batch offer cycles through all eligible online riders in the zone without acceptance, should it stay strictly in the **Admin Manual Dispatch Queue** or become claimable in an **"Unclaimed Urgent Batches"** rider tab (still as a locked batch + route, never split by rider)?  
   - *Recommended:* **Alert Admin immediately AND surface the whole locked batch in an "Urgent Unassigned Trips" rider section after 1 full cycle** (`dispatch.allow_urgent_pool_fallback = true`), preserving the exact system route so orders do not go cold if Admin is away from the desk.
6. **Delivery `delivered → completed` Auto-Completion Window:** Under [SALO_DEVELOPMENT_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_DEVELOPMENT_RULES.md) §14.4 #9, timed auto-completion requires explicit policy approval and dispute safeguards. Do you approve auto-transitioning `delivered → completed` `24 hours` after `delivered_at` when no support/dispute case is open, alongside an immediate Customer **"Order Received"** button?  
   - *Recommended:* **Yes** (`24 hours` default in `platform_settings`, paused automatically if a customer dispute or support ticket references `order_id`).
7. **Rider Availability Storage (Cache TTL vs. `riders` Column):** Today `RiderService` uses `Cache::forever("rider:availability:{rider_id}")`, meaning a rider who closes their browser stays `"online"` forever. Should we keep availability in Laravel Cache with a **heartbeat TTL (`10 min`, refreshed by GPS/dashboard pings)** or add `availability_status` + `active_zone_city_id` columns on `riders`?  
   - *Recommended:* **Keep ephemeral heartbeat/online state in Laravel Cache with a `10-minute` sliding TTL** (matching your preference against extra DB churn for ephemeral state), and auto-expire stale riders to `offline` when they have no active batch.
8. **Leaflet Packaging & Browser OSRM/Nominatim Calls:** Today `src/services/leafletLoader.js` injects Leaflet `1.9.4` from `unpkg.com` at runtime and `src/services/geocodingService.js` calls `nominatim.openstreetmap.org` and `router.project-osrm.org` from the browser. Do you want to keep this zero-key setup as-is (with strict Haversine polyline fallback when offline) or bundle `leaflet` via `npm`?  
   - *Recommended:* **Keep existing zero-key OpenStreetMap + Haversine fallback for Phase R1–R3** (zero new `npm` dependencies), or approve `npm install leaflet@1.9.4` later if offline local XAMPP demos without internet are needed.

---

## 3. Explicit Approval Checklist Before Implementation

Per [SALO_DEVELOPMENT_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_DEVELOPMENT_RULES.md) §§1.1, 2.1, 5.2, 7.2, and 20, **none** of the items below have been executed in this planning task. Explicit approval is required before coding each phase:

1. **Database Schema Changes ([SALO_DEVELOPMENT_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_DEVELOPMENT_RULES.md) §7.2):**
   - Creating table `delivery_batches` (15 columns, Option 2 in [Step D §9.2](#99-storage-persistence-options--minimal-sql-proposal)).
   - Altering `deliveries` to add `batch_id`, `pickup_seq`, `dropoff_seq`, `pickup_arrived_at`, `pickup_verified_at`, `pickup_eta_at`, `dropoff_eta_at`, and replacing `uk_deliveries_order (order_id)` with generated `active_order_key` + `uk_deliveries_active_order (active_order_key)` so reassigned orders preserve failed/cancelled attempt rows.
   - Altering `orders` to add `pickup_code CHAR(4) NULL` (and `ready_at TIMESTAMP NULL` so kitchen readiness and wait times have authoritative timestamps).
   - Seeding new policy keys into `platform_settings` (`dispatch.*`, `routing.*`, `riders.*`).
2. **Business & Lifecycle Policy Approvals:**
   - Approving timed `delivered → completed` transition (`24h` post-delivery when dispute-free, [SALO_DEVELOPMENT_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_DEVELOPMENT_RULES.md) §14.4 #9).
   - Updating [SALO_BUSINESS_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_BUSINESS_RULES.md) §36.1 wording so that even when **one** rider delivers multiple COD sub-orders to the same customer, the rider confirms collection **per sub-order** (while viewing the combined convenience total) rather than a single merged confirmation button, keeping partial-refusal accounting unambiguous.
3. **External Services / Network Calls ([SALO_DEVELOPMENT_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_DEVELOPMENT_RULES.md) §2.1 #12):**
   - **No new external APIs or paid services are proposed.** Backend route optimization and ETA calculation use **100% local PHP Haversine + road-factor math** with zero external network dependency.
   - Confirming continued approval of existing client-side OpenStreetMap tile rendering (`tile.openstreetmap.org`), Nominatim place search (`nominatim.openstreetmap.org`), and OSRM visual polyline preview (`router.project-osrm.org`) already present in [geocodingService.js](file:///c:/xampp/htdocs/Salo_Final/src/services/geocodingService.js) and [leafletLoader.js](file:///c:/xampp/htdocs/Salo_Final/src/services/leafletLoader.js), plus external navigation deep-links (`https://www.google.com/maps/dir/...` / `geo:` URI opened in the rider's device browser/maps app — zero API key, zero SDK).
4. **Packages (`npm` / `composer`):**
   - **None required (`0` new Composer packages, `0` new npm packages).** All routing, permutation optimization, locking, and UI components are custom-built on the existing React 19 + Laravel 13 stack.
5. **Environment Keys (`.env` / `.env.example` / `config/salo.php`):**
   - Optional fallback defaults in `config/salo.php` (`SALO_DISPATCH_OFFER_TIMEOUT_SECONDS=45`, `SALO_ROUTE_ROAD_FACTOR=1.35`, `SALO_RIDER_MAX_COD_HAND=3000.00`, `SALO_RIDER_ONLINE_TTL_SECONDS=600`), with live runtime values stored in `platform_settings`.
6. **XAMPP / `php.ini` / Apache / Local Processes:**
   - **No `php.ini` or Apache changes required.**
   - Offer-timeout escalation and stuck-delivery sweeps use the **existing** Laravel Queue (`npm run dev:queue`) and Scheduler (`npm run dev:scheduler`) already configured in `package.json` for SALO Connect and Reservation automation.

---

## 4. Existing Files & Documentation Requiring Updates

When Phases R1–R5 are implemented, the following documentation and baseline files must be updated to stay synchronized with code ([SALO_DEVELOPMENT_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_DEVELOPMENT_RULES.md) §20):

| File | Required Updates During Implementation |
|---|---|
| [DELIVERY.md](file:///c:/xampp/htdocs/Salo_Final/docs/DELIVERY.md) | Replace Step 9b single-delivery / free-pick rules with Hybrid Batch Dispatch, `delivery_batches`, stop sequence execution, 4-digit `pickup_code`, COD cash-on-hand cap, and Admin reassignment. |
| [ORDER_COMPLETION.md](file:///c:/xampp/htdocs/Salo_Final/docs/ORDER_COMPLETION.md) | Document the `delivered → completed` transition for `delivery` orders (customer confirmation + dispute-safe auto-completion window) and parent `checkouts` completion derivation. |
| [RESTAURANT_ORDERS.md](file:///c:/xampp/htdocs/Salo_Final/docs/RESTAURANT_ORDERS.md) | Add `orders.pickup_code` display rules for `Manager` / `Order Handler` / `Order Staff`, `ready_at` timestamp, rider-assigned/arrived indicators, and `preparing`-stage dispatch behavior. |
| [CHECKOUT_ORDERS.md](file:///c:/xampp/htdocs/Salo_Final/docs/CHECKOUT_ORDERS.md) | Document mandatory customer delivery coordinates on new addresses, sibling sub-order batching preference (`checkout_id`), and per-order delivery fee invariance inside batches. |
| [NOTIFICATIONS.md](file:///c:/xampp/htdocs/Salo_Final/docs/NOTIFICATIONS.md) | Register new notification event codes (`rider_batch_offered`, `rider_batch_expired`, `rider_arrived_pickup`, `delivery_reassigned`, `admin_dispatch_escalation`). |
| [API_CONTRACT.md](file:///c:/xampp/htdocs/Salo_Final/docs/API_CONTRACT.md) | Add `/api/rider/batches/*`, `/api/rider/route/*`, `/api/admin/dispatch/*`, and updated `/api/customer/orders/{id}/tracking` contracts. |
| [RIDER_SIDE.md](file:///c:/xampp/htdocs/Salo_Final/documentation/requirements/RIDER_SIDE.md) | Align §4–§10 functional specs with concrete batch limits, `pickup_code` verification, and system-locked stop sequences. |
| [SALO_BUSINESS_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_BUSINESS_RULES.md) | Clarify §36.1 per-sub-order COD confirmation UX within a batch, add §35 concrete rider base+distance compensation formula, and document COD cash-on-hand cap in §36.5. |
| [salo_db.sql](file:///c:/xampp/htdocs/Salo_Final/database/salo_db.sql) | Reflect approved `delivery_batches` table and `deliveries` / `orders` column & unique-key updates once migrations are approved. |

---

## 5. Context Verification (Repo Truth vs. Initial Assumptions)

Every assumption in Prompt Section 2 was cross-checked directly against the repository source code, migrations, and documentation:

| # | Initial Assumption | Repo Verification Status | Exact Codebase Truth (Verified Paths & Commits) |
|---|---|---|---|
| **1** | Stack: React + Vite, Laravel, MySQL (`salo_db`; `salo_test`), XAMPP, REST+JSON, cookie-session auth; public images on Google Drive, private docs local. | **Mostly Confirmed — 2 Important Nuances** | React `19.3` + Vite `8.3` ([package.json](file:///c:/xampp/htdocs/Salo_Final/package.json)), Laravel `13.17` on PHP `8.3` ([composer.json](file:///c:/xampp/htdocs/Salo_Final/backend/composer.json)), cookie-session auth (`auth` + custom `role:*` middleware). **Nuance 1:** **Laravel Reverb** (`laravel/reverb`, `laravel-echo`, `pusher-js`) + DB queue (`jobs` table) are installed and active for SALO Connect real-time events. **Nuance 2:** Per [SALO_DEVELOPMENT_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_DEVELOPMENT_RULES.md) §16.1 and [RiderDeliveryService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Riders/Services/RiderDeliveryService.php#L722-L735), **private** delivery confirmation photos (`StoragePurpose::DELIVERY_CONFIRMATION`), application docs, branch permits, and support attachments also support Google Drive (with local fallback), streamed strictly through authenticated backend routes. |
| **2** | One order = one restaurant; 3 restaurants = 3 orders under 1 checkout; separate address snapshot, fee, rider, COD. | **Confirmed + Multi-Address Refinement** | `checkouts` (`1`) → `orders` (`N`). In [CartPage.jsx](file:///c:/xampp/htdocs/Salo_Final/src/features/customer/pages/CartPage.jsx#L446-L460) and [CheckoutService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Orders/Services/CheckoutService.php#L229-L238), Multi-Cart actually splits groups by `(restaurant_id, fulfillment, address_id)`. Thus 3 restaurants = 3 `orders`, **and** 1 restaurant split across 2 delivery addresses in Multi-Cart also creates **2 separate `orders`** under the same `checkout_id`. Each `orders` row gets its own `payments` (`cash`/`pending`) + `payment_allocations` row. |
| **3** | Step 9b: `approved → active`; Go Online in Cache; first-come Available list; `accept \| picked-up \| delivered`; `uk_deliveries_order → 409`; 1 unfinished delivery; self/restaurant block; exact COD; first name only. | **Confirmed — Plus SALO Connect Gate Added Later** | All Step 9b rules exist in [RiderDeliveryService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Riders/Services/RiderDeliveryService.php) and [RiderService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Riders/Services/RiderService.php). **Crucial change since Step 9b:** Migration [2026_11_30_000001_add_salo_connect_columns_to_orders_and_users_table.php](file:///c:/xampp/htdocs/Salo_Final/backend/database/migrations/2026_11_30_000001_add_salo_connect_columns_to_orders_and_users_table.php) added `arrived` and `customer_reached` to `orders.order_status`. `RiderDeliveryService::markDelivered()` (line 758) **now rejects `out_for_delivery` with `409`** and requires `order_status === 'customer_reached'`! Also, **privacy bug found:** [RiderTrackingService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Locations/Services/RiderTrackingService.php#L276-L279) currently leaks `rider_last_name` and `plate_number` on `GET /api/customer/orders/{id}/tracking` (whereas `CustomerOrderService` and `ReceiptService` expose `first_name` only). |
| **4** | Rider Completion items (audit `55e46b9`): `RiderSchedulePage`, decline marker in Cache, auto-refresh on `RiderDeliveriesPage`, `RiderMapPage`. | **Corrected Commit Ref & Storage Detail** | Commit `55e46b9` is actually promo-limit work; rider completion landed in `e202980`, `cc5bb60`, `580d18d`, and `6dcfe73`. **All 4 features are built**, with one upgrade: offer decline was migrated **out of Cache into MySQL** table `rider_delivery_declines` (`580d18d`, `uk_rider_delivery_declines_rider_order`). `RiderSchedulePage` is wired to `/api/rider/schedule` + `rider_schedule_change_requests`; `RiderDeliveriesPage` auto-refreshes every `15s`; `RiderMapPage` renders Leaflet/OSM + OSRM route + SALO Connect + a `useDeliverySimulation` dev simulator. |
| **5** | Order status flow: `Pending → Accepted/Rejected → Preparing → Ready → Out for Delivery / Delivered`. | **Corrected — 12 ENUM Values Today** | `orders.order_status` is now `ENUM('pending','accepted','preparing','ready','out_for_delivery','arrived','customer_reached','delivered','completed','cancelled','failed','rejected')`. Live delivery path is `pending → accepted → preparing → ready → out_for_delivery → arrived → customer_reached → delivered` (or `failed` / `cancelled`). |
| **6** | Delivery fee is flat (`salo.orders.flat_delivery_fee`); fee ≠ rider earnings; COD ≠ income. | **Corrected — Upgraded to Distance Fee; Live Earnings Bug Found** | Commit `984ffc1` upgraded checkout fees to **Haversine base-plus-distance** in [DeliveryFeeCalculator.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Orders/Services/DeliveryFeeCalculator.php) (`₱49.00` base up to `2.0 km`, `+₱10.00/km` rounded up, `₱150.00` max, `base_fee` fallback if coords missing). **Bug found:** `deliveries.rider_compensation` is never written (`0.00`), so [RiderFinanceService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Riders/Services/RiderFinanceService.php#L42) and [RiderDeliveryService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Riders/Services/RiderDeliveryService.php#L350-L352) fall back to `o.delivery_fee` as rider earnings! |
| **7** | Open items from Step 9b: failed delivery, admin reassignment, rider never picks up, POD, `delivered → completed`, rider earnings, admin COD remittance confirmation. | **4 Built / Partially Built; 3 Still Open** | **Built:** Failed delivery (`POST /api/rider/deliveries/{orderId}/fail` + unreachable auto-cancel), Proof of Delivery (`proof_photo`, `recipient_name`, GPS, auth streaming), COD remittance submit & Admin verify (`POST /api/rider/finance/remit`, `POST /api/admin/finance/cod-remittances/{deliveryId}/verify`). **Partially built:** Rider earnings (UI exists, compensation formula missing), Failed-delivery Admin resolution (no post-fail workflow). **Still completely open:** Admin reassignment, Rider never picks up (stalled accepted order), and `delivered → completed` for delivery orders. |

---

## 6. Step A — Current-State Audit (Read-Only)

### 6.1 Everything That Exists Today for Riders & Deliveries

#### A) Backend Routes ([api.php](file:///c:/xampp/htdocs/Salo_Final/backend/routes/api.php))

| Prefix & Middleware | Endpoints | Controller & Service |
|---|---|---|
| `/api/rider` (`auth`) | `POST /applications`, `GET /applications/current`, `POST /applications/{id}/documents` | [RiderApplicationController.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Riders/Controllers/RiderApplicationController.php) → [RiderApplicationService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Riders/Services/RiderApplicationService.php) |
| `/api/rider` (`auth`, `role:rider`) | `GET /dashboard`, `GET /profile`, `PATCH /profile`, `POST /profile/photo`, `DELETE /profile/photo`, `PATCH /availability` | [RiderController.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Riders/Controllers/RiderController.php) → [RiderService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Riders/Services/RiderService.php) |
| `/api/rider` (`auth`, `role:rider`) | `POST /location` | [TrackingController.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Locations/Controllers/TrackingController.php) → [RiderTrackingService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Locations/Services/RiderTrackingService.php) |
| `/api/rider` (`auth`, `role:rider`) | `GET /schedule`, `POST /schedule/requests`, `POST /schedule/requests/{id}/cancel` | [RiderScheduleController.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Riders/Controllers/RiderScheduleController.php) → [RiderScheduleService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Riders/Services/RiderScheduleService.php) |
| `/api/rider` (`auth`, `role:rider`) | `GET /deliveries/available`, `GET /deliveries/current`, `GET /deliveries/history`, `POST /deliveries/{orderId}/accept`, `POST /deliveries/{orderId}/decline` (`throttle:60,1`), `POST /deliveries/{orderId}/picked-up`, `POST /deliveries/{orderId}/delivered`, `POST /deliveries/{orderId}/fail`, `GET /deliveries/{orderId}/proof`, `GET /deliveries/{orderId}/receipt` | [RiderDeliveryController.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Riders/Controllers/RiderDeliveryController.php) → [RiderDeliveryService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Riders/Services/RiderDeliveryService.php) & [ReceiptService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Orders/Services/ReceiptService.php) |
| `/api/rider` (`auth`, `role:rider`) | `GET /orders/{id}`, `POST /orders/{id}/arrive`, `POST /orders/{id}/call/start`, `POST /orders/{id}/deliver` *(alias to `markDelivered`)* | [RiderConnectController.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Connect/Controllers/RiderConnectController.php) → [OrderConnectService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Connect/Services/OrderConnectService.php) |
| `/api/rider` (`auth`, `role:rider`) | `GET /finance`, `POST /finance/remit`, `GET /reviews`, `GET\|POST /support/tickets`, `GET\|PATCH /support/tickets/{id}` | [RiderFinanceController.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Riders/Controllers/RiderFinanceController.php), [RiderReviewController.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Reviews/Controllers/RiderReviewController.php), [RiderSupportController.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Riders/Controllers/RiderSupportController.php) |
| `/api/customer` (`auth`) | `GET /orders/{id}/tracking`, `GET /orders/{id}/delivery-proof`, `POST /orders/{id}/call/respond`, `POST /orders/{id}/reviews/rider` | [TrackingController.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Locations/Controllers/TrackingController.php), [RiderDeliveryController.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Riders/Controllers/RiderDeliveryController.php), [CustomerConnectController.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Connect/Controllers/CustomerConnectController.php) |
| `/api/admin` (`auth`, `role:admin`) | `GET /riders`, `POST /riders/{id}/activate`, `PATCH /riders/{id}/status`, `GET\|PATCH /riders/{id}/schedule`, `GET\|POST /rider-schedule-requests/*`, `GET /orders/{id}/tracking`, `GET /orders/{id}/delivery-proof`, `POST /finance/cod-remittances/{deliveryId}/verify` | [AdminOrderController.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Admin/Controllers/AdminOrderController.php), [AdminRiderScheduleController.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Admin/Controllers/AdminRiderScheduleController.php), [AdminFinanceService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Admin/Services/AdminFinanceService.php) |

#### B) Database Tables & Columns ([salo_db.sql](file:///c:/xampp/htdocs/Salo_Final/database/salo_db.sql) + Migrations)

- **`riders`:** `rider_id`, `user_id` (`uk_riders_user`), `vehicle_type` (`motorcycle`, `bicycle`, `e_bike`, `e_scooter`, `walking`), vehicle fields + check constraints, `emergency_contact_*`, `base_city_id` (FK `cities`), `preferred_hubs`, `profile_photo`, `preferred_shifts` (`SET`), `available_days` (`SET`), `schedule_effective_date`, `rider_status` (`pending`, `approved`, `rejected`, `active`, `inactive`, `suspended`), `approved_at`.
- **`deliveries`:** `delivery_id`, `order_id` (`uk_deliveries_order`), `rider_id` (nullable FK `riders`), `delivery_status` (`ENUM('pending_assignment','offered','accepted','picked_up','in_transit','delivered','failed','cancelled')`), `rider_compensation`, `cod_amount_collected`, `cod_collected_at`, `cod_remittance_status` (`not_applicable`, `pending`, `submitted`, `confirmed`, `discrepancy`), `cod_remitted_at`, `cod_confirmed_by`, `assigned_at`, `accepted_at`, `picked_up_at`, `delivered_at`, `failed_at`, `failure_reason`, `proof_photo`, `recipient_name`, `proof_captured_at`, `proof_latitude`, `proof_longitude`, `delivery_notes`. *(Note: `in_transit` exists in the ENUM and in `RiderTrackingService::ACTIVE_DELIVERY_STATUSES`, but `RiderDeliveryService` never writes `in_transit` today—only `accepted → picked_up → delivered|failed|cancelled`.)*
- **`rider_delivery_declines`:** `decline_id`, `rider_id`, `order_id`, `declined_at` (`uk_rider_delivery_declines_rider_order`).
- **`rider_locations`:** `rider_location_id`, `rider_id`, `delivery_id` (nullable), `latitude`, `longitude`, `accuracy_meters`, `heading`, `speed_mps`, `recorded_at`.
- **`rider_schedule_change_requests`:** Tracks rider-submitted and admin-updated schedule changes with `effective_date` promotion.
- **SALO Connect tables (`2026_11_30_*`):** `call_logs`, `waiting_requests`, `conversations`, `messages`, `customer_incidents`, plus `orders.arrived_at`, `orders.call_attempts`, `orders.last_call_resolved_at`, and `users.ordering_suspended_until`.
- **Other Rider tables:** `rider_applications`, `rider_reviews`, `rider_support_tickets`, `profile_change_requests`.

#### C) Frontend Rider Pages & Modules (`src/features/rider/`)

- **Operational Pages:** [RiderDashboardPage.jsx](file:///c:/xampp/htdocs/Salo_Final/src/features/rider/pages/RiderDashboardPage.jsx), [RiderGoOnlinePage.jsx](file:///c:/xampp/htdocs/Salo_Final/src/features/rider/pages/RiderGoOnlinePage.jsx), [RiderDeliveriesPage.jsx](file:///c:/xampp/htdocs/Salo_Final/src/features/rider/pages/RiderDeliveriesPage.jsx) (`15s` polling, Accept / Skip), [RiderActiveDeliveryPage.jsx](file:///c:/xampp/htdocs/Salo_Final/src/features/rider/pages/RiderActiveDeliveryPage.jsx), [RiderMapPage.jsx](file:///c:/xampp/htdocs/Salo_Final/src/features/rider/pages/RiderMapPage.jsx) (Leaflet + OSRM + SALO Connect + route simulator), [RiderHistoryPage.jsx](file:///c:/xampp/htdocs/Salo_Final/src/features/rider/pages/RiderHistoryPage.jsx), [RiderEarningsPage.jsx](file:///c:/xampp/htdocs/Salo_Final/src/features/rider/pages/RiderEarningsPage.jsx), [RiderSchedulePage.jsx](file:///c:/xampp/htdocs/Salo_Final/src/features/rider/pages/RiderSchedulePage.jsx).
- **Account & Support Pages:** `RiderActivationPage.jsx`, `RiderAccountStatusPage.jsx`, `RiderProfilePage.jsx`, `RiderSettingsPage.jsx`, `RiderNotificationsPage.jsx`, `RiderReviewsPage.jsx`, `RiderSafetyPage.jsx`, `RiderSupportPage.jsx`, plus onboarding under `src/pages/RiderApplication/`.
- **Hooks & Services:** [useRiderGpsTracker.js](file:///c:/xampp/htdocs/Salo_Final/src/features/rider/hooks/useRiderGpsTracker.js) (`navigator.geolocation.watchPosition` → `POST /api/rider/location`), [useDeliverySimulation.js](file:///c:/xampp/htdocs/Salo_Final/src/hooks/useDeliverySimulation.js), [geocodingService.js](file:///c:/xampp/htdocs/Salo_Final/src/services/geocodingService.js), [leafletLoader.js](file:///c:/xampp/htdocs/Salo_Final/src/services/leafletLoader.js).

---

### 6.2 Location Data & Coordinate Audit

| Entity / Table | How Address Is Stored | Coordinate Columns & Nullability | Current Validation & Capture Status |
|---|---|---|---|
| **Administrative Lookup** (`provinces`, `cities`, `barangays`) | Normalized hierarchy (`provinces → cities → barangays`), seeded/cached from `psgc.gitlab.io/api` via [PsgcLocationService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Locations/Services/PsgcLocationService.php). Note: stores PSGC **names** (`province_name`, `city_name`, `barangay_name`) with auto-increment IDs, not 9-digit PSGC code columns. | **Absent** on `provinces`, `cities`, `barangays`. Present as **nullable** `center_latitude` / `center_longitude` on `platform_service_areas`. | Admin service areas (`platform_service_areas`) optionally store a center pin; barangays/cities have no built-in centroid coordinates in MySQL. |
| **Canonical `addresses`** (shared by restaurants, customers, riders) | `barangay_id` (FK), `street`, `house_number`, `building_name`, `landmark`, `postal_code`. | `latitude DECIMAL(10,8) NULL`, `longitude DECIMAL(11,8) NULL`, `gps_accuracy DECIMAL(8,2) NULL`. | Database allows `NULL`. |
| **Restaurants & Branches** (`restaurants.address_id → addresses`) | Linked via `restaurants.address_id`. Coverage in `service_areas` (`city_id`, `barangay_id`). | **Required** in [UpdateRestaurantLocationRequest.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Locations/Requests/UpdateRestaurantLocationRequest.php) (`PATCH /api/restaurant/location`), **but `nullable`** in [SubmitRestaurantApplicationRequest.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Restaurants/Requests/SubmitRestaurantApplicationRequest.php#L73) and [StoreBranchRequest.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Restaurants/Requests/StoreBranchRequest.php#L32)! | **Gap:** An approved restaurant/branch whose owner never re-saved `/api/restaurant/location` can have `NULL` coordinates! |
| **Customer Saved Addresses** (`user_addresses → addresses`) | Saved via [AddressFormModal.jsx](file:///c:/xampp/htdocs/Salo_Final/src/features/customer/components/AddressFormModal.jsx) which embeds `<LocationPicker />`. | **Optional (`nullable`)** in [StoreCustomerAddressRequest.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Locations/Requests/StoreCustomerAddressRequest.php) and `UpdateCustomerAddressRequest.php`. | **Gap:** UI shows a map pin, but backend accepts `latitude = null, longitude = null`. |
| **Order Delivery Snapshot** (`orders`) | `delivery_address_id`, `delivery_recipient_name`, `delivery_phone`, `delivery_address_text`, `delivery_notes`. | `delivery_latitude DECIMAL(10,8) NULL`, `delivery_longitude DECIMAL(11,8) NULL` copied from `addresses` in [CheckoutService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Orders/Services/CheckoutService.php#L234-L235). | Snapshot exists! If the saved `addresses` row had `NULL` coordinates, `orders.delivery_latitude/longitude` is `NULL`. |
| **Rider Live Position** (`rider_locations`) | Raw GPS telemetry rows. | `latitude` & `longitude` **`NOT NULL`**, validated on `POST /api/rider/location`; `RiderGoOnlinePage` posts initial GPS fix before going online. | Present & required when going online. |
| **Geocoding Today** | Browser-only in [geocodingService.js](file:///c:/xampp/htdocs/Salo_Final/src/services/geocodingService.js) (Nominatim search/reverse with in-memory cache + 1.1s rate-limit queue). | **No backend geocoding exists.** | Backend never calls Nominatim; it relies on coordinates submitted by the client. |

**What It Takes to Close Coordinate Gaps (Phase R1):**
1. Make `latitude` and `longitude` **`required`** in `SubmitRestaurantApplicationRequest`, `StoreBranchRequest`, `StoreCustomerAddressRequest`, and `UpdateCustomerAddressRequest`.
2. Block a restaurant from setting `accepting_orders = 1` (or warn in Owner Dashboard) if `addresses.latitude IS NULL`, prompting a one-time pin confirmation in `LocationPicker`.
3. At Customer Checkout, if a legacy saved address has `latitude IS NULL`, prompt the customer to confirm their map pin in `AddressFormModal` before placing a `delivery` order (or fall back to `platform_service_areas.center_latitude/longitude` when Nominatim is offline so ordering is never bricked during a map outage, while flagging the order `"approximate_pin"` for solo-only dispatch).

---

### 6.3 Current Rider Capabilities by Status & What Breaks Under Batching

#### Current Rider Capabilities Matrix

| Rider / Delivery State | What Rider Sees Today | Actions Allowed Today |
|---|---|---|
| `rider_status = 'approved'` | Activation checklist (`RiderActivationPage`) | View profile/schedule; **cannot** go online or view deliveries (`403`). |
| `rider_status = 'active'`, `offline` | Dashboard + `RiderGoOnlinePage` | Capture GPS (`POST /api/rider/location`) → `PATCH /api/rider/availability` (`online`). Cannot view/accept deliveries (`403`). |
| `active` + `online`, no active delivery | `RiderDeliveriesPage` paginated list of all `ready` unassigned orders platform-wide (no city/zone filter!) | `accept` (`POST /deliveries/{orderId}/accept`), `decline` (`POST /deliveries/{orderId}/decline`). Customer phone hidden. |
| `delivery_status = 'accepted'` (`order_status = 'ready'`) | `RiderActiveDeliveryPage` & `RiderMapPage` (pickup address, customer name + phone, items, COD amount) | `picked-up` (`POST /deliveries/{orderId}/picked-up`) or `fail` (`POST /deliveries/{orderId}/fail`). **Cannot** go offline (`409`) or view `available` (`403`). |
| `delivery_status = 'picked_up'`, `order_status = 'out_for_delivery'` | Drop-off map, OSRM polyline, route simulator | `arrive` (`POST /orders/{id}/arrive`), `fail`. Cannot mark `delivered` yet (`409`). |
| `delivery_status = 'picked_up'`, `order_status = 'arrived'` | SALO Connect panel (Call Customer, cooldown timer, waiting request, chat) | `call/start` (`POST /orders/{id}/call/start`), `fail`. Unreachable auto-cancels after 3 strikes + `5 min` wait. |
| `delivery_status = 'picked_up'`, `order_status = 'customer_reached'` | POD capture (`PickupPhotoDialog` / camera) + COD exact input | `delivered` (`POST /deliveries/{orderId}/delivered` or `/orders/{id}/deliver`). |
| `delivery_status = 'delivered'` | `RiderHistoryPage`, `RiderEarningsPage`, printable receipt | `POST /finance/remit` (submit COD for Admin confirmation), view receipt/proof. |

#### 7 Specific Mechanisms That Break or Require Rework for Batching & Planned Routes

1. **Hard Single-Delivery Gate (`RiderDeliveryService::hasUnfinishedDelivery()`):** Lines 60, 521, and 1086–1092 reject viewing or accepting any second order (`403`/`409`) if *any* row for `rider_id` has `delivery_status IN ('accepted', 'picked_up')`. Must become a **one-active-batch-per-rider** gate (`delivery_batches.batch_status IN ('accepted', 'in_progress')`).
2. **Singular `GET /api/rider/deliveries/current` Contract & Single-Order Pages:** `getCurrentDelivery()` calls `->first()` and returns one flat order payload; `RiderActiveDeliveryPage.jsx` and `RiderMapPage.jsx` assume 1 pickup + 1 drop-off. Must evolve to a **current batch/route** payload with an ordered `stops[]` array while keeping `/deliveries/current` returning the active stop's delivery for backward compatibility.
3. **Unfiltered Free-Pick List (`listAvailable`):** Exposes *every* `ready` order across all cities first-come, allowing riders to improvise picks instead of receiving a system-sequenced offer scoped to their active zone.
4. **`order_status = 'ready'` Only Filter:** `listAvailable()` and `acceptDelivery()` reject `preparing` orders (`409`). Multi-restaurant batching works far better when a `ready` order at Restaurant A can pair with a `preparing` order (`≤ 8 min` remaining) `400m` away at Restaurant B, **and** `markPickedUp()` still strictly requires `order_status === 'ready'` so a rider can arrive at Restaurant B during `preparing` (`pickup_arrived_at`) and pick up only once Restaurant B marks `ready`!
5. **`uk_deliveries_order UNIQUE (order_id)` Blocks History-Preserving Reassignment:** If Rider 1 fails or abandons an order before pickup (or has a breakdown) and Admin reassigns to Rider 2, `uk_deliveries_order` forces overwriting Rider 1's row instead of inserting a clean attempt row for Rider 2. Replacing it with a generated `active_order_key` unique index solves this cleanly.
6. **Customer GPS Tracking Privacy in Multi-Order Trips (`RiderTrackingService`):** `loadLatestActiveRiderLocation()` queries `rider_locations` by `rider_id`. In a 2-order batch (`P1 → P2 → D1 → D2`), streaming raw street-level rider coordinates to Customer 2 while the rider is parked at Customer 1's house (`D1`) leaks Customer 1's home location! Tracking must mask/coarse-grain rider coordinates for downstream customers until prior customer drop-offs are completed, and must stop leaking `rider_last_name`.
7. **Dev Route Simulator (`useDeliverySimulation.js` on `RiderMapPage`):** Currently interpolates a single `pickup → dropoff` polyline in `5–10s` and auto-fires `arriveAtDropoff()`. Must be gated behind `import.meta.env.DEV` (or explicit sandbox flag) and updated to step leg-by-leg (`Stop k → Stop k+1`) rather than jumping straight to one order's drop-off.

---

### 6.4 Rider Schedule & Online Availability Audit

- **What `RiderSchedulePage` Stores Today:** `riders.available_days` (`SET('mon'..'sun')`), `riders.preferred_shifts` (`SET('breakfast','lunch','afternoon','dinner','late_night','flexible')`), `riders.preferred_hubs` (free text, `VARCHAR(255)`), `riders.base_city_id` (FK to `cities`), and `riders.schedule_effective_date`. Changes go through `rider_schedule_change_requests` and auto-promote on `effective_date` via `RiderScheduleService::promoteDueApprovedSchedules()`.
- **What `Go Online` Stores Today:** `Cache::forever("rider:availability:{rider_id}", ['status' => 'online', 'is_online' => true, 'updated_at' => ...])`.
- **Gaps for Dispatch & How It Feeds Dispatch:**
  1. **No Shift Clock Mapping in Config:** `preferred_shifts` names (`breakfast`, `lunch`, etc.) have no canonical clock windows in `config/salo.php` yet. Defining standard `Asia/Manila` windows in config (`breakfast: 06:00–10:00`, `lunch: 10:00–14:00`, `afternoon: 14:00–17:00`, `dinner: 17:00–21:00`, `late_night: 21:00–02:00`, `flexible: 00:00–24:00`) allows `DispatchService` to evaluate whether a rider is currently in an approved shift!
  2. **No Active Zone Selection on Go Online:** `riders.base_city_id` exists, and `preferred_hubs` is free text, so `Go Online` does not record which `city_id` (from `platform_service_areas`) the rider is serving right now. Extending the cached availability payload to store `active_city_id` (defaulting to `riders.base_city_id`, selectable among active `platform_service_areas` cities) immediately scopes dispatch by zone with zero extra tables!
  3. **Zombie Online Riders (`Cache::forever`):** Replacing `Cache::forever` with a sliding `10-minute` TTL (`Cache::put(..., now()->addSeconds(600))`) refreshed on every `POST /api/rider/location` or `/api/rider/*` poll prevents offline/closed-tab riders from receiving offers.

---

### 6.5 `SALO_DEVELOPMENT_RULES.md` Constraints Governing This Design

| Rule Section | Specific Constraint | Design Impact on Rider Delivery Plan |
|---|---|---|
| **§2 & §2.1 (#11–12)** | Mandatory React + Laravel + MySQL + XAMPP stack; **no** Docker, Redis, Firebase, AWS, or unapproved libraries/APIs. | Dispatch, route optimization, and caching must run on **MySQL + Laravel file/DB cache + existing Reverb/DB queue** on XAMPP. Zero new packages or paid map/routing APIs without explicit approval. |
| **§3.1 & §4** | React never decides authoritative prices, fees, permissions, or statuses; no mock data masquerading as live features. | Route order, stop transitions, ETAs, COD expectations, and rider compensation are computed **100% on the Laravel backend**. Dev route simulation must be clearly labeled dev-only. |
| **§5.1, §5.2 & §5.4 (#13–17)** | Prebuilt delivery/dispatch modules prohibited; shifts, dispatch, offers, status transitions, POD, and COD must be custom-built. | `BatchBuilderService`, `RoutePlannerService`, and `DispatchOfferService` are custom PHP classes tailored to SALO's domain rules. |
| **§6.2 & §6.3** | Multi-role accounts allowed; strict backend RBAC; riders access **only** their own assignments; block self-dealing. | Every batch/stop check verifies `rider_id` ownership, blocks a rider from receiving a batch containing **any** order where `customer_id == rider.user_id` or where the rider is owner/active staff of `order.restaurant_id`. |
| **§7.1–§7.3** | Authoritative `salo_db.sql`; no unnecessary tables; transactions + constraints; **no unapproved migrations or destructive DB commands**; preserve history. | Schema proposal uses **1 minimal `delivery_batches` table + `deliveries` columns**, preserves failed/reassigned rows, and makes **zero** DB edits in this planning task. |
| **§8 (#6–12)** | Backend validation, rate limiting, idempotency, backward-compatible APIs, no leaked DB errors. | Batch accept/pickup/deliver endpoints are idempotent on retry and protected by `DB::transaction()` + `lockForUpdate()`. |
| **§13.2 & §14.6** | Authoritative COD due from backend; collection ≠ completion ≠ remittance; rider **never** confirms own remittance; no partial collection as full payment. | Per-order exact centavo COD check (`Money::parseStrictCents`); Admin-only remittance verification preserved. |
| **§14.2–§14.5** | Approved delivery statuses; rider cannot cancel order after pickup; failed delivery needs reason + Admin review; no unapproved timed auto-complete; restrict GPS & POD privacy. | Riders cannot cancel post-pickup; failed stops enter review; customer GPS masks upstream customer stops; POD streamed only via authorized endpoints. |
| **§15** | Notifications driven by real committed backend events; no SMS/email/push providers without approval. | All offer, arrival, pickup, ETA, and escalation alerts use SALO's existing `notifications` table + Reverb WebSocket channels (`DB::afterCommit`). |
| **§16** | Delivery confirmation photos use `FileStorageService` (`DELIVERY_CONFIRMATION`, private Drive or local fallback) behind backend auth. | Reuse existing `FileStorageService` + `streamAuthorizedProof()` with `audit_logs` access tracking. |

---

## 7. Step B — Operating Model Evaluation & Recommendation (Q1)

### 7.1 Evaluation Context: SALO's Operational Reality

SALO operates in a localized Philippine city/campus-area footprint (e.g., Zamboanga City / barangay clusters in `platform_service_areas`) with:
- A **small pool of active riders** (often `3–25` online concurrently) and localized partner restaurants.
- **High Cash-on-Delivery (COD) share**, requiring change handling, cash-on-hand risk limits, and physical accountability.
- **Cooked-to-order Filipino dishes** (silog, pancit, soups, grilled items, halo-halo/cold drinks) that degrade rapidly if held `> 25 minutes` in a thermal bag.
- **Multi-restaurant checkouts** where one customer orders from 2–3 nearby establishments at once and expects coordinated delivery rather than 3 uncoordinated riders arriving at random times.

### 7.2 Detailed Comparison of Operating Models (A–E)

| Dimension | A. Fixed Assignment (Dedicated Rider per Restaurant) | B. Free Pick — Current Step 9b (All Online Riders Browse All) | C. Zone / Area Pool (Free Pick Filtered by Zone) | D. Single-Order System Dispatch (Timed 1-Order Offers) | E. Hybrid Zone Pool + Atomic Batch & Route Offer + Admin Fallback *(Recommended)* |
|---|---|---|---|---|---|
| **How It Works** | Admin/Owner binds Rider $R$ exclusively to Restaurant $M$; $R$ only carries $M$'s orders. | Any online rider sees all `ready` orders platform-wide and taps `Accept` first-come (`1` order max). | Rider selects a city/zone on Go Online; sees a first-come list of `ready` orders inside that zone. | Backend scores online riders in zone and sends a timed offer (`45s`) for **1** order; escalates on decline/timeout. | Rider goes online in a city/zone; backend groups `1–3` compatible orders, computes the optimal stop sequence, and offers the **whole batch + route** (`45s` timer); escalates to next rider, then Admin / urgent fallback. |
| **Rider Experience** | Predictable pickup base, zero deadheading to other restaurants, **high unpaid idle time** during off-peak hours. | Freedom to choose, **constant screen-watching / "fastest finger" stress**, no multi-order income efficiency. | Less long-distance clutter than B, but still requires manual refreshing and cherry-picking; cannot safely self-build routes. | Hands-free incoming offer card with audio/visual alert while waiting; limited to 1 order per trip. | Hands-free incoming offer showing total trip km, guaranteed rider pay, total COD needed, and exact stop list (`Stop 1 → Stop N`). Zero route guesswork. |
| **Restaurant Experience** | Familiar rider, fast pickup when idle, **severe bottleneck** when 3 orders finish at once and the lone rider is out. | Popular short-drop orders get snapped up; rain/far-barangay/low-fee orders sit cold on the counter. | Same cherry-picking problem as B within the zone. | Fairer pickup coverage, but 3 orders going to the same street require 3 separate riders at the counter. | Even pickup coverage; co-located orders leave together with one verified rider (`pickup_code`); kitchen sees incoming rider ETA. |
| **Customer Experience** | Cannot combine multi-restaurant checkouts under one rider; spikes ETAs during dinner rush. | Multi-restaurant checkout spawns 2–3 riders or leaves 1 sub-order stranded; inconsistent ETAs. | Slightly faster pickup proximity than B, still uncoordinated for Multi-Cart checkouts. | Reliable single-order assignment, but Multi-Cart customer still meets multiple riders and pays COD multiple times. | Multi-Cart sub-orders along the same corridor arrive together when feasible; single honest stop-aware ETA; no cherry-pick abandonment. |
| **Admin Effort** | High setup & constant manual shuffling whenever a dedicated rider calls in sick. | High firefighting for stranded "unattractive" orders with no escalation alerts. | Moderate—fewer cross-city mistakes, still manual rescue for ignored orders. | Low—only intervenes when an offer exhausts eligible riders. | Low—system handles grouping, routing, and escalation automatically; Admin only handles exhausted offers, breakdowns, and disputes on one board. |
| **Fairness to Riders** | Very unequal: busy-restaurant riders earn well; slow-restaurant riders earn nothing. | Rewards fastest phone tapper / aggressive screen campers rather than proximity or schedule compliance. | Same fastest-tapper bias within each zone. | High: deterministic scoring balances proximity, idle wait time, and schedule compliance. | High: deterministic scoring distributes solo and multi-drop trips fairly across nearby eligible riders. |
| **Delivery Speed** | Fast for order #1, very slow (`45+ min` queue) for order #2 during peak hour. | Fast for short orders, terrible tail latency for far/high-COD orders. | Moderate; no multi-drop efficiency during peak dinner rush. | Good at low volume; **fleet starvation** when concurrent orders exceed online rider count. | **Best overall throughput:** 1 rider clears 2–3 corridor orders in one loop instead of 2–3 separate back-and-forth trips. |
| **Idle-Rider Risk** | **Very High** (siloed per restaurant). | Low–Moderate (pooled), but riders cluster around 1–2 top restaurants. | Low–Moderate (pooled within zone). | Low (shared fleet). | **Lowest** (shared zone fleet + multi-order batching during peaks, 1-order instant dispatch during off-peak). |
| **Complexity on SALO Stack** | Low (1 FK column `riders.restaurant_id`), poor business fit. | Already built (Step 9b), cannot satisfy Q2/Q3 goals. | Low (filter `listAvailable` by `city_id`), still fails Q2/Q3. | Medium (offer state + timeout job + scoring). | **Medium** (adds pure-PHP `BatchBuilderService` + `RoutePlannerService` `< 350 LOC` on top of Option D, reusing existing Reverb + DB queue). |
| **Primary Failure Modes** | Single rider absence halts a restaurant's delivery channel. | Cherry-picking leaves food cold; race collisions (`409`) frustrate riders. | Zone boundary edge cases; cherry-picking persists. | Rider ignores phone → `45s` delay per hop; fleet exhaustion at dinner peak. | Bad coordinates distort route if unvalidated (mitigated by Phase R1 coordinate requirement + Haversine guards); one slow restaurant could delay batch (mitigated by `10 min` max wait split/unbatch rule). |

---

### 7.3 Recommendation: Option E (Hybrid Zone Pool + Atomic Batch & Route Dispatch)

**Why Option E Wins for SALO:**
1. **Directly Enforces Your Core Goal:** The backend constructs both the **order group (`1–3` orders)** and the **locked stop sequence (`Stop 1 … Stop N`)** *before* offering the trip. Riders accept or decline the trip as an atomic unit and never improvise stop order.
2. **Handles Both Off-Peak and Peak Naturally:** When only 1 order is ready, a "batch of 1" (`Stop 1: Pickup → Stop 2: Dropoff`) is dispatched immediately with zero artificial batching hold delay (`0s` hold when no sibling `preparing`/`ready` order exists nearby!). When a Multi-Cart checkout or dinner rush creates 2–3 nearby orders, Option E seamlessly packs them into one trip.
3. **Eliminates Cherry-Picking & Multi-Cart Friction:** Riders cannot cherry-pick easy drops while abandoning harder ones, and a customer who orders from Restaurant A and Restaurant B in one Multi-Cart checkout has a strong preference bonus to receive both sub-orders from **one** rider in one coordinated route.
4. **Admin Always Has an Escape Hatch:** If no rider is online or every rider declines, Admin gets an instant notification and can manually assign/reassign any batch or individual order on the Live Dispatch Board (plus optional urgent-pool fallback per Decision **Q5**).

#### What We Defer Out of Phase 1 / MVP
- Sub-city polygon geofencing (`platform_service_areas.boundary_geojson` point-in-polygon) — **city-level zone matching (`active_city_id` + Haversine km radius)** is sufficient for SALO's current scale.
- Multi-drop bonus/surge pricing formulas — Phase 1 pays full transparent per-order rider compensation (`base + extra km`) for every order in the batch.
- Mid-trip dynamic order injection (adding a brand-new order to an already moving rider) — deferred so routes stay predictable.
- Self-hosted OSRM server / paid Google Directions API — pure PHP Haversine × road factor (`1.35`) handles optimization in `< 1 ms`.

#### Smooth Migration from Current Step 9b Without Breaking Working Flows
1. **Phase R1** hardens restaurant/customer coordinates and adds `active_city_id` + sliding `10-min` TTL to `PATCH /api/rider/availability` (backward-compatible: omitting `city_id` defaults to `riders.base_city_id`).
2. **Phase R2** introduces `delivery_batches`, `orders.pickup_code`, and the stop-by-stop route state machine for **single-order (`1`-order) trips**, keeping `GET /api/rider/deliveries/current` working via an adapter while `RiderActiveDeliveryPage` / `RiderMapPage` switch to the unified `stops[]` UI.
3. **Phase R3** activates `BatchBuilderService` (`1–3` orders) + `DispatchOfferService` (`45s` timed offers + `ExpireBatchOfferJob` escalation) and replaces open cherry-picking on `RiderDeliveriesPage` with the **Incoming Batch Offer** card (retaining an optional Urgent Unassigned Batches fallback list only for offers that completed a full escalation cycle).

#### Minimum Viable Slice Before Real Riders Use It
- **Smallest production-usable slice = Phase R1 + Phase R2 + Phase R3 + core Admin Reassign (Phase R4a):**
  - Validated coordinates on restaurants & customer addresses,
  - Online status with zone + sliding TTL,
  - System-generated batch (`1–3` orders) + locked route (`Stop 1..N`),
  - `45s` offer accept/decline + escalation + Admin manual assign/reassign,
  - 4-digit `pickup_code` handoff at restaurant,
  - Stop-by-stop execution integrated with SALO Connect (`arrive`, `call`, POD photo, exact per-order COD collection, `max_cod_cash_on_hand` check).

---

## 8. Step C — Multi-Order Delivery & Batching Rules (Q2)

> [!IMPORTANT]
> Every policy threshold below lives in `platform_settings` (with `config/salo.php` fallback defaults) — **never** hardcoded in React components or Laravel controllers. Items marked **`FIXED`** are structural domain invariants; items marked **`ADMIN-CONFIGURABLE`** are runtime policy settings editable by Admin.

### 8.1 Policy Summary Table (Defaults & Config Classification)

| # | Policy Key (`platform_settings`) | Recommended Default | Classification | Purpose |
|---|---|---|---|---|
| 1 | `dispatch.max_orders_motorcycle` | `3` (`≤ 6` stops) | `ADMIN-CONFIGURABLE` | Max orders per batch for `motorcycle` riders |
| 2 | `dispatch.max_orders_light_vehicle` | `2` (`≤ 4` stops) | `ADMIN-CONFIGURABLE` | Max orders per batch for `e_bike`, `e_scooter`, `bicycle` |
| 3 | `dispatch.max_orders_walking` | `1` (`2` stops) | `ADMIN-CONFIGURABLE` | Max orders per batch for `walking` couriers |
| 4 | `dispatch.walking_max_trip_km` | `1.5` km | `ADMIN-CONFIGURABLE` | Max total route distance offered to `walking` riders |
| 5 | `dispatch.max_pickup_spread_km` | `1.5` km | `ADMIN-CONFIGURABLE` | Max Haversine distance between any two pickup restaurants in a batch |
| 6 | `dispatch.max_dropoff_spread_km` | `3.0` km | `ADMIN-CONFIGURABLE` | Max Haversine distance between any two customer drop-offs in a batch |
| 7 | `dispatch.max_dropoff_detour_minutes` | `12` min | `ADMIN-CONFIGURABLE` | Max extra delay added to any customer's ETA compared to solo delivery |
| 8 | `dispatch.preparing_batch_lead_minutes` | `10` min | `ADMIN-CONFIGURABLE` | Max remaining prep minutes for a `preparing` order to join a batch |
| 9 | `dispatch.default_prep_estimate_minutes` | `15` min | `ADMIN-CONFIGURABLE` | Default prep duration from `accepted_at` when restaurant sets none |
| 10 | `freshness.max_restaurant_wait_minutes` | `10` min | `ADMIN-CONFIGURABLE` | Max planned (and live) rider wait at a pickup before unbatching is allowed |
| 11 | `freshness.max_in_bag_minutes` | `25` min | `ADMIN-CONFIGURABLE` | Max planned time between `picked_up` and `delivered` for any order |
| 12 | `freshness.max_total_trip_minutes` | `45` min | `ADMIN-CONFIGURABLE` | Max planned duration from Stop 1 arrival to final Stop $N$ completion |
| 13 | `dispatch.same_checkout_hold_seconds` | `90` sec | `ADMIN-CONFIGURABLE` | Grace hold when 1 sibling Multi-Cart sub-order is accepted/ready so siblings can batch together |
| 14 | `riders.max_cod_cash_on_hand` | `3000.00` (`₱`) | `ADMIN-CONFIGURABLE` | Max unconfirmed COD (`pending` + `submitted`) + offered batch COD per rider |
| 15 | `riders.base_pay` / `riders.base_distance_km` / `riders.per_extra_km_pay` | `₱35.00` / `2.0 km` / `₱8.00` | `ADMIN-CONFIGURABLE` | Per-order rider compensation snapshot formula (independent of `delivery_fee`) |
| 16 | `dispatch.offer_timeout_seconds` | `45` sec | `ADMIN-CONFIGURABLE` | Rider response window before offer expires and escalates |
| 17 | `dispatch.no_pickup_progress_alert_minutes` | `15` min | `ADMIN-CONFIGURABLE` | Alert Admin if accepted batch has not reached Stop 1 within threshold |
| 18 | Pickup-before-dropoff & 1-order-1-delivery invariants | Enforced in code & DB | `FIXED` | Structural domain & financial isolation invariants |

---

### 8.2 Detailed Rule Definitions (Items 1–11)

#### 1. Maximum Orders & Stops per Batch
- **Cap by Vehicle (`ADMIN-CONFIGURABLE`):** `3` orders (`≤ 6` stops) for `motorcycle`, `2` orders (`≤ 4` stops) for `bicycle` / `e_bike` / `e_scooter`, and `1` order (`2` stops) for `walking` (with total route `≤ 1.5 km`).
- **Hard Ceiling (`FIXED`):** `4` orders (`8` stops) is the absolute upper validation bound on `dispatch.max_orders_*` so exact permutation planning remains instantaneous and thermal-bag capacity is never exceeded.
- **Item Volume Guard (`ADMIN-CONFIGURABLE`, default `max_batch_item_qty = 15`):** Even if order count is `2`, if combined `SUM(order_items.quantity) > 15`, keep the order solo so a rider's top-box/insulated bag is not crushed.

#### 2. Batch Eligibility Rules
- **Order Type & Status:** `orders.order_type = 'delivery'` (`FIXED`), unassigned (`deliveries.rider_id IS NULL`), and `orders.order_status IN ('ready', 'preparing')` (`ADMIN-CONFIGURABLE` toggle `dispatch.include_preparing_orders = true` in Phase R3; `ready`-only in Phase R2). A `preparing` order is eligible **only** if its estimated remaining prep time (`max(0, accepted_at + default_prep_estimate_minutes - now())`) is `≤ preparing_batch_lead_minutes` (`10 min`).
- **Missing-Coordinate Rule (`FIXED`):** Any order where `pickup_latitude/longitude IS NULL` or `delivery_latitude/longitude IS NULL` **cannot** enter a multi-order batch (`max_orders = 1` solo fallback only), preventing blind detours.
- **Multi-Restaurant & Same-Restaurant Support (`ADMIN-CONFIGURABLE`, default `allow_multi_restaurant = true`):**
  - *Same restaurant (`R1 == R2`):* `0m` pickup spread; preferred first.
  - *Different restaurants (`R1 != R2`):* Allowed when Haversine distance `dist(R1, R2) ≤ max_pickup_spread_km` (`1.5 km`).
- **Drop-off Corridor & Detour Caps (`ADMIN-CONFIGURABLE`):**
  - Pairwise drop-off spread `dist(D_i, D_j) ≤ max_dropoff_spread_km` (`3.0 km`).
  - Per-order detour cap: for every order $i$ in the batch, `planned_dropoff_eta(i, batch) - planned_dropoff_eta(i, solo) ≤ max_dropoff_detour_minutes` (`12 min`).

#### 3. Food-Freshness Protection
- **Max Planned Restaurant Wait (`10 min`, `ADMIN-CONFIGURABLE`):** If pairing a `ready` order at Restaurant A with a `preparing` order at Restaurant B would force the rider (holding Restaurant A's hot food) to wait `> 10 min` at Restaurant B, the pair is **rejected** at route-planning time.
- **Max Time-in-Bag per Order (`25 min`, `ADMIN-CONFIGURABLE`):** For every order $i$, `planned_dropoff_time(i) - planned_pickup_depart_time(i) ≤ 25 min`.
- **Hot/Cold Handling Note (`ADMIN-CONFIGURABLE`):** `menu_items` has no temperature column today (and we avoid unnecessary schema bloat for it); `25 min` max time-in-bag protects both hot entrees and cold desserts/drinks. If a restaurant marks an order with special handling notes, riders see the note on the pickup stop card to separate cold beverages in their bag compartment.
- **Max Total Trip Duration (`45 min`, `ADMIN-CONFIGURABLE`):** Total route duration from current rider position to final drop-off `≤ 45 min`.
- **What Happens When a Limit Would Be Exceeded (`FIXED`):**
  - *At planning time:* The candidate multi-order combination is discarded and split into smaller valid batches (`2 + 1` or `1 + 1 + 1`).
  - *Live at a restaurant (rider already picked up Order A, then Restaurant B delays `> 10 min` past arrival):* Rider can tap **"Kitchen Delayed — Request Unbatch"** on Stop 2 (`pickup_arrived_at + 10 min` elapsed). Backend atomically detaches unpicked Order B (`deliveries.batch_id = NULL`, `delivery_status = 'pending_assignment'`, re-queued for another rider) and bumps `route_version` so Rider 1 immediately proceeds to deliver Order A while it is still hot!

#### 4. Same-Checkout Multi-Restaurant Orders (`checkout_id` Affinity)
- **Prefer One Rider When Feasible (`ADMIN-CONFIGURABLE`, default `true`):** When a Multi-Cart checkout (`orders.checkout_id`) creates 2–3 delivery sub-orders:
  - **Same Delivery Address (`orders.delivery_address_id` equal across sub-orders):** When the first sub-order becomes batch-eligible (`ready` or within `preparing` window), `BatchBuilderService` holds up to `same_checkout_hold_seconds` (`90s`) if a sibling sub-order under the same `checkout_id` is already `accepted`/`preparing` within `max_pickup_spread_km` (`1.5 km`), and awards a strong affinity bonus (`-8 min` virtual cost reduction, while still enforcing hard `25 min` in-bag and `45 min` trip caps) so one rider carries them together (`P1 → P2 → Shared Dropoff`). If Restaurant B rejects its order or is `3 km` away or `25 min` behind, Restaurant A's order is **not** held hostage—it dispatches independently (`SALO_BUSINESS_RULES.md` §3.6).
  - **Different Delivery Addresses (Multi-Cart `addressMode = 'multiple'` or separate addresses per restaurant):** Treated like any two independent orders—only batched if their destinations actually lie within `max_dropoff_spread_km` (`3.0 km`) and pass detour/freshness checks; otherwise dispatched to separate riders.
- **Strict Sub-Order Separation (`FIXED` per [SALO_BUSINESS_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_BUSINESS_RULES.md) §§3.2, 3.6, 33.2):** Even when one rider carries 3 sibling sub-orders to the exact same customer doorstep, each sub-order keeps its own `orders` row, `deliveries` row, `delivery_fee`, `rider_compensation`, `pickup_code`, `proof_photo` (one captured photo at a co-located customer handoff may be attached to the sibling `deliveries` rows delivered at that same stop, each linked & audited per `delivery_id`), and `cod_amount_collected` / `cod_remittance_status`.

#### 5. COD Handling Inside a Batch
- **Visibility Rule (`FIXED` per [SALO_BUSINESS_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_BUSINESS_RULES.md) §36.1):**
  - A rider sees **each assigned sub-order's COD amount** (`₱399.00` for Order A, `₱565.00` for Order B) **plus** the **combined COD total (`₱964.00`)** for co-located stops and for the whole batch on the offer screen (so the rider knows whether they have enough small bills for change before accepting).
  - If two different riders carry sibling sub-orders of the same `checkout_id`, Rider 1 **never** sees Rider 2's sub-order or COD amount (`FIXED`).
- **Collection & Remittance Recording (`FIXED`):**
  - Even at a shared customer doorstep (2 sub-orders for the same customer), each sub-order is confirmed individually against its own `payments` row (`Money::parseStrictCents` exact match), setting `deliveries.cod_amount_collected`, `cod_collected_at`, and `cod_remittance_status = 'pending'` per `delivery_id`. Why? Because if Customer accepts Order A (`₱399`) and refuses damaged Order B (`₱565`), per-order confirmation records `paid` on Order A and `failed` on Order B without ambiguity! (For convenience, when all co-located sub-orders at a stop are accepted together, the UI pre-fills each exact order amount and lets the rider confirm each sub-order cleanly on one screen.)
- **Max COD Cash-on-Hand Limit (`ADMIN-CONFIGURABLE`, default `₱3,000.00`):**
  - Formula: `current_unconfirmed_cod = SUM(deliveries.cod_amount_collected WHERE rider_id = R AND cod_remittance_status IN ('pending', 'submitted', 'discrepancy'))`.
  - Before offering a batch with `batch_cod_total > 0` to Rider $R$, backend requires `current_unconfirmed_cod + batch_cod_total ≤ riders.max_cod_cash_on_hand`. If exceeded, Rider $R$ is skipped for COD batches (and shown a clear banner on `RiderDashboardPage`: *"Remit pending COD cash (₱2,850 / ₱3,000 limit) to keep receiving cash deliveries"*).

#### 6. Delivery Fees & Rider Earnings Inside a Batch
- **Customer Delivery Fee (`FIXED` per [SALO_BUSINESS_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_BUSINESS_RULES.md) §§33.1–33.4):** Calculated per sub-order at checkout (`DeliveryFeeCalculator`) and snapshotted on `orders.delivery_fee`. Grouping two orders into one rider batch **never** alters, merges, or recalculates `orders.delivery_fee`.
- **Rider Compensation (`ADMIN-CONFIGURABLE` rates, `FIXED` separation from `delivery_fee` & COD):**
  - Snapshotted per `deliveries` row (`deliveries.rider_compensation`) using integer centavos:
    $$\text{rider\_compensation}(i) = \min\Big(\text{max\_pay},\; \text{base\_pay} + \lceil \max(0, d_i - d_{\text{base}}) \rceil \times \text{per\_extra\_km\_pay}\Big)$$
    with Phase 1 defaults: `riders.base_pay = ₱35.00` up to `riders.base_distance_km = 2.0 km`, `+ riders.per_extra_km_pay = ₱8.00/km`, `riders.max_pay = ₱120.00` (`d_i` = Haversine km from Restaurant $i$ to Customer $i$, falling back to `base_pay` when coordinates are missing).
  - Tips (`orders.tip_amount`) are passed `100%` to the rider separately from `rider_compensation` and platform commission ([SALO_BUSINESS_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_BUSINESS_RULES.md) §35).
  - **Future Phase 2 Multi-Drop Adjustment (Deferred out of Phase 1):** Later, Admin may optionally configure `riders.batch_addon_base_pay` (e.g., `₱25.00` base + `₱8.00/km` incremental leg distance + `₱10.00` multi-drop completion bonus) for the 2nd/3rd order in a batch; keeping full per-order pay in Phase 1 rewards riders for accepting batches and avoids complex edge cases when an order cancels mid-batch.

#### 7. Customer Experience in a Batched Trip
- **Honest Route-Aware ETA (`FIXED`):** Customer $i$'s displayed ETA (`deliveries.dropoff_eta_at`, formatted as a `5-minute` window in `Asia/Manila`, e.g., `7:25 PM – 7:30 PM`) includes all preceding pickups, dwell times, and preceding drop-offs in the active `route_version`. SALO never shows a fake direct-line ETA when the rider has an earlier stop.
- **What a Downstream Customer Sees (`FIXED` Privacy Rule):**
  - When Customer Y is Stop 4 (`P1 → P2 → D_X → D_Y`):
    - Status banner: *"Juan picked up your order and has 1 nearby stop on the way to you."*
    - Rider identity: **First name (`Juan`) + vehicle type (`Motorcycle`) only**—never rider last name, rider phone, or Customer X's name/address.
    - Map privacy: While the rider is executing Stop 3 (`D_X`, another customer's drop-off), Customer Y's tracking endpoint (`GET /api/customer/orders/{id}/tracking`) returns `rider_location_masked = true` with a **coarse barangay/corridor point** (`2` decimal places / `~1.1 km` grid or last pickup coordinate) until Stop 3 (`D_X`) is completed, then switches to live street-level GPS as the rider heads directly to Customer Y!
- **Notifications (`notifications` + Reverb):** Fired on `delivery_rider_assigned`, `order_out_for_delivery` (with honest ETA), `rider_approaching` (when Customer Y becomes `current_stop_seq`), `rider_arrived`, and `order_delivered`.

#### 8. Restaurant Experience
- **Assigned & Arriving Visibility:** As soon as a batch is `accepted`, each restaurant in the batch sees `"Rider assigned: Juan · Est. pickup 7:10 PM"` on `OwnerOrdersPage`. When the rider taps **Arrived at Restaurant** on that pickup stop (`pickup_arrived_at`), the restaurant card updates to `"Rider waiting at counter"` with a notification.
- **When Restaurant Marks `Ready`:** Transitions `orders.order_status = 'ready'`, sets `orders.ready_at = now()`, recomputes wait-free ETAs on any assigned batch (without changing stop order unless unpicked stops were waiting), and notifies the assigned rider (`"Order SALO-XXXX at Kusina Maria is ready for pickup"`).
- **What If Not Ready When Rider Arrives:** `POST /api/rider/route/stops/{seq}/pickup` remains disabled (`409 Conflict` on backend) until `orders.order_status === 'ready'`. A live wait timer starts from `pickup_arrived_at`; if wait exceeds `freshness.max_restaurant_wait_minutes` (`10 min`) and the rider already has another customer's food on board (`picked_up`), the rider may trigger **Kitchen Delayed — Request Unbatch** (Item 3 above).
- **Handoff Verification (`orders.pickup_code`, `FIXED` per D8):** Restaurant order card displays a prominent 4-digit **Pickup Code** (e.g., `Pickup Code: 4829`). At the counter, staff read or show the bag tag `4829`; the rider types `4829` into the app to unlock `picked_up`, preventing wrong-bag mix-ups when picking up 2 orders at once!

#### 9. Mid-Batch Changes & Disruptions
1. **Customer Cancels or Restaurant Rejects After Batch Creation:**
   - Customer ordinary cancel is already restricted to `pending` (`Step 9a`), so a customer cannot self-cancel a `preparing`/`ready` batched order; however, **Admin** (`AdminOrderService::cancelOrder`) or **Restaurant** (pre-pickup emergency cancel) can cancel an unpicked order.
   - Side effect inside the same `DB::transaction()`: `deliveries.delivery_status = 'cancelled'`, the cancelled order's stops are skipped, remaining stops are re-indexed (`route_version + 1`), rider receives a high-priority toast/notification (`"Order SALO-XXXX was cancelled — route updated"`), and if *all* orders in the batch are cancelled, `batch_status = 'cancelled'` and the rider returns to `online` & available immediately.
2. **Restaurant Delays:** Wait time updates downstream `dropoff_eta_at` values (`+delay`); if delay exceeds `10 min` while carrying picked-up food, unpicked order detaches cleanly for re-dispatch.
3. **Adding a New Order Mid-Batch:** **Not allowed in Phase 1 (`FIXED` per D3).** Once `batch_status` is `accepted` or `in_progress`, the order set can only shrink (via cancellation/unbatch), never grow.
4. **Rider Declines Offer (`batch_status = 'offered'`):** Rider's decline is recorded in `rider_delivery_declines` for the orders in that batch; `DispatchOfferService` immediately offers the batch to the next highest-scoring online rider in the zone.
5. **Rider Abandons Pre-Pickup (Never Moves / Requests Release Before Any Pickup):**
   - Before *any* order is `picked_up`, rider can submit **"Cannot Complete Pickup"** (with reason) or Admin/watchdog (`> 15 min` zero progress) can unassign the batch (`deliveries.delivery_status = 'cancelled'`, `failure_reason = 'rider_released_pre_pickup'`), creating fresh `pending_assignment` eligibility for another rider and logging to `audit_logs` for Admin review (no automatic financial deduction).
   - Once **any** order is `picked_up`, the rider **cannot** self-abandon or cancel ([SALO_DEVELOPMENT_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_DEVELOPMENT_RULES.md) §14.4 #4)—only structured Stop Failure or Emergency/Breakdown reporting is allowed.
6. **Rider Tries to Go Offline Mid-Batch:** Blocked with `409 Conflict` (`"Complete your active batch before going offline"`). Instead, a **"Go Offline After This Trip"** toggle (`stop_new_offers = true` in Cache) lets the rider finish the current batch and transition automatically to `offline` upon final stop completion!
7. **Rider Vehicle Breakdown / Accident / Safety Emergency ([SALO_BUSINESS_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_BUSINESS_RULES.md) §§10, 51):**
   - Rider taps the persistent **Safety / Emergency** button (`POST /api/rider/batches/{batchId}/emergency`), selecting `accident`, `vehicle_breakdown`, or `unsafe_area`.
   - **Safety first:** Batch immediately enters `paused_emergency` (or pauses active timers, cancels any pending unreachable countdowns), sets rider availability to `temporarily_unavailable`, notifies all active Admins + affected customers (`"Your delivery is experiencing an unexpected delay; our team is assisting"`), logs the incident, and **never** auto-penalizes the rider. Admin then decides per order whether to reassign unpicked orders to a new rider, dispatch a rescue rider, or cancel & initiate refund.

#### 10. Per-Stop Failure Cases, Resulting Statuses & Authority ([SALO_BUSINESS_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_BUSINESS_RULES.md) §§10, 36.2, 36.4, 46–53, 87)

> [!CAUTION]
> Per [SALO_BUSINESS_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_BUSINESS_RULES.md) §2.5 & §87, **no status transition below ever creates an automatic refund, customer charge, or rider deduction.** Every financial remedy is an explicit, audited Admin/Finance action.

| Stop Type & Failure Scenario | Preconditions Required | Immediate System Status Result (on that Order ONLY; sibling batch orders continue!) | Financial / Payment State | Who Decides Final Resolution |
|---|---|---|---|---|
| **Drop-off: Customer Unreachable** | Rider marked `arrived`, completed `max_strikes` (`3`) SALO Connect call attempts + `min_wait_before_cancel_minutes` (`5 min`), no active accepted waiting request (`OrderConnectService`). | `orders.order_status = 'cancelled'` (`cancelled_by = 'system'`, `cancellation_reason = 'customer_unreachable'`); `deliveries.delivery_status = 'cancelled'`; customer ordering suspended `24h`; batch advances `current_stop_seq` to next stop! | COD stays `pending`/`cancelled` (not collected); prepaid online stays `paid` (pending Admin review). No auto-refund. | **Admin** reviews food return/disposal, rider compensation eligibility, and any dispute. |
| **Drop-off: Wrong / Unfindable Address** | Rider at pinned drop-off (`arrived`), contacts customer/support, submits reason + optional photo evidence. | Rider opens escalation (`POST /deliveries/{orderId}/fail` with `incorrect_address` + notes + photo): `deliveries.delivery_status = 'failed'`, `orders.order_status = 'failed'`. Batch advances to next stop. | Payment untouched (`pending` if COD). No silent destination rewrite (§49). | **Admin** coordinates with customer: either creates a documented revised-address redelivery or cancels/resolves payment. |
| **Drop-off: Customer Refuses COD** | Rider at drop-off; customer refuses to pay required `amount_to_collect`. | `deliveries.delivery_status = 'failed'`, `failure_reason = 'cod_refused'`, `cod_remittance_status = 'not_applicable'`; `orders.order_status = 'failed'`. Batch advances to next stop. | `payments.payment_status` stays `pending` (**never** marked `paid`, §36.4). | **Admin** logs return-to-restaurant instructions, reviews customer account for COD abuse, and settles restaurant/rider compensation. |
| **Drop-off: Partial Cash Offered** | Customer hands less than `expected_cents` (`Money::parseStrictCents`). | Backend **rejects** `markDelivered` (`422`) so partial cash can never be recorded as full payment (§36.2). If unresolved on site, rider reports `fail` (`partial_payment_refused`) with offered amount in `delivery_notes`. | `payments.payment_status` stays `pending`; zero partial COD recorded as full payment. | **Admin** reviews incident before any financial adjustment. |
| **Pickup: Restaurant Unexpectedly Closed / Cannot Fulfill** | Rider arrived at pickup (`pickup_arrived_at IS NOT NULL`), submits `restaurant_closed` / `cannot_fulfill` + photo of closed storefront. | Unpicked `deliveries.delivery_status = 'failed'` (`failure_reason = 'restaurant_closed_at_pickup'`); order flagged for urgent Admin review (not auto-refunded); stop skipped (`route_version + 1`) so rider continues remaining stops. | Payment untouched until Admin confirms restaurant failure (§8, §50). | **Admin** contacts restaurant; if confirmed unfulfillable, cancels sub-order (`cancelled_by = 'restaurant'`/`'admin'`) and initiates full sub-order refund if prepaid. |
| **Pickup / Transit / Drop-off: Wrong or Damaged Food** | Discovered at handoff or post-delivery complaint. | *At drop-off before handoff (severely spilled):* `deliveries.delivery_status = 'failed'` (`damaged_in_transit`). *Post-delivery:* stays `delivered` while customer opens dispute (`AdminDisputesService`). | Payment untouched; **no** automatic clawback from rider earnings (§10, §53). | **Admin** reviews photo/restaurant/rider evidence and issues partial/full refund or restaurant adjustment if warranted. |

#### 11. Concurrency, Locking & Idempotency Strategy
- **Canonical Lock Ordering (`FIXED` Deadlock Prevention):** Whenever a transaction locks multiple tables, acquire row locks in strict deterministic order:
  1. `delivery_batches` (`WHERE batch_id = ? FOR UPDATE`)
  2. `orders` (`WHERE order_id IN (...) ORDER BY order_id ASC FOR UPDATE`)
  3. `deliveries` (`WHERE order_id IN (...) ORDER BY order_id ASC FOR UPDATE`)
  4. `payments` (`ORDER BY payment_id ASC FOR UPDATE`, on `delivered` only)
  Sorting `order_id ASC` before `lockForUpdate()` guarantees two concurrent transactions touching overlapping orders can **never** deadlock in InnoDB!
- **Preventing Two Batches From Containing the Same Order:** `BatchBuilderService` runs inside a transaction (or mutex lock `Cache::lock('dispatch:builder', 10)`), locks candidate `orders` rows with `lockForUpdate()`, verifies no active `deliveries` row (`active_order_key = order_id`) exists, and inserts/updates the `deliveries` rows (`batch_id = $batchId`, `delivery_status = 'offered'`) atomically. Even if two workers raced, `uk_deliveries_active_order (active_order_key)` throws MySQL `1062`, rolling back the loser cleanly.
- **Preventing Two Riders From Accepting the Same Batch:** `acceptBatch` locks `delivery_batches` (`FOR UPDATE`), checks `batch_status === 'offered'`, `offered_rider_id === $riderId` (or urgent pool eligibility), `offer_expires_at > now()`, and `!hasActiveBatch($riderId)`. First transaction transitions `batch_status = 'accepted'`; a racing expiry job or second rider sees `batch_status === 'accepted'` and exits cleanly (`409 Conflict`).
- **Idempotency on Network Retries (`FIXED`):**
  - If the **same assigned rider** retries `acceptBatch`, `arriveStop`, `pickupOrder`, or `markDelivered` after a mobile timeout when the state already transitioned to that exact target state by that same rider, return `200 OK` with the current state (`idempotent_replay: true`) instead of `409`, preventing duplicate COD updates, duplicate notifications, or stuck mobile screens!

---

## 9. Step D — System-Generated Route Design (Q3)

### 9.1 Route Model & Precedence Invariant

A **Route** is a deterministic, ordered sequence of **Physical Stops** (`seq = 1 … M`, where $2 \le M \le 6$ for $1 \dots 3$ orders).

- **Stop Types:**
  - `PICKUP` — Collect 1 or more assigned sub-orders at a single `restaurant_id` (branch).
  - `DROPOFF` — Deliver 1 or more picked-up sub-orders to a single `(customer_id, delivery_address_id)`.
- **Hard Precedence Constraint (`FIXED`):** For every order $i$ in the batch:
  $$\text{pickup\_seq}(i) < \text{dropoff\_seq}(i)$$
- **Co-Located Stop Merging Rule:** Consecutive actions at the **exact same `restaurant_id`** share the same `pickup_seq` (1 physical stop with multiple order handoffs, each verified with its own 4-digit `pickup_code`). Consecutive drop-offs for the **exact same `(customer_id, delivery_address_id)`** share the same `dropoff_seq` (1 physical stop with per-order COD/POD confirmation). Two different customers in the same apartment building keep **separate** sequential `dropoff_seq` numbers so privacy, SALO Connect calls, and COD collection never mix.

#### Canonical Route Shapes (`a`–`d`)

```mermaid
flowchart LR
    subgraph CaseA["(a) 1 Order — 2 Stops"]
        A0["Rider Origin"] --> A1["Stop 1: PICKUP Rest. A (Ord #101)"] --> A2["Stop 2: DROPOFF Cust. X (Ord #101)"]
    end
```

```mermaid
flowchart LR
    subgraph CaseB["(b) 2 Orders, Same Restaurant — 3 Physical Stops"]
        B0["Rider Origin"] --> B1["Stop 1: PICKUP Rest. A (Ord #101 + Ord #102)"] --> B2["Stop 2: DROPOFF Cust. X (Ord #101)"] --> B3["Stop 3: DROPOFF Cust. Y (Ord #102)"]
    end
```

```mermaid
flowchart LR
    subgraph CaseC["(c) 2 Orders, Different Restaurants (Interleaved vs. Sequential)"]
        C0["Rider Origin"] --> C1["Stop 1: PICKUP Rest. A (Ord #101)"] --> C2["Stop 2: PICKUP Rest. B (Ord #102)"] --> C3["Stop 3: DROPOFF Cust. X (Ord #101)"] --> C4["Stop 4: DROPOFF Cust. Y (Ord #102)"]
    end
```

```mermaid
flowchart LR
    subgraph CaseD["(d) 3 Orders Mixed (2 Same-Checkout + 1 Corridor Order — 5 Physical Stops)"]
        D0["Rider Origin"] --> D1["Stop 1: PICKUP Rest. A (Ord #101 - Cust. X, Ord #103 - Cust. Y)"] --> D2["Stop 2: PICKUP Rest. B (Ord #102 - Cust. X)"] --> D3["Stop 3: DROPOFF Cust. X (Ord #101 + Ord #102 Shared Address)"] --> D4["Stop 4: DROPOFF Cust. Y (Ord #103)"]
    end
```

*(Note on Case C: If Customer X lies right next to Restaurant B on the way, the exact optimizer can also choose `Stop 1: PICKUP Rest. A → Stop 2: DROPOFF Cust. X → Stop 3: PICKUP Rest. B → Stop 4: DROPOFF Cust. Y` whenever delivering Order #101 first yields lower cost + fresher food!)*

---

### 9.2 Optimization Algorithm: Exact Search vs. Heuristics

For $k$ orders ($2k$ unmerged actions), a valid sequence is any permutation of $\{P_1, D_1, \dots, P_k, D_k\}$ where $P_i$ appears before $D_i$:
$$\text{Valid Permutations}(k) = \frac{(2k)!}{2^k}$$

| Orders ($k$) | Max Stops ($2k$) | Valid Permutations $\frac{(2k)!}{2^k}$ | Exact Search Runtime in PHP 8.3 | Nearest-Neighbor + 2-Opt Heuristic |
|---:|---:|---:|---|---|
| `1` | `2` | **`1`** | `< 0.01 ms` | Identical (`1` choice) |
| `2` | `4` | **`6`** | `< 0.03 ms` | Risk of greedy myopic pick (`P1 → D1 → P2 → D2` when `P1 → P2 → D1 → D2` saves `3 km`) |
| `3` | `6` | **`90`** | **`< 0.20 ms`** | Standard 2-opt edge reversal can invert $P_i \prec D_i$ unless custom precedence repair is added |
| `4` *(hard ceiling)* | `8` | **`2,520`** | **`~ 2.5 ms`** | Saves `< 2 ms` while losing guarantee of global optimum and exact freshness-bound satisfaction |

**Recommendation (`FIXED` Algorithm Choice — Exact Precedence-Constrained Branch & Bound):**
- Precompute the $(2k + 1) \times (2k + 1)$ pairwise travel-time matrix once per candidate batch (`≤ 49` Haversine evaluations).
- Generate valid permutations recursively (only branching to $D_i$ after $P_i$ has been placed), pruning partial paths immediately if:
  1. `wait_at_pickup(i) > freshness.max_restaurant_wait_minutes` (`10 min`),
  2. `time_in_bag(i) > freshness.max_in_bag_minutes` (`25 min`),
  3. `dropoff_eta(i) - solo_dropoff_eta(i) > dispatch.max_dropoff_detour_minutes` (`12 min`), or
  4. `elapsed_trip_minutes > freshness.max_total_trip_minutes` (`45 min`).
- **Objective Function** among feasible sequences $\pi$:
  $$\text{Cost}(\pi) = \sum_{\text{legs } (u,v) \in \pi} T_{\text{travel}}(u, v) + 1.2 \sum_{i=1}^{k} W(P_i) + 0.5 \sum_{i=1}^{k} B_i$$
  where $T_{\text{travel}}$ is travel minutes, $W(P_i)$ is kitchen wait minutes at pickup $i$, and $B_i$ is in-bag minutes for order $i$. Ties break deterministically by earliest `orders.placed_at`, then `order_id ASC`.

---

### 9.3 Distance & Travel-Time Source Comparison

| Criteria | (i) Straight-Line Haversine × Road Factor (`1.35`) *(Recommended Phase 1)* | (ii) Self-Hosted / Public OSRM (`router.project-osrm.org` or local Docker) | (iii) Hosted Paid Directions API (Google Maps / Mapbox) |
|---|---|---|---|
| **Cost** | `₱0.00` forever | `₱0.00` (public demo server is rate-limited & non-SLA; local requires dedicated RAM/CPU) | Paid per-element matrix billing + credit card requirement |
| **Accuracy (Small City / Campus Scale)** | Good (`±10–18%` within `1–5 km` barangay grids using `1.35` road factor; admin-tunable per city if river/bridge detours exist) | High street-graph accuracy (one-ways, rivers, bridges) | Highest (includes live traffic) |
| **XAMPP / Local Setup** | **Zero setup** — pure PHP math (`DeliveryFeeCalculator::haversineMeters` already in repo!) | Local OSRM typically requires Docker or C++ binaries (Docker is banned without approval per §2.1 #11); public OSRM fails offline | Requires `.env` secret API keys and internet access |
| **Rules Compliance** | **100% compliant today** — zero packages, zero external services | Public OSRM backend dependency or local OSRM binary requires **explicit approval** | Requires **explicit approval**, secret key management, and quota protection |
| **Outage / Failure Behavior** | Cannot go down (in-process PHP math) | Public OSRM frequently throttles (`429`/`502`); **must** fall back to Haversine × `1.35` | Network timeout/quota exhaustion; **must** fall back to Haversine × `1.35` |

**Recommendation & Upgrade Path:**
- **Phase 1 (R1–R5):** Use **Backend Haversine × Configurable `routing.road_factor` (`1.35`)** behind a clean `TravelEstimatorInterface` (`HaversineTravelEstimator`). Keep the existing client-side `fetchOsmRoute` on `RiderMapPage` purely as a *visual map polyline enhancement* that gracefully degrades to a dashed straight-line segment if offline, plus a 1-tap **"Open in Maps"** link (`https://www.google.com/maps/dir/?api=1&destination={lat},{lng}`) so riders get real turn-by-turn traffic navigation on their phone at zero API cost.
- **Future Upgrade Path:** Swap in an approved `OsrmTravelEstimator` implementation behind `TravelEstimatorInterface` with a `2-second` timeout that automatically falls back to `HaversineTravelEstimator` on error.

---

### 9.4 Reliable Coordinates Strategy & Missing-Coordinate Fallback

1. **Restaurants & Branches:**
   - Require `latitude` & `longitude` in `SubmitRestaurantApplicationRequest` and `StoreBranchRequest` (matching `UpdateRestaurantLocationRequest`).
   - Add an Admin/Owner readiness check: a restaurant cannot toggle `accepting_orders = 1` if `addresses.latitude IS NULL`.
2. **Customer Delivery Addresses:**
   - Require map-pin confirmation (`latitude` & `longitude` `required`) in `StoreCustomerAddressRequest` and `UpdateCustomerAddressRequest` via the existing `<LocationPicker />` inside `AddressFormModal.jsx`.
   - When the customer selects `province → city → barangay` in `AddressFormModal`, `<LocationPicker />` auto-centers on the Nominatim barangay search result (or `platform_service_areas.center_latitude/longitude` if offline) so the user only drags the pin to their gate.
   - **Impact on Checkout UI:** If a returning customer selects an older saved address whose `latitude IS NULL`, `CheckoutPage` opens `AddressFormModal` pre-filled with `"Please confirm your map pin once for accurate rider routing"` before submitting `POST /api/customer/checkout`.
3. **Fallback When Coordinates Are Still Missing (Legacy/Offline Degraded Mode):**
   - Ordering is **never** blocked if Nominatim is unreachable: if `platform_service_areas` has `center_latitude/longitude` for the matched barangay/city, use it as an approximate center; if still `NULL`, `DeliveryFeeCalculator` charges `base_fee` (`used_fallback = true`) and `BatchBuilderService` forces **solo dispatch (`max_orders = 1`)** (`Stop 1: Pickup → Stop 2: Dropoff` needs no distance comparison to choose stop order!), displaying the full formal text address + landmark to the rider.

---

### 9.5 Route Computation Lifecycle, `route_version` Stability & Deviation Rules

| Trigger Event | Recompute Stop Sequence? | Recompute ETAs? | `route_version` Incremented? | Why |
|---|---|---|---|---|
| **1. Batch Created (`offered`)** | **Yes** (initial optimal sequence from offered rider's latest GPS) | **Yes** | Initialized to `1` | Locks the exact route shown on the Rider Offer Screen. |
| **2. Offer Escalated to Next Rider** | **Yes** (re-anchored to next rider's GPS while `batch_status = 'offered'`) | **Yes** | Incremented (`+1`) | Rider 2 may be closer to Restaurant B than Restaurant A. |
| **3. Rider Accepts Batch (`accepted`)** | **No** (locks the exact sequence Rider accepted!) | **Yes** (`accepted_at` anchor) | Unchanged | Never bait-and-switch the route right after the rider taps Accept. |
| **4. Order Marked `Ready` / Prep Delayed** | **No** (unless rider triggers `Kitchen Delayed > 10m` unbatch) | **Yes** (updates `pickup_eta_at` / `dropoff_eta_at`) | Unchanged | Prevents surprising mid-drive sequence flips while keeping customer ETAs honest. |
| **5. Normal Stop Completed (`picked_up` / `delivered`)** | **No** (`current_stop_seq` advances `+1`) | **Yes** (refreshes downstream ETAs from actual completion time) | Unchanged | Smooth, predictable progression down the planned list. |
| **6. Unpicked Order Cancelled / Unbatched, or Stop Failed** | **Yes — Prunes removed stops only** (preserves relative order of remaining stops unless re-optimization strictly saves time without violating in-bag caps) | **Yes** | **Incremented (`+1`)** | Notifies rider UI (`route_version` mismatch toast) that a stop was removed. |
| **7. Rider Requests Deviation / Admin Reorders** | **Only on approved structured issue** (e.g., road closed / kitchen delayed `> 10 min` / Admin override) | **Yes** | **Incremented (`+1`)** | Logged in `audit_logs` (`route_resequenced`) with actor + mandatory reason. |

- **Client-Server Optimistic Concurrency Guard:** Every stop mutation request (`arrive`, `pickup`, `deliver`, `fail`) sends `expected_route_version`. If the server incremented `route_version` (e.g., Admin just cancelled Stop 2 while the rider was tapping), the server returns `409 Conflict` with `{ code: "ROUTE_VERSION_CHANGED", current_batch: {...} }` so the rider app refreshes cleanly and never acts on a stale stop!

---

### 9.6 Following the Route: Stop-by-Stop Execution & Privacy

```mermaid
stateDiagram-v2
    [*] --> EnRoutePickup: Stop becomes current_stop_seq (PICKUP)
    EnRoutePickup --> ArrivedPickup: Rider taps "Arrived at Restaurant"
    ArrivedPickup --> PickedUp: Order is "ready" + valid 4-digit pickup_code
    ArrivedPickup --> PickupSkipped: Kitchen delay >10m unbatch OR restaurant closed (Admin/System)
    PickedUp --> [*]: Advance current_stop_seq

    [*] --> EnRouteDropoff: Stop becomes current_stop_seq (DROPOFF)
    EnRouteDropoff --> ArrivedDropoff: Rider taps "Arrived at Customer" (orders.order_status -> arrived)
    ArrivedDropoff --> CustomerReached: Customer answers SALO Connect call (or verified gate handoff)
    ArrivedDropoff --> AutoCancelledUnreachable: 3 call strikes + 5m wait elapsed
    CustomerReached --> Delivered: Proof photo + exact per-order COD collected
    ArrivedDropoff --> FailedDropoff: COD refused / wrong address (reason + evidence)
    CustomerReached --> FailedDropoff: COD refused / damaged food (reason + evidence)
    Delivered --> [*]: Advance current_stop_seq (or complete batch if last stop)
```

**Strict Rider Active-Stop UI & Privacy Rules:**
- **Single Actionable Stop:** Only `stop.seq === batch.current_stop_seq` renders primary action buttons (`Arrived`, `Verify Pickup Code`, `Call Customer`, `Complete Delivery`). Upcoming stops (`seq > current_stop_seq`) render as collapsed preview rows showing stop type, barangay/establishment name, order reference, and ETA—no premature `Picked Up` or `Delivered` buttons!
- **Customer Contact Privacy (`FIXED` per [SALO_DEVELOPMENT_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_DEVELOPMENT_RULES.md) §§14.5, 17.14):**
  - During `offered`: Rider sees establishment name, pickup barangay/street, drop-off barangay + street summary (house number & customer phone **redacted**).
  - While assigned (`accepted` / `in_progress`): Customer recipient name, full address, and SALO Connect call/chat controls unlock **only when that customer's `DROPOFF` stop is the active stop (`current_stop_seq`)** (or `1` stop away), and are immediately redacted (`customer_phone: null`) once that order reaches `delivered`, `failed`, or `cancelled` (matching existing [RiderDeliveryService.php](file:///c:/xampp/htdocs/Salo_Final/backend/app/Features/Riders/Services/RiderDeliveryService.php#L1212)).
- **External Navigation Deep-Link:** Each active stop exposes an **"Open in Maps"** button (`https://www.google.com/maps/dir/?api=1&destination={lat},{lng}&travelmode=two-wheeler` or `https://www.openstreetmap.org/directions?...` fallback) opening the rider's native Maps app with zero embedded paid SDK.

---

### 9.7 How `RiderMapPage` Fits Under SALO Rules

- **What `RiderMapPage` Shows:**
  1. Rider's live GPS marker (`useRiderGpsTracker`).
  2. Numbered stop pins (`1`, `2`, `3`, `4`) color-coded by stop type (`--card-brand-orange` active stop, `--card-brand-green` completed stop, neutral muted upcoming stops).
  3. Active leg highlighted (`Rider → Current Stop`) via existing `SharedMap.jsx` + `fetchOsmRoute` (with automatic dashed straight-line polyline fallback if `router.project-osrm.org` or internet tiles fail), plus thinner preview lines for upcoming legs.
  4. Bottom sheet anchored to `current_stop_seq` with SALO Connect call/wait/chat controls when `current_stop.type === 'DROPOFF'` and `order_status === 'arrived'`.
- **Rule Compliance Flag:** `SharedMap.jsx` + `leafletLoader.js` (Leaflet `1.9.4` + OpenStreetMap standard tiles) already power `RiderMapPage`, `LocationPicker`, and `MapSlot` with zero API keys. For `dev` testing only, `useDeliverySimulation` must be hidden when `!import.meta.env.DEV` so production riders never see a `"Simulate route"` button ([SALO_DEVELOPMENT_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_DEVELOPMENT_RULES.md) §4 — no fake functionality in production).

---

### 9.8 ETA Calculation Formula (Per Stop & Per Customer)

Given anchor time $t_0 = \text{now}()$ (`Asia/Manila`) and anchor coordinate $p_0 = \text{rider latest GPS}$ (or active stop coordinate if rider GPS is stale `> 120s`):

For each remaining physical stop $s = \text{current\_stop\_seq} \dots M$:
1. **Travel duration** (if not yet `arrived` at stop $s$):
   $$\Delta t_{\text{travel}}(s) = \max\left(60\text{s},\; \text{round}\left(\frac{d_{\text{haversine}}(p_{s-1}, p_s) \times \text{road\_factor}}{v_{\text{vehicle}}} \times 3600\right)\right)$$
   Default $v_{\text{vehicle}}$ (`ADMIN-CONFIGURABLE`): `motorcycle = 22 km/h`, `e_bike / e_scooter = 15 km/h`, `bicycle = 12 km/h`, `walking = 4.5 km/h`.
2. **Stop arrival ETA:** $t_{\text{arr}}(s) = t_{\text{dep}}(s-1) + \Delta t_{\text{travel}}(s)$ (or actual `arrived_at` if already arrived).
3. **Stop departure ETA:**
   - If $s$ is `PICKUP`: $t_{\text{ready}}(s) = \max_{i \in s}(\text{est\_ready\_at}(i))$ (`now` if already `ready`); $t_{\text{dep}}(s) = \max(t_{\text{arr}}(s), t_{\text{ready}}(s)) + 180\text{s}$ (`3 min` handoff dwell).
   - If $s$ is `DROPOFF`: $t_{\text{dep}}(s) = t_{\text{arr}}(s) + 240\text{s}$ (`4 min` arrival + call + COD/POD dwell).
4. **Customer-Facing ETA Window:** Stored in `deliveries.dropoff_eta_at = t_{\text{arr}}(s_{\text{dropoff}}(i))` and displayed to the customer as `[dropoff_eta_at - 2m, dropoff_eta_at + 5m]` (e.g., `18–25 mins · ~7:32 PM`).

---

### 9.9 Storage: Persistence Options & Minimal SQL Proposal

**Compute-on-the-Fly vs. Persist:** Computing the stop order on every GET request is **rejected** because slight GPS jitter or prep-time updates would silently flip stops mid-ride without auditability. Persisting the planned sequence is mandatory for route stability, concurrency locking, and `audit_logs` traceability.

#### Comparison of Persistence Designs

| Design Option | New Tables | Schema Summary | Pros | Cons / Why Accepted or Rejected |
|---|---:|---|---|---|
| **Option 1: Columns on `deliveries` Only** (+ Cache for offer timer) | **`0`** | Add `batch_code VARCHAR(32)`, `route_version`, `pickup_seq`, `dropoff_seq`, `pickup_arrived_at`, `pickup_eta_at`, `dropoff_eta_at` on `deliveries`. | Zero new tables. | **Rejected:** Violates 3NF—batch-level state (`batch_status`, `route_version`, `offer_expires_at`, `offered_rider_id`) is duplicated across 1–3 rows, risking partial updates and offering no single parent PK row for atomic `SELECT ... FOR UPDATE`. |
| **Option 2: 1 Minimal `delivery_batches` Header Table + Columns on `deliveries`** *(Recommended)* | **`1`** | 1 normalized header table `delivery_batches` + `batch_id`, `pickup_seq`, `dropoff_seq`, `pickup_arrived_at`, `pickup_verified_at`, `pickup_eta_at`, `dropoff_eta_at`, and generated `active_order_key` on `deliveries` (+ `orders.pickup_code`, `orders.ready_at`). | **Accepted:** Strictly 3NF; zero redundant stop table; single `batch_id` row for `lockForUpdate()`; preserves full reassignment history; ENUMs over lookup tables. | Requires 1 small table (`delivery_batches`) + `ALTER TABLE deliveries` / `orders` upon approval. |
| **Option 3: `delivery_batches` + `delivery_batch_stops` + `deliveries`** | **`2`** | Separate `delivery_batch_stops` table (`stop_id`, `batch_id`, `stop_type`, `seq`, `status`, `lat`, `lng`) joined to `deliveries`. | Explicit row per physical stop. | **Rejected as Over-Engineered:** Every delivery has *at most* 1 pickup and 1 drop-off whose coordinates already live on `addresses` and `orders`. A 2nd table duplicates coordinates/statuses that are deterministically derived from `(pickup_seq, dropoff_seq, delivery_status)`. |

#### SQL Proposal Sketch for Option 2 (Documentation Only — Do NOT Run Without Approval)

```sql
-- 1. Minimal normalized batch/trip header (1 row per offered/active trip of 1..3 orders)
CREATE TABLE delivery_batches (
    batch_id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rider_id                 BIGINT UNSIGNED NULL COMMENT 'Currently offered or assigned rider',
    zone_city_id             BIGINT UNSIGNED NOT NULL COMMENT 'Dispatch city scope from cities',
    batch_status             ENUM('offered','accepted','in_progress','paused_emergency','completed','cancelled','expired') NOT NULL DEFAULT 'offered',
    route_version            SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    current_stop_seq         TINYINT UNSIGNED NOT NULL DEFAULT 1,
    total_stops              TINYINT UNSIGNED NOT NULL DEFAULT 2,
    planned_distance_meters  INT UNSIGNED NULL,
    planned_duration_seconds INT UNSIGNED NULL,
    origin_latitude          DECIMAL(10,8) NULL COMMENT 'Rider GPS anchor when route was planned',
    origin_longitude         DECIMAL(11,8) NULL,
    offer_expires_at         DATETIME NULL COMMENT 'Manila/UTC deadline while batch_status = offered',
    accepted_at              TIMESTAMP NULL,
    completed_at             TIMESTAMP NULL,
    cancelled_at             TIMESTAMP NULL,
    created_at               TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at               TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (batch_id),
    KEY idx_delivery_batches_rider_status (rider_id, batch_status),
    KEY idx_delivery_batches_status_expires (batch_status, offer_expires_at),
    KEY idx_delivery_batches_zone (zone_city_id, batch_status),
    CONSTRAINT fk_delivery_batches_rider FOREIGN KEY (rider_id) REFERENCES riders (rider_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_delivery_batches_city FOREIGN KEY (zone_city_id) REFERENCES cities (city_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT chk_delivery_batches_stops CHECK (total_stops >= 1 AND current_stop_seq >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Extend deliveries minimally + replace uk_deliveries_order with active-only unique key
ALTER TABLE deliveries
    ADD COLUMN batch_id           BIGINT UNSIGNED NULL AFTER order_id,
    ADD COLUMN pickup_seq         TINYINT UNSIGNED NULL AFTER delivery_status,
    ADD COLUMN dropoff_seq        TINYINT UNSIGNED NULL AFTER pickup_seq,
    ADD COLUMN pickup_arrived_at  TIMESTAMP NULL AFTER accepted_at,
    ADD COLUMN pickup_verified_at TIMESTAMP NULL AFTER pickup_arrived_at,
    ADD COLUMN pickup_eta_at      DATETIME NULL AFTER delivered_at,
    ADD COLUMN dropoff_eta_at     DATETIME NULL AFTER pickup_eta_at,
    ADD COLUMN active_order_key   BIGINT UNSIGNED GENERATED ALWAYS AS (
        IF(delivery_status IN ('cancelled', 'failed'), NULL, order_id)
    ) STORED COMMENT 'Enforces at most 1 non-terminal delivery per order while preserving failed/reassigned history',
    DROP INDEX uk_deliveries_order,
    ADD UNIQUE KEY uk_deliveries_active_order (active_order_key),
    ADD KEY idx_deliveries_batch_seq (batch_id, pickup_seq, dropoff_seq),
    ADD CONSTRAINT fk_deliveries_batch FOREIGN KEY (batch_id) REFERENCES delivery_batches (batch_id) ON DELETE SET NULL ON UPDATE RESTRICT,
    ADD CONSTRAINT chk_deliveries_stop_precedence CHECK (
        pickup_seq IS NULL OR dropoff_seq IS NULL OR pickup_seq < dropoff_seq
    );

-- 3. Pickup verification code & kitchen ready timestamp on orders
ALTER TABLE orders
    ADD COLUMN pickup_code CHAR(4) NULL COMMENT 'CSPRNG 4-digit code shown to restaurant, verified by rider at pickup' AFTER order_reference,
    ADD COLUMN ready_at    TIMESTAMP NULL AFTER accepted_at;
```

**Column-by-Column Justification:**
- `delivery_batches`: `rider_id` + `batch_status` + `offer_expires_at` manage atomic offer/escalation locking; `route_version` prevents stale-UI mutations; `current_stop_seq` + `total_stops` enforce strict sequential stop progression; `planned_distance_meters` / `planned_duration_seconds` / `origin_lat/lng` make route generation reproducible in audits; `zone_city_id` scopes Admin monitoring.
- `deliveries`: `batch_id` links the sub-order delivery to its trip; `pickup_seq` & `dropoff_seq` persist the exact system sequence without a 3rd table; `pickup_arrived_at` & `pickup_verified_at` audit kitchen wait time and handoff verification; `pickup_eta_at` & `dropoff_eta_at` give restaurants and customers stable ETAs; `active_order_key` enforces 1 active delivery per order while keeping historical failed/cancelled attempts intact.
- `orders`: `pickup_code` prevents wrong-bag/remote pickup fraud; `ready_at` eliminates the Step 9a gap where `ready` had no timestamp.

#### Example JSON Payload (`GET /api/rider/route/current`)

```json
{
  "success": true,
  "message": "Active batch route retrieved.",
  "data": {
    "batch": {
      "batch_id": 412,
      "batch_status": "in_progress",
      "zone_city": "Zamboanga City",
      "route_version": 1,
      "current_stop_seq": 2,
      "total_stops": 3,
      "order_count": 2,
      "planned_distance_km": 3.8,
      "planned_duration_minutes": 24,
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
          "location_name": "Kusina Maria — Main Branch",
          "address_text": "Mayor Jaldon St, Canelar, Zamboanga City, Zamboanga del Sur",
          "latitude": 6.91342,
          "longitude": 122.07215,
          "eta_at": "2026-12-01T19:10:00+08:00",
          "arrived_at": "2026-12-01T19:09:20+08:00",
          "completed_at": "2026-12-01T19:11:05+08:00",
          "navigation_url": "https://www.google.com/maps/dir/?api=1&destination=6.91342,122.07215",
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
          "location_name": "Chavacano Grill",
          "address_text": "Gov. Camins Ave, Canelar, Zamboanga City, Zamboanga del Sur",
          "latitude": 6.91610,
          "longitude": 122.07580,
          "eta_at": "2026-12-01T19:15:00+08:00",
          "arrived_at": "2026-12-01T19:14:40+08:00",
          "completed_at": null,
          "kitchen_wait_seconds": 95,
          "unbatch_eligible_at": "2026-12-01T19:24:40+08:00",
          "navigation_url": "https://www.google.com/maps/dir/?api=1&destination=6.91610,122.07580",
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
                { "item_name": "Chicken Pyanggang", "quantity": 2 }
              ]
            }
          ]
        },
        {
          "seq": 3,
          "stop_type": "DROPOFF",
          "stop_status": "pending",
          "is_current": false,
          "location_name": "Maria S. (Shared Multi-Cart Drop-off)",
          "address_text": "Tetuan, Zamboanga City, Zamboanga del Sur",
          "latitude": 6.90890,
          "longitude": 122.08410,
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
              "restaurant_name": "Kusina Maria — Main Branch",
              "payment_method": "cod",
              "requires_cod_collection": true,
              "amount_to_collect": 399.00
            },
            {
              "delivery_id": 802,
              "order_id": 1052,
              "order_reference": "SALO-20261201-1052",
              "restaurant_name": "Chavacano Grill",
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

---

### 9.10 Audit Trail (`audit_logs` Events)

Every route, dispatch, and exception event writes an immutable row via `AuditLogService::record()`:

| `action` | `entity_type` | Recorded `old_values` / `new_values` & `reason` |
|---|---|---|
| `dispatch_batch_created` | `delivery_batches` | `order_ids`, `stops[]` (`pickup_seq`, `dropoff_seq`), `planned_distance_meters`, `planned_duration_seconds`, `route_version: 1` |
| `dispatch_batch_offered` | `delivery_batches` | `rider_id`, `offer_expires_at`, `score_breakdown` |
| `rider_batch_offer_accepted` / `declined` / `expired` | `delivery_batches` | `rider_id`, `batch_status`, `order_ids` |
| `route_version_incremented` | `delivery_batches` | Old & new `route_version`, old & new `stops[]`, trigger (`order_cancelled`, `kitchen_delay_unbatch`, `stop_failed`, `admin_resequence`), `reason` |
| `rider_pickup_arrived` / `rider_pickup_verified` | `deliveries` | `order_id`, `batch_id`, `seq`, `pickup_code_verified: true` |
| `rider_batch_emergency_paused` | `delivery_batches` | `rider_id`, `emergency_type`, `active_order_ids`, `reason` |
| `admin_delivery_assigned` / `admin_delivery_reassigned` | `deliveries` | Previous `delivery_id` & `rider_id`, new `delivery_id` & `rider_id`, `batch_id`, mandatory `reason` |

---

## 10. Step E — Status Model, State Machines & API Surface

### 10.1 Coordinated State Machines (`Batch` ↔ `Stop` ↔ `Delivery` ↔ `Order`)

```mermaid
sequenceDiagram
    participant Sys as SALO Dispatch & Route Planner
    participant R as Rider App
    participant Rest as Restaurant Staff
    participant C as Customer
    participant Adm as Admin

    Rest->>Sys: Mark Order Accepted / Preparing / Ready (generates 4-digit pickup_code)
    Sys->>Sys: Build Batch (1..3 orders) + Exact Route (route_version = 1)
    Sys->>R: Offer Batch (batch_status = offered, 45s timer)
    alt Rider Accepts Within 45s
        R->>Sys: POST /api/rider/batches/{id}/accept
        Sys->>Rest: Notify "Rider Assigned + Pickup ETA"
        Sys->>C: Notify "Rider Assigned"
    else Rider Declines or Timer Expires
        Sys->>Sys: Escalate to Next Rider -> Alert Admin if Exhausted
        Adm->>Sys: Manual Assign Fallback (if needed)
    end
    R->>Sys: POST /api/rider/route/stops/1/arrive (pickup_arrived_at)
    R->>Sys: POST /api/rider/route/stops/1/pickup (4-digit pickup_code)
    Sys->>C: order_status = out_for_delivery + Honest Route ETA
    R->>Sys: POST /api/rider/route/stops/2/arrive (order_status = arrived)
    R->>C: SALO Connect Call / Gate Handoff (order_status = customer_reached)
    R->>Sys: POST /api/rider/deliveries/{orderId}/delivered (POD photo + exact COD)
    Sys->>C: order_status = delivered (Customer confirms -> completed)
```

#### Relationship Between `orders.order_status`, `deliveries.delivery_status`, `delivery_batches.batch_status`, and Derived `stop_status`

- **`stop_status` is 100% derived (zero extra column):**
  - For a `PICKUP` stop $s$: `completed` when all active orders in $s$ have `delivery_status IN ('picked_up','delivered')`; `arrived` when `pickup_arrived_at IS NOT NULL`; `en_route` when `batch.current_stop_seq == s` and `pickup_arrived_at IS NULL`; `skipped` when all orders in $s$ are `cancelled`/`failed`; otherwise `pending`.
  - For a `DROPOFF` stop $s$: `completed` when all active orders in $s$ have `delivery_status = 'delivered'`; `arrived` when `orders.order_status IN ('arrived','customer_reached')`; `en_route` when `batch.current_stop_seq == s` and not yet `arrived`; `skipped` when all orders in $s$ are `cancelled`/`failed`; otherwise `pending`.
- **Clarifying `orders.order_status` (`out_for_delivery` → `delivered` → `completed`):**
  - `orders.order_status` stays `preparing` or `ready` while `deliveries.delivery_status` transitions `pending_assignment → offered → accepted` (even after `pickup_arrived_at`).
  - Only when the rider enters the valid `pickup_code` on that order does `deliveries.delivery_status` become `picked_up`, `delivery_batches.batch_status` become `in_progress` (if still `accepted`), and **that specific order's** `orders.order_status` become `out_for_delivery`!
  - At that order's `DROPOFF` stop, `arrive` sets `orders.order_status = 'arrived'`; SALO Connect response (or approved PIN/gate handoff) sets `customer_reached`; `delivered` sets `deliveries.delivery_status = 'delivered'` and `orders.order_status = 'delivered'` (`deliveries.delivered_at = now()`).
  - **Closing the `delivered → completed` Open Item:** `orders.order_status` moves from `'delivered'` to `'completed'` (`orders.completed_at = now()`) when **either** (a) the Customer clicks **Confirm Order Received** (`POST /api/customer/orders/{id}/confirm-received`), **or** (b) `24 hours` (`orders.auto_complete_after_delivery_hours`) have elapsed since `deliveries.delivered_at` with `payment_status = 'paid'` and **no open dispute or support ticket** linked to `order_id`. Parent `checkouts` status derives `Completed` only when every non-cancelled sibling `orders` row is `completed`.

#### Master State Transition Table

| Entity | From Status | To Status | Triggering Actor | Side Effects | Invalid Transition HTTP Code |
|---|---|---|---|---|---|
| `delivery_batches` | *(new)* | `offered` | System / Admin | Sets `route_version = 1`, `offer_expires_at = now + 45s`, `deliveries` → `offered`; dispatches `ExpireBatchOfferJob` | — |
| `delivery_batches` | `offered` | `accepted` | Offered Rider / Admin | Locks batch + orders; sets `accepted_at`, `deliveries` → `accepted`, snapshots `rider_compensation`; notifies restaurants & customers | `409` (expired / taken / active batch exists) · `403` (offline / self-order) |
| `delivery_batches` | `offered` | `offered` *(next rider)* / `expired` | Rider (`decline`) / Timeout Job | Inserts `rider_delivery_declines`; re-offers to next eligible rider (`route_version + 1`), or marks `expired` (`deliveries` → `pending_assignment`) + notifies Admin | `409` if already `accepted` |
| `delivery_batches` | `accepted` | `in_progress` | Assigned Rider | Triggered automatically upon first verified `picked_up` in the batch | `409` |
| `delivery_batches` | `accepted` \| `in_progress` | `paused_emergency` | Assigned Rider / Admin | Halts timers, sets rider `temporarily_unavailable`, alerts Admin & customers, logs incident | `409` if already terminal |
| `delivery_batches` | `in_progress` | `completed` | System (on last stop) | Triggered when all `deliveries` in batch reach terminal state (`≥ 1` `delivered`); applies `stop_new_offers` if toggled | `409` |
| `deliveries` | `accepted` | `picked_up` | Assigned Rider | Requires `current_stop_seq == pickup_seq`, `pickup_arrived_at IS NOT NULL`, `orders.order_status == 'ready'`, valid 4-digit `pickup_code`; sets `orders.order_status = 'out_for_delivery'`; advances `current_stop_seq` when all stop orders picked up | `422` (wrong `pickup_code`) · `409` (not `ready` / wrong stop / stale `route_version`) |
| `orders` | `out_for_delivery` | `arrived` | Assigned Rider | Requires `current_stop_seq == dropoff_seq` & `delivery_status == 'picked_up'`; sets `orders.arrived_at`, broadcasts Reverb `OrderStatusUpdated` | `409` |
| `orders` | `arrived` | `customer_reached` | Customer (Call) | Existing SALO Connect `respondToCall('accept')` | `409` |
| `deliveries` & `orders` | `picked_up` (`customer_reached`) | `delivered` | Assigned Rider | Validates POD photo (when required) + exact centavo COD (`payments` → `paid`, `cod_remittance_status = 'pending'`), deducts `on_completion` inventory, advances `current_stop_seq` | `422` (COD mismatch / missing POD) · `409` (wrong stop / customer not reached) |
| `deliveries` & `orders` | `accepted` \| `picked_up` | `failed` | Assigned Rider / Admin | Requires structured `failure_reason` (`5–255` chars) + notes/evidence; sets `failed_at`, `orders.order_status = 'failed'`, advances batch to next stop, alerts Admin | `422` / `409` |
| `deliveries` *(Reassign)* | `failed` \| `cancelled` *(pre-pickup)* | *(new `deliveries` row `offered`/`accepted`)* | Admin | Old row preserved intact; `active_order_key` becomes `NULL` on old row so new `deliveries` row inserts cleanly for new rider + audit log | `409` if already `delivered` |
| `orders` | `delivered` | `completed` | Customer / Scheduler / Admin | Sets `orders.completed_at = now()` (blocked if payment unpaid or open dispute exists) | `409` |

---

### 10.2 Proposed API Surface (Existing vs. Changed vs. New)

| Status | Method & Endpoint | Auth & Role | Request Body / Query | Response & Error Codes |
|---|---|---|---|---|
| **Changed** | `PATCH /api/rider/availability` | `auth`, `role:rider` | `{ status: "online"\|"offline"\|"temporarily_unavailable", zone_city_id?: int, stop_after_current_trip?: bool }` | `200` `{ status, is_online, zone_city_id, expires_at, stop_after_current_trip }` · `403` inactive · `409` active batch when going `offline` · `422` invalid city |
| **New** | `GET /api/rider/batches/offer` | `auth`, `role:rider` | — | `200` `{ offer: BatchOfferPayload \| null, server_now }` (includes `offer_expires_at`, total km, guaranteed rider pay, COD total, ordered stop preview) |
| **New** | `POST /api/rider/batches/{batchId}/accept` | `auth`, `role:rider` | `{ idempotency_key?: string }` | `200` `{ batch }` (idempotent on replay by same rider) · `403` offline/self-order · `409` expired/already taken/COD cap exceeded |
| **New** | `POST /api/rider/batches/{batchId}/decline` | `auth`, `role:rider`, `throttle:60,1` | `{ reason?: string }` | `200` `{ batch_id, declined: true }` (escalates offer immediately) · `409` no longer offered |
| **New** | `GET /api/rider/route/current` | `auth`, `role:rider` | — | `200` `{ batch: ActiveRoutePayload \| null, server_now }` (see JSON in §9.9) |
| **New** | `POST /api/rider/route/stops/{seq}/arrive` | `auth`, `role:rider` | `{ expected_route_version: int, latitude?: number, longitude?: number }` | `200` `{ batch }` (sets `pickup_arrived_at` for `PICKUP`, or delegates to `OrderConnectService::markArrived` for `DROPOFF`) · `409` wrong `seq` or `ROUTE_VERSION_CHANGED` |
| **New** | `POST /api/rider/route/stops/{seq}/pickup` | `auth`, `role:rider` | `{ order_id: int, pickup_code: "4829", expected_route_version: int }` | `200` `{ batch, delivery }` · `422` invalid `pickup_code` · `409` order not `ready` or wrong stop |
| **New** | `POST /api/rider/route/stops/{seq}/unbatch-delayed` | `auth`, `role:rider` | `{ order_id: int, expected_route_version: int, notes?: string }` | `200` `{ batch }` (allowed only when `pickup_arrived_at + max_wait <= now`, order still `preparing`, and rider holds `≥ 1` `picked_up` order) · `409` threshold not met |
| **New** | `POST /api/rider/batches/{batchId}/emergency` | `auth`, `role:rider` | `{ type: "accident"\|"vehicle_breakdown"\|"unsafe_area", notes: string, latitude?: number, longitude?: number }` | `200` `{ batch }` (pauses batch, alerts Admin, zero auto-penalty) |
| **Existing *(Kept Compatible)*** | `POST /api/rider/deliveries/{orderId}/delivered` *(and `/orders/{id}/deliver`)* | `auth`, `role:rider` | `multipart/form-data`: `collected_amount?`, `recipient_name?`, `delivery_notes?`, `proof_photo?`, `proof_latitude?`, `proof_longitude?`, `expected_route_version?` | `200` `{ delivery, batch }` (additionally verifies `orderId` belongs to `current_stop_seq` and advances stop/batch!) · `409` / `422` |
| **Existing *(Kept Compatible)*** | `POST /api/rider/deliveries/{orderId}/fail` | `auth`, `role:rider` | `{ failure_reason: string, reason_code?: string, delivery_notes?: string, expected_route_version?: int }` | `200` `{ delivery, batch }` (marks order `failed`, increments `route_version` if needed, advances `current_stop_seq`) |
| **Existing *(Adapter)*** | `GET /api/rider/deliveries/current` | `auth`, `role:rider` | — | `200` `{ delivery, batch_summary }` — returns the current stop's primary delivery so existing hooks/tests do not break |
| **Existing *(Scoped)*** | `GET /api/rider/deliveries/available` | `auth`, `role:rider` | `?page=1&per_page=15` | Returns urgent fallback batches only when `dispatch.allow_urgent_pool_fallback = true` (empty otherwise while auto-dispatch offers are active) |
| **Changed** | `GET /api/customer/orders/{id}/tracking` | `auth` (own order) | — | Adds `{ eta_at, eta_window_min,eta_window_max, stops_ahead_count, rider_location_masked }`; **fixes bug** so `rider.name` returns `first_name` only (`plate_number` omitted for non-admin) |
| **New** | `POST /api/customer/orders/{id}/confirm-received` | `auth` (own order) | — | `200` `{ order }` (`delivered → completed`, sets `completed_at`) · `409` if not `delivered` or unpaid/disputed |
| **New** | `GET /api/admin/dispatch/board` | `auth`, `role:admin` | `?city_id=&filter=unassigned\|offered\|active\|stalled\|emergency` | `200` live summary: unassigned orders, active batches, online riders (with GPS age + COD cash-on-hand), stuck/emergency alerts |
| **New** | `POST /api/admin/dispatch/assign` | `auth`, `role:admin` | `{ order_ids: int[], rider_id: int, force_offer_or_direct: "offer"\|"direct", reason: string }` | `200` `{ batch }` — builds system route for `order_ids` and assigns/offers to `rider_id` with audit log · `409` / `422` |
| **New** | `POST /api/admin/dispatch/deliveries/{orderId}/reassign` | `auth`, `role:admin` | `{ new_rider_id: int, reason: string }` | `200` `{ old_delivery_id, new_delivery, batch }` — cancels/fails old attempt cleanly, creates new attempt, updates both batches & notifies all parties |

---

### 10.3 Role Authorization & Data-Isolation Matrix

| Resource / Field | Rider (`role:rider`) | Restaurant (`role:owner,staff` + `orders.view`) | Customer (`auth` owner of `order_id`) | Admin (`role:admin`) |
|---|---|---|---|---|
| **Batch Offer / Active Route (`stops[]`)** | **Own `rider_id` only** (`404` on another rider's batch). Never sees `orders.pickup_code`. | Sees only own restaurant's order pickup ETA & rider `first_name` (`404` on other orders in same batch!). | Never sees batch object or sibling orders belonging to other customers. | Full read + manual assign/reassign/cancel with mandatory `reason`. |
| **`orders.pickup_code` (`4` digits)** | **Write-only verification input** (never returned in any Rider GET endpoint!). | **Read-only display** on `OwnerOrdersPage` / order detail for own restaurant's `delivery` orders. | Hidden (not needed by customer). | Visible in Admin Order Detail for support troubleshooting. |
| **Customer Phone & Exact House No.** | Hidden during `offered`; unlocked **only** on active `DROPOFF` stop; `null` once `delivered`/`failed`/`cancelled`. | Visible on own restaurant's order detail per Step 8b. | Own record. | Visible. |
| **Rider Identity & Live GPS** | Own profile & GPS. | Rider `first_name` + pickup arrival status only. | Rider `first_name` + `vehicle_type` only; GPS masked (`rider_location_masked = true`) while rider is at an earlier customer's stop, and `null` once terminal. | Full rider name, plate, GPS trail, and COD cash-on-hand. |
| **Proof of Delivery Photo** | Own `delivery_id` via `/api/rider/deliveries/{orderId}/proof`. | Denied (`403`). | Own `order_id` via `/api/customer/orders/{id}/delivery-proof`. | Allowed via `/api/admin/orders/{id}/delivery-proof` (all accesses logged in `audit_logs`). |

---

### 10.4 Validation, Rate Limiting, Idempotency & Race Handling

- **Rate Limits:**
  - `POST /api/rider/location`: `throttle:60,1` (`1/sec` max; client `useRiderGpsTracker` posts every `10–15s`).
  - `POST /api/rider/route/stops/{seq}/pickup`: `throttle:10,1` per rider/order to block brute-forcing the 4-digit `pickup_code` (`10` guesses/min against `10,000` combinations = `0.1%` chance; logs failed attempts in `audit_logs`).
  - `POST /api/rider/batches/{batchId}/accept|decline`: `throttle:30,1`.
- **Race Handling:** Canonical lock order (`delivery_batches` → `orders ASC` → `deliveries ASC` → `payments ASC`) inside `DB::transaction()` + MySQL `uk_deliveries_active_order` unique constraint + `expected_route_version` optimistic check.
- **Idempotency:** Retrying `accept`, `arrive`, `pickup`, or `delivered` by the same assigned rider when already in the target state returns `200 OK` without re-running notifications, inventory deductions, or COD mutations.

---

## 11. Step F — Role-by-Role UI/UX Specification

All screens strictly follow [RESPONSIVE_GUIDE.md](file:///c:/xampp/htdocs/Salo_Final/docs/RESPONSIVE_GUIDE.md) (`320px–479px` mobile-first base, `44×44px` minimum touch targets, `font-size: max(16px, 1rem)` on mobile inputs to prevent iOS zoom, `100dvh` + `env(safe-area-inset-bottom)`) and [FILIPINO_FIESTA_DESIGN_SYSTEM.md](file:///c:/xampp/htdocs/Salo_Final/docs/frontend/FILIPINO_FIESTA_DESIGN_SYSTEM.md) (pure white `#FFFFFF` / dark `#171717` neutral surfaces, Fiesta Orange `#F36B2B` primary CTAs, `--card-brand-orange` / `--card-brand-gold` / `--card-brand-green` / `--card-brand-brown` semantic summary cards, English functional UI with at most **one** brand greeting on the Rider Dashboard: *"Kain tayo — let's get it there!"*).

### 11.1 Rider Workspace (Mobile-First `360px` Single-Hand Operation)

1. **Go Online + Zone Selector (`RiderGoOnlinePage` / `RiderDashboardPage`):**
   - Displays pre-flight eligibility checklist: Account Active, GPS Signal Verified (`< 120s`), COD Cash-on-Hand Bar (`₱850 / ₱3,000 limit` in `--card-brand-gold`), and Shift Status badge.
   - Dropdown to confirm **Service Zone (City)** (defaults to `riders.base_city_id`, selectable from active `platform_service_areas` cities).
   - Full-width `48px` primary CTA: **Go Online in Zamboanga City**. When already on a batch, shows a secondary toggle: **Go Offline After Current Trip**.
2. **Incoming Batch Offer Sheet (Bottom Sheet / Full-Card Overlay on `RiderDashboardPage` & `RiderDeliveriesPage`):**
   - Triggered via Reverb WebSocket (`rider.{riderId}`) + `10s` fallback poll.
   - Header: Circular/bar **Countdown Timer (`45s`)** + badge (`Single Delivery` or `2-Order Batch · 3 Stops`).
   - Earnings & Cash Summary strip: **Guaranteed Rider Pay (`₱78.00`)** (`--card-brand-gold`), **Total Distance & Est. Time (`3.8 km · ~24 min`)**, and **Total COD Cash Needed (`₱964.00`)** (or `Prepaid — No Cash Collection`).
   - Mini Route Timeline (read-only): `Stop 1: Pickup Kusina Maria → Stop 2: Pickup Chavacano Grill → Stop 3: Drop-off Tetuan (2 orders)`.
   - Sticky footer with two `48px` touch buttons: **Decline** (outline) and **Accept Route (`45s`)** (Fiesta Orange primary).
3. **Active Route Screen (`RiderActiveDeliveryPage` + `RiderMapPage` Unified Stop Runner):**
   - **Top Progress Bar:** `Stop 2 of 3 · Route v1` + compact **Safety / Emergency** shield button in header.
   - **Primary Active Stop Card (`--card-brand-orange` accent):**
     - Clear badge (`STOP 2 · PICKUP` or `STOP 3 · DROPOFF`), establishment or recipient name, full formal address + landmark (`.address-text`), and `44px` **Open in Maps** button.
     - Single contextual primary CTA at bottom: **Arrived at Restaurant** → **Verify & Confirm Pickup** → **Arrived at Customer** → **Complete Delivery**.
   - **Upcoming Stops Accordion (Below Fold):** Collapsed read-only cards (`Stop 3 · Drop-off · Maria S. · Est. 7:27 PM`) with lock icon—no action buttons, making stop improvisation impossible.
4. **Handoff at Restaurant Modal/Panel (`PICKUP` Stop After Arrival):**
   - Shows restaurant name, order reference (`SALO-20261201-1052`), item checklist (`2× Chicken Pyanggang`), kitchen readiness badge (`Preparing` vs `Ready for Pickup`), and live wait timer (`Waiting 01:35`).
   - 4-box numeric input (`font-size: 20px`, `inputMode="numeric"`) for the **4-Digit Restaurant Pickup Code**. Submit button unlocks only when `order_status === 'ready'` and 4 digits are entered. If `kitchen_wait >= 10 min` while carrying picked-up food, reveals **Kitchen Delayed — Request Unbatch**.
5. **Delivery Confirmation & Per-Order COD Panel (`DROPOFF` Stop):**
   - Integrates existing SALO Connect controls (`Call Customer`, `Request Wait` response, in-app chat) when `order_status === 'arrived'`.
   - Once `customer_reached`: displays **Per-Order Breakdown**:
     - If 2 sibling orders are at this shared stop: Card 1 (`SALO-1051 · Kusina Maria · Collect ₱399.00`), Card 2 (`SALO-1052 · Chavacano Grill · Collect ₱565.00`), plus **Combined Cash Banner (`Total Due from Customer: ₱964.00`)**.
     - Live camera / upload POD (`PickupPhotoDialog`) + optional recipient name + exact COD confirmation per order (`16px+` numeric input or 1-tap exact amount confirm chip).
6. **Failed Stop / Emergency Flow:**
   - Structured bottom sheet with radio reason codes (filtered by `PICKUP` vs `DROPOFF`), mandatory notes (`5–255` chars), optional evidence photo, and clear notice: *"Admin will review this report. Proceeding to your next stop."*
7. **Trip Summary Card (Upon Final Stop Completion):**
   - Shows completed stops count, total trip duration, **Total Earned (`₱78.00`)**, **COD Collected This Trip (`₱964.00`)**, updated COD Cash-on-Hand meter, and CTA: **Back to Waiting for Offers** (or **You Are Now Offline** if `stop_after_current_trip` was checked).

---

### 11.2 Restaurant Workspace (`OwnerOrdersPage`)

- **Pickup Code Badge:** Every accepted `delivery` order card displays a high-contrast neutral pill: **`Pickup Code: 4829`** with helper caption *"Give this 4-digit code to the rider when handing over the bag."*
- **Rider Progress Indicator:** Shows `"Looking for rider"` → `"Rider Juan assigned · Est. arrival 7:14 PM"` → **`"Rider Juan is at the counter"`** (`--card-brand-green` chip when `pickup_arrived_at` is set) → `"Picked up at 7:16 PM"`.
- **Mark Ready Button:** Prominent primary action on `preparing` cards; sets `ready_at` and immediately alerts the assigned rider.

---

### 11.3 Customer Workspace (`OrderDetailPage` & Tracking View)

- **Honest Timeline & ETA Banner:** Displays `Pending → Accepted → Preparing → Ready → Out for Delivery → Arrived → Delivered → Completed`, plus an honest `Asia/Manila` ETA range (`Est. arrival 7:25 PM – 7:32 PM`).
- **Batch Transparency Without Privacy Leakage:** If `stops_ahead_count > 0`, displays a calm status note: *"Juan (`Motorcycle`) is completing 1 nearby stop on the way to you. Your ETA already includes this stop."* Map shows restaurant pin, customer home pin, and coarse/corridor rider indicator until `stops_ahead_count === 0`, then live rider pin.
- **Post-Delivery Action:** Once `order_status === 'delivered'`, shows **Confirm Order Received** button (transitions to `completed`) alongside **View Proof Photo**, **View Receipt**, **Rate Restaurant / Rider**, and **Report an Issue**.

---

### 11.4 Admin Workspace (`AdminDispatchPage` / Enhanced `AdminOrdersPage`)

- **4 Summary KPI Cards:** `Unassigned Ready/Preparing Orders` (`--card-brand-orange`), `Active Batches in Transit`, `Stalled / Emergency Alerts` (danger semantic badge), and `Riders Near COD Cap` (`--card-brand-gold`).
- **Split-View / Tabbed Dispatch Board (Responsive `DataTable` below `1024px`):**
  1. **Needs Attention Queue:** Exhausted offers (`batch_status = 'expired'`), accepted batches with `> 15 min` no pickup arrival, `paused_emergency` batches, and `failed` stops awaiting resolution.
  2. **Unassigned Orders & Manual Batch Builder:** Select `1–3` unassigned orders → preview system-computed route & ETA → **Assign / Offer to Online Rider** modal (with mandatory `reason`).
  3. **Live Active Trips:** Expandable batch rows showing `Stop 1..N` progress, `route_version`, rider last GPS age, and **Reassign Order / Cancel Order** actions.
  4. **Online Riders & COD Cash-on-Hand Table:** Rider name, zone city, shift match, active batch, **Unremitted COD (`pending` + `submitted` vs `₱3,000` cap)**, and quick link to `AdminFinancePage` COD remittance verification.

---

## 12. Step G — Business-Rule Alignment Check

Every requirement in [SALO_BUSINESS_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_BUSINESS_RULES.md) was audited against this plan:

| Business Rule Reference | Requirement Summary | Plan Alignment Status & Exact Mechanism |
|---|---|---|
| **§2.1, §2.4 & §64 (Traceability, Separation & Snapshots)** | Separate customer payment, delivery fee, rider compensation, tips, COD collection, COD remittance; immutable snapshots. | **Fully Aligned:** Every sub-order retains its own `orders`, `deliveries`, `payments`, and `payment_allocations` row. `deliveries.rider_compensation` is snapshotted separately from `orders.delivery_fee` and `orders.tip_amount`. |
| **§2.5 & §87 #1–4, #15–16 (No Implicit Refunds/Payouts from Status)** | Status changes never auto-create refunds, charges, or payouts; no double rider/restaurant pay. | **Fully Aligned:** Stop failures (`failed`, `cancelled`) never mutate paid transactions or create refund rows; Admin/Finance executes refunds/adjustments separately. Idempotent transitions + `uk_deliveries_active_order` prevent paying two riders for one completed delivery. |
| **§3.1–§3.6 & §87 #2, #19 (Independent Sub-Orders & Parent Completion)** | Multi-restaurant sub-orders keep separate status, address, fee, rider, POD, COD; parent checkout never completes while a sub-order is unresolved. | **Fully Aligned:** Even when batched onto 1 rider, sub-orders stay 100% independent rows; one restaurant rejecting or one stop failing never cancels sibling sub-orders; parent checkout derives `Completed` only when all non-cancelled sub-orders reach `completed`. |
| **§10, §51, §56 & §36.6 (Rider Safety & Fair Review)** | Safety prioritized in accidents/breakdowns; Admin decides reassignment/return/refund; **no automatic financial penalty or silent earnings deduction** on riders. | **Fully Aligned:** `POST /batches/{id}/emergency` pauses timers immediately with zero automatic penalty; COD discrepancies and failed stops go to Admin review without touching `rider_compensation` history. |
| **§33.1–§33.4 & §58 (Delivery Fees Per Sub-Order; Policy Versioning)** | Each sub-order pays its own delivery fee even to the same address; fee/config changes affect new orders only. | **Fully Aligned:** Batching never alters `orders.delivery_fee`; changing `riders.base_pay` or `orders.delivery_fee_*` in `platform_settings` affects only newly created assignments/orders. |
| **§35 & §87 #6 (Delivery Fee ≠ Rider Earnings; COD ≠ Rider Income)** | Separate rider pay from delivery fee and from COD cash. | **Fixes Existing Repo Bug:** Replaces the current fallback in `RiderFinanceService.php` (`rider_compensation > 0 ? rider_compensation : delivery_fee`) with an explicit `riders.base_pay + per_extra_km_pay` snapshot on `deliveries.rider_compensation`. |
| **§36.1–§36.5 & §87 #14, #18 (COD Exact Collection, No Screenshot Approval, Admin Remittance)** | Exact COD collection; partial cash rejected; rider never approves online payment screenshots; only Admin confirms COD remittance. | **Fully Aligned + 1 Minor Wording Clarification Proposed:** In §36.1 (*"The rider confirms the total cash received"*), we display the combined total due at a shared customer stop **and** record confirmation per sub-order row so partial-order refusal (`Accept Order A, Refuse Order B`) remains exact. **Update [SALO_BUSINESS_RULES.md](file:///c:/xampp/htdocs/Salo_Final/documentation/SALO_BUSINESS_RULES.md) §36.1 & §36.5** upon approval to document per-sub-order confirmation UI and the `riders.max_cod_cash_on_hand` dispatch limit. |
| **§48, §49, §62 & §69 (Evidence on Failure, No Silent Address Edits, Anti-Collusion, Audit Logs)** | Valid reason + evidence for failed delivery; never silently overwrite `orders.delivery_address_text`; monitor false pickups; full `audit_logs`. | **Fully Aligned:** 4-digit CSPRNG `orders.pickup_code` blocks false remote pickups (§62); `orders` address snapshot is immutable; all route/offer/reassign/failure events log old/new JSON in `audit_logs`. |

---

## 13. Step H — Phased Implementation Roadmap (R1–R5)

### 13.1 Phase Dependency Graph & Minimum Viable Real-Rider Slice

```mermaid
flowchart LR
    R1["Phase R1: Coordinates, Zone Availability & Rider Pay Config"] --> R2["Phase R2: 1-Order System Route, Stop Machine & 4-Digit Pickup Code"]
    R2 --> R3["Phase R3: Multi-Order Batching (1-3), Exact Optimizer & Timed Offers"]
    R2 --> R4["Phase R4: Admin Dispatch Board, Reassignment & Failure/Completion Flows"]
    R3 --> R4
    R3 --> R5["Phase R5: Honest Customer Batch ETAs, Masked GPS & COD Cap Enforcement"]
    R4 --> R5
```

- **Earliest Usable Slice for Controlled Single-Order Field Testing:** **Phase R1 + Phase R2** (gives real coordinates, zone-scoped online status with heartbeat TTL, 4-digit restaurant pickup verification, authoritative `rider_compensation` snapshot, and system-guided 2-stop route execution without breaking existing single-order flows).
- **Target Slice for Full Multi-Order Goal (Answers Q1 + Q2 + Q3 End-to-End):** **Phases R1 + R2 + R3 + R4** (adds `1–3` order batching, exact route sequence locking, `45s` offer escalation, and Admin manual assign/reassign).

---

### 13.2 Phase-by-Phase Breakdown

#### Phase R1 — Foundations: Coordinates, Zone Availability & Compensation Config
- **Scope:** Close coordinate nullability gaps, add active city zone + sliding `10-min` TTL + `stop_after_current_trip` to rider online status, fix customer tracking `rider_last_name` privacy leak, and populate authoritative `deliveries.rider_compensation`.
- **Schema Changes:** Seed `riders.*`, `dispatch.*`, `routing.*`, `freshness.*` defaults into `platform_settings` (no new tables yet).
- **Backend Changes:** Tighten `SubmitRestaurantApplicationRequest`, `StoreBranchRequest`, `StoreCustomerAddressRequest`, `UpdateCustomerAddressRequest`; extend `RiderService::updateAvailability()` with `zone_city_id` & TTL refresh; add `RiderCompensationCalculator`; strip `rider_last_name` & `plate_number` for non-admin in `RiderTrackingService`.
- **Frontend Changes:** Zone city selector on `RiderGoOnlinePage`; pin-confirmation prompt in `CheckoutPage` if legacy saved address lacks `lat/lng`; hide `useDeliverySimulation` outside `import.meta.env.DEV`.
- **Tests Required:** Feature tests for mandatory coordinates, legacy address fallback, zone availability validation + TTL expiry, `RiderCompensationCalculator` centavo math, and customer tracking privacy redaction.
- **Docs to Update:** `CHECKOUT_ORDERS.md`, `DELIVERY.md`, `SALO_BUSINESS_RULES.md` (§35).
- **Risks & Mitigation:** Existing test fixtures creating addresses without `lat/lng` → update test factories/helpers in `salo_test` cleanly.
- **Done Definition:** Every new restaurant & customer address has verified coordinates; riders go online in a validated city with heartbeat TTL; `deliveries.rider_compensation` is snapshotted independently of `delivery_fee`.

#### Phase R2 — Single-Order System Route, Stop State Machine & Pickup Code
- **Scope:** Introduce `delivery_batches` + `deliveries` sequence/arrival columns + `orders.pickup_code` & `ready_at`; execute 1-order trips through the strict `Stop 1 (PICKUP) → Stop 2 (DROPOFF)` state machine.
- **Schema Changes *(Requires Approval)*:** Create `delivery_batches`; alter `deliveries` (`batch_id`, `pickup_seq`, `dropoff_seq`, `pickup_arrived_at`, `pickup_verified_at`, `pickup_eta_at`, `dropoff_eta_at`, `active_order_key`); alter `orders` (`pickup_code`, `ready_at`).
- **Backend Changes:** `RoutePlannerService` (1-order exact baseline + Haversine × `1.35` ETA), `/api/rider/route/current`, `/api/rider/route/stops/{seq}/arrive`, `/api/rider/route/stops/{seq}/pickup` (rate-limited CSPRNG `pickup_code` check), backward-compatible adapter on `/api/rider/deliveries/current`.
- **Frontend Changes:** Unified stop-runner UI on `RiderActiveDeliveryPage` / `RiderMapPage` (4-digit pickup code modal, external Maps deep-link); `Pickup Code` badge + `"Rider at counter"` chip on `OwnerOrdersPage`.
- **Tests Required:** Unit tests for `pickup_code` generation & `RoutePlannerService`; feature tests for stop order enforcement (`cannot pickup before arrive`, `cannot pickup while preparing`, `wrong pickup_code → 422`, `rate limit → 429`, idempotent replay `→ 200`, `route_version` mismatch `→ 409`).
- **Docs to Update:** `RESTAURANT_ORDERS.md`, `DELIVERY.md`, `API_CONTRACT.md`, `salo_db.sql`.
- **Done Definition:** Rider executes a 1-order delivery strictly stop-by-stop with verified restaurant handoff code and SALO Connect drop-off completion.

#### Phase R3 — Multi-Order Batching (`1–3`), Exact Optimizer & Timed Batch Offers
- **Scope:** Build `BatchBuilderService` (`1–3` orders, Multi-Cart `checkout_id` affinity, vehicle caps), `RoutePlannerService` (`≤ 90` valid permutations + freshness/detour pruning), and `DispatchOfferService` (`45s` timed atomic batch offers + `ExpireBatchOfferJob` escalation + kitchen-delay unbatching).
- **Schema Changes:** None beyond Phase R2!
- **Backend Changes:** `BatchBuilderService`, `DispatchOfferService`, `ExpireBatchOfferJob`, `/api/rider/batches/offer`, `/api/rider/batches/{id}/accept|decline`, `/api/rider/route/stops/{seq}/unbatch-delayed`, mid-batch order cancellation pruning (`route_version + 1`).
- **Frontend Changes:** Incoming Batch Offer bottom sheet with `45s` countdown, earnings & COD summary, and stop preview; multi-order co-located pickup & per-order COD confirmation UI on `RiderActiveDeliveryPage` and `RiderMapPage`.
- **Tests Required:** Unit tests covering all 4 canonical route shapes (`1` order, `2` same-restaurant, `2` cross-restaurant interleaved vs sequential, `3` mixed), freshness/detour pruning, and vehicle caps; concurrent feature tests (`2` riders accepting same batch, `2` workers batching same order, mid-batch order cancellation, `10-min` kitchen delay unbatch).
- **Docs to Update:** `DELIVERY.md`, `RIDER_SIDE.md`, `NOTIFICATIONS.md`.
- **Done Definition:** System groups 1–3 compatible orders, generates optimal pickup-before-dropoff sequences, offers atomic batches with automatic timeout escalation, and guides riders stop-by-stop without improvisation.

#### Phase R4 — Admin Dispatch Board, Reassignment, Emergency Pause & Order Completion
- **Scope:** Close remaining operational loops: Admin live dispatch board, manual assign & history-preserving reassignment, stuck-pickup watchdog alerts, rider emergency pause, and `delivered → completed` (`confirm-received` + `24h` dispute-safe scheduler).
- **Schema Changes:** None beyond Phase R2 (`active_order_key` already enables multi-attempt reassignment!).
- **Backend Changes:** `AdminDispatchController` & `AdminDispatchService` (`/board`, `/assign`, `/deliveries/{orderId}/reassign`), `/api/rider/batches/{id}/emergency`, `/api/customer/orders/{id}/confirm-received`, scheduled `CompleteDeliveredOrdersCommand` & `FlagStalledDeliveriesCommand`.
- **Frontend Changes:** Admin Dispatch view (`AdminOrdersPage` / `AdminDispatchPage`) with Needs Attention queue, manual batch/rider assignment modal, and Reassign dialog; Rider emergency button/sheet; Customer **Confirm Order Received** CTA on `OrderDetailPage`.
- **Tests Required:** Reassignment preserves failed/cancelled `deliveries` row while creating new active row (`uk_deliveries_active_order`); emergency pause halts SALO Connect unreachable auto-cancel; `delivered → completed` blocked when unpaid or disputed; parent `checkouts` completes only when all sub-orders resolve.
- **Docs to Update:** `ORDER_COMPLETION.md`, `DELIVERY.md`, `API_CONTRACT.md`.
- **Done Definition:** Zero dead-end states—every declined offer, stalled rider, vehicle breakdown, failed drop-off, and delivered order has a clean, audited path to resolution.

#### Phase R5 — Customer Batch Tracking Polish & COD Cash-on-Hand Enforcement
- **Scope:** Expose honest route-aware customer ETAs, mask rider GPS during upstream customer stops, enforce `riders.max_cod_cash_on_hand` (`₱3,000`) during dispatch, and display per-rider COD cash-on-hand meters to Rider & Admin.
- **Schema Changes:** None.
- **Backend Changes:** Enhance `RiderTrackingService` (`eta_at`, `stops_ahead_count`, `rider_location_masked`), add COD cap filter in `DispatchOfferService`, add live COD cash-on-hand column to `AdminDispatchService` & `RiderFinanceService`.
- **Frontend Changes:** Customer `OrderDetailPage` batch-aware ETA & masked-corridor map state; Rider & Admin COD cash-on-hand progress bars with quick remit CTA.
- **Tests Required:** Privacy test verifying Customer B never receives Customer A's house coordinates while rider is at Stop `D_A`; dispatch test verifying rider at `₱2,700` unremitted COD is skipped for a `₱500` COD batch (`₱3,200 > ₱3,000`) and becomes eligible again immediately after Admin confirms remittance.
- **Docs to Update:** `SALO_BUSINESS_RULES.md` (§36.1, §36.5), `DELIVERY.md`, `RIDER_SIDE.md`.
- **Done Definition:** Full production-grade privacy, honest customer ETAs across multi-stop trips, and end-to-end COD risk control verified by automated tests.
