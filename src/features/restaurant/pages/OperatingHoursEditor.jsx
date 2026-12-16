import { useCallback, useEffect, useState } from 'react';
import Badge from '../../../components/common/Badge';
import Button from '../../../components/common/Button';
import { ErrorState, LoadingSpinner } from '../../../components/feedback';
import ownerService from '../../../services/ownerService';
import { useRestaurantAccess } from '../access/useRestaurantAccess';
import {
  RESTAURANT_AVAILABILITY_UPDATED_EVENT,
  notifyRestaurantAvailabilityUpdated,
} from '../utils/ownerStorefrontStatusUtils';
import {
  OPERATING_DAYS,
  getLocalDateKey,
  isDayOpen24Hours,
  isRestaurantOpen,
  normalizeOperatingHours,
  validateOperatingHours,
} from '../profile/operatingHoursUtils';
import './OperatingHoursEditor.css';

const CLOSURE_TYPES = ['Holiday', 'Renovation', 'Private Event', 'Emergency', 'Maintenance'];
const WEEKDAY_KEYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'];
const WEEKEND_KEYS = ['saturday', 'sunday'];
const ALL_DAY_KEYS = OPERATING_DAYS.map(({ key }) => key);
const SHORT_DAY_LABELS = {
  monday: 'Mon',
  tuesday: 'Tue',
  wednesday: 'Wed',
  thursday: 'Thu',
  friday: 'Fri',
  saturday: 'Sat',
  sunday: 'Sun',
};
const CHIP_DAY_LABELS = {
  monday: 'M',
  tuesday: 'T',
  wednesday: 'W',
  thursday: 'T',
  friday: 'F',
  saturday: 'S',
  sunday: 'S',
};

const QUICK_PRESETS = [
  { id: 'mall', label: 'Mall (10–9)', open: '10:00', close: '21:00', is24h: false },
  { id: 'standard', label: 'Standard (11–10)', open: '11:00', close: '22:00', is24h: false },
  { id: 'early', label: 'Early (7–9)', open: '07:00', close: '21:00', is24h: false },
  { id: '247', label: '24/7', open: '00:00', close: '00:00', is24h: true },
];

function formatTime12h(hhmm) {
  if (!hhmm || typeof hhmm !== 'string') return '';
  const [hStr, mStr = '00'] = hhmm.split(':');
  const h = Number(hStr);
  const m = Number(mStr);
  if (Number.isNaN(h) || Number.isNaN(m)) return hhmm;
  const suffix = h >= 12 ? 'PM' : 'AM';
  const hour12 = h % 12 === 0 ? 12 : h % 12;
  return `${hour12}:${String(m).padStart(2, '0')} ${suffix}`;
}

const HALF_HOUR_OPTIONS = Array.from({ length: 48 }, (_, idx) => {
  const h = Math.floor(idx / 2);
  const m = (idx % 2) * 30;
  const value = `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}`;
  return { value, label: formatTime12h(value) };
});

function serializeDaySchedule(day) {
  if (!day || day.closed || !day.periods?.length) return 'closed';
  if (isDayOpen24Hours(day)) return '24h';
  return day.periods.map((p) => `${p.open}-${p.close}`).join(',');
}

function detectScheduleMode(weeklySchedule) {
  if (!weeklySchedule) return 'daily';
  const openDaySigs = ALL_DAY_KEYS
    .map((k) => serializeDaySchedule(weeklySchedule[k]))
    .filter((sig) => sig !== 'closed');

  if (openDaySigs.length === 0 || new Set(openDaySigs).size <= 1) {
    return 'daily';
  }

  const weekdaySigs = new Set(WEEKDAY_KEYS.map((k) => serializeDaySchedule(weeklySchedule[k])));
  const weekendSigs = new Set(WEEKEND_KEYS.map((k) => serializeDaySchedule(weeklySchedule[k])));
  if (weekdaySigs.size === 1 && weekendSigs.size === 1) {
    return 'weekday_weekend';
  }

  return 'custom';
}

function formatDaySummary(day) {
  if (!day || day.closed || !day.periods?.length) return 'Closed';
  if (isDayOpen24Hours(day)) return 'Open 24h';
  return day.periods
    .map((p) => {
      const overnight = p.close < p.open || p.closesNextDay;
      return `${formatTime12h(p.open)}–${formatTime12h(p.close)}${overnight ? ' (+1d)' : ''}`;
    })
    .join(', ');
}

function buildCustomerPreview(weeklySchedule) {
  if (!weeklySchedule) return '';
  const groups = [];
  ALL_DAY_KEYS.forEach((key) => {
    const sig = serializeDaySchedule(weeklySchedule[key]);
    const text = formatDaySummary(weeklySchedule[key]);
    const prev = groups[groups.length - 1];
    if (prev && prev.sig === sig) {
      prev.end = key;
      prev.count += 1;
    } else {
      groups.push({ start: key, end: key, sig, text, count: 1 });
    }
  });

  if (groups.length === 1) {
    if (groups[0].sig === 'closed') return 'Closed all week';
    if (groups[0].sig === '24h') return 'Open 24/7 (Every day)';
    return `Open daily · ${groups[0].text}`;
  }

  return groups
    .map((g) => {
      const range = g.start === g.end
        ? SHORT_DAY_LABELS[g.start]
        : `${SHORT_DAY_LABELS[g.start]}–${SHORT_DAY_LABELS[g.end]}`;
      return `${range}: ${g.text}`;
    })
    .join(' · ');
}

