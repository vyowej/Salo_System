/**
 * SALO — Location & Service Area API Service
 * Communicates with Laravel REST APIs for Philippine administrative lookups,
 * customer saved addresses, Admin service areas, restaurant coverage, and live tracking.
 */

import apiClient from './apiClient.js';

let inFlightCustomerAddressesPromise = null;

const FALLBACK_PROVINCES = [
  'Metro Manila',
  'Misamis Oriental',
  'Zamboanga del Sur',
  'Cebu',
  'Davao del Sur',
  'Cavite',
  'Laguna',
  'Bulacan',
  'Rizal',
  'Pampanga',
  'Iloilo',
  'Benguet',
];

const FALLBACK_STREETS = [
  'A. Bonifacio Street', 'A. Mabini Street', 'Acacia Street', 'Aguinaldo Street', 'Ayala Avenue',
  'Balagtas Street', 'Bonifacio Street', 'Burgos Street',
  'C.M. Recto Avenue', 'Camia Street', 'Commonwealth Avenue', 'Corrales Avenue',
  'Dahlia Street', 'Del Pilar Street',
  'E. Rodriguez Sr. Avenue', 'EDSA', 'España Boulevard',
  'F. Ramos Street',
  'General Luna Street', 'Gomez Street',
  'Hayes Street',
  'Ilang-Ilang Street', 'Independence Street',
  'J.P. Laurel Avenue', 'J.P. Rizal Street', 'J.R. Borja Street', 'Jacinto Street',
  'Kalayaan Avenue', 'Katipunan Avenue',
  'Lakandula Street', 'Lapu-Lapu Street', 'Legazpi Street', 'Luna Street',
  'M.H. Del Pilar Street', 'Mabini Street', 'Macapagal Boulevard', 'Magallanes Street', 'Magsaysay Avenue', 'Masterson Avenue',
  'N. Bacalso Avenue', 'N. Domingo Street', 'Narra Street', 'National Highway', 'Neri Street', 'Nicanor Garcia Street', 'North Avenue',
  'Ortigas Avenue', 'Osmeña Boulevard',
  'P. Burgos Street', 'Pabayo Street', 'Pioneer Street', 'Plaridel Street',
  'Quezon Avenue', 'Quirino Highway',
  'Rizal Avenue', 'Rizal Street', 'Roxas Boulevard',
  'Sampaguita Street', 'San Isidro Street', 'San Jose Street', 'San Miguel Street', 'San Pedro Street', 'Shaw Boulevard',
  'Taft Avenue', 'Tiano Brothers Street', 'Tomas Morato Avenue',
  'U.N. Avenue', 'University Avenue',
  'Vamenta Boulevard', 'Velez Street', 'Veterans Avenue',
  'Wack-Wack Road', 'West Avenue',
  'Xavier Avenue',
  'Yacapin Street', 'Yakal Street',
  'Zamora Street', 'Zobel Roxas Street',
];

const barangayScopeCache = new Map();
const streetScopeCache = new Map();

function computeSuggestionRank(lowerName, term) {
  if (!term) return 0;
  if (lowerName === term) return 0;
  if (lowerName.startsWith(term)) return 1;
  const words = lowerName.split(/[\s.\-/]+/);
  if (words.some((w) => w && w.startsWith(term))) return 2;
  return 3;
}

export function filterAndRankLocationItems(items = [], rawQuery = '', limit = 50, stripBarangayPrefix = false) {
  let term = String(rawQuery || '').trim().toLowerCase();
  if (stripBarangayPrefix) {
    term = term.replace(/^(?:barangay|brgy\.?)\s+/i, '').trim();
  }
  const safeList = Array.isArray(items) ? items : [];
  const filtered = safeList.filter((item) => {
    const name = typeof item === 'string' ? item : item?.name || '';
    return !term || name.toLowerCase().includes(term);
  });

  if (term) {
    filtered.sort((a, b) => {
      const nameA = (typeof a === 'string' ? a : a?.name || '').toLowerCase();
      const nameB = (typeof b === 'string' ? b : b?.name || '').toLowerCase();
      const rankDiff = computeSuggestionRank(nameA, term) - computeSuggestionRank(nameB, term);
      if (rankDiff !== 0) return rankDiff;
      return nameA.localeCompare(nameB);
    });
  }

  return filtered.slice(0, Math.max(1, limit));
}

