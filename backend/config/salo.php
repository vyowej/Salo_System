<?php

$allRestaurantPermissions = [
    'business.profile.view',
    'business.profile.edit',
    'business.photos.manage',
    'business.location.manage',
    'business.hours.manage',
    'menu.view',
    'menu.categories.manage',
    'menu.items.create',
    'menu.items.edit',
    'menu.items.delete',
    'menu.photos.manage',
    'menu.availability.manage',
    'menu.pricing.manage',
    'menu.addons.manage',
    'menu.publish',
    'orders.view',
    'orders.accept',
    'orders.reject',
    'orders.preparation.update',
    'orders.pickup.manage',
    'orders.customer.view',
    'reservations.view',
    'reservations.approve',
    'reservations.reject',
    'reservations.assignTables',
    'reservations.updateStatus',
    'reservations.manageArrival',
    'tables.view',
    'tables.add',
    'tables.edit',
    'tables.manageAvailability',
    'inventory.view',
    'inventory.addStock',
    'inventory.deductStock',
    'inventory.adjustStock',
    'inventory.viewHistory',
    'promotions.view',
    'promotions.create',
    'promotions.edit',
    'promotions.status.manage',
    'reports.sales.view',
    'reports.orders.view',
    'reports.reservations.view',
    'reports.inventory.view',
    'activity.view',
    'reviews.view',
    'reviews.flag',
    'team.view',
    'team.invite',
    'team.permissions.manage',
];

$menuManagePermissions = [
    'menu.view',
    'menu.categories.manage',
    'menu.items.create',
    'menu.items.edit',
    'menu.items.delete',
    'menu.photos.manage',
    'menu.availability.manage',
    'menu.pricing.manage',
    'menu.addons.manage',
];

$orderHandlerPermissions = [
    'orders.view',
    'orders.accept',
    'orders.reject',
    'orders.preparation.update',
    'orders.pickup.manage',
    'orders.customer.view',
];

$inventoryManagerPermissions = [
    'inventory.view',
    'inventory.addStock',
    'inventory.deductStock',
    'inventory.adjustStock',
    'inventory.viewHistory',
];

$reservationHandlerPermissions = [
    'reservations.view',
    'reservations.approve',
    'reservations.reject',
    'reservations.assignTables',
    'reservations.updateStatus',
    'reservations.manageArrival',
    'tables.view',
    'tables.add',
    'tables.edit',
    'tables.manageAvailability',
];

/**
 * Canonical single source of truth mapping restaurant_staff.staff_position
 * to restaurant workspace permission keys (consumed by User::resolveRoleContext(),
 * WorkspaceAccessResolver, and the frontend via /api/auth/me).
 */
$positionPermissions = [
    'Manager' => array_values(array_unique(array_merge(
        $menuManagePermissions,
        ['menu.publish', 'activity.view', 'reviews.view', 'reviews.flag'],
        $orderHandlerPermissions,
        $inventoryManagerPermissions,
        $reservationHandlerPermissions,
    ))),
    'Order Handler' => $orderHandlerPermissions,
    'Order Staff' => $orderHandlerPermissions,
    'Reservation Handler' => $reservationHandlerPermissions,
    'Reservation Staff' => $reservationHandlerPermissions,
    'Inventory Manager' => array_values(array_unique(array_merge(
        $inventoryManagerPermissions,
        ['menu.view'],
    ))),
    'Menu Manager' => $menuManagePermissions,
];

$positionsWithPermission = static fn (string $permission): array => array_keys(array_filter(
    $positionPermissions,
    static fn (array $perms): bool => in_array($permission, $perms, true),
));

