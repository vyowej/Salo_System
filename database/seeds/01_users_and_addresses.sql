-- ============================================================================
-- 01_users_and_addresses.sql
-- Demo users (5 owners, 2 riders, 5 customers), phone numbers, and
-- Zamboanga City addresses.
--
-- Demo-only password for all 12 accounts: 12345678
-- Bcrypt hash generated via Laravel Hash::make('12345678').
-- ============================================================================
SET NAMES utf8mb4;

START TRANSACTION;

-- Safety guard: stop if leftover user/transactional rows exist or Zamboanga City PSGC data is missing.
DELIMITER $$
BEGIN NOT ATOMIC
    IF (SELECT COUNT(*) FROM users) > 0
        OR (SELECT COUNT(*) FROM addresses) > 0
        OR (SELECT COUNT(*) FROM restaurants) > 0
        OR (SELECT COUNT(*) FROM riders) > 0
        OR (SELECT COUNT(*) FROM restaurant_applications) > 0
        OR (SELECT COUNT(*) FROM rider_applications) > 0
        OR (SELECT COUNT(*) FROM menu_categories) > 0
        OR (SELECT COUNT(*) FROM menu_items) > 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'ABORTED: Leftover rows detected in target database. Clear user/transactional tables before running demo seeds.';
    END IF;

    IF (SELECT COUNT(*) FROM cities WHERE city_id = 1 AND city_name = 'Zamboanga City') = 0
        OR (SELECT COUNT(*) FROM barangays WHERE barangay_id IN (1, 3) AND city_id = 1) < 2 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'ABORTED: Required Zamboanga City PSGC rows (city_id=1, barangay_id 1 & 3) are missing.';
    END IF;
END$$
DELIMITER ;

-- 12 Demo Users (explicit IDs 1..12; middle_initial NULL; pre-verified & active)
INSERT INTO users (
    user_id, username, first_name, middle_initial, last_name,
    email, password_hash, phone_number, date_of_birth,
    user_role, account_status, email_verified_at
) VALUES
-- Restaurant Owners (1..5)
(1,  'mikmik',  'Mikylla',  NULL, 'Delos Reyes', 'mikylla.delosreyes@gmail.com', '$2y$12$Sjo/F58te3gcUz6aAvWldOxZJ6WlyMBVjXgRgqkO/IFvQu7sFi69m', '+639171000001', '1996-04-12', 'customer', 'active', '2026-12-01 08:00:00'),
(2,  'france',  'France',   NULL, 'Pedro',       'france.pedro@gmail.com',       '$2y$12$Sjo/F58te3gcUz6aAvWldOxZJ6WlyMBVjXgRgqkO/IFvQu7sFi69m', '+639171000002', '1995-08-23', 'customer', 'active', '2026-12-01 08:00:00'),
(3,  'vonny',   'Vaughn',   NULL, 'Evangelista', 'vaughn.evangelista@gmail.com', '$2y$12$Sjo/F58te3gcUz6aAvWldOxZJ6WlyMBVjXgRgqkO/IFvQu7sFi69m', '+639171000003', '1994-11-05', 'customer', 'active', '2026-12-01 08:00:00'),
(4,  'may',     'Riza',     NULL, 'May',         'riza.may@gmail.com',           '$2y$12$Sjo/F58te3gcUz6aAvWldOxZJ6WlyMBVjXgRgqkO/IFvQu7sFi69m', '+639171000004', '1997-02-19', 'customer', 'active', '2026-12-01 08:00:00'),
(5,  'mike',    'Mike',     NULL, 'Gabriel',     'mike.gabriel@gmail.com',       '$2y$12$Sjo/F58te3gcUz6aAvWldOxZJ6WlyMBVjXgRgqkO/IFvQu7sFi69m', '+639171000005', '1993-07-14', 'customer', 'active', '2026-12-01 08:00:00'),
-- Riders (6..7)
(6,  'isaac',   'Isaac',    NULL, 'Gallela',     'isaac.gallela@gmail.com',      '$2y$12$Sjo/F58te3gcUz6aAvWldOxZJ6WlyMBVjXgRgqkO/IFvQu7sFi69m', '+639171000006', '1998-05-10', 'customer', 'active', '2026-12-01 08:00:00'),
(7,  'ivler',   'John',     NULL, 'Ivler',       'john.ivler@gmail.com',         '$2y$12$Sjo/F58te3gcUz6aAvWldOxZJ6WlyMBVjXgRgqkO/IFvQu7sFi69m', '+639171000007', '1999-09-28', 'customer', 'active', '2026-12-01 08:00:00'),
-- Customers (8..12)
(8,  'cass',    'Cassidy',  NULL, 'Himodo',      'cassidy.himodo@gmail.com',     '$2y$12$Sjo/F58te3gcUz6aAvWldOxZJ6WlyMBVjXgRgqkO/IFvQu7sFi69m', '+639171000008', '2002-03-15', 'customer', 'active', '2026-12-01 08:00:00'),
(9,  'ivan',    'Ivan',     NULL, 'James',       'ivan.james@gmail.com',         '$2y$12$Sjo/F58te3gcUz6aAvWldOxZJ6WlyMBVjXgRgqkO/IFvQu7sFi69m', '+639171000009', '2001-12-01', 'customer', 'active', '2026-12-01 08:00:00'),
(10, 'jojojo',  'Joel',     NULL, 'Himodo',      'joel.himodo@gmail.com',        '$2y$12$Sjo/F58te3gcUz6aAvWldOxZJ6WlyMBVjXgRgqkO/IFvQu7sFi69m', '+639171000010', '2000-06-22', 'customer', 'active', '2026-12-01 08:00:00'),
(11, 'ivy',     'Ivy',      NULL, 'Pinero',      'ivy.pinero@gmail.com',         '$2y$12$Sjo/F58te3gcUz6aAvWldOxZJ6WlyMBVjXgRgqkO/IFvQu7sFi69m', '+639171000011', '2002-10-08', 'customer', 'active', '2026-12-01 08:00:00'),
(12, 'jeijie',  'Jierah',   NULL, 'Ajos',        'jierah.ajos@gmail.com',        '$2y$12$Sjo/F58te3gcUz6aAvWldOxZJ6WlyMBVjXgRgqkO/IFvQu7sFi69m', '+639171000012', '2001-07-17', 'customer', 'active', '2026-12-01 08:00:00');

