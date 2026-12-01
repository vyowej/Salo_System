import { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import Button from '../../../components/common/Button';
import ConfirmDialog from '../../../components/common/ConfirmDialog';
import WarningDialog from '../../../components/common/WarningDialog';
import { Card, CardBody } from '../../../components/common/Card';
import { StateView as GlobalStateView } from '../../../components/feedback';
import PageHeader from '../components/PageHeader';
import locationApiService from '../../../services/locationApiService';
import riderService from '../../../services/riderService';
import './RiderGoOnlinePage.css';

function getCurrentPositionAsync(options = { enableHighAccuracy: true, timeout: 10000, maximumAge: 30000 }) {
  return new Promise((resolve, reject) => {
    if (typeof navigator === 'undefined' || !navigator.geolocation) {
      reject(new Error('Geolocation is not supported by your browser. Location access is required to go online.'));
      return;
    }

    navigator.geolocation.getCurrentPosition(
      (position) => resolve(position),
      (geoError) => {
        if (geoError?.code === 1) {
          reject(new Error('Location permission was denied. Please allow location access to go online.'));
          return;
        }
        if (geoError?.code === 3) {
          reject(new Error('Location request timed out. Please check your GPS signal and try again.'));
          return;
        }
        reject(new Error('Unable to determine your current GPS location. Please try again.'));
      },
      options,
    );
  });
}

function buildRiderLocationPayload(coords) {
  const latitude = Number(coords?.latitude);
  const longitude = Number(coords?.longitude);
  if (!Number.isFinite(latitude) || latitude < -90 || latitude > 90 || !Number.isFinite(longitude) || longitude < -180 || longitude > 180) {
    throw new Error('Received invalid GPS coordinates. Please try again.');
  }

  const payload = { latitude, longitude };
  if (Number.isFinite(coords?.accuracy) && coords.accuracy >= 0) {
    payload.accuracy_meters = coords.accuracy;
  }
  if (Number.isFinite(coords?.heading) && coords.heading >= 0 && coords.heading <= 360) {
    payload.heading = coords.heading;
  }
  if (Number.isFinite(coords?.speed) && coords.speed >= 0) {
    payload.speed_mps = coords.speed;
  }
  return payload;
}

export default function RiderGoOnlinePage() {
  const [dashboard, setDashboard] = useState(null);
  const [zoneCities, setZoneCities] = useState([]);
  const [selectedZoneCityId, setSelectedZoneCityId] = useState('');
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState(null);
  const [notice, setNotice] = useState('');
  const [confirmOfflineOpen, setConfirmOfflineOpen] = useState(false);
  const [offlineBlockedMessage, setOfflineBlockedMessage] = useState('');

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const [data, areas] = await Promise.all([
        riderService.getDashboard(),
        locationApiService.getActiveServiceAreas().catch(() => []),
      ]);
      setDashboard(data);

      const cityMap = new Map();
      (Array.isArray(areas) ? areas : []).forEach((area) => {
        if (area?.city_id && area?.city_name && !cityMap.has(String(area.city_id))) {
          cityMap.set(String(area.city_id), {
            city_id: Number(area.city_id),
            city_name: area.city_name,
            province_name: area.province_name || '',
          });
        }
      });
      if (data?.rider?.base_city_id && data?.rider?.base_city && !cityMap.has(String(data.rider.base_city_id))) {
        cityMap.set(String(data.rider.base_city_id), {
          city_id: Number(data.rider.base_city_id),
          city_name: data.rider.base_city,
          province_name: '',
        });
      }
      const citiesList = Array.from(cityMap.values());
      setZoneCities(citiesList);
      setSelectedZoneCityId((prev) => {
        if (data?.availability?.zone_city_id) return String(data.availability.zone_city_id);
        if (prev && cityMap.has(String(prev))) return String(prev);
        if (data?.rider?.base_city_id) return String(data.rider.base_city_id);
        return citiesList[0]?.city_id ? String(citiesList[0].city_id) : '';
      });
    } catch (err) {
      setError(err?.message || 'Unable to load availability.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  const isRiderOnline = (avail) => (
    typeof avail === 'string'
      ? avail === 'online'
      : Boolean(avail?.is_online || avail?.status === 'online')
  );

  const performToggle = async (nextStatus) => {
    if (saving) return;
    setSaving(true);
    setError(null);
    setNotice('');
    try {
      if (nextStatus === 'online') {
        const position = await getCurrentPositionAsync();
        const locationPayload = buildRiderLocationPayload(position?.coords);
        await riderService.postRiderLocation(locationPayload);
      }

      await riderService.updateAvailability(
        nextStatus,
        nextStatus === 'online' && selectedZoneCityId ? { zoneCityId: Number(selectedZoneCityId) } : {},
      );
      await load();
      window.dispatchEvent(new Event('salo:riderUpdated'));
      setNotice(
        nextStatus === 'online'
          ? 'Status updated to online and GPS location recorded.'
          : 'Status updated to offline.',
      );
    } catch (err) {
      const msg = err?.message || 'Unable to update availability.';
      if (nextStatus === 'offline') {
        setOfflineBlockedMessage(msg);
      } else {
        setError(msg);
      }
    } finally {
      setSaving(false);
    }
  };

  const handleToggle = () => {
    if (saving) return;
    const nextStatus = isRiderOnline(dashboard?.availability) ? 'offline' : 'online';
    if (nextStatus === 'online') {
      performToggle('online');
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
      <div className="rider-page-shell">
        <PageHeader title="Go online" subtitle="Manage your driver availability." eyebrow="Availability" />
        <GlobalStateView state="loading" title="Loading availability..." />
      </div>
    );
  }

  if (error && !dashboard) {
    return (
      <div className="rider-page-shell">
        <PageHeader title="Go online" subtitle="Manage your driver availability." eyebrow="Availability" />
        <GlobalStateView state="error" title="Could not load availability" description={error} onRetry={load} />
      </div>
    );
  }

  const isOnline = isRiderOnline(dashboard?.availability);
  const isRiderActive = dashboard?.rider?.rider_status === 'active';

  return (
    <div className="rider-page-shell">
      <PageHeader title="Go online" subtitle="Manage your driver availability." eyebrow="Availability" />
      <Card>
        <CardBody className="rider-go-online-body">
          {!isRiderActive && (
            <div role="status" style={{ marginBottom: 'var(--space-3)', color: 'var(--status-warning-text, #7c5800)', fontWeight: 600 }}>
              Awaiting activation — only active riders can go online.
            </div>
          )}
          <div className="rider-go-online-header">
            <div>
              <h2>Driver Mode: {isOnline ? 'Online' : 'Offline'}</h2>
              <p>
                Base city: {dashboard?.rider?.base_city || 'Not set'} · Account status: {dashboard?.rider?.rider_status || 'pending'}
                {isOnline && dashboard?.availability?.zone_city_name ? ` · Active zone: ${dashboard.availability.zone_city_name}` : ''}
              </p>
              {dashboard?.schedule_eligibility && (
                <p style={{ fontSize: 'var(--font-size-xs)', color: 'var(--text-muted)', marginTop: 4 }}>
                  Schedule: {dashboard.schedule_eligibility.on_approved_schedule ? 'Within approved shift' : 'Outside preferred shift'}
                  {dashboard.schedule_eligibility.enforce_rider_schedule ? ' (enforced)' : ' (soft priority)'}
                </p>
              )}
            </div>
          </div>

          {!isOnline && zoneCities.length > 0 && (
            <div style={{ marginBottom: 'var(--space-3)' }}>
              <label htmlFor="rider-zone-city-select" style={{ display: 'block', fontSize: 'var(--font-size-sm)', fontWeight: 600, marginBottom: 4 }}>
                Service Zone (City)
              </label>
              <select
                id="rider-zone-city-select"
                value={selectedZoneCityId}
                onChange={(e) => setSelectedZoneCityId(e.target.value)}
                disabled={saving || !isRiderActive}
                style={{
                  width: '100%',
                  maxWidth: 360,
                  minHeight: 44,
                  padding: '8px 12px',
                  borderRadius: 'var(--radius-sm)',
                  border: '1px solid var(--border-primary)',
                  background: 'var(--surface-primary)',
                  color: 'var(--text-primary)',
                  fontSize: 'max(16px, 1rem)',
                }}
              >
                {zoneCities.map((c) => (
                  <option key={c.city_id} value={String(c.city_id)}>
                    {c.city_name}{c.province_name ? ` (${c.province_name})` : ''}
                  </option>
                ))}
              </select>
            </div>
          )}

          {error && <p role="alert" style={{ color: 'var(--danger, #c62828)' }}>{error}</p>}
          {notice && <p role="status" style={{ color: 'var(--success, #2e7d32)' }}>{notice}</p>}

          <div className="rider-go-online-actions">
            <Button
              variant={isOnline ? 'secondary' : 'primary'}
              className={!isOnline && isRiderActive ? 'rider-go-online-btn' : ''}
              onClick={handleToggle}
              disabled={saving || !isRiderActive}
            >
              {!isRiderActive ? 'Awaiting activation' : saving ? 'Updating...' : isOnline ? 'Go offline' : 'Go online'}
            </Button>
            <Link to="/rider">
              <Button variant="secondary">Back to dashboard</Button>
            </Link>
          </div>
        </CardBody>
      </Card>

      <ConfirmDialog
        open={confirmOfflineOpen}
        title="Go offline?"
        message="Are you sure you want to go offline? You won't receive any new delivery orders while offline."
        confirmLabel="Yes, go offline"
        cancelLabel="Stay online"
        onCancel={() => setConfirmOfflineOpen(false)}
        onConfirm={() => {
          setConfirmOfflineOpen(false);
          performToggle('offline');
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
