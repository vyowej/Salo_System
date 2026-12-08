import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import test from 'node:test';
import {
  EMERGENCY_TYPES,
  createStaleRecoveryController,
  deriveRouteStops,
  extractRouteErrorMessage,
  isBatchPausedEmergency,
  isBatchPausedEmergencyError,
  isFourDigitCode,
  isRouteVersionChangedError,
  isUnbatchEligible,
  sanitizeFourDigitInput,
  validateEmergencyPayload,
} from '../features/rider/utils/riderRouteState.js';
import { ApiError } from '../services/apiClient.js';
import riderService from '../services/riderService.js';

function withMockFetch(handler, fn) {
  const originalFetch = globalThis.fetch;
  globalThis.fetch = async (url, options = {}) => {
    const u = String(url);
    if (u.endsWith('/auth/csrf')) {
      return new Response(
        JSON.stringify({ success: true, data: { csrf_token: 'test-csrf-token' } }),
        { status: 200, headers: { 'Content-Type': 'application/json' } },
      );
    }
    return handler(u, options);
  };

  return Promise.resolve()
    .then(fn)
    .finally(() => {
      globalThis.fetch = originalFetch;
    });
}

test('riderRouteState validates 4-digit codes, stale route errors, throttling, and stop derivation', () => {
  assert.equal(isFourDigitCode('0421'), true);
  assert.equal(isFourDigitCode('123'), false);
  assert.equal(isFourDigitCode('12ab'), false);
  assert.equal(sanitizeFourDigitInput('a0b4-219'), '0421');

  const staleErr = new ApiError('Route changed', 409, {
    code: 'ROUTE_VERSION_CHANGED',
    errors: { code: 'ROUTE_VERSION_CHANGED', current_route_version: 3 },
  });
  assert.equal(isRouteVersionChangedError(staleErr), true);
  assert.equal(isRouteVersionChangedError(new ApiError('Other conflict', 409, {})), false);

  const throttleErr = new ApiError('Too many attempts.', 429, {});
  assert.match(extractRouteErrorMessage(throttleErr), /too many/i);

  const validationErr = new ApiError('Validation failed', 422, {
    errors: { pickup_code: ['Invalid pickup verification code.'] },
  });
  assert.equal(extractRouteErrorMessage(validationErr), 'Invalid pickup verification code.');

  const derived = deriveRouteStops({
    batch_id: 10,
    route_version: 2,
    current_stop_seq: 2,
    origin_gps_stale: true,
    stops: [
      { seq: 1, stop_type: 'PICKUP', stop_status: 'completed', order_id: 77, completed_at: '2026-12-02T11:00:00+08:00' },
      {
        seq: 2,
        stop_type: 'DROPOFF',
        stop_status: 'arrived',
        order_id: 77,
        order_status: 'arrived',
        destination_pin_is_approximate: true,
        arrived_at: '2026-12-02T11:10:00+08:00',
      },
    ],
  });

  assert.equal(derived.routeVersion, 2);
  assert.equal(derived.isPickupPhase, false);
  assert.equal(derived.isDropoffPhase, true);
  assert.equal(derived.isPickupCompleted, true);
  assert.equal(derived.isDropoffArrived, true);
  assert.equal(derived.isCustomerReached, false);
  assert.equal(derived.isOriginGpsStale, true);
  assert.equal(derived.isDestinationApproximate, true);
});

