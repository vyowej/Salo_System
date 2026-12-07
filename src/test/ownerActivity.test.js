import assert from 'node:assert/strict';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import { createServer } from 'vite';

const ROOT_DIR = fileURLToPath(new URL('../../', import.meta.url));

test('ownerService.getActivityLogs sends restaurant context and activity filters to the API', async () => {
  const server = await createServer({
    configFile: false,
    root: ROOT_DIR,
    server: { middlewareMode: true },
    appType: 'custom',
    logLevel: 'silent',
  });
  const previousFetch = globalThis.fetch;
  const calls = [];

  try {
    const { default: ownerService } = await server.ssrLoadModule('/src/services/ownerService.js');
    globalThis.fetch = async (url, init = {}) => {
      calls.push({ url: String(url), method: init.method || 'GET' });
      return new Response(
        JSON.stringify({ success: true, data: { activities: [], pagination: { current_page: 2 } } }),
        { status: 200, headers: { 'Content-Type': 'application/json' } },
      );
    };

    const result = await ownerService.getActivityLogs(17, {
      search: 'menu update',
      actor_user_id: 8,
      module: 'menu',
      action: 'owner_menu_item_updated',
      from: '2026-12-01',
      to: '2026-12-05',
      page: 2,
      per_page: 20,
    });

    assert.equal(calls.length, 1);
    assert.equal(calls[0].method, 'GET');
    const requestUrl = new URL(calls[0].url);
    assert.equal(requestUrl.pathname, '/api/restaurant/activity-logs');
    assert.equal(requestUrl.searchParams.get('restaurant_id'), '17');
    assert.equal(requestUrl.searchParams.get('search'), 'menu update');
    assert.equal(requestUrl.searchParams.get('actor_user_id'), '8');
    assert.equal(requestUrl.searchParams.get('module'), 'menu');
    assert.equal(requestUrl.searchParams.get('action'), 'owner_menu_item_updated');
    assert.equal(requestUrl.searchParams.get('from'), '2026-12-01');
    assert.equal(requestUrl.searchParams.get('to'), '2026-12-05');
    assert.equal(requestUrl.searchParams.get('page'), '2');
    assert.equal(requestUrl.searchParams.get('per_page'), '20');
    assert.equal(result.pagination.current_page, 2);
  } finally {
    globalThis.fetch = previousFetch;
    await server.close();
  }
});
