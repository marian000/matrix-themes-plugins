# Shutter Module — Changelog

All notable changes to the Shutter Module plugin are documented here.

---

## [2026-12-23]

### Changed

- **Release notes** (`inc/release-notes-data.php`): new release "Sales reports on the dashboard" (theme change, see
  the theme's `readme.txt`).

## [2026-12-18]

### Fixed

- **Tablet app priced buildout differently from the configurator for three frame types** (`API/add-new-shutter-api.php`)
  - The API kept its own copy of the frame depth map, without 289 (P4023B, 60 mm), 319 (P4008W, 100 mm) and
    420 (4108C, 76 mm). Those frames counted as 0 mm, so the standard Buildout rate applied where the configurator
    applies the deep 20% (depth + buildout over 100 mm): 289 with a buildout of 41-100 mm, 319 with any buildout,
    420 with 25-100 mm. The API now reads `horeka_get_frames_type_map()`, the configurator's map, so tablet prices
    for these items go up to match. A frame missing from the map counts as 0 without the "Undefined array key"
    warning; the buildout is read as whole millimetres (`intval`), as the calculator does.
  - `shutter-module.php` now loads `includes/pricing-maps.php` before the API, so the map is available on every
    request (REST, the theme). The configurator AJAX files still `require_once` it; nothing is loaded twice.
- **XLS import to cart** (`ajax/ajax-shutter-xls.php`): same change. Its copy was identical to the configurator's,
  so prices are unchanged; the warning for frame types missing from the map (290, 291, 353, 462) is gone.
- **Pricing baseline test** (`tests/pricing-baseline.php`): keeps its own copy of the map but now lists any frame
  whose depth differs from `horeka_get_frames_type_map()` (CLI and browser output).
- Frame types offered in the configurator but missing from the map, so priced at 0 mm depth: 290 (4011B),
  291 (U-Channel), 353 (4008T), 462 (P4008R). Their depths need confirming by the factory. Analysis:
  `docs/frame-type-depth-map-analysis.md`.
- **Configurator pages load about 1.7 s faster** (`templates/prod-1-all.php`, `templates/prod-individual.php`)
  - Both templates loaded `canvas-demo/static/js/literallycanvas.js`, which does not exist. The 404 goes through
    WordPress (about 1.6 s on live) and the tag is a synchronous script in the page, so the page stopped rendering
    until it returned. The tag is removed; Literally Canvas is still loaded from `canvas-demo/_js_libs/literallycanvas.js`
    a few lines below, as before.
- **The shutter tables were checked on every request** (`shutter-module.php`)
  - Side effect to keep: `upgrade.php` also loaded the admin includes on every request, and Catchers Helpdesk's
    email import (WP-Cron `stgh_load_email_hook`) calls `post_exists()` from `wp-admin/includes/post.php`; that is
    why the 2026-11-27 attempt was reverted on live. `shutter_helpdesk_load_post_exists()` now loads that file on
    the hook at priority 1. Other admin-only functions used outside wp-admin by the active plugins load their files
    themselves.
  - `shutter_table_attributes()`, `shutter_table_names()`, `shutter_table_property_values()` and
    `shutter_table_property_fields()` were hooked on `init`, so every page, AJAX and REST request loaded
    `wp-admin/includes/upgrade.php` and ran `dbDelta()` on four tables. They now run from `shutter_maybe_update_tables()`
    only when the `shutter_db_version` option differs from `SHUTTER_DB_VERSION` (once after this upload). Bump the
    constant when a `CREATE TABLE` changes.
- **Two unused queries on the configurator page** (`templates/prod-1-all.php`)
  - The `wc_multiple_shipping_addresses` user meta and the full WooCommerce session row were read (and unserialized)
    on every load, and the cart list was sorted and counted; none of it was used. The current cart name is now read
    directly from the cart list; an edit-mode loop over the cart that assigned an unused variable is gone. The other
    templates (`prod-1.php`, `prod-2-all.php`, `prod-3*.php`, `prod-5*.php`, `prod-individual.php`, admin/edit variants)
    still have the same unused queries.
- **404s for the Select2 images** (`css/select2.png`, `css/select2x2.png`, `css/select2-spinner.gif`, new)
  - `css/application.css` uses them for Select2 boxes, but they were never in the plugin. Added the Select2 3.x images
    as shipped with WooCommerce.

### Changed

- **Release notes** (`inc/release-notes-data.php`): new 2026-12-18 entry, "Container screen and invoice check", for
  the theme's container work of the same day (container screen layout, Container Orders and Container Orders
  Prices fixes, invoice reading, Containers Info VAT and comparison cards). Theme details in the changelog section of
  `storefront-child/readme.txt`.
