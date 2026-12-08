import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { ADMIN_MODULES, hasAdminPermission } from '../features/admin/constants/permissions.js';
import {
  classifyRiderBoardStatus,
  createDispatchBoardController,
  extractStopCoordinates,
  formatGpsStatus,
  isOrderEligibleForReassign,
  validateAssignPayload,
  validateReassignPayload,
} from '../features/admin/utils/adminDispatchHelpers.js';

const rootDir = path.resolve(import.meta.dirname, '../..');

test('admin navigation, permissions, and App route register /admin/dispatch without duplicates', () => {
  assert.ok(ADMIN_MODULES.includes('dispatch'));
  assert.equal(hasAdminPermission('Admin', 'dispatch', 'view'), true);

  const navSrc = fs.readFileSync(path.join(rootDir, 'src/features/admin/constants/navItems.js'), 'utf8');
  const dispatchMatches = navSrc.match(/id:\s*'dispatch'/g) ?? [];
  assert.equal(dispatchMatches.length, 1);
  assert.match(navSrc, /section:\s*'OPERATIONS'[\s\S]*href:\s*'\/admin\/dispatch'/);

  const appSrc = fs.readFileSync(path.join(rootDir, 'src/App.jsx'), 'utf8');
  assert.match(appSrc, /path="dispatch"/);
  assert.match(appSrc, /AdminDispatchPage/);
});

