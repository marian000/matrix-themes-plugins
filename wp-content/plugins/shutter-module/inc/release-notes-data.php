<?php
/**
 * Release notes content for the Shutter Module > Release notes admin page.
 *
 * Written by hand for site users (admin staff, dealer support), in plain
 * English: what changed and what it means for them. No file names, function
 * names, meta keys or commit hashes.
 *
 * For every batch uploaded to live, add a new release at the top of the
 * array and upload this file with the batch.
 *
 * Each release:
 * - date    (string) Y-m-d, the day the batch went live.
 * - title   (string) 3-7 words.
 * - summary (string) One sentence.
 * - items   (array)  Each item has a 'type' (new, fix or change) and a 'text'.
 *
 * @package Shutter_Module
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

if ( ! function_exists( 'shutter_release_notes_data' ) ) {
	/**
	 * Return the list of releases shown on the Release notes page.
	 *
	 * @return array[] Releases, newest first.
	 */
	function shutter_release_notes_data() {
		return array(
			array(
				'date'    => '2026-12-23',
				'title'   => 'Sales reports on the dashboard',
				'summary' => 'The sales report is now on the dashboard and has its own place in the menu.',
				'items'   => array(
					array(
						'type' => 'new',
						'text' => 'The dashboard has a Reports box with the sales figures, the chart and the total SQM for the last 7 days, this month, last month or the year. Full report opens the complete page. It is shown only to users who have access to the WooCommerce reports.',
					),
					array(
						'type' => 'new',
						'text' => 'Reports has its own item in the left menu, just above WooCommerce. It opens the same page as WooCommerce > Reports.',
					),
					array(
						'type' => 'new',
						'text' => 'Users who see the Reports box can choose how many columns the dashboard has, from 1 to 4, in Screen Options at the top right. It starts with one column, and each user\'s choice is saved.',
					),
					array(
						'type' => 'fix',
						'text' => 'Total SQM for Last 7 days in the reports counted 8 days, one more than the sales next to it. It now covers the same 7 days, so the figure can be lower than before.',
					),
					array(
						'type' => 'change',
						'text' => 'Payments is no longer in the left menu. The payment settings are still in WooCommerce > Settings > Payments.',
					),
				),
			),
			array(
				'date'    => '2026-12-18',
				'title'   => 'Container prices table fits the screen',
				'summary' => 'Container Orders Prices shows every order open, its totals without scrolling sideways, and the repairs at the end.',
				'items'   => array(
					array(
						'type' => 'change',
						'text' => 'In Container Orders Prices every order is now open, and clicking an order header no longer opens or closes it. Use Collapse all in the table toolbar to see only the order headers, and Expand all to open them again; the button in use is highlighted. Orders are open again each time the page loads.',
					),
					array(
						'type' => 'change',
						'text' => 'The Order column is no longer shown in Container Orders Prices, because the order name is already in each order header. Material and Frame are narrower, and the widths of an Individual Bay go onto several lines, so the Order total, CSV total and Diff total columns fit on the screen.',
					),
					array(
						'type' => 'change',
						'text' => 'Repairs (LFR) are now listed at the end of Container Orders Prices, after all the orders. The totals do not change.',
					),
					array(
						'type' => 'fix',
						'text' => 'The number next to each order name in Container Orders Prices counted the table rows, so an order of 3 items with 11 lines on the invoice showed "4 items". It now shows both figures, for example "3 items on site · 11 on invoice": the order\'s items (an Individual Bay counts once, battens included) and its numbered lines on the invoice plus battens. Accessories such as extra louvres are not counted. Hover over it for the explanation.',
					),
				),
			),
			array(
				'date'    => '2026-12-18',
				'title'   => 'Container screen and invoice check',
				'summary' => 'The container screen has a new layout with a summary at the top, the order and price checks against the packing list and the invoice give the right figures, and Containers Info shows totals with VAT and explains how they compare with the container screen.',
				'items'   => array(
					array(
						'type' => 'change',
						'text' => 'The container screen has a new layout. A summary at the top shows the orders, repairs, SQM against the packing list, the $ and £ totals and the invoice check (full payment against the invoice, with the difference). The tables keep their header and totals in view while you scroll, amounts are written as $1,234.50, and differences stay green when the site is above the file and red when it is below.',
					),
					array(
						'type' => 'change',
						'text' => 'In Container Orders Prices the items of each order are grouped under one header with the order total, invoice total and difference; click it to open or close the order. Orders with a difference over $1 or missing from the invoice open by default. You can filter (with differences, over $1, not in the invoice, not in the container) and search. Container Orders can be filtered by SQM differences, status and orders not in the container.',
					),
					array(
						'type' => 'change',
						'text' => 'The side boxes of the container screen are clearer: the packing list and invoice boxes show the file and whether it was read, Reset asks for confirmation, the container\'s orders are links, and changing the status of many orders asks for confirmation first.',
					),
					array(
						'type' => 'fix',
						'text' => 'Container Orders: a repair counted the whole original order (all its SQM, $ and £). It now counts only the repaired items. Awnings showed 0 m² and $0 and now show their real figures, and POS items are no longer added to SQM and $.',
					),
					array(
						'type' => 'fix',
						'text' => 'Reading the packing list: an order listed twice in the file kept only its second part, an SQM of 1,000 or more was read as 1, and a comma or special character in an order name could move the figures into the wrong columns without any message. All fixed; order numbers not found on the site are now shown on their own row.',
					),
					array(
						'type' => 'fix',
						'text' => 'Reading the invoice: lines without an item number (hinges, extra louvres, motors, top boards, custom colour) overwrote each other, so only the last one was kept and a batten could be counted twice; the sections of an Individual Bay kept only the last one. Every line is now counted once. For Container-290 the invoice total is now $58,510.65, the sum of the file, instead of $58,629.64. Press Read invoice again on a container read before today to get the exact figures.',
					),
					array(
						'type' => 'change',
						'text' => 'Container Orders Prices matches each item with its invoice line by its item number, so an item missing from the invoice no longer shifts the lines of the items after it. Every item is now shown, even before the invoice is read. With the invoice read, an item that is not on it is shown crossed out and not counted (an order split over two containers), and invoice lines with no item on the site, such as hinges or extra louvres, are shown on their own.',
					),
					array(
						'type' => 'change',
						'text' => 'Container Orders Prices no longer estimates a USD price at today\'s rates for an item without a saved one: it shows "No USD price" and marks the order total as incomplete. Awnings, POS items and repairs follow the same rules as Container Orders, and a repair whose original order was deleted, or an invoice order number not found on the site, is now shown as a row instead of disappearing.',
					),
					array(
						'type' => 'fix',
						'text' => 'Container Orders Prices totals: the Lifetime and customer totals saved on the container counted each order several times, repairs without warranty showed $0, and Other Colour items were not shown. All fixed. A cart name containing code could also run in the browser of an admin opening the container; it is now shown as plain text.',
					),
					array(
						'type' => 'fix',
						'text' => 'Reset on the invoice and packing list boxes now also removes the figures read from the old file, so Container Orders Prices, Containers Info and the containers list no longer show them.',
					),
					array(
						'type' => 'new',
						'text' => 'Containers Info has a new "Order totals with VAT" card: for dealers, Lifetime Shutters and the whole container, the total excluding VAT, the VAT and the total including VAT, as charged on the orders (20% for a UK or Ireland delivery address). Repairs are not included.',
					),
					array(
						'type' => 'new',
						'text' => 'Containers Info has a new "Compared with the container page" card that puts its £ figures next to the Total £ of the container screen, line by line. The orders are the same on both pages; Containers Info adds local delivery, while the container screen adds the value of the repaired items and the packing list orders that are not in the container.',
					),
				),
			),
			array(
				'date'    => '2026-12-18',
				'title'   => 'Faster pages and old files removed',
				'summary' => 'The product forms open faster, every page does less work in the background, dealer contact details on the map are protected, Silk White is available on more forms, the Tickets list shows company names, buildout is priced the same way everywhere, and unused old files are gone.',
				'items'   => array(
					array(
						'type' => 'fix',
						'text' => 'Add Shutter (all materials) and Individual Bay open about 1.7 seconds faster: the page waited for a drawing file that did not exist before showing the form. Drawing works as before.',
					),
					array(
						'type' => 'change',
						'text' => 'Every page does less work in the background: the map is loaded only on Dealers On Map, the image upload only on Add Repair and on repair pages, and the page no longer asks the server again after loading to refresh a cart box that is never shown. On a phone, the cart count at the bottom of the screen updates when the next page opens.',
					),
					array(
						'type' => 'fix',
						'text' => 'Dealer names, phone numbers and postcodes used by Dealers On Map are now available only to the accounts that can open that page. Before, they could be requested without logging in.',
					),
					array(
						'type' => 'fix',
						'text' => 'Silk White is now in the Hinge Colour list on Shutter & Blackout Blind and Individual Bay, for the same materials as on Add Shutter.',
					),
					array(
						'type' => 'fix',
						'text' => 'Buildout on the tablet app is now priced like on the website for frames P4023B, P4008W and 4108C: when the frame depth plus the buildout is over 100 mm, the 20% deep buildout charge applies. Before, the app charged the standard buildout rate for these frames.',
					),
					array(
						'type' => 'fix',
						'text' => 'The Container Orders Prices box charged 20% deep buildout on every item with a buildout when it calculated a USD price. It now uses the same rule and frame depths as the website. Saved order prices are unchanged; only the differences shown for items without a saved USD price can change.',
					),
					array(
						'type' => 'change',
						'text' => 'In the Tickets list, the Contact column shows the account\'s display name (for dealers usually the company name) instead of the person\'s first and last name. Emails and the ticket page are unchanged.',
					),
					array(
						'type' => 'change',
						'text' => 'Old files that nothing used were removed, including old pages that could change product prices or delete products without logging in, unused PDF libraries and backup copies.',
					),
				),
			),
			array(
				'date'    => '2026-12-14',
				'title'   => 'Group reports and restricted accounts',
				'summary' => 'The group report pages have a new layout, an account can be limited to the dealers of one group, dealer groups can be renamed, and the container prices box opens again.',
				'items'   => array(
					array(
						'type' => 'change',
						'text' => 'Groups Portfolio, Groups Portfolio SQM and Frame Type Statistics have a new layout: quick period buttons, a summary at the top (total SQM, active dealers, orders, SQM by material) and a dealers table whose header, dealer column and totals row stay in place while you scroll. Figures are the same as before.',
					),
					array(
						'type' => 'fix',
						'text' => 'On Frame Type Statistics the Top 10 chart, column sorting and CSV download work again; they never loaded in the admin area.',
					),
					array(
						'type' => 'new',
						'text' => 'An account can be limited to one dealer group. Michael McDermott now sees only the dealers of his group on Groups Portfolio, Groups Portfolio SQM and Dealers List Info, and can read and write dealer notes only for those dealers.',
					),
					array(
						'type' => 'new',
						'text' => 'Users > Dealer Groups (administrators only) lists the dealer groups with their number of dealers and renames a group. The dealers, the group chosen on each dealer profile and the limited accounts follow the new name. Names already used by a price setting, and the groups the site relies on by name, cannot be used.',
					),
					array(
						'type' => 'change',
						'text' => 'Outsider accounts no longer have App Carts in the admin menu; opening an App Carts link takes them to another page. Accounts that are only Outsider also no longer see Profile, Login Security and My Express Orders in the menu. The "Allow SSO Access" box on the user profile still gives Express access.',
					),
					array(
						'type' => 'fix',
						'text' => 'Switching to the Express site is now checked on the server too, so only accounts that see the My Express Orders button can use it.',
					),
					array(
						'type' => 'fix',
						'text' => 'The Container Orders Prices box opens again after the invoice CSV is read, instead of stopping the container page with an error, for items with locks or ring pulls and no count. Totals are the same.',
					),
				),
			),
			array(
				'date'    => '2026-12-10',
				'title'   => 'Containers Info and invoice CSV',
				'summary' => 'The Containers Info page opens again with a clearer layout, and reading a container invoice CSV works again.',
				'items'   => array(
					array(
						'type' => 'fix',
						'text' => 'Containers Info no longer stops after "Dealers Performance GBP", including for containers with no orders or with a repair whose original order was deleted.',
					),
					array(
						'type' => 'change',
						'text' => 'Containers Info has a new layout: a container picker at the top, a summary line (orders, repairs, whether the invoice CSV was read) and one card per section, with the main total highlighted. Amounts have 2 decimals and a thousands separator. Figures and section order are the same.',
					),
					array(
						'type' => 'fix',
						'text' => 'Read CSV in the container Deliveries Invoice CSV box works again; invoice rows with an empty amount stopped it and nothing was saved.',
					),
					array(
						'type' => 'change',
						'text' => 'Reading container CSV files now works only for logged-in users who can edit the container, and only for the CSV files uploaded to that container. The box shows the result or the error.',
					),
				),
			),
			array(
				'date'    => '2026-12-03',
				'title'   => 'Stile choices and page errors',
				'summary' => 'Stile and Installation Style choices carry over correctly again, several pages that showed a critical error open again, and admin text is back to the standard WordPress size.',
				'items'   => array(
					array(
						'type' => 'fix',
						'text' => 'When you add another item or edit an existing one, the chosen stile shows as selected again on the Shutter and Individual Bay forms. For Ecowood, Biowood, BiowoodPlus and Basswood it was ticked in a hidden list, so nothing looked selected.',
					),
					array(
						'type' => 'fix',
						'text' => 'A new Individual Bay item now starts with the Installation Style of the first item in the order, as the Shutter form already did.',
					),
					array(
						'type' => 'fix',
						'text' => 'The 41mm beaded stiles (1002M, 1004M, 1006M) for BiowoodPlus, Basswood and BasswoodPlus no longer disappear from the Individual Bay form when the material changes, and they now appear on the shutter drawing.',
					),
					array(
						'type' => 'fix',
						'text' => 'Delivery ETA, Order History and Repairs open again for accounts that are not dealers, employees or salesmen, and for dealers with no employees, instead of showing "There has been a critical error". Dealers, employees and salesmen see the same orders as before.',
					),
					array(
						'type' => 'fix',
						'text' => 'A repair whose original order has been deleted no longer stops the Delivery ETA and Repairs pages; that row is skipped.',
					),
					array(
						'type' => 'fix',
						'text' => 'Add New Container, and any container with no orders yet, no longer shows a critical error in the Container Orders box.',
					),
					array(
						'type' => 'fix',
						'text' => 'The order edit page heading shows the LF number again, for example "Order LF026476" instead of "Order #26476".',
					),
					array(
						'type' => 'fix',
						'text' => 'Text in the admin area uses the standard WordPress size and weight again: usernames on the Users list no longer look larger and bolder than the other columns, and ticket titles on the Tickets list no longer look bolder. Tables and text on Users Graphics, Groups, Users Orders and the Container Orders box are back to the standard, slightly smaller size; buttons are unchanged.',
					),
					array(
						'type' => 'new',
						'text' => 'This Release notes page under Shutter Module lists what changed and what was fixed in each release, newest first.',
					),
				),
			),
			array(
				'date'    => '2026-11-30',
				'title'   => 'Container lists and resent PDFs',
				'summary' => 'Loading orders into a container is more reliable and reports what happened, and resent order PDFs no longer carry the admin Edit column.',
				'items'   => array(
					array(
						'type' => 'fix',
						'text' => 'Load LF-s list on a container no longer fails for orders that have never been in a container.',
					),
					array(
						'type' => 'change',
						'text' => 'The LF lists accept references separated by commas, spaces, tabs or new lines, in lower or upper case, with a name after the reference (for example "LF026521 - Name"). Other words and numbers in the list are ignored.',
					),
					array(
						'type' => 'new',
						'text' => 'After Load LF-s list or Change LF-s status list, the container box shows how many orders were added or changed, which references were not found, and an error message if the request fails. It also lists the orders already in the container.',
					),
					array(
						'type' => 'change',
						'text' => 'Both container list actions now work only for logged-in users who can edit the container.',
					),
					array(
						'type' => 'fix',
						'text' => 'Order PDFs resent with Send Mail from the admin order page no longer include the admin Edit column.',
					),
				),
			),
			array(
				'date'    => '2026-11-27',
				'title'   => 'Faster My Orders page',
				'summary' => 'The My Orders page loads faster for dealers.',
				'items'   => array(
					array(
						'type' => 'change',
						'text' => 'My Orders loads faster for dealers: the m2 sales chart reads only the last 12 months. Administrators and other accounts with no order list now see an empty orders table instead of the latest 250 orders of the whole site.',
					),
				),
			),
			array(
				'date'    => '2026-11-26',
				'title'   => 'Checkout and emails after server upgrade',
				'summary' => 'Placing orders and sending order emails work again after the server upgrade, with smaller fixes to the cart tables, the orders list and the app cart.',
				'items'   => array(
					array(
						'type' => 'fix',
						'text' => 'Placing an order works again after the server upgrade. Before, it could fail and leave an empty pending order.',
					),
					array(
						'type' => 'fix',
						'text' => 'Checkout no longer stops with "No shipping method has been selected" when a cart gets no shipping rate; a £0 "By Sea" rate is used instead.',
					),
					array(
						'type' => 'fix',
						'text' => 'Order emails are sent again on Place order, on Send Mail from the admin order page and for revised orders. They had stopped because the order PDF could not be built after the server upgrade.',
					),
					array(
						'type' => 'fix',
						'text' => 'The Clone button of Individual Bay items in the cart and order tables now opens the Individual Bay form; its link was broken. Items that cannot be cloned no longer show the button.',
					),
					array(
						'type' => 'change',
						'text' => 'The orders list (WooCommerce > Orders) shows the customer account name after the LF number instead of the billing name, in a smaller font.',
					),
					array(
						'type' => 'fix',
						'text' => 'In the app cart item table, the Qty and Total columns use the item quantity (at least 1) instead of showing warnings.',
					),
				),
			),
			array(
				'date'    => '2026-11-18',
				'title'   => 'Other colour order totals',
				'summary' => 'Orders with Other colour total correctly again, and two people can work on the same order at once.',
				'items'   => array(
					array(
						'type' => 'fix',
						'text' => 'Orders with "Other colour" are no longer treated as POS orders, so the total includes sea freight and its VAT again: at checkout, on Recalculate Order and when an admin edits an item.',
					),
					array(
						'type' => 'fix',
						'text' => 'When an admin edits an item on an order, lines of £1,000 or more no longer break the VAT, and Other colour lines keep their quantity.',
					),
					array(
						'type' => 'change',
						'text' => 'Two people can keep the same order open in wp-admin without the "currently editing" take-over prompt. If both press Update, the last save wins.',
					),
				),
			),
			array(
				'date'    => '2026-11-05',
				'title'   => 'Resent PDFs and Anyhoo emails',
				'summary' => 'Order PDFs resent from the admin order page include the customer details, and Kevin no longer receives the Anyhoo emails.',
				'items'   => array(
					array(
						'type' => 'fix',
						'text' => 'Order PDFs resent with Send Mail from the admin order page now include the customer table (customer, client details, order date, reference, address, contact), like the PDF sent with a new order.',
					),
					array(
						'type' => 'change',
						'text' => 'Kevin is removed from the Anyhoo order emails and ticket replies, and Han replaces Kevin in the email greetings.',
					),
				),
			),
			array(
				'date'    => '2026-10-21',
				'title'   => 'Faster edit screens, correct report totals',
				'summary' => 'Edit screens in wp-admin open quickly, two report totals add up correctly, each user can be suspended separately, and Anyhoo emails go to Kevin and Han.',
				'items'   => array(
					array(
						'type' => 'fix',
						'text' => 'Order, page and product edit screens in wp-admin open quickly again; they took about 22 seconds because of the Custom Fields box.',
					),
					array(
						'type' => 'fix',
						'text' => 'Users Graphics page: monthly SQM is added up as plain numbers instead of formatted text, so months of 1,000 SQM or more are counted correctly.',
					),
					array(
						'type' => 'fix',
						'text' => 'Container Orders Prices box: the repair order total is kept as a number before it is added up, instead of a comma-formatted value.',
					),
					array(
						'type' => 'fix',
						'text' => '"Suspended Dealer? (no add orders)" can now be set and cleared on employee and salesman profiles, so each user is suspended or reactivated separately.',
					),
					array(
						'type' => 'change',
						'text' => 'Anyhoo order emails (Cancelled, On hold, order CSV for favourite dealers) and ticket replies go to Kevin and Han instead of Caroline.',
					),
				),
			),
			array(
				'date'    => '2026-10-16',
				'title'   => 'Per-material pricing fixes',
				'summary' => 'Price fields are checked when saved, per-material rates are used the same way in GBP and USD, and each item keeps the rates it was priced with.',
				'items'   => array(
					array(
						'type' => 'fix',
						'text' => 'Price fields on user profiles and in the global settings are checked on save: a comma decimal is accepted and values are rounded to 2 decimals. Negative or non-numeric values are rejected and the old value is kept.',
					),
					array(
						'type' => 'fix',
						'text' => 'The Pound and Dollar tabs of the global price settings can only be saved by administrators.',
					),
					array(
						'type' => 'change',
						'text' => 'G-post and Tracked extra tracks use a per-material rate set at any level, dealer or global. The default 3% and £71/m apply only when no rate is set anywhere.',
					),
					array(
						'type' => 'change',
						'text' => 'USD prices now include the Inside and G-post charges when a USD rate is set for them, and the USD colour surcharge can be set per material. USD for 4008T, T-post blackout and B-post blackout can be set per user and per material and is copied to employees.',
					),
					array(
						'type' => 'change',
						'text' => 'Biowood and BiowoodPlus locks use the per-material Lock rate when one is set, otherwise a fixed £58. A negative per-material rate counts as 0.',
					),
					array(
						'type' => 'fix',
						'text' => 'When an admin adds an item to a customer\'s existing order, the item is priced with that customer\'s rates.',
					),
					array(
						'type' => 'new',
						'text' => 'Each item keeps the rates it was priced with, and the order item table shows them. 4008T, Bay Angle on slim posts, Lock, Arched and Shaped styles and B-post buildout now show what was charged.',
					),
				),
			),
			array(
				'date'    => '2026-10-11',
				'title'   => 'Login, cart limit and stiles',
				'summary' => 'Login problems are fixed, each user can keep up to 100 unfinished orders, and the Shutter & Blackout Blind form lists all Basswood stiles.',
				'items'   => array(
					array(
						'type' => 'fix',
						'text' => 'A failed login shows the error message instead of silently returning to the login page.',
					),
					array(
						'type' => 'fix',
						'text' => 'Logged-out users are sent to the login page without the browser remembering the redirect, which kept sending some users back to the login page.',
					),
					array(
						'type' => 'new',
						'text' => 'Each user can keep up to 100 unfinished orders on My Orders; a message is shown when the limit is reached.',
					),
					array(
						'type' => 'fix',
						'text' => 'The Shutter & Blackout Blind form lists the 41mm beaded stiles (1002M, 1004M, 1006M) for Basswood and BasswoodPlus, and the saved stile is pre-selected when a Basswood or BasswoodPlus item is edited.',
					),
					array(
						'type' => 'change',
						'text' => 'If the chosen Shutter Colour is not available for a newly chosen material, the colour is cleared and the Colour panel header shows a red "Shutter Colour: please choose again" tag, instead of the panel opening on its own.',
					),
				),
			),
			array(
				'date'    => '2026-03-31',
				'title'   => 'Tablet app Basswood orders',
				'summary' => 'Basswood and BasswoodPlus items sent from the tablet app reach the order again.',
				'items'   => array(
					array(
						'type' => 'fix',
						'text' => 'Basswood and BasswoodPlus items sent from the tablet app were created but not added to the app cart, which left the order table empty. They are now added, with the correct USD price.',
					),
				),
			),
			array(
				'date'    => '2026-02-26',
				'title'   => 'Repair email resend and history',
				'summary' => 'Repair notification emails can be resent from the repair order, and every send is recorded.',
				'items'   => array(
					array(
						'type' => 'new',
						'text' => 'A Send Repair Email box on the repair order lets you resend the notification email.',
					),
					array(
						'type' => 'new',
						'text' => 'Each send is recorded with the date and time, the result and the user who sent it.',
					),
					array(
						'type' => 'new',
						'text' => 'Repair notification emails carry the repair images as attachments.',
					),
					array(
						'type' => 'fix',
						'text' => 'Updating a product in the configurator no longer fails with "Invalid security token", and saving no longer hangs when a warning appeared in the reply.',
					),
				),
			),
			array(
				'date'    => '2026-02-11',
				'title'   => 'Group dashboard and tables',
				'summary' => 'The Group pages in wp-admin get a new look and tables you can search, sort and export.',
				'items'   => array(
					array(
						'type' => 'new',
						'text' => 'The Group Dashboard has a new look: gradient chart columns, cards, styled headers and totals.',
					),
					array(
						'type' => 'new',
						'text' => 'The admin Group pages have tables with search, sorting and export (Copy, CSV, Excel, Print).',
					),
					array(
						'type' => 'fix',
						'text' => 'The tables load on the admin Group pages and on every tab without errors.',
					),
					array(
						'type' => 'fix',
						'text' => 'The Month column sorts by date and the Month SQM tab sorts by number, instead of alphabetically.',
					),
					array(
						'type' => 'change',
						'text' => 'Months with no orders are shown in muted text.',
					),
				),
			),
		);
	}
}
