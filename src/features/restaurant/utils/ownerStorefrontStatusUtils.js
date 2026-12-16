export const RESTAURANT_AVAILABILITY_UPDATED_EVENT = 'salo:restaurantAvailabilityUpdated';

export const DAY_NAMES_BY_DOW = Object.freeze([
  'Sunday',
  'Monday',
  'Tuesday',
  'Wednesday',
  'Thursday',
  'Friday',
  'Saturday',
]);

export function notifyRestaurantAvailabilityUpdated(detail = {}) {
  if (typeof window === 'undefined' || typeof window.dispatchEvent !== 'function') return;
  window.dispatchEvent(new CustomEvent(RESTAURANT_AVAILABILITY_UPDATED_EVENT, { detail }));
}

export function formatTime12Hour(hhmm) {
  if (!hhmm || typeof hhmm !== 'string') return '';
  const [hStr, mStr = '00'] = hhmm.trim().split(':');
  const h = Number(hStr);
  const m = Number(mStr);
  if (Number.isNaN(h) || Number.isNaN(m)) return hhmm;
  const suffix = h >= 12 ? 'PM' : 'AM';
  const hour12 = h % 12 === 0 ? 12 : h % 12;
  return `${hour12}:${String(m).padStart(2, '0')} ${suffix}`;
}

export function parseHHMMToMinutes(hhmm) {
  if (!hhmm || typeof hhmm !== 'string') return null;
  const match = /^(\d{2}):(\d{2})/.exec(hhmm.trim());
  if (!match) return null;
  const h = Number(match[1]);
  const m = Number(match[2]);
  if (h < 0 || h > 23 || m < 0 || m > 59) return null;
  return h * 60 + m;
}

export function minutesToHHMM(totalMinutes) {
  const clamped = Math.max(0, Math.min(1439, Math.floor(Number(totalMinutes) || 0)));
  const h = Math.floor(clamped / 60);
  const m = clamped % 60;
  return `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}`;
}

export function formatPeriodRangeLabel(period) {
  if (!period) return '';
  const open = String(period.opening_time || '').slice(0, 5);
  const close = String(period.closing_time || '').slice(0, 5);
  const closesNextDay = Boolean(period.closes_next_day);
  if (open === '00:00' && close === '00:00' && closesNextDay) {
    return 'Open 24 hours';
  }
  return `${formatTime12Hour(open)} – ${formatTime12Hour(close)}${closesNextDay ? ' (+1d)' : ''}`;
}

export function formatTodayPeriodsSummary(todayPeriods = []) {
  if (!Array.isArray(todayPeriods) || todayPeriods.length === 0) {
    return 'Closed all day today';
  }
  return todayPeriods.map(formatPeriodRangeLabel).filter(Boolean).join(', ');
}

export function getManilaNowParts(now = new Date()) {
  try {
    const formatter = new Intl.DateTimeFormat('en-US', {
      timeZone: 'Asia/Manila',
      weekday: 'short',
      hour: '2-digit',
      minute: '2-digit',
      hourCycle: 'h23',
    });
    const parts = formatter.formatToParts(now);
    const weekday = parts.find((p) => p.type === 'weekday')?.value || 'Sun';
    const hour = Number(parts.find((p) => p.type === 'hour')?.value ?? 0) % 24;
    const minute = Number(parts.find((p) => p.type === 'minute')?.value ?? 0);
    const dowMap = { Sun: 0, Mon: 1, Tue: 2, Wed: 3, Thu: 4, Fri: 5, Sat: 6 };
    return {
      dayOfWeek: dowMap[weekday] ?? now.getDay(),
      time: `${String(hour).padStart(2, '0')}:${String(minute).padStart(2, '0')}`,
    };
  } catch {
    return {
      dayOfWeek: now.getDay(),
      time: `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`,
    };
  }
}

