import test, { beforeEach } from 'node:test';
import assert from 'node:assert/strict';
import customerService from '../services/customerService.js';

function createMemoryStorage() {
  const store = new Map();
  return {
    getItem: (key) => (store.has(key) ? store.get(key) : null),
    setItem: (key, value) => store.set(key, String(value)),
    removeItem: (key) => store.delete(key),
    clear: () => store.clear(),
  };
}

beforeEach(() => {
  globalThis.localStorage = createMemoryStorage();
});

test('scopes search history per userId so users never see each other’s searches', () => {
  customerService.saveRecentSearch('Sisig', 101);
  customerService.saveRecentSearch('Pizza', 202);

  assert.deepEqual(customerService.getRecentSearches(101), ['Sisig']);
  assert.deepEqual(customerService.getRecentSearches(202), ['Pizza']);
  assert.deepEqual(customerService.getRecentSearches(null), []);
});

test('orders newest-first and deduplicates case-insensitively while updating recency', () => {
  customerService.saveRecentSearch('Adobo', 101);
  customerService.saveRecentSearch('Halo-Halo', 101);
  customerService.saveRecentSearch('Sinigang', 101);
  customerService.saveRecentSearch('adobo', 101);

  assert.deepEqual(customerService.getRecentSearches(101), [
    'adobo',
    'Sinigang',
    'Halo-Halo',
  ]);
});

test('removes a single search item and clears all searches for that user only', () => {
  customerService.saveRecentSearch('Lechon', 101);
  customerService.saveRecentSearch('Kare-Kare', 101);
  customerService.saveRecentSearch('Burger', 202);

  const afterRemove = customerService.removeRecentSearch('lechon', 101);
  assert.deepEqual(afterRemove, ['Kare-Kare']);
  assert.deepEqual(customerService.getRecentSearches(202), ['Burger']);

  const afterClear = customerService.clearRecentSearches(101);
  assert.deepEqual(afterClear, []);
  assert.deepEqual(customerService.getRecentSearches(101), []);
  assert.deepEqual(customerService.getRecentSearches(202), ['Burger']);
});
