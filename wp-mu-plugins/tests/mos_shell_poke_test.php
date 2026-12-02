<?php
/**
 * Unit test for the pure rules in ../mos-shell-poke.php (no WordPress needed).
 *
 * Run: php wp-mu-plugins/tests/mos_shell_poke_test.php   (exit code 0 = all pass)
 */

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');
function add_action(...$args): void { $GLOBALS['test_hooks'][(string) $args[0]][] = $args[1]; }
function has_action(...$args) { return false; }
/** Product permalinks for the purchase test: 12 and 7 are in the shop, 3 is a draft (no pretty address). */
function get_permalink($id) { return [12 => 'https://musikogsport.is/vara/treyja/', 7 => 'https://musikogsport.is/verslun/skor/vara-7/'][(int) $id] ?? 'https://musikogsport.is/?p=' . (int) $id; }
function wp_json_encode($v) { return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }

require __DIR__ . '/../mos-shell-poke.php';

$pass = 0;
$fail = 0;
function check(string $label, $got, $want): void {
    global $pass, $fail;
    if ($got === $want) { $pass++; return; }
    $fail++;
    printf("FAIL %s\n  want %s\n  got  %s\n", $label, json_encode($want), json_encode($got));
}

// Storefront paths are taken from the permalink's path.
check('product', mos_shell_poke_path('https://musikogsport.is/verslun/skor/vara-1/'), '/verslun/skor/vara-1/');
check('product with a query is the bare path', mos_shell_poke_path('https://musikogsport.is/vara/treyja/?x=1'), '/vara/treyja/');
check('icelandic slug', mos_shell_poke_path('https://musikogsport.is/verslun/íþróttir/þrúgu-æði/'), '/verslun/íþróttir/þrúgu-æði/');
check('home is not a product', mos_shell_poke_path('https://musikogsport.is/'), null);
check('karfa is not', mos_shell_poke_path('https://musikogsport.is/karfa/'), null);
check('traversal refused', mos_shell_poke_path('https://musikogsport.is/verslun/../karfa/'), null);
check('no trailing slash refused', mos_shell_poke_path('https://musikogsport.is/verslun/skor/vara-1'), null);
check('empty', mos_shell_poke_path(''), null);

// The body: de-duplicated, capped, and nothing at all when there is nothing to say.
check('nothing to say', mos_shell_poke_body([], [], false), null);
check('stale and listings', mos_shell_poke_body(['/verslun/a/'], [], true), '{"stale":["/verslun/a/"],"drop":[],"listings":true}');
check('dedupe', mos_shell_poke_body(['/vara/a/', '/vara/a/'], [], false), '{"stale":["/vara/a/"],"drop":[],"listings":false}');
check('drop', mos_shell_poke_body([], ['/vara/b/'], false), '{"stale":[],"drop":["/vara/b/"],"listings":false}');
$many = [];
for ($i = 0; $i < 80; $i++) { $many[] = "/vara/p$i/"; }
$decoded = json_decode((string) mos_shell_poke_body($many, [], false), true);
check('capped at 50', count($decoded['stale']), MOS_SHELL_POKE_MAX);

// Only a catalog editor's saves poke: WP-CLI, or a user who may edit products. A checkout's stock save is neither
// (a purchase pokes from the order's own hook instead, see 'bought' below).
check('editor', mos_shell_poke_is_editor(false, true), true);
check('wp-cli', mos_shell_poke_is_editor(true, false), true);
check('customer or guest', mos_shell_poke_is_editor(false, false), false);

// A bulk change past the cap is a "products" mark (with the key), or batches of 50 (without it). Never a silent cut.
$decoded = json_decode((string) mos_shell_poke_body($many, [], false), true);
check('bulk over the cap sends the products mark', $decoded['products'] ?? null, true);
check('a small poke has no products key (the storefront reads a missing key as false)', array_key_exists('products', json_decode((string) mos_shell_poke_body(['/vara/a/'], [], false), true)), false);
check('over the cap in drops, too', json_decode((string) mos_shell_poke_body([], $many, false), true)['products'] ?? null, true);
check('an explicit products mark alone is a poke', mos_shell_poke_body([], [], false, true), '{"stale":[],"drop":[],"listings":false,"products":true}');

