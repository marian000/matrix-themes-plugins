<?php
/**
 * Display helpers for the container edit screen (Container Orders and Container Orders Prices boxes).
 *
 * Output only: nothing here changes a calculation or a saved value. Plan: docs/container-edit-page-redesign-plan.md.
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Severity of a site vs CSV difference, for display: match (0 at the displayed precision),
 * minor (up to $1.00 / 0.05 m2) or major. Visual triage only; any nonzero difference stays visible.
 *
 * @param float  $diff Difference as computed by the view (site - CSV).
 * @param string $unit 'usd' or 'sqm'.
 * @return string CSS class: diff-match, diff-minor or diff-major.
 */
function matrix_container_diff_severity($diff, $unit = 'usd')
{
	$minor_max = ($unit === 'sqm') ? 0.05 : 1.00;
	$abs = abs(round(floatval($diff), 2));

	if ($abs == 0) {
		return 'diff-match';
	}
	return ($abs <= $minor_max) ? 'diff-minor' : 'diff-major';
}

/**
 * Money for display: $1,234.50, -$0.31 written with a minus sign, +$0.08 when signed.
 *
 * @param float $value  Amount.
 * @param bool  $signed Show + for a positive amount (differences).
 * @return string
 */
function matrix_container_money($value, $signed = false)
{
	$value = round(floatval($value), 2);
	$text = '$' . number_format(abs($value), 2, '.', ',');

	if ($value < 0) {
		return '&minus;' . $text;
	}
	if ($signed && $value > 0) {
		return '+' . $text;
	}
	return $text;
}

/**
 * Signed number for display (SQM differences): +0.08, -0.31 written with a minus sign, 0.00.
 *
 * @param float $value    Number.
 * @param int   $decimals Decimals shown.
 * @return string
 */
function matrix_container_signed_number($value, $decimals = 2)
{
	$value = round(floatval($value), $decimals);
	$text = number_format(abs($value), $decimals, '.', ',');

	if ($value < 0) {
		return '&minus;' . $text;
	}
	if ($value > 0) {
		return '+' . $text;
	}
	return $text;
}

/**
 * CSV amount cell content: the value read from the invoice CSV as before, or a dash when the CSV has no line for it.
 *
 * @param mixed $value Value from csv_orders_invoice_array, null when missing.
 * @return string HTML.
 */
function matrix_container_csv_amount($value)
{
	if ($value === null || $value === '') {
		return '<span class="matrix-no-csv" title="No line for this item in the invoice CSV">&mdash;</span>';
	}
	return is_numeric($value) ? matrix_container_money($value) : '$' . esc_html($value);
}

/**
 * Order status badge, WooCommerce style.
 *
 * @param string $status Status slug without wc- (pending, inproduction, ...).
 * @return string HTML.
 */
function matrix_container_status_badge($status)
{
	$status = (string) $status;
	if ($status === '') {
		return '';
	}
	$name = function_exists('wc_get_order_status_name') ? wc_get_order_status_name($status) : $status;

	return '<span class="matrix-status matrix-status-' . esc_attr(sanitize_html_class($status)) . '">' . esc_html($name) . '</span>';
}

/**
 * Whether the CSV has a value for this cell (a line was read for the item / order).
 *
 * @param mixed $value Value from a csv_orders_* array, null when missing.
 * @return bool
 */
function matrix_container_has_csv($value)
{
	if (is_array($value)) {
		return !empty($value);
	}
	return $value !== null && $value !== '';
}

/**
 * Class of a difference cell: its severity, or diff-nocsv when there is nothing to compare with
 * (the computed difference is then the full site amount, not a discrepancy).
 *
 * @param float  $diff    Difference as computed by the view.
 * @param bool   $has_csv Whether the CSV has a line for it.
 * @param string $unit    'usd' or 'sqm'.
 * @return string
 */
function matrix_container_diff_class($diff, $has_csv, $unit = 'usd')
{
	return $has_csv ? matrix_container_diff_severity($diff, $unit) : 'diff-nocsv';
}