test('riderService connects to R2-B route endpoints with expected_route_version and handles empty/stale/throttled responses', async () => {
  const requests = [];

  await withMockFetch((url, options) => {
    const method = (options.method || 'GET').toUpperCase();
    const body = options.body instanceof FormData ? 'FORM_DATA' : (options.body ? JSON.parse(options.body) : null);
    requests.push({ url, method, body });

    if (url.endsWith('/rider/route/current')) {
      return new Response(JSON.stringify({ success: true, data: { route: null } }), {
        status: 200,
        headers: { 'Content-Type': 'application/json' },
      });
    }
    if (url.endsWith('/rider/route/stops/1/arrive')) {
      return new Response(JSON.stringify({
        success: true,
        data: { idempotent_replay: false, route: { batch_id: 1, route_version: 1, current_stop_seq: 1 } },
      }), { status: 200, headers: { 'Content-Type': 'application/json' } });
    }
    if (url.endsWith('/rider/route/stops/1/pickup')) {
      if (body.pickup_code === '9999') {
        return new Response(JSON.stringify({
          success: false,
          message: 'Invalid pickup verification code.',
          errors: { pickup_code: ['Invalid pickup verification code.'] },
        }), { status: 422, headers: { 'Content-Type': 'application/json' } });
      }
      return new Response(JSON.stringify({
        success: true,
        data: { idempotent_replay: false, route: { batch_id: 1, route_version: 2, current_stop_seq: 2 } },
      }), { status: 200, headers: { 'Content-Type': 'application/json' } });
    }
    if (url.endsWith('/rider/route/stops/2/arrive')) {
      if (body.expected_route_version === 1) {
        return new Response(JSON.stringify({
          success: false,
          code: 'ROUTE_VERSION_CHANGED',
          message: 'Route version has changed.',
        }), { status: 409, headers: { 'Content-Type': 'application/json' } });
      }
      return new Response(JSON.stringify({
        success: true,
        data: { idempotent_replay: false, route: { batch_id: 1, route_version: 2, current_stop_seq: 2 } },
      }), { status: 200, headers: { 'Content-Type': 'application/json' } });
    }
    if (url.endsWith('/rider/orders/77/verify-pin')) {
      return new Response(JSON.stringify({
        success: true,
        data: { idempotent_replay: false, order_id: 77, order_status: 'customer_reached', route: { batch_id: 1, route_version: 3, current_stop_seq: 2 } },
      }), { status: 200, headers: { 'Content-Type': 'application/json' } });
    }
    if (url.endsWith('/rider/deliveries/77/delivered')) {
      return new Response(JSON.stringify({
        success: true,
        data: { delivery: { order_id: 77, delivery_status: 'delivered', order_status: 'delivered', payment_status: 'paid' } },
      }), { status: 200, headers: { 'Content-Type': 'application/json' } });
    }
    if (url.endsWith('/rider/deliveries/77/fail')) {
      return new Response(JSON.stringify({
        success: true,
        data: { delivery: { order_id: 77, delivery_status: 'failed', order_status: 'failed' } },
      }), { status: 200, headers: { 'Content-Type': 'application/json' } });
    }
    return new Response('{}', { status: 404 });
  }, async () => {
    const emptyRoute = await riderService.getCurrentRoute();
    assert.equal(emptyRoute, null);

    const stop1Arrive = await riderService.arriveAtStop(1, 1);
    assert.equal(stop1Arrive.route.current_stop_seq, 1);

    await assert.rejects(
      () => riderService.verifyPickup(1, { orderId: 77, pickupCode: '9999', expectedRouteVersion: 1 }),
      (err) => err.status === 422,
    );

    const stop1Pickup = await riderService.verifyPickup(1, { orderId: 77, pickupCode: '0421', expectedRouteVersion: 1 });
    assert.equal(stop1Pickup.route.route_version, 2);

    await assert.rejects(
      () => riderService.arriveAtStop(2, 1),
      (err) => isRouteVersionChangedError(err),
    );

    const stop2Arrive = await riderService.arriveAtStop(2, 2);
    assert.equal(stop2Arrive.route.current_stop_seq, 2);

    const pinRes = await riderService.verifyDeliveryPin(77, { deliveryPin: '8392', expectedRouteVersion: 2 });
    assert.equal(pinRes.order_status, 'customer_reached');

    const deliveredRes = await riderService.markDelivered(77, 299.0, {
      recipientName: 'Juan',
      deliveryNotes: 'Handed directly',
      expectedRouteVersion: 3,
    });
    assert.equal(deliveredRes.delivery_status, 'delivered');

    const failedRes = await riderService.markFailed(77, 'Customer unreachable', 'No answer', 2);
    assert.equal(failedRes.delivery_status, 'failed');
  });

  const deliveredReq = requests.find((r) => r.url.endsWith('/delivered'));
  assert.equal(deliveredReq.body.collected_amount, 299);
  assert.equal(deliveredReq.body.expected_route_version, 3);

  const failedReq = requests.find((r) => r.url.endsWith('/fail'));
  assert.equal(failedReq.body.expected_route_version, 2);
});

