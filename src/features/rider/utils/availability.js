export function isRiderOnline(availability) {
  return typeof availability === 'string'
    ? availability === 'online'
    : Boolean(availability?.is_online || availability?.status === 'online');
}

export function canFetchAvailableDeliveries(dashboard) {
  return dashboard?.rider?.rider_status === 'active'
    && isRiderOnline(dashboard?.availability)
    && !dashboard?.active_delivery
    && !dashboard?.stats?.has_active_delivery;
}
