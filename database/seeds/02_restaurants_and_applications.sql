-- ============================================================================
-- 02_restaurants_and_applications.sql
-- Missing restaurant categories, 5 active & published restaurants, owners,
-- approved applications (reviewed_by = NULL, no admin account required),
-- operating hours, and reservation tables.
-- ============================================================================
SET NAMES utf8mb4;

START TRANSACTION;

-- Insert only missing restaurant categories from the demo set
INSERT INTO restaurant_categories (category_name, description, is_active)
SELECT v.category_name, v.description, 1
FROM (
    SELECT 'Japanese'      AS category_name, 'Ramen, sushi, donburi, and Japanese comfort dishes.' AS description
    UNION ALL SELECT 'Thai',          'Authentic Thai noodles, curries, soups, and desserts.'
    UNION ALL SELECT 'Café & Coffee', 'Specialty coffee, pastries, sandwiches, and all-day brunch.'
    UNION ALL SELECT 'Healthy Food',  'Fresh salad bowls, smoothie bowls, wraps, and balanced meals.'
    UNION ALL SELECT 'Seafood',       'Seafood boils, shrimp, crabs, mussels, and grilled fish platters.'
) AS v
WHERE NOT EXISTS (
    SELECT 1 FROM restaurant_categories rc WHERE rc.category_name = v.category_name
);

-- 5 Active & Published Restaurants (explicit IDs 1..5; images NULL until uploaded)
INSERT INTO restaurants (
    restaurant_id, parent_restaurant_id, brand_restaurant_id,
    restaurant_name, branch_name, registered_name,
    business_type, ownership_structure, description,
    contact_phone, business_email, address_id,
    logo_image, cover_image, delivery_radius,
    offers_delivery, offers_pickup, offers_dine_in, accepts_reservations,
    accepting_orders, accepting_reservations, inventory_deduction_mode,
    reservation_min_notice_hours, reservation_max_party_size, reservation_duration_minutes,
    reservation_max_advance_days, reservation_cancellation_cutoff_minutes,
    reservation_auto_confirm, reservation_pending_expiry_minutes,
    reservation_deposit_required, reservation_deposit_amount, reservation_service_fee,
    reservation_notes, restaurant_status, is_published,
    first_published_at, last_published_at, last_published_by
) VALUES
(
    1, NULL, 1,
    'Nori House', NULL, 'Nori House Japanese Kitchen',
    'restaurant', 'sole_proprietorship',
    'Student-friendly Japanese ramen bar, fresh sushi rolls, donburi bowls, and bento meals in Pasonanca.',
    '+639171000001', 'norihouse.zamboanga@gmail.com', 1,
    NULL, NULL, 8.00,
    1, 1, 1, 1,
    1, 1, 'manual',
    2, 8, 90, 30, 120, 0, 120,
    1, 200.00, 25.00,
    'Deposit is applied toward your dining bill; service fee covers table reservation.',
    'active', 1, '2026-12-01 09:00:00', '2026-12-01 09:00:00', 1
),
(
    2, NULL, 2,
    'Siam Street', NULL, 'Siam Street Thai Eatery',
    'restaurant', 'sole_proprietorship',
    'Bold Thai street food favorites including wok-tossed Pad Thai, aromatic curries, Tom Yum, and Mango Sticky Rice.',
    '+639171000002', 'siamstreet.zamboanga@gmail.com', 2,
    NULL, NULL, 7.50,
    1, 1, 1, 1,
    1, 1, 'manual',
    2, 8, 90, 14, 120, 1, 120,
    0, 0.00, 0.00,
    'Walk-ins welcome; reservations held for 15 minutes.',
    'active', 1, '2026-12-01 09:00:00', '2026-12-01 09:00:00', 2
),
(
    3, NULL, 3,
    'Daily Grind Café', NULL, 'Daily Grind Café & Roastery',
    'cafe', 'sole_proprietorship',
    '24/7 specialty coffee, flaky pastries, toasted sandwiches, and hearty brunch plates for students and night owls.',
    '+639171000003', 'dailygrind.zamboanga@gmail.com', 3,
    NULL, NULL, 6.00,
    1, 1, 1, 0,
    1, 0, 'manual',
    2, 6, 90, 14, 120, 0, 120,
    0, 0.00, 0.00,
    NULL,
    'active', 1, '2026-12-01 09:00:00', '2026-12-01 09:00:00', 3
),
(
    4, NULL, 4,
    'Green Habit', NULL, 'Green Habit Healthy Kitchen',
    'cloud_kitchen', 'sole_proprietorship',
    'Crisp salad bowls, chilled smoothie bowls, wraps, and macro-balanced meals prepared fresh for delivery and pickup.',
    '+639171000004', 'greenhabit.zamboanga@gmail.com', 4,
    NULL, NULL, 7.00,
    1, 1, 0, 0,
    1, 0, 'manual',
    2, 4, 60, 14, 120, 0, 120,
    0, 0.00, 0.00,
    NULL,
    'active', 1, '2026-12-01 09:00:00', '2026-12-01 09:00:00', 4
),
(
    5, NULL, 5,
    'The Coastal Pot', NULL, 'The Coastal Pot Seafood Grill',
    'restaurant', 'partnership',
    'Zamboanga seafood boils, buttered shrimp, crabs, mussels, and grilled fish platters made for sharing.',
    '+639171000005', 'coastalpot.zamboanga@gmail.com', 5,
    NULL, NULL, 10.00,
    1, 0, 1, 1,
    1, 1, 'manual',
    3, 10, 120, 30, 180, 0, 120,
    1, 300.00, 30.00,
    'Group seafood boil tables require a ₱300 deposit applied to your final bill.',
    'active', 1, '2026-12-01 09:00:00', '2026-12-01 09:00:00', 5
);

