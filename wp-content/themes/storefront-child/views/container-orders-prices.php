<?php
/**
 * Container Orders Prices: every item of the container's orders in USD, next to the commercial invoice.
 *
 * Items and their invoice lines come from includes/container-invoice.php (plan: docs/container-prices-p1-p5-plan.md):
 * an item is matched by its position in the order (the invoice NO), battens in order, Other Colour with the
 * invoice's "Custom color" line. The USD price is the one saved on the product (dolar_price); there is no fallback
 * calculation any more, an item without one shows "No USD price" and its order total is marked incomplete.
 *
 * Markup read by js/container-admin.js: 17 cells per row, rows of one order share matrix_container_group_row_class(),
 * order totals in cells 14-16 of the order's last row, Full Payment in tfoot (data-total, data-csv-total).
 */

// Declared here, before use: inside if() a function exists only once that line has run.
// The shutter-module plugin declares the same helper with this guard (includes/pricing-helpers.php).
if (!function_exists('dolarSum')) {
function dolarSum($name_prop, $user_id)
{
  $result = 0;
  if (!empty(get_user_meta($user_id, $name_prop, true)) || (get_user_meta($user_id, $name_prop, true) > 0)) {
    $result = get_user_meta($user_id, $name_prop, true);
  } else {
    $result = get_post_meta(1, $name_prop, true);
  }
  // PHP 8: meta gol ('') in aritmetica = TypeError; numeric ramane neschimbat (si la afisare), restul ca pe PHP 7 (0 / prefix numeric)
  return is_numeric($result) ? $result : floatval($result);
}
}

$current_container_id = get_the_id();
$atributes = get_post_meta(1, 'attributes_array', true);
if (!is_array($atributes)) {
  $atributes = array();
}

$container_orders = get_post_meta($current_container_id, 'container_orders', true);
// container fara comenzi: meta lipseste si get_post_meta() intoarce '' (arsort pe string = fatal pe PHP 8)
if (!is_array($container_orders)) {
  $container_orders = array();
}
arsort($container_orders);

$invoice = matrix_container_invoice_get($current_container_id);
$invoice_read = $invoice['read'];

$payment_order = 0;
$payment_order_csv = 0;
$missing_usd = 0;
$lifetime_orders = array('total_dolar' => 0, 'csv_total_dolar' => 0);
$customers_orders = array('total_dolar' => 0, 'csv_total_dolar' => 0);
$csv_counted = array(); // "order ID|LF" / "order ID|LFR": each invoice order counts once
$rendered = array();
$rows_html = '';

/**
 * One table row: the order cell, 13 item cells, then the order totals (only on the order's last row).
 */
$render_row = function ($group_key, $is_extra, $label_html, array $cells, $totals, $attrs = '') {
  $html = '<tr class="' . ($is_extra ? 'matrix-row-extra ' : '') . matrix_container_group_row_class($group_key) . '"' . $attrs . '>';
  $html .= '<td>' . $label_html . '</td>' . implode('', $cells);
  if ($totals) {
    $html .= '<td>' . $totals['site'] . '</td><td class="csv-total">' . $totals['csv'] . '</td>'
      . '<td class="csv-diff-sum ' . $totals['class'] . '">' . $totals['diff'] . '</td>';
  } else {
    $html .= '<td></td><td class="csv-total"></td><td class="csv-diff-sum neutral"></td>';
  }
  return $html . '</tr>';
};

/**
 * Sign class (colours: green over, red under) and severity class of a difference.
 */
$diff_classes = function ($diff, $has_csv) {
  $sign = 'neutral';
  if ($has_csv && round($diff, 2) < 0) {
    $sign = 'negative';
  } elseif ($has_csv && round($diff, 2) > 0) {
    $sign = 'positive';
  }
  return $sign . ' ' . matrix_container_diff_class($diff, $has_csv);
};

/**
 * All rows of one order (or of one invoice reference), and its share of the totals.
 *
 * @param array $g key, extra, label, items, unmatched, bucket (null: not in the invoice), order (WC_Order|null),
 *                 ledger_key ("order ID|type", null for a reference not found on the site), note (rows without items).
 */
