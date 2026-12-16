import UiIcon from '../../../components/common/AppIcons';
import { useState, useEffect, useCallback } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import OwnerLayout from '../../../layouts/OwnerLayout';
import ownerService from '../../../services/ownerService';
import Badge from '../../../components/common/Badge';
import Button from '../../../components/common/Button';
import WarningDialog from '../../../components/common/WarningDialog';
import { useRestaurantAccess } from '../access/useRestaurantAccess';
import { ErrorState, LoadingSpinner } from '../../../components/feedback';
import SetupChecklistCard from '../components/SetupChecklistCard';
import { useRoleOnboarding } from '../../../hooks/useRoleOnboarding';
import {
  formatPeso,
  getOrderStatusBadge,
  formatOrderStatusLabel,
  toLocalDateKey,
  computeDashboardStatsFromOrders,
} from '../utils/ownerDashboardUtils';
import StatCard from '../components/dashboard/OwnerDashboardStatCard';
import OwnerDashboardReservationsSection from '../components/dashboard/OwnerDashboardReservationsSection';
import OwnerDashboardMenuHealthSection from '../components/dashboard/OwnerDashboardMenuHealthSection';
import QuickHealthCheckDeck from '../components/dashboard/QuickHealthCheckDeck';
import { BRANCH_WORKSPACE_COPY } from '../content/branchContent';
import './team/r7Dashboard.css';

