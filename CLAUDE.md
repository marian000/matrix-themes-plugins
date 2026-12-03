# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

WordPress/WooCommerce B2B ordering system for The Matrix UK, a shutter and window covering manufacturer: product configurator, order management with repair tracking, QuickBooks invoicing, a tablet/mobile app API (appCart), and per-dealer pricing.

All custom code lives in two directories:
- `wp-content/plugins/shutter-module/` - product configurator and pricing engine
- `wp-content/themes/storefront-child/` - orders, reports, dealers, repairs, awnings, QuickBooks

A third directory is tracked as a fork of a third-party plugin: `wp-content/plugins/bmc_woocom_multisession/` (named multi-carts). Our changes there: extra cart commands in `action_ajax()` and table storage for the cart list (`matrix-multicart-store.php`, `matrix-multicart-admin.php`; plan in `docs/multicart-storage-table-analysis-plan.md`).

### Repository scope

The working directory is the full WordPress docroot, but `.gitignore` whitelists only `CLAUDE.md`, the plugin, the theme and the `bmc_woocom_multisession` fork. WordPress core, every other plugin, and `docs/` (analysis notes; only a couple are force-added) are local-only. Changes outside those three directories are never committed.

The per-user cart list is read through `matrix_multicart_session( $user_id )` only; never query the `_woocom_multisession` user meta directly, because the list may live in the `wp_matrix_multicart` table depending on the storage mode.

Sibling plugins the custom code depends on (not in git): `woocommerce`, `catchers-helpdesk*` (`stgh_ticket` support tickets), `jwt-authentication-for-wp-rest-api` (app login), `woocommerce-sequential-order-numbers`.

## Commands

There is no build step, package manager, linter config or CI. JS and CSS are hand-edited and served as-is.

- Syntax check: `php -l <file>`
- Pricing regression: `php wp-content/plugins/shutter-module/tests/pricing-baseline.php`, or open `/wp-content/plugins/shutter-module/tests/pricing-baseline.php` in a browser as an admin. It bootstraps WordPress through `wp-load.php` (needs a working DB), reads only the global rates on post ID 1, captures a baseline JSON on first run and verifies against it afterwards (`?save` re-captures). It runs its own copied pricing helpers, not `PricingCalculator`, so it does not detect regressions in the calculator classes.
- After editing a plugin JS file, bump its version string in `wpse_load_plugin_css()` in `shutter-module.php`; browsers keep the cached file otherwise.

Debugging: `WP_DEBUG_LOG` is on; `display_errors` is enabled only for admin user ID 1. Plugin logs go through `my_custom_log()` to `custom-log.txt` and `PricingLogWriter` to `pricing-log.txt` (per-phase price breakdown for every create/update), both viewable at `wp-admin/admin.php?page=custom-log`. `custom-log.txt` is tracked and always shows as modified; keep it out of commits and do not read these multi-MB files whole.

## Shutter Module Plugin

### Shortcode, template, body class, script

`inc/shortcodes.php` maps each shortcode to a template. `custom_class_prod()` adds a body class based on the shortcode in the page content, and `wpse_load_plugin_css()` enqueues the controller script for that class.

| Shortcode | Template | Body class | Controller JS |
|-----------|----------|------------|---------------|
| `product_shutter1`, `_edit`, `_edit_admin`, `_all` | `prod-1.php`, `-edit`, `-admin`, `-all` | `prod1` | `product-script-custom.js` |
| `product_shutter_individual` | `prod-individual.php` | `prodIndividual` | `product-script-individual.js` |
| `product_shutter3`, `_edit`, `_edit_admin`; `product_shutter2_all` | `prod-3*.php`; `prod-2-all.php` | `prod3` | `product3-script-custom.js` |
| `product_shutter5`, `_edit`, `_edit_admin` | `prod-5*.php` | `prod5` | `product5-script-custom.js` (`-edit.js` on pages 534 and 13685) |

Each template variant (add, edit, admin edit, all) carries its own full copy of the form markup. A change to a field usually has to be repeated in every variant of that product.

### Requests go to PHP files directly

The configurator does not use `admin-ajax.php`. JS posts to hard-coded URLs such as `/wp-content/plugins/shutter-module/ajax/ajax-prod.php`; each file bootstraps WordPress with `wp-load.php` and reads the serialized form from `$_POST['prod']` via `parse_str()`. Consequences:

