<?php
/**
 * Containers > Containers Info.
 *
 *    1. In GBP din ordere:
 *    - suma itemurilor comandate
 *    - suma totală pe by train
 *    - suma totala pe Delivery local
 *    - suma totală pe container(fără tva)
 *    - din sumele de mai sus se exclud orderele puse de Mike dar se afiseaza separat
 *
 *    2. In USD din CSV-ul factură (al 2-lea):
 *    - suma itemurilor din factură, inclusiv LFR-uri, dar fără cele puse de Mike
 *    - suma orderelor puse de Mike se afiseaza separat
 *    - suma LFR-urilor se afiseaza separat
 */

if (!function_exists('matrix_ci_stat')) {
    /**
     * One figure of a Containers Info card.
     *
     * @param string $label Label above the figure.
     * @param string $value Formatted value.
     * @param string $state '' | 'key' (main figure of the card) | 'unused' (column kept for reference, struck through).
     */
    function matrix_ci_stat($label, $value, $state = '')
    {
        echo '<div class="mx-ci-stat' . ($state ? ' is-' . esc_attr($state) : '') . '">';
        echo '<div class="mx-ci-stat-label">' . esc_html($label);
        if ($state === 'unused') {
            echo ' <span class="mx-ci-tag">not used</span>';
        }
        echo '</div>';
        echo '<div class="mx-ci-stat-value">' . esc_html($value) . '</div>';
        echo '</div>';
    }

    /**
     * Money with 2 decimals and thousands separator (output only, never used in arithmetic).
     */
    function matrix_ci_money($value, $symbol)
    {
        return $symbol . number_format((float) $value, 2);
    }
}

$containers = get_posts(array(
    'posts_per_page' => -1,
    'post_type' => 'container',
    'post_status' => 'any',
    'fields' => 'ids'
));

$selected_container = isset($_POST['container']) ? absint($_POST['container']) : 0;
?>
<div class="wrap mx-ci">
    <div class="mx-ci-head">
        <div>
            <h1 class="mx-ci-title">Containers Info</h1>
            <p class="mx-ci-subtitle">Order totals in GBP and China invoice totals in USD for one container.</p>
        </div>
        <form action="" method="POST" class="mx-ci-picker">
            <label for="select-container">Container</label>
            <select id="select-container" name="container">
                <?php foreach ($containers as $container_id) { ?>
                    <option value="<?php echo (int) $container_id; ?>" <?php selected($selected_container, (int) $container_id); ?>><?php echo esc_html(get_the_title($container_id)); ?></option>
                <?php } ?>
            </select>
            <button type="submit" name="submit" value="Select" class="mx-ci-button">Show totals</button>
        </form>
    </div>
    <hr class="wp-header-end">
<?php

