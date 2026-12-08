import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import adminApiService from '../../../services/adminApiService';
import SharedMap from '../../../components/location/SharedMap';
import { formatDateTimeManila } from '../../../utils/format';
import {
  EmptyState,
  Modal,
  PageHeader,
  StateView,
  StatusBadge,
  showAdminToast,
} from '../components';
import {
  classifyRiderBoardStatus,
  createDispatchBoardController,
  extractStopCoordinates,
  formatGpsStatus,
  formatRiderCodSummary,
  isOrderEligibleForReassign,
  validateAssignPayload,
  validateReassignPayload,
} from '../utils/adminDispatchHelpers';
import './AdminDispatchPage.css';

export default function AdminDispatchPage() {
  const [boardState, setBoardState] = useState({
    board: null,
    loading: true,
    refreshing: false,
    error: '',
    staleDataWarning: false,
    lastRefreshedAt: null,
  });
  const [perPage, setPerPage] = useState(25);
  const [selectedTripId, setSelectedTripId] = useState(null);

  const [assignTarget, setAssignTarget] = useState(null); // { mode: 'order'|'batch', orderId?, batchId?, label }
  const [assignRiderId, setAssignRiderId] = useState('');
  const [assignReason, setAssignReason] = useState('');
  const [assignSubmitting, setAssignSubmitting] = useState(false);
  const [assignError, setAssignError] = useState('');

  const [reassignTarget, setReassignTarget] = useState(null); // { order, trip }
  const [reassignRiderId, setReassignRiderId] = useState('');
  const [reassignReason, setReassignReason] = useState('');
  const [reassignSubmitting, setReassignSubmitting] = useState(false);
  const [reassignError, setReassignError] = useState('');

  const controllerRef = useRef(null);
  const perPageRef = useRef(perPage);

  useEffect(() => {
    perPageRef.current = perPage;
  }, [perPage]);

  const refreshBoard = useCallback((silent = false) => {
    if (!controllerRef.current) {
      controllerRef.current = createDispatchBoardController({
        fetchBoard: (params) => adminApiService.getDispatchBoard(params),
        onStateChange: (next) => setBoardState(next),
        pollIntervalMs: 30000,
      });
    }
    return controllerRef.current.refresh({ perPage: perPageRef.current }, { silent });
  }, []);

  useEffect(() => {
    if (!controllerRef.current) {
      controllerRef.current = createDispatchBoardController({
        fetchBoard: (params) => adminApiService.getDispatchBoard(params),
        onStateChange: (next) => setBoardState(next),
        pollIntervalMs: 30000,
      });
    }
    const controller = controllerRef.current;
    controller.refresh({ perPage: perPageRef.current }, { silent: false });
    controller.startPolling(() => ({ perPage: perPageRef.current }));
    return () => {
      controller.stopPolling();
    };
  }, []);

  const board = boardState.board;
  const needsAttention = board?.needs_attention ?? {
    expired_offers: [],
    stalled_pickups: [],
    paused_emergency_batches: [],
    failed_deliveries: [],
  };
  const unassignedPool = board?.unassigned_urgent_pool ?? {
    urgent_pool_batches: [],
    unassigned_ready_orders: [],
  };
  const liveActiveTrips = useMemo(() => board?.live_active_trips ?? [], [board?.live_active_trips]);
  const onlineRiders = useMemo(() => board?.online_riders ?? [], [board?.online_riders]);

  const riderOptions = useMemo(
    () =>
      onlineRiders.map((rider) => ({
        rider,
        statusInfo: classifyRiderBoardStatus(rider),
        codInfo: formatRiderCodSummary(rider),
      })),
    [onlineRiders],
  );

  const selectedMapTrip = useMemo(() => {
    if (liveActiveTrips.length === 0) return null;
    return liveActiveTrips.find((t) => Number(t.batch_id) === Number(selectedTripId)) || liveActiveTrips[0];
  }, [liveActiveTrips, selectedTripId]);

  const selectedTripMarkers = useMemo(() => {
    if (!selectedMapTrip) return [];
    return extractStopCoordinates(selectedMapTrip.stops).map((pt) => ({
      id: `${pt.seq}-${pt.stopType}`,
      lat: pt.lat,
      lng: pt.lng,
      title: `#${pt.seq} ${pt.stopType}: ${pt.label}`,
      type: pt.stopType === 'PICKUP' ? 'pickup' : 'dropoff',
    }));
  }, [selectedMapTrip]);

  const openAssignModal = (target) => {
    setAssignTarget(target);
    setAssignRiderId('');
    setAssignReason('');
    setAssignError('');
  };

  const handleAssignSubmit = async (e) => {
    e.preventDefault();
    if (!assignTarget || assignSubmitting) return;

    const payload = {
      riderId: assignRiderId,
      batchId: assignTarget.mode === 'batch' ? assignTarget.batchId : null,
      orderId: assignTarget.mode === 'order' ? assignTarget.orderId : null,
      reason: assignReason,
    };

    const validation = validateAssignPayload(payload);
    if (!validation.valid) {
      setAssignError(validation.message);
      return;
    }

    setAssignSubmitting(true);
    setAssignError('');
    try {
      await adminApiService.assignDispatch(payload);
      setAssignTarget(null);
      showAdminToast('Delivery assigned successfully.');
      await refreshBoard(true);
    } catch (err) {
      setAssignError(err?.message || 'Unable to assign delivery.');
    } finally {
      setAssignSubmitting(false);
    }
  };

  const openReassignModal = (order, trip) => {
    setReassignTarget({ order, trip });
    setReassignRiderId('');
    setReassignReason('');
    setReassignError('');
  };

  const handleReassignSubmit = async (e) => {
    e.preventDefault();
    if (!reassignTarget || reassignSubmitting) return;

    const expectedRouteVersion = reassignTarget.trip?.route_version;
    const validation = validateReassignPayload({
      riderId: reassignRiderId,
      reason: reassignReason,
      expectedRouteVersion,
    });
    if (!validation.valid) {
      setReassignError(validation.message);
      return;
    }

    setReassignSubmitting(true);
    setReassignError('');
    try {
      await adminApiService.reassignDelivery(reassignTarget.order.order_id, {
        riderId: reassignRiderId,
        reason: reassignReason,
        expectedRouteVersion,
      });
      setReassignTarget(null);
      showAdminToast(`Order #${reassignTarget.order.order_id} reassigned.`);
      await refreshBoard(true);
    } catch (err) {
      setReassignError(err?.message || 'Unable to reassign delivery.');
    } finally {
      setReassignSubmitting(false);
    }
  };

  const totalAttentionCount =
    needsAttention.paused_emergency_batches.length +
    needsAttention.stalled_pickups.length +
    needsAttention.failed_deliveries.length +
    needsAttention.expired_offers.length;

  return (
    <div className="admin-dispatch-page">
      <PageHeader
        title="Dispatch Board"
        subtitle="Monitor live delivery batches, emergency pauses, stalled pickups, unassigned orders, and eligible riders."
      />

      <div className="admin-dispatch-toolbar">
        <div className="admin-dispatch-toolbar__meta">
          <span>
            Server time: <strong>{board?.server_now ? formatDateTimeManila(board.server_now) : '—'}</strong>
          </span>
          <span>
            Last refreshed: <strong>{boardState.lastRefreshedAt ? formatDateTimeManila(boardState.lastRefreshedAt) : '—'}</strong>
          </span>
        </div>

        <div className="admin-dispatch-toolbar__controls">
          <label htmlFor="dispatch-per-page" className="admin-dispatch-meta">
            Rows per section
          </label>
          <select
            id="dispatch-per-page"
            className="admin-dispatch-select"
            value={perPage}
            onChange={(e) => {
              const next = Number(e.target.value);
              setPerPage(next);
              perPageRef.current = next;
              refreshBoard(true);
            }}
          >
            <option value={10}>10</option>
            <option value={25}>25</option>
            <option value={50}>50</option>
          </select>

          <button
            type="button"
            className="admin-dispatch-btn admin-dispatch-btn--primary"
            onClick={() => refreshBoard(Boolean(board))}
            disabled={boardState.loading || boardState.refreshing}
          >
            {boardState.refreshing ? 'Refreshing…' : 'Refresh Board'}
          </button>
        </div>
      </div>

      {boardState.staleDataWarning && boardState.error && (
        <div role="alert" className="admin-dispatch-banner admin-dispatch-banner--warning">
          <span>
            <strong>Data may be stale:</strong> {boardState.error}
          </span>
          <button type="button" className="admin-dispatch-btn" onClick={() => refreshBoard(true)}>
            Retry
          </button>
        </div>
      )}

      {boardState.loading && !board && (
        <StateView state="loading" title="Loading dispatch board…" description="Fetching active batches and rider status." />
      )}

      {!boardState.loading && !board && boardState.error && (
        <StateView
          state="error"
          title="Unable to load dispatch board"
          description={boardState.error}
          actionLabel="Retry"
          onAction={() => refreshBoard(false)}
        />
      )}

      {board && (
        <>
          {/* Section A: Needs Attention */}
          <section className="admin-dispatch-section" aria-labelledby="dispatch-attention-heading">
            <div className="admin-dispatch-section__header">
              <h2 id="dispatch-attention-heading" className="admin-dispatch-section__title">
                Needs Attention ({totalAttentionCount})
              </h2>
            </div>

            {totalAttentionCount === 0 ? (
              <EmptyState title="No urgent escalations" description="No emergency pauses, stalled pickups, failed deliveries, or expired offers." />
            ) : (
              <div className="admin-dispatch-grid">
                {needsAttention.paused_emergency_batches.map((item) => (
                  <article key={`paused-${item.batch_id}`} className="admin-dispatch-card admin-dispatch-card--emergency">
                    <div className="admin-dispatch-row">
                      <strong>Batch #{item.batch_id}</strong>
                      <StatusBadge variant="danger">PAUSED EMERGENCY</StatusBadge>
                    </div>
                    <div className="admin-dispatch-meta">
                      Rider:{' '}
                      {item.rider_id ? (
                        <Link className="admin-dispatch-link" to={`/admin/riders/${item.rider_id}`}>
                          {item.rider_name || `Rider #${item.rider_id}`}
                        </Link>
                      ) : (
                        'Unassigned'
                      )}{' '}
                      · Stop #{item.current_stop_seq} · Route v{item.route_version}
                    </div>
                    <div className="admin-dispatch-meta">
                      Paused at: {item.paused_at ? formatDateTimeManila(item.paused_at) : '—'}
                    </div>
                    <p className="admin-dispatch-modal-note">
                      Emergency-paused batches block route progression and reassignment until resolved. Resume is not supported; resolve affected orders via Admin order cancellation if needed.
                    </p>
                  </article>
                ))}

                {needsAttention.stalled_pickups.map((item) => (
                  <article key={`stalled-${item.delivery_id}`} className="admin-dispatch-card">
                    <div className="admin-dispatch-row">
                      <strong>{item.order_reference}</strong>
                      <StatusBadge variant="warning">STALLED PICKUP ({item.elapsed_minutes}m)</StatusBadge>
                    </div>
                    <div className="admin-dispatch-meta">
                      Batch #{item.batch_id} · {item.restaurant_name} · Stop #{item.pickup_seq}
                    </div>
                    <div className="admin-dispatch-meta">
                      Since: {item.progress_at ? formatDateTimeManila(item.progress_at) : '—'}
                    </div>
                    <div className="admin-dispatch-row">
                      <Link className="admin-dispatch-link" to={`/admin/orders/${item.order_id}`}>
                        View Order
                      </Link>
                      {item.rider_id && (
                        <Link className="admin-dispatch-link" to={`/admin/riders/${item.rider_id}`}>
                          View Rider
                        </Link>
                      )}
                    </div>
                  </article>
                ))}

                {needsAttention.failed_deliveries.map((item) => (
                  <article key={`failed-${item.delivery_id}`} className="admin-dispatch-card">
                    <div className="admin-dispatch-row">
                      <strong>{item.order_reference}</strong>
                      <StatusBadge variant="danger">FAILED DELIVERY</StatusBadge>
                    </div>
                    <div className="admin-dispatch-meta">
                      {item.restaurant_name} · Reason: {item.failure_reason || 'Reported failed'}
                    </div>
                    <div className="admin-dispatch-meta">
                      Failed at: {item.failed_at ? formatDateTimeManila(item.failed_at) : '—'}
                    </div>
                    <Link className="admin-dispatch-link" to={`/admin/orders/${item.order_id}`}>
                      Open Order Detail
                    </Link>
                  </article>
                ))}

                {needsAttention.expired_offers.map((item) => (
                  <article key={`expired-${item.batch_id}`} className="admin-dispatch-card">
                    <div className="admin-dispatch-row">
                      <strong>Batch #{item.batch_id}</strong>
                      <StatusBadge variant="warning">EXPIRED OFFER</StatusBadge>
                    </div>
                    <div className="admin-dispatch-meta">
                      {item.zone_city_name || `Zone #${item.zone_city_id}`} · Round {item.dispatch_round}
                    </div>
                    <div className="admin-dispatch-meta">
                      Updated: {item.updated_at ? formatDateTimeManila(item.updated_at) : '—'}
                    </div>
                  </article>
                ))}
              </div>
            )}
          </section>

          {/* Section B: Unassigned / Urgent Pool */}
          <section className="admin-dispatch-section" aria-labelledby="dispatch-unassigned-heading">
            <div className="admin-dispatch-section__header">
              <h2 id="dispatch-unassigned-heading" className="admin-dispatch-section__title">
                Unassigned &amp; Urgent Pool ({unassignedPool.urgent_pool_batches.length + unassignedPool.unassigned_ready_orders.length})
              </h2>
            </div>

            {unassignedPool.urgent_pool_batches.length === 0 && unassignedPool.unassigned_ready_orders.length === 0 ? (
              <EmptyState title="Queue clear" description="No urgent-pool batches or unassigned ready orders right now." />
            ) : (
              <div className="admin-dispatch-grid">
                {unassignedPool.urgent_pool_batches.map((batch) => (
                  <article key={`urgent-batch-${batch.batch_id}`} className="admin-dispatch-card">
                    <div className="admin-dispatch-row">
                      <strong>Urgent Batch #{batch.batch_id}</strong>
                      <StatusBadge variant="warning">URGENT POOL ({batch.order_count})</StatusBadge>
                    </div>
                    <div className="admin-dispatch-meta">
                      {batch.zone_city_name || `Zone #${batch.zone_city_id}`} · Round {batch.dispatch_round}
                    </div>
                    <ul className="admin-dispatch-stops">
                      {(batch.orders || []).map((ord) => (
                        <li key={ord.order_id} className="admin-dispatch-stop">
                          <span>{ord.order_reference} · {ord.restaurant_name}</span>
                        </li>
                      ))}
                    </ul>
                    <button
                      type="button"
                      className="admin-dispatch-btn admin-dispatch-btn--primary"
                      disabled={!batch.eligible_for_manual_assign}
                      onClick={() =>
                        openAssignModal({
                          mode: 'batch',
                          batchId: batch.batch_id,
                          label: `Urgent Batch #${batch.batch_id} (${batch.order_count} order${batch.order_count === 1 ? '' : 's'})`,
                        })
                      }
                    >
                      Assign Batch to Rider
                    </button>
                  </article>
                ))}

                {unassignedPool.unassigned_ready_orders.map((order) => (
                  <article key={`unassigned-order-${order.order_id}`} className="admin-dispatch-card">
                    <div className="admin-dispatch-row">
                      <strong>{order.order_reference}</strong>
                      <div style={{ display: 'flex', gap: 6 }}>
                        {order.is_multi_cart && <StatusBadge variant="info">MULTI-CART</StatusBadge>}
                        <StatusBadge variant="neutral">READY</StatusBadge>
                      </div>
                    </div>
                    <div className="admin-dispatch-meta">
                      {order.restaurant_name} → {order.delivery_recipient_name || 'Customer'} ({order.delivery_address_text || 'Address on file'})
                    </div>
                    <div className="admin-dispatch-meta">
                      Ready at: {order.ready_at ? formatDateTimeManila(order.ready_at) : '—'}
                    </div>
                    <div className="admin-dispatch-row">
                      <Link className="admin-dispatch-link" to={`/admin/orders/${order.order_id}`}>
                        Order Detail
                      </Link>
                      <button
                        type="button"
                        className="admin-dispatch-btn admin-dispatch-btn--primary"
                        disabled={!order.eligible_for_manual_assign}
                        onClick={() =>
                          openAssignModal({
                            mode: 'order',
                            orderId: order.order_id,
                            label: `${order.order_reference} (${order.restaurant_name})`,
                          })
                        }
                      >
                        Assign Rider
                      </button>
                    </div>
                  </article>
                ))}
              </div>
            )}
          </section>

          {/* Section C: Live Active Trips */}
          <section className="admin-dispatch-section" aria-labelledby="dispatch-active-heading">
            <div className="admin-dispatch-section__header">
              <h2 id="dispatch-active-heading" className="admin-dispatch-section__title">
                Live Active Trips ({liveActiveTrips.length})
              </h2>
            </div>

            {liveActiveTrips.length === 0 ? (
              <EmptyState title="No active trips" description="No accepted, in-progress, or emergency-paused batches right now." />
            ) : (
              <>
                <div className="admin-dispatch-grid">
                  {liveActiveTrips.map((trip) => {
                    const isPaused = trip.batch_status === 'paused_emergency';
                    return (
                      <article
                        key={`trip-${trip.batch_id}`}
                        className={`admin-dispatch-card ${isPaused ? 'admin-dispatch-card--emergency' : ''}`}
                      >
                        <div className="admin-dispatch-row">
                          <strong>Batch #{trip.batch_id}</strong>
                          <StatusBadge variant={isPaused ? 'danger' : 'info'}>
                            {isPaused ? 'PAUSED EMERGENCY' : trip.batch_status.toUpperCase()}
                          </StatusBadge>
                        </div>
                        <div className="admin-dispatch-meta">
                          Rider:{' '}
                          <Link className="admin-dispatch-link" to={`/admin/riders/${trip.rider_id}`}>
                            {trip.rider_name || `Rider #${trip.rider_id}`}
                          </Link>{' '}
                          ({trip.vehicle_type}) · Route v{trip.route_version} · Stop #{trip.current_stop_seq}
                        </div>

                        <ol className="admin-dispatch-stops">
                          {(trip.stops || []).map((stop) => {
                            const isCurrent = Number(stop.seq) === Number(trip.current_stop_seq) && !['completed', 'cancelled', 'failed'].includes(stop.stop_status);
                            return (
                              <li
                                key={`${trip.batch_id}-${stop.seq}-${stop.order_id}`}
                                className={`admin-dispatch-stop ${isCurrent ? 'admin-dispatch-stop--current' : ''}`}
                              >
                                <span>
                                  <strong>#{stop.seq} {stop.stop_type}</strong> · {stop.location_name || stop.restaurant_name || stop.customer_name || `Order #${stop.order_id}`}
                                </span>
                                <StatusBadge variant={isPaused && isCurrent ? 'danger' : stop.stop_status === 'completed' ? 'success' : 'neutral'}>
                                  {isPaused && isCurrent ? 'paused' : stop.stop_status}
                                </StatusBadge>
                              </li>
                            );
                          })}
                        </ol>

                        <div style={{ display: 'flex', flexDirection: 'column', gap: 6 }}>
                          {(trip.orders || []).map((ord) => {
                            const canReassign = isOrderEligibleForReassign(ord, trip);
                            return (
                              <div key={`trip-ord-${ord.order_id}`} className="admin-dispatch-row">
                                <span className="admin-dispatch-meta">
                                  <Link className="admin-dispatch-link" to={`/admin/orders/${ord.order_id}`}>
                                    {ord.order_reference || `Order #${ord.order_id}`}
                                  </Link>{' '}
                                  · {ord.delivery_status}
                                </span>
                                {canReassign ? (
                                  <button
                                    type="button"
                                    className="admin-dispatch-btn"
                                    onClick={() => openReassignModal(ord, trip)}
                                  >
                                    Reassign
                                  </button>
                                ) : (
                                  <span className="admin-dispatch-meta">
                                    {isPaused
                                      ? 'Resolve pause before reassign'
                                      : ord.delivery_status === 'picked_up'
                                        ? 'Picked-up reassignment unsupported'
                                        : 'Not reassignable'}
                                  </span>
                                )}
                              </div>
                            );
                          })}
                        </div>

                        <button
                          type="button"
                          className="admin-dispatch-btn"
                          onClick={() => setSelectedTripId(trip.batch_id)}
                        >
                          {Number(selectedMapTrip?.batch_id) === Number(trip.batch_id) ? 'Showing on Map' : 'Focus on Map'}
                        </button>
                      </article>
                    );
                  })}
                </div>

                {selectedMapTrip && (
                  <div className="admin-dispatch-card">
                    <div className="admin-dispatch-row">
                      <strong>Route Map Preview — Batch #{selectedMapTrip.batch_id}</strong>
                      <span className="admin-dispatch-meta">
                        {selectedTripMarkers.length} stop coordinate(s)
                      </span>
                    </div>
                    {selectedTripMarkers.length > 0 ? (
                      <SharedMap
                        center={{ lat: selectedTripMarkers[0].lat, lng: selectedTripMarkers[0].lng }}
                        markers={selectedTripMarkers}
                        height="260px"
                        interactive
                      />
                    ) : (
                      <p className="admin-dispatch-modal-note">
                        Stop coordinates are absent for Batch #{selectedMapTrip.batch_id}; refer to the ordered stop timeline above.
                      </p>
                    )}
                  </div>
                )}
              </>
            )}
          </section>

          {/* Section D: Online Riders */}
          <section className="admin-dispatch-section" aria-labelledby="dispatch-riders-heading">
            <div className="admin-dispatch-section__header">
              <h2 id="dispatch-riders-heading" className="admin-dispatch-section__title">
                Online &amp; Active Riders ({onlineRiders.length})
              </h2>
            </div>

            {onlineRiders.length === 0 ? (
              <EmptyState title="No online or active riders" description="No riders are currently online or assigned to active trips." />
            ) : (
              <div className="admin-dispatch-table-wrap">
                <table className="admin-dispatch-table">
                  <thead>
                    <tr>
                      <th>Rider</th>
                      <th>Vehicle</th>
                      <th>Zone</th>
                      <th>Status</th>
                      <th>GPS</th>
                      <th>Active Trip</th>
                      <th>COD Cash-on-Hand</th>
                      <th>Manual Assign</th>
                    </tr>
                  </thead>
                  <tbody>
                    {riderOptions.map(({ rider, statusInfo, codInfo }) => {
                      const gps = formatGpsStatus(rider);
                      return (
                        <tr key={rider.rider_id}>
                          <td>
                            <Link className="admin-dispatch-link" to={`/admin/riders/${rider.rider_id}`}>
                              {rider.name || `Rider #${rider.rider_id}`}
                            </Link>
                          </td>
                          <td>{rider.vehicle_type}</td>
                          <td>{rider.zone_city_name || `Zone #${rider.zone_city_id}`}</td>
                          <td>
                            <StatusBadge variant={statusInfo.variant}>{statusInfo.label}</StatusBadge>
                          </td>
                          <td>
                            <StatusBadge variant={gps.variant}>{gps.label}</StatusBadge>
                          </td>
                          <td>
                            {rider.active_batch
                              ? `Batch #${rider.active_batch.batch_id} (${rider.active_batch.batch_status})`
                              : 'None'}
                          </td>
                          <td>
                            <StatusBadge variant={codInfo.variant}>{codInfo.label}</StatusBadge>
                            <div className="admin-dispatch-meta">{codInfo.detail}</div>
                          </td>
                          <td>
                            <StatusBadge variant={statusInfo.eligible ? 'success' : 'neutral'}>
                              {statusInfo.eligible ? 'Eligible' : 'Ineligible'}
                            </StatusBadge>
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>
            )}
          </section>
        </>
      )}

      {/* Assign Modal */}
      <Modal
        isOpen={Boolean(assignTarget)}
        onClose={() => !assignSubmitting && setAssignTarget(null)}
        title="Confirm Manual Rider Assignment"
      >
        <form onSubmit={handleAssignSubmit} className="admin-dispatch-modal-form">
          <p className="admin-dispatch-modal-note">
            Target: <strong>{assignTarget?.label}</strong>. Assignment is validated by the backend (zone, vehicle capacity, item limit, and active batch uniqueness).
          </p>

          <div>
            <label htmlFor="assign-rider-select" className="admin-dispatch-meta">
              Select Eligible Rider
            </label>
            <select
              id="assign-rider-select"
              className="admin-dispatch-select"
              style={{ width: '100%', marginTop: 4 }}
              value={assignRiderId}
              onChange={(e) => setAssignRiderId(e.target.value)}
              required
            >
              <option value="">Choose a rider…</option>
              {riderOptions.map(({ rider, statusInfo, codInfo }) => (
                <option
                  key={rider.rider_id}
                  value={rider.rider_id}
                  disabled={!statusInfo.eligible}
                >
                  {rider.name || `Rider #${rider.rider_id}`} ({rider.vehicle_type}) — {statusInfo.label} · COD: {codInfo.available ? `${codInfo.exposureFormatted} / ${codInfo.limitFormatted}` : 'Unavailable'}
                </option>
              ))}
            </select>
          </div>

          <div>
            <label htmlFor="assign-reason-input" className="admin-dispatch-meta">
              Reason (optional)
            </label>
            <input
              id="assign-reason-input"
              type="text"
              className="admin-dispatch-input"
              style={{ width: '100%', marginTop: 4 }}
              maxLength={255}
              value={assignReason}
              onChange={(e) => setAssignReason(e.target.value)}
              placeholder="e.g. Urgent manual dispatch"
            />
          </div>

          {assignError && (
            <div role="alert" className="admin-dispatch-banner admin-dispatch-banner--danger">
              {assignError}
            </div>
          )}

          <div className="admin-dispatch-row" style={{ justifyContent: 'flex-end' }}>
            <button
              type="button"
              className="admin-dispatch-btn"
              onClick={() => setAssignTarget(null)}
              disabled={assignSubmitting}
            >
              Cancel
            </button>
            <button
              type="submit"
              className="admin-dispatch-btn admin-dispatch-btn--primary"
              disabled={assignSubmitting}
            >
              {assignSubmitting ? 'Assigning…' : 'Confirm Assignment'}
            </button>
          </div>
        </form>
      </Modal>

      {/* Reassign Modal */}
      <Modal
        isOpen={Boolean(reassignTarget)}
        onClose={() => !reassignSubmitting && setReassignTarget(null)}
        title="Confirm Delivery Reassignment"
      >
        <form onSubmit={handleReassignSubmit} className="admin-dispatch-modal-form">
          <p className="admin-dispatch-modal-note">
            Reassigning <strong>{reassignTarget?.order?.order_reference || `Order #${reassignTarget?.order?.order_id}`}</strong> from Batch #{reassignTarget?.trip?.batch_id} (Route v{reassignTarget?.trip?.route_version}). Picked-up deliveries and emergency-paused batches cannot be reassigned.
          </p>

          <div>
            <label htmlFor="reassign-rider-select" className="admin-dispatch-meta">
              Select New Eligible Rider
            </label>
            <select
              id="reassign-rider-select"
              className="admin-dispatch-select"
              style={{ width: '100%', marginTop: 4 }}
              value={reassignRiderId}
              onChange={(e) => setReassignRiderId(e.target.value)}
              required
            >
              <option value="">Choose a rider…</option>
              {riderOptions.map(({ rider, statusInfo, codInfo }) => {
                const isSameRider = Number(rider.rider_id) === Number(reassignTarget?.trip?.rider_id);
                return (
                  <option
                    key={rider.rider_id}
                    value={rider.rider_id}
                    disabled={!statusInfo.eligible || isSameRider}
                  >
                    {rider.name || `Rider #${rider.rider_id}`} ({rider.vehicle_type}) — {isSameRider ? 'Current rider' : statusInfo.label} · COD: {codInfo.available ? `${codInfo.exposureFormatted} / ${codInfo.limitFormatted}` : 'Unavailable'}
                  </option>
                );
              })}
            </select>
          </div>

          <div>
            <label htmlFor="reassign-reason-input" className="admin-dispatch-meta">
              Reason (5–255 characters, required)
            </label>
            <textarea
              id="reassign-reason-input"
              className="admin-dispatch-textarea"
              style={{ marginTop: 4 }}
              minLength={5}
              maxLength={255}
              value={reassignReason}
              onChange={(e) => setReassignReason(e.target.value)}
              placeholder="Explain why this delivery is being reassigned"
              required
            />
          </div>

          {reassignError && (
            <div role="alert" className="admin-dispatch-banner admin-dispatch-banner--danger">
              {reassignError}
            </div>
          )}

          <div className="admin-dispatch-row" style={{ justifyContent: 'flex-end' }}>
            <button
              type="button"
              className="admin-dispatch-btn"
              onClick={() => setReassignTarget(null)}
              disabled={reassignSubmitting}
            >
              Cancel
            </button>
            <button
              type="submit"
              className="admin-dispatch-btn admin-dispatch-btn--primary"
              disabled={reassignSubmitting}
            >
              {reassignSubmitting ? 'Reassigning…' : 'Confirm Reassignment'}
            </button>
          </div>
        </form>
      </Modal>
    </div>
  );
}
