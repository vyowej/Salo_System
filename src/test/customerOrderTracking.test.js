import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import { createServer } from 'vite';
import {
  buildCustomerSafeMapInput,
  buildCustomerTrackingSummary,
  formatEtaLocalTime,
  formatStopsAheadLabel,
} from '../features/customer/utils/trackingDisplay.js';
import { buildRiderMapState } from '../features/rider/utils/riderMapData.js';
import { getRiderDeliveryStatus } from '../features/rider/utils/riderDeliveryStatus.js';

const ROOT_DIR = fileURLToPath(new URL('../../', import.meta.url));

test('customerService.getCustomerOrderTracking calls /customer/orders/{id}/tracking and returns tracking payload', async () => {
  const server = await createServer({
    configFile: false,
    root: ROOT_DIR,
    server: { middlewareMode: true },
    appType: 'custom',
    logLevel: 'silent',
  });

  const previousFetch = globalThis.fetch;
  const calls = [];

  try {
    const { default: customerService } = await server.ssrLoadModule('/src/services/customerService.js');

    globalThis.fetch = async (url, init = {}) => {
      calls.push({ url, method: init.method || 'GET' });
      if (url.endsWith('/customer/orders/77/tracking')) {
        return new Response(
          JSON.stringify({
            success: true,
            data: {
              order_id: 77,
              order_reference: 'ORD-077',
              order_status: 'out_for_delivery',
              order_type: 'delivery',
              pickup: {
                restaurant_id: 5,
                restaurant_name: 'Casa Salo',
                address: '123 Main St',
                latitude: 14.6,
                longitude: 121.0,
              },
              dropoff: {
                recipient_name: 'Juan',
                address: '456 Side St',
                latitude: 14.61,
                longitude: 121.01,
                notes: 'Gate 2',
              },
              delivery: {
                delivery_id: 12,
                status: 'picked_up',
              },
              rider: {
                name: 'Pedro Santos',
                vehicle_type: 'motorcycle',
                plate_number: 'ABC-123',
              },
              rider_location: {
                latitude: 14.605,
                longitude: 121.005,
                recorded_at: '2026-11-18T14:00:00+00:00',
                age_seconds: 10,
                is_stale: false,
              },
            },
          }),
          { status: 200, headers: { 'Content-Type': 'application/json' } },
        );
      }

      return new Response(
        JSON.stringify({ success: false, message: 'Order not found.' }),
        { status: 404, headers: { 'Content-Type': 'application/json' } },
      );
    };

    const tracking = await customerService.getCustomerOrderTracking(77);
    assert.equal(calls.length, 1);
    assert.equal(calls[0].method, 'GET');
    assert.ok(calls[0].url.endsWith('/customer/orders/77/tracking'));
    assert.equal(tracking.order_id, 77);
    assert.equal(tracking.delivery.status, 'picked_up');
    assert.equal(tracking.rider.name, 'Pedro Santos');
    assert.equal(tracking.rider_location.is_stale, false);

    await assert.rejects(
      () => customerService.getCustomerOrderTracking(999),
      (err) => err?.status === 404 && /Order not found/i.test(err.message),
    );
  } finally {
    globalThis.fetch = previousFetch;
    await server.close();
  }
});

test('OrderDetailPage integrates getCustomerOrderTracking with loading, empty, and error states', async () => {
  const source = await fs.readFile(
    new URL('../features/customer/pages/OrderDetailPage.jsx', import.meta.url),
    'utf8',
  );

  assert.match(source, /getCustomerOrderTracking/);
  assert.match(source, /trackingLoading/);
  assert.match(source, /trackingError/);
  assert.match(source, /tracking\?\.rider_location/);
  assert.match(source, /buildCustomerTrackingSummary/);
  assert.match(source, /buildCustomerSafeMapInput/);
  assert.match(source, /!trackingSummary\.isMasked/);
  assert.match(source, /getRiderDeliveryStatus/);
  assert.match(source, /setInterval\(refreshTracking, 8000\)/);
  assert.match(source, /<CustomerLayout fullScreen=\{showLiveDeliveryMap\}>/);
  assert.match(source, /customer-track-map-simulation/);
  assert.match(source, /customer-track-route-overlay/);
  assert.match(source, /customer-track-route-stop is-pickup/);
  assert.match(source, /customer-track-route-stop is-dropoff/);
});

test('customer and rider tracking share the same readable delivery-stage statuses', () => {
  assert.deepEqual(getRiderDeliveryStatus('ready', 'accepted'), {
    variant: 'warning',
    label: 'Heading to pickup',
  });
  assert.deepEqual(getRiderDeliveryStatus('out_for_delivery', 'picked_up'), {
    variant: 'info',
    label: 'Out for delivery',
  });
  assert.deepEqual(getRiderDeliveryStatus('out_for_delivery', 'accepted'), {
    variant: 'info',
    label: 'Out for delivery',
  });
  assert.deepEqual(getRiderDeliveryStatus('arrived', 'picked_up'), {
    variant: 'info',
    label: 'Arrived',
  });
  assert.deepEqual(getRiderDeliveryStatus('customer_reached', 'picked_up'), {
    variant: 'success',
    label: 'Customer reached',
  });
  assert.deepEqual(getRiderDeliveryStatus('delivered', 'delivered'), {
    variant: 'success',
    label: 'Delivered',
  });
  assert.deepEqual(getRiderDeliveryStatus('cancelled', 'cancelled'), {
    variant: 'error',
    label: 'Cancelled',
  });
  assert.deepEqual(getRiderDeliveryStatus('failed', 'failed'), {
    variant: 'error',
    label: 'Delivery failed',
  });
  assert.deepEqual(getRiderDeliveryStatus('ready', 'pending_assignment'), {
    variant: 'warning',
    label: 'Finding a rider',
  });
});

