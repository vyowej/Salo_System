import { useCallback, useEffect, useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import AdminLayout from '../../../layouts/AdminLayout';
import Button from '../../../components/common/Button';
import { StateView } from '../../../components/feedback';
import adminApiService from '../../../services/adminApiService';
import { PageHeader, StatCard, StatusBadge } from '../components';
import { hasAdminPermission } from '../constants';
import useAdminSession from '../contexts/useAdminSession';
import { useAdminPageSearch } from '../contexts/useAdminSearch';
import { formatDateTime, formatPeso } from '../utils/format';
import './AdminPages.css';
import './AdminDashboard.css';

export default function AdminDashboard() {
  useAdminPageSearch({ disabled: true });
  const { currentAdmin } = useAdminSession();

  const [metrics, setMetrics] = useState(null);
  const [recentOrders, setRecentOrders] = useState([]);
  const [recentReservations, setRecentReservations] = useState([]);
  const [reportSummary, setReportSummary] = useState(null);
  const [lastUpdated, setLastUpdated] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const role = currentAdmin?.role;
  const canViewApplications = hasAdminPermission(role, 'applications', 'view');
  const canViewAccounts = hasAdminPermission(role, 'accounts', 'view');
  const canViewRestaurants = hasAdminPermission(role, 'restaurants', 'view');
  const canViewRiders = hasAdminPermission(role, 'riders', 'view');
  const canViewOrders = hasAdminPermission(role, 'orders', 'view');
  const canViewReservations = hasAdminPermission(role, 'reservations', 'view');
  const canViewFinance = hasAdminPermission(role, 'finance', 'view');
  const canViewReports = hasAdminPermission(role, 'reports', 'view');

  const loadDashboard = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const [dashboardRes, ordersRes, reservationsRes, reportsRes] = await Promise.allSettled([
        adminApiService.getDashboard(),
        canViewOrders ? adminApiService.getOrders({ per_page: 5 }) : Promise.resolve(null),
        canViewReservations ? adminApiService.getReservations({ per_page: 5 }) : Promise.resolve(null),
        canViewReports ? adminApiService.getReportsSummary() : Promise.resolve(null),
      ]);

      if (dashboardRes.status === 'fulfilled') {
        setMetrics(dashboardRes.value);
      } else {
        setError(dashboardRes.reason?.message || 'Unable to load platform overview.');
      }

      if (ordersRes.status === 'fulfilled' && ordersRes.value) {
        setRecentOrders(Array.isArray(ordersRes.value.items) ? ordersRes.value.items : []);
      }

      if (reservationsRes.status === 'fulfilled' && reservationsRes.value) {
        setRecentReservations(Array.isArray(reservationsRes.value.items) ? reservationsRes.value.items : []);
      }

      if (reportsRes.status === 'fulfilled' && reportsRes.value) {
        setReportSummary(reportsRes.value);
      }

      setLastUpdated(new Date());
    } catch (err) {
      setError(err?.message || 'Unable to load platform overview.');
    } finally {
      setLoading(false);
    }
  }, [canViewOrders, canViewReports, canViewReservations]);

  useEffect(() => {
    loadDashboard();
  }, [loadDashboard]);

  const users = metrics?.users || {};
  const restaurants = metrics?.restaurants || {};
  const riders = metrics?.riders || {};
  const orders = metrics?.orders || {};
  const reservations = metrics?.reservations || {};

  const queueItems = useMemo(() => {
    const queues = metrics?.pending_queues || {};
    const items = [
      canViewApplications && {
        key: 'restaurant_apps',
        label: 'Restaurant Applications',
        count: Number(queues.restaurant_applications || 0),
        unit: 'pending review',
        to: '/admin/applications?type=restaurant',
      },
      canViewApplications && {
        key: 'rider_apps',
        label: 'Rider Applications',
        count: Number(queues.rider_applications || 0),
        unit: 'pending review',
        to: '/admin/applications?type=rider',
      },
      canViewApplications && {
        key: 'branch_permits',
        label: 'Branch Permits',
        count: Number(queues.branch_permits || 0),
        unit: 'pending review',
        to: '/admin/branch-permits',
      },
      canViewOrders && {
        key: 'disputes',
        label: 'Failed Deliveries / Disputes',
        count: Number(queues.failed_deliveries || 0),
        unit: 'open case(s)',
        to: '/admin/orders/disputes',
      },
      canViewFinance && {
        key: 'cod',
        label: 'COD Remittances Submitted',
        count: Number(queues.cod_submitted || 0),
        unit: 'awaiting verification',
        to: '/admin/finance',
      },
    ];
    return items.filter(Boolean);
  }, [canViewApplications, canViewFinance, canViewOrders, metrics?.pending_queues]);

  const totalPendingQueues = useMemo(
    () => queueItems.reduce((sum, item) => sum + item.count, 0),
    [queueItems],
  );

  const topRestaurants = useMemo(() => {
    const list = Array.isArray(reportSummary?.top_restaurants) ? reportSummary.top_restaurants : [];
    return list.slice(0, 5);
  }, [reportSummary]);

  const maxTopGmv = useMemo(
    () => Math.max(1, ...topRestaurants.map((r) => Number(r.gmv || 0))),
    [topRestaurants],
  );

  return (
    <AdminLayout>
      <section className="admin-shell-page">
        <PageHeader
          title="Platform overview"
          description="Live platform KPIs, active operations, and pending review queues."
          actions={(
            <div style={{ display: 'flex', alignItems: 'center', gap: 'var(--space-2)', flexWrap: 'wrap' }}>
              {lastUpdated && (
                <span className="admin-muted">
                  Updated {lastUpdated.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}
                </span>
              )}
              <Button variant="outline" size="sm" onClick={loadDashboard} disabled={loading}>
                {loading ? 'Refreshing...' : 'Refresh'}
              </Button>
              {canViewApplications && (
                <Link to="/admin/applications"><Button variant="primary" size="sm">Review Applications</Button></Link>
              )}
              {canViewAccounts && (
                <Link to="/admin/accounts"><Button variant="outline" size="sm">Manage Users</Button></Link>
              )}
            </div>
          )}
        />

        {error && (
          <div className="admin-inline-notice" role="alert" style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 12, marginBottom: 16 }}>
            <span>{error}</span>
            <button type="button" className="admin-action-button" onClick={loadDashboard}>Retry</button>
          </div>
        )}

        {loading && !metrics ? (
          <StateView state="loading" title="Loading platform metrics..." />
        ) : (
          <>
            <div className="admin-dashboard-kpis">
              <StatCard
                label="Total GMV"
                value={formatPeso(orders.gmv_total || 0)}
                hint={`${orders.total || 0} total orders (${orders.today || 0} today)`}
                to={canViewOrders ? '/admin/orders' : undefined}
              />
              <StatCard
                label="Orders in Progress"
                value={orders.active || 0}
                hint={`${orders.completed || 0} completed · ${orders.failed || 0} failed`}
                to={canViewOrders ? '/admin/orders' : undefined}
                warning={Number(orders.failed || 0) > 0}
              />
              <StatCard
                label="Table Reservations"
                value={reservations.total || 0}
                hint={`${reservations.active || 0} active · ${reservations.completed || 0} completed`}
                to={canViewReservations ? '/admin/reservations' : undefined}
              />
              <StatCard
                label="Accounts"
                value={users.total || 0}
                hint={`${users.active || 0} active users`}
                to={canViewAccounts ? '/admin/accounts' : undefined}
              />
              <StatCard
                label="Restaurants"
                value={`${restaurants.active || 0} / ${restaurants.total || 0}`}
                hint="Active / total branches"
                to={canViewRestaurants ? '/admin/restaurants' : undefined}
              />
              <StatCard
                label="Riders"
                value={`${riders.online || 0} online`}
                hint={`${riders.active || 0} active / ${riders.total || 0} total`}
                to={canViewRiders ? '/admin/riders' : undefined}
              />
            </div>

            {queueItems.length > 0 && (
              <section className="admin-dashboard-panel" aria-label="Operational queues">
                <div className="admin-dashboard-panel__header">
                  <h2 className="admin-dashboard-panel__title">Operational Queues</h2>
                  <span
                    className={`admin-dashboard-status-pill ${
                      totalPendingQueues > 0
                        ? 'admin-dashboard-status-pill--attention'
                        : 'admin-dashboard-status-pill--clear'
                    }`}
                  >
                    {totalPendingQueues > 0 ? `${totalPendingQueues} item${totalPendingQueues === 1 ? '' : 's'} need review` : 'All clear'}
                  </span>
                </div>
                <div className="admin-dashboard-queues">
                  {queueItems.map((item) => (
                    <Link
                      key={item.key}
                      to={item.to}
                      className={`admin-dashboard-queue-card${item.count > 0 ? ' admin-dashboard-queue-card--attention' : ''}`}
                    >
                      <span className="admin-dashboard-queue-card__label">{item.label}</span>
                      <span className="admin-dashboard-queue-card__count">
                        <span className="admin-dashboard-queue-card__num">{item.count}</span>
                        <span>{item.unit}</span>
                      </span>
                    </Link>
                  ))}
                </div>
              </section>
            )}

            {(canViewOrders || canViewReservations) && (
              <div className="admin-dashboard-split">
                {canViewOrders && (
                  <section className="admin-dashboard-panel" aria-label="Recent orders">
                    <div className="admin-dashboard-panel__header">
                      <h2 className="admin-dashboard-panel__title">Recent Orders</h2>
                      <Link to="/admin/orders" className="admin-dashboard-panel__link">View all →</Link>
                    </div>
                    {recentOrders.length === 0 ? (
                      <p className="admin-dashboard-empty">No recent orders recorded yet.</p>
                    ) : (
                      <ul className="admin-dashboard-feed">
                        {recentOrders.map((order) => (
                          <li key={order.order_id}>
                            <Link to={`/admin/orders/${order.order_id}`} className="admin-dashboard-feed__item">
                              <div className="admin-dashboard-feed__main">
                                <span className="admin-dashboard-feed__title">
                                  {order.order_reference || `#${order.order_id}`} · {order.restaurant_name || 'Restaurant'}
                                </span>
                                <span className="admin-dashboard-feed__meta">
                                  {order.customer_name || 'Customer'} · {order.placed_at ? formatDateTime(order.placed_at) : '—'}
                                </span>
                              </div>
                              <div className="admin-dashboard-feed__side">
                                <span className="admin-dashboard-feed__amount">{formatPeso(order.total_amount || 0)}</span>
                                <StatusBadge status={order.order_status} />
                              </div>
                            </Link>
                          </li>
                        ))}
                      </ul>
                    )}
                  </section>
                )}

                {canViewReservations && (
                  <section className="admin-dashboard-panel" aria-label="Recent reservations">
                    <div className="admin-dashboard-panel__header">
                      <h2 className="admin-dashboard-panel__title">Recent Reservations</h2>
                      <Link to="/admin/reservations" className="admin-dashboard-panel__link">View all →</Link>
                    </div>
                    {recentReservations.length === 0 ? (
                      <p className="admin-dashboard-empty">No recent table reservations recorded yet.</p>
                    ) : (
                      <ul className="admin-dashboard-feed">
                        {recentReservations.map((res) => (
                          <li key={res.reservation_id}>
                            <Link to={`/admin/reservations/${res.reservation_id}`} className="admin-dashboard-feed__item">
                              <div className="admin-dashboard-feed__main">
                                <span className="admin-dashboard-feed__title">
                                  {res.reservation_reference || `#${res.reservation_id}`} · {res.restaurant_name || 'Restaurant'}
                                </span>
                                <span className="admin-dashboard-feed__meta">
                                  {res.contact_name || res.customer_name || 'Guest'} · {res.party_size || 0} guest{res.party_size === 1 ? '' : 's'}
                                  {res.reservation_start ? ` · ${formatDateTime(res.reservation_start)}` : ''}
                                </span>
                              </div>
                              <div className="admin-dashboard-feed__side">
                                <StatusBadge status={res.status_label || res.status} />
                              </div>
                            </Link>
                          </li>
                        ))}
                      </ul>
                    )}
                  </section>
                )}
              </div>
            )}

            {canViewReports && reportSummary && (
              <section className="admin-dashboard-panel admin-dashboard-section" aria-label="Top restaurants and 30-day finance snapshot">
                <div className="admin-dashboard-panel__header">
                  <h2 className="admin-dashboard-panel__title">
                    Top Restaurants &amp; Finance Snapshot
                    {reportSummary.range?.from && reportSummary.range?.to ? (
                      <span className="admin-muted" style={{ marginLeft: 8, fontWeight: 400 }}>
                        ({reportSummary.range.from} to {reportSummary.range.to})
                      </span>
                    ) : null}
                  </h2>
                  <Link to="/admin/reports" className="admin-dashboard-panel__link">Full reports →</Link>
                </div>

                <div className="admin-dashboard-finance-grid">
                  <div>
                    {topRestaurants.length === 0 ? (
                      <p className="admin-dashboard-empty">No restaurant order activity in this period.</p>
                    ) : (
                      <ul className="admin-dashboard-top-list">
                        {topRestaurants.map((rest) => {
                          const gmv = Number(rest.gmv || 0);
                          const widthPct = Math.max(4, Math.round((gmv / maxTopGmv) * 100));
                          return (
                            <li key={rest.restaurant_id} className="admin-dashboard-top-item">
                              <div className="admin-dashboard-top-item__row">
                                <strong>{rest.restaurant_name}</strong>
                                <span>
                                  <strong>{formatPeso(gmv)}</strong>{' '}
                                  <span className="admin-muted">· {rest.orders_count || 0} order{rest.orders_count === 1 ? '' : 's'}</span>
                                </span>
                              </div>
                              <div className="admin-dashboard-top-item__bar-track" aria-hidden="true">
                                <div className="admin-dashboard-top-item__bar-fill" style={{ width: `${widthPct}%` }} />
                              </div>
                            </li>
                          );
                        })}
                      </ul>
                    )}
                  </div>

                  <div className="admin-dashboard-finance-kpis">
                    <div className="admin-dashboard-finance-tile">
                      <span className="admin-dashboard-finance-tile__label">Completed GMV</span>
                      <span className="admin-dashboard-finance-tile__value">
                        {formatPeso(Number(reportSummary.orders?.completed_gmv || 0))}
                      </span>
                    </div>
                    <div className="admin-dashboard-finance-tile">
                      <span className="admin-dashboard-finance-tile__label">Delivery Fees</span>
                      <span className="admin-dashboard-finance-tile__value">
                        {formatPeso(Number(reportSummary.orders?.delivery_fees || 0))}
                      </span>
                    </div>
                    <div className="admin-dashboard-finance-tile">
                      <span className="admin-dashboard-finance-tile__label">Deposits Held</span>
                      <span className="admin-dashboard-finance-tile__value">
                        {formatPeso(Number(reportSummary.reservations?.deposits_held || 0))}
                      </span>
                    </div>
                    <div className="admin-dashboard-finance-tile">
                      <span className="admin-dashboard-finance-tile__label">Confirmed Refunds</span>
                      <span className="admin-dashboard-finance-tile__value">
                        {formatPeso(Number(reportSummary.refunds?.confirmed_total || 0))}
                      </span>
                    </div>
                  </div>
                </div>
              </section>
            )}
          </>
        )}
      </section>
    </AdminLayout>
  );
}
