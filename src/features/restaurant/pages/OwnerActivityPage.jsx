import { useEffect, useState } from 'react';
import OwnerLayout from '../../../layouts/OwnerLayout';
import Button from '../../../components/common/Button';
import { StateView } from '../../../components/feedback';
import ownerService from '../../../services/ownerService';
import { formatDateTimeManila } from '../../../utils/format';
import { useRestaurantAccess } from '../access/useRestaurantAccess';

const EMPTY_FILTERS = {
  search: '',
  actor_user_id: '',
  module: '',
  action: '',
  from: '',
  to: '',
};

function formatActivityValues(values) {
  return values ? JSON.stringify(values, null, 2) : 'No before-and-after values recorded.';
}

export default function OwnerActivityPage() {
  const { selectedRestaurantId, selectedRestaurant } = useRestaurantAccess();
  const [draftFilters, setDraftFilters] = useState(EMPTY_FILTERS);
  const [filters, setFilters] = useState(EMPTY_FILTERS);
  const [page, setPage] = useState(1);
  const [reloadKey, setReloadKey] = useState(0);
  const [result, setResult] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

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
    ownerService.getActivityLogs(selectedRestaurantId, { ...filters, page, per_page: 20 })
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
  }, [selectedRestaurantId, filters, page, reloadKey]);

  const activities = result?.activities || [];
  const pagination = result?.pagination || { current_page: 1, last_page: 1, total: 0 };
  const filterOptions = result?.filters || { actors: [], actions: [], modules: [] };
  const restaurantName = result?.restaurant?.restaurant_name || selectedRestaurant?.name || 'Your restaurant';

  const updateDraft = (key, value) => {
    setDraftFilters((previous) => ({ ...previous, [key]: value }));
  };

  const applyFilters = (event) => {
    event.preventDefault();
    setFilters({ ...draftFilters });
    setPage(1);
  };

  return (
    <OwnerLayout>
      <section style={{ padding: 'var(--space-4) 0', display: 'flex', flexDirection: 'column', gap: 'var(--space-4)' }}>
        <header>
          <h1 style={{ margin: 0, fontFamily: 'var(--font-heading)', color: 'var(--salo-brown)' }}>Activity Logs</h1>
          <p style={{ margin: '4px 0 0', color: 'var(--text-muted)' }}>{restaurantName} · Restaurant workspace history</p>
        </header>

        <form
          onSubmit={applyFilters}
          aria-label="Filter activity logs"
          style={{
            display: 'grid',
            gridTemplateColumns: 'repeat(auto-fit, minmax(160px, 1fr))',
            gap: 'var(--space-3)',
            alignItems: 'end',
            padding: 'var(--space-4)',
            border: '1px solid var(--border-primary)',
            borderRadius: 'var(--radius-lg)',
            background: 'var(--surface-primary)',
          }}
        >
          <label>
            Search
            <input aria-label="Search activity logs" value={draftFilters.search} onChange={(event) => updateDraft('search', event.target.value)} />
          </label>
          <label>
            Staff member or owner
            <select aria-label="Staff member or owner" value={draftFilters.actor_user_id} onChange={(event) => updateDraft('actor_user_id', event.target.value)}>
              <option value="">All users</option>
              {filterOptions.actors.map((actor) => (
                <option key={actor.user_id} value={actor.user_id}>{actor.name}</option>
              ))}
            </select>
          </label>
          <label>
            Module
            <select aria-label="Activity module" value={draftFilters.module} onChange={(event) => updateDraft('module', event.target.value)}>
              <option value="">All modules</option>
              {filterOptions.modules.map((module) => (
                <option key={module.id} value={module.id}>{module.label}</option>
              ))}
            </select>
          </label>
          <label>
            Activity type
            <select aria-label="Activity type" value={draftFilters.action} onChange={(event) => updateDraft('action', event.target.value)}>
              <option value="">All activity types</option>
              {filterOptions.actions.map((action) => (
                <option key={action} value={action}>{action.replaceAll('_', ' ')}</option>
              ))}
            </select>
          </label>
          <label>
            From
            <input aria-label="From date" type="date" value={draftFilters.from} onChange={(event) => updateDraft('from', event.target.value)} />
          </label>
          <label>
            To
            <input aria-label="To date" type="date" value={draftFilters.to} onChange={(event) => updateDraft('to', event.target.value)} />
          </label>
          <Button type="submit" variant="primary">Apply filters</Button>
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
            <div aria-label="Restaurant activity records" style={{ display: 'grid', gap: 'var(--space-3)' }}>
              {activities.map((activity) => (
                <article
                  key={activity.log_id}
                  style={{
                    padding: 'var(--space-4)',
                    border: '1px solid var(--border-primary)',
                    borderRadius: 'var(--radius-lg)',
                    background: 'var(--surface-primary)',
                  }}
                >
                  <div style={{ display: 'flex', justifyContent: 'space-between', flexWrap: 'wrap', gap: 8 }}>
                    <strong>{activity.action_label}</strong>
                    <span>{formatDateTimeManila(activity.created_at)}</span>
                  </div>
                  <p style={{ margin: '8px 0 0' }}>
                    {activity.actor_name} · {activity.actor_position} · {activity.module_label} · {activity.entity_type} #{activity.entity_id}
                  </p>
                  {activity.reason && <p style={{ margin: '6px 0 0' }}>Reason: {activity.reason}</p>}
                  <details style={{ marginTop: 10 }}>
                    <summary>View before-and-after details</summary>
                    <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: 'var(--space-3)', marginTop: 10 }}>
                      <div>
                        <strong>Before</strong>
                        <pre style={{ whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' }}>{formatActivityValues(activity.old_values)}</pre>
                      </div>
                      <div>
                        <strong>After</strong>
                        <pre style={{ whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' }}>{formatActivityValues(activity.new_values)}</pre>
                      </div>
                    </div>
                  </details>
                </article>
              ))}
            </div>
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 12, flexWrap: 'wrap' }}>
              <span>{pagination.total} activities · Page {pagination.current_page} of {pagination.last_page}</span>
              <div style={{ display: 'flex', gap: 8 }}>
                <Button variant="outline" disabled={page <= 1} onClick={() => setPage((current) => current - 1)}>Previous</Button>
                <Button variant="outline" disabled={page >= pagination.last_page} onClick={() => setPage((current) => current + 1)}>Next</Button>
              </div>
            </div>
          </>
        )}
      </section>
    </OwnerLayout>
  );
}
