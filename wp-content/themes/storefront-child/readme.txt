=== Storefront Child - Matrix UK ===
Contributors: Matrix UK Development Team
Requires at least: WordPress 5.0
Tested up to: WordPress 6.4
Requires PHP: 7.4
License: Proprietary

== Description ==

Custom child theme for The Matrix UK B2B shutter ordering system.

== Changelog ==

= 1.3.3 - 2026-10-16 =
* Fix: Price inputs on the user profile (generic and per-material) are validated on save: comma decimal accepted, rounded to 2 decimals; negative or non-numeric values are rejected and the stored value is kept (matrix_normalize_price_input())
* Change: USD for 4008T, T-post blackout and B-post blackout can be set per user and per material and is copied to employees; only T_typeAdjustable stays without USD
* Change: Per-material key lists consolidated in includes/material-pricing-keys.php (matrix_get_per_material_usd_excludes(), matrix_get_per_material_option_labels()); new matrix_get_global_price_form_keys() whitelist used by the plugin price-update endpoints
* Fix: Order item table (views/table/items.php) shows the surcharge rates the item was priced with (price_item_rates snapshot, current rates for older items); 4008T, Bay_Angle on slim posts, Lock, Arched/Shaped styles and B-post buildout now match the calculator

= Unreleased =
* Fix: Container "Container Orders Prices" meta box (views/container-orders-prices.php) no longer stops the container edit page when an order number from the invoice CSV is not a WooCommerce order (wc_get_order() returned false and get_items() was called on it): that row is skipped and a console.warn with the order and container IDs is written to the browser console. Other rows and totals unchanged
* Change: users whose only role is outsider (matrix_is_outsider_only() in includes/admin_menu.php; user 422 today) no longer have Profile and Login Security (Wordfence, WFLS) in the wp-admin menu; both pages still open from their URL and the admin bar. For them, an App Carts URL now redirects to Groups Portfolio (when that page is registered for them) instead of the profile. Dealers List Info (views/users-list-info.php) lists only the dealers of the user's locked Groups Portfolio group (none if the group is empty); other users still see every user
* Change: "My Express Orders" (the menu button of the Matrix Cross-Domain SSO plugin, which is not in this repo) is no longer shown to users whose only role is outsider, even with billing company Lifetime Shutters (includes/admin_menu.php, matrix_theme_sso_block_outsider() on the plugin's matrix_sso_can_initiate filter, priority 20 after the plugin's own rule). The "Allow SSO Access" box on the user profile still gives them access. Users with another role besides outsider (192) and administrators are unchanged. The plugin's sso_generate_token AJAX action only checked the nonce, which is on every page, so any logged-in user could get a token by calling it; the theme now refuses it there too when that filter says no
* New: Users > Dealer Groups (administrators only; includes/grup-functions.php): lists the dealer groups with their number of dealers and the Groups Portfolio users locked to each, and renames a group. A rename moves the dealer list (post 1 meta) to the new name, keeps the group's place in groups_created, updates current_selected_group on every user of the group and the locked Groups Portfolio users, then removes the old name. The new name must be letters, digits, _ or -, and must not already be a group or any other post 1 setting, compared without case as MySQL does (post 1 also holds the global prices: "earth" would overwrite the Earth rate); all_users and unknown are reserved. If the dealer list cannot be saved under the new name nothing is changed. SBG_group, andrew_clients and alex_clients are used by name in the code and cannot be renamed here. The old rename form (views/grup-users/grup-malipulation.php) was not reachable from any page and is unchanged
* Change: Groups Portfolio and Groups Portfolio SQM can lock a user to one group: matrix_portfolio_locked_group() in includes/grup-functions.php reads the user ID => group map from post 1 meta portfolio_locked_groups (until it is first saved: user 422, Michael McDermott, => sergiu_clients). That user's Group dropdown lists only that group (no All Dealers), the group_name sent by the form is ignored, the SQM company filter keeps only companies from the group, and the get_group_users AJAX action answers with that group whatever is asked. An empty group, or companies outside it, give no orders instead of every order (group IDs are read as whole numbers above 0, so a missing group meta cannot match guest orders). The dealer notes AJAX actions (get_user_messages, save_user_message in includes/ajax.php) refuse a dealer outside the locked group. Users 192 and 354 keep their default group and can still choose any group, as before
* Change: "App Carts" is no longer in the wp-admin menu for the outsider role (includes/admin_menu.php, matrix_dashboard_menu_control(); user 192 keeps it, same exception as the other outsider menu rules). Opening an App Carts screen by its URL (list, edit, add new) now redirects these users to their profile
* Change: Groups Portfolio SQM (includes/templates/groups-portfolio-sqm.php) and Frame Type Statistics (includes/templates/frametype-statistics.php) pages redesigned in the same style as Groups Portfolio; the page CSS now lives in one shared file, includes/templates/mx-report-styles.php, included by the three pages (Groups Portfolio renders the same markup as before). Groups Portfolio SQM: WP page header, filter card with the quick presets as chips (the one matching the selected range is marked active), a summary (Total SQM, active dealers, orders, average SQM per active dealer) with an "SQM by material" breakdown, and the dealers table with the header, Nr. and Dealer columns and the totals row fixed while scrolling, zeros faint; the old global .container rule (100px padding) is gone; same query and figures, the dealer notes modal is unchanged. Frame Type Statistics: period chips instead of the dropdown, a summary (items, frame types used, most used, from date), a per-category breakdown, a "Top 10" bar list and a table with a share column, sortable columns and a CSV download. The Top 10 chart, sorting and export buttons never worked in wp-admin (Highcharts and DataTables are only loaded on the front end, so the DataTable() call stopped the script before the chart); they are now plain JS/CSS. Values from the AJAX response are escaped before they are put in the page, and load errors are shown in the page instead of an alert(). Same AJAX action and figures
* Fix: Container "Container Orders Prices" meta box (views/container-orders-prices.php) stopped the container edit page with "Unsupported operand types: string * string" on PHP 8 after the invoice CSV was read, for an item with Locks (or Ring Pull) = Yes and no number of locks/rings: an empty meta in arithmetic is a TypeError on PHP 8. dolarSum() returns 0 for an empty or non-numeric rate (numeric values unchanged, so the unit price column shows the same), and the ring pull / lock volumes, property_total in round(), and the Buildout, Solid, Shaped, French Door, Tracked, P4028X, blackout, T-post blackout, Stainless Steel and Concealed Rod rates read straight from meta (and the frame type added to the frame depth for buildout) are cast with floatval(). An empty value counts as 0, as on PHP 7. The "Undefined array key" warning for a repair item that has no warranty entry is gone (it counts as warranty, repair price $0, as before). Same rows and totals otherwise
* Change: Groups Portfolio page (includes/templates/groups-portfolio.php) redesigned: WP page header instead of "Users Group" with 100px of empty space; filter card with the quick presets as chips (the preset matching the selected range is marked active) and the fields on their own grid; a summary with Total SQM, active dealers (SQM or awnings in the period), orders and awnings, and an "SQM by material" breakdown; the dealers table has a two-row header (material over Rate £ / SQM), dealer names on one line, the header, the Nr. and Dealer columns and the totals row fixed while scrolling, numbers right aligned with 2 decimals (rates such as 138.4 were shown as stored), zeros faint, awning items as whole numbers and a clean totals row. CSS is scoped to the page with new mx-gp- classes (the old .container rule was global and added 100px of padding). Same queries and figures; the dealer notes modal is unchanged
* Change: Containers Info page (includes/templates/submenu-container-info.php) redesigned: page title and container picker in one header, a summary line with the container name, number of orders and repairs and whether the invoice CSV was read, and one card per section (Dealers Performance, Shutters Repair, Lifetime Shutters Performance, China Invoice, same order as before) with the figures side by side and the main total highlighted. All amounts are shown with 2 decimals and a thousands separator (Local Delivery, the No VAT totals and LFR UK were shown raw, e.g. £60761.78); "Sea/Train GBD" is now "Sea/Train GBP"; the two struck-through repair columns are marked "not used"; China Invoice shows a hint instead of $0.00 when no invoice CSV was read. The page CSS is scoped to the page (the old rule restyled every table on the screen). Same figures as before; dead code that read attributes_array for every order was removed
* Fix: Containers Info page (includes/templates/submenu-container-info.php) stopped after "Dealers Performance GBP" with "Undefined constant order_train" on PHP 8: the meta key was written without quotes (PHP 7 read it as the string 'order_train'). The key is quoted; train, shipping, subtotal, repair cost and the China USD amounts are cast with floatval() (an empty meta is a TypeError in "+=" on PHP 8). A container with no orders and a repair whose original WooCommerce order was deleted no longer stop the page (the repair is left out of the totals); a container with no invoice CSV read yet no longer shows foreach() warnings; the LFR UK total shows £0 instead of an empty value when there are no repairs; the selected container is cast to an integer and keeps its selection without an "Undefined array key" warning. Same totals for containers whose orders all exist
* Fix: "Attempt to read property ID on null" warning at the top of submenu pages under edit.php (e.g. Containers Info): styling_admin_order_list() (includes/admin_menu.php) now returns when there is no global $post, as it already did in effect on PHP 7
* Fix: Container "Deliveries Invoice CSV" > Read CSV stopped with HTTP 500 on PHP 8 when the invoice had rows with an empty amount (the "4013frame" / "P4014frame" rows under a shutter): "float + ''" in the LF/LFR totals is a TypeError, so nothing was saved (ajax/csv-container-compare-invoice.php). An empty amount now counts as 0, as it did on PHP 7, so for the current invoice files the stored lists (csv_orders_invoice_array, csv_LFs_array, csv_LFRs_array) are the same as PHP 7 produced. Amounts are read as plain numbers: a thousands separator is removed ("1,234.50" was read as 1), other text counts as 0, and the Bo blinds amount is no longer rounded through number_format() before the addition
* Security: the Deliveries Orders CSV and Deliveries Invoice CSV endpoints (ajax/csv-container-compare.php, ajax/csv-container-compare-invoice.php) opened any path sent in the request and printed the file, with no login check. They now need a logged-in user with edit rights on the container and a nonce, read the file path from the container meta (only a .csv inside the uploads folder), look the order number up with $wpdb->prepare() and return JSON without debug output. Shared helpers in ajax/csv-container-common.php
* Change: Deliveries Orders CSV and Deliveries Invoice CSV meta boxes (includes/add-meta-boxes.php, matrix_container_csv_box_render()) show the uploaded file name, the result of Read CSV and the error message when the request fails, instead of failing silently
* Fix: Delivery ETA (template-deliveryeta.php), Order History (template-history.php) and Repairs (template-repairs.php) stopped with "There has been a critical error" on PHP 8 for users whose role builds no order-owner list (e.g. contributor, administrator): in_array() on the undefined $users_orders is a TypeError. The list now starts empty, and a dealer whose 'employees' meta is missing is treated as having no employees instead of a fatal on $users_orders[]. Dealers, employees and salesmen see the same orders; other roles see what they saw on PHP 7: an empty table on Delivery ETA and Order History, all matching orders for administrators on the Repairs search, and their own repairs in the Repairs list. Also on these pages: a repair whose original WooCommerce order no longer exists no longer stops the page; its row is skipped on Delivery ETA and on the Repairs list, and the per-month SQM total on the Repairs search starts at 0 (TypeError on an empty property_total)
* Fix: wp-admin "Add New Container" (and any container with no orders yet) showed "There has been a critical error" in the Container Orders meta box: arsort() on the empty container_orders meta is a TypeError on PHP 8 (views/container-orders.php and views/container-orders-prices.php); the list is now treated as empty. In the Container Orders meta box the CSV SQM lists (csv_orders_array, csv_orders_array_repair) are treated as empty when no CSV was read (or the CSV had no repair rows), which removes the "foreach() argument must be of type array|object" and "Uninitialized string offset" warnings and a TypeError (array_key_exists() on an empty repair list) for containers with repair orders; a repair or extra-CSV order whose WooCommerce order no longer exists is skipped instead of stopping the page. Containers with orders show the same rows and totals
* Fix: "Function ID was called incorrectly. Order properties should not be accessed directly" notices on the Order History (template-history.php) and Delivery ETA (template-deliveryeta.php) pages: the order ID is read with $order->get_id(); same value, same output
* Fix: "Undefined array key" warning for the first order of each month in the per-month SQM totals of the Order History page (template-history.php); the month total starts at 0 before the first item is added, totals are unchanged
* Fix: wpa83368_price_html() (includes/woocommerce-functions.php) raised "foreach() argument must be of type array|object" and "Undefined variable $product_cat" for products with no category (on REST product requests these warnings also caused "headers already sent"), and read $product->id directly. The category starts empty and is read only when get_the_terms() returns an array; the ID is read with get_id() (get_parent_id() for a variation, the same ID $product->id returned). Products without a category keep the standard price display
* Fix: "Uninitialized string offset" warnings on the Delivery ETA page (template-deliveryeta.php) for containers with no CSV read yet: the panels / frames / cartons values (shutter and repair) are read only when the container's CSV list has the order, otherwise the cell stays empty as before
* Fix: Container "Load LF-s list" (includes/ajax/container-list.php) stopped with HTTP 500 on PHP 8 for any order that had never been in a container (array_search() on an empty container_orders); the old container list is now changed only when it is an array. The list accepts commas, spaces (no-break space too), tabs and new lines, lowercase lf/lfr and a name after the reference (LF026521 - Name, LF026521-Name, LFR26521-Smith); only LF…/LFR… tokens are read as references, other words and numbers (e.g. a house number in the cart name) are ignored and not reported as not found; the _order_number lookup uses $wpdb->prepare(). The action is no longer open to logged-out visitors (wp_ajax_nopriv removed) and needs a nonce and edit rights on the container. The meta box shows the orders already in the container, how many were added and which references were not found, and an error message when the request fails
* Fix: Container "Change LF-s status list" (includes/ajax/container-list-status.php) gets the same hardening: no wp_ajax_nopriv, nonce, edit rights on the container, tolerant list parsing, prepared _order_number lookup, no debug output; the meta box shows how many orders changed status, which references were not found and request errors
* Fix: Order PDF resent with "Send Mail" from the admin order page no longer has the admin "Edit" column: create-csv-admin.php removes the trailing empty header cell and the Edit / empty action cell of each row (totals rows included) before building the PDF (matrix_pdf_strip_admin_column()); the admin screen and the CSV are unchanged
* Fix: front-end fatal "Call to undefined function get_current_screen()" in wpb_custom_toolbar_link() (includes/admin_menu.php) for every non-administrator with the toolbar shown; the call is now guarded by function_exists() and a null screen, so the toolbar node is added as before. get_current_screen() lives in wp-admin/includes/screen.php, which was only loaded on the front end through wp-admin/includes/upgrade.php until the shutter-module plugin stopped loading it on every request (site speed plan step A4)
* Fix: ajax/meta-boxes/update-items-order-svg.php requires wp-admin/includes/image.php and template-ticket.php requires wp-admin/includes/template.php (each guarded by function_exists()). Both were only loaded because the shutter-module plugin loaded wp-admin/includes/upgrade.php on every request for dbDelta(); since that stopped (site speed plan step A4), the SVG upload would stop with "Call to undefined function wp_generate_attachment_metadata()" and the ticket page with "Call to undefined function submit_button()"
* Change: My Orders page (template-multicart.php) loads faster for dealers: the "m2 SALES PER MONTH" chart reads only the last 12 months of orders (ID and date in one SQL query, SQM from wp_custom_orders, WooCommerce order objects only for orders with no wp_custom_orders row) instead of every order of the dealer and employees; the My Transformed Orders table no longer calls get_data() (which loaded the line, tax, shipping, fee and coupon items of each of the 250 orders). Same chart values and table. Users with no order list (administrator and other unhandled roles) now get an empty table instead of the latest 250 orders of the whole site and no PHP warning; the monthlyData console.log is removed
* Fix: checkout fatal "Unsupported operand types: string - int" in woocommerce/checkout/review-order.php when the cart shipping total is empty; the By Sea fallback rate now uses the "forceall" id that Advanced Flat Rate Shipping ("Force all shipping methods") expects.
* Fix: checkout no longer stops with "No shipping method has been selected" when a cart gets no shipping rate; a GBP 0 "By Sea" fallback rate is used and logged.
* Fix: Order emails (Place order, admin Send Mail, revised order) were not sent on PHP 8: the bundled mPDF 7.0.3 in csvs/mpdf does not parse on PHP 8 ("Array and string offset access syntax with curly braces is no longer supported" in Mpdf.php), so createcsv.php / create-csv-admin.php / create-csv-reedit.php died while building the PDF, before sending the emails. Upgraded csvs/mpdf to mPDF 8.3.1 (composer, platform PHP 8.3); fonts trimmed to the same set as before
* Fix: "Function status was called incorrectly. Order properties should not be accessed directly" notices on order save: status_changed_processsing() and rfvc_update_order_status() read the status with $order->get_status() and the fulfillment status from its meta instead of the magic $order->status / ->fulfillment_status (same values)
* Fix: PHP 8 warnings on every order save ("Undefined array key CSVUpload / CSVUploadInvoice / item_price", followed by "headers already sent"): deliveries_save_menu_meta_box() handles the CSV uploads only when a file was chosen, container_save_menu_meta_box() only runs the item price block when prices are posted and casts them with floatval(); container order lists are checked with is_array() before array_search() / in_array() (TypeError on PHP 8 when the meta is empty)
* Fix: Cart / order items table: the Clone button of individual (bay) items had a PHP warning printed into its link ("Undefined array key" in views/table/items.php). Individual items now clone through /prod-individual/ (same rule as their Edit link); items with no known clone page get no Clone button
* Fix: PHP 8 hardening of the rest of the Place order path: shipping totals and meta values are cast with floatval() in matrix_status_pending(), change_details_after_place_order(), the thank-you page shipping cost and ajax/insert-orders.php, so an empty value can no longer throw a TypeError
* Fix: Place order failed on PHP 8.3 and left an empty pending order (235922-235924): during checkout save_post runs matrix_recalculate_order_totals_and_update_custom_table() before WooCommerce writes the order meta, the shipping total and tax are empty strings, and "int + string" is a TypeError on PHP 8. Both are now cast with floatval()
* Change: Smaller font (12px) for the order number and customer name in the Order column of the orders list (styling_admin_order_list())
* Fix: Order edit page showed 8x "Notice: Function id was called incorrectly. Order properties should not be accessed directly" from the sequential order number plugin (Wt_Advanced_Order_Number reads $order->id); silenced together with the add_menu_page notice (matrix_silence_third_party_doing_it_wrong())
* Fix: PHP 8.3 messages on the admin orders list and order edit pages: the Profile Builder add_menu_page() position notice (and the "headers already sent" warnings it caused) is silenced, Deprecated notices of third-party plugins are no longer displayed to the debug admin (still logged), and quickBooks/index.php no longer calls session_start() after the headers are sent
* Change: Orders list (WooCommerce > Orders) shows the customer account display name after the LF number instead of the billing first and last name (lf_admin_order_buyer_display_name(), filter woocommerce_admin_order_buyer_name)
* Fix: Checkout order review stayed blocked (loading) for the admin with debug display: on PHP 8.3 third-party plugins print Deprecated notices into the ?wc-ajax=update_order_review JSON. conditional_debug_display() no longer displays errors on AJAX / REST / JSON requests
* Fix: "Undefined array key awning_sqm" warning on checkout (woocommerce/checkout/payment.php) for shutter carts; only awning cart items carry awning_sqm
* Change: Two people can keep the same order open in wp-admin; the "X is currently editing this post. Do you want to take over?" dialog is hidden for orders only (matrix_hide_order_lock_dialog()). If both press Update, the last save wins
* Fix: Orders with "Other colour" (product category 26 "Specials") were treated as POS orders: the order total missed the sea freight and its VAT (checkout, Recalculate Order, plugin item edit) or the Other colour line itself (dealer revise order). Category 26 is no longer POS (matrix_is_pos_product()); the Items Order table counts Other colour in Products Total, so the VAT row is right
* Fix: Order PDF resent with "Send Mail" from the admin order page now has the customer table (Customer, Client details, Order date, Reference no, address, contact) like the PDF sent with a new order; the page only posted the items table
* Change: kevin@anyhooshutter.com removed from the Anyhoo recipients (CANCELLED, ON-HOLD on edit, order CSV for favourite dealers, ticket Reply emails); Han replaces Kevin in the "Hi July, ..." greetings
* Fix: "Undefined index" notices on the users info list for users with no shipping address or billing phone; the values are now escaped on output
* Fix: PHP notices on the group pages (SQM, month, perfect): items with no material (POS, battens), orders with no wp_custom_orders row and months or users with no orders of a material (Earth, Ecowood, ...) no longer raise notices; totals are unchanged
* Fix: PHP notices on the Users Graphics page: orders with no wp_custom_orders row count as 0 SQM / 0 USD in Total Users SQM, WP_User->ID is used instead of the deprecated ->id, and an unused read of an undefined cart variable is removed; monthly SQM is no longer summed through number_format()
* Fix: "Undefined index" notices in the Repair Order Details meta box when an option (blackout blind colour, control type, ...) is empty or unknown
* Fix: "Undefined offset" notices for repair orders (repairs list Warranty column, repairs page, repair meta box, order save) when the original order has items that are not part of the repair
* Fix: PHP notices in the Container Orders Prices meta box: product ID read through the order item; items with no product category, frame types missing from the local depth map (171, 303) and items missing from the CSV invoice no longer raise notices; the repair order total is kept as a number (it was formatted with a comma decimal and then summed)
* Fix: "Undefined index" notices on the Groups Portfolio and Groups Portfolio SQM admin pages (sqm for the first order of each company; material and awning columns for companies with no orders of that kind)
* Fix: Order, page and product edit screens loaded in ~22s because the core Custom Fields box ran SELECT DISTINCT meta_key over all of wp_postmeta; its key dropdown now lists only the keys already on the post (matrix_postmeta_form_keys() in includes/add-meta-boxes.php)
* Fix: Order CSV table (views/table/csv.php) no longer prints PHP notices in the order edit meta box: product ID read with get_id(), missing attribute IDs show empty, motor/remote counts set for Individual Bay sections
* Remove: Unused HTML2FPDF library (Html2Fpdf/, html2fpdf-1/) and csvs/createcsv_OLD.php; order PDFs are made with mpdf. The leftover require_once in createcsv.php and create-csv-reedit.php is removed (the library does not parse on PHP 8)
* Change: Anyhoo order emails (CANCELLED, ON-HOLD on edit, order CSV for favourite dealers) and ticket Reply emails go to kevin@ and han@anyhooshutter.com instead of caroline@, through matrix_get_anyhoo_recipients() in includes/email-settings-helper.php (filter matrix_anyhoo_recipients)
* Fix: "Suspended Dealer? (no add orders)" is now saved for employees and salesmen too, so each user is suspended or reactivated separately (before, the field was ignored on employee profiles and an existing "yes" could not be cleared)
* Fix: Order edit page heading showed "Order #26476" instead of "Order LF026476" on WooCommerce 11.3.1, which prints it with the string '%1$s #%2$s' (no "details"); lf_fix_order_heading_text() now replaces that string too and keeps the older '%1$s #%2$s details' replacement
* Fix: wp-admin text and bold text looked larger and heavier than standard WordPress (e.g. usernames on Users, ticket titles on Tickets): the Bootstrap 5 stylesheet loaded on every admin page (custom_matrix_scripts_admin() in functions.php) overrides the WP base font size (16px instead of 13px), line height, text colour and bold weight (700 instead of 600). The WP defaults are restored with inline CSS printed right after Bootstrap; Bootstrap buttons and form fields (rem-based) are unchanged; tables and plain text on custom admin pages (e.g. Users Graphics, Groups, Users Orders, Container Orders meta box) now use the standard 13px

