import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import path from 'node:path';
import test from 'node:test';
import { createServer } from 'vite';
import {
  createOrderDetailRefreshGuard,
  isTerminalOrReachedOrderStatus,
} from '../utils/handoffCodeVisibility.js';

const ROOT_DIR = path.resolve(import.meta.dirname, '../..');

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

test('ownerService normalizes handoff timestamps and sends restaurant confirmation', async () => {
  const server = await createServer({
    configFile: false,
    root: ROOT_DIR,
    server: { middlewareMode: true },
    appType: 'custom',
    optimizeDeps: { noDiscovery: true },
  });

  try {
    const { default: ownerService } = await server.ssrLoadModule('/src/services/ownerService.js');
    const requests = [];
    await withMockFetch((url, options) => {
      requests.push({ url, method: options.method });
      if (url.includes('/confirm-pickup-handoff')) {
        return new Response(JSON.stringify({
          success: true,
          data: { handoff_status: 'waiting_for_rider', order: { order_id: 77 } },
        }), { status: 200, headers: { 'Content-Type': 'application/json' } });
      }
      if (url.includes('/restaurant/orders/77')) {
        return new Response(JSON.stringify({
          success: true,
          data: {
            order: {
              order_id: 77,
              order_reference: 'SALO-77',
              fulfillment: 'delivery',
              order_status: 'ready',
              pickup_arrived_at: '2026-12-02T14:00:00+08:00',
              rider_pickup_confirmed_at: '2026-12-02T14:01:00+08:00',
              restaurant_handoff_confirmed_at: null,
              ready_at: '2026-12-02T13:55:00+08:00',
            },
          },
        }), { status: 200, headers: { 'Content-Type': 'application/json' } });
      }
      return new Response(JSON.stringify({ success: false, message: 'Server error' }), { status: 500 });
    }, async () => {
      const order = await ownerService.fetchRestaurantOrderDetail(77);
      assert.equal(order.pickupArrivedAt, '2026-12-02T14:00:00+08:00');
      assert.equal(order.riderPickupConfirmedAt, '2026-12-02T14:01:00+08:00');
      assert.equal(order.restaurantHandoffConfirmedAt, null);

      const handoff = await ownerService.confirmPickupHandoff(77, 12);
      assert.equal(handoff.handoffStatus, 'waiting_for_rider');
      assert.equal(handoff.order.id, 77);
      const handoffRequest = requests.find((request) => request.url.includes('/confirm-pickup-handoff'));
      assert.equal(handoffRequest.method, 'POST');
      assert.match(handoffRequest.url, /\/restaurant\/orders\/77\/confirm-pickup-handoff\?restaurant_id=12$/);

      await assert.rejects(() => ownerService.fetchRestaurantOrderDetail(999), (err) => err.status === 500);
    });
  } finally {
    await server.close();
  }
});

test('OwnerOrdersPage and OrderDetailPage integrate pickup handoff without exposing delivery PINs', async () => {
  const [ownerSrc, detailSrc] = await Promise.all([
    fs.readFile(new URL('../features/restaurant/pages/OwnerOrdersPage.jsx', import.meta.url), 'utf8'),
    fs.readFile(new URL('../features/customer/pages/OrderDetailPage.jsx', import.meta.url), 'utf8'),
  ]);

  assert.match(ownerSrc, /confirmPickupHandoff/);
  assert.match(ownerSrc, /Confirm handoff to rider/);
  assert.match(ownerSrc, /pickupArrivedAt/);
  assert.match(ownerSrc, /riderPickupConfirmedAt/);
  assert.match(ownerSrc, /restaurantHandoffConfirmedAt/);
  assert.doesNotMatch(ownerSrc, /pickupCode|pickup_code/);
  assert.doesNotMatch(ownerSrc, /deliveryPin|delivery_pin/);
  assert.doesNotMatch(ownerSrc, /localStorage|sessionStorage|console\.log/);

  assert.doesNotMatch(detailSrc, /deliveryPin|delivery_pin|Delivery PIN/);
  assert.match(detailSrc, /createOrderDetailRefreshGuard/);
  assert.match(detailSrc, /invalidatePending/);
  assert.match(detailSrc, /shouldApply/);
  assert.match(detailSrc, /setOrder\(null\)/);
});

