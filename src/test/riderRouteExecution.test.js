import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import test from 'node:test';
import {
  createStaleRecoveryController,
  deriveRouteStops,
  extractRouteErrorMessage,
  isFourDigitCode,
  isRouteVersionChangedError,
  sanitizeFourDigitInput,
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