$hundred = [];
for ($i = 0; $i < 120; $i++) { $hundred[] = "/vara/p$i/"; }
$batches = mos_shell_poke_bodies($hundred, [], true, false);
check('without the key: 120 paths are three batches of 50, 50, 20', array_map(fn ($b) => count(json_decode($b, true)['stale']), $batches), [50, 50, 20]);
check('without the key: listings only in the first batch', array_map(fn ($b) => json_decode($b, true)['listings'], $batches), [true, false, false]);
check('without the key: no products mark is ever sent', array_filter(array_map(fn ($b) => json_decode($b, true)['products'] ?? false, $batches)), []);
check('with the key: one body, the products mark for the overflow', count(mos_shell_poke_bodies($many, [], false, true)), 1);
check('with the key: the products mark for the overflow', json_decode(mos_shell_poke_bodies($many, [], false, true)[0], true)['products'] ?? null, true);
check('nothing to send, no body', mos_shell_poke_bodies([], [], false, false), []);
$huge = [];
for ($i = 0; $i < 1100; $i++) { $huge[] = "/vara/h$i/"; }
check('batches stop at 20 (the rest is logged, not sent)', count(mos_shell_poke_bodies($huge, [], false, false)), 20);

// A product that moved (new slug or category) drops the path it had; one that did not move drops nothing (review 7).
check('moved: the old path goes', mos_shell_poke_moved('/verslun/a/vara-1/', '/verslun/b/vara-1/'), ['/verslun/a/vara-1/']);
check('not moved: nothing', mos_shell_poke_moved('/verslun/a/vara-1/', '/verslun/a/vara-1/'), []);
check('unpublished: the new path is gone (null), the old one goes', mos_shell_poke_moved('/vara/x/', null), ['/vara/x/']);
check('nothing captured: nothing', mos_shell_poke_moved(null, '/vara/x/'), []);


// A path the storefront cannot take (over 200 characters) is skipped with a log line; the rest are still sent (review 6).
$long = '/verslun/' . str_repeat('a', 250) . '/';
check('an over-long path is not sent, the others are', json_decode((string) mos_shell_poke_body(['/vara/a/', $long], [], false), true)['stale'], ['/vara/a/']);
check('the cap counts characters, not bytes (an Icelandic slug of 150 characters is kept)', count(mos_shell_poke_fit(['/verslun/' . str_repeat('þ', 150) . '/'])), 1);
check('a keyed poke skips an over-long path too', json_decode(mos_shell_poke_bodies(['/vara/a/', $long], [], false, true)[0], true)['stale'], ['/vara/a/']);

// A scheduled save (WP-Cron: WooCommerce's sale start and end) pokes unless it changed only stock (review 7). Order
// stock saves are stock-only and never poke as saves; a checkout's request is neither an editor nor a scheduled save.
check('scheduled sale price change pokes', mos_shell_poke_is_editor(false, false, true, ['price', '_price']), true);
check('scheduled save with no tracked change still pokes', mos_shell_poke_is_editor(false, false, true, []), true);
check('scheduled stock-only change does not poke', mos_shell_poke_is_editor(false, false, true, ['stock_quantity', 'stock_status']), false);
check('a checkout (not scheduled, not an editor) does not poke, whatever changed', mos_shell_poke_is_editor(false, false, false, ['price']), false);
check('stock-only: one stock prop', mos_shell_poke_stock_only(['stock_quantity']), true);
check('stock-only: a price is not', mos_shell_poke_stock_only(['stock_quantity', 'price']), false);
check('stock-only: nothing is not', mos_shell_poke_stock_only([]), false);

// A purchase is not a save: the order's own hook names the products bought, and each one's page is refreshed once.
check('bought: each product once, in the order of the lines', mos_shell_poke_bought_ids([12, 7, 12, 7, 3]), [12, 7, 3]);
check('bought: a line with no product (a removed one is id 0) is left out', mos_shell_poke_bought_ids([0, 5, -1]), [5]);
check('bought: ids as WooCommerce may give them (numeric strings) are ints', mos_shell_poke_bought_ids(['9', 9]), [9]);
check('bought: an order with no product lines names nothing', mos_shell_poke_bought_ids([]), []);
$line = static fn (int $id) => new class($id) { public function __construct(private int $id) {} public function get_product_id() { return $this->id; } };
$order = static fn (array $ids) => new class(array_map($line, $ids)) { public function __construct(private array $items) {} public function get_items() { return $this->items; } };
$GLOBALS['mos_shell_poke'] = null;
mos_shell_poke_bought($order([12, 12, 7, 3]));
check('bought: each product page is queued stale once, a product with no shop address is left out, the listings are not marked',
    $GLOBALS['mos_shell_poke'], ['stale' => ['/vara/treyja/', '/verslun/skor/vara-7/'], 'drop' => [], 'listings' => false]);
