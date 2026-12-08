import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import Badge from '../../../components/common/Badge';
import Button from '../../../components/common/Button';
import { Card, CardBody } from '../../../components/common/Card';
import ReverbStatusBadge from '../../../components/common/ReverbStatusBadge';
import CameraCaptureModal from '../../../components/application/CameraCaptureModal';
import OrderChatPanel from '../../../components/connect/OrderChatPanel';
import { StateView as GlobalStateView } from '../../../components/feedback';
import { SharedMap } from '../../../components/location';
import { useDeliverySimulation } from '../../../hooks/useDeliverySimulation';
import { formatMinutesSeconds, useServerCountdown } from '../../../hooks/useServerCountdown';
import connectService from '../../../services/connectService';
import { getEcho, subscribeEchoConnectionStatus } from '../../../services/echoService';
import riderService from '../../../services/riderService';
import { formatDateTimeManila, formatPeso } from '../../../utils/format';
import { useRiderGps } from '../context/RiderGpsContext';
import { buildRiderMapState } from '../utils/riderMapData';
import {
  deriveRouteStops,
  extractRouteErrorMessage,
  isBatchPausedEmergency,
  isBatchPausedEmergencyError,
  isFourDigitCode,
  isRouteVersionChangedError,
  sanitizeFourDigitInput,
} from '../utils/riderRouteState';
import './RiderMapPage.css';