if (isset($_POST['container'])) {
    $container_id = $selected_container;

    $container_orders = get_post_meta($container_id, 'container_orders', true);
    // container fara comenzi: meta lipseste si get_post_meta() intoarce '' (arsort pe string = fatal pe PHP 8)
    if (!is_array($container_orders)) {
        $container_orders = array();
    }
    arsort($container_orders);
    $csv_orders_invoice_array = get_post_meta($container_id, 'csv_orders_invoice_array', true);

    // ------------------------------------------
    // comenzile containerului: shop_order si order_repair
    // ------------------------------------------
    $matrix_orders = array();
    $repair_orders = array();
    foreach ($container_orders as $key => $order_id) {
        if (get_post_type($order_id) == 'order_repair') {
            $repair_orders[] = $order_id;
        } elseif (get_post_type($order_id) == 'shop_order') {
            $matrix_orders[] = $order_id;
        }
    }

    // ------------------------------------------
    // GBP din ordere
    // ------------------------------------------
    $lifetime_orders = array();
    // net/vat/gross: the order total saved on each order (get_total()) and the VAT of its lines,
    // as charged (20% for GB/IE delivery, on items incl. train and on local delivery), never recalculated here
    $totals = array('nr_items' => 0, 'train_total' => 0, 'delivery_total' => 0, 'no_vat_total' => 0, 'net_total' => 0, 'vat_total' => 0, 'gross_total' => 0, 'orders' => 0, 'not_gbp' => 0);
    $totals_lifetime = array('nr_items' => 0, 'train_total' => 0, 'delivery_total' => 0, 'no_vat_total' => 0, 'net_total' => 0, 'vat_total' => 0, 'gross_total' => 0, 'orders' => 0, 'not_gbp' => 0);
    $totals_repairs = array('nr_items' => 0, 'train_total' => 0, 'delivery_total' => 0, 'no_vat_total' => 0, 'cost_total' => 0);
    foreach ($matrix_orders as $key => $order_id) {
        $company = get_post_meta($order_id, '_billing_company', true);

        $order = wc_get_order($order_id);
        // comanda stearsa: nu are ce sa adune
        if (!$order) {
            continue;
        }
        $count_items = $order->get_item_count();
        // meta goala = 0 (pe PHP 8 "int + ''" este fatal)
        $order_train = floatval(get_post_meta($order_id, 'order_train', true));
        $shipping_order = floatval($order->get_shipping_total());
        $subtotal = floatval($order->get_subtotal());
        $gross = floatval($order->get_total());
        // VAT from the item and delivery lines: the order-level total_tax is not refreshed by every recalculation
        // (35 of the 82 orders of container 290 kept an old value), while the lines and the order total are
        $vat = 0.0;
        foreach ($order->get_items(array('line_item', 'shipping', 'fee')) as $vat_item) {
            $vat += floatval($vat_item->get_total_tax());
        }
        $currency = (string) $order->get_currency();
        $is_gbp = ($currency === '' || $currency === 'GBP');

        if ($company === 'Lifetime Shutters') {
            $lifetime_orders[] = $order_id;

            $totals_lifetime['nr_items'] += $count_items;
            $totals_lifetime['train_total'] += $order_train;
            $totals_lifetime['delivery_total'] += $shipping_order;
            $totals_lifetime['no_vat_total'] += $subtotal;
            if ($is_gbp) {
                $totals_lifetime['orders']++;
                $totals_lifetime['net_total'] += $gross - $vat;
                $totals_lifetime['vat_total'] += $vat;
                $totals_lifetime['gross_total'] += $gross;
            } else {
                $totals_lifetime['not_gbp']++;
            }
        } else {
            $totals['nr_items'] += $count_items;
            $totals['train_total'] += $order_train;
            $totals['delivery_total'] += $shipping_order;
            $totals['no_vat_total'] += $subtotal;
            if ($is_gbp) {
                $totals['orders']++;
                $totals['net_total'] += $gross - $vat;
                $totals['vat_total'] += $vat;
                $totals['gross_total'] += $gross;
            } else {
                $totals['not_gbp']++;
            }
        }
    }
    foreach ($repair_orders as $key => $repair_id) {
        $order_original = get_post_meta($repair_id, 'order-id-original', true);
        $order = wc_get_order($order_original);
        // repair a carui comanda originala nu mai exista
        if (!$order) {
            continue;
        }
        $count_items = $order->get_item_count();
        $order_train = floatval(get_post_meta($order_original, 'order_train', true));
        $shipping_order = floatval($order->get_shipping_total());
        $cost_repair = floatval(get_post_meta($repair_id, 'cost_repair', true));

        $totals_repairs['nr_items'] += $count_items;
        $totals_repairs['train_total'] += $order_train;
        $totals_repairs['delivery_total'] += $shipping_order;
        $totals_repairs['cost_total'] += $cost_repair;
    }

    // ------------------------------------------
    // USD din CSV-ul factura
    // ------------------------------------------
    $csv_LFRs_array = get_post_meta($container_id, 'csv_LFRs_array', true);
    $csv_LFs_array = get_post_meta($container_id, 'csv_LFs_array', true);
    // factura CSV necitita inca: meta lipseste ('')
    if (!is_array($csv_LFRs_array)) {
        $csv_LFRs_array = array();
    }
    if (!is_array($csv_LFs_array)) {
        $csv_LFs_array = array();
    }

    $csv_customer_orders = array();
    $csv_lifetime_orders = array();
    foreach ($csv_LFs_array as $order_id => $items) {
        if (get_post_type($order_id) == 'shop_order') {
            $company = get_post_meta($order_id, '_billing_company', true);
            if ($company === 'Lifetime Shutters') {
                $csv_lifetime_orders[$order_id] = $items;
            } else {
                $csv_customer_orders[$order_id] = $items;
            }
        }
    }

    $total_customers = 0;
    $total_lifetime = 0;
    $total_repairs = 0;
    foreach ($csv_customer_orders as $order_id => $items) {
        foreach ($items as $key => $price) {
            $total_customers += floatval($price);
        }
    }
    foreach ($csv_lifetime_orders as $order_id => $items) {
        foreach ($items as $key => $price) {
            $total_lifetime += floatval($price);
        }
    }
    foreach ($csv_LFRs_array as $order_id => $items) {
        foreach ($items as $key => $price) {
            $total_repairs += floatval($price);
        }
    }

    $invoice_read = !empty($csv_orders_invoice_array);
    ?>
    <div class="mx-ci-summary">
        <div class="mx-ci-summary-name"><?php echo esc_html(get_the_title($container_id)); ?></div>
        <div class="mx-ci-chips">
            <span class="mx-ci-chip"><strong><?php echo count($matrix_orders); ?></strong> orders</span>
            <span class="mx-ci-chip"><strong><?php echo count($repair_orders); ?></strong> repairs</span>
            <?php if ($invoice_read) { ?>
                <span class="mx-ci-chip is-ok">Invoice CSV read</span>
            <?php } else { ?>
                <span class="mx-ci-chip is-warn">Invoice CSV not read</span>
            <?php } ?>
        </div>
    </div>

    <div class="mx-ci-grid">
        <section class="mx-ci-card">
            <header class="mx-ci-card-head">
                <h2>Dealers Performance</h2>
                <span class="mx-ci-currency">GBP</span>
            </header>
            <div class="mx-ci-stats">
                <?php
                matrix_ci_stat('Count Items', number_format($totals['nr_items']));
                matrix_ci_stat('Sea/Train GBP', matrix_ci_money($totals['train_total'], '£'));
                matrix_ci_stat('Local Delivery', matrix_ci_money($totals['delivery_total'], '£'));
                matrix_ci_stat('Incasat No VAT', matrix_ci_money($totals['no_vat_total'], '£'), 'key');
                ?>
            </div>
        </section>

        <section class="mx-ci-card">
            <header class="mx-ci-card-head">
                <h2>Shutters Repair</h2>
                <span class="mx-ci-currency">GBP</span>
            </header>
            <div class="mx-ci-stats">
                <?php
                matrix_ci_stat('Count Items', number_format($totals_repairs['nr_items']));
                matrix_ci_stat('By train Orders', matrix_ci_money($totals_repairs['train_total'], '£'), 'unused');
                matrix_ci_stat('By Delivery Orders', matrix_ci_money($totals_repairs['delivery_total'], '£'), 'unused');
                matrix_ci_stat('LFR UK', matrix_ci_money($totals_repairs['cost_total'], '£'), 'key');
                ?>
            </div>
        </section>

        <section class="mx-ci-card">
            <header class="mx-ci-card-head">
                <h2>Lifetime Shutters Performance</h2>
                <span class="mx-ci-currency">GBP</span>
            </header>
            <div class="mx-ci-stats">
                <?php
                matrix_ci_stat('Count Items', number_format($totals_lifetime['nr_items']));
                matrix_ci_stat('Sea+train_LTS', matrix_ci_money($totals_lifetime['train_total'], '£'));
                matrix_ci_stat('Local Delivery LTS', matrix_ci_money($totals_lifetime['delivery_total'], '£'));
                matrix_ci_stat('Lifetime UK', matrix_ci_money($totals_lifetime['no_vat_total'], '£'), 'key');
                ?>
            </div>
        </section>

        <section class="mx-ci-card is-usd">
            <header class="mx-ci-card-head">
                <h2>China Invoice</h2>
                <span class="mx-ci-currency">USD</span>
            </header>
            <?php if ($invoice_read) { ?>
                <div class="mx-ci-stats is-3">
                    <?php
                    matrix_ci_stat('Valoare USD', matrix_ci_money($total_customers, '$'), 'key');
                    matrix_ci_stat('Lifetime CH', matrix_ci_money($total_lifetime, '$'));
                    matrix_ci_stat('LFR China', matrix_ci_money($total_repairs, '$'));
                    ?>
                </div>
            <?php } else { ?>
                <p class="mx-ci-empty">No invoice CSV read for this container yet. Upload it in the container's "Deliveries Invoice CSV" box and press Read CSV.</p>
            <?php } ?>
        </section>

        <section class="mx-ci-card is-wide">
            <header class="mx-ci-card-head">
                <h2>Order totals with VAT</h2>
                <span class="mx-ci-currency">GBP</span>
            </header>
            <div class="mx-ci-vat-wrap">
            <table class="mx-ci-vat">
                <thead>
                    <tr>
                        <td></td>
                        <th scope="col">Orders</th>
                        <th scope="col">Total excl. VAT</th>
                        <th scope="col">VAT</th>
                        <th scope="col">Total incl. VAT</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $vat_rows = array(
                        'Dealers'           => $totals,
                        'Lifetime Shutters' => $totals_lifetime,
                    );
                    foreach ($vat_rows as $vat_label => $vat_row) {
                        ?>
                        <tr>
                            <th scope="row"><?php echo esc_html($vat_label); ?></th>
                            <td><?php echo (int) $vat_row['orders']; ?></td>
                            <td><?php echo esc_html(matrix_ci_money($vat_row['net_total'], '£')); ?></td>
                            <td><?php echo esc_html(matrix_ci_money($vat_row['vat_total'], '£')); ?></td>
                            <td><?php echo esc_html(matrix_ci_money($vat_row['gross_total'], '£')); ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th scope="row">Container</th>
                        <td><?php echo (int) ($totals['orders'] + $totals_lifetime['orders']); ?></td>
                        <td><?php echo esc_html(matrix_ci_money($totals['net_total'] + $totals_lifetime['net_total'], '£')); ?></td>
                        <td><?php echo esc_html(matrix_ci_money($totals['vat_total'] + $totals_lifetime['vat_total'], '£')); ?></td>
                        <td><?php echo esc_html(matrix_ci_money($totals['gross_total'] + $totals_lifetime['gross_total'], '£')); ?></td>
                    </tr>
                </tfoot>
            </table>
            </div>
            <p class="mx-ci-note">
                Totals saved on each order: items (Sea/Train included, as in Incasat No VAT) plus local delivery, after any discount, refunds not deducted; VAT as charged on the order lines (20% for a GB / IE delivery address, none otherwise). Repairs are not included.
                <?php
                $not_gbp = $totals['not_gbp'] + $totals_lifetime['not_gbp'];
                if ($not_gbp) {
                    echo ' <strong>' . (int) $not_gbp . ' order(s) in another currency are left out.</strong>';
                }
                ?>
            </p>
        </section>

        <?php
        // ------------------------------------------
        // the same container on its edit page: the "Total £" of the Container Orders box, built from the same
        // rows (includes/container-display.php), so the two pages can be read side by side
        // ------------------------------------------
        $co_gbp = array('orders' => 0.0, 'repairs' => 0.0, 'extra' => 0.0, 'total' => 0.0);
        $co_count = array('orders' => 0, 'repairs' => 0, 'extra' => 0);
        if (function_exists('matrix_container_orders_rows') && function_exists('matrix_container_orders_row_totals')) {
            $co_rows = matrix_container_orders_rows($container_id);
            foreach ($co_rows['rows'] as $co_row) {
                if (!$co_row['order']) {
                    continue; // "Order not found on the site" row: £0
                }
                $co_row_totals = matrix_container_orders_row_totals($co_row['order'], $co_row['repair_id']);
                $co_key = $co_row['extra'] ? 'extra' : ($co_row['type'] === 'repair' ? 'repairs' : 'orders');
                $co_gbp[$co_key] += $co_row_totals['gbp'];
                $co_gbp['total'] += $co_row_totals['gbp'];
                $co_count[$co_key]++;
            }
        }
        $ci_orders = $totals['no_vat_total'] + $totals_lifetime['no_vat_total'];
        $ci_delivery = $totals['delivery_total'] + $totals_lifetime['delivery_total'];
        $ci_net = $totals['net_total'] + $totals_lifetime['net_total'];
        $ci_gross = $totals['gross_total'] + $totals_lifetime['gross_total'];
        ?>
        <section class="mx-ci-card is-wide">
            <header class="mx-ci-card-head">
                <h2>Compared with the container page</h2>
                <span class="mx-ci-currency">GBP</span>
            </header>
            <div class="mx-ci-vat-wrap">
            <table class="mx-ci-vat mx-ci-compare">
                <thead>
                    <tr>
                        <td></td>
                        <th scope="col">This page</th>
                        <th scope="col">Container page (Container Orders, Total £)</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <th scope="row">Orders (<?php echo (int) count($matrix_orders); ?>): items excl. VAT and local delivery, Sea/Train included</th>
                        <td><?php echo esc_html(matrix_ci_money($ci_orders, '£')); ?> <span class="mx-ci-hint">Incasat No VAT + Lifetime UK</span></td>
                        <td><?php echo esc_html(matrix_ci_money($co_gbp['orders'], '£')); ?></td>
                    </tr>
                    <tr>
                        <th scope="row">Local delivery</th>
                        <td>+ <?php echo esc_html(matrix_ci_money($ci_delivery, '£')); ?></td>
                        <td class="mx-ci-none">not included</td>
                    </tr>
                    <tr>
                        <th scope="row">Repairs (<?php echo (int) count($repair_orders); ?>)</th>
                        <td><?php echo esc_html(matrix_ci_money($totals_repairs['cost_total'], '£')); ?> <span class="mx-ci-hint">LFR UK: repair cost saved on the repairs, not in the total below</span></td>
                        <td>+ <?php echo esc_html(matrix_ci_money($co_gbp['repairs'], '£')); ?> <span class="mx-ci-hint">value of the repaired items on their original orders</span></td>
                    </tr>
                    <?php
                    // discounts, fee lines or non-GBP orders: the order totals then differ from items + delivery
                    $ci_other = round($ci_net - ($ci_orders + $ci_delivery), 2);
                    if (abs($ci_other) >= 0.05) {
                        ?>
                        <tr>
                            <th scope="row">Discounts, fees, other currencies</th>
                            <td><?php echo ($ci_other > 0 ? '+ ' : '&minus; ') . esc_html(matrix_ci_money(abs($ci_other), '£')); ?></td>
                            <td class="mx-ci-none">not included</td>
                        </tr>
                    <?php } ?>
                    <?php if ($co_count['extra']) { ?>
                        <tr>
                            <th scope="row">Packing list orders and repairs not in the container (<?php echo (int) $co_count['extra']; ?>)</th>
                            <td class="mx-ci-none">not included</td>
                            <td>+ <?php echo esc_html(matrix_ci_money($co_gbp['extra'], '£')); ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th scope="row">Total excl. VAT</th>
                        <td><?php echo esc_html(matrix_ci_money($ci_net, '£')); ?> <span class="mx-ci-hint">Order totals with VAT, excl. VAT</span></td>
                        <td><?php echo esc_html(matrix_ci_money($co_gbp['total'], '£')); ?></td>
                    </tr>
                    <tr>
                        <th scope="row">Total incl. VAT</th>
                        <td><?php echo esc_html(matrix_ci_money($ci_gross, '£')); ?></td>
                        <td class="mx-ci-none">not shown</td>
                    </tr>
                </tfoot>
            </table>
            </div>
            <p class="mx-ci-note">
                The orders are the same on both pages. The totals differ by what each page adds: local delivery here, the repaired items (and the packing list orders and repairs that are not in the container) on the container page. A difference under 5p is rounding of the VAT per line.
            </p>
        </section>
    </div>
    <?php
} else {
    ?>
    <p class="mx-ci-empty is-page">Select a container to see its totals.</p>
    <?php
}
?>
</div>

<style>
    .mx-ci {
        --mx-border: #dcdcde;
        --mx-text: #1d2327;
        --mx-muted: #646970;
        --mx-faint: #a7aaad;
        --mx-accent: #2271b1;
        --mx-usd: #00704a;
        max-width: 1440px;
        color: var(--mx-text);
    }

    .mx-ci-head {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-end;
        justify-content: space-between;
        gap: 16px;
        margin: 8px 0 20px;
    }

    .mx-ci .mx-ci-title {
        font-size: 23px;
        font-weight: 600;
        line-height: 1.3;
        margin: 0;
        padding: 0;
    }

    .mx-ci-subtitle {
        margin: 4px 0 0;
        color: var(--mx-muted);
        font-size: 13px;
    }

    .mx-ci-picker {
        display: flex;
        align-items: center;
        gap: 8px;
        background: #fff;
        border: 1px solid var(--mx-border);
        border-radius: 8px;
        padding: 8px 8px 8px 14px;
    }

    .mx-ci-picker label {
        font-size: 12px;
        font-weight: 600;
        color: var(--mx-muted);
        text-transform: uppercase;
        letter-spacing: .04em;
    }

    .mx-ci-picker select {
        min-width: 200px;
        min-height: 34px;
        border-radius: 6px;
        border-color: var(--mx-border);
    }

    .mx-ci-button {
        min-height: 34px;
        padding: 0 16px;
        border: 0;
        border-radius: 6px;
        background: var(--mx-accent);
        color: #fff;
        font-weight: 600;
        cursor: pointer;
    }

    .mx-ci-button:hover,
    .mx-ci-button:focus {
        background: #135e96;
    }

    .mx-ci-summary {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 12px 20px;
        margin-bottom: 16px;
    }

    .mx-ci-summary-name {
        font-size: 18px;
        font-weight: 600;
    }

    .mx-ci-chips {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
    }

    .mx-ci-chip {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 3px 10px;
        border-radius: 999px;
        background: #f0f0f1;
        color: var(--mx-muted);
        font-size: 12px;
    }

    .mx-ci-chip strong {
        color: var(--mx-text);
    }

    .mx-ci-chip.is-ok {
        background: #edfaef;
        color: #00650f;
    }

    .mx-ci-chip.is-warn {
        background: #fcf9e8;
        color: #8a6100;
    }

    /* un card pe rand; doua carduri alaturate doar pe ecrane late, ca fiecare cifra sa aiba ~150px */
    .mx-ci-grid {
        display: grid;
        grid-template-columns: 1fr;
        gap: 20px;
    }

    @media (min-width: 1680px) {
        .mx-ci-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    .mx-ci-card {
        background: #fff;
        border: 1px solid var(--mx-border);
        border-radius: 10px;
        box-shadow: 0 1px 2px rgba(0, 0, 0, .04);
        overflow: hidden;
    }

    .mx-ci-card-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 14px 20px;
        border-bottom: 1px solid #f0f0f1;
    }

    .mx-ci .mx-ci-card-head h2 {
        margin: 0;
        padding: 0;
        font-size: 15px;
        font-weight: 600;
        color: var(--mx-text);
    }

    .mx-ci-currency {
        padding: 2px 8px;
        border-radius: 4px;
        background: #f0f6fc;
        color: var(--mx-accent);
        font-size: 11px;
        font-weight: 600;
        letter-spacing: .05em;
    }

    .mx-ci-card.is-usd .mx-ci-currency {
        background: #edfaef;
        color: var(--mx-usd);
    }

    .mx-ci-stats {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
    }

    .mx-ci-stats.is-3 {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    /* coloana: eticheta sus, cifra jos, ca cifrele dintr-un card sa stea pe aceeasi linie si cand o eticheta are 2 randuri */
    .mx-ci-stat {
        display: flex;
        flex-direction: column;
        padding: 16px 20px 18px;
        border-left: 1px solid #f0f0f1;
        min-width: 0;
    }

    .mx-ci-stat-value {
        margin-top: auto;
    }

    .mx-ci-stat:first-child {
        border-left: 0;
    }

    .mx-ci-stat-label {
        font-size: 11px;
        font-weight: 600;
        color: var(--mx-muted);
        text-transform: uppercase;
        letter-spacing: .04em;
        margin-bottom: 6px;
    }

    .mx-ci-stat-value {
        font-size: 20px;
        font-weight: 600;
        line-height: 1.2;
        font-variant-numeric: tabular-nums;
        /* sumele nu se taie niciodata: daca nu incap, trec pe randul urmator */
        overflow-wrap: anywhere;
    }

    .mx-ci-stat.is-key .mx-ci-stat-value {
        color: var(--mx-accent);
    }

    .mx-ci-card.is-usd .mx-ci-stat.is-key .mx-ci-stat-value {
        color: var(--mx-usd);
    }

    .mx-ci-stat.is-unused .mx-ci-stat-value {
        color: var(--mx-faint);
        text-decoration: line-through;
        font-weight: 500;
    }

    .mx-ci-tag {
        margin-left: 4px;
        padding: 1px 5px;
        border-radius: 3px;
        background: #f0f0f1;
        color: var(--mx-muted);
        font-size: 9px;
        letter-spacing: .03em;
        white-space: nowrap;
    }

    .mx-ci-card.is-wide {
        grid-column: 1 / -1;
    }

    .mx-ci-vat-wrap {
        overflow-x: auto;
    }

    .mx-ci-vat {
        width: 100%;
        min-width: 560px;
        border-collapse: collapse;
        font-variant-numeric: tabular-nums;
    }

    .mx-ci-vat th,
    .mx-ci-vat td {
        padding: 10px 20px;
        border-bottom: 1px solid #f0f0f1;
        text-align: right;
        font-size: 14px;
    }

    .mx-ci-vat th:first-child,
    .mx-ci-vat td:first-child {
        text-align: left;
        font-weight: 600;
    }

    .mx-ci-vat thead th {
        color: var(--mx-muted);
        font-size: 11px;
        font-weight: 600;
        letter-spacing: .04em;
        text-transform: uppercase;
    }

    .mx-ci-vat td:last-child {
        font-weight: 600;
    }

    .mx-ci-vat tfoot th,
    .mx-ci-vat tfoot td {
        background: #f6f7f7;
        font-weight: 600;
        border-bottom: 0;
    }

    .mx-ci-vat tfoot td:last-child {
        color: var(--mx-accent);
        font-size: 16px;
    }

    .mx-ci-compare th:first-child {
        width: 34%;
        font-weight: 500;
    }

    .mx-ci-compare td {
        width: 33%;
    }

    .mx-ci-compare tbody td:last-child {
        font-weight: 400;
    }

    .mx-ci-compare tfoot tr + tr th,
    .mx-ci-compare tfoot tr + tr td {
        background: #fff;
    }

    .mx-ci-vat tfoot td.mx-ci-none {
        color: var(--mx-faint);
        font-size: 14px;
        font-weight: 400;
    }

    .mx-ci-hint {
        display: block;
        color: var(--mx-muted);
        font-size: 11px;
        font-weight: 400;
    }

    .mx-ci-none {
        color: var(--mx-faint);
    }

    .mx-ci-note {
        margin: 0;
        padding: 12px 20px;
        color: var(--mx-muted);
        font-size: 12px;
    }

    .mx-ci-empty {
        margin: 0;
        padding: 18px 20px;
        color: var(--mx-muted);
    }

    .mx-ci-empty.is-page {
        padding: 32px;
        background: #fff;
        border: 1px dashed var(--mx-border);
        border-radius: 10px;
        text-align: center;
    }

    @media (max-width: 782px) {
        .mx-ci-stats,
        .mx-ci-stats.is-3 {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .mx-ci-stat:nth-child(odd) {
            border-left: 0;
        }

        .mx-ci-stat:nth-child(n+3) {
            border-top: 1px solid #f0f0f1;
        }
    }
</style>