-- Restaurant Owners
INSERT INTO restaurant_owners (restaurant_id, user_id) VALUES
(1, 1),
(2, 2),
(3, 3),
(4, 4),
(5, 5);

-- Category mapping
INSERT INTO restaurant_category_map (restaurant_id, category_id)
SELECT 1, category_id FROM restaurant_categories WHERE category_name = 'Japanese' LIMIT 1;
INSERT INTO restaurant_category_map (restaurant_id, category_id)
SELECT 2, category_id FROM restaurant_categories WHERE category_name = 'Thai' LIMIT 1;
INSERT INTO restaurant_category_map (restaurant_id, category_id)
SELECT 3, category_id FROM restaurant_categories WHERE category_name = 'Café & Coffee' LIMIT 1;
INSERT INTO restaurant_category_map (restaurant_id, category_id)
SELECT 4, category_id FROM restaurant_categories WHERE category_name = 'Healthy Food' LIMIT 1;
INSERT INTO restaurant_category_map (restaurant_id, category_id)
SELECT 5, category_id FROM restaurant_categories WHERE category_name = 'Seafood' LIMIT 1;

-- Approved Restaurant Applications (explicit IDs 1..5; reviewed_by NULL so no admin row is invented)
INSERT INTO restaurant_applications (
    restaurant_application_id, reference_number, applicant_user_id, restaurant_id,
    application_status, applicant_position,
    legal_first_name, legal_middle_name, legal_last_name, legal_suffix,
    date_of_birth, contact_phone, contact_email, contact_email_verified_at,
    declarations_accepted_at, terms_version, submitted_at,
    reviewer_note, reviewed_by, reviewed_at, decided_at
) VALUES
(1, 'SALO-APP-20261201-0001', 1, 1, 'approved', 'business_owner', 'Mikylla', NULL, 'Delos Reyes', NULL, '1996-04-12', '+639171000001', 'mikylla.delosreyes@gmail.com', '2026-12-01 08:00:00', '2026-12-01 08:05:00', '2026.1', '2026-12-01 08:10:00', 'Demo seed approved.', NULL, '2026-12-01 08:30:00', '2026-12-01 08:30:00'),
(2, 'SALO-APP-20261201-0002', 2, 2, 'approved', 'business_owner', 'France',  NULL, 'Pedro',       NULL, '1995-08-23', '+639171000002', 'france.pedro@gmail.com',       '2026-12-01 08:00:00', '2026-12-01 08:05:00', '2026.1', '2026-12-01 08:10:00', 'Demo seed approved.', NULL, '2026-12-01 08:30:00', '2026-12-01 08:30:00'),
(3, 'SALO-APP-20261201-0003', 3, 3, 'approved', 'business_owner', 'Vaughn',  NULL, 'Evangelista', NULL, '1994-11-05', '+639171000003', 'vaughn.evangelista@gmail.com', '2026-12-01 08:00:00', '2026-12-01 08:05:00', '2026.1', '2026-12-01 08:10:00', 'Demo seed approved.', NULL, '2026-12-01 08:30:00', '2026-12-01 08:30:00'),
(4, 'SALO-APP-20261201-0004', 4, 4, 'approved', 'business_owner', 'Riza',    NULL, 'May',         NULL, '1997-02-19', '+639171000004', 'riza.may@gmail.com',           '2026-12-01 08:00:00', '2026-12-01 08:05:00', '2026.1', '2026-12-01 08:10:00', 'Demo seed approved.', NULL, '2026-12-01 08:30:00', '2026-12-01 08:30:00'),
(5, 'SALO-APP-20261201-0005', 5, 5, 'approved', 'co_owner',       'Mike',    NULL, 'Gabriel',     NULL, '1993-07-14', '+639171000005', 'mike.gabriel@gmail.com',       '2026-12-01 08:00:00', '2026-12-01 08:05:00', '2026.1', '2026-12-01 08:10:00', 'Demo seed approved.', NULL, '2026-12-01 08:30:00', '2026-12-01 08:30:00');

