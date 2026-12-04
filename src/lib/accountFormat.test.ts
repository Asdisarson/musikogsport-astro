import { describe, expect, it } from 'vitest';
import { withSavedCountry } from './addressRules';
import { addressFromForm, addressLines, addressProblems, detailsFromForm, detailsProblems } from './accountFormat';

describe('addressFromForm', () => {
  const form = (o: Record<string, string>) => {
    const f = new FormData();
    for (const [k, v] of Object.entries(o)) f.set(k, v);
    return f;
  };

  it('keeps only known address fields, trimmed, and pins the country to Iceland', () => {
    expect(addressFromForm(form({ first_name: ' Jón ', city: 'Reykjavík', role: 'administrator', country: 'US' }), 'billing')).toEqual({
      first_name: 'Jón',
      city: 'Reykjavík',
      state: '',
      country: 'IS',
    });
  });

  it('drops email from a shipping address (WooCommerce shipping has none)', () => {
    expect(addressFromForm(form({ email: 'a@b.is', postcode: '220' }), 'shipping')).toEqual({ postcode: '220', state: '', country: 'IS' });
  });

  it('sends a field submitted empty as "" so clearing it in the form clears it in WooCommerce', () => {
    expect(addressFromForm(form({ company: '   ', city: 'Reykjavík' }), 'billing')).toEqual({ company: '', city: 'Reykjavík', state: '', country: 'IS' });
  });

  it('keeps a country the shop allows, with its state only where the country asks for one', () => {
    const DK = { code: 'DK', name: 'Danmörk', postcode: 'required' as const, state: 'hidden' as const, states: [] };
    const US = { code: 'US', name: 'Bandaríkin', postcode: 'required' as const, state: 'required' as const, states: [{ code: 'NY', name: 'New York' }] };
    const AE = { code: 'AE', name: 'Furstadæmin', postcode: 'hidden' as const, state: 'optional' as const, states: [] };
    const IS = { code: 'IS', name: 'Ísland', postcode: 'required' as const, state: 'hidden' as const, states: [] };
    const allowed = [IS, DK, US, AE];
    expect(addressFromForm(form({ country: 'DK', state: 'X', postcode: '2100' }), 'shipping', allowed)).toEqual({ postcode: '2100', state: '', country: 'DK' });
    expect(addressFromForm(form({ country: 'US', state: ' NY ' }), 'shipping', allowed)).toEqual({ state: 'NY', country: 'US' });
    expect(addressFromForm(form({ country: 'AE', postcode: '123' }), 'shipping', allowed)).toEqual({ postcode: '', state: '', country: 'AE' });
    expect(addressFromForm(form({ country: 'AE' }), 'shipping', allowed, 'ae')).toEqual({ postcode: '', country: 'AE' }); // already there: its optional state is left as saved
    expect(addressFromForm(form({ country: 'SE' }), 'shipping', allowed).country).toBe('IS');
    expect(addressProblems({ first_name: 'A', last_name: 'B', address_1: 'C', city: 'D', country: 'US', postcode: '1' }, 'shipping', US).get('state')).toBe('Fylki / hérað er nauðsynlegur reitur.');
    expect(addressProblems({ first_name: 'A', last_name: 'B', address_1: 'C', city: 'D', country: 'AE' }, 'shipping', AE).size).toBe(0);
    expect(addressProblems({ first_name: 'A', last_name: 'B', address_1: 'C', city: 'D', country: 'IS', postcode: '2200' }, 'shipping', IS).get('postcode')).toBe('Sláðu inn þriggja stafa póstnúmer.');
    expect(addressLines({ address_1: 'Gade 1', postcode: '2100', city: 'København', country: 'DK' }, allowed)).toEqual(['Gade 1', '2100 København', 'Danmörk']);
    expect(addressLines({ address_1: '5th Ave', postcode: '10001', city: 'New York', state: 'NY', country: 'US' })).toEqual(['5th Ave', '10001 New York', 'NY, Bandaríkin']);
    // a saved country the lists no longer hold stays, with its state untouched
    expect(addressFromForm(form({ country: 'DE', city: 'Berlin' }), 'shipping', withSavedCountry([IS], 'DE'), 'DE')).toEqual({ city: 'Berlin', country: 'DE' });
    expect(addressLines({ address_1: 'Gata 1', postcode: '101', city: 'Reykjavík', country: 'IS' }, allowed)).toEqual(['Gata 1', '101 Reykjavík']);
  });

  it('caps very long values', () => {
    expect(addressFromForm(form({ address_1: 'x'.repeat(500) }), 'billing').address_1).toHaveLength(200);
  });
});

describe('addressLines', () => {
  it('formats a WooCommerce address the Icelandic way (postcode before town)', () => {
    expect(addressLines({ first_name: 'Jón', last_name: 'Jónsson', address_1: 'Dalshraun 10', postcode: '220', city: 'Hafnarfjörður' })).toEqual([
      'Jón Jónsson',
      'Dalshraun 10',
      '220 Hafnarfjörður',
    ]);
  });

  it('is empty for an empty address', () => {
    expect(addressLines({})).toEqual([]);
  });
});

