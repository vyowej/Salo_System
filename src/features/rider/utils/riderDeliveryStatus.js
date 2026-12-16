export function getRiderDeliveryStatus(orderStatus, deliveryStatus) {
  const orderKey = String(orderStatus || '').trim().toLowerCase();
  const deliveryKey = String(deliveryStatus || '').trim().toLowerCase();

  if (orderKey === 'cancelled' || deliveryKey === 'cancelled') {
    return { variant: 'error', label: 'Cancelled' };
  }
  if (orderKey === 'failed' || deliveryKey === 'failed') {
    return { variant: 'error', label: 'Delivery failed' };
  }
  if (orderKey === 'delivered' || deliveryKey === 'delivered') {
    return { variant: 'success', label: 'Delivered' };
  }
  if (orderKey === 'customer_reached') {
    return { variant: 'success', label: 'Customer reached' };
  }
  if (orderKey === 'arrived') {
    return { variant: 'info', label: 'Arrived' };
  }
  if (orderKey === 'out_for_delivery' || ['picked_up', 'in_transit'].includes(deliveryKey)) {
    return { variant: 'info', label: 'Out for delivery' };
  }
  if (['pending_assignment', 'offered'].includes(deliveryKey)) {
    return { variant: 'warning', label: 'Finding a rider' };
  }

  return { variant: 'warning', label: 'Heading to pickup' };
}
