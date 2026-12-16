import { useCallback, useEffect, useMemo, useState } from 'react';
import Button from '../../../components/common/Button';
import AdminLayout from '../../../layouts/AdminLayout';
import adminApiService from '../../../services/adminApiService';
import { DataTable, PageHeader, StateView } from '../components';
import { useAdminPageSearch } from '../contexts/useAdminSearch';
import { formatPeso } from '../utils/format';
import './AdminPages.css';

function formatIsoDate(date) {
  return date.toISOString().slice(0, 10);
}

function defaultDateRange(days = 29) {
  const to = new Date();
  const from = new Date(to.getTime() - days * 86400000);
  return {
    from: formatIsoDate(from),
    to: formatIsoDate(to),
  };
}

const REPORT_SCOPES = [
  { id: 'all', label: 'All Reports (Consolidated)' },
  { id: 'budget', label: 'Budget & Financial Summary' },
  { id: 'orders', label: 'Orders & Commissions' },
  { id: 'reservations', label: 'Reservations & Fees' },
  { id: 'finance', label: 'Finance, Refunds & COD' },
];

const VIEW_TABS = [
  { id: 'overview', label: 'Budget & Overview' },
  { id: 'orders', label: 'Orders & Commissions' },
  { id: 'reservations', label: 'Reservations & Fees' },
  { id: 'finance', label: 'Finance, Refunds & COD' },
];

