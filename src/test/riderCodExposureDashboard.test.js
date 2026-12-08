import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import test from 'node:test';
import {
  buildCodExposureSummary,
  COD_WARNING_THRESHOLD_PERCENT,
  formatCodPeso,
} from '../features/rider/utils/codExposure.js';

test('formatCodPeso formats valid amounts with 2 decimal places and handles invalid values', () => {
  assert.equal(formatCodPeso(0), '₱0.00');
  assert.equal(formatCodPeso(1250), '₱1,250.00');
  assert.equal(formatCodPeso(3000.5), '₱3,000.50');
  assert.equal(formatCodPeso(null), '₱—');
  assert.equal(formatCodPeso(NaN), '₱—');
});

test('buildCodExposureSummary handles below-cap, warning-threshold, at-cap, and over-cap states', () => {
  assert.equal(COD_WARNING_THRESHOLD_PERCENT, 80);

  // Below cap (< 80%)
  const safe = buildCodExposureSummary({
    current_exposure: 1200,
    max_cod_cash_on_hand: 3000,
  });
  assert.equal(safe.state, 'ready');
  assert.equal(safe.tone, 'neutral');
  assert.equal(safe.statusLabel, 'Within limit');
  assert.equal(safe.remainingCapacity, 1800);
  assert.equal(safe.usagePercentage, 40);
  assert.equal(safe.currentExposureFormatted, '₱1,200.00');
  assert.equal(safe.configuredLimitFormatted, '₱3,000.00');
  assert.equal(safe.remainingCapacityFormatted, '₱1,800.00');
  assert.equal(safe.usagePercentageLabel, '40.0%');

  // Approaching cap (>= 80% and < 100%)
  const warning = buildCodExposureSummary({
    current_exposure: 2400,
    max_cod_cash_on_hand: 3000,
  });
  assert.equal(warning.tone, 'warning');
  assert.equal(warning.statusLabel, 'Approaching limit');
  assert.equal(warning.remainingCapacity, 600);
  assert.equal(warning.usagePercentage, 80);
  assert.match(warning.guidanceText, /Approaching your COD cash-on-hand limit/i);

  // At cap (100%)
  const atLimit = buildCodExposureSummary({
    current_exposure: 3000,
    max_cod_cash_on_hand: 3000,
  });
  assert.equal(atLimit.tone, 'danger');
  assert.equal(atLimit.statusLabel, 'Limit reached');
  assert.equal(atLimit.remainingCapacity, 0);
  assert.equal(atLimit.remainingCapacityFormatted, '₱0.00');
  assert.equal(atLimit.clampedBarPercent, 100);
  assert.match(atLimit.guidanceText, /COD assignments may be unavailable/i);

  // Above cap (> 100%) -> remaining capacity floored at 0, bar clamped at 100%
  const overLimit = buildCodExposureSummary({
    current_exposure: 3450.75,
    max_cod_cash_on_hand: 3000,
  });
  assert.equal(overLimit.tone, 'danger');
  assert.equal(overLimit.statusLabel, 'Over limit');
  assert.equal(overLimit.remainingCapacity, 0);
  assert.equal(overLimit.remainingCapacityFormatted, '₱0.00');
  assert.equal(overLimit.clampedBarPercent, 100);
  assert.equal(overLimit.usagePercentage, 115);
});

test('buildCodExposureSummary never displays zero on loading, API error, or invalid payload', () => {
  const loadingState = buildCodExposureSummary(null, { loading: true });
  assert.equal(loadingState.state, 'loading');
  assert.equal(loadingState.currentExposureFormatted, '₱—');

  const errorState = buildCodExposureSummary(null, { loading: false, error: 'Network error' });
  assert.equal(errorState.state, 'unavailable');
  assert.equal(errorState.statusLabel, 'Unavailable');
  assert.equal(errorState.currentExposureFormatted, '₱—');
  assert.equal(errorState.errorMessage, 'Network error');

  const missingState = buildCodExposureSummary(undefined);
  assert.equal(missingState.state, 'unavailable');
  assert.equal(missingState.currentExposureFormatted, '₱—');

  const malformedState = buildCodExposureSummary({ current_exposure: -5, max_cod_cash_on_hand: 'abc' });
  assert.equal(malformedState.state, 'unavailable');
  assert.equal(malformedState.currentExposureFormatted, '₱—');
});

test('RiderDashboardPage, RiderEarningsPage, and CSS wire COD exposure refresh, guards, and dark/responsive styles', async () => {
  const [dashSrc, earningsSrc, cssSrc] = await Promise.all([
    fs.readFile(new URL('../features/rider/pages/RiderDashboardPage.jsx', import.meta.url), 'utf8'),
    fs.readFile(new URL('../features/rider/pages/RiderEarningsPage.jsx', import.meta.url), 'utf8'),
    fs.readFile(new URL('../features/rider/pages/RiderDashboardPage.css', import.meta.url), 'utf8'),
  ]);

  assert.match(dashSrc, /buildCodExposureSummary/);
  assert.match(dashSrc, /dashboard\?\.cod_exposure/);
  assert.match(dashSrc, /window\.addEventListener\('salo:riderUpdated', handleRiderUpdated\)/);
  assert.match(dashSrc, /dashboardSeqRef\.current/);
  assert.match(dashSrc, /mountedRef\.current/);
  assert.match(earningsSrc, /submitCodRemittance/);
  assert.match(earningsSrc, /salo:riderUpdated/);

  assert.match(cssSrc, /\.rider-cod-exposure-card/);
  assert.match(cssSrc, /\[data-theme='dark'\] \.rider-cod-exposure-metric/);
  assert.match(cssSrc, /@media \(max-width: 900px\)/);
  assert.match(cssSrc, /@media \(max-width: 480px\)/);
});
