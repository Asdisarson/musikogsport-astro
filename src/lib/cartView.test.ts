import { describe, expect, it } from 'vitest';
import { cartSubtotal, exchangeSlipState, variationText } from './cartView';
import type { Cart, CartItem } from './types';

describe('variationText', () => {
  it('names any size attribute "Stærð", like the product page’s "Veldu stærð"', () => {
    expect(variationText([{ attribute: 'Stærðir', value: '42.5' }])).toBe('Stærð: 42.5');
    expect(variationText([{ attribute: 'Skóstærð', value: '40' }])).toBe('Stærð: 40');
  });
  it('keeps other attributes as named, joined with commas', () => {
    expect(variationText([{ attribute: 'Litur', value: 'Rauður' }, { attribute: 'Stærðir', value: 'M' }])).toBe('Litur: Rauður, Stærð: M');
  });
  it('is empty without a variation', () => {
    expect(variationText([])).toBe('');
  });
});

describe('cartSubtotal', () => {
  const cart = { totals: { total_items: '19000', total_items_tax: '4560', currency_minor_unit: 0 } } as Cart;

  it('is the items with tax, as the cart shows it', () => {
    expect(cartSubtotal(cart)).toBe(23560);
  });
  it('leaves the tax out when asked (the free-shipping bar with "subtotal incl. taxes" off in WordPress)', () => {
    expect(cartSubtotal(cart, false)).toBe(19000);
  });
  it('is 0 without a cart', () => {
    expect(cartSubtotal(null, false)).toBe(0);
  });
});

describe('exchangeSlipState', () => {
  const line = (mos?: { exchange_slip?: boolean; exchange_slip_allowed?: boolean }) => ({ key: 'k', extensions: mos ? { mos } : undefined }) as CartItem;
  it('is "on" for a line with a slip asked for', () => {
    expect(exchangeSlipState(line({ exchange_slip: true, exchange_slip_allowed: true }))).toBe('on');
  });
  it('is "off" for a line that can have one', () => {
    expect(exchangeSlipState(line({ exchange_slip: false, exchange_slip_allowed: true }))).toBe('off');
  });
  it('is "unavailable" for a sale line, whatever it says about the slip', () => {
    expect(exchangeSlipState(line({ exchange_slip: false, exchange_slip_allowed: false }))).toBe('unavailable');
    expect(exchangeSlipState(line({ exchange_slip: true, exchange_slip_allowed: false }))).toBe('unavailable');
  });
  it('is "unknown" when WordPress does not say (the plugin predates the slip): nothing is shown', () => {
    expect(exchangeSlipState(line())).toBe('unknown');
    expect(exchangeSlipState(line({}))).toBe('unknown');
  });
});
