import { useEffect, useState } from 'react';
import OwnerLayout from '../../../layouts/OwnerLayout';
import Badge from '../../../components/common/Badge';
import Button from '../../../components/common/Button';
import Modal from '../../../components/common/Modal';
import { StateView } from '../../../components/feedback';
import ownerService from '../../../services/ownerService';
import { formatDateTimeManila } from '../../../utils/format';
import { useRestaurantAccess } from '../access/useRestaurantAccess';
import './OwnerActivityPage.css';

const EMPTY_FILTERS = {
  search: '',
  actor_user_id: '',
  module: '',
};

function getActionTone(action = '') {
  const lower = String(action).toLowerCase();
  if (/(delete|remove|reject|suspend|fail|revoke|cancel)/.test(lower)) return 'danger';
  if (/(verify|verified|approve|approved|create|created|complete|completed|activate|publish)/.test(lower)) return 'success';
  if (/(update|edit|change|sent|submit|submitted)/.test(lower)) return 'info';
  return 'neutral';
}

function formatActivityValues(values) {
  return values ? JSON.stringify(values, null, 2) : 'No before-and-after values recorded.';
}

export default function OwnerActivityPage() {
  const { selectedRestaurantId, selectedRestaurant } = useRestaurantAccess();
  const [searchInput, setSearchInput] = useState('');
  const [filters, setFilters] = useState(EMPTY_FILTERS);
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(10);
  const [reloadKey, setReloadKey] = useState(0);
  const [result, setResult] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [selected, setSelected] = useState(null);

  useEffect(() => {
    let active = true;
    if (!selectedRestaurantId) {
      setResult(null);
      setLoading(false);
      setError('');
      return () => {
        active = false;
      };
    }

    setLoading(true);
    setError('');
    ownerService.getActivityLogs(selectedRestaurantId, { ...filters, page, per_page: perPage })
      .then((data) => {
        if (active) setResult(data);
      })
      .catch((loadError) => {
        if (active) setError(loadError?.message || 'Unable to load restaurant activity logs.');
      })
      .finally(() => {
        if (active) setLoading(false);
      });

    return () => {
      active = false;
    };
  }, [selectedRestaurantId, filters, page, perPage, reloadKey]);

  const activities = result?.activities || [];
  const pagination = result?.pagination || { current_page: 1, last_page: 1, total: 0 };
  const filterOptions = result?.filters || { actors: [], modules: [] };
  const restaurantName = result?.restaurant?.restaurant_name || selectedRestaurant?.name || 'Your restaurant';

  const handleFilterChange = (key, value) => {
    setFilters((previous) => ({ ...previous, [key]: value }));
    setPage(1);
  };

  const handleSearchSubmit = (event) => {
    event.preventDefault();
    handleFilterChange('search', searchInput.trim());
  };

  const resetFilters = () => {
    setSearchInput('');
    setFilters(EMPTY_FILTERS);
    setPage(1);
  };

  const hasActiveFilters = Boolean(searchInput.trim() || filters.search || filters.actor_user_id || filters.module);

  return (
    <OwnerLayout>
      <section className="owner-activity-page">
        <header className="owner-activity-header">
          <div>
            <h1 className="owner-activity-title">Activity Logs</h1>
            <p className="owner-activity-subtitle">
              {restaurantName} · Read-only workspace audit history
            </p>
          </div>
          {!loading && !error && (
            <span className="owner-activity-count-pill">
              {pagination.total} {pagination.total === 1 ? 'record' : 'records'}
            </span>
          )}
        </header>

        <form
          onSubmit={handleSearchSubmit}
          aria-label="Filter activity logs"
          className="owner-activity-filters"
        >
          <label className="owner-activity-field owner-activity-field--search">
            <span>Search</span>
            <input
              type="search"
              aria-label="Search activity logs"
              placeholder="Search actor, action, or record..."
              value={searchInput}
              onChange={(event) => {
                const next = event.target.value;
                setSearchInput(next);
                if (!next.trim() && filters.search) {
                  handleFilterChange('search', '');
                }
              }}
            />
          </label>

          <label className="owner-activity-field">
            <span>Staff / Owner</span>
            <select
              aria-label="Staff member or owner"
              value={filters.actor_user_id}
              onChange={(event) => handleFilterChange('actor_user_id', event.target.value)}
            >
              <option value="">All users</option>
              {filterOptions.actors.map((actor) => (
                <option key={actor.user_id} value={actor.user_id}>{actor.name}</option>
              ))}
            </select>
          </label>

          <label className="owner-activity-field">
            <span>Module</span>
            <select
              aria-label="Activity module"
              value={filters.module}
              onChange={(event) => handleFilterChange('module', event.target.value)}
            >
              <option value="">All modules</option>
              {filterOptions.modules.map((module) => (
                <option key={module.id} value={module.id}>{module.label}</option>
              ))}
            </select>
          </label>

          <div className="owner-activity-filter-actions">
            <Button type="submit" variant="primary" size="sm">Search</Button>
            {hasActiveFilters && (
              <Button type="button" variant="ghost" size="sm" onClick={resetFilters}>Reset</Button>
            )}
          </div>
        </form>

        {loading ? (
          <StateView state="loading" title="Loading activity logs..." />
        ) : error ? (
          <StateView
            state="error"
            title="Unable to load activity logs"
            description={error}
            action={<Button variant="primary" onClick={() => setReloadKey((current) => current + 1)}>Retry</Button>}
          />
        ) : activities.length === 0 ? (
          <StateView
            state="empty"
            title="No activity found"
            description="Restaurant workspace changes will appear here when they match the selected filters."
          />
        ) : (
          <>
            <div className="owner-activity-table-card">
              <div className="owner-activity-table-scroll">
                <table className="owner-activity-table" aria-label="Restaurant activity records">
                  <thead>
                    <tr>
                      <th>Actor</th>
                      <th>Role</th>
                      <th>Action</th>
                      <th>Module</th>
                      <th>Affected record</th>
                      <th>Timestamp</th>
                      <th className="is-right">Details</th>
                    </tr>
                  </thead>
                  <tbody>
                    {activities.map((activity) => (
                      <tr
                        key={activity.log_id}
                        className="owner-activity-row"
                        onClick={() => setSelected(activity)}
                      >
                        <td>
                          <strong className="owner-activity-actor">{activity.actor_name}</strong>
                        </td>
                        <td>
                          <span className="owner-activity-role-pill">{activity.actor_position || 'Staff'}</span>
                        </td>
                        <td>
                          <span className={`owner-activity-action-badge is-${getActionTone(activity.action || activity.action_label)}`}>
                            {activity.action_label}
                          </span>
                        </td>
                        <td>
                          {activity.module_label ? (
                            <Badge variant="default" size="sm">{activity.module_label}</Badge>
                          ) : '—'}
                        </td>
                        <td>
                          <span className="owner-activity-record-chip">
                            <span>{activity.entity_type}</span>
                            <code>#{activity.entity_id}</code>
                          </span>
                        </td>
                        <td className="owner-activity-time">{formatDateTimeManila(activity.created_at)}</td>
                        <td className="is-right" onClick={(event) => event.stopPropagation()}>
                          <button
                            type="button"
                            className="owner-activity-view-btn"
                            onClick={() => setSelected(activity)}
                          >
                            View details
                          </button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>

              {/* Mobile stacked card view */}
              <div className="owner-activity-mobile-list">
                {activities.map((activity) => (
                  <article
                    key={activity.log_id}
                    className="owner-activity-mobile-card"
                    onClick={() => setSelected(activity)}
                  >
                    <div className="owner-activity-mobile-card__top">
                      <span className={`owner-activity-action-badge is-${getActionTone(activity.action || activity.action_label)}`}>
                        {activity.action_label}
                      </span>
                      <span className="owner-activity-time">{formatDateTimeManila(activity.created_at)}</span>
                    </div>
                    <div className="owner-activity-mobile-card__meta">
                      <strong className="owner-activity-actor">{activity.actor_name}</strong>
                      <span className="owner-activity-role-pill">{activity.actor_position || 'Staff'}</span>
                      {activity.module_label && <Badge variant="default" size="sm">{activity.module_label}</Badge>}
                    </div>
                    <div className="owner-activity-mobile-card__bottom">
                      <span className="owner-activity-record-chip">
                        <span>{activity.entity_type}</span>
                        <code>#{activity.entity_id}</code>
                      </span>
                      <button
                        type="button"
                        className="owner-activity-view-btn"
                        onClick={(event) => {
                          event.stopPropagation();
                          setSelected(activity);
                        }}
                      >
                        View details
                      </button>
                    </div>
                  </article>
                ))}
              </div>
            </div>

            <div className="owner-activity-pagination">
              <div className="owner-activity-pagination__left">
                <label className="owner-activity-per-page">
                  <select
                    aria-label="Rows per page"
                    value={perPage}
                    onChange={(event) => {
                      setPerPage(Number(event.target.value));
                      setPage(1);
                    }}
                  >
                    <option value={10}>10</option>
                    <option value={25}>25</option>
                    <option value={50}>50</option>
                  </select>
                  <span>per page</span>
                </label>
                <span className="owner-activity-pagination__meta">
                  {pagination.total} {pagination.total === 1 ? 'activity' : 'activities'} · Page {pagination.current_page} of {pagination.last_page}
                </span>
              </div>
              <div className="owner-activity-pagination__btns">
                <Button variant="outline" size="sm" disabled={page <= 1} onClick={() => setPage((current) => current - 1)}>Previous</Button>
                <Button variant="outline" size="sm" disabled={page >= pagination.last_page} onClick={() => setPage((current) => current + 1)}>Next</Button>
              </div>
            </div>
          </>
        )}
      </section>

      <Modal
        open={Boolean(selected)}
        onClose={() => setSelected(null)}
        title="Activity record details"
        subtitle={selected ? `${selected.actor_name} · ${formatDateTimeManila(selected.created_at)}` : undefined}
        size="md"
        footer={
          <Button type="button" variant="ghost" size="sm" onClick={() => setSelected(null)}>
            Close
          </Button>
        }
      >
        {selected && (
          <div className="owner-activity-modal">
            <div className="owner-activity-modal__grid">
              <div className="owner-activity-modal__field">
                <span>Action</span>
                <span className={`owner-activity-action-badge is-${getActionTone(selected.action || selected.action_label)}`}>
                  {selected.action_label}
                </span>
              </div>
              <div className="owner-activity-modal__field">
                <span>Module</span>
                <strong>{selected.module_label || '—'}</strong>
              </div>
              <div className="owner-activity-modal__field">
                <span>Actor</span>
                <strong>{selected.actor_name} ({selected.actor_position || 'Staff'})</strong>
              </div>
              <div className="owner-activity-modal__field">
                <span>Affected record</span>
                <code>{selected.entity_type} #{selected.entity_id}</code>
              </div>
            </div>

            {selected.reason && (
              <p className="owner-activity-reason">
                <strong>Reason:</strong> {selected.reason}
              </p>
            )}

            <div className="owner-activity-diff-grid">
              <div className="owner-activity-diff-box">
                <div className="owner-activity-diff-box__head">Before</div>
                <pre>{formatActivityValues(selected.old_values)}</pre>
              </div>
              <div className="owner-activity-diff-box owner-activity-diff-box--after">
                <div className="owner-activity-diff-box__head">After</div>
                <pre>{formatActivityValues(selected.new_values)}</pre>
              </div>
            </div>
          </div>
        )}
      </Modal>
    </OwnerLayout>
  );
}