// The address form (/min-sida/edit-address/<type>/) shows each problem at its own field.
describe('addressProblems', () => {
  const full = { first_name: 'Anna', last_name: 'Jónsdóttir', address_1: 'Dalshraun 10', postcode: '220', city: 'Hafnarfjörður', phone: '5550000', email: 'anna@b.is' };

  it('a complete address has none', () => {
    expect(addressProblems(full, 'billing').size).toBe(0);
    expect(addressProblems({ ...full, phone: '', email: '' }, 'shipping').size).toBe(0); // a delivery address has no phone or e-mail
  });

  it('names each missing required field under that field, in the form\'s order', () => {
    expect(Object.fromEntries(addressProblems({ ...full, first_name: '', postcode: '', email: '' }, 'billing'))).toEqual({
      first_name: 'Eiginnafn er nauðsynlegur reitur.',
      postcode: 'Póstnúmer er nauðsynlegur reitur.',
      email: 'Netfang er nauðsynlegur reitur.',
    });
    expect([...addressProblems({}, 'shipping').keys()]).toEqual(['first_name', 'last_name', 'address_1', 'postcode', 'city']);
    expect([...addressProblems({}, 'billing').keys()]).toEqual(['first_name', 'last_name', 'address_1', 'postcode', 'city', 'phone', 'email']);
  });

  it('a malformed e-mail address on the billing address is reported at the e-mail field', () => {
    expect(Object.fromEntries(addressProblems({ ...full, email: 'anna@b' }, 'billing'))).toEqual({ email: 'Ógilt netfang.' });
  });
});

describe('detailsProblems', () => {
  const ok = { first: 'Anna', last: 'Jónsdóttir', email: 'anna@b.is', current: '', next: '', confirm: '' };

  it('name and e-mail alone are enough', () => {
    expect(detailsProblems(ok).size).toBe(0);
  });

  it('names each missing or malformed field under that field', () => {
    expect(Object.fromEntries(detailsProblems({ ...ok, first: '', last: '', email: '' }))).toEqual({
      account_first_name: 'Eiginnafn er nauðsynlegur reitur.',
      account_last_name: 'Eftirnafn er nauðsynlegur reitur.',
      account_email: 'Netfang er nauðsynlegur reitur.',
    });
    expect(Object.fromEntries(detailsProblems({ ...ok, email: 'anna@b' }))).toEqual({ account_email: 'Ógilt netfang.' });
  });

  it('a password change needs the current password, a usable new one and a matching repeat', () => {
    expect(Object.fromEntries(detailsProblems({ ...ok, next: 'nytt-lykilord', confirm: 'nytt-lykilord' }))).toEqual({
      password_current: 'Sláðu inn núverandi lykilorð.',
    });
    expect(Object.fromEntries(detailsProblems({ ...ok, current: 'gamalt' }))).toEqual({ password_1: 'Sláðu inn nýtt lykilorð.' });
    expect(Object.fromEntries(detailsProblems({ ...ok, current: 'gamalt', next: 'stutt', confirm: 'stutt' }))).toEqual({
      password_1: 'Nýja lykilorðið þarf að vera að minnsta kosti 8 stafir.',
    });
    expect(Object.fromEntries(detailsProblems({ ...ok, current: 'gamalt', next: 'x'.repeat(201), confirm: 'x'.repeat(201) }))).toEqual({
      password_1: 'Lykilorðið má mest vera 200 stafir.',
    });
    expect(Object.fromEntries(detailsProblems({ ...ok, current: 'gamalt', next: 'nytt-lykilord', confirm: 'annad-lykilord' }))).toEqual({
      password_2: 'Nýju lykilorðin eru ekki eins.',
    });
    expect(detailsProblems({ ...ok, current: 'gamalt', next: 'nytt-lykilord', confirm: 'nytt-lykilord' }).size).toBe(0);
  });

  it('a current password over WordPress\'s limit cannot be the password', () => {
    expect(Object.fromEntries(detailsProblems({ ...ok, current: 'x'.repeat(4097), next: 'nytt-lykilord', confirm: 'nytt-lykilord' }))).toEqual({
      password_current: 'Núverandi lykilorð er rangt.',
    });
  });
});

describe('detailsFromForm', () => {
  it('trims and caps the name and e-mail, and leaves the passwords as typed', () => {
    const f = new FormData();
    f.set('account_first_name', '  Anna ');
    f.set('account_last_name', 'x'.repeat(300));
    f.set('account_email', ' anna@b.is ');
    f.set('password_current', ' gamalt ');
    f.set('password_1', ' nytt ');
    expect(detailsFromForm(f)).toEqual({ first: 'Anna', last: 'x'.repeat(200), email: 'anna@b.is', current: ' gamalt ', next: ' nytt ', confirm: '' });
  });
});
