import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import test from 'node:test';
import {
  DEFAULT_RIDER_COD_CAP,
  formatAdminCodPeso,
  validateRiderCodCapInput,
} from '../features/admin/utils/codCapConfig.js';
import { formatRiderCodSummary } from '../features/admin/utils/adminDispatchHelpers.js';

test('codCapConfig validates defaults, 2-decimal precision, bounds, and reason', () => {
  assert.equal(DEFAULT_RIDER_COD_CAP, '3000.00');
  assert.equal(formatAdminCodPeso(3000), '₱3,000.00');
  assert.equal(formatAdminCodPeso(null), '₱—');

  const ok = validateRiderCodCapInput({ maxCodCashOnHand: '4500.5', reason: 'Holiday volume cap' });
  assert.equal(ok.valid, true);
  assert.equal(ok.value, '4500.50');

  const zeroOk = validateRiderCodCapInput({ maxCodCashOnHand: '0', reason: 'Temporarily pause COD' });
  assert.equal(zeroOk.valid, true);
  assert.equal(zeroOk.value, '0.00');

  assert.equal(validateRiderCodCapInput({ maxCodCashOnHand: '-10.00', reason: 'Valid reason' }).valid, false);
  assert.equal(validateRiderCodCapInput({ maxCodCashOnHand: '100000.01', reason: 'Valid reason' }).valid, false);
  assert.equal(validateRiderCodCapInput({ maxCodCashOnHand: '100.123', reason: 'Valid reason' }).valid, false);
  assert.equal(validateRiderCodCapInput({ maxCodCashOnHand: 'abc', reason: 'Valid reason' }).valid, false);
  assert.equal(validateRiderCodCapInput({ maxCodCashOnHand: '3000.00', reason: 'no' }).valid, false);
});

test('formatRiderCodSummary handles per-rider states and missing/malformed exposure safely', () => {
  const riderA = formatRiderCodSummary({
    rider_id: 1,
    cod_exposure: { current_exposure: 1200, max_cod_cash_on_hand: 3000 },
  });
  const riderB = formatRiderCodSummary({
    rider_id: 2,
    cod_exposure: { current_exposure: 2400, max_cod_cash_on_hand: 3000 },
  });
  const riderC = formatRiderCodSummary({
    rider_id: 3,
    cod_exposure: { current_exposure: 3000, max_cod_cash_on_hand: 3000 },
  });
  const riderD = formatRiderCodSummary({
    rider_id: 4,
    cod_exposure: { current_exposure: 3250.5, max_cod_cash_on_hand: 3000 },
  });

  assert.equal(riderA.available, true);
  assert.equal(riderA.variant, 'neutral');
  assert.equal(riderA.label, 'Within limit');
  assert.equal(riderA.remainingFormatted, '₱1,800.00');

  assert.equal(riderB.variant, 'warning');
  assert.equal(riderB.label, 'Approaching limit');

  assert.equal(riderC.variant, 'danger');
  assert.equal(riderC.label, 'Limit reached');
  assert.equal(riderC.remainingFormatted, '₱0.00');

  assert.equal(riderD.variant, 'danger');
  assert.equal(riderD.label, 'Over limit');
  assert.equal(riderD.remainingFormatted, '₱0.00');

  const missing = formatRiderCodSummary({ rider_id: 5 });
  assert.equal(missing.available, false);
  assert.equal(missing.label, 'COD unavailable');
  assert.equal(missing.detail, 'Exposure unavailable');

  const malformed = formatRiderCodSummary({
    rider_id: 6,
    cod_exposure: { current_exposure: -10, max_cod_cash_on_hand: 'bad' },
  });
  assert.equal(malformed.available, false);
  assert.equal(malformed.detail, 'Exposure unavailable');
});

test('AdminFeesPage, AdminDispatchPage, and adminApiService wire COD cap settings and board indicators without overrides', async () => {
  const [feesSrc, dispatchSrc, apiSrc] = await Promise.all([
    fs.readFile(new URL('../features/admin/pages/AdminFeesPage.jsx', import.meta.url), 'utf8'),
    fs.readFile(new URL('../features/admin/pages/AdminDispatchPage.jsx', import.meta.url), 'utf8'),
    fs.readFile(new URL('../services/adminApiService.js', import.meta.url), 'utf8'),
  ]);

  assert.match(apiSrc, /\/admin\/config\/rider-operations/);
  assert.match(apiSrc, /getRiderOperationsConfig/);
  assert.match(apiSrc, /updateRiderOperationsConfig/);

  assert.match(feesSrc, /Rider COD Cash-on-Hand Cap/);
  assert.match(feesSrc, /getRiderOperationsConfig/);
  assert.match(feesSrc, /updateRiderOperationsConfig/);
  assert.match(feesSrc, /validateRiderCodCapInput/);
  assert.match(feesSrc, /not a customer checkout limit/i);

  assert.match(dispatchSrc, /COD Cash-on-Hand/);
  assert.match(dispatchSrc, /formatRiderCodSummary/);
  assert.doesNotMatch(dispatchSrc, /override.*cod|bypass.*cod/i);
});