$render_group = function (array $g) use (
  $render_row, $diff_classes, $invoice_read, $invoice,
  &$rows_html, &$payment_order, &$payment_order_csv, &$missing_usd, &$lifetime_orders, &$customers_orders, &$csv_counted
) {
  $order = $g['order'];
  $user_id = $order ? $order->get_customer_id() : 0;
  $bucket = $g['bucket'];
  $rows = array();
  $site_total = 0.0;
  $incomplete = 0;
  $count_site = 0;

  foreach ($g['items'] as $item) {
    if ($item['kind'] === 'pos') {
      continue; // POS: not shown, not counted (as in Container Orders)
    }
    $count_site++;
    $has_csv = $item['csv'] !== null;
    // with an invoice read, only the items it lists belong to this shipment (an order can be split over containers)
    $counted = !$invoice_read || $has_csv;
    $amount = $item['paid'] ? ($item['usd'] === null ? null : $item['usd'] * $item['qty']) : 0.0;
    if ($counted) {
      if ($amount === null) {
        $incomplete++;
      } else {
        $site_total += $amount;
      }
    }

    if ($amount === null) {
      $amount_cell = '<td><span class="matrix-flag" title="No USD price saved on this product">No USD price</span></td>';
    } elseif (!$counted) {
      $amount_cell = '<td class="matrix-not-counted" title="Not in this invoice: not counted in the order total">' . matrix_container_money($amount) . '</td>';
    } elseif (!$item['paid']) {
      $amount_cell = '<td title="Repair: under warranty, or repair not on the site">' . matrix_container_money(0) . '</td>';
    } else {
      $amount_cell = '<td>' . matrix_container_money($amount) . '</td>';
    }

    if (!$has_csv) {
      $diff_cell = '<td class="csv-diff neutral diff-nocsv">' . matrix_container_diff_money(0, false) . '</td>';
    } elseif ($amount === null) {
      $diff_cell = '<td class="csv-diff neutral">&mdash;</td>';
    } else {
      $diff = $amount - $item['csv'];
      $diff_cell = '<td class="csv-diff ' . $diff_classes($diff, true) . '">' . matrix_container_money($diff, true) . '</td>';
    }

    $rate = '';
    if ($item['rate_key'] !== '' && in_array($item['kind'], array('shutter', 'individual', 'batten'), true)) {
      $rate = '$' . esc_html(dolarSum($item['rate_key'], $user_id));
    }

    $rows[] = array(
      '<td>' . esc_html($item['pos']) . '</td>',
      '<td>' . esc_html($item['material']) . ($item['kind'] === 'batten' ? ' <span class="matrix-muted">batten</span>' : '') . '</td>',
      '<td>' . esc_html($item['width']) . '</td>',
      '<td>' . esc_html($item['height']) . '</td>',
      '<td>' . esc_html($item['depth']) . '</td>',
      '<td>' . esc_html($item['qty'] + 0) . '</td>',
      '<td>m2</td>',
      '<td>' . esc_html(round($item['sqm'] * $item['qty'], 3)) . '</td>',
      '<td>' . $rate . '</td>',
      $amount_cell,
      '<td class="csv-amount">' . matrix_container_csv_amount($item['csv']) . '</td>',
      $diff_cell,
      '<td>' . esc_html($item['frame']) . '</td>',
    );
  }

  // invoice lines with no item of this order: POS, items not on the site any more, accessories, extra battens
  foreach ($g['unmatched'] as $line) {
    $diff = 0 - $line['amount'];
    $rows[] = array(
      '<td>' . esc_html($line['no']) . '</td>',
      '<td><span class="matrix-badge matrix-badge-invoice">Invoice only</span> ' . esc_html($line['label']) . '</td>',
      '<td></td>', '<td></td>', '<td></td>', '<td></td>', '<td></td>', '<td></td>', '<td></td>',
      '<td class="matrix-muted">&mdash;</td>',
      '<td class="csv-amount">' . matrix_container_csv_amount($line['amount']) . '</td>',
      '<td class="csv-diff ' . $diff_classes($diff, true) . '">' . matrix_container_money($diff, true) . '</td>',
      '<td></td>',
    );
  }

  if (!$rows) {
    $rows[] = array(
      '<td></td>', '<td><span class="matrix-cell-note">' . $g['note'] . '</span></td>',
      '<td></td>', '<td></td>', '<td></td>', '<td></td>', '<td></td>', '<td></td>', '<td></td>', '<td></td>', '<td></td>', '<td></td>', '<td></td>',
    );
  }

  // order totals: site (what is counted above) vs the whole invoice amount of this order
  $has_csv = $bucket !== null;
  $csv_total = $has_csv ? floatval($bucket['total']) : 0.0;
  if ($order) {
    $site_html = matrix_container_money($site_total);
    if ($incomplete) {
      $site_html .= ' <span class="matrix-flag" title="' . esc_attr($incomplete . ' item(s) without a saved USD price are not in this total') . '">incomplete</span>';
    }
    $diff_sum = $site_total - $csv_total;
    $totals = array(
      'site'  => $site_html,
      'csv'   => $has_csv ? matrix_container_money($csv_total) : '<span class="matrix-no-csv">No CSV</span>',
      'class' => $diff_classes($diff_sum, $has_csv),
      'diff'  => matrix_container_diff_money($diff_sum, $has_csv),
    );
  } else {
    // no order on the site: nothing to compare with
    $totals = array(
      'site'  => '<span class="matrix-muted">&mdash;</span>',
      'csv'   => $has_csv ? matrix_container_money($csv_total) : '<span class="matrix-no-csv">No CSV</span>',
      'class' => 'neutral',
      'diff'  => '<span class="matrix-muted">&mdash;</span>',
    );
  }

  // counts for the order header (js/container-admin.js): items of the order shown here (an Individual Bay once,
  // battens included) and items of the order on the invoice (its numbered lines, one per NO, plus battens;
  // accessories not counted); empty when unknown
  if (!$order) {
    $count_site = '';
  }
  // (not for an invoice read with the old reader: an order and its repair share one list of lines there)
  $count_invoice = ($bucket !== null && isset($bucket['lines']) && empty($invoice['legacy'])) ? count($bucket['lines']) + count($bucket['battens'] ?? array()) : '';
  $count_attrs = ' data-count-site="' . esc_attr($count_site) . '" data-count-invoice="' . esc_attr($count_invoice) . '"';

  $last = count($rows) - 1;
  foreach ($rows as $r => $cells) {
    $rows_html .= $render_row($g['key'], $g['extra'], $g['label'], $cells, $r === $last ? $totals : null, $r === 0 ? $count_attrs : '');
  }

  // Full Payment and the totals saved on the container: each invoice order once
  $csv_once = 0.0;
  if ($has_csv) {
    $ledger_key = $g['ledger_key'];
    if ($ledger_key === null || !isset($csv_counted[$ledger_key])) {
      $csv_once = $csv_total;
    }
    if ($ledger_key !== null) {
      $csv_counted[$ledger_key] = true;
    }
  }
  $payment_order += $site_total;
  $payment_order_csv += $csv_once;
  $missing_usd += $incomplete;
  if ($order) {
    if ($order->get_billing_company() === 'Lifetime Shutters') {
      $lifetime_orders['total_dolar'] += $site_total;
      $lifetime_orders['csv_total_dolar'] += $csv_once;
    } else {
      $customers_orders['total_dolar'] += $site_total;
      $customers_orders['csv_total_dolar'] += $csv_once;
    }
  }
};

