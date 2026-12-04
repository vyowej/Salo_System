export const CART_STORAGE_KEYS = Object.freeze({
  items: 'salo_multi_cart',
  restaurantFulfillment: 'salo_cart_fulfillment',
  restaurantAddresses: 'salo_cart_addresses',
  restaurantAddressModes: 'salo_cart_address_modes',
  itemAddresses: 'salo_cart_item_addresses',
});

export const CART_STORAGE_BASE_KEYS = Object.freeze(Object.values(CART_STORAGE_KEYS));

export function getCartStorageKey(baseKey, userId) {
  const scope = userId === null || userId === undefined || String(userId).trim() === ''
    ? 'guest'
    : `user_${encodeURIComponent(String(userId))}`;
  return `${baseKey}:${scope}`;
}

function readStoredValue(storage, key, fallback) {
  if (!storage) return fallback;
  try {
    const raw = storage.getItem(key);
    return raw === null ? fallback : JSON.parse(raw);
  } catch {
    return fallback;
  }
}

function readRecord(storage, key, userId) {
  const value = readStoredValue(storage, getCartStorageKey(key, userId), {});
  return value && typeof value === 'object' && !Array.isArray(value) ? value : {};
}

export function createEmptyCartStorage() {
  return {
    items: [],
    restaurantFulfillment: {},
    restaurantAddresses: {},
    restaurantAddressModes: {},
    itemAddresses: {},
  };
}

export function readCartStorage(storage, userId) {
  const storedItems = readStoredValue(storage, getCartStorageKey(CART_STORAGE_KEYS.items, userId), []);

  return {
    items: Array.isArray(storedItems)
      ? storedItems.map((item, index) => ({
          ...item,
          cartItemId: item.cartItemId || `${item.id || 'item'}-restored-${index}`,
        }))
      : [],
    restaurantFulfillment: readRecord(storage, CART_STORAGE_KEYS.restaurantFulfillment, userId),
    restaurantAddresses: readRecord(storage, CART_STORAGE_KEYS.restaurantAddresses, userId),
    restaurantAddressModes: readRecord(storage, CART_STORAGE_KEYS.restaurantAddressModes, userId),
    itemAddresses: readRecord(storage, CART_STORAGE_KEYS.itemAddresses, userId),
  };
}

export function writeCartStorage(storage, userId, cart) {
  if (!storage) return;

  Object.entries(CART_STORAGE_KEYS).forEach(([field, baseKey]) => {
    try {
      storage.setItem(getCartStorageKey(baseKey, userId), JSON.stringify(cart[field]));
    } catch {
      // Storage may be unavailable or full.
    }
  });
}
