import UiIcon from '../../../components/common/AppIcons';
import { useState, useEffect, useMemo, useCallback, useRef } from 'react';
import { useNavigate } from 'react-router-dom';
import Modal from '../../../components/common/Modal';
import Button from '../../../components/common/Button';
import Badge from '../../../components/common/Badge';
import { useAuth } from '../../../hooks/useAuth';
import customerService from '../../../services/customerService';
import publicRestaurantService from '../../../services/publicRestaurantService';
import ReservationPreOrderSection from './ReservationPreOrderSection';
import DemoPaymentModal from '../../../components/payments/DemoPaymentModal';

const REASON_LABELS = {
  TOO_SOON: 'Within minimum notice window',
  PAST_TIME: 'Time has passed',
  FULLY_BOOKED: 'All suitable tables reserved',
  NO_FIT: 'No table fits party size/area',
  CLOSED: 'Outside operating hours',
};

const DURATION_OPTIONS = [
  { minutes: 60, label: '1 hr' },
  { minutes: 120, label: '2 hrs' },
  { minutes: 180, label: '3 hrs (Max)' },
];

function localDateKey(date) {
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

function monthKeyFromDate(date) {
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, '0');
  return `${year}-${month}`;
}

function makeIdempotencyKey() {
  const rand = Math.random().toString(36).slice(2, 12);
  const ts = Date.now().toString(36);
  return `res-${ts}-${rand}`;
}

