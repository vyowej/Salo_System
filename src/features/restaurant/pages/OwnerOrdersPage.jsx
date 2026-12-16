import { useState, useEffect, useCallback, useMemo } from 'react';
import { Link } from 'react-router-dom';
import OwnerLayout from '../../../layouts/OwnerLayout';
import ownerService from '../../../services/ownerService';
import Button from '../../../components/common/Button';
import Badge from '../../../components/common/Badge';
import Modal from '../../../components/common/Modal';
import WarningDialog from '../../../components/common/WarningDialog';
import { EmptyState, ErrorState, LoadingSpinner } from '../../../components/feedback';
import { useRestaurantAccess } from '../access/useRestaurantAccess';

const TABS = [
  { id: 'all', label: 'All', statuses: null },
  { id: 'pending', label: 'Pending', statuses: ['pending'], urgent: true },
  { id: 'preparing', label: 'Preparing', statuses: ['accepted', 'preparing'] },
  { id: 'ready', label: 'Ready', statuses: ['ready'] },
  { id: 'completed', label: 'Completed', statuses: ['delivered', 'completed'] },
  { id: 'cancelled', label: 'Cancelled', statuses: ['rejected', 'cancelled'] },
];

const STATUS_VARIANTS = {
  pending: 'warning',
  accepted: 'info',
  preparing: 'primary',
  ready: 'success',
  out_for_delivery: 'info',
  arrived: 'info',
  customer_reached: 'info',
  delivered: 'success',
  completed: 'success',
  rejected: 'error',
  cancelled: 'default',
};

const STATUS_LABELS = {
  pending: 'Pending',
  accepted: 'Accepted',
  preparing: 'Preparing',
  ready: 'Ready',
  out_for_delivery: 'Out for Delivery',
  arrived: 'Rider Arrived',
  customer_reached: 'Customer Reached',
  delivered: 'Delivered',
  completed: 'Completed',
  rejected: 'Rejected',
  cancelled: 'Cancelled',
};

const controlStyle = {
  minHeight: 40,
  padding: '8px 12px',
  border: '1px solid var(--border-primary)',
  borderRadius: 'var(--radius-md)',
  background: 'var(--input-bg)',
  color: 'var(--text-primary)',
  font: 'inherit',
};

function formatPeso(value) {
  return `₱${Number(value || 0).toLocaleString('en-PH')}`;
}

function formatDateTime(value) {
  if (!value) return 'Not specified';
  const date = new Date(value);
  return Number.isNaN(date.getTime())
    ? value
    : date.toLocaleString('en-PH', { dateStyle: 'medium', timeStyle: 'short' });
}

function orderItems(order) {
  return Array.isArray(order.items) ? order.items : [];
}

function itemQuantity(item) {
  return Number(item.qty || item.quantity || 0);
}

function orderAmount(order) {
  if (Number.isFinite(Number(order.total))) return Number(order.total);
  return Number(order.subtotal || 0) + Number(order.deliveryFee || 0);
}

