import type { APIRoute } from 'astro';
import { setExchangeSlip } from '../../../lib/storeApi';
import { badRequest, cartSession, limitCartWrite, isNonEmptyString, readJson, respondCart } from '../../../lib/cartProxy';

export const prerender = false;

// The exchange slip ("skiptimiði") on one cart line. WordPress keeps the choice on the line in the cart session and
// decides whether the line can have one (not a sale product); the answer is the cart, as for every cart change.
export const POST: APIRoute = async (ctx) => {
  const body = await readJson<{ key?: unknown; wanted?: unknown }>(ctx);
  if (!body || !isNonEmptyString(body.key)) return badRequest('Ógild beiðni.');
  const limited = limitCartWrite(ctx);
  if (limited) return limited;
  const { token, timeoutMs } = await cartSession(ctx);
  return respondCart(ctx, await setExchangeSlip({ key: body.key, wanted: body.wanted === true }, token, timeoutMs));
};
