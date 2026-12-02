<?php
/**
 * WordPress-level test for ../mos-checkout-fields.php:
 *  - the Kennitala / gift-receipt fields are saved, and cleared again when the shopper clears or unticks them on a
 *    reused order (MU-03), but never touched by a request that doesn't send them;
 *  - the checkout attempt id is stored on the order (LM-01) and the WC REST orders collection can be filtered by it.
 *
 *  - the exchange slip per product line: the cart mark, the cart item data, the order-line meta and its label, and the
 *    order's `skiptimidi` following the lines.
 *
 * Read-only: every order is an unsaved in-memory WC_Order (meta is set in memory, never saved), the requests are
 * in-memory WP_REST_Requests, and the REST query filter is called directly. No gateway code runs.
 * Run (local site): wpms eval-file wp-mu-plugins/tests/mos_checkout_fields_wp_test.php   (prints PASS/FAIL lines)
 */

if (!defined('ABSPATH')) { exit; } // wp eval-file only; never over HTTP

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;

$fail = 0;
$check = static function (string $name, bool $ok, string $detail = '') use (&$fail) {
    if (!$ok) { $fail++; }
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($detail !== '' ? " $detail" : '') . "\n";
};

$check('plugin loaded', function_exists('mos_checkout_fields_apply') && function_exists('mos_checkout_attempt_query'));
if (!function_exists('mos_checkout_fields_apply')) { echo "1 FAILED\n"; return; }

/**
 * A Store API checkout request as WordPress hands it to the hook: `$raw` is the JSON body the client sent; the
 * `extensions` param is what the Store API's schema sanitizing leaves (every registered key present, null when the
 * client didn't send it).
 */
$request = static function (array $raw): WP_REST_Request {
    $r = new WP_REST_Request('POST', '/wc/store/v1/checkout');
    $r->set_header('content-type', 'application/json');
    $r->set_body((string) wp_json_encode($raw));
    $mos = $raw['extensions']['mos'] ?? [];
    $r->set_param('extensions', ['mos' => [
        'kennitala'  => $mos['kennitala'] ?? null,
        'skiptimidi' => $mos['skiptimidi'] ?? null,
        'attempt'    => $mos['attempt'] ?? null,
    ]]);
    return $r;
};
$order_with = static function (array $meta = []): WC_Order {
    $o = new WC_Order();
    foreach ($meta as $k => $v) { $o->update_meta_data($k, $v); }
    return $o;
};
$attempt = '0123456789abcdef0123456789abcdef';

// --- set ---
$o = $order_with();
mos_checkout_fields_apply($o, $request(['extensions' => ['mos' => ['kennitala' => '010203-2390', 'skiptimidi' => true, 'attempt' => $attempt]]]));
$check('kennitala saved as digits', $o->get_meta('_billing_ssn') === '0102032390', (string) $o->get_meta('_billing_ssn'));
$check('gift receipt saved', $o->get_meta('skiptimidi') === '1');
$check('attempt id saved (LM-01)', $o->get_meta('_mos_checkout_attempt') === $attempt);

// --- MU-03: cleared on a reused order ---
$o = $order_with(['_billing_ssn' => '0102032390', 'skiptimidi' => '1']);
mos_checkout_fields_apply($o, $request(['extensions' => ['mos' => ['kennitala' => null, 'skiptimidi' => false]]]));
$check('MU-03: cleared kennitala (null) removes _billing_ssn', $o->get_meta('_billing_ssn') === '');
$check('MU-03: unticked gift receipt removes skiptimidi', $o->get_meta('skiptimidi') === '');

$o = $order_with(['_billing_ssn' => '0102032390']);
mos_checkout_fields_apply($o, $request(['extensions' => ['mos' => ['kennitala' => '', 'skiptimidi' => false]]]));
$check('MU-03: empty kennitala removes _billing_ssn', $o->get_meta('_billing_ssn') === '');

