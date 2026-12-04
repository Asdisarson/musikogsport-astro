// addressRules.ts: which countries a form offers and what an address in each must hold.
import { describe, expect, it } from 'vitest';
import {
  ICELAND,
  ICELAND_ONLY,
  countryIn,
  countryName,
  fitToCountry,
  withSavedCountry,
  hasDestination,
  inIcelandic,
  isDomestic,
  parseCountries,
  postcodeProblem,
  quoteSignature,
  readyToQuote,
  startCountry,
  stateProblem,
  type Country,
} from './addressRules';

const DK: Country = { code: 'DK', name: 'Danmörk', postcode: 'required', state: 'hidden', states: [] };
const US: Country = { code: 'US', name: 'Bandaríkin', postcode: 'required', state: 'required', states: [{ code: 'NY', name: 'New York' }, { code: 'CA', name: 'Kalifornía' }] };
const HK: Country = { code: 'HK', name: 'Hong Kong', postcode: 'optional', state: 'required', states: [] };
const AE: Country = { code: 'AE', name: 'Furstadæmin', postcode: 'hidden', state: 'optional', states: [] };

describe('isDomestic', () => {
  it('Iceland and an address with no country yet are domestic; anything else is not', () => {
    expect(isDomestic('IS')).toBe(true);
    expect(isDomestic('is')).toBe(true);
    expect(isDomestic('')).toBe(true);
    expect(isDomestic(undefined)).toBe(true);
    expect(isDomestic('DK')).toBe(false);
  });
});

describe('countryIn / startCountry', () => {
  it('finds a country by code, whatever its case', () => {
    expect(countryIn([ICELAND, DK], 'dk')).toBe(DK);
    expect(countryIn([ICELAND, DK], 'US')).toBeNull();
  });

  it('starts on the wanted country when allowed, else Iceland, else the first, else Iceland itself', () => {
    expect(startCountry([ICELAND, DK], 'DK')).toBe(DK);
    expect(startCountry([DK, ICELAND], 'US')).toBe(ICELAND);
    expect(startCountry([DK, US], 'IS')).toBe(DK);
    expect(startCountry([], 'DK')).toBe(ICELAND);
  });
});

describe('postcodeProblem', () => {
  it('Iceland needs exactly three digits', () => {
    expect(postcodeProblem(ICELAND, ' 220 ')).toBeNull();
    expect(postcodeProblem(ICELAND, '2200')).toBe('Sláðu inn þriggja stafa póstnúmer.');
    expect(postcodeProblem(ICELAND, '')).toBe('Sláðu inn þriggja stafa póstnúmer.');
  });

  it('abroad any non-empty postcode passes where one is required', () => {
    expect(postcodeProblem(DK, '2100')).toBeNull();
    expect(postcodeProblem(US, 'SW1A 1AA')).toBeNull();
    expect(postcodeProblem(DK, '  ')).toBe('Sláðu inn póstnúmer.');
  });

  it('a country without required postcodes accepts none', () => {
    expect(postcodeProblem(HK, '')).toBeNull();
    expect(postcodeProblem(AE, '')).toBeNull();
  });
});

describe('stateProblem', () => {
  it('is only asked of countries that require a state', () => {
    expect(stateProblem(DK, '')).toBeNull();
    expect(stateProblem(AE, '')).toBeNull();
    expect(stateProblem(ICELAND, '')).toBeNull();
  });

  it('a listed state must be one of the list; a typed one only non-empty', () => {
    expect(stateProblem(US, '')).toBe('Fylki / hérað er nauðsynlegur reitur.');
    expect(stateProblem(US, 'XX')).toBe('Veldu fylki / hérað af listanum.');
    expect(stateProblem(US, 'NY')).toBeNull();
    expect(stateProblem(HK, 'Kowloon')).toBeNull();
    expect(stateProblem(HK, ' ')).toBe('Fylki / hérað er nauðsynlegur reitur.');
  });
});

describe('readyToQuote', () => {
  const a = { address_1: 'Gata 1', postcode: '101', city: 'Reykjavík', state: '' };

  it('needs a street, a town and a postcode that fits the country', () => {
    expect(readyToQuote(ICELAND, a)).toBe(true);
    expect(readyToQuote(ICELAND, { ...a, postcode: '2100' })).toBe(false);
    expect(readyToQuote(DK, { ...a, postcode: '2100' })).toBe(true);
    expect(readyToQuote(DK, { ...a, city: ' ' })).toBe(false);
    expect(readyToQuote(DK, { ...a, address_1: '' })).toBe(false);
  });

  it('waits for the state where one is required, and for nothing more where there are no postcodes', () => {
    expect(readyToQuote(US, { ...a, postcode: '10001' })).toBe(false);
    expect(readyToQuote(US, { ...a, postcode: '10001', state: 'NY' })).toBe(true);
    expect(readyToQuote(AE, { ...a, postcode: '' })).toBe(true);
  });
});

