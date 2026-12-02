<?php
/**
 * Plugin Name: MOS Checkout Fields
 * Description: Live's extra checkout fields for the headless checkout — "Kennitala" and "Viltu
 *  skiptimiða?" — sent through the Store API as `extensions.mos` and saved under the order meta keys
 *  live's Checkout Field Editor uses (`_billing_ssn`, `skiptimidi`), so accounting and admin read them
 *  exactly as before. Also stores the storefront's checkout attempt id (`_mos_checkout_attempt`) and lets the
 *  WC REST orders collection find an order by it, so an order placed after the storefront lost WooCommerce's
 *  answer can be found again (the storefront's lib/checkoutRecovery.ts).
 *  The exchange slip ("skiptimiði") is asked for per product line, in the cart and in checkout: the choice is kept on
 *  the cart line in the WooCommerce session (`mos_exchange_slip`, set through the Store API's cart/extensions route),
 *  copied to the order line as meta of the same name (shown as "Skiptimiði: Já" on the order screen and in the order
 *  emails), and the order's `skiptimidi` meta is set whenever a line carries one. Sale products get no slip.
 *  An order with that mark also reads "Viltu skiptimiða? Já" in wp-admin's order details and in the order emails.
 * Author: Músík og Sport
 * Version: 1.3.0
 */

declare(strict_types=1);

if (!defined('ABSPATH')) { exit; }

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use Automattic\WooCommerce\StoreApi\Schemas\V1\CartItemSchema;
use Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema;

/** A checkout attempt id: 128 random bits as lowercase hex (the storefront's lib/attemptId.ts). */
const MOS_CHECKOUT_ATTEMPT_PATTERN = '/^[0-9a-f]{32}$/';
const MOS_CHECKOUT_ATTEMPT_META = '_mos_checkout_attempt';
/** The exchange slip mark: the key on a cart line (session) and the meta key on an order line. */
const MOS_EXCHANGE_SLIP_KEY = 'mos_exchange_slip';
/** The Store API cart/extensions namespace the storefront posts `{ key, wanted }` to. */
const MOS_EXCHANGE_SLIP_NAMESPACE = 'mos-exchange-slip';

add_action('woocommerce_blocks_loaded', static function (): void {
    if (!function_exists('woocommerce_store_api_register_endpoint_data')) {
        return;
    }
    woocommerce_store_api_register_endpoint_data([
        'endpoint'        => CheckoutSchema::IDENTIFIER,
        'namespace'       => 'mos',
        'schema_callback' => static fn (): array => [
            'kennitala'  => [
                'description' => 'Kennitala (optional, 10 digits).',
                'type'        => ['string', 'null'],
                'context'     => ['view', 'edit'],
            ],
            'skiptimidi' => [
                'description' => 'Gift receipt requested.',
                'type'        => ['boolean', 'null'],
                'context'     => ['view', 'edit'],
            ],
            // Validated in mos_checkout_fields_apply (a malformed id is ignored, never a refused order).
            'attempt'    => [
                'description' => 'The storefront checkout attempt id (32 hex characters).',
                'type'        => ['string', 'null'],
                'context'     => ['view', 'edit'],
            ],
        ],
    ]);
    // Each cart line says whether a slip is asked for, and whether one can be (the storefront's CartItem.extensions.mos).
    woocommerce_store_api_register_endpoint_data([
        'endpoint'        => CartItemSchema::IDENTIFIER,
        'namespace'       => 'mos',
        'data_callback'   => 'mos_exchange_slip_cart_item_data',
        'schema_callback' => static fn (): array => [
            'exchange_slip'         => [
                'description' => 'An exchange slip is asked for on this line.',
                'type'        => 'boolean',
                'context'     => ['view', 'edit'],
                'readonly'    => true,
            ],
            'exchange_slip_allowed' => [
                'description' => 'This line can have an exchange slip (not a sale product).',
                'type'        => 'boolean',
                'context'     => ['view', 'edit'],
                'readonly'    => true,
            ],
        ],
        'schema_type'     => ARRAY_A,
    ]);
    woocommerce_store_api_register_update_callback([
        'namespace' => MOS_EXCHANGE_SLIP_NAMESPACE,
        'callback'  => 'mos_exchange_slip_update_cart',
    ]);
});