$o = $order_with(['_billing_ssn' => '0102032390']);
mos_checkout_fields_apply($o, $request(['extensions' => ['mos' => ['kennitala' => '1111112222', 'skiptimidi' => false]]]));
$check('MU-03: a changed kennitala replaces the old one', $o->get_meta('_billing_ssn') === '1111112222');

// --- MU-03: a request that doesn't send the fields leaves them alone ---
$o = $order_with(['_billing_ssn' => '0102032390', 'skiptimidi' => '1', '_mos_checkout_attempt' => $attempt]);
mos_checkout_fields_apply($o, $request([]));
$check('no extensions sent: meta untouched', $o->get_meta('_billing_ssn') === '0102032390' && $o->get_meta('skiptimidi') === '1');
$o = $order_with(['_billing_ssn' => '0102032390', 'skiptimidi' => '1']);
mos_checkout_fields_apply($o, $request(['extensions' => ['other' => ['a' => 1]]]));
$check('another namespace only: meta untouched', $o->get_meta('_billing_ssn') === '0102032390' && $o->get_meta('skiptimidi') === '1');
$o = $order_with(['_billing_ssn' => '0102032390', 'skiptimidi' => '1']);
mos_checkout_fields_apply($o, $request(['extensions' => ['mos' => ['skiptimidi' => true]]]));
$check('kennitala not sent: _billing_ssn untouched', $o->get_meta('_billing_ssn') === '0102032390');
$o = $order_with(['_billing_ssn' => '0102032390', 'skiptimidi' => '1']);
mos_checkout_fields_apply($o, $request(['extensions' => ['mos' => ['kennitala' => '0102032390']]]));
$check('gift receipt not sent: skiptimidi untouched', $o->get_meta('skiptimidi') === '1');

// --- validation is unchanged ---
$o = $order_with(['_billing_ssn' => '0102032390']);
$threw = false;
try {
    mos_checkout_fields_apply($o, $request(['extensions' => ['mos' => ['kennitala' => '12345', 'skiptimidi' => false]]]));
} catch (RouteException $e) {
    $threw = $e->getErrorCode() === 'mos_invalid_kennitala' && $e->getCode() === 400;
}
$check('a kennitala of the wrong length is refused (400)', $threw);
$check('a refused kennitala leaves the old one', $o->get_meta('_billing_ssn') === '0102032390');

// --- attempt id ---
$o = $order_with(['_mos_checkout_attempt' => $attempt]);
mos_checkout_fields_apply($o, $request(['extensions' => ['mos' => ['kennitala' => null, 'skiptimidi' => false, 'attempt' => 'NOT-HEX']]]));
$check('a malformed attempt id is ignored', $o->get_meta('_mos_checkout_attempt') === $attempt);
$o = $order_with(['_mos_checkout_attempt' => $attempt]);
$next = 'ffffffffffffffffffffffffffffffff';
mos_checkout_fields_apply($o, $request(['extensions' => ['mos' => ['kennitala' => null, 'skiptimidi' => false, 'attempt' => $next]]]));
$check('a retry on the same order records its own attempt', $o->get_meta('_mos_checkout_attempt') === $next);

// --- schema: the attempt is declared (an undeclared key would be dropped by the Store API's sanitizing) ---
$schema = Automattic\WooCommerce\StoreApi\StoreApi::container()->get(Automattic\WooCommerce\StoreApi\Schemas\ExtendSchema::class)
    ->get_endpoint_schema(Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema::IDENTIFIER);
$props = $schema->mos['properties'] ?? [];
$check('schema declares kennitala, skiptimidi, attempt', isset($props['kennitala'], $props['skiptimidi'], $props['attempt']), implode(',', array_keys($props)));

