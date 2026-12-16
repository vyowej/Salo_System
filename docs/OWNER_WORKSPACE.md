# SALO Owner Workspace (Profile, Hours, Toggles, & Menu Management)

## 1. Access & Authorization Rules

- Restaurant workspace endpoints live under `/api/restaurant/*`:
  - **Owner-only (`role:owner` + `WorkspaceAccessResolver::requireActiveOwnedRestaurant`):** `/setup-status`, `/profile*`, `/accepting-status`, `/settings`, `/change-requests*`, `/operating-hours`, `/staff*`, `POST /branches`, and `/location` + `/coverage` (`RestaurantLocationService` enforces owner-only).
  - **Owner & authorized staff (`role:owner,staff` + position-scoped `WorkspaceAccessResolver` guards):**
    - `GET /branches` (owner + all active staff, scoped to assigned branches).
    - `GET /menu/categories`, `GET /menu/items`: `requireActiveAuthorizedRestaurantForMenuView` (owner, `Manager`, `Menu Manager`, `Inventory Manager`).
    - Mutating `/menu/categories*` and `/menu/items*`: `requireActiveAuthorizedRestaurantForMenuManage` (owner, `Manager`, `Menu Manager`).
    - `/menu/publish-status`, `/menu/preview`, `/menu/publish`, `/menu/unpublish`, `/menu/discard-changes`: `requireActiveAuthorizedRestaurantForMenuPublish` (owner, `Manager`).
    - `/orders*` & `/reviews*`: `requireActiveAuthorizedRestaurantForOrders` (owner, `Manager`, `Order Handler`, `Order Staff`).
    - `/inventory/config`: `requireActiveAuthorizedRestaurantForInventory` (owner, `Manager`, `Inventory Manager`).
- **Single Source of Truth (`CLEAN-1(d)`):** `backend/config/salo.php` (`salo.staff.position_permissions`) defines the canonical position-to-permission map, from which `orders.handler_positions`, `inventory.manager_positions`, and `menu.publisher_positions` are derived. `User::resolveRoleContext()` returns `permissions` on `/api/auth/me`, and `RestaurantAccessContext.jsx` consumes them directly.
- **Active-Restaurant Guard:** Requires `restaurants.restaurant_status === 'active'` and active `restaurant_staff.staff_status === 'active'` on the requested branch (`403 Forbidden` otherwise). `OwnerLayout.jsx` renders an application-status gate whenever `selectedRestaurant.status !== 'active'`.
- **Staff account settings:** Active restaurant staff can open `/owner/settings` for their own profile, password, appearance, and account lifecycle settings. The page uses authenticated `/api/account/*` endpoints for staff and does not request or expose owner-only restaurant settings.

---

## 2. Endpoints

### Business Profile, Branding & Accepting Toggles
- `GET /api/restaurant/profile?restaurant_id=...`
- `PATCH /api/restaurant/profile` — updates `description`, `contact_phone`, `business_email`, `offers_delivery`, `offers_pickup` (requires at least one of `offers_delivery` or `offers_pickup` enabled). `restaurant_name`, `registered_name`, and `address_id` are non-editable.
- `POST /api/restaurant/profile/media` — `multipart/form-data` for `logo_image`, `cover_image`, `remove_logo`, `remove_cover`. Uses `FileStorageService` (`public` disk, relative paths in DB, 5 MB max, `jpg`/`jpeg`/`png`/`webp`, real image check, safe unreferenced deletion).
- `PATCH /api/restaurant/accepting-status` — updates `accepting_orders` and `accepting_reservations` separately.

### Operating Hours
- `GET /api/restaurant/operating-hours?restaurant_id=...`
- `PUT /api/restaurant/operating-hours` — replaces weekly `operating_hours` rows in a transaction. Supports multiple periods per day and overnight hours (`closes_next_day = true`). Rejects `opening_time === closing_time`, non-overnight `closing_time <= opening_time`, same-day overlaps, and overnight spillover overlaps into the next day.

### Menu Management
- `GET /api/restaurant/menu/categories`, `POST /api/restaurant/menu/categories`, `PATCH /api/restaurant/menu/categories/{id}`, `PUT /api/restaurant/menu/categories/reorder`, `DELETE /api/restaurant/menu/categories/{id}`
  - Deleting a category that still has `menu_items` returns **`409 Conflict`**; archive via `is_active = false` instead.
