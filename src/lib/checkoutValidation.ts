// What the checkout form still lacks. Each message is keyed by the place it is shown: an input's id
// (`billing_email`), or `shipping_method`, `postbox`, `payment_method`, `terms`. Pure, so the form can ask again
// on every render after a failed attempt (CheckoutForm.tsx).

import { postcodeProblem, stateProblem, type Country } from './addressRules';

interface FieldRule {
  key: string;
  label: string;
  required?: boolean;
}

export interface CheckoutFormState {
  billing: Record<string, string>;
  billingFields: FieldRule[];
  /** The other delivery address, or null when the order goes to the billing address. */
  shipping: Record<string, string> | null;
  shippingFields: FieldRule[];
  /** The countries of the two addresses, for what a postcode and a state must look like there. Absent: unchecked. */
  billingCountry?: Country;
  shippingCountry?: Country;
  nationalId: string;
  needsShipping: boolean;
  /** False when the delivery address is in a country the shop sells to but does not ship to. */
  shipCountryAllowed?: boolean;
  rateChosen: boolean;
  needsPostbox: boolean;
  postboxChosen: boolean;
  needsPayment: boolean;
  paymentChosen: boolean;
  terms: boolean;
}

const NO_SHIPPING_THERE = 'Við sendum ekki til þessa lands.';

/** Where a message goes → the message, in the order the form shows them. */
export type CheckoutProblems = Map<string, string>;

export function validateCheckout(s: CheckoutFormState): CheckoutProblems {
  const problems: CheckoutProblems = new Map();
  const requireFilled = (prefix: string, address: Record<string, string>, rules: FieldRule[]) => {
    for (const rule of rules) {
      if (rule.required && !(address[rule.key] ?? '').trim()) problems.set(`${prefix}_${rule.key}`, `${rule.label} er nauðsynlegur reitur.`);
    }
  };
  // A filled-in postcode or state that does not fit the country (an empty required one is reported above).
  const fitCountry = (prefix: string, address: Record<string, string>, country: Country | undefined) => {
    if (!country) return;
    const postcode = (address.postcode ?? '').trim();
    const badPostcode = postcode ? postcodeProblem(country, postcode) : null;
    if (badPostcode) problems.set(`${prefix}_postcode`, badPostcode);
    const badState = (address.state ?? '').trim() ? stateProblem(country, address.state) : null;
    if (badState) problems.set(`${prefix}_state`, badState);
  };
  requireFilled('billing', s.billing, s.billingFields);
  fitCountry('billing', s.billing, s.billingCountry);
  if (s.nationalId.trim() && s.nationalId.replace(/\D/g, '').length !== 10) problems.set('billing_national_id', 'Kennitala á að vera 10 tölustafir.');
  const email = (s.billing.email ?? '').trim();
  if (email && !/^\S+@\S+\.\S+$/.test(email)) problems.set('billing_email', 'Ógilt netfang.');
  if (s.shipping) {
    requireFilled('shipping', s.shipping, s.shippingFields);
    fitCountry('shipping', s.shipping, s.shippingCountry);
  }

  if (s.needsShipping && s.shipCountryAllowed === false) {
    problems.set(s.shipping ? 'shipping_country' : 'billing_country', s.shipping ? NO_SHIPPING_THERE : `${NO_SHIPPING_THERE} Veldu „Senda á annað heimilisfang“.`);
  }
  if (s.needsShipping && !s.rateChosen) problems.set('shipping_method', 'Veldu sendingarmáta.');
  if (s.needsPostbox && !s.postboxChosen) problems.set('postbox', 'Veldu póstbox fyrir sendinguna.');
  if (s.needsPayment && !s.paymentChosen) problems.set('payment_method', 'Veldu greiðslumáta.');
  if (!s.terms) problems.set('terms', 'Samþykktu skilmálana til að halda áfram með pöntunina.');
  return problems;
}