// --- REST orders collection filter (LM-01 lookup) ---
$q = static function (array $params): array {
    $r = new WP_REST_Request('GET', '/wc/v3/orders');
    foreach ($params as $k => $v) { $r->set_param($k, $v); }
    return (array) apply_filters('woocommerce_rest_orders_prepare_object_query', ['post_type' => 'shop_order'], $r);
};
$args = $q(['mos_attempt' => $attempt]);
$mq = $args['meta_query'] ?? [];
$check('mos_attempt adds an exact meta query', is_array($mq) && in_array(['key' => '_mos_checkout_attempt', 'value' => $attempt, 'compare' => '='], $mq, true), wp_json_encode($mq));
$args = $q(['mos_attempt' => "x' OR 1=1"]);
$check('a malformed mos_attempt matches nothing', in_array(['key' => '_mos_checkout_attempt', 'value' => '__no_such_attempt__', 'compare' => '='], (array) ($args['meta_query'] ?? []), true));
$args = $q([]);
$check('no mos_attempt: query untouched', $args === ['post_type' => 'shop_order']);

// --- the same filter through a real REST dispatch (read-only GETs, an in-memory admin user) ---
$saved_user = get_current_user_id();
$admins = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
if ($admins) {
    wp_set_current_user((int) $admins[0]);
    $get = static function (array $params): WP_REST_Response {
        $r = new WP_REST_Request('GET', '/wc/v3/orders');
        foreach ($params as $k => $v) { $r->set_param($k, $v); }
        return rest_do_request($r);
    };
    $all = $get(['per_page' => 1, '_fields' => 'id']);
    $none = $get(['per_page' => 5, '_fields' => 'id', 'mos_attempt' => bin2hex(random_bytes(16))]);
    $check('REST: the unfiltered collection lists orders', $all->get_status() === 200 && count((array) $all->get_data()) === 1);
    $check('REST: an unknown attempt id lists none (the filter narrows the real query)', $none->get_status() === 200 && (array) $none->get_data() === [], (string) $none->get_status());
    wp_set_current_user($saved_user);
} else {
    $check('REST: an administrator to dispatch as', false);
}