describe('quoteSignature', () => {
  it('changes with the country and the state, not with surrounding spaces', () => {
    const a = { address_1: 'Gata 1', postcode: '101', city: 'Vík', state: '', country: 'IS' };
    expect(quoteSignature({ ...a, city: ' Vík ' })).toBe(quoteSignature(a));
    expect(quoteSignature({ ...a, country: 'DK' })).not.toBe(quoteSignature(a));
    expect(quoteSignature({ ...a, state: 'NY' })).not.toBe(quoteSignature(a));
  });
});

describe('hasDestination', () => {
  it('a postcode, or a foreign country, is a destination; a bare Icelandic default is not', () => {
    expect(hasDestination({ postcode: '101', country: 'IS' })).toBe(true);
    expect(hasDestination({ postcode: '', country: 'AE' })).toBe(true);
    expect(hasDestination({ postcode: '', country: 'IS' })).toBe(false);
    expect(hasDestination({})).toBe(false);
  });
});

describe('parseCountries', () => {
  it('keeps well-formed countries and their states', () => {
    const parsed = parseCountries({ billing: [ICELAND, US], shipping: [ICELAND, DK] });
    expect(parsed.billing).toEqual([ICELAND, US]);
    expect(parsed.shipping).toEqual([ICELAND, DK]);
  });

  it('drops malformed entries, duplicates and bad states; unknown rules fall back to the safe side', () => {
    const parsed = parseCountries({
      billing: [null, { code: 'dk', name: 'x' }, { code: 'DK', name: '' }, { code: 'DK', name: 'Danmörk', postcode: 'nope', state: 7, states: [{ code: 'A' }, { code: 'B', name: 'Bé' }, 'x'] }, DK],
      shipping: 'no',
    });
    expect(parsed.billing).toEqual([{ code: 'DK', name: 'Danmörk', postcode: 'required', state: 'hidden', states: [{ code: 'B', name: 'Bé' }] }]);
    expect(parsed.shipping).toEqual([ICELAND]);
  });

  it('an unreadable answer is Iceland alone', () => {
    expect(parseCountries(null)).toEqual(ICELAND_ONLY);
    expect(parseCountries('x')).toEqual(ICELAND_ONLY);
    expect(parseCountries({ billing: [], shipping: [] })).toEqual(ICELAND_ONLY);
  });
});

describe('inIcelandic', () => {
  it('names the countries in Icelandic and sorts them by the Icelandic alphabet, Iceland first', () => {
    const en = (code: string, name: string): Country => ({ code, name, postcode: 'required', state: 'hidden', states: [] });
    const out = inIcelandic({ billing: [en('DE', 'Germany'), en('DK', 'Denmark'), en('IS', 'Iceland'), en('AT', 'Austria')], shipping: [en('US', 'United States')] });
    expect(out.billing.map((c) => c.name)).toEqual(['Ísland', 'Austurríki', 'Danmörk', 'Þýskaland']);
    expect(out.shipping[0]).toMatchObject({ code: 'US', name: 'Bandaríkin' });
  });
});

describe('fitToCountry', () => {
  it('drops a postcode the country has none of and a state it does not require; keeps what it takes', () => {
    expect(fitToCountry(AE, { postcode: '101', state: 'X', city: 'Dubai' })).toEqual({ postcode: '', state: '', city: 'Dubai' });
    expect(fitToCountry(ICELAND, { postcode: '101', state: 'Capital' })).toEqual({ postcode: '101', state: '' });
    expect(fitToCountry(US, { postcode: '10001', state: 'NY' })).toEqual({ postcode: '10001', state: 'NY' });
  });
});

describe('countryName / withSavedCountry', () => {
  it('names a listed country from the list and an unlisted one in Icelandic; a non-code stays as it is', () => {
    expect(countryName([DK], 'dk')).toBe('Danmörk');
    expect(countryName([], 'DE')).toBe('Þýskaland');
    expect(countryName([], 'zzz')).toBe('ZZZ');
    expect(countryName([], undefined)).toBe('');
  });

  it('adds the saved country when the list lacks it, asking nothing of its postcode or state', () => {
    expect(withSavedCountry([ICELAND], 'DE')).toEqual([ICELAND, { code: 'DE', name: 'Þýskaland', postcode: 'optional', state: 'optional', states: [] }]);
    expect(withSavedCountry([ICELAND, DK], 'DK')).toEqual([ICELAND, DK]);
    expect(withSavedCountry([ICELAND], '')).toEqual([ICELAND]);
    expect(withSavedCountry([ICELAND], 'x1')).toEqual([ICELAND]);
  });
});