test('no active frontend source file calls legacy /picked-up and route UI preserves POD/COD/warnings', async () => {
  const [serviceSrc, activeSrc, mapSrc] = await Promise.all([
    fs.readFile(new URL('../services/riderService.js', import.meta.url), 'utf8'),
    fs.readFile(new URL('../features/rider/pages/RiderActiveDeliveryPage.jsx', import.meta.url), 'utf8'),
    fs.readFile(new URL('../features/rider/pages/RiderMapPage.jsx', import.meta.url), 'utf8'),
  ]);

  assert.doesNotMatch(serviceSrc, /\/picked-up/);
  assert.doesNotMatch(activeSrc, /markPickedUp|\/picked-up/);
  assert.doesNotMatch(mapSrc, /markPickedUp|\/picked-up/);

  assert.match(activeSrc, /getCurrentRoute/);
  assert.match(activeSrc, /arriveAtStop/);
  assert.match(activeSrc, /verifyPickup/);
  assert.match(activeSrc, /verifyDeliveryPin/);
  assert.match(activeSrc, /isRouteVersionChangedError/);
  assert.match(activeSrc, /staleRefreshFailed/);
  assert.match(activeSrc, /Refresh Route/);
  assert.match(activeSrc, /requestSeqRef/);
  assert.match(activeSrc, /isOriginGpsStale/);
  assert.match(activeSrc, /isDestinationApproximate/);
  assert.match(activeSrc, /Proof of Delivery/);
  assert.match(activeSrc, /requires_cod_collection/);
  assert.match(activeSrc, /markFailed/);

  assert.match(mapSrc, /handleStaleRouteRecovery/);
  assert.match(mapSrc, /staleRefreshFailed/);
  assert.match(mapSrc, /Refresh Route/);
  assert.match(mapSrc, /requestSeqRef/);
});

test('createStaleRecoveryController handles failed refresh, manual recovery, duplicate prevention, and late async responses', async () => {
  let fetchCount = 0;
  let shouldFailFetch = false;

  const ctrl = createStaleRecoveryController({
    fetchLatest: async () => {
      fetchCount += 1;
      if (shouldFailFetch) {
        throw new ApiError('Network error', 503, {});
      }
      return { batch_id: 1, route_version: fetchCount + 1, current_stop_seq: 2 };
    },
  });

  await ctrl.refresh();
  assert.equal(ctrl.getState().route.route_version, 2);

  // Trigger 409 ROUTE_VERSION_CHANGED while fetchLatest fails -> staleRefreshFailed = true, codes cleared, mutations blocked
  ctrl.setCodes('0421', '8392');
  shouldFailFetch = true;
  let mutationCalls = 0;
  const staleRes = await ctrl.runMutation(async () => {
    mutationCalls += 1;
    throw new ApiError('Stale', 409, { code: 'ROUTE_VERSION_CHANGED' });
  });

  assert.equal(staleRes.stale, true);
  assert.equal(staleRes.refreshed, false);
  assert.equal(mutationCalls, 1); // No automatic replay
  assert.equal(ctrl.getState().staleRefreshFailed, true);
  assert.equal(ctrl.getState().route.route_version, 2); // Old route retained visibly
  assert.equal(ctrl.getState().pickupCode, '');
  assert.equal(ctrl.getState().deliveryPin, '');
  assert.match(ctrl.getState().error, /refreshing the latest route failed/i);

  // Subsequent mutations blocked while staleRefreshFailed = true
  const blockedRes = await ctrl.runMutation(async () => {
    mutationCalls += 1;
    return {};
  });
  assert.equal(blockedRes.blocked, true);
  assert.equal(mutationCalls, 1);

  // Manual refresh succeeds -> clears staleRefreshFailed and updates route_version
  shouldFailFetch = false;
  const recovered = await ctrl.refresh();
  assert.equal(recovered, true);
  assert.equal(ctrl.getState().staleRefreshFailed, false);
  assert.equal(ctrl.getState().route.route_version, 4);

  // Duplicate concurrent submission prevented while busy
  let resolveSlow;
  const slowPromise = ctrl.runMutation(() => new Promise((r) => {
    resolveSlow = r;
  }));
  const dupRes = await ctrl.runMutation(async () => ({}));
  assert.equal(dupRes.blocked, true);
  resolveSlow({ route: { batch_id: 1, route_version: 5 } });
  await slowPromise;
  assert.equal(ctrl.getState().route.route_version, 5);
});

