import { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import AdminLayout from '../../../layouts/AdminLayout';
import Button from '../../../components/common/Button';
import { StateView } from '../../../components/feedback';
import adminApiService from '../../../services/adminApiService';
import { DataTable, PageHeader, StatusBadge } from '../components';
import { useAdminPageSearch } from '../contexts/useAdminSearch';
import { formatDateTime, formatPeso } from '../utils/format';
import {
  ORDER_STATUS_OPTIONS,
  ORDER_TYPE_OPTIONS,
  PAYMENT_STATUS_OPTIONS,
  buildAdminOrdersQuery,
  mapAdminOrder,
  validateDateRange,
} from '../utils/adminOrdersHelpers';
import './AdminPages.css';
import './AdminReservationsPage.css';

const QUICK_ORDER_STATUS_TABS = [
  { value: 'all', label: 'All' },
  { value: 'pending', label: 'Pending' },
  { value: 'preparing', label: 'Preparing' },
  { value: 'out_for_delivery', label: 'Out for delivery' },
  { value: 'completed', label: 'Completed' },
  { value: 'cancelled', label: 'Cancelled' },
];

function formatOrderTypeLabel(type) {
  if (type === 'delivery') return 'Delivery';
  if (type === 'pickup') return 'Pickup';
  if (type === 'dine_in') return 'Dine-in';
  return type || '—';
}

function formatPaymentMethodLabel(method) {
  const key = String(method || '').toLowerCase();
  if (key === 'e_wallet' || key === 'ewallet') return 'E-Wallet';
  if (key === 'cod' || key === 'cash') return 'COD';
  if (key === 'card' || key === 'credit_card' || key === 'debit_card') return 'Card';
  if (key === 'gcash') return 'GCash';
  if (key === 'maya' || key === 'paymaya') return 'Maya';
  if (!key) return '—';
  return key.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
}

function formatPaymentStatusLabel(status) {
  const found = PAYMENT_STATUS_OPTIONS.find((opt) => opt.value === status);
  if (found && status !== 'all') return found.label;
  if (!status) return '—';
  return String(status).replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
}

function formatOrderStatusLabel(status) {
  const found = ORDER_STATUS_OPTIONS.find((opt) => opt.value === status);
  if (found && status !== 'all') return found.label;
  if (!status) return '—';
  return String(status).replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
}

export default function AdminOrdersPage() {
  const { query: globalQuery } = useAdminPageSearch({
    scopeLabel: 'Orders',
    placeholder: 'Search orders by reference, customer, or restaurant',
  });

  const [orders, setOrders] = useState([]);
  const [meta, setMeta] = useState({ current_page: 1, last_page: 1, per_page: 15, total: 0 });
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const [search, setSearch] = useState('');
  const [orderStatus, setOrderStatus] = useState('all');
  const [orderType, setOrderType] = useState('all');
  const [paymentStatus, setPaymentStatus] = useState('all');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');
  const [direction, setDirection] = useState('desc');
  const [perPage, setPerPage] = useState(15);
  const [page, setPage] = useState(1);
  const [filtersOpen, setFiltersOpen] = useState(false);

  const effectiveSearch = (globalQuery || search).trim();
  const dateRangeError = validateDateRange(dateFrom, dateTo);
  const advancedFilterCount = [
    orderType !== 'all',
    paymentStatus !== 'all',
    Boolean(dateFrom),
    Boolean(dateTo),
  ].filter(Boolean).length;

  const hasActiveFilters = Boolean(
    effectiveSearch ||
      orderStatus !== 'all' ||
      advancedFilterCount > 0,
  );

  const loadOrders = useCallback(async () => {
    if (dateRangeError) {
      setError(dateRangeError);
      setLoading(false);
      return;
    }

    setLoading(true);
    setError('');
    try {
      const params = buildAdminOrdersQuery({
        search: effectiveSearch,
        orderStatus,
        orderType,
        paymentStatus,
        dateFrom,
        dateTo,
        page,
        perPage,
        direction,
      });

      const data = await adminApiService.getOrders(params);
      const items = Array.isArray(data?.items) ? data.items.map(mapAdminOrder) : [];
      setOrders(items);
      setMeta(
        data?.meta || {
          current_page: page,
          last_page: 1,
          per_page: perPage,
          total: items.length,
        },
      );
    } catch (err) {
      setError(err?.message || 'Unable to load platform orders.');
    } finally {
      setLoading(false);
    }
  }, [
    dateFrom,
    dateRangeError,
    dateTo,
    direction,
    effectiveSearch,
    orderStatus,
    orderType,
    page,
    paymentStatus,
    perPage,
  ]);

  useEffect(() => {
    loadOrders();
  }, [loadOrders]);

  const clearFilters = () => {
    setSearch('');
    setOrderStatus('all');
    setOrderType('all');
    setPaymentStatus('all');
    setDateFrom('');
    setDateTo('');
    setDirection('desc');
    setPage(1);
  };

  const columns = [
    {
      key: 'order_reference',
      label: 'Order',
      render: (order) => (
        <div className="admin-status-stack">
          <Link
            to={`/admin/orders/${order.order_id}`}
            style={{ fontWeight: 700, whiteSpace: 'nowrap', color: 'var(--text-primary)', textDecoration: 'none' }}
          >
            {order.order_reference}
          </Link>
          <span className="admin-muted admin-status-stack__meta">
            {order.placed_at ? formatDateTime(order.placed_at) : '—'}
          </span>
        </div>
      ),
    },
    {
      key: 'restaurant_name',
      label: 'Restaurant / Customer',
      render: (order) => (
        <div className="admin-status-stack">
          <strong>{order.restaurant_name || '—'}</strong>
          <span className="admin-muted">{order.customer_name || '—'}</span>
        </div>
      ),
    },
    {
      key: 'order_type',
      label: 'Fulfillment',
      render: (order) => (
        <div className="admin-status-stack">
          <span>{formatOrderTypeLabel(order.order_type)}</span>
          <span className="admin-muted admin-status-stack__meta">
            {order.items_count} {order.items_count === 1 ? 'item' : 'items'} ({order.total_quantity} qty)
            {order.delivery_status ? ` · ${String(order.delivery_status).replace(/_/g, ' ')}` : ''}
          </span>
        </div>
      ),
    },
    {
      key: 'total_amount',
      label: 'Total',
      align: 'right',
      render: (order) => (
        <div
          className="admin-status-stack"
          style={{ justifyItems: 'end' }}
          title={`Subtotal: ${formatPeso(order.subtotal_amount)} · Delivery fee: ${formatPeso(order.delivery_fee)}`}
        >
          <strong style={{ whiteSpace: 'nowrap' }}>{formatPeso(order.total_amount)}</strong>
          <span className="admin-muted admin-status-stack__meta">
            Fee {formatPeso(order.delivery_fee || 0)}
          </span>
        </div>
      ),
    },
    {
      key: 'order_status',
      label: 'Status / Payment',
      render: (order) => (
        <div className="admin-status-stack">
          <div className="admin-status-stack__row">
            <StatusBadge status={formatOrderStatusLabel(order.order_status)} />
          </div>
          <span className="admin-muted admin-status-stack__meta">
            {formatPaymentMethodLabel(order.payment_method)} · {formatPaymentStatusLabel(order.payment_status)}
          </span>
        </div>
      ),
    },
    {
      key: 'actions',
      label: 'Actions',
      render: (order) => (
        <Link to={`/admin/orders/${order.order_id}`} className="admin-row-action-btn">
          View
        </Link>
      ),
    },
  ];

  return (
    <AdminLayout>
      <section className="admin-shell-page">
        <PageHeader
          title="Orders"
          description="Monitor platform-wide customer orders, payment status, and delivery progress."
          actions={(
            <Button variant="secondary" size="sm" onClick={loadOrders} disabled={loading}>
              {loading && orders.length > 0 ? 'Refreshing...' : 'Refresh'}
            </Button>
          )}
        />

        <div className="admin-reservations-filter-card" role="search" aria-label="Filter orders">
          <div className="admin-reservations-quick-tabs" role="tablist" aria-label="Order status quick filters">
            {QUICK_ORDER_STATUS_TABS.map((tab) => {
              const isActive = orderStatus === tab.value;
              return (
                <button
                  key={tab.value}
                  type="button"
                  role="tab"
                  aria-selected={isActive}
                  className={`admin-reservations-tab${isActive ? ' admin-reservations-tab--active' : ''}`}
                  onClick={() => {
                    setOrderStatus(tab.value);
                    setPage(1);
                  }}
                >
                  <span>{tab.label}</span>
                </button>
              );
            })}
          </div>

          <div className="admin-reservations-toolbar">
            <label className="admin-filter-control admin-reservations-toolbar__search">
              Search
              <input
                type="search"
                aria-label="Search orders"
                placeholder="Search by order reference, customer, or restaurant"
                value={search}
                onChange={(event) => {
                  setSearch(event.target.value);
                  setPage(1);
                }}
              />
            </label>

            <label className="admin-filter-control admin-reservations-toolbar__select">
              Order status
              <select
                aria-label="Filter by order status"
                value={orderStatus}
                onChange={(event) => {
                  setOrderStatus(event.target.value);
                  setPage(1);
                }}
              >
                {ORDER_STATUS_OPTIONS.map((opt) => (
                  <option key={opt.value} value={opt.value}>{opt.label}</option>
                ))}
              </select>
            </label>

            <label className="admin-filter-control admin-reservations-toolbar__select">
              Sort
              <select
                aria-label="Sort direction"
                value={direction}
                onChange={(event) => {
                  setDirection(event.target.value);
                  setPage(1);
                }}
              >
                <option value="desc">Newest first</option>
                <option value="asc">Oldest first</option>
              </select>
            </label>

            <div className="admin-reservations-toolbar__actions">
              <button
                type="button"
                className={`admin-reservations-filter-toggle${filtersOpen || advancedFilterCount > 0 ? ' admin-reservations-filter-toggle--active' : ''}`}
                aria-expanded={filtersOpen}
                onClick={() => setFiltersOpen((prev) => !prev)}
              >
                <span>More filters</span>
                {advancedFilterCount > 0 && (
                  <span className="admin-reservations-filter-badge">{advancedFilterCount}</span>
                )}
              </button>

              {hasActiveFilters && (
                <button
                  type="button"
                  className="admin-action-button"
                  onClick={clearFilters}
                >
                  Reset
                </button>
              )}
            </div>
          </div>

          {filtersOpen && (
            <div className="admin-reservations-advanced">
              <label className="admin-filter-control">
                Order type
                <select
                  aria-label="Filter by order type"
                  value={orderType}
                  onChange={(event) => {
                    setOrderType(event.target.value);
                    setPage(1);
                  }}
                >
                  {ORDER_TYPE_OPTIONS.map((opt) => (
                    <option key={opt.value} value={opt.value}>{opt.label}</option>
                  ))}
                </select>
              </label>

              <label className="admin-filter-control">
                Payment status
                <select
                  aria-label="Filter by payment status"
                  value={paymentStatus}
                  onChange={(event) => {
                    setPaymentStatus(event.target.value);
                    setPage(1);
                  }}
                >
                  {PAYMENT_STATUS_OPTIONS.map((opt) => (
                    <option key={opt.value} value={opt.value}>{opt.label}</option>
                  ))}
                </select>
              </label>

              <label className="admin-filter-control">
                From date
                <input
                  type="date"
                  aria-label="Filter from date"
                  value={dateFrom}
                  onChange={(event) => {
                    setDateFrom(event.target.value);
                    setPage(1);
                  }}
                />
              </label>

              <label className="admin-filter-control">
                To date
                <input
                  type="date"
                  aria-label="Filter to date"
                  value={dateTo}
                  onChange={(event) => {
                    setDateTo(event.target.value);
                    setPage(1);
                  }}
                />
              </label>
            </div>
          )}

          {advancedFilterCount > 0 && !filtersOpen && (
            <div className="admin-reservations-active-chips" aria-label="Active advanced filters">
              {orderType !== 'all' && (
                <button
                  type="button"
                  className="admin-reservations-active-chip"
                  onClick={() => { setOrderType('all'); setPage(1); }}
                >
                  <span>Type: {formatOrderTypeLabel(orderType)}</span>
                  <span aria-hidden="true">×</span>
                </button>
              )}
              {paymentStatus !== 'all' && (
                <button
                  type="button"
                  className="admin-reservations-active-chip"
                  onClick={() => { setPaymentStatus('all'); setPage(1); }}
                >
                  <span>Payment: {formatPaymentStatusLabel(paymentStatus)}</span>
                  <span aria-hidden="true">×</span>
                </button>
              )}
              {dateFrom && (
                <button
                  type="button"
                  className="admin-reservations-active-chip"
                  onClick={() => { setDateFrom(''); setPage(1); }}
                >
                  <span>From: {dateFrom}</span>
                  <span aria-hidden="true">×</span>
                </button>
              )}
              {dateTo && (
                <button
                  type="button"
                  className="admin-reservations-active-chip"
                  onClick={() => { setDateTo(''); setPage(1); }}
                >
                  <span>To: {dateTo}</span>
                  <span aria-hidden="true">×</span>
                </button>
              )}
            </div>
          )}
        </div>

        {error && orders.length > 0 && (
          <div role="alert" className="admin-error-banner" style={{ marginBottom: 12 }}>
            {error}
          </div>
        )}

        {loading && orders.length === 0 ? (
          <StateView state="loading" title="Loading orders..." description="Fetching platform-wide order records." />
        ) : error && orders.length === 0 ? (
          <StateView
            state="error"
            title="Unable to load orders"
            description={error}
            onRetry={loadOrders}
          />
        ) : orders.length === 0 ? (
          <StateView
            state="empty"
            title={hasActiveFilters ? 'No matching orders found' : 'No orders yet'}
            description={
              hasActiveFilters
                ? 'Try adjusting your search or filter criteria.'
                : 'Customer orders will appear here once placed.'
            }
            action={
              hasActiveFilters ? (
                <Button variant="outline" size="sm" onClick={clearFilters}>Clear filters</Button>
              ) : null
            }
          />
        ) : (
          <>
            <DataTable
              columns={columns}
              rows={orders}
              paging={false}
              info={false}
              emptyTitle="No orders found"
              emptyDescription="No orders match your current filters."
            />

            {meta.total > 0 && (
              <div className="admin-reservations-pagination">
                <div style={{ display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap' }}>
                  <span className="admin-muted">
                    Page {meta.current_page} of {meta.last_page} · {meta.total} total order{meta.total === 1 ? '' : 's'}
                  </span>
                  <label className="admin-reservations-per-page">
                    Rows:
                    <select
                      aria-label="Orders per page"
                      value={perPage}
                      onChange={(event) => {
                        setPerPage(Number(event.target.value));
                        setPage(1);
                      }}
                    >
                      <option value={15}>15</option>
                      <option value={25}>25</option>
                      <option value={50}>50</option>
                    </select>
                  </label>
                </div>
                <div className="admin-action-row">
                  <button
                    className="admin-row-action-btn"
                    type="button"
                    disabled={loading || meta.current_page <= 1}
                    onClick={() => setPage((p) => Math.max(1, p - 1))}
                  >
                    Previous
                  </button>
                  <button
                    className="admin-row-action-btn"
                    type="button"
                    disabled={loading || meta.current_page >= meta.last_page}
                    onClick={() => setPage((p) => Math.min(meta.last_page || 1, p + 1))}
                  >
                    Next
                  </button>
                </div>
              </div>
            )}
          </>
        )}
      </section>
    </AdminLayout>
  );
}