export default function ReservationModal({ open, onClose, restaurant, onReservationCreated }) {
  const { user, isAuthenticated } = useAuth();
  const navigate = useNavigate();

  const [calendarDate, setCalendarDate] = useState(() => {
    const d = new Date();
    d.setDate(d.getDate() + 1);
    return d;
  });

  const [date, setDate] = useState(() => {
    const d = new Date();
    d.setDate(d.getDate() + 1);
    return localDateKey(d);
  });

  const [time, setTime] = useState('');
  const [selectedStartIso, setSelectedStartIso] = useState('');
  const [guests, setGuests] = useState(2);
  const [durationMinutes, setDurationMinutes] = useState(120);
  const [seatingArea, setSeatingArea] = useState('any');
  const [selectedTableId, setSelectedTableId] = useState('');
  const [specialRequests, setSpecialRequests] = useState('');

  // Guest contact details (prefilled from auth; collapsed by default)
  const [guestName, setGuestName] = useState('');
  const [guestPhone, setGuestPhone] = useState('');
  const [editingContact, setEditingContact] = useState(false);
  const [showPreferences, setShowPreferences] = useState(false);
  const [showAllSlots, setShowAllSlots] = useState(false);

  // API state
  const [reservationInfo, setReservationInfo] = useState(null);
  const [monthOverviewMap, setMonthOverviewMap] = useState({});
  const [monthLoading, setMonthLoading] = useState(false);
  const [dayAvailability, setDayAvailability] = useState(null);
  const [dayLoading, setDayLoading] = useState(false);
  const [slotTables, setSlotTables] = useState([]);
  const [tablesLoading, setTablesLoading] = useState(false);

  // Optional pay-at-restaurant pre-order
  const [preOrderOpen, setPreOrderOpen] = useState(false);
  const [preOrderItems, setPreOrderItems] = useState([]);
  const [preOrderNotes, setPreOrderNotes] = useState('');
  const [menuRestaurant, setMenuRestaurant] = useState(null);
  const [menuLoading, setMenuLoading] = useState(false);

  // Submission & payment state
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [demoPaymentOpen, setDemoPaymentOpen] = useState(false);
  const [demoChannel, setDemoChannel] = useState('gcash');
  const [demoError, setDemoError] = useState('');
  const [confirmedReservation, setConfirmedReservation] = useState(null);
  const [formError, setFormError] = useState('');
  const [suggestedAlternatives, setSuggestedAlternatives] = useState([]);
  const [idempotencyKey, setIdempotencyKey] = useState(() => makeIdempotencyKey());

  useEffect(() => {
    if (user) {
      const fullName = [user.first_name, user.last_name].filter(Boolean).join(' ').trim();
      setGuestName((prev) => prev || fullName || user.name || user.username || '');
      setGuestPhone((prev) => prev || user.phone_number || user.phone || '');
    }
  }, [user]);

  useEffect(() => {
    setIdempotencyKey(makeIdempotencyKey());
  }, [restaurant?.id, date, time, selectedStartIso, guests, durationMinutes, seatingArea, selectedTableId]);

  const restaurantId = restaurant?.id;
  const activeMenuRestaurant = useMemo(() => {
    if (Array.isArray(restaurant?.menu) && restaurant.menu.length > 0) return restaurant;
    return menuRestaurant || restaurant;
  }, [restaurant, menuRestaurant]);

  useEffect(() => {
    setPreOrderItems([]);
    setPreOrderNotes('');
    setPreOrderOpen(false);
    setMenuRestaurant(null);
  }, [restaurantId]);

  useEffect(() => {
    if (!open || !preOrderOpen || !restaurantId) return;
    if (Array.isArray(restaurant?.menu) && restaurant.menu.length > 0) return;
    if (menuRestaurant && String(menuRestaurant.id) === String(restaurantId)) return;

    let cancelled = false;
    setMenuLoading(true);
    publicRestaurantService
      .getRestaurantWithMenu(restaurantId)
      .then((loaded) => {
        if (!cancelled && loaded) setMenuRestaurant(loaded);
      })
      .catch(() => {})
      .finally(() => {
        if (!cancelled) setMenuLoading(false);
      });
    return () => {
      cancelled = true;
    };
  }, [open, preOrderOpen, restaurantId, restaurant?.menu, menuRestaurant]);

  const currentMonthKey = useMemo(() => monthKeyFromDate(calendarDate), [calendarDate]);
  const selectedSlotRef = useRef({ time: '', selectedStartIso: '' });

  useEffect(() => {
    selectedSlotRef.current = { time, selectedStartIso };
  }, [time, selectedStartIso]);

  useEffect(() => {
    if (!open || !restaurantId) return undefined;
    let active = true;

    customerService.getReservationInfo(restaurantId)
      .then((info) => {
        if (!active || !info) return;
        setReservationInfo(info);
        if (info.effectiveMaxPartySize) {
          const maxParty = Math.max(1, info.effectiveMaxPartySize);
          setGuests((prev) => (prev > maxParty ? maxParty : prev));
        }
      })
      .catch(() => {
        if (active) setReservationInfo(null);
      });

    return () => {
      active = false;
    };
  }, [open, restaurantId]);

  const loadMonthOverview = useCallback(async () => {
    if (!open || !restaurantId) return;
    setMonthLoading(true);
    try {
      const overview = await customerService.getReservationMonthOverview(
        restaurantId,
        currentMonthKey,
        guests,
      );
      const nextMap = {};
      (overview?.days || []).forEach((d) => {
        nextMap[d.date] = {
          status: d.status,
          isClosed: d.status === 'closed',
          availableSlots: d.availableSlots,
          totalSlots: d.totalSlots,
          reasonCode: d.reasonCode,
        };
      });
      setMonthOverviewMap(nextMap);
    } catch {
      setMonthOverviewMap({});
    } finally {
      setMonthLoading(false);
    }
  }, [open, restaurantId, currentMonthKey, guests]);

  useEffect(() => {
    loadMonthOverview();
  }, [loadMonthOverview]);

  const loadDayAvailability = useCallback(async () => {
    if (!open || !restaurantId || !date) return;
    setDayLoading(true);
    try {
      const areaParam = seatingArea && seatingArea !== 'any' ? seatingArea : '';
      const avail = await customerService.getReservationAvailability(
        restaurantId,
        date,
        guests,
        areaParam,
        durationMinutes,
      );
      setDayAvailability(avail);

      const { time: currentTime, selectedStartIso: currentStartIso } = selectedSlotRef.current;
      if (currentTime && avail?.slots) {
        const matching = avail.slots.find(
          (s) => (s.start === currentStartIso || s.time === currentTime) && s.available,
        );
        if (!matching) {
          setTime('');
          setSelectedStartIso('');
          setSelectedTableId('');
          setSlotTables([]);
        }
      }
    } catch (err) {
      setDayAvailability({
        bookable: false,
        isClosed: false,
        message: err?.message || 'Unable to load available time slots for this date.',
        slots: [],
      });
    } finally {
      setDayLoading(false);
    }
  }, [open, restaurantId, date, guests, seatingArea, durationMinutes]);

  useEffect(() => {
    loadDayAvailability();
  }, [loadDayAvailability]);

  useEffect(() => {
    if (!open || !restaurantId || !selectedStartIso) {
      setSlotTables([]);
      setSelectedTableId('');
      return undefined;
    }

    let active = true;
    setTablesLoading(true);
    const areaParam = seatingArea && seatingArea !== 'any' ? seatingArea : '';

    customerService.getReservationTables(restaurantId, selectedStartIso, guests, areaParam, durationMinutes)
      .then((res) => {
        if (!active) return;
        const tables = Array.isArray(res?.availableTables) ? res.availableTables : [];
        setSlotTables(tables);
        setSelectedTableId((prevTableId) => {
          if (!prevTableId) return prevTableId;
          return tables.some((t) => String(t.tableId) === String(prevTableId)) ? prevTableId : '';
        });
      })
      .catch(() => {
        if (active) setSlotTables([]);
      })
      .finally(() => {
        if (active) setTablesLoading(false);
      });

    return () => {
      active = false;
    };
  }, [open, restaurantId, selectedStartIso, guests, seatingArea, durationMinutes]);

  const calendarDays = useMemo(() => {
    const year = calendarDate.getFullYear();
    const month = calendarDate.getMonth();

    const firstDay = new Date(year, month, 1);
    const startOffset = (firstDay.getDay() + 6) % 7;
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

  const seatingAreaOptions = useMemo(() => {
    const areas = Array.isArray(reservationInfo?.diningAreas) ? reservationInfo.diningAreas : [];
    return [
      { id: 'any', name: 'Any Available Area', desc: 'Best available table across all zones' },
      ...areas.map((areaName) => ({
        id: areaName,
        name: areaName,
        desc: `Tables in ${areaName}`,
      })),
    ];
  }, [reservationInfo]);

  const maxPartySize = useMemo(() => {
    return Number(
      reservationInfo?.effectiveMaxPartySize ??
        reservationInfo?.reservationMaxPartySize ??
        restaurant?.reservationMaxPartySize ??
        8,
    );
  }, [reservationInfo, restaurant]);

  const minPartySize = useMemo(() => {
    return Math.max(1, Number(reservationInfo?.smallestMinPartySize ?? 1));
  }, [reservationInfo]);

  const partySizePresets = useMemo(() => {
    const base = [1, 2, 3, 4, 6, 8, 10, 12];
    const valid = base.filter((n) => n >= minPartySize && n <= maxPartySize);
    if (!valid.includes(maxPartySize) && maxPartySize >= minPartySize) {
      valid.push(maxPartySize);
    }
    return valid.length > 0 ? valid : [1, 2, 4];
  }, [minPartySize, maxPartySize]);

  const preOrderItemCount = useMemo(
    () => preOrderItems.reduce((sum, item) => sum + Number(item.quantity || 0), 0),
    [preOrderItems],
  );
  const preOrderSubtotal = useMemo(
    () => preOrderItems.reduce((sum, item) => sum + Number(item.unitPrice || 0) * Number(item.quantity || 0), 0),
    [preOrderItems],
  );

  if (!restaurant) return null;

  const depositRequired = Boolean(
    reservationInfo?.reservationDepositRequired ?? restaurant.reservationDepositRequired ?? false,
  );
  const depositAmount = depositRequired
    ? Number(reservationInfo?.reservationDepositAmount ?? restaurant.reservationDepositAmount ?? 0)
    : 0;
  const bookingFeeAmount = Number(
    reservationInfo?.reservationBookingFee ?? restaurant.reservationBookingFee ?? 0,
  );
  const serviceFee = Number(
    reservationInfo?.reservationServiceFee ?? restaurant.reservationServiceFee ?? 0,
  );
  const overtimeRatePerHour = Number(
    reservationInfo?.reservationOvertimeFeePerHour ?? restaurant.reservationOvertimeFeePerHour ?? 100,
  );
  const allowedPaymentChannels = Array.isArray(reservationInfo?.allowedPaymentChannels)
    ? reservationInfo.allowedPaymentChannels
    : [];

  // Only the non-refundable reservation fee is paid online upfront; pre-order is paid at the restaurant
  const totalUpfrontFee = bookingFeeAmount + depositAmount + serviceFee;

  const acceptingReservations =
    reservationInfo !== null
      ? reservationInfo.bookable && reservationInfo.acceptingReservations
      : restaurant.canReserve !== false && restaurant.operatingSchedule?.acceptingReservations !== false;

  const todayDate = new Date();
  const todayKey = localDateKey(todayDate);
  const tomorrowDate = new Date();
  tomorrowDate.setDate(tomorrowDate.getDate() + 1);
  const tomorrowKey = localDateKey(tomorrowDate);

  const allSlots = dayAvailability?.slots || [];
  const availableSlots = allSlots.filter((s) => Boolean(s.available));
  const visibleSlots = showAllSlots ? allSlots : availableSlots;

  const handleMonthShift = (step) => {
    const next = new Date(calendarDate);
    next.setMonth(next.getMonth() + step);
    setCalendarDate(next);
  };

  const handleSelectDate = (dateKey, isDisabled) => {
    if (isDisabled) return;
    setDate(dateKey);
    setTime('');
    setSelectedStartIso('');
    setSelectedTableId('');
    setFormError('');
    setSuggestedAlternatives([]);
  };

  const handleQuickDate = (targetDate) => {
    const key = localDateKey(targetDate);
    setCalendarDate(new Date(targetDate));
    handleSelectDate(key, false);
  };

  const handleSelectSlot = (slot) => {
    if (!slot || !slot.available) return;
    setTime(slot.time || slot.timeLabel || '');
    setSelectedStartIso(slot.start || `${date}T${slot.time}`);
    setSelectedTableId('');
    setFormError('');
    setSuggestedAlternatives([]);
  };

  const validateReservation = () => {
    if (!isAuthenticated) {
      return 'Please sign in to your customer account to book a table reservation.';
    }
    if (!date) return 'Please choose a dining date.';
    if (date < todayKey) return 'Reservations must be scheduled for today or a future date.';
    if (!time && !selectedStartIso) return 'Please select an available arrival time slot.';
    if (!guestName.trim()) {
      setEditingContact(true);
      return 'Please provide the primary guest name.';
    }
    if (!guestPhone.trim()) {
      setEditingContact(true);
      return 'Please provide a contact phone number.';
    }
    return '';
  };

  const handleBookTable = async () => {
    const validationMessage = validateReservation();
    if (validationMessage) {
      setFormError(validationMessage);
      return;
    }

    if (totalUpfrontFee > 0 && !demoPaymentOpen) {
      setFormError('');
      setDemoError('');
      setDemoPaymentOpen(true);
      return;
    }

    await submitReservationRequest();
  };

  const submitReservationRequest = async () => {
    setIsSubmitting(true);
    setFormError('');
    setDemoError('');
    setSuggestedAlternatives([]);

    try {
      const startPayload = selectedStartIso || `${date}T${time}`;
      const created = await customerService.createReservation({
        restaurantId: Number(restaurant.id),
        start: startPayload,
        partySize: Number(guests),
        durationMinutes: Number(durationMinutes),
        tableId: selectedTableId ? Number(selectedTableId) : null,
        diningArea: seatingArea && seatingArea !== 'any' ? seatingArea : null,
        contactName: guestName.trim(),
        contactPhone: guestPhone.trim(),
        specialRequests: specialRequests.trim() || null,
        idempotencyKey,
        checkoutNow: totalUpfrontFee > 0 && allowedPaymentChannels.length > 0,
        ...(preOrderItems.length > 0
          ? {
              preOrder: {
                items: preOrderItems.map((entry) => ({
                  menuItemId: Number(entry.menuItemId),
                  quantity: Number(entry.quantity),
                  addOnOptionIds: entry.addOnOptionIds || [],
                  specialInstructions: entry.specialInstructions || null,
                })),
                notes: preOrderNotes.trim() || null,
              },
            }
          : {}),
      });

      setConfirmedReservation(created);
      setDemoPaymentOpen(false);
      if (typeof window !== 'undefined') {
        window.dispatchEvent(new CustomEvent('salo:notificationsUpdated'));
      }
      if (typeof onReservationCreated === 'function') {
        onReservationCreated(created);
      }
    } catch (err) {
      const msg = err?.message || 'Unable to complete your reservation request.';
      setFormError(msg);
      setDemoError(msg);
      if (Array.isArray(err?.suggestedAlternatives) && err.suggestedAlternatives.length > 0) {
        setSuggestedAlternatives(err.suggestedAlternatives);
      }
      loadDayAvailability();
      loadMonthOverview();
    } finally {
      setIsSubmitting(false);
    }
  };

  const handleResetAndClose = () => {
    setConfirmedReservation(null);
    setFormError('');
    setSuggestedAlternatives([]);
    setPreOrderItems([]);
    setPreOrderNotes('');
    setPreOrderOpen(false);
    onClose();
  };

  const handleViewMyBookings = () => {
    handleResetAndClose();
    navigate('/customer/reservations');
  };

  return (
    <>
      <Modal
        open={open}
        onClose={handleResetAndClose}
        title=""
        size="lg"
        footer={
          confirmedReservation ? (
            <div style={{ display: 'flex', gap: 'var(--space-2)', width: '100%' }}>
              <Button variant="outline" fullWidth onClick={handleResetAndClose}>
                Close
              </Button>
              <Button variant="primary" fullWidth onClick={handleViewMyBookings}>
                Done &amp; View My Bookings
              </Button>
            </div>
          ) : !acceptingReservations ? (
            <Button variant="primary" fullWidth disabled>
              Reservations Unavailable
            </Button>
          ) : (
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', width: '100%', gap: 'var(--space-2)', flexWrap: 'wrap' }}>
              <div style={{ lineHeight: 1.25 }}>
                <span style={{ fontSize: 11, color: 'var(--text-muted)', textTransform: 'uppercase', fontWeight: 700 }}>
                  {totalUpfrontFee > 0 ? 'Upfront Reservation Fee (Non-Refundable)' : 'Free Table Reservation'}
                </span>
                <p style={{ fontSize: 'var(--font-size-md)', fontWeight: 800, color: 'var(--text-primary)', margin: '2px 0 0' }}>
                  ₱{totalUpfrontFee.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                  {preOrderSubtotal > 0 && (
                    <span style={{ fontSize: 11, fontWeight: 600, color: 'var(--text-secondary)', marginLeft: 8 }}>
                      + ₱{preOrderSubtotal.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} Pay at Restaurant
                    </span>
                  )}
                </p>
              </div>

              <Button
                variant="primary"
                size="md"
                loading={isSubmitting}
                onClick={handleBookTable}
                disabled={!date || (!time && !selectedStartIso) || isSubmitting}
                style={{ minWidth: 220 }}
              >
                {isSubmitting
                  ? 'Confirming...'
                  : totalUpfrontFee > 0
                    ? `Pay ₱${totalUpfrontFee.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} & Confirm`
                    : 'Confirm Table Reservation'}
              </Button>
            </div>
          )
        }
      >
        {confirmedReservation ? (
          /* Ticket-Style Instant Confirmation Receipt */
          <div style={{
            padding: 'var(--space-2) 0',
            display: 'flex',
            flexDirection: 'column',
            alignItems: 'center',
            gap: 'var(--space-3)',
          }}>
            <div style={{
              width: '100%',
              maxWidth: 440,
              background: 'var(--surface-primary, #ffffff)',
              borderRadius: 16,
              boxShadow: '0 8px 24px rgba(15, 23, 42, 0.08)',
              border: '1px solid var(--border-secondary)',
              padding: '28px 24px 22px',
              position: 'relative',
              textAlign: 'center',
            }}>
              <div style={{
                width: 56,
                height: 56,
                borderRadius: '50%',
                background: 'rgba(34, 197, 94, 0.14)',
                display: 'flex',
                alignItems: 'center',
                justifyContent: 'center',
                margin: '0 auto 14px',
              }}>
                <div style={{
                  width: 34,
                  height: 34,
                  borderRadius: '50%',
                  background: '#22c55e',
                  color: '#ffffff',
                  display: 'flex',
                  alignItems: 'center',
                  justifyContent: 'center',
                  fontSize: 18,
                  fontWeight: 800,
                }}>
                  ✓
                </div>
              </div>

              <h3 style={{
                fontSize: 'var(--font-size-lg)',
                fontWeight: 800,
                margin: '0 0 4px',
                color: 'var(--text-primary)',
              }}>
                Table Confirmed at {restaurant.name}
              </h3>

              <p style={{
                fontSize: 'var(--font-size-xs)',
                color: 'var(--text-secondary)',
                margin: '0 0 18px',
              }}>
                Your reservation is approved immediately. Please arrive 15 minutes early once confirmed.
              </p>

              {confirmedReservation.assignedDiningAreaDiffers && (
                <div
                  role="status"
                  style={{
                    marginBottom: 16,
                    padding: '8px 12px',
                    borderRadius: 10,
                    background: 'rgba(245, 158, 11, 0.12)',
                    color: '#92400e',
                    fontSize: 11,
                    textAlign: 'left',
                  }}
                >
                  Your preferred dining area was full for this slot, so we assigned the best available table in{' '}
                  <strong>{confirmedReservation.diningArea}</strong>.
                </div>
              )}

              <div style={{
                display: 'flex',
                flexDirection: 'column',
                gap: 9,
                fontSize: 'var(--font-size-xs)',
                textAlign: 'left',
              }}>
                <div style={{ display: 'flex', justifyContent: 'space-between', gap: 12 }}>
                  <span style={{ color: 'var(--text-muted)' }}>Booking Reference:</span>
                  <strong style={{ color: 'var(--text-primary)', fontVariantNumeric: 'tabular-nums' }}>
                    {confirmedReservation.reference || `#${confirmedReservation.id}`}
                  </strong>
                </div>
                <div style={{ display: 'flex', justifyContent: 'space-between', gap: 12 }}>
                  <span style={{ color: 'var(--text-muted)' }}>Date &amp; Time:</span>
                  <strong style={{ color: 'var(--text-primary)', fontVariantNumeric: 'tabular-nums' }}>
                    {confirmedReservation.date || date} · {confirmedReservation.time || time}
                  </strong>
                </div>
                <div style={{ display: 'flex', justifyContent: 'space-between', gap: 12 }}>
                  <span style={{ color: 'var(--text-muted)' }}>Stay Duration:</span>
                  <strong style={{ color: 'var(--text-primary)' }}>
                    {Math.round((confirmedReservation.durationMinutes || durationMinutes) / 60)} hr(s) (Max 3 hrs)
                  </strong>
                </div>
                <div style={{ display: 'flex', justifyContent: 'space-between', gap: 12 }}>
                  <span style={{ color: 'var(--text-muted)' }}>Party Size:</span>
                  <strong style={{ color: 'var(--text-primary)' }}>
                    {confirmedReservation.guests || guests} {(confirmedReservation.guests || guests) === 1 ? 'Guest' : 'Guests'}
                  </strong>
                </div>
                <div style={{ display: 'flex', justifyContent: 'space-between', gap: 12 }}>
                  <span style={{ color: 'var(--text-muted)' }}>Table &amp; Area:</span>
                  <strong style={{ color: 'var(--text-primary)', textAlign: 'right' }}>
                    {confirmedReservation.tableName ? `Table ${confirmedReservation.tableName} · ` : ''}
                    {confirmedReservation.seatingArea || 'General Dining'}
                  </strong>
                </div>
              </div>

              <div style={{
                position: 'relative',
                margin: '16px 0',
                height: 1,
                borderTop: '2px dashed var(--border-primary)',
              }} />

              <div style={{
                display: 'flex',
                flexDirection: 'column',
                gap: 8,
                fontSize: 'var(--font-size-xs)',
                textAlign: 'left',
              }}>
                {totalUpfrontFee > 0 && (
                  <div style={{ display: 'flex', justifyContent: 'space-between', gap: 12 }}>
                    <span style={{ color: 'var(--text-muted)' }}>Paid Reservation Fee (Non-Refundable):</span>
                    <strong style={{ color: 'var(--text-primary)', fontVariantNumeric: 'tabular-nums' }}>
                      ₱{totalUpfrontFee.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                    </strong>
                  </div>
                )}
                {confirmedReservation.preOrder && (
                  <div style={{ display: 'flex', justifyContent: 'space-between', gap: 12 }}>
                    <span style={{ color: 'var(--text-muted)' }}>
                      Pre-Order ({confirmedReservation.preOrder.itemCount} items · Pay at Restaurant):
                    </span>
                    <strong style={{ color: 'var(--text-primary)', fontVariantNumeric: 'tabular-nums' }}>
                      ₱{Number(confirmedReservation.preOrder.totalAmount || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                    </strong>
                  </div>
                )}
              </div>

              <div style={{
                marginTop: 14,
                background: 'var(--surface-secondary)',
                borderRadius: 10,
                padding: '10px 12px',
                textAlign: 'left',
                fontSize: 11,
                color: 'var(--text-secondary)',
                lineHeight: 1.45,
              }}>
                <strong>What happens next:</strong> You will receive a confirmation notification <strong>2 hours before</strong> your booking. You can confirm or cancel up to <strong>1 hour before</strong> arrival.
              </div>
            </div>
          </div>
        ) : !acceptingReservations ? (
          <div role="status" style={{ padding: 'var(--space-5)', borderRadius: 'var(--radius-lg)', background: 'var(--bg-secondary)', color: 'var(--text-secondary)', textAlign: 'center' }}>
            <h2 style={{ margin: '0 0 var(--space-2)', color: 'var(--text-primary)', fontSize: 'var(--font-size-lg)' }}>
              Reservations Currently Unavailable
            </h2>
            <p style={{ margin: 0, fontSize: 'var(--font-size-sm)' }}>
              {reservationInfo?.message || 'This restaurant is not accepting reservation requests right now. Please check back later.'}
            </p>
          </div>
        ) : (
          <div style={{ display: 'flex', flexDirection: 'column', gap: 'var(--space-3)' }}>
            {/* Header */}
            <div>
              <span style={{ fontSize: 11, fontWeight: 700, color: 'var(--accent)', textTransform: 'uppercase', letterSpacing: '0.06em' }}>
                Instant Table Booking
              </span>
              <h2 style={{ fontSize: 'var(--font-size-xl)', fontWeight: 800, color: 'var(--text-primary)', margin: '2px 0' }}>
                Reserve a Table at {restaurant.name}
              </h2>
              <p style={{ fontSize: 'var(--font-size-xs)', color: 'var(--text-secondary)', margin: 0 }}>
                {reservationInfo?.reservationNotes || 'Pick your party size, stay duration (1–3 hrs), date, and arrival time.'}
              </p>
            </div>

            {formError && (
              <div
                role="alert"
                style={{
                  background: 'var(--status-error-bg, #fef2f2)',
                  color: 'var(--status-error-text, #b91c1c)',
                  borderRadius: 'var(--radius-md)',
                  padding: 'var(--space-3)',
                  fontSize: 'var(--font-size-xs)',
                  fontWeight: 600,
                }}
              >
                <div>{formError}</div>
                {suggestedAlternatives.length > 0 && (
                  <div style={{ marginTop: 8 }}>
                    <span style={{ display: 'block', marginBottom: 4, fontWeight: 700 }}>
                      Nearest available times on {date}:
                    </span>
                    <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
                      {suggestedAlternatives.map((alt) => (
                        <button
                          key={alt.start || alt.time}
                          type="button"
                          onClick={() => handleSelectSlot({ ...alt, available: true })}
                          style={{
                            padding: '4px 10px',
                            borderRadius: 6,
                            border: '1px solid var(--accent)',
                            background: '#ffffff',
                            color: 'var(--accent)',
                            fontWeight: 700,
                            fontSize: 11,
                            cursor: 'pointer',
                          }}
                        >
                          {alt.time_label || alt.timeLabel || alt.time} ({alt.available_table_count ?? alt.availableTableCount ?? 1} open)
                        </button>
                      ))}
                    </div>
                  </div>
                )}
              </div>
            )}

            {/* 1. Party Size + Stay Duration Row */}
            <div style={{
              display: 'grid',
              gridTemplateColumns: 'repeat(auto-fit, minmax(230px, 1fr))',
              gap: 'var(--space-2)',
              padding: 'var(--space-3)',
              background: 'var(--surface-secondary)',
              borderRadius: 'var(--radius-md)',
              border: '1px solid var(--border-secondary)',
            }}>
              <div>
                <span style={{ fontSize: 11, fontWeight: 700, color: 'var(--text-primary)', display: 'block', marginBottom: 6 }}>
                  <UiIcon name="users" size={13} /> Guests ({minPartySize}–{maxPartySize})
                </span>
                <div style={{ display: 'flex', gap: 5, flexWrap: 'wrap' }}>
                  {partySizePresets.map((num) => (
                    <button
                      key={num}
                      type="button"
                      onClick={() => setGuests(num)}
                      style={{
                        padding: '4px 10px',
                        borderRadius: 6,
                        fontSize: 12,
                        fontWeight: 700,
                        border: guests === num ? '1.5px solid var(--accent)' : '1px solid var(--border-primary)',
                        background: guests === num ? 'var(--accent)' : 'var(--surface-primary)',
                        color: guests === num ? '#ffffff' : 'var(--text-primary)',
                        cursor: 'pointer',
                      }}
                    >
                      {num}
                    </button>
                  ))}
                </div>
              </div>

              <div>
                <span style={{ fontSize: 11, fontWeight: 700, color: 'var(--text-primary)', display: 'block', marginBottom: 6 }}>
                  <UiIcon name="timer" size={13} /> Stay Duration (Min 1 hr · Max 3 hrs)
                </span>
                <div style={{ display: 'flex', gap: 5, flexWrap: 'wrap' }}>
                  {DURATION_OPTIONS.map((opt) => (
                    <button
                      key={opt.minutes}
                      type="button"
                      onClick={() => setDurationMinutes(opt.minutes)}
                      style={{
                        padding: '4px 10px',
                        borderRadius: 6,
                        fontSize: 12,
                        fontWeight: 700,
                        border: durationMinutes === opt.minutes ? '1.5px solid var(--accent)' : '1px solid var(--border-primary)',
                        background: durationMinutes === opt.minutes ? 'var(--accent)' : 'var(--surface-primary)',
                        color: durationMinutes === opt.minutes ? '#ffffff' : 'var(--text-primary)',
                        cursor: 'pointer',
                      }}
                    >
                      {opt.label}
                    </button>
                  ))}
                </div>
              </div>
            </div>

            {/* 2. Date + Time Slots */}
            <div style={{
              display: 'grid',
              gridTemplateColumns: '1.1fr 1fr',
              gap: 'var(--space-3)',
              alignItems: 'start',
            }}>
              {/* Left: Quick Date Pills + Compact Calendar */}
              <div style={{
                background: 'var(--surface-primary)',
                border: '1px solid var(--border-primary)',
                borderRadius: 'var(--radius-lg, 12px)',
                padding: 'var(--space-3)',
                display: 'flex',
                flexDirection: 'column',
                gap: 8,
              }}>
                <div style={{ display: 'flex', gap: 6 }}>
                  <button
                    type="button"
                    onClick={() => handleQuickDate(todayDate)}
                    style={{
                      flex: 1,
                      padding: '5px 8px',
                      borderRadius: 6,
                      fontSize: 11,
                      fontWeight: 700,
                      border: date === todayKey ? '1.5px solid var(--accent)' : '1px solid var(--border-primary)',
                      background: date === todayKey ? 'var(--accent-subtle, rgba(234, 88, 12, 0.1))' : 'var(--surface-secondary)',
                      color: date === todayKey ? 'var(--accent)' : 'var(--text-primary)',
                      cursor: 'pointer',
                    }}
                  >
                    Today
                  </button>
                  <button
                    type="button"
                    onClick={() => handleQuickDate(tomorrowDate)}
                    style={{
                      flex: 1,
                      padding: '5px 8px',
                      borderRadius: 6,
                      fontSize: 11,
                      fontWeight: 700,
                      border: date === tomorrowKey ? '1.5px solid var(--accent)' : '1px solid var(--border-primary)',
                      background: date === tomorrowKey ? 'var(--accent-subtle, rgba(234, 88, 12, 0.1))' : 'var(--surface-secondary)',
                      color: date === tomorrowKey ? 'var(--accent)' : 'var(--text-primary)',
                      cursor: 'pointer',
                    }}
                  >
                    Tomorrow
                  </button>
                </div>

                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
                  <span style={{ fontSize: 12, fontWeight: 800, color: 'var(--text-primary)' }}>
                    {calendarDate.toLocaleDateString('en-US', { month: 'long', year: 'numeric' })}
                    {monthLoading ? ' …' : ''}
                  </span>
                  <div style={{ display: 'flex', gap: 4 }}>
                    <button type="button" onClick={() => handleMonthShift(-1)} aria-label="Previous Month" style={{ width: 26, height: 26, borderRadius: 6, border: '1px solid var(--border-primary)', background: 'var(--surface-secondary)', cursor: 'pointer', fontWeight: 700 }}>‹</button>
                    <button type="button" onClick={() => handleMonthShift(1)} aria-label="Next Month" style={{ width: 26, height: 26, borderRadius: 6, border: '1px solid var(--border-primary)', background: 'var(--surface-secondary)', cursor: 'pointer', fontWeight: 700 }}>›</button>
                  </div>
                </div>

                <div style={{ display: 'grid', gridTemplateColumns: 'repeat(7, 1fr)', textAlign: 'center', fontSize: 10, fontWeight: 700, color: 'var(--text-muted)' }}>
                  {['M', 'T', 'W', 'T', 'F', 'S', 'S'].map((d, i) => (
                    <span key={i}>{d}</span>
                  ))}
                </div>

                <div style={{ display: 'grid', gridTemplateColumns: 'repeat(7, 1fr)', gap: 3 }}>
                  {calendarDays.map((item, idx) => {
                    const key = localDateKey(item.date);
                    const isPast = key < todayKey;
                    const isSelected = key === date;
                    const dayAvail = monthOverviewMap[key];
                    const dayStatus = isPast ? 'unavailable' : (dayAvail?.status || 'available');
                    const isClosedOrUnavail = isPast || dayStatus === 'closed' || dayStatus === 'unavailable';
                    const dotColor = isClosedOrUnavail
                      ? '#cbd5e1'
                      : dayStatus === 'available'
                        ? '#10b981'
                        : dayStatus === 'limited'
                          ? '#f59e0b'
                          : '#ef4444';

                    return (
                      <button
                        key={idx}
                        type="button"
                        disabled={isClosedOrUnavail || item.isOutsideMonth}
                        onClick={() => handleSelectDate(key, isClosedOrUnavail)}
                        style={{
                          height: 32,
                          borderRadius: 6,
                          border: isSelected ? '2px solid var(--accent)' : '1px solid var(--border-secondary)',
                          background: isSelected ? 'var(--accent-subtle, rgba(234, 88, 12, 0.12))' : 'var(--surface-primary)',
                          color: isClosedOrUnavail || item.isOutsideMonth ? 'var(--text-muted)' : isSelected ? 'var(--accent)' : 'var(--text-primary)',
                          opacity: item.isOutsideMonth ? 0.35 : isClosedOrUnavail ? 0.5 : 1,
                          cursor: isClosedOrUnavail || item.isOutsideMonth ? 'not-allowed' : 'pointer',
                          display: 'flex',
                          flexDirection: 'column',
                          alignItems: 'center',
                          justifyContent: 'center',
                          gap: 1,
                          padding: 0,
                        }}
                      >
                        <span style={{ fontSize: 11, fontWeight: isSelected ? 800 : 600 }}>{item.date.getDate()}</span>
                        {!item.isOutsideMonth && !isPast && (
                          <span style={{ width: 4, height: 4, borderRadius: '50%', background: dotColor }} />
                        )}
                      </button>
                    );
                  })}
                </div>
              </div>

              {/* Right: Time Slots */}
              <div style={{
                background: 'var(--surface-primary)',
                border: '1px solid var(--border-primary)',
                borderRadius: 'var(--radius-lg, 12px)',
                padding: 'var(--space-3)',
                display: 'flex',
                flexDirection: 'column',
                gap: 8,
              }}>
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', borderBottom: '1px solid var(--border-secondary)', paddingBottom: 6 }}>
                  <div>
                    <span style={{ fontSize: 10, fontWeight: 700, textTransform: 'uppercase', color: 'var(--text-muted)' }}>
                      Arrival Time
                    </span>
                    <h4 style={{ margin: 0, fontSize: 12, fontWeight: 800, color: 'var(--text-primary)' }}>
                      {new Date(`${date}T00:00:00`).toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric' })}
                    </h4>
                  </div>
                  {allSlots.length > availableSlots.length && (
                    <button
                      type="button"
                      onClick={() => setShowAllSlots((p) => !p)}
                      style={{ background: 'none', border: 'none', color: 'var(--accent)', fontSize: 11, fontWeight: 700, cursor: 'pointer', padding: 0 }}
                    >
                      {showAllSlots ? 'Open only' : `Show all (${allSlots.length})`}
                    </button>
                  )}
                </div>

                <div style={{ display: 'flex', flexDirection: 'column', gap: 6, maxHeight: 235, overflowY: 'auto', paddingRight: 2 }}>
                  {dayLoading ? (
                    <div style={{ padding: 'var(--space-4)', textAlign: 'center', fontSize: 12, color: 'var(--text-muted)' }}>
                      Checking open tables…
                    </div>
                  ) : visibleSlots.length === 0 ? (
                    <div style={{ padding: 'var(--space-4)', textAlign: 'center', fontSize: 12, color: 'var(--text-muted)', background: 'var(--surface-secondary)', borderRadius: 8 }}>
                      {dayAvailability?.message || 'No open slots for this duration on this date.'}
                    </div>
                  ) : (
                    visibleSlots.map((slot) => {
                      const isSelected =
                        (selectedStartIso && slot.start === selectedStartIso) ||
                        (!selectedStartIso && time === slot.time);
                      const isAvailable = Boolean(slot.available);
                      const count = Number(slot.availableTableCount ?? 0);

                      return (
                        <button
                          key={slot.start || slot.time}
                          type="button"
                          disabled={!isAvailable}
                          onClick={() => handleSelectSlot(slot)}
                          style={{
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'space-between',
                            padding: '7px 10px',
                            borderRadius: 8,
                            border: isSelected ? '2px solid var(--accent)' : '1px solid var(--border-primary)',
                            background: isSelected
                              ? 'var(--accent-subtle, rgba(234, 88, 12, 0.1))'
                              : !isAvailable
                                ? 'var(--surface-secondary)'
                                : 'var(--surface-primary)',
                            cursor: !isAvailable ? 'not-allowed' : 'pointer',
                            opacity: !isAvailable ? 0.6 : 1,
                          }}
                        >
                          <span style={{ fontSize: 12, fontWeight: 700, color: isSelected ? 'var(--accent)' : 'var(--text-primary)' }}>
                            <UiIcon name="clock" size={13} /> {slot.timeLabel || slot.time}
                          </span>
                          <Badge variant={isAvailable ? (count <= 1 ? 'warning' : 'success') : 'error'} size="xs">
                            {isAvailable ? `${count} open` : (REASON_LABELS[slot.reasonCode] || 'Full')}
                          </Badge>
                        </button>
                      );
                    })
                  )}
                </div>
              </div>
            </div>

            {/* 3. Compact Contact Line + Optional Preferences Accordion */}
            <div style={{
              background: 'var(--surface-secondary)',
              borderRadius: 'var(--radius-md)',
              padding: '8px 12px',
              border: '1px solid var(--border-secondary)',
              display: 'flex',
              flexDirection: 'column',
              gap: 8,
            }}>
              <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8, flexWrap: 'wrap', fontSize: 12 }}>
                <span>
                  <strong style={{ color: 'var(--text-primary)' }}>Booking as:</strong>{' '}
                  <span style={{ color: 'var(--text-secondary)' }}>
                    {guestName || 'Guest'} · {guestPhone || 'Add phone'}
                  </span>
                </span>
                <div style={{ display: 'flex', gap: 12 }}>
                  <button
                    type="button"
                    onClick={() => setEditingContact((p) => !p)}
                    style={{ background: 'none', border: 'none', color: 'var(--accent)', fontSize: 11, fontWeight: 700, cursor: 'pointer', padding: 0 }}
                  >
                    {editingContact ? 'Done' : 'Edit Contact'}
                  </button>
                  <button
                    type="button"
                    onClick={() => setShowPreferences((p) => !p)}
                    style={{ background: 'none', border: 'none', color: 'var(--text-secondary)', fontSize: 11, fontWeight: 700, cursor: 'pointer', padding: 0 }}
                  >
                    {showPreferences ? 'Hide Preferences ▴' : 'Table & Notes ▾'}
                  </button>
                </div>
              </div>

              {editingContact && (
                <div className="grid-cols-2" style={{ gap: 'var(--space-2)' }}>
                  <input
                    type="text"
                    className="input"
                    maxLength={150}
                    placeholder="Full Name *"
                    value={guestName}
                    onChange={(e) => setGuestName(e.target.value)}
                    style={{ width: '100%', height: 34, fontSize: 12 }}
                  />
                  <input
                    type="tel"
                    className="input"
                    maxLength={30}
                    placeholder="Mobile Phone *"
                    value={guestPhone}
                    onChange={(e) => setGuestPhone(e.target.value)}
                    style={{ width: '100%', height: 34, fontSize: 12 }}
                  />
                </div>
              )}

              {showPreferences && (
                <div style={{ display: 'flex', flexDirection: 'column', gap: 8, paddingTop: 4, borderTop: '1px solid var(--border-secondary)' }}>
                  {seatingAreaOptions.length > 1 && (
                    <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
                      {seatingAreaOptions.map((area) => (
                        <button
                          key={area.id}
                          type="button"
                          onClick={() => setSeatingArea(area.id)}
                          style={{
                            padding: '4px 10px',
                            borderRadius: 6,
                            fontSize: 11,
                            fontWeight: 600,
                            border: seatingArea === area.id ? '1.5px solid var(--accent)' : '1px solid var(--border-primary)',
                            background: seatingArea === area.id ? 'var(--accent-subtle, rgba(234, 88, 12, 0.08))' : 'var(--surface-primary)',
                            color: 'var(--text-primary)',
                            cursor: 'pointer',
                          }}
                        >
                          {area.name}
                        </button>
                      ))}
                    </div>
                  )}

                  {selectedStartIso && (slotTables.length > 0 || tablesLoading) && (
                    <select
                      id="reservation-table-select"
                      className="input"
                      value={selectedTableId}
                      onChange={(e) => setSelectedTableId(e.target.value)}
                      disabled={tablesLoading}
                      style={{ width: '100%', height: 34, fontSize: 12 }}
                    >
                      <option value="">Best available table (Auto-assign)</option>
                      {slotTables.map((t) => (
                        <option key={t.tableId} value={String(t.tableId)}>
                          Table {t.tableName} ({t.capacity} seats{t.diningArea ? ` · ${t.diningArea}` : ''})
                        </option>
                      ))}
                    </select>
                  )}

                  <textarea
                    placeholder="Special requests / dietary notes (optional)..."
                    maxLength={500}
                    value={specialRequests}
                    onChange={(e) => setSpecialRequests(e.target.value)}
                    rows={2}
                    className="textarea"
                    style={{ width: '100%', fontSize: 12 }}
                  />
                </div>
              )}
            </div>

            {/* 4. Optional Pay-at-Restaurant Pre-Order */}
            <div style={{
              border: '1px solid var(--border-primary)',
              borderRadius: 'var(--radius-md)',
              padding: '10px 12px',
              background: 'var(--surface-primary)',
            }}>
              <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8 }}>
                <div>
                  <strong style={{ fontSize: 12, color: 'var(--text-primary)' }}>
                    <UiIcon name="utensils" size={14} /> Pre-Order Food (Optional · Pay at Restaurant)
                  </strong>
                  <p style={{ margin: '1px 0 0', fontSize: 11, color: 'var(--text-muted)' }}>
                    {preOrderItemCount > 0
                      ? `${preOrderItemCount} item(s) selected · ₱${preOrderSubtotal.toLocaleString('en-PH', { minimumFractionDigits: 2 })} to be paid at the restaurant`
                      : 'Order dishes ahead so they are ready when you arrive. Paid at the restaurant.'}
                  </p>
                </div>
                <Button
                  type="button"
                  size="sm"
                  variant={preOrderOpen ? 'outline' : 'secondary'}
                  onClick={() => setPreOrderOpen((p) => !p)}
                >
                  {preOrderOpen ? 'Hide Menu' : preOrderItemCount > 0 ? 'Edit Items' : '+ Add Food'}
                </Button>
              </div>

              {preOrderOpen && (
                <div style={{ marginTop: 10, paddingTop: 10, borderTop: '1px dashed var(--border-primary)' }}>
                  <ReservationPreOrderSection
                    restaurant={activeMenuRestaurant}
                    menuLoading={menuLoading}
                    preOrderItems={preOrderItems}
                    onChangeItems={setPreOrderItems}
                    preOrderNotes={preOrderNotes}
                    onChangeNotes={setPreOrderNotes}
                  />
                </div>
              )}
            </div>

            {/* 5. Transparent Policy Summary */}
            <div style={{
              background: 'var(--surface-secondary)',
              borderRadius: 'var(--radius-md)',
              padding: '10px 12px',
              border: '1px solid var(--border-secondary)',
              fontSize: 11,
              color: 'var(--text-secondary)',
              lineHeight: 1.45,
            }}>
              <strong style={{ color: 'var(--text-primary)', display: 'block', marginBottom: 3 }}>
                Reservation Policy
              </strong>
              • <strong>Instant Confirmation:</strong> Paying the non-refundable reservation fee confirms your table immediately.<br />
              • <strong>1–3 Hour Stay Limit:</strong> Staying past your reserved time incurs an overtime charge of <strong>₱{overtimeRatePerHour.toFixed(2)}/hr</strong>.<br />
              • <strong>2-Hour Confirmation &amp; 1-Hour Cutoff:</strong> We’ll prompt you 2 hrs before arrival. Cancel up to 1 hr before to free the table; otherwise your attendance is auto-confirmed with a 15-min early arrival notice.<br />
              • <strong>No-Show Policy:</strong> Failing to arrive within 1 hr of booking time flags your account (and unpaid pre-orders may incur legal/recovery measures).
            </div>
          </div>
        )}
      </Modal>

      <DemoPaymentModal
        open={demoPaymentOpen}
        onClose={() => !isSubmitting && setDemoPaymentOpen(false)}
        channel={demoChannel}
        onChannelChange={setDemoChannel}
        amount={totalUpfrontFee}
        defaultAccount={guestPhone}
        title="Non-Refundable Reservation Fee"
        subtitle="Pay the non-refundable reservation fee to confirm your table immediately. Any pre-ordered food is paid at the restaurant."
        loading={isSubmitting}
        error={demoError}
        onConfirm={submitReservationRequest}
      />
    </>
  );
}
