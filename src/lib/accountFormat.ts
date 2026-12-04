// Address and account-details helpers for /min-sida/ (client-safe, no WooCommerce access).
import { passwordProblem } from './validate';
import { ICELAND, isDomestic, countryName, postcodeProblem, startCountry, stateProblem, type Country } from './addressRules';

export const ADDRESS_FIELDS = ['first_name', 'last_name', 'company', 'address_1', 'address_2', 'postcode', 'city', 'state', 'country', 'phone', 'email'] as const;
export type AddressField = (typeof ADDRESS_FIELDS)[number];
export type Address = Partial<Record<AddressField, string>>;

/** Pick only the known address fields from a submitted form, trimmed and capped. The country is one of `allowed`
 *  (where the shop sells or ships to, plus the address's own saved country), whatever the form says; the state is
 *  kept for a country that asks for one, and sent empty for one that has none so an old one is cleared. */
export function addressFromForm(form: FormData, type: 'billing' | 'shipping', allowed: readonly Country[] = [ICELAND], savedCountry?: string): Address {
  const out: Address = {};
  const text = (f: AddressField) => {
    const v = form.get(f);
    return typeof v === 'string' ? v.trim().slice(0, 200) : undefined;
  };
  for (const f of ADDRESS_FIELDS) {
    if (f === 'country' || f === 'state' || (type === 'shipping' && f === 'email')) continue;
    const v = text(f);
    if (v !== undefined) out[f] = v;
  }
  const country = startCountry(allowed, text('country'));
  // An optional state has no box in the form: the saved one stays while the address stays in `savedCountry`, and is
  // cleared when the address moves to this country from another (New York is no part of a British address).
  if (country.state === 'required') out.state = text('state') ?? '';
  else if (country.state === 'hidden' || country.code !== (savedCountry ?? '').toUpperCase()) out.state = '';
  if (country.postcode === 'hidden') out.postcode = '';
  out.country = country.code;
  return out;
}

export interface AddressFormField {
  name: AddressField;
  label: string;
  width: 'first' | 'last' | 'wide';
  required?: boolean;
  type?: 'text' | 'tel' | 'email';
  autocomplete?: string;
}

/** The address form's fields, in order. Widths match the checkout (live's Checkout Field Editor config) except
 *  billing company: wide here, paired with Kennitala on the checkout. There is no Kennitala field here, and Land
 *  comes last (the form adds it, with the state for a country that asks for one). A delivery address has no phone
 *  or e-mail. The postcode follows the country: not asked for where there are none. */
export function addressFormFields(type: 'billing' | 'shipping', country: Country = ICELAND): AddressFormField[] {
  const fields: AddressFormField[] = [
    { name: 'first_name', label: 'Eiginnafn', width: 'first', required: true, autocomplete: 'given-name' },
    { name: 'last_name', label: 'Eftirnafn', width: 'last', required: true, autocomplete: 'family-name' },
    { name: 'company', label: 'Nafn fyrirtækis', width: 'wide', autocomplete: 'organization' },
    { name: 'address_1', label: 'Heimilisfang', width: 'wide', required: true, autocomplete: 'address-line1' },
    { name: 'address_2', label: 'Íbúð, hæð o.fl.', width: 'wide', autocomplete: 'address-line2' },
    { name: 'postcode', label: 'Póstnúmer', width: 'first', required: country.postcode === 'required', autocomplete: 'postal-code' },
    { name: 'city', label: 'Borg / Bær', width: 'last', required: true, autocomplete: 'address-level2' },
    ...(type === 'billing'
      ? ([
          { name: 'phone', label: 'Sími', width: 'wide', required: true, type: 'tel', autocomplete: 'tel' },
          { name: 'email', label: 'Netfang', width: 'wide', required: true, type: 'email', autocomplete: 'email' },
        ] as const)
      : []),
  ];
  return country.postcode === 'hidden' ? fields.filter((f) => f.name !== 'postcode') : fields;
}

