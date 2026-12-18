<?php
/*
 * "Container Orders" meta box on the container edit screen.
 *
 * One row per order of the container (LF0), then its repairs (LFR), then the orders found in the
 * packing list CSV but not in the container (green rows). SQM and CSV SQM / cartons per row; $ and £
 * per row and in the footer (green rows included).
 */

// Row totals and row list: includes/container-display.php (shared with Containers Info).
$current_container_id = get_the_id();
$container_rows = matrix_container_orders_rows($current_container_id);
$rows = $container_rows['rows'];
$csv_read = $container_rows['csv_read'];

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