/**
 * Order cell: LF0 26331 / LFR 26331 - cart name, plus badges.
 */
$order_label = function ($order, $is_repair, $badges = '') {
  return ($is_repair ? 'LFR' : 'LF0') . esc_html($order->get_order_number()) . ' - ' . esc_html(get_post_meta($order->get_id(), 'cart_name', true)) . $badges;
};

/**
 * Repairs (LFR) are listed after all the orders: their groups are kept and rendered at the end.
 * Rendering order changes only the row order: the totals are sums, each invoice order is counted once by its
 * "order ID|LF" / "order ID|LFR" key, and $rendered is set by the sections, not by the rendering.
 */
$repair_groups = array();
$add_group = function (array $g) use (&$repair_groups, $render_group) {
  if (!empty($g['repair'])) {
    $repair_groups[] = $g;
    return;
  }
  $render_group($g);
};

// ---------------------------------------------------------------------------------------------
// 1. the container's orders and repairs
// ---------------------------------------------------------------------------------------------
foreach ($container_orders as $entry) {
  $entry = (int) $entry;
  if ($entry <= 0) {
    continue;
  }

  if (get_post_type($entry) === 'order_repair') {
    $original_id = (int) get_post_meta($entry, 'order-id-original', true);
    $order = $original_id ? wc_get_order($original_id) : false;
    if (!$order) {
      $bucket = $original_id ? matrix_container_invoice_bucket($invoice, $original_id, 'LFR') : null;
      if ($bucket !== null) {
        $rendered[$original_id . '|LFR'] = true;
      }
      $add_group(array(
        'repair'     => true,
        'key'        => $entry,
        'extra'      => false,
        'label'      => 'Repair #' . $entry . ' <span class="matrix-badge matrix-badge-error">Original order deleted</span>',
        'items'      => array(),
        'unmatched'  => array(),
        'bucket'     => $bucket,
        'order'      => null,
        'ledger_key' => $bucket !== null ? $original_id . '|LFR' : null,
        'note'       => esc_html('The original order' . ($original_id ? ' #' . $original_id : '') . ' of this repair is not on the site.'),
      ));
      continue;
    }
    $type = 'LFR';
    $repair_id = $entry;
  } else {
    $order = wc_get_order($entry);
    if (!$order) {
      $bucket = matrix_container_invoice_bucket($invoice, $entry, 'LF');
      if ($bucket !== null) {
        $rendered[$entry . '|LF'] = true;
      }
      $add_group(array(
        'repair'     => false,
        'key'        => $entry,
        'extra'      => false,
        'label'      => 'Order #' . $entry . ' <span class="matrix-badge matrix-badge-error">Order not found on the site</span>',
        'items'      => array(),
        'unmatched'  => array(),
        'bucket'     => $bucket,
        'order'      => null,
        'ledger_key' => $bucket !== null ? $entry . '|LF' : null,
        'note'       => 'This order is in the container list but no longer on the site.',
      ));
      continue;
    }
    $type = 'LF';
    $repair_id = null;
  }

  $bucket = matrix_container_invoice_bucket($invoice, $order->get_id(), $type);
  $match = matrix_container_prices_match(matrix_container_prices_items($order, $repair_id, $atributes), $bucket);
  $rendered[$order->get_id() . '|' . $type] = true;

  $add_group(array(
    'repair'     => $type === 'LFR',
    'key'        => $entry,
    'extra'      => false,
    'label'      => $order_label($order, $type === 'LFR'),
    'items'      => $match['items'],
    'unmatched'  => $match['unmatched'],
    'bucket'     => $bucket,
    'order'      => $order,
    'ledger_key' => $order->get_id() . '|' . $type,
    'note'       => '<span class="matrix-muted">No items to compare</span>',
  ));
}