test('deriveRouteStops supports 2-order, 3-order (6 stops), shared pickups, sparse sequences, and cancelled history', () => {
  // 3-order route (6 stops) with shared pickup restaurant and interleaved dropoffs
  const threeOrderRoute = {
    batch_id: 42,
    route_version: 3,
    current_stop_seq: 3,
    total_stops: 6,
    has_picked_up_order: true,
    stops: [
      { seq: 6, stop_type: 'DROPOFF', stop_status: 'pending', order_id: 103, location_name: 'Cust C' },
      { seq: 1, stop_type: 'PICKUP', stop_status: 'completed', order_id: 101, location_name: 'Shared Resto' },
      { seq: 4, stop_type: 'DROPOFF', stop_status: 'pending', order_id: 101, location_name: 'Cust A', destination_pin_is_approximate: true },
      { seq: 2, stop_type: 'PICKUP', stop_status: 'completed', order_id: 102, location_name: 'Shared Resto' },
      { seq: 3, stop_type: 'PICKUP', stop_status: 'arrived', order_id: 103, location_name: 'Resto 3', unbatch_eligible_at: '2026-12-08T13:10:00+08:00' },
      { seq: 5, stop_type: 'DROPOFF', stop_status: 'pending', order_id: 102, location_name: 'Cust B' },
    ],
  };

  const d3 = deriveRouteStops(threeOrderRoute);
  assert.equal(d3.stops.length, 6);
  assert.deepEqual(d3.stops.map((s) => s.seq), [1, 2, 3, 4, 5, 6]);
  assert.equal(d3.totalStops, 6);
  assert.equal(d3.activeStopIndex, 3);
  assert.equal(d3.currentStop.order_id, 103);
  assert.equal(d3.isPickupPhase, true);
  assert.equal(d3.isDropoffPhase, false);
  assert.equal(d3.hasPickedUpOrder, true);
  assert.equal(d3.isDestinationApproximate, false);

  // Sparse sequence after unbatching/cancellation ([1, 3, 4, 6]) with cancelled stop 1 history preserved
  const sparseRoute = {
    batch_id: 42,
    route_version: 4,
    current_stop_seq: 4,
    total_stops: 4,
    has_picked_up_order: true,
    stops: [
      { seq: 1, stop_type: 'PICKUP', stop_status: 'cancelled', order_id: 101 },
      { seq: 3, stop_type: 'PICKUP', stop_status: 'completed', order_id: 103 },
      { seq: 4, stop_type: 'DROPOFF', stop_status: 'current', order_id: 103, order_status: 'out_for_delivery', destination_pin_is_approximate: true },
      { seq: 6, stop_type: 'DROPOFF', stop_status: 'pending', order_id: 102, order_status: 'out_for_delivery' },
    ],
  };

  const ds = deriveRouteStops(sparseRoute);
  assert.equal(ds.activeStopIndex, 3);
  assert.equal(ds.currentStop.seq, 4);
  assert.equal(ds.isPickupPhase, false);
  assert.equal(ds.isDropoffPhase, true);
  assert.equal(ds.isDestinationApproximate, true);
});

test('isUnbatchEligible strictly enforces backend eligibility flags and timestamp boundary', () => {
  const stop = {
    seq: 2,
    stop_type: 'PICKUP',
    stop_status: 'arrived',
    order_id: 202,
    unbatch_eligible_at: '2026-12-08T13:10:00+08:00',
  };
  const eligibleMs = Date.parse('2026-12-08T13:10:00+08:00');

  assert.equal(isUnbatchEligible(stop, { current_stop_seq: 2, has_picked_up_order: false }, eligibleMs + 5000), false);
  assert.equal(isUnbatchEligible(stop, { current_stop_seq: 3, has_picked_up_order: true }, eligibleMs + 5000), false);
  assert.equal(isUnbatchEligible(stop, { current_stop_seq: 2, has_picked_up_order: true }, eligibleMs), false);
  assert.equal(isUnbatchEligible(stop, { current_stop_seq: 2, has_picked_up_order: true }, eligibleMs + 1), true);
  assert.equal(isUnbatchEligible({ ...stop, stop_type: 'DROPOFF' }, { current_stop_seq: 2, has_picked_up_order: true }, eligibleMs + 5000), false);
});