export default function AdminReportsPage() {
  useAdminPageSearch({ disabled: true });
  const initial = defaultDateRange(29);
  const [from, setFrom] = useState(initial.from);
  const [to, setTo] = useState(initial.to);
  const [summary, setSummary] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [activeTab, setActiveTab] = useState('overview');
  const [exportScope, setExportScope] = useState('all');
  const [exporting, setExporting] = useState('');
  const [exportError, setExportError] = useState('');
  const [exportNotice, setExportNotice] = useState('');

  const loadSummary = useCallback(async (rangeFrom, rangeTo) => {
    setLoading(true);
    setError('');
    try {
      const data = await adminApiService.getReportsSummary({ from: rangeFrom, to: rangeTo });
      setSummary(data);
    } catch (err) {
      setError(err?.message || 'Unable to load platform reports.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    loadSummary(initial.from, initial.to);
  }, [loadSummary, initial.from, initial.to]);

  const handleApplyRange = (event) => {
    event.preventDefault();
    loadSummary(from, to);
  };

  const applyPreset = (days) => {
    const next = defaultDateRange(days);
    setFrom(next.from);
    setTo(next.to);
    loadSummary(next.from, next.to);
  };

  const handleExport = async (format) => {
    const key = `${exportScope}:${format}`;
    setExporting(key);
    setExportError('');
    setExportNotice('');
    try {
      const { filename, blob } = await adminApiService.exportReport({
        type: exportScope,
        format,
        from,
        to,
      });
      const url = URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = url;
      link.download = filename;
      document.body.appendChild(link);
      link.click();
      link.remove();
      URL.revokeObjectURL(url);
      setExportNotice(`Saved ${filename} with report header template.`);
    } catch (err) {
      setExportError(err?.message || `Failed to export ${format} report.`);
    } finally {
      setExporting('');
    }
  };

  const budget = useMemo(() => summary?.budget_and_finance ?? {}, [summary]);
  const topRestaurants = summary?.top_restaurants ?? [];
  const topRiders = summary?.top_riders ?? [];

  const budgetRows = useMemo(() => ([
    { id: 'gross_gmv', category: 'Revenue & GMV', item: 'Gross Order GMV', amount: Number(budget.gross_order_gmv ?? summary?.orders?.gmv ?? 0), notes: 'All placed orders in selected period' },
    { id: 'completed_gmv', category: 'Revenue & GMV', item: 'Completed Order GMV', amount: Number(budget.completed_order_gmv ?? summary?.orders?.completed_gmv ?? 0), notes: 'Delivered and completed orders' },
    { id: 'commissions', category: 'Platform Income', item: 'Platform Commissions', amount: Number(budget.platform_commissions ?? summary?.orders?.commissions ?? 0), notes: 'Commission earned from completed orders' },
    { id: 'delivery_fees', category: 'Platform Income', item: 'Delivery & Priority Fees', amount: Number(budget.delivery_and_priority_fees ?? summary?.orders?.delivery_fees ?? 0), notes: 'Delivery + priority fees collected' },
    { id: 'res_fees', category: 'Platform Income', item: 'Reservation Service & Booking Fees', amount: Number(budget.reservation_service_fees ?? summary?.reservations?.service_fees ?? 0), notes: 'Service, booking, overtime & cancellation fees' },
    { id: 'promo_budget', category: 'Budget & Promos', item: 'Platform Promo Budget Spent', amount: Number(budget.platform_promo_budget_spent ?? 0), notes: 'Platform-funded order discounts absorbed' },
    { id: 'rest_discounts', category: 'Budget & Promos', item: 'Restaurant-Funded Discounts', amount: Number(budget.restaurant_discounts ?? 0), notes: 'Discounts absorbed by partner restaurants' },
    { id: 'rider_payouts', category: 'Payouts & Payables', item: 'Rider Payouts (Compensation)', amount: Number(budget.rider_payouts ?? 0), notes: `${budget.delivered_count ?? 0} delivered trips` },
    { id: 'rest_payables', category: 'Payouts & Payables', item: 'Restaurant Payables', amount: Number(budget.restaurant_payables ?? summary?.orders?.restaurant_payables ?? 0), notes: 'Net payable to partner restaurants' },
    { id: 'cod_collected', category: 'Cash & COD', item: 'COD Collected by Riders', amount: Number(budget.cod_collected ?? 0), notes: 'Total cash collected on COD deliveries' },
    { id: 'cod_remitted', category: 'Cash & COD', item: 'COD Remitted', amount: Number(budget.cod_remitted ?? 0), notes: 'Cash remitted and verified' },
    { id: 'cod_pending', category: 'Cash & COD', item: 'COD Pending Remittance', amount: Number(budget.cod_pending_remittance ?? 0), notes: 'Outstanding COD awaiting remittance' },
    { id: 'refunds', category: 'Refunds', item: 'Confirmed Refunds', amount: Number(budget.refunds_confirmed ?? summary?.refunds?.confirmed_total ?? 0), notes: `${summary?.refunds?.count ?? 0} refund records` },
    { id: 'net_rev', category: 'Net Balance', item: 'Estimated Net Platform Revenue', amount: Number(budget.net_platform_revenue ?? 0), notes: 'Commissions + Reservation Fees + Delivery Margin - Promo Budget - Refunds' },
  ]), [budget, summary]);

  return (
    <AdminLayout>
      <section className="admin-shell-page">
        <PageHeader
          title="Reports & Consolidated Analytics"
          description="All platform reports in one place—budget, commissions, orders, reservations, and finance—with templated CSV and Spreadsheet (.xls) exports (max 90-day range)."
        />

        <div className="admin-card" style={{ marginBottom: 16 }}>
          <form className="admin-filter-row" onSubmit={handleApplyRange} style={{ display: 'flex', gap: 12, flexWrap: 'wrap', alignItems: 'end' }}>
            <label className="admin-filter-control">
              From
              <input type="date" value={from} onChange={(e) => setFrom(e.target.value)} required />
            </label>
            <label className="admin-filter-control">
              To
              <input type="date" value={to} onChange={(e) => setTo(e.target.value)} required />
            </label>
            <Button type="submit" variant="primary" size="sm" disabled={loading}>Apply range</Button>

            <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
              <Button type="button" variant="outline" size="sm" disabled={loading} onClick={() => applyPreset(6)}>7d</Button>
              <Button type="button" variant="outline" size="sm" disabled={loading} onClick={() => applyPreset(29)}>30d</Button>
              <Button type="button" variant="outline" size="sm" disabled={loading} onClick={() => applyPreset(89)}>90d</Button>
            </div>

            <div style={{ marginLeft: 'auto', display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'end' }}>
              <label className="admin-filter-control">
                Report Template Scope
                <select value={exportScope} onChange={(e) => setExportScope(e.target.value)}>
                  {REPORT_SCOPES.map((scope) => (
                    <option key={scope.id} value={scope.id}>{scope.label}</option>
                  ))}
                </select>
              </label>
              <Button
                type="button"
                variant="primary"
                size="sm"
                disabled={Boolean(exporting) || loading}
                onClick={() => handleExport('spreadsheet')}
              >
                {exporting.endsWith(':spreadsheet') ? 'Preparing Spreadsheet...' : 'Save as Spreadsheet (.xls)'}
              </Button>
              <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={Boolean(exporting) || loading}
                onClick={() => handleExport('csv')}
              >
                {exporting.endsWith(':csv') ? 'Preparing CSV...' : 'Save as CSV (.csv)'}
              </Button>
            </div>
          </form>

          {exportError && (
            <div className="admin-inline-error" role="alert" style={{ marginTop: 12 }}>
              {exportError}
            </div>
          )}
          {exportNotice && (
            <p style={{ margin: '10px 0 0', fontSize: '0.875rem', color: '#15803d', fontWeight: 500 }}>
              {exportNotice}
            </p>
          )}
        </div>

        <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', marginBottom: 16 }} role="tablist" aria-label="Report sections">
          {VIEW_TABS.map((tab) => (
            <Button
              key={tab.id}
              type="button"
              size="sm"
              variant={activeTab === tab.id ? 'primary' : 'outline'}
              onClick={() => setActiveTab(tab.id)}
            >
              {tab.label}
            </Button>
          ))}
        </div>

        {loading ? (
          <StateView state="loading" title="Loading consolidated reports..." />
        ) : error ? (
          <StateView
            state="error"
            title="Unable to load reports"
            description={error}
            action={<Button variant="primary" size="sm" onClick={() => loadSummary(from, to)}>Retry</Button>}
          />
        ) : (
          <>
            <div className="admin-kpi-grid" style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(190px, 1fr))', gap: 12, marginBottom: 20 }}>
              <article className="admin-card">
                <small>Estimated Net Revenue</small>
                <strong style={{ display: 'block', fontSize: '1.25rem' }}>{formatPeso(Number(budget.net_platform_revenue ?? 0))}</strong>
                <span>Commissions + fees − promo budget − refunds</span>
              </article>
              <article className="admin-card">
                <small>Platform Commissions</small>
                <strong style={{ display: 'block', fontSize: '1.25rem' }}>{formatPeso(Number(budget.platform_commissions ?? summary?.orders?.commissions ?? 0))}</strong>
                <span>From {summary?.orders?.completed ?? 0} completed orders</span>
              </article>
              <article className="admin-card">
                <small>Promo Budget Spent</small>
                <strong style={{ display: 'block', fontSize: '1.25rem' }}>{formatPeso(Number(budget.platform_promo_budget_spent ?? 0))}</strong>
                <span>Platform-absorbed order discounts</span>
              </article>
              <article className="admin-card">
                <small>Rider Payouts</small>
                <strong style={{ display: 'block', fontSize: '1.25rem' }}>{formatPeso(Number(budget.rider_payouts ?? 0))}</strong>
                <span>{budget.delivered_count ?? 0} completed deliveries</span>
              </article>
              <article className="admin-card">
                <small>Restaurant Payables</small>
                <strong style={{ display: 'block', fontSize: '1.25rem' }}>{formatPeso(Number(budget.restaurant_payables ?? 0))}</strong>
                <span>Completed GMV: {formatPeso(Number(summary?.orders?.completed_gmv ?? 0))}</span>
              </article>
              <article className="admin-card">
                <small>Refunds Confirmed</small>
                <strong style={{ display: 'block', fontSize: '1.25rem' }}>{formatPeso(Number(summary?.refunds?.confirmed_total ?? 0))}</strong>
                <span>{summary?.refunds?.count ?? 0} refund records</span>
              </article>
            </div>

            {activeTab === 'overview' && (
              <>
                <div className="admin-card" style={{ marginBottom: 16 }}>
                  <h2 style={{ margin: '0 0 12px', fontSize: '1rem' }}>
                    Budget &amp; Financial Breakdown ({summary?.range?.from} to {summary?.range?.to})
                  </h2>
                  <DataTable
                    rows={budgetRows}
                    rowKey={(row) => row.id}
                    columns={[
                      { key: 'category', label: 'Category', render: (r) => r.category },
                      { key: 'item', label: 'Line Item', render: (r) => r.item },
                      { key: 'amount', label: 'Amount', render: (r) => formatPeso(r.amount) },
                      { key: 'notes', label: 'Reporting Notes', render: (r) => r.notes },
                    ]}
                  />
                </div>

                <div className="admin-card" style={{ marginBottom: 16 }}>
                  <h2 style={{ margin: '0 0 12px', fontSize: '1rem' }}>
                    Top Restaurants by GMV &amp; Commission ({summary?.range?.from} to {summary?.range?.to})
                  </h2>
                  <StateView state={topRestaurants.length ? 'success' : 'empty'} title="No order activity in selected date range.">
                    <DataTable
                      rows={topRestaurants}
                      rowKey={(row) => row.restaurant_id}
                      columns={[
                        { key: 'restaurant_name', label: 'Restaurant', render: (r) => r.restaurant_name },
                        { key: 'orders_count', label: 'Orders', render: (r) => r.orders_count },
                        { key: 'completed_orders', label: 'Completed', render: (r) => r.completed_orders ?? 0 },
                        { key: 'gmv', label: 'GMV', render: (r) => formatPeso(Number(r.gmv ?? 0)) },
                        { key: 'commission', label: 'Commission', render: (r) => formatPeso(Number(r.commission ?? 0)) },
                        { key: 'restaurant_payable', label: 'Restaurant Payable', render: (r) => formatPeso(Number(r.restaurant_payable ?? 0)) },
                      ]}
                    />
                  </StateView>
                </div>

                <div className="admin-card">
                  <h2 style={{ margin: '0 0 12px', fontSize: '1rem' }}>
                    Top Riders by Compensation ({summary?.range?.from} to {summary?.range?.to})
                  </h2>
                  <StateView state={topRiders.length ? 'success' : 'empty'} title="No rider delivery activity in selected date range.">
                    <DataTable
                      rows={topRiders}
                      rowKey={(row) => row.rider_id}
                      columns={[
                        { key: 'rider_name', label: 'Rider', render: (r) => r.rider_name },
                        { key: 'deliveries_count', label: 'Delivered Trips', render: (r) => r.deliveries_count },
                        { key: 'compensation', label: 'Compensation', render: (r) => formatPeso(Number(r.compensation ?? 0)) },
                        { key: 'cod_collected', label: 'COD Collected', render: (r) => formatPeso(Number(r.cod_collected ?? 0)) },
                      ]}
                    />
                  </StateView>
                </div>
              </>
            )}

            {activeTab === 'orders' && (
              <div className="admin-card">
                <h2 style={{ margin: '0 0 12px', fontSize: '1rem' }}>Orders &amp; Commissions Summary</h2>
                <DataTable
                  rows={[
                    { id: 'tot', metric: 'Total Orders Placed', value: String(summary?.orders?.total ?? 0) },
                    { id: 'comp', metric: 'Completed / Delivered Orders', value: String(summary?.orders?.completed ?? 0) },
                    { id: 'canc', metric: 'Cancelled / Failed Orders', value: String(summary?.orders?.cancelled_or_failed ?? 0) },
                    { id: 'gmv', metric: 'Gross Order GMV', value: formatPeso(Number(summary?.orders?.gmv ?? 0)) },
                    { id: 'cgmv', metric: 'Completed Order GMV', value: formatPeso(Number(summary?.orders?.completed_gmv ?? 0)) },
                    { id: 'dfee', metric: 'Delivery Fees', value: formatPeso(Number(summary?.orders?.delivery_fees ?? 0)) },
                    { id: 'pfee', metric: 'Priority Fees', value: formatPeso(Number(summary?.orders?.priority_fees ?? 0)) },
                    { id: 'comm', metric: 'Platform Commissions', value: formatPeso(Number(summary?.orders?.commissions ?? 0)) },
                    { id: 'pay', metric: 'Restaurant Payables', value: formatPeso(Number(summary?.orders?.restaurant_payables ?? 0)) },
                  ]}
                  rowKey={(r) => r.id}
                  columns={[
                    { key: 'metric', label: 'Metric', render: (r) => r.metric },
                    { key: 'value', label: 'Value', render: (r) => r.value },
                  ]}
                />
              </div>
            )}

            {activeTab === 'reservations' && (
              <div className="admin-card">
                <h2 style={{ margin: '0 0 12px', fontSize: '1rem' }}>Reservations &amp; Fees Summary</h2>
                <DataTable
                  rows={[
                    { id: 'rtot', metric: 'Total Reservations', value: String(summary?.reservations?.total ?? 0) },
                    { id: 'rcomp', metric: 'Completed Reservations', value: String(summary?.reservations?.completed ?? 0) },
                    { id: 'dheld', metric: 'Deposits Held (Paid)', value: formatPeso(Number(summary?.reservations?.deposits_held ?? 0)) },
                    { id: 'dref', metric: 'Deposits Refunded', value: formatPeso(Number(summary?.reservations?.deposits_refunded ?? 0)) },
                    { id: 'sfee', metric: 'Service, Booking & Overtime Fees', value: formatPeso(Number(summary?.reservations?.service_fees ?? 0)) },
                  ]}
                  rowKey={(r) => r.id}
                  columns={[
                    { key: 'metric', label: 'Metric', render: (r) => r.metric },
                    { key: 'value', label: 'Value', render: (r) => r.value },
                  ]}
                />
              </div>
            )}

            {activeTab === 'finance' && (
              <div className="admin-card">
                <h2 style={{ margin: '0 0 12px', fontSize: '1rem' }}>Finance, Refunds &amp; COD Summary</h2>
                <DataTable
                  rows={[
                    { id: 'codc', metric: 'COD Collected by Riders', value: formatPeso(Number(budget.cod_collected ?? 0)) },
                    { id: 'codr', metric: 'COD Remitted', value: formatPeso(Number(budget.cod_remitted ?? 0)) },
                    { id: 'codp', metric: 'COD Pending Remittance', value: formatPeso(Number(budget.cod_pending_remittance ?? 0)) },
                    { id: 'rcnt', metric: 'Refund Records Count', value: String(summary?.refunds?.count ?? 0) },
                    { id: 'rreq', metric: 'Refunds Requested Total', value: formatPeso(Number(summary?.refunds?.requested_total ?? 0)) },
                    { id: 'rconf', metric: 'Refunds Confirmed Total', value: formatPeso(Number(summary?.refunds?.confirmed_total ?? 0)) },
                    { id: 'net', metric: 'Estimated Net Platform Revenue', value: formatPeso(Number(budget.net_platform_revenue ?? 0)) },
                  ]}
                  rowKey={(r) => r.id}
                  columns={[
                    { key: 'metric', label: 'Metric', render: (r) => r.metric },
                    { key: 'value', label: 'Value', render: (r) => r.value },
                  ]}
                />
              </div>
            )}
          </>
        )}
      </section>
    </AdminLayout>
  );
}
