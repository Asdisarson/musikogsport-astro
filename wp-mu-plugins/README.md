# WordPress mu-plugins (backend dependency of this storefront)

These files are **not loaded from here** — they are the version-tracked source of
WordPress must-use plugins this headless storefront depends on. The live copy must
live at `app/public/wp-content/mu-plugins/` (outside this repo).

- **mos-posturinn-droppoints.php** — public read-only REST endpoint
  `GET /wp-json/mos/v1/droppoints?postcode=&type=postbox|parcelpoint` that lists
  Pósturinn parcel lockers / post offices for a postcode (via the plugin's
  `POSTIS_API`). The storefront's `/api/posturinn/droppoints` proxy + the cart/checkout
  parcel-locker selector require it. If WP runs without it, the locker list is empty.
- **mos-shipping-abroad.php** — public read-only `GET /wp-json/mos/v1/countries`: the countries WooCommerce sells
  to (`billing`) and ships to (`shipping`), each with its Icelandic name, whether a postcode and a state are
  `required`, `optional` or `hidden` there, and its states. The storefront's checkout, cart calculator and account
  address form build their country choice from it (lib/countries.ts, lib/addressRules.ts); without the plugin they
  offer Iceland alone. It also keeps the VAT-included price for buyers abroad
  (`woocommerce_adjust_non_base_location_prices` off). Shipping prices are not its business: WooCommerce zones and
  the Pósturinn plugin set them. See DEPLOY.md, "Shipping abroad".
- **headless-bridge.php** — payment/return glue: keeps WC's order-received return URL on
  live's `/gera-upp/order-received/<id>/` (the key is dropped from Straumur returns, which could otherwise
  name any order; the thank-you page reads it from its checkout cookie) and routes every Straumur
  failure/cancel return to `/gera-upp/?straumurStatus=failed` (wp_redirect filter scoped to the
  `wc-api=straumur` request — without it a declined card strands the shopper on a raw WP
  order-pay page). Known limitation, documented in the file and deliberately not patched: the Straumur plugin
  saves the return URL's `checkoutReference` on the order without checking that the session belongs to it.
