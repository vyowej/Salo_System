import { useCallback, useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import Button from '../../../components/common/Button';
import Badge from '../../../components/common/Badge';
import ConfirmDialog from '../../../components/common/ConfirmDialog';
import { Card, CardBody } from '../../../components/common/Card';
import OrderChatPanel from '../../../components/connect/OrderChatPanel';
import { StateView as GlobalStateView } from '../../../components/feedback';
import DeliverySimulationMap from '../../../components/location/DeliverySimulationMap';
import PageHeader from '../components/PageHeader';
import riderService from '../../../services/riderService';
import { formatDateTimeManila, formatPeso } from '../../../utils/format';

const AUTO_REFRESH_INTERVAL_MS = 15000;

export default function RiderDeliveriesPage() {
  const [activeDelivery, setActiveDelivery] = useState(null);
  const [deliveries, setDeliveries] = useState([]);
  const [pagination, setPagination] = useState({ current_page: 1, last_page: 1, total: 0 });
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [isOnline, setIsOnline] = useState(false);
  const [togglingOnline, setTogglingOnline] = useState(false);
  const [busyAction, setBusyAction] = useState(false);
  const [acceptingId, setAcceptingId] = useState(null);
  const [decliningId, setDecliningId] = useState(null);
  const [proofPhoto, setProofPhoto] = useState(null);
  const [confirmDeliverOpen, setConfirmDeliverOpen] = useState(false);
  const [codInput, setCodInput] = useState('');
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const inFlightRef = useRef(false);

  const loadData = useCallback(async ({ silent = false } = {}) => {
    if (inFlightRef.current) return;
    inFlightRef.current = true;
    if (silent) {
      setRefreshing(true);
    } else {
      setLoading(true);
    }
    setError('');
    try {
      const [dash, current] = await Promise.all([
        riderService.getDashboard().catch(() => null),
        riderService.getCurrentDelivery().catch(() => null),
      ]);
      const online = Boolean(dash?.availability?.is_online || dash?.availability?.status === 'online');
      setIsOnline(online);
      setActiveDelivery(current);
      if (current?.requires_cod_collection && current?.amount_to_collect > 0) {
        setCodInput(Number(current.amount_to_collect).toFixed(2));
      } else {
        setCodInput('');
      }

      if (!current && online) {
        const data = await riderService.getAvailableDeliveries({ page, perPage: 15 });
        setDeliveries(Array.isArray(data?.deliveries) ? data.deliveries : []);
        if (data?.pagination) {
          setPagination(data.pagination);
        }
      } else {
        setDeliveries([]);
      }
    } catch (err) {
      setError(err?.message || 'Unable to load deliveries.');
      setDeliveries([]);
    } finally {
      inFlightRef.current = false;
      setLoading(false);
      setRefreshing(false);
    }
  }, [page]);

  useEffect(() => {
    loadData();
  }, [loadData]);

  useEffect(() => {
    if (!isOnline || activeDelivery) return undefined;

    const tick = () => {
      if (typeof document !== 'undefined' && document.visibilityState === 'hidden') return;
      if (inFlightRef.current) return;
      loadData({ silent: true });
    };

    const intervalId = setInterval(tick, AUTO_REFRESH_INTERVAL_MS);
    return () => clearInterval(intervalId);
  }, [isOnline, activeDelivery, loadData]);

  const handleToggleOnline = async () => {
    if (togglingOnline) return;
    setTogglingOnline(true);
    setError('');
    setNotice('');
    try {
      const nextStatus = isOnline ? 'offline' : 'online';
      await riderService.updateAvailability(nextStatus);
      window.dispatchEvent(new Event('salo:riderUpdated'));
      await loadData({ silent: true });
    } catch (err) {
      setError(err?.message || 'Unable to change availability.');
    } finally {
      setTogglingOnline(false);
    }
  };

  const handleAccept = async (orderId) => {
    if (acceptingId !== null || decliningId !== null) return;
    setAcceptingId(orderId);
    setError('');
    setNotice('');
    try {
      await riderService.acceptDelivery(orderId);
      window.dispatchEvent(new Event('salo:riderUpdated'));
      await loadData();
    } catch (err) {
      setError(err?.message || 'Unable to accept delivery.');
      await loadData();
    } finally {
      setAcceptingId(null);
    }
  };

  const handleDecline = async (orderId) => {
    if (acceptingId !== null || decliningId !== null) return;
    setDecliningId(orderId);
    setError('');
    try {
      await riderService.declineDelivery(orderId);
      await loadData({ silent: true });
    } catch (err) {
      setError(err?.message || 'Unable to decline delivery offer.');
    } finally {
      setDecliningId(null);
    }
  };

  const handleMarkPickedUp = async () => {
    if (!activeDelivery || busyAction) return;
    setBusyAction(true);
    setError('');
    setNotice('');
    try {
      await riderService.markPickedUp(activeDelivery.order_id);
      window.dispatchEvent(new Event('salo:riderUpdated'));
      setNotice('Order picked up! Head to the customer drop-off location.');
      await loadData();
    } catch (err) {
      setError(err?.message || 'Unable to mark order as picked up.');
    } finally {
      setBusyAction(false);
    }
  };

  const handleMarkDelivered = async () => {
    if (!activeDelivery || busyAction) return;
    setBusyAction(true);
    setError('');
    setNotice('');
    try {
      const collected = activeDelivery.requires_cod_collection
        ? (codInput || activeDelivery.amount_to_collect)
        : null;
      await riderService.markDelivered(activeDelivery.order_id, collected, {
        proofPhoto: proofPhoto || undefined,
      });
      setProofPhoto(null);
      window.dispatchEvent(new Event('salo:riderUpdated'));
      setNotice('Delivery completed and payment recorded!');
      await loadData();
    } catch (err) {
      setError(err?.message || 'Unable to complete delivery.');
    } finally {
      setBusyAction(false);
    }
  };

  return (
    <div className="rider-page-shell">
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 12, flexWrap: 'wrap', marginBottom: 16 }}>
        <PageHeader
          title="Deliveries"
          subtitle="Manage your active delivery or accept ready orders."
          eyebrow="Rider Dispatch"
        />

        <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
          <Badge variant={isOnline ? 'success' : 'neutral'} size="md">
            {isOnline ? 'Online' : 'Offline'}
          </Badge>
          <Button
            variant={isOnline ? 'outline' : 'primary'}
            size="sm"
            onClick={handleToggleOnline}
            loading={togglingOnline}
            disabled={togglingOnline || Boolean(activeDelivery)}
            title={activeDelivery ? 'Complete your active delivery before going offline.' : undefined}
          >
            {isOnline ? 'Go Offline' : 'Go Online'}
          </Button>
          <Link to="/rider/map" style={{ textDecoration: 'none' }}>
            <Button variant="outline" size="sm">
              Live Map
            </Button>
          </Link>
          <Button
            variant="outline"
            size="sm"
            onClick={() => loadData({ silent: true })}
            disabled={loading || refreshing}
          >
            {refreshing ? 'Refreshing...' : 'Refresh'}
          </Button>
        </div>
      </div>

      {notice && (
        <div role="status" style={{ marginBottom: 14, padding: '10px 14px', borderRadius: 8, background: '#ecfdf5', color: '#065f46', fontSize: 13, fontWeight: 600 }}>
          {notice}
        </div>
      )}

      {error && (
        <div role="alert" style={{ marginBottom: 14, padding: '10px 14px', borderRadius: 8, background: 'var(--status-error-bg)', color: 'var(--status-error-text)', fontSize: 13 }}>
          {error}
        </div>
      )}

      {loading ? (
        <GlobalStateView state="loading" title="Loading deliveries..." />
      ) : activeDelivery ? (
        <Card style={{ overflow: 'visible' }}>
          <CardBody style={{ display: 'flex', flexDirection: 'column', gap: 16 }}>
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: 8 }}>
              <div>
                <Badge variant={activeDelivery.delivery_status === 'picked_up' ? 'info' : 'warning'} size="md">
                  {activeDelivery.delivery_status === 'picked_up' ? 'Out for Delivery' : 'Ready for Pickup'}
                </Badge>
                <h2 style={{ margin: '8px 0 2px', fontSize: 18 }}>
                  {activeDelivery.restaurant_name} · {activeDelivery.order_reference}
                </h2>
                <p style={{ margin: 0, fontSize: 13, color: 'var(--text-muted)' }}>
                  Customer: {activeDelivery.customer_name}
                  {activeDelivery.customer_phone ? ` · ${activeDelivery.customer_phone}` : ''}
                </p>
              </div>
              <div style={{ display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap' }}>
                <Link to="/rider/map" style={{ textDecoration: 'none' }}>
                  <Button variant="outline" size="sm">
                    Open Live Map →
                  </Button>
                </Link>
                <div style={{ textAlign: 'right' }}>
                  <div style={{ fontSize: 12, color: 'var(--text-muted)' }}>Your Delivery Fee</div>
                  <strong style={{ fontSize: 18, color: 'var(--accent, #f36b2b)' }}>
                    {formatPeso(activeDelivery.delivery_fee)}
                  </strong>
                </div>
              </div>
            </div>

            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: 12, padding: 12, borderRadius: 10, background: 'var(--bg-secondary)' }}>
              <div>
                <strong style={{ fontSize: 12, color: 'var(--text-muted)', display: 'block' }}>PICKUP FROM</strong>
                <span style={{ fontSize: 13 }}>{activeDelivery.pickup_address_text}</span>
              </div>
              <div>
                <strong style={{ fontSize: 12, color: 'var(--text-muted)', display: 'block' }}>DELIVER TO</strong>
                <span style={{ fontSize: 13 }}>{activeDelivery.dropoff_address_text || 'See customer details'}</span>
                {activeDelivery.delivery_notes && (
                  <span style={{ display: 'block', fontSize: 12, color: 'var(--text-muted)', marginTop: 4 }}>
                    Note: {activeDelivery.delivery_notes}
                  </span>
                )}
              </div>
            </div>

            <div style={{ position: 'relative' }}>
              <DeliverySimulationMap
                pickupLat={activeDelivery.pickup_latitude}
                pickupLng={activeDelivery.pickup_longitude}
                dropoffLat={activeDelivery.dropoff_latitude}
                dropoffLng={activeDelivery.dropoff_longitude}
                restaurantName={activeDelivery.restaurant_name}
                dropoffAddress={activeDelivery.dropoff_address_text || 'Customer Drop-off'}
                isOutForDelivery={activeDelivery.delivery_status === 'picked_up'}
                isDelivered={activeDelivery.delivery_status === 'delivered'}
                height={260}
              />
              <OrderChatPanel
                variant="map-dock"
                orderId={activeDelivery.order_id}
                viewerRole="rider"
                initialUnreadCount={activeDelivery.unread_messages_count ?? 0}
                isOrderEnded={
                  ['delivered', 'cancelled', 'failed'].includes(activeDelivery.delivery_status)
                  || ['delivered', 'completed', 'cancelled', 'rejected'].includes(activeDelivery.order_status)
                }
              />
            </div>

            {activeDelivery.delivery_status === 'accepted' ? (
              <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 10 }}>
                <Button variant="primary" size="lg" onClick={handleMarkPickedUp} loading={busyAction}>
                  Picked Up Order →
                </Button>
              </div>
            ) : (
              <div style={{ display: 'flex', flexDirection: 'column', gap: 12, borderTop: '1px solid var(--border-secondary)', paddingTop: 14 }}>
                <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: 12 }}>
                  {activeDelivery.requires_cod_collection ? (
                    <label style={{ display: 'flex', flexDirection: 'column', gap: 4, fontSize: 13 }}>
                      <strong>COD Cash to Collect (Pre-filled)</strong>
                      <input
                        type="number"
                        step="0.01"
                        value={codInput}
                        onChange={(e) => setCodInput(e.target.value)}
                        style={{ padding: '8px 10px', borderRadius: 8, border: '1px solid var(--border-primary)', fontWeight: 700 }}
                      />
                    </label>
                  ) : (
                    <div style={{ padding: '10px 12px', borderRadius: 8, background: 'rgba(16, 185, 129, 0.1)', border: '1px solid rgba(16, 185, 129, 0.35)', fontSize: 13, color: '#065f46', fontWeight: 600 }}>
                      Paid Online — ₱0.00 COD to collect
                    </div>
                  )}
                  <label style={{ display: 'flex', flexDirection: 'column', gap: 4, fontSize: 13 }}>
                    <strong>Proof of Delivery Photo (Optional)</strong>
                    <input
                      type="file"
                      accept="image/*"
                      onChange={(e) => setProofPhoto(e.target.files?.[0] || null)}
                      style={{ fontSize: 12 }}
                    />
                  </label>
                </div>
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: 10 }}>
                  <Link to={`/rider/deliveries/${activeDelivery.order_id}/receipt`} style={{ fontSize: 13, color: 'var(--text-muted)' }}>
                    Order Total: {formatPeso(activeDelivery.order_total)} ({activeDelivery.payment_method?.toUpperCase()})
                  </Link>
                  <Button variant="primary" size="lg" onClick={() => setConfirmDeliverOpen(true)} loading={busyAction}>
                    Mark Delivered &amp; Paid ✓
                  </Button>
                </div>
              </div>
            )}
          </CardBody>
        </Card>
      ) : !isOnline ? (
        <GlobalStateView
          state="empty"
          title="You are currently Offline"
          description="Click Go Online above to start seeing ready delivery orders."
          action={
            <Button variant="primary" size="md" onClick={handleToggleOnline} loading={togglingOnline}>
              Go Online Now
            </Button>
          }
        />
      ) : deliveries.length === 0 ? (
        <GlobalStateView
          state="empty"
          title="No available deliveries right now"
          description="Ready delivery orders from restaurants will appear here automatically."
          action={
            <Button variant="outline" size="sm" onClick={() => loadData()} disabled={loading}>
              Refresh
            </Button>
          }
        />
      ) : (
        <div style={{ display: 'flex', flexDirection: 'column', gap: 'var(--space-4)' }}>
          {deliveries.map((item) => {
            const isAccepting = acceptingId === item.order_id;
            const isDeclining = decliningId === item.order_id;
            const actionBusy = acceptingId !== null || decliningId !== null;
            return (
              <Card key={item.order_id}>
                <CardBody style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', gap: 16, flexWrap: 'wrap' }}>
                  <div style={{ flex: '1 1 280px' }}>
                    <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 4 }}>
                      <strong>{item.restaurant_name}</strong>
                      <span style={{ fontSize: 'var(--font-size-xs)', color: 'var(--text-muted)' }}>
                        {item.order_reference || `#${item.order_id}`}
                      </span>
                    </div>
                    <p style={{ margin: '4px 0', fontSize: 'var(--font-size-xs)', color: 'var(--text-secondary)' }}>
                      Pickup: {item.pickup_address_text}
                    </p>
                    <p style={{ margin: '4px 0', fontSize: 'var(--font-size-xs)', color: 'var(--text-secondary)' }}>
                      Drop-off: {item.dropoff_address_text || 'See order details'}
                    </p>
                    <p style={{ margin: '6px 0 0', fontSize: 'var(--font-size-xs)', color: 'var(--text-muted)' }}>
                      {item.item_count} item{item.item_count === 1 ? '' : 's'} · {item.distance_km != null ? `${Number(item.distance_km).toFixed(1)} km · ` : ''}Delivery fee {formatPeso(item.delivery_fee)} · Order total {formatPeso(item.order_total)} · Placed {formatDateTimeManila(item.placed_at)}
                    </p>
                  </div>
                  <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
                    <Button
                      variant="outline"
                      size="sm"
                      disabled={actionBusy}
                      loading={isDeclining}
                      onClick={() => handleDecline(item.order_id)}
                    >
                      {isDeclining ? 'Skipping...' : 'Decline'}
                    </Button>
                    <Button
                      variant="primary"
                      size="sm"
                      disabled={actionBusy}
                      loading={isAccepting}
                      onClick={() => handleAccept(item.order_id)}
                    >
                      {isAccepting ? 'Accepting...' : 'Accept'}
                    </Button>
                  </div>
                </CardBody>
              </Card>
            );
          })}

          {pagination.last_page > 1 && (
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
              <span style={{ fontSize: 'var(--font-size-xs)', color: 'var(--text-muted)' }}>
                Page {pagination.current_page} of {pagination.last_page}
              </span>
              <div style={{ display: 'flex', gap: 8 }}>
                <Button variant="outline" size="sm" disabled={page <= 1 || loading} onClick={() => setPage((p) => Math.max(1, p - 1))}>
                  Previous
                </Button>
                <Button variant="outline" size="sm" disabled={page >= pagination.last_page || loading} onClick={() => setPage((p) => p + 1)}>
                  Next
                </Button>
              </div>
            </div>
          )}
        </div>
      )}

      <ConfirmDialog
        open={confirmDeliverOpen}
        title="Confirm Order Delivered?"
        message={
          activeDelivery
            ? `Confirm delivery of ${activeDelivery.order_reference || `#${activeDelivery.order_id}`} for ${activeDelivery.customer_name || 'the customer'}${activeDelivery.requires_cod_collection ? ` with COD collected (${formatPeso(codInput || activeDelivery.amount_to_collect)})` : ''}${proofPhoto ? ` and proof photo (${proofPhoto.name})` : ''}?`
            : 'Confirm completing this delivery?'
        }
        confirmLabel="Confirm Order Delivered"
        cancelLabel="Review again"
        onClose={() => setConfirmDeliverOpen(false)}
        onConfirm={() => {
          setConfirmDeliverOpen(false);
          handleMarkDelivered();
        }}
      />
    </div>
  );
}