export default function OwnerOrdersPage() {
  const access = useRestaurantAccess();
  const { selectedRestaurantId } = access;
  const [orders, setOrders] = useState([]);
  const [pagination, setPagination] = useState({ current_page: 1, last_page: 1, per_page: 15, total: 0 });
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [warning, setWarning] = useState('');
  const [filter, setFilter] = useState('all');
  const [query, setQuery] = useState('');
  const [dateFilter, setDateFilter] = useState('');
  const [fulfillmentFilter, setFulfillmentFilter] = useState('all');
  const [expandedId, setExpandedId] = useState(null);
  const [pendingAction, setPendingAction] = useState(null);
  const [actionReason, setActionReason] = useState('');
  const [saving, setSaving] = useState(false);
  const [handoffBusyId, setHandoffBusyId] = useState(null);
  const [handoffError, setHandoffError] = useState('');
  const [handoffNotice, setHandoffNotice] = useState('');

  const reload = useCallback(async ({ silent = false } = {}) => {
    if (!silent) setLoading(true);
    setError('');
    try {
      const result = await ownerService.fetchRestaurantOrders({
        status: '',
        page,
        perPage: 50,
        restaurantId: selectedRestaurantId,
      });
      setOrders(Array.isArray(result.orders) ? result.orders : []);
      if (result.pagination) {
        setPagination(result.pagination);
      }
    } catch (loadError) {
      setError(loadError.message || 'Unable to load restaurant orders.');
    } finally {
      if (!silent) setLoading(false);
    }
  }, [page, selectedRestaurantId]);

  useEffect(() => {
    reload();
  }, [reload]);

  useEffect(() => {
    const intervalId = window.setInterval(() => reload({ silent: true }), 10000);
    return () => window.clearInterval(intervalId);
  }, [reload]);

  const tabCounts = useMemo(() => {
    const counts = { all: orders.length };
    for (const tab of TABS) {
      if (tab.statuses) {
        counts[tab.id] = orders.filter((order) => tab.statuses.includes(String(order.status || '').toLowerCase())).length;
      }
    }
    return counts;
  }, [orders]);

  const activeTab = useMemo(
    () => TABS.find((tab) => tab.id === filter) || TABS[0],
    [filter],
  );

  const hasActiveFilters = Boolean(
    filter !== 'all' || query.trim() || dateFilter || fulfillmentFilter !== 'all',
  );

  const clearFilters = () => {
    setFilter('all');
    setQuery('');
    setDateFilter('');
    setFulfillmentFilter('all');
    setPage(1);
  };

  const filteredOrders = useMemo(() => {
    const normalizedQuery = query.trim().toLowerCase();
    return orders.filter((order) => {
      const statusKey = String(order.status || '').toLowerCase();
      const tabMatches = !activeTab.statuses || activeTab.statuses.includes(statusKey);
      const customerSearch = access.canAccess(['orders.customer.view'])
        ? `${order.customerName || ''} ${order.customerPhone || ''} `
        : '';
      const searchText = `${order.id || ''} ${order.orderReference || ''} ${customerSearch}${order.status || ''}`.toLowerCase();
      const dateMatches = !dateFilter || String(order.createdAt || '').slice(0, 10) === dateFilter;
      const fulfillmentMatches = fulfillmentFilter === 'all' || order.fulfillment === fulfillmentFilter;
      return tabMatches && dateMatches && fulfillmentMatches && (!normalizedQuery || searchText.includes(normalizedQuery));
    });
  }, [access, activeTab, dateFilter, fulfillmentFilter, orders, query]);

  async function toggleExpand(order) {
    const nextId = expandedId === order.id ? null : order.id;
    setExpandedId(nextId);
    if (nextId !== null) {
      try {
        const detail = await ownerService.fetchRestaurantOrderDetail(order.id, selectedRestaurantId);
        if (detail) {
          setOrders((prev) => prev.map((entry) => (entry.id === detail.id ? detail : entry)));
        }
      } catch {
        // Keep list summary visible if detail refresh fails.
      }
    }
  }

  async function confirmPickupHandoff(order) {
    if (handoffBusyId !== null) return;
    setHandoffBusyId(order.id);
    setHandoffError('');
    setHandoffNotice('');
    try {
      const result = await ownerService.confirmPickupHandoff(order.id, selectedRestaurantId);
      if (result.order) {
        setOrders((prev) => prev.map((entry) => (entry.id === result.order.id ? result.order : entry)));
      }
      setHandoffNotice(result.handoffStatus === 'completed'
        ? `Handoff confirmed for ${order.orderReference || `order #${order.id}`}. The rider can continue.`
        : `Your confirmation is saved for ${order.orderReference || `order #${order.id}`}; waiting for the rider to confirm pickup.`);
      window.dispatchEvent(new Event('salo:riderUpdated'));
    } catch (actionError) {
      setHandoffError(actionError.message || 'Unable to confirm this pickup handoff.');
    } finally {
      setHandoffBusyId(null);
    }
  }

  function showActionDialog(order, action) {
    setPendingAction({ order, ...action });
    setActionReason('');
    setWarning('');
  }

  async function submitAction() {
    if (!pendingAction || saving) return;
    const { order, type } = pendingAction;
    const permission = type === 'accept' ? 'orders.accept'
      : type === 'reject' ? 'orders.reject'
        : 'orders.preparation.update';
    if (!access.canAccess([permission])) {
      setWarning('You do not have permission to perform this order action.');
      return;
    }
    if (type === 'reject' && !actionReason.trim()) {
      setWarning('Enter a rejection reason before submitting.');
      return;
    }

    setSaving(true);
    setWarning('');
    try {
      let updated = null;
      if (type === 'accept') {
        updated = await ownerService.acceptOrder(order.id, selectedRestaurantId);
      } else if (type === 'reject') {
        updated = await ownerService.rejectOrder(order.id, actionReason.trim(), selectedRestaurantId);
      } else if (type === 'prepare') {
        updated = await ownerService.prepareOrder(order.id, selectedRestaurantId);
      } else if (type === 'ready') {
        updated = await ownerService.readyOrder(order.id, selectedRestaurantId);
      } else if (type === 'complete') {
        updated = await ownerService.completeOrder(order.id, selectedRestaurantId);
      }

      if (updated) {
        setOrders((prev) => prev.map((entry) => (entry.id === updated.id ? updated : entry)));
      }
      setPendingAction(null);
      setActionReason('');
      await reload();
    } catch (actionError) {
      setWarning(actionError.message || 'Unable to update this order.');
    } finally {
      setSaving(false);
    }
  }

  if (!access.canAccess(['orders.view'])) {
    return <OwnerLayout><ErrorState description="Your restaurant access does not include viewing orders." /></OwnerLayout>;
  }
  if (loading) return <OwnerLayout><LoadingSpinner size="lg" label="Loading orders..." /></OwnerLayout>;
  if (error && orders.length === 0) return <OwnerLayout><ErrorState description={error} onRetry={reload} /></OwnerLayout>;

  const needsReason = pendingAction?.type === 'reject';

  return (
    <OwnerLayout>
      {handoffError && <p role="alert" style={{ color: 'var(--status-error-text, #b91c1c)' }}>{handoffError}</p>}
      {handoffNotice && <p role="status" aria-live="polite">{handoffNotice}</p>}
      <div
        style={{
          display: 'grid',
          gap: 'var(--space-3)',
          padding: 'var(--space-3) var(--space-4)',
          marginBottom: 'var(--space-4)',
          background: 'var(--surface-primary)',
          border: '1px solid var(--border-primary)',
          borderRadius: 'var(--radius-xl)',
        }}
      >
        <nav
          aria-label="Order lifecycle stages"
          role="tablist"
          style={{
            display: 'flex',
            gap: 8,
            flexWrap: 'nowrap',
            overflowX: 'auto',
            paddingBottom: 2,
          }}
        >
          {TABS.map((tab) => {
            const count = tabCounts[tab.id] ?? 0;
            const isActive = filter === tab.id;
            const isUrgent = Boolean(tab.urgent && count > 0 && !isActive);
            return (
              <button
                key={tab.id}
                type="button"
                role="tab"
                aria-selected={isActive}
                onClick={() => setFilter(tab.id)}
                style={{
                  display: 'inline-flex',
                  alignItems: 'center',
                  gap: 6,
                  flexShrink: 0,
                  padding: '7px 13px',
                  borderRadius: 'var(--radius-full)',
                  border: isActive
                    ? '1.5px solid var(--accent)'
                    : isUrgent
                      ? '1.5px solid var(--status-warning-text)'
                      : '1px solid var(--border-primary)',
                  background: isActive
                    ? 'var(--accent)'
                    : isUrgent
                      ? 'var(--status-warning-bg)'
                      : 'var(--bg-secondary)',
                  color: isActive
                    ? '#fff'
                    : isUrgent
                      ? 'var(--status-warning-text)'
                      : 'var(--text-secondary)',
                  fontSize: 'var(--font-size-xs)',
                  fontWeight: 600,
                  cursor: 'pointer',
                  whiteSpace: 'nowrap',
                }}
              >
                <span>{tab.label}</span>
                <span
                  style={{
                    display: 'inline-flex',
                    alignItems: 'center',
                    justifyContent: 'center',
                    minWidth: 18,
                    height: 18,
                    padding: '0 5px',
                    borderRadius: 'var(--radius-full)',
                    background: isActive
                      ? 'rgba(255, 255, 255, 0.22)'
                      : isUrgent
                        ? 'var(--status-warning-text)'
                        : 'var(--surface-primary)',
                    color: isActive || isUrgent ? '#fff' : 'var(--text-primary)',
                    fontSize: 11,
                    fontWeight: 700,
                  }}
                >
                  {count}
                </span>
              </button>
            );
          })}
        </nav>

        <section
          aria-label="Order filters"
          style={{
            display: 'flex',
            flexWrap: 'wrap',
            alignItems: 'center',
            gap: 10,
          }}
        >
          <input
            aria-label="Search order reference or customer"
            type="search"
            value={query}
            onChange={(event) => setQuery(event.target.value)}
            placeholder="Search order # or customer"
            style={{ ...controlStyle, flex: '2 1 240px' }}
          />
          <select
            aria-label="Filter by fulfillment method"
            value={fulfillmentFilter}
            onChange={(event) => setFulfillmentFilter(event.target.value)}
            style={{ ...controlStyle, flex: '0 1 180px' }}
          >
            <option value="all">All fulfillment</option>
            <option value="delivery">Delivery</option>
            <option value="pickup">Pickup</option>
          </select>
          <input
            aria-label="Filter by order date"
            type="date"
            value={dateFilter}
            onChange={(event) => setDateFilter(event.target.value)}
            style={{ ...controlStyle, flex: '0 1 170px' }}
          />
          {hasActiveFilters && (
            <Button type="button" variant="outline" size="sm" onClick={clearFilters}>
              Clear
            </Button>
          )}
        </section>
      </div>

      {filteredOrders.length === 0 ? (
        <EmptyState
          title={hasActiveFilters ? 'No orders match these filters' : 'No orders yet'}
          description={hasActiveFilters ? 'Try another stage tab, fulfillment method, date, or search term.' : 'Customer orders for this restaurant will appear here.'}
          action={hasActiveFilters ? <Button variant="outline" size="sm" onClick={clearFilters}>Clear filters</Button> : null}
        />
      ) : (
        <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
          {filteredOrders.map((order) => {
            const expanded = expandedId === order.id;
            const itemCount = order.itemCount ?? orderItems(order).reduce((count, item) => count + itemQuantity(item), 0);
            const customerCanView = access.canAccess(['orders.customer.view']);
            const isPickup = order.fulfillment === 'pickup';
            const cancellation = order.cancellationRequest;
            const statusKey = String(order.status || '').toLowerCase();
            const canConfirmHandoff = access.canAccess(['orders.pickup.manage']);
            return (
              <article key={order.id} style={{ background: 'var(--surface-primary)', border: '1px solid var(--border-primary)', borderRadius: 'var(--radius-xl)', overflow: 'hidden' }}>
                <button type="button" aria-expanded={expanded} onClick={() => toggleExpand(order)} style={{
                  width: '100%', display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 135px), 1fr))',
                  alignItems: 'center', gap: 12, padding: '16px 18px', background: 'transparent', border: 0,
                  color: 'inherit', textAlign: 'left', cursor: 'pointer',
                }}>
                  <span>
                    <strong style={{ fontFamily: 'var(--font-body)' }}>{order.orderReference || order.id}</strong>
                    {order.orderReference && <small style={{ display: 'block', color: 'var(--text-muted)' }}>Sub-order #{order.id}</small>}
                    <small style={{ display: 'block', color: 'var(--text-muted)', marginTop: 3 }}>{formatDateTime(order.createdAt)}</small>
                  </span>
                  <span style={{ minWidth: 0 }}>
                    <strong style={{ display: 'block', overflow: 'hidden', textOverflow: 'ellipsis' }}>{customerCanView ? order.customerName || 'Customer' : 'Customer details restricted'}</strong>
                    <small style={{ color: 'var(--text-muted)' }}>{itemCount} item{itemCount === 1 ? '' : 's'} · {isPickup ? 'Pickup' : 'Delivery'}</small>
                  </span>
                  <span><strong>{formatPeso(orderAmount(order))}</strong></span>
                  <span style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap', justifyContent: 'flex-end' }}>
                    <Badge variant={STATUS_VARIANTS[statusKey] || 'default'} dot size="sm">{STATUS_LABELS[statusKey] || order.status}</Badge>
                  </span>
                </button>

                {expanded && (
                  <div style={{ borderTop: '1px solid var(--border-secondary)', padding: '18px', background: 'var(--surface-secondary)' }}>
                    <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 220px), 1fr))', gap: 18, marginBottom: 18 }}>
                      <section>
                        <h2 style={{ fontSize: 'var(--font-size-sm)', margin: '0 0 8px' }}>Customer</h2>
                        {customerCanView ? <>
                          <p style={{ margin: 0 }}>{order.customerName || 'Customer details unavailable'}</p>
                          {order.customerPhone && <p style={{ margin: '4px 0', color: 'var(--text-secondary)' }}>{order.customerPhone}</p>}
                          {order.customerEmail && <p style={{ margin: '4px 0', color: 'var(--text-secondary)' }}>{order.customerEmail}</p>}
                        </> : <p style={{ color: 'var(--text-muted)', margin: 0 }}>Your role does not include customer contact information.</p>}
                        <p style={{ margin: '8px 0 0', fontSize: 'var(--font-size-xs)', color: 'var(--text-muted)' }}>Order placed {formatDateTime(order.createdAt)}</p>
                      </section>
                      <section>
                        <h2 style={{ fontSize: 'var(--font-size-sm)', margin: '0 0 8px' }}>{isPickup ? 'Pickup information' : 'Delivery destination'}</h2>
                        <p style={{ margin: 0, whiteSpace: 'pre-wrap' }}>{isPickup ? order.pickupInformation || 'Customer pickup at restaurant.' : order.deliveryAddress || order.address || 'Address not supplied.'}</p>
                        {order.deliveryInstructions && <p style={{ margin: '6px 0 0', color: 'var(--text-secondary)' }}>Instructions: {order.deliveryInstructions}</p>}
                        <p style={{ margin: '8px 0 0', fontSize: 'var(--font-size-xs)', color: 'var(--text-muted)' }}>Destination is read-only in restaurant order management.</p>
                      </section>
                      <section>
                        <h2 style={{ fontSize: 'var(--font-size-sm)', margin: '0 0 8px' }}>Payment and fulfillment</h2>
                        <p style={{ margin: 0 }}>Method: {order.fulfillment || 'Not specified'}</p>
                        <p style={{ margin: '4px 0' }}>Payment: {order.paymentMethod || 'Not specified'} · {order.paymentStatus || 'Status unavailable'}</p>
                        <p style={{ margin: '4px 0' }}>Items: {formatPeso(order.subtotal)} · Delivery: {formatPeso(order.deliveryFee)}</p>
                        {order.riderFirstName && (
                          <p style={{ margin: '4px 0' }}>Assigned rider: <strong>{order.riderFirstName}</strong></p>
                        )}
                        {order.pickupArrivedAt && (
                          <p role="status" style={{ margin: '6px 0 0', fontSize: 'var(--font-size-xs)', fontWeight: 600, color: 'var(--status-info-text, #1d4ed8)' }}>
                            Rider arrived at restaurant ({formatDateTime(order.pickupArrivedAt)})
                          </p>
                        )}
                        {order.pickupArrivedAt && order.fulfillment === 'delivery' && statusKey === 'ready' && (
                          <div aria-label="Rider pickup handoff" style={{ marginTop: 12, padding: 12, border: '1px solid var(--border-primary)', borderRadius: 'var(--radius-md)', background: 'var(--surface-primary)' }}>
                            <p style={{ margin: 0, fontSize: 'var(--font-size-xs)', fontWeight: 600 }}>Rider pickup handoff</p>
                            {order.riderPickupConfirmedAt && (
                              <p role="status" style={{ margin: '6px 0 0', fontSize: 'var(--font-size-xs)' }}>Rider confirmed receiving the order.</p>
                            )}
                            {order.restaurantHandoffConfirmedAt ? (
                              <p role="status" style={{ margin: '6px 0 0', fontSize: 'var(--font-size-xs)' }}>
                                Restaurant handoff confirmed. {order.riderPickupConfirmedAt ? 'Pickup is complete.' : 'Waiting for the rider to confirm pickup.'}
                              </p>
                            ) : canConfirmHandoff ? (
                              <>
                                <p style={{ margin: '6px 0', fontSize: 'var(--font-size-xs)', color: 'var(--text-secondary)' }}>Confirm after handing the order to the rider. Pickup completes once the rider confirms too.</p>
                                <Button
                                  type="button"
                                  size="sm"
                                  disabled={handoffBusyId !== null}
                                  loading={handoffBusyId === order.id}
                                  onClick={() => confirmPickupHandoff(order)}
                                >
                                  Confirm handoff to rider
                                </Button>
                              </>
                            ) : (
                              <p style={{ margin: '6px 0 0', fontSize: 'var(--font-size-xs)', color: 'var(--text-secondary)' }}>Ask an authorized order handler to confirm the handoff.</p>
                            )}
                          </div>
                        )}
                      </section>
                      {(order.isScheduled || order.scheduledDate || order.scheduledTime) && (
                        <section>
                          <h2 style={{ fontSize: 'var(--font-size-sm)', margin: '0 0 8px' }}>Scheduled order</h2>
                          <p style={{ margin: 0 }}>{order.scheduledDate || 'Date not specified'} {order.scheduledTime || ''}</p>
                          {order.preparationRequirements && <p style={{ margin: '4px 0' }}>{order.preparationRequirements}</p>}
                        </section>
                      )}
                    </div>

                    <section style={{ marginBottom: 18 }}>
                      <h2 style={{ fontSize: 'var(--font-size-sm)', margin: '0 0 8px' }}>Items and customer instructions</h2>
                      <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
                        {orderItems(order).map((item, index) => {
                          const quantity = itemQuantity(item);
                          const addOns = Array.isArray(item.addOns) ? item.addOns : [];
                          return (
                            <div key={`${item.id || item.name}-${index}`} style={{ display: 'flex', justifyContent: 'space-between', gap: 16, borderBottom: '1px solid var(--border-secondary)', paddingBottom: 8 }}>
                              <span>
                                {item.name} × {quantity}
                                {addOns.length > 0 && <small style={{ display: 'block', color: 'var(--text-secondary)' }}>
                                  Add-ons: {addOns.map((entry) => typeof entry === 'string' ? entry : `${entry.name}${Number(entry.price) > 0 ? ` (+${formatPeso(entry.price)})` : ''}`).join(', ')}
                                </small>}
                                {item.specialInstructions && <small style={{ display: 'block', color: 'var(--text-secondary)' }}>Instructions: {item.specialInstructions}</small>}
                              </span>
                              <strong>{formatPeso(Number(item.price || 0) * quantity)}</strong>
                            </div>
                          );
                        })}
                      </div>
                      {(order.notes || order.orderNotes) && <p style={{ fontStyle: 'italic', color: 'var(--text-secondary)' }}>“{order.notes || order.orderNotes}”</p>}
                    </section>

                    {order.rejectionReason && <p role="status" style={{ color: 'var(--status-error-text)' }}>Restaurant rejection reason: {order.rejectionReason}</p>}
                    {order.cancellationReason && <p role="status">Cancellation reason: {order.cancellationReason}</p>}
                    {cancellation && (
                      <div role="status" style={{ border: '1px solid var(--border-primary)', borderRadius: 'var(--radius-md)', padding: 12, marginBottom: 16 }}>
                        <strong>Customer cancellation request · {cancellation.status}</strong>
                        <p style={{ margin: '4px 0' }}>Reason: {cancellation.reason}</p>
                        {cancellation.resolutionReason && <p style={{ margin: '4px 0' }}>Restaurant response: {cancellation.resolutionReason}</p>}
                      </div>
                    )}

                    {statusKey === 'pending' ? (
                      <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
                        {access.canAccess(['orders.accept']) && (
                          <Button variant="primary" size="sm" disabled={saving} onClick={() => showActionDialog(order, { type: 'prepare', label: 'Accept & Prepare' })}>
                            Accept &amp; Prepare
                          </Button>
                        )}
                        {access.canAccess(['orders.reject']) && (
                          <Button variant="danger-outline" size="sm" disabled={saving} onClick={() => showActionDialog(order, { type: 'reject', label: 'Reject order' })}>
                            Reject order
                          </Button>
                        )}
                      </div>
                    ) : statusKey === 'accepted' && access.canAccess(['orders.preparation.update']) ? (
                      <Button variant="primary" size="sm" disabled={saving} onClick={() => showActionDialog(order, { type: 'prepare', label: 'Mark Preparing' })}>
                        Mark Preparing
                      </Button>
                    ) : statusKey === 'preparing' && access.canAccess(['orders.preparation.update']) ? (
                      <Button variant="primary" size="sm" disabled={saving} onClick={() => showActionDialog(order, { type: 'ready', label: 'Mark Ready' })}>
                        Mark Ready
                      </Button>
                    ) : statusKey === 'ready' && isPickup && access.canAccess(['orders.preparation.update', 'orders.pickup.manage'], 'any') ? (
                      <Button variant="primary" size="sm" disabled={saving} onClick={() => showActionDialog(order, { type: 'complete', label: 'Mark as Picked Up / Completed' })}>
                        Mark as Picked Up / Completed
                      </Button>
                    ) : statusKey === 'ready' ? (
                      <p style={{ color: 'var(--text-muted)', fontSize: 'var(--font-size-xs)', margin: 0 }}>
                        {isPickup
                          ? 'Order is ready for customer pickup.'
                          : order.riderFirstName
                            ? `Assigned to rider ${order.riderFirstName} · awaiting pickup.`
                            : 'Order is ready for rider assignment.'}
                      </p>
                    ) : statusKey === 'out_for_delivery' ? (
                      <p style={{ color: 'var(--text-muted)', fontSize: 'var(--font-size-xs)', margin: 0 }}>
                        Out for delivery{order.riderFirstName ? ` with ${order.riderFirstName}` : ''}.
                      </p>
                    ) : statusKey === 'delivered' || statusKey === 'completed' ? (
                      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 10, flexWrap: 'wrap' }}>
                        <p style={{ color: 'var(--text-muted)', fontSize: 'var(--font-size-xs)', margin: 0 }}>
                          {statusKey === 'delivered'
                            ? `Delivered${order.deliveredAt ? ` at ${formatDateTime(order.deliveredAt)}` : ''}.`
                            : 'Order completed.'}
                        </p>
                        <Link to={`/restaurant/orders/${order.id}/receipt`} style={{ textDecoration: 'none' }}>
                          <Button variant="secondary" size="sm">
                            View receipt
                          </Button>
                        </Link>
                      </div>
                    ) : null}
                  </div>
                )}
              </article>
            );
          })}

          {pagination.last_page > 1 && (
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginTop: 8 }}>
              <span style={{ fontSize: 'var(--font-size-xs)', color: 'var(--text-muted)' }}>
                Page {pagination.current_page} of {pagination.last_page} ({pagination.total} orders)
              </span>
              <div style={{ display: 'flex', gap: 8 }}>
                <Button variant="outline" size="sm" disabled={pagination.current_page <= 1 || loading} onClick={() => setPage((p) => Math.max(1, p - 1))}>
                  Previous
                </Button>
                <Button variant="outline" size="sm" disabled={pagination.current_page >= pagination.last_page || loading} onClick={() => setPage((p) => p + 1)}>
                  Next
                </Button>
              </div>
            </div>
          )}
        </div>
      )}

      <Modal open={Boolean(pendingAction)} onClose={() => !saving && setPendingAction(null)} title={
        pendingAction?.type === 'reject' ? 'Reject order' : (pendingAction?.label || 'Update order')
      } size="sm" footer={
        <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 8, width: '100%' }}>
          <Button variant="ghost" onClick={() => setPendingAction(null)} disabled={saving}>Keep order unchanged</Button>
          <Button variant={needsReason ? 'danger' : 'primary'} onClick={submitAction} loading={saving} disabled={saving}>
            {pendingAction?.type === 'reject' ? 'Submit rejection' : 'Confirm update'}
          </Button>
        </div>
      }>
        <p>Order {pendingAction?.order?.orderReference || `#${pendingAction?.order?.id}`}</p>
        {pendingAction?.type === 'complete' && (
          <p style={{ fontWeight: 600 }}>
            Confirm {formatPeso(orderAmount(pendingAction.order))} cash received from the customer?
          </p>
        )}
        {pendingAction?.type === 'reject' && <p>Rejection completes this restaurant’s rejection only. Other restaurant sub-orders, if any, remain unchanged.</p>}
        {needsReason && (
          <label style={{ display: 'flex', flexDirection: 'column', gap: 6, marginTop: 12 }}>
            <span>Rejection reason (required)</span>
            <textarea required rows={3} value={actionReason} onChange={(event) => setActionReason(event.target.value)} style={{ ...controlStyle, resize: 'vertical' }} />
          </label>
        )}
      </Modal>
      <WarningDialog
        open={Boolean(warning)}
        title="Order Warning"
        message={warning}
        onClose={() => setWarning('')}
      />
    </OwnerLayout>
  );
}