- **mos-checkout-fields.php** — live's extra checkout fields for the headless checkout: Kennitala and
  "Viltu skiptimiða?" arrive as Store API `extensions.mos` and are saved as `_billing_ssn` / `skiptimidi`
  (the keys live's Checkout Field Editor uses). A kennitala that isn't 10 digits is rejected (400).
  - **Exchange slip ("skiptimiði") per product line** (1.2.0, 1.3.0): the shopper ticks "Skiptimiði" on a line in the cart
    (`/karfa/`) or in the checkout review. The tick is kept on the cart line in the WooCommerce session
    (`mos_exchange_slip`; the storefront posts `{ key, wanted }` to the Store API's `cart/extensions` route, namespace
    `mos-exchange-slip`) and each cart line reports `extensions.mos.exchange_slip` / `exchange_slip_allowed`.
    A sale product gets none ("Ekki er settur skiptimiði á útsöluvörur"): the storefront shows no tick on it (and no
    note), the server refuses one, and a line whose product
    went on sale after the tick loses it. At checkout the tick becomes order-line meta `mos_exchange_slip`, shown as
    "Skiptimiði: Já" under the product on the order screen, in the order emails and on the customer's order view.
    The order's `skiptimidi` meta is set whenever a line carries one, so what staff read today still works. The
    whole-order "Viltu skiptimiða?" checkbox is gone from the storefront; a request that still sends
    `skiptimidi: true` (a tab open on the earlier form) is honoured.
    An order with the mark also reads "Viltu skiptimiða? Já" under the billing address on wp-admin's order screen and
    in the order emails (1.3.0), as it did with live's Checkout Field Editor; when another plugin already prints a
    skiptimiði line in the email, ours is left out.
    Test: `wp eval-file tests/mos_checkout_fields_wp_test.php` (in-memory products, cart lines and orders; nothing saved).
- **mos-staff-flag.php** — tells the storefront's admin bar that the browser is signed in to wp-admin as
  staff: a non-secret `mos_staff=1` cookie on the host the shop and WordPress share, for accounts that may
  edit products, removed on sign-out. Without it the bar shows only after the storefront's own login.
  Tests: `php tests/mos_staff_flag_test.php` (the cookie-domain rule).
- **headless-bridge-local.php** — Local-dev-only shim: rewrites redirect hosts to
  the astro dev server (`http://localhost:10026`, Local's headless add-on port)
  and pins HTTPS for WC REST Basic Auth over HTTP. It does nothing unless `wp_get_environment_type()` is
  `local` (`WP_ENVIRONMENT_TYPE` in `wp-config.php`; Local sets it), but still: do NOT deploy it to production.
- **mos-headless-api.php** — the storefront's public API:
  - `GET /wp-json/mos/v1/menu/location/<primary|topbar|footer>` and `GET …/menu/<id>`:
    nested menu trees with storefront-relative paths. It registers those three menu locations,
    so editors assign menus under Appearance → Menus. The menus are the owner's to edit there: the editor also
    offers Félag/Lið and Íþrótt (WooCommerce registers attributes without a menu box), and an item picked from
    those links to the shop's filter (`/verslun/?team=<slug>`, `?ithrott=<slug>`), since the storefront has no page
    per term; categories and brands keep their own pages. Those four boxes are never among a user's hidden ones.
    A menu save, a deleted menu or a menu moved into another location pokes the storefront once when the request
    ends (`/api/content-refresh`, as a Forsíða save does), so the header shows it within seconds (a stored page is served once more while it is rendered again, as after a
    Forsíða save). An item removed outside the menu screen (WP-CLI, the customizer) is covered too
    (`before_delete_post`). Test: `wp eval-file tests/mos_menu_edit_wp_test.php` (writes one menu of its own and deletes it).
  - `GET /wp-json/mos/v1/front-page`: the homepage and site chrome, from the ACF
    "Forsíða" fields on the static front page (campaign bar, hero product slides, two product
    rows, eight banners, footer) plus `shipping_bar`: Goya's free-shipping progress bar settings,
    read from the `theme_mods_goya-child` option (goal, messages, colour, mini-cart/cart locations).
  - `GET /wp-json/mos/v1/page/<slug>`: the raw content of a published, non-password page (the storefront parses
    the WPBakery shortcodes itself; `src/lib/wp.ts`). `modified` is ISO 8601 with its offset.
  - Store API `mos_and_cat=<ids>` on `wc/store/v1/products` and `…/collection-data`: a second, independent
    `product_cat` clause (OR within its ids, AND with every other filter), for live's `?kyn=` filter. At most 20 ids;
    it ends with the request.
  - `POST /wp-json/mos/v1/contact`: the contact form (live's "Contact Me"), stored as a private
    `mos_contact` post and emailed to the site admin. At most 5 per IP and sender per 15 minutes, 30 per IP per
    clock hour and 60 per clock hour store-wide; the storefront limits each visitor first (WordPress sees only the
    storefront's address, so its visitors share the per-IP cap). The mail's Reply-To is the sender's address,
    with a name cleaned of commas, quotes and brackets.
  - No public user enumeration (user slugs are login names): `/wp/v2/users` and `/wp/v2/users/<id>` are
    removed for anyone who can't edit posts (404), `?author=<id>` and `/author/<slug>/` are 404 for them,
    oEmbed answers carry no author, and feed items name the shop as the author. `/wp/v2/users/me` (the
    storefront's identity check) and the block editor's author picker keep working.
  - Menu and ACF links leave WordPress only as http(s), mailto, tel or relative URLs (any other scheme
    becomes `#`); the storefront filters them again (`src/lib/safeUrl.ts`).
  - It also makes product permalinks follow the Yoast primary category (priority 20, after free
    Yoast's legacy-ordering filter), matching live's `/verslun/<cat path>/<slug>/` URLs.
- **mos-headless-mode.php** — redirects WP front-end page requests to the storefront at the same
  path (`MOS_STOREFRONT_URL`, else `MOS_DEV_ASTRO_URL`; 302 unless
  `MOS_HEADLESS_REDIRECT_STATUS`). It runs at template_redirect priority 5: after the bridge's
  straumurStatus routing (0–1), before WooCommerce's own redirects (10), so query strings survive. wp-admin, REST, wc-api, wp-login, cron, feeds, previews,
  uploads and WooCommerce's order-pay page (emailed "pay for this order" links) are not redirected. It
  does nothing when neither constant is defined.
- **mos-shell-poke.php** — tells the storefront's rendered-page store (app-astro `src/lib/shellStore.ts`) when a
  catalog editor saves a product or takes one out of sale. A saved product's page and the listings are marked stale
  (still served while they refresh); a removed product's stored page is dropped. Queued per request and sent once at
  the end of the request (after `fastcgi_finish_request`), like `mos-size-index.php`, to
  `mos_headless_target_base() . '/api/shell-refresh'`. A product's old address is dropped when it moves (new slug or
  category) or leaves the shop (the path is taken before WordPress writes the change). More than 50 changed paths are sent
  in batches of 50 (at most 20 POSTs); with the key the overflow is the bulk "every product" mark. Optional secret: define `MOS_SHELL_POKE_KEY` in `wp-config.php` and
  set the same value as `MOS_SHELL_POKE_KEY` on the storefront (sent as `X-Mos-Shell-Key`); without it the storefront
  accepts only product and category paths of one strict shape, and bounds the route by a budget of path actions
  (DEPLOY.md, Rate limits; set the key in production). A refused or failed poke is logged to the PHP error log.
  The poke is flushed on `shutdown` at `MOS_SHELL_POKE_FLUSH_PRIORITY` (PHP_INT_MAX - 2): after the catalog fill, so
  it names the product as filled, and before the size index. A poke queued after that flush has run (or after its
  priority has passed) is sent by one late flush on PHP's own shutdown list (at most 5 per request). Products the
  catalog plugin filled without a WooCommerce save are queued from its `mos_clean_filled` action. A purchase is
  queued from the order's own hooks (`woocommerce_reduce_order_stock`, and `woocommerce_restore_order_stock` for a
  cancelled or failed order; a refund's restock runs neither): the page of each product in the order is marked stale, the listings are not.
  A term of a product taxonomy (`product_cat`, `product_brand`, `product_tag`, `pa_*`) that is edited or deleted sends the
  listings, "every product" and "every page" marks (`edited_term`, `delete_term`); a new one (`created_term`) the listings
  mark. An ordinary page saved while published, published or taken down sends the "every page" mark
  (`transition_post_status`). A poke answered with nothing, a 5xx or a 429 that names no paths is kept
  (`mos_shell_poke_resend_queue`) and sent once more by the `mos_shell_poke_resend` cron event.
  Who counts as an editor: a user who may edit products, WP-CLI, and a scheduled save (WP-Cron, or the Action Scheduler
  actions that start and end a WooCommerce sale) unless it changed only stock. A stock-only save sends nothing as a save (a purchase is announced by the order's hooks, above). A product that goes live or leaves the shop by its status alone (a scheduled
product going live, a draft or pending one published, a published one moved to another status) pokes too, whatever its
old status was. The storefront answers a poke it cannot fully apply with 429 and the list of paths it left out (`untaken`);
this plugin sends exactly those paths once more, alone (no listings or products mark), in a single WP-Cron event after
min(60 s, Retry-After): never a wait inside the request, so no PHP worker sleeps. The waiting pokes are kept in the option
`mos_shell_poke_resend_queue` (not autoloaded, at most 32 KB; pokes past that are logged and not sent again). If that
resend also fails, the failure is logged and those pages stay as they were until their lifetime ends. A path over 200 characters is
  logged and left out; the rest of the poke is sent. A product's pre-save path and changed props are taken once per
  save, so nothing is carried into a later hook of the same request.
  Tests: `php tests/mos_shell_poke_test.php` (path rule, body, bulk mark, moved path, editor guard, scheduled saves,
  path cap, one-time captures, visibility changes). **Deploy by hand:** copy the file to
  `app/public/wp-content/mu-plugins/` (this repo is not loaded from here), and copy it again after each change: the live
  copy must match this one.
- **mos-shell-admin.php** — the "Síðugeymsla" subpage under Stillingar (capability: edit pages; run now and clear
  need administrators): an overview of the storefront's rendered-page store (on or off, pages kept, disk use, build,
  freshness), the nightly rebuild card (next run, last run with its tally and duration, progress while it runs, recent
  failures) and these actions: run now (with that run's pages at a time, pause and "Myndir líka", none of them saved),
  stop, rebuild one page (a URL or a path), clear the store and clear the photos (each with a confirm box). A clear
  that leaves page files behind shows a warning, not success; while a clear goes, run and clear are refused and the
  page says so, and the page reloads while a run or a clear goes. It reads and drives the storefront's
  `/api/shell-admin` with the shared key `MOS_SHELL_POKE_KEY` (define it in `wp-config.php`, the same value as on the
  storefront) and `mos_headless_target_base()` (`MOS_STOREFRONT_URL`). Without the key, or when the storefront does
  not answer or answers 403, the page explains what to set instead. Everything the storefront sends is checked before
  it is shown and escaped. The page reloads every 15 seconds only while a run is going. The photo card "Myndir" shows
  the photos the storefront keeps (files, disk use and folder; while a run prepares photos, that run's converted, kept
  and failed counts) and clears them with "Tæma myndir" (administrators only). A storefront that predates photos gets
  one line in place of the photo controls. The card "Stillingar næturkeyrslu" saves the nightly settings (on or off,
  time, pages at a time, pause in milliseconds, catch-up, photos) in the option `mos_shell_settings` (autoload off;
  administrators only, others see the values read-only) and sends them to the storefront at once; "Nota sjálfgefin
  gildi" removes the option and the storefront's copy. The page checks on each fresh status read that the storefront
  holds the saved copy, and re-sends it when it does not (at most once per read, and not again within a minute of a
  failed push), then says so. Any page viewer can trigger that re-send, because it only repeats the administrator's
  saved option. The overview shows the last run's time per page and pages per minute, and the list of the last seven
  runs. Tests: `php tests/mos_shell_admin_test.php` (sizes, durations, the path rule, the status narrowing, outcomes
  and notices, the run's choices, the photo block and the settings sent to an older storefront). Endpoint contract:
  DEPLOY.md, "Admin endpoint".
- **mos-search.php** — the product search behind the storefront's `/?s=` page and the live results in its search
  sheet. It swaps the search clause of the Store API's `search` (and WordPress's `s`) for its own: every word has to
  match, in the title, the SKU or a term name (category, brand, tag, attribute); words match by their stem
  (peysa / peysur), a misspelt word becomes the nearest word the shop has (addidas → adidas), and when no product
  has all the words those with any are shown. The index lives in the transient `mos_search_index_v1` (twelve
  hours; dropped when a product or a term is saved). Tests: `tests/mos_search_test.php` (pure) and
  `tests/mos_search_wp_test.php` (against the site's catalogue).
- **mos-account-api.php** — `POST /wp-json/mos/v1/account/lost-password` and `…/reset-password`
  for the headless `/min-sida/` area (generic responses). Per-visitor limits live in the storefront,
  because WordPress only sees the storefront server's address; the WP-side limit (60 per 15 min) is a
  store-wide safety net. The reset email is WooCommerce's own. `POST …/account/from-order {order_id, order_key}` is the
  checkout's "Stofna aðgang" box: it makes an account on a fresh guest order's e-mail, puts the order on it and
  mails a link to choose a password (an e-mail that already has an account is left alone, same answer). Sign-in itself uses the
  jwt-authentication-for-wp-rest-api plugin (`jwt-auth/v1/token`); the token lives only in the
  storefront's httpOnly `mos_auth` cookie. `POST …/account/logout` (Bearer) puts that token on a denylist
  until it expires, and tokens carry a keyed fingerprint of the stored password hash, so a password
  change or reset (even to the same password), a direct database reset or a rotated auth salt refuses
  every older token; WordPress's login-time rehash carries sessions over (one-step alias). After a direct
  database reset on a host with a persistent object cache, flush the user's cache entry. Checked in `determine_current_user` after the plugin, reading the token
  exactly as the plugin does (fail closed). Consumer-key REST calls are unaffected.

- **mos-size-index.php** — a derived, read-only size index for the size filter: a hidden taxonomy `mos_size`
  (no UI, not public, not in REST) built from the local "Stærðir"-style attributes (every misspelling: stærðir,
  STærðir, Stæðir, Stærð) and the global `pa_staerdir`/`pa_skostaerdir`, with the spellings normalised
  ("38 2/3" = "382/3", "38,5" = "38.5"; the rules are documented in the file). A product gets a size only while
  that size is available (a published variation with it is in stock or on backorder; simple products: the
  product is). Product data is never written: only the taxonomy's terms and relationships.
  - Store API: `mos_size=<slug,slug>` on `wc/store/v1/products` and `…/products/collection-data` (OR within the
    sizes, AND with every other filter, incl. `mos_and_cat`); `mos_size_counts=1` on collection-data adds
    `mos_size_counts: [{slug, label, group, sort, count}]` (group `shoe|letter|kids|other`), counted for the
    current filters without the size filter itself, sorted by group then size; selected sizes stay listed.
    `mos_extra_counts=1` adds `mos_extra_counts: {price: [n…], on_sale: n|null}`: products per
    `mos_price_ranges=min:max,…` range (inclusive, minor units, either side open; it replaces the request's own
    price filter) and, with `mos_sale_count=1`, on sale — within every other filter, as one collection-data
    request each would count them. The storefront's price presets and Útsala use it (one request instead of five)
    and fall back to one request each when the field is missing (plugin not deployed).
  - Woo internals it calls on the request path (FilterDataProvider, ProductQueryFilters) are checked first and
    wrapped: a failure is logged (`mos-size-index: … failed: …`) and the response goes out without the field.
  - `GET /wp-json/mos/v1/sizes`: `{sizes: [{slug, label, group, sort, count}]}`, every size with products (10 min cache).
  - Sync: product/variation saves and stock-status changes (incl. order stock reduction) recompute that product,
    200 at a time: before the response of a REST product write (`wc/v3/products…`, variations, batch), otherwise
    at the very end of shutdown, after the response is sent (`fastcgi_finish_request`).
  - WP-CLI: `wp mos-size reindex [--batch=200] [--dry-run] [--unmapped=40]` (backfill; prints per-group counts
    and unmapped raw values) and `wp mos-size purge`.
  - **Production (the owner's step):** upload it to `wp-content/mu-plugins/`, then run `wp mos-size reindex`
    (a few seconds; rerunnable). Until the reindex runs, size filters match nothing.
    Run it again after uploading a copy whose normaliser changed (2026-11: "22/23" is the pair 22/23, no longer
    the typo "22 2/3"), so existing products are re-read.
  - **No WP-CLI on the host (Plesk):** `php bin/mos-cli.php mos-size reindex` (Scheduled Tasks → "Run a PHP script"
    → Run Now; `--dry-run` writes nothing). `bin/mos-cli.php` runs these `mos-*` commands this way: `mos-clean`, `mos-nav`, `mos-names`, `mos-size` (not `mos-instagram`), with the commands'
    own code, and logs to `<home>/mos-cli-logs/`. From a root shell run it as the site's system user with the
    site's PHP (`sudo -u <site user> /opt/plesk/php/<version>/bin/php -c <the site's php.ini> -d memory_limit=1G
    bin/mos-cli.php <command> --wp=<WordPress folder>`). Plesk WP Toolkit's own `wp-cli` does not load WooCommerce,
    so `mos-clean` fails there ("undefined function wc_get_product"). A run of minutes belongs under `nohup … &`:
    the browser terminal's connection drops. `bin/mos-size-reindex.php` is the older single-purpose runner.
  - **Uninstall:** `wp mos-size purge` *while the file is still installed* (deletes the terms and their
    relationships), then delete the file. Nothing else to clean up.
  - Tests: `php tests/mos_size_normalise_test.php` (normaliser), `php tests/mos_size_helpers_test.php` (guards,
    sync routes and chunks, price-range parser), `python3 tests/store_api_size_test.py` and
    `python3 tests/store_api_extra_counts_test.py` (Store API, against the local site after a reindex), and
    `wp eval-file tests/mos_size_guard_wp_test.php` (a failing Woo internal leaves the response intact).

- **mos-catalog-clean.php** — catalog data hygiene and gap-filling for the filters. Unlike the size index it
  WRITES product data, always into WooCommerce's own fields (so every value can be corrected in wp-admin):
  - Term hygiene (a rule table at the top of the file): merges duplicate/typo terms (Keflavik → Keflavík,
    Totttenham → Tottenham, …), tidies names, moves sports filed under Félag/Lið to Íþrótt, deletes empty colour terms.
    A product whose attribute is used for variations is skipped and listed (merging it would break the variations).
  - Gap filling, only where a product has no value: brand (`product_brand`) from `pa_vorumerki` or the start of the
    name (missing brand terms are created); gender (the Karlar/Konur/Börn categories under "Kyn") from
    `pa_kyn`/`pa_aldur` or name words (adult Unisex = Karlar + Konur); sport (`pa_ithrott`) from the categories, then
    name words; colour (`pa_litur`) from the first colour the name names (none for "nokkrir litir"). A value is set
    only when exactly one rule matches; conflicts are listed and left empty. Inferred attributes are hidden on the
    product page and never used for variations. Writes go through `WC_Product::save()` so the attribute lookup
    table the Store API filters on stays in step.
  - Also from the name (2026-11-20), by the same "only when empty, only when the name says exactly one" rule:
    - the team (`pa_felag-lid`): every team term is known by its own name and slug, anywhere in the name; on top of
      that `mos_clean_team_rules()` has aliases (the federations HSÍ / KSÍ / KKÍ are Ísland; English country names;
      "Man Utd"), teams never read from a name (Messi, Euro24, …) and deny words (a "Chelsea" boot is not the club).
      A new team created in wp-admin is known from then on; the fill never creates a team.
    - a brand named anywhere in the name ("HSÍ ADIDAS HANDBOLTATREYJA"), when the name does not start with one;
      brands that are ordinary words (Head, Select) only count at the start.
    - the garment, as a product-type category (`mos_clean_garment_rules()`: "…treyja" → Bolir, "…peysa" → Peysur,
      "gervigrasskór" → Fótboltaskór, …), only for a product filed under no product-type category yet
      (`mos_clean_garment_type_slugs()`: theme categories like Liðafatnaður or Hlaup do not count, so team kit filed
      only there gets its garment; a product staff filed under Peysur keeps that). English describing words (tight,
      long-sleeve, pants, jersey) count only when the name has no proper garment word. "Top" on its own files
      nothing: staff file a top as a bolur and as a peysa about equally (the old "top is a bolur" agreed with them
      on 67% of the production catalog). A tank, cropped, sleeveless or short-/long-sleeve top is a bolur, a drill
      top is a peysa, and a zip ("1/4-Zip", "Half Zip", "HZ") makes a top or shirt a peysa. The sport then follows
      from the garment in the same pass (football shoes → Fótbolti). A jacket and a vest are outerwear
      (Yfirhafnir; the owner's decisions, 2026-11-20), except a "hlaupavesti" (a drink pack as often as a garment)
      and an "æfingavesti" (a bib): a name with one gets no garment at all. A galli is filed two ways by staff, so
      a describing word beside one decides nothing. A product filed under
      a product-type category (or Skór) no longer belongs in the default category ("Óflokkað"): the fill takes it
      off when it sets the garment, and `apply` takes it off every product already filed that way
      (`mos_clean_drop_default_category`; the preview counts them). Nothing else is ever removed, and only
      categories that already exist are used.
  - New and edited products: the same gap-filling runs at the end of the request (fills empty fields only; a value
    set by hand is never replaced). Each product remembers which fields the plugin filled (`_mos_clean_filled`), and
    those are never filled again: clearing a wrong inferred value in wp-admin sticks. These save-time fills are not
    in any journal. The hook runs only for catalog editors (wp-admin, REST, WP-CLI), never for a checkout's stock
    save or any other visitor request.
  - The preview also lists, product by product, every team, garment and brand it would set (`--samples=all` lists
    every conflict too), the "suspects" (a product filed under another team or brand than its name says, or carrying
    three or more teams none of which the name mentions: reported for a person, never changed), and published
    products with no primary category whose address may change with the new category.
  - WP-CLI: `wp mos-clean preview` (writes nothing; lists every change, conflicts and coverage), `wp mos-clean apply`
    (one run is enough; writes `uploads/mos-clean/journal-<time>-<random>.json`; the folder's `.htaccess` deny does nothing where nginx serves `/wp-content/uploads/` itself, as on production: move the journal out of the web root after the run), `wp mos-clean restore <journal>` (undoes that
    run: puts back the products' categories, brands and attributes, re-creates deleted terms, reverts renames, removes
    created terms; restore several journals newest first; fills made later by the save hook are not undone). Local run 2026-10-29, published products: brand 86.4 → 93.1%,
    gender 62.6 → 93.2%, sport 8.7 → 37.0%, colour 1.5 → 39.4%. Local run 2026-11-20 (team, garment, brand anywhere;
    3782 products of every status): garment 424 products (70 published), team 76, brand 12, sport 13; published
    coverage team 14.0 → 15.9%, product-type category 96.2 → 98.4%; then the HSÍ → Ísland merge (8 products).
    Production run 2026-11-20 (4,423 products): 468 products in the journal: team 168, garment 318, brand 10, sport 7,
    4 out of the default category, HSÍ → Ísland 7 products; published product-type coverage 96.1 → 98.1%. The
    production preview found what the local copy could not: a team term `brasilia` there matched Nike's Brasilia
    bags (a deny rule since), so read the preview on the catalog the run is for.
  - Category tidy-up (`mos_clean_category_ops()`, same preview/apply/restore): merges, category → attribute term
    (clubs → `pa_felag-lid`, the Íþrótt tree → `pa_ithrott`), category → brand, reparent, rename, delete empty (never
    the default category). A product the op would leave with no category besides Kyn/sale gets the op's fallback.
    The journal records deleted categories' parents and reparents, so restore rebuilds the tree. Storefront 301s for
    removed URLs: `MOVED_CATEGORIES` in `src/lib/paths.ts` (keep in step). A merged team whose `?team=` links are
    worth keeping (HSÍ → Ísland) is listed in `MOVED_TEAMS` there too; a storefront test reads this file's merge rows
    and fails when the two are out of step.
  - End of the request: the fill runs on `shutdown` at `MOS_CLEAN_FLUSH_PRIORITY` (PHP_INT_MAX - 3), before the
    storefront poke (- 2) and the size index (PHP_INT_MAX), and announces the products it filled with
    `do_action('mos_clean_filled', $ids)` (a brand-only fill saves nothing through WooCommerce, so nothing else
    would tell the storefront).
  - Tests: `php tests/mos_clean_rules_test.php` (the pure rules), `python3 tests/store_api_colour_test.py` and
    `python3 tests/store_api_team_test.py <wp url>` (after an apply: the filter's counts match the filtered
    listings, and the groups combine), and against the local site with `wp eval-file`:
    `tests/mos_clean_fill_wp_test.php` (previews only), `tests/mos_clean_poke_wp_test.php` (the end-of-request
    order; nothing is sent) and `tests/mos_clean_write_wp_test.php` (the write path, a merge and `restore`, on
    products and teams it creates and deletes itself).
- **mos-product-names.php** — tidies product names a little: words typed in capitals become ordinary case
  ("NIKE PRO WARM TIGHT MENS" → "Nike Pro Warm Tight Mens"), extra spaces go, and a brand or audience word said a
  second time goes. It WRITES `post_title` and nothing else:
  - **Never the SKU, never an existing link.** A product that has a slug keeps it. One that has none yet (a draft)
    is given its slug from the name as it was typed only when the tidied name would give another (a repeated word
    went); otherwise it gets its slug at publication like any draft, and that slug is the same either way.
  - **Sizes follow.** A variation's own title starts with its product's name; a renamed product's variations get
    the new start, as WooCommerce does when a product is renamed in wp-admin (`restore` puts them back too).
  - **What stays as typed:** everything with a digit (2025, 25/26, EURO24, F50: years never change), abbreviations
    without a vowel (FC, GTX, KVK), the lists `MOS_NAMES_KEEP` (UEFA, HSÍ, BOA, …) and `MOS_NAMES_CAPS_BRANDS` (SKLZ,
    HOKA), maker's colour groups (`FTWWHT/SOLRED/LUCBLU`: one unknown part keeps the whole group), words already in
    ordinary case, and a name of one word (a bare article code). Spelling is never corrected.
  - **How it knows a word from a code:** an all-caps word is cased when the shop already writes it in ordinary case
    in some product name (the vocabulary, read from all titles and cached 12 hours), when it has an Icelandic
    letter, is in `MOS_NAMES_WORDS`, or is five letters or more and reads like a word. A short word it cannot place
    stays in capitals (PIKO, LILO): add it to `MOS_NAMES_WORDS` or `MOS_NAMES_KEEP` to settle it.
  - **New products:** tidied once, the first time a catalog editor saves them with a name; the product is then
    marked (`_mos_name_tidied`) and a name staff type later stands, capitals included. This is off until
    `wp mos-names apply` or `wp mos-names mark` has marked the existing catalog (option `mos_names_live`).
  - **WP-CLI:** `wp mos-names preview` (writes nothing; id, status, old, new), `wp mos-names apply` (writes, with a
    journal in `uploads/mos-names/`), `wp mos-names restore <journal>` (puts the old names back; a name changed since
    is left alone and reported), `wp mos-names mark` (changes no name, switches the new-product tidying on).
    The storefront is not told by a bulk `apply`: `curl -X POST https://<storefront>/api/content-refresh` afterwards.
  - Local run 2026-11-20: 1,376 of 3,782 names changed (1,310 capitals, 50 spaces, 15 repeats, 1 Dri-FIT) and the
    6,239 variation titles under them; two drafts without a slug got one from their old name; no SKU and no
    existing slug changed. Production run 2026-11-20: 1,804 of 4,423 names and the variation titles under them
    (10,281 titles in all, 12 minutes), 4,623 products marked (the 4,423 plus the 200 in the bin); checked against the dump taken before it: no SKU,
    no status and no existing slug changed (two drafts without a slug got one).
  - The journal folder gets a deny-all `.htaccess`, which nginx ignores where it serves `/wp-content/uploads/`
    itself (production): block `/wp-content/uploads/mos-names/` in the server config, or move the journal out of
    the web root after the run, as for `mos-clean`.
  - Tests: `php tests/mos_names_test.php` (the rules) and `wp eval-file tests/mos_names_wp_test.php` (a new
    product's name, link and SKU, and a later rename; makes and deletes throwaway products).

- **mos-menu.php** — the owner's menu editor: the page **Stillingar → Valmynd** (`admin.php?page=mos-menu`,
  `edit_theme_options`, what WordPress asks for its own menu screen). On the left a copy of the shop's header: the
  flipar in a row and the open flipi's dálkar and tenglar under it (three levels), with a find box above it; clicking
  an item selects it and the side panel edits it in place (name, where it leads, ← → or ↑ ↓, which flipi or dálkur it
  sits under, remove), and the copy follows while typing. "+ Flipi / + Dálkur / + Tengill" sit in the copy where the
  new item lands. Where an item leads is picked from the catalog with a search and product counts (Vöruflokkur,
  Vörumerki, Félagslið, Íþrótt, optionally only for Konur / Karlar / Börn: `?kyn=`), an address of its own, or a
  heading without a link; the kyn filter applies to catalog picks only, and "Vista valmynd" is blocked while a typed
  address is not valid. If the server refuses a save ('invalid' or 'failed'), the page offers the edits back from this
  tab ("Sækja þær aftur", sessionStorage). Nothing reaches the shop until "Vista valmynd", which posts the whole menu; the server
  checks all of it again (`mos_menu_editor_clean_tree`: names, at most three
  levels and 600 items, addresses that are a shop path, `#`, or http(s)/mailto/tel) and refuses a save when the menu
  changed since the editor was opened. A save writes the menu the way a build does (`mos_nav_write`: a new
  WordPress menu in the primary location, the one it replaces kept as "Aðalvalmynd 2026 (afrit)"), so "Afturkalla
  síðustu vistun" is a switch back to that backup, and a second one undoes the first. Only ONE earlier version is kept:
  the save after next deletes it. A saved menu counts as hand-edited for `mos-nav.php`, and the storefront is told by
  `mos-headless-api.php`. Menu items are written as custom links (as every build is), so an item's CSS classes or
  link target set in WordPress's own menu screen do not survive a save here (the built menu has none). Needs
  `mos-nav.php` and `mos-headless-api.php`. Tests: `php tests/mos_menu_editor_test.php` (what a save accepts) and, on a
  local site, `wp eval-file tests/mos_menu_editor_wp_test.php` (save, refusals, undo and the page against real menus;
  it puts the site's menus back). Uninstall leaves nothing of its own.
- **mos-nav.php** — builds the main menu from the catalog: `wp mos-nav preview` prints it with product counts,
  `wp mos-nav apply` writes it as "Aðalvalmynd 2026" in the primary location (the previous menu is kept for
  rollback). Konur/Karlar/Börn get the same columns (Fatnaður, Skór, Íþróttir, Félagslið, Vörumerki, Úrval); links
  are picked by product count (at most 8 per column, none under 5 products) and listed alphabetically (Icelandic
  order); sports and clubs link to the filters (`?ithrott=`, `?team=`). Fatnaður also lists
  `MOS_NAV_PINNED_GARMENTS` (Toppar for Konur and Börn) however they rank. The clubs in `MOS_NAV_PINNED_TEAMS`
  (Félag/Lið slugs) are always listed under Íþróttir › Félagslið, whatever their product count (unless they have
  none). National teams (`MOS_NAV_NATIONAL_TEAMS`) are not clubs: under Íþróttir they have their own column,
  Landslið. The teams in `MOS_NAV_FEATURED_CLUBS` and `MOS_NAV_FEATURED_NATIONAL_TEAMS` lead their columns, in the
  order of those lists (the featured clubs are also always listed under Íþróttir › Félagslið); the rest of a column
  stays alphabetical. An ordinary
  menu afterwards, and from then on **the owner's**: they order, rename, add and remove items on the page
  Stillingar → Valmynd (`mos-menu.php`; "Breyta valmynd" in the "Valmynd" box on the Stillingar page opens it, or
  WordPress's own Útlit → Valmyndir where that plugin is not installed), and the storefront shows a save
  at once (`mos-headless-api.php` pokes it; it also gives the editor its Félag/Lið and Íþrótt boxes). A build is
  recorded with a fingerprint of the menu as written (option `mos_nav_built`); a menu that differs from it, another
  menu in the location, or a menu no build is recorded for (every menu built before this) counts as hand-edited and
  is not rebuilt unasked: `wp mos-nav apply` refuses without `--force`, and "Smíða upp á nýtt úr vörulista" in the
  box (administrators; it does what `apply` does) needs its tick, checked on the server. A
  rebuild replaces the whole menu, hand edits included: the menu it replaces is kept as "Aðalvalmynd 2026 (afrit)"
  (one backup; switch back in Útlit → Valmyndir, and a rebuild after that keeps the menu they switched to).
  Uninstall leaves the option `mos_nav_built`.
  Tests: `php tests/mos_nav_rules_test.php` (the pure builder), `php tests/mos_nav_write_test.php` (the writer,
  the backup, the button and the box against in-memory menus) and, on a local site,
  `wp eval-file tests/mos_nav_wp_test.php` (the same against real menus; it rebuilds the menu and puts it back).
- **mos-newsletter.php** — `POST mos/v1/newsletter {email}`: the storefront footer's mailing-list sign-up
  (`/api/newsletter` → here → Mailchimp). It needs the Mailchimp for WooCommerce plugin connected: it reads that
  plugin's API key, audience and double opt-in setting (`mailchimp_get_api_key()`, `mailchimp_get_list_id()`,
  `mailchimp_list_has_double_optin()`) and makes one PUT on the audience member itself; without the plugin it answers
  503 and the footer says the sign-up failed. New address: pending (confirmation mail) with double opt-in, else
  subscribed; already on the list: untouched; left the list earlier: pending again. Same answer in all three cases.
  Capped per address, per caller and store-wide per hour; failures are logged as `[mos-newsletter]` with Mailchimp's
  status, never the key or the address. Tests: `php tests/mos_newsletter_test.php`.
- **mos-waitlist.php** — the product page's "Skrá á biðlista", shown in place of "Setja í körfu" for a sold-out
  product or variation (`/api/waitlist` → here → the WooCommerce Waitlist plugin's `wcwl_add_user_to_waitlist()`).
  It needs the WooCommerce Waitlist plugin active (503 without it); that plugin keeps the list and mails it when the
  stock returns. `POST mos/v1/waitlist {email, product_id}` lists nobody yet: it mails the address a link to the
  storefront's `/bidlisti/stadfesta/?t=<token>` (double opt-in; needs `MOS_STOREFRONT_URL`, 503 without it) and
  answers `confirm: true`. The token is random, kept two days, and is all the link carries. A signed-in customer
  (the storefront passes the session's Bearer token on) giving the account's own address is listed at once:
  `confirm: false`. `POST mos/v1/waitlist/confirm {token}` lists the address the token was mailed to, once; the
  storefront page posts it when its button is pressed, so a mail scanner opening the link confirms nothing. Only a
  published simple product or variation that is not in stock can be waited for: in stock (backorders too) is a 409,
  anything else a 404. No customer account is made for the address: the plugin's "create account" option reads `no`
  during the call, whatever is stored. Same answers for a new address and one already listed. Capped per address,
  per caller and store-wide per hour (each sign-up is a mail); failures are logged as `[mos-waitlist]` with the
  product id, never the address or the token. Tests: `php tests/mos_waitlist_test.php` and, on a local site,
  `wp eval-file tests/mos_waitlist_wp_test.php` (it makes one sold-out test product and deletes it; no mail leaves).
- **mos-settings.php** — "Stillingar", the first item of the wp-admin sidebar (for anyone who can edit the front
  page): the front page's pictures and texts on one screen. On the left a small copy of the storefront's front page,
  drawn from zones (`mos_settings_zones()`, from `mos_settings_layout()`, which follows `src/lib/homeLayout.ts`: the
  first banner with a picture on top, or the slides when none has one; the other banners paired between the product
  rows): the orange bar, the header logo, the hero (picture, heading, text, button 1), each product row (title, which
  products, category, count), each banner tile (picture, title, link) and the grey notice. Clicking a zone shows its
  fields in the side panel beside "Vista breytingar"; the copy follows while typing, with the storefront's fallbacks
  (an empty heading shows the hero banner's title; a button without text or link gives way to button 2, then to
  "Skoða nýjungar"). What the storefront does not show now (the slides while a banner is on top, empty banners) is
  listed under the copy as "Ekki á forsíðunni núna". The footer and hero button 2 stay on the Forsíða edit screen
  (linked from the panel). Saving the front page's fields (here or on the Forsíða screen) pokes the storefront
  (`mos_front_page_poke()` in `mos-headless-api.php` → `POST /api/content-refresh`); the page says it can take up to
  30 seconds for pictures and texts to show (measured locally: about 2 s, the stored page is served once more first).
  It shows the existing ACF "Forsíða" fields of `mos-headless-api.php` for the front page (`acf_form()`), so it
  stores nothing of its own. Without JavaScript the fields are plain cards with the save button. Needs ACF and a front
  page (otherwise it says so); when the slides are on top it warns about one the storefront would leave out
  (unpublished product or no picture). If `homeLayout.ts` changes, change `mos_settings_layout()` with it. The old
  addresses `admin.php?page=mos-stillingar` and `page=mos-valmynd` redirect to the renamed pages
  (`mos_settings_renamed_url`). Test: `wp eval-file tests/mos_settings_wp_test.php`. Below the front page it runs
  `do_action('mos_settings_after')` for other settings boxes (each checks its own rights).
- **mos-instagram.php** — the home page's "Músík og Sport á Instagram" row: `GET /wp-json/mos/v1/instagram` (public)
  answers `{handle, profile_href, posts: [{id, href, caption, image: {url, width, height, alt}}]}`, the latest 12
  posts of @musikogsport (`Cache-Control: public, max-age=60`, as the other public reads). The GET itself never waits
  on Instagram: when the feed is an hour old (15 minutes after a failure) it queues a refresh for `shutdown`, after the
  answer is sent (`fastcgi_finish_request`), one at a time (an atomic `mos_instagram_lock` option, expiring after 5
  minutes). The refresh reads the Instagram Graph API (`graph.facebook.com/v26.0/<instagram-account-id>/media`) and
  mirrors each picture — only from Instagram's CDNs (`*.cdninstagram.com`, `*.fbcdn.net`), at most 15 MB — into
  `uploads/mos-instagram/<id>.jpg` (a centred square, ≤ 640 px, re-encoded by the image editor; Instagram's own picture
  URLs expire), deleting the ones that left the feed. The browser never calls Instagram. On any failure (an error, an
  answer without a post list, no picture copied) the last good feed and its pictures stay; with no token, or nothing
  fetched yet, `posts` is empty and the storefront shows a "Fylgdu okkur" banner. Connecting fetches at once, so the
  row is there before the storefront asks. A Meta system-user access token (it never expires) and the Instagram
  account ID (digits) are pasted in an "Instagram" box on the Stillingar page (administrators only: `manage_options` +
  nonce; checked with `GET /<account-id>?fields=username` before they are saved, and refused when the account is not
  @musikogsport), stored in the `mos_instagram_token` option (`token`, `account_id`, `username`; not autoloaded), and
  the token is never sent anywhere but Meta (not in the REST answer, the page or the logs). A `MOS_INSTAGRAM_TOKEN` +
  `MOS_INSTAGRAM_ACCOUNT_ID` pair in `wp-config.php` wins over the option. WP-CLI: `wp mos-instagram status`,
  `wp mos-instagram refresh` (fails loudly when the refresh did). Logs as `[mos-instagram] …`: problems, plus
  connect/disconnect (with the user id) and each refresh's post count. Tests: `php tests/mos_instagram_rules_test.php`
  (normaliser, excerpt, account ID and token shape, redaction, payload) and `wp eval-file
  tests/mos_instagram_wp_test.php` (Meta stubbed: mirror, fallbacks, prune, the token form).

Other tests (all read-only; the `wp eval-file` ones run against the local site's installed copies, so copy first):
- `php tests/mos_headless_api_test.php`: link guard, Reply-To header, `mos_and_cat` parser, user-enumeration helpers.
- `php tests/headless_bridge_local_test.php`: the local shim adds no hook outside a `local` environment.
- `wp eval-file tests/mos_headless_api_wp_test.php`: users routes for the public, a customer and an admin,
  `users/me`, author queries, oEmbed and feed authors, contact args, page `modified`, `mos_and_cat` cap and reset,
  Reply-To as the mailer sees it (aborted before sending).
- `wp eval-file tests/mos_account_jwt_wp_test.php`: sign-out denylist, password fingerprint, login-rehash alias,
  the Bearer check (with an in-memory user that doesn't exist in the database).
- `wp eval-file tests/headless_bridge_wp_test.php`: return URL, outcome matcher, the Straumur-return redirect rewrite.
- The three Python Store API tests use this database's term ids (653, 654, …), so they pass only on this local clone.

`seed/` holds one-off WP-CLI scripts (not mu-plugins) that make a fresh install match live:
- `wp eval-file seed/seed-live-clone.php <spec.json>` fills the Forsíða fields and imports the
  images (spec: `seed/live-clone-spec.json`; an image entry without a local copy as `file` is downloaded from its
  `image_url`, https and the live store's own hosts only: `seed/seed-image-source.php`, test
  `php tests/mos_seed_image_source_test.php`).
- `wp eval-file seed/seed-live-menu.php seed/live-menu.json <topbar_id> <footer_id>` builds the
  "Aðalvalmynd" menu from live's mega-menu tree and assigns the locations. On the May-3 data pass
  `158 158`: menu 158 holds the five links live's footer shows (839 is a stale four-item copy).

Deploy: copy `mos-posturinn-droppoints.php`, `headless-bridge.php`, `mos-headless-api.php`,
`mos-headless-mode.php`, `mos-account-api.php`, `mos-checkout-fields.php`, `mos-size-index.php`,
`mos-catalog-clean.php`, `mos-nav.php`, `mos-menu.php`, `mos-settings.php`, `mos-instagram.php`, `mos-newsletter.php`, `mos-waitlist.php`, `mos-search.php`,
`mos-staff-flag.php`, `mos-shell-poke.php`, `mos-shell-admin.php` and `mos-shipping-abroad.php` to `wp-content/mu-plugins/` on the WP host (never the `-local` shim;
the same nineteen files as DEPLOY.md's checklist, step 2). `mos-headless-api.php`, `mos-nav.php`, `mos-instagram.php` and `mos-shell-admin.php` changed in the owner-menu round,
`mos-menu.php` is new, and `mos-stillingar.php` is now `mos-settings.php`: copy them again where a copy is installed, and
**delete the old `mos-stillingar.php`** (otherwise there are two Stillingar pages). `mos-shell-admin.php` changed again in the photo round: deploy the storefront first,
then copy it (DEPLOY.md, "Photos in a run"). Then run
`wp mos-size reindex` once, and `wp db export` → `wp mos-clean preview` → `wp mos-clean apply` (keep the journal) → `wp mos-nav apply` (a first install only: afterwards the menu is the owner's, and `apply` refuses to replace it without `--force`). Requires ACF (free) for the Forsíða fields. In `wp-config.php` define
`MOS_STOREFRONT_URL` (the storefront's origin) and `MOS_HEADLESS_REDIRECT_STATUS` (`301`), and `MOS_SHELL_POKE_KEY` (the same value as the storefront's `MOS_SHELL_POKE_KEY`): without
`MOS_STOREFRONT_URL` headless mode does nothing, and card-payment returns, which WooCommerce builds on
`WP_HOME` (the WordPress host), never reach the storefront.

Uninstall / leftovers: apart from the size index (above), removing these files leaves `mos_contact` posts
(Fyrirspurnir: the visitor's name, e-mail and message, kept until deleted by hand; WordPress's personal-data
export/erase tools don't find them), the `mos_rl_*`, `mos_jwt_rv_*` and `mos_menu_*` transients (they expire),
the `mos_jwt_rehash` user meta, the `mos_seed_live_clone` option (small), and Instagram's `mos_instagram_token`
/ `mos_instagram_feed` / `mos_instagram_lock` options, the `mos_instagram_fresh` transient and `uploads/mos-instagram/`
("Aftengja" on the Stillingar page removes all of them first). The `seed/` scripts refuse to run on a
`production` environment unless `MOS_SEED_FORCE=1` is set.
