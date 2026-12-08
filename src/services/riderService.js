import apiClient from './apiClient.js';
import locationApiService from './locationApiService.js';

let inFlightDashboardPromise = null;

export const riderService = {
  async getDashboard() {
    if (inFlightDashboardPromise) {
      return inFlightDashboardPromise;
    }

    inFlightDashboardPromise = (async () => {
      try {
        const response = await apiClient.get('/rider/dashboard');
        return response?.data ?? null;
      } finally {
        inFlightDashboardPromise = null;
      }
    })();

    return inFlightDashboardPromise;
  },

  async getProfile() {
    const response = await apiClient.get('/rider/profile');
    return response?.data?.profile ?? null;
  },

  async updateProfile(data) {
    const response = await apiClient.patch('/rider/profile', data);
    return response?.data?.profile ?? null;
  },

  async uploadProfilePhoto(file) {
    const fd = new FormData();
    fd.append('photo', file);
    const response = await apiClient.post('/rider/profile/photo', fd);
    return response?.data?.profile ?? null;
  },

  async removeProfilePhoto() {
    const response = await apiClient.delete('/rider/profile/photo');
    return response?.data?.profile ?? null;
  },

  async updateAvailability(status, options = {}) {
    const payload = { status };
    if (options?.zoneCityId !== undefined && options?.zoneCityId !== null && options?.zoneCityId !== '') {
      payload.zone_city_id = Number(options.zoneCityId);
    }
    if (options?.stopAfterCurrentTrip !== undefined) {
      payload.stop_after_current_trip = Boolean(options.stopAfterCurrentTrip);
    }
    const response = await apiClient.patch('/rider/availability', payload);
    return response?.data?.availability ?? null;
  },

  async postRiderLocation(payload) {
    return locationApiService.postRiderLocation(payload);
  },

  async getAvailableDeliveries({ page = 1, perPage = 15 } = {}) {
    const params = new URLSearchParams();
    if (page) params.set('page', String(page));
    if (perPage) params.set('per_page', String(perPage));
    const qs = params.toString();
    const response = await apiClient.get(`/rider/deliveries/available${qs ? `?${qs}` : ''}`);
    return response?.data ?? { deliveries: [], pagination: { current_page: 1, last_page: 1, per_page: perPage, total: 0 } };
  },

  async getCurrentDelivery() {
    const response = await apiClient.get('/rider/deliveries/current');
    return response?.data?.delivery ?? null;
  },

  async getCurrentRoute() {
    const response = await apiClient.get('/rider/route/current');
    return response?.data?.route ?? null;
  },

  async arriveAtStop(seq, expectedRouteVersion, coords = {}) {
    const payload = {
      expected_route_version: expectedRouteVersion,
    };
    if (coords?.latitude !== undefined && coords?.latitude !== null) {
      payload.latitude = coords.latitude;
    }
    if (coords?.longitude !== undefined && coords?.longitude !== null) {
      payload.longitude = coords.longitude;
    }
    const response = await apiClient.post(`/rider/route/stops/${encodeURIComponent(seq)}/arrive`, payload);
    return response?.data ?? null;
  },

  async verifyPickup(seq, { orderId, pickupCode, expectedRouteVersion }) {
    const response = await apiClient.post(`/rider/route/stops/${encodeURIComponent(seq)}/pickup`, {
      order_id: orderId,
      pickup_code: String(pickupCode ?? '').trim(),
      expected_route_version: expectedRouteVersion,
    });
    return response?.data ?? null;
  },

  async verifyDeliveryPin(orderId, { deliveryPin, expectedRouteVersion }) {
    const response = await apiClient.post(`/rider/orders/${encodeURIComponent(orderId)}/verify-pin`, {
      delivery_pin: String(deliveryPin ?? '').trim(),
      expected_route_version: expectedRouteVersion,
    });
    return response?.data ?? null;
  },

  async unbatchDelayed(seq, { orderId, expectedRouteVersion, notes = '' }) {
    const payload = {
      order_id: orderId,
      expected_route_version: expectedRouteVersion,
    };
    if (notes && String(notes).trim()) {
      payload.notes = String(notes).trim();
    }
    const response = await apiClient.post(`/rider/route/stops/${encodeURIComponent(seq)}/unbatch-delayed`, payload);
    return response?.data ?? null;
  },

  async getOrder(orderId) {
    const response = await apiClient.get(`/rider/orders/${encodeURIComponent(orderId)}`);
    return response?.data?.order ?? null;
  },

  async arriveAtDropoff(orderId, coords = {}) {
    const response = await apiClient.post(`/rider/orders/${encodeURIComponent(orderId)}/arrive`, coords);
    return response?.data ?? null;
  },

  async startCall(orderId) {
    const response = await apiClient.post(`/rider/orders/${encodeURIComponent(orderId)}/call/start`, {});
    return response?.data ?? null;
  },

  async deliverOrder(orderId, collectedAmount = null, pod = {}) {
    const payload = {};
    if (collectedAmount !== null && collectedAmount !== undefined) {
      payload.collected_amount = collectedAmount;
    }
    if (pod?.recipientName) payload.recipient_name = pod.recipientName;
    if (pod?.deliveryNotes) payload.delivery_notes = pod.deliveryNotes;
    const response = await apiClient.post(`/rider/orders/${encodeURIComponent(orderId)}/deliver`, payload);
    return response?.data?.delivery ?? null;
  },

  async getDeliveryHistory({ page = 1, perPage = 20, status = 'all', search = '' } = {}) {
    const params = new URLSearchParams();
    if (page) params.set('page', String(page));
    if (perPage) params.set('per_page', String(perPage));
    if (status && status !== 'all') params.set('status', status);
    if (search && search.trim()) params.set('search', search.trim());
    const qs = params.toString();
    const response = await apiClient.get(`/rider/deliveries/history${qs ? `?${qs}` : ''}`);
    return response?.data ?? { deliveries: [], pagination: { current_page: 1, last_page: 1, per_page: perPage, total: 0 } };
  },

  async acceptDelivery(orderId) {
    const response = await apiClient.post(`/rider/deliveries/${encodeURIComponent(orderId)}/accept`, {});
    return response?.data?.delivery ?? null;
  },

  async declineDelivery(orderId) {
    const response = await apiClient.post(`/rider/deliveries/${encodeURIComponent(orderId)}/decline`, {});
    return response?.data ?? null;
  },

  async markDelivered(orderId, collectedAmount = null, pod = {}) {
    const hasFile = typeof File !== 'undefined' && pod?.proofPhoto instanceof File;
    let payload;
    if (hasFile) {
      payload = new FormData();
      if (collectedAmount !== null && collectedAmount !== undefined) {
        payload.append('collected_amount', String(collectedAmount));
      }
      if (pod.recipientName) payload.append('recipient_name', String(pod.recipientName));
      if (pod.deliveryNotes) payload.append('delivery_notes', String(pod.deliveryNotes));
      if (pod.proofLatitude !== undefined && pod.proofLatitude !== null) {
        payload.append('proof_latitude', String(pod.proofLatitude));
      }
      if (pod.proofLongitude !== undefined && pod.proofLongitude !== null) {
        payload.append('proof_longitude', String(pod.proofLongitude));
      }
      if (pod.expectedRouteVersion !== undefined && pod.expectedRouteVersion !== null) {
        payload.append('expected_route_version', String(pod.expectedRouteVersion));
      }
      payload.append('proof_photo', pod.proofPhoto);
    } else {
      payload = {};
      if (collectedAmount !== null && collectedAmount !== undefined) {
        payload.collected_amount = collectedAmount;
      }
      if (pod?.recipientName) payload.recipient_name = pod.recipientName;
      if (pod?.deliveryNotes) payload.delivery_notes = pod.deliveryNotes;
      if (pod?.expectedRouteVersion !== undefined && pod?.expectedRouteVersion !== null) {
        payload.expected_route_version = pod.expectedRouteVersion;
      }
    }

    const response = await apiClient.post(`/rider/deliveries/${encodeURIComponent(orderId)}/delivered`, payload);
    return response?.data?.delivery ?? null;
  },

  async markFailed(orderId, failureReason, deliveryNotes = '', expectedRouteVersion = null) {
    const payload = {
      failure_reason: failureReason,
      delivery_notes: deliveryNotes || undefined,
    };
    if (expectedRouteVersion !== null && expectedRouteVersion !== undefined) {
      payload.expected_route_version = expectedRouteVersion;
    }
    const response = await apiClient.post(`/rider/deliveries/${encodeURIComponent(orderId)}/fail`, payload);
    return response?.data?.delivery ?? null;
  },

  async getFinanceSummary({ page = 1, perPage = 20, remittanceStatus = '' } = {}) {
    const params = new URLSearchParams();
    if (page) params.set('page', String(page));
    if (perPage) params.set('per_page', String(perPage));
    if (remittanceStatus && remittanceStatus !== 'all') params.set('remittance_status', remittanceStatus);
    const qs = params.toString();
    const response = await apiClient.get(`/rider/finance${qs ? `?${qs}` : ''}`);
    return response?.data ?? { summary: {}, deliveries: [], pagination: { current_page: 1, last_page: 1, per_page: perPage, total: 0 } };
  },

  async submitCodRemittance(deliveryIds, notes = '') {
    const response = await apiClient.post('/rider/finance/remit', {
      delivery_ids: deliveryIds,
      notes: notes || undefined,
    });
    return response?.data ?? null;
  },

  async getChangeRequests() {
    const response = await apiClient.get('/rider/change-requests');
    return response?.data?.requests ?? [];
  },

  async submitChangeRequest(payload) {
    const fd = payload instanceof FormData ? payload : new FormData();
    if (!(payload instanceof FormData)) {
      Object.entries(payload || {}).forEach(([key, val]) => {
        if (val === undefined || val === null) return;
        if (key === 'documents' && Array.isArray(val)) {
          val.forEach((file) => {
            if (file) fd.append('documents[]', file);
          });
        } else {
          fd.append(key, String(val));
        }
      });
    }
    const response = await apiClient.post('/rider/change-requests', fd);
    return response?.data?.request ?? null;
  },

  async cancelChangeRequest(requestId) {
    const response = await apiClient.delete(`/rider/change-requests/${encodeURIComponent(requestId)}`);
    return response?.data?.request ?? null;
  },

  async getSchedule() {
    const response = await apiClient.get('/rider/schedule');
    return response?.data ?? null;
  },

  async submitScheduleChangeRequest(payload) {
    const response = await apiClient.post('/rider/schedule/requests', payload);
    return response?.data?.request ?? null;
  },

  async cancelScheduleChangeRequest(requestId) {
    const response = await apiClient.post(`/rider/schedule/requests/${encodeURIComponent(requestId)}/cancel`, {});
    return response?.data?.request ?? null;
  },

  async getSupportTickets({ status = 'all', category = 'all', page = 1, perPage = 20 } = {}) {
    const params = new URLSearchParams();
    if (status && status !== 'all') params.set('status', status);
    if (category && category !== 'all') params.set('category', category);
    if (page) params.set('page', String(page));
    if (perPage) params.set('per_page', String(perPage));
    const qs = params.toString();
    const response = await apiClient.get(`/rider/support/tickets${qs ? `?${qs}` : ''}`);
    return response?.data ?? {
      tickets: [],
      counts: { total: 0, open: 0, in_review: 0, resolved: 0, closed: 0 },
      recent_orders: [],
      pagination: { current_page: 1, last_page: 1, per_page: perPage, total: 0 },
    };
  },

  async getSupportTicket(ticketId) {
    const response = await apiClient.get(`/rider/support/tickets/${encodeURIComponent(ticketId)}`);
    return response?.data?.ticket ?? null;
  },

  async createSupportTicket(payload) {
    const response = await apiClient.post('/rider/support/tickets', payload);
    return response?.data?.ticket ?? null;
  },

  async closeSupportTicket(ticketId) {
    const response = await apiClient.patch(`/rider/support/tickets/${encodeURIComponent(ticketId)}/close`, {});
    return response?.data?.ticket ?? null;
  },

  async reportBatchEmergency(batchId, { type, notes = '', latitude = null, longitude = null }) {
    const payload = {
      type: String(type ?? '').trim(),
    };
    const trimmedNotes = String(notes ?? '').trim();
    if (trimmedNotes !== '') {
      payload.notes = trimmedNotes;
    }
    const latNum = latitude !== null && latitude !== undefined && latitude !== '' ? Number(latitude) : null;
    const lngNum = longitude !== null && longitude !== undefined && longitude !== '' ? Number(longitude) : null;
    if (latNum !== null && lngNum !== null && Number.isFinite(latNum) && Number.isFinite(lngNum)) {
      payload.latitude = latNum;
      payload.longitude = lngNum;
    }

    const response = await apiClient.post(`/rider/batches/${encodeURIComponent(batchId)}/emergency`, payload);
    return response?.data ?? null;
  },
};

export default riderService;
