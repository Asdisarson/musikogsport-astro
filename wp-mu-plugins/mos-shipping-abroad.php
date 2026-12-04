<?php
/**
 * Plugin Name: MOS Shipping Abroad
 * Description: Lets the headless storefront take orders from outside Iceland. Two things:
 *  1. `GET /wp-json/mos/v1/countries`: the countries WooCommerce sells to ("Selling location(s)") and ships to
 *     ("Shipping location(s)"), each with what an address there needs (postcode and state: required, optional or
 *     not shown) and its states. The storefront's forms follow this list, so the owner switches a country on or off
 *     in WooCommerce → Settings → General and nothing else changes. With Iceland alone the shop is as it was.
 *  2. The same price for every buyer: WooCommerce does not take the Icelandic VAT off a price for an address abroad
 *     (owner's decision 2026-12-04).
 *  Shipping prices are not set here: they come from WooCommerce's shipping zones and the Pósturinn plugin
 *  ("Pakki til útlanda").
 * Author: Músík og Sport
 * Version: 1.0.0
 */

declare(strict_types=1);

if (!defined('ABSPATH')) { exit; }

/**
 * Whether an address field is required, optional or hidden for a country, from WooCommerce's locale rules.
 * A country's own rule wins over the default one; a field with neither is required, as in WooCommerce.
 *
 * @param array<string, mixed> $locales WC_Countries::get_country_locale()
 */
function mos_abroad_field_rule(array $locales, string $country, string $field): string {
    $default = is_array($locales['default'][$field] ?? null) ? $locales['default'][$field] : [];
    $own = is_array($locales[$country][$field] ?? null) ? $locales[$country][$field] : [];
    $rule = array_merge($default, $own);
    if (!empty($rule['hidden'])) {
        return 'hidden';
    }
    return ($rule['required'] ?? true) ? 'required' : 'optional';
}

/**
 * One country as the storefront reads it.
 *
 * @param array<string, mixed> $locales
 * @param array<string, string>|false|null $states WC_Countries::get_states(): a list, an empty list for a country
 *   that has no states, or false when WooCommerce has no list and the buyer types one.
 * @return array{code: string, name: string, postcode: string, state: string, states: list<array{code: string, name: string}>}
 */
function mos_abroad_country(string $code, string $name, array $locales, $states): array {
    $list = [];
    foreach (is_array($states) ? $states : [] as $state_code => $state_name) {
        $list[] = ['code' => (string) $state_code, 'name' => html_entity_decode((string) $state_name, ENT_QUOTES | ENT_HTML5, 'UTF-8')];
    }
    // An empty list (not false) is WooCommerce's way of saying the country has no states at all.
    $state = $states === [] ? 'hidden' : mos_abroad_field_rule($locales, $code, 'state');
    return [
        'code'     => $code,
        'name'     => html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        'postcode' => mos_abroad_field_rule($locales, $code, 'postcode'),
        'state'    => $state,
        'states'   => $list,
    ];
}

/**
 * A country list for the storefront: valid two-letter codes only, Iceland first, the rest by name.
 *
 * @param array<string, string> $names code → name
 * @param array<string, mixed> $locales
 * @param callable(string): (array<string, string>|false|null) $states_of
 * @return list<array<string, mixed>>
 */
function mos_abroad_countries(array $names, array $locales, callable $states_of): array {
    $out = [];
    foreach ($names as $code => $name) {
        $code = strtoupper((string) $code);
        if (!preg_match('/^[A-Z]{2}$/', $code) || trim((string) $name) === '') {
            continue;
        }
        $out[] = mos_abroad_country($code, (string) $name, $locales, $states_of($code));
    }
    // Icelandic alphabet order (Á after A, Þ near the end) where PHP's intl is there; byte order otherwise.
    $collator = class_exists('Collator') ? new Collator('is_IS') : null;
    usort($out, static function (array $a, array $b) use ($collator): int {
        if (($a['code'] === 'IS') !== ($b['code'] === 'IS')) {
            return $a['code'] === 'IS' ? -1 : 1;
        }
        $order = $collator ? $collator->compare($a['name'], $b['name']) : false;
        return is_int($order) ? $order : strcmp($a['name'], $b['name']);
    });
    return $out;
}

function mos_rest_countries() {
    if (!function_exists('WC') || !WC()->countries) {
        return new WP_Error('mos_no_woocommerce', 'WooCommerce is not active', ['status' => 503]);
    }
    $countries = WC()->countries;
    $locales = (array) $countries->get_country_locale();
    $states_of = static fn (string $code) => $countries->get_states($code);
    $res = rest_ensure_response([
        'billing'  => mos_abroad_countries((array) $countries->get_allowed_countries(), $locales, $states_of),
        'shipping' => mos_abroad_countries((array) $countries->get_shipping_countries(), $locales, $states_of),
    ]);
    $res->header('Cache-Control', 'public, max-age=60');
    return $res;
}

add_action('rest_api_init', static function () {
    register_rest_route('mos/v1', '/countries', [
        'methods'             => 'GET',
        'permission_callback' => '__return_true',
        'callback'            => 'mos_rest_countries',
    ]);
});

// Prices are entered with VAT. By default WooCommerce takes that VAT off for an address in a country with no tax
// rate, so a buyer abroad would pay less than the price shown on the product page. Keep the shown price.
add_filter('woocommerce_adjust_non_base_location_prices', '__return_false');