- Any stray `echo`, `print_r` or PHP warning before the JSON response stops jQuery `.done()` from firing. This has caused several production bugs.
- JS sends `pricing_nonce` (`shutter_pricing_action`) but the PHP side only checks `is_user_logged_in()`; the nonce is not verified.

### Pricing pipeline

`ajax-prod.php`, `ajax-prod-update.php`, `ajax-prod-individual.php` and `ajax-prod-update-individual.php` are thin wrappers over the classes in `includes/`:

1. `horeka_sanitize_pricing_input()` cleans the parsed form.
2. `PricingConfig( $user_id )` resolves rates.
3. `PricingCalculator::calculate()` (single section) or `calculateMultiSection()` (individual bay) runs 13 phases: SQM, base material price, custom discount, style, options, frame type, buildout, posts, colours, accessories, sections, motorized, then USD. USD is a separate parallel calculation with its own rates, not a currency conversion of the GBP result.
4. `ProductHandler` creates or updates a WooCommerce `product` post per configured item; the whole configuration is stored as `property_*` post meta, with `price_item_*` snapshots of the rates used.
5. `PricingLogWriter::write()` logs the breakdown.
6. `OrderHandler` adds the product to the cart, or, when `order_edit` and `edit_customer` are set, to an existing order and then calls its own `recalculateOrder()`.

Rate resolution in `PricingConfig`: user meta, falling back to post meta on **post ID 1**, which is the global settings store (default prices, `attributes_array`, dealer groups). Per-material overrides use `mat_{materialId}_{key}` and resolve in the order user per-material, user generic, global per-material, global generic. USD rates carry a `-dolar` suffix, tax rates a `_tax` suffix.

Pricing logic also exists outside the calculator and has to be changed separately:
- `API/add-new-shutter-api.php` - tablet app, inline per-material blocks (`dolarSumApi()`)
- `ajax/ajax-batten.php`, `ajax-batten-update.php`, `multiple-batten-add.php` - legacy inline batten pricing, with debug `echo` output
- `tests/pricing-baseline.php` - copied helpers

### Options are numeric IDs repeated across files

Materials, styles, frame types, colours and hinges are referenced by numeric ID. Materials: 187 Earth, 188 Ecowood, 137 Green, 5 EcowoodPlus, 6 Biowood, 138 BiowoodPlus, 147 Basswood, 139 BasswoodPlus. The same IDs appear in:

- `js/property-values.js` - option data plus dependency lists (`selected_property_values`) that drive which options the configurator shows
- radio inputs in every template variant
- `PricingConfig` constants and the duplicate `$GLOBALS` arrays in `includes/pricing-constants.php`
- `includes/pricing-maps.php` - frame type depth map for buildout, material map
- `storefront-child/includes/material-pricing-keys.php` - mirror of `PricingConfig::MATERIALS`
- post ID 1 meta `attributes_array` (ID to display name), rebuilt from `wp_shutter_attributes` by `ajax/ajax-update-attributes.php`

Adding or changing an option (a new frame type, for example) means touching all of these. `docs/shutter-module-frame-types.md` lists the frame type IDs.

### REST API (tablet app)

Namespace `custom/v1`: `add-matrix-shutter`, `matrix-add-to-cart` (`API/add-new-shutter-api.php`) and `create-appcart` (`inc/appCart.php`, which also registers the `appcart` post type). Permission callback is `is_user_logged_in()`.

### Unwired code

`inc/class-shutter-configurator.php`, `class-shutter-shortcode.php`, `class-shutter-ajax.php`, `templates/configurator-form.php`, `js/configurator.js` (summary in `docs/shutter-module-REFACTORING_SUMMARY.md`) describe a refactor that `shutter-module.php` never loads. Editing them has no effect. The `*.php-INI`, `*-copy`, `*_OLD` and `.zip` files are backups.

## Storefront Child Theme

`functions.php` includes almost everything in `includes/`. `includes/post_save.php`, `custom-post-notes.php` and `Zip.php` are not included from anywhere.

### Three request styles

1. Direct-file endpoints in `ajax/`, `ajax/meta-boxes/` and `csvs/`, called by hard-coded `/wp-content/themes/storefront-child/...` URLs and bootstrapping `wp-load.php`. None of them verify a nonce, a capability or a login.
2. `admin-ajax.php` actions registered in `includes/ajax.php`, `includes/grup-functions.php`, `includes/custom-orders-functions.php`, `ajax/frametype-stats-ajax.php` and `ajax/repair-upload-image.php`.
3. Page templates (`template-*.php`) and admin pages (`includes/admin_menu.php` rendering `includes/templates/` and `views/`).

