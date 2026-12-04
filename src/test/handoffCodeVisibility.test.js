import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import path from 'node:path';
import test from 'node:test';
import { createServer } from 'vite';
import {
  createOrderDetailRefreshGuard,
  getVisibleDeliveryPin,
  getVisiblePickupCode,
  isDeliveryPinHandoffStage,
  isPickupCodeHandoffStage,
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

test('getVisiblePickupCode enforces delivery + accepted/preparing/ready + 4-digit format without placeholders', () => {
  assert.equal(getVisiblePickupCode({ fulfillment: 'delivery', status: 'ready', pickupCode: '0421' }), '0421');
  assert.equal(getVisiblePickupCode({ fulfillment: 'delivery', status: 'accepted', pickupCode: '1234' }), '1234');
  assert.equal(getVisiblePickupCode({ fulfillment: 'delivery', status: 'preparing', pickupCode: '5678' }), '5678');

  assert.equal(getVisiblePickupCode({ fulfillment: 'pickup', status: 'ready', pickupCode: '0421' }), null);
  assert.equal(getVisiblePickupCode({ fulfillment: 'dine_in', status: 'ready', pickupCode: '0421' }), null);
  assert.equal(getVisiblePickupCode({ fulfillment: 'delivery', status: 'out_for_delivery', pickupCode: '0421' }), null);
  assert.equal(getVisiblePickupCode({ fulfillment: 'delivery', status: 'delivered', pickupCode: '0421' }), null);
  assert.equal(getVisiblePickupCode({ fulfillment: 'delivery', status: 'cancelled', pickupCode: '0421' }), null);
  assert.equal(getVisiblePickupCode({ fulfillment: 'delivery', status: 'failed', pickupCode: '0421' }), null);
  assert.equal(getVisiblePickupCode({ fulfillment: 'delivery', status: 'ready', pickupCode: '----' }), null);
  assert.equal(getVisiblePickupCode({ fulfillment: 'delivery', status: 'ready', pickupCode: null }), null);

  assert.equal(isPickupCodeHandoffStage({ fulfillment: 'delivery', status: 'ready' }), true);
  assert.equal(isPickupCodeHandoffStage({ fulfillment: 'delivery', status: 'delivered' }), false);
});

test('getVisibleDeliveryPin enforces delivery + out_for_delivery/arrived + 4-digit format without placeholders', () => {
  assert.equal(getVisibleDeliveryPin({ fulfillment: 'delivery', deliveryPin: '0098' }, 'out_for_delivery'), '0098');
  assert.equal(getVisibleDeliveryPin({ fulfillment: 'delivery', deliveryPin: '8392' }, 'arrived'), '8392');

  assert.equal(getVisibleDeliveryPin({ fulfillment: 'delivery', deliveryPin: '8392' }, 'ready'), null);
  assert.equal(getVisibleDeliveryPin({ fulfillment: 'delivery', deliveryPin: '8392' }, 'customer_reached'), null);
  assert.equal(getVisibleDeliveryPin({ fulfillment: 'delivery', deliveryPin: '8392' }, 'delivered'), null);
  assert.equal(getVisibleDeliveryPin({ fulfillment: 'delivery', deliveryPin: '8392' }, 'cancelled'), null);
  assert.equal(getVisibleDeliveryPin({ fulfillment: 'delivery', deliveryPin: '8392' }, 'failed'), null);
  assert.equal(getVisibleDeliveryPin({ fulfillment: 'pickup', deliveryPin: '8392' }, 'out_for_delivery'), null);
  assert.equal(getVisibleDeliveryPin({ fulfillment: 'delivery', deliveryPin: 'abcd' }, 'arrived'), null);

  assert.equal(isDeliveryPinHandoffStage('delivery', 'out_for_delivery'), true);
  assert.equal(isDeliveryPinHandoffStage('delivery', 'customer_reached'), false);
});

test('ownerService normalizes pickupCode and pickupArrivedAt from backend and clears on terminal status', async () => {
  const server = await createServer({
    configFile: false,
    root: ROOT_DIR,
    server: { middlewareMode: true },
    appType: 'custom',
    optimizeDeps: { noDiscovery: true },
  });

  try {
    const { default: ownerService } = await server.ssrLoadModule('/src/services/ownerService.js');
    await withMockFetch((url) => {
      if (url.includes('/restaurant/orders/77')) {
        return new Response(JSON.stringify({
          success: true,
          data: {
            order: {
              order_id: 77,
              order_reference: 'SALO-77',
              fulfillment: 'delivery',
              order_status: 'ready',
              pickup_code: '0421',
              pickup_arrived_at: '2026-12-02T14:00:00+08:00',
              ready_at: '2026-12-02T13:55:00+08:00',
            },
          },
        }), { status: 200, headers: { 'Content-Type': 'application/json' } });
      }
      return new Response(JSON.stringify({ success: false, message: 'Server error' }), { status: 500 });
    }, async () => {
      const order = await ownerService.fetchRestaurantOrderDetail(77);
      assert.equal(order.pickupCode, '0421');
      assert.equal(order.pickupArrivedAt, '2026-12-02T14:00:00+08:00');
      assert.equal(getVisiblePickupCode(order), '0421');

      await assert.rejects(() => ownerService.fetchRestaurantOrderDetail(999), (err) => err.status === 500);
    });
  } finally {
    await server.close();
  }
});

test('OwnerOrdersPage and OrderDetailPage integrate handoff codes securely without storage or console leaks', async () => {
  const [ownerSrc, detailSrc] = await Promise.all([
    fs.readFile(new URL('../features/restaurant/pages/OwnerOrdersPage.jsx', import.meta.url), 'utf8'),
    fs.readFile(new URL('../features/customer/pages/OrderDetailPage.jsx', import.meta.url), 'utf8'),
  ]);

  assert.match(ownerSrc, /getVisiblePickupCode/);
  assert.match(ownerSrc, /pickupArrivedAt/);
  assert.match(ownerSrc, /Pickup code is not currently available/);
  assert.doesNotMatch(ownerSrc, /deliveryPin|delivery_pin/);
  assert.doesNotMatch(ownerSrc, /localStorage|sessionStorage|console\.log/);

  assert.match(detailSrc, /getVisibleDeliveryPin/);
  assert.match(detailSrc, /deliveryPin:\s*raw\.delivery_pin\s*\?\?\s*null/);
  assert.match(detailSrc, /Delivery PIN is not currently available/);
  assert.match(detailSrc, /deliveryPin:\s*terminalOrReached\s*\?\s*null/);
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
      ...(terminalOrReached ? { deliveryPin: null } : {}),
    };
  };

  const applyWsCancelled = () => {
    guard.invalidatePending();
    state = {
      ...state,
      overallStatus: 'cancelled',
      deliveryPin: null,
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

test('delayed out_for_delivery refresh does not restore deliveryPin after delivered WS event', async () => {
  const harness = createRefreshHarness({
    id: 101,
    overallStatus: 'out_for_delivery',
    deliveryPin: '4829',
  });
  const delayedFetch = createDeferred();
  const pending = harness.startRefresh(101, delayedFetch.promise);

  harness.applyWsStatus('delivered');
  assert.equal(harness.getState().overallStatus, 'delivered');
  assert.equal(harness.getState().deliveryPin, null);

  delayedFetch.resolve({
    id: 101,
    overallStatus: 'out_for_delivery',
    deliveryPin: '4829',
  });
  const applied = await pending;
  assert.equal(applied, false);
  assert.equal(harness.getState().overallStatus, 'delivered');
  assert.equal(harness.getState().deliveryPin, null);
});

test('delayed refresh does not restore deliveryPin after cancelled WS event', async () => {
  const harness = createRefreshHarness({
    id: 102,
    overallStatus: 'out_for_delivery',
    deliveryPin: '7741',
  });
  const delayedFetch = createDeferred();
  const pending = harness.startRefresh(102, delayedFetch.promise);

  harness.applyWsCancelled();
  assert.equal(harness.getState().overallStatus, 'cancelled');
  assert.equal(harness.getState().deliveryPin, null);

  delayedFetch.resolve({
    id: 102,
    overallStatus: 'out_for_delivery',
    deliveryPin: '7741',
  });
  const applied = await pending;
  assert.equal(applied, false);
  assert.equal(harness.getState().overallStatus, 'cancelled');
  assert.equal(harness.getState().deliveryPin, null);
});

test('delayed refresh does not restore deliveryPin after customer_reached WS event', async () => {
  const harness = createRefreshHarness({
    id: 103,
    overallStatus: 'out_for_delivery',
    deliveryPin: '1290',
  });
  const delayedFetch = createDeferred();
  const pending = harness.startRefresh(103, delayedFetch.promise);

  harness.applyWsStatus('customer_reached');
  assert.equal(harness.getState().overallStatus, 'customer_reached');
  assert.equal(harness.getState().deliveryPin, null);

  delayedFetch.resolve({
    id: 103,
    overallStatus: 'out_for_delivery',
    deliveryPin: '1290',
  });
  const applied = await pending;
  assert.equal(applied, false);
  assert.equal(harness.getState().overallStatus, 'customer_reached');
  assert.equal(harness.getState().deliveryPin, null);
});

test('switching order IDs prevents delayed response for order A from overwriting order B', async () => {
  const guard = createOrderDetailRefreshGuard();
  let state = { id: 10, overallStatus: 'preparing', deliveryPin: null };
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

  fetchB.resolve({ id: 20, overallStatus: 'out_for_delivery', deliveryPin: '9988' });
  const mappedB = await fetchB.promise;
  assert.equal(guard.isCurrent(seqB, '20'), true);
  guard.setActiveOrderId(mappedB.id);
  state = mappedB;

  fetchA.resolve({ id: 10, overallStatus: 'out_for_delivery', deliveryPin: '1122' });
  const mappedA = await fetchA.promise;
  assert.equal(guard.isCurrent(seqA, '10'), false);
  assert.equal(guard.shouldApply(seqA, 10), false);
  if (guard.isCurrent(seqA, '10')) {
    state = mappedA;
  }

  assert.equal(state.id, 20);
  assert.equal(state.deliveryPin, '9988');
});

test('older refresh completing after newer refresh is ignored', async () => {
  const harness = createRefreshHarness({
    id: 105,
    overallStatus: 'preparing',
    deliveryPin: null,
  });
  const olderFetch = createDeferred();
  const newerFetch = createDeferred();

  const olderPromise = harness.startRefresh(105, olderFetch.promise);
  const newerPromise = harness.startRefresh(105, newerFetch.promise);

  newerFetch.resolve({
    id: 105,
    overallStatus: 'out_for_delivery',
    deliveryPin: '6543',
  });
  assert.equal(await newerPromise, true);
  assert.equal(harness.getState().overallStatus, 'out_for_delivery');
  assert.equal(harness.getState().deliveryPin, '6543');

  olderFetch.resolve({
    id: 105,
    overallStatus: 'preparing',
    deliveryPin: null,
  });
  assert.equal(await olderPromise, false);
  assert.equal(harness.getState().overallStatus, 'out_for_delivery');
  assert.equal(harness.getState().deliveryPin, '6543');
});

test('unmount while refresh is pending ignores late response', async () => {
  const harness = createRefreshHarness({
    id: 106,
    overallStatus: 'preparing',
    deliveryPin: null,
  });
  const delayedFetch = createDeferred();
  const pending = harness.startRefresh(106, delayedFetch.promise);

  harness.guard.unmount();
  delayedFetch.resolve({
    id: 106,
    overallStatus: 'out_for_delivery',
    deliveryPin: '3344',
  });
  const applied = await pending;
  assert.equal(applied, false);
  assert.equal(harness.getState().overallStatus, 'preparing');
  assert.equal(harness.getState().deliveryPin, null);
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
    deliveryPin: null,
  });
  const validFetch = createDeferred();
  const pending = harness.startRefresh(107, validFetch.promise);

  validFetch.resolve({
    id: 107,
    overallStatus: 'out_for_delivery',
    deliveryPin: '5150',
  });
  const applied = await pending;
  assert.equal(applied, true);
  assert.equal(harness.getState().overallStatus, 'out_for_delivery');
  assert.equal(harness.getState().deliveryPin, '5150');
});

test('later legitimate refresh after invalidation is not blocked', async () => {
  const harness = createRefreshHarness({
    id: 108,
    overallStatus: 'out_for_delivery',
    deliveryPin: '8080',
  });
  const staleFetch = createDeferred();
  const stalePending = harness.startRefresh(108, staleFetch.promise);

  // Invalidate pending (e.g., terminal event), then switch to a new non-terminal order
  harness.applyWsStatus('delivered');
  staleFetch.resolve({
    id: 108,
    overallStatus: 'out_for_delivery',
    deliveryPin: '8080',
  });
  assert.equal(await stalePending, false);

  // Subsequent legitimate refresh for another active order succeeds
  harness.guard.beginOrderContext('109');
  harness.guard.setActiveOrderId(109);
  harness.setState({
    id: 109,
    overallStatus: 'preparing',
    deliveryPin: null,
  });
  const nextFetch = createDeferred();
  const nextPending = harness.startRefresh(109, nextFetch.promise);
  nextFetch.resolve({
    id: 109,
    overallStatus: 'out_for_delivery',
    deliveryPin: '2468',
  });
  assert.equal(await nextPending, true);
  assert.equal(harness.getState().overallStatus, 'out_for_delivery');
  assert.equal(harness.getState().deliveryPin, '2468');
});