function createDeferred() {
  let resolve;
  let reject;
  const promise = new Promise((res, rej) => {
    resolve = res;
    reject = rej;
  });
  return { promise, resolve, reject };
}

function createRefreshHarness(initialOrder) {
  const guard = createOrderDetailRefreshGuard();
  let state = initialOrder;
  guard.beginOrderContext(String(initialOrder.id));
  guard.setActiveOrderId(initialOrder.id);

  const startRefresh = async (orderId, deferredPromise) => {
    const reqSeq = guard.beginFetch();
    const mapped = await deferredPromise;
    if (!guard.shouldApply(reqSeq, orderId)) {
      return false;
    }
    state = guard.resolveOrderUpdate(state, mapped);
    return true;
  };

  const applyWsStatus = (nextStatus) => {
    const terminalOrReached = isTerminalOrReachedOrderStatus(nextStatus);
    if (terminalOrReached) {
      guard.invalidatePending();
    }
    state = {
      ...state,
      overallStatus: nextStatus,
    };
  };

  const applyWsCancelled = () => {
    guard.invalidatePending();
    state = {
      ...state,
      overallStatus: 'cancelled',
    };
  };

  return {
    guard,
    getState: () => state,
    setState: (next) => {
      state = next;
    },
    startRefresh,
    applyWsStatus,
    applyWsCancelled,
  };
}

test('delayed out_for_delivery refresh does not restore stale status after delivered WS event', async () => {
  const harness = createRefreshHarness({
    id: 101,
    overallStatus: 'out_for_delivery',
  });
  const delayedFetch = createDeferred();
  const pending = harness.startRefresh(101, delayedFetch.promise);

  harness.applyWsStatus('delivered');
  assert.equal(harness.getState().overallStatus, 'delivered');

  delayedFetch.resolve({
    id: 101,
    overallStatus: 'out_for_delivery',
  });
  const applied = await pending;
  assert.equal(applied, false);
  assert.equal(harness.getState().overallStatus, 'delivered');
});

test('delayed refresh does not restore stale status after cancelled WS event', async () => {
  const harness = createRefreshHarness({
    id: 102,
    overallStatus: 'out_for_delivery',
  });
  const delayedFetch = createDeferred();
  const pending = harness.startRefresh(102, delayedFetch.promise);

  harness.applyWsCancelled();
  assert.equal(harness.getState().overallStatus, 'cancelled');

  delayedFetch.resolve({
    id: 102,
    overallStatus: 'out_for_delivery',
  });
  const applied = await pending;
  assert.equal(applied, false);
  assert.equal(harness.getState().overallStatus, 'cancelled');
});

test('delayed refresh does not restore stale status after customer_reached WS event', async () => {
  const harness = createRefreshHarness({
    id: 103,
    overallStatus: 'out_for_delivery',
  });
  const delayedFetch = createDeferred();
  const pending = harness.startRefresh(103, delayedFetch.promise);

  harness.applyWsStatus('customer_reached');
  assert.equal(harness.getState().overallStatus, 'customer_reached');

  delayedFetch.resolve({
    id: 103,
    overallStatus: 'out_for_delivery',
  });
  const applied = await pending;
  assert.equal(applied, false);
  assert.equal(harness.getState().overallStatus, 'customer_reached');
});

test('switching order IDs prevents delayed response for order A from overwriting order B', async () => {
  const guard = createOrderDetailRefreshGuard();
  let state = { id: 10, overallStatus: 'preparing' };
  assert.equal(state.id, 10);

  guard.beginOrderContext('10');
  const seqA = guard.beginFetch();
  const fetchA = createDeferred();

  // Switch to order B before A resolves
  guard.beginOrderContext('20');
  state = null;
  assert.equal(state, null);
  const seqB = guard.beginFetch();
  const fetchB = createDeferred();

  fetchB.resolve({ id: 20, overallStatus: 'out_for_delivery' });
  const mappedB = await fetchB.promise;
  assert.equal(guard.isCurrent(seqB, '20'), true);
  guard.setActiveOrderId(mappedB.id);
  state = mappedB;

  fetchA.resolve({ id: 10, overallStatus: 'out_for_delivery' });
  const mappedA = await fetchA.promise;
  assert.equal(guard.isCurrent(seqA, '10'), false);
  assert.equal(guard.shouldApply(seqA, 10), false);
  if (guard.isCurrent(seqA, '10')) {
    state = mappedA;
  }

  assert.equal(state.id, 20);
});

