export function classifyRiderBoardStatus(rider) {
  if (!rider) {
    return { key: 'offline', label: 'Offline', variant: 'neutral', eligible: false };
  }

  if (rider.active_batch?.batch_status === 'paused_emergency') {
    return { key: 'paused_emergency', label: 'Emergency Paused', variant: 'danger', eligible: false };
  }

  if (rider.availability_status === 'temporarily_unavailable') {
    return { key: 'temporarily_unavailable', label: 'Temporarily Unavailable', variant: 'warning', eligible: false };
  }

  if (rider.is_online && rider.active_batch) {
    return { key: 'online_busy', label: 'Online (Active Trip)', variant: 'info', eligible: false };
  }

  if (rider.is_online && rider.eligible_for_manual_assign === true) {
    return { key: 'online_eligible', label: 'Online · Eligible', variant: 'success', eligible: true };
  }

  if (rider.is_online) {
    return { key: 'online_ineligible', label: 'Online · Ineligible', variant: 'warning', eligible: false };
  }

  return { key: 'offline', label: 'Offline', variant: 'neutral', eligible: false };
}

export function formatGpsStatus(rider) {
  if (!rider?.last_gps_at) {
    return { status: 'missing', label: 'No GPS recorded', variant: 'danger' };
  }

  const age = Number(rider.gps_age_seconds);
  if (!Number.isFinite(age)) {
    return { status: 'unknown', label: 'GPS age unknown', variant: 'warning' };
  }

  if (age > 120) {
    return { status: 'stale', label: `Stale (${Math.round(age / 60)}m ago)`, variant: 'warning' };
  }

  return { status: 'fresh', label: `Fresh (${age}s ago)`, variant: 'success' };
}

export function isOrderEligibleForReassign(order, trip) {
  if (!order || !trip) return false;
  if (trip.batch_status === 'paused_emergency') return false;
  if (['completed', 'cancelled', 'expired'].includes(trip.batch_status)) return false;

  const status = String(order.delivery_status ?? '');
  return !['picked_up', 'in_transit', 'delivered', 'cancelled', 'failed'].includes(status);
}

export function validateAssignPayload({ riderId, batchId = null, orderId = null } = {}) {
  const rid = Number(riderId);
  if (!Number.isInteger(rid) || rid < 1) {
    return { valid: false, message: 'Select an eligible rider.' };
  }

  const hasBatch = batchId !== null && batchId !== undefined && batchId !== '';
  const hasOrder = orderId !== null && orderId !== undefined && orderId !== '';
  if (hasBatch === hasOrder) {
    return { valid: false, message: 'Select either a single order or an unassigned batch, not both.' };
  }

  return { valid: true, message: '' };
}

export function validateReassignPayload({ riderId, reason = '', expectedRouteVersion } = {}) {
  const rid = Number(riderId);
  if (!Number.isInteger(rid) || rid < 1) {
    return { valid: false, message: 'Select an eligible target rider.' };
  }

  const cleanReason = String(reason ?? '').trim();
  if (cleanReason.length < 5 || cleanReason.length > 255) {
    return { valid: false, message: 'Reassignment reason must be between 5 and 255 characters.' };
  }

  const rv = Number(expectedRouteVersion);
  if (!Number.isInteger(rv) || rv < 1) {
    return { valid: false, message: 'Missing valid route version.' };
  }

  return { valid: true, message: '' };
}

export function extractStopCoordinates(stops = []) {
  if (!Array.isArray(stops)) return [];
  return stops
    .map((s) => {
      if (s?.latitude === null || s?.latitude === undefined || s?.latitude === '' || s?.longitude === null || s?.longitude === undefined || s?.longitude === '') {
        return null;
      }
      const lat = Number(s.latitude);
      const lng = Number(s.longitude);
      if (!Number.isFinite(lat) || !Number.isFinite(lng)) return null;
      return {
        seq: Number(s.seq),
        stopType: s.stop_type,
        stopStatus: s.stop_status,
        label: s.location_name || s.restaurant_name || s.customer_name || `Stop ${s.seq}`,
        lat,
        lng,
      };
    })
    .filter(Boolean);
}

