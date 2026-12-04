// Which countries the shop sells and ships to, and what an address in each must hold. Client-safe and pure: the list
// itself comes from WooCommerce through mos/v1/countries (lib/countries, wp-mu-plugins/mos-shipping-abroad.php), so
// the owner adds a country in WooCommerce and nothing here changes. With Iceland alone, everything behaves as before.

/** Whether an address field must be filled in, may be, or is not shown for a country. */
export type FieldPresence = 'required' | 'optional' | 'hidden';

export interface CountryState {
  code: string;
  name: string;
}

export interface Country {
  /** ISO 3166-1 alpha-2, upper case. */
  code: string;
  /** In Icelandic, from WooCommerce. */
  name: string;
  postcode: FieldPresence;
  state: FieldPresence;
  /** The states to choose from; empty with `state: 'required'` means the shopper types it. */
  states: CountryState[];
}

export interface Countries {
  /** Where a buyer may live (WooCommerce "Selling location(s)"). */
  billing: Country[];
  /** Where an order may be sent (WooCommerce "Shipping location(s)"). */
  shipping: Country[];
}

export const HOME_COUNTRY = 'IS';
export const ICELAND: Country = { code: HOME_COUNTRY, name: 'Ísland', postcode: 'required', state: 'hidden', states: [] };
/** What the shop falls back to when WooCommerce's list can't be read: Iceland, as before shipping abroad. */
export const ICELAND_ONLY: Countries = { billing: [ICELAND], shipping: [ICELAND] };

export const STATE_LABEL = 'Fylki / hérað';

/** An address with no country yet is an Icelandic one (the cart's default). */
export function isDomestic(code: string | null | undefined): boolean {
  return !code || code.toUpperCase() === HOME_COUNTRY;
}

/** The country in `list` with this code, or null. */
export function countryIn(list: readonly Country[], code: string | null | undefined): Country | null {
  const wanted = (code ?? '').toUpperCase();
  return list.find((c) => c.code === wanted) ?? null;
}

/** The country a form starts on: the wanted one when allowed, else Iceland when allowed, else the first. */
export function startCountry(list: readonly Country[], wanted?: string | null): Country {
  return countryIn(list, wanted) ?? countryIn(list, HOME_COUNTRY) ?? list[0] ?? ICELAND;
}

/** An address's postcode and state as this country takes them: no postcode where the country has none, no state
 *  unless it requires one. Whatever was typed or saved under another country never rides along unseen. */
export function fitToCountry<T extends { postcode: string; state: string }>(country: Country, a: T): T {
  return { ...a, postcode: country.postcode === 'hidden' ? '' : a.postcode, state: country.state === 'required' ? a.state : '' };
}

let regions: Intl.DisplayNames | null | undefined;
function regionNames(): Intl.DisplayNames | null {
  if (regions !== undefined) return regions;
  try {
    regions = new Intl.DisplayNames(['is'], { type: 'region', fallback: 'none' });
  } catch {
    regions = null; // a runtime without Icelandic region names
  }
  return regions;
}

/** What to call a country: its name in `list`, else the runtime's Icelandic name for the code, else the code. For a
 *  country that is on an order or a saved address but no longer on the shop's lists. */
export function countryName(list: readonly Country[], code: string | null | undefined): string {
  const wanted = (code ?? '').toUpperCase();
  const listed = countryIn(list, wanted)?.name;
  if (listed) return listed;
  return (/^[A-Z]{2}$/.test(wanted) ? regionNames()?.of(wanted) : undefined) ?? wanted;
}

/** `list`, with the country of an address the customer already has added when it is missing (the shop stopped
 *  listing it, or the list could not be read), so opening and saving that address never moves it to another
 *  country. Its postcode and state are left as they are: 'optional', neither asked for nor cleared. */
export function withSavedCountry(list: readonly Country[], code: string | null | undefined): Country[] {
  const wanted = (code ?? '').toUpperCase();
  if (!/^[A-Z]{2}$/.test(wanted) || countryIn(list, wanted)) return [...list];
  return [...list, { code: wanted, name: countryName(list, wanted), postcode: 'optional', state: 'optional', states: [] }];
}

/** What is wrong with a postcode for this country, or null. Iceland's are three digits; elsewhere only its presence
 *  is checked, and only where the country uses postcodes. */
