export const DEFAULT_RIDER_COD_CAP = '3000.00';
export const MAX_RIDER_COD_CAP = 100000;

/**
 * Format a numeric value in Philippine pesos with 2 decimal places.
 */
export function formatAdminCodPeso(amount) {
  if (amount === null || amount === undefined || amount === '') return '₱—';
  const num = Number(amount);
  if (!Number.isFinite(num)) return '₱—';
  return `₱${num.toLocaleString('en-PH', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  })}`;
}

/**
 * Validate admin input for `max_cod_cash_on_hand` and reason before submitting
 * to PUT /api/admin/config/rider-operations. Backend validation remains authoritative.
 */
export function validateRiderCodCapInput({ maxCodCashOnHand, reason }) {
  const cleanCap = String(maxCodCashOnHand ?? '').trim();
  if (!/^\d+(?:\.\d{1,2})?$/.test(cleanCap)) {
    return {
      valid: false,
      message: 'Maximum COD cash-on-hand cap must be a non-negative amount with up to 2 decimal places.',
    };
  }

  const numericCap = Number(cleanCap);
  if (!Number.isFinite(numericCap) || numericCap < 0 || numericCap > MAX_RIDER_COD_CAP) {
    return {
      valid: false,
      message: 'Maximum COD cash-on-hand cap must be between 0.00 and 100,000.00 PHP.',
    };
  }

  const cleanReason = String(reason ?? '').trim();
  if (cleanReason.length < 5 || cleanReason.length > 255) {
    return {
      valid: false,
      message: 'Please provide a reason between 5 and 255 characters.',
    };
  }

  return {
    valid: true,
    value: numericCap.toFixed(2),
    reason: cleanReason,
    message: '',
  };
}