/**
 * Text of a $ difference cell: the signed amount, or "No CSV" when there is nothing to compare with.
 *
 * @param float $diff    Difference as computed by the view.
 * @param bool  $has_csv Whether the CSV has a line for it.
 * @return string HTML.
 */
function matrix_container_diff_money($diff, $has_csv)
{
	if (!$has_csv) {
		return '<span class="matrix-no-csv">No CSV</span>';
	}
	return matrix_container_money($diff, true);
}

/**
 * Row classes for Container Orders Prices so that the items of one order share a background and the
 * orders alternate (white / grey), instead of a zebra per row. Call it for every row, in output order,
 * with the key of the order the row belongs to; the first row of each order also gets matrix-group-start.
 *
 * @param string $key Group key (container order or repair post ID; "extra-<order ID>" for CSV-only orders).
 * @return string CSS classes.
 */
function matrix_container_group_row_class($key)
{
	static $last_key = null;
	static $odd = false;

	$key = (string) $key;
	$start = false;
	if ($key !== $last_key) {
		$odd = !$odd;
		$last_key = $key;
		$start = true;
	}

	return ($odd ? 'matrix-group-odd' : 'matrix-group-even') . ($start ? ' matrix-group-start' : '');
}

/**
 * State of one container CSV for display: no file, uploaded but not read, read, or read from a file that is
 * no longer linked (containers reset before the invoice reset also deleted the figures).
 *
 * @param int    $container_id Container post ID.
 * @param string $path_key     Meta key of the uploaded file path.
 * @param array  $data_keys    Meta keys of the figures read from it.
 * @return array{state: string, label: string, file: string}
 */
function matrix_container_csv_state($container_id, $path_key, $data_keys)
{
	$path = (string) get_post_meta($container_id, $path_key, true);
	$has_data = false;
	foreach ($data_keys as $data_key) {
		$data = get_post_meta($container_id, $data_key, true);
		if (is_array($data) && !empty($data)) {
			$has_data = true;
			break;
		}
	}

	if ($has_data && $path !== '') {
		return array('state' => 'read', 'label' => 'Read', 'file' => basename($path));
	}
	if ($has_data) {
		return array('state' => 'stale', 'label' => 'Figures from a previous file', 'file' => '');
	}
	if ($path !== '') {
		return array('state' => 'uploaded', 'label' => 'Uploaded, not read', 'file' => basename($path));
	}
	return array('state' => 'none', 'label' => 'No file', 'file' => '');
}

/**
 * Summary panel under the title of the container edit screen (styles of the report pages, mx-report-styles.php).
 * The figures are filled in by js/container-admin.js from the data-* attributes of the Container Orders and
 * Container Orders Prices tables, so nothing is computed twice; GBP is only there for users who may see it.
 *
 * @param WP_Post $post Post being edited.
 */
