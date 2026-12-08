export function isFourDigitCode(value) {
  return /^\d{4}$/.test(String(value ?? '').trim());
}

export function sanitizeFourDigitInput(value) {
  return String(value ?? '').replace(/\D+/g, '').slice(0, 4);
}

export function isRouteVersionChangedError(err) {
  if (!err || Number(err.status) !== 409) {
    return false;
  }

  return (
    err.code === 'ROUTE_VERSION_CHANGED'
    || err.data?.code === 'ROUTE_VERSION_CHANGED'
    || err.errors?.code === 'ROUTE_VERSION_CHANGED'
  );
}

export function extractRouteErrorMessage(err, fallback = 'Action failed. Please try again.') {
  if (Number(err?.status) === 429) {
    return err?.message || 'Too many verification attempts. Please wait a minute before retrying.';
  }

  const errors = err?.errors;
  if (errors && typeof errors === 'object') {
    for (const val of Object.values(errors)) {
      if (Array.isArray(val) && val.length > 0 && typeof val[0] === 'string') {
        return val[0];
      }
      if (typeof val === 'string' && val.trim() !== '') {
        return val;
      }
    }
  }

  return err?.message || fallback;
}

export function isUnbatchEligible(stop, route, nowMs = Date.now()) {
  if (!route || !stop || !route.has_picked_up_order) {
    return false;
  }
  if (stop.stop_type !== 'PICKUP') {
    return false;
  }
  if (Number(stop.seq) !== Number(route.current_stop_seq)) {
    return false;
  }
  if (!stop.unbatch_eligible_at) {
    return false;
  }
  const eligibleMs = Date.parse(stop.unbatch_eligible_at);
  if (Number.isNaN(eligibleMs)) {
    return false;
  }

  return nowMs > eligibleMs;
}

export function deriveRouteStops(route) {
  const stops = Array.isArray(route?.stops)
    ? [...route.stops].sort((a, b) => Number(a.seq) - Number(b.seq))
    : [];

  const currentStopSeq = route?.current_stop_seq !== undefined && route?.current_stop_seq !== null
    ? Number(route.current_stop_seq)
    : null;
  const routeVersion = route?.route_version !== undefined && route?.route_version !== null
    ? Number(route.route_version)
    : null;
  const totalStops = route?.total_stops !== undefined && route?.total_stops !== null
    ? Number(route.total_stops)
    : stops.length;

  const currentStopIndex = currentStopSeq !== null
    ? stops.findIndex((s) => Number(s.seq) === currentStopSeq)
    : -1;
  const currentStop = currentStopIndex >= 0 ? stops[currentStopIndex] : null;
  const activeStopIndex = currentStopIndex >= 0 ? currentStopIndex + 1 : null;

  const pickupStop = currentStop?.stop_type === 'PICKUP'
    ? currentStop
    : (stops.find((s) => s.stop_type === 'PICKUP') ?? null);
  const dropoffStop = currentStop?.stop_type === 'DROPOFF'
    ? currentStop
    : (stops.find((s) => s.stop_type === 'DROPOFF') ?? null);

  const isTerminalStop = (stop) => ['completed', 'cancelled', 'failed'].includes(stop?.stop_status);
  const isPickupPhase = Boolean(route && currentStop?.stop_type === 'PICKUP' && !isTerminalStop(currentStop));
  const isDropoffPhase = Boolean(route && currentStop?.stop_type === 'DROPOFF' && !isTerminalStop(currentStop));

  const isPickupArrived = pickupStop?.stop_status === 'arrived' || Boolean(pickupStop?.arrived_at);
  const isPickupCompleted = pickupStop?.stop_status === 'completed' || Boolean(pickupStop?.completed_at);

  const dropoffOrderStatus = dropoffStop?.order_status ?? null;
  const isDropoffArrived =
    dropoffStop?.stop_status === 'arrived'
    || dropoffOrderStatus === 'arrived'
    || dropoffOrderStatus === 'customer_reached';
  const isCustomerReached = dropoffOrderStatus === 'customer_reached';

  return {
    stops,
    totalStops,
    activeStopIndex,
    pickupStop,
    dropoffStop,
    currentStop,
    currentStopSeq,
    routeVersion,
    hasPickedUpOrder: Boolean(route?.has_picked_up_order),
    isPickupPhase,
    isDropoffPhase,
    isPickupArrived,
    isPickupCompleted,
    isDropoffArrived,
    isCustomerReached,
    isDestinationApproximate: Boolean(
      (currentStop ?? dropoffStop)?.destination_pin_is_approximate
    ),
    isOriginGpsStale: Boolean(route?.origin_gps_stale),
  };
}

export function createStaleRecoveryController({ fetchLatest, onStateChange }) {
  let reqSeq = 0;
  let route = null;
  let staleRefreshFailed = false;
  let busy = false;
  let pickupCode = '';
  let deliveryPin = '';
  let error = '';

  const emit = () => {
    if (onStateChange) {
      onStateChange({ route, staleRefreshFailed, busy, pickupCode, deliveryPin, error });
    }
  };

  async function refresh() {
    const id = ++reqSeq;
    try {
      const latest = await fetchLatest();
      if (id !== reqSeq) return true;
      route = latest;
      staleRefreshFailed = false;
      error = '';
      emit();
      return true;
    } catch (err) {
      if (id !== reqSeq) return false;
      error = extractRouteErrorMessage(err, 'Unable to refresh route.');
      emit();
      return false;
    }
  }

  async function runMutation(fn) {
    if (busy || staleRefreshFailed) return { blocked: true };
    busy = true;
    emit();
    try {
      const res = await fn(route?.route_version ?? null);
      if (res?.route) {
        route = res.route;
      }
      pickupCode = '';
      deliveryPin = '';
      busy = false;
      emit();
      return { ok: true, res };
    } catch (err) {
      busy = false;
      if (isRouteVersionChangedError(err)) {
        pickupCode = '';
        deliveryPin = '';
        const refreshed = await refresh();
        staleRefreshFailed = !refreshed;
        error = refreshed
          ? 'Route was updated on the server. Your view has been refreshed — please continue from the current stop.'
          : 'Route version is stale and refreshing the latest route failed. Tap Refresh Route before continuing.';
        emit();
        return { stale: true, refreshed };
      }
      error = extractRouteErrorMessage(err);
      emit();
      return { ok: false, error };
    }
  }

  return {
    getState: () => ({ route, staleRefreshFailed, busy, pickupCode, deliveryPin, error }),
    setCodes: (p, d) => {
      pickupCode = sanitizeFourDigitInput(p);
      deliveryPin = sanitizeFourDigitInput(d);
    },
    refresh,
    runMutation,
  };
}