-- Operating Hours (0=Sunday .. 6=Saturday)
-- 1. Nori House: Daily 11:00 - 22:00
INSERT INTO operating_hours (restaurant_id, day_of_week, opening_time, closing_time, closes_next_day, is_closed) VALUES
(1, 0, '11:00:00', '22:00:00', 0, 0),
(1, 1, '11:00:00', '22:00:00', 0, 0),
(1, 2, '11:00:00', '22:00:00', 0, 0),
(1, 3, '11:00:00', '22:00:00', 0, 0),
(1, 4, '11:00:00', '22:00:00', 0, 0),
(1, 5, '11:00:00', '22:00:00', 0, 0),
(1, 6, '11:00:00', '22:00:00', 0, 0),
-- 2. Siam Street: Closed Sunday; Mon-Sat 10:30 - 21:30
(2, 0, '10:30:00', '21:30:00', 0, 1),
(2, 1, '10:30:00', '21:30:00', 0, 0),
(2, 2, '10:30:00', '21:30:00', 0, 0),
(2, 3, '10:30:00', '21:30:00', 0, 0),
(2, 4, '10:30:00', '21:30:00', 0, 0),
(2, 5, '10:30:00', '21:30:00', 0, 0),
(2, 6, '10:30:00', '21:30:00', 0, 0),
-- 3. Daily Grind Café: Open 24/7
(3, 0, '00:00:00', '23:59:59', 0, 0),
(3, 1, '00:00:00', '23:59:59', 0, 0),
(3, 2, '00:00:00', '23:59:59', 0, 0),
(3, 3, '00:00:00', '23:59:59', 0, 0),
(3, 4, '00:00:00', '23:59:59', 0, 0),
(3, 5, '00:00:00', '23:59:59', 0, 0),
(3, 6, '00:00:00', '23:59:59', 0, 0),
-- 4. Green Habit: Mon-Sat 08:00 - 20:00, Sun 09:00 - 18:00
(4, 0, '09:00:00', '18:00:00', 0, 0),
(4, 1, '08:00:00', '20:00:00', 0, 0),
(4, 2, '08:00:00', '20:00:00', 0, 0),
(4, 3, '08:00:00', '20:00:00', 0, 0),
(4, 4, '08:00:00', '20:00:00', 0, 0),
(4, 5, '08:00:00', '20:00:00', 0, 0),
(4, 6, '08:00:00', '20:00:00', 0, 0),
-- 5. The Coastal Pot: Closed Monday; Tue-Sun 11:00 - 23:00
(5, 0, '11:00:00', '23:00:00', 0, 0),
(5, 1, '11:00:00', '23:00:00', 0, 1),
(5, 2, '11:00:00', '23:00:00', 0, 0),
(5, 3, '11:00:00', '23:00:00', 0, 0),
(5, 4, '11:00:00', '23:00:00', 0, 0),
(5, 5, '11:00:00', '23:00:00', 0, 0),
(5, 6, '11:00:00', '23:00:00', 0, 0);

-- Restaurant Tables (for the 3 reservation-enabled restaurants: 1, 2, 5)
INSERT INTO restaurant_tables (
    restaurant_id, table_name, dining_area, description, seating_capacity, min_party_size, is_active
) VALUES
-- Nori House (1)
(1, 'Counter A', 'Ramen Bar',    'Bar seating facing the open kitchen', 2, 1, 1),
(1, 'Table 1',   'Main Hall',    'Cozy wooden booth',                   4, 2, 1),
(1, 'Tatami 1',  'Tatami Room',  'Low table for group dining',          6, 3, 1),
-- Siam Street (2)
(2, 'Table S1',  'Indoor',       'Window table for two',                2, 1, 1),
(2, 'Table S2',  'Indoor',       'Center family table',                 4, 2, 1),
(2, 'Patio 1',   'Al Fresco',    'Breezy outdoor street table',         6, 3, 1),
-- The Coastal Pot (5)
(5, 'Dock 1',    'Main Dining',  'Standard boil table',                 4, 2, 1),
(5, 'Dock 2',    'Main Dining',  'Large boodle/boil table',             6, 3, 1),
(5, 'Harbor 1',  'VIP Area',     'Long seafood feast table',            8, 4, 1);

COMMIT;