export function deriveOwnerTopbarStatus(profile) {
  if (!profile || typeof profile !== 'object') {
    return {
      state: 'loading',
      label: 'Status…',
      className: 'is-closed',
      isOpenToCustomers: false,
      acceptingOrders: false,
      withinSchedule: false,
      tempUnavailable: false,
      closureReason: null,
      todaySummary: '',
      dayName: '',
    };
  }

  const acceptingOrders = Boolean(profile.accepting_orders);
  const availability = profile.availability && typeof profile.availability === 'object'
    ? profile.availability
    : null;
  const withinSchedule = availability ? Boolean(availability.is_open) : acceptingOrders;
  const tempUnavailable = Boolean(availability?.temporarily_unavailable);
  const closureReason = availability?.closure_reason || null;
  const todayPeriods = Array.isArray(availability?.today_periods) ? availability.today_periods : [];
  const todaySummary = formatTodayPeriodsSummary(todayPeriods);
  const dow = typeof availability?.manila_day_of_week === 'number'
    ? availability.manila_day_of_week
    : getManilaNowParts().dayOfWeek;
  const dayName = DAY_NAMES_BY_DOW[dow] || 'Today';

  if (!acceptingOrders) {
    return {
      state: 'paused',
      label: 'Closed · Paused',
      className: 'is-closed',
      isOpenToCustomers: false,
      acceptingOrders: false,
      withinSchedule,
      tempUnavailable,
      closureReason,
      todaySummary,
      dayName,
    };
  }

  if (tempUnavailable) {
    return {
      state: 'temporary_closure',
      label: 'Closed · Closure',
      className: 'is-outside-hours',
      isOpenToCustomers: false,
      acceptingOrders: true,
      withinSchedule: false,
      tempUnavailable: true,
      closureReason,
      todaySummary: closureReason ? `Temporary closure (${closureReason})` : 'Temporary closure today',
      dayName,
    };
  }

  if (!withinSchedule) {
    return {
      state: 'outside_hours',
      label: 'Closed · Outside Hours',
      className: 'is-outside-hours',
      isOpenToCustomers: false,
      acceptingOrders: true,
      withinSchedule: false,
      tempUnavailable: false,
      closureReason: null,
      todaySummary,
      dayName,
    };
  }

  return {
    state: 'open',
    label: 'Open',
    className: 'is-open',
    isOpenToCustomers: true,
    acceptingOrders: true,
    withinSchedule: true,
    tempUnavailable: false,
    closureReason: null,
    todaySummary,
    dayName,
  };
}

/**
 * Builds a clean, overlap-safe PUT /api/restaurant/operating-hours payload
 * that opens today's schedule immediately in Asia/Manila while preserving all other days.
 */