function matrix_container_summary_render($post)
{
	if (!$post || $post->post_type !== 'container' || $post->post_status === 'auto-draft') {
		return;
	}

	$packing = matrix_container_csv_state($post->ID, 'csv_upload_path', array('csv_orders_array', 'csv_orders_array_repair'));
	$invoice = matrix_container_csv_state($post->ID, 'csv_upload_path_invoice', array('csv_orders_invoice_array'));
	$deliveries_start = (string) get_post_meta($post->ID, 'delivereis_start', true);
	$show_gbp = !current_user_can('china_admin');

	include get_stylesheet_directory() . '/includes/templates/mx-report-styles.php';
	?>
	<div class="mx-gp matrix-container-summary" id="matrix-container-summary">
		<div class="mx-gp-summary">
			<section class="mx-gp-card">
				<header class="mx-gp-card-head">
					<h2>Container</h2>
					<span><?php echo $deliveries_start !== '' ? 'Deliveries start: ' . esc_html($deliveries_start) : 'Deliveries start not set'; ?></span>
				</header>
				<div class="mx-gp-kpis">
					<div class="mx-gp-kpi is-key">
						<div class="mx-gp-kpi-label">Orders</div>
						<div class="mx-gp-kpi-value" data-kpi="orders">-</div>
					</div>
					<div class="mx-gp-kpi">
						<div class="mx-gp-kpi-label">Repairs</div>
						<div class="mx-gp-kpi-value" data-kpi="repairs">-</div>
					</div>
					<div class="mx-gp-kpi">
						<div class="mx-gp-kpi-label">SQM <span class="matrix-kpi-note">site / packing list</span></div>
						<div class="mx-gp-kpi-value" data-kpi="sqm">-</div>
					</div>
					<div class="mx-gp-kpi">
						<div class="mx-gp-kpi-label"><?php echo $show_gbp ? 'Total $ / £' : 'Total $'; ?> <span class="matrix-kpi-note">Container Orders</span></div>
						<div class="mx-gp-kpi-value" data-kpi="totals">-</div>
					</div>
				</div>
			</section>

			<section class="mx-gp-card">
				<header class="mx-gp-card-head">
					<h2>Invoice check</h2>
					<span>Container Orders Prices, site against the invoice CSV</span>
				</header>
				<div class="mx-gp-kpis">
					<div class="mx-gp-kpi is-key">
						<div class="mx-gp-kpi-label">Full payment (site)</div>
						<div class="mx-gp-kpi-value" data-kpi="payment">-</div>
					</div>
					<div class="mx-gp-kpi">
						<div class="mx-gp-kpi-label">Invoice CSV</div>
						<div class="mx-gp-kpi-value" data-kpi="payment-csv">-</div>
					</div>
					<div class="mx-gp-kpi">
						<div class="mx-gp-kpi-label">Difference <span class="matrix-kpi-note">site &minus; CSV</span></div>
						<div class="mx-gp-kpi-value" data-kpi="payment-diff">-</div>
					</div>
					<div class="mx-gp-kpi">
						<div class="mx-gp-kpi-label">Orders with a difference</div>
						<div class="mx-gp-kpi-value" data-kpi="diff-orders">-</div>
					</div>
				</div>
			</section>
		</div>

		<section class="mx-gp-card">
			<div class="mx-gp-card-body mx-gp-toolbar matrix-summary-bar">
				<div class="matrix-csv-states">
					<?php foreach (array('Packing list' => $packing, 'Invoice' => $invoice) as $csv_name => $csv_state) { ?>
						<span class="matrix-csv-state is-<?php echo esc_attr($csv_state['state']); ?>"<?php echo $csv_state['file'] !== '' ? ' title="' . esc_attr($csv_state['file']) . '"' : ''; ?>>
							<span class="matrix-csv-state-dot" aria-hidden="true"></span>
							<strong><?php echo esc_html($csv_name); ?>:</strong> <?php echo esc_html($csv_state['label']); ?>
						</span>
					<?php } ?>
				</div>
				<div class="matrix-summary-links">
					<a class="mx-gp-ghost" href="#cintainer-orders"><span class="dashicons dashicons-list-view" aria-hidden="true"></span>Container Orders</a>
					<a class="mx-gp-ghost" href="#cintainer-orders-prices"><span class="dashicons dashicons-money-alt" aria-hidden="true"></span>Container Orders Prices</a>
				</div>
			</div>
		</section>
	</div>
	<?php
}

add_action('edit_form_after_title', 'matrix_container_summary_render');

