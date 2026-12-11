import UiIcon from '../common/AppIcons';
import { useEffect, useMemo, useState } from 'react';
import SharedMap from './SharedMap';

const DEFAULT_ORIGIN = { lat: 14.6369, lng: 121.0362 };
const DEFAULT_DEST = { lat: 14.6507, lng: 121.0494 };

export default function DeliverySimulationMap({
  pickupLat,
  pickupLng,
  dropoffLat,
  dropoffLng,
  restaurantName = 'Restaurant Pickup',
  dropoffAddress = 'Customer Drop-off',
  isOutForDelivery = false,
  isDelivered = false,
  height = 240,
}) {
  const origin = useMemo(() => ({
    lat: Number.isFinite(Number(pickupLat)) ? Number(pickupLat) : DEFAULT_ORIGIN.lat,
    lng: Number.isFinite(Number(pickupLng)) ? Number(pickupLng) : DEFAULT_ORIGIN.lng,
  }), [pickupLat, pickupLng]);

  const destination = useMemo(() => ({
    lat: Number.isFinite(Number(dropoffLat)) ? Number(dropoffLat) : DEFAULT_DEST.lat,
    lng: Number.isFinite(Number(dropoffLng)) ? Number(dropoffLng) : DEFAULT_DEST.lng,
  }), [dropoffLat, dropoffLng]);

  const [progress, setProgress] = useState(isDelivered ? 1 : 0);
  const [simKey, setSimKey] = useState(0);

  useEffect(() => {
    if (isDelivered) {
      setProgress(1);
      return undefined;
    }
    if (!isOutForDelivery) {
      setProgress(0);
      return undefined;
    }

    setProgress(0);
    const durationMs = 12000;
    const stepMs = 200;
    const start = Date.now();

    const timer = setInterval(() => {
      const elapsed = Date.now() - start;
      const ratio = Math.min(1, elapsed / durationMs);
      setProgress(ratio);
      if (ratio >= 1) {
        clearInterval(timer);
      }
    }, stepMs);

    return () => clearInterval(timer);
  }, [isOutForDelivery, isDelivered, simKey]);

  const riderPos = useMemo(() => ({
    lat: origin.lat + (destination.lat - origin.lat) * progress,
    lng: origin.lng + (destination.lng - origin.lng) * progress,
  }), [origin, destination, progress]);

  const markers = useMemo(() => {
    const list = [
      {
        id: 'pickup',
        lat: origin.lat,
        lng: origin.lng,
        title: restaurantName,
        subtitle: 'Pickup location',
        type: 'pickup',
      },
      {
        id: 'dropoff',
        lat: destination.lat,
        lng: destination.lng,
        title: 'Customer Drop-off',
        subtitle: dropoffAddress,
        type: 'dropoff',
      },
    ];

    if (isOutForDelivery || isDelivered) {
      list.push({
        id: 'rider',
        lat: riderPos.lat,
        lng: riderPos.lng,
        title: isDelivered ? 'Rider Arrived' : 'Rider On The Way',
        subtitle: isDelivered ? 'Delivered' : `${Math.round(progress * 100)}% of trip`,
        type: 'rider',
      });
    }

    return list;
  }, [origin, destination, restaurantName, dropoffAddress, isOutForDelivery, isDelivered, riderPos, progress]);

  const center = useMemo(() => ({
    lat: (origin.lat + destination.lat) / 2,
    lng: (origin.lng + destination.lng) / 2,
  }), [origin, destination]);

  const googleMapsUrl = `https://www.google.com/maps/dir/?api=1&origin=${origin.lat},${origin.lng}&destination=${destination.lat},${destination.lng}&travelmode=driving`;

  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
      <SharedMap
        center={center}
        zoom={14}
        height={height}
        markers={markers}
        route={{ origin, destination }}
        showCoordsChip={false}
        ariaLabel="Delivery route map"
      />
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: 8, fontSize: 12 }}>
        <span style={{ color: 'var(--text-muted)' }}>
          {isOutForDelivery
            ? progress < 1
              ? <><UiIcon name="bike" size={14} /> Rider en route ({Math.round(progress * 100)}%)</>
              : <><UiIcon name="bike" size={14} /> Rider arrived at drop-off</>
            : isDelivered
              ? '✓ Delivered at drop-off'
              : <><UiIcon name="map-pin" size={14} /> Route ready for pickup</>}
        </span>
        <div style={{ display: 'flex', gap: 12, alignItems: 'center' }}>
          {isOutForDelivery && (
            <button
              type="button"
              onClick={() => setSimKey((k) => k + 1)}
              style={{
                background: 'none',
                border: 'none',
                color: 'var(--accent, #f36b2b)',
                fontWeight: 600,
                cursor: 'pointer',
                padding: 0,
                fontSize: 12,
              }}
            >
              ↻ Replay Trip
            </button>
          )}
          <a
            href={googleMapsUrl}
            target="_blank"
            rel="noopener noreferrer"
            style={{ color: 'var(--accent, #f36b2b)', fontWeight: 600, textDecoration: 'underline' }}
          >
            Open in Google Maps <UiIcon name="external-link" size={13} />
          </a>
        </div>
      </div>
    </div>
  );
}
