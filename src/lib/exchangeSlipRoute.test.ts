// POST /api/cart/exchange-slip: tick or untick the exchange slip ("skiptimiði") on one cart line.
import { describe, expect, it, vi } from 'vitest';

vi.mock('astro:env/server', () => ({ WP_INTERNAL_URL: 'http://wp.test', MOS_CLIENT_IP_HEADER: undefined, MOS_TRUSTED_PROXY_HOPS: 0 }));
const cartAnswer = { status: 200, ok: true, data: { items: [{ key: 'k' }], items_count: 1 }, cartToken: 'rotated' };
const getCart = vi.fn(async (_token: unknown) => cartAnswer);
const setExchangeSlip = vi.fn(async (_body: unknown, _token: unknown, _timeoutMs?: unknown) => cartAnswer);
vi.mock('./storeApi', () => ({
  getCart: (t: unknown) => getCart(t),
  setExchangeSlip: (b: unknown, t: unknown, ms?: unknown) => setExchangeSlip(b, t, ms),
}));

function ctx(body: unknown, ip = '192.0.2.80') {
  const url = new URL('https://musikogsport.is/api/cart/exchange-slip');
  const jar = new Map([['wc_cart_token', 'tok']]);
  const request = new Request(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
  return {
    request, url, clientAddress: ip,
    cookies: { get: (k: string) => (jar.has(k) ? { value: jar.get(k) } : undefined), set: (k: string, v: string) => void jar.set(k, v), delete: (k: string) => jar.delete(k) },
  } as never;
}

describe('POST /api/cart/exchange-slip', () => {
  it('sends the line and the choice to the Store API with the visitor’s cart token', async () => {
    const { POST } = await import('../pages/api/cart/exchange-slip');
    setExchangeSlip.mockClear();
    const res = await POST(ctx({ key: 'abc', wanted: true }));
    expect(res.status).toBe(200);
    expect(setExchangeSlip.mock.calls[0][0]).toEqual({ key: 'abc', wanted: true });
    expect(setExchangeSlip.mock.calls[0][1]).toBe('tok');
    expect((await res.json()).items_count).toBe(1);
  });

  it('only a literal true ticks it', async () => {
    const { POST } = await import('../pages/api/cart/exchange-slip');
    setExchangeSlip.mockClear();
    await POST(ctx({ key: 'abc', wanted: 'yes' }));
    await POST(ctx({ key: 'abc' }));
    expect(setExchangeSlip.mock.calls.map((c) => c[0])).toEqual([{ key: 'abc', wanted: false }, { key: 'abc', wanted: false }]);
  });

  it('refuses a body without a line key, before WordPress is asked', async () => {
    const { POST } = await import('../pages/api/cart/exchange-slip');
    setExchangeSlip.mockClear();
    for (const body of [{}, { key: '' }, { key: 5, wanted: true }, 'x']) {
      expect((await POST(ctx(body))).status).toBe(400);
    }
    expect(setExchangeSlip).not.toHaveBeenCalled();
  });
});
