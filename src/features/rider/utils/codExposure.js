export const COD_WARNING_THRESHOLD_PERCENT = 80;

/**
 * Format a numeric value in Philippine pesos with exactly 2 decimal places.
 */
export function formatCodPeso(amount) {
  if (amount === null || amount === undefined || amount === '') return '₱—';
  const num = Number(amount);
  if (!Number.isFinite(num)) return '₱—';
  return `₱${num.toLocaleString('en-PH', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  })}`;
}

/**
 * Derive presentation-only COD exposure summary strictly from authenticated
 * backend rider dashboard payload (`dashboard.cod_exposure`).
 */
export function buildCodExposureSummary(codExposure, { loading = false, error = null } = {}) {
  if (loading && !codExposure) {
    return {
      state: 'loading',
      tone: 'neutral',
      statusLabel: 'Loading...',
      currentExposure: null,
      configuredLimit: null,
      remainingCapacity: null,
      usagePercentage: null,
      clampedBarPercent: 0,
      currentExposureFormatted: '₱—',
      configuredLimitFormatted: '₱—',
      remainingCapacityFormatted: '₱—',
      usagePercentageLabel: '—',
      guidanceText: 'Fetching your COD cash-on-hand exposure...',
      errorMessage: null,
    };
  }

  if (error && !codExposure) {
    return {
      state: 'unavailable',
      tone: 'neutral',
      statusLabel: 'Unavailable',
      currentExposure: null,
      configuredLimit: null,
      remainingCapacity: null,
      usagePercentage: null,
      clampedBarPercent: 0,
      currentExposureFormatted: '₱—',
      configuredLimitFormatted: '₱—',
      remainingCapacityFormatted: '₱—',
      usagePercentageLabel: '—',
      guidanceText: 'Unable to verify your current COD exposure right now.',
      errorMessage: String(error),
    };
  }

  const rawExposure = codExposure?.current_exposure;
  const rawLimit = codExposure?.max_cod_cash_on_hand;
  const currentExposure = rawExposure === null || rawExposure === undefined ? NaN : Number(rawExposure);
  const configuredLimit = rawLimit === null || rawLimit === undefined ? NaN : Number(rawLimit);

  if (
    !codExposure ||
    !Number.isFinite(currentExposure) ||
    !Number.isFinite(configuredLimit) ||
    currentExposure < 0 ||
    configuredLimit < 0
  ) {
    return {
      state: 'unavailable',
      tone: 'neutral',
      statusLabel: 'Unavailable',
      currentExposure: null,
      configuredLimit: null,
      remainingCapacity: null,
      usagePercentage: null,
      clampedBarPercent: 0,
      currentExposureFormatted: '₱—',
      configuredLimitFormatted: '₱—',
      remainingCapacityFormatted: '₱—',
      usagePercentageLabel: '—',
      guidanceText: 'COD cash-on-hand data is currently unavailable.',
      errorMessage: 'COD cash-on-hand data is currently unavailable.',
    };
  }

  const remainingCapacity = Math.max(0, Number((configuredLimit - currentExposure).toFixed(2)));
  const usagePercentage = configuredLimit > 0
    ? Number(((currentExposure / configuredLimit) * 100).toFixed(1))
    : 0;
  const clampedBarPercent = Math.min(100, Math.max(0, usagePercentage));

  const isOverLimit = currentExposure > configuredLimit;
  const isAtLimit = configuredLimit > 0 ? remainingCapacity === 0 : currentExposure > 0;
  const isWarning = !isAtLimit && usagePercentage >= COD_WARNING_THRESHOLD_PERCENT;

  const tone = isAtLimit ? 'danger' : isWarning ? 'warning' : 'neutral';
  const statusLabel = isOverLimit
    ? 'Over limit'
    : isAtLimit
      ? 'Limit reached'
      : isWarning
        ? 'Approaching limit'
        : 'Within limit';

  const guidanceText = isAtLimit
    ? 'COD assignments may be unavailable until collected cash or remittance is confirmed.'
    : isWarning
      ? 'Approaching your COD cash-on-hand limit. Submit collected cash soon to keep receiving COD offers.'
      : 'You are within your COD cash-on-hand limit.';

  return {
    state: 'ready',
    tone,
    statusLabel,
    isAtLimit,
    isOverLimit,
    isWarning,
    currentExposure,
    configuredLimit,
    remainingCapacity,
    usagePercentage,
    clampedBarPercent,
    currentExposureFormatted: formatCodPeso(currentExposure),
    configuredLimitFormatted: formatCodPeso(configuredLimit),
    remainingCapacityFormatted: formatCodPeso(remainingCapacity),
    usagePercentageLabel: `${usagePercentage.toFixed(1)}%`,
    guidanceText,
    errorMessage: null,
  };
}
