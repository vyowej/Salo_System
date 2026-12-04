const FOUR_DIGIT_RE = /^\d{4}$/;

const RESTAURANT_PICKUP_STATUSES = new Set(['accepted', 'preparing', 'ready']);
const CUSTOMER_PIN_STATUSES = new Set(['out_for_delivery', 'arrived']);

export function getVisiblePickupCode(order) {
  if (!order || String(order.fulfillment || '').toLowerCase() !== 'delivery') {
    return null;
  }

  const statusKey = String(order.status || order.orderStatus || '').toLowerCase();
  if (!RESTAURANT_PICKUP_STATUSES.has(statusKey)) {
    return null;
  }

  const code = String(order.pickupCode ?? order.pickup_code ?? '').trim();
  return FOUR_DIGIT_RE.test(code) ? code : null;
}

export function isPickupCodeHandoffStage(order) {
  if (!order || String(order.fulfillment || '').toLowerCase() !== 'delivery') {
    return false;
  }

  const statusKey = String(order.status || order.orderStatus || '').toLowerCase();
  return RESTAURANT_PICKUP_STATUSES.has(statusKey);
}

export function getVisibleDeliveryPin(order, statusKey) {
  if (!order) {
    return null;
  }

  const fulfillment = String(order.fulfillment || '').toLowerCase();
  if (fulfillment !== 'delivery') {
    return null;
  }

  const normalizedStatus = String(statusKey || order.overallStatus || '').toLowerCase();
  if (!CUSTOMER_PIN_STATUSES.has(normalizedStatus)) {
    return null;
  }

  const pin = String(order.deliveryPin ?? order.delivery_pin ?? '').trim();
  return FOUR_DIGIT_RE.test(pin) ? pin : null;
}

export function isDeliveryPinHandoffStage(fulfillment, statusKey) {
  return String(fulfillment || '').toLowerCase() === 'delivery'
    && CUSTOMER_PIN_STATUSES.has(String(statusKey || '').toLowerCase());
}

const TERMINAL_OR_REACHED_PIN_STATUSES = new Set([
  'customer_reached',
  'delivered',
  'completed',
  'cancelled',
  'rejected',
  'failed',
]);

export function isTerminalOrReachedOrderStatus(status) {
  return TERMINAL_OR_REACHED_PIN_STATUSES.has(String(status || '').trim().toLowerCase());
}

export function createOrderDetailRefreshGuard() {
  let mounted = true;
  let seq = 0;
  let activeRouteKey = null;
  let activeOrderId = null;

  return {
    mount() {
      mounted = true;
    },
    beginOrderContext(routeKey) {
      seq += 1;
      activeRouteKey = routeKey !== undefined && routeKey !== null ? String(routeKey) : null;
      activeOrderId = null;
      return seq;
    },
    setActiveOrderId(orderId) {
      activeOrderId = orderId !== undefined && orderId !== null ? String(orderId) : null;
    },
    beginFetch() {
      seq += 1;
      return seq;
    },
    invalidatePending() {
      seq += 1;
      return seq;
    },
    unmount() {
      mounted = false;
      seq += 1;
    },
    isCurrent(requestSeq, expectedRouteKey = undefined) {
      if (!mounted || requestSeq !== seq) {
        return false;
      }
      if (expectedRouteKey !== undefined && String(expectedRouteKey) !== activeRouteKey) {
        return false;
      }
      return true;
    },
    shouldApply(requestSeq, expectedOrderId = null) {
      if (!mounted || requestSeq !== seq) {
        return false;
      }
      if (
        expectedOrderId !== null
        && expectedOrderId !== undefined
        && activeOrderId !== null
        && String(expectedOrderId) !== String(activeOrderId)
      ) {
        return false;
      }
      return true;
    },
    resolveOrderUpdate(prev, nextOrder) {
      if (!nextOrder) return prev;
      if (
        prev
        && String(prev.id) === String(nextOrder.id)
        && isTerminalOrReachedOrderStatus(prev.overallStatus)
        && !isTerminalOrReachedOrderStatus(nextOrder.overallStatus)
      ) {
        return {
          ...prev,
          deliveryPin: null,
        };
      }
      return nextOrder;
    },
  };
}