= 1.3.2 - 2026-10-11 =
* Fix: Failed logins now show the Profile Builder error message instead of silently returning to the login page
* Fix: Logged-out redirect to /login is a 302 with no-cache headers (a cached 301 kept sending users back to the login page)
* Feature: Limit of 100 unfinished orders (multi-carts) per user, with a message when the limit is reached (includes/multicart-limit.php). Counts only the orders shown on My Orders
* Change: The cart list is read through matrix_multicart_session() in 13 templates instead of direct SQL on the _woocom_multisession user meta (prepares table storage in the bmc_woocom_multisession plugin)
* Fix: My Orders no longer rewrites the cart list user meta on every page view

= 1.3.1 - 2026-02-26 (~3h) =
* Feature: Admin metabox "Send Repair Email" on order_repair for manual resend of notification emails
* Feature: Email send history log with date/time, result, and user who sent
* Feature: Physical image attachments on repair notification emails
* Refactor: Extract repair email building logic into reusable matrix_build_repair_email_body() function
* Refactor: Extract send logic into matrix_send_repair_notification() with send_mail_repair() integration

= 1.3.0 - 2026-02-11 (~4h) =
* Feature: Group Dashboard visual overhaul - gradient chart columns, card layout, styled headers and totals
* Feature: DataTables with search, sorting and export buttons (Copy, CSV, Excel, Print) on admin Group pages
* Fix: DataTables not loading on admin pages (enqueue via admin_enqueue_scripts hook)
* Fix: DataTables reinitialisation error - unique table IDs per tab
* Fix: Month column now sorts chronologically instead of alphabetically
* Fix: Month SQM tab numeric sorting (was sorting as text due to "SQM" suffix)
* Improvement: Empty month rows styled with muted text
* Improvement: Inline styles for AJAX-loaded content reliability

