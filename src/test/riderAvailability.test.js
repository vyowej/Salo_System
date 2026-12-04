import assert from 'node:assert/strict';
import test from 'node:test';
import { canFetchAvailableDeliveries } from '../features/rider/utils/availability.js';

test('available deliveries require an active rider who is online and has no active delivery', () => {
  const dashboard = {
    rider: { rider_status: 'active' },
    availability: { is_online: true },
    active_delivery: null,
    stats: { has_active_delivery: false },
  };

  assert.equal(canFetchAvailableDeliveries(dashboard), true);
  assert.equal(canFetchAvailableDeliveries({ ...dashboard, availability: 'offline' }), false);
  assert.equal(canFetchAvailableDeliveries({
    ...dashboard,
    rider: { rider_status: 'approved' },
  }), false);
  assert.equal(canFetchAvailableDeliveries({
    ...dashboard,
    active_delivery: { order_id: 5 },
  }), false);
});