- **Release notes**: second 2026-12-18 entry, "Container prices table fits the screen": Container Orders Prices
  orders always open (Expand all / Collapse all in the toolbar only), Order column hidden once grouped, narrower
  Material / Frame / Width so the total columns fit.

---

## [2026-12-05]

Silk White missing from Hinge Colour, `DOCS/blackout-hinge-colour-silk-white.md` (in the Matrix-live root).

### Fixed

- **Hinge Colour Silk White (464) missing on Shutter & Blackout Blind and Individual Bay**
  (`js/product3-script-custom.js`, `js/product-script-individual.js`)
  - Both scripts declare their own local `property_values` list, which hides the shared list in
    `js/property-values.js`. Silk White had been added only to the shared list, so it showed on Add Shutter
    (`prod1`) but not on the `prod3` and `prodIndividual` pages.
  - Added the 464 entry right after White (90) in both local lists, with the same materials as
    `property-values.js` (Green, Ecowood Plus, Biowood Plus, Biowood, Basswood Plus, Basswood, Ecowood; Earth 187
    excluded). No server change: `ajax/atributes_array.php` already maps 464, and Silk White has no surcharge.
  - Bumped script versions in `wpse_load_plugin_css()` (`shutter-module.php`): `product3-script-custom`
    `1.6.5` → `1.6.6`, `product-script-individual` `1.6.6` → `1.6.7`. Deploy both scripts together with
    `shutter-module.php`.

---

## [2026-12-03]

Second item does not keep the stile of the first, `docs/second-item-style-not-kept-analysis-plan.md`
(steps 1-5 and 8).

### Fixed

- **Stile not shown as selected on a new item or on edit** (`templates/prod-1-all.php`, `templates/prod-individual.php`)
  - `render_stile_block()` builds one stile block per material, all with `name="property_stile"`, and
    marked the stile `checked` in every block that lists it. The browser keeps only the last checked radio of
    the group, so for Ecowood, Biowood, BiowoodPlus and Basswood the stile ended up checked in a hidden block
    and the visible block showed nothing selected. Affected a new item pre-filled from the first cart item and
    editing an existing item (`?id=`).
  - `checked` is now set only in the block of the current material
    (`$current_material == $material_id`), as the per-material conditions did before the rewrite to
    `render_stile_block()` (regression from `1fa2ce3` in `prod-1-all.php` and `c472e94` in
    `prod-individual.php`).
- **Installation Style not carried to a new Individual Bay item** (`templates/prod-individual.php`)
  - A new item now reads `property_style` from the first cart item, as `prod-1-all.php` does, so the
    matching Installation Style radio is pre-selected.
- **Stiles 459/460/461 missing from the inline option data** (`js/product-script-individual.js`)
  - The template renders 41mm 1002M/1004M/1006M (beaded) for BiowoodPlus, Basswood and BasswoodPlus, but the
    local `property_values` list had no entries for them, so the `.property-select` change handler hid and
    unchecked them and `getStileCode()` had no code for the drawing. Added the three entries after 447, same
    data as `product3-script-custom.js`. The stile lists per material now match `js/property-values.js`
    (used by `prod-1-all.php`).
  - Bumped the `product-script-individual` script version from `1.6.5` to `1.6.6` in
    `wpse_load_plugin_css()` (`shutter-module.php`). Template and script must be deployed together.

### Added