export default function RiderMapPage() {
  const { location: riderLocation, gpsError, syncError, lastSyncedAt, permissionState } = useRiderGps();
  const [delivery, setDelivery] = useState(null);
  const [route, setRoute] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [routeSummary, setRouteSummary] = useState(null);
  const [connectBusy, setConnectBusy] = useState(false);
  const [connectError, setConnectError] = useState('');
  const [connectToast, setConnectToast] = useState('');
  const [pickupCode, setPickupCode] = useState('');
  const [deliveryPin, setDeliveryPin] = useState('');
  const [codConfirmed, setCodConfirmed] = useState(false);
  const [proofPhoto, setProofPhoto] = useState(null);
  const [proofPreviewUrl, setProofPreviewUrl] = useState('');
  const [proofCapturedAt, setProofCapturedAt] = useState('');
  const [cameraOpen, setCameraOpen] = useState(false);
  const [deliverBusy, setDeliverBusy] = useState(false);
  const [waitBusy, setWaitBusy] = useState(false);
  const [staleRefreshFailed, setStaleRefreshFailed] = useState(false);

  const arrivedTriggeredRef = useRef(null);
  const prevConnectionStatusRef = useRef('disconnected');
  const requestSeqRef = useRef(0);
  const skipNextRiderUpdatedRef = useRef(false);

  const isDevSimulationEnabled = Boolean(import.meta.env?.DEV);
  const rawSimulation = useDeliverySimulation({
    path: routeSummary?.path,
    distanceMeters: routeSummary?.distanceMeters,
  });
  const simulation = isDevSimulationEnabled
    ? rawSimulation
    : {
        ...rawSimulation,
        canSimulate: false,
        isSimulating: false,
        hasCompletedSimulation: false,
      };

  const mergeConnectState = useCallback((state) => {
    if (!state) return;
    setDelivery((prev) => {
      if (!prev || Number(prev.order_id) !== Number(state.order_id)) return prev;
      return {
        ...prev,
        order_status: state.order_status ?? prev.order_status,
        arrived_at: state.arrived_at ?? prev.arrived_at,
        call_attempts: state.call_attempts ?? prev.call_attempts,
        max_strikes: state.max_strikes ?? prev.max_strikes,
        last_call_resolved_at: state.last_call_resolved_at ?? prev.last_call_resolved_at,
        cooldown_ends_at: state.cooldown_ends_at ?? null,
        cancel_available_at: state.cancel_available_at ?? prev.cancel_available_at,
        cancel_reason: state.cancel_reason ?? prev.cancel_reason,
        pending_call: state.pending_call ?? null,
        active_waiting_request: state.active_waiting_request ?? null,
        server_now: state.server_now ?? prev.server_now,
      };
    });
  }, []);

  const loadDelivery = useCallback(async ({ silent = false } = {}) => {
    const reqId = ++requestSeqRef.current;
    if (!silent) {
      setLoading(true);
    }
    setError('');
    try {
      const [current, currentRoute] = await Promise.all([
        riderService.getCurrentDelivery(),
        riderService.getCurrentRoute(),
      ]);
      if (reqId !== requestSeqRef.current) return true;
      setDelivery(current);
      setRoute(currentRoute);
      setStaleRefreshFailed(false);
      if (!current) {
        setRouteSummary(null);
      }
      return true;
    } catch (err) {
      if (reqId !== requestSeqRef.current) return false;
      const msg = extractRouteErrorMessage(err, 'Unable to load active delivery for map.');
      if (silent) {
        setConnectError(msg);
      } else {
        setError(msg);
      }
      return false;
    } finally {
      if (reqId === requestSeqRef.current && !silent) {
        setLoading(false);
      }
    }
  }, []);

  const handleStaleRouteRecovery = useCallback(async () => {
    setPickupCode('');
    setDeliveryPin('');
    const refreshed = await loadDelivery({ silent: true });
    if (refreshed) {
      setStaleRefreshFailed(false);
      setConnectError('Route was updated on the server. Your view has been refreshed — please continue from the current stop.');
    } else {
      setStaleRefreshFailed(true);
      setConnectError('Route version is stale and refreshing the latest route failed. Tap Refresh Route before continuing.');
    }
  }, [loadDelivery]);

  const refreshOrderState = useCallback(async (orderId) => {
    if (!orderId) return;
    try {
      const fresh = await riderService.getOrder(orderId);
      if (fresh) {
        setDelivery(fresh);
      }
    } catch {
      // fallback to full current delivery reload
      loadDelivery();
    }
  }, [loadDelivery]);

  useEffect(() => {
    loadDelivery();
    const handleRiderUpdated = () => {
      if (skipNextRiderUpdatedRef.current) {
        skipNextRiderUpdatedRef.current = false;
        return;
      }
      loadDelivery({ silent: true });
    };
    window.addEventListener('salo:riderUpdated', handleRiderUpdated);
    return () => window.removeEventListener('salo:riderUpdated', handleRiderUpdated);
  }, [loadDelivery]);

  // Auto-mark arrived when the route simulation reaches the drop-off
  useEffect(() => {
    if (
      !delivery ||
      delivery.order_status !== 'out_for_delivery' ||
      !simulation.hasCompletedSimulation ||
      arrivedTriggeredRef.current === delivery.order_id
    ) {
      return;
    }

    arrivedTriggeredRef.current = delivery.order_id;
    setConnectBusy(true);
    setConnectError('');
    const activeVersion = route?.route_version ?? delivery?.batch_summary?.route_version ?? null;
    const arrivePromise = activeVersion !== null
      ? riderService.arriveAtStop(2, activeVersion).then((res) => {
          if (res?.route) setRoute(res.route);
          return riderService.getOrder(delivery.order_id);
        })
      : riderService.arriveAtDropoff(delivery.order_id);

    arrivePromise
      .then((state) => {
        mergeConnectState(state);
        setConnectToast('Arrived at drop-off. Verify the delivery PIN or call the customer.');
      })
      .catch((err) => {
        arrivedTriggeredRef.current = null;
        if (isRouteVersionChangedError(err)) {
          handleStaleRouteRecovery();
        } else {
          setConnectError(extractRouteErrorMessage(err, 'Failed to mark arrival.'));
        }
      })
      .finally(() => {
        setConnectBusy(false);
      });
  }, [delivery, route, simulation.hasCompletedSimulation, mergeConnectState, handleStaleRouteRecovery]);

  // Subscribe to Reverb private order channel
  const activeOrderId = delivery?.order_id ?? null;
  useEffect(() => {
    if (!activeOrderId) return undefined;
    const echo = getEcho();
    if (!echo) return undefined;

    const channel = echo.join(`order.${activeOrderId}`);

    channel.listen('.CallAccepted', (payload) => {
      setDelivery((prev) => {
        if (!prev || Number(prev.order_id) !== Number(activeOrderId)) return prev;
        return {
          ...prev,
          order_status: payload?.order_status || 'customer_reached',
          pending_call: null,
          cooldown_ends_at: null,
          server_now: payload?.server_now ?? prev.server_now,
        };
      });
      setConnectToast('Customer accepted your call! Proceed with handoff.');
    });

    channel.listen('.CallDeclined', (payload) => {
      const attempts = Number(payload?.call_attempts ?? 0);
      const maxStrikes = Number(payload?.max_strikes ?? 3);
      const remaining = Math.max(0, maxStrikes - attempts);
      setDelivery((prev) => {
        if (!prev || Number(prev.order_id) !== Number(activeOrderId)) return prev;
        return {
          ...prev,
          call_attempts: attempts,
          max_strikes: maxStrikes,
          pending_call: null,
          cooldown_ends_at: payload?.cooldown_ends_at ?? null,
          server_now: payload?.server_now ?? prev.server_now,
        };
      });
      setConnectToast(`Customer declined the call. ${remaining} strike${remaining === 1 ? '' : 's'} remaining.`);
    });

    channel.listen('.CallTimedOut', (payload) => {
      const attempts = Number(payload?.call_attempts ?? 0);
      const maxStrikes = Number(payload?.max_strikes ?? 3);
      const remaining = Math.max(0, maxStrikes - attempts);
      setDelivery((prev) => {
        if (!prev || Number(prev.order_id) !== Number(activeOrderId)) return prev;
        return {
          ...prev,
          call_attempts: attempts,
          max_strikes: maxStrikes,
          pending_call: null,
          cooldown_ends_at: payload?.cooldown_ends_at ?? null,
          server_now: payload?.server_now ?? prev.server_now,
        };
      });
      setConnectToast(`No answer (timed out). ${remaining} strike${remaining === 1 ? '' : 's'} remaining.`);
    });

    channel.listen('.OrderStatusUpdated', (payload) => {
      setDelivery((prev) => {
        if (!prev || Number(prev.order_id) !== Number(activeOrderId)) return prev;
        return {
          ...prev,
          order_status: payload?.order_status ?? prev.order_status,
          arrived_at: payload?.arrived_at ?? prev.arrived_at,
          server_now: payload?.server_now ?? prev.server_now,
        };
      });
    });

    channel.listen('.OrderCancelled', (payload) => {
      setDelivery((prev) => {
        if (!prev || Number(prev.order_id) !== Number(activeOrderId)) return prev;
        return {
          ...prev,
          order_status: 'cancelled',
          cancel_reason: payload?.cancel_reason ?? 'customer_unreachable',
          pending_call: null,
          server_now: payload?.server_now ?? prev.server_now,
        };
      });
      setConnectToast('Order cancelled: customer unreachable. You are now available.');
      window.dispatchEvent(new Event('salo:riderUpdated'));
    });

    channel.listen('.WaitingRequestReceived', (payload) => {
      setDelivery((prev) => {
        if (!prev || Number(prev.order_id) !== Number(activeOrderId)) return prev;
        return {
          ...prev,
          active_waiting_request: payload?.waiting_request ?? prev.active_waiting_request,
          server_now: payload?.server_now ?? prev.server_now,
        };
      });
      setConnectToast('Customer requested a 5-minute waiting window.');
    });

    channel.listen('.WaitingRequestUpdated', (payload) => {
      const wr = payload?.waiting_request;
      setDelivery((prev) => {
        if (!prev || Number(prev.order_id) !== Number(activeOrderId)) return prev;
        const isEnded = Boolean(payload?.wait_ended) || (wr && ['declined', 'expired'].includes(wr.status));
        return {
          ...prev,
          active_waiting_request: isEnded ? null : wr ?? prev.active_waiting_request,
          server_now: payload?.server_now ?? prev.server_now,
        };
      });
      if (payload?.wait_ended) {
        setConnectToast('Waiting period ended. Normal rules resumed.');
      }
    });

    return () => {
      echo.leave(`order.${activeOrderId}`);
    };
  }, [activeOrderId]);

  // Refetch on WebSocket reconnect
  useEffect(() => {
    return subscribeEchoConnectionStatus((status) => {
      const prev = prevConnectionStatusRef.current;
      prevConnectionStatusRef.current = status;
      if (status === 'connected' && prev !== 'connected' && activeOrderId) {
        refreshOrderState(activeOrderId);
      }
    });
  }, [activeOrderId, refreshOrderState]);

  const handlePendingExpire = useCallback(() => {
    if (activeOrderId) {
      refreshOrderState(activeOrderId);
    }
  }, [activeOrderId, refreshOrderState]);

  const handleWaitExpire = useCallback(() => {
    if (activeOrderId) {
      refreshOrderState(activeOrderId);
    }
  }, [activeOrderId, refreshOrderState]);

  const pendingSecondsLeft = useServerCountdown(
    delivery?.pending_call?.expires_at,
    delivery?.server_now,
    handlePendingExpire,
  );
  const cooldownSecondsLeft = useServerCountdown(
    delivery?.cooldown_ends_at,
    delivery?.server_now,
    handlePendingExpire,
  );
  const cancelWaitSecondsLeft = useServerCountdown(
    delivery?.order_status === 'arrived' && Number(delivery?.call_attempts ?? 0) >= Number(delivery?.max_strikes ?? 3)
      ? delivery?.cancel_available_at
      : null,
    delivery?.server_now,
    handleWaitExpire,
  );
  const activeWaitRequest = delivery?.active_waiting_request;
  const waitRequestSecondsLeft = useServerCountdown(
    activeWaitRequest?.status === 'pending'
      ? activeWaitRequest?.expires_at
      : activeWaitRequest?.status === 'accepted'
        ? activeWaitRequest?.wait_ends_at
        : null,
    delivery?.server_now,
    handleWaitExpire,
  );

  const handleRespondWaitingRequest = async (action) => {
    if (!activeWaitRequest?.id || waitBusy) return;
    setWaitBusy(true);
    setConnectError('');
    try {
      const res = await connectService.respondToWaitingRequest(activeWaitRequest.id, action);
      setDelivery((prev) => (prev ? {
        ...prev,
        active_waiting_request: res?.waiting_request?.status === 'accepted' ? res.waiting_request : null,
        server_now: res?.server_now ?? prev.server_now,
      } : prev));
      setConnectToast(action === 'accept' ? 'Accepted 5-minute waiting request.' : 'Declined waiting request.');
    } catch (err) {
      setConnectError(err?.message || 'Unable to respond to waiting request.');
      refreshOrderState(delivery?.order_id);
    } finally {
      setWaitBusy(false);
    }
  };

  const handleStartCall = async () => {
    if (!delivery || connectBusy || isBatchPausedEmergency(route)) return;
    setConnectBusy(true);
    setConnectError('');
    setConnectToast('');
    try {
      const state = await riderService.startCall(delivery.order_id);
      mergeConnectState(state);
    } catch (err) {
      if (err?.status === 429 && err?.data?.data?.cooldown_ends_at) {
        mergeConnectState({
          order_id: delivery.order_id,
          cooldown_ends_at: err.data.data.cooldown_ends_at,
          server_now: err.data.data.server_now,
        });
      }
      setConnectError(err?.message || 'Unable to start call.');
    } finally {
      setConnectBusy(false);
    }
  };

  const handleManualArrive = async () => {
    if (!delivery || connectBusy || staleRefreshFailed || isBatchPausedEmergency(route)) return;
    setConnectBusy(true);
    setConnectError('');
    try {
      const activeVersion = route?.route_version ?? delivery?.batch_summary?.route_version ?? null;
      if (activeVersion !== null) {
        const res = await riderService.arriveAtStop(2, activeVersion);
        if (res?.route) setRoute(res.route);
        await refreshOrderState(delivery.order_id);
      } else {
        const state = await riderService.arriveAtDropoff(delivery.order_id);
        mergeConnectState(state);
      }
      setConnectToast('Marked as arrived at drop-off.');
    } catch (err) {
      if (isRouteVersionChangedError(err)) {
        await handleStaleRouteRecovery();
      } else if (isBatchPausedEmergencyError(err)) {
        await loadDelivery({ silent: true });
        setConnectError(extractRouteErrorMessage(err, 'Batch is paused for an emergency.'));
      } else {
        setConnectError(extractRouteErrorMessage(err, 'Unable to mark arrived.'));
      }
    } finally {
      setConnectBusy(false);
    }
  };

  const handleArrivePickup = async () => {
    const activeVersion = route?.route_version ?? delivery?.batch_summary?.route_version ?? null;
    const targetSeq = deriveRouteStops(route).currentStop?.seq ?? 1;
    if (!delivery || activeVersion === null || connectBusy || staleRefreshFailed || isBatchPausedEmergency(route)) return;
    setConnectBusy(true);
    setConnectError('');
    try {
      const res = await riderService.arriveAtStop(targetSeq, activeVersion);
      if (res?.route) setRoute(res.route);
      setConnectToast('Arrival at restaurant confirmed. Enter the 4-digit pickup code.');
      window.dispatchEvent(new Event('salo:riderUpdated'));
    } catch (err) {
      if (isRouteVersionChangedError(err)) {
        await handleStaleRouteRecovery();
      } else if (isBatchPausedEmergencyError(err)) {
        await loadDelivery({ silent: true });
        setConnectError(extractRouteErrorMessage(err, 'Batch is paused for an emergency.'));
      } else {
        setConnectError(extractRouteErrorMessage(err, 'Unable to mark arrival at restaurant.'));
      }
    } finally {
      setConnectBusy(false);
    }
  };

  const handleVerifyPickup = async (e) => {
    e.preventDefault();
    const activeVersion = route?.route_version ?? delivery?.batch_summary?.route_version ?? null;
    const currentRouteStop = deriveRouteStops(route).currentStop;
    const targetSeq = currentRouteStop?.seq ?? 1;
    if (!delivery || activeVersion === null || connectBusy || staleRefreshFailed || isBatchPausedEmergency(route)) return;
    if (!isFourDigitCode(pickupCode)) {
      setConnectError('Enter the 4-digit numeric pickup code.');
      return;
    }
    setConnectBusy(true);
    setConnectError('');
    try {
      const res = await riderService.verifyPickup(targetSeq, {
        orderId: currentRouteStop?.order_id ?? delivery.order_id,
        pickupCode,
        expectedRouteVersion: activeVersion,
      });
      setPickupCode('');
      if (res?.route) setRoute(res.route);
      await loadDelivery({ silent: true });
      setConnectToast('Pickup verified! Order is now out for delivery.');
      window.dispatchEvent(new Event('salo:riderUpdated'));
    } catch (err) {
      if (isRouteVersionChangedError(err)) {
        await handleStaleRouteRecovery();
      } else if (isBatchPausedEmergencyError(err)) {
        await loadDelivery({ silent: true });
        setConnectError(extractRouteErrorMessage(err, 'Batch is paused for an emergency.'));
      } else {
        setConnectError(extractRouteErrorMessage(err, 'Unable to verify pickup code.'));
      }
    } finally {
      setConnectBusy(false);
    }
  };

  const handleVerifyDeliveryPin = async (e) => {
    e.preventDefault();
    const activeVersion = route?.route_version ?? delivery?.batch_summary?.route_version ?? null;
    if (!delivery || activeVersion === null || connectBusy || staleRefreshFailed || isBatchPausedEmergency(route)) return;
    if (!isFourDigitCode(deliveryPin)) {
      setConnectError('Enter the 4-digit numeric delivery PIN.');
      return;
    }
    setConnectBusy(true);
    setConnectError('');
    try {
      const res = await riderService.verifyDeliveryPin(delivery.order_id, {
        deliveryPin,
        expectedRouteVersion: activeVersion,
      });
      setDeliveryPin('');
      if (res?.route) setRoute(res.route);
      await loadDelivery({ silent: true });
      setConnectToast('Delivery PIN verified! Complete proof of delivery below.');
      window.dispatchEvent(new Event('salo:riderUpdated'));
    } catch (err) {
      if (isRouteVersionChangedError(err)) {
        await handleStaleRouteRecovery();
      } else if (isBatchPausedEmergencyError(err)) {
        await loadDelivery({ silent: true });
        setConnectError(extractRouteErrorMessage(err, 'Batch is paused for an emergency.'));
      } else {
        setConnectError(extractRouteErrorMessage(err, 'Unable to verify delivery PIN.'));
      }
    } finally {
      setConnectBusy(false);
    }
  };

  const submitDeliveryWithPhoto = async (photoFile) => {
    if (!delivery || deliverBusy || !photoFile || isBatchPausedEmergency(route)) return;
    if (delivery.requires_cod_collection && !codConfirmed) {
      setConnectError(`Confirm exact cash collection of ${formatPeso(delivery.amount_to_collect)} first.`);
      return;
    }

    setDeliverBusy(true);
    setConnectError('');
    try {
      const collected = delivery.requires_cod_collection ? delivery.amount_to_collect : null;
      const activeVersion = route?.route_version ?? delivery?.batch_summary?.route_version ?? null;
      await riderService.markDelivered(delivery.order_id, collected, {
        proofPhoto: photoFile,
        recipientName: delivery.customer_name || undefined,
        expectedRouteVersion: activeVersion,
      });
      setProofPhoto(null);
      setProofPreviewUrl('');
      setProofCapturedAt('');
      setCodConfirmed(false);
      await loadDelivery({ silent: true });
      setConnectToast('Delivery completed with live photo proof!');
      skipNextRiderUpdatedRef.current = true;
      window.dispatchEvent(new Event('salo:riderUpdated'));
    } catch (err) {
      if (isRouteVersionChangedError(err)) {
        await handleStaleRouteRecovery();
      } else if (isBatchPausedEmergencyError(err)) {
        await loadDelivery({ silent: true });
        setConnectError(extractRouteErrorMessage(err, 'Batch is paused for an emergency.'));
      } else {
        setConnectError(extractRouteErrorMessage(err, 'Unable to mark order delivered.'));
      }
    } finally {
      setDeliverBusy(false);
    }
  };

  const handleCameraCapture = async (_docId, payload) => {
    if (!payload?.dataUrl) return;
    try {
      const res = await fetch(payload.dataUrl);
      const blob = await res.blob();
      const file = new File([blob], payload.name || `delivery_proof_${Date.now()}.jpg`, {
        type: payload.type || 'image/jpeg',
      });
      setProofPhoto(file);
      setProofPreviewUrl(payload.previewUrl || payload.dataUrl);
      setProofCapturedAt(payload.uploadedAt || new Date().toISOString());

      // Automatically complete delivery once photo is captured (if COD is already confirmed or not COD)
      if (!delivery?.requires_cod_collection || codConfirmed) {
        await submitDeliveryWithPhoto(file);
      }
    } catch {
      setConnectError('Could not process captured photo. Please try again.');
    }
  };

  const handleMarkDelivered = async () => {
    if (isBatchPausedEmergency(route)) return;
    if (!proofPhoto) {
      setCameraOpen(true);
      return;
    }
    await submitDeliveryWithPhoto(proofPhoto);
  };

  const mapState = useMemo(
    () => buildRiderMapState({
      delivery,
      riderLocation,
      simulatedPosition: simulation.isSimulating || simulation.hasCompletedSimulation ? simulation.simulatedPosition : null,
    }),
    [delivery, riderLocation, simulation.isSimulating, simulation.hasCompletedSimulation, simulation.simulatedPosition],
  );

  if (loading) {
    return (
      <div className="rider-map-page">
        <GlobalStateView state="loading" title="Loading delivery map..." />
      </div>
    );
  }

  if (error) {
    return (
      <div className="rider-map-page">
        <GlobalStateView
          state="error"
          title="Could not load delivery map"
          description={error}
          onRetry={loadDelivery}
        />
      </div>
    );
  }

  if (!delivery) {
    return (
      <div className="rider-map-page">
        <div className="rider-map-empty-shell">
          <div className="rider-map-viewport">
            <SharedMap
              center={mapState.center}
              zoom={mapState.riderMarker ? 15 : 12}
              height="100%"
              markers={mapState.markers}
              showCoordsChip={Boolean(mapState.riderMarker)}
              ariaLabel="Rider live location map"
            />
          </div>
          <div className="rider-map-empty-copy">
            <h2>No active delivery</h2>
            <p>
              {mapState.riderMarker
                ? 'Showing your live GPS position. Accept a delivery to view pickup and drop-off details here.'
                : 'Accept an available delivery to view pickup and drop-off details here.'}
            </p>
            {(gpsError || syncError) && (
              <p role="alert" style={{ color: 'var(--status-error-text, #c62828)' }}>
                {gpsError || syncError}
              </p>
            )}
            <Link to="/rider/deliveries">
              <Button variant="primary" size="sm">View available deliveries</Button>
            </Link>
          </div>
        </div>
      </div>
    );
  }

  const orderStatus = delivery.order_status;
  const isPickedUp = delivery.delivery_status === 'picked_up';
  const isArrived = orderStatus === 'arrived';
  const isCustomerReached = orderStatus === 'customer_reached';
  const isCancelled = orderStatus === 'cancelled';
  const isDelivered = orderStatus === 'delivered';
  const pendingCall = delivery.pending_call;
  const callAttempts = Number(delivery.call_attempts ?? 0);
  const maxStrikes = Number(delivery.max_strikes ?? 3);

  const badgeMeta = isCancelled
    ? { variant: 'error', label: 'Cancelled' }
    : isDelivered
      ? { variant: 'success', label: 'Delivered' }
      : isCustomerReached
        ? { variant: 'success', label: 'Customer reached' }
        : isArrived
          ? { variant: 'info', label: 'Arrived' }
          : isPickedUp
            ? { variant: 'info', label: 'Out for delivery' }
            : { variant: 'warning', label: 'Heading to pickup' };

  const isPausedEmergency = isBatchPausedEmergency(route);

  const callButtonDisabled =
    !isArrived ||
    connectBusy ||
    isPausedEmergency ||
    Boolean(pendingCall) ||
    cooldownSecondsLeft > 0 ||
    callAttempts >= maxStrikes;

  const callButtonLabel = !isArrived
    ? 'Call customer (Arrive first)'
    : pendingCall
      ? `Calling (${pendingSecondsLeft}s)…`
      : cooldownSecondsLeft > 0
        ? `Retry in ${cooldownSecondsLeft}s`
        : callAttempts >= maxStrikes
          ? 'Max strikes reached'
          : 'Call customer';

  return (
    <div className="rider-map-page">
      <div className="rider-map-workspace">
        <div className="rider-map-layout">
          <aside className="rider-map-sidebar">
            <Card className="rider-map-detail-card">
              <CardBody className="rider-map-detail-body">
                <div className="rider-map-detail-header">
                  <div className="rider-map-header-left">
                    <Link
                      to="/rider/deliveries/active"
                      className="rider-map-back-button"
                      aria-label="Back to active delivery"
                    >
                      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                        <polyline points="15 18 9 12 15 6" />
                      </svg>
                    </Link>
                    <div className="rider-map-header-titles">
                      <p className="rider-map-title-label">Active Delivery</p>
                      <h2>{delivery.order_reference || `Order #${delivery.order_id}`}</h2>
                    </div>
                  </div>
                  <div style={{ display: 'flex', alignItems: 'center', gap: '6px' }}>
                    <ReverbStatusBadge />
                    <Badge variant={badgeMeta.variant} size="sm">
                      {badgeMeta.label}
                    </Badge>
                  </div>
                </div>

                <div className="rider-map-status-banner">
                  <span className="rider-map-subtitle">
                    {routeSummary
                      ? `Est. route: ${routeSummary.distanceText} · ${routeSummary.durationText}`
                      : mapState.riderMarker
                        ? `Live GPS (${mapState.riderMarker.subtitle})`
                        : permissionState === 'denied'
                          ? 'GPS permission denied'
                          : 'Waiting for GPS fix'}
                  </span>
                  {lastSyncedAt && (
                    <span className="rider-map-timestamp">
                      Synced {formatDateTimeManila(lastSyncedAt)}
                    </span>
                  )}
                </div>

                {(gpsError || syncError || connectError) && (
                  <div className="rider-map-error" role="alert" style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
                    <span>{connectError || gpsError || syncError}</span>
                    {staleRefreshFailed && (
                      <Button variant="secondary" size="sm" disabled={connectBusy || deliverBusy} onClick={() => loadDelivery()}>
                        Refresh Route
                      </Button>
                    )}
                  </div>
                )}

                {connectToast && (
                  <div className="rider-connect-toast" role="status">
                    {connectToast}
                  </div>
                )}

                {isPausedEmergency && (
                  <div role="alert" style={{ fontSize: 'var(--font-size-xs)', padding: '8px 10px', borderRadius: 'var(--radius-sm)', background: 'var(--status-error-bg, #ffebee)', color: 'var(--status-error-text, #c62828)', border: '1px solid var(--status-error-text, #c62828)' }}>
                    <strong>Batch paused for emergency:</strong> Route actions are paused and your status is temporarily unavailable while support coordinates assistance.
                  </div>
                )}

                {route?.origin_gps_stale && (
                  <div className="rider-map-warning" role="status" style={{ fontSize: 'var(--font-size-xs)', padding: '8px 10px', borderRadius: 'var(--radius-sm)', background: 'var(--status-warning-bg, #fff8e1)', color: 'var(--status-warning-text, #795548)' }}>
                    <strong>GPS signal stale (&gt;120s):</strong> Live origin and ETAs are paused until GPS updates.
                  </div>
                )}

                {deriveRouteStops(route).isDestinationApproximate && (
                  <div className="rider-map-warning" role="status" style={{ fontSize: 'var(--font-size-xs)', padding: '8px 10px', borderRadius: 'var(--radius-sm)', background: 'var(--status-warning-bg, #fff8e1)', color: 'var(--status-warning-text, #795548)' }}>
                    <strong>Approximate destination pin:</strong> Prioritize the customer&apos;s written address.
                  </div>
                )}

                {isCancelled && (
                  <div className="rider-connect-cancelled-banner" role="alert">
                    <strong>Customer unreachable</strong>
                    <span>This order was cancelled after maximum contact attempts. You are now available for new deliveries.</span>
                    <Link to="/rider/deliveries" style={{ marginTop: 6 }}>
                      <Button variant="primary" size="sm" fullWidth>Back to available deliveries</Button>
                    </Link>
                  </div>
                )}

                <div className="rider-map-finance-grid">
                  <div className="rider-map-finance-box is-cod">
                    <span>{delivery.requires_cod_collection ? 'Collect COD' : 'Payment'}</span>
                    <strong>
                      {delivery.requires_cod_collection
                        ? formatPeso(delivery.amount_to_collect)
                        : 'No COD'}
                    </strong>
                  </div>
                  <div className="rider-map-finance-box is-earnings">
                    <span>Order Total</span>
                    <strong>{formatPeso(delivery.order_total)}</strong>
                  </div>
                </div>

                {(isArrived || isCustomerReached) && (
                  <div className="rider-connect-panel">
                    <div className="rider-connect-panel-row">
                      <span>Status</span>
                      <strong>{isCustomerReached ? 'Customer reached' : 'Arrived at drop-off'}</strong>
                    </div>
                    <div className="rider-connect-panel-row">
                      <span>Customer phone</span>
                      <strong>{delivery.customer_phone || 'N/A'}</strong>
                    </div>
                    <div className="rider-connect-panel-row">
                      <span>Strikes</span>
                      <strong>{callAttempts} / {maxStrikes}</strong>
                    </div>

                    {pendingCall && (
                      <div className="rider-connect-pending-box" role="status">
                        <div className="rider-connect-pending-head">
                          <strong>Calling customer</strong>
                          <span className="rider-connect-countdown">{pendingSecondsLeft}s</span>
                        </div>
                        <p>{delivery.customer_phone || 'In-app call request'}</p>
                        <small>Waiting for customer response…</small>
                      </div>
                    )}

                    {isArrived && callAttempts >= maxStrikes && cancelWaitSecondsLeft > 0 && (
                      <div className="rider-connect-wait-box" role="status">
                        Waiting period: cancellation available in {formatMinutesSeconds(cancelWaitSecondsLeft)}
                      </div>
                    )}

                    {activeWaitRequest?.status === 'pending' && waitRequestSecondsLeft > 0 && (
                      <div className="rider-connect-wait-box" role="status">
                        <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 6 }}>
                          <strong>Customer requested 5 min wait</strong>
                          <span>{formatMinutesSeconds(waitRequestSecondsLeft)}</span>
                        </div>
                        <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 6 }}>
                          <Button variant="outline" size="sm" disabled={waitBusy} onClick={() => handleRespondWaitingRequest('decline')}>
                            Decline
                          </Button>
                          <Button variant="primary" size="sm" disabled={waitBusy} onClick={() => handleRespondWaitingRequest('accept')}>
                            Accept
                          </Button>
                        </div>
                      </div>
                    )}

                    {activeWaitRequest?.status === 'accepted' && waitRequestSecondsLeft > 0 && (
                      <div className="rider-connect-wait-box" role="status">
                        Waiting for customer: {formatMinutesSeconds(waitRequestSecondsLeft)} remaining
                      </div>
                    )}

                    {isCustomerReached && (
                      <div className="rider-connect-deliver-box">
                        {delivery.requires_cod_collection && (
                          <label className="rider-connect-cod-check">
                            <input
                              type="checkbox"
                              checked={codConfirmed}
                              onChange={(e) => setCodConfirmed(e.target.checked)}
                              disabled={deliverBusy}
                            />
                            <span>Collected exact COD ({formatPeso(delivery.amount_to_collect)})</span>
                          </label>
                        )}
                        {proofPreviewUrl && (
                          <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                            <img
                              src={proofPreviewUrl}
                              alt="Captured delivery proof"
                              style={{ width: 52, height: 52, objectFit: 'cover', borderRadius: 8, border: '1px solid var(--border-primary)' }}
                            />
                            <div style={{ display: 'flex', flexDirection: 'column', gap: 2, fontSize: '0.75rem' }}>
                              <strong style={{ color: 'var(--status-success-text, #15803d)' }}>Live photo captured</strong>
                              {proofCapturedAt && <span>{formatDateTimeManila(proofCapturedAt)}</span>}
                            </div>
                          </div>
                        )}
                        <Button
                          variant="secondary"
                          size="sm"
                          fullWidth
                          disabled={deliverBusy || isPausedEmergency || (delivery.requires_cod_collection && !codConfirmed)}
                          onClick={() => setCameraOpen(true)}
                        >
                          {deliverBusy
                            ? 'Completing delivery…'
                            : proofPhoto
                              ? 'Retake live photo'
                              : 'Take live photo & deliver'}
                        </Button>
                        {proofPhoto && (
                          <Button
                            variant="primary"
                            fullWidth
                            onClick={handleMarkDelivered}
                            disabled={deliverBusy || isPausedEmergency || (delivery.requires_cod_collection && !codConfirmed)}
                          >
                            {deliverBusy ? 'Completing delivery…' : 'Mark delivered'}
                          </Button>
                        )}
                      </div>
                    )}
                  </div>
                )}

                <div className="rider-map-actions">
                  {deriveRouteStops(route).totalStops > 2 && (
                    <div style={{ width: '100%', fontSize: 'var(--font-size-xs)', color: 'var(--text-muted)', marginBottom: 4 }}>
                      Multi-stop route: Step {deriveRouteStops(route).activeStopIndex ?? 1} of {deriveRouteStops(route).totalStops} (Stop #{deriveRouteStops(route).currentStopSeq ?? 1})
                    </div>
                  )}
                  {delivery.delivery_status === 'accepted' && !deriveRouteStops(route).isPickupArrived && (
                    <Button
                      variant="primary"
                      size="sm"
                      fullWidth
                      disabled={connectBusy || staleRefreshFailed || isPausedEmergency}
                      onClick={handleArrivePickup}
                    >
                      {connectBusy ? 'Updating…' : 'Arrive at restaurant'}
                    </Button>
                  )}

                  {delivery.delivery_status === 'accepted' && deriveRouteStops(route).isPickupArrived && (
                    <form onSubmit={handleVerifyPickup} style={{ width: '100%', display: 'flex', flexDirection: 'column', gap: 6 }}>
                      <input
                        type="text"
                        inputMode="numeric"
                        autoComplete="one-time-code"
                        maxLength={4}
                        pattern="\d{4}"
                        value={pickupCode}
                        disabled={connectBusy || staleRefreshFailed || isPausedEmergency}
                        onChange={(e) => setPickupCode(sanitizeFourDigitInput(e.target.value))}
                        placeholder="4-digit pickup code"
                        style={{ padding: '8px 10px', textAlign: 'center', letterSpacing: '0.25em', borderRadius: 'var(--radius-sm)', border: '1px solid var(--border-primary)' }}
                      />
                      <Button
                        type="submit"
                        variant="primary"
                        size="sm"
                        fullWidth
                        disabled={connectBusy || staleRefreshFailed || isPausedEmergency || !isFourDigitCode(pickupCode)}
                      >
                        {connectBusy ? 'Verifying…' : 'Verify pickup code'}
                      </Button>
                    </form>
                  )}

                  {isArrived && (
                    <form onSubmit={handleVerifyDeliveryPin} style={{ width: '100%', display: 'flex', flexDirection: 'column', gap: 6 }}>
                      <input
                        type="text"
                        inputMode="numeric"
                        autoComplete="one-time-code"
                        maxLength={4}
                        pattern="\d{4}"
                        value={deliveryPin}
                        disabled={connectBusy || staleRefreshFailed || isPausedEmergency}
                        onChange={(e) => setDeliveryPin(sanitizeFourDigitInput(e.target.value))}
                        placeholder="4-digit delivery PIN"
                        style={{ padding: '8px 10px', textAlign: 'center', letterSpacing: '0.25em', borderRadius: 'var(--radius-sm)', border: '1px solid var(--border-primary)' }}
                      />
                      <Button
                        type="submit"
                        variant="primary"
                        size="sm"
                        fullWidth
                        disabled={connectBusy || staleRefreshFailed || isPausedEmergency || !isFourDigitCode(deliveryPin)}
                      >
                        {connectBusy ? 'Verifying…' : 'Verify delivery PIN'}
                      </Button>
                    </form>
                  )}

                  {['ready', 'out_for_delivery'].includes(orderStatus) && simulation.canSimulate && (
                    <Button
                      variant="secondary"
                      size="sm"
                      fullWidth
                      disabled={connectBusy || isPausedEmergency}
                      onClick={simulation.isSimulating ? simulation.stopSimulation : simulation.startSimulation}
                    >
                      {simulation.isSimulating
                        ? `Simulating route (${Math.round(simulation.progress * 100)}%) — Stop`
                        : simulation.hasCompletedSimulation
                          ? `Replay route simulation (~${simulation.durationSec}s)`
                          : `Simulate route (~${simulation.durationSec}s)`}
                    </Button>
                  )}

                  {orderStatus === 'out_for_delivery' && !simulation.canSimulate && (
                    <Button
                      variant="secondary"
                      size="sm"
                      fullWidth
                      disabled={connectBusy || isPausedEmergency}
                      onClick={handleManualArrive}
                    >
                      {connectBusy ? 'Marking arrived…' : 'Mark arrived at drop-off'}
                    </Button>
                  )}

                  {!isCancelled && !isDelivered && !isCustomerReached && (
                    <Button
                      variant="primary"
                      size="sm"
                      fullWidth
                      disabled={callButtonDisabled}
                      onClick={handleStartCall}
                    >
                      {connectBusy ? 'Sending call…' : callButtonLabel}
                    </Button>
                  )}
                </div>

                <OrderChatPanel
                  orderId={delivery.order_id}
                  viewerRole="rider"
                  initialUnreadCount={delivery.unread_messages_count ?? 0}
                  isOrderEnded={isCancelled || isDelivered}
                />
              </CardBody>
            </Card>
          </aside>

          <section className="rider-map-canvas-column" aria-label="Delivery map">
            <div className="rider-map-viewport">
              <div className="rider-map-route-overlay">
                <div className={`rider-map-timeline-item is-pickup ${!isPickedUp ? 'is-active' : ''}`}>
                  <div className="rider-map-timeline-marker" aria-hidden="true">1</div>
                  <div className="rider-map-timeline-content">
                    <div className="rider-map-timeline-topline">
                      <span className="rider-map-timeline-label">Pickup</span>
                    </div>
                    <p className="rider-map-timeline-title">{delivery.restaurant_name}</p>
                    <p className="rider-map-timeline-address" title={delivery.pickup_address_text}>{delivery.pickup_address_text}</p>
                  </div>
                </div>

                <div className={`rider-map-timeline-item is-dropoff ${isPickedUp ? 'is-active' : ''}`}>
                  <div className="rider-map-timeline-marker" aria-hidden="true">2</div>
                  <div className="rider-map-timeline-content">
                    <div className="rider-map-timeline-topline">
                      <span className="rider-map-timeline-label">Drop-off</span>
                      {delivery.customer_phone && !isCancelled && !isDelivered && (
                        <span className="rider-map-mini-call">{delivery.customer_phone}</span>
                      )}
                    </div>
                    <p className="rider-map-timeline-title">{delivery.customer_name}</p>
                    <p className="rider-map-timeline-address" title={delivery.dropoff_address_text}>{delivery.dropoff_address_text}</p>
                    {delivery.delivery_notes && (
                      <p className="rider-map-timeline-note" title={delivery.delivery_notes}>Note: {delivery.delivery_notes}</p>
                    )}
                  </div>
                </div>
              </div>
              <SharedMap
                center={mapState.center}
                zoom={15}
                height="100%"
                markers={mapState.markers}
                route={mapState.route}
                onRouteCalculated={setRouteSummary}
                showCoordsChip={Boolean(mapState.riderMarker)}
                floatingNotice={
                  isArrived
                    ? 'Arrived at drop-off — use Call customer to reach the customer.'
                    : simulation.isSimulating
                      ? 'Visual route simulation active — arrival will trigger automatically at drop-off.'
                      : ''
                }
                ariaLabel="Active delivery map"
              />
            </div>

            {mapState.missingCoordinatesNotice && (
              <p role="note" style={{ margin: '8px 0 0', fontSize: 'var(--font-size-xs)', color: 'var(--text-secondary)' }}>
                {mapState.missingCoordinatesNotice}
              </p>
            )}
          </section>
        </div>
      </div>

      <CameraCaptureModal
        isOpen={cameraOpen}
        onClose={() => setCameraOpen(false)}
        onCapture={handleCameraCapture}
        docConfig={{
          id: 'delivery_proof',
          title: 'Live Proof of Delivery',
          description: 'Take a live photo at handoff. Timestamp is recorded automatically for admin review.',
        }}
      />
    </div>
  );
}