test('adminApiService implements board, assign, and reassign with mutual exclusion and backend endpoints', () => {
  const apiSrc = fs.readFileSync(path.join(rootDir, 'src/services/adminApiService.js'), 'utf8');
  assert.match(apiSrc, /async getDispatchBoard\(/);
  assert.match(apiSrc, /\/admin\/dispatch\/board/);
  assert.match(apiSrc, /async assignDispatch\(/);
  assert.match(apiSrc, /Cannot specify both batchId and orderId/);
  assert.match(apiSrc, /\/admin\/dispatch\/assign/);
  assert.match(apiSrc, /async reassignDelivery\(/);
  assert.match(apiSrc, /\/admin\/dispatch\/deliveries\/\$\{encodeURIComponent\(orderId\)\}\/reassign/);
  assert.match(apiSrc, /expected_route_version:\s*Number\(expectedRouteVersion\)/);
});

test('createDispatchBoardController handles loading, stale response protection, polling cleanup, and failed refresh', async () => {
  let resolveSlow;
  let callNum = 0;

  const controller = createDispatchBoardController({
    fetchBoard: () => {
      callNum += 1;
      if (callNum === 1) {
        return new Promise((res) => {
          resolveSlow = res;
        });
      }
      if (callNum === 2) {
        return Promise.resolve({ server_now: '2026-12-08T18:01:00+08:00', live_active_trips: [{ batch_id: 99 }] });
      }
      return Promise.reject(new Error('Network timeout'));
    },
    pollIntervalMs: 60000,
  });

  const p1 = controller.refresh({}, { silent: false });
  assert.equal(controller.getState().loading, true);

  // Newer request finishes first
  await controller.refresh({}, { silent: false });
  assert.equal(controller.getState().board.live_active_trips[0].batch_id, 99);

  // Stale first request resolves later -> must not overwrite newer board
  resolveSlow({ server_now: '2026-12-08T17:00:00+08:00', live_active_trips: [{ batch_id: 1 }] });
  await p1;
  assert.equal(controller.getState().board.live_active_trips[0].batch_id, 99);

  // Failed refresh keeps prior board and marks staleDataWarning
  await controller.refresh({}, { silent: true });
  assert.equal(controller.getState().staleDataWarning, true);
  assert.equal(controller.getState().error, 'Network timeout');
  assert.equal(controller.getState().board.live_active_trips[0].batch_id, 99);

  controller.startPolling(() => ({}));
  controller.stopPolling();
});

test('board helpers classify rider eligibility, GPS status, reassignment eligibility, and coordinate fallback', () => {
  assert.equal(classifyRiderBoardStatus({ is_online: true, eligible_for_manual_assign: true }).eligible, true);
  assert.equal(classifyRiderBoardStatus({ is_online: true, eligible_for_manual_assign: false, active_batch: { batch_status: 'paused_emergency' } }).key, 'paused_emergency');
  assert.equal(classifyRiderBoardStatus({ is_online: false, availability_status: 'temporarily_unavailable' }).key, 'temporarily_unavailable');
  assert.equal(classifyRiderBoardStatus({ is_online: true, active_batch: { batch_status: 'accepted' } }).key, 'online_busy');

  assert.equal(formatGpsStatus({ last_gps_at: null }).status, 'missing');
  assert.equal(formatGpsStatus({ last_gps_at: '2026-12-08T18:00:00+08:00', gps_age_seconds: 180 }).status, 'stale');
  assert.equal(formatGpsStatus({ last_gps_at: '2026-12-08T18:00:00+08:00', gps_age_seconds: 15 }).status, 'fresh');

  assert.equal(isOrderEligibleForReassign({ delivery_status: 'accepted' }, { batch_status: 'accepted' }), true);
  assert.equal(isOrderEligibleForReassign({ delivery_status: 'picked_up' }, { batch_status: 'in_progress' }), false);
  assert.equal(isOrderEligibleForReassign({ delivery_status: 'accepted' }, { batch_status: 'paused_emergency' }), false);

  assert.equal(validateAssignPayload({ riderId: 1, batchId: 2, orderId: 3 }).valid, false);
  assert.equal(validateAssignPayload({ riderId: 1, orderId: 3 }).valid, true);
  assert.equal(validateReassignPayload({ riderId: 2, reason: 'bad', expectedRouteVersion: 1 }).valid, false);
  assert.equal(validateReassignPayload({ riderId: 2, reason: 'Rider vehicle flat tire', expectedRouteVersion: 2 }).valid, true);

  assert.deepEqual(extractStopCoordinates([{ seq: 1, latitude: null, longitude: null }]), []);
  assert.deepEqual(extractStopCoordinates([{ seq: 1, latitude: '', longitude: 124.63 }]), []);
  const coords = extractStopCoordinates([
    { seq: 1, stop_type: 'PICKUP', location_name: 'Kagay-anon Kitchen', restaurant_name: 'Old Name', latitude: 8.48, longitude: 124.63 },
    { seq: 2, stop_type: 'DROPOFF', location_name: 'Maria Santos', latitude: 8.49, longitude: 124.64 },
  ]);
  assert.equal(coords.length, 2);
  assert.equal(coords[0].label, 'Kagay-anon Kitchen');
  assert.equal(coords[1].label, 'Maria Santos');
});

test('AdminDispatchPage renders all required sections without Resume button or runtime mock data', () => {
  const pageSrc = fs.readFileSync(path.join(rootDir, 'src/features/admin/pages/AdminDispatchPage.jsx'), 'utf8');
  assert.match(pageSrc, /Needs Attention/);
  assert.match(pageSrc, /paused_emergency_batches/);
  assert.match(pageSrc, /stalled_pickups/);
  assert.match(pageSrc, /failed_deliveries/);
  assert.match(pageSrc, /expired_offers/);
  assert.match(pageSrc, /Unassigned &amp; Urgent Pool/);
  assert.match(pageSrc, /Live Active Trips/);
  assert.match(pageSrc, /Online &amp; Active Riders/);
  assert.match(pageSrc, /Resume is not supported/);
  assert.doesNotMatch(pageSrc, /Resume Batch/i);
  assert.match(pageSrc, /SharedMap/);
  assert.match(pageSrc, /stop\.location_name \|\| stop\.restaurant_name \|\| stop\.customer_name/);
  assert.match(pageSrc, /id:\s*`\$\{pt\.seq\}-\$\{pt\.stopType\}`/);
  assert.match(pageSrc, /title:\s*`#\$\{pt\.seq\} \$\{pt\.stopType\}: \$\{pt\.label\}`/);
  assert.match(pageSrc, /type:\s*pt\.stopType === 'PICKUP' \? 'pickup' : 'dropoff'/);
  assert.match(pageSrc, /Stop coordinates are absent/);
});
