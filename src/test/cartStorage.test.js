import assert from 'node:assert/strict';
import test from 'node:test';
import {
  CART_STORAGE_BASE_KEYS,
  getCartStorageKey,
  readCartStorage,
  writeCartStorage,
} from '../utils/cartStorage.js';

function createMemoryStorage() {
  const values = new Map();
  return {
    getItem: (key) => values.get(key) ?? null,
    setItem: (key, value) => values.set(key, String(value)),
    removeItem: (key) => values.delete(key),
    has: (key) => values.has(key),
  };
}

test('cart storage scopes every cart field to the account and restores each account independently', () => {
  const storage = createMemoryStorage();
  const cassCart = {
    items: [{ id: 41, cartItemId: 'item-cass', quantity: 1 }],
    restaurantFulfillment: { 3: 'delivery' },
    restaurantAddresses: { 3: { id: 8, label: 'Home' } },
    restaurantAddressModes: { 3: 'single' },
    itemAddresses: { 'item-cass': { id: 8, label: 'Home' } },
  };

  writeCartStorage(storage, 8, cassCart);
  writeCartStorage(storage, 2, {
    items: [],
    restaurantFulfillment: {},
    restaurantAddresses: {},
    restaurantAddressModes: {},
    itemAddresses: {},
  });

  assert.deepEqual(readCartStorage(storage, 8), cassCart);
  assert.deepEqual(readCartStorage(storage, 2).items, []);
  assert.deepEqual(readCartStorage(storage, 2).restaurantAddresses, {});
  assert.deepEqual(readCartStorage(storage, 8), cassCart);
  for (const key of CART_STORAGE_BASE_KEYS) {
    assert.equal(storage.has(getCartStorageKey(key, 8)), true);
    assert.equal(storage.has(getCartStorageKey(key, 2)), true);
  }
  assert.notEqual(getCartStorageKey(CART_STORAGE_BASE_KEYS[0], 8), 'salo_multi_cart');
});
