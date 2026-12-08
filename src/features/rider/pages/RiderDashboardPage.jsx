import { useCallback, useEffect, useRef, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import Button from '../../../components/common/Button';
import ConfirmDialog from '../../../components/common/ConfirmDialog';
import WarningDialog from '../../../components/common/WarningDialog';
import { StateView as GlobalStateView } from '../../../components/feedback';
import PageHeader from '../components/PageHeader';
import StatCard from '../components/StatCard';
import AvailableDeliveryCard from '../components/AvailableDeliveryCard';
import { RiderAvatarImage } from '../components/RiderAvatarControl';
import riderService from '../../../services/riderService';
import { useAuth } from '../../../hooks/useAuth';
import { canFetchAvailableDeliveries, isRiderOnline } from '../utils/availability';
import { buildCodExposureSummary } from '../utils/codExposure';
import './RiderDashboardPage.css';

const DAILY_TRIP_GOAL = 10;
const AVAILABLE_POLL_INTERVAL_MS = 15000;

const RIDER_DECK_TABS = [
  { id: 'pulse', label: 'Daily Pulse' },
  { id: 'queue', label: 'Order Queue' },
  { id: 'tips', label: 'Rider Tips' },
];

export default function RiderDashboardPage() {
  const { user } = useAuth();
  const navigate = useNavigate();
  const [dashboard, setDashboard] = useState(null);
  const [availableDeliveries, setAvailableDeliveries] = useState([]);
  const [loading, setLoading] = useState(true);
  const [refreshingAvailable, setRefreshingAvailable] = useState(false);
  const [error, setError] = useState(null);
  const [acceptError, setAcceptError] = useState('');
  const [acceptingId, setAcceptingId] = useState(null);
  const [toggling, setToggling] = useState(false);
  const [deckIndex, setDeckIndex] = useState(0);
  const [heroPhotoFailed, setHeroPhotoFailed] = useState(false);
  const [offlineNoticeOpen, setOfflineNoticeOpen] = useState(false);
  const [confirmOfflineOpen, setConfirmOfflineOpen] = useState(false);
  const [offlineBlockedMessage, setOfflineBlockedMessage] = useState('');
  const offlinePromptShownRef = useRef(false);
  const availableInFlightRef = useRef(false);
  const acceptInFlightRef = useRef(false);
  const mountedRef = useRef(true);
  const dashboardSeqRef = useRef(0);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const loadDashboard = useCallback(async ({ silent = false } = {}) => {
    const seq = ++dashboardSeqRef.current;
    if (!silent) {
      setLoading(true);
      setError(null);
    }
    try {
      const data = await riderService.getDashboard();
      if (!mountedRef.current || seq !== dashboardSeqRef.current) return;
      setDashboard(data);
      const availableResult = canFetchAvailableDeliveries(data)
        ? await riderService.getAvailableDeliveries({ perPage: 5 }).catch(() => ({ deliveries: [] }))
        : { deliveries: [] };
      if (!mountedRef.current || seq !== dashboardSeqRef.current) return;
      const list = Array.isArray(availableResult?.deliveries)
        ? availableResult.deliveries
        : Array.isArray(availableResult?.data)
          ? availableResult.data
          : [];
      setAvailableDeliveries(list);
    } catch (err) {
      if (!mountedRef.current || seq !== dashboardSeqRef.current) return;
      if (!silent) {
        setError(err?.message || 'Unable to load rider dashboard.');
      }
    } finally {
      if (mountedRef.current && seq === dashboardSeqRef.current && !silent) {
        setLoading(false);
      }
    }
  }, []);

  const refreshAvailableDeliveries = useCallback(async ({ silent = false } = {}) => {
    if (!canFetchAvailableDeliveries(dashboard)) {
      setAvailableDeliveries([]);
      return;
    }
    if (availableInFlightRef.current) return;
    availableInFlightRef.current = true;
    if (!silent) setRefreshingAvailable(true);
    try {
      const availableResult = await riderService.getAvailableDeliveries({ perPage: 5 });
      const list = Array.isArray(availableResult?.deliveries)
        ? availableResult.deliveries
        : Array.isArray(availableResult?.data)
          ? availableResult.data
          : [];
      setAvailableDeliveries(list);
    } catch {
      // Keep existing state on silent poll error
    } finally {
      availableInFlightRef.current = false;
      if (!silent) setRefreshingAvailable(false);
    }
  }, [dashboard]);

  useEffect(() => {
    loadDashboard();
  }, [loadDashboard]);

  useEffect(() => {
    const handleRiderUpdated = () => {
      loadDashboard({ silent: true });
    };
    window.addEventListener('salo:riderUpdated', handleRiderUpdated);
    return () => window.removeEventListener('salo:riderUpdated', handleRiderUpdated);
  }, [loadDashboard]);

  useEffect(() => {
    if (!canFetchAvailableDeliveries(dashboard)) {
      return undefined;
    }

    const intervalId = window.setInterval(() => {
      if (document.visibilityState === 'hidden') return;
      refreshAvailableDeliveries({ silent: true });
    }, AVAILABLE_POLL_INTERVAL_MS);

    const handleVisibilityChange = () => {
      if (document.visibilityState === 'visible') {
        loadDashboard({ silent: true });
        refreshAvailableDeliveries({ silent: true });
      }
    };

    document.addEventListener('visibilitychange', handleVisibilityChange);
    return () => {
      window.clearInterval(intervalId);
      document.removeEventListener('visibilitychange', handleVisibilityChange);
    };
  }, [dashboard, loadDashboard, refreshAvailableDeliveries]);

  const handleAcceptDelivery = async (orderId) => {
    if (acceptInFlightRef.current || acceptingId !== null) return;
    acceptInFlightRef.current = true;
    setAcceptingId(orderId);
    setAcceptError('');
    try {
      await riderService.acceptDelivery(orderId);
      window.dispatchEvent(new Event('salo:riderUpdated'));
      navigate('/rider/map');
    } catch (err) {
      const status = err?.status ?? err?.response?.status;
      setAcceptError(
        status === 409
          ? (err?.message || 'This delivery was just accepted by another rider or is no longer available.')
          : (err?.message || 'Unable to accept delivery.'),
      );
      await refreshAvailableDeliveries({ silent: true });
    } finally {
      acceptInFlightRef.current = false;
      setAcceptingId(null);
    }
  };

  useEffect(() => {
    if (loading || !dashboard || offlinePromptShownRef.current) return;
    const riderStatus = dashboard?.rider?.rider_status;
    const online = isRiderOnline(dashboard?.availability);
    const hasPending = Boolean(dashboard?.active_delivery || dashboard?.stats?.has_active_delivery);
    if (riderStatus === 'active' && !online && !hasPending) {
      offlinePromptShownRef.current = true;
      setOfflineNoticeOpen(true);
    }
  }, [dashboard, loading]);

  const performAvailabilityUpdate = async (nextStatus) => {
    if (toggling) return;
    setToggling(true);
    setError(null);
    try {
      await riderService.updateAvailability(nextStatus);
      await loadDashboard();
      window.dispatchEvent(new Event('salo:riderUpdated'));
    } catch (err) {
      const msg = err?.message || 'Unable to update availability.';
      if (nextStatus === 'offline') {
        setOfflineBlockedMessage(msg);
      } else {
        setError(msg);
      }
    } finally {
      setToggling(false);
    }
  };

  const handleToggleAvailability = () => {
    if (toggling) return;
    const currentlyOnline = isRiderOnline(dashboard?.availability);
    if (!currentlyOnline) {
      performAvailabilityUpdate('online');
      return;
    }

    const hasPendingDelivery = Boolean(dashboard?.active_delivery || dashboard?.stats?.has_active_delivery);
    if (hasPendingDelivery) {
      setOfflineBlockedMessage(
        'You cannot go offline while you have a pending or active delivery. Please complete your current delivery first.',
      );
      return;
    }

    setConfirmOfflineOpen(true);
  };

  if (loading) {
    return (
      <div className="rider-page-shell rider-dashboard-page">
        <PageHeader title="Rider dashboard" subtitle="Ready for today's deliveries?" eyebrow="Rider overview" />
        <GlobalStateView state="loading" title="Loading rider dashboard..." />
      </div>
    );
  }

  if (error && !dashboard) {
    return (
      <div className="rider-page-shell rider-dashboard-page">
        <PageHeader title="Rider dashboard" subtitle="Ready for today's deliveries?" eyebrow="Rider overview" />
        <GlobalStateView state="error" title="Could not load dashboard" description={error} onRetry={loadDashboard} />
      </div>
    );
  }

  const rider = dashboard?.rider || {};
  const stats = dashboard?.stats || {};
  const isRiderActive = rider.rider_status === 'active';
  const isOnline = isRiderOnline(dashboard?.availability);
  const activeDelivery = dashboard?.active_delivery || null;
  const displayName = user?.name || rider.name || user?.username || 'Rider';
  const firstName = displayName.split(' ')[0];
  const completedToday = Number(stats.completed_today ?? 0);
  const goalPercent = Math.min(100, Math.round((completedToday / DAILY_TRIP_GOAL) * 100));
  const activeTab = RIDER_DECK_TABS[deckIndex];
  const codSummary = buildCodExposureSummary(dashboard?.cod_exposure, { loading, error });

  return (
    <div className="rider-page-shell rider-dashboard-page">
      <PageHeader title="Rider dashboard" subtitle="Ready for today's deliveries?" eyebrow="Rider overview" />

      {!isRiderActive && (
        <div
          role="status"
          style={{
            marginBottom: 'var(--space-4)',
            padding: 'var(--space-3) var(--space-4)',
            borderRadius: 'var(--radius-md)',
            background: 'var(--status-warning-bg, #fff8e1)',
            color: 'var(--status-warning-text, #7c5800)',
            fontSize: 'var(--font-size-sm)',
            fontWeight: 600,
          }}
        >
          Awaiting activation — an admin must activate your rider account (status: {rider.rider_status || 'approved'}) before you can go online or accept deliveries.
        </div>
      )}

      {error && (
        <div role="alert" style={{ marginBottom: 'var(--space-4)', color: 'var(--danger, #c62828)', fontSize: 'var(--font-size-sm)' }}>
          {error}
        </div>
      )}

      {/* ── 1 & 5. Hero Shift & Live Pulse Banner ─────────────────── */}
      <section className="rider-hero-banner" aria-label="Rider status and shift overview">
        <div className="rider-hero-media" aria-hidden="true">
          {!heroPhotoFailed ? (
            <img
              src="/assets/rider/rider-hero.jpg"
              alt=""
              className="rider-hero-photo"
              onError={() => setHeroPhotoFailed(true)}
            />
          ) : (
            <div className="rider-hero-fallback">
              <span className="rider-hero-orb rider-hero-orb--1" />
              <span className="rider-hero-orb rider-hero-orb--2" />
            </div>
          )}
          <div className="rider-hero-scrim" />
        </div>

        <div className="rider-hero-content">
          <div className="rider-hero-left">
            <div className="rider-status-bar-avatar rider-hero-avatar" aria-hidden="true">
              <RiderAvatarImage
                src={rider.profile_photo || user?.avatar}
                initials={displayName.slice(0, 2).toUpperCase()}
              />
            </div>
            <div>
              <div className="rider-hero-pill-row">
                <span className={`rider-live-pill ${isOnline ? 'is-online' : 'is-offline'}`}>
                  <span className="rider-live-dot" aria-hidden="true" />
                  {isOnline ? 'Online & receiving' : 'Offline'}
                </span>
                <span className="rider-zone-pill">
                  {rider.base_city || 'Zone not set'}
                </span>
              </div>
              <h2 className="rider-hero-greeting">
                {!isRiderActive
                  ? `Welcome, ${firstName}`
                  : isOnline
                    ? `Ready to roll, ${firstName}?`
                    : `Take a breather, ${firstName}`}
              </h2>
              <p className="rider-hero-sub">
                {activeDelivery
                  ? `You have an active delivery (${activeDelivery.order_reference || `#${activeDelivery.order_id}`}) in progress.`
                  : availableDeliveries.length > 0
                    ? `${availableDeliveries.length} ${availableDeliveries.length === 1 ? 'delivery is' : 'deliveries are'} waiting in your area.`
                    : 'Your route is clear. Stay online to catch incoming kitchen pickups.'}
              </p>
            </div>
          </div>

          <div className="rider-hero-actions">
            <Button
              variant={isOnline ? 'secondary' : 'primary'}
              size="md"
              className={!isOnline && isRiderActive ? 'rider-go-online-btn' : ''}
              onClick={handleToggleAvailability}
              disabled={toggling || !isRiderActive}
            >
              {!isRiderActive ? 'Awaiting activation' : toggling ? 'Updating...' : isOnline ? 'Go offline' : 'Go online'}
            </Button>
            <Link to={activeDelivery ? '/rider/deliveries/active' : '/rider/deliveries'} style={{ textDecoration: 'none' }}>
              <Button variant="outline" size="md">
                {activeDelivery ? 'Open active trip →' : 'Find deliveries →'}
              </Button>
            </Link>
          </div>
        </div>
      </section>

      {/* ── Stat Cards ────────────────────────────────────────────── */}
      <section className="rider-stats-grid">
        <StatCard label="Completed today" value={String(completedToday)} tone="green" />
        <StatCard label="Active delivery" value={stats.has_active_delivery ? '1 Active' : 'None'} tone="gold" />
        <StatCard label="Available nearby" value={String(availableDeliveries.length)} tone="brown" />
      </section>

      {/* ── COD Cash-on-Hand Exposure ─────────────────────────────── */}
      <section
        className={`rider-cod-exposure-card rider-cod-exposure-card--${codSummary.tone}`}
        aria-label="COD cash-on-hand exposure"
      >
        <div className="rider-cod-exposure-header">
          <div>
            <span className="rider-cod-exposure-eyebrow">Cash-on-hand cap</span>
            <h2 className="rider-cod-exposure-title">COD Exposure</h2>
          </div>
          <span className={`rider-cod-exposure-badge rider-cod-exposure-badge--${codSummary.tone}`}>
            {codSummary.statusLabel}
          </span>
        </div>

        {codSummary.state === 'ready' ? (
          <>
            <div className="rider-cod-exposure-metrics">
              <div className="rider-cod-exposure-metric">
                <span>Current COD exposure</span>
                <strong>{codSummary.currentExposureFormatted}</strong>
              </div>
              <div className="rider-cod-exposure-metric">
                <span>Configured limit</span>
                <strong>{codSummary.configuredLimitFormatted}</strong>
              </div>
              <div className="rider-cod-exposure-metric">
                <span>Remaining capacity</span>
                <strong>{codSummary.remainingCapacityFormatted}</strong>
              </div>
              <div className="rider-cod-exposure-metric">
                <span>Limit used</span>
                <strong>{codSummary.usagePercentageLabel}</strong>
              </div>
            </div>

            <div className="rider-cod-exposure-progress" role="progressbar" aria-valuenow={Math.round(codSummary.clampedBarPercent)} aria-valuemin={0} aria-valuemax={100}>
              <div
                className={`rider-cod-exposure-progress-fill rider-cod-exposure-progress-fill--${codSummary.tone}`}
                style={{ width: `${codSummary.clampedBarPercent}%` }}
              />
            </div>

            <p className="rider-cod-exposure-guidance">{codSummary.guidanceText}</p>
          </>
        ) : (
          <p className="rider-cod-exposure-guidance" role="status">
            {codSummary.errorMessage || codSummary.guidanceText}
          </p>
        )}

        <div className="rider-cod-exposure-footer">
          <p className="rider-cod-exposure-explain">
            Includes active uncollected COD (accepted, picked-up, in-transit) and delivered COD awaiting remittance confirmation (pending, submitted, discrepancy). Confirmed remittances, online payments, cancelled/failed, and reassigned cancelled deliveries are excluded.
          </p>
          <Link to="/rider/earnings" className="rider-cod-exposure-link">
            Manage COD remittance →
          </Link>
        </div>
      </section>

      {/* ── Active Delivery Banner or Available Deliveries Queue ──── */}
      {activeDelivery ? (
        <section className="rider-active-banner" aria-label="Active delivery">
          <div>
            <span className="rider-active-banner-eyebrow">Active delivery</span>
            <h2 className="rider-active-banner-title">
              {activeDelivery.order_reference} · {activeDelivery.restaurant_name || 'Restaurant'}
            </h2>
            <p className="rider-active-banner-copy">
              Complete your current delivery before accepting another order.
            </p>
          </div>
          <Link to="/rider/deliveries/active">
            <Button variant="primary" size="sm">Open active delivery</Button>
          </Link>
        </section>
      ) : (
        <section className="rider-available-section" aria-label="Available deliveries">
          <div className="rider-available-header">
            <div>
              <h2>Available deliveries</h2>
              <p>Orders ready for pickup right now</p>
            </div>
            <div className="rider-available-header-actions">
              {isRiderActive && isOnline && (
                <Button
                  type="button"
                  variant="secondary"
                  size="sm"
                  disabled={refreshingAvailable}
                  onClick={() => refreshAvailableDeliveries()}
                >
                  {refreshingAvailable ? 'Refreshing...' : 'Refresh'}
                </Button>
              )}
              <Link to="/rider/deliveries" className="rider-available-see-all">
                View all →
              </Link>
            </div>
          </div>

          {acceptError && (
            <div role="alert" className="rider-available-alert">
              {acceptError}
            </div>
          )}

          {!isRiderActive ? (
            <div className="rider-available-empty" role="status">
              Your rider account is awaiting activation. Once activated by an admin, you can go online and accept deliveries here.
            </div>
          ) : !isOnline ? (
            <div className="rider-available-empty" role="status">
              <p style={{ margin: '0 0 var(--space-3)' }}>
                You are currently offline. Go online to view and accept available deliveries.
              </p>
              <Button
                type="button"
                variant="primary"
                size="sm"
                disabled={toggling}
                onClick={handleToggleAvailability}
              >
                {toggling ? 'Updating...' : 'Go online'}
              </Button>
            </div>
          ) : availableDeliveries.length === 0 ? (
            <div className="rider-available-empty" role="status">
              No deliveries ready for pickup right now. New ready orders will appear here automatically.
            </div>
          ) : (
            <div className="rider-available-grid">
              {availableDeliveries.map((delivery) => (
                <AvailableDeliveryCard
                  key={delivery.order_id}
                  delivery={delivery}
                  accepting={acceptingId === delivery.order_id}
                  disabled={acceptingId !== null}
                  onAccept={handleAcceptDelivery}
                />
              ))}
            </div>
          )}
        </section>
      )}

      {/* ── 2. Quick Actions Launchpad ────────────────────────────── */}
      <section className="rider-quick-actions" aria-label="Quick rider actions">
        <Link to="/rider/deliveries" className="rider-quick-card">
          <span className="rider-quick-icon" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round">
              <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z" />
              <polyline points="3.27 6.96 12 12.01 20.73 6.96" />
              <line x1="12" y1="22.08" x2="12" y2="12" />
            </svg>
          </span>
          <div className="rider-quick-copy">
            <strong>Available Deliveries</strong>
            <span>{availableDeliveries.length > 0 ? `${availableDeliveries.length} ready for pickup` : 'Browse open orders'}</span>
          </div>
          <span className="rider-quick-arrow" aria-hidden="true">→</span>
        </Link>

        <Link to="/rider/map" className="rider-quick-card">
          <span className="rider-quick-icon" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round">
              <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z" />
              <circle cx="12" cy="10" r="3" />
            </svg>
          </span>
          <div className="rider-quick-copy">
            <strong>Live Map & GPS</strong>
            <span>{rider.base_city || 'Track routes & zones'}</span>
          </div>
          <span className="rider-quick-arrow" aria-hidden="true">→</span>
        </Link>

        <Link to="/rider/schedule" className="rider-quick-card">
          <span className="rider-quick-icon" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round">
              <rect x="3" y="4" width="18" height="18" rx="2" ry="2" />
              <line x1="16" y1="2" x2="16" y2="6" />
              <line x1="8" y1="2" x2="8" y2="6" />
              <line x1="3" y1="10" x2="21" y2="10" />
            </svg>
          </span>
          <div className="rider-quick-copy">
            <strong>Shift Schedule</strong>
            <span>Plan your riding hours</span>
          </div>
          <span className="rider-quick-arrow" aria-hidden="true">→</span>
        </Link>

        <Link to="/rider/reviews" className="rider-quick-card">
          <span className="rider-quick-icon" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round">
              <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2" />
            </svg>
          </span>
          <div className="rider-quick-copy">
            <strong>Ratings & Reviews</strong>
            <span>Customer ratings &amp; comments</span>
          </div>
          <span className="rider-quick-arrow" aria-hidden="true">→</span>
        </Link>

        <Link to="/rider/support" className="rider-quick-card">
          <span className="rider-quick-icon" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round">
              <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
            </svg>
          </span>
          <div className="rider-quick-copy">
            <strong>Safety & Support</strong>
            <span>Help center & guidelines</span>
          </div>
          <span className="rider-quick-arrow" aria-hidden="true">→</span>
        </Link>
      </section>

      {/* ── 3 & 4. Interactive Pulse Graph + Active / Queue Deck ── */}
      <section className="rider-pulse-deck" aria-label="Shift pulse and activity">
        <div className="rider-pulse-header">
          <div>
            <span className="rider-pulse-eyebrow">SHIFT PULSE</span>
            <h2 className="rider-pulse-title">Today on the road</h2>
          </div>

          <div className="rider-pulse-controls">
            <div className="rider-pulse-tabs" role="tablist" aria-label="Shift pulse views">
              {RIDER_DECK_TABS.map((tab, idx) => (
                <button
                  key={tab.id}
                  type="button"
                  role="tab"
                  aria-selected={idx === deckIndex}
                  className={`rider-pulse-tab ${idx === deckIndex ? 'is-active' : ''}`.trim()}
                  onClick={() => setDeckIndex(idx)}
                >
                  {tab.label}
                </button>
              ))}
            </div>
            <button
              type="button"
              className="rider-pulse-next-btn"
              onClick={() => setDeckIndex((idx) => (idx + 1) % RIDER_DECK_TABS.length)}
            >
              Next →
            </button>
          </div>
        </div>

        <div key={activeTab.id} className="rider-pulse-body" role="tabpanel" aria-label={activeTab.label}>
          {activeTab.id === 'pulse' && (
            <div className="rider-pulse-grid">
              <div className="rider-goal-card">
                <svg viewBox="0 0 110 110" className="rider-goal-ring" role="img" aria-label={`${completedToday} of ${DAILY_TRIP_GOAL} daily trips`}>
                  <circle cx="55" cy="55" r="42" fill="none" stroke="var(--surface-secondary)" strokeWidth="10" />
                  <circle
                    cx="55"
                    cy="55"
                    r="42"
                    fill="none"
                    stroke="var(--accent)"
                    strokeWidth="10"
                    strokeDasharray={`${Math.max(10, (goalPercent / 100) * 264)} 264`}
                    strokeLinecap="round"
                    transform="rotate(-90 55 55)"
                    className="rider-goal-arc"
                  />
                  <text x="55" y="52" textAnchor="middle" className="rider-goal-val">{completedToday}</text>
                  <text x="55" y="68" textAnchor="middle" className="rider-goal-sub">/ {DAILY_TRIP_GOAL} trips</text>
                </svg>
                <div className="rider-goal-copy">
                  <strong>Daily Trip Goal</strong>
                  <p>
                    {completedToday >= DAILY_TRIP_GOAL
                      ? 'Goal reached! Great hustle today.'
                      : `${DAILY_TRIP_GOAL - completedToday} more ${DAILY_TRIP_GOAL - completedToday === 1 ? 'trip' : 'trips'} to hit today's target.`}
                  </p>
                </div>
              </div>

              <div className="rider-active-panel">
                {activeDelivery ? (
                  <>
                    <span className="rider-panel-tag is-active">Active Trip</span>
                    <h3>{activeDelivery.restaurant_name || 'Current Pickup'}</h3>
                    <p>
                      Order <strong>{activeDelivery.order_reference || `#${activeDelivery.order_id}`}</strong> · Status: {activeDelivery.delivery_status}
                    </p>
                    <Link to="/rider/deliveries/active" style={{ textDecoration: 'none' }}>
                      <Button variant="primary" size="sm">View active delivery →</Button>
                    </Link>
                  </>
                ) : (
                  <>
                    <span className="rider-panel-tag">Standby</span>
                    <h3>No active delivery right now</h3>
                    <p>Go online and accept a ready order from Available deliveries to start your next trip.</p>
                    <Link to="/rider/deliveries" style={{ textDecoration: 'none' }}>
                      <Button variant="primary" size="sm">View available deliveries →</Button>
                    </Link>
                  </>
                )}
              </div>
            </div>
          )}

          {activeTab.id === 'queue' && (
            <div className="rider-queue-list">
              {availableDeliveries.length === 0 ? (
                <div className="rider-queue-empty">
                  <strong>No open orders in the queue right now</strong>
                  <p>Check back in a moment or keep your status online to receive new dispatch alerts.</p>
                </div>
              ) : (
                availableDeliveries.slice(0, 3).map((order) => (
                  <div key={order.order_id || order.id} className="rider-queue-row">
                    <div>
                      <strong>{order.restaurant_name || 'Partner Kitchen'}</strong>
                      <span>{order.order_reference || `#${order.order_id || order.id}`} · {order.delivery_city || rider.base_city || 'Nearby'}</span>
                    </div>
                    <Link to="/rider/deliveries" style={{ textDecoration: 'none' }}>
                      <Button variant="outline" size="sm">Inspect →</Button>
                    </Link>
                  </div>
                ))
              )}
            </div>
          )}

          {activeTab.id === 'tips' && (
            <div className="rider-tips-grid">
              <div className="rider-tip-item">
                <strong>Keep GPS active</strong>
                <p>Accurate location sharing helps dispatch match you with nearby kitchens faster.</p>
              </div>
              <div className="rider-tip-item">
                <strong>Verify pickup items</strong>
                <p>Double-check order references and sealed bags before marking an order Picked Up.</p>
              </div>
              <div className="rider-tip-item">
                <strong>Stay safe on the road</strong>
                <p>Use the Safety & Support center anytime you need urgent assistance during a trip.</p>
              </div>
            </div>
          )}
        </div>
      </section>

      <ConfirmDialog
        open={offlineNoticeOpen}
        title="You are currently offline"
        message="You won't receive or be matched with any new delivery orders while offline. Go online whenever you're ready to start riding."
        confirmLabel="Go online now"
        cancelLabel="Stay offline"
        confirmClassName="rider-go-online-btn"
        onCancel={() => setOfflineNoticeOpen(false)}
        onConfirm={() => {
          setOfflineNoticeOpen(false);
          performAvailabilityUpdate('online');
        }}
      />

      <ConfirmDialog
        open={confirmOfflineOpen}
        title="Go offline?"
        message="Are you sure you want to go offline? You won't receive any new delivery orders while offline."
        confirmLabel="Yes, go offline"
        cancelLabel="Stay online"
        onCancel={() => setConfirmOfflineOpen(false)}
        onConfirm={() => {
          setConfirmOfflineOpen(false);
          performAvailabilityUpdate('offline');
        }}
      />

      <WarningDialog
        open={Boolean(offlineBlockedMessage)}
        title="Cannot go offline"
        message={offlineBlockedMessage}
        onClose={() => setOfflineBlockedMessage('')}
      />
    </div>
  );
}