-- Contact numbers for all 12 users
INSERT INTO user_contact_numbers (contact_id, user_id, label, phone_number, is_default) VALUES
(1,  1,  'Personal', '+639171000001', 1),
(2,  2,  'Personal', '+639171000002', 1),
(3,  3,  'Personal', '+639171000003', 1),
(4,  4,  'Personal', '+639171000004', 1),
(5,  5,  'Personal', '+639171000005', 1),
(6,  6,  'Personal', '+639171000006', 1),
(7,  7,  'Personal', '+639171000007', 1),
(8,  8,  'Personal', '+639171000008', 1),
(9,  9,  'Personal', '+639171000009', 1),
(10, 10, 'Personal', '+639171000010', 1),
(11, 11, 'Personal', '+639171000011', 1),
(12, 12, 'Personal', '+639171000012', 1);

-- 13 Zamboanga City Addresses (postal_code = 7000; barangay_id 1=Malagutay, 3=Pasonanca)
INSERT INTO addresses (
    address_id, barangay_id, street, house_number, building_name, landmark, postal_code, latitude, longitude
) VALUES
-- Restaurants (1..5)
(1,  3, 'Governor Ramos Avenue', '101', 'Nori Corner Bldg',   'Near Pasonanca Park Gate',           '7000', 6.93510000, 122.07120000),
(2,  1, 'Mayor Jaldon Street',   '24',  'Siam Arcade',        'Across Malagutay Barangay Hall',     '7000', 6.92480000, 122.04950000),
(3,  3, 'Lantawan Road',         '15',  'Grind Hub',          'Beside Pasonanca Elem. School',      '7000', 6.93840000, 122.07410000),
(4,  1, 'San Jose Gusu Road',    '88',  'Greenway Strip',     'Near Western Mindanao State Univ.',  '7000', 6.91890000, 122.05830000),
(5,  3, 'Abong-Abong Drive',     '42',  'Coastal Pavilion',   'Along Pasonanca Creek Bridge',       '7000', 6.94120000, 122.07680000),
-- Riders (6..7)
(6,  1, 'Malagutay Main Road',   '19B', NULL,                 'Near Malagutay Chapel',              '7000', 6.92350000, 122.04790000),
(7,  3, 'Pasonanca Upper Drive', '77',  NULL,                 'Near Boy Scout Camp',                '7000', 6.94300000, 122.07520000),
-- Customers (8..13; Cassidy has 8 & 9)
(8,  3, 'La Paz Street',         '12',  NULL,                 'Green gate beside sari-sari store',  '7000', 6.93270000, 122.06940000),
(9,  1, 'Baliwasan Chico Road',  '305', 'WMSU Tech Annex',    'Main guardhouse',                    '7000', 6.91650000, 122.06010000),
(10, 1, 'San Roque Drive',       '54',  NULL,                 'Across bakery',                      '7000', 6.92110000, 122.05280000),
(11, 3, 'Tumaga-Pasonanca Rd',   '8',   NULL,                 'Near water refilling station',       '7000', 6.93690000, 122.07260000),
(12, 1, 'Calarian-Malagutay Rd', '63',  NULL,                 'Blue townhouse unit 2',              '7000', 6.92640000, 122.04620000),
(13, 3, 'Muruk Drive',           '29',  NULL,                 'Near Pasonanca Rotonda',             '7000', 6.93950000, 122.07350000);

-- Customer saved addresses (Cassidy has 2 addresses, 1 default per customer)
INSERT INTO user_addresses (user_address_id, user_id, address_id, address_label, is_default) VALUES
(1, 8,  8,  'Home',   1),
(2, 8,  9,  'School', 0),
(3, 9,  10, 'Home',   1),
(4, 10, 11, 'Home',   1),
(5, 11, 12, 'Home',   1),
(6, 12, 13, 'Home',   1);

COMMIT;
