const TERMINAL_OR_REACHED_ORDER_STATUSES = new Set([
  'customer_reached',
  'delivered',
  'completed',
  'cancelled',
  'rejected',
  'failed',
]);

export function isTerminalOrReachedOrderStatus(status) {
  return TERMINAL_OR_REACHED_ORDER_STATUSES.has(String(status || '').trim().toLowerCase());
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
        return prev;
      }
      return nextOrder;
    },
  };
}