export function createDispatchBoardController({
  fetchBoard,
  onStateChange,
  pollIntervalMs = 30000,
} = {}) {
  let requestSeq = 0;
  let inFlight = false;
  let timerId = null;
  let state = {
    board: null,
    loading: true,
    refreshing: false,
    error: '',
    staleDataWarning: false,
    lastRefreshedAt: null,
  };

  const emit = (patch) => {
    state = { ...state, ...patch };
    if (typeof onStateChange === 'function') {
      onStateChange(state);
    }
    return state;
  };

  async function refresh(params = {}, { silent = false } = {}) {
    if (inFlight && silent) {
      return state;
    }

    const reqId = ++requestSeq;
    inFlight = true;

    if (!silent && !state.board) {
      emit({ loading: true, error: '' });
    } else {
      emit({ refreshing: true, error: '' });
    }

    try {
      const nextBoard = await fetchBoard(params);
      if (reqId !== requestSeq) {
        return state;
      }

      return emit({
        board: nextBoard,
        loading: false,
        refreshing: false,
        error: '',
        staleDataWarning: false,
        lastRefreshedAt: new Date().toISOString(),
      });
    } catch (err) {
      if (reqId !== requestSeq) {
        return state;
      }

      const msg = err?.message || 'Unable to load dispatch board.';
      return emit({
        loading: false,
        refreshing: false,
        error: msg,
        staleDataWarning: Boolean(state.board),
      });
    } finally {
      if (reqId === requestSeq) {
        inFlight = false;
      }
    }
  }

  function startPolling(getParams = () => ({})) {
    stopPolling();
    timerId = setInterval(() => {
      refresh(getParams(), { silent: true });
    }, pollIntervalMs);
  }

  function stopPolling() {
    if (timerId !== null) {
      clearInterval(timerId);
      timerId = null;
    }
  }

  return {
    getState: () => state,
    refresh,
    startPolling,
    stopPolling,
  };
}

export function formatRiderCodSummary(rider) {
  const cod = rider?.cod_exposure;
  const rawExposure = cod?.current_exposure;
  const rawLimit = cod?.max_cod_cash_on_hand;
  const exposure = rawExposure === null || rawExposure === undefined ? NaN : Number(rawExposure);
  const limit = rawLimit === null || rawLimit === undefined ? NaN : Number(rawLimit);

  if (!cod || !Number.isFinite(exposure) || !Number.isFinite(limit) || exposure < 0 || limit < 0) {
    return {
      available: false,
      variant: 'neutral',
      label: 'COD unavailable',
      exposureFormatted: '₱—',
      limitFormatted: '₱—',
      remainingFormatted: '₱—',
      usageLabel: '—',
      detail: 'Exposure unavailable',
    };
  }

  const remaining = Math.max(0, Number((limit - exposure).toFixed(2)));
  const usagePct = limit > 0 ? Number(((exposure / limit) * 100).toFixed(1)) : 0;
  const isOver = exposure > limit;
  const isAtLimit = limit > 0 ? remaining === 0 : exposure > 0;
  const isWarning = !isAtLimit && usagePct >= 80;

  const variant = isAtLimit ? 'danger' : isWarning ? 'warning' : 'neutral';
  const label = isOver
    ? 'Over limit'
    : isAtLimit
      ? 'Limit reached'
      : isWarning
        ? 'Approaching limit'
        : 'Within limit';

  const fmt = (val) => `₱${val.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
  const exposureFormatted = fmt(exposure);
  const limitFormatted = fmt(limit);
  const remainingFormatted = fmt(remaining);
  const usageLabel = `${usagePct.toFixed(1)}%`;

  return {
    available: true,
    variant,
    label,
    isAtLimit,
    isWarning,
    exposure,
    limit,
    remaining,
    usagePct,
    exposureFormatted,
    limitFormatted,
    remainingFormatted,
    usageLabel,
    detail: `${exposureFormatted} / ${limitFormatted} · ${remainingFormatted} left (${usageLabel})`,
  };
}
