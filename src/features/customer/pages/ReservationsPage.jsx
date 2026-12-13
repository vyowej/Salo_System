import UiIcon from '../../../components/common/AppIcons';
import { useState, useEffect, useMemo, useCallback } from 'react';
import { Link } from 'react-router-dom';
import CustomerLayout from '../../../layouts/CustomerLayout';
import customerService from '../../../services/customerService';
import publicRestaurantService from '../../../services/publicRestaurantService';
import ReservationPreOrderSection from '../components/ReservationPreOrderSection';
import Button from '../../../components/common/Button';
import Badge from '../../../components/common/Badge';
import Modal from '../../../components/common/Modal';
import {
  AlertIcon,
  CalendarIcon,
  ClipboardIcon,
  CreditCardIcon,
  PhoneIcon,
  SearchIcon,
  TableIcon,
  UsersIcon,
} from '../../../components/common/ReservationIcons';
import './CustomerRecords.css';
import './CustomerReservationsPage.css';

function localDateKey(date) {
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

function formatManilaDateTime(isoString) {
  if (!isoString) return '';
  try {
    const dt = new Date(isoString);
    if (Number.isNaN(dt.getTime())) return isoString;
    return dt.toLocaleString('en-PH', {
      timeZone: 'Asia/Manila',
      dateStyle: 'medium',
      timeStyle: 'short',
    });
  } catch {
    return isoString;
  }
}

export default function ReservationsPage() {
  const [reservations, setReservations] = useState([]);
  const [serverSummary, setServerSummary] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [successBanner, setSuccessBanner] = useState('');

  // Primary View Mode: 'calendar' (Default) | 'list'
  const [viewMode, setViewMode] = useState('calendar');

  // Calendar State
  const [calendarDate, setCalendarDate] = useState(() => new Date());
  const [selectedCalendarDate, setSelectedCalendarDate] = useState(() => localDateKey(new Date()));

  // Filters & Search (for list view)
  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState('all');
  const [sortBy, setSortBy] = useState('date-asc');

  // Modals state
  const [cancelModalOpen, setCancelModalOpen] = useState(false);
  const [selectedRes, setSelectedRes] = useState(null);
  const [cancelReason, setCancelReason] = useState('');
  const [cancelling, setCancelling] = useState(false);
  const [cancelError, setCancelError] = useState('');
  const [confirmingId, setConfirmingId] = useState(null);

  const [detailsRes, setDetailsRes] = useState(null);
  const [detailsLoading, setDetailsLoading] = useState(false);
  const [checkoutSummary, setCheckoutSummary] = useState(null);
  const [expandedCardIds, setExpandedCardIds] = useState({});

  const toggleCardExpanded = (cardKey) => {
    setExpandedCardIds((prev) => ({ ...prev, [cardKey]: !prev[cardKey] }));
  };
  const [checkoutChannel, setCheckoutChannel] = useState('');
  const [checkoutBusy, setCheckoutBusy] = useState(false);
  const [checkoutError, setCheckoutError] = useState('');
  const [depositChannel, setDepositChannel] = useState('gcash');
  const [depositBusy, setDepositBusy] = useState(false);
  const [depositError, setDepositError] = useState('');
  const [copiedId, setCopiedId] = useState(null);

  // Pre-order edit modal state
  const [preOrderModalOpen, setPreOrderModalOpen] = useState(false);
  const [preOrderRestaurant, setPreOrderRestaurant] = useState(null);
  const [preOrderMenuLoading, setPreOrderMenuLoading] = useState(false);
  const [preOrderEditItems, setPreOrderEditItems] = useState([]);
  const [preOrderEditNotes, setPreOrderEditNotes] = useState('');
  const [preOrderBusy, setPreOrderBusy] = useState(false);
  const [preOrderError, setPreOrderError] = useState('');

  const todayKey = localDateKey(new Date());

  const loadReservations = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const result = await customerService.getReservations({ perPage: 100 });
      const items = Array.isArray(result) ? result : (result?.items || []);
      setReservations(items);
      if (result?.summary) {
        setServerSummary(result.summary);
      }
    } catch (loadError) {
      setError(loadError?.message || 'Unable to load your reservations.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    loadReservations();
  }, [loadReservations]);

  // Summary counts
  const counts = useMemo(() => {
    let upcoming = 0;
    let pending = 0;
    let completed = 0;
    let cancelled = 0;

    reservations.forEach((r) => {
      const s = r.status;
      if (['Approved', 'Awaiting Payment', 'Confirmed', 'Arrived', 'Seated'].includes(s)) {
        upcoming += 1;
      } else if (s === 'Pending') {
        pending += 1;
      } else if (s === 'Completed') {
        completed += 1;
      } else if (['Cancelled', 'Rejected', 'No-Show', 'Expired'].includes(s)) {
        cancelled += 1;
      }
    });

    if (serverSummary) {
      return {
        all: Number(serverSummary.total ?? reservations.length),
        upcoming: Number(serverSummary.upcoming ?? upcoming),
        pending: Number(serverSummary.pending ?? pending),
        completed: Number(serverSummary.completed ?? completed),
        cancelled: Number(serverSummary.cancelledOrDeclined ?? serverSummary.cancelled_or_declined ?? cancelled),
      };
    }

    return {
      all: reservations.length,
      upcoming,
      pending,
      completed,
      cancelled,
    };
  }, [reservations, serverSummary]);

  // Calendar matrix days
  const calendarDays = useMemo(() => {
    const year = calendarDate.getFullYear();
    const month = calendarDate.getMonth();

    const firstDay = new Date(year, month, 1);
    const startOffset = (firstDay.getDay() + 6) % 7; // Monday = 0
    const totalDays = new Date(year, month + 1, 0).getDate();

    const days = [];
    const prevMonthDays = new Date(year, month, 0).getDate();

    for (let i = startOffset - 1; i >= 0; i--) {
      days.push({
        date: new Date(year, month - 1, prevMonthDays - i),
        isOutsideMonth: true,
      });
    }

    for (let d = 1; d <= totalDays; d++) {
      days.push({
        date: new Date(year, month, d),
        isOutsideMonth: false,
      });
    }

    const targetLength = days.length > 35 ? 42 : 35;
    let nextDay = 1;
    while (days.length < targetLength) {
      days.push({
        date: new Date(year, month + 1, nextDay++),
        isOutsideMonth: true,
      });
    }

    return days;
  }, [calendarDate]);

  // Map of customer reservations by dateKey
  const customerReservationMap = useMemo(() => {
    const map = {};
    reservations.forEach((r) => {
      if (!r.date) return;
      if (!map[r.date]) map[r.date] = [];
      map[r.date].push(r);
    });
    return map;
  }, [reservations]);

  // Bookings on selected calendar date
  const selectedDateBookings = useMemo(() => {
    return customerReservationMap[selectedCalendarDate] || [];
  }, [customerReservationMap, selectedCalendarDate]);

  // Filter & sort logic for List view
  const filteredReservations = useMemo(() => {
    return reservations
      .filter((res) => {
        if (statusFilter === 'upcoming') {
          if (!res.isUpcoming && !['Pending', 'Approved', 'Awaiting Payment', 'Confirmed', 'Arrived', 'Seated'].includes(res.status)) {
            return false;
          }
        } else if (statusFilter === 'pending') {
          if (res.status !== 'Pending') return false;
        } else if (statusFilter === 'confirmed') {
          if (!['Approved', 'Confirmed'].includes(res.status)) return false;
        } else if (statusFilter === 'completed') {
          if (res.status !== 'Completed') return false;
        } else if (statusFilter === 'cancelled') {
          if (!['Cancelled', 'Rejected', 'No-Show', 'Expired'].includes(res.status)) return false;
        }

        if (search.trim()) {
          const q = search.trim().toLowerCase();
          const matchRestaurant = res.restaurantName?.toLowerCase().includes(q);
          const matchRef = (res.reference || res.id || '')?.toLowerCase().includes(q);
          const matchArea = res.seatingArea?.toLowerCase().includes(q);
          const matchNote = res.specialRequests?.toLowerCase().includes(q);
          if (!matchRestaurant && !matchRef && !matchArea && !matchNote) return false;
        }

        return true;
      })
      .sort((a, b) => {
        if (sortBy === 'date-desc') {
          return new Date(`${b.date}T${b.time || '00:00'}`) - new Date(`${a.date}T${a.time || '00:00'}`);
        }
        if (sortBy === 'guests-desc') {
          return (Number(b.guests) || 0) - (Number(a.guests) || 0);
        }
        return new Date(`${a.date}T${a.time || '00:00'}`) - new Date(`${b.date}T${b.time || '00:00'}`);
      });
  }, [reservations, statusFilter, search, sortBy]);

  // Calendar navigation
  const moveMonth = (step) => {
    const next = new Date(calendarDate);
    next.setMonth(next.getMonth() + step);
    setCalendarDate(next);
  };

  const jumpToToday = () => {
    const now = new Date();
    setCalendarDate(now);
    setSelectedCalendarDate(localDateKey(now));
  };

  const handleOpenDetails = async (res) => {
    setDetailsRes(res);
    setDepositError('');
    setCheckoutError('');
    setCheckoutSummary(null);
    const numericId = res.reservationId || res.id;
    if (!numericId) return;

    setDetailsLoading(true);
    try {
      const [full, summary] = await Promise.all([
        customerService.getReservation(numericId),
        customerService.getReservationCheckoutSummary(numericId).catch(() => null),
      ]);
      if (full) {
        setDetailsRes(full);
      }
      if (summary) {
        setCheckoutSummary(summary);
        const channels = Array.isArray(summary.allowed_payment_channels) ? summary.allowed_payment_channels : [];
        setCheckoutChannel((prev) => (prev && channels.includes(prev) ? prev : channels[0] || ''));
      }
    } catch {
      // Keep list item details if detail fetch fails
    } finally {
      setDetailsLoading(false);
    }
  };

  const refreshDetailsFromServer = async (numericId) => {
    const [full, summary] = await Promise.all([
      customerService.getReservation(numericId),
      customerService.getReservationCheckoutSummary(numericId).catch(() => null),
      loadReservations(),
    ]);
    if (full) setDetailsRes(full);
    if (summary) {
      setCheckoutSummary(summary);
      const channels = Array.isArray(summary.allowed_payment_channels) ? summary.allowed_payment_channels : [];
      setCheckoutChannel((prev) => (prev && channels.includes(prev) ? prev : channels[0] || ''));
    }
  };

  const handleInitiateUnifiedCheckout = async () => {
    if (!detailsRes || checkoutBusy || !checkoutChannel) return;
    const numericId = detailsRes.reservationId || detailsRes.id;
    setCheckoutBusy(true);
    setCheckoutError('');
    try {
      const idemKey = `reschk-${numericId}-${Date.now()}`;
      await customerService.initiateReservationCheckout(numericId, {
        paymentMethod: checkoutChannel,
        idempotencyKey: idemKey,
      });
      await refreshDetailsFromServer(numericId);
    } catch (err) {
      setCheckoutError(err?.message || 'Unable to initiate unified reservation checkout.');
    } finally {
      setCheckoutBusy(false);
    }
  };

  const handleInitiateDeposit = async () => {
    if (!detailsRes || depositBusy) return;
    const numericId = detailsRes.reservationId || detailsRes.id;
    setDepositBusy(true);
    setDepositError('');
    try {
      const idemKey = `resdep-${numericId}-${Date.now()}`;
      await customerService.initiateReservationDeposit(numericId, {
        paymentMethod: depositChannel,
        idempotencyKey: idemKey,
      });
      await refreshDetailsFromServer(numericId);
    } catch (err) {
      setDepositError(err?.message || 'Unable to initiate deposit payment.');
    } finally {
      setDepositBusy(false);
    }
  };

  const handleConfirmSandboxDeposit = async (paymentId) => {
    if (!detailsRes || depositBusy) return;
    const numericId = detailsRes.reservationId || detailsRes.id;
    setDepositBusy(true);
    setDepositError('');
    try {
      await customerService.confirmPayment(paymentId);
      await refreshDetailsFromServer(numericId);
      setSuccessBanner('Deposit payment confirmed and reservation is now confirmed.');
    } catch (err) {
      setDepositError(err?.message || 'Unable to confirm deposit payment.');
    } finally {
      setDepositBusy(false);
    }
  };

  const handleFailSandboxDeposit = async (paymentId) => {
    if (!detailsRes || depositBusy) return;
    const numericId = detailsRes.reservationId || detailsRes.id;
    setDepositBusy(true);
    setDepositError('');
    try {
      await customerService.failPayment(paymentId, 'Customer simulated payment failure.');
      await refreshDetailsFromServer(numericId);
    } catch (err) {
      setDepositError(err?.message || 'Unable to update payment status.');
    } finally {
      setDepositBusy(false);
    }
  };

  const handleConfirmAttendance = async (res) => {
    const targetId = res?.reservationId || res?.id;
    if (!targetId || confirmingId) return;
    setConfirmingId(targetId);
    try {
      const updated = await customerService.confirmReservationAttendance(targetId);
      const refLabel = updated?.reference || res.reference || targetId;
      setSuccessBanner(`Attendance confirmed for ${refLabel}. Please arrive 15 minutes before your reservation time.`);
      if (typeof window !== 'undefined') {
        window.dispatchEvent(new CustomEvent('salo:notificationsUpdated'));
      }
      await loadReservations();
    } catch (err) {
      setError(err?.message || 'Unable to confirm attendance.');
    } finally {
      setConfirmingId(null);
    }
  };

  const handleCancelClick = (res) => {
    setSelectedRes(res);
    setCancelReason('');
    setCancelError('');
    setCancelModalOpen(true);
  };

  const handleConfirmCancel = async () => {
    if (!selectedRes || cancelling) return;
    const targetId = selectedRes.reservationId || selectedRes.id;
    setCancelling(true);
    setCancelError('');

    try {
      const updated = await customerService.cancelReservation(targetId, cancelReason.trim());
      setCancelModalOpen(false);
      setSelectedRes(null);
      const cancelledRef = updated?.reference || selectedRes.reference || selectedRes.id;
      const isPaidCancel =
        selectedRes.depositStatus === 'paid' ||
        Boolean(updated?.depositUnderReview) ||
        updated?.depositStatus === 'paid';
      setSuccessBanner(
        isPaidCancel
          ? `Reservation ${cancelledRef} has been cancelled. Your paid deposit is not automatically refunded and is now under admin review.`
          : `Reservation ${cancelledRef} has been cancelled.`,
      );
      if (typeof window !== 'undefined') {
        window.dispatchEvent(new CustomEvent('salo:notificationsUpdated'));
      }
      await loadReservations();
    } catch (err) {
      setCancelError(err?.message || 'Unable to cancel this reservation.');
    } finally {
      setCancelling(false);
    }
  };

  const copyRefToClipboard = (ref) => {
    if (!ref) return;
    try {
      navigator.clipboard.writeText(ref);
      setCopiedId(ref);
      setTimeout(() => setCopiedId(null), 2000);
    } catch {
      // Fallback
    }
  };

  const clearAllFilters = () => {
    setSearch('');
    setStatusFilter('all');
    setSortBy('date-asc');
  };

  const isFilterActive = search.trim() !== '' || statusFilter !== 'all' || sortBy !== 'date-asc';

  return (
    <CustomerLayout>
      <div className="customer-res-page">
        {error && (
          <div role="alert" className="form-error" style={{ marginBottom: 'var(--space-2)', display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
            <span>{error}</span>
            <Button variant="outline" size="sm" onClick={loadReservations}>
              Retry
            </Button>
          </div>
        )}

        {successBanner && (
          <div
            role="status"
            style={{
              marginBottom: 'var(--space-2)',
              padding: '12px 16px',
              borderRadius: 'var(--radius-md)',
              background: 'rgba(16, 185, 129, 0.12)',
              border: '1px solid rgba(16, 185, 129, 0.3)',
              color: '#065f46',
              fontSize: 13,
              fontWeight: 600,
              display: 'flex',
              justifyContent: 'space-between',
              alignItems: 'center',
            }}
          >
            <span>{successBanner}</span>
            <button
              type="button"
              onClick={() => setSuccessBanner('')}
              style={{ background: 'none', border: 'none', color: 'inherit', fontWeight: 700, cursor: 'pointer' }}
            >
              Dismiss
            </button>
          </div>
        )}

        {/* ── Summary Metric Cards ────────────────────────────────────── */}
        <section className="customer-res-metrics" aria-label="Reservation Summary Overview">
          <button
            type="button"
            className={`customer-res-metric-card ${statusFilter === 'upcoming' ? 'is-active' : ''}`}
            onClick={() => setStatusFilter(statusFilter === 'upcoming' ? 'all' : 'upcoming')}
          >
            <div className="customer-res-metric-card__icon-badge customer-res-metric-card__icon-badge--green">
              <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2">
                <path d="M9 11l3 3L22 4" />
                <path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11" />
              </svg>
            </div>
            <div className="customer-res-metric-card__body">
              <span className="customer-res-metric-card__label">Upcoming Bookings</span>
              <span className="customer-res-metric-card__count">{counts.upcoming}</span>
            </div>
          </button>

          <button
            type="button"
            className={`customer-res-metric-card ${statusFilter === 'pending' ? 'is-active' : ''}`}
            onClick={() => setStatusFilter(statusFilter === 'pending' ? 'all' : 'pending')}
          >
            <div className="customer-res-metric-card__icon-badge customer-res-metric-card__icon-badge--orange">
              <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2">
                <circle cx="12" cy="12" r="10" />
                <polyline points="12 6 12 12 16 14" />
              </svg>
            </div>
            <div className="customer-res-metric-card__body">
              <span className="customer-res-metric-card__label">Pending Approval</span>
              <span className="customer-res-metric-card__count">{counts.pending}</span>
            </div>
          </button>

          <button
            type="button"
            className={`customer-res-metric-card ${statusFilter === 'completed' ? 'is-active' : ''}`}
            onClick={() => setStatusFilter(statusFilter === 'completed' ? 'all' : 'completed')}
          >
            <div className="customer-res-metric-card__icon-badge customer-res-metric-card__icon-badge--blue">
              <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2">
                <path d="M22 11.08V12a10 10 0 11-5.93-9.14" />
                <polyline points="22 4 12 14.01 9 11.01" />
              </svg>
            </div>
            <div className="customer-res-metric-card__body">
              <span className="customer-res-metric-card__label">Completed Gatherings</span>
              <span className="customer-res-metric-card__count">{counts.completed}</span>
            </div>
          </button>

          <button
            type="button"
            className={`customer-res-metric-card ${statusFilter === 'cancelled' ? 'is-active' : ''}`}
            onClick={() => setStatusFilter(statusFilter === 'cancelled' ? 'all' : 'cancelled')}
          >
            <div className="customer-res-metric-card__icon-badge customer-res-metric-card__icon-badge--red">
              <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2">
                <circle cx="12" cy="12" r="10" />
                <line x1="15" y1="9" x2="9" y2="15" />
                <line x1="9" y1="9" x2="15" y2="15" />
              </svg>
            </div>
            <div className="customer-res-metric-card__body">
              <span className="customer-res-metric-card__label">Cancelled / Declined</span>
              <span className="customer-res-metric-card__count">{counts.cancelled}</span>
            </div>
          </button>
        </section>

        {/* ── Primary Calendar Navigation Bar ────────────────────────── */}
        <div className="customer-cal-controls">
          <section className="customer-cal-nav" aria-label="Customer Calendar Controls">
            <div className="customer-cal-nav__left">
              <h2 className="customer-cal-nav__title">
                {calendarDate.toLocaleDateString('en-US', { month: 'long', year: 'numeric' })}
              </h2>
              <div className="customer-cal-nav__controls">
                <button
                  type="button"
                  className="customer-cal-nav__btn"
                  onClick={() => moveMonth(-1)}
                  aria-label="Previous Month"
                >
                  ‹
                </button>
                <button
                  type="button"
                  className="customer-cal-nav__today-btn"
                  onClick={jumpToToday}
                >
                  Today
                </button>
                <button
                  type="button"
                  className="customer-cal-nav__btn"
                  onClick={() => moveMonth(1)}
                  aria-label="Next Month"
                >
                  ›
                </button>
              </div>
            </div>

            {/* View Mode Switcher */}
            <div className="customer-cal-nav__view-switcher" role="group" aria-label="View Switcher">
              <button
                type="button"
                className={`customer-cal-nav__tab ${viewMode === 'calendar' ? 'is-active' : ''}`}
                onClick={() => setViewMode('calendar')}
              >
                <CalendarIcon size={15} /> Reservation Calendar
              </button>
              <button
                type="button"
                className={`customer-cal-nav__tab ${viewMode === 'list' ? 'is-active' : ''}`}
                onClick={() => setViewMode('list')}
              >
                <ClipboardIcon size={15} /> All Bookings List
              </button>
            </div>
          </section>

          {/* ── Visual Legend for Customer Calendar ─────────────────────── */}
          {viewMode === 'calendar' && (
            <div className="customer-cal-legend">
              <span className="customer-cal-legend__item">
                <span className="customer-cal-legend__dot customer-cal-legend__dot--confirmed" />
                Confirmed Booking
              </span>
              <span className="customer-cal-legend__item">
                <span className="customer-cal-legend__dot customer-cal-legend__dot--pending" />
                Pending Host Approval
              </span>
              <span className="customer-cal-legend__item">
                <span className="customer-cal-legend__dot customer-cal-legend__dot--completed" />
                Completed Dining
              </span>
              <span className="customer-cal-legend__item">
                <span className="customer-cal-legend__dot customer-cal-legend__dot--cancelled" />
                Cancelled / Declined
              </span>
              <span className="customer-cal-legend__item">
                <span className="customer-cal-legend__dot customer-cal-legend__dot--selected" />
                Selected Date
              </span>
            </div>
          )}

          {!loading && viewMode === 'calendar' && (
            <div className="customer-month-card">
              <div className="customer-month-header">
                {['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map((d) => (
                  <span key={d}>{d}</span>
                ))}
              </div>

              <div className="customer-month-matrix">
                {calendarDays.map((item, idx) => {
                  const key = localDateKey(item.date);
                  const isSelected = key === selectedCalendarDate;
                  const isToday = key === todayKey;
                  const dayBookings = customerReservationMap[key] || [];

                  return (
                    <button
                      key={idx}
                      type="button"
                      className={`customer-month-cell ${item.isOutsideMonth ? 'is-outside' : ''} ${isSelected ? 'is-selected' : ''} ${isToday ? 'is-today' : ''}`}
                      onClick={() => setSelectedCalendarDate(key)}
                    >
                      <div className="customer-month-cell__header">
                        <span className="customer-month-cell__num">{item.date.getDate()}</span>
                      </div>

                      {!item.isOutsideMonth && dayBookings.length > 0 && (
                        <div className="customer-month-cell__chips">
                          {dayBookings.map((b) => {
                            const isConf = ['Approved', 'Confirmed', 'Arrived', 'Seated'].includes(b.status);
                            const isPend = b.status === 'Pending' || b.status === 'Awaiting Payment';
                            const isComp = b.status === 'Completed';
                            const chipType = isConf ? 'confirmed' : isPend ? 'pending' : isComp ? 'completed' : 'cancelled';

                            return (
                              <span
                                key={b.reservationId || b.id}
                                className={`customer-month-chip customer-month-chip--${chipType}`}
                                title={`${b.restaurantName} at ${b.time} (${b.status})`}
                              >
                                {b.time} · {b.restaurantName}
                              </span>
                            );
                          })}
                        </div>
                      )}
                    </button>
                  );
                })}
              </div>
            </div>
          )}

          {!loading && viewMode === 'list' && (
            <section className="customer-res-toolbar customer-cal-controls__list-toolbar" aria-label="Search and filter reservations">
              <div className="customer-res-toolbar__row">
                <div className="customer-res-search-box">
                  <span className="customer-res-search-box__icon"><SearchIcon size={15} /></span>
                  <input
                    type="text"
                    className="customer-res-search-box__input"
                    placeholder="Search by restaurant name, booking ref, area, or notes..."
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                  />
                  {search && (
                    <button type="button" className="customer-res-search-box__clear" onClick={() => setSearch('')}>
                      ✕
                    </button>
                  )}
                </div>

                <div className="customer-res-toolbar__controls">
                  <select
                    className="customer-res-sort-select"
                    value={sortBy}
                    onChange={(e) => setSortBy(e.target.value)}
                  >
                    <option value="date-asc">Date: Upcoming First</option>
                    <option value="date-desc">Date: Newest to Oldest</option>
                    <option value="guests-desc">Party Size: Large to Small</option>
                  </select>

                  {isFilterActive && (
                    <button type="button" className="customer-res-clear-btn" onClick={clearAllFilters}>
                      Reset filters
                    </button>
                  )}
                </div>
              </div>

              <div className="customer-res-pills">
                <button
                  type="button"
                  className={`customer-res-pill ${statusFilter === 'all' ? 'is-active' : ''}`}
                  onClick={() => setStatusFilter('all')}
                >
                  All Bookings <span className="customer-res-pill__badge">{counts.all}</span>
                </button>
                <button
                  type="button"
                  className={`customer-res-pill ${statusFilter === 'upcoming' ? 'is-active' : ''}`}
                  onClick={() => setStatusFilter('upcoming')}
                >
                  Upcoming <span className="customer-res-pill__badge">{counts.upcoming}</span>
                </button>
                <button
                  type="button"
                  className={`customer-res-pill ${statusFilter === 'pending' ? 'is-active' : ''}`}
                  onClick={() => setStatusFilter('pending')}
                >
                  Pending Approval <span className="customer-res-pill__badge">{counts.pending}</span>
                </button>
                <button
                  type="button"
                  className={`customer-res-pill ${statusFilter === 'completed' ? 'is-active' : ''}`}
                  onClick={() => setStatusFilter('completed')}
                >
                  Completed <span className="customer-res-pill__badge">{counts.completed}</span>
                </button>
                <button
                  type="button"
                  className={`customer-res-pill ${statusFilter === 'cancelled' ? 'is-active' : ''}`}
                  onClick={() => setStatusFilter('cancelled')}
                >
                  Cancelled <span className="customer-res-pill__badge">{counts.cancelled}</span>
                </button>
              </div>
            </section>
          )}
        </div>

        {/* ── MAIN CONTENT BASED ON VIEW MODE ─────────────────────────── */}
        {loading ? (
          <p role="status">Loading reservations…</p>
        ) : viewMode === 'calendar' ? (
          /* ── 1. CALENDAR VIEW (Primary) ─────────────────────────────── */
          <div className="customer-date-schedule">
              <div className="customer-date-schedule__header">
                <div>
                  <h3 className="customer-date-schedule__title">
                    <CalendarIcon size={15} /> Schedule for {new Date(`${selectedCalendarDate}T00:00:00`).toLocaleDateString('en-US', { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' })}
                  </h3>
                  <span style={{ fontSize: 12, color: 'var(--text-muted)' }}>
                    {selectedDateBookings.length === 0
                      ? 'No table reservations scheduled on this date.'
                      : `${selectedDateBookings.length} ${selectedDateBookings.length === 1 ? 'reservation' : 'reservations'} scheduled.`}
                  </span>
                </div>

                <Link to="/customer/restaurants" style={{ textDecoration: 'none' }}>
                  <Button variant="primary" size="sm">
                    + Find a Restaurant Table
                  </Button>
                </Link>
              </div>

              {selectedDateBookings.length === 0 ? (
                <div style={{ textAlign: 'center', padding: 'var(--space-8) var(--space-4)', background: 'var(--surface-secondary)', borderRadius: 12 }}>
                  <p style={{ margin: '0 0 var(--space-3)', color: 'var(--text-muted)', fontSize: 13 }}>
                    You have no bookings for this date. Check availability at top Filipino restaurants!
                  </p>
                  <Link to="/customer/restaurants" style={{ textDecoration: 'none' }}>
                    <Button variant="primary" size="sm">
                      Browse Restaurants &amp; Reserve
                    </Button>
                  </Link>
                </div>
              ) : (
                <div className="customer-res-list">
                  {selectedDateBookings.map((res) => {
                    const isConfirmed = ['Approved', 'Confirmed', 'Arrived', 'Seated', 'Completed'].includes(res.status);
                    const isPending = res.status === 'Pending' || res.status === 'Awaiting Payment';
                    const isCancelledOrRejected = ['Cancelled', 'Rejected', 'No-Show', 'Expired'].includes(res.status);
                    const badgeVariant = isConfirmed ? 'success' : isPending ? 'warning' : isCancelledOrRejected ? 'error' : 'default';

                    const canRequestCancel = Boolean(res.canCancel);
                    const refLabel = res.reference || res.id;
                    const restaurantInitial = (res.restaurantName || 'R').charAt(0).toUpperCase();
                    const cardKey = String(res.reservationId || res.id);
                    const isExpanded = Boolean(expandedCardIds[cardKey]);

                    return (
                      <article
                        key={cardKey}
                        className="customer-res-card customer-reservation-card"
                      >
                        <div className="customer-res-card__header customer-reservation-card__heading">
                          <div className="customer-res-card__title-area">
                            <div className="customer-res-card__avatar">
                              {restaurantInitial}
                            </div>
                            <div className="customer-res-card__titles">
                              <div className="customer-reservation-card__title-row">
                                <h2 className="customer-res-card__restaurant-name">
                                  <Link to={`/customer/restaurants/${res.restaurantId || ''}`}>
                                    {res.restaurantName}
                                  </Link>
                                </h2>
                                <Badge variant={badgeVariant} dot size="sm" className="customer-res-status">
                                  {res.status}
                                </Badge>
                              </div>
                              <div className="customer-res-card__meta-bar customer-reservation-card__meta">
                                <span>Booking Ref:</span>
                                <span className="customer-res-card__ref-pill">
                                  {refLabel}
                                  <button
                                    type="button"
                                    className="customer-res-card__copy-btn"
                                    title="Copy booking reference"
                                    onClick={() => copyRefToClipboard(refLabel)}
                                  >
                                    {copiedId === refLabel ? '✓' : '⧉'}
                                  </button>
                                </span>
                                <span>·</span>
                                <span>Area: <strong>{res.seatingArea}</strong></span>
                              </div>
                            </div>
                          </div>

                          <div className="customer-res-card__header-right customer-reservation-card__actions">
                            {canRequestCancel && (
                              <Button variant="danger-outline" size="sm" onClick={() => handleCancelClick(res)}>
                                Cancel Reservation
                              </Button>
                            )}
                          </div>
                        </div>

                        {res.status === 'Rejected' && (
                          <div className="customer-res-card__alert customer-res-card__alert--danger" role="alert">
                            <AlertIcon size={16} />
                            <div>
                              <strong>Reservation Declined by Restaurant</strong>
                              <span style={{ display: 'block', marginTop: 2 }}>
                                {res.rejectionReason || 'The restaurant was unable to accommodate this reservation request.'}
                              </span>
                            </div>
                          </div>
                        )}

                        <div className="customer-res-card__summary">
                          <span><CalendarIcon size={13} /> {res.date} at {res.time}</span>
                          <span>·</span>
                          <span><UsersIcon size={13} /> {res.guests} {res.guests === 1 ? 'Guest' : 'Guests'}</span>
                          {res.preOrder && (
                            <>
                              <span>·</span>
                              <span>{res.preOrder.itemCount} dish(es)</span>
                            </>
                          )}
                        </div>

                        {isExpanded && (
                          <>
                            <div className="customer-res-card__details customer-reservation-card__details">
                              <div className="customer-res-detail-item customer-res-detail-item--key">
                                <span className="customer-res-detail-item__label"><CalendarIcon size={13} /> Date &amp; Time</span>
                                <p className="customer-res-detail-item__value">
                                  {res.date} at {res.time}
                                  {res.durationMinutes ? ` · ${Math.round(res.durationMinutes / 60)} hr(s)` : ''}
                                </p>
                              </div>
                              <div className="customer-res-detail-item">
                                <span className="customer-res-detail-item__label"><UsersIcon size={13} /> Party Size</span>
                                <p className="customer-res-detail-item__value">{res.guests} {res.guests === 1 ? 'Guest' : 'Guests'}</p>
                              </div>
                              <div className="customer-res-detail-item">
                                <span className="customer-res-detail-item__label"><TableIcon size={13} /> Seating &amp; Table</span>
                                <p className="customer-res-detail-item__value">
                                  {res.seatingArea}
                                  {res.assignedTable && ` · Table ${res.assignedTable.name || res.assignedTable.id}`}
                                </p>
                              </div>
                              <div className="customer-res-detail-item">
                                <span className="customer-res-detail-item__label"><CreditCardIcon size={13} /> Reservation fee / payment</span>
                                <p className="customer-res-detail-item__value customer-res-detail-item__value--payment">
                                  <strong>₱{Number(res.depositAmount > 0 ? res.depositAmount : res.serviceFee).toLocaleString('en-PH')}</strong>
                                  <span>· {res.paymentStatus}</span>
                                </p>
                              </div>
                            </div>

                            {res.preOrder && (
                              <div className="customer-res-preorder" role="status">
                                <div className="customer-res-preorder__details">
                                  <span className="customer-res-preorder__status">
                                    Pre-order · {res.preOrder.statusLabel}
                                  </span>
                                  <strong className="customer-res-preorder__total">
                                    {res.preOrder.itemCount} dish(es) · ₱{Number(res.preOrder.totalAmount || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                                  </strong>
                                </div>
                                <span className="customer-res-preorder__payment">
                                  Pay at Restaurant
                                </span>
                              </div>
                            )}

                            {res.statusCode === 'confirmed' && (res.attendanceStatus === 'confirmed' || res.attendanceStatus === 'auto_confirmed') && (
                              <div className="customer-res-inline-status customer-res-inline-status--success" role="status">
                                ✓ {res.attendanceStatus === 'auto_confirmed' ? 'Auto-Confirmed' : 'Attendance Confirmed'} — Please arrive 15 minutes before your reservation time.
                              </div>
                            )}

                            {res.overtimeFee > 0 && (
                              <div className="customer-res-inline-status customer-res-inline-status--warning">
                                Overtime Charge Recorded: ₱{Number(res.overtimeFee).toLocaleString('en-PH', { minimumFractionDigits: 2 })} ({res.overtimeMinutes} mins over stay)
                              </div>
                            )}

                            {res.statusCode === 'no_show' && (
                              <div className="customer-res-inline-status customer-res-inline-status--danger" role="alert">
                                Account Flagged for No-Show.
                                {res.hasUnpaidPreorderDefault && ' Because this booking included a pay-at-restaurant pre-order, legal/recovery measures may be taken between the restaurant and customer.'}
                              </div>
                            )}

                            {res.specialRequests && (
                              <div className="customer-reservation-card__note">
                                <strong>Note to restaurant:</strong> {res.specialRequests}
                              </div>
                            )}

                            {res.statusCode === 'confirmed' && res.attendanceStatus === 'unconfirmed' && !res.canConfirmAttendance && (
                              <p className="customer-reservation-card__hint">
                                Note: You&apos;ll receive a confirmation check 2 hrs before arrival (free cancel up to 1 hr before).
                              </p>
                            )}

                            <div className="customer-res-card__footer">
                              <Button variant="secondary" size="sm" onClick={() => handleOpenDetails(res)}>
                                View Full Details
                              </Button>
                              <Button
                                as={Link}
                                to={`/customer/restaurants/${res.restaurantId || ''}`}
                                variant="primary"
                                size="sm"
                              >
                                Explore Restaurant Menu →
                              </Button>
                            </div>
                          </>
                        )}

                        {res.canConfirmAttendance && (
                          <div className="customer-res-action-notice">
                            <div className="customer-res-action-notice__copy">
                              <strong>2-Hour Confirmation Check</strong>
                              <span>
                                Confirm you&apos;re coming or cancel before the 1-hour cutoff to free the table.
                              </span>
                            </div>
                            <div className="customer-res-action-notice__actions">
                              <Button
                                variant="primary"
                                size="sm"
                                loading={confirmingId === (res.reservationId || res.id)}
                                onClick={() => handleConfirmAttendance(res)}
                              >
                                Confirm I&apos;m Coming
                              </Button>
                              {canRequestCancel && (
                                <Button variant="danger-outline" size="sm" onClick={() => handleCancelClick(res)}>
                                  Cancel &amp; Free Table
                                </Button>
                              )}
                            </div>
                          </div>
                        )}

                        {res.statusCode === 'expired' && (
                          <div className="customer-res-inline-status customer-res-inline-status--danger customer-res-inline-status--expired">
                            <span>Expired — the restaurant didn&apos;t confirm in time</span>
                            <Link to={`/customer/restaurants/${res.restaurantId || ''}`}>
                              Book another time →
                            </Link>
                          </div>
                        )}

                        <button
                          type="button"
                          className="customer-res-card__toggle-btn"
                          aria-expanded={isExpanded}
                          onClick={() => toggleCardExpanded(cardKey)}
                        >
                          <span>{isExpanded ? 'Show less' : 'See more'}</span>
                          <span aria-hidden="true">{isExpanded ? '▴' : '▾'}</span>
                        </button>
                      </article>
                    );
                  })}
                </div>
              )}
          </div>
        ) : (
          /* ── 2. ALL BOOKINGS LIST VIEW (Supplementary) ──────────────── */
          <div style={{ display: 'flex', flexDirection: 'column', gap: 'var(--space-4)' }}>
            {filteredReservations.length === 0 ? (
              <div style={{ textAlign: 'center', padding: 'var(--space-12) 0', background: 'var(--surface-primary)', borderRadius: 16, border: '1px solid var(--border-primary)' }}>
                <p style={{ color: 'var(--text-muted)', marginBottom: 'var(--space-4)' }}>
                  {isFilterActive ? 'No reservations match your filters.' : 'You have no table reservations.'}
                </p>
                <Link to="/customer/restaurants" style={{ textDecoration: 'none' }}>
                  <Button variant="primary" size="md">Find a Restaurant Table</Button>
                </Link>
              </div>
            ) : (
              <div className="customer-res-list">
                {filteredReservations.map((res) => {
                  const isConfirmed = ['Approved', 'Confirmed', 'Arrived', 'Seated', 'Completed'].includes(res.status);
                  const isPending = res.status === 'Pending' || res.status === 'Awaiting Payment';
                  const isCancelledOrRejected = ['Cancelled', 'Rejected', 'No-Show', 'Expired'].includes(res.status);
                  const badgeVariant = isConfirmed ? 'success' : isPending ? 'warning' : isCancelledOrRejected ? 'error' : 'default';

                  const canRequestCancel = Boolean(res.canCancel);
                  const refLabel = res.reference || res.id;

                  return (
                    <article
                      key={res.reservationId || res.id}
                      className="customer-res-card customer-res-card--compact customer-reservation-card"
                    >
                      <div className="customer-res-card__compact-row">
                        <div className="customer-res-card__title-area">
                          <div className="customer-res-card__avatar customer-res-card__avatar--sm">
                            {(res.restaurantName || 'R').charAt(0).toUpperCase()}
                          </div>
                          <div className="customer-res-card__titles">
                            <div className="customer-reservation-card__title-row">
                              <h2 className="customer-res-card__restaurant-name">
                                <Link to={`/customer/restaurants/${res.restaurantId || ''}`}>
                                  {res.restaurantName}
                                </Link>
                              </h2>
                              <Badge variant={badgeVariant} dot size="sm">
                                {res.status}
                              </Badge>
                            </div>
                            <div className="customer-res-card__meta-bar customer-reservation-card__meta">
                              <span className="customer-res-card__ref-pill">{refLabel}</span>
                              <span>·</span>
                              <span>{res.date} at {res.time}</span>
                              <span>·</span>
                              <span>{res.guests} {res.guests === 1 ? 'Guest' : 'Guests'}</span>
                            </div>
                          </div>
                        </div>

                        <div className="customer-res-card__compact-actions">
                          {res.canConfirmAttendance && (
                            <Button
                              variant="primary"
                              size="sm"
                              loading={confirmingId === (res.reservationId || res.id)}
                              onClick={() => handleConfirmAttendance(res)}
                            >
                              Confirm I&apos;m Coming
                            </Button>
                          )}
                          <Button variant="secondary" size="sm" onClick={() => handleOpenDetails(res)}>
                            View Full Details
                          </Button>
                          {canRequestCancel && (
                            <Button variant="danger-outline" size="sm" onClick={() => handleCancelClick(res)}>
                              Cancel
                            </Button>
                          )}
                        </div>
                      </div>

                      {res.depositUnderReview && (
                        <p className="customer-res-inline-status customer-res-inline-status--warning" role="status">
                          Cancelled with paid deposit — not automatically refunded; currently under admin review.
                        </p>
                      )}
                    </article>
                  );
                })}
              </div>
            )}
          </div>
        )}

        {/* ── Cancellation Request Modal ───────────────────────────────── */}
        <Modal
          open={cancelModalOpen}
          onClose={() => !cancelling && setCancelModalOpen(false)}
          title="Cancel Table Reservation"
          size="md"
          panelClassName="reservation-cancel-modal"
          footer={
            <div className="reservation-cancel-actions">
              <Button variant="ghost" size="sm" onClick={() => setCancelModalOpen(false)} disabled={cancelling}>
                Keep Reservation
              </Button>
              <Button variant="danger" size="sm" onClick={handleConfirmCancel} disabled={cancelling}>
                {cancelling ? 'Cancelling...' : 'Confirm Cancellation'}
              </Button>
            </div>
          }
        >
          <div className="reservation-cancel-content">
            <p className="reservation-cancel-description">
              Cancel your reservation{selectedRes ? ` at ${selectedRes.restaurantName} (${selectedRes.reference || selectedRes.id})` : ''}?
              Your assigned table will be released immediately.
            </p>

            {cancelError && (
              <div className="reservation-cancel-error" role="alert">
                {cancelError}
              </div>
            )}

            {selectedRes?.depositStatus === 'paid' && (
              <div className="reservation-cancel-policy" role="note">
                <strong>Paid deposit policy:</strong> Your cancellation will be accepted and your table released,
                but your paid deposit is <strong>not automatically refunded</strong>. Your request will be placed{' '}
                <strong>under admin review</strong>.
              </div>
            )}

            <div>
              <label className="reservation-cancel-label" htmlFor="reservation-cancel-reason">
                Reason for cancellation (optional):
              </label>
              <textarea
                id="reservation-cancel-reason"
                className="reservation-cancel-textarea"
                rows={4}
                maxLength={255}
                placeholder="Change of schedule, guest illness, etc..."
                value={cancelReason}
                onChange={(e) => setCancelReason(e.target.value)}
                disabled={cancelling}
              />
            </div>
          </div>
        </Modal>

        {/* ── Comprehensive Details Modal ─────────────────────────────── */}
        {detailsRes && (
          <Modal
            open={Boolean(detailsRes)}
            onClose={() => setDetailsRes(null)}
            title="Reservation Details"
            size="lg"
            panelClassName="reservation-details-modal"
            footer={
              <div className="reservation-details-footer">
                {!detailsRes.canCancel && ['Pending', 'Confirmed'].includes(detailsRes.status) && (
                  <span className="reservation-details-footer__note">
                    Cancellation locked within 2 hours of arrival. Please contact the restaurant directly.
                  </span>
                )}

                <div className="reservation-details-footer__actions">
                  {detailsRes.canCancel && (
                    <Button
                      variant="danger-outline"
                      size="sm"
                      onClick={() => {
                        const target = detailsRes;
                        setDetailsRes(null);
                        handleCancelClick(target);
                      }}
                    >
                      Cancel Reservation
                    </Button>
                  )}
                  <Button variant="primary" size="sm" onClick={() => setDetailsRes(null)}>
                    Close
                  </Button>
                </div>
              </div>
            }
          >
            <div className="reservation-details-content">
              <section className="reservation-details-hero" aria-label="Reservation summary">
                <div className="reservation-details-hero__identity">
                  <span className="reservation-details-hero__mark" aria-hidden="true">
                    <TableIcon size={20} />
                  </span>
                  <div className="reservation-details-hero__restaurant">
                    <span className="reservation-details-hero__eyebrow">YOUR TABLE IS AT</span>
                    <h3>{detailsRes.restaurantName}</h3>
                    {detailsRes.restaurantAddress && (
                      <span className="reservation-details-hero__address">{detailsRes.restaurantAddress}</span>
                    )}
                  </div>
                </div>

                <div className="reservation-details-hero__facts">
                  <div className="reservation-details-hero__fact">
                    <span className="reservation-details-hero__fact-label">
                      <CalendarIcon size={14} /> Date &amp; time
                    </span>
                    <strong>{detailsRes.date}</strong>
                    <span>{detailsRes.time}</span>
                  </div>
                  <div className="reservation-details-hero__fact">
                    <span className="reservation-details-hero__fact-label">
                      <UsersIcon size={14} /> Party size
                    </span>
                    <strong>{detailsRes.guests} {detailsRes.guests === 1 ? 'Guest' : 'Guests'}</strong>
                  </div>
                </div>

                <div className="reservation-details-hero__footer">
                  <span className="reservation-details-reference">
                    <ClipboardIcon size={13} />
                    <span>Ref.</span>
                    <strong>{detailsRes.reference || detailsRes.id}</strong>
                  </span>
                  {detailsRes.restaurantPhone && (
                    <span className="reservation-details-contact">
                      <PhoneIcon size={13} /> {detailsRes.restaurantPhone}
                    </span>
                  )}
                </div>
              </section>

              <div className="reservation-details-meta">
                <div className="reservation-details-meta__item">
                  <span className="reservation-details-meta__icon" aria-hidden="true">
                    <TableIcon size={15} />
                  </span>
                  <span>
                    <span className="reservation-details-meta__label">Seating area</span>
                    <strong>{detailsRes.seatingArea}</strong>
                  </span>
                </div>
                <div className="reservation-details-meta__item">
                  <span className="reservation-details-meta__icon" aria-hidden="true">
                    <TableIcon size={15} />
                  </span>
                  <span>
                    <span className="reservation-details-meta__label">Assigned table</span>
                    <strong>{detailsRes.assignedTable ? `Table ${detailsRes.assignedTable.name || detailsRes.assignedTable.id}` : 'Assigned upon arrival'}</strong>
                  </span>
                </div>
              </div>

              {/* Status explanation */}
              <div className={`reservation-details-section reservation-details-status ${
                detailsRes.status === 'Pending'
                  ? 'is-pending'
                  : ['Approved', 'Confirmed'].includes(detailsRes.status)
                    ? 'is-confirmed'
                    : ['Cancelled', 'Rejected', 'Declined'].includes(detailsRes.status)
                      ? 'is-closed'
                      : ''
              }`}>
                <div className="reservation-details-section__header">
                  <span className="reservation-details-section__title">Reservation status</span>
                  <Badge
                    variant={
                      ['Approved', 'Confirmed'].includes(detailsRes.status)
                        ? 'success'
                        : detailsRes.status === 'Pending'
                          ? 'warning'
                          : ['Cancelled', 'Rejected', 'Declined'].includes(detailsRes.status)
                            ? 'error'
                            : 'default'
                    }
                    dot
                    size="sm"
                  >
                    {detailsRes.status}
                  </Badge>
                </div>
                {(detailsRes.status === 'Pending' || ['Approved', 'Confirmed'].includes(detailsRes.status) || detailsRes.rejectionReason || detailsRes.cancellationReason) && (
                  <p className="reservation-details-section__copy">
                    {detailsRes.status === 'Pending' && 'Awaiting restaurant host review.'}
                    {['Approved', 'Confirmed'].includes(detailsRes.status) && 'Your table is confirmed. Please arrive 5–10 minutes before your reservation.'}
                    {detailsRes.rejectionReason && `Declined: "${detailsRes.rejectionReason}"`}
                    {detailsRes.cancellationReason && `Cancelled: "${detailsRes.cancellationReason}"`}
                  </p>
                )}
                {detailsRes.cancellationDeadline && (
                  <p className="reservation-details-section__supporting">
                    Online cancellation cutoff: {formatManilaDateTime(detailsRes.cancellationDeadline)}
                  </p>
                )}
              </div>

              {/* Reservation Invoice / Fee Summary */}
              <div className="reservation-details-section reservation-details-invoice">
                <div className="reservation-details-invoice__header">
                  <span className="reservation-details-section__title reservation-details-section__title--icon">
                    <CreditCardIcon size={15} />
                    Reservation Payment Summary
                  </span>
                  <Badge
                    variant={
                      detailsRes.rawStatus === 'confirmed' || detailsRes.depositStatus === 'paid'
                        ? 'success'
                        : detailsRes.rawStatus === 'cancelled' || detailsRes.rawStatus === 'expired'
                          ? 'danger'
                          : Number(checkoutSummary?.checkout_total_amount ?? detailsRes.checkoutTotalAmount ?? 0) > 0
                            ? 'warning'
                            : 'default'
                    }
                    size="sm"
                  >
                    {detailsRes.rawStatus === 'confirmed' || detailsRes.depositStatus === 'paid'
                      ? 'Paid'
                      : detailsRes.rawStatus === 'cancelled' || detailsRes.rawStatus === 'expired'
                        ? 'Cancelled'
                        : Number(checkoutSummary?.checkout_total_amount ?? detailsRes.checkoutTotalAmount ?? 0) > 0
                          ? 'Online Payment Required'
                          : (detailsRes.paymentStatus || 'No Deposit Required')}
                  </Badge>
                </div>

                <div className="reservation-details-invoice__rows">
                  <div className="reservation-details-invoice__row">
                    <span>SALO Booking Fee:</span>
                    <strong>₱{Number(checkoutSummary?.booking_fee_amount ?? detailsRes.bookingFeeAmount ?? 0).toFixed(2)}</strong>
                  </div>
                  <div className="reservation-details-invoice__row">
                    <span>Non-Refundable Reservation Fee:</span>
                    <strong>₱{Number(checkoutSummary?.deposit_amount ?? detailsRes.depositAmount ?? 0).toFixed(2)}</strong>
                  </div>
                  <div className="reservation-details-invoice__row">
                    <span>Dine-In Pre-Order:</span>
                    <strong>₱{Number(checkoutSummary?.preorder_amount ?? detailsRes.preorderAmount ?? 0).toFixed(2)}</strong>
                  </div>
                  <div className="reservation-details-invoice__total">
                    <span>Total Amount:</span>
                    <strong>
                      ₱{Number(checkoutSummary?.checkout_total_amount ?? detailsRes.checkoutTotalAmount ?? 0).toFixed(2)}
                    </strong>
                  </div>
                </div>

                  {(checkoutSummary?.hold_expires_at || detailsRes.holdExpiresAt) && detailsRes.rawStatus === 'awaiting_payment' && (
                    <p style={{ margin: '8px 0 0', fontSize: 11, color: 'var(--text-muted)' }}>
                      Temporary table hold expires: {formatManilaDateTime(checkoutSummary?.hold_expires_at || detailsRes.holdExpiresAt)}
                    </p>
                  )}

                  {checkoutError && (
                    <p role="alert" className="reservation-details-error">
                      {checkoutError}
                    </p>
                  )}

                  {detailsRes.rawStatus === 'awaiting_payment' && detailsRes.depositStatus !== 'paid' && (
                    <div style={{ marginTop: 10 }}>
                      {Array.isArray(checkoutSummary?.allowed_payment_channels) && checkoutSummary.allowed_payment_channels.length > 0 ? (
                        <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
                          <select
                            value={checkoutChannel}
                            onChange={(e) => setCheckoutChannel(e.target.value)}
                            disabled={checkoutBusy}
                            aria-label="Unified checkout payment method"
                            style={{ padding: '6px 10px', borderRadius: 8, border: '1px solid var(--border-primary)', fontSize: 12 }}
                          >
                            {checkoutSummary.allowed_payment_channels.map((ch) => (
                              <option key={ch} value={ch}>{String(ch).toUpperCase()}</option>
                            ))}
                          </select>
                          <Button variant="primary" size="sm" onClick={handleInitiateUnifiedCheckout} disabled={checkoutBusy || !checkoutChannel}>
                            {checkoutBusy
                              ? 'Initiating...'
                              : `Pay Online Total (₱${Number(checkoutSummary?.checkout_total_amount ?? detailsRes.checkoutTotalAmount ?? 0).toFixed(2)})`}
                          </Button>
                        </div>
                      ) : (
                        <p role="status" className="reservation-details-notice reservation-details-notice--warning">
                          <strong>Online Bank Checkout Unavailable:</strong> Verified online bank payment channels are not yet configured for unified reservation checkout. Cash and unapproved substitute channels are not accepted.
                        </p>
                      )}
                    </div>
                  )}
                </div>

              {/* Legacy Deposit Payment & Refund Status (only when NOT using unified checkout) */}
              {Number(detailsRes.depositAmount || 0) > 0 && !(
                Boolean(detailsRes.checkoutId) ||
                Number(detailsRes.bookingFeeAmount || 0) > 0 ||
                Number(detailsRes.preorderAmount || 0) > 0 ||
                Number(detailsRes.checkoutTotalAmount || 0) > Number(detailsRes.depositAmount || 0) ||
                Number(checkoutSummary?.checkout_total_amount || 0) > 0
              ) && (
                <div className="reservation-details-section reservation-details-deposit">
                  <div className="reservation-details-invoice__header">
                    <span className="reservation-details-section__title">
                      Reservation Deposit · ₱{Number(detailsRes.depositAmount).toFixed(2)}
                    </span>
                    <Badge
                      variant={
                        detailsRes.depositStatus === 'paid'
                          ? 'success'
                          : detailsRes.depositStatus === 'refunded'
                            ? 'info'
                            : 'warning'
                      }
                      size="sm"
                    >
                      {detailsRes.paymentStatus}
                    </Badge>
                  </div>

                  {depositError && (
                    <p role="alert" className="reservation-details-error">
                      {depositError}
                    </p>
                  )}

                  {detailsRes.depositUnderReview && (
                    <p role="status" className="reservation-details-notice reservation-details-notice--warning">
                      Reservation cancelled with paid deposit — not automatically refunded; currently under admin review.
                    </p>
                  )}

                  {detailsRes.latestRefund && (
                    <p style={{ margin: '8px 0 0', fontSize: 12, color: 'var(--text-secondary)' }}>
                      Refund ({detailsRes.latestRefund.payment_reference}): <strong>{detailsRes.latestRefund.refund_status}</strong> · ₱{Number(detailsRes.latestRefund.amount).toFixed(2)}
                    </p>
                  )}

                  {detailsRes.rawStatus === 'awaiting_payment' && detailsRes.depositStatus === 'pending' && (
                    <div style={{ marginTop: 10, display: 'flex', flexDirection: 'column', gap: 8 }}>
                      {(!detailsRes.latestPayment || ['failed', 'expired', 'voided', 'cancelled'].includes(detailsRes.latestPayment.payment_status)) ? (
                        <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
                          <select
                            value={depositChannel}
                            onChange={(e) => setDepositChannel(e.target.value)}
                            disabled={depositBusy}
                            aria-label="Deposit payment method"
                            style={{ padding: '6px 10px', borderRadius: 8, border: '1px solid var(--border-primary)', fontSize: 12 }}
                          >
                            <option value="gcash">GCash</option>
                            <option value="maya">Maya</option>
                            <option value="card">Card</option>
                          </select>
                          <Button variant="primary" size="sm" onClick={handleInitiateDeposit} disabled={depositBusy}>
                            {depositBusy ? 'Initiating...' : `Pay Deposit (₱${Number(detailsRes.depositAmount).toFixed(2)})`}
                          </Button>
                        </div>
                      ) : (
                        <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
                          {detailsRes.latestPayment.checkout_url ? (
                            <a
                              href={detailsRes.latestPayment.checkout_url}
                              target="_blank"
                              rel="noopener noreferrer"
                              style={{ fontSize: 12, fontWeight: 700, color: 'var(--accent)' }}
                            >
                              Open Payment Page <UiIcon name="external-link" size={13} />
                            </a>
                          ) : (
                            <>
                              <Button
                                variant="primary"
                                size="sm"
                                onClick={() => handleConfirmSandboxDeposit(detailsRes.latestPayment.payment_id)}
                                disabled={depositBusy}
                              >
                                {depositBusy ? 'Processing...' : `Complete Sandbox Payment (₱${Number(detailsRes.depositAmount).toFixed(2)})`}
                              </Button>
                              <Button
                                variant="outline"
                                size="sm"
                                onClick={() => handleFailSandboxDeposit(detailsRes.latestPayment.payment_id)}
                                disabled={depositBusy}
                              >
                                Simulate Failure
                              </Button>
                            </>
                          )}
                          <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => refreshDetailsFromServer(detailsRes.reservationId || detailsRes.id)}
                            disabled={depositBusy}
                          >
                            Refresh Status
                          </Button>
                        </div>
                      )}
                    </div>
                  )}
                </div>
              )}

              {/* Special Requests */}
              {detailsRes.specialRequests && (
                <div style={{ fontSize: 13 }}>
                  <span style={{ fontSize: 11, color: 'var(--text-muted)', display: 'block' }}>Special Requests</span>
                  <p style={{ margin: '2px 0 0', fontStyle: 'italic' }}>"{detailsRes.specialRequests}"</p>
                </div>
              )}

              {/* Linked Dine-In Pre-Order */}
              <div className="reservation-details-section reservation-details-preorder">
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
                  <div>
                    <span className="reservation-details-section__title">Dine-In Pre-Order Details</span>
                    {detailsRes.preOrder ? (
                      <>
                        <span className="reservation-details-preorder__included">
                          {detailsRes.preOrder.itemCount} {detailsRes.preOrder.itemCount === 1 ? 'item' : 'items'} · Included in the total above
                        </span>
                        <div className="reservation-details-preorder__reference">
                          <strong>{detailsRes.preOrder.orderReference}</strong>
                          <Badge variant={detailsRes.preOrder.orderStatus === 'ready' || detailsRes.preOrder.orderStatus === 'completed' ? 'success' : detailsRes.preOrder.orderStatus === 'cancelled' || detailsRes.preOrder.orderStatus === 'rejected' ? 'default' : 'info'}>
                            {detailsRes.preOrder.statusLabel}
                          </Badge>
                        </div>
                      </>
                    ) : (
                      <span className="reservation-details-section__supporting">No dishes pre-ordered yet.</span>
                    )}
                  </div>

                  {(['pending', 'approved', 'awaiting_payment', 'confirmed'].includes(detailsRes.rawStatus) && (!detailsRes.preOrder || detailsRes.preOrder.canCustomerEdit)) && (
                    <Button
                      size="sm"
                      variant="outline"
                      onClick={async () => {
                        setPreOrderError('');
                        setPreOrderModalOpen(true);
                        const existing = detailsRes.preOrder;
                        setPreOrderEditNotes(existing?.notes || '');
                        setPreOrderEditItems(
                          existing && !['cancelled', 'rejected', 'completed'].includes(existing.orderStatus)
                            ? existing.items.map((it) => {
                                const addOns = (it.addOns || []).map((ao) => ({
                                  id: Number(ao.addOnOptionId || 0),
                                  groupName: ao.groupName,
                                  name: ao.optionName,
                                  price: Number(ao.additionalPrice || 0),
                                }));
                                const optIds = addOns.map((ao) => ao.id).filter((n) => n > 0).sort((a, b) => a - b).join(',');
                                return {
                                  lineKey: `${Number(it.menuItemId)}:${optIds}:${String(it.specialInstructions || '').trim()}`,
                                  menuItemId: Number(it.menuItemId),
                                  name: it.itemName,
                                  image: it.photoImage || null,
                                  unitPrice: Number(it.unitPrice || 0),
                                  quantity: Number(it.quantity || 1),
                                  addOns,
                                  addOnOptionIds: addOns.map((ao) => ao.id).filter((n) => n > 0),
                                  specialInstructions: it.specialInstructions || '',
                                };
                              })
                            : [],
                        );
                        setPreOrderMenuLoading(true);
                        try {
                          const loaded = await publicRestaurantService.getRestaurantWithMenu(detailsRes.restaurantId);
                          setPreOrderRestaurant(loaded);
                        } catch {
                          setPreOrderError('Failed to load restaurant menu.');
                        } finally {
                          setPreOrderMenuLoading(false);
                        }
                      }}
                    >
                      {detailsRes.preOrder && !['cancelled', 'rejected'].includes(detailsRes.preOrder.orderStatus)
                        ? 'Edit Pre-Order'
                        : 'Add Menu Pre-Order'}
                    </Button>
                  )}
                </div>

                {detailsRes.preOrder && (
                  <>
                    {detailsRes.preOrder.editBlockedReason && !detailsRes.preOrder.canCustomerEdit && (
                      <div style={{ fontSize: 12, color: 'var(--text-secondary)', padding: '6px 10px', borderRadius: 6, background: 'rgba(245, 158, 11, 0.1)' }}>
                        {detailsRes.preOrder.editBlockedReason}
                      </div>
                    )}
                    <div style={{ display: 'flex', flexDirection: 'column', gap: 6 }}>
                      {detailsRes.preOrder.items.map((item) => (
                        <div key={item.orderItemId || `${item.menuItemId}-${item.itemName}`} className="reservation-details-preorder__item">
                          <div>
                            <strong>{item.quantity}× {item.itemName}</strong>
                            {item.addOns?.length > 0 && (
                              <div style={{ fontSize: 11, color: 'var(--text-muted)' }}>
                                {item.addOns.map((ao) => ao.optionName).join(', ')}
                              </div>
                            )}
                            {item.specialInstructions && (
                              <div style={{ fontSize: 11, color: 'var(--text-secondary)', fontStyle: 'italic' }}>
                                Note: {item.specialInstructions}
                              </div>
                            )}
                          </div>
                        </div>
                      ))}
                    </div>
                    {detailsRes.preOrder.notes && (
                      <div style={{ fontSize: 12, color: 'var(--text-secondary)' }}>
                        <strong>Kitchen Notes:</strong> {detailsRes.preOrder.notes}
                      </div>
                    )}
                  </>
                )}
              </div>

              {/* Restaurant Reservation Policy Notes */}
              {detailsRes.reservationNotes && (
                <div style={{ fontSize: 12, color: 'var(--text-secondary)' }}>
                  <span style={{ fontSize: 11, color: 'var(--text-muted)', display: 'block' }}>Restaurant Policy Notes</span>
                  <p style={{ margin: '2px 0 0' }}>{detailsRes.reservationNotes}</p>
                </div>
              )}

              {/* Status History Timeline */}
              {detailsLoading ? (
                <span style={{ fontSize: 12, color: 'var(--text-muted)' }}>Loading activity history…</span>
              ) : Array.isArray(detailsRes.history) && detailsRes.history.length > 0 && (
                <div className="reservation-details-history" aria-label="Reservation status history">
                  <div className="reservation-details-history__heading">
                    <span className="reservation-details-section__title">Status History</span>
                    <span>Oldest first</span>
                  </div>
                  <div style={{ display: 'flex', flexDirection: 'column', gap: 6 }}>
                    {detailsRes.history.map((item) => {
                      const isInitialPending = !item.fromStatus && String(item.toStatus).toLowerCase() === 'pending';

                      return (
                        <div
                          key={item.historyId || `${item.toStatus}-${item.createdAt}`}
                          className="reservation-details-history__row"
                        >
                          <div>
                            <strong>{isInitialPending ? 'Request submitted' : item.toStatusLabel || item.toStatus}</strong>
                            {item.note && !isInitialPending && (
                              <span className="reservation-details-history__note"> — {item.note}</span>
                            )}
                          </div>
                          <span className="reservation-details-history__date">
                            {formatManilaDateTime(item.createdAt)}
                          </span>
                        </div>
                      );
                    })}
                  </div>
                </div>
              )}
            </div>
          </Modal>
        )}
        {detailsRes && preOrderModalOpen && (
          <Modal
            open={preOrderModalOpen}
            onClose={() => !preOrderBusy && setPreOrderModalOpen(false)}
            title={`Edit Dine-In Pre-Order · ${detailsRes.reference || detailsRes.id}`}
            size="lg"
            footer={
              <div style={{ display: 'flex', justifyContent: 'space-between', width: '100%', gap: 8 }}>
                <Button variant="outline" size="sm" onClick={() => setPreOrderModalOpen(false)} disabled={preOrderBusy}>
                  Cancel
                </Button>
                <Button
                  variant="primary"
                  size="sm"
                  loading={preOrderBusy}
                  disabled={preOrderBusy}
                  onClick={async () => {
                    setPreOrderBusy(true);
                    setPreOrderError('');
                    try {
                      const updatedPreOrder = await customerService.updateReservationPreOrder(
                        detailsRes.reservationId || detailsRes.id,
                        {
                          items: preOrderEditItems.map((entry) => ({
                            menuItemId: entry.menuItemId,
                            quantity: entry.quantity,
                            addOnOptionIds: entry.addOnOptionIds || [],
                            specialInstructions: entry.specialInstructions || null,
                          })),
                          notes: preOrderEditNotes,
                        },
                      );
                      setDetailsRes((prev) => (prev ? { ...prev, preOrder: updatedPreOrder } : prev));
                      setPreOrderModalOpen(false);
                      setSuccessBanner(updatedPreOrder ? 'Reservation pre-order updated.' : 'Reservation pre-order cancelled.');
                      loadReservations();
                    } catch (err) {
                      setPreOrderError(err?.message || 'Unable to update pre-order.');
                    } finally {
                      setPreOrderBusy(false);
                    }
                  }}
                >
                  {preOrderEditItems.length === 0 ? 'Cancel Pre-Order' : 'Save Pre-Order'}
                </Button>
              </div>
            }
          >
            {preOrderError && (
              <div role="alert" style={{ marginBottom: 12, padding: 10, borderRadius: 8, background: '#fef2f2', color: '#b91c1c', fontSize: 12, fontWeight: 600 }}>
                {preOrderError}
              </div>
            )}
            <ReservationPreOrderSection
              restaurant={preOrderRestaurant || { id: detailsRes.restaurantId, name: detailsRes.restaurantName, menu: [] }}
              menuLoading={preOrderMenuLoading}
              preOrderItems={preOrderEditItems}
              onChangeItems={setPreOrderEditItems}
              preOrderNotes={preOrderEditNotes}
              onChangeNotes={setPreOrderEditNotes}
            />
          </Modal>
        )}
      </div>
    </CustomerLayout>
  );
}
