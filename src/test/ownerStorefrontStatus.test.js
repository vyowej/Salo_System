import assert from 'node:assert/strict';
import test from 'node:test';
import {
  deriveOwnerTopbarStatus,
  buildOpenNowOperatingHoursPayload,
} from '../features/restaurant/utils/ownerStorefrontStatusUtils.js';

test('deriveOwnerTopbarStatus distinguishes open, paused, outside_hours, and temporary_closure', () => {
  const openStatus = deriveOwnerTopbarStatus({
    accepting_orders: true,
    availability: {
      is_open: true,
      temporarily_unavailable: false,
      manila_day_of_week: 3,
      today_periods: [{ opening_time: '11:00', closing_time: '23:00', closes_next_day: false }],
    },
  });
  assert.equal(openStatus.state, 'open');
  assert.equal(openStatus.label, 'Open');
  assert.equal(openStatus.isOpenToCustomers, true);

  const outsideStatus = deriveOwnerTopbarStatus({
    accepting_orders: true,
    availability: {
      is_open: false,
      temporarily_unavailable: false,
      manila_day_of_week: 3,
      today_periods: [{ opening_time: '11:00', closing_time: '23:00', closes_next_day: false }],
    },
  });
  assert.equal(outsideStatus.state, 'outside_hours');
  assert.equal(outsideStatus.label, 'Closed · Outside Hours');
  assert.equal(outsideStatus.isOpenToCustomers, false);
  assert.equal(outsideStatus.dayName, 'Wednesday');
  assert.equal(outsideStatus.todaySummary, '11:00 AM – 11:00 PM');

  const pausedStatus = deriveOwnerTopbarStatus({
    accepting_orders: false,
    availability: {
      is_open: true,
      temporarily_unavailable: false,
      manila_day_of_week: 3,
      today_periods: [{ opening_time: '11:00', closing_time: '23:00', closes_next_day: false }],
    },
  });
  assert.equal(pausedStatus.state, 'paused');
  assert.equal(pausedStatus.label, 'Closed · Paused');
  assert.equal(pausedStatus.isOpenToCustomers, false);

  const closureStatus = deriveOwnerTopbarStatus({
    accepting_orders: true,
    availability: {
      is_open: false,
      temporarily_unavailable: true,
      closure_reason: 'Holiday',
      manila_day_of_week: 3,
      today_periods: [],
    },
  });
  assert.equal(closureStatus.state, 'temporary_closure');
  assert.equal(closureStatus.isOpenToCustomers, false);
});

test('buildOpenNowOperatingHoursPayload opens today without overlapping other days or overnight shifts', () => {
  const coastalPotRows = [
    { day_of_week: 0, opening_time: '11:00', closing_time: '23:00', closes_next_day: false, is_closed: false },
    { day_of_week: 1, opening_time: '11:00', closing_time: '23:00', closes_next_day: false, is_closed: true },
    { day_of_week: 2, opening_time: '11:00', closing_time: '23:00', closes_next_day: false, is_closed: false },
    { day_of_week: 3, opening_time: '11:00', closing_time: '23:00', closes_next_day: false, is_closed: false },
    { day_of_week: 4, opening_time: '11:00', closing_time: '23:00', closes_next_day: false, is_closed: false },
    { day_of_week: 5, opening_time: '11:00', closing_time: '23:00', closes_next_day: false, is_closed: false },
    { day_of_week: 6, opening_time: '11:00', closing_time: '23:00', closes_next_day: false, is_closed: false },
  ];

  // Early morning (06:52 Wednesday) before 11:00–23:00 -> shifts Wednesday opening to 06:30–23:00
  const earlyWed = buildOpenNowOperatingHoursPayload(coastalPotRows, {
    manilaDayOfWeek: 3,
    manilaTime: '06:52',
  });
  const wedRow = earlyWed.rows.find((r) => r.day_of_week === 3);
  assert.equal(wedRow.opening_time, '06:30');
  assert.equal(wedRow.closing_time, '23:00');
  assert.equal(wedRow.is_closed, false);
  assert.equal(earlyWed.dayLabel, 'Wednesday');
  assert.equal(earlyWed.updatedRangeLabel, '6:30 AM – 11:00 PM');
  // Monday remains closed
  assert.equal(earlyWed.rows.find((r) => r.day_of_week === 1).is_closed, true);

  // Closed day (Monday) -> enables 24 hours for Monday
  const closedMon = buildOpenNowOperatingHoursPayload(coastalPotRows, {
    manilaDayOfWeek: 1,
    manilaTime: '09:15',
  });
  const monRow = closedMon.rows.find((r) => r.day_of_week === 1);
  assert.equal(monRow.is_closed, false);
  assert.equal(monRow.opening_time, '00:00');
  assert.equal(monRow.closing_time, '00:00');
  assert.equal(monRow.closes_next_day, true);
  assert.equal(closedMon.updatedRangeLabel, 'Open 24 hours');

  // After closing (23:20 Wednesday) -> extends Wednesday closing until midnight (00:00 +1d)
  const lateWed = buildOpenNowOperatingHoursPayload(coastalPotRows, {
    manilaDayOfWeek: 3,
    manilaTime: '23:20',
  });
  const lateWedRow = lateWed.rows.find((r) => r.day_of_week === 3);
  assert.equal(lateWedRow.opening_time, '11:00');
  assert.equal(lateWedRow.closing_time, '00:00');
  assert.equal(lateWedRow.closes_next_day, true);

  // Respects previous day's overnight spillover (Tuesday 22:00 -> 02:00 +1d, Wednesday closed)
  const overnightRows = [
    { day_of_week: 2, opening_time: '22:00', closing_time: '02:00', closes_next_day: true, is_closed: false },
    { day_of_week: 3, is_closed: true },
  ];
  const spilloverSafe = buildOpenNowOperatingHoursPayload(overnightRows, {
    manilaDayOfWeek: 3,
    manilaTime: '08:10',
  });
  const safeWedRow = spilloverSafe.rows.find((r) => r.day_of_week === 3);
  assert.equal(safeWedRow.opening_time, '02:00');
  assert.equal(safeWedRow.closing_time, '00:00');
  assert.equal(safeWedRow.closes_next_day, true);
});