### Orders and `wp_custom_orders`

Orders are handled as `shop_order` posts (`save_post` hooks, `get_post_meta()` on order IDs). `wp_custom_orders` holds one denormalized row per order (`idOrder` is UNIQUE) with GBP/USD totals, SQM and shipping; reports, group portfolio pages and dashboards read it instead of WooCommerce. A stale or duplicate row shows up as wrong SQM or totals in those reports.

Order totals are recalculated in two places that must stay consistent:

- Theme: `matrix_recalculate_order_totals_and_update_custom_table()` in `functions.php`. Runs on every `save_post` of a `shop_order` (priority 100) and from the "Recalculate Order" meta box (`wp_ajax_matrix_recalculate_order`).
- Plugin: `OrderHandler::recalculateOrder()`, after an item is added or updated in order-edit mode.

Rules both apply: VAT is 20% when the shipping country is GB or IE, otherwise 0, written against hard-coded tax rate ID 1. Items in POS categories 20, 34 and 26 are skipped. Train delivery is `sqm x qty x train_price`, preferring the `price_item_train` snapshot stored on the product over the dealer's current rate. Awning items (line-item meta `final_price_uk`) get no train charge.

Other writers of `wp_custom_orders`: `ajax/insert-orders.php` (new orders), `ajax/meta-boxes/update-items-order-v2.php` and `update-orders-metas-v2.php`.

### Awnings

A separate product line with its own pricing: `template-prod-awning.php`, `includes/awning-functions.php`, price matrix JSON in the `my_awning_settings_option` option. Orders get `type_order = awning` at checkout. Use `matrix_order_is_awning()` to branch; totals, CSV and display differ from shutter orders.

### Dealers, employees, pricing meta

Roles in use: `dealer`, `employe` (spelled this way), `salesman`, `senior_salesman`, `emplimited`, `china_admin`. Employees and salesmen store their dealer in `company_parent`; the dealer stores an `employees` list. Saving a dealer profile copies pricing meta to every employee with `matrix_copy_pricing_meta()`, which is why the calculator reads only the current user's meta.

The canonical key lists are `includes/pricing-meta-keys.php` (`matrix_get_price_meta_keys()`, including `discount_custom`, `train_price`, material and surcharge keys) and `includes/material-pricing-keys.php`. `matrix_copy_pricing_meta()` copies only the keys in these lists, so a new pricing key missing from them never reaches employees.

Dealer groups are stored as post ID 1 meta keyed by group name, with `current_selected_group` on the user.

### Other subsystems

- Factory CSV: `csvs/createcsv.php`, `create-csv-admin.php`, `create-csv-reedit.php`, called from the thank-you page, order edit and admin.
- QuickBooks: vendored SDK and OAuth in `quickBooks/`, table setup in `includes/class_quickbooks.php` (`wp_quickbooks_items`, `wp_quickbooks_customers`), invoice sync in `ajax/quickbooks-invoice-change.php`.
- Custom post types: `order_repair`, `container`, `appcart`, `stgh_ticket`.
- Vendored libraries not to edit: `TCPDF/`, `mpdf/`, `Html2Fpdf/`, `html2fpdf-1/`, `quickBooks/vendor/`, minified JS.

## Recurring Bug Patterns

- `number_format()` output used in arithmetic. It returns a string with thousands separators, so values of 1,000 and above are corrupted. Format only at output.
- `get_post_meta()` and `get_user_meta()` return `''` for missing keys; wrap in `floatval()` before arithmetic.
- `array_key_exists()` called with a null or float key emits a PHP 8 warning, which lands in front of the JSON response.
- Leftover debug output in files that return JSON.

## Conventions

- The refactored classes in `shutter-module/includes/` use WordPress coding standards with docblocks; `.cursorrules` in the plugin asks for the same in new code (`$wpdb->prepare()`, sanitize on input, escape on output, nonces). Legacy files do not follow them; when patching one, match the file.
- Many comments and log messages are in Romanian.
- Changelogs: `docs/changelog/shutter-module-CHANGELOG.md`, `docs/changelog/bmc-woocom-multisession-CHANGELOG.md` and the changelog section of `storefront-child/readme.txt`. All Markdown files live in `docs/`, never in the plugin or theme folders: anything under `wp-content/` is uploaded to live and publicly readable.