// ── Main Dashboard ───────────────────────────────────────────────
export default function OwnerDashboard() {
  const access = useRestaurantAccess();
  const { selectedRestaurantId } = access;
  const businessOnboarding = useRoleOnboarding('business', {
    access,
    selectedRestaurantId,
  });
  const navigate = useNavigate();
  const [stats, setStats] = useState(null);
  const [recentOrders, setRecentOrders] = useState([]);
  const [upcomingReservations, setUpcomingReservations] = useState([]);
  const [restaurant, setRestaurant] = useState(null);
  const [publishStatus, setPublishStatus] = useState(null);
  const [menuLoaded, setMenuLoaded] = useState(false);
  const [warning, setWarning] = useState('');
  const [summary, setSummary] = useState(null);
  const [summaryWarnings, setSummaryWarnings] = useState([]);
  const [branchesList, setBranchesList] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);

  const loadDashboard = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const canViewCustomer = access.canAccess(['orders.customer.view']);
      const canOrderHandle = access.canAccess(['orders.view']);
      const canViewMenu = access.canAccess(['menu.view']);
      let didLoadMenuItems = false;

      const [profileResult, ordersResult, branchesResult, menuItemsResult, publishStatusResult] = await Promise.all([
        access.isOwner && selectedRestaurantId
          ? ownerService.getProfile(selectedRestaurantId).catch(() => null)
          : Promise.resolve(null),
        canOrderHandle
          ? ownerService.fetchRestaurantOrders({
              page: 1,
              perPage: 50,
              restaurantId: selectedRestaurantId,
            })
          : Promise.resolve({ orders: [] }),
        access.restaurants.length > 1
          ? ownerService.getBranches().catch(() => [])
          : Promise.resolve([]),
        canViewMenu && selectedRestaurantId
          ? ownerService.fetchMenuItems(selectedRestaurantId).then((items) => {
              didLoadMenuItems = true;
              return Array.isArray(items) ? items : [];
            }).catch(() => [])
          : Promise.resolve([]),
        canViewMenu && selectedRestaurantId
          ? ownerService.getMenuPublishStatus(selectedRestaurantId).catch(() => null)
          : Promise.resolve(null),
      ]);
      setBranchesList(Array.isArray(branchesResult) ? branchesResult : []);
      setMenuLoaded(didLoadMenuItems);
      setPublishStatus(publishStatusResult || null);

      const rest = profileResult || access.selectedRestaurant || null;
      const rawOrders = Array.isArray(ordersResult?.orders) ? ordersResult.orders : [];
      const orders = rawOrders.map((order) => ({
        ...order,
        customerName: canViewCustomer ? order.customerName : 'Customer',
        itemCount: Array.isArray(order.items)
          ? order.items.reduce((sum, item) => sum + Number(item.quantity || 1), 0)
          : 0,
      }));

      const localToday = new Date();
      const todayKey = toLocalDateKey(localToday);
      const warnings = [];

      let reservations = [];
      let pendingTotalUpcoming = null;
      const canViewReservations = access.canAccess(['reservations.view']);
      if (canViewReservations) {
        try {
          const resResult = await ownerService.getReservations(selectedRestaurantId, {
            date: todayKey,
            perPage: 50,
          });
          reservations = Array.isArray(resResult) ? resResult : (resResult?.items || []);
          if (typeof resResult?.summary?.pendingTotalUpcoming === 'number') {
            pendingTotalUpcoming = resResult.summary.pendingTotalUpcoming;
          }
        } catch {
          warnings.push('Reservations');
        }
      }

      const computed = computeDashboardStatsFromOrders(
        orders,
        reservations,
        localToday,
        menuItemsResult,
      );
      if (pendingTotalUpcoming !== null) {
        computed.stats.pendingReservations = pendingTotalUpcoming;
      }

      const nextSummary = {
        weeklyRevenue: computed.weeklyRevenue,
        monthlyRevenue: computed.monthlyRevenue,
        todayReservations: reservations.filter((reservation) => reservation.date === todayKey).length,
        availableTables: null,
        lowStockItems: null,
        soldOutItems: null,
      };
      const canViewTables = access.canAccess(['tables.view']);
      if (canViewTables) {
        try {
          const tablesResult = await ownerService.getTables(selectedRestaurantId, todayKey);
          if (typeof tablesResult?.summary?.availableNow === 'number') {
            nextSummary.availableTables = tablesResult.summary.availableNow;
          } else {
            const tableItems = Array.isArray(tablesResult)
              ? tablesResult
              : (Array.isArray(tablesResult?.items) ? tablesResult.items : []);
            nextSummary.availableTables = tableItems.filter(
              (table) => String(table.status || '').toLowerCase() === 'available',
            ).length;
          }
        } catch {
          warnings.push('Table availability');
        }
      }
      if (access.canAccess(['inventory.view'])) {
        try {
          const inventory = ownerService.getInventoryItems(selectedRestaurantId);
          nextSummary.lowStockItems = inventory.filter((item) => item.stockStatus === 'Low Stock').length;
          nextSummary.soldOutItems = inventory.filter((item) => item.kind === 'menu' && item.stockStatus === 'Out of Stock').length;
        } catch {
          warnings.push('Inventory summaries');
        }
      }

      setRestaurant(rest);
      setStats(computed.stats);
      setSummary(nextSummary);
      setSummaryWarnings(warnings);
      setRecentOrders(orders.slice(0, 5));
      setUpcomingReservations(reservations
        .filter((r) => r.status === 'Pending' || r.status === 'Confirmed')
        .slice(0, 3));
    } catch (loadError) {
      setError(loadError?.message || 'Unable to load restaurant overview.');
    } finally {
      setLoading(false);
    }
  }, [access, selectedRestaurantId]);

  useEffect(() => {
    loadDashboard();
  }, [loadDashboard]);

  async function handleOrderAction(orderId, action) {
    try {
      if (action === 'accept') {
        await ownerService.acceptOrder(orderId, selectedRestaurantId);
      } else if (action === 'prepare') {
        await ownerService.prepareOrder(orderId, selectedRestaurantId);
      } else if (action === 'ready') {
        await ownerService.readyOrder(orderId, selectedRestaurantId);
      } else if (action === 'complete') {
        await ownerService.completeOrder(orderId, selectedRestaurantId);
      }
      await loadDashboard();
    } catch (actionError) {
      setWarning(actionError?.message || 'Unable to update order status.');
    }
  }

  if (loading) {
    return <OwnerLayout><LoadingSpinner size="lg" label="Loading restaurant overview..." /></OwnerLayout>;
  }
  if (error) {
    return <OwnerLayout><ErrorState description={error} onRetry={loadDashboard} /></OwnerLayout>;
  }
  if (!stats || !restaurant) {
    return <OwnerLayout><ErrorState description="Restaurant overview data is unavailable." onRetry={loadDashboard} /></OwnerLayout>;
  }

  return (
    <OwnerLayout>
      <SetupChecklistCard
        userId={businessOnboarding.userId}
        restaurantId={selectedRestaurantId}
        isApprovedOwner={businessOnboarding.isApprovedOwner}
        checklist={businessOnboarding.businessChecklist}
      />

      {menuLoaded
        && !publishStatus?.is_published
        && (Number(stats.totalMenuItems ?? 0) === 0 || publishStatus !== null) && (
        <div
          role="status"
          style={{
            marginBottom: 'var(--space-5)',
            padding: '12px 16px',
            borderRadius: 'var(--radius-md)',
            background: '#fffbeb',
            border: '1px solid #fde68a',
            color: '#92400e',
            fontSize: 'var(--font-size-sm)',
            display: 'flex',
            justifyContent: 'space-between',
            alignItems: 'center',
            gap: '12px',
            flexWrap: 'wrap',
          }}
        >
          <span>
            <strong>Not visible to customers yet:</strong>{' '}
            {Number(stats.totalMenuItems ?? 0) === 0
              ? 'Add at least 1 menu item to make this restaurant visible to customers.'
              : 'Publish your menu so this restaurant appears to customers.'}
          </span>
          <Link to="/owner/menu" className="salo-partner-status-link">
            Go to Menu →
          </Link>
        </div>
      )}

      {access.restaurants.length > 1 && branchesList.length > 0 && (
        <section
          aria-label={BRANCH_WORKSPACE_COPY.allBranchesTitle}
          style={{
            marginBottom: 'var(--space-6)',
            padding: 'var(--space-4)',
            borderRadius: 'var(--radius-lg)',
            border: '1px solid var(--border-primary)',
            background: 'var(--surface-primary)',
          }}
        >
          <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'baseline', marginBottom: 'var(--space-3)', gap: 'var(--space-2)', flexWrap: 'wrap' }}>
            <div>
              <h2 className="section-title" style={{ margin: 0 }}>{BRANCH_WORKSPACE_COPY.allBranchesTitle}</h2>
              <p style={{ margin: '2px 0 0', fontSize: 'var(--font-size-xs)', color: 'var(--text-secondary)' }}>
                {BRANCH_WORKSPACE_COPY.allBranchesSubtitle}
              </p>
            </div>
          </div>
          <div style={{ display: 'grid', gap: 'var(--space-2)' }}>
            {branchesList.map((branch) => {
              const isCurrent = String(branch.restaurant_id) === String(selectedRestaurantId);
              return (
                <div
                  key={branch.restaurant_id}
                  style={{
                    display: 'flex',
                    alignItems: 'center',
                    justifyContent: 'space-between',
                    gap: 'var(--space-3)',
                    flexWrap: 'wrap',
                    padding: 'var(--space-3)',
                    borderRadius: 'var(--radius-md)',
                    border: '1px solid var(--border-secondary)',
                    background: isCurrent ? 'var(--accent-subtle)' : 'var(--bg-secondary)',
                  }}
                >
                  <div style={{ minWidth: 0 }}>
                    <strong style={{ fontSize: 'var(--font-size-sm)' }}>
                      {branch.branch_name || branch.display_name}
                    </strong>
                    {branch.short_address && (
                      <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--text-secondary)' }}>
                        {branch.short_address}
                      </div>
                    )}
                  </div>
                  <div style={{ display: 'flex', alignItems: 'center', gap: 'var(--space-2)', flexWrap: 'wrap' }}>
                    <Badge variant={branch.restaurant_status === 'active' ? 'success' : 'warning'} size="sm">
                      {branch.restaurant_status}
                    </Badge>
                    <Badge variant={branch.accepting_orders ? 'success' : 'neutral'} size="sm">
                      {branch.accepting_orders ? BRANCH_WORKSPACE_COPY.switcherAcceptingOrders : BRANCH_WORKSPACE_COPY.switcherPausedOrders}
                    </Badge>
                    <span style={{ fontSize: 'var(--font-size-xs)', color: 'var(--text-secondary)' }}>
                      {branch.pending_order_count} pending
                    </span>
                    <Button
                      type="button"
                      variant={isCurrent ? 'secondary' : 'outline'}
                      size="sm"
                      disabled={isCurrent}
                      onClick={() => access.selectRestaurant(String(branch.restaurant_id))}
                    >
                      {isCurrent ? BRANCH_WORKSPACE_COPY.switcherCurrentBadge : BRANCH_WORKSPACE_COPY.allBranchesManageAction}
                    </Button>
                  </div>
                </div>
              );
            })}
          </div>
        </section>
      )}

      {/* ── 4 Stat Cards ─────────────────────────────── */}
      <div className="owner-dashboard-stats-grid">
        <StatCard
          label="Today's Revenue"
          value={formatPeso(stats.todayRevenue)}
          sub="From completed deliveries & pickups"
          trend="+12% vs yesterday"
          tone="gold"
          icon={<UiIcon name="coins" size={18} />}
          to="/owner/reports"
        />
        <StatCard
          label="Orders Today"
          value={stats.ordersToday}
          sub={`${stats.pendingOrders} pending · ${stats.preparingOrders} preparing · ${stats.completedToday} done`}
          tone="orange"
          icon={<UiIcon name="receipt" size={18} />}
          to="/owner/orders"
        />
        <StatCard
          label="Pending Reservations"
          value={stats.pendingReservations}
          sub={stats.pendingReservations > 0 ? <><UiIcon name="alert" size={13} /> Needs attention</> : 'All reservations handled'}
          tone="green"
          icon={<UiIcon name="calendar" size={18} />}
          to="/owner/reservations"
        />
        <StatCard
          label="Avg Order Value"
          value={formatPeso(stats.avgOrderValue)}
          sub="Lifetime average per order"
          tone="brown"
          icon={<UiIcon name="bar-chart" size={18} />}
        />
      </div>

      <QuickHealthCheckDeck
        stats={stats}
        summary={summary}
        summaryWarnings={summaryWarnings}
      />

      {/* ── Live Orders Quick Strip ───────────────────── */}
      <section style={{ marginBottom: 'var(--space-8)' }}>
        <div
          style={{
            display: 'flex',
            justifyContent: 'space-between',
            alignItems: 'center',
            marginBottom: 'var(--space-4)',
          }}
        >
          <div>
            <span
              style={{
                fontSize: 11,
                fontWeight: 700,
                color: 'var(--accent)',
                textTransform: 'uppercase',
                letterSpacing: '0.06em',
                display: 'block',
                marginBottom: 2,
              }}
            >
              Real-time
            </span>
            <h2 className="section-title" style={{ margin: 0 }}>
              Live Orders
            </h2>
          </div>
          <Link to="/owner/orders" style={{ textDecoration: 'none' }}>
            <Button variant="ghost" size="sm">
              View All Orders →
            </Button>
          </Link>
        </div>

        <div className="r7-live-table-card">
          <div className="r7-live-table-scroll">
            {/* Table Header */}
            <div className="r7-live-grid r7-live-grid--orders r7-live-header">
              <span>Order #</span>
              <span>Customer</span>
              <span>Items</span>
              <span>Total</span>
              <span>Status</span>
              <span>Actions</span>
            </div>

            {recentOrders.length === 0 ? (
              <div style={{ padding: 'var(--space-8)', textAlign: 'center', color: 'var(--text-muted)' }}>
                No orders yet today.
              </div>
            ) : (
              recentOrders.map((order) => (
                <div
                  key={order.id}
                  className="r7-live-grid r7-live-grid--orders r7-live-row"
                >
                <span style={{ fontWeight: 700, color: 'var(--text-primary)', fontFamily: 'var(--font-body)' }}>
                  {order.orderReference || `#${order.id}`}
                </span>
                <span style={{ color: 'var(--text-primary)', fontWeight: 500 }}>
                  {order.customerName}
                </span>
                <span style={{ color: 'var(--text-secondary)' }}>
                  {order.itemCount} item{order.itemCount !== 1 ? 's' : ''}
                </span>
                <span style={{ fontWeight: 600, color: 'var(--text-primary)' }}>
                  {formatPeso(order.total)}
                </span>
                <span>
                  <Badge variant={getOrderStatusBadge(order.status)} size="sm" dot>
                    {formatOrderStatusLabel(order.status, order.fulfillment)}
                  </Badge>
                </span>
                <span style={{ display: 'flex', gap: 'var(--space-2)' }}>
                  {order.status === 'pending' && (
                    <>
                      <button
                        onClick={() => handleOrderAction(order.id, 'accept')}
                        style={{
                          padding: '4px 10px',
                          fontSize: 11,
                          fontWeight: 700,
                          background: 'var(--fiesta-green, #2E7D32)',
                          color: '#fff',
                          border: 'none',
                          borderRadius: 'var(--radius-sm)',
                          cursor: 'pointer',
                        }}
                      >
                        Accept
                      </button>
                      <button
                        onClick={() => navigate('/owner/orders')}
                        style={{
                          padding: '4px 10px',
                          fontSize: 11,
                          fontWeight: 700,
                          background: 'var(--status-error-bg)',
                          color: 'var(--salo-error, #DC4545)',
                          border: '1px solid var(--salo-error, #DC4545)',
                          borderRadius: 'var(--radius-sm)',
                          cursor: 'pointer',
                        }}
                      >
                        Review
                      </button>
                    </>
                  )}
                  {order.status === 'accepted' && (
                    <button
                      onClick={() => handleOrderAction(order.id, 'prepare')}
                      style={{
                        padding: '4px 10px',
                        fontSize: 11,
                        fontWeight: 700,
                        background: 'var(--accent)',
                        color: '#fff',
                        border: 'none',
                        borderRadius: 'var(--radius-sm)',
                        cursor: 'pointer',
                      }}
                    >
                      Start Prep
                    </button>
                  )}
                  {order.status === 'preparing' && (
                    <button
                      onClick={() => handleOrderAction(order.id, 'ready')}
                      style={{
                        padding: '4px 10px',
                        fontSize: 11,
                        fontWeight: 700,
                        background: 'var(--fiesta-gold, #F59E0B)',
                        color: '#fff',
                        border: 'none',
                        borderRadius: 'var(--radius-sm)',
                        cursor: 'pointer',
                      }}
                    >
                      {order.fulfillment === 'pickup' ? 'Ready for Pickup' : 'Ready for Dispatch'}
                    </button>
                  )}
                  {['ready', 'out_for_delivery', 'delivered', 'completed', 'cancelled', 'rejected'].includes(order.status) && (
                    <span style={{ fontSize: 11, color: 'var(--text-muted)', alignSelf: 'center' }}>
                      {order.status === 'completed' || order.status === 'delivered'
                        ? '✓ Done'
                        : ['cancelled', 'rejected'].includes(order.status)
                          ? `✕ ${formatOrderStatusLabel(order.status, order.fulfillment)}`
                          : '—'}
                    </span>
                  )}
                </span>
              </div>
            ))
          )}
          </div>
        </div>
      </section>

      <section className="r7-dashboard-activity" aria-labelledby="r7-dashboard-activity-title">
        <div className="r7-dashboard-additions-heading"><div><h2 id="r7-dashboard-activity-title" className="section-title">Recent Activities</h2></div><span>Activity feed pending backend</span></div>
        <p style={{ color: 'var(--text-secondary)', fontSize: 'var(--font-size-sm)', margin: 0 }}>No recent activity recorded yet.</p>
      </section>

      <OwnerDashboardReservationsSection upcomingReservations={upcomingReservations} />

      <OwnerDashboardMenuHealthSection stats={stats} publishStatus={publishStatus} />

      <WarningDialog
        open={Boolean(warning)}
        title="Order Warning"
        message={warning}
        onClose={() => setWarning('')}
      />
    </OwnerLayout>
  );
}
