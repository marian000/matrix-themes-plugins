<?php
/*
 * "Container Orders" meta box on the container edit screen.
 *
 * One row per order of the container (LF0), then its repairs (LFR), then the orders found in the
 * packing list CSV but not in the container (green rows). SQM and CSV SQM / cartons per row; $ and £
 * per row and in the footer (green rows included).
 */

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

$container_orders = get_post_meta(get_the_id(), 'container_orders', true);
// container fara comenzi: meta lipseste si get_post_meta() intoarce '' (arsort pe string = fatal pe PHP 8)
if (!is_array($container_orders)) {
    $container_orders = array();
}
arsort($container_orders);
$container_ids = array_map('intval', $container_orders);
$current_container_id = get_the_id();

// packing list CSV (ajax/csv-container-compare.php): order ID => SQM / cartons; '' = order number not found on the site
$csv_orders_array = get_post_meta(get_the_id(), 'csv_orders_array', true);
$csv_orders_array_cartons = get_post_meta(get_the_id(), 'csv_orders_array_cartons', true);
$csv_orders_array_repair = get_post_meta(get_the_id(), 'csv_orders_array_repair', true);
$csv_orders_array_cartons_repair = get_post_meta(get_the_id(), 'csv_orders_array_cartons_repair', true);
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

$sum_dolar_conatainer = 0;
$sum_conatainer = 0;
// display only: footer SQM / cartons and the counts of the summary panel (includes/container-display.php)
$sum_sqm_container = 0;
$sum_csv_sqm_container = 0;
$sum_cartons_container = 0;
$count_orders = 0;
$count_repairs = 0;
$count_extra = 0;
$count_unresolved = 0;
?>
<div class="matrix-ctable-wrap" tabindex="0" role="region" aria-label="Container orders">
    <table id="container-orders-table" class="matrix-ctable matrix-ctable-orders">
        <caption class="screen-reader-text">Container orders compared with the packing list CSV</caption>
        <thead>
        <tr>
            <th scope="col">Order</th>
            <th scope="col">Order Ref</th>
            <th scope="col">Date</th>
            <th scope="col">Status</th>
            <th scope="col">SQM</th>
            <th scope="col">CSV SQM</th>
            <th scope="col">CSV Cartons</th>
            <th scope="col">Diff SQM</th>
            <th scope="col">Total $</th>
            <?php if (!current_user_can('china_admin')) { ?>
                <th scope="col">Total £</th>
            <?php } ?>
        </tr>
        </thead>
        <tbody>

        <?php
        foreach ($rows as $row) {
            $order = $row['order'];
            $totals = $order ? matrix_container_orders_row_totals($order, $row['repair_id']) : array('sqm' => 0, 'usd' => 0, 'gbp' => 0);
            $sum_dolar_conatainer += $totals['usd'];
            $sum_conatainer += $totals['gbp'];
            $sum_sqm_container += $totals['sqm'];
            if ($row['csv_sqm'] !== null) {
                $sum_csv_sqm_container += floatval(str_replace(',', '', $row['csv_sqm']));
            }
            $sum_cartons_container += floatval($row['csv_cartons']);
            if ($row['type'] === 'unknown') {
                $count_unresolved++;
            } elseif ($row['extra']) {
                $count_extra++;
            } elseif ($row['type'] === 'repair') {
                $count_repairs++;
            } elseif ($row['type'] === 'order') {
                $count_orders++;
            }

            // CSV read but the order is not in it: compare with 0 (the factory did not list it); no CSV yet: no comparison
            $diff_sqm = null;
            if ($row['csv_sqm'] !== null) {
                // str_replace: containers read before 2026-12-18 hold "1,234.50"
                $diff_sqm = round($totals['sqm'], 2) - round(floatval(str_replace(',', '', $row['csv_sqm'])), 2);
            } elseif ($csv_read) {
                $diff_sqm = round($totals['sqm'], 2);
            }
            $diff_class = 'neutral';
            if ($diff_sqm !== null && round($diff_sqm, 2) < 0) {
                $diff_class = 'negative';
            } elseif ($diff_sqm !== null && round($diff_sqm, 2) > 0) {
                $diff_class = 'positive';
            }
            if ($diff_sqm !== null && $order) {
                $diff_class .= ' ' . matrix_container_diff_severity($diff_sqm, 'sqm');
            }

            $date_modified = $order ? $order->get_date_modified() : null;
            ?>
            <tr<?php echo $row['extra'] ? ' class="matrix-row-extra"' : ''; ?> data-status="<?php echo $order ? esc_attr($order->get_status()) : ''; ?>">
                <td>
                    <?php if ($row['link']) { ?>
                        <a href="<?php echo esc_url(admin_url('post.php?post=' . (int) $row['link'] . '&action=edit')); ?>"><?php echo esc_html($row['label']); ?></a>
                    <?php } else { ?>
                        <?php echo esc_html($row['label']); ?>
                    <?php } ?>
                    <?php if ($row['extra']) { ?>
                        <span class="matrix-badge matrix-badge-extra">Not in container</span>
                    <?php } ?>
                </td>
                <td><?php echo $order ? esc_html(get_post_meta($order->get_id(), 'cart_name', true)) : ''; ?></td>
                <td><?php echo $date_modified ? esc_html($date_modified->date('Y-m-d H:i:s')) : ''; ?></td>
                <td><?php echo $order ? matrix_container_status_badge($order->get_status()) : ''; ?></td>
                <td><?php echo $order ? number_format($totals['sqm'], 2) : ''; ?></td>
                <td><?php echo $row['csv_sqm'] !== null ? esc_html($row['csv_sqm']) : '<span class="matrix-no-csv">&mdash;</span>'; ?></td>
                <td><?php echo esc_html($row['csv_cartons']); ?></td>
                <td class="csv-diff-sum <?php echo esc_attr($diff_class); ?>"><?php
                    echo $diff_sqm !== null && $order ? matrix_container_signed_number($diff_sqm) : '';
                    ?></td>
                <td><?php echo matrix_container_money($totals['usd']); ?></td>
                <?php if (!current_user_can('china_admin')) { ?>
                    <td>£<?php echo number_format($totals['gbp'], 2); ?></td>
                <?php } ?>
            </tr>
            <?php
        }
        ?>

        </tbody>
        <tfoot>
        <tr class="matrix-total-row"
            data-orders="<?php echo (int) $count_orders; ?>"
            data-repairs="<?php echo (int) $count_repairs; ?>"
            data-extra="<?php echo (int) $count_extra; ?>"
            data-unresolved="<?php echo (int) $count_unresolved; ?>"
            data-sqm="<?php echo esc_attr(round($sum_sqm_container, 2)); ?>"
            data-csv-sqm="<?php echo $csv_read ? esc_attr(round($sum_csv_sqm_container, 2)) : ''; ?>"
            data-usd="<?php echo esc_attr(round($sum_dolar_conatainer, 2)); ?>"
            <?php if (!current_user_can('china_admin')) { ?>data-gbp="<?php echo esc_attr(round($sum_conatainer, 2)); ?>"<?php } ?>>
            <th scope="row">Total</th>
            <td></td>
            <td></td>
            <td></td>
            <td><?php echo number_format($sum_sqm_container, 2); ?></td>
            <td><?php echo $csv_read ? number_format($sum_csv_sqm_container, 2) : ''; ?></td>
            <td><?php echo $csv_read ? esc_html(round($sum_cartons_container, 2)) : ''; ?></td>
            <td></td>
            <td><?php echo matrix_container_money($sum_dolar_conatainer); ?></td>
            <?php if (!current_user_can('china_admin')) { ?>
                <td><?php echo '£' . number_format($sum_conatainer, 2); ?></td>
            <?php } ?>
        </tr>
        </tfoot>
    </table>
</div>