export function postcodeProblem(country: Country, postcode: string): string | null {
  const value = postcode.trim();
  if (country.postcode === 'hidden') return null;
  if (isDomestic(country.code)) return /^\d{3}$/.test(value) ? null : 'Sláðu inn þriggja stafa póstnúmer.';
  if (country.postcode === 'required' && !value) return 'Sláðu inn póstnúmer.';
  return null;
}

/** What is wrong with a state for this country, or null. Only countries that require one are checked. */
export function stateProblem(country: Country, state: string): string | null {
  if (country.state !== 'required') return null;
  const value = state.trim();
  if (!value) return `${STATE_LABEL} er nauðsynlegur reitur.`;
  if (country.states.length > 0 && !country.states.some((s) => s.code === value)) return `Veldu ${STATE_LABEL.toLowerCase()} af listanum.`;
  return null;
}

/** Whether a delivery address is complete enough to ask WooCommerce for shipping prices. */
export function readyToQuote(country: Country, a: { address_1: string; postcode: string; city: string; state: string }): boolean {
  return Boolean(a.address_1.trim() && a.city.trim()) && postcodeProblem(country, a.postcode) === null && stateProblem(country, a.state) === null;
}

/** What tells one quoted address from another: a change in any of these means the prices must be asked for again. */
export function quoteSignature(a: { address_1: string; postcode: string; city: string; state: string; country: string }): string {
  return JSON.stringify([a.address_1, a.postcode, a.city, a.state, a.country].map((s) => s.trim()));
}

/** Whether the cart already knows where the order goes, so its shipping prices mean something: a postcode, or a
 *  foreign country (some have no postcodes). */
export function hasDestination(a: { postcode?: string; country?: string }): boolean {
  return Boolean(a.postcode) || !isDomestic(a.country);
}

const RULES: readonly FieldPresence[] = ['required', 'optional', 'hidden'];

function parseCountry(raw: unknown): Country | null {
  if (!raw || typeof raw !== 'object') return null;
  const r = raw as Record<string, unknown>;
  if (typeof r.code !== 'string' || !/^[A-Z]{2}$/.test(r.code) || typeof r.name !== 'string' || !r.name.trim()) return null;
  const rule = (v: unknown, otherwise: FieldPresence): FieldPresence => (RULES.includes(v as FieldPresence) ? (v as FieldPresence) : otherwise);
  const states = (Array.isArray(r.states) ? r.states : []).flatMap((s): CountryState[] => {
    const { code, name } = (s ?? {}) as Record<string, unknown>;
    return typeof code === 'string' && code && typeof name === 'string' && name ? [{ code, name }] : [];
  });
  return { code: r.code, name: r.name.trim(), postcode: rule(r.postcode, 'required'), state: rule(r.state, 'hidden'), states };
}

function parseList(raw: unknown): Country[] {
  const seen = new Set<string>();
  return (Array.isArray(raw) ? raw : []).flatMap((c): Country[] => {
    const country = parseCountry(c);
    if (!country || seen.has(country.code)) return [];
    seen.add(country.code);
    return [country];
  });
}

/** mos/v1/countries' answer as lists the forms can trust. Anything malformed is dropped; a list left empty becomes
 *  Iceland alone, so a bad answer can never leave a form with no country. */
export function parseCountries(data: unknown): Countries {
  const d = (data && typeof data === 'object' ? data : {}) as Record<string, unknown>;
  const billing = parseList(d.billing);
  const shipping = parseList(d.shipping);
  return { billing: billing.length ? billing : [ICELAND], shipping: shipping.length ? shipping : [ICELAND] };
}

/** The lists with Icelandic country names, in Icelandic alphabet order, Iceland first. WooCommerce's own names are
 *  only Icelandic where its translation is installed and complete, so the names come from the runtime's own region
 *  names; a code it does not know keeps WooCommerce's name. */
export function inIcelandic(countries: Countries): Countries {
  const names = regionNames(); // null: WooCommerce's names stand
  const collator = new Intl.Collator('is');
  const named = (list: Country[]) =>
    list
      .map((c) => ({ ...c, name: names?.of(c.code) ?? c.name }))
      .sort((a, b) => Number(isDomestic(b.code)) - Number(isDomestic(a.code)) || collator.compare(a.name, b.name));
  return { billing: named(countries.billing), shipping: named(countries.shipping) };
}