// --- the exchange slip per product line (in-memory products, cart lines and order lines; nothing saved) ---
$check('exchange slip functions loaded', function_exists('mos_exchange_slip_set') && function_exists('mos_exchange_slip_order_line'));
if (function_exists('mos_exchange_slip_set')) {
    $product = static function (string $regular, string $sale = ''): WC_Product_Simple {
        $p = new WC_Product_Simple();
        $p->set_regular_price($regular);
        $p->set_sale_price($sale);
        $p->set_price($sale !== '' ? $sale : $regular);
        return $p;
    };
    $full = $product('1000');
    $on_sale = $product('1000', '500');
    $check('a full-price product can have a slip', mos_exchange_slip_allowed($full) === true);
    $check('a sale product cannot have a slip', mos_exchange_slip_allowed($on_sale) === false);
    $check('no product: no slip', mos_exchange_slip_allowed(null) === false);

    $lines = ['aaa' => ['quantity' => 1, 'data' => $full], 'bbb' => ['quantity' => 2, 'data' => $on_sale]];
    $ticked = mos_exchange_slip_set($lines, 'aaa', true);
    $check('ticking a line marks that line only', !empty($ticked['aaa']['mos_exchange_slip']) && !isset($ticked['bbb']['mos_exchange_slip']));
    $check('unticking removes the mark', !isset(mos_exchange_slip_set($ticked, 'aaa', false)['aaa']['mos_exchange_slip']));
    $check('a sale line is never marked', !isset(mos_exchange_slip_set($lines, 'bbb', true)['bbb']['mos_exchange_slip']));
    $check('an unknown line changes nothing', mos_exchange_slip_set($lines, 'zzz', true) === $lines);

    $check('cart item data: ticked full-price line', mos_exchange_slip_cart_item_data($ticked['aaa']) === ['exchange_slip' => true, 'exchange_slip_allowed' => true]);
    $check('cart item data: unticked full-price line', mos_exchange_slip_cart_item_data($lines['aaa']) === ['exchange_slip' => false, 'exchange_slip_allowed' => true]);
    $check('cart item data: sale line', mos_exchange_slip_cart_item_data($lines['bbb']) === ['exchange_slip' => false, 'exchange_slip_allowed' => false]);
    // the product went on sale after the line was ticked: the cart no longer reports the slip
    $stale = ['quantity' => 1, 'data' => $on_sale, 'mos_exchange_slip' => true];
    $check('cart item data: a ticked line now on sale reports no slip', mos_exchange_slip_cart_item_data($stale) === ['exchange_slip' => false, 'exchange_slip_allowed' => false]);

    $line_for = static function (array $values): WC_Order_Item_Product {
        $item = new WC_Order_Item_Product();
        mos_exchange_slip_order_line($item, 'k', $values, new WC_Order());
        return $item;
    };
    $check('order line: a ticked line carries the slip', $line_for($ticked['aaa'])->get_meta('mos_exchange_slip') === '1');
    $check('order line: an unticked line carries nothing', $line_for($lines['aaa'])->get_meta('mos_exchange_slip') === '');
    $check('order line: a ticked line now on sale carries nothing', $line_for($stale)->get_meta('mos_exchange_slip') === '');

    // WooCommerce's own formatting skips meta that has no row id yet (an unsaved line), so its two filters are asked directly
    $slip_meta = (object) ['key' => 'mos_exchange_slip', 'value' => '1'];
    $other_meta = (object) ['key' => 'pa_staerd', 'value' => 'm'];
    $item = $line_for($ticked['aaa']);
    $check('order line: shown as "Skiptimiði: Já"',
        apply_filters('woocommerce_order_item_display_meta_key', 'mos_exchange_slip', $slip_meta, $item) === 'Skiptimiði'
        && apply_filters('woocommerce_order_item_display_meta_value', '1', $slip_meta, $item) === 'Já');
    $check('order line: other meta reads as before',
        apply_filters('woocommerce_order_item_display_meta_key', 'Stærð', $other_meta, $item) === 'Stærð'
        && apply_filters('woocommerce_order_item_display_meta_value', 'M', $other_meta, $item) === 'M');

    // the order meta staff already read (`skiptimidi`) follows the lines
    $order_of = static function (array $cart_lines, array $meta = []) use ($line_for): WC_Order {
        $o = new WC_Order();
        foreach ($meta as $k => $v) { $o->update_meta_data($k, $v); }
        foreach ($cart_lines as $values) { $o->add_item($line_for($values)); }
        return $o;
    };
    $o = $order_of([$ticked['aaa'], $lines['bbb']]);
    mos_checkout_fields_apply($o, $request(['extensions' => ['mos' => ['kennitala' => null, 'skiptimidi' => false]]]));
    $check('a ticked line sets the order skiptimidi', $o->get_meta('skiptimidi') === '1');
    $o = $order_of([$lines['aaa']], ['skiptimidi' => '1']);
    mos_checkout_fields_apply($o, $request(['extensions' => ['mos' => ['kennitala' => null, 'skiptimidi' => false]]]));
    $check('no ticked line on a retry removes the order skiptimidi', $o->get_meta('skiptimidi') === '');
    $o = $order_of([$lines['aaa']]);
    mos_checkout_fields_apply($o, $request(['extensions' => ['mos' => ['kennitala' => null, 'skiptimidi' => true]]]));
    $check('an older form asking for the whole order still sets skiptimidi', $o->get_meta('skiptimidi') === '1');

    // the order-level line, as staff read it before ("Viltu skiptimiða? Já"): in wp-admin's order details and in the emails
    $with = $order_with(['skiptimidi' => '1']);
    $without = $order_with();
    $admin_line = static function ($o): string {
        ob_start();
        mos_exchange_slip_admin_line($o);
        return wp_strip_all_tags((string) ob_get_clean());
    };
    $check('wp-admin: an order with a slip says "Viltu skiptimiða? Já"', preg_replace('/\s+/', ' ', trim($admin_line($with))) === 'Viltu skiptimiða? Já', $admin_line($with));
    $check('wp-admin: an order without one says nothing', $admin_line($without) === '');
    $check('wp-admin: not an order: nothing', $admin_line(null) === '');
    $fields = mos_exchange_slip_email_fields(['x' => ['label' => 'Annað', 'value' => '1']], true, $with);
    $check('email: an order with a slip gets the line', ($fields['skiptimidi'] ?? null) === ['label' => 'Viltu skiptimiða?', 'value' => 'Já'] && isset($fields['x']));
    $check('email: an order without one gets none', mos_exchange_slip_email_fields([], true, $without) === []);
    $already = ['f' => ['label' => 'Viltu skiptimiða ? (Ekki er settur skiptimiði á útsöluvörur)', 'value' => '1']];
    $check('email: no second line when another plugin already prints it', mos_exchange_slip_email_fields($already, true, $with) === $already);
    $check('email: a non-array list is passed through', mos_exchange_slip_email_fields(null, true, $with) === null);
    $check('the order-level line is hooked into wp-admin and the emails',
        has_action('woocommerce_admin_order_data_after_billing_address', 'mos_exchange_slip_admin_line') !== false
        && has_filter('woocommerce_email_order_meta_fields', 'mos_exchange_slip_email_fields') !== false);

    $cart_schema = Automattic\WooCommerce\StoreApi\StoreApi::container()->get(Automattic\WooCommerce\StoreApi\Schemas\ExtendSchema::class)
        ->get_endpoint_schema(Automattic\WooCommerce\StoreApi\Schemas\V1\CartItemSchema::IDENTIFIER);
    $item_props = $cart_schema->mos['properties'] ?? [];
    $check('cart item schema declares exchange_slip, exchange_slip_allowed', isset($item_props['exchange_slip'], $item_props['exchange_slip_allowed']), implode(',', array_keys($item_props)));
    $registered = true;
    try {
        Automattic\WooCommerce\StoreApi\StoreApi::container()->get(Automattic\WooCommerce\StoreApi\Schemas\ExtendSchema::class)->get_update_callback('mos-exchange-slip');
    } catch (Throwable $e) {
        $registered = false;
    }
    $check('the cart update callback is registered', $registered);

    // the callback itself, on this process's own cart (a CLI session: nothing is stored, and the cart is emptied again)
    $buyable = null;
    foreach (wc_get_products(['type' => 'simple', 'status' => 'publish', 'stock_status' => 'instock', 'limit' => 40]) as $candidate) {
        if (mos_exchange_slip_allowed($candidate) && $candidate->is_purchasable()) { $buyable = $candidate; break; }
    }
    if ($buyable) {
        wc_load_cart();
        WC()->cart->empty_cart();
        $key = (string) WC()->cart->add_to_cart($buyable->get_id(), 1);
        $marked = static fn (): bool => !empty(WC()->cart->get_cart_contents()[$key]['mos_exchange_slip']);
        mos_exchange_slip_update_cart(['key' => $key, 'wanted' => true]);
        $check('callback: ticks the line in the cart', $marked());
        mos_exchange_slip_update_cart(['key' => ['x'], 'wanted' => true]);
        mos_exchange_slip_update_cart('nonsense');
        $check('callback: a malformed request changes nothing', $marked());
        mos_exchange_slip_update_cart(['key' => $key, 'wanted' => false]);
        $check('callback: unticks the line', !$marked());
        mos_exchange_slip_update_cart(['key' => $key]);
        $check('callback: no "wanted" is not a tick', !$marked());
        WC()->cart->empty_cart();
    } else {
        $check('callback: a full-price product to put in the cart', false);
    }
}

echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