if (!function_exists('matrix_container_orders_row_totals')) {
    /**
     * SQM, $ and £ of one row.
     *
     * Order: every item except POS (categories 20, 34). Awning items read awning_sqm /
     * final_price_china from the order item (the product is a shared dummy), as the order
     * recalculation does. £ = order subtotal (excl. VAT and shipping).
     *
     * Repair ($repair_id > 0): only the repaired items, i.e. the ones with a warranty answer on the
     * repair; $ only for those not under warranty (same rule as Container Orders Prices); £ = the
     * GBP value of the repaired items, i.e. their line subtotals on the original order (excl. VAT
     * and shipping, like the order rows), under warranty or not. A repair saved without warranty
     * answers counts every item, as before.
     * Repair post not found ($repair_id === 0): nothing to count.
     *
     * @param WC_Order $order     The order (for a repair: the original order).
     * @param int|null $repair_id null for an order, the repair post ID for a repair.
     * @return array{sqm: float, usd: float, gbp: float}
     */
    function matrix_container_orders_row_totals($order, $repair_id = null)
    {
        $totals = array('sqm' => 0.0, 'usd' => 0.0, 'gbp' => 0.0);
        $repaired_gbp = 0.0;
        if ($repair_id === 0) {
            return $totals;
        }

        $warranty = array();
        if ($repair_id) {
            $warranty = get_post_meta($repair_id, 'warranty', true);
            if (!is_array($warranty)) {
                $warranty = array();
            }
        }

        foreach ($order->get_items() as $item_id => $item) {
            if ($repair_id && $warranty && !isset($warranty[$item_id])) {
                continue; // not part of this repair
            }
            $product_id = $item->get_product_id();
            if ($product_id && function_exists('matrix_is_pos_product') && matrix_is_pos_product($product_id)) {
                continue;
            }
            $qty = $item->get_quantity();

            $awning_price = $item->get_meta('final_price_uk', true);
            if ($awning_price !== '' && $awning_price !== null) {
                $item_sqm = floatval($item->get_meta('awning_sqm', true));
                $item_usd = floatval($item->get_meta('final_price_china', true));
            } else {
                $item_sqm = floatval(get_post_meta($product_id, 'property_total', true));
                $item_usd = floatval(get_post_meta($product_id, 'dolar_price', true));
            }

            $totals['sqm'] += $item_sqm * $qty;
            $repaired_gbp += floatval($item->get_subtotal());
            if (!$repair_id || !$warranty || ($warranty[$item_id] ?? '') === 'No') {
                $totals['usd'] += $item_usd * $qty;
            }
        }

        $totals['gbp'] = $repair_id ? $repaired_gbp : floatval($order->get_subtotal());

        return $totals;
    }
}