= 1.2.9 - 2026-02-11 (~8h) =
* Update: Shutter module configurators, templates, and theme files

= 1.2.8 - 2026-01-23 (~3h) =
* Fix: G-post counter being skipped when T-post exists at same index
* Fix: T-Post type data being erased on product update

= 1.2.7 - 2026-01-23 (~1h) =
* Fix: Buildout calculation for frame type 4108C (ID 420)

= 1.2.6 - 2026-01-20 (~3h) =
* Feature: Added Total SQM metric to WooCommerce Reports page
* Shows total square meters from wp_custom_orders for selected date range
* Supports all WooCommerce Reports time periods (Year, Last month, This month, 7 days, Custom)

= 1.2.5 - 2026-01-15 (~2h) =
* Fix: Unit Price column not displaying values for Plus materials (BiowoodPlus, BasswoodPlus, EcowoodPlus)
* Fix: number_format() with comma separator breaking arithmetic calculations
* Fix: Incorrect !empty() syntax with && inside parentheses
* Fix: Non-numeric value PHP warnings in container-orders.php
* Fix: Added floatval() wrappers for safe arithmetic operations

= 1.2.4 - 2026-01-14 (~1h) =
* Fix: PHP warning array_key_exists() expects string/integer in container-orders-prices.php
* Fix: Non-numeric value warnings when multiplying post_meta values

= 1.2.3 - 2026-01-08 (~2h) =
* Fix: Products Total not including Individual Bay Window sections price
* Fix: $calculated_subtotal not updated for section items

= 1.2.2 - 2025-12-24 (~2h) =
* Fix: Price/sqm not displaying for BasswoodPlus material in order tables
* Fix: $material_price variable not initialized before foreach loops
* Fix: Removed overwrite lines replacing valid prices with empty product meta

= 1.2.1 - 2025-11-26 (~3h) =
* Fix: Undefined variable notices in shutter templates
* Fix: cart-empty.php errors preventing shutter buttons from showing
* Fix: Cart total calculation - train_delivery was counted twice
* Fix: Decimal formatting issues in checkout totals

= 1.2.0 - 2025-11-01 (~12h) =
* Feature: Container orders price reconciliation with CSV invoices
* Feature: Individual Bay Window sections support
* Improvement: Enhanced order table displays

= 1.1.0 - 2025-10-01 (~16h) =
* Feature: QuickBooks integration for invoicing
* Feature: Multi-dealer pricing system
* Feature: Repair order management

= 1.0.0 - 2025-09-01 (~24h) =
* Initial release
* Custom order management system
* WooCommerce integration for B2B ordering