$GLOBALS['mos_shell_poke'] = null;
mos_shell_poke_bought($order([3]));
check('bought: an order with no page to refresh queues nothing', $GLOBALS['mos_shell_poke'], null);
mos_shell_poke_bought(null);
check('bought: no order is nothing (and no error)', $GLOBALS['mos_shell_poke'], null);
check('bought: runs when an order takes its stock', in_array('mos_shell_poke_bought', $GLOBALS['test_hooks']['woocommerce_reduce_order_stock'] ?? [], true), true);
check('bought: runs when an order gives its stock back', in_array('mos_shell_poke_bought', $GLOBALS['test_hooks']['woocommerce_restore_order_stock'] ?? [], true), true);
$GLOBALS['mos_shell_poke'] = null;

// The pre-save capture is used once: whichever hook takes it first. A stale capture cannot reach a later hook (review 8).
$GLOBALS['mos_shell_poke_before'] = [7 => '/vara/a/'];
check('first take gives the captured path', mos_shell_poke_take_before(7), '/vara/a/');
check('the capture is gone after the take', mos_shell_poke_take_before(7), null);
mos_shell_poke_capture_props(9, ['price']);
check('captured props are taken once', mos_shell_poke_take_props(9), ['price']);
check('and then gone', mos_shell_poke_take_props(9), []);

// A product that becomes visible in the shop, or stops being visible, pokes whatever its old status was (review 30): a
// scheduled product going live (future to publish) is the case that sent nothing. Other changes poke nothing.
check('a scheduled product going live', mos_shell_poke_visibility_change('future', 'publish'), 'shown');
check('a draft published', mos_shell_poke_visibility_change('draft', 'publish'), 'shown');
check('a pending product published', mos_shell_poke_visibility_change('pending', 'publish'), 'shown');
check('a private product made public', mos_shell_poke_visibility_change('private', 'publish'), 'shown');
check('a product restored from the trash', mos_shell_poke_visibility_change('trash', 'publish'), 'shown');
check('a new product published at once', mos_shell_poke_visibility_change('auto-draft', 'publish'), 'shown');
check('a new product published at once (new)', mos_shell_poke_visibility_change('new', 'publish'), 'shown');
check('a published product unpublished to a draft', mos_shell_poke_visibility_change('publish', 'draft'), 'hidden');
check('a published product scheduled again', mos_shell_poke_visibility_change('publish', 'future'), 'hidden');
check('a published product made pending', mos_shell_poke_visibility_change('publish', 'pending'), 'hidden');
check('a published product made private', mos_shell_poke_visibility_change('publish', 'private'), 'hidden');
check('a published product trashed', mos_shell_poke_visibility_change('publish', 'trash'), 'hidden');
check('publish to publish is no change', mos_shell_poke_visibility_change('publish', 'publish'), null);
check('draft to pending: not visible either way', mos_shell_poke_visibility_change('draft', 'pending'), null);
check('a draft scheduled: not visible yet', mos_shell_poke_visibility_change('draft', 'future'), null);
check('a trashed draft restored as a draft', mos_shell_poke_visibility_change('trash', 'draft'), null);

// The queue keeps each path once, so a change that WooCommerce's save hooks send too is one entry in the request.
$q = mos_shell_poke_merge(['stale' => [], 'drop' => [], 'listings' => false], ['/vara/a/'], [], true);
$q = mos_shell_poke_merge($q, ['/vara/a/'], [], true);
check('the same product queued twice is one path', $q, ['stale' => ['/vara/a/'], 'drop' => [], 'listings' => true]);
$q = mos_shell_poke_merge($q, [], ['/vara/b/', '/vara/b/'], false);
check('drops are kept once too, and the listings mark stays', $q, ['stale' => ['/vara/a/'], 'drop' => ['/vara/b/'], 'listings' => true]);
check('an empty queue takes its first paths', mos_shell_poke_merge([], ['/vara/c/'], [], false), ['stale' => ['/vara/c/'], 'drop' => [], 'listings' => false]);

