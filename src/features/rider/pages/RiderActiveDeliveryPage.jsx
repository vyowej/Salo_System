import { useCallback, useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import Badge from '../../../components/common/Badge';
import Button from '../../../components/common/Button';
import { Card, CardBody } from '../../../components/common/Card';
import { StateView as GlobalStateView } from '../../../components/feedback';
import PageHeader from '../components/PageHeader';
import riderService from '../../../services/riderService';
import {
  EMERGENCY_TYPES,
  deriveRouteStops,
  extractRouteErrorMessage,
  isBatchPausedEmergency,
  isBatchPausedEmergencyError,
  isFourDigitCode,
  isRouteVersionChangedError,
  isUnbatchEligible,
  sanitizeFourDigitInput,
  validateEmergencyPayload,
} from '../utils/riderRouteState';
import { formatDateTimeManila, formatPeso } from '../../../utils/format';

export default function RiderActiveDeliveryPage() {
  const [route, setRoute] = useState(null);
  const [delivery, setDelivery] = useState(null);
  const [loading, setLoading] = useState(true);
  const [submitting, setSubmitting] = useState(false);

  const [pickupCode, setPickupCode] = useState('');
  const [deliveryPin, setDeliveryPin] = useState('');

  const [codConfirmed, setCodConfirmed] = useState(false);
  const [recipientName, setRecipientName] = useState('');
  const [podNotes, setPodNotes] = useState('');
  const [proofPhoto, setProofPhoto] = useState(null);

  const [showFailPanel, setShowFailPanel] = useState(false);
  const [failureReason, setFailureReason] = useState('');
  const [failNotes, setFailNotes] = useState('');
  const [confirmUnbatchSeq, setConfirmUnbatchSeq] = useState(null);
  const [unbatchNotes, setUnbatchNotes] = useState('');
  const [showEmergencyPanel, setShowEmergencyPanel] = useState(false);
  const [emergencyType, setEmergencyType] = useState('breakdown');
  const [emergencyNotes, setEmergencyNotes] = useState('');
  const [confirmEmergency, setConfirmEmergency] = useState(false);

  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [staleRefreshFailed, setStaleRefreshFailed] = useState(false);

  const requestSeqRef = useRef(0);

  const loadCurrent = useCallback(async ({ silent = false } = {}) => {
    const reqId = ++requestSeqRef.current;
    if (!silent) {
      setLoading(true);
    }
    setError('');

    try {
      const [currentRoute, currentDelivery] = await Promise.all([
        riderService.getCurrentRoute(),
        riderService.getCurrentDelivery(),
      ]);

      if (reqId !== requestSeqRef.current) return true;

      setRoute(currentRoute);
      setDelivery(currentDelivery);
      setStaleRefreshFailed(false);
      setCodConfirmed(false);
      setRecipientName(currentDelivery?.customer_name || '');
      setPodNotes('');
      setProofPhoto(null);
      setShowFailPanel(false);
      setFailureReason('');
      setFailNotes('');
      return true;
    } catch (err) {
      if (reqId !== requestSeqRef.current) return false;
      setError(extractRouteErrorMessage(err, 'Unable to load current route.'));
      return false;
    } finally {
      if (reqId === requestSeqRef.current && !silent) {
        setLoading(false);
      }
    }
  }, []);

  useEffect(() => {
    loadCurrent();
    const handleRefresh = () => loadCurrent({ silent: true });
    window.addEventListener('salo:riderUpdated', handleRefresh);
    window.addEventListener('focus', handleRefresh);
    return () => {
      window.removeEventListener('salo:riderUpdated', handleRefresh);
      window.removeEventListener('focus', handleRefresh);
    };
  }, [loadCurrent]);

  const {
    stops,
    totalStops,
    activeStopIndex,
    currentStop,
    currentStopSeq,
    routeVersion,
    isCustomerReached,
    isDestinationApproximate,
    isOriginGpsStale,
  } = deriveRouteStops(route);

  const handleStaleRouteRecovery = useCallback(async () => {
    setPickupCode('');
    setDeliveryPin('');
    setConfirmUnbatchSeq(null);
    const refreshed = await loadCurrent({ silent: true });
    if (refreshed) {
      setStaleRefreshFailed(false);
      setError('Route was updated on the server. Your view has been refreshed — please continue from the current stop.');
    } else {
      setStaleRefreshFailed(true);
      setError('Route version is stale and refreshing the latest route failed. Tap Refresh Route before continuing.');
    }
  }, [loadCurrent]);

  const handleArriveStop = async (seq, stopType) => {
    if (!route || routeVersion === null || actionBlocked) return;
    setSubmitting(true);
    setError('');
    setNotice('');
    try {
      const result = await riderService.arriveAtStop(seq, routeVersion);
      if (result?.route) {
        setRoute(result.route);
      } else {
        await loadCurrent({ silent: true });
      }
      setNotice(
        stopType === 'PICKUP'
          ? 'Arrival at restaurant confirmed. Ask staff for the 4-digit pickup code.'
          : 'Arrival at customer drop-off confirmed. Ask the customer for their 4-digit delivery PIN.',
      );
      window.dispatchEvent(new Event('salo:riderUpdated'));
    } catch (err) {
      if (isRouteVersionChangedError(err)) {
        await handleStaleRouteRecovery();
      } else {
        setError(extractRouteErrorMessage(err, 'Unable to mark arrival at stop.'));
      }
    } finally {
      setSubmitting(false);
    }
  };

  const handleVerifyPickup = async (e) => {
    e.preventDefault();
    if (!route || !currentStop || currentStop.stop_type !== 'PICKUP' || routeVersion === null || actionBlocked) return;
    if (!isFourDigitCode(pickupCode)) {
      setError('Enter the 4-digit numeric pickup code from the restaurant.');
      return;
    }

    setSubmitting(true);
    setError('');
    setNotice('');
    try {
      const result = await riderService.verifyPickup(currentStop.seq, {
        orderId: currentStop.order_id,
        pickupCode,
        expectedRouteVersion: routeVersion,
      });
      setPickupCode('');
      setConfirmUnbatchSeq(null);
      if (result?.route) {
        setRoute(result.route);
      }
      await loadCurrent({ silent: true });
      setNotice('Pickup verified! Proceeding to the next stop in your route.');
      window.dispatchEvent(new Event('salo:riderUpdated'));
    } catch (err) {
      if (isRouteVersionChangedError(err)) {
        await handleStaleRouteRecovery();
      } else {
        setError(extractRouteErrorMessage(err, 'Unable to verify pickup code.'));
      }
    } finally {
      setSubmitting(false);
    }
  };

  const handleUnbatchDelayed = async (stop) => {
    if (!route || !stop || routeVersion === null || actionBlocked) return;
    setSubmitting(true);
    setError('');
    setNotice('');
    try {
      const result = await riderService.unbatchDelayed(stop.seq, {
        orderId: stop.order_id,
        expectedRouteVersion: routeVersion,
        notes: unbatchNotes.trim(),
      });
      setConfirmUnbatchSeq(null);
      setUnbatchNotes('');
      setPickupCode('');
      if (result?.route) {
        setRoute(result.route);
      }
      await loadCurrent({ silent: true });
      setNotice(`Delayed order ${stop.order_reference || `#${stop.order_id}`} detached. Continue to your remaining stops.`);
      window.dispatchEvent(new Event('salo:riderUpdated'));
    } catch (err) {
      if (isRouteVersionChangedError(err)) {
        await handleStaleRouteRecovery();
      } else {
        setError(extractRouteErrorMessage(err, 'Unable to unbatch delayed order.'));
      }
    } finally {
      setSubmitting(false);
    }
  };

  const handleVerifyDeliveryPin = async (e) => {
    e.preventDefault();
    if (!route || !currentStop || currentStop.stop_type !== 'DROPOFF' || routeVersion === null || actionBlocked) return;
    if (!isFourDigitCode(deliveryPin)) {
      setError('Enter the 4-digit numeric delivery PIN from the customer.');
      return;
    }

    setSubmitting(true);
    setError('');
    setNotice('');
    try {
      const result = await riderService.verifyDeliveryPin(currentStop.order_id, {
        deliveryPin,
        expectedRouteVersion: routeVersion,
      });
      setDeliveryPin('');
      if (result?.route) {
        setRoute(result.route);
      }
      await loadCurrent({ silent: true });
      setNotice('Delivery PIN verified! Complete proof of delivery and cash collection below.');
      window.dispatchEvent(new Event('salo:riderUpdated'));
    } catch (err) {
      if (isRouteVersionChangedError(err)) {
        await handleStaleRouteRecovery();
      } else {
        setError(extractRouteErrorMessage(err, 'Unable to verify delivery PIN.'));
      }
    } finally {
      setSubmitting(false);
    }
  };

  const handleDelivered = async () => {
    const activeOrderId = currentStop?.order_id ?? delivery?.order_id;
    if (!activeOrderId || actionBlocked || !isCustomerReached) return;
    if (delivery?.requires_cod_collection && !codConfirmed) {
      setError(`Confirm exact cash collection of ${formatPeso(delivery.amount_to_collect)} before marking delivered.`);
      return;
    }

    setSubmitting(true);
    setError('');
    setNotice('');
    try {
      const collected = delivery?.requires_cod_collection ? delivery.amount_to_collect : null;
      await riderService.markDelivered(activeOrderId, collected, {
        recipientName: recipientName.trim(),
        deliveryNotes: podNotes.trim(),
        proofPhoto,
        expectedRouteVersion: routeVersion,
      });
      setProofPhoto(null);
      setRecipientName('');
      setPodNotes('');
      setCodConfirmed(false);
      await loadCurrent({ silent: true });
      setNotice('Delivery completed!');
      window.dispatchEvent(new Event('salo:riderUpdated'));
    } catch (err) {
      if (isRouteVersionChangedError(err)) {
        await handleStaleRouteRecovery();
      } else {
        setError(extractRouteErrorMessage(err, 'Unable to mark delivery as delivered.'));
      }
    } finally {
      setSubmitting(false);
    }
  };

  const handleReportFailed = async (e) => {
    e.preventDefault();
    const activeOrderId = currentStop?.order_id ?? delivery?.order_id;
    if (!activeOrderId || submitting) return;
    if (failureReason.trim().length < 5) {
      setError('Provide a failure reason (at least 5 characters).');
      return;
    }

    setSubmitting(true);
    setError('');
    setNotice('');
    try {
      await riderService.markFailed(
        activeOrderId,
        failureReason.trim(),
        failNotes.trim(),
        routeVersion,
      );
      setShowFailPanel(false);
      setFailureReason('');
      setFailNotes('');
      await loadCurrent({ silent: true });
      setNotice('Delivery marked as failed and escalated to operations.');
      window.dispatchEvent(new Event('salo:riderUpdated'));
    } catch (err) {
      if (isRouteVersionChangedError(err)) {
        await handleStaleRouteRecovery();
      } else {
        setError(extractRouteErrorMessage(err, 'Unable to report failed delivery.'));
      }
    } finally {
      setSubmitting(false);
    }
  };

  if (loading) {
    return (
      <div className="rider-page-shell">
        <PageHeader title="Active delivery" subtitle="Follow the system-planned stop sequence." eyebrow="Route Runner" />
        <GlobalStateView state="loading" title="Loading current route..." />
      </div>
    );
  }

  if (!route && !delivery) {
    return (
      <div className="rider-page-shell">
        <PageHeader title="Active delivery" subtitle="Follow the system-planned stop sequence." eyebrow="Route Runner" />
        {error && <p role="alert" style={{ color: 'var(--status-error-text)' }}>{error}</p>}
        <GlobalStateView
          state="empty"
          title="No active route"
          description="Accept a ready order from Available deliveries to start a route."
          action={
            <Link to="/rider/deliveries">
              <Button variant="primary" size="sm">View available deliveries</Button>
            </Link>
          }
        />
      </div>
    );
  }

  const isPausedEmergency = isBatchPausedEmergency(route);
  const orderId = currentStop?.order_id ?? delivery?.order_id;
  const orderRef = currentStop?.order_reference ?? delivery?.order_reference ?? `#${orderId}`;
  const actionBlocked = submitting || staleRefreshFailed || isPausedEmergency;
  const isDelivered = delivery?.delivery_status === 'delivered';
  const isFailed = delivery?.delivery_status === 'failed';
  const canFail = Boolean(route) && !isDelivered && !isFailed && !isPausedEmergency;
  const canReportEmergency = Boolean(route?.batch_id) && !isDelivered && !isFailed && !isPausedEmergency;

  const getOptionalCurrentCoords = () =>
    new Promise((resolve) => {
      if (typeof navigator === 'undefined' || !navigator.geolocation) {
        resolve(null);
        return;
      }
      navigator.geolocation.getCurrentPosition(
        (pos) => {
          const lat = pos?.coords?.latitude;
          const lng = pos?.coords?.longitude;
          if (Number.isFinite(lat) && Number.isFinite(lng)) {
            resolve({ latitude: lat, longitude: lng });
          } else {
            resolve(null);
          }
        },
        () => resolve(null),
        { enableHighAccuracy: true, timeout: 3000, maximumAge: 60000 },
      );
    });

  const handleReportEmergency = async (e) => {
    e.preventDefault();
    if (!route?.batch_id || submitting || isPausedEmergency) return;

    if (!confirmEmergency) {
      setConfirmEmergency(true);
      return;
    }

    const coords = await getOptionalCurrentCoords();
    const validation = validateEmergencyPayload({
      type: emergencyType,
      notes: emergencyNotes,
      latitude: coords?.latitude ?? null,
      longitude: coords?.longitude ?? null,
    });
    if (!validation.valid) {
      setError(validation.message);
      return;
    }

    setSubmitting(true);
    setError('');
    setNotice('');
    try {
      const result = await riderService.reportBatchEmergency(route.batch_id, {
        type: emergencyType,
        notes: emergencyNotes,
        latitude: coords?.latitude ?? null,
        longitude: coords?.longitude ?? null,
      });
      setShowEmergencyPanel(false);
      setConfirmEmergency(false);
      setEmergencyNotes('');
      await loadCurrent({ silent: true });
      window.dispatchEvent(new Event('salo:riderUpdated'));
      setNotice(
        result?.already_paused
          ? 'This batch is already paused for an emergency.'
          : 'Emergency reported. Your batch is paused and your status is temporarily unavailable while support assists.',
      );
    } catch (err) {
      if (isBatchPausedEmergencyError(err)) {
        await loadCurrent({ silent: true });
      }
      setError(extractRouteErrorMessage(err, 'Unable to submit emergency report.'));
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="rider-page-shell">
      <PageHeader
        title="Active delivery"
        subtitle="Follow the system-planned stop sequence."
        eyebrow="Route Runner"
        actions={(
          <Link to="/rider/map">
            <Button variant="secondary" size="sm">Open live map</Button>
          </Link>
        )}
      />

      {error && (
        <div role="alert" style={{ marginBottom: 'var(--space-4)', padding: 'var(--space-3)', borderRadius: 'var(--radius-md)', background: 'var(--status-error-bg)', color: 'var(--status-error-text)', display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
          <span>{error}</span>
          {staleRefreshFailed && (
            <Button variant="secondary" size="sm" disabled={submitting} onClick={() => loadCurrent()}>
              Refresh Route
            </Button>
          )}
        </div>
      )}
      {notice && (
        <div role="status" style={{ marginBottom: 'var(--space-4)', padding: 'var(--space-3)', borderRadius: 'var(--radius-md)', background: 'var(--status-success-bg, #e8f5e9)', color: 'var(--status-success-text, #1b5e20)' }}>
          {notice}
        </div>
      )}

      {route && isPausedEmergency && (
        <div role="alert" style={{ marginBottom: 'var(--space-4)', padding: 'var(--space-3)', borderRadius: 'var(--radius-md)', background: 'var(--status-error-bg, #ffebee)', color: 'var(--status-error-text, #c62828)', border: '1px solid var(--status-error-text, #c62828)' }}>
          <strong>Batch paused for emergency:</strong> Normal route actions are paused and your availability is set to temporarily unavailable. Existing orders remain preserved until an administrator coordinates resolution.
        </div>
      )}

      {route && isOriginGpsStale && (
        <div role="status" style={{ marginBottom: 'var(--space-4)', padding: 'var(--space-3)', borderRadius: 'var(--radius-md)', background: 'var(--status-warning-bg, #fff8e1)', color: 'var(--status-warning-text, #795548)', border: '1px solid var(--border-primary)' }}>
          <strong>GPS signal stale (&gt;120s):</strong> Live origin and ETAs are paused until your GPS updates.
        </div>
      )}

      {route && (
        <Card style={{ marginBottom: 'var(--space-4)' }}>
          <CardBody style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: 10 }}>
            <div>
              <div style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
                <strong style={{ fontSize: 'var(--font-size-md)' }}>{orderRef}</strong>
                <Badge variant="info" size="sm">
                  Stop {activeStopIndex ?? currentStopSeq ?? 1} of {totalStops || 2}
                </Badge>
                <Badge variant="neutral" size="sm">
                  Route v{routeVersion ?? 1}
                </Badge>
              </div>
              <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--text-muted)', marginTop: 4 }}>
                Batch #{route.batch_id} · {route.zone_city?.city_name || 'Assigned zone'} · Stop Compensation: {formatPeso(currentStop?.rider_compensation ?? delivery?.rider_compensation ?? 0)}
              </div>
            </div>
            {delivery && <strong>{formatPeso(delivery.order_total)}</strong>}
          </CardBody>
        </Card>
      )}

      {route && stops.map((stop, idx) => {
        const isPickup = stop.stop_type === 'PICKUP';
        const isTerminal = ['completed', 'cancelled', 'failed'].includes(stop.stop_status);
        const isCurrent = Number(stop.seq) === currentStopSeq && !isTerminal;
        const isArrived = stop.stop_status === 'arrived' || Boolean(stop.arrived_at);
        const isStopCustomerReached = stop.order_status === 'customer_reached';
        const isStopApprox = Boolean(stop.destination_pin_is_approximate);
        const canUnbatch = isCurrent && isPickup && isArrived && isUnbatchEligible(stop, route);

        const badgeVariant =
          stop.stop_status === 'completed'
            ? 'success'
            : stop.stop_status === 'cancelled' || stop.stop_status === 'failed'
              ? 'danger'
              : isArrived
                ? 'info'
                : isCurrent
                  ? 'warning'
                  : 'neutral';

        return (
          <Card
            key={`${stop.seq}-${stop.order_id}-${stop.stop_type}`}
            style={{
              marginBottom: 'var(--space-4)',
              borderColor: isCurrent ? 'var(--accent-primary, #e65100)' : undefined,
              opacity: stop.stop_status === 'cancelled' || stop.stop_status === 'failed' ? 0.72 : 1,
            }}
          >
            <CardBody style={{ display: 'flex', flexDirection: 'column', gap: 'var(--space-3)' }}>
              <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: 8 }}>
                <div>
                  <span style={{ fontSize: 'var(--font-size-xs)', fontWeight: 700, color: 'var(--text-muted)', textTransform: 'uppercase' }}>
                    Step {idx + 1} (Stop #{stop.seq}) — {isPickup ? 'Restaurant Pickup' : 'Customer Drop-off'} · {stop.order_reference || `#${stop.order_id}`}
                  </span>
                  <h3 style={{ margin: '2px 0 0', fontSize: 'var(--font-size-md)' }}>{stop.location_name}</h3>
                </div>
                <Badge variant={badgeVariant} size="sm">
                  {stop.stop_status}
                </Badge>
              </div>

              {!isPickup && (isStopApprox || (isCurrent && isDestinationApproximate)) && (
                <div role="status" style={{ padding: 'var(--space-2) var(--space-3)', borderRadius: 'var(--radius-sm)', background: 'var(--status-warning-bg, #fff8e1)', color: 'var(--status-warning-text, #795548)', fontSize: 'var(--font-size-xs)' }}>
                  <strong>Approximate map pin:</strong> Original address coordinates are unavailable. Rely on the written address below.
                </div>
              )}

              <p style={{ margin: 0, fontSize: 'var(--font-size-sm)', color: 'var(--text-secondary)', fontWeight: isPickup ? 400 : 500 }}>
                {stop.address_text}
              </p>
              {!isPickup && isCurrent && delivery?.order_id === stop.order_id && delivery?.customer_phone && (
                <p style={{ margin: 0, fontSize: 'var(--font-size-xs)', color: 'var(--text-muted)' }}>
                  Phone: {delivery.customer_phone}
                </p>
              )}
              {!isPickup && stop.delivery_notes && (
                <p style={{ margin: 0, fontSize: 'var(--font-size-xs)', color: 'var(--text-muted)' }}>
                  Notes: {stop.delivery_notes}
                </p>
              )}

              <div style={{ display: 'flex', gap: 12, flexWrap: 'wrap', fontSize: 'var(--font-size-xs)', color: 'var(--text-muted)' }}>
                {stop.distance_meters !== null && stop.distance_meters !== undefined && (
                  <span>Est. {(stop.distance_meters / 1000).toFixed(2)} km</span>
                )}
                {stop.estimated_travel_minutes !== null && stop.estimated_travel_minutes !== undefined && (
                  <span>~{stop.estimated_travel_minutes} min travel</span>
                )}
                {stop.arrived_at && <span>Arrived: {formatDateTimeManila(stop.arrived_at)}</span>}
                {stop.completed_at && (
                  <span>{isPickup ? 'Picked up' : 'Delivered'}: {formatDateTimeManila(stop.completed_at)}</span>
                )}
              </div>

              {stop.navigation_url && isCurrent && (
                <div>
                  <a href={stop.navigation_url} target="_blank" rel="noopener noreferrer">
                    <Button variant="secondary" size="sm">
                      {isPickup
                        ? 'Navigate to Restaurant'
                        : isStopApprox
                          ? 'Search Address in Maps'
                          : 'Navigate to Customer'}
                    </Button>
                  </a>
                </div>
              )}

              {isCurrent && isPickup && !isArrived && (
                <Button
                  variant="primary"
                  size="lg"
                  fullWidth
                  disabled={actionBlocked}
                  loading={submitting}
                  onClick={() => handleArriveStop(stop.seq, 'PICKUP')}
                >
                  I&apos;ve Arrived at Restaurant
                </Button>
              )}

              {isCurrent && isPickup && isArrived && (
                <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
                  <form onSubmit={handleVerifyPickup} style={{ padding: 'var(--space-3)', borderRadius: 'var(--radius-md)', background: 'var(--surface-secondary)', border: '1px solid var(--border-primary)', display: 'flex', flexDirection: 'column', gap: 10 }}>
                    <label style={{ display: 'flex', flexDirection: 'column', gap: 6, fontSize: 'var(--font-size-sm)', fontWeight: 600 }}>
                      <span>Enter 4-digit Restaurant Pickup Code ({stop.order_reference || `#${stop.order_id}`})</span>
                      <input
                        type="text"
                        inputMode="numeric"
                        autoComplete="one-time-code"
                        maxLength={4}
                        pattern="\d{4}"
                        value={pickupCode}
                        disabled={submitting}
                        onChange={(e) => setPickupCode(sanitizeFourDigitInput(e.target.value))}
                        placeholder="e.g. 0421"
                        style={{ padding: '12px', fontSize: '1.25rem', letterSpacing: '0.35em', textAlign: 'center', borderRadius: 'var(--radius-sm)', border: '1px solid var(--border-primary)' }}
                      />
                    </label>
                    <Button
                      type="submit"
                      variant="primary"
                      size="lg"
                      fullWidth
                      disabled={actionBlocked || !isFourDigitCode(pickupCode)}
                      loading={submitting}
                    >
                      Verify Pickup Code
                    </Button>
                  </form>

                  {canUnbatch && confirmUnbatchSeq !== stop.seq && (
                    <Button
                      type="button"
                      variant="secondary"
                      size="sm"
                      disabled={actionBlocked}
                      onClick={() => setConfirmUnbatchSeq(stop.seq)}
                    >
                      Kitchen Delayed — Request Unbatch
                    </Button>
                  )}

                  {canUnbatch && confirmUnbatchSeq === stop.seq && (
                    <div style={{ padding: 'var(--space-3)', borderRadius: 'var(--radius-md)', border: '1px solid var(--status-warning-border, #f59e0b)', background: 'var(--status-warning-bg, #fffbeb)', display: 'flex', flexDirection: 'column', gap: 8 }}>
                      <div style={{ fontSize: 'var(--font-size-xs)', fontWeight: 700, color: 'var(--status-warning-text, #92400e)' }}>
                        Detach {stop.order_reference || `#${stop.order_id}`}? Over 10 minutes elapsed and you already have picked-up food on board.
                      </div>
                      <input
                        type="text"
                        value={unbatchNotes}
                        disabled={submitting}
                        onChange={(e) => setUnbatchNotes(e.target.value)}
                        placeholder="Optional note (e.g. still cooking)"
                        style={{ padding: '8px 10px', borderRadius: 'var(--radius-sm)', border: '1px solid var(--border-primary)' }}
                      />
                      <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
                        <Button
                          type="button"
                          variant="danger"
                          size="sm"
                          disabled={actionBlocked}
                          loading={submitting}
                          onClick={() => handleUnbatchDelayed(stop)}
                        >
                          Confirm Unbatch
                        </Button>
                        <Button
                          type="button"
                          variant="secondary"
                          size="sm"
                          disabled={submitting}
                          onClick={() => setConfirmUnbatchSeq(null)}
                        >
                          Keep Order
                        </Button>
                      </div>
                    </div>
                  )}
                </div>
              )}

              {isCurrent && !isPickup && !isArrived && !isStopCustomerReached && (
                <Button
                  variant="primary"
                  size="lg"
                  fullWidth
                  disabled={actionBlocked}
                  loading={submitting}
                  onClick={() => handleArriveStop(stop.seq, 'DROPOFF')}
                >
                  I&apos;ve Arrived at Customer
                </Button>
              )}

              {isCurrent && !isPickup && isArrived && !isStopCustomerReached && (
                <form onSubmit={handleVerifyDeliveryPin} style={{ padding: 'var(--space-3)', borderRadius: 'var(--radius-md)', background: 'var(--surface-secondary)', border: '1px solid var(--border-primary)', display: 'flex', flexDirection: 'column', gap: 10 }}>
                  <label style={{ display: 'flex', flexDirection: 'column', gap: 6, fontSize: 'var(--font-size-sm)', fontWeight: 600 }}>
                    <span>Enter 4-digit Customer Delivery PIN</span>
                    <input
                      type="text"
                      inputMode="numeric"
                      autoComplete="one-time-code"
                      maxLength={4}
                      pattern="\d{4}"
                      value={deliveryPin}
                      disabled={submitting}
                      onChange={(e) => setDeliveryPin(sanitizeFourDigitInput(e.target.value))}
                      placeholder="e.g. 8392"
                      style={{ padding: '12px', fontSize: '1.25rem', letterSpacing: '0.35em', textAlign: 'center', borderRadius: 'var(--radius-sm)', border: '1px solid var(--border-primary)' }}
                    />
                  </label>
                  <Button
                    type="submit"
                    variant="primary"
                    size="lg"
                    fullWidth
                    disabled={actionBlocked || !isFourDigitCode(deliveryPin)}
                    loading={submitting}
                  >
                    Verify Delivery PIN
                  </Button>
                  <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--text-muted)' }}>
                    Need to call or message the customer? <Link to="/rider/map">Open Live Map &amp; SALO Connect</Link>.
                  </div>
                </form>
              )}

              {isCurrent && !isPickup && isStopCustomerReached && (
                <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
                  <div style={{ padding: 'var(--space-3) var(--space-4)', borderRadius: 'var(--radius-md)', border: '1px solid var(--border-primary)', background: 'var(--surface-secondary)', display: 'flex', flexDirection: 'column', gap: 10 }}>
                    <div style={{ fontSize: 'var(--font-size-sm)', fontWeight: 700 }}>
                      Proof of Delivery (POD)
                    </div>
                    <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))', gap: 10 }}>
                      <label style={{ display: 'flex', flexDirection: 'column', gap: 4, fontSize: 'var(--font-size-xs)' }}>
                        <span>Recipient name</span>
                        <input
                          type="text"
                          value={recipientName}
                          disabled={submitting}
                          onChange={(e) => setRecipientName(e.target.value)}
                          placeholder="Who received the order?"
                          style={{ padding: '8px 10px', borderRadius: 'var(--radius-sm)', border: '1px solid var(--border-primary)' }}
                        />
                      </label>
                      <label style={{ display: 'flex', flexDirection: 'column', gap: 4, fontSize: 'var(--font-size-xs)' }}>
                        <span>POD photo (optional, JPG/PNG/WebP)</span>
                        <input
                          type="file"
                          accept="image/jpeg,image/png,image/webp"
                          disabled={submitting}
                          onChange={(e) => setProofPhoto(e.target.files?.[0] || null)}
                        />
                      </label>
                    </div>
                    <label style={{ display: 'flex', flexDirection: 'column', gap: 4, fontSize: 'var(--font-size-xs)' }}>
                      <span>Drop-off notes (optional)</span>
                      <textarea
                        rows={2}
                        value={podNotes}
                        disabled={submitting}
                        onChange={(e) => setPodNotes(e.target.value)}
                        placeholder="Left at reception, handed directly, etc."
                        style={{ padding: '8px 10px', borderRadius: 'var(--radius-sm)', border: '1px solid var(--border-primary)' }}
                      />
                    </label>
                  </div>

                  {delivery?.requires_cod_collection && (
                    <div style={{ padding: 'var(--space-3) var(--space-4)', borderRadius: 'var(--radius-md)', border: '1px solid var(--border-primary)', background: 'var(--surface-secondary)' }}>
                      <div style={{ fontSize: 'var(--font-size-sm)', fontWeight: 700, marginBottom: 6 }}>
                        Cash on Delivery to collect: {formatPeso(delivery.amount_to_collect)}
                      </div>
                      <label style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 'var(--font-size-xs)', cursor: 'pointer' }}>
                        <input
                          type="checkbox"
                          checked={codConfirmed}
                          disabled={submitting}
                          onChange={(e) => setCodConfirmed(e.target.checked)}
                        />
                        <span>I confirm I collected the exact amount of {formatPeso(delivery.amount_to_collect)} in cash.</span>
                      </label>
                    </div>
                  )}

                  <Button
                    variant="primary"
                    size="lg"
                    fullWidth
                    disabled={actionBlocked || (delivery?.requires_cod_collection && !codConfirmed)}
                    loading={submitting}
                    onClick={handleDelivered}
                  >
                    Complete Delivery
                  </Button>
                </div>
              )}
            </CardBody>
          </Card>
        );
      })}

      {delivery?.items?.length > 0 && (
        <Card style={{ marginBottom: 'var(--space-4)' }}>
          <CardBody>
            <h3 style={{ margin: '0 0 8px', fontSize: 'var(--font-size-sm)' }}>Order Items</h3>
            <ul style={{ margin: 0, paddingLeft: 18, fontSize: 'var(--font-size-xs)', color: 'var(--text-secondary)' }}>
              {delivery.items.map((item) => (
                <li key={item.order_item_id}>
                  {item.quantity}× {item.item_name} — {formatPeso(item.line_total)}
                </li>
              ))}
            </ul>
          </CardBody>
        </Card>
      )}

      {showFailPanel && canFail && (
        <Card style={{ marginBottom: 'var(--space-4)' }}>
          <CardBody>
            <form onSubmit={handleReportFailed} style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
              <div style={{ fontSize: 'var(--font-size-sm)', fontWeight: 700 }}>Report Failed Delivery</div>
              <label style={{ display: 'flex', flexDirection: 'column', gap: 4, fontSize: 'var(--font-size-xs)' }}>
                <span>Failure reason *</span>
                <input
                  type="text"
                  required
                  minLength={5}
                  maxLength={255}
                  value={failureReason}
                  disabled={submitting}
                  onChange={(e) => setFailureReason(e.target.value)}
                  placeholder="e.g. Customer unreachable after 3 calls, invalid address"
                  style={{ padding: '8px 10px', borderRadius: 'var(--radius-sm)', border: '1px solid var(--border-primary)' }}
                />
              </label>
              <label style={{ display: 'flex', flexDirection: 'column', gap: 4, fontSize: 'var(--font-size-xs)' }}>
                <span>Additional notes (optional)</span>
                <textarea
                  rows={2}
                  value={failNotes}
                  disabled={submitting}
                  onChange={(e) => setFailNotes(e.target.value)}
                  style={{ padding: '8px 10px', borderRadius: 'var(--radius-sm)', border: '1px solid var(--border-primary)' }}
                />
              </label>
              <div style={{ display: 'flex', gap: 8 }}>
                <Button type="submit" variant="danger" size="sm" disabled={submitting} loading={submitting}>
                  Confirm Failed Delivery
                </Button>
                <Button type="button" variant="ghost" size="sm" disabled={submitting} onClick={() => setShowFailPanel(false)}>
                  Cancel
                </Button>
              </div>
            </form>
          </CardBody>
        </Card>
      )}

      {showEmergencyPanel && canReportEmergency && (
        <Card style={{ marginBottom: 'var(--space-4)', borderColor: 'var(--status-error-text, #c62828)' }}>
          <CardBody>
            <form onSubmit={handleReportEmergency} style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
              <div style={{ fontSize: 'var(--font-size-sm)', fontWeight: 700 }}>Report an Emergency</div>
              <p style={{ margin: 0, fontSize: 'var(--font-size-xs)', color: 'var(--text-muted)' }}>
                Pauses your active batch, marks you temporarily unavailable, and alerts administrators. Your current orders remain preserved.
              </p>
              <label style={{ display: 'flex', flexDirection: 'column', gap: 4, fontSize: 'var(--font-size-xs)' }}>
                <span>Emergency type *</span>
                <select
                  value={emergencyType}
                  disabled={submitting}
                  onChange={(e) => {
                    setEmergencyType(e.target.value);
                    setConfirmEmergency(false);
                  }}
                  style={{ padding: '10px', minHeight: 44, borderRadius: 'var(--radius-sm)', border: '1px solid var(--border-primary)', background: 'var(--bg-surface)', color: 'var(--text-primary)' }}
                >
                  {EMERGENCY_TYPES.map((item) => (
                    <option key={item.value} value={item.value}>{item.label}</option>
                  ))}
                </select>
              </label>
              <label style={{ display: 'flex', flexDirection: 'column', gap: 4, fontSize: 'var(--font-size-xs)' }}>
                <span>Notes (optional, max 500 characters)</span>
                <textarea
                  rows={2}
                  maxLength={500}
                  value={emergencyNotes}
                  disabled={submitting}
                  onChange={(e) => {
                    setEmergencyNotes(e.target.value);
                    setConfirmEmergency(false);
                  }}
                  placeholder="Describe the situation (optional)"
                  style={{ padding: '8px 10px', borderRadius: 'var(--radius-sm)', border: '1px solid var(--border-primary)', background: 'var(--bg-surface)', color: 'var(--text-primary)' }}
                />
              </label>
              {confirmEmergency && (
                <div role="status" style={{ fontSize: 'var(--font-size-xs)', color: 'var(--status-warning-text, #795548)' }}>
                  Confirm submitting this emergency pause? Route progression will be locked until admin review.
                </div>
              )}
              <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
                <Button type="submit" variant="danger" size="sm" disabled={submitting} loading={submitting}>
                  {confirmEmergency ? 'Confirm Emergency Pause' : 'Submit Emergency'}
                </Button>
                <Button
                  type="button"
                  variant="ghost"
                  size="sm"
                  disabled={submitting}
                  onClick={() => {
                    setShowEmergencyPanel(false);
                    setConfirmEmergency(false);
                  }}
                >
                  Cancel
                </Button>
              </div>
            </form>
          </CardBody>
        </Card>
      )}

      {(canFail || canReportEmergency) && !showFailPanel && !showEmergencyPanel && (
        <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
          {canFail && (
            <Button variant="danger" size="sm" disabled={submitting} onClick={() => setShowFailPanel(true)}>
              Report Failed Delivery
            </Button>
          )}
          {canReportEmergency && (
            <Button variant="secondary" size="sm" disabled={submitting} onClick={() => setShowEmergencyPanel(true)}>
              Report an Emergency
            </Button>
          )}
        </div>
      )}

      {(isDelivered || isFailed) && (
        <Card>
          <CardBody style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
            {isDelivered && (
              <div style={{ fontSize: 'var(--font-size-sm)' }}>
                <strong>Delivery completed.</strong>{' '}
                {delivery.recipient_name ? `Received by ${delivery.recipient_name}` : ''}
              </div>
            )}
            {isFailed && (
              <div style={{ fontSize: 'var(--font-size-sm)', color: 'var(--status-error-text)' }}>
                <strong>Failed delivery:</strong> {delivery.failure_reason || 'Reported failed'}
              </div>
            )}
            <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
              {isDelivered && (
                <Link to={`/rider/deliveries/${delivery.order_id}/receipt`}>
                  <Button variant="secondary">View receipt</Button>
                </Link>
              )}
              <Link to="/rider/deliveries">
                <Button variant="primary">Find next delivery</Button>
              </Link>
            </div>
          </CardBody>
        </Card>
      )}
    </div>
  );
}