- `GET /api/restaurant/menu/items`, `POST /api/restaurant/menu/items`, `POST|PATCH /api/restaurant/menu/items/{id}`, `PATCH /api/restaurant/menu/items/{id}/availability`, `DELETE /api/restaurant/menu/items/{id}`
  - Validates `item_name`, `base_price > 0` (max 2 decimal places), `menu_category_id` belonging to the same restaurant, and optional `photo` (5 MB, `FileStorageService`).
  - Owner-created items on an active restaurant are set to `approval_status = 'approved'` immediately.
  - Deleting an item referenced by `order_items` is refused with **`409 Conflict`** (set `availability_status = 'hidden'` instead).

### Inventory — Menu Item Stock
- `GET|PATCH /api/restaurant/inventory/config` reads and updates the restaurant's stock-deduction mode.
- `manual` does not automatically deduct stock; `on_completion` deducts on completion; `on_checkout` deducts tracked stock when a standard or reservation pre-order is placed. Checkout deduction is restored when the order is cancelled or rejected.
- `PATCH /api/restaurant/inventory/items/{menu_item_id}` updates a menu item's availability, tracked stock quantity, or low-stock threshold. The item must belong to the authorized restaurant.
- The owner Inventory page lists backend menu items and uses this endpoint for stock updates. Raw ingredient/supply CRUD, supplier and expiry tracking, and stock-movement history do not have backend persistence or APIs; the page does not present those unsupported controls.

#### Inventory deduction-mode database change
- Migration: `backend/database/migrations/2026_12_16_000002_add_on_checkout_inventory_deduction_mode.php`.
- Table/column: adds the `on_checkout` enum value to `restaurants.inventory_deduction_mode`; the existing `manual` default is preserved.
- Data impact: the migration does not update existing restaurant settings. Owners can opt into checkout-time deduction through Inventory or Settings.
- Rollback: existing `on_checkout` settings are mapped to `manual` before the enum value is removed; other restaurant settings and stock quantities are preserved.
- Verification: applied to the approved app-configured database and confirmed as `Ran`; no existing settings or stock records were changed. Inventory configuration and ordering feature tests pass. Do not run the migration against another database without reviewing and approving the target.

---

## 3. Availability States & Public Visibility

- Supported `menu_items.availability_status` values: `available`, `sold_out`, `temporarily_unavailable`, `hidden`.
- On `GET /api/restaurants/{id}/menu`: `hidden` items and items under `is_active = 0` categories are **excluded**; `available`, `sold_out`, and `temporarily_unavailable` items are returned with their status.

---

## 4. Open Policy Questions

- Whether editing `restaurant_name`, `registered_name`, or `address_id` requires admin re-approval (kept non-editable).
- Whether `accepts_reservations`, `offers_dine_in`, and `reservation_*` fields require a separate reservation policy before owner editing.
- Whether owner-created menu items on an already active restaurant should require admin approval (currently auto-approved).
- Category limits, max items per restaurant, max photos per item (1 per item in schema), and `restaurant_closures` management.
- Unbacked UI fields (`discountedPrice`, `preparationInfo`, `dietaryInfo`) have no columns in `menu_items` and are disabled as "Coming soon".

## 5. Table Combination and Reservation Assignment Schema

The local `salo_db` schema uses `backend/database/migrations/2026_11_30_000012_add_table_combinations_and_reservation_tables.php` for multi-table reservations. The migration was applied to `salo_db` on 2026-12-07 using an explicit migration path; other pending migrations were not run.

- Creates `table_combinations` (restaurant FK), `table_combination_items` (combination and restaurant-table FKs, unique combination/table pair), and `reservation_tables` (reservation and restaurant-table FKs, unique reservation/table pair).
- Adds nullable `reservations.table_combination_id`, referencing `table_combinations.combination_id` with `ON DELETE SET NULL`.
- Data impact: the three new tables were empty after migration; `reservations` had no existing rows. The migration does not backfill or delete reservation records.
- Rollback: the migration's `down()` drops the new tables and `reservations.table_combination_id`. Any combinations or table assignments created after deployment would be lost if rolled back; take a fresh backup before any rollback.
- Pre-migration backup: `C:\xampp\salo-audit-backups\salo_db_before_table_combinations_2026-12-07_190226.sql`.
- Verification: the migration is `Ran` in `salo_db`; all three new tables and the reservation FK are present. Owner reservation list/calendar, table list, and table-combination endpoints returned HTTP 200. No migration was run against `salo_test`.

## 6. Reservation Duration Settings and Availability Schema

