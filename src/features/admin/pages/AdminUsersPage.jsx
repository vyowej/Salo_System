import { useEffect, useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import AdminLayout from '../../../layouts/AdminLayout';
import adminApiService from '../../../services/adminApiService';
import {
  ConfirmDialog,
  DataTable,
  Modal,
  PageHeader,
  RowActionMenu,
  StatusBadge,
  Tabs,
  Timeline,
  showAdminToast,
} from '../components';
import useAdminSession from '../contexts/useAdminSession';
import { useAdminPageSearch } from '../contexts/useAdminSearch';
import { ADMIN_ACCOUNT_CAPABILITIES, ADMIN_ACCOUNT_STATUSES } from '../constants';
import { formatDate, formatDateTime, formatPeso } from '../utils/format';
import './AdminPages.css';

function mapBackendUser(user) {
  const fullName = [user.first_name, user.middle_initial ? `${user.middle_initial}.` : '', user.last_name]
    .filter(Boolean)
    .join(' ')
    .trim();
  const statusMap = {
    active: 'Active',
    inactive: 'Inactive',
    suspended: 'Suspended',
    pending: 'Pending',
  };
  return {
    id: user.user_id,
    name: fullName || user.username,
    username: user.username,
    email: user.email,
    phone: user.phone_number || '',
    roles: Array.isArray(user.roles) && user.roles.length > 0
      ? user.roles
      : [user.user_role === 'admin' ? 'admin' : 'customer'],
    capabilities: Array.isArray(user.capabilities) && user.capabilities.length > 0
      ? user.capabilities
      : [user.user_role === 'admin' ? 'Admin' : 'Customer'],
    joined: user.created_at,
    ordersCount: Number(user.orders_count ?? 0),
    reservationsCount: Number(user.reservations_count ?? 0),
    verificationStatus: user.email_verified_at ? 'Verified' : 'Pending',
    status: statusMap[user.account_status] || user.account_status,
    accountActivity: [],
  };
}

export default function AdminUsersPage() {
  const { permissions } = useAdminSession();
  const { query: globalQuery } = useAdminPageSearch({ scopeLabel: 'Accounts', placeholder: 'Search accounts by name, email, phone, status', searchableFields: ['name', 'username', 'email', 'phone', 'status'] });
  const [accounts, setAccounts] = useState([]);
  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState('All statuses');
  const [capabilityFilter, setCapabilityFilter] = useState('All capabilities');
  const [selected, setSelected] = useState(null);
  const [selectedActivity, setSelectedActivity] = useState({ orders: [], reservations: [] });
  const [activityLoading, setActivityLoading] = useState(false);
  const [tab, setTab] = useState('Profile');
  const [confirm, setConfirm] = useState(null);
  const [notice, setNotice] = useState('');
  const canEdit = Boolean(permissions.accounts?.some((action) => ['edit', 'activate', 'deactivate', 'delete'].includes(action)));

  useEffect(() => {
    let active = true;
    (async () => {
      try {
        const res = await adminApiService.getUsers({ per_page: 50 });
        if (!active) return;
        setAccounts((res.items || []).map(mapBackendUser));
      } catch (err) {
        if (active) setNotice(err?.message || 'Unable to load accounts.');
      }
    })();
    return () => {
      active = false;
    };
  }, []);

  const filtered = useMemo(() => {
    const term = (globalQuery || search).trim().toLowerCase();
    return accounts.filter((account) => {
      const matchesSearch = !term || [
        account.name, account.username, account.email, account.phone, account.id,
      ].some((value) => String(value || '').toLowerCase().includes(term));
      const matchesStatus = statusFilter === 'All statuses' || account.status === statusFilter;
      const matchesCapability = capabilityFilter === 'All capabilities' || account.capabilities.includes(capabilityFilter);
      return matchesSearch && matchesStatus && matchesCapability;
    });
  }, [accounts, globalQuery, search, statusFilter, capabilityFilter]);

  useEffect(() => {
    if (!selected?.id) {
      setSelectedActivity({ orders: [], reservations: [] });
      return undefined;
    }
    let active = true;
    setActivityLoading(true);
    adminApiService.getUserActivity(selected.id)
      .then((res) => {
        if (active) {
          setSelectedActivity({
            orders: Array.isArray(res?.orders) ? res.orders : [],
            reservations: Array.isArray(res?.reservations) ? res.reservations : [],
          });
        }
      })
      .catch(() => {
        if (active) setSelectedActivity({ orders: [], reservations: [] });
      })
      .finally(() => {
        if (active) setActivityLoading(false);
      });
    return () => {
      active = false;
    };
  }, [selected?.id]);

  const accountOrders = selectedActivity.orders;
  const accountReservations = selectedActivity.reservations;
  function maskEmail(email) {
    if (!email || canEdit) return email || '—';
    const [local, domain] = String(email).split('@');
    return `${local.slice(0, 2)}***@${domain || '***'}`;
  }
  function maskPhone(phone) {
    if (!phone || canEdit) return phone || 'Not provided';
    const digits = String(phone).replace(/\s+/g, '');
    return digits.length > 4 ? `***-***-${digits.slice(-4)}` : '***';
  }
  const columns = [
    { key: 'name', label: 'Account', render: (account) => <button className="admin-text-link" type="button" onClick={() => { setSelected(account); setTab('Profile'); }}><strong>{account.name}</strong><span>@{account.username || '—'}</span></button> },
    { key: 'contact', label: 'Contact', render: (account) => <>{maskEmail(account.email)}<br />{maskPhone(account.phone)}</> },
    { key: 'capabilities', label: 'Capabilities', render: (account) => account.capabilities.join(', ') },
    { key: 'joined', label: 'Registered', render: (account) => formatDate(account.joined) },
    { key: 'ordersCount', label: 'Orders / Reservations', render: (account) => `${account.ordersCount} / ${account.reservationsCount}` },
    { key: 'verificationStatus', label: 'Verification', render: (account) => <StatusBadge status={account.verificationStatus} /> },
    { key: 'status', label: 'Status', render: (account) => <StatusBadge status={account.status} /> },
  ];

  function requestStatus(account, status) {
    setSelected(account);
    setConfirm({ account, status });
  }

  async function confirmStatus({ reason }) {
    const { account, status } = confirm;
    const backendStatus = status === 'Deactivated' ? 'inactive' : String(status || 'active').toLowerCase();
    try {
      await adminApiService.updateUser(account.id, {
        account_status: backendStatus,
        reason,
      });
      const updated = {
        ...account,
        status,
        statusReason: reason,
        accountActivity: [
          ...(account.accountActivity || []),
          { id: `account-status-${Date.now()}`, title: `Account ${status.toLowerCase()}`, description: reason, time: new Date().toISOString() },
        ],
      };
      setAccounts((previous) => previous.map((item) => item.id === account.id ? updated : item));
      setSelected((previous) => previous?.id === account.id ? updated : previous);
      setNotice(`${account.name} is now ${status.toLowerCase()}. Account history is preserved.`);
      showAdminToast(`${account.name} updated to ${status}.`, 'success');
    } catch (err) {
      showAdminToast(err?.message || 'Unable to update account status.', 'danger');
    } finally {
      setConfirm(null);
    }
  }

  function requestSessionRevocation(account) {
    setConfirm({ account, status: 'Revoke active sessions' });
  }

  async function confirmSessionRevocation({ reason }) {
    const account = confirm.account;
    try {
      await adminApiService.revokeUserSessions(account.id, reason);
      const updated = {
        ...account,
        sessionsRevoked: true,
        sessionRevocationReason: reason,
        accountActivity: [
          ...(account.accountActivity || []),
          { id: `account-session-${Date.now()}`, title: 'Active sessions revoked', description: reason, time: new Date().toISOString() },
        ],
      };
      setAccounts((previous) => previous.map((item) => item.id === account.id ? updated : item));
      setSelected((previous) => previous?.id === account.id ? updated : previous);
      setNotice(`Active sessions for ${account.name} have been revoked.`);
      showAdminToast(`Sessions revoked for ${account.name}.`, 'success');
    } catch (err) {
      showAdminToast(err?.message || 'Unable to revoke active sessions.', 'danger');
    } finally {
      setConfirm(null);
    }
  }

  const _historyItems = selected
    ? [
      ...accountOrders.map((order) => ({ id: order.order_id, title: `Order ${order.order_reference}`, description: `${order.order_status} · ${order.restaurant_name}`, time: order.placed_at })),
      ...accountReservations.map((reservation) => ({ id: reservation.reservation_id, title: `Reservation ${reservation.reservation_reference}`, description: `${reservation.reservation_status} · ${reservation.restaurant_name} · ${reservation.party_size} guests`, time: reservation.reservation_start })),
    ]
    : [];
  const accountActivity = selected
    ? [
      { id: `${selected.id}-registered`, title: 'Account registered', description: 'SALO account registration date.', time: selected.joined },
      ...(selected.verificationStatus === 'Verified' ? [{ id: `${selected.id}-verified`, title: 'Verification completed', description: 'Account verification status is verified.', time: selected.joined }] : []),
      ...(selected.accountActivity || []),
    ]
    : [];

  return (
    <AdminLayout>
      <section className="admin-shell-page">
        <PageHeader title={`Accounts and Customers (${accounts.length})`} description="Search and review centralized SALO identities, their capabilities, verification, and service history." />
        {notice && <p className="admin-inline-notice" role="status">{notice}</p>}
        <div className="admin-filter-bar">
          <label className="admin-filter-control">Search<input aria-label="Search accounts" placeholder="Name, username, email, phone, or ID" value={search} onChange={(event) => setSearch(event.target.value)} /></label>
          <label className="admin-filter-control">Status<select aria-label="Filter by account status" value={statusFilter} onChange={(event) => setStatusFilter(event.target.value)}><option>All statuses</option>{ADMIN_ACCOUNT_STATUSES.map((status) => <option key={status}>{status}</option>)}</select></label>
          <label className="admin-filter-control">Capability<select aria-label="Filter by account capability" value={capabilityFilter} onChange={(event) => setCapabilityFilter(event.target.value)}><option>All capabilities</option>{ADMIN_ACCOUNT_CAPABILITIES.map((capability) => <option key={capability}>{capability}</option>)}</select></label>
        </div>
        <DataTable columns={columns} rows={filtered} tableSearch={globalQuery} defaultOrder={[[0, 'asc']]} onRowClick={(account) => { setSelected(account); setTab('Profile'); }} rowActions={() => [{ label: 'View', onClick: (row) => { setSelected(row); setTab('Profile'); } }]} emptyTitle="No matching accounts" emptyDescription="Adjust the search or filters to find another account." />
      </section>

      <Modal
        open={Boolean(selected)}
        onClose={() => setSelected(null)}
        size="wide"
        title={selected?.name || 'Account details'}
        subtitle={selected ? `@${selected.username || 'user'} · ${maskEmail(selected.email)}` : undefined}
        headerExtra={selected ? <StatusBadge status={selected.status} /> : null}
        footer={selected ? (
          <div className="admin-modal__footer-split">
            <div className="admin-modal__footer-group">
              {canEdit && (
                <>
                  {selected.status !== 'Active' && (
                    <button className="admin-row-action-btn" type="button" onClick={() => requestStatus(selected, 'Active')}>
                      Activate / Reactivate
                    </button>
                  )}
                  <RowActionMenu
                    ariaLabel={`Account actions for ${selected.name || selected.username}`}
                    primaryAction={{
                      label: 'Revoke sessions',
                      onClick: () => requestSessionRevocation(selected),
                    }}
                    items={[
                      selected.status === 'Active' && {
                        label: 'Suspend account',
                        tone: 'danger',
                        onClick: () => requestStatus(selected, 'Suspended'),
                      },
                      selected.status !== 'Deactivated' && {
                        label: 'Deactivate',
                        tone: 'danger',
                        onClick: () => requestStatus(selected, 'Deactivated'),
                      },
                    ]}
                  />
                </>
              )}
            </div>
            <button className="admin-action-button" type="button" onClick={() => setSelected(null)}>
              Close
            </button>
          </div>
        ) : null}
      >
        {selected && (
          <div className="admin-drawer-content">
            <Tabs items={['Profile', 'Activity', 'Linked roles', 'Security / history']} value={tab} onChange={setTab} label="Account detail sections" />
            {tab === 'Profile' && (
              <>
                <ul className="admin-detail-list">
                  <li><strong>Contact</strong>{maskPhone(selected.phone)}</li>
                  <li><strong>Email</strong>{maskEmail(selected.email)}</li>
                  <li><strong>Last login</strong>{formatDateTime(selected.lastLogin || selected.joined)}</li>
                  <li><strong>Default address</strong>{selected.defaultAddress || 'Quezon City, Metro Manila'}</li>
                  <li><strong>Registered</strong>{formatDate(selected.joined)}</li>
                  <li><strong>Account status</strong><StatusBadge status={selected.status} /></li>
                  <li><strong>Verification</strong><StatusBadge status={selected.verificationStatus} /></li>
                  <li><strong>Capabilities</strong>{selected.capabilities.map((capability) => <span className="admin-chip" key={capability}>{capability}</span>)}</li>
                  <li><strong>Activity totals</strong>{selected.ordersCount} orders · {selected.reservationsCount} reservations</li>
                </ul>

                <p className="admin-shell-note">Deactivation prevents access to the relevant SALO services. Orders, reservations, payments, and audit history are preserved.</p>
              </>
            )}
            {tab === 'Activity' && (
              <DataTable
                loading={activityLoading}
                columns={[
                  { key: 'id', label: 'Reference', render: (row) => <Link to={row.to}>{row.reference}</Link> },
                  { key: 'kind', label: 'Type' },
                  { key: 'date', label: 'Date', sortValue: (row) => new Date(row.date).getTime(), render: (row) => formatDateTime(row.date) },
                  { key: 'restaurant', label: 'Restaurant' },
                  { key: 'amount', label: 'Amount', align: 'right', sortValue: (row) => row.amount, render: (row) => formatPeso(row.amount) },
                  { key: 'status', label: 'Status', render: (row) => <StatusBadge status={row.status} /> },
                ]}
                rows={[
                  ...accountOrders.map((order) => ({ id: `ord-${order.order_id}`, reference: order.order_reference, kind: 'Order', date: order.placed_at, restaurant: order.restaurant_name, amount: order.total_amount ?? 0, status: order.order_status, to: `/admin/orders` })),
                  ...accountReservations.map((res) => ({ id: `res-${res.reservation_id}`, reference: res.reservation_reference, kind: 'Reservation', date: res.reservation_start, restaurant: res.restaurant_name, amount: res.deposit_amount ?? 0, status: res.reservation_status, to: `/admin/reservations` })),
                ]}
                defaultOrder={[[2, 'desc']]}
                emptyTitle="No account activity"
                emptyDescription="No orders or reservations recorded for this account."
              />
            )}

            {tab === 'Linked roles' && (
              <div className="admin-record-panel">
                {selected.capabilities.filter((cap) => cap !== 'Customer').length === 0 ? (
                  <p className="admin-muted">This account only holds the Customer capability.</p>
                ) : (
                  <ul className="admin-detail-list">
                    {selected.capabilities.map((cap) => {
                      const target = cap.toLowerCase().includes('restaurant') ? '/admin/restaurants' : cap.toLowerCase().includes('rider') ? '/admin/riders' : cap.toLowerCase().includes('admin') ? '/admin/administrators' : '/admin/accounts';
                      return <li key={cap}><strong>{cap}</strong><Link to={target}>Open {cap.toLowerCase()} module</Link></li>;
                    })}
                  </ul>
                )}
              </div>
            )}
            {tab === 'Security / history' && (
              <div className="admin-record-panel">
                {selected.sessionsRevoked && <p className="admin-shell-note">Sessions marked revoked: {selected.sessionRevocationReason}</p>}
                <Timeline items={accountActivity.map((entry) => ({ ...entry, time: formatDateTime(entry.time) }))} />
              </div>
            )}
          </div>
        )}
      </Modal>
      <ConfirmDialog
        open={Boolean(confirm)}
        title={confirm?.status === 'Revoke active sessions' ? 'Revoke account sessions?' : `${confirm?.status} account?`}
        description={confirm?.status === 'Revoke active sessions'
          ? 'This will mark the account sessions as revoked.'
          : 'Historical SALO records remain preserved.'}
        confirmLabel={confirm?.status === 'Revoke active sessions' ? 'Revoke sessions' : confirm?.status}
        requireReauthentication
        requireReason
        onClose={() => setConfirm(null)}
        onConfirm={confirm?.status === 'Revoke active sessions' ? confirmSessionRevocation : confirmStatus}
      />
    </AdminLayout>
  );
}