if (!function_exists('matrix_container_orders_rows')) {
    /**
     * Rows of the Container Orders box (views/container-orders.php), also used by Containers Info to show
     * the same £ figures: the container's orders, then their repairs, then the packing list CSV orders and
     * repairs not in the container (extra = green rows), then one row for CSV order numbers not on the site.
     *
     * @param int $container_id Container post ID.
     * @return array array('rows' => list of rows, 'csv_read' => bool). Row: type 'order' | 'repair' | 'unknown',
     *               link, label, order (WC_Order|null), repair_id, csv_sqm, csv_cartons, extra.
     */
    function matrix_container_orders_rows($container_id)
    {
        $container_orders = get_post_meta($container_id, 'container_orders', true);
        // container fara comenzi: meta lipseste si get_post_meta() intoarce '' (arsort pe string = fatal pe PHP 8)
        if (!is_array($container_orders)) {
            $container_orders = array();
        }
        arsort($container_orders);
        $container_ids = array_map('intval', $container_orders);
        $current_container_id = $container_id;

        // packing list CSV (ajax/csv-container-compare.php): order ID => SQM / cartons; '' = order number not found on the site
        $csv_orders_array = get_post_meta($container_id, 'csv_orders_array', true);
        $csv_orders_array_cartons = get_post_meta($container_id, 'csv_orders_array_cartons', true);
        $csv_orders_array_repair = get_post_meta($container_id, 'csv_orders_array_repair', true);
        $csv_orders_array_cartons_repair = get_post_meta($container_id, 'csv_orders_array_cartons_repair', true);
        foreach (array('csv_orders_array', 'csv_orders_array_cartons', 'csv_orders_array_repair', 'csv_orders_array_cartons_repair') as $csv_var) {
            if (!is_array($$csv_var)) {
                $$csv_var = array(); // CSV not read yet, or no line of that type
            }
        }
        $csv_read = !empty($csv_orders_array) || !empty($csv_orders_array_repair);

        /*
         * Rows: array(type 'order' | 'repair' | 'unknown', edit link post ID, label, WC_Order|null,
         * repair ID|null, CSV SQM (null = not in the CSV), CSV cartons, extra = green row)
         */
        $rows = array();

        // 1) orders of the container, 2) their repairs (same order as before: all orders, then all repairs)
        $repair_rows = array();
        foreach ($container_orders as $post_id) {
            $post_id = (int) $post_id;
            if (get_post_type($post_id) == 'order_repair') {
                $order_original = (int) get_post_meta($post_id, 'order-id-original', true);
                $order = wc_get_order($order_original);
                if (!$order) {
                    continue;
                }
                $repair_rows[] = array(
                    'type' => 'repair', 'link' => $post_id, 'label' => 'LFR' . $order->get_order_number(), 'order' => $order,
                    'repair_id' => $post_id,
                    'csv_sqm' => $csv_orders_array_repair[$order_original] ?? null,
                    'csv_cartons' => $csv_orders_array_cartons_repair[$order_original] ?? '',
                    'extra' => false,
                );
            } else {
                $order = wc_get_order($post_id);
                if (!$order) {
                    continue;
                }
                $rows[] = array(
                    'type' => 'order', 'link' => $post_id, 'label' => 'LF0' . $order->get_order_number(), 'order' => $order,
                    'repair_id' => null,
                    'csv_sqm' => $csv_orders_array[$post_id] ?? null,
                    'csv_cartons' => $csv_orders_array_cartons[$post_id] ?? '',
                    'extra' => false,
                );
            }
        }
        $rows = array_merge($rows, $repair_rows);

        // 3) green rows: in the CSV but not in the container
        foreach ($csv_orders_array as $csv_order_id => $csv_sqm) {
            if ((int) $csv_order_id <= 0 || in_array((int) $csv_order_id, $container_ids, true)) {
                continue;
            }
            $order = wc_get_order((int) $csv_order_id);
            if (!$order) {
                continue;
            }
            $rows[] = array(
                'type' => 'order', 'link' => (int) $csv_order_id, 'label' => 'LF0' . $order->get_order_number(), 'order' => $order,
                'repair_id' => null,
                'csv_sqm' => $csv_sqm,
                'csv_cartons' => $csv_orders_array_cartons[$csv_order_id] ?? '',
                'extra' => true,
            );
        }
        global $wpdb;
        foreach ($csv_orders_array_repair as $csv_order_id => $csv_sqm) {
            if ((int) $csv_order_id <= 0) {
                continue;
            }
            $repair_ids = array_map('intval', $wpdb->get_col($wpdb->prepare(
                "SELECT post_id FROM $wpdb->postmeta WHERE meta_key = 'order-id-original' AND meta_value = %s",
                (string) (int) $csv_order_id
            )));
            if (array_intersect($repair_ids, $container_ids)) {
                continue; // the repair is in the container
            }
            $order = wc_get_order((int) $csv_order_id);
            if (!$order) {
                continue;
            }
            // the repair set to this container, else the latest one; 0 = no repair post on the site
            $repair_id = 0;
            foreach ($repair_ids as $candidate) {
                if ((string) get_post_meta($candidate, 'container_id', true) === (string) $current_container_id) {
                    $repair_id = $candidate;
                    break;
                }
            }
            if (!$repair_id && $repair_ids) {
                $repair_id = max($repair_ids);
            }
            $rows[] = array(
                'type' => 'repair', 'link' => $repair_id ?: (int) $csv_order_id, 'label' => 'LFR' . $order->get_order_number(), 'order' => $order,
                'repair_id' => $repair_id,
                'csv_sqm' => $csv_sqm,
                'csv_cartons' => $csv_orders_array_cartons_repair[$csv_order_id] ?? '',
                'extra' => true,
            );
        }

        // CSV lines whose order number was not found on the site (all under the '' key)
        if (isset($csv_orders_array['']) || isset($csv_orders_array_repair[''])) {
            $rows[] = array(
                'type' => 'unknown', 'link' => 0, 'label' => 'Order not found on the site', 'order' => null, 'repair_id' => null,
                'csv_sqm' => number_format(floatval($csv_orders_array[''] ?? 0) + floatval($csv_orders_array_repair[''] ?? 0), 2, '.', ''),
                'csv_cartons' => floatval($csv_orders_array_cartons[''] ?? 0) + floatval($csv_orders_array_cartons_repair[''] ?? 0),
                'extra' => true,
            );
        }

        return array('rows' => $rows, 'csv_read' => $csv_read);
    }
}
