import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const projectRoot = path.resolve(__dirname, '../..');

test('riderService.updateAvailability sends zone_city_id and stop_after_current_trip when provided', async () => {
  const originalFetch = globalThis.fetch;
  const calls = [];

  globalThis.fetch = async (url, options = {}) => {
    calls.push({ url, method: options.method || 'GET', body: options.body ? JSON.parse(options.body) : null });
    return {
      ok: true,
      status: 200,
      headers: { get: () => 'application/json' },
      json: async () => ({
        success: true,
        data: { availability: { status: 'online', is_online: true, zone_city_id: 5 } },
      }),
    };
  };

  try {
    const { riderService } = await import('../services/riderService.js');
    const result = await riderService.updateAvailability('online', {
      zoneCityId: 5,
      stopAfterCurrentTrip: true,
    });

    assert.equal(result.zone_city_id, 5);
    const patchCall = calls.find((c) => c.method === 'PATCH');
    assert.ok(patchCall);
    assert.deepEqual(patchCall.body, {
      status: 'online',
      zone_city_id: 5,
      stop_after_current_trip: true,
    });
  } finally {
    globalThis.fetch = originalFetch;
  }
});

test('RiderGoOnlinePage renders zone selector and passes zoneCityId on Go Online', () => {
  const source = fs.readFileSync(path.join(projectRoot, 'src/features/rider/pages/RiderGoOnlinePage.jsx'), 'utf8');
  assert.match(source, /rider-zone-city-select/);
  assert.match(source, /getActiveServiceAreas/);
  assert.match(source, /zoneCityId:\s*Number\(selectedZoneCityId\)/);
  assert.match(source, /schedule_eligibility/);
});

test('RiderMapPage gates dev route simulation behind import.meta.env.DEV', () => {
  const source = fs.readFileSync(path.join(projectRoot, 'src/features/rider/pages/RiderMapPage.jsx'), 'utf8');
  assert.match(source, /const isDevSimulationEnabled = Boolean\(import\.meta\.env\?\.DEV\)/);
  assert.match(source, /canSimulate:\s*false/);
});

test('CheckoutPage prompts customers to confirm map pin on legacy addresses missing coordinates', () => {
  const source = fs.readFileSync(path.join(projectRoot, 'src/features/customer/pages/CheckoutPage.jsx'), 'utf8');
  assert.match(source, /Confirm map pin/);
  assert.match(source, /editingLegacyAddress/);
});
