// The countries the shop sells and ships to, from WooCommerce through mos/v1/countries — SERVER-ONLY. Cached
// in-process for a minute like the site chrome. When WordPress can't be asked, or doesn't have the route yet (the
// mu-plugin not copied), the answer is Iceland alone: the shop as it was before shipping abroad.
import { WP_INTERNAL_URL } from 'astro:env/server';
import { createCachedLoader } from './cache';
import { upstreamJson } from './upstream';
import { ICELAND_ONLY, inIcelandic, parseCountries, type Countries } from './addressRules';

const countries = createCachedLoader<Countries>({
  load: async () => inIcelandic(parseCountries(await upstreamJson<unknown>(`${WP_INTERNAL_URL}/wp-json/mos/v1/countries`, 5000, '/countries'))),
  ttlMs: 60 * 1000,
  failMemoMs: 15 * 1000,
});

export async function loadCountries(): Promise<Countries> {
  return (await countries()).value ?? ICELAND_ONLY;
}