test('riderService.unbatchDelayed sends expected_route_version, order_id, and notes, and multi-stop UI removes hardcoded seq=1 calls', async () => {
  const requests = [];
  await withMockFetch((url, options) => {
    requests.push({
      url,
      method: (options.method || 'GET').toUpperCase(),
      body: options.body ? JSON.parse(options.body) : null,
    });
    return new Response(JSON.stringify({
      success: true,
      data: {
        detached_order_id: 202,
        route_version: 3,
        current_stop_seq: 3,
        route: { batch_id: 10, route_version: 3, current_stop_seq: 3, total_stops: 4, stops: [] },
      },
    }), { status: 200, headers: { 'Content-Type': 'application/json' } });
  }, async () => {
    const res = await riderService.unbatchDelayed(2, {
      orderId: 202,
      expectedRouteVersion: 2,
      notes: 'Long kitchen wait',
    });
    assert.equal(res.detached_order_id, 202);
    assert.equal(res.route_version, 3);
    assert.equal(requests.length, 1);
    assert.match(requests[0].url, /\/rider\/route\/stops\/2\/unbatch-delayed$/);
    assert.equal(requests[0].method, 'POST');
    assert.deepEqual(requests[0].body, {
      order_id: 202,
      expected_route_version: 2,
      notes: 'Long kitchen wait',
    });
  });

  const activePageSrc = await fs.readFile(new URL('../features/rider/pages/RiderActiveDeliveryPage.jsx', import.meta.url), 'utf8');
  const mapPageSrc = await fs.readFile(new URL('../features/rider/pages/RiderMapPage.jsx', import.meta.url), 'utf8');

  assert.doesNotMatch(activePageSrc, /arriveAtStop\(1\b/);
  assert.doesNotMatch(activePageSrc, /verifyPickup\(1\b/);
  assert.doesNotMatch(mapPageSrc, /arriveAtStop\(1\b/);
  assert.doesNotMatch(mapPageSrc, /verifyPickup\(1\b/);
  assert.match(activePageSrc, /Kitchen Delayed — Request Unbatch/);
  assert.match(activePageSrc, /Confirm Unbatch/);
  assert.match(activePageSrc, /isUnbatchEligible/);
});

test('rider emergency validation, paused state helpers, and reportBatchEmergency API handle optional GPS and errors', async () => {
  assert.deepEqual(
    EMERGENCY_TYPES.map((t) => t.value),
    ['breakdown', 'accident', 'medical', 'weather', 'security', 'other'],
  );

  assert.equal(validateEmergencyPayload({ type: 'invalid' }).valid, false);
  assert.equal(validateEmergencyPayload({ type: 'breakdown', notes: 'x'.repeat(501) }).valid, false);
  assert.equal(validateEmergencyPayload({ type: 'breakdown', latitude: 8.48 }).valid, false);
  assert.equal(validateEmergencyPayload({ type: 'breakdown', notes: 'Flat tire' }).valid, true);
  assert.equal(validateEmergencyPayload({ type: 'accident', latitude: 8.48, longitude: 124.63 }).valid, true);

  assert.equal(isBatchPausedEmergency({ batch_status: 'paused_emergency' }), true);
  assert.equal(isBatchPausedEmergency({ batch_status: 'in_progress' }), false);
  assert.equal(isBatchPausedEmergencyError(new ApiError('Paused', 409, { code: 'BATCH_PAUSED_EMERGENCY' })), true);

  const requests = [];
  await withMockFetch(async (url, options) => {
    requests.push({ url, method: options.method, body: JSON.parse(options.body) });
    return {
      ok: true,
      status: 200,
      json: async () => ({
        success: true,
        data: { batch_id: 77, batch_status: 'paused_emergency', availability_status: 'temporarily_unavailable' },
      }),
    };
  }, async () => {
    // GPS denied/unavailable -> omits coordinates safely
    const res1 = await riderService.reportBatchEmergency(77, { type: 'breakdown', notes: 'Chain snapped' });
    assert.equal(res1.batch_status, 'paused_emergency');
    assert.deepEqual(requests[0].body, { type: 'breakdown', notes: 'Chain snapped' });

    // Paired coordinates included when available
    await riderService.reportBatchEmergency(77, { type: 'medical', latitude: 8.481, longitude: 124.636 });
    assert.deepEqual(requests[1].body, { type: 'medical', latitude: 8.481, longitude: 124.636 });
  });

  const activePageSrc = await fs.readFile(new URL('../features/rider/pages/RiderActiveDeliveryPage.jsx', import.meta.url), 'utf8');
  assert.match(activePageSrc, /Report an Emergency/);
  assert.match(activePageSrc, /Confirm Emergency Pause/);
  assert.match(activePageSrc, /Batch paused for emergency:/);
  assert.match(activePageSrc, /isBatchPausedEmergency/);
  assert.doesNotMatch(activePageSrc, /Resume Batch/i);

  const mapPageSrc = await fs.readFile(new URL('../features/rider/pages/RiderMapPage.jsx', import.meta.url), 'utf8');
  assert.match(mapPageSrc, /isBatchPausedEmergency/);
  assert.match(mapPageSrc, /isBatchPausedEmergencyError/);
  assert.match(mapPageSrc, /Batch paused for emergency:/);
  assert.match(mapPageSrc, /isPausedEmergency/);
  assert.doesNotMatch(mapPageSrc, /Resume Batch/i);
});