/** Sale products get no exchange slip (the shop's rule: "Ekki er settur skiptimiði á útsöluvörur"). */
function mos_exchange_slip_allowed($product): bool {
    return $product instanceof WC_Product && !$product->is_on_sale();
}

/** A cart line asks for a slip: marked, and still allowed (a product that went on sale since loses it). */
function mos_exchange_slip_wanted($cart_item): bool {
    return is_array($cart_item) && !empty($cart_item[MOS_EXCHANGE_SLIP_KEY]) && mos_exchange_slip_allowed($cart_item['data'] ?? null);
}

/** The cart contents with the slip ticked or unticked on one line. An unknown line or a sale product is never marked. */
function mos_exchange_slip_set(array $contents, string $key, bool $wanted): array {
    if (!isset($contents[$key]) || !is_array($contents[$key])) {
        return $contents;
    }
    if ($wanted && mos_exchange_slip_allowed($contents[$key]['data'] ?? null)) {
        $contents[$key][MOS_EXCHANGE_SLIP_KEY] = true;
    } else {
        unset($contents[$key][MOS_EXCHANGE_SLIP_KEY]);
    }
    return $contents;
}

/** `extensions.mos` on a Store API cart line. */
function mos_exchange_slip_cart_item_data($cart_item): array {
    return [
        'exchange_slip'         => mos_exchange_slip_wanted($cart_item),
        'exchange_slip_allowed' => is_array($cart_item) && mos_exchange_slip_allowed($cart_item['data'] ?? null),
    ];
}

/**
 * `POST /wc/store/v1/cart/extensions` with `{ namespace: "mos-exchange-slip", data: { key, wanted } }`: tick or untick
 * one line of this session's cart. The route recalculates the cart afterwards, which saves the session.
 */
function mos_exchange_slip_update_cart($data): void {
    $cart = function_exists('WC') ? WC()->cart : null;
    if (!$cart instanceof WC_Cart || !is_array($data) || !is_string($data['key'] ?? null)) {
        return;
    }
    $cart->set_cart_contents(mos_exchange_slip_set($cart->get_cart_contents(), $data['key'], !empty($data['wanted'])));
}

/** The order line gets the slip of its cart line (the Store API rebuilds the lines from the cart on every update). */
function mos_exchange_slip_order_line($item, $cart_item_key, $values, $order): void {
    if ($item instanceof WC_Order_Item_Product && mos_exchange_slip_wanted($values)) {
        $item->update_meta_data(MOS_EXCHANGE_SLIP_KEY, '1');
    }
}
add_action('woocommerce_checkout_create_order_line_item', 'mos_exchange_slip_order_line', 10, 4);

/** Any line of the order carries a slip. */
function mos_exchange_slip_on_order(WC_Order $order): bool {
    foreach ($order->get_items() as $item) {
        if ($item->get_meta(MOS_EXCHANGE_SLIP_KEY) === '1') {
            return true;
        }
    }
    return false;
}

// How the line meta reads on the order screen, in the order emails and on the customer's order view.
add_filter('woocommerce_order_item_display_meta_key', static fn ($label, $meta) => ($meta->key ?? '') === MOS_EXCHANGE_SLIP_KEY ? 'Skiptimiði' : $label, 10, 2);
add_filter('woocommerce_order_item_display_meta_value', static fn ($value, $meta) => ($meta->key ?? '') === MOS_EXCHANGE_SLIP_KEY ? 'Já' : $value, 10, 2);

/**
 * The `extensions.mos` keys the client actually sent. The Store API's schema sanitizing fills every registered key
 * (null when absent), so presence is read from the raw JSON body: a request without a field never clears it.
 */
function mos_checkout_fields_sent(WP_REST_Request $request): array {
    $raw = json_decode((string) $request->get_body(), true);
    $mos = is_array($raw) && isset($raw['extensions']) && is_array($raw['extensions']) ? ($raw['extensions']['mos'] ?? null) : null;
    return is_array($mos) ? $mos : [];
}

/** The order asks for an exchange slip (the order-level `skiptimidi` mark, set whenever a line carries one). */
function mos_exchange_slip_order_wants($order): bool {
    return $order instanceof WC_Order && !empty($order->get_meta('skiptimidi'));
}