The owner reservation settings endpoint referenced `restaurants.reservation_duration_tiers`, which was absent in `salo_db` and caused `PATCH /api/restaurant/settings` to return HTTP 500. With explicit approval, only `backend/database/migrations/2026_11_30_000011_add_duration_tiers_and_turnover_to_reservations.php` was applied to `salo_db` on 2026-12-07. No other pending migration was run.

- Adds nullable JSON `restaurants.reservation_duration_tiers`, `restaurants.reservation_turnover_buffer_minutes` (unsigned small integer, default 15), nullable `reservations.duration_minutes`, and `reservations.turnover_buffer_minutes` (unsigned small integer, default 0). No relationships are added.
- Data impact: the migration does not backfill or delete rows. There were no reservation rows, and Daily Grind's duration tiers remain `NULL`; its turnover buffer is 15. The existing reservation flags and other captured settings were restored after the UI test.
- Backup: `C:\xampp\salo-audit-backups\salo_db_before_reservation_duration_2026-12-07_191855.sql` (305,340 bytes; SHA-256 `64311090E1EF14B122B403E3EB2390059643CCB71B8B5A7F3ED8C58D114990E8`).
- Rollback: `down()` drops all four columns. Any duration-tier configuration or per-reservation duration/turnover values written after deployment would be lost.
- Verification: migration status is `Ran` in `salo_db`; all four columns exist. The settings UI save returned HTTP 200.

### Unified Reservation Checkout Migration

With separate approval, only `backend/database/migrations/2026_11_30_000010_add_unified_checkout_to_reservations.php` was applied to `salo_db` on 2026-12-07.

- Adds nullable `reservations.checkout_id` with an indexed FK to `checkouts.checkout_id` (`ON DELETE SET NULL`), decimal `booking_fee_amount`, `preorder_amount`, and `checkout_total_amount` columns (default 0), nullable indexed `hold_expires_at`, and nullable JSON `pricing_snapshot`.
- Extends `payment_allocations.allocation_type` with `reservation_booking_fee` and `reservation_booking_fee_refund`.
- Data impact: the migration does not backfill or delete rows. At application time there were 0 reservation rows and 27 `payment_allocations` rows, all `order_payment`; no existing allocation values were changed.
- Backup: `C:\xampp\salo-audit-backups\salo_db_before_unified_reservations_2026-12-07_192704.sql` (313,719 bytes; SHA-256 `237DF1DB72BDC42C4203ECBA9A66C8E3C87CE9859B165D0F3ECD6E7884A2407E`).
- Rollback drops the added reservation columns/index/FK and reverts the allocation enum. Any booking/pricing data or new allocation types written after deployment would be lost or incompatible with the reverted enum.
- Verification: migration status is `Ran` in `salo_db`; all added columns exist. A customer reservation was created and persisted with a table-combination assignment. The owner UI displayed it and its combination; using Change Table to save the same combination returned HTTP 200.

### Known Table-Combination Availability Mismatch

- For a 3-person booking that fits the active 4-seat combination but not either individual 2-seat table, the month/day availability APIs returned HTTP 200 and 45 available slots, but each slot reported `available_table_count: 0`. The customer UI consequently displayed “Open for booking 0 tables.”
- `GET /api/restaurants/3/reservation-availability/tables` returned HTTP 200 with `bookable: false`, `reason_code: NO_FIT`, and no tables. Despite that mismatch, `POST /api/customer/reservations` returned HTTP 201 and assigned the configured combination (table IDs 10 and 11).
- The availability summary counts combinations when calculating `available`, while its `available_table_count` counts only individual tables; the slot-table overview filters individual tables without considering combinations. This needs a focused fix so customer availability accurately represents combination bookings.

## 7. Pickup Handoff Confirmation Schema

The restaurant orders list started returning HTTP 500 because `RestaurantOrderService` selected pickup-handoff confirmation columns that were not yet present in `salo_db`. With user approval, only `backend/database/migrations/2026_12_16_000001_add_pickup_handoff_confirmations.php` was applied to `salo_db`.

- Adds nullable `deliveries.rider_pickup_confirmed_at` and `deliveries.restaurant_handoff_confirmed_at` timestamp columns. No relationships are added.
- Data impact: existing delivery rows are not backfilled, updated, or deleted; both new fields are nullable.
- Rollback: `down()` drops both columns. Any handoff timestamps recorded after deployment would be lost if rolled back.
- Verification: migration status is `Ran` in `salo_db`, and both columns are present. `salo_test` remains unchanged with this migration pending; automated feature tests were not run against it.
