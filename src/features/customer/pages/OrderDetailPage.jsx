import UiIcon from '../../../components/common/AppIcons';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useParams, Link, useNavigate, useSearchParams } from 'react-router-dom';
import CustomerLayout from '../../../layouts/CustomerLayout';
import { useCart } from '../../../hooks/useCart';
import customerService from '../../../services/customerService';
import { getEcho, subscribeEchoConnectionStatus } from '../../../services/echoService';
import Button from '../../../components/common/Button';
import Badge from '../../../components/common/Badge';
import Modal from '../../../components/common/Modal';
import ReverbStatusBadge from '../../../components/common/ReverbStatusBadge';
import OrderChatPanel from '../../../components/connect/OrderChatPanel';
import { SharedMap } from '../../../components/location';
import { useDeliverySimulation } from '../../../hooks/useDeliverySimulation';
import { formatMinutesSeconds, useServerCountdown } from '../../../hooks/useServerCountdown';
import connectService from '../../../services/connectService';
import { buildRiderMapState } from '../../rider/utils/riderMapData';
import { getRiderDeliveryStatus } from '../../rider/utils/riderDeliveryStatus.js';
import OrderReviewSection from '../components/OrderReviewSection';
import { formatDateTimeManila, formatShortOrderId, formatPeso } from '../../../utils/format';
import {
  createOrderDetailRefreshGuard,
  isTerminalOrReachedOrderStatus,
} from '../../../utils/handoffCodeVisibility';
import {
  playRingToneBurst,
  showIncomingCallBrowserNotification,
} from '../../../utils/ringtone';
import {
  buildOrderTimelineSteps,
  canCustomerCancelOrder,
  formatOrderStatusText,
  formatPaymentStatusLabel,
  formatRefundStatusLabel,
  normalizeOrderStatusKey,
} from '../utils/orderTimeline';
import {
  buildCustomerSafeMapInput,
  buildCustomerTrackingSummary,
} from '../utils/trackingDisplay';
import './CustomerRecords.css';

function isUpcomingOrder(order) {
  const norm = String(order?.overallStatus || '').trim().toLowerCase();
  return !['delivered', 'completed', 'picked up', 'cancelled', 'rejected', 'failed'].includes(norm);
}