/** wp-admin's order screen, under the billing address: the order-level line staff read before the slip went per line. */
function mos_exchange_slip_admin_line($order): void {
    if (mos_exchange_slip_order_wants($order)) {
        echo '<p><strong>Viltu skiptimiða?</strong> Já</p>';
    }
}
add_action('woocommerce_admin_order_data_after_billing_address', 'mos_exchange_slip_admin_line');

/**
 * The same line in the order emails (WooCommerce's order meta block). Left out when another plugin (live's Checkout
 * Field Editor, when active) already prints its own skiptimiði line there.
 */
function mos_exchange_slip_email_fields($fields, $sent_to_admin = false, $order = null) {
    if (!is_array($fields) || !mos_exchange_slip_order_wants($order)) {
        return $fields;
    }
    foreach ($fields as $field) {
        if (is_array($field) && stripos((string) ($field['label'] ?? ''), 'skiptimi') !== false) {
            return $fields;
        }
    }
    $fields['skiptimidi'] = ['label' => 'Viltu skiptimiða?', 'value' => 'Já'];
    return $fields;
}
add_filter('woocommerce_email_order_meta_fields', 'mos_exchange_slip_email_fields', 20, 3);

/**
 * Save the extra fields on the order being placed (the Store API reuses the session's pending order on a retry).
 * A field the shopper cleared or unticked is removed again (MU-03), so a retry never keeps an earlier kennitala or
 * gift-receipt flag; a field the request doesn't send is left as it is.
 * `skiptimidi` (what staff and live's Checkout Field Editor read) is set when any line carries an exchange slip; the
 * request's own `skiptimidi` is the whole-order tick of the earlier checkout form (a tab still open on it).
 */
function mos_checkout_fields_apply($order, $request): void {
    $data = $request['extensions']['mos'] ?? [];
    if (!is_array($data) || !$order instanceof WC_Order || !$request instanceof WP_REST_Request) {
        return;
    }
    $sent = mos_checkout_fields_sent($request);

    $national_id = preg_replace('/\D/', '', (string) ($data['kennitala'] ?? ''));
    if ($national_id !== '') {
        if (strlen($national_id) !== 10) {
            throw new RouteException('mos_invalid_kennitala', 'Kennitala á að vera 10 tölustafir.', 400);
        }
        $order->update_meta_data('_billing_ssn', $national_id);
    } elseif (array_key_exists('kennitala', $sent)) {
        $order->delete_meta_data('_billing_ssn');
    }

    if (!empty($data['skiptimidi']) || mos_exchange_slip_on_order($order)) {
        $order->update_meta_data('skiptimidi', '1');
    } elseif (array_key_exists('skiptimidi', $sent)) {
        $order->delete_meta_data('skiptimidi');
    }

    $attempt = $data['attempt'] ?? null;
    if (is_string($attempt) && preg_match(MOS_CHECKOUT_ATTEMPT_PATTERN, $attempt)) {
        $order->update_meta_data(MOS_CHECKOUT_ATTEMPT_META, $attempt);
    }
}
add_action('woocommerce_store_api_checkout_update_order_from_request', 'mos_checkout_fields_apply', 10, 2);

/**
 * `GET /wc/v3/orders?mos_attempt=<id>` (authenticated REST, read permission on orders): only the order that carries
 * this attempt id. A malformed id matches nothing. Every other orders request is untouched.
 */
function mos_checkout_attempt_query($args, $request) {
    if (!is_array($args) || !$request instanceof WP_REST_Request) {
        return $args;
    }
    $attempt = $request->get_param('mos_attempt');
    if ($attempt === null || $attempt === '') {
        return $args;
    }
    $value = is_string($attempt) && preg_match(MOS_CHECKOUT_ATTEMPT_PATTERN, $attempt) ? $attempt : '__no_such_attempt__';
    $meta_query = isset($args['meta_query']) && is_array($args['meta_query']) ? $args['meta_query'] : []; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
    $meta_query[] = ['key' => MOS_CHECKOUT_ATTEMPT_META, 'value' => $value, 'compare' => '='];
    $args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
    return $args;
}
add_filter('woocommerce_rest_orders_prepare_object_query', 'mos_checkout_attempt_query', 10, 2);