- **Release notes page** (`inc/release-notes.php`, `inc/release-notes-data.php`), `docs/release-notes-page-plan.md`
  - New "Release notes" submenu under Shutter Module, listed last (`admin_menu` priority 710, after the
    theme's Mail Settings / Users Orders / Help Info / Add Notification at 700). Capability `manage_options`.
  - One card per release, newest first: date, title, one-line summary, then New / Fix / Change rows.
    Written in plain English for site users, from this changelog and the theme `readme.txt`.
  - Content is written by hand in `shutter_release_notes_data()`; add a release at the top of it for every
    batch uploaded to live and upload the file with the batch.
  - `require_once` for `inc/release-notes.php` in `shutter-module.php`. No JS, no external assets; the CSS
    (`.mrn-` prefix) is printed inline on this page only. All output escaped.

---

## [2026-11-27]

Reverted on live on 2026-11-30 (helpdesk cron fatal `post_exists()`); the pre-A4 `shutter-module.php` is deployed.

Site speed, `docs/site-speed-remediation-plan.md` (step A4).

### Changed

- **`shutter-module.php`**: the four `dbDelta()` calls for `shutter_attributes`, `shutter_names`,
  `property_values` and `property_fields` ran on `init` on every request (DESCRIBE + SHOW INDEX on each table).
  They now run from `shutter_maybe_update_db()` only when the autoloaded option `shutter_db_version` differs from
  the `SHUTTER_DB_VERSION` constant (`1.0`), then the option is written. Bump the constant whenever one of those
  four table definitions changes.

### Fixed

- **`ajax/ajax-export-draw-shape.php`**: requires `wp-admin/includes/image.php` (guarded by
  `function_exists('wp_generate_attachment_metadata')`) next to the existing `file.php` require. It used to be
  loaded on every request through `wp-admin/includes/upgrade.php` for the `dbDelta()` calls; since A4 it is not,
  and saving a drawn shape would stop with "Call to undefined function wp_generate_attachment_metadata()".

---

## [2026-11-26]

### Fixed

- **`inc/appCart-table.php`** (app cart item table): "Undefined array key quantity" warnings in the Qty and
  Total columns on PHP 8 (the item list built from the app cart had no `quantity`; it now comes from the product's
  `quantity` meta, minimum 1) and "Undefined array key" for an empty "Position is Critical".

---

## [2026-11-18]

Order total on orders with "Other colour", `docs/other-colour-order-total-analysis-plan.md`.

### Fixed

- **`OrderHandler::recalculateOrder()`** treated product category 26 "Specials" (Other colour 337,
  Other colour earth 72951, French Doors Cut 1183) as POS and skipped the order totals, so after an admin edit
  the total kept missing the sea freight. `POS_CATEGORY_IDS` is now 20 and 34.
- Lines with no `quantity` product meta (the Specials products) keep the order item quantity instead of a forced
  1, and the shared Specials products no longer get a `quantity` meta written on them.
- Line totals and taxes are rounded with `round()` instead of `number_format()` (a line of 1,000 or more became
  the string "1,000.00" and broke the tax).

---

## [2026-10-16]

Per-material pricing, `docs/per-material-pricing-analysis.md` (steps 1-5, 7, 8, 11, 12 and the
business decisions on G_post/Tracked, USD Inside/G_post/Colors, Biowood Lock, negative rates).

### Security

- **`ajax/ajax-update-price.php` and `ajax/ajax-update-price-dolar.php`** (Pound / Dolar tabs of the
  global settings page) now require `manage_options` and the `matrix_global_pricing_nonce` nonce, sent
  from `views/page-show.php`. Before, anyone, logged in or not, could write any post ID 1 meta,
  including `mat_*` and `attributes_array`. Keys are checked against `matrix_get_global_price_form_keys()`,
  values against `matrix_normalize_price_input()`. The response is plain text (`Saved N prices.` plus
  rejected keys) instead of `print_r()`.
- **`ajax/ajax-update-price-per-material.php`** checks the option key against
  `matrix_get_per_material_option_keys()` and validates values; the response lists rejected fields.

### Changed

- **G_post and Tracked extra tracks use the configured rate at any level**
  (`includes/class-pricing-config.php`, `includes/class-pricing-calculator.php`)
  - New `PricingConfig::hasConfiguredPerMaterialRate()` checks L1-L4. The 3% G_post fallback and the
    £71/m Tracked extra-tracks fallback now apply only when the key is empty at all four levels.
    Before, a dealer without L1/L2 got the fallback even when L3 (`mat_{id}_X` on post 1) or L4 was set.
    Applies to `applyPostSurcharges()`, `calculateSections()` and `applyStyleSurcharges()`.
    Hidden Rod is unchanged.
- **USD now charges Inside and G_post** with `getPerMaterialUsdRate()`, under the GBP conditions
  (fit 56; `property_g1` set, once). Nothing configured in USD gives 0, as before.
- **USD Colors uses `mat_{id}_Colors-dolar` when set** (user L1, then global L3, through the new
  `PricingConfig::getPerMaterialOverride()`). The generic `Colors-dolar` (L2/L4) is ignored, so the
  hardcoded 14.57% (Basswood/BasswoodPlus stained), 35.64% (BiowoodPlus brushed) and 6.87% (Earth painted)
  stay unless a per-material value is set. Other materials get USD Colors only from a per-material value,
  for the GBP `Colors` colour list.
- **USD for `4008T`, `tposttype_blackout`, `bposttype_blackout` can be set** at L1, L2 and L3 and is
  copied to employees; only `T_typeAdjustable` stays without USD.
- **Price inputs are validated on save** (`matrix_normalize_price_input()`, theme): comma decimal
  accepted, rounded to 2 decimals, empty allowed; negative or non-numeric values are rejected and the
  stored value is kept. Applies to the user profile (L1, L2) and the global settings (L3, L4).
- **Per-material key lists consolidated** in `storefront-child/includes/material-pricing-keys.php`
  (`matrix_get_per_material_usd_excludes()`, `matrix_get_per_material_option_labels()`), used by the
  user profile, the global settings page and the L3 handler.
- **Biowood / BiowoodPlus GBP lock**: `mat_{id}_Lock` (user, then post 1) charged like the default lock
  (rate x 2 x horizontal T-post); fixed £58 when neither is set. The generic `Lock` (L2/L4) is not used
  for these materials. USD lock unchanged. New `PricingConfig::getBiowoodLockRate()`.
- **Negative per-material rates are treated as 0** in `getPerMaterialRate()` / `getPerMaterialUsdRate()`.
- **Order-edit create prices with the customer** (`ajax/ajax-prod.php`, `ajax/ajax-prod-individual.php`):
  when `order_edit` and `edit_customer` are set, `customer_id` is resolved with the same check as
  `ajax-prod-update.php` and used for `PricingConfig`, the pricing log and `recalculateOrder()`.
  The product author is still the current user.

### Added

- **Rate snapshot**: `PricingResult::$rates_used` holds every per-material rate used (GBP by key,
  USD as `{key}-dolar`, fallbacks included); `ProductHandler` saves it as `price_item_rates` on create
  and update, single and multi-section (`calculateMultiSection()` merges the sections).
- **`tests/per-material-resolution.php`**: CLI test without database (stubbed meta) for L1-L4 order,
  G_post, Tracked, USD Inside/G_post/Colors, Biowood Lock, 4008T USD, snapshot, negative rates and the
  `items.php` display helpers.

### Fixed (theme display, `storefront-child/views/table/items.php`)

- `items_get_display_rate()` takes an optional `$product_id` and reads `price_item_rates` first; older
  items fall back to the current 4-level resolution (docblock corrected from 3 to 4 levels).
- Frame type 353 shows the `4008T` rate (was `P4008T`).
- Bay_Angle shown for `slim` B-posts as well as `normal`.
- Lock shows the amount charged: `Lock` x 2 (x 2 with horizontal T-post), `Central_Lock` /
  `Top_Bottom_Lock` when a lock position is set, Biowood per-material rate x 2 or £58.
- Arched shown for styles 36 and 42, Shaped for 33 and 43.
- B_Buildout rate shown on the first B-post buildout at any angle, whatever its value.

## [2026-10-11]

### Changed

- **Configurator templates read the cart list through `matrix_multicart_session()`**
  (`templates/prod-1.php`, `-edit`, `-admin`, `-all`, `prod-2-all.php`, `prod-3.php`, `-edit`,
  `-admin`, `prod-5.php`, `-edit`, `-admin`, `prod-individual.php`)
  - The direct SQL read of the `_woocom_multisession` user meta row plus `unserialize()` is replaced
    by one call to the helper defined by the `bmc_woocom_multisession` plugin
    (`matrix-multicart-store.php`). The list can now live in a table without touching these templates.
  - A user without a cart list no longer triggers PHP warnings at that point.
  - No JS changes, no script version bump.

## [2026-10-10]

### Changed

- **Shutter Colour guard no longer opens the Colour panel on a material change**
  (`js/product-script-custom.js`, `product3-script-custom.js`, `product-script-individual.js`,
  `product5-script-custom.js`, `product5-script-custom-edit.js`)
  - When the selected Shutter Colour is not available for a newly chosen Material, the colour is
    still cleared and the inline error is still shown on the field, but `smMarkInvalid()` no longer
    expands the "Colour, Hinges, Control & Configuration Design" panel while the user is on
    another step.
  - The panel header now gets a red "Shutter Colour: please choose again" tag, removed as soon as
    a valid colour is selected. Clicking it opens the panel.
  - On a submit attempt the panel is still opened and the error modal shown, as before.
  - Bumped script versions: `product-script-custom` 1.6.4, `product-script-individual` 1.6.5,
    `product3-script-custom` 1.6.5, `product5-script-custom` and `-edit` 1.6.6.

### Fixed

- **Missing 41mm beaded stiles for Basswood/BasswoodPlus on the Shutter & Blackout Blind configurator** (`templates/prod-2-all.php`)
  - Basswood (material ID 147) and BasswoodPlus (material ID 139) listed 9 stiles on the
    Shutter & Blackout Blind page while the regular Add Shutter page (`templates/prod-1-all.php`)
    listed 12. The hand-written `#stile-img-basswood` and `#stile-img-basswoodPlus` blocks were
    never updated when the stiles were added to `prod-1-all.php`.
  - Added stiles 459 (41mm 1002M beaded butt), 460 (41mm 1004M beaded rebate) and
    461 (41mm 1006M beaded D-mould) to both blocks, after 378 and before 355, with the same
    `data-title` and `data-code` values as `prod-1-all.php`.

- **Wrong `checked` conditions in the Basswood/BasswoodPlus stile blocks** (`templates/prod-2-all.php`)
  - Stiles 376, 377 and 378 tested `$material == 6` (copied from the Biowood block), so no radio
    was pre-selected when editing a Basswood or BasswoodPlus product with one of these stiles.
  - Stiles 355, 356, 360, 357, 358 and 359 tested `($material == 139 || $material == 147)` in
    both blocks, so the radio was also checked in the hidden block of the other material.
  - Each block now tests only its own material (147 in Basswood, 139 in BasswoodPlus).

- **Stiles 459/460/461 missing from the inline option data** (`js/product3-script-custom.js`)
  - The local `property_values` list had no entries for 459, 460 and 461. The `.property-select`
    change handler hides and unchecks every `property_stile` radio whose value is not in that list
    for the selected material, so the new radios would have been hidden on every material change.
    `getStileCode()` also returned an empty stile code for the shutter drawing.
    Added the three entries after 447.
  - The template and script changes must be deployed together: with the old script cached, the
    new stiles stay hidden.
  - Bumped the `product3-script-custom` script version from `1.6.3` to `1.6.4` in
    `wpse_load_plugin_css()` (`shutter-module.php`).

---

## [2026-03-31]

### Fixed

- **Basswood/BasswoodPlus USD pricing crash in REST API** (`API/add-new-shutter-api.php`)
  - BasswoodPlus (material ID 139) called `dolarSum()` which does not exist in the API context,
    causing a PHP Fatal Error. Replaced with `dolarSumApi()`.
  - Basswood (material ID 147) had a duplicate USD pricing block (also using `dolarSum()`) that
    overwrote the correct calculation from the earlier block. Removed the duplicate.
  - Both blocks had unguarded `echo` statements that corrupted the REST JSON response.
  - **Impact:** Products submitted from the tablet app with Basswood or BasswoodPlus material
    were created but never attached to the appcart, resulting in an empty order table.

---

## [Unreleased] — 2026-02-22

### Fixed

- **403 Invalid security token on product update** (`js/custom-scripts.js`, `js/custom-scripts-new.js`)
  - All AJAX calls targeting `ajax-prod-update.php` and `ajax-prod.php` were missing the
    `pricing_nonce` field in the POST data.
  - Added `pricing_nonce: shutter_ajax_obj.pricing_nonce` to all 6 AJAX blocks in each file.

- **PHP Warning corrupting JSON response** (`includes/class-product-handler.php:170`)
  - `array_key_exists($id, $atribute)` threw a PHP 8.x Warning when `$id` was `null` or `float`,
    causing the warning text to appear before the JSON output and preventing jQuery `.done()` from firing.
  - Added type guard: `( is_string( $id ) || is_int( $id ) )` before the `array_key_exists()` call.

- **SonarQube S1066 — Merge if statement** (`includes/class-pricing-calculator.php`)
  - Four nested `if` blocks inside `calculateUsd()` were flagged by SonarQube.
  - All four merged with `&&` into single conditions (Basswood blade size check + three
    colour surcharge checks for Basswood, BiowoodPlus, and Earth).

### Added

- **UPDATE action type in pricing logs** (`inc/class-pricing-log-writer.php`, `ajax/ajax-prod-update.php`, `ajax/ajax-prod-update-individual.php`)
  - `PricingLogWriter::write()` now accepts a `string $action = 'CREATE'` parameter.
  - `ajax-prod-update.php` and `ajax-prod-update-individual.php` pass `'UPDATE'` explicitly.
  - Log header now includes the action type:
    ```
    === [2026-02-22 14:05:11] [UPDATE] User:160 Post:62453 Order:1234 Cart:John Smith Material:Earth SQM:1.08 GBP:300.00 USD:270.00 ===
    ```

- **Order ID in pricing log header** (`inc/class-pricing-log-writer.php`)
  - Reads `$products['order_edit']` and includes it as `Order:XXXX` in the log header.
  - Shows `Order:0` when no order is open (direct cart addition).

- **Cart name in pricing log header** (`inc/class-pricing-log-writer.php`)
  - Reads the active cart name from the `bmc_woocom_multisession` plugin via
    `\BMC\WooCommerce\MultiSession\customer_id()` and `get_carts()`.
  - Shows `Cart:CartName` when a named multi-session cart is active, or `Cart:-` as fallback.

- **Per-option prices in pricing logs** (`includes/class-pricing-calculator.php`)
  - Added private `addSurcharge( string $phase, string $label, float $amount, float $rate = 0.0 )` helper.
  - All ~51 surcharge patterns across phases 4–12 now log individual option contributions:
    ```
    [phase4] Inside buildout: rate=10.00% +£8.75 total=£96.25
    [phase5] Stainless Steel uplift: rate=10.00% +£9.63 total=£105.88
    [phase7] Ring pull: +£12.00 total=£247.63
    ```

---

## [1.0.0] — Previous releases

### Added

- Configurable pricing log system with admin UI (`/wp-admin/admin.php?page=custom-log&tab=settings`)
- `PricingLogWriter` class (`inc/class-pricing-log-writer.php`) — writes to `pricing-log.txt` with
  automatic rotation when the file exceeds the configured max size.
- `PricingCalculator` class (`includes/class-pricing-calculator.php`) — extracted from monolithic
  AJAX files; handles all 13 pricing phases including SQM calculation, material pricing, buildout
  rules, style discounts, and USD conversion.
- `ProductHandler` class (`includes/class-product-handler.php`) — handles product creation,
  update, meta saving, stale meta cleanup, and shipping class assignment.
- `OrderHandler` class (`includes/class-order-handler.php`) — handles order recalculation,
  colour product management, and cart updates.
- `PricingConfig` class (`includes/class-pricing-config.php`) — loads user-specific and global
  pricing rates from user meta and post meta (post ID 1 as fallback).
- `PricingResult` class (`includes/class-pricing-result.php`) — value object holding all
  calculated prices and debug log entries.
- Thin AJAX wrapper files (under 110 lines each): `ajax-prod.php`, `ajax-prod-individual.php`,
  `ajax-prod-update.php`, `ajax-prod-update-individual.php`.
- Material constants and pricing maps extracted to `includes/pricing-maps.php`.
- Input sanitization centralized in `includes/sanitize-input.php`.
- `Supreme` → `Basswood` / `SupremePlus` → `BasswoodPlus` migration support.