// ---------------------------------------------------------------------------------------------
// 2. orders in the invoice that are not in the container: only their invoiced items
// ---------------------------------------------------------------------------------------------
global $wpdb;
foreach ($invoice['orders'] as $order_id => $types) {
  foreach ($types as $type => $bucket) {
    if (isset($rendered[$order_id . '|' . $type])) {
      continue;
    }
    $order = wc_get_order($order_id);
    if (!$order) {
      $add_group(array(
        'repair'     => $type === 'LFR',
        'key'        => 'extra-' . $order_id . '-' . $type,
        'extra'      => true,
        'label'      => 'Order #' . (int) $order_id . ' <span class="matrix-badge matrix-badge-error">Order not found on the site</span>',
        'items'      => array(),
        'unmatched'  => array(),
        'bucket'     => $bucket,
        'order'      => null,
        'ledger_key' => $order_id . '|' . $type,
        'note'       => 'Invoice lines of an order that is no longer on the site.',
      ));
      continue;
    }

    // a repair of this order shipped in this container (its post is not in the container's list)
    $repair_id = null;
    if ($type === 'LFR') {
      $repairs = $wpdb->get_col($wpdb->prepare("SELECT post_id FROM $wpdb->postmeta WHERE meta_key = 'order-id-original' AND meta_value = %s", (string) (int) $order_id));
      foreach ($repairs as $repair_post_id) {
        if ((string) get_post_meta($repair_post_id, 'container_id', true) === (string) $current_container_id) {
          $repair_id = (int) $repair_post_id;
          break;
        }
      }
    }

    $items = matrix_container_prices_items($order, $repair_id, $atributes);
    $badges = ' <span class="matrix-badge matrix-badge-extra">Not in container</span>';
    if ($type === 'LFR' && !$repair_id) {
      // invoice repair lines with no repair post for this container: which items and whether under
      // warranty is unknown, so nothing is counted on the site side (Container Orders shows them as $0 too)
      foreach ($items as $i => $item) {
        $items[$i]['paid'] = false;
      }
      $badges .= ' <span class="matrix-badge matrix-badge-error">Repair not on the site</span>';
    }
    $match = matrix_container_prices_match($items, $bucket);
    $other_type = $type === 'LFR' ? 'LF' : 'LFR';
    if ($invoice['legacy'] && isset($rendered[$order_id . '|' . $other_type])) {
      // old reader: LF and LFR share one list of lines, already matched above; only this type's CSV total is its own
      $match = array('items' => array(), 'unmatched' => array());
    }
    // the rest of the order is not in this shipment
    $match['items'] = array_values(array_filter($match['items'], function ($item) {
      return $item['csv'] !== null;
    }));

    $add_group(array(
      'repair'     => $type === 'LFR',
      'key'        => 'extra-' . $order_id . '-' . $type,
      'extra'      => true,
      'label'      => $order_label($order, $type === 'LFR', $badges),
      'items'      => $match['items'],
      'unmatched'  => $match['unmatched'],
      'bucket'     => $bucket,
      'order'      => $order,
      'ledger_key' => $order_id . '|' . $type,
      'note'       => '<span class="matrix-muted">No items to compare</span>',
    ));
    $rendered[$order_id . '|' . $type] = true;
  }
}