function TimeSelect({ value, onChange, disabled, ariaLabel }) {
  const normalized = String(value || '09:00').slice(0, 5);
  const hasExact = HALF_HOUR_OPTIONS.some((opt) => opt.value === normalized);
  const options = hasExact
    ? HALF_HOUR_OPTIONS
    : [...HALF_HOUR_OPTIONS, { value: normalized, label: formatTime12h(normalized) }]
        .sort((a, b) => a.value.localeCompare(b.value));

  return (
    <select
      className="hours-time-select"
      value={normalized}
      disabled={disabled}
      aria-label={ariaLabel}
      onChange={(e) => onChange(e.target.value)}
    >
      {options.map((opt) => (
        <option key={opt.value} value={opt.value}>{opt.label}</option>
      ))}
    </select>
  );
}

function createClosureDraft() {
  return { type: 'Holiday', startDate: '', endDate: '', reason: '' };
}

function createId() {
  return typeof crypto !== 'undefined' && crypto.randomUUID
    ? crypto.randomUUID()
    : `closure-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
}

const DAY_KEY_TO_DOW = {
  sunday: 0,
  monday: 1,
  tuesday: 2,
  wednesday: 3,
  thursday: 4,
  friday: 5,
  saturday: 6,
};
const DOW_TO_DAY_KEY = {
  0: 'sunday',
  1: 'monday',
  2: 'tuesday',
  3: 'wednesday',
  4: 'thursday',
  5: 'friday',
  6: 'saturday',
};

function fromBackendHours(rows = [], profile = null, closures = []) {
  const weeklySchedule = {};
  OPERATING_DAYS.forEach(({ key }) => {
    weeklySchedule[key] = { closed: true, periods: [] };
  });

  rows.forEach((row) => {
    const key = DOW_TO_DAY_KEY[Number(row.day_of_week)];
    if (!key) return;
    if (row.is_closed) {
      weeklySchedule[key] = { closed: true, periods: [] };
      return;
    }
    weeklySchedule[key].closed = false;
    weeklySchedule[key].periods.push({
      id: row.id ? String(row.id) : createId(),
      open: String(row.opening_time || '09:00').slice(0, 5),
      close: String(row.closing_time || '21:00').slice(0, 5),
      closesNextDay: Boolean(row.closes_next_day),
    });
  });

  const temporaryClosures = (closures || []).map((c) => ({
    id: String(c.id),
    backendId: Number(c.id),
    type: 'Temporary closure',
    startDate: c.closure_date,
    endDate: c.closure_date,
    reason: c.reason || 'Temporary closure',
  }));

  return normalizeOperatingHours({
    weeklySchedule,
    acceptingOrders: profile ? Boolean(profile.accepting_orders) : true,
    acceptingReservations: profile ? Boolean(profile.accepting_reservations) : true,
    temporaryClosures,
  });
}

function expandClosureDates(startDate, endDate) {
  const dates = [];
  const start = new Date(`${startDate}T00:00:00Z`);
  const end = new Date(`${endDate}T00:00:00Z`);
  if (Number.isNaN(start.getTime()) || Number.isNaN(end.getTime()) || end < start) {
    return [];
  }
  const cursor = new Date(start);
  let guard = 0;
  while (cursor <= end && guard < 31) {
    dates.push(cursor.toISOString().slice(0, 10));
    cursor.setUTCDate(cursor.getUTCDate() + 1);
    guard += 1;
  }
  return dates;
}

function toBackendHoursPayload(hours) {
  const rows = [];
  OPERATING_DAYS.forEach(({ key }) => {
    const dow = DAY_KEY_TO_DOW[key];
    const day = hours.weeklySchedule[key];
    if (!day || day.closed || !day.periods.length) {
      rows.push({ day_of_week: dow, is_closed: true });
      return;
    }
    day.periods.forEach((period) => {
      const open = String(period.open || '09:00').slice(0, 5);
      const close = String(period.close || '21:00').slice(0, 5);
      rows.push({
        day_of_week: dow,
        opening_time: open,
        closing_time: close,
        closes_next_day: Boolean(period.closesNextDay || close <= open),
        is_closed: false,
      });
    });
  });
  return rows;
}

export default function OperatingHoursEditor({ restaurantId }) {
  const access = useRestaurantAccess();
  const canManageHours = access.canAccess(['business.hours.manage']);
  const [hours, setHours] = useState(null);
  const [initial, setInitial] = useState(null);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [saved, setSaved] = useState(false);
  const [closureDraft, setClosureDraft] = useState(null);
  const [editingClosureId, setEditingClosureId] = useState(null);
  const [scheduleMode, setScheduleMode] = useState('daily');

  const loadHours = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const [rows, profile, closures] = await Promise.all([
        ownerService.getOperatingHours(restaurantId),
        ownerService.getProfile(restaurantId),
        ownerService.getClosures(restaurantId).catch(() => []),
      ]);
      const current = fromBackendHours(rows, profile, closures);
      setHours(current);
      setInitial(current);
      setScheduleMode(detectScheduleMode(current.weeklySchedule));
      setSaved(false);
      setClosureDraft(null);
      setEditingClosureId(null);
    } catch (loadError) {
      setError(loadError.message || 'Unable to load restaurant operating hours.');
    } finally {
      setLoading(false);
    }
  }, [restaurantId]);

  useEffect(() => {
    loadHours();
  }, [loadHours]);

  useEffect(() => {
    if (typeof window === 'undefined') return undefined;
    const handleExternalSync = (event) => {
      if (event?.detail?.source === 'hours-editor') return;
      const targetId = event?.detail?.restaurantId;
      if (targetId && String(targetId) !== String(restaurantId)) return;
      loadHours();
    };
    window.addEventListener(RESTAURANT_AVAILABILITY_UPDATED_EVENT, handleExternalSync);
    return () => {
      window.removeEventListener(RESTAURANT_AVAILABILITY_UPDATED_EVENT, handleExternalSync);
    };
  }, [loadHours, restaurantId]);

  function updateHours(update) {
    setHours((current) => normalizeOperatingHours(typeof update === 'function' ? update(current) : update));
    setSaved(false);
    setError('');
  }

  function updateDay(dayKey, update) {
    updateHours((current) => ({
      ...current,
      weeklySchedule: {
        ...current.weeklySchedule,
        [dayKey]: { ...current.weeklySchedule[dayKey], ...update },
      },
    }));
  }

  function updatePeriod(dayKey, periodId, field, value) {
    updateDay(dayKey, {
      periods: hours.weeklySchedule[dayKey].periods.map((period) => {
        if (period.id !== periodId) return period;
        const next = { ...period, [field]: value };
        next.closesNextDay = next.close < next.open;
        return next;
      }),
    });
  }

  function setDaysSchedule(targetKeys, nextDayState) {
    updateHours((current) => {
      const nextSchedule = { ...current.weeklySchedule };
      targetKeys.forEach((key) => {
        nextSchedule[key] = {
          closed: Boolean(nextDayState.closed),
          periods: nextDayState.closed
            ? []
            : (nextDayState.periods || []).map((p) => ({
                ...p,
                id: createId(),
                closesNextDay: Boolean(p.closesNextDay || (p.close < p.open) || (p.open === '00:00' && p.close === '00:00')),
              })),
        };
      });
      return { ...current, weeklySchedule: nextSchedule };
    });
  }

  function setGroupMode(targetKeys, mode, fallbackPeriods) {
    if (mode === 'closed') {
      setDaysSchedule(targetKeys, { closed: true, periods: [] });
      return;
    }
    if (mode === '24h') {
      setDaysSchedule(targetKeys, {
        closed: false,
        periods: [{ id: createId(), open: '00:00', close: '00:00', closesNextDay: true }],
      });
      return;
    }
    const basePeriods = Array.isArray(fallbackPeriods) && fallbackPeriods.length > 0
      ? fallbackPeriods
      : [{ id: createId(), open: '11:00', close: '22:00', closesNextDay: false }];
    setDaysSchedule(targetKeys, { closed: false, periods: basePeriods });
  }

  function updateGroupPeriod(targetKeys, periodIndex, field, value, currentPeriods) {
    const nextPeriods = (currentPeriods || []).map((p, idx) => {
      if (idx !== periodIndex) return { ...p };
      const updated = { ...p, [field]: value };
      updated.closesNextDay = updated.close < updated.open;
      return updated;
    });
    setDaysSchedule(targetKeys, { closed: false, periods: nextPeriods });
  }

  function addGroupPeriod(targetKeys, currentPeriods) {
    const nextPeriods = [
      ...(currentPeriods || []),
      { id: createId(), open: '17:00', close: '22:00', closesNextDay: false },
    ];
    setDaysSchedule(targetKeys, { closed: false, periods: nextPeriods });
  }

  function removeGroupPeriod(targetKeys, periodIndex, currentPeriods) {
    const nextPeriods = (currentPeriods || []).filter((_, idx) => idx !== periodIndex);
    setDaysSchedule(targetKeys, { closed: false, periods: nextPeriods });
  }

  function applyPreset(preset) {
    const openDays = ALL_DAY_KEYS.filter((k) => !hours.weeklySchedule[k]?.closed);
    const targetKeys = preset.is24h || openDays.length === 0 ? ALL_DAY_KEYS : openDays;
    if (preset.is24h) {
      setDaysSchedule(ALL_DAY_KEYS, {
        closed: false,
        periods: [{ id: createId(), open: '00:00', close: '00:00', closesNextDay: true }],
      });
      setScheduleMode('daily');
    } else {
      setDaysSchedule(targetKeys, {
        closed: false,
        periods: [{ id: createId(), open: preset.open, close: preset.close, closesNextDay: preset.close < preset.open }],
      });
      if (targetKeys.length === 7 || openDays.length > 0) {
        setScheduleMode('daily');
      }
    }
  }

  function toggleDailyOpenDay(dayKey, templateDay) {
    const isCurrentlyClosed = Boolean(hours.weeklySchedule[dayKey]?.closed);
    if (!isCurrentlyClosed) {
      updateDay(dayKey, { closed: true, periods: [] });
      return;
    }
    const is24 = templateDay && isDayOpen24Hours(templateDay);
    const periods = is24
      ? [{ id: createId(), open: '00:00', close: '00:00', closesNextDay: true }]
      : (templateDay?.periods?.length
          ? templateDay.periods.map((p) => ({ ...p, id: createId() }))
          : [{ id: createId(), open: '11:00', close: '22:00', closesNextDay: false }]);
    updateDay(dayKey, { closed: false, periods });
  }

  function copyDayToAll(sourceDayKey) {
    const source = hours?.weeklySchedule?.[sourceDayKey];
    if (!source) return;
    setDaysSchedule(ALL_DAY_KEYS, source);
  }

  function addPeriod(dayKey) {
    updateDay(dayKey, {
      closed: false,
      periods: [
        ...hours.weeklySchedule[dayKey].periods,
        { id: createId(), open: '14:00', close: '17:00' },
      ],
    });
  }

  function removePeriod(dayKey, periodId) {
    updateDay(dayKey, {
      periods: hours.weeklySchedule[dayKey].periods.filter((period) => period.id !== periodId),
    });
  }

  function startEditingClosure(closure) {
    setClosureDraft({ ...closure });
    setEditingClosureId(closure.id);
  }

  async function saveClosureDraft(event) {
    event.preventDefault();
    const candidate = { ...hours, temporaryClosures: [...hours.temporaryClosures, { ...closureDraft, id: editingClosureId || createId() }] };
    const validation = validateOperatingHours(candidate);
    if (validation) {
      setError(validation);
      return;
    }

    const dates = expandClosureDates(closureDraft.startDate, closureDraft.endDate);
    if (dates.length === 0) {
      setError('Select a valid start and end date for the closure.');
      return;
    }

    setSaving(true);
    setError('');
    try {
      if (editingClosureId) {
        const prevClosure = hours.temporaryClosures.find((c) => c.id === editingClosureId);
        if (prevClosure?.backendId) {
          await ownerService.deleteClosure(restaurantId, prevClosure.backendId);
        }
      }

      const reasonText = closureDraft.reason?.trim()
        ? `${closureDraft.type}: ${closureDraft.reason.trim()}`.slice(0, 255)
        : closureDraft.type;

      for (const d of dates) {
        await ownerService.createClosure(restaurantId, {
          closure_date: d,
          reason: reasonText,
        });
      }

      const freshClosures = await ownerService.getClosures(restaurantId);
      const nextList = freshClosures.map((c) => ({
        id: String(c.id),
        backendId: Number(c.id),
        type: 'Temporary closure',
        startDate: c.closure_date,
        endDate: c.closure_date,
        reason: c.reason || 'Temporary closure',
      }));
      updateHours({ ...hours, temporaryClosures: nextList });
      setClosureDraft(null);
      setEditingClosureId(null);
      notifyRestaurantAvailabilityUpdated({ restaurantId, source: 'hours-editor' });
    } catch (closureErr) {
      setError(closureErr?.message || 'Unable to save temporary closure.');
    } finally {
      setSaving(false);
    }
  }

  async function removeClosure(closureId) {
    const target = hours.temporaryClosures.find((c) => c.id === closureId);
    setSaving(true);
    setError('');
    try {
      if (target?.backendId) {
        await ownerService.deleteClosure(restaurantId, target.backendId);
      }
      updateHours({
        ...hours,
        temporaryClosures: hours.temporaryClosures.filter((closure) => closure.id !== closureId),
      });
      if (editingClosureId === closureId) {
        setClosureDraft(null);
        setEditingClosureId(null);
      }
      notifyRestaurantAvailabilityUpdated({ restaurantId, source: 'hours-editor' });
    } catch (closureErr) {
      setError(closureErr?.message || 'Unable to remove temporary closure.');
    } finally {
      setSaving(false);
    }
  }

  async function saveHours(event) {
    event.preventDefault();
    if (saving) return;
    const validation = validateOperatingHours(hours);
    if (validation) {
      setError(validation);
      return;
    }
    setSaving(true);
    setError('');
    try {
      const payload = toBackendHoursPayload(hours);
      const [savedRows, savedProfile] = await Promise.all([
        ownerService.updateOperatingHours(restaurantId, payload),
        ownerService.updateAcceptingStatus(restaurantId, {
          accepting_orders: Boolean(hours.acceptingOrders),
          accepting_reservations: Boolean(hours.acceptingReservations),
        }),
      ]);
      const updated = {
        ...fromBackendHours(savedRows, savedProfile),
        temporaryClosures: hours.temporaryClosures,
      };
      setHours(updated);
      setInitial(updated);
      setSaved(true);
      notifyRestaurantAvailabilityUpdated({ restaurantId, source: 'hours-editor' });
    } catch (saveError) {
      const firstErr = saveError?.errors ? Object.values(saveError.errors).flat()[0] : null;
      setError(firstErr || saveError.message || 'Unable to save restaurant operating hours.');
    } finally {
      setSaving(false);
    }
  }

  if (loading) {
    return <section className="owner-profile-card hours-editor-card" aria-label="Operating hours"><LoadingSpinner label="Loading operating hours..." /></section>;
  }
  if (!hours) {
    return <section className="owner-profile-card hours-editor-card" aria-label="Operating hours"><ErrorState description={error || 'Operating hours are unavailable.'} onRetry={loadHours} /></section>;
  }

  const openNow = isRestaurantOpen(hours, hours.temporaryClosures);
  const isDirty = JSON.stringify(hours) !== JSON.stringify(initial);
  const todayKey = OPERATING_DAYS[(new Date().getDay() + 6) % 7].key;

  return (
    <section className="owner-profile-card hours-editor-card" aria-labelledby="operating-hours-heading">
      <div className="owner-profile-section-heading hours-editor-heading">
        <div>
          <h2 id="operating-hours-heading">Operating hours</h2>
          <p>Set weekly service periods, temporary closures, and whether customers can place requests.</p>
        </div>
        <Badge variant={openNow ? 'success' : 'default'} dot>{openNow ? 'Open now' : 'Closed now'}</Badge>
      </div>

      {error && <p className="owner-profile-error" role="alert">{error}</p>}
      {saved && <p className="owner-profile-success" role="status">Operating hours and availability saved.</p>}

      <form onSubmit={saveHours}>
        {canManageHours && (
          <div className="hours-toolbar-stack">
            <div className="hours-style-tabs" role="tablist" aria-label="Schedule editing style">
              {[
                { id: 'daily', label: 'Same every day' },
                { id: 'weekday_weekend', label: 'Weekdays & Weekends' },
                { id: 'custom', label: 'Custom per day' },
              ].map((tab) => (
                <button
                  key={tab.id}
                  type="button"
                  role="tab"
                  aria-selected={scheduleMode === tab.id}
                  disabled={saving}
                  className={`hours-style-tab ${scheduleMode === tab.id ? 'is-active' : ''}`}
                  onClick={() => setScheduleMode(tab.id)}
                >
                  {tab.label}
                </button>
              ))}
            </div>

            <div className="hours-presets-row" role="group" aria-label="Quick restaurant presets">
              <span className="hours-presets-label">Presets:</span>
              {QUICK_PRESETS.map((preset) => (
                <button
                  key={preset.id}
                  type="button"
                  className="hours-preset-btn"
                  disabled={saving}
                  onClick={() => applyPreset(preset)}
                >
                  {preset.label}
                </button>
              ))}
            </div>
          </div>
        )}

        {scheduleMode === 'daily' && (() => {
          const openDayKeys = ALL_DAY_KEYS.filter((k) => !hours.weeklySchedule[k]?.closed);
          const templateKey = openDayKeys[0] || 'monday';
          const templateDay = hours.weeklySchedule[templateKey];
          const isAllClosed = openDayKeys.length === 0;
          const is24 = !isAllClosed && isDayOpen24Hours(templateDay);
          const mode = isAllClosed ? 'closed' : (is24 ? '24h' : 'open');
          const disabled = !canManageHours || saving;
          const targetKeys = openDayKeys.length > 0 ? openDayKeys : ALL_DAY_KEYS;
          const customPeriods = !is24 && templateDay?.periods?.length
            ? templateDay.periods
            : [{ id: 'daily-0', open: '11:00', close: '22:00', closesNextDay: false }];

          return (
            <div className="hours-simple-card">
              <div className="hours-simple-days">
                <div className="hours-simple-days__head">
                  <span className="hours-simple-label">Open days</span>
                  <span className="hours-simple-hint">Tap a day to mark it closed</span>
                </div>
                <div className="hours-quick-chips" role="group" aria-label="Toggle open days">
                  {OPERATING_DAYS.map(({ key, label }) => {
                    const isOpen = !hours.weeklySchedule[key]?.closed;
                    return (
                      <button
                        key={key}
                        type="button"
                        aria-pressed={isOpen}
                        aria-label={`${label}: ${isOpen ? 'Open' : 'Closed'}`}
                        title={`${label} (${isOpen ? 'Open' : 'Closed'})`}
                        disabled={disabled}
                        className={`hours-day-chip ${isOpen ? 'is-selected' : ''}`}
                        onClick={() => toggleDailyOpenDay(key, templateDay)}
                      >
                        {CHIP_DAY_LABELS[key]}
                      </button>
                    );
                  })}
                </div>
              </div>

              <div className="hours-simple-hours">
                <div className="hours-day-head">
                  <span className="hours-simple-label">
                    {openDayKeys.length === 7 ? 'Daily hours' : openDayKeys.length === 0 ? 'Status' : `Hours (${openDayKeys.length} open days)`}
                  </span>
                  <div className="hours-mode-segment" role="group" aria-label="Daily schedule mode">
                    {[
                      { value: 'open', label: 'Open' },
                      { value: '24h', label: '24h' },
                      { value: 'closed', label: 'Closed' },
                    ].map((opt) => (
                      <button
                        key={opt.value}
                        type="button"
                        aria-pressed={mode === opt.value}
                        disabled={disabled}
                        className={`hours-mode-btn ${mode === opt.value ? 'is-active' : ''}`}
                        onClick={() => setGroupMode(opt.value === 'closed' ? ALL_DAY_KEYS : targetKeys, opt.value, customPeriods)}
                      >
                        {opt.label}
                      </button>
                    ))}
                  </div>
                </div>

                {mode === 'closed' && (
                  <span className="hours-closed-label">Closed all week — tap any day above or switch to Open</span>
                )}

                {mode === '24h' && (
                  <span className="hours-24h-badge">Open 24 hours (00:00 – 24:00)</span>
                )}

                {mode === 'open' && (
                  <div className="hours-periods">
                    {customPeriods.map((period, index) => {
                      const isOvernight = period.close < period.open;
                      return (
                        <div className="hours-period-row" key={period.id || index}>
                          <TimeSelect
                            value={period.open}
                            disabled={disabled}
                            ariaLabel={`Daily period ${index + 1} opening time`}
                            onChange={(val) => updateGroupPeriod(targetKeys, index, 'open', val, customPeriods)}
                          />
                          <span className="hours-time-dash" aria-hidden="true">–</span>
                          <TimeSelect
                            value={period.close}
                            disabled={disabled}
                            ariaLabel={`Daily period ${index + 1} closing time`}
                            onChange={(val) => updateGroupPeriod(targetKeys, index, 'close', val, customPeriods)}
                          />
                          {isOvernight && <span className="hours-next-day-pill">Next day</span>}
                          {customPeriods.length > 1 && (
                            <button
                              type="button"
                              className="hours-remove-period"
                              disabled={disabled}
                              aria-label={`Remove period ${index + 1}`}
                              title="Remove period"
                              onClick={() => removeGroupPeriod(targetKeys, index, customPeriods)}
                            >
                              ×
                            </button>
                          )}
                          {index === customPeriods.length - 1 && (
                            <button
                              type="button"
                              className="hours-add-period"
                              disabled={disabled}
                              onClick={() => addGroupPeriod(targetKeys, customPeriods)}
                            >
                              + Split
                            </button>
                          )}
                        </div>
                      );
                    })}
                  </div>
                )}
              </div>
            </div>
          );
        })()}

        {scheduleMode === 'weekday_weekend' && (
          <div className="hours-weekly-list">
            {[
              { id: 'weekdays', label: 'Weekdays', sub: 'Mon – Fri', keys: WEEKDAY_KEYS, repKey: 'monday' },
              { id: 'weekends', label: 'Weekends', sub: 'Sat – Sun', keys: WEEKEND_KEYS, repKey: 'saturday' },
            ].map((group) => {
              const repDay = hours.weeklySchedule[group.repKey];
              const is24 = isDayOpen24Hours(repDay);
              const mode = repDay.closed ? 'closed' : (is24 ? '24h' : 'open');
              const disabled = !canManageHours || saving;
              const periods = !repDay.closed && !is24 && repDay.periods?.length
                ? repDay.periods
                : [{ id: `${group.id}-0`, open: '11:00', close: '22:00', closesNextDay: false }];

              return (
                <div key={group.id} className="hours-day-row">
                  <div className="hours-day-head">
                    <div className="hours-day-name">
                      <span>{group.label}</span>
                      <span className="hours-group-sub">{group.sub}</span>
                    </div>
                    <div className="hours-mode-segment" role="group" aria-label={`${group.label} status`}>
                      {[
                        { value: 'open', label: 'Open' },
                        { value: '24h', label: '24h' },
                        { value: 'closed', label: 'Closed' },
                      ].map((opt) => (
                        <button
                          key={opt.value}
                          type="button"
                          aria-pressed={mode === opt.value}
                          disabled={disabled}
                          className={`hours-mode-btn ${mode === opt.value ? 'is-active' : ''}`}
                          onClick={() => setGroupMode(group.keys, opt.value, periods)}
                        >
                          {opt.label}
                        </button>
                      ))}
                    </div>
                  </div>

                  <div className="hours-day-body">
                    {mode === 'closed' && <span className="hours-closed-label">Closed</span>}
                    {mode === '24h' && <span className="hours-24h-badge">Open 24 hours (00:00 – 24:00)</span>}
                    {mode === 'open' && (
                      <div className="hours-periods">
                        {periods.map((period, index) => {
                          const isOvernight = period.close < period.open;
                          return (
                            <div className="hours-period-row" key={period.id || index}>
                              <TimeSelect
                                value={period.open}
                                disabled={disabled}
                                ariaLabel={`${group.label} period ${index + 1} opening time`}
                                onChange={(val) => updateGroupPeriod(group.keys, index, 'open', val, periods)}
                              />
                              <span className="hours-time-dash" aria-hidden="true">–</span>
                              <TimeSelect
                                value={period.close}
                                disabled={disabled}
                                ariaLabel={`${group.label} period ${index + 1} closing time`}
                                onChange={(val) => updateGroupPeriod(group.keys, index, 'close', val, periods)}
                              />
                              {isOvernight && <span className="hours-next-day-pill">Next day</span>}
                              {periods.length > 1 && (
                                <button
                                  type="button"
                                  className="hours-remove-period"
                                  disabled={disabled}
                                  aria-label={`Remove ${group.label} period ${index + 1}`}
                                  title="Remove period"
                                  onClick={() => removeGroupPeriod(group.keys, index, periods)}
                                >
                                  ×
                                </button>
                              )}
                              {index === periods.length - 1 && (
                                <button
                                  type="button"
                                  className="hours-add-period"
                                  disabled={disabled}
                                  onClick={() => addGroupPeriod(group.keys, periods)}
                                >
                                  + Split
                                </button>
                              )}
                            </div>
                          );
                        })}
                      </div>
                    )}
                  </div>
                </div>
              );
            })}
          </div>
        )}

        {scheduleMode === 'custom' && (
          <div className="hours-weekly-list">
            {OPERATING_DAYS.map(({ key, label }) => {
              const day = hours.weeklySchedule[key];
              const is24Hours = isDayOpen24Hours(day);
              const dayMode = day.closed ? 'closed' : (is24Hours ? '24h' : 'open');
              const disabled = !canManageHours || saving;

              return (
                <div key={key} className={`hours-day-row${todayKey === key ? ' is-today' : ''}`}>
                  <div className="hours-day-head">
                    <div className="hours-day-name">
                      <span className="hours-day-label-full">{label}</span>
                      <span className="hours-day-label-short" aria-hidden="true">{SHORT_DAY_LABELS[key]}</span>
                      {todayKey === key && <span className="hours-today-pill">Today</span>}
                    </div>

                    <div className="hours-mode-segment" role="group" aria-label={`${label} status`}>
                      {[
                        { value: 'open', label: 'Open' },
                        { value: '24h', label: '24h' },
                        { value: 'closed', label: 'Closed' },
                      ].map((opt) => (
                        <button
                          key={opt.value}
                          type="button"
                          aria-pressed={dayMode === opt.value}
                          disabled={disabled}
                          className={`hours-mode-btn ${dayMode === opt.value ? 'is-active' : ''}`}
                          onClick={() => setGroupMode([key], opt.value, !day.closed && !is24Hours ? day.periods : null)}
                        >
                          {opt.label}
                        </button>
                      ))}
                    </div>
                  </div>

                  <div className="hours-day-body">
                    {dayMode === 'closed' && (
                      <span className="hours-closed-label">Closed all day</span>
                    )}

                    {dayMode === '24h' && (
                      <span className="hours-24h-badge">Open 24 hours (00:00 – 24:00)</span>
                    )}

                    {dayMode === 'open' && (
                      <div className="hours-periods">
                        {day.periods.map((period, index) => {
                          const isOvernight = period.close < period.open;
                          return (
                            <div className="hours-period-row" key={period.id}>
                              <TimeSelect
                                value={period.open}
                                disabled={disabled}
                                ariaLabel={`${label} period ${index + 1} opening time`}
                                onChange={(val) => updatePeriod(key, period.id, 'open', val)}
                              />
                              <span className="hours-time-dash" aria-hidden="true">–</span>
                              <TimeSelect
                                value={period.close}
                                disabled={disabled}
                                ariaLabel={`${label} period ${index + 1} closing time`}
                                onChange={(val) => updatePeriod(key, period.id, 'close', val)}
                              />
                              {isOvernight && <span className="hours-next-day-pill">Next day</span>}
                              {day.periods.length > 1 && (
                                <button
                                  type="button"
                                  className="hours-remove-period"
                                  disabled={disabled}
                                  aria-label={`Remove ${label} period ${index + 1}`}
                                  title="Remove period"
                                  onClick={() => removePeriod(key, period.id)}
                                >
                                  ×
                                </button>
                              )}
                              {index === day.periods.length - 1 && (
                                <button
                                  type="button"
                                  className="hours-add-period"
                                  disabled={disabled}
                                  aria-label={`Add split shift for ${label}`}
                                  title="Add split shift"
                                  onClick={() => addPeriod(key)}
                                >
                                  + Split
                                </button>
                              )}
                            </div>
                          );
                        })}
                      </div>
                    )}

                    {canManageHours && (
                      <button
                        type="button"
                        className="hours-copy-all-btn"
                        disabled={saving}
                        title={`Copy ${label}'s schedule to all 7 days`}
                        onClick={() => copyDayToAll(key)}
                      >
                        Copy all
                      </button>
                    )}
                  </div>
                </div>
              );
            })}
          </div>
        )}

        <div className="hours-customer-preview" aria-live="polite">
          <span className="hours-customer-preview__label">Storefront preview:</span>
          <span className="hours-customer-preview__text">{buildCustomerPreview(hours.weeklySchedule)}</span>
        </div>

        <div className="hours-acceptance-controls">
          <label>
            <input
              type="checkbox"
              checked={hours.acceptingOrders}
              disabled={!canManageHours || saving}
              onChange={(event) => updateHours({ ...hours, acceptingOrders: event.target.checked })}
            />
            <span><strong>Accepting Orders</strong><small>{hours.acceptingOrders ? 'Customers can start orders while open.' : 'New customer orders are blocked.'}</small></span>
          </label>
          <label>
            <input
              type="checkbox"
              checked={hours.acceptingReservations}
              disabled={!canManageHours || saving}
              onChange={(event) => updateHours({ ...hours, acceptingReservations: event.target.checked })}
            />
            <span><strong>Accepting Reservations</strong><small>{hours.acceptingReservations ? 'Customers can request reservations during open periods.' : 'New reservation requests are blocked.'}</small></span>
          </label>
        </div>

        <div className="hours-closures-section">
          <div className="hours-closures-heading">
            <div><h3>Temporary closures</h3><p>Closures apply to the full date range, including the end date.</p></div>
            {canManageHours && <Button type="button" variant="outline" size="sm" onClick={() => { setClosureDraft(createClosureDraft()); setEditingClosureId(null); }}>Add closure</Button>}
          </div>
          {hours.temporaryClosures.length === 0
            ? <p className="hours-empty-state">No temporary closures have been added.</p>
            : <ul className="hours-closure-list">
              {hours.temporaryClosures.map((closure) => {
                const expired = closure.endDate < getLocalDateKey();
                return (
                  <li key={closure.id} className={expired ? 'is-expired' : ''}>
                    <div><strong>{closure.type}</strong><span>{closure.startDate} – {closure.endDate}</span><p>{closure.reason}</p></div>
                    <div className="hours-closure-actions">
                      <Badge variant={expired ? 'default' : 'warning'}>{expired ? 'Expired' : 'Scheduled'}</Badge>
                      {canManageHours && <button type="button" onClick={() => startEditingClosure(closure)}>Edit</button>}
                      {canManageHours && <button type="button" onClick={() => removeClosure(closure.id)}>Remove</button>}
                    </div>
                  </li>
                );
              })}
            </ul>}

          {closureDraft && (
            <fieldset className="hours-closure-editor" disabled={saving}>
              <legend>{editingClosureId ? 'Edit temporary closure' : 'New temporary closure'}</legend>
              <label>Closure type
                <select value={closureDraft.type} onChange={(event) => setClosureDraft({ ...closureDraft, type: event.target.value })}>
                  {CLOSURE_TYPES.map((type) => <option key={type}>{type}</option>)}
                </select>
              </label>
              <label>Start date
                <input type="date" value={closureDraft.startDate} onChange={(event) => setClosureDraft({ ...closureDraft, startDate: event.target.value })} />
              </label>
              <label>End date
                <input type="date" value={closureDraft.endDate} min={closureDraft.startDate || undefined} onChange={(event) => setClosureDraft({ ...closureDraft, endDate: event.target.value })} />
              </label>
              <label className="hours-closure-reason">Reason
                <input type="text" maxLength={240} value={closureDraft.reason} onChange={(event) => setClosureDraft({ ...closureDraft, reason: event.target.value })} placeholder="e.g. Private event" />
              </label>
              <div className="hours-editor-actions">
                <Button type="button" variant="ghost" onClick={() => { setClosureDraft(null); setEditingClosureId(null); }}>Cancel</Button>
                <Button type="button" onClick={saveClosureDraft}>{editingClosureId ? 'Update closure' : 'Add closure'}</Button>
              </div>
            </fieldset>
          )}
        </div>

        {!canManageHours && <p className="owner-profile-readonly" role="status">You can view hours, but need the business.hours.manage permission to change them.</p>}
        {canManageHours && <div className="hours-save-actions"><Button type="submit" loading={saving} disabled={!isDirty || saving}>Save hours and availability</Button></div>}
      </form>
    </section>
  );
}