return [
    'otp' => [
        'expiration_minutes' => (int) env('OTP_EXPIRATION_MINUTES', 10),
        'resend_cooldown_seconds' => (int) env('OTP_RESEND_COOLDOWN_SECONDS', 60),
        'length' => (int) env('OTP_LENGTH', 6),
        'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
        'verified_ttl_minutes' => 120,
    ],

    'uploads' => [
        'public_image_driver' => env('PUBLIC_IMAGE_STORAGE', 'local'),
        'private_file_driver' => env('PRIVATE_FILE_STORAGE', 'local'),
        'delivery_proof_required' => filter_var(env('SALO_DELIVERY_PROOF_REQUIRED', false), FILTER_VALIDATE_BOOLEAN),
        'max_size_kb' => (int) env('MAX_UPLOAD_SIZE_KB', 5120),
        'allowed_image_types' => array_values(array_filter(array_map(
            static fn (string $ext): string => strtolower(trim($ext)),
            explode(',', (string) env('ALLOWED_IMAGE_TYPES', 'jpg,jpeg,png,webp')),
        ))),
        'allowed_document_types' => array_values(array_filter(array_map(
            static fn (string $ext): string => strtolower(trim($ext)),
            explode(',', (string) env('ALLOWED_DOCUMENT_TYPES', 'pdf,jpg,jpeg,png')),
        ))),
        'google_drive' => [
            'client_id' => env('GOOGLE_DRIVE_CLIENT_ID'),
            'client_secret' => env('GOOGLE_DRIVE_CLIENT_SECRET'),
            'refresh_token' => env('GOOGLE_DRIVE_REFRESH_TOKEN'),
            'public_folder_id' => env('GOOGLE_DRIVE_PUBLIC_FOLDER_ID'),
            'timeout_seconds' => max(5, (int) env('GOOGLE_DRIVE_TIMEOUT_SECONDS', 20)),
            'proxy_cache' => filter_var(env('GOOGLE_DRIVE_PROXY_CACHE', true), FILTER_VALIDATE_BOOLEAN),
        ],
    ],

    'orders' => [
        // Legacy flat delivery fee key (used as fallback default for base delivery fee).
        'flat_delivery_fee' => (string) env('SALO_FLAT_DELIVERY_FEE', '25.00'),
        'delivery_fee_base' => (string) env('SALO_DELIVERY_FEE_BASE', env('SALO_FLAT_DELIVERY_FEE', '25.00')),
        'delivery_fee_base_distance_km' => (float) env('SALO_DELIVERY_FEE_BASE_DISTANCE_KM', 1.0),
        'delivery_fee_per_extra_km' => (string) env('SALO_DELIVERY_FEE_PER_EXTRA_KM', '10.00'),
        'delivery_fee_max' => (string) env('SALO_DELIVERY_FEE_MAX', '120.00'),
        'small_order_threshold' => (string) env('SALO_SMALL_ORDER_THRESHOLD', '100.00'),
        'small_order_fee' => (string) env('SALO_SMALL_ORDER_FEE', '15.00'),
        'max_item_quantity' => max(1, (int) env('SALO_MAX_ORDER_ITEM_QUANTITY', 50)),
        // Derived from staff.position_permissions (single source of truth).
        'handler_positions' => $positionsWithPermission('orders.view'),
    ],

    'payments' => [
        'driver' => 'sandbox',
        'sandbox_enabled' => true,
        'sandbox_allowed_environments' => ['local', 'testing', 'production'],
        'supported_drivers' => ['sandbox'],
        'expiry_seconds' => max(300, (int) env('SALO_PAYMENT_EXPIRY_SECONDS', 3600)),
    ],

    'reservations' => [
        'default_duration_minutes' => max(30, (int) env('SALO_RESERVATION_DURATION_MINUTES', 120)),
        'default_duration_tiers' => [
            ['min_guests' => 1, 'max_guests' => null, 'duration_minutes' => 120],
        ],
        'slot_interval_minutes' => max(15, (int) env('SALO_RESERVATION_SLOT_INTERVAL_MINUTES', 30)),
        'no_show_grace_minutes' => max(0, (int) env('SALO_RESERVATION_NO_SHOW_GRACE_MINUTES', 60)),
        'auto_confirm_cutoff_minutes' => max(15, (int) env('SALO_RESERVATION_AUTO_CONFIRM_CUTOFF_MINUTES', 60)),
        'arrival_early_minutes' => max(5, (int) env('SALO_RESERVATION_ARRIVAL_EARLY_MINUTES', 15)),
        'min_stay_minutes' => 60,
        'max_stay_minutes' => 180,
        'default_overtime_fee_per_hour' => (string) env('SALO_RESERVATION_OVERTIME_FEE_PER_HOUR', '100.00'),
        'seating_early_minutes' => max(0, (int) env('SALO_RESERVATION_SEATING_EARLY_MINUTES', 60)),
        'overdue_seated_minutes' => max(0, (int) env('SALO_RESERVATION_OVERDUE_SEATED_MINUTES', 60)),
        'pending_expiring_warning_minutes' => max(5, (int) env('SALO_RESERVATION_PENDING_EXPIRING_WARNING_MINUTES', 30)),
        // Unpaid awaiting_payment reservations expire after this many minutes (capped by reservation_start).
        'awaiting_payment_expiry_minutes' => max(15, (int) env('SALO_RESERVATION_AWAITING_PAYMENT_EXPIRY_MINUTES', 1440)),
        // Platform-wide SALO Booking Fee default (overridden by platform_settings.reservations.booking_fee).
        'booking_fee' => (string) env('SALO_RESERVATION_BOOKING_FEE', '0.00'),
        // Temporary table hold duration (minutes) during online reservation checkout.
        'payment_hold_minutes' => max(5, (int) env('SALO_RESERVATION_PAYMENT_HOLD_MINUTES', 15)),
        // Approved online payment channels for unified reservation checkout.
        // Empty until online bank payment channels are verified on the configured Xendit account.
        'allowed_payment_channels' => [],
        // Confirmed reservations receive a reminder this many minutes before reservation_start.
        'reminder_lead_minutes' => max(15, (int) env('SALO_RESERVATION_REMINDER_LEAD_MINUTES', 120)),
        // Chunk size for scheduled expiry and warning sweeps.
        'expiry_command_batch_size' => max(10, (int) env('SALO_RESERVATION_EXPIRY_BATCH_SIZE', 200)),
        'max_active_pending_per_customer' => max(1, (int) env('SALO_RESERVATION_MAX_ACTIVE_PENDING', 3)),
        'suggested_slot_window' => max(1, (int) env('SALO_RESERVATION_SUGGESTED_SLOT_WINDOW', 3)),
        // Default turnover buffer minutes added to the end of reservations when checking table overlap.
        'turnover_buffer_minutes' => max(0, min(60, (int) env('SALO_RESERVATION_TURNOVER_BUFFER_MINUTES', 15))),
        'reference_prefix' => 'SALO-RES',
        'handler_positions' => $positionsWithPermission('reservations.view'),
        'transitions' => [
            'pending' => ['approved', 'confirmed', 'awaiting_payment', 'rejected', 'cancelled', 'expired'],
            'approved' => ['confirmed', 'awaiting_payment', 'cancelled'],
            'awaiting_payment' => ['confirmed', 'cancelled', 'expired'],
            'confirmed' => ['arrived', 'seated', 'completed', 'no_show', 'cancelled'],
            'arrived' => ['seated', 'no_show', 'cancelled'],
            'seated' => ['completed'],
            'rejected' => [],
            'completed' => [],
            'cancelled' => [],
            'no_show' => [],
            'expired' => [],
        ],
        'deposit_transitions' => [
            'none' => [],
            'pending' => ['paid', 'waived'],
            'paid' => ['refunded'],
            'waived' => [],
            'refunded' => [],
        ],
    ],

    'tables' => [
        'handler_positions' => $positionsWithPermission('tables.view'),
        'manager_positions' => $positionsWithPermission('tables.edit'),
    ],

    'staff' => [
        'invitation_expiry_days' => max(1, (int) env('SALO_STAFF_INVITATION_EXPIRY_DAYS', 7)),
        'positions' => array_keys($positionPermissions),
        'position_permissions' => $positionPermissions,
        'all_permissions' => $allRestaurantPermissions,
    ],

    'inventory' => [
        'deduction_modes' => [
            'manual',
            'on_completion',
        ],
        // Derived from staff.position_permissions (single source of truth).
        'manager_positions' => $positionsWithPermission('inventory.view'),
    ],

    'menu' => [
        // Derived from staff.position_permissions (single source of truth).
        'publisher_positions' => $positionsWithPermission('menu.publish'),
    ],

    'restaurants' => [
        'max_application_branches' => max(1, (int) env('SALO_MAX_APPLICATION_BRANCHES', 5)),
        'max_branches_per_business' => max(1, (int) env('SALO_MAX_BRANCHES_PER_BUSINESS', 10)),
    ],

    'reviews' => [
        // Default fallback values; runtime policy overrides live in platform_settings.
        'min_rating' => 1,
        'max_rating' => 5,
        'flagged_counts_toward_rating' => filter_var(env('SALO_FLAGGED_REVIEWS_COUNT', false), FILTER_VALIDATE_BOOLEAN),
    ],

    'featured_restaurant' => [
        // Default fallback values; runtime policy overrides live in platform_settings.
        'min_review_threshold' => max(1, (int) env('SALO_FEATURED_MIN_REVIEWS', 10)),
        'evaluation_period_days' => max(1, (int) env('SALO_FEATURED_EVALUATION_DAYS', 30)),
        'feature_period_days' => max(1, (int) env('SALO_FEATURED_PERIOD_DAYS', 7)),
        'week_start_day' => (string) env('SALO_FEATURED_WEEK_START_DAY', 'monday'),
        'fallback_baseline_rating' => (float) env('SALO_FEATURED_FALLBACK_BASELINE', 4.0),
        'min_platform_reviews_for_baseline' => max(1, (int) env('SALO_FEATURED_MIN_PLATFORM_REVIEWS', 10)),
        'auto_selection_enabled' => filter_var(env('SALO_FEATURED_AUTO_SELECTION', true), FILTER_VALIDATE_BOOLEAN),
    ],

    'connect' => [
        'call_response_seconds' => max(5, (int) env('CALL_RESPONSE_SECONDS', 20)),
        'call_cooldown_seconds' => max(0, (int) env('CALL_COOLDOWN_SECONDS', 60)),
        'max_strikes' => max(1, (int) env('MAX_STRIKES', 3)),
        'min_wait_before_cancel_minutes' => max(1, (int) env('MIN_WAIT_BEFORE_CANCEL_MINUTES', 5)),
        'wait_request_minutes' => max(1, (int) env('WAIT_REQUEST_MINUTES', 5)),
        'wait_request_rider_response_minutes' => max(1, (int) env('WAIT_REQUEST_RIDER_RESPONSE_MINUTES', 5)),
        'max_wait_requests_per_order' => max(1, (int) env('MAX_WAIT_REQUESTS_PER_ORDER', 2)),
        'unreachable_ordering_ban_hours' => max(1, (int) env('UNREACHABLE_ORDERING_BAN_HOURS', 24)),
        'message_max_length' => max(50, (int) env('CONNECT_MESSAGE_MAX_LENGTH', 500)),
    ],

    'riders' => [
        // Default fallback values; runtime policy overrides live in platform_settings.
        'base_pay' => (string) env('SALO_RIDER_BASE_PAY', '35.00'),
        'base_distance_km' => max(0.1, (float) env('SALO_RIDER_BASE_DISTANCE_KM', 2.0)),
        'per_extra_km_pay' => (string) env('SALO_RIDER_PER_EXTRA_KM_PAY', '8.00'),
        'max_pay' => (string) env('SALO_RIDER_MAX_PAY', '120.00'),
        'max_cod_cash_on_hand' => (string) env('SALO_RIDER_MAX_COD_CASH_ON_HAND', '3000.00'),
        'online_ttl_seconds' => max(60, (int) env('SALO_RIDER_ONLINE_TTL_SECONDS', 600)),
        // Asia/Manila shift windows corresponding to riders.preferred_shifts SET values.
        'shift_windows' => [
            'breakfast' => ['06:00', '10:00'],
            'lunch' => ['10:00', '14:00'],
            'afternoon' => ['14:00', '17:00'],
            'dinner' => ['17:00', '21:00'],
            'late_night' => ['21:00', '02:00'],
            'flexible' => ['00:00', '24:00'],
        ],
    ],

    'dispatch' => [
        // Batch 1 safeguard: auto_batch_enabled stays false until Batch 3 activates R3 dispatch.
        'auto_batch_enabled' => false,
        // Soft schedule enforcement by default; runtime override in platform_settings.
        'enforce_rider_schedule' => filter_var(env('SALO_DISPATCH_ENFORCE_RIDER_SCHEDULE', false), FILTER_VALIDATE_BOOLEAN),
        'max_orders_motorcycle' => min(4, max(1, (int) env('SALO_DISPATCH_MAX_ORDERS_MOTORCYCLE', 3))),
        'max_orders_light_vehicle' => min(4, max(1, (int) env('SALO_DISPATCH_MAX_ORDERS_LIGHT_VEHICLE', 2))),
        'max_orders_walking' => min(4, max(1, (int) env('SALO_DISPATCH_MAX_ORDERS_WALKING', 1))),
        'offer_timeout_seconds' => max(15, (int) env('SALO_DISPATCH_OFFER_TIMEOUT_SECONDS', 45)),
        'same_checkout_hold_seconds' => max(0, (int) env('SALO_DISPATCH_SAME_CHECKOUT_HOLD_SECONDS', 90)),
        'allow_urgent_pool_fallback' => filter_var(env('SALO_DISPATCH_ALLOW_URGENT_POOL_FALLBACK', true), FILTER_VALIDATE_BOOLEAN),
        'max_pickup_spread_km' => (float) env('SALO_DISPATCH_MAX_PICKUP_SPREAD_KM', 1.5),
        'max_dropoff_spread_km' => (float) env('SALO_DISPATCH_MAX_DROPOFF_SPREAD_KM', 3.0),
        'max_dropoff_detour_minutes' => (int) env('SALO_DISPATCH_MAX_DROPOFF_DETOUR_MINUTES', 12),
        'walking_max_trip_km' => (float) env('SALO_DISPATCH_WALKING_MAX_TRIP_KM', 1.5),
        'max_batch_item_qty' => (int) env('SALO_DISPATCH_MAX_BATCH_ITEM_QTY', 15),
        'no_pickup_progress_alert_minutes' => max(1, (int) env('SALO_DISPATCH_NO_PICKUP_PROGRESS_ALERT_MINUTES', 15)),
        'rider_online_ttl_seconds' => (int) env('SALO_DISPATCH_RIDER_ONLINE_TTL_SECONDS', 600),
        'freshness' => [
            'max_restaurant_wait_minutes' => 10,
            'max_in_bag_minutes' => 25,
            'max_total_trip_minutes' => 45,
        ],
        'scoring' => [
            'w_dist' => 10.0,
            'w_idle' => 1.0,
            'idle_cap_minutes' => 60,
            'gps_bonus_60s' => 15,
            'gps_bonus_120s' => 5,
            'schedule_bonus' => 15,
        ],
    ],

    'routing' => [
        'road_factor' => max(1.0, (float) env('SALO_ROUTING_ROAD_FACTOR', 1.35)),
        'gps_freshness_seconds' => max(10, (int) env('SALO_ROUTING_GPS_FRESHNESS_SECONDS', 120)),
        'gps_max_future_skew_seconds' => max(0, (int) env('SALO_ROUTING_GPS_MAX_FUTURE_SKEW_SECONDS', 60)),
        'pickup_dwell_minutes' => max(0, (int) env('SALO_ROUTING_PICKUP_DWELL_MINUTES', 3)),
        'dropoff_dwell_minutes' => max(0, (int) env('SALO_ROUTING_DROPOFF_DWELL_MINUTES', 4)),
        'vehicle_speed_kmh' => [
            'motorcycle' => 22.0,
            'e_bike' => 15.0,
            'e_scooter' => 15.0,
            'bicycle' => 12.0,
            'walking' => 4.5,
        ],
    ],
];