test('older refresh completing after newer refresh is ignored', async () => {
  const harness = createRefreshHarness({
    id: 105,
    overallStatus: 'preparing',
  });
  const olderFetch = createDeferred();
  const newerFetch = createDeferred();

  const olderPromise = harness.startRefresh(105, olderFetch.promise);
  const newerPromise = harness.startRefresh(105, newerFetch.promise);

  newerFetch.resolve({
    id: 105,
    overallStatus: 'out_for_delivery',
  });
  assert.equal(await newerPromise, true);
  assert.equal(harness.getState().overallStatus, 'out_for_delivery');

  olderFetch.resolve({
    id: 105,
    overallStatus: 'preparing',
  });
  assert.equal(await olderPromise, false);
  assert.equal(harness.getState().overallStatus, 'out_for_delivery');
});

test('unmount while refresh is pending ignores late response', async () => {
  const harness = createRefreshHarness({
    id: 106,
    overallStatus: 'preparing',
  });
  const delayedFetch = createDeferred();
  const pending = harness.startRefresh(106, delayedFetch.promise);

  harness.guard.unmount();
  delayedFetch.resolve({
    id: 106,
    overallStatus: 'out_for_delivery',
  });
  const applied = await pending;
  assert.equal(applied, false);
  assert.equal(harness.getState().overallStatus, 'preparing');
});

test('refresh guard accepts a new effect setup after a StrictMode cleanup cycle', () => {
  const guard = createOrderDetailRefreshGuard();
  const firstSequence = guard.beginOrderContext('3');
  assert.equal(guard.isCurrent(firstSequence, '3'), true);

  guard.unmount();
  assert.equal(guard.isCurrent(firstSequence, '3'), false);

  guard.mount();
  const nextSequence = guard.beginOrderContext('3');
  assert.equal(guard.isCurrent(nextSequence, '3'), true);
});

test('normal refresh updates a valid non-terminal order', async () => {
  const harness = createRefreshHarness({
    id: 107,
    overallStatus: 'ready_for_pickup',
  });
  const validFetch = createDeferred();
  const pending = harness.startRefresh(107, validFetch.promise);

  validFetch.resolve({
    id: 107,
    overallStatus: 'out_for_delivery',
  });
  const applied = await pending;
  assert.equal(applied, true);
  assert.equal(harness.getState().overallStatus, 'out_for_delivery');
});

test('later legitimate refresh after invalidation is not blocked', async () => {
  const harness = createRefreshHarness({
    id: 108,
    overallStatus: 'out_for_delivery',
  });
  const staleFetch = createDeferred();
  const stalePending = harness.startRefresh(108, staleFetch.promise);

  // Invalidate pending (e.g., terminal event), then switch to a new non-terminal order
  harness.applyWsStatus('delivered');
  staleFetch.resolve({
    id: 108,
    overallStatus: 'out_for_delivery',
  });
  assert.equal(await stalePending, false);

  // Subsequent legitimate refresh for another active order succeeds
  harness.guard.beginOrderContext('109');
  harness.guard.setActiveOrderId(109);
  harness.setState({
    id: 109,
    overallStatus: 'preparing',
  });
  const nextFetch = createDeferred();
  const nextPending = harness.startRefresh(109, nextFetch.promise);
  nextFetch.resolve({
    id: 109,
    overallStatus: 'out_for_delivery',
  });
  assert.equal(await nextPending, true);
  assert.equal(harness.getState().overallStatus, 'out_for_delivery');
});