export const locationApiService = {
  clearLookupCaches() {
    barangayScopeCache.clear();
    streetScopeCache.clear();
  },

  async searchProvinces(q = '') {
    try {
      const res = await apiClient.get(`/locations/provinces?q=${encodeURIComponent(q)}&limit=30`);
      return res?.data?.provinces || [];
    } catch {
      return filterAndRankLocationItems(
        FALLBACK_PROVINCES.map((name) => ({ code: null, name, source: 'offline-fallback' })),
        q,
        30,
      );
    }
  },

  async searchCities(province, q = '') {
    if (!province) return [];
    try {
      const res = await apiClient.get(
        `/locations/cities?province=${encodeURIComponent(province)}&q=${encodeURIComponent(q)}&limit=40`,
      );
      return res?.data?.cities || [];
    } catch {
      return [];
    }
  },

  async searchBarangays(city, province = '', q = '') {
    const cleanCity = String(city || '').trim();
    const cleanProv = String(province || '').trim();
    const cleanQ = String(q || '').trim();

    if (!cleanCity && !cleanProv && !cleanQ) {
      return [];
    }

    // Cache full barangay list per (province, city) so 1-letter typing filters in 0ms
    if (cleanCity) {
      const cacheKey = `${cleanProv.toLowerCase()}|${cleanCity.toLowerCase()}`;
      if (barangayScopeCache.has(cacheKey)) {
        return filterAndRankLocationItems(barangayScopeCache.get(cacheKey), cleanQ, 50, true);
      }
      try {
        const res = await apiClient.get(
          `/locations/barangays?city=${encodeURIComponent(cleanCity)}&province=${encodeURIComponent(cleanProv)}&q=&limit=100`,
        );
        const list = Array.isArray(res?.data?.barangays) ? res.data.barangays : [];
        if (list.length > 0) {
          barangayScopeCache.set(cacheKey, list);
        }
        return filterAndRankLocationItems(list, cleanQ, 50, true);
      } catch {
        return [];
      }
    }

    try {
      const res = await apiClient.get(
        `/locations/barangays?city=&province=${encodeURIComponent(cleanProv)}&q=${encodeURIComponent(cleanQ)}&limit=50`,
      );
      return res?.data?.barangays || [];
    } catch {
      return [];
    }
  },

  async searchStreets({ city = '', province = '', barangay = '', q = '' } = {}) {
    const cleanCity = String(city || '').trim();
    const cleanProv = String(province || '').trim();
    const cleanBrgy = String(barangay || '').trim();
    const cleanQ = String(q || '').trim();

    const scopeKey = `${cleanProv.toLowerCase()}|${cleanCity.toLowerCase()}|${cleanBrgy.toLowerCase()}`;
    if (cleanCity && streetScopeCache.has(scopeKey)) {
      return filterAndRankLocationItems(streetScopeCache.get(scopeKey), cleanQ, 40, false);
    }

    try {
      const fetchQuery = cleanCity ? '' : cleanQ;
      const fetchLimit = cleanCity ? 100 : 40;
      const res = await apiClient.get(
        `/locations/streets?city=${encodeURIComponent(cleanCity)}&province=${encodeURIComponent(cleanProv)}&barangay=${encodeURIComponent(cleanBrgy)}&q=${encodeURIComponent(fetchQuery)}&limit=${fetchLimit}`,
      );
      const list = Array.isArray(res?.data?.streets) ? res.data.streets : [];
      if (cleanCity && list.length > 0) {
        streetScopeCache.set(scopeKey, list);
      }
      return filterAndRankLocationItems(list, cleanQ, 40, false);
    } catch {
      return filterAndRankLocationItems(
        FALLBACK_STREETS.map((name) => ({ name, source: 'offline-fallback' })),
        cleanQ,
        40,
        false,
      );
    }
  },

  async getActiveServiceAreas() {
    const res = await apiClient.get('/locations/active-service-areas');
    return res?.data?.service_areas || [];
  },

  async validateServiceArea({ province, city, barangay = null, restaurantId = null }) {
    const res = await apiClient.post('/locations/validate-service-area', {
      province,
      city,
      barangay,
      restaurant_id: restaurantId,
    });
    return res?.data;
  },

  // Customer Saved Addresses
  async getCustomerAddresses() {
    if (inFlightCustomerAddressesPromise) {
      return inFlightCustomerAddressesPromise;
    }

    inFlightCustomerAddressesPromise = (async () => {
      try {
        const res = await apiClient.get('/customer/addresses');
        return res?.data?.addresses || [];
      } finally {
        inFlightCustomerAddressesPromise = null;
      }
    })();

    return inFlightCustomerAddressesPromise;
  },

  async createCustomerAddress(payload) {
    const res = await apiClient.post('/customer/addresses', payload);
    return res?.data?.address;
  },

  async updateCustomerAddress(id, payload) {
    const res = await apiClient.patch(`/customer/addresses/${id}`, payload);
    return res?.data?.address;
  },

  async setDefaultCustomerAddress(id) {
    const res = await apiClient.patch(`/customer/addresses/${id}/default`, {});
    return res?.data?.addresses || [];
  },

  async deleteCustomerAddress(id) {
    const res = await apiClient.delete(`/customer/addresses/${id}`);
    return res?.data?.addresses || [];
  },

  // Admin Service Areas
  async getAdminServiceAreas() {
    const res = await apiClient.get('/admin/service-areas');
    return res?.data?.service_areas || [];
  },

  async createAdminServiceArea(payload) {
    const res = await apiClient.post('/admin/service-areas', payload);
    return res?.data?.service_area;
  },

  async updateAdminServiceArea(id, payload) {
    const res = await apiClient.patch(`/admin/service-areas/${id}`, payload);
    return res?.data?.service_area;
  },

  async getAdminLocationsOverview() {
    const res = await apiClient.get('/admin/locations/overview');
    return res?.data;
  },

  // Restaurant Location & Coverage
  async getRestaurantLocationAndCoverage(restaurantId = null) {
    const qs = restaurantId ? `?restaurant_id=${encodeURIComponent(restaurantId)}` : '';
    const res = await apiClient.get(`/restaurant/location${qs}`);
    return res?.data;
  },

  async getRestaurantLocation(restaurantId = null) {
    return this.getRestaurantLocationAndCoverage(restaurantId);
  },

  async updateRestaurantLocation(payload) {
    const res = await apiClient.patch('/restaurant/location', payload);
    return res?.data;
  },

  async updateRestaurantCoverage(payload) {
    const res = await apiClient.put('/restaurant/coverage', payload);
    return res?.data;
  },

  // Rider GPS & Live Order Tracking
  async postRiderLocation(payload) {
    const res = await apiClient.post('/rider/location', payload);
    return res?.data;
  },

  async getCustomerOrderTracking(orderId) {
    const res = await apiClient.get(`/customer/orders/${encodeURIComponent(orderId)}/tracking`);
    return res?.data ?? null;
  },

  async getAdminOrderTracking(orderId) {
    const res = await apiClient.get(`/admin/orders/${orderId}/tracking`);
    return res?.data;
  },
};

export default locationApiService;
