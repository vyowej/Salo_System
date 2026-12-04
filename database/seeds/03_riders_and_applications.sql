-- ============================================================================
-- 03_riders_and_applications.sql
-- 2 active riders (different vehicle types and preferred shift windows) and
-- their approved rider applications (reviewed_by = NULL).
-- ============================================================================
SET NAMES utf8mb4;

START TRANSACTION;

-- 2 Active Riders (explicit IDs 1..2; base_city_id = 1 Zamboanga City)
INSERT INTO riders (
    rider_id, user_id,
    vehicle_type, vehicle_brand, vehicle_model, vehicle_color, vehicle_year,
    plate_number, mv_file_number, vehicle_ownership,
    vehicle_owner_name, vehicle_owner_relationship,
    bicycle_type, motor_wattage,
    emergency_contact_name, emergency_contact_relationship, emergency_contact_phone,
    base_city_id, preferred_hubs, profile_photo,
    preferred_shifts, available_days, schedule_effective_date,
    rider_status, approved_at
) VALUES
(
    1, 6,
    'motorcycle', 'Honda', 'Click 125i', 'Matte Black', 2023,
    'ZMB1234', '1301-0000123456', 'personally_owned',
    NULL, NULL,
    NULL, NULL,
    'Elena Gallela', 'parent', '+639179000006',
    1, 'Pasonanca, Malagutay, WMSU', NULL,
    'breakfast,lunch', 'mon,tue,wed,thu,fri,sat', '2026-12-01',
    'active', '2026-12-01 08:30:00'
),
(
    2, 7,
    'e_bike', 'Nwow', 'ERV-2', 'Blue', NULL,
    NULL, NULL, 'personally_owned',
    NULL, NULL,
    NULL, '800W',
    'Marco Ivler', 'sibling', '+639179000007',
    1, 'Pasonanca, Tumaga, City Proper', NULL,
    'afternoon,dinner', 'tue,wed,thu,fri,sat,sun', '2026-12-01',
    'active', '2026-12-01 08:30:00'
);

-- Approved Rider Applications (explicit IDs 1..2; reviewed_by NULL)
INSERT INTO rider_applications (
    rider_application_id, reference_number, applicant_user_id, rider_id,
    application_status,
    legal_first_name, legal_middle_name, legal_last_name, legal_suffix,
    date_of_birth, gender, contact_phone, contact_email, contact_email_verified_at,
    company_name, residence_address_id,
    gov_id_type, gov_id_number_encrypted, gov_id_is_permanent, gov_id_expires_on,
    declarations_accepted_at, terms_version, submitted_at,
    reviewer_note, reviewed_by, reviewed_at, decided_at
) VALUES
(
    1, 'SALO-RIDER-20261201-0001', 6, 1,
    'approved',
    'Isaac', NULL, 'Gallela', NULL,
    '1998-05-10', 'male', '+639171000006', 'isaac.gallela@gmail.com', '2026-12-01 08:00:00',
    NULL, 6,
    'drivers_license', 'DEMO-ENCRYPTED-DL-0001', 0, '2029-05-10',
    '2026-12-01 08:05:00', '2026.1', '2026-12-01 08:10:00',
    'Demo seed approved.', NULL, '2026-12-01 08:30:00', '2026-12-01 08:30:00'
),
(
    2, 'SALO-RIDER-20261201-0002', 7, 2,
    'approved',
    'John', NULL, 'Ivler', NULL,
    '1999-09-28', 'male', '+639171000007', 'john.ivler@gmail.com', '2026-12-01 08:00:00',
    NULL, 7,
    'philid', 'DEMO-ENCRYPTED-PHILID-0002', 1, NULL,
    '2026-12-01 08:05:00', '2026.1', '2026-12-01 08:10:00',
    'Demo seed approved.', NULL, '2026-12-01 08:30:00', '2026-12-01 08:30:00'
);

COMMIT;