export function buildOpenNowOperatingHoursPayload(existingRows = [], options = {}) {
  const fallbackManila = getManilaNowParts();
  const todayDow = typeof options.manilaDayOfWeek === 'number'
    ? options.manilaDayOfWeek
    : fallbackManila.dayOfWeek;
  const manilaTime = typeof options.manilaTime === 'string' && parseHHMMToMinutes(options.manilaTime) !== null
    ? options.manilaTime
    : fallbackManila.time;

  const currentMinutes = parseHHMMToMinutes(manilaTime) ?? 0;
  const roundedStartMinutes = Math.floor(currentMinutes / 30) * 30;
  const prevDow = (todayDow + 6) % 7;
  const dayLabel = DAY_NAMES_BY_DOW[todayDow] || 'Today';

  const safeRows = Array.isArray(existingRows) ? existingRows : [];

  // Calculate any overnight spillover from yesterday into today so we never overlap with prevDow.
  let prevSpilloverMinutes = 0;
  safeRows
    .filter((row) => Number(row.day_of_week) === prevDow && !row.is_closed)
    .forEach((row) => {
      const openMin = parseHHMMToMinutes(String(row.opening_time || ''));
      const closeMin = parseHHMMToMinutes(String(row.closing_time || ''));
      const closesNext = Boolean(row.closes_next_day);
      if (openMin === null || closeMin === null) return;
      const is24h = openMin === 0 && closeMin === 0 && closesNext;
      if (!is24h && (closesNext || closeMin <= openMin) && closeMin > prevSpilloverMinutes) {
        prevSpilloverMinutes = closeMin;
      }
    });

  const otherDayRows = [];
  for (let dow = 0; dow <= 6; dow += 1) {
    if (dow === todayDow) continue;
    const matching = safeRows.filter((row) => Number(row.day_of_week) === dow);
    if (matching.length === 0) {
      otherDayRows.push({ day_of_week: dow, is_closed: true });
    } else {
      matching.forEach((row) => {
        if (row.is_closed) {
          otherDayRows.push({ day_of_week: dow, is_closed: true });
        } else {
          otherDayRows.push({
            day_of_week: dow,
            opening_time: String(row.opening_time || '09:00').slice(0, 5),
            closing_time: String(row.closing_time || '21:00').slice(0, 5),
            closes_next_day: Boolean(row.closes_next_day),
            is_closed: false,
          });
        }
      });
    }
  }

  const todayOpenRows = safeRows
    .filter((row) => Number(row.day_of_week) === todayDow && !row.is_closed)
    .map((row) => {
      const openStr = String(row.opening_time || '09:00').slice(0, 5);
      const closeStr = String(row.closing_time || '21:00').slice(0, 5);
      const openMin = parseHHMMToMinutes(openStr) ?? 540;
      const closeMin = parseHHMMToMinutes(closeStr) ?? 1260;
      const closesNext = Boolean(row.closes_next_day ?? (closeMin <= openMin));
      const endMin = closesNext ? closeMin + 1440 : closeMin;
      return {
        day_of_week: todayDow,
        opening_time: openStr,
        closing_time: closeStr,
        closes_next_day: closesNext,
        is_closed: false,
        _start: openMin,
        _end: endMin,
      };
    })
    .sort((a, b) => a._start - b._start);

  let nextTodayRows;

  if (todayOpenRows.length === 0) {
    const startStr = prevSpilloverMinutes > 0 ? minutesToHHMM(prevSpilloverMinutes) : '00:00';
    nextTodayRows = [
      {
        day_of_week: todayDow,
        opening_time: startStr,
        closing_time: '00:00',
        closes_next_day: true,
        is_closed: false,
      },
    ];
  } else if (currentMinutes < todayOpenRows[0]._start) {
    const earliestSafeStart = Math.min(
      todayOpenRows[0]._start,
      Math.max(prevSpilloverMinutes, roundedStartMinutes),
    );
    nextTodayRows = todayOpenRows.map((row, index) => {
      const { _start, _end, ...clean } = row;
      if (index === 0) {
        return { ...clean, opening_time: minutesToHHMM(earliestSafeStart) };
      }
      return clean;
    });
  } else {
    // Check if currentMinutes falls in a gap between split shifts.
    let gapNextIndex = -1;
    for (let i = 0; i < todayOpenRows.length - 1; i += 1) {
      if (currentMinutes >= todayOpenRows[i]._end && currentMinutes < todayOpenRows[i + 1]._start) {
        gapNextIndex = i + 1;
        break;
      }
    }

    if (gapNextIndex !== -1) {
      const prevEnd = todayOpenRows[gapNextIndex - 1]._end;
      const newStart = Math.max(prevEnd, roundedStartMinutes);
      nextTodayRows = todayOpenRows.map((row, index) => {
        const { _start, _end, ...clean } = row;
        if (index === gapNextIndex) {
          return { ...clean, opening_time: minutesToHHMM(newStart) };
        }
        return clean;
      });
    } else {
      // After the final period ended today: extend the final period until midnight (00:00 +1d, end = 1440, zero spillover into tomorrow).
      const lastIndex = todayOpenRows.length - 1;
      nextTodayRows = todayOpenRows.map((row, index) => {
        const { _start, _end, ...clean } = row;
        if (index === lastIndex) {
          return {
            ...clean,
            closing_time: '00:00',
            closes_next_day: true,
          };
        }
        return clean;
      });
    }
  }

  const allRows = [...otherDayRows, ...nextTodayRows].sort((a, b) => {
    if (a.day_of_week !== b.day_of_week) return a.day_of_week - b.day_of_week;
    return String(a.opening_time || '').localeCompare(String(b.opening_time || ''));
  });

  return {
    rows: allRows,
    dayLabel,
    updatedRangeLabel: formatTodayPeriodsSummary(nextTodayRows),
  };
}