test('R5 6C-1: ETA display formats valid timestamps and avoids fabricating null ETAs', () => {
  const formatted = formatEtaLocalTime('2026-12-08T19:45:00+08:00', 'en-US');
  assert.ok(formatted && formatted.length > 0);

  const withEta = buildCustomerTrackingSummary({
    batch_status: 'in_progress',
    eta_at: '2026-12-08T19:45:00+08:00',
    stops_ahead_count: 1,
    rider_location_masked: false,
    delivery: { delivery_id: 10, status: 'picked_up' },
    rider_location: { latitude: 8.48, longitude: 124.64, is_stale: false },
  }, 'en-US');
  assert.match(withEta.etaNotice, /^Estimated arrival: ~/);

  const nullEta = buildCustomerTrackingSummary({
    batch_status: 'in_progress',
    eta_at: null,
    stops_ahead_count: 0,
    rider_location_masked: false,
    delivery: { delivery_id: 10, status: 'picked_up' },
    rider_location: null,
  });
  assert.equal(nullEta.etaFormatted, null);
  assert.equal(nullEta.etaNotice, 'Estimated arrival will appear once live GPS updates.');
});

test('R5 6C-1: stops-ahead wording covers singular, plural, zero, and unassigned batch', () => {
  assert.equal(formatStopsAheadLabel({ batch_status: 'in_progress', stops_ahead_count: 1 }), '1 stop before yours');
  assert.equal(formatStopsAheadLabel({ batch_status: 'accepted', stops_ahead_count: 2 }), '2 stops before yours');
  assert.equal(formatStopsAheadLabel({ batch_status: 'in_progress', stops_ahead_count: 0 }), 'Your delivery is next');
  assert.equal(formatStopsAheadLabel({ batch_status: null, stops_ahead_count: 0 }), null);
});

test('R5 6C-1: emergency pause suppresses ETA and shows calm pause notice', () => {
  const paused = buildCustomerTrackingSummary({
    batch_status: 'paused_emergency',
    eta_at: '2026-12-08T19:45:00+08:00',
    stops_ahead_count: 1,
    rider_location_masked: true,
    delivery: { delivery_id: 10, status: 'picked_up' },
    rider_location: null,
  });

  assert.equal(paused.isPausedEmergency, true);
  assert.equal(paused.etaFormatted, null);
  assert.equal(paused.statusBadge, 'Route paused');
  assert.match(paused.etaNotice, /temporarily paused/i);
  assert.equal(paused.stopsAheadLabel, null);
});

test('R5 6C-1: masked and null GPS hide rider marker and coordinate chip, while unmasked preserves marker', () => {
  const basePayload = {
    pickup: { restaurant_name: 'Casa Salo', address: 'Main St', latitude: 8.481, longitude: 124.636 },
    dropoff: { recipient_name: 'Juan', address: 'Side St', latitude: 8.49, longitude: 124.645 },
    delivery: { delivery_id: 10, status: 'picked_up' },
    batch_status: 'in_progress',
    stops_ahead_count: 1,
  };

  // Masked even if stale coords were somehow present
  const maskedInput = buildCustomerSafeMapInput({
    ...basePayload,
    rider_location_masked: true,
    rider_location: { latitude: 8.485, longitude: 124.64, is_stale: false },
  }, { lat: 8.485, lng: 124.64 });
  assert.equal(maskedInput.riderLocation, null);
  assert.equal(maskedInput.simulatedPosition, null);
  assert.equal(maskedInput.showCoordsChip, false);
  const maskedMap = buildRiderMapState(maskedInput);
  assert.equal(maskedMap.riderMarker, null);

  // Null GPS clears marker and chip
  const nullInput = buildCustomerSafeMapInput({
    ...basePayload,
    rider_location_masked: false,
    rider_location: null,
  });
  assert.equal(nullInput.riderLocation, null);
  assert.equal(nullInput.showCoordsChip, false);
  assert.equal(buildRiderMapState(nullInput).riderMarker, null);

  // Unmasked valid GPS preserves marker and chip
  const unmaskedInput = buildCustomerSafeMapInput({
    ...basePayload,
    rider_location_masked: false,
    stops_ahead_count: 0,
    rider_location: { latitude: 8.485, longitude: 124.64, is_stale: false },
  });
  assert.equal(unmaskedInput.showCoordsChip, true);
  const unmaskedMap = buildRiderMapState(unmaskedInput);
  assert.equal(unmaskedMap.riderMarker.lat, 8.485);
  assert.equal(unmaskedMap.riderMarker.lng, 124.64);
});
