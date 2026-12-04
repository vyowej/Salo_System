import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import apiClient from '../services/apiClient.js';
import {
  customerService,
  normalizeReservation,
  normalizeReservationInfo,
} from '../services/customerService.js';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const rootDir = path.resolve(__dirname, '../..');

test('normalizeReservationInfo maps unified checkout config fields', () => {
  const info = normalizeReservationInfo({
    restaurant_id: 5,
    restaurant_name: 'Salo Bistro',
    reservation_deposit_required: true,
    reservation_deposit_amount: 200,
    reservation_booking_fee: 40,
    reservation_payment_hold_minutes: 15,
    allowed_payment_channels: [],
    online_bank_supported: false,
  });

  assert.equal(info.reservationDepositRequired, true);
  assert.equal(info.reservationDepositAmount, 200);
  assert.equal(info.reservationBookingFee, 40);
  assert.equal(info.reservationPaymentHoldMinutes, 15);
  assert.deepEqual(info.allowedPaymentChannels, []);
  assert.equal(info.onlineBankSupported, false);
});

test('normalizeReservation maps unified checkout pricing fields', () => {
  const res = normalizeReservation({
    reservation_id: 10,
    status: 'awaiting_payment',
    deposit_amount: '200.00',
    booking_fee_amount: '40.00',
    preorder_amount: '350.00',
    checkout_total_amount: '590.00',
    checkout_id: 77,
    hold_expires_at: '2026-12-01T10:15:00+08:00',
    pricing_snapshot: {
      booking_fee_amount: '40.00',
      deposit_amount: '200.00',
      preorder_amount: '350.00',
      checkout_total_amount: '590.00',
    },
  });

  assert.equal(res.bookingFeeAmount, 40);
  assert.equal(res.depositAmount, 200);
  assert.equal(res.preorderAmount, 350);
  assert.equal(res.checkoutTotalAmount, 590);
  assert.equal(res.checkoutId, 77);
  assert.equal(res.holdExpiresAt, '2026-12-01T10:15:00+08:00');
  assert.equal(res.pricingSnapshot.checkout_total_amount, '590.00');
});

test('getReservationCheckoutSummary and initiateReservationCheckout hit unified endpoints and surface bank channel errors', async () => {
  const origGet = apiClient.get;
  const origPost = apiClient.post;
  const calls = [];

  apiClient.get = async (url) => {
    calls.push(['GET', url]);
    return {
      data: {
        reservation_id: 10,
        booking_fee_amount: '40.00',
        deposit_amount: '200.00',
        preorder_amount: '350.00',
        checkout_total_amount: '590.00',
        allowed_payment_channels: [],
        online_bank_supported: false,
      },
    };
  };

  apiClient.post = async (url, body) => {
    calls.push(['POST', url, body]);
    const err = new Error('Online bank payment channels are not yet enabled for unified reservation checkout.');
    err.status = 422;
    throw err;
  };

  try {
    const summary = await customerService.getReservationCheckoutSummary(10);
    assert.equal(summary.checkout_total_amount, '590.00');
    assert.equal(summary.online_bank_supported, false);

    await assert.rejects(
      () => customerService.initiateReservationCheckout(10, {
        paymentMethod: 'cash',
        idempotencyKey: 'idem-test-1',
      }),
      /Online bank payment channels are not yet enabled/,
    );

    assert.deepEqual(calls[0], ['GET', '/customer/reservations/10/checkout']);
    assert.deepEqual(calls[1], ['POST', '/customer/reservations/10/checkout/initiate', {
      payment_method: 'cash',
      idempotency_key: 'idem-test-1',
    }]);
  } finally {
    apiClient.get = origGet;
    apiClient.post = origPost;
  }
});

test('ReservationModal and ReservationsPage render unified checkout breakdown and no unapproved substitute channels', () => {
  const modalSource = fs.readFileSync(
    path.join(rootDir, 'src/features/customer/components/ReservationModal.jsx'),
    'utf8',
  );
  const pageSource = fs.readFileSync(
    path.join(rootDir, 'src/features/customer/pages/ReservationsPage.jsx'),
    'utf8',
  );

  assert.match(modalSource, /SALO Booking Fee \(Platform\)/);
  assert.match(modalSource, /Restaurant Table Deposit/);
  assert.match(modalSource, /Online Bank Checkout Unavailable/);
  assert.match(modalSource, /Unified Reservation Checkout Summary/);
  assert.match(pageSource, /initiateReservationCheckout/);
  assert.match(pageSource, /Online Bank Checkout Unavailable/);
  assert.match(pageSource, /Legacy Deposit Payment & Refund Status \(only when NOT using unified checkout\)/);
  assert.match(pageSource, /Boolean\(detailsRes\.checkoutId\)/);
  assert.match(modalSource, /Dining Duration/);
  assert.match(modalSource, /turnover buffer/);

  const ownerTablesSource = fs.readFileSync(
    path.join(rootDir, 'src/features/restaurant/pages/OwnerTablesPage.jsx'),
    'utf8',
  );
  const ownerResSource = fs.readFileSync(
    path.join(rootDir, 'src/features/restaurant/pages/OwnerReservationsPage.jsx'),
    'utf8',
  );
  assert.match(ownerTablesSource, /Compatible Table Combinations/);
  assert.match(ownerTablesSource, /createTableCombination/);
  assert.match(ownerResSource, /combinationsCatalog/);
});