/** What a submitted address still lacks: field name → the message shown under that field, in the form's order. */
export function addressProblems(address: Address, type: 'billing' | 'shipping', country: Country = ICELAND): Map<AddressField, string> {
  const problems = new Map<AddressField, string>();
  for (const f of addressFormFields(type, country)) {
    if (f.required && !(address[f.name] ?? '').trim()) problems.set(f.name, `${f.label} er nauðsynlegur reitur.`);
  }
  const email = (address.email ?? '').trim();
  if (type === 'billing' && email && !/^\S+@\S+\.\S+$/.test(email)) problems.set('email', 'Ógilt netfang.');
  // A filled-in postcode must fit the country, as on the checkout (an empty required one is reported above).
  const postcode = (address.postcode ?? '').trim() ? postcodeProblem(country, address.postcode ?? '') : null;
  if (postcode) problems.set('postcode', postcode);
  const state = stateProblem(country, address.state ?? '');
  if (state) problems.set('state', state);
  return problems;
}

/** Address lines for display (WooCommerce's formatted address, Icelandic order). A foreign address ends with its
 *  state and country: the name from `countries` when known, else the code. */
export function addressLines(a: Address, countries: readonly Country[] = []): string[] {
  const abroad = isDomestic(a.country) ? '' : [a.state, countryName(countries, a.country)].filter(Boolean).join(', ');
  return [
    [a.first_name, a.last_name].filter(Boolean).join(' '),
    a.company,
    a.address_1,
    a.address_2,
    [a.postcode, a.city].filter(Boolean).join(' '),
    abroad,
  ].filter((l): l is string => Boolean(l && l.trim()));
}

export type DetailsField = 'account_first_name' | 'account_last_name' | 'account_email' | 'password_current' | 'password_1' | 'password_2';

/** What the "Aðgangsupplýsingar" form submitted. */
export interface DetailsInput {
  first: string;
  last: string;
  email: string;
  current: string;
  next: string;
  confirm: string;
}

/** Name and e-mail trimmed and capped; the passwords as typed (WordPress hashes them untrimmed). */
export function detailsFromForm(form: FormData): DetailsInput {
  const text = (k: DetailsField) => String(form.get(k) ?? '').trim().slice(0, 200);
  const secret = (k: DetailsField) => String(form.get(k) ?? '');
  return {
    first: text('account_first_name'),
    last: text('account_last_name'),
    email: text('account_email'),
    current: secret('password_current'),
    next: secret('password_1'),
    confirm: secret('password_2'),
  };
}

export const WRONG_CURRENT_PASSWORD = 'Núverandi lykilorð er rangt.';
const NEW_PASSWORD_PROBLEMS = {
  short: 'Nýja lykilorðið þarf að vera að minnsta kosti 8 stafir.',
  long: 'Lykilorðið má mest vera 200 stafir.',
} as const;

/** What a submitted details form still lacks: field → the message shown under it. The passwords are checked
 *  only when one of them is filled in; whether the current one is right is WordPress's to say. */
export function detailsProblems(d: DetailsInput): Map<DetailsField, string> {
  const problems = new Map<DetailsField, string>();
  if (!d.first) problems.set('account_first_name', 'Eiginnafn er nauðsynlegur reitur.');
  if (!d.last) problems.set('account_last_name', 'Eftirnafn er nauðsynlegur reitur.');
  if (!d.email) problems.set('account_email', 'Netfang er nauðsynlegur reitur.');
  else if (!/^\S+@\S+\.\S+$/.test(d.email)) problems.set('account_email', 'Ógilt netfang.');
  if (!d.current && !d.next) return problems;

  if (!d.current) problems.set('password_current', 'Sláðu inn núverandi lykilorð.');
  else if (d.current.length > 4096) problems.set('password_current', WRONG_CURRENT_PASSWORD); // over WordPress's limit
  if (!d.next) {
    problems.set('password_1', 'Sláðu inn nýtt lykilorð.');
    return problems;
  }
  const weak = passwordProblem(d.next);
  if (weak) problems.set('password_1', NEW_PASSWORD_PROBLEMS[weak]);
  else if (d.next !== d.confirm) problems.set('password_2', 'Nýju lykilorðin eru ekki eins.');
  return problems;
}
