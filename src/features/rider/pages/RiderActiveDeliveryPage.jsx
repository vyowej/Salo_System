import { useCallback, useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import Badge from '../../../components/common/Badge';
import Button from '../../../components/common/Button';
import { Card, CardBody } from '../../../components/common/Card';
import { StateView as GlobalStateView } from '../../../components/feedback';
import PageHeader from '../components/PageHeader';
import riderService from '../../../services/riderService';
import {
  deriveRouteStops,
  extractRouteErrorMessage,
  isFourDigitCode,
  isRouteVersionChangedError,
  sanitizeFourDigitInput,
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
    pickupStop,
    dropoffStop,
    currentStopSeq,
    routeVersion,
    isPickupPhase,
    isDropoffPhase,
    isPickupArrived,
    isPickupCompleted,
    isDropoffArrived,
    isCustomerReached,
    isDestinationApproximate,
    isOriginGpsStale,
  } = deriveRouteStops(route);

  const handleStaleRouteRecovery = useCallback(async () => {
    setPickupCode('');
    setDeliveryPin('');
    const refreshed = await loadCurrent({ silent: true });
    if (refreshed) {
      setStaleRefreshFailed(false);
      setError('Route was updated on the server. Your view has been refreshed — please continue from the current stop.');
    } else {
      setStaleRefreshFailed(true);
      setError('Route version is stale and refreshing the latest route failed. Tap Refresh Route before continuing.');
    }
  }, [loadCurrent]);

  const handleArriveStop = async (seq) => {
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
        seq === 1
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
    if (!route || !pickupStop || routeVersion === null || actionBlocked) return;
    if (!isFourDigitCode(pickupCode)) {
      setError('Enter the 4-digit numeric pickup code from the restaurant.');
      return;
    }

    setSubmitting(true);
    setError('');
    setNotice('');
    try {
      const result = await riderService.verifyPickup(1, {
        orderId: pickupStop.order_id,
        pickupCode,
        expectedRouteVersion: routeVersion,
      });
      setPickupCode('');
      if (result?.route) {
        setRoute(result.route);
      }
      await loadCurrent({ silent: true });
      setNotice('Pickup verified! Order is now out for delivery — proceed to customer drop-off.');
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

  const handleVerifyDeliveryPin = async (e) => {
    e.preventDefault();
    if (!route || !dropoffStop || routeVersion === null || actionBlocked) return;
    if (!isFourDigitCode(deliveryPin)) {
      setError('Enter the 4-digit numeric delivery PIN from the customer.');
      return;
    }

    setSubmitting(true);
    setError('');
    setNotice('');
    try {
      const result = await riderService.verifyDeliveryPin(dropoffStop.order_id, {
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
    const activeOrderId = dropoffStop?.order_id ?? delivery?.order_id;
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
      const updated = await riderService.markDelivered(activeOrderId, collected, {
        recipientName: recipientName.trim(),
        deliveryNotes: podNotes.trim(),
        proofPhoto,
        expectedRouteVersion: routeVersion,
      });
      setDelivery(updated);
      setRoute(null);
      setNotice('Delivery completed! You can now accept another delivery.');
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
    const activeOrderId = dropoffStop?.order_id ?? pickupStop?.order_id ?? delivery?.order_id;
    if (!activeOrderId || submitting) return;
    if (failureReason.trim().length < 5) {
      setError('Provide a failure reason (at least 5 characters).');
      return;
    }

    setSubmitting(true);
    setError('');
    setNotice('');
    try {
      const updated = await riderService.markFailed(
        activeOrderId,
        failureReason.trim(),
        failNotes.trim(),
        routeVersion,
      );
      setDelivery(updated);
      setRoute(null);
      setShowFailPanel(false);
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

  const orderId = dropoffStop?.order_id ?? pickupStop?.order_id ?? delivery?.order_id;
  const orderRef = dropoffStop?.order_reference ?? pickupStop?.order_reference ?? delivery?.order_reference ?? `#${orderId}`;
  const actionBlocked = submitting || staleRefreshFailed;
  const isDelivered = delivery?.delivery_status === 'delivered';
  const isFailed = delivery?.delivery_status === 'failed';
  const canFail = Boolean(route) && !isDelivered && !isFailed;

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
                  Stop {currentStopSeq ?? 1} of {route.total_stops ?? 2}
                </Badge>
                <Badge variant="neutral" size="sm">
                  Route v{routeVersion ?? 1}
                </Badge>
              </div>
              <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--text-muted)', marginTop: 4 }}>
                Batch #{route.batch_id} · {route.zone_city?.city_name || 'Assigned zone'} · Compensation: {formatPeso(pickupStop?.rider_compensation ?? delivery?.rider_compensation ?? 0)}
              </div>
            </div>
            {delivery && <strong>{formatPeso(delivery.order_total)}</strong>}
          </CardBody>
        </Card>
      )}

      {route && pickupStop && (
        <Card style={{ marginBottom: 'var(--space-4)', borderColor: isPickupPhase ? 'var(--accent-primary, #e65100)' : undefined }}>
          <CardBody style={{ display: 'flex', flexDirection: 'column', gap: 'var(--space-3)' }}>
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: 8 }}>
              <div>
                <span style={{ fontSize: 'var(--font-size-xs)', fontWeight: 700, color: 'var(--text-muted)', textTransform: 'uppercase' }}>
                  Stop 1 — Restaurant Pickup
                </span>
                <h3 style={{ margin: '2px 0 0', fontSize: 'var(--font-size-md)' }}>{pickupStop.location_name}</h3>
              </div>
              <Badge variant={isPickupCompleted ? 'success' : isPickupArrived ? 'info' : isPickupPhase ? 'warning' : 'neutral'} size="sm">
                {pickupStop.stop_status}
              </Badge>
            </div>

            <p style={{ margin: 0, fontSize: 'var(--font-size-sm)', color: 'var(--text-secondary)' }}>
              {pickupStop.address_text}
            </p>

            <div style={{ display: 'flex', gap: 12, flexWrap: 'wrap', fontSize: 'var(--font-size-xs)', color: 'var(--text-muted)' }}>
              {pickupStop.distance_meters !== null && pickupStop.distance_meters !== undefined && (
                <span>Est. {(pickupStop.distance_meters / 1000).toFixed(2)} km</span>
              )}
              {pickupStop.estimated_travel_minutes !== null && pickupStop.estimated_travel_minutes !== undefined && (
                <span>~{pickupStop.estimated_travel_minutes} min travel</span>
              )}
              {pickupStop.arrived_at && <span>Arrived: {formatDateTimeManila(pickupStop.arrived_at)}</span>}
              {pickupStop.completed_at && <span>Picked up: {formatDateTimeManila(pickupStop.completed_at)}</span>}
            </div>

            {pickupStop.navigation_url && isPickupPhase && (
              <div>
                <a href={pickupStop.navigation_url} target="_blank" rel="noopener noreferrer">
                  <Button variant="secondary" size="sm">Navigate to Restaurant</Button>
                </a>
              </div>
            )}

            {isPickupPhase && !isPickupArrived && (
              <div>
                <Button
                  variant="primary"
                  size="lg"
                  fullWidth
                  disabled={submitting || staleRefreshFailed}
                  loading={submitting}
                  onClick={() => handleArriveStop(1)}
                >
                  I&apos;ve Arrived at Restaurant
                </Button>
              </div>
            )}

            {isPickupPhase && isPickupArrived && (
              <form onSubmit={handleVerifyPickup} style={{ padding: 'var(--space-3)', borderRadius: 'var(--radius-md)', background: 'var(--surface-secondary)', border: '1px solid var(--border-primary)', display: 'flex', flexDirection: 'column', gap: 10 }}>
                <label style={{ display: 'flex', flexDirection: 'column', gap: 6, fontSize: 'var(--font-size-sm)', fontWeight: 600 }}>
                  <span>Enter 4-digit Restaurant Pickup Code</span>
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
                  disabled={submitting || staleRefreshFailed || !isFourDigitCode(pickupCode)}
                  loading={submitting}
                >
                  Verify Pickup Code
                </Button>
              </form>
            )}
          </CardBody>
        </Card>
      )}

      {route && dropoffStop && (
        <Card style={{ marginBottom: 'var(--space-4)', borderColor: isDropoffPhase ? 'var(--accent-primary, #e65100)' : undefined }}>
          <CardBody style={{ display: 'flex', flexDirection: 'column', gap: 'var(--space-3)' }}>
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: 8 }}>
              <div>
                <span style={{ fontSize: 'var(--font-size-xs)', fontWeight: 700, color: 'var(--text-muted)', textTransform: 'uppercase' }}>
                  Stop 2 — Customer Drop-off
                </span>
                <h3 style={{ margin: '2px 0 0', fontSize: 'var(--font-size-md)' }}>{dropoffStop.location_name}</h3>
              </div>
              <Badge variant={isCustomerReached ? 'success' : isDropoffArrived ? 'info' : isDropoffPhase ? 'warning' : 'neutral'} size="sm">
                {dropoffStop.stop_status}
              </Badge>
            </div>

            {isDestinationApproximate && (
              <div role="status" style={{ padding: 'var(--space-2) var(--space-3)', borderRadius: 'var(--radius-sm)', background: 'var(--status-warning-bg, #fff8e1)', color: 'var(--status-warning-text, #795548)', fontSize: 'var(--font-size-xs)' }}>
                <strong>Approximate map pin:</strong> Original address coordinates are unavailable. Rely on the written address below.
              </div>
            )}

            <p style={{ margin: 0, fontSize: 'var(--font-size-sm)', color: 'var(--text-secondary)', fontWeight: 500 }}>
              {dropoffStop.address_text}
            </p>
            {delivery?.customer_phone && (
              <p style={{ margin: 0, fontSize: 'var(--font-size-xs)', color: 'var(--text-muted)' }}>
                Phone: {delivery.customer_phone}
              </p>
            )}
            {dropoffStop.delivery_notes && (
              <p style={{ margin: 0, fontSize: 'var(--font-size-xs)', color: 'var(--text-muted)' }}>
                Notes: {dropoffStop.delivery_notes}
              </p>
            )}

            <div style={{ display: 'flex', gap: 12, flexWrap: 'wrap', fontSize: 'var(--font-size-xs)', color: 'var(--text-muted)' }}>
              {dropoffStop.distance_meters !== null && dropoffStop.distance_meters !== undefined && (
                <span>Est. {(dropoffStop.distance_meters / 1000).toFixed(2)} km</span>
              )}
              {dropoffStop.estimated_travel_minutes !== null && dropoffStop.estimated_travel_minutes !== undefined && (
                <span>~{dropoffStop.estimated_travel_minutes} min travel</span>
              )}
              {dropoffStop.arrived_at && <span>Arrived: {formatDateTimeManila(dropoffStop.arrived_at)}</span>}
            </div>

            {dropoffStop.navigation_url && isDropoffPhase && (
              <div>
                <a href={dropoffStop.navigation_url} target="_blank" rel="noopener noreferrer">
                  <Button variant="secondary" size="sm">
                    {isDestinationApproximate ? 'Search Address in Maps' : 'Navigate to Customer'}
                  </Button>
                </a>
              </div>
            )}

            {isDropoffPhase && !isDropoffArrived && !isCustomerReached && (
              <Button
                variant="primary"
                size="lg"
                fullWidth
                disabled={submitting || staleRefreshFailed}
                loading={submitting}
                onClick={() => handleArriveStop(2)}
              >
                I&apos;ve Arrived at Customer
              </Button>
            )}

            {isDropoffPhase && isDropoffArrived && !isCustomerReached && (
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
                  disabled={submitting || staleRefreshFailed || !isFourDigitCode(deliveryPin)}
                  loading={submitting}
                >
                  Verify Delivery PIN
                </Button>
                <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--text-muted)' }}>
                  Need to call or message the customer? <Link to="/rider/map">Open Live Map &amp; SALO Connect</Link>.
                </div>
              </form>
            )}

            {isDropoffPhase && isCustomerReached && (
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
                  disabled={submitting || staleRefreshFailed || (delivery?.requires_cod_collection && !codConfirmed)}
                  loading={submitting}
                  onClick={handleDelivered}
                >
                  Complete Delivery
                </Button>
              </div>
            )}
          </CardBody>
        </Card>
      )}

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

      {canFail && !showFailPanel && (
        <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
          <Button variant="danger" size="sm" disabled={submitting} onClick={() => setShowFailPanel(true)}>
            Report Failed Delivery
          </Button>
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