export default function OrderDetailPage() {
  const { id } = useParams();
  const navigate = useNavigate();
  const [searchParams] = useSearchParams();
  const rateRequested = searchParams.get('rate') === '1';
  const { addItem, setRestaurantFulfillment, setRestaurantAddress } = useCart();

  const [allOrders, setAllOrders] = useState([]);
  const [selectedSubIdx, setSelectedSubIdx] = useState(0);
  const [cancelModalOpen, setCancelModalOpen] = useState(false);
  const [cancelReason, setCancelReason] = useState('');
  const [isCancelling, setIsCancelling] = useState(false);
  const [cancelError, setCancelError] = useState('');
  const [shareCopied, setShareCopied] = useState(false);
  const [lookupQuery, setLookupQuery] = useState('');

  const [order, setOrder] = useState(null);
  const [orderLoading, setOrderLoading] = useState(true);
  const [orderError, setOrderError] = useState('');
  const [tracking, setTracking] = useState(null);
  const [trackingLoading, setTrackingLoading] = useState(false);
  const [trackingError, setTrackingError] = useState('');
  const [routeSummary, setRouteSummary] = useState(null);
  const simulation = useDeliverySimulation({
    path: routeSummary?.path,
    distanceMeters: routeSummary?.distanceMeters,
  });

  const trackingSummary = useMemo(
    () => buildCustomerTrackingSummary(tracking),
    [tracking],
  );

  const customerMapState = useMemo(() => {
    if (!tracking) return null;
    const simulatedPos =
      simulation.isSimulating || simulation.hasCompletedSimulation
        ? simulation.simulatedPosition
        : null;
    const safeInput = buildCustomerSafeMapInput(tracking, simulatedPos);
    if (!safeInput) return null;
    return buildRiderMapState({
      delivery: safeInput.delivery,
      riderLocation: safeInput.riderLocation,
      simulatedPosition: safeInput.simulatedPosition,
    });
  }, [
    tracking,
    simulation.isSimulating,
    simulation.hasCompletedSimulation,
    simulation.simulatedPosition,
  ]);
  const [paymentBusy, setPaymentBusy] = useState(false);
  const [paymentError, setPaymentError] = useState('');
  const [callNotice, setCallNotice] = useState('');
  const [waitBusy, setWaitBusy] = useState(false);
  const [waitError, setWaitError] = useState('');
  const [reviewModalOpen, setReviewModalOpen] = useState(false);
  const [reviewStatus, setReviewStatus] = useState({ allSubmitted: false, hasAnySubmitted: false });
  const prevConnRef = useRef('disconnected');
  const lastNotifiedCallIdRef = useRef(null);
  const refreshGuardRef = useRef(null);
  if (refreshGuardRef.current == null) {
    refreshGuardRef.current = createOrderDetailRefreshGuard();
  }

  useEffect(() => {
    const guard = refreshGuardRef.current;
    guard.mount();
    return () => {
      guard.unmount();
    };
  }, []);

  const mapBackendOrder = (raw) => ({
    id: String(raw.order_id),
    orderReference: raw.order_reference,
    overallStatus: raw.order_status || 'pending',
    fulfillment: raw.fulfillment || 'delivery',
    rejectionReason: raw.rejection_reason ?? null,
    cancellationReason: raw.cancellation_reason ?? null,
    cancelledBy: raw.cancelled_by ?? null,
    createdAt: raw.placed_at ?? null,
    acceptedAt: raw.accepted_at ?? null,
    readyAt: raw.ready_at ?? null,
    arrivedAt: raw.arrived_at ?? null,
    deliveredAt: raw.delivered_at ?? null,
    completedAt: raw.completed_at ?? null,
    cancelledAt: raw.cancelled_at ?? null,
    rejectedAt: raw.rejected_at ?? null,
    riderFirstName: raw.rider?.first_name ?? null,
    callAttempts: Number(raw.call_attempts ?? 0),
    maxStrikes: Number(raw.max_strikes ?? 3),
    pendingCall: raw.pending_call ?? null,
    activeWaitingRequest: raw.active_waiting_request ?? null,
    waitingRequestsCount: Number(raw.waiting_requests_count ?? 0),
    maxWaitRequests: Number(raw.max_wait_requests ?? 2),
    unreadMessagesCount: Number(raw.unread_messages_count ?? 0),
    cooldownEndsAt: raw.cooldown_ends_at ?? null,
    cancelAvailableAt: raw.cancel_available_at ?? null,
    customerOrderingSuspended: Boolean(raw.customer_ordering_suspended),
    orderingSuspendedUntil: raw.ordering_suspended_until ?? null,
    suspensionReason: raw.suspension_reason ?? null,
    serverNow: raw.server_now ?? null,
    grandTotal: Number(raw.total_amount ?? 0),
    totalAmount: Number(raw.total_amount ?? 0),
    paymentId: raw.payment?.payment_id ?? null,
    paymentMethod: raw.payment?.method || 'cod',
    providerName: raw.payment?.provider_name ?? null,
    paymentChannel: raw.payment?.payment_channel ?? null,
    paymentStatus: raw.payment?.status || 'pending',
    checkoutUrl: raw.payment?.checkout_url ?? null,
    paymentExpiresAt: raw.payment?.expires_at ?? null,
    paidAt: raw.payment?.paid_at ?? null,
    refund: raw.payment?.refund ?? null,
    subOrders: [
      {
        restaurantId: String(raw.restaurant_id),
        restaurantName: raw.restaurant_name,
        restaurantLogoUrl: raw.restaurant_logo_url,
        fulfillment: raw.fulfillment,
        status: raw.order_status || 'pending',
        rejectionReason: raw.rejection_reason ?? null,
        cancellationReason: raw.cancellation_reason ?? null,
        subtotal: Number(raw.subtotal_amount ?? 0),
        deliveryFee: Number(raw.delivery_fee ?? 0),
        total: Number(raw.total_amount ?? 0),
        deliveryAddress: raw.delivery_address
          ? {
              recipientName: raw.delivery_address.recipient_name,
              phone: raw.delivery_address.phone,
              addressText: raw.delivery_address.address_text,
              notes: raw.delivery_address.notes,
            }
          : null,
        items: (raw.items || []).map((it) => ({
          id: String(it.menu_item_id || it.order_item_id),
          menuItemId: it.menu_item_id != null ? String(it.menu_item_id) : null,
          name: it.item_name,
          qty: Number(it.quantity),
          price: Number(it.unit_price),
          lineTotal: Number(it.line_total),
          addOns: Array.isArray(it.add_ons)
            ? it.add_ons.map((ao) => ({
                id: ao.id ?? ao.add_on_option_id ?? null,
                name: ao.name ?? ao.option_name ?? '',
                price: Number(ao.price ?? ao.additional_price ?? 0),
                groupName: ao.group_name ?? null,
              }))
            : [],
        })),
      },
    ],
  });

  useEffect(() => {
    let active = true;
    const guard = refreshGuardRef.current;
    const reqSeq = guard.beginOrderContext(id);
    setOrder(null);
    setOrderLoading(true);
    setOrderError('');
    setTracking(null);
    setTrackingError('');
    setTrackingLoading(false);

    (async () => {
      try {
        let targetId = id;
        if (id === 'track') {
          const listRes = await customerService.fetchOrders({ per_page: 10 });
          if (!active || !guard.isCurrent(reqSeq, id)) return;
          const fetchedOrders = listRes?.orders || [];
          setAllOrders(fetchedOrders.map((o) => ({
            id: String(o.order_id),
            overallStatus: o.order_status,
            subOrders: [{ restaurantName: o.restaurant_name }],
          })));
          const upcoming = fetchedOrders.find((o) =>
            !['delivered', 'completed', 'picked up', 'cancelled', 'rejected', 'failed'].includes(String(o.order_status || '').toLowerCase())
          );
          targetId = upcoming ? String(upcoming.order_id) : null;
          if (!targetId) {
            setOrder(null);
            return;
          }
        }

        const rawOrder = await customerService.fetchOrderDetail(targetId);
        if (!active || !guard.isCurrent(reqSeq, id)) return;

        const mappedOrder = rawOrder ? mapBackendOrder(rawOrder) : null;
        guard.setActiveOrderId(mappedOrder?.id ?? null);
        setOrder(mappedOrder);

        const orderFulfillment = String(mappedOrder?.fulfillment || 'delivery').toLowerCase();
        const orderStatusKey = normalizeOrderStatusKey(mappedOrder?.overallStatus);
        const orderPaymentStatus = String(mappedOrder?.paymentStatus || '').toLowerCase();
        const orderOnlineUnpaid = mappedOrder?.paymentMethod !== 'cod'
          && !['paid', 'refunded', 'partially_refunded'].includes(orderPaymentStatus);
        const isTrackableDelivery =
          Boolean(mappedOrder) &&
          orderFulfillment === 'delivery' &&
          !orderOnlineUnpaid &&
          !['completed', 'delivered', 'cancelled', 'rejected', 'failed'].includes(orderStatusKey);

        if (isTrackableDelivery) {
          setTrackingLoading(true);
          try {
            const trackingData = await customerService.getCustomerOrderTracking(targetId);
            if (active && guard.isCurrent(reqSeq, id)) {
              setTracking(trackingData ?? null);
            }
          } catch (trackErr) {
            if (active && guard.isCurrent(reqSeq, id)) {
              setTracking(null);
              setTrackingError(trackErr?.message || 'Unable to load live tracking details.');
            }
          } finally {
            if (active && guard.isCurrent(reqSeq, id)) {
              setTrackingLoading(false);
            }
          }
        }
      } catch (err) {
        if (active && guard.isCurrent(reqSeq, id)) {
          setOrder(null);
          setOrderError(err?.status === 404 ? 'Order not found.' : (err?.message || 'Unable to load order details.'));
        }
      } finally {
        if (active && guard.isCurrent(reqSeq, id)) {
          setOrderLoading(false);
          setTrackingLoading(false);
        }
      }
    })();

    return () => {
      active = false;
    };
  }, [id]);

  const upcomingOrders = useMemo(
    () => (order && isUpcomingOrder(order) ? [order] : []),
    [order],
  );

  const defaultAddress = useMemo(() => customerService.getDefaultAddress(), []);

  const refreshOrderDetail = useCallback(async (orderId) => {
    if (!orderId) return;
    const guard = refreshGuardRef.current;
    const reqSeq = guard.beginFetch();
    try {
      const fresh = await customerService.fetchOrderDetail(orderId);
      if (!fresh || !guard.shouldApply(reqSeq, orderId)) return;
      const mapped = mapBackendOrder(fresh);
      setOrder((prev) => guard.resolveOrderUpdate(prev, mapped));

      const firstSub = mapped.subOrders?.[0];
      const fulfillmentKey = String(firstSub?.fulfillment || mapped.fulfillment || '').toLowerCase();
      const statusKey = normalizeOrderStatusKey(firstSub?.status || mapped.overallStatus);
      const paymentStatus = String(mapped.paymentStatus || '').toLowerCase();
      const onlineUnpaid = mapped.paymentMethod !== 'cod'
        && !['paid', 'refunded', 'partially_refunded'].includes(paymentStatus);
      const isTrackable =
        fulfillmentKey === 'delivery' &&
        !onlineUnpaid &&
        !['completed', 'delivered', 'cancelled', 'rejected', 'failed'].includes(statusKey);

      if (isTrackable) {
        try {
          const freshTracking = await customerService.getCustomerOrderTracking(orderId);
          if (guard.shouldApply(reqSeq, orderId)) {
            setTracking(freshTracking ?? null);
            setTrackingError('');
          }
        } catch {
          // ignore transient tracking refresh failures
        }
      }
    } catch {
      // ignore transient refresh failures
    }
  }, []);

  const activeOrderId = order?.id ?? null;
  const orderOverallStatusKey = normalizeOrderStatusKey(order?.overallStatus);

  // Auto-open review modal once when order is delivered/completed unless skipped or already fully rated
  useEffect(() => {
    if (!activeOrderId) return;
    if (!['completed', 'delivered'].includes(orderOverallStatusKey)) return;
    let cancelled = false;
    (async () => {
      try {
        if (rateRequested) {
          try {
            localStorage.removeItem(`salo-review-skipped-${activeOrderId}`);
          } catch {
            // ignore storage errors
          }
        }
        const skipped = !rateRequested && localStorage.getItem(`salo-review-skipped-${activeOrderId}`) === 'true';
        const rev = await import('../../../services/reviewService').then((m) => m.default.getOrderReviewStatus(activeOrderId)).catch(() => null);
        if (cancelled) return;
        const hasRest = Boolean(rev?.restaurant_review);
        const hasRider = Boolean(rev?.rider_review);
        const needsRider = Boolean(rev?.order_type === 'delivery' && (rev?.can_review_rider || hasRider));
        const allDone = hasRest && (!needsRider || hasRider);
        setReviewStatus({ allSubmitted: allDone, hasAnySubmitted: hasRest || hasRider });
        if (rateRequested || (!skipped && !allDone)) {
          setReviewModalOpen(true);
        }
      } catch {
        if (!cancelled) setReviewModalOpen(true);
      }
    })();
    return () => {
      cancelled = true;
    };
  }, [activeOrderId, orderOverallStatusKey, rateRequested]);

  const handleOpenReviewModal = () => {
    if (activeOrderId) {
      try {
        localStorage.removeItem(`salo-review-skipped-${activeOrderId}`);
      } catch {
        // ignore storage errors
      }
    }
    setReviewModalOpen(true);
  };

  const handleSkipReviewModal = () => {
    if (activeOrderId) {
      try {
        localStorage.setItem(`salo-review-skipped-${activeOrderId}`, 'true');
      } catch {
        // ignore storage errors
      }
    }
    setReviewModalOpen(false);
  };

  // Subscribe to Reverb order channel (private events + presence for online check)
  useEffect(() => {
    if (!activeOrderId) return undefined;
    const echo = getEcho();
    if (!echo) return undefined;

    const channel = echo.join(`order.${activeOrderId}`);

    channel.listen('.IncomingCallRequested', (payload) => {
      setOrder((prev) => {
        if (!prev || String(prev.id) !== String(activeOrderId)) return prev;
        return {
          ...prev,
          pendingCall: payload?.call ?? prev.pendingCall,
          serverNow: payload?.server_now ?? prev.serverNow,
        };
      });
    });

    channel.listen('.CallAccepted', (payload) => {
      refreshGuardRef.current.invalidatePending();
      setOrder((prev) => {
        if (!prev || String(prev.id) !== String(activeOrderId)) return prev;
        return {
          ...prev,
          overallStatus: payload?.order_status || 'customer_reached',
          pendingCall: null,
          serverNow: payload?.server_now ?? prev.serverNow,
          subOrders: (prev.subOrders || []).map((s) => ({
            ...s,
            status: payload?.order_status || 'customer_reached',
          })),
        };
      });
      setCallNotice('Call accepted. Your rider is on the way to hand off your order.');
    });

    channel.listen('.CallDeclined', (payload) => {
      const attempts = Number(payload?.call_attempts ?? 0);
      const maxStrikes = Number(payload?.max_strikes ?? 3);
      setOrder((prev) => {
        if (!prev || String(prev.id) !== String(activeOrderId)) return prev;
        return {
          ...prev,
          callAttempts: attempts,
          maxStrikes,
          pendingCall: null,
          serverNow: payload?.server_now ?? prev.serverNow,
        };
      });
      setCallNotice(`Call declined. Strike ${attempts} of ${maxStrikes} recorded.`);
    });

    channel.listen('.CallTimedOut', (payload) => {
      const attempts = Number(payload?.call_attempts ?? 0);
      const maxStrikes = Number(payload?.max_strikes ?? 3);
      setOrder((prev) => {
        if (!prev || String(prev.id) !== String(activeOrderId)) return prev;
        return {
          ...prev,
          callAttempts: attempts,
          maxStrikes,
          pendingCall: null,
          serverNow: payload?.server_now ?? prev.serverNow,
        };
      });
      if (payload?.call?.counted_as_strike) {
        setCallNotice(`Missed call from your rider. Strike ${attempts} of ${maxStrikes} recorded.`);
      }
    });

    channel.listen('.OrderStatusUpdated', (payload) => {
      const nextStatus = payload?.order_status ?? null;
      const terminalOrReached = isTerminalOrReachedOrderStatus(nextStatus);
      if (terminalOrReached) {
        refreshGuardRef.current.invalidatePending();
      }
      setOrder((prev) => {
        if (!prev || String(prev.id) !== String(activeOrderId)) return prev;
        const resolvedStatus = nextStatus ?? prev.overallStatus;
        return {
          ...prev,
          overallStatus: resolvedStatus,
          arrivedAt: payload?.arrived_at ?? prev.arrivedAt,
          serverNow: payload?.server_now ?? prev.serverNow,
          subOrders: (prev.subOrders || []).map((s) => ({
            ...s,
            status: resolvedStatus,
          })),
        };
      });
      if (activeOrderId && ['out_for_delivery', 'arrived', 'delivered', 'completed'].includes(String(nextStatus || '').toLowerCase())) {
        refreshOrderDetail(activeOrderId);
      }
    });

    channel.listen('.OrderCancelled', (payload) => {
      refreshGuardRef.current.invalidatePending();
      setOrder((prev) => {
        if (!prev || String(prev.id) !== String(activeOrderId)) return prev;
        return {
          ...prev,
          overallStatus: 'cancelled',
          cancellationReason: payload?.cancel_reason ?? 'customer_unreachable',
          cancelledAt: payload?.cancelled_at ?? prev.cancelledAt,
          pendingCall: null,
          customerOrderingSuspended: Boolean(payload?.ordering_suspended_until),
          orderingSuspendedUntil: payload?.ordering_suspended_until ?? prev.orderingSuspendedUntil,
          serverNow: payload?.server_now ?? prev.serverNow,
          subOrders: (prev.subOrders || []).map((s) => ({
            ...s,
            status: 'cancelled',
            cancellationReason: payload?.cancel_reason ?? 'customer_unreachable',
          })),
        };
      });
      setCallNotice('Order cancelled because you could not be reached.');
    });

    channel.listen('.WaitingRequestReceived', (payload) => {
      setOrder((prev) => {
        if (!prev || String(prev.id) !== String(activeOrderId)) return prev;
        return {
          ...prev,
          activeWaitingRequest: payload?.waiting_request ?? prev.activeWaitingRequest,
          serverNow: payload?.server_now ?? prev.serverNow,
        };
      });
    });

    channel.listen('.WaitingRequestUpdated', (payload) => {
      const wr = payload?.waiting_request;
      setOrder((prev) => {
        if (!prev || String(prev.id) !== String(activeOrderId)) return prev;
        const isEnded = Boolean(payload?.wait_ended) || (wr && ['declined', 'expired'].includes(wr.status));
        return {
          ...prev,
          activeWaitingRequest: isEnded ? null : wr ?? prev.activeWaitingRequest,
          serverNow: payload?.server_now ?? prev.serverNow,
        };
      });
      if (wr?.status === 'accepted' && !payload?.wait_ended) {
        setCallNotice('Your rider agreed to wait 5 minutes.');
      } else if (wr?.status === 'declined') {
        setCallNotice('Your rider declined the waiting request.');
      } else if (wr?.status === 'expired') {
        setCallNotice('Waiting request expired without rider response.');
      } else if (payload?.wait_ended) {
        setCallNotice('Waiting period ended. Normal rules resumed.');
      }
    });

    return () => {
      echo.leave(`order.${activeOrderId}`);
    };
  }, [activeOrderId, refreshOrderDetail]);

  // Sync if global call listener answered/declined the call
  useEffect(() => {
    const onCallUpdated = (e) => {
      const detail = e?.detail;
      if (!detail || String(detail.orderId) !== String(activeOrderId)) return;
      if (detail.state) {
        setOrder((prev) => (prev ? {
          ...prev,
          overallStatus: detail.state.order_status ?? prev.overallStatus,
          callAttempts: detail.state.call_attempts ?? prev.callAttempts,
          maxStrikes: detail.state.max_strikes ?? prev.maxStrikes,
          pendingCall: detail.state.pending_call ?? null,
          serverNow: detail.state.server_now ?? prev.serverNow,
          subOrders: (prev.subOrders || []).map((s) => ({
            ...s,
            status: detail.state.order_status ?? s.status,
          })),
        } : prev));
      } else if (activeOrderId) {
        refreshOrderDetail(activeOrderId);
      }
    };
    window.addEventListener('salo:customerCallUpdated', onCallUpdated);
    return () => window.removeEventListener('salo:customerCallUpdated', onCallUpdated);
  }, [activeOrderId, refreshOrderDetail]);

  // Refetch on WebSocket reconnect
  useEffect(() => {
    return subscribeEchoConnectionStatus((status) => {
      const prev = prevConnRef.current;
      prevConnRef.current = status;
      if (status === 'connected' && prev !== 'connected' && activeOrderId) {
        refreshOrderDetail(activeOrderId);
      }
    });
  }, [activeOrderId, refreshOrderDetail]);

  // Ringing sound, flashing title, and browser notification when a call is pending
  useEffect(() => {
    const pendingCall = order?.pendingCall;
    if (!pendingCall) return undefined;

    if (lastNotifiedCallIdRef.current !== pendingCall.id) {
      lastNotifiedCallIdRef.current = pendingCall.id;
      showIncomingCallBrowserNotification(order?.orderReference);
    }

    const originalTitle = document.title;
    let flash = false;
    playRingToneBurst();
    const interval = setInterval(() => {
      flash = !flash;
      document.title = flash ? '(1) Incoming call' : originalTitle;
      playRingToneBurst();
    }, 1400);

    return () => {
      clearInterval(interval);
      document.title = originalTitle;
    };
  }, [order?.pendingCall, order?.orderReference]);

  const handleRequestWaitingTime = async () => {
    if (!order || waitBusy) return;
    setWaitBusy(true);
    setWaitError('');
    try {
      const res = await connectService.requestWaitingTime(order.id);
      if (res?.waiting_request) {
        setOrder((prev) => (prev ? {
          ...prev,
          activeWaitingRequest: res.waiting_request,
          waitingRequestsCount: (prev.waitingRequestsCount ?? 0) + 1,
          serverNow: res.server_now ?? prev.serverNow,
        } : prev));
      }
    } catch (err) {
      setWaitError(err?.message || 'Unable to send waiting request.');
    } finally {
      setWaitBusy(false);
    }
  };

  const activeWaitRequest = order?.activeWaitingRequest ?? null;
  const waitCountdownSeconds = useServerCountdown(
    activeWaitRequest?.status === 'pending'
      ? activeWaitRequest.expires_at
      : activeWaitRequest?.status === 'accepted'
        ? activeWaitRequest.wait_ends_at
        : null,
    order?.serverNow,
    () => activeOrderId && refreshOrderDetail(activeOrderId),
  );

  // Ensure selectedSubIdx stays in bounds when switching orders
  const subOrders = order?.subOrders || [];
  const safeSubIdx = subOrders[selectedSubIdx] ? selectedSubIdx : 0;
  const activeSub = subOrders[safeSubIdx] || subOrders[0] || null;
  const subStatus = activeSub?.status || order?.overallStatus;
  const statusKey = normalizeOrderStatusKey(subStatus);
  const isOrderFinalized = ['completed', 'delivered', 'cancelled', 'rejected'].includes(statusKey);
  const paymentStatusKey = String(order?.paymentStatus || '').toLowerCase();
  const isOnlinePaymentUnpaid = Boolean(order)
    && order.paymentMethod !== 'cod'
    && !['paid', 'refunded', 'partially_refunded'].includes(paymentStatusKey);
  const isOnlinePaymentFailed = isOnlinePaymentUnpaid
    && ['failed', 'expired', 'declined', 'cancelled', 'voided'].includes(paymentStatusKey);
  const fulfillment = String(activeSub?.fulfillment || order?.fulfillment || 'delivery').toLowerCase();
  const showLiveDeliveryMap = Boolean(order)
    && fulfillment === 'delivery'
    && !isOrderFinalized
    && !isOnlinePaymentUnpaid;
  const riderTrackingStatus = tracking?.delivery
    ? getRiderDeliveryStatus(subStatus, tracking.delivery.status)
    : null;

  useEffect(() => {
    if (!activeOrderId || !showLiveDeliveryMap || trackingLoading) return undefined;

    let active = true;
    let requestInFlight = false;
    const refreshTracking = async () => {
      if (requestInFlight || document.visibilityState === 'hidden') return;
      requestInFlight = true;
      try {
        const latestTracking = await customerService.getCustomerOrderTracking(activeOrderId);
        if (active) {
          setTracking(latestTracking ?? null);
          setTrackingError('');
          const trackedStatusKey = normalizeOrderStatusKey(latestTracking?.order_status);
          if (trackedStatusKey && trackedStatusKey !== statusKey) {
            refreshOrderDetail(activeOrderId);
          }
        }
      } catch (err) {
        if (active) {
          setTrackingError(err?.message || 'Unable to refresh live tracking details.');
        }
      } finally {
        requestInFlight = false;
      }
    };

    const intervalId = window.setInterval(refreshTracking, 8000);
    const handleVisible = () => {
      if (document.visibilityState === 'visible') refreshTracking();
    };
    window.addEventListener('focus', handleVisible);
    document.addEventListener('visibilitychange', handleVisible);

    return () => {
      active = false;
      window.clearInterval(intervalId);
      window.removeEventListener('focus', handleVisible);
      document.removeEventListener('visibilitychange', handleVisible);
    };
  }, [activeOrderId, showLiveDeliveryMap, trackingLoading, statusKey, refreshOrderDetail]);

  // Standby / Direct Track View when no upcoming orders exist
  if (!order && id === 'track') {
    const filteredLookupOrders = lookupQuery.trim()
      ? allOrders.filter(
          (o) =>
            String(o.id || '').toLowerCase().includes(lookupQuery.trim().toLowerCase()) ||
            (o.subOrders || []).some((s) =>
              String(s.restaurantName || '').toLowerCase().includes(lookupQuery.trim().toLowerCase()),
            ),
        )
      : allOrders.slice(0, 3);

    return (
      <CustomerLayout>
        <div className="customer-track-panel" style={{ maxWidth: 680, margin: '24px auto' }}>
          <div className="customer-track-header">
            <div className="customer-track-header__left">
              <Link to="/customer" className="customer-track-back-btn" aria-label="Back to home" title="Back to home">
                ←
              </Link>
              <div>
                <span className="customer-track-eyebrow">Customer Order Tracking</span>
                <h1 className="customer-track-title">Track My Order</h1>
              </div>
            </div>
            <Badge variant="default" size="sm" dot>
              Standby
            </Badge>
          </div>

          <div className="customer-track-status-banner is-standby">
            <strong>No active orders right now</strong>
            <span>Place an order or look up a previous order below.</span>
          </div>

          <div className="customer-track-section">
            <span className="customer-track-section__label">Look Up an Order</span>
            <input
              type="search"
              className="customer-track-lookup-input"
              placeholder="Enter Order ID or restaurant..."
              value={lookupQuery}
              onChange={(e) => setLookupQuery(e.target.value)}
            />
            {filteredLookupOrders.length > 0 ? (
              <div className="customer-track-lookup-list">
                {filteredLookupOrders.map((pastOrder) => (
                  <button
                    key={pastOrder.id}
                    type="button"
                    className="customer-track-lookup-item"
                    onClick={() => navigate(`/customer/orders/${pastOrder.id}`)}
                  >
                    <div>
                      <strong>{formatShortOrderId(pastOrder.id)}</strong>
                      <span>{(pastOrder.subOrders || []).map((s) => s.restaurantName).join(', ')}</span>
                    </div>
                    <Badge variant="default" size="sm">
                      {pastOrder.overallStatus}
                    </Badge>
                  </button>
                ))}
              </div>
            ) : (
              <p className="customer-track-empty-note">
                No previous orders found. Start an order from any partner kitchen!
              </p>
            )}
          </div>

          <div className="customer-track-actions">
            <Button variant="primary" fullWidth onClick={() => navigate('/customer')}>
              Explore Kitchens & Order Now
            </Button>
            <Button variant="secondary" fullWidth onClick={() => navigate('/customer/orders')}>
              View Full Order History
            </Button>
          </div>
        </div>
      </CustomerLayout>
    );
  }

  if (orderLoading) {
    return (
      <CustomerLayout>
        <div style={{ textAlign: 'center', padding: 'var(--space-16) 0', color: 'var(--text-secondary)' }}>
          Loading order details...
        </div>
      </CustomerLayout>
    );
  }

  if (!order) {
    return (
      <CustomerLayout>
        <div style={{ textAlign: 'center', padding: 'var(--space-16) 0' }}>
          {orderError && <p role="alert" style={{ color: 'var(--salo-error)', marginBottom: 12 }}>{orderError}</p>}
          <p style={{ color: 'var(--text-muted)' }}>Order not found.</p>
          <Link to="/customer/orders" style={{ textDecoration: 'none', marginTop: 12, display: 'inline-block' }}>
            <Button variant="primary">Return to Order History</Button>
          </Link>
        </div>
      </CustomerLayout>
    );
  }

  const handleConfirmCancel = async () => {
    if (isCancelling || !order) return;
    setIsCancelling(true);
    setCancelError('');
    try {
      const updated = await customerService.cancelOrder(order.id, cancelReason);
      if (updated) {
        setOrder(mapBackendOrder(updated));
      }
      setCancelModalOpen(false);
      setCancelReason('');
    } catch (err) {
      setCancelError(err?.message || 'Unable to cancel this order.');
    } finally {
      setIsCancelling(false);
    }
  };

  const handleRefreshPayment = async () => {
    if (paymentBusy || !order) return;
    setPaymentBusy(true);
    setPaymentError('');
    try {
      const fresh = await customerService.getOrder(order.id);
      if (fresh) {
        setOrder(mapBackendOrder(fresh));
      }
    } catch (err) {
      setPaymentError(err?.message || 'Unable to refresh payment status.');
    } finally {
      setPaymentBusy(false);
    }
  };

  const handleRetryPayment = async () => {
    if (paymentBusy || !order?.paymentId) return;
    setPaymentBusy(true);
    setPaymentError('');
    try {
      const payment = await customerService.initiatePayment(order.paymentId);
      const nextUrl = payment?.checkout_url;
      if (nextUrl) {
        window.open(nextUrl, '_blank', 'noopener,noreferrer');
      }
      const fresh = await customerService.getOrder(order.id);
      if (fresh) {
        setOrder(mapBackendOrder(fresh));
      }
    } catch (err) {
      setPaymentError(err?.message || 'Unable to initiate payment.');
    } finally {
      setPaymentBusy(false);
    }
  };

  const handleReorder = () => {
    (order.subOrders || []).forEach((subOrder) => {
      const restaurantId = subOrder.restaurantId;
      const fulfillment = subOrder.fulfillment || 'delivery';

      setRestaurantFulfillment(restaurantId, fulfillment);
      if (fulfillment === 'delivery' && defaultAddress) {
        setRestaurantAddress(restaurantId, defaultAddress);
      }

      (subOrder.items || []).forEach((item) => {
        addItem({
          id: item.menuItemId || item.id,
          name: item.name,
          price: Number(item.price || 0),
          quantity: Number(item.qty || item.quantity || 1),
          restaurantId,
          restaurantName: subOrder.restaurantName,
          image: 'R',
          deliveryFee: subOrder.deliveryFee ?? undefined,
          selectedAddOns: Array.isArray(item.addOns)
            ? item.addOns.map((addOn) => (typeof addOn === 'string' ? { name: addOn, price: 0 } : addOn))
            : [],
        });
      });
    });

    navigate('/customer/cart');
  };

  const handleShareTracking = () => {
    if (navigator?.clipboard?.writeText) {
      navigator.clipboard.writeText(window.location.href).catch(() => {});
    }
    setShareCopied(true);
    window.setTimeout(() => setShareCopied(false), 2500);
  };

  const isCancellable = canCustomerCancelOrder(order);

  const timelineSteps = buildOrderTimelineSteps({
    ...order,
    fulfillment,
    overallStatus: subStatus,
  });

  const customerDeliveryAddress =
    activeSub?.deliveryAddress?.addressText ||
    (defaultAddress
      ? `${defaultAddress.street}, ${defaultAddress.barangay}, ${defaultAddress.city}`
      : null);

  const customerMapStatusText =
    riderTrackingStatus?.label === 'Finding a rider'
      ? "Your order is ready - we're finding a rider"
      : riderTrackingStatus?.label === 'Heading to pickup'
      ? `${tracking?.rider?.name ? `${tracking.rider.name} is` : 'Your rider is'} heading to pickup`
      : statusKey === 'delivered'
      ? `Order delivered${order.riderFirstName ? ` by ${order.riderFirstName}` : ''}`
      : statusKey === 'customer_reached'
        ? `Call connected${order.riderFirstName ? ` · Meet ${order.riderFirstName} at your drop-off` : ' · Meet your rider at your drop-off'}`
        : statusKey === 'arrived'
          ? `${order.riderFirstName ? `${order.riderFirstName} has arrived` : 'Your rider has arrived'} at your drop-off`
          : statusKey === 'out_for_delivery'
            ? `Out for delivery${order.riderFirstName ? ` with ${order.riderFirstName}` : ''}`
        : statusKey === 'ready'
          ? fulfillment === 'pickup'
            ? `Your order from ${activeSub?.restaurantName} is ready for pickup`
            : order.riderFirstName
              ? `Ready · Assigned to rider ${order.riderFirstName}`
              : `Your order from ${activeSub?.restaurantName} is ready`
          : statusKey === 'preparing'
            ? `${activeSub?.restaurantName} is preparing your meal`
            : statusKey === 'accepted'
              ? `${activeSub?.restaurantName} accepted your order`
              : statusKey === 'completed'
                ? fulfillment === 'pickup'
                  ? `Order picked up and completed at ${activeSub?.restaurantName}`
                  : 'Order completed'
                : statusKey === 'rejected'
                  ? `Order was rejected by ${activeSub?.restaurantName}`
                  : statusKey === 'cancelled'
                    ? 'Order cancelled'
                    : `Order received by ${activeSub?.restaurantName} · Awaiting restaurant confirmation`;

  return (
    <CustomerLayout fullScreen={showLiveDeliveryMap}>
      {/* ── Cancel Order Confirmation Modal ─────────────── */}
      <Modal
        open={cancelModalOpen}
        onClose={() => !isCancelling && setCancelModalOpen(false)}
        title="Cancel Order"
        size="sm"
        footer={
          <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 'var(--space-2)' }}>
            <Button variant="ghost" size="sm" onClick={() => setCancelModalOpen(false)} disabled={isCancelling}>
              Keep Order
            </Button>
            <Button variant="danger" size="sm" onClick={handleConfirmCancel} loading={isCancelling} disabled={isCancelling}>
              Confirm Cancellation
            </Button>
          </div>
        }
      >
        <div>
          <p
            style={{
              fontSize: 'var(--font-size-sm)',
              color: 'var(--text-secondary)',
              marginBottom: 'var(--space-4)',
              lineHeight: 1.5,
            }}
          >
            Cancel Order <strong>{order.orderReference || `#${order.id}`}</strong>?{' '}
            {order.paymentMethod === 'cod'
              ? 'Your pending Cash on Delivery payment will also be cancelled.'
              : order.paymentStatus === 'paid'
                ? 'Since this order was paid online, a refund request will be initiated automatically.'
                : 'Your pending online payment will also be cancelled.'}
          </p>

          <label style={{ fontSize: 'var(--font-size-xs)', fontWeight: 600, display: 'block', marginBottom: 4 }}>
            Reason (optional)
          </label>
          <input
            type="text"
            value={cancelReason}
            onChange={(e) => setCancelReason(e.target.value)}
            placeholder="e.g. Change of mind"
            maxLength={255}
            className="input"
            style={{ width: '100%', height: 38 }}
          />
        </div>
      </Modal>

      {cancelError && (
        <p className="form-error" role="alert">
          {cancelError}
        </p>
      )}

      {/* ── Concurrent Upcoming Orders Switcher (When customer ordered multiple times) ── */}
      {upcomingOrders.length > 1 && (
        <div className="customer-concurrent-orders-bar" role="navigation" aria-label="Switch active order">
          <span className="customer-concurrent-orders-bar__label">Active Orders ({upcomingOrders.length}):</span>
          <div className="customer-concurrent-orders-bar__pills">
            {upcomingOrders.map((upOrder) => {
              const isCurrent = upOrder.id === order.id;
              return (
                <button
                  key={upOrder.id}
                  type="button"
                  className={`customer-concurrent-pill ${isCurrent ? 'is-active' : ''}`}
                  onClick={() => {
                    setSelectedSubIdx(0);
                    navigate(`/customer/orders/${upOrder.id}`);
                  }}
                >
                  <strong>{formatShortOrderId(upOrder.id)}</strong>
                  <span>{upOrder.overallStatus}</span>
                </button>
              );
            })}
          </div>
        </div>
      )}

      {/* ── 2-Column Customer Order Tracking & Live Map Layout ── */}
      <div className="customer-track-layout">
        {/* Left Column: Customer Order Tracking Panel */}
        <aside className="customer-track-sidebar">
          <div className="customer-track-panel">
            {/* Top Header */}
            <div className="customer-track-header">
              <div className="customer-track-header__left">
                <Link
                  to="/customer/orders"
                  className="customer-track-back-btn"
                  aria-label="Back to My Orders"
                  title="Back to My Orders"
                >
                  ←
                </Link>
                <div>
                  <span className="customer-track-eyebrow">
                    {isOnlinePaymentFailed
                      ? 'Payment Failed'
                      : isOnlinePaymentUnpaid
                        ? 'Awaiting Payment'
                        : isOrderFinalized
                          ? 'Order Summary'
                          : 'Live Order Tracking'}
                  </span>
                  <h1 className="customer-track-title" title={order.id}>
                    {formatShortOrderId(order.id)}
                  </h1>
                </div>
              </div>
              <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                {!isOrderFinalized && !isOnlinePaymentUnpaid && <ReverbStatusBadge />}
                <Badge
                  variant={
                    isOnlinePaymentFailed
                      ? 'error'
                      : isOnlinePaymentUnpaid
                        ? 'warning'
                        : showLiveDeliveryMap && riderTrackingStatus
                          ? riderTrackingStatus.variant
                        : statusKey === 'completed'
                          ? 'success'
                          : statusKey === 'cancelled' || statusKey === 'rejected'
                            ? 'error'
                            : 'primary'
                  }
                  dot
                >
                  {isOnlinePaymentFailed
                    ? 'Payment Failed'
                    : isOnlinePaymentUnpaid
                      ? 'Awaiting Payment'
                      : showLiveDeliveryMap && riderTrackingStatus
                        ? riderTrackingStatus.label
                      : formatOrderStatusText(subStatus, fulfillment)}
                </Badge>
              </div>
            </div>

            {/* Multi-Kitchen Sub-Order Switcher (When ordered from multiple kitchens at once) */}
            {subOrders.length > 1 && (
              <div className="customer-track-suborders-tabs" role="tablist" aria-label="Restaurant sub-orders">
                {subOrders.map((sub, idx) => (
                  <button
                    key={sub.id || idx}
                    type="button"
                    role="tab"
                    aria-selected={safeSubIdx === idx}
                    className={`customer-track-subtab ${safeSubIdx === idx ? 'is-active' : ''}`}
                    onClick={() => setSelectedSubIdx(idx)}
                  >
                    <strong>
                      Kitchen {idx + 1}: {sub.restaurantName}
                    </strong>
                    <span>{sub.status}</span>
                  </button>
                ))}
              </div>
            )}

            {/* Status Banner */}
            <div className="customer-track-status-banner">
              <strong>
                {isOnlinePaymentFailed
                  ? 'Payment failed — your order will not proceed to the restaurant until payment is completed.'
                  : isOnlinePaymentUnpaid
                    ? 'Awaiting online payment — complete payment to send this order to the restaurant.'
                    : customerMapStatusText}
              </strong>
              <span>
                Placed {formatDateTimeManila(order.createdAt)} · {fulfillment === 'pickup' ? 'Pickup' : 'Delivery'}
              </span>
            </div>

            {fulfillment === 'delivery' && !isOnlinePaymentUnpaid && !['delivered', 'completed', 'cancelled', 'rejected', 'failed'].includes(statusKey) && (
              <div
                className="customer-track-status-banner"
                style={{ display: 'flex', flexDirection: 'column', gap: 8, marginBottom: 14 }}
              >
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
                  <span>
                    {statusKey === 'arrived'
                      ? `Rider is at your drop-off · Contact attempts remaining: ${Math.max(0, (order.maxStrikes ?? 3) - (order.callAttempts ?? 0))} / ${order.maxStrikes ?? 3}`
                      : statusKey === 'customer_reached'
                        ? 'Call connected — your rider is ready to hand off your order.'
                        : 'Keep this page open or check Notifications for rider updates.'}
                  </span>
                </div>
                {callNotice && (
                  <small role="status" style={{ color: 'var(--accent, #f36b2b)', fontWeight: 600 }}>
                    {callNotice}
                  </small>
                )}
                {statusKey === 'arrived' && (
                  <div style={{ display: 'flex', flexDirection: 'column', gap: 6, marginTop: 4 }}>
                    {activeWaitRequest?.status === 'pending' && waitCountdownSeconds > 0 && (
                      <small role="status" style={{ fontWeight: 600 }}>
                        Waiting request sent — awaiting rider response ({formatMinutesSeconds(waitCountdownSeconds)})
                      </small>
                    )}
                    {activeWaitRequest?.status === 'accepted' && waitCountdownSeconds > 0 && (
                      <small role="status" style={{ color: 'var(--status-success-text, #15803d)', fontWeight: 700 }}>
                        Rider agreed to wait — {formatMinutesSeconds(waitCountdownSeconds)} remaining
                      </small>
                    )}
                    {!activeWaitRequest && (order.waitingRequestsCount ?? 0) < (order.maxWaitRequests ?? 2) && (
                      <Button
                        variant="secondary"
                        size="sm"
                        disabled={waitBusy}
                        onClick={handleRequestWaitingTime}
                      >
                        {waitBusy
                          ? 'Sending request…'
                          : `Request 5 min wait (${order.waitingRequestsCount ?? 0}/${order.maxWaitRequests ?? 2} used)`}
                      </Button>
                    )}
                    {waitError && (
                      <small role="alert" style={{ color: 'var(--status-error-text, #b91c1c)' }}>
                        {waitError}
                      </small>
                    )}
                  </div>
                )}
              </div>
            )}

            {!showLiveDeliveryMap && fulfillment === 'delivery' && (order.riderFirstName || tracking?.rider) && (
              <div style={{ marginBottom: 14 }}>
                <OrderChatPanel
                  orderId={order.id}
                  viewerRole="customer"
                  initialUnreadCount={order.unreadMessagesCount ?? 0}
                  isOrderEnded={['delivered', 'completed', 'cancelled', 'rejected', 'failed'].includes(statusKey)}
                />
              </div>
            )}

            {order.customerOrderingSuspended && (
              <div
                className="customer-track-status-banner"
                role="alert"
                style={{
                  background: 'var(--status-error-bg)',
                  color: 'var(--status-error-text)',
                  marginBottom: 14,
                }}
              >
                <strong>Ordering Temporarily Suspended</strong>
                <span>
                  {order.suspensionReason || 'Your ordering privileges are temporarily suspended.'}
                  {order.orderingSuspendedUntil ? ` (Until ${formatDateTimeManila(order.orderingSuspendedUntil)})` : ''}
                </span>
              </div>
            )}

            {(statusKey === 'rejected' || activeSub?.rejectionReason || order.rejectionReason) && (
              <div
                className="customer-track-status-banner"
                role="alert"
                style={{
                  background: 'var(--status-error-bg)',
                  color: 'var(--status-error-text)',
                  marginBottom: 14,
                }}
              >
                <strong>Order Rejected by Restaurant</strong>
                <span>
                  {activeSub?.rejectionReason || order.rejectionReason || 'The restaurant could not fulfill this order.'}
                </span>
              </div>
            )}

            {statusKey === 'cancelled' && (
              <div
                className="customer-track-status-banner"
                role="status"
                style={{
                  background: 'var(--status-error-bg)',
                  color: 'var(--status-error-text)',
                  marginBottom: 14,
                }}
              >
                <strong>Order Cancelled</strong>
                <span>
                  {order.cancellationReason
                    ? `Reason: ${order.cancellationReason}`
                    : 'This order was cancelled.'}
                  {order.cancelledAt ? ` · ${formatDateTimeManila(order.cancelledAt)}` : ''}
                </span>
              </div>
            )}

            {/* Status Timeline (hidden while online payment is unpaid or failed) */}
            {!isOnlinePaymentUnpaid && (
            <ol className="customer-track-steps" aria-label="Order status timeline">
              {timelineSteps.map((step, sIdx) => (
                <li
                  key={step.key}
                  className={
                    step.variant === 'error'
                      ? 'is-current'
                      : step.current
                        ? 'is-current'
                        : step.reached
                          ? 'is-done'
                          : ''
                  }
                >
                  <span aria-hidden="true">{step.reached ? (step.variant === 'error' ? '✕' : '✓') : sIdx + 1}</span>
                  <small>{step.label}</small>
                  {step.timestamp && (
                    <small style={{ display: 'block', fontSize: 10, color: 'var(--text-muted)' }}>
                      {formatDateTimeManila(step.timestamp)}
                    </small>
                  )}
                </li>
              ))}
            </ol>
            )}

            {/* Order Items & Bill Summary */}
            <div className="customer-track-manifest">
              <div className="customer-track-manifest__head">
                <span>{activeSub?.restaurantName || 'Order Summary'}</span>
                <strong>{(activeSub?.items || []).length} items</strong>
              </div>
              <ul className="customer-track-items-list">
                {(activeSub?.items || []).map((item, i) => (
                  <li key={i}>
                    <div className="customer-track-item-left">
                      <span className="customer-track-item-qty">{item.qty || item.quantity || 1}×</span>
                      <div>
                        <strong>{item.name}</strong>
                        {item.addOns?.length > 0 && (
                          <small>
                            {item.addOns
                              .map((addOn) =>
                                typeof addOn === 'string'
                                  ? addOn
                                  : `${addOn.name}${Number(addOn.price) > 0 ? ` (+₱${addOn.price})` : ''}`,
                              )
                              .join(', ')}
                          </small>
                        )}
                      </div>
                    </div>
                    <span className="customer-track-item-price">
                      {formatPeso(item.lineTotal ?? ((item.price || 0) * (item.qty || item.quantity || 1)))}
                    </span>
                  </li>
                ))}
              </ul>
              <div className="customer-track-bill-footer">
                <div className="customer-track-bill-row">
                  <span>Kitchen Subtotal + Delivery Fee</span>
                  <strong>{formatPeso((activeSub?.subtotal || 0) + (activeSub?.deliveryFee || 0))}</strong>
                </div>
                <div className="customer-track-bill-row">
                  <span>Payment Status</span>
                  <strong>
                    {formatPaymentStatusLabel(order.paymentStatus)}
                    {order.paidAt ? ` (${formatDateTimeManila(order.paidAt)})` : ''}
                  </strong>
                </div>
                {(order.refund || ['refunded', 'partially_refunded'].includes(order.paymentStatus)) && (
                  <div className="customer-track-bill-row">
                    <span>Refund Status</span>
                    <strong>
                      {order.refund
                        ? `${formatRefundStatusLabel(order.refund.status)} (${formatPeso(order.refund.amount)})`
                        : formatPaymentStatusLabel(order.paymentStatus)}
                    </strong>
                  </div>
                )}
                <div className="customer-track-bill-row is-total">
                  <span>Total Order ({order.paymentMethod === 'cod' ? 'COD' : (order.paymentChannel || order.paymentMethod || 'Online')})</span>
                  <strong>{formatPeso(order.grandTotal ?? order.totalAmount)}</strong>
                </div>
              </div>
            </div>

            {order.paymentMethod !== 'cod'
              && !['paid', 'refunded', 'partially_refunded', 'cancelled'].includes(order.paymentStatus)
              && !['cancelled', 'rejected'].includes(statusKey) && (
              <div
                className="customer-track-status-banner"
                style={{ marginBottom: 12, display: 'flex', flexDirection: 'column', gap: 8 }}
              >
                <strong>Online Payment {formatPaymentStatusLabel(order.paymentStatus)}</strong>
                <span>
                  {order.checkoutUrl
                    ? 'Complete your online payment to confirm this order.'
                    : 'Initiate or refresh your online payment status below.'}
                </span>
                {paymentError && (
                  <span role="alert" style={{ color: 'var(--status-error-text)' }}>{paymentError}</span>
                )}
                <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
                  {order.checkoutUrl ? (
                    <Button
                      variant="primary"
                      size="sm"
                      disabled={paymentBusy}
                      onClick={() => window.open(order.checkoutUrl, '_blank', 'noopener,noreferrer')}
                    >
                      Complete Payment
                    </Button>
                  ) : order.paymentId ? (
                    <Button
                      variant="primary"
                      size="sm"
                      loading={paymentBusy}
                      disabled={paymentBusy}
                      onClick={handleRetryPayment}
                    >
                      Retry Payment
                    </Button>
                  ) : null}
                  <Button
                    variant="secondary"
                    size="sm"
                    disabled={paymentBusy}
                    onClick={handleRefreshPayment}
                  >
                    Refresh Status
                  </Button>
                </div>
              </div>
            )}

            {showLiveDeliveryMap && (
              <>
                <div className="customer-track-checkpoint" aria-live="polite">
                  <div className="customer-track-checkpoint__top">
                    <span>Live Rider Tracking</span>
                    <em>
                      {trackingLoading
                        ? 'Loading...'
                        : trackingError
                          ? 'Unavailable'
                          : trackingSummary.statusBadge}
                    </em>
                  </div>
                  {trackingLoading ? (
                    <small>Fetching latest delivery tracking...</small>
                  ) : trackingError ? (
                    <small role="alert">{trackingError}</small>
                  ) : (
                    <>
                      <small>{trackingSummary.etaNotice}</small>
                      {trackingSummary.stopsAheadLabel && (
                        <small>{trackingSummary.stopsAheadLabel}</small>
                      )}
                      {trackingSummary.hasExactLocation && tracking?.rider_location ? (
                        <small>
                          GPS: {tracking.rider_location.latitude.toFixed(5)}, {tracking.rider_location.longitude.toFixed(5)} · Updated {formatDateTimeManila(tracking.rider_location.recorded_at)}
                          {tracking.rider_location.is_stale ? ' (signal may be delayed)' : ''}
                        </small>
                      ) : (
                        <small>{trackingSummary.gpsNotice}</small>
                      )}
                    </>
                  )}
                </div>
              </>
            )}

            {/* Customer Action Buttons */}
            <div className="customer-track-actions">
              <div className="customer-track-actions__row">
                <Button variant="primary" size="sm" onClick={handleShareTracking}>
                  {shareCopied ? '✓ Tracking Link Copied' : <><UiIcon name="link" size={14} /> Share Live Tracking</>}
                </Button>
                <Button variant="secondary" size="sm" onClick={handleReorder}>
                  Reorder Items
                </Button>
              </div>
              {isCancellable && (
                <Button
                  variant="danger-outline"
                  size="sm"
                  fullWidth
                  disabled={isCancelling}
                  onClick={() => setCancelModalOpen(true)}
                >
                  Cancel Order
                </Button>
              )}
            </div>
          </div>
        </aside>

        {/* Right Column: Full-height Map (when on delivery) or Summary Cards */}
        <div className={`customer-track-map-column ${showLiveDeliveryMap ? 'is-live-map' : ''}`}>
          {!showLiveDeliveryMap && (
            <div className="customer-track-checkpoints" aria-label="Order fulfillment details">
              <div className="customer-track-checkpoint is-pickup is-current">
                <div className="customer-track-checkpoint__top">
                  <span>Restaurant</span>
                  <em>{formatOrderStatusText(subStatus, fulfillment)}</em>
                </div>
                <strong>{tracking?.pickup?.restaurant_name || activeSub?.restaurantName}</strong>
                {tracking?.pickup?.address && (
                  <small>{tracking.pickup.address}</small>
                )}
                <small>Reference: {tracking?.order_reference || order.orderReference || `#${order.id}`}</small>
              </div>

              {fulfillment === 'delivery' ? (
                <div className="customer-track-checkpoint is-dropoff">
                  <div className="customer-track-checkpoint__top">
                    <span>Delivery Destination</span>
                    <em>{tracking?.delivery?.status ? formatOrderStatusText(tracking.delivery.status, fulfillment) : formatOrderStatusText(subStatus, fulfillment)}</em>
                  </div>
                  <strong>{tracking?.dropoff?.recipient_name || activeSub?.deliveryAddress?.recipientName || 'Delivery Address'}</strong>
                  <small>{tracking?.dropoff?.address || customerDeliveryAddress || 'Address on file'}</small>
                  {(tracking?.rider?.name || order.riderFirstName) && (
                    <small>
                      Assigned rider: <strong>{tracking?.rider?.name || order.riderFirstName}</strong>
                      {tracking?.rider?.vehicle_type ? ` (${tracking.rider.vehicle_type}${tracking.rider.plate_number ? ` · ${tracking.rider.plate_number}` : ''})` : ''}
                    </small>
                  )}
                  {(tracking?.dropoff?.notes || activeSub?.deliveryAddress?.notes) && (
                    <small>Notes: {tracking?.dropoff?.notes || activeSub.deliveryAddress.notes}</small>
                  )}
                </div>
              ) : (
                <div className="customer-track-checkpoint is-dropoff">
                  <div className="customer-track-checkpoint__top">
                    <span>Fulfillment</span>
                    <em>Self-pickup at restaurant</em>
                  </div>
                  <strong>Cash on Pickup ({formatPaymentStatusLabel(order.paymentStatus)})</strong>
                  <small>
                    {statusKey === 'completed'
                      ? 'Picked up and completed.'
                      : statusKey === 'ready'
                        ? 'Ready for pickup at the restaurant counter.'
                        : 'We will update this page as your order progresses.'}
                  </small>
                </div>
              )}
            </div>
          )}

          {showLiveDeliveryMap && (
            <div className="customer-track-map-viewport">
              {customerMapState && (customerMapState.pickupMarker || customerMapState.dropoffMarker || customerMapState.riderMarker) ? (
                <SharedMap
                  center={customerMapState.center}
                  zoom={15}
                  height="100%"
                  markers={customerMapState.markers}
                  route={customerMapState.route}
                  onRouteCalculated={setRouteSummary}
                  showCoordsChip={Boolean(customerMapState.riderMarker) && !trackingSummary.isMasked}
                  floatingNotice={
                    simulation.hasCompletedSimulation
                      ? 'Rider arrived at drop-off in simulation.'
                      : simulation.isSimulating
                        ? 'Visual route simulation active.'
                        : ''
                  }
                  ariaLabel="Live delivery route map"
                />
              ) : (
                <div className="customer-track-map-placeholder">
                  <div>
                    <strong>
                      {trackingLoading
                        ? 'Loading live delivery map...'
                        : trackingError
                          ? 'Live map temporarily unavailable'
                          : 'Waiting for delivery coordinates'}
                    </strong>
                    <small>{trackingError || 'Your delivery route and rider location will appear here automatically.'}</small>
                  </div>
                </div>
              )}

              <div className="customer-track-route-overlay" aria-label="Delivery pickup and drop-off">
                <div className="customer-track-route-stop is-pickup">
                  <span className="customer-track-route-stop__marker" aria-hidden="true">1</span>
                  <div className="customer-track-route-stop__content">
                    <div className="customer-track-route-stop__top">
                      <span className="customer-track-route-stop__label">Pickup</span>
                      <em>{formatOrderStatusText(subStatus, fulfillment)}</em>
                    </div>
                    <strong>{tracking?.pickup?.restaurant_name || activeSub?.restaurantName}</strong>
                    <small title={tracking?.pickup?.address || ''}>{tracking?.pickup?.address || 'Restaurant pickup location'}</small>
                    <small className="customer-track-route-stop__reference">
                      Reference: {tracking?.order_reference || order.orderReference || `#${order.id}`}
                    </small>
                  </div>
                </div>

                <div className="customer-track-route-stop is-dropoff">
                  <span className="customer-track-route-stop__marker" aria-hidden="true">2</span>
                  <div className="customer-track-route-stop__content">
                    <div className="customer-track-route-stop__top">
                      <span className="customer-track-route-stop__label">Drop-off</span>
                      <em className={riderTrackingStatus ? `customer-track-checkpoint__status is-${riderTrackingStatus.variant}` : ''}>
                        {riderTrackingStatus?.label || formatOrderStatusText(subStatus, fulfillment)}
                      </em>
                    </div>
                    <strong>{tracking?.dropoff?.recipient_name || activeSub?.deliveryAddress?.recipientName || 'Delivery Address'}</strong>
                    <small title={tracking?.dropoff?.address || customerDeliveryAddress || ''}>
                      {tracking?.dropoff?.address || customerDeliveryAddress || 'Address on file'}
                    </small>
                    {(tracking?.rider?.name || order.riderFirstName) && (
                      <small>
                        Assigned rider: <strong>{tracking?.rider?.name || order.riderFirstName}</strong>
                        {tracking?.rider?.vehicle_type ? ` (${tracking.rider.vehicle_type}${tracking.rider.plate_number ? ` · ${tracking.rider.plate_number}` : ''})` : ''}
                      </small>
                    )}
                    {(tracking?.dropoff?.notes || activeSub?.deliveryAddress?.notes) && (
                      <small title={tracking?.dropoff?.notes || activeSub.deliveryAddress.notes}>
                        Note: {tracking?.dropoff?.notes || activeSub.deliveryAddress.notes}
                      </small>
                    )}
                  </div>
                </div>
              </div>

              {showLiveDeliveryMap && !isOrderFinalized && simulation.canSimulate && (
                <div className="customer-track-map-simulation">
                  <Button
                    variant="outline"
                    size="sm"
                    onClick={simulation.isSimulating ? simulation.stopSimulation : simulation.startSimulation}
                  >
                    {simulation.isSimulating
                      ? `Simulating rider (${Math.round(simulation.progress * 100)}%) — Stop`
                      : simulation.hasCompletedSimulation
                        ? `Replay route simulation (~${simulation.durationSec}s)`
                        : `Simulate rider movement (~${simulation.durationSec}s)`}
                  </Button>
                </div>
              )}

              {showLiveDeliveryMap && fulfillment === 'delivery' && (order.riderFirstName || tracking?.rider) && (
                <OrderChatPanel
                  variant="map-dock"
                  orderId={order.id}
                  viewerRole="customer"
                  initialUnreadCount={order.unreadMessagesCount ?? 0}
                  isOrderEnded={isOrderFinalized}
                />
              )}
            </div>
          )}

          {['completed', 'delivered'].includes(statusKey) && (
            <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
              <Button
                variant={reviewStatus.allSubmitted ? 'outline' : 'primary'}
                size="sm"
                onClick={handleOpenReviewModal}
              >
                {reviewStatus.allSubmitted
                  ? 'View Your Ratings'
                  : fulfillment === 'delivery'
                    ? 'Rate Restaurant & Rider'
                    : 'Rate Restaurant'}
              </Button>
              <Link
                to={`/customer/orders/${order.id}/receipt`}
                state={{ from: `/customer/orders/${order.id}` }}
                style={{ textDecoration: 'none' }}
              >
                <Button variant="secondary" size="sm">
                  View receipt
                </Button>
              </Link>
            </div>
          )}

        </div>
      </div>

      {['completed', 'delivered'].includes(statusKey) && (
        <Modal
          open={reviewModalOpen}
          isOpen={reviewModalOpen}
          onClose={handleSkipReviewModal}
          title="Rate Your Experience"
          size="lg"
        >
          <OrderReviewSection
            orderId={order.id}
            restaurantName={activeSub?.restaurantName || 'Restaurant'}
            riderName={tracking?.rider?.name || order.riderFirstName || null}
            isDelivery={fulfillment === 'delivery'}
            isEligible
            onStatusChange={setReviewStatus}
          />
          <div style={{ display: 'flex', justifyContent: 'flex-end', marginTop: 14 }}>
            <Button
              variant={reviewStatus.hasAnySubmitted ? 'primary' : 'outline'}
              size="sm"
              onClick={handleSkipReviewModal}
            >
              {reviewStatus.hasAnySubmitted ? 'Done' : 'Skip for now'}
            </Button>
          </div>
        </Modal>
      )}
    </CustomerLayout>
  );
}