// A 429 that applied part of a poke names the paths it left out: only those are sent again, in the same lists.
check('untaken paths of a 429 body', mos_shell_poke_untaken('{"message":"x","untaken":["/vara/a/","/vara/b/"]}'), ['/vara/a/', '/vara/b/']);
check('a 429 with no untaken list names none', mos_shell_poke_untaken('{"message":"x"}'), []);
check('a 429 body that is not JSON names none', mos_shell_poke_untaken('Too many'), []);
check('untaken entries that are not paths are dropped', mos_shell_poke_untaken('{"untaken":["/vara/a/",3,""]}'), ['/vara/a/']);
$sent = '{"stale":["/vara/a/","/vara/b/"],"drop":["/vara/c/"],"listings":true}';
check('resend only the untaken stale path, no listings mark', mos_shell_poke_resend_body($sent, ['/vara/b/']), '{"stale":["/vara/b/"],"drop":[],"listings":false}');
check('resend keeps an untaken drop', mos_shell_poke_resend_body($sent, ['/vara/c/']), '{"stale":[],"drop":["/vara/c/"],"listings":false}');
check('nothing untaken: nothing to resend', mos_shell_poke_resend_body($sent, []), null);
check('untaken paths not in the poke: nothing to resend', mos_shell_poke_resend_body($sent, ['/vara/z/']), null);
check('Retry-After is used', mos_shell_poke_retry_after('30'), 30);
check('no Retry-After waits 60 s', mos_shell_poke_retry_after(null), 60);
check('a long Retry-After is capped at 60 s', mos_shell_poke_retry_after('3600'), 60);
check('a junk Retry-After waits 60 s', mos_shell_poke_retry_after('soon'), 60);

// The waiting resend bodies: oldest first, cut at the byte cap, junk left out.
check('resend queue: waiting bodies stay first, new ones follow', mos_shell_poke_resend_queue(['aa'], ['bb', 'cc'], 100), ['aa', 'bb', 'cc']);
check('resend queue: nothing is added past the byte cap', mos_shell_poke_resend_queue(['aaaa'], ['bbbb', 'cc'], 8), ['aaaa', 'bbbb']);
check('resend queue: a body that alone is over the cap is left out', mos_shell_poke_resend_queue([], ['aaaaaaaaaa'], 8), []);
check('resend queue: entries that are not bodies are dropped', mos_shell_poke_resend_queue(['aa', 3, '', null], ['bb'], 100), ['aa', 'bb']);
check('resend queue: the same body is kept once', mos_shell_poke_resend_queue(['aa'], ['aa', 'bb'], 100), ['aa', 'bb']);

// A poke queued after the shutdown flush already ran (a fill or a save at the very end of the request) is not lost:
// one late flush is registered for it, once, and the number of late flushes is capped so no loop is possible.
check('nothing flushed yet: no late flush (the shutdown flush will send it)', mos_shell_poke_late_due(false, false, 0), false);
check('flushed, nothing pending: a late flush is due', mos_shell_poke_late_due(true, false, 0), true);
check('flushed and a late flush is already pending: no second one', mos_shell_poke_late_due(true, true, 1), false);
check('the late flushes are capped (no loop)', mos_shell_poke_late_due(true, false, MOS_SHELL_POKE_LATE_MAX), false);
check('one below the cap still gets one', mos_shell_poke_late_due(true, false, MOS_SHELL_POKE_LATE_MAX - 1), true);
// A poke queued while 'shutdown' is already running past the flush's priority (from a callback that runs after it, in a
// request where nothing was queued before) would register a flush WordPress never runs: that is "missed", and late too.
check('not in shutdown: the flush hook will run', mos_shell_poke_flush_missed(null, false), false);
check('shutdown, before the flush priority: the hook will run', mos_shell_poke_flush_missed(MOS_SHELL_POKE_FLUSH_PRIORITY - 1, false), false);
check('shutdown, past the flush priority, no flush registered: missed', mos_shell_poke_flush_missed(PHP_INT_MAX, false), true);
check('shutdown, at the flush priority, no flush registered: missed', mos_shell_poke_flush_missed(MOS_SHELL_POKE_FLUSH_PRIORITY, false), true);
check('shutdown, at the flush priority, flush registered and still to run: not missed', mos_shell_poke_flush_missed(MOS_SHELL_POKE_FLUSH_PRIORITY, true), false);

printf("%d passed, %d failed\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