// ---------------------------------------------------------------------------------------------
// 3. invoice lines whose order number is not on the site
// ---------------------------------------------------------------------------------------------
foreach ($invoice['unknown'] as $u => $unknown) {
  $name = trim((string) $unknown['name']);
  $add_group(array(
    'repair'     => ($unknown['type'] ?? '') === 'LFR',
    'key'        => 'unknown-' . $u,
    'extra'      => true,
    'label'      => ($name !== '' ? esc_html($name) : 'Invoice lines') . ' <span class="matrix-badge matrix-badge-error">Order not found on the site</span>',
    'items'      => array(),
    'unmatched'  => array(),
    'bucket'     => array('total' => floatval($unknown['total'])),
    'order'      => null,
    'ledger_key' => null,
    'note'       => esc_html((int) $unknown['lines'] . ' invoice line(s); the order number does not match an order on the site.'),
  ));
}

// 4. repairs, last
foreach ($repair_groups as $g) {
  $render_group($g);
}

// totals saved on the container (Lifetime / Customers), as before
update_post_meta($current_container_id, 'lifetime_orders_invoice', $lifetime_orders);
update_post_meta($current_container_id, 'customers_orders_invoice', $customers_orders);

$footer_note = '';
if ($missing_usd) {
  $footer_note = ' <span class="matrix-flag" title="Items without a saved USD price are not in this total">' . (int) $missing_usd . ' without USD price</span>';
}

$email_body = '
<table id="container-prices-table" class="matrix-ctable matrix-ctable-prices">
        <caption class="screen-reader-text">Container orders prices: site amounts compared with the invoice CSV</caption>
        <thead>
            <tr>
                <th scope="col">Order</th>
                <th scope="col">No.</th>
                <th scope="col">Material</th>
                <th scope="col">Width</th>
                <th scope="col">Height</th>
                <th scope="col">Depth</th>
                <th scope="col">Qty</th>
                <th scope="col">Unit</th>
                <th scope="col">SQM</th>
                <th scope="col">Unit price</th>
                <th scope="col">Amount</th>
                <th scope="col">CSV amount</th>
                <th scope="col">Diff</th>
                <th scope="col">Frame</th>
                <th scope="col">Order total</th>
                <th scope="col">CSV total</th>
                <th scope="col">Diff total</th>
            </tr>
        </thead>
        <tbody>' . $rows_html . '
    </tbody>
    <tfoot>
    <tr class="matrix-total-row" data-total="' . esc_attr(round($payment_order, 2)) . '" data-csv-total="' . ($invoice_read ? esc_attr(round($payment_order_csv, 2)) : '') . '" data-missing-usd="' . (int) $missing_usd . '">
        <th scope="row">Full Payment</th>
        <td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td>
        <td>' . matrix_container_money($payment_order) . $footer_note . '</td><td>' . ($invoice_read ? matrix_container_money($payment_order_csv) . ' <span class="matrix-muted">CSV</span>' : '<span class="matrix-no-csv">No CSV</span>') . '</td><td></td>
    </tr>
    </tfoot>
</table>';
?>

<?php if ($invoice['legacy']) : ?>
<p class="matrix-ctable-note">
  This invoice was read before the reader was corrected: the CSV totals are right, the item-by-item matching (and so the site totals) is approximate.
  Click <strong>Read invoice</strong> in the Commercial invoice CSV box to read it again.
</p>
<?php endif; ?>

<div class="matrix-ctable-wrap" tabindex="0" role="region" aria-label="Container orders prices">
  <?php echo $email_body; ?>
</div>

<?php // styles: css/container-admin.css (enqueued on the container edit screen) ?>
