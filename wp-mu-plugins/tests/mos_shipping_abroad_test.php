<?php
/**
 * Unit test for the pure helpers in ../mos-shipping-abroad.php (no WordPress needed): what an address needs per
 * country, and the country list the storefront reads.
 *
 * Run: php wp-mu-plugins/tests/mos_shipping_abroad_test.php   (exit code 0 = all pass)
 */

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');
$GLOBALS['filters'] = [];
function add_action(...$args): void {}
function add_filter(string $hook, $callback): void { $GLOBALS['filters'][$hook] = $callback; }

require __DIR__ . '/../mos-shipping-abroad.php';

$fail = 0;
$pass = 0;
function check(string $name, bool $ok, string $detail = ''): void {
    global $fail, $pass;
    if ($ok) { $pass++; return; }
    $fail++;
    echo "FAIL $name $detail\n";
}

// WooCommerce's shape: a default rule set, and per-country overrides of single keys.
$locales = [
    'default' => ['postcode' => ['required' => true], 'state' => ['required' => true]],
    'IS'      => ['postcode' => ['priority' => 65], 'state' => ['required' => false]],
    'DK'      => ['postcode' => ['priority' => 65], 'state' => ['required' => false]],
    'HK'      => ['postcode' => ['required' => false]],
    'AE'      => ['postcode' => ['required' => false, 'hidden' => true], 'state' => ['required' => false]],
    'US'      => ['postcode' => ['label' => 'ZIP Code']],
];

check('postcode required by default', mos_abroad_field_rule($locales, 'US', 'postcode') === 'required');
check('postcode optional', mos_abroad_field_rule($locales, 'HK', 'postcode') === 'optional');
check('postcode hidden wins over required', mos_abroad_field_rule($locales, 'AE', 'postcode') === 'hidden');
check('state optional', mos_abroad_field_rule($locales, 'DK', 'state') === 'optional');
check('state required by default', mos_abroad_field_rule($locales, 'US', 'state') === 'required');
check('unknown country uses the default', mos_abroad_field_rule($locales, 'ZZ', 'postcode') === 'required');
check('no rules at all: required, as in WooCommerce', mos_abroad_field_rule([], 'DK', 'postcode') === 'required');
check('a malformed rule is ignored', mos_abroad_field_rule(['default' => ['postcode' => 'x'], 'DK' => 'y'], 'DK', 'postcode') === 'required');

$us = mos_abroad_country('US', 'Bandar&iacute;kin', $locales, ['NY' => 'New York', 'CA' => 'California']);
check('country with states', $us === [
    'code' => 'US', 'name' => 'Bandaríkin', 'postcode' => 'required', 'state' => 'required',
    'states' => [['code' => 'NY', 'name' => 'New York'], ['code' => 'CA', 'name' => 'California']],
], json_encode($us));
$hk = mos_abroad_country('HK', 'Hong Kong', $locales, false);
check('no state list: typed, required by the default rule', $hk['state'] === 'required' && $hk['states'] === [] && $hk['postcode'] === 'optional');
$de = mos_abroad_country('DE', 'Þýskaland', $locales, []);
check('an empty state list hides the state whatever the rule', $de['state'] === 'hidden');

$states_of = static fn (string $code) => $code === 'US' ? ['NY' => 'New York'] : ($code === 'HK' ? false : []);
$list = mos_abroad_countries(['US' => 'Bandaríkin', 'DK' => 'Danmörk', 'IS' => 'Ísland', 'xx1' => 'Bad', 'SE' => ' ', 'ae' => 'Furstadæmin'], $locales, $states_of);
check('Iceland first, the rest by name, bad entries dropped', array_column($list, 'code') === ['IS', 'US', 'DK', 'AE'], json_encode(array_column($list, 'code')));
check('lower-case code is normalised', $list[3]['code'] === 'AE' && $list[3]['postcode'] === 'hidden');
check('empty list stays empty', mos_abroad_countries([], $locales, $states_of) === []);

check('prices are not lowered for an address abroad', ($GLOBALS['filters']['woocommerce_adjust_non_base_location_prices'] ?? null) === '__return_false');

echo "$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
