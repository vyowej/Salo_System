/**
 * Format an ISO-8601 ETA timestamp in the user's local timezone.
 * Returns null if the input is missing or invalid.
 */
export function formatEtaLocalTime(etaAt, locale = undefined) {
  if (!etaAt) return null;
  const date = new Date(etaAt);
  if (Number.isNaN(date.getTime())) return null;
  try {
    return new Intl.DateTimeFormat(locale, {
      hour: 'numeric',
      minute: '2-digit',
    }).format(date);
  } catch {
    return null;
  }
}

/**
 * Format the remaining route stops ahead for an active customer batch.
 */
export function formatStopsAheadLabel(tracking) {
  if (!tracking) return null;
  if (!['accepted', 'in_progress'].includes(tracking.batch_status)) {
    return null;
  }
  if (tracking.stops_ahead_count === null || tracking.stops_ahead_count === undefined) {
    return null;
  }
  const count = Number(tracking.stops_ahead_count);
  if (!Number.isFinite(count) || count < 0) return null;
  if (count === 0) return 'Your delivery is next';
  if (count === 1) return '1 stop before yours';
  return `${count} stops before yours`;
}

/**
 * Derive customer-safe ETA, stops-ahead, emergency-pause, and GPS privacy messaging
 * strictly from backend tracking fields without fabricating fallback values.
 */
export function buildCustomerTrackingSummary(tracking, locale = undefined) {
  const isPausedEmergency = tracking?.batch_status === 'paused_emergency';
  const isMasked = Boolean(tracking?.rider_location_masked);
  const etaFormatted = !isPausedEmergency && tracking?.eta_at
    ? formatEtaLocalTime(tracking.eta_at, locale)
    : null;
  const stopsAheadLabel = formatStopsAheadLabel(tracking);
  const hasExactLocation =
    !isMasked &&
    Boolean(
      tracking?.rider_location &&
        tracking.rider_location.latitude != null &&
        tracking.rider_location.longitude != null,
    );

  const statusBadge = isPausedEmergency
    ? 'Route paused'
    : isMasked
      ? 'Privacy active'
      : hasExactLocation
        ? (tracking.rider_location.is_stale ? 'Last known GPS' : 'Live GPS active')
        : 'Waiting for GPS';

  const etaNotice = isPausedEmergency
    ? "Your rider's route is temporarily paused. We'll update your arrival estimate once deliveries resume."
    : etaFormatted
      ? `Estimated arrival: ~${etaFormatted}`
      : tracking?.delivery
        ? 'Estimated arrival will appear once live GPS updates.'
        : 'Estimated arrival will appear once a rider is assigned.';

  const gpsNotice = isMasked
    ? 'Rider is completing an earlier delivery stop.'
    : hasExactLocation
      ? null
      : tracking?.delivery
        ? 'Rider GPS coordinates will appear here once the rider starts sharing live location.'
        : 'No delivery rider has been assigned yet.';

  return {
    isPausedEmergency,
    isMasked,
    etaFormatted,
    stopsAheadLabel,
    hasExactLocation,
    statusBadge,
    etaNotice,
    gpsNotice,
  };
}

/**
 * Build privacy-safe inputs for buildRiderMapState and SharedMap.
 * Clears riderLocation and disables coordinate chip when masked or null.
 */
export function buildCustomerSafeMapInput(tracking, simulatedPosition = null) {
  if (!tracking) return null;
  const isMasked = Boolean(tracking.rider_location_masked);
  const hasLocation =
    !isMasked &&
    Boolean(
      tracking.rider_location &&
        tracking.rider_location.latitude != null &&
        tracking.rider_location.longitude != null,
    );

  return {
    delivery: {
      restaurant_name: tracking.pickup?.restaurant_name,
      pickup_address_text: tracking.pickup?.address,
      pickup_latitude: tracking.pickup?.latitude,
      pickup_longitude: tracking.pickup?.longitude,
      customer_name: tracking.dropoff?.recipient_name || 'Your Location',
      dropoff_address_text: tracking.dropoff?.address,
      dropoff_latitude: tracking.dropoff?.latitude,
      dropoff_longitude: tracking.dropoff?.longitude,
      delivery_status: tracking.delivery?.status,
    },
    riderLocation: hasLocation ? tracking.rider_location : null,
    simulatedPosition: hasLocation ? simulatedPosition : null,
    showCoordsChip: hasLocation,
  };
}
