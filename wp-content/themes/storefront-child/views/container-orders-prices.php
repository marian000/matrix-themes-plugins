<?php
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

$csv_matrix_orders = array();

// Frame depth map from the shutter-module plugin (includes/pricing-maps.php), the same one the configurator prices with.
$framesType = function_exists('horeka_get_frames_type_map') ? horeka_get_frames_type_map() : array();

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
        <tbody>';
$current_container_id = get_the_id();
$container_orders = get_post_meta(get_the_id(), 'container_orders', true);
$csv_orders_array = get_post_meta(get_the_id(), 'csv_orders_invoice_array', true);
// no CSV read yet: meta is '' (foreach / array_key_exists on a string = warning / TypeError on PHP 8)
if (!is_array($csv_orders_array)) {
  $csv_orders_array = array();
}

// container fara comenzi: meta lipseste si get_post_meta() intoarce '' (arsort pe string = fatal pe PHP 8)
if (!is_array($container_orders)) {
  $container_orders = array();
}
arsort($container_orders);
$payment_order = 0;
$payment_order_csv = 0;
$lifetime_orders = array('total_dolar' => 0, 'csv_total_dolar' => 0);
$customers_orders = array('total_dolar' => 0, 'csv_total_dolar' => 0);
// The CSV lines of an order are keyed by the original order ID, also for its repairs: count them once
// even when the order and its repair(s) are all in the container.
$csv_counted = array();
if ($container_orders) {
  //print_r($container_orders);
  foreach ($container_orders as $order) {
    $container_order = $order;
    $company = get_post_meta($order, '_billing_company', true);

    $order_id = $order; // Save order ID before converting to object
    if (get_post_type($order) == 'order_repair') {
      $order_original = get_post_meta($order, 'order-id-original', true);
      $order_id = $order_original; // Use original order ID for array key
      $order = wc_get_order($order_original);
      if ($order) {
        $order_data = $order->get_data();

        if (!empty($csv_orders_array) && !array_key_exists($order_id, $csv_orders_array)) {
          $csv_matrix_orders[$order_id] = '0';
        }
      } else {
        echo '<script>console.warn("Container Orders Prices: repair without its original order", ' . wp_json_encode(array('repair_id' => $container_order, 'order_id' => $order_original, 'container_id' => $current_container_id)) . ');</script>';
      }
    } else {
      $order = wc_get_order($order);
      if ($order) {
        $order_data = $order->get_data();

        if (!empty($csv_orders_array) && !array_key_exists($order_id, $csv_orders_array)) {
          $csv_matrix_orders[$order_id] = '0';
        }
      }
    }

    // print_r($index_items_orders);

    // $order = wc_get_order($order);
    // $order_data = $order->get_data();
    $full_payment = 0;

    //$order = new WC_Order( $order_id );
    if ($order) {
      $items = $order->get_items();
      $order_data = $order->get_data();
      // for a repair $container_order is the repair post, which has no billing company
      $company = $order->get_billing_company();
      // echo '<pre>';
      // print_r($order_data);
      // echo '</pre>';
      $i = 0;
      $atributes = get_post_meta(1, 'attributes_array', true);

      $user_id = $order->get_customer_id();

      $nr_code_prod = array();
      foreach ($order->get_items() as $prod => $item_data) {
        $i++;
        $product = $item_data->get_product();
        $product_id = $item_data->get_product_id();

        $nr_g = get_post_meta($product_id, 'counter_g', true);
        $nr_t = get_post_meta($product_id, 'counter_t', true);
        $nr_b = get_post_meta($product_id, 'counter_b', true);
        $nr_c = get_post_meta($product_id, 'counter_c', true);

        if (!empty($nr_code_prod)) {
          if ($nr_code_prod['g'] < $nr_g) {
            $nr_code_prod['g'] = $nr_g;
          }
          if ($nr_code_prod['t'] < $nr_t) {
            $nr_code_prod['t'] = $nr_t;
          }
          if ($nr_code_prod['b'] < $nr_b) {
            $nr_code_prod['b'] = $nr_b;
          }
          if ($nr_code_prod['c'] < $nr_c) {
            $nr_code_prod['c'] = $nr_c;
          }
        } else {
          $nr_code_prod['g'] = $nr_g;
          $nr_code_prod['t'] = $nr_t;
          $nr_code_prod['b'] = $nr_b;
          $nr_code_prod['c'] = $nr_c;
        }
      }

      $array_att = array();
      $a = 0;
      $k = 0;
      $b = 0;
      $total_order = 0;
      $size = count($order->get_items());
      $item_index = 0;
      $index_items_orders = array();
      // get index of items from csv to show
      foreach (($csv_orders_array[$order->get_id()] ?? array()) as $csv_index => $csv_item) {
        $index_items_orders[] = $csv_index;
      }

      // CSV total of the order, once per order (it was summed again on every item and, for an
      // order with no matching item, left over from the previous order)
      $total_order_csv = 0;
      foreach (($csv_orders_array[$order->get_id()] ?? array()) as $csv_item) {
        $total_order_csv += floatval($csv_item);
      }

      // Repair: an item without warranty is paid like a normal item, one under warranty is $0.
      // 'warranty' on the repair post: order item ID => 'Yes' / 'No'.
      $is_repair = (get_post_type($container_order) == 'order_repair');
      $warranty = $is_repair ? get_post_meta($container_order, 'warranty', true) : array();
      if (!is_array($warranty)) {
        $warranty = array();
      }

      foreach ($order->get_items() as $prod => $item_data) {
        $i++;
        $item_index++;

        $product = $item_data->get_product();
        $product_id = $item_data->get_product_id();
        // Get an instance of corresponding the WC_Product object

        $item_quantity = $item_data->get_quantity(); // Get the item quantity

        $item_total = $item_data->get_total(); // Get the item line total
        $property_category = get_post_meta($product_id, 'shutter_category', true);
        $item_paid = !$is_repair || (($warranty[$prod] ?? '') == 'No');

        if (in_array($item_index, $index_items_orders) || $property_category === 'Batten') {

          $property_room_other = get_post_meta($product_id, 'property_room_other', true);
          $property_style = get_post_meta($product_id, 'property_style', true);
          $property_frametype = get_post_meta($product_id, 'property_frametype', true);
          $property_tposttype = get_post_meta($product_id, 'property_tposttype', true);

          $attachment = get_post_meta($product_id, 'attachment', true);
          $array_att[] = $attachment;

          $property_material = get_post_meta($product_id, 'property_material', true);
          $property_width = get_post_meta($product_id, 'property_width', true);
          $property_height = get_post_meta($product_id, 'property_height', true);
          $property_depth = get_post_meta($product_id, 'property_depth', true);
          $property_midrailheight = get_post_meta($product_id, 'property_midrailheight', true);
          $property_midrailheight2 = get_post_meta($product_id, 'property_midrailheight2', true);
          $property_midraildivider1 = get_post_meta($product_id, 'property_midraildivider1', true);
          $property_midraildivider2 = get_post_meta($product_id, 'property_midraildivider2', true);
          $property_midrailpositioncritical = get_post_meta($product_id, 'property_midrailpositioncritical', true);
          $property_totheight = get_post_meta($product_id, 'property_totheight', true);
          $property_horizontaltpost = get_post_meta($product_id, 'property_horizontaltpost', true);
          $property_bladesize = get_post_meta($product_id, 'property_bladesize', true);
          $property_fit = get_post_meta($product_id, 'property_fit', true);
          $property_frameleft = get_post_meta($product_id, 'property_frameleft', true);
          $property_frameright = get_post_meta($product_id, 'property_frameright', true);
          $property_frametop = get_post_meta($product_id, 'property_frametop', true);
          $property_framebottom = get_post_meta($product_id, 'property_framebottom', true);
          $property_builtout = get_post_meta($product_id, 'property_builtout', true);
          $property_stile = get_post_meta($product_id, 'property_stile', true);
          $property_hingecolour = get_post_meta($product_id, 'property_hingecolour', true);
          $property_shuttercolour = get_post_meta($product_id, 'property_shuttercolour', true);
          $property_blackoutblindcolour = get_post_meta($product_id, 'property_blackoutblindcolour', true);
          $property_shuttercolour_other = get_post_meta($product_id, 'property_shuttercolour_other', true);
          $property_controltype = get_post_meta($product_id, 'property_controltype', true);
          $property_controlsplitheight = get_post_meta($product_id, 'property_controlsplitheight', true);
          $property_controlsplitheight2 = get_post_meta($product_id, 'property_controlsplitheight2', true);
          $property_layoutcode = get_post_meta($product_id, 'property_layoutcode', true);
          $property_t1 = get_post_meta($product_id, 'property_t1', true);
          $property_total = get_post_meta($product_id, 'property_total', true);

          $property_sparelouvres = get_post_meta($product_id, 'property_sparelouvres', true);
          $property_ringpull = get_post_meta($product_id, 'property_ringpull', true);
          $property_locks = get_post_meta($product_id, 'property_locks', true);
          $property_ringpull_volume = floatval(get_post_meta($product_id, 'property_ringpull_volume', true));
          $property_locks_volume = floatval(get_post_meta($product_id, 'property_locks_volume', true));

          $property_nr_sections = get_post_meta($product_id, 'property_nr_sections', true);
          $sections_price = get_post_meta($product_id, 'sections_price', true);

          $price = get_post_meta($product_id, '_price', true);
          $regular_price = get_post_meta($product_id, '_regular_price', true);
          $sale_price = get_post_meta($product_id, '_sale_price', true);

          $price_earth = get_post_meta(1, 'Earth', true);
          $price_green = get_post_meta(1, 'Green', true);
          $price_biowood = get_post_meta(1, 'Biowood', true);
          $price_basswood = get_post_meta(1, 'Basswood', true);
          $dolar_price = get_post_meta($product_id, 'dolar_price', true);

          $materials = array('Earth' => $price_earth, 'Green' => $price_green, 'Biowood' => $price_biowood, 'Basswood' => $price_basswood);

          $term_list = wp_get_post_terms($product_id, 'product_cat', array("fields" => "all"));
          // echo '<pre>';
          // print_r($term_list->slug);
          // echo '</pre>';
          // 337 Other Colour, 72951 Other Colour Earth: fixed $100, shown and counted as a normal row
          // (they used to be skipped, which also hid the order totals)
          $is_other_colour = in_array((int) $product_id, array(337, 72951), true);
          if ($is_other_colour) {
            $dolar_price = 100;
          }
          if ($property_category === 'Batten') {
            $b++;
            $a++;

            if (empty($dolar_price)) {
              $battenCustomDolar = floatval(get_post_meta(1, 'BattenCustom-dolar', true));
              $dolar_price = floatval($property_total) * $battenCustomDolar;
            }
            if (!$item_paid) {
              $dolar_price = 0;
            }

            $total_order = floatval($total_order) + floatval($dolar_price) * $item_data['quantity'];
            $order_sum = $total_order;

            $diff_sum = floatval($order_sum) - floatval($total_order_csv);

            $diff_class_sum = 'neutral';
            if ($diff_sum < 0) {
              $diff_class_sum = 'negative';
            } elseif ($diff_sum > 0) {
              $diff_class_sum = 'positive';
            }
            if ($a != $size) {
              $diff_class_sum = 'neutral';
            }

            $diff_amount = (floatval($dolar_price) * $item_quantity) - floatval($csv_orders_array[$order->get_id()]['batten-' . $b] ?? 0);

//                echo $diff_amount. ' = ' . floatval($dolar_price) * $item_quantity . ' - ' . floatval($csv_orders_array[$order->get_id()]['batten-' . $b] ?? 0) . '<br>';
            $diff_class = '';
            if ($diff_amount < 0) {
              $diff_class = 'negative';
            } elseif ($diff_amount > 0) {
              $diff_class = 'positive';
            } else {
              $diff_class = 'neutral';
            }
// if($a == $size ){  $order_sum = $total_order; }

            $email_body .= '<tr id="' . $container_order . '-1" class="' . matrix_container_group_row_class($container_order) . '">';
            if (get_post_type($container_order) == 'order_repair') {
              $email_body .= '<td>LFR' . $order->get_order_number() . ' - ' . esc_html(get_post_meta($order->get_id(), 'cart_name', true)) . '</td>';
            } else {
              $email_body .= '<td>LF0' . $order->get_order_number() . ' - ' . esc_html(get_post_meta($order->get_id(), 'cart_name', true)) . '</td>';
            }
            //$email_body .= '<td>LF0' . $order->get_order_number() . ' - ' . get_post_meta($order->get_id(), 'cart_name', true) . '</td>;
            $email_body .= '<td>' . $a . '</td>
                            <td>';
            if ($is_other_colour || (!empty($term_list[0]) && $term_list[0]->slug == 'pos')) {
              $email_body .= esc_html(get_the_title($product_id));
            } else {
              $email_body .= esc_html($atributes[$property_material] ?? '');
            }
            $email_body .= '</td>
                            <td>' . esc_html($property_width) . '</td>
                            <td>' . esc_html($property_height) . '</td>
                            <td>' . esc_html($property_depth) . '</td>
                            <td>' . $item_quantity . '</td>
                            <td>m2</td>
                            <td>' . round(floatval($property_total), 3) * $item_quantity . '</td>
                            <td>$' . dolarSum(str_replace(' ', '', ($atributes[$property_material] ?? '')) . '-dolar', $user_id) . '</td>';

            // repair: $dolar_price is already 0 for an item under warranty
            $email_body .= '<td>$' . round(floatval($dolar_price), 2) * $item_quantity . '</td>
                            <td class="csv-amount">' . matrix_container_csv_amount($csv_orders_array[$order->get_id()]['batten-' . $b] ?? null) . '</td>
                            <td class="csv-diff ' . $diff_class . ' ' . matrix_container_diff_class($diff_amount, matrix_container_has_csv($csv_orders_array[$order->get_id()]['batten-' . $b] ?? null)) . '">' . matrix_container_diff_money($diff_amount, matrix_container_has_csv($csv_orders_array[$order->get_id()]['batten-' . $b] ?? null)) . '</td>
                            <td>';

//                foreach ($frames as $frame) {
//                    $email_body .= esc_html($frame) . ' - ' . esc_html(get_post_meta(1, $frame . '-dolar', true)) . '<br>';
//                }
            $email_body .= '</td>
                            <td>';
            if ($a == $size) {
              $email_body .= matrix_container_money($order_sum);
            }
            $email_body .= '</td>
                            <td class="csv-total">';
            if ($a == $size) {
              $email_body .= (matrix_container_has_csv($csv_orders_array[$order->get_id()] ?? null) ? matrix_container_money($total_order_csv) : '<span class="matrix-no-csv">No CSV</span>');
            }
            $email_body .= '</td>
                        <td class="csv-diff-sum ' . $diff_class_sum . ' ' . matrix_container_diff_class($diff_sum, matrix_container_has_csv($csv_orders_array[$order->get_id()] ?? null)) . '">';
            if ($a == $size) {
              $email_body .= matrix_container_diff_money($diff_sum, matrix_container_has_csv($csv_orders_array[$order->get_id()] ?? null));
            }
            $email_body .= '</td>
                        </tr>';
          } else {

            if (!empty($property_nr_sections)) {
              $a++;
              $indiv_amount_csv = 0;
              $indiv_has_csv = false; // display only: a section of this item has a CSV line
              $nr_sections = intval($property_nr_sections);

              // 1) USD price of each section, used only when the item has no stored dolar_price
              //    (the order total used to read $sum before it was calculated, i.e. from the previous item)
              $section_sums = array();
              $section_frames = array();
              for ($sec = 1; $sec <= $nr_sections; $sec++) {
                /*  **********************************************************************
								--------------------------  Calcul Suma Dolari --------------------------
								**********************************************************************  */

                $sum = 0;

                //$discount_custom = get_user_meta($user_id, 'discount_custom',true);
                $frames = array();

                // each section on its own SQM (was the whole item's SQM, then the previous section's)
                $section_sqm = floatval(get_post_meta($product_id, 'property_total_section' . $sec, true));
                $sum = $section_sqm * floatval(get_post_meta(1, ($atributes[$property_material] ?? '') . '-dolar', true));
                $basic = $section_sqm * floatval(get_post_meta(1, ($atributes[$property_material] ?? '') . '-dolar', true));

                $frames[] = ($atributes[$property_frametype] ?? '');

                if (($property_style == 221) || ($property_style == 227) || ($property_style == 226) || ($property_style == 222) || ($property_style == 228)) {
                  $dolar_sum = dolarSum('Solid-dolar', $user_id);

                  $sum = $sum + ($dolar_sum * $basic) / 100;
                  $frames[] = ($atributes[$property_style] ?? '');
                }
                if ($property_style == 33) {
                  $dolar_sum = dolarSum('Shaped-dolar', $user_id);

                  $sum = $dolar_sum / 1;
                  $frames[] = ($atributes[$property_style] ?? '');
                }
                if ($property_style == 34) {
                  $dolar_sum = dolarSum('French_Door-dolar', $user_id);

                  $sum = $dolar_sum / 1;
                  $frames[] = ($atributes[$property_style] ?? '');
                }
                if ($property_style == 35) {
                  $dolar_sum = dolarSum('Tracked-dolar', $user_id);

                  $sum = $dolar_sum / 1;
                  $frames[] = ($atributes[$property_style] ?? '');
                }
                if (strlen($property_builtout) > 0 && !empty($property_builtout)) {
                  $frdepth = ($framesType[$property_frametype] ?? 0);
                  $sum_build_frame = $frdepth + intval($property_builtout);
                  if ($sum_build_frame <= 100) {
                    if (!empty(get_user_meta($user_id, 'Buildout-dolar', true)) || (get_user_meta($user_id, 'Buildout-dolar', true) > 0)) {
                      $sum = $sum + (floatval(get_user_meta($user_id, 'Buildout-dolar', true)) * $basic) / 100;
                    } else {
                      $sum = $sum + (floatval(get_post_meta(1, 'Buildout-dolar', true)) * $basic) / 100;
                    }
                  } else {
                    $sum = $sum + (20 * $basic) / 100;
                  }
                  $frames[] = 'Buildout';
                }
                if (($property_controltype == 403)) {
                  if (!empty(get_user_meta($user_id, 'Concealed_Rod-dolar', true)) || (get_user_meta($user_id, 'Concealed_Rod-dolar', true) > 0)) {
                    $result = get_user_meta($user_id, 'Concealed_Rod-dolar', true);
                    $sum = $sum + (floatval($result) * $basic) / 100;
                  } else {
                    $result = get_post_meta(1, 'Concealed_Rod-dolar', true);
                    $sum = $sum + floatval($result) * $section_sqm;
                  }

                  $frames[] = 'Concealed_Rod';
                }
                if (($property_hingecolour == 93)) {
                  $dolar_sum = dolarSum('Stainless_Steel-dolar', $user_id);

                  $sum = $sum + ($dolar_sum * $basic) / 100;
                  $frames[] = 'Stainless_Steel';
                }

// If tpost have buidout add 7%
                $t_buildout = array('property_t_buildout1', 'property_t_buildout2', 'property_t_buildout3', 'property_t_buildout4', 'property_t_buildout5', 'property_t_buildout6', 'property_t_buildout7', 'property_t_buildout8', 'property_t_buildout9', 'property_t_buildout10', 'property_t_buildout11', 'property_t_buildout12', 'property_t_buildout13', 'property_t_buildout14', 'property_t_buildout15');
                foreach ($t_buildout as $property_tb) {
                  if (!empty(get_post_meta($product_id, $property_tb . '_' . $sec, true))) {
                    $dolar_sum = dolarSum('T_Buildout-dolar', $user_id);

                    $sum = $sum + ($dolar_sum * $basic) / 100;
                    $frames[] = 'T_Buildout';
                    break;
                  }
                }
// If Cpost have buidout add 7%
                $c_buildout = array('property_c_buildout1', 'property_c_buildout2', 'property_c_buildout3', 'property_c_buildout4', 'property_c_buildout5', 'property_c_buildout6', 'property_c_buildout7', 'property_c_buildout8', 'property_c_buildout9', 'property_c_buildout10', 'property_c_buildout11', 'property_c_buildout12', 'property_c_buildout13', 'property_c_buildout14', 'property_c_buildout15');
                foreach ($c_buildout as $property_cb) {
                  if (!empty(get_post_meta($product_id, $property_cb . '_' . $sec, true))) {
                    $dolar_sum = dolarSum('C_Buildout-dolar', $user_id);

                    $sum = $sum + ($dolar_sum * $basic) / 100;
                    $frames[] = 'C_Buildout';
                    break;
                  }
                }
                if (($property_shuttercolour == 264) || ($property_shuttercolour == 265) || ($property_shuttercolour == 266) || ($property_shuttercolour == 267) || ($property_shuttercolour == 268) || ($property_shuttercolour == 269) || ($property_shuttercolour == 270) || ($property_shuttercolour == 271) || ($property_shuttercolour == 271) || ($property_shuttercolour == 273)) {
                  $dolar_sum = dolarSum('Colors-dolar', $user_id);

                  $sum = $sum + ($dolar_sum * $basic) / 100;
                  $frames[] = ($atributes[$property_shuttercolour] ?? '');
                }
                if (!empty($property_ringpull) && $property_ringpull == 'Yes') {
                  $dolar_sum = dolarSum('Ringpull-dolar', $user_id);

                  $sum = $sum + ($dolar_sum * $property_ringpull_volume);
                  $frames[] = 'Ringpull';
                }
                if (!empty($property_locks) && $property_locks == 'Yes') {
                  $dolar_sum = dolarSum('Lock-dolar', $user_id);

                  $sum = $sum + ($dolar_sum * $property_locks_volume);
                  $frames[] = 'Lock';
                }
                if (!empty($property_sparelouvres) && $property_sparelouvres == 'Yes') {
                  $dolar_sum = dolarSum('Spare_Louvres-dolar', $user_id);

                  $sum = $sum + $dolar_sum;
                  $frames[] = 'Spare_Louvres';
                }

                /*  **********************************************************************
								--------------------------   END - Calcul Suma Dolari --------------------------
								**********************************************************************  */

                $section_sums[$sec] = $sum;
                $section_frames[$sec] = $frames;
              }

              // 2) item and order totals
              if (empty($dolar_price)) {
                $dolar_price = array_sum($section_sums);
              }
              if (!$item_paid) {
                $dolar_price = 0;
              }
              $total_order = $total_order + floatval($dolar_price) * $item_data['quantity'];
              $order_sum = $total_order;

              // 3) one row per section
              for ($sec = 1; $sec <= $nr_sections; $sec++) {
                $k++;
                $frames = $section_frames[$sec];

                $indiv_amount_csv = $indiv_amount_csv + floatval($csv_orders_array[$order->get_id()][$k] ?? 0);
                if (matrix_container_has_csv($csv_orders_array[$order->get_id()][$k] ?? null)) {
                  $indiv_has_csv = true;
                }

                $diff_sum = floatval($order_sum) - floatval($total_order_csv);
                $diff_class_sum = 'neutral';
                if ($diff_sum < 0) {
                  $diff_class_sum = 'negative';
                } elseif ($diff_sum > 0) {
                  $diff_class_sum = 'positive';
                }
                if ($a != $size) {
                  $diff_class_sum = 'neutral';
                }
                if ($property_nr_sections == $sec) {
                  $diff_amount = (floatval($dolar_price) * $item_quantity) - floatval($indiv_amount_csv);
                  $diff_class = '';
                  if ($diff_amount < 0) {
                    $diff_class = 'negative';
                  } elseif ($diff_amount > 0) {
                    $diff_class = 'positive';
                  } else {
                    $diff_class = 'neutral';
                  }
                } else {
                  $diff_amount = 0;
                  $diff_class = 'neutral';
                }
// if($a == $size ){  $order_sum = $total_order; }
                $email_body .= '<tr id="' . $container_order . '-2" class="' . matrix_container_group_row_class($container_order) . '">';
                if (get_post_type($container_order) == 'order_repair') {
                  $email_body .= '<td>LFR' . $order->get_order_number() . ' - ' . esc_html(get_post_meta($order->get_id(), 'cart_name', true)) . '</td>';
                } else {
                  $email_body .= '<td>LF0' . $order->get_order_number() . ' - ' . esc_html(get_post_meta($order->get_id(), 'cart_name', true)) . '</td>';
                }

                $email_body .= '<td>' . $a . '</td>
                            <td>';
                if ($is_other_colour || (!empty($term_list[0]) && $term_list[0]->slug == 'pos')) {
                  $email_body .= esc_html(get_the_title($product_id));
                } else {
                  $email_body .= esc_html($atributes[$property_material] ?? '') . ' Idv' . $sec;
                }
                $email_body .= '</td>
                            <td>' . esc_html(get_post_meta($product_id, 'property_width' . $sec, true)) . '</td>
                            <td>' . esc_html($property_height) . '</td>
                            <td>' . esc_html($property_depth) . '</td>
                            <td>' . $item_quantity . '</td>
                            <td>m2</td>';
                $email_body .= '<td>' . round(floatval(get_post_meta($product_id, 'property_total_section' . $sec, true)), 3) * $item_quantity . '</td>';
                $email_body .= '<td>$' . dolarSum(str_replace(' ', '', ($atributes[$property_material] ?? '')) . '-dolar', $user_id) . '</td>';

                // repair: $dolar_price is already 0 for an item under warranty
                if ($property_nr_sections == $sec) {
                  $email_body .= '<td>$' . round(floatval($dolar_price), 2) * $item_quantity . '</td>
                            <td class="csv-amount">' . ($indiv_has_csv ? '$' . $indiv_amount_csv : matrix_container_csv_amount(null)) . '</td>
                            <td class="csv-diff ' . $diff_class . ' ' . matrix_container_diff_class($diff_amount, $indiv_has_csv) . '">' . matrix_container_diff_money($diff_amount, $indiv_has_csv) . '</td>
                            <td>';
                } else {
                  $email_body .= '<td>$0</td>
                            <td class="csv-amount">$0</td>
                            <td class="csv-diff ' . $diff_class . ' ' . matrix_container_diff_severity($diff_amount) . '">' . matrix_container_money($diff_amount, true) . '</td>
                            <td>';
                }
                foreach ($frames as $frame) {
                  $email_body .= esc_html($frame) . ' - ' . esc_html(get_post_meta(1, $frame . '-dolar', true)) . '<br>';
                }
                $email_body .= '</td>
                            <td>';

                if ($a == $size && $property_nr_sections == $sec) {
                  $email_body .= matrix_container_money($order_sum);
                }
                $email_body .= '</td>
                            <td class="csv-total">';
                if ($a == $size && $property_nr_sections == $sec) {
                  $email_body .= (matrix_container_has_csv($csv_orders_array[$order->get_id()] ?? null) ? matrix_container_money($total_order_csv) : '<span class="matrix-no-csv">No CSV</span>');
                }
                $email_body .= '</td>
                        <td class="csv-diff-sum ' . $diff_class_sum . ' ' . matrix_container_diff_class($diff_sum, matrix_container_has_csv($csv_orders_array[$order->get_id()] ?? null)) . '">';
                if ($a == $size && $property_nr_sections == $sec) {

                  $email_body .= matrix_container_diff_money($diff_sum, matrix_container_has_csv($csv_orders_array[$order->get_id()] ?? null));
                }
                $email_body .= '</td>
                        </tr>';
              }
            } else {
              $k++;
              $a++;
              /*  **********************************************************************
							--------------------------  Calcul Suma Dolari --------------------------
							**********************************************************************  */

              $sum = 0;

              //$discount_custom = get_user_meta($user_id, 'discount_custom',true);
              $frames = array();

              $sum = floatval(get_post_meta(1, ($atributes[$property_material] ?? '') . '-dolar', true));
              $basic = floatval(get_post_meta(1, ($atributes[$property_material] ?? '') . '-dolar', true));

              $sum = floatval($property_total) * floatval(get_post_meta(1, ($atributes[$property_material] ?? '') . '-dolar', true));
              $basic = floatval($property_total) * floatval(get_post_meta(1, ($atributes[$property_material] ?? '') . '-dolar', true));
              //echo 'SUM 1: '.$sum.'<br>';
              //echo 'BASIC 1: '.$basic.'<br>';

              // $sum = $property_total*100;
              // echo 'SUM 1: '.$sum.'<br>';
              // $basic = $property_total*100;
              // echo 'BASIC 1: '.$basic.'<br>';
              //style
              $frames[] = ($atributes[$property_frametype] ?? '');
              if ($property_frametype == 171) {
                //$sum = get_post_meta(1, 'P4028X-dolar', true) / 1;
                //echo 'SUM 10: '.$sum.'<br>';
                //echo 'BASIC 10: '.$basic.'<br>';
                //$frames[] = ($atributes[$property_frametype] ?? '');
              }
              if ($property_frametype == 322) {
                //$sum = get_post_meta(1, 'P4008T-dolar', true) / 1;
                //echo 'SUM 10: '.$sum.'<br>';
                //echo 'BASIC 10: '.$basic.'<br>';
                //$frames[] = ($atributes[$property_frametype] ?? '');
              }
              if ($property_frametype == 319) {
                //$sum = get_post_meta(1, 'P4008W-dolar', true) / 1;
                //echo 'SUM 10: '.$sum.'<br>';
                //echo 'BASIC 10: '.$basic.'<br>';
                //$frames[] = ($atributes[$property_frametype] ?? '');
              }
              if (($property_style == 221) || ($property_style == 227) || ($property_style == 226) || ($property_style == 222) || ($property_style == 228)) {
                $dolar_sum = dolarSum('Solid-dolar', $user_id);

                $sum = $sum + ($dolar_sum * $basic) / 100;
                //echo 'SUM 2: '.$sum.'<br>';
                //echo 'BASIC 2: '.$basic.'<br>';
                $frames[] = ($atributes[$property_style] ?? '');
              }
              if ($property_style == 33) {
                $dolar_sum = dolarSum('Shaped-dolar', $user_id);

                $sum = $dolar_sum / 1;
                //echo 'SUM 3: '.$sum.'<br>';
                //echo 'BASIC 3: '.$basic.'<br>';
                $frames[] = ($atributes[$property_style] ?? '');
              }
              if ($property_style == 34) {
                $dolar_sum = dolarSum('French_Door-dolar', $user_id);

                $sum = $dolar_sum / 1;
                //echo 'SUM 3: '.$sum.'<br>';
                //echo 'BASIC 3: '.$basic.'<br>';
                $frames[] = ($atributes[$property_style] ?? '');
              }
              if ($property_style == 35) {
                $dolar_sum = dolarSum('Tracked-dolar', $user_id);

                $sum = $dolar_sum / 1;
                //echo 'SUM 4: '.$sum.'<br>';
                //echo 'BASIC 4: '.$basic.'<br>';
                $frames[] = ($atributes[$property_style] ?? '');
              }
              if (strlen($property_builtout) > 0 && !empty($property_builtout)) {
                $frdepth = ($framesType[$property_frametype] ?? 0);
                $sum_build_frame = $frdepth + intval($property_builtout);
                if ($sum_build_frame <= 100) {
                  if (!empty(get_user_meta($user_id, 'Buildout-dolar', true)) || (get_user_meta($user_id, 'Buildout-dolar', true) > 0)) {
                    $sum = $sum + (floatval(get_user_meta($user_id, 'Buildout-dolar', true)) * $basic) / 100;
                  } else {
                    $sum = $sum + (floatval(get_post_meta(1, 'Buildout-dolar', true)) * $basic) / 100;
                  }
                } else {
                  $sum = $sum + (20 * $basic) / 100;
                }
                $frames[] = 'Buildout';
              }
              if ($property_frametype == 171) {

                $sum = $sum + (floatval(get_post_meta(1, 'P4028X-dolar', true)) * $basic) / 100;
                if (!empty(get_post_meta(1, 'blackoutblind-dolar', true)) || (floatval(get_post_meta(1, 'blackoutblind-dolar', true)) > 0)) {
                  $sum = $sum + floatval(get_post_meta(1, 'blackoutblind-dolar', true)) * round(floatval($property_total), 2);
                }

                if (!empty($property_tposttype)) {
                  if (!empty(get_post_meta(1, 'tposttype_blackout-dolar', true)) || (floatval(get_post_meta(1, 'tposttype_blackout-dolar', true)) > 0)) {
                    $sum = $sum + (floatval(get_post_meta(1, 'tposttype_blackout-dolar', true)) * $basic) / 100;
                  }
                }
              }
//                    if (strlen($property_builtout) > 0 && !empty($property_builtout)) {
//                        $sum = $sum + (get_post_meta(1, 'Buildout-dolar', true) * $basic) / 100;
//                        //echo 'SUM 5: '.$sum.'<br>';
//                        //echo 'BASIC 5: '.$basic.'<br>';
//                        $frames[] = 'Buildout';
//                    }
              if (($property_controltype == 403)) {

                if (!empty(get_user_meta($user_id, 'Concealed_Rod-dolar', true)) || (get_user_meta($user_id, 'Concealed_Rod-dolar', true) > 0)) {
                  $result = get_user_meta($user_id, 'Concealed_Rod-dolar', true);
                  $sum = $sum + (floatval($result) * $basic) / 100;
                } else {
                  $result = get_post_meta(1, 'Concealed_Rod-dolar', true);
                  $sum = $sum + floatval($result) * floatval($property_total);
                }

                // echo 'SUM 6: '.$sum.'<br>';
                // echo 'BASIC 6: '.$basic.'<br>';
                $frames[] = 'Concealed_Rod';
              }
              if (($property_hingecolour == 93)) {
                $dolar_sum = dolarSum('Stainless_Steel-dolar', $user_id);

                $sum = $sum + ($dolar_sum * $basic) / 100;
                //echo 'SUM 6: '.$sum.'<br>';
                //echo 'BASIC 6: '.$basic.'<br>';
                $frames[] = 'Stainless_Steel';
              }
              $bayangle = array('property_ba1', 'property_ba2', 'property_ba3', 'property_ba4', 'property_ba5', 'property_ba6', 'property_ba7', 'property_ba8', 'property_ba9', 'property_ba10', 'property_ba11', 'property_ba12', 'property_ba13', 'property_ba14', 'property_ba15');
              $bpost_unghi = 0;
              foreach ($bayangle as $property_ba) {
                if (!empty($property_ba)) {
                  if (!empty(get_post_meta($product_id, $property_ba, true))) {
                    if ($property_ba == 90) {
                      // echo '----- Unghi egal cu 135 sau 90: '.$property_ba.' ------';
                    } elseif ($property_ba == 135) {
                      // echo '----- Unghi egal cu 135 sau 90: '.$property_ba.' ------';
                    } else {
                      $dolar_sum = dolarSum('Bay_Angle-dolar', $user_id);

                      $sum = $sum + ($dolar_sum * $basic) / 100;
                      // echo 'SUM 7: '.$sum.'<br>';
                      // echo 'BASIC 7: '.$basic.'<br>';
                      // echo '----- Unghi diferit de  90: '.$property_ba.' ADAUGARE 10%------';
                      $bpost_unghi++;
                      $frames[] = 'Bay_Angle';
                      break;
                    }
                  }
                }
              }
              if ($bpost_unghi == 0) {
                // If Bpost have buidout add 7%
                $b_buildout = array('property_b_buildout1', 'property_b_buildout2', 'property_b_buildout3', 'property_b_buildout4', 'property_b_buildout5', 'property_b_buildout6', 'property_b_buildout7', 'property_b_buildout8', 'property_b_buildout9', 'property_b_buildout10', 'property_b_buildout11', 'property_b_buildout12', 'property_b_buildout13', 'property_b_buildout14', 'property_b_buildout15');
                foreach ($b_buildout as $property_bb) {
                  if (!empty(get_post_meta($product_id, $property_bb, true))) {
                    if (!empty($property_bb)) {
                      $dolar_sum = dolarSum('B_Buildout-dolar', $user_id);

                      $sum = $sum + ($dolar_sum * $basic) / 100;
                      //echo 'SUM 7: '.$sum.'<br>';
                      // echo 'BASIC 7: '.$basic.'<br>';
                      $frames[] = 'B_Buildout';
                      break;
                    }
                  }
                }
              }
// If tpost have buidout add 7%
              $t_buildout = array('property_t_buildout1', 'property_t_buildout2', 'property_t_buildout3', 'property_t_buildout4', 'property_t_buildout5', 'property_t_buildout6', 'property_t_buildout7', 'property_t_buildout8', 'property_t_buildout9', 'property_t_buildout10', 'property_t_buildout11', 'property_t_buildout12', 'property_t_buildout13', 'property_t_buildout14', 'property_t_buildout15');
              foreach ($t_buildout as $property_tb) {
                if (!empty(get_post_meta($product_id, $property_tb, true))) {
                  if (!empty($property_tb)) {
                    $dolar_sum = dolarSum('T_Buildout-dolar', $user_id);

                    $sum = $sum + ($dolar_sum * $basic) / 100;
                    //echo 'SUM 7: '.$sum.'<br>';
                    //echo 'BASIC 7: '.$basic.'<br>';
                    $frames[] = 'T_Buildout';
                    break;
                  }
                }
              }
// If Cpost have buidout add 7%
              $c_buildout = array('property_c_buildout1', 'property_c_buildout2', 'property_c_buildout3', 'property_c_buildout4', 'property_c_buildout5', 'property_c_buildout6', 'property_c_buildout7', 'property_c_buildout8', 'property_c_buildout9', 'property_c_buildout10', 'property_c_buildout11', 'property_c_buildout12', 'property_c_buildout13', 'property_c_buildout14', 'property_c_buildout15');
              foreach ($c_buildout as $property_cb) {
                if (!empty(get_post_meta($product_id, $property_cb, true))) {
                  if (!empty($property_cb)) {
                    $dolar_sum = dolarSum('C_Buildout-dolar', $user_id);

                    $sum = $sum + ($dolar_sum * $basic) / 100;
                    //echo 'SUM 7: '.$sum.'<br>';
                    //echo 'BASIC 7: '.$basic.'<br>';
                    $frames[] = 'C_Buildout';
                    break;
                  }
                }
              }
              if (($property_shuttercolour == 264) || ($property_shuttercolour == 265) || ($property_shuttercolour == 266) || ($property_shuttercolour == 267) || ($property_shuttercolour == 268) || ($property_shuttercolour == 269) || ($property_shuttercolour == 270) || ($property_shuttercolour == 271) || ($property_shuttercolour == 271) || ($property_shuttercolour == 273)) {
                $dolar_sum = dolarSum('Colors-dolar', $user_id);

                $sum = $sum + ($dolar_sum * $basic) / 100;
                //echo 'SUM 11: '.$sum.'<br>';
                //echo 'BASIC 11: '.$basic.'<br>';
                $frames[] = ($atributes[$property_shuttercolour] ?? '');
              }
              if (!empty($property_ringpull) && $property_ringpull == 'Yes') {
                $dolar_sum = dolarSum('Ringpull-dolar', $user_id);

                $sum = $sum + ($dolar_sum * $property_ringpull_volume);
                //echo 'SUM 8: '.$sum.'<br>';
                //echo 'BASIC 8: '.$basic.'<br>';
                $frames[] = 'Ringpull';
              }
              if (!empty($property_locks) && $property_locks == 'Yes') {
                $dolar_sum = dolarSum('Lock-dolar', $user_id);

                $sum = $sum + ($dolar_sum * $property_locks_volume);
                //echo 'SUM 8: '.$sum.'<br>';
                //echo 'BASIC 8: '.$basic.'<br>';
                $frames[] = 'Lock';
              }
              if (!empty($property_sparelouvres) && $property_sparelouvres == 'Yes') {
                $dolar_sum = dolarSum('Spare_Louvres-dolar', $user_id);

                $sum = $sum + $dolar_sum;
                //echo 'SUM 9: '.$sum.'<br>';
                //echo 'BASIC 9: '.$basic.'<br>';
                $frames[] = 'Spare_Louvres';
              }
//print_r($frames);
//echo "Suma_total DOLARS: ".$sum.'<br><br><br>';

              /*  **********************************************************************
							--------------------------   END - Calcul Suma Dolari --------------------------
							**********************************************************************  */

              if (empty($dolar_price)) {
                $dolar_price = $sum;
              }
              if (!$item_paid) {
                $dolar_price = 0;
              }

              $total_order = $total_order + floatval($dolar_price) * $item_data['quantity'];
              $order_sum = $total_order;

              $diff_sum = floatval($order_sum) - floatval($total_order_csv);
              $diff_class_sum = 'neutral';
              if ($diff_sum < 0) {
                $diff_class_sum = 'negative';
              } elseif ($diff_sum > 0) {
                $diff_class_sum = 'positive';
              }
              if ($a != $size) {
                $diff_class_sum = 'neutral';
              }

              $diff_amount = (floatval($dolar_price) * $item_quantity) - floatval($csv_orders_array[$order->get_id()][$k] ?? 0);
              $diff_class = '';
              if ($diff_amount < 0) {
                $diff_class = 'negative';
              } elseif ($diff_amount > 0) {
                $diff_class = 'positive';
              } else {
                $diff_class = 'neutral';
              }
// if($a == $size ){  $order_sum = $total_order; }
              $email_body .= '<tr id="' . $container_order . '-3" class="' . matrix_container_group_row_class($container_order) . '">';
              if (get_post_type($container_order) == 'order_repair') {
                $email_body .= '<td>LFR' . $order->get_order_number() . ' - ' . esc_html(get_post_meta($order->get_id(), 'cart_name', true)) . '</td>';
              } else {
                $email_body .= '<td>LF0' . $order->get_order_number() . ' - ' . esc_html(get_post_meta($order->get_id(), 'cart_name', true)) . '</td>';
              }

              $email_body .= '<td>' . $a . '</td>
                            <td>';
              if ($is_other_colour || (!empty($term_list[0]) && $term_list[0]->slug == 'pos')) {
                $email_body .= esc_html(get_the_title($product_id));
              } else {
                $email_body .= esc_html($atributes[$property_material] ?? '');
              }
              $email_body .= '</td>
                            <td>' . esc_html($property_width) . '</td>
                            <td>' . esc_html($property_height) . '</td>
                            <td>' . esc_html($property_depth) . '</td>
                            <td>' . $item_quantity . '</td>
                            <td>m2</td>';
              $email_body .= '<td>' . round(floatval($property_total), 3) * $item_quantity . '</td>';
              $email_body .= '<td>$' . dolarSum(str_replace(' ', '', ($atributes[$property_material] ?? '')) . '-dolar', $user_id) . '</td>';

              // repair: $dolar_price is already 0 for an item under warranty
              $email_body .= '<td>$' . round(floatval($dolar_price), 2) * $item_quantity . '</td>
                            <td class="csv-amount">' . matrix_container_csv_amount($csv_orders_array[$order->get_id()][$k] ?? null) . '</td>
                            <td class="csv-diff ' . $diff_class . ' ' . matrix_container_diff_class($diff_amount, matrix_container_has_csv($csv_orders_array[$order->get_id()][$k] ?? null)) . '">' . matrix_container_diff_money($diff_amount, matrix_container_has_csv($csv_orders_array[$order->get_id()][$k] ?? null)) . '</td>
                            <td>';
              foreach ($frames as $frame) {
                $email_body .= esc_html($frame) . ' - ' . esc_html(get_post_meta(1, $frame . '-dolar', true)) . '<br>';
              }
              $email_body .= '</td>
                            <td>';
              if ($a == $size) {
                $email_body .= matrix_container_money($order_sum);
              }
              $email_body .= '</td>
                            <td class="csv-total">';
              if ($a == $size) {
                $email_body .= (matrix_container_has_csv($csv_orders_array[$order->get_id()] ?? null) ? matrix_container_money($total_order_csv) : '<span class="matrix-no-csv">No CSV</span>');
              }
              $email_body .= '</td>
                        <td class="csv-diff-sum ' . $diff_class_sum . ' ' . matrix_container_diff_class($diff_sum, matrix_container_has_csv($csv_orders_array[$order->get_id()] ?? null)) . '">';
              if ($a == $size) {

                $email_body .= matrix_container_diff_money($diff_sum, matrix_container_has_csv($csv_orders_array[$order->get_id()] ?? null));
              }
              $email_body .= '</td>
                        </tr>';
            }
          }
        }
      }
      // Once per order (was added on every shutter row with the running total, so overcounted, and
      // skipped batten-only and individual-only orders). Repairs count too: their items without
      // warranty are paid.
      $order_csv_once = isset($csv_counted[$order->get_id()]) ? 0 : $total_order_csv;
      $csv_counted[$order->get_id()] = true;
      $payment_order = $payment_order + $total_order;
      $payment_order_csv = $payment_order_csv + $order_csv_once;
      if ($company === 'Lifetime Shutters') {
        $lifetime_orders['total_dolar'] += $total_order;
        $lifetime_orders['csv_total_dolar'] += $order_csv_once;
      } else {
        $customers_orders['total_dolar'] += $total_order;
        $customers_orders['csv_total_dolar'] += $order_csv_once;
      }
      //$payment_order = $payment_order + $total_order;
    }
  }
  /*
	 * Show orders extra from csv
	 */

  $csv_matrix_orders_plus = array();
  //  print_r($csv_orders_array);
  foreach ($csv_orders_array as $order => $val) {
    // CSV lines whose order number was not found on the site are stored under '' (see
    // matrix_csv_container_order_id()); they used to give "meta_value = " SQL errors here
    if (!is_numeric($order) || (int) $order <= 0) {
      echo '<script>console.warn("Container Orders Prices: CSV lines with an order number not found on the site", ' . wp_json_encode(array('lines' => array_keys((array) $val), 'container_id' => $current_container_id)) . ');</script>';
      continue;
    }

    global $wpdb;
    $repairs_array = $wpdb->get_col($wpdb->prepare("SELECT post_id FROM $wpdb->postmeta WHERE meta_key = 'order-id-original' AND meta_value = %s", (string) (int) $order));

    // in the container itself, or through one of its repairs: not an extra order
    if (in_array((int) $order, array_map('intval', $container_orders), true)) {
      continue;
    }
    if (array_intersect(array_map('intval', $repairs_array), array_map('intval', $container_orders))) {
      continue;
    }
    $csv_matrix_orders_plus[$order] = '0';
  }

  foreach ($csv_matrix_orders_plus as $order => $val) {
    global $wpdb;
    $results = $wpdb->get_col($wpdb->prepare("SELECT post_id FROM $wpdb->postmeta WHERE meta_key = 'order-id-original' AND meta_value = %s", (string) (int) $order));

    //$order = new WC_Order( $order_id );
    //$order = wc_get_order($order);
    //$items = $order->get_items();
    //$order_data = $order->get_data();

$csv_order_id = $order;
$order = wc_get_order($csv_order_id);

if (!$order) {
    echo '<script>';
    echo 'console.warn("Container Orders Prices: Invalid WooCommerce order ID", '
        . json_encode([
            'order_id' => $csv_order_id,
            'container_id' => $current_container_id
        ])
        . ');';
    echo '</script>';

    continue;
}

$items = $order->get_items();
$order_data = $order->get_data();
$company = $order->get_billing_company();

    // A repair of this order shipped in this container (its post is not in the container's list):
    // the rows are shown as LFR and items under warranty are $0.
    $repair_in_this_container = 0;
    foreach ($results as $repair_post_id) {
      if ((string) get_post_meta($repair_post_id, 'container_id', true) === (string) $current_container_id) {
        $repair_in_this_container = (int) $repair_post_id;
        break;
      }
    }
    $is_repair = $repair_in_this_container > 0;
    $warranty = $is_repair ? get_post_meta($repair_in_this_container, 'warranty', true) : array();
    if (!is_array($warranty)) {
      $warranty = array();
    }

    $total_order_csv = 0;
    foreach (($csv_orders_array[$order->get_id()] ?? array()) as $csv_item) {
      $total_order_csv += floatval($csv_item);
    }

    // echo '<pre>';
    // print_r($order_data);
    // echo '</pre>';
    $i = 0;
    $atributes = get_post_meta(1, 'attributes_array', true);

    $user_id = $order->get_customer_id();

    $nr_code_prod = array();
    foreach ($order->get_items() as $prod => $item_data) {
      $i++;
      $product = $item_data->get_product();
      $product_id = $item_data->get_product_id();

      $nr_g = get_post_meta($product_id, 'counter_g', true);
      $nr_t = get_post_meta($product_id, 'counter_t', true);
      $nr_b = get_post_meta($product_id, 'counter_b', true);
      $nr_c = get_post_meta($product_id, 'counter_c', true);

      if (!empty($nr_code_prod)) {
        if ($nr_code_prod['g'] < $nr_g) {
          $nr_code_prod['g'] = $nr_g;
        }
        if ($nr_code_prod['t'] < $nr_t) {
          $nr_code_prod['t'] = $nr_t;
        }
        if ($nr_code_prod['b'] < $nr_b) {
          $nr_code_prod['b'] = $nr_b;
        }
        if ($nr_code_prod['c'] < $nr_c) {
          $nr_code_prod['c'] = $nr_c;
        }
      } else {
        $nr_code_prod['g'] = $nr_g;
        $nr_code_prod['t'] = $nr_t;
        $nr_code_prod['b'] = $nr_b;
        $nr_code_prod['c'] = $nr_c;
      }
    }

    $array_att = array();
    $a = 0;
    $k = 0;
    $b = 0;
    $total_order = 0;
    $size = count($order->get_items());
    foreach ($order->get_items() as $prod => $item_data) {
      $i++;

      $product = $item_data->get_product();
      $product_id = $item_data->get_product_id();
      // Get an instance of corresponding the WC_Product object

      $item_quantity = $item_data->get_quantity(); // Get the item quantity

      $item_total = $item_data->get_total(); // Get the item line total
      $item_paid = !$is_repair || (($warranty[$prod] ?? '') == 'No');

      $property_room_other = get_post_meta($product_id, 'property_room_other', true);
      $property_style = get_post_meta($product_id, 'property_style', true);
      $property_frametype = get_post_meta($product_id, 'property_frametype', true);
      $property_tposttype = get_post_meta($product_id, 'property_tposttype', true);

      $attachment = get_post_meta($product_id, 'attachment', true);
      $array_att[] = $attachment;

      $property_category = get_post_meta($product_id, 'shutter_category', true);
      $property_material = get_post_meta($product_id, 'property_material', true);
      $property_width = get_post_meta($product_id, 'property_width', true);
      $property_height = get_post_meta($product_id, 'property_height', true);
      $property_depth = get_post_meta($product_id, 'property_depth', true);
      $property_midrailheight = get_post_meta($product_id, 'property_midrailheight', true);
      $property_midrailheight2 = get_post_meta($product_id, 'property_midrailheight2', true);
      $property_midraildivider1 = get_post_meta($product_id, 'property_midraildivider1', true);
      $property_midraildivider2 = get_post_meta($product_id, 'property_midraildivider2', true);
      $property_midrailpositioncritical = get_post_meta($product_id, 'property_midrailpositioncritical', true);
      $property_totheight = get_post_meta($product_id, 'property_totheight', true);
      $property_horizontaltpost = get_post_meta($product_id, 'property_horizontaltpost', true);
      $property_bladesize = get_post_meta($product_id, 'property_bladesize', true);
      $property_fit = get_post_meta($product_id, 'property_fit', true);
      $property_frameleft = get_post_meta($product_id, 'property_frameleft', true);
      $property_frameright = get_post_meta($product_id, 'property_frameright', true);
      $property_frametop = get_post_meta($product_id, 'property_frametop', true);
      $property_framebottom = get_post_meta($product_id, 'property_framebottom', true);
      $property_builtout = get_post_meta($product_id, 'property_builtout', true);
      $property_stile = get_post_meta($product_id, 'property_stile', true);
      $property_hingecolour = get_post_meta($product_id, 'property_hingecolour', true);
      $property_shuttercolour = get_post_meta($product_id, 'property_shuttercolour', true);
      $property_blackoutblindcolour = get_post_meta($product_id, 'property_blackoutblindcolour', true);
      $property_shuttercolour_other = get_post_meta($product_id, 'property_shuttercolour_other', true);
      $property_controltype = get_post_meta($product_id, 'property_controltype', true);
      $property_controlsplitheight = get_post_meta($product_id, 'property_controlsplitheight', true);
      $property_controlsplitheight2 = get_post_meta($product_id, 'property_controlsplitheight2', true);
      $property_layoutcode = get_post_meta($product_id, 'property_layoutcode', true);
      $property_t1 = get_post_meta($product_id, 'property_t1', true);
      $property_total = get_post_meta($product_id, 'property_total', true);

      $property_sparelouvres = get_post_meta($product_id, 'property_sparelouvres', true);
      $property_ringpull = get_post_meta($product_id, 'property_ringpull', true);
      $property_locks = get_post_meta($product_id, 'property_locks', true);
      $property_ringpull_volume = floatval(get_post_meta($product_id, 'property_ringpull_volume', true));
      $property_locks_volume = floatval(get_post_meta($product_id, 'property_locks_volume', true));
      $price = get_post_meta($product_id, '_price', true);
      $regular_price = get_post_meta($product_id, '_regular_price', true);
      $sale_price = get_post_meta($product_id, '_sale_price', true);

      $sections_price = get_post_meta($product_id, 'sections_price', true);

      $price_earth = get_post_meta(1, 'Earth', true);
      $price_green = get_post_meta(1, 'Green', true);
      $price_biowood = get_post_meta(1, 'Biowood', true);
      $price_basswood = get_post_meta(1, 'Basswood', true);
      $dolar_price = get_post_meta($product_id, 'dolar_price', true);

      $materials = array('Earth' => $price_earth, 'Green' => $price_green, 'Biowood' => $price_biowood, 'Basswood' => $price_basswood);

      $term_list = wp_get_post_terms($product_id, 'product_cat', array("fields" => "all"));
      // echo '<pre>';
      // print_r($term_list->slug);
      // echo '</pre>';
      // 337 Other Colour, 72951 Other Colour Earth: fixed $100, shown and counted as a normal row
      $is_other_colour = in_array((int) $product_id, array(337, 72951), true);
      if ($is_other_colour) {
        $dolar_price = 100;
      }
      if ($property_category === 'Batten') {
        $b++;
        $a++;

        if (empty($dolar_price)) {
          $battenCustomDolar = floatval(get_post_meta(1, 'BattenCustom-dolar', true));
          $dolar_price = floatval($property_total) * $battenCustomDolar;
        }
        if (!$item_paid) {
          $dolar_price = 0;
        }

        // extra orders from the CSV count in the totals (they used to add 0)
        $total_order = $total_order + floatval($dolar_price) * $item_data['quantity'];
        $order_sum = $total_order;

        $diff_sum = floatval($order_sum) - floatval($total_order_csv);

        $diff_class_sum = 'neutral';
        if ($diff_sum < 0) {
          $diff_class_sum = 'negative';
        } elseif ($diff_sum > 0) {
          $diff_class_sum = 'positive';
        }
        if ($a != $size) {
          $diff_class_sum = 'neutral';
        }
        $diff_amount = (floatval($dolar_price) * $item_quantity) - floatval($csv_orders_array[$order->get_id()]['batten-' . $b] ?? 0);
        $diff_class = '';
        if ($diff_amount < 0) {
          $diff_class = 'negative';
        } elseif ($diff_amount > 0) {
          $diff_class = 'positive';
        } else {
          $diff_class = 'neutral';
        }
// if($a == $size ){  $order_sum = $total_order; }

        $email_body .= '<tr id="' . $order->get_id() . '-4" class="matrix-row-extra ' . matrix_container_group_row_class('extra-' . $order->get_id()) . '">';
        if ($is_repair) {
          $email_body .= '<td>LFR' . $order->get_order_number() . ' - ' . esc_html(get_post_meta($order->get_id(), 'cart_name', true)) . ' <span class="matrix-badge matrix-badge-extra">Not in container</span>' . '</td>';
        } else {
          $email_body .= '<td>LF0' . $order->get_order_number() . ' - ' . esc_html(get_post_meta($order->get_id(), 'cart_name', true)) . ' <span class="matrix-badge matrix-badge-extra">Not in container</span>' . '</td>';
        }
        //$email_body .= '<td>LF0' . $order->get_order_number() . ' - ' . get_post_meta($order->get_id(), 'cart_name', true) . '</td>;
        $email_body .= '<td>' . $a . '</td>
                            <td>';
        if ($is_other_colour || (!empty($term_list[0]) && $term_list[0]->slug == 'pos')) {
          $email_body .= esc_html(get_the_title($product_id));
        } else {
          $email_body .= esc_html($atributes[$property_material] ?? '');
        }
        $email_body .= '</td>
                            <td>' . esc_html($property_width) . '</td>
                            <td>' . esc_html($property_height) . '</td>
                            <td>' . esc_html($property_depth) . '</td>
                            <td>' . $item_quantity . '</td>
                            <td>m2</td>
                            <td>' . round(floatval($property_total), 3) * $item_quantity . '</td>
                            <td>$' . dolarSum(str_replace(' ', '', ($atributes[$property_material] ?? '')) . '-dolar', $user_id) . '</td>';
        $email_body .= '<td>$' . round(floatval($dolar_price), 2) * $item_quantity . '</td>
                          <td class="csv-amount">' . matrix_container_csv_amount($csv_orders_array[$order->get_id()]['batten-' . $b] ?? null) . '</td>
                          <td class="csv-diff ' . $diff_class . ' ' . matrix_container_diff_class($diff_amount, matrix_container_has_csv($csv_orders_array[$order->get_id()]['batten-' . $b] ?? null)) . '">' . matrix_container_diff_money($diff_amount, matrix_container_has_csv($csv_orders_array[$order->get_id()]['batten-' . $b] ?? null)) . '</td>
                          <td>';

//                foreach ($frames as $frame) {
//                    $email_body .= esc_html($frame) . ' - ' . esc_html(get_post_meta(1, $frame . '-dolar', true)) . '<br>';
//                }
        $email_body .= '</td>
                            <td>';
        if ($a == $size) {
          $email_body .= matrix_container_money($order_sum);
        }
        $email_body .= '</td>
                          <td class="csv-total">';
        if ($a == $size) {
          $email_body .= (matrix_container_has_csv($csv_orders_array[$order->get_id()] ?? null) ? matrix_container_money($total_order_csv) : '<span class="matrix-no-csv">No CSV</span>');
        }
        $email_body .= '</td>
                      <td class="csv-diff-sum ' . $diff_class_sum . ' ' . matrix_container_diff_class($diff_sum, matrix_container_has_csv($csv_orders_array[$order->get_id()] ?? null)) . '">';
        if ($a == $size) {
          $email_body .= matrix_container_diff_money($diff_sum, matrix_container_has_csv($csv_orders_array[$order->get_id()] ?? null));
        }

        $email_body .= '</td>
                        </tr>';
      } else {
        $k++;
        $a++;
        /*  **********************************************************************
				--------------------------  Calcul Suma Dolari --------------------------
				**********************************************************************  */

        $sum = 0;

        //$discount_custom = get_user_meta($user_id, 'discount_custom',true);
        $frames = array();

        $sum = floatval($property_total) * floatval(get_post_meta(1, ($atributes[$property_material] ?? '') . '-dolar', true));
        $basic = floatval($property_total) * floatval(get_post_meta(1, ($atributes[$property_material] ?? '') . '-dolar', true));

        // $sum = $property_total*100;
        // echo 'SUM 1: '.$sum.'<br>';
        // $basic = $property_total*100;
        // echo 'BASIC 1: '.$basic.'<br>';
        //style
        $frames[] = ($atributes[$property_frametype] ?? '');
        if ($property_frametype == 171) {
          //$sum = get_post_meta(1, 'P4028X-dolar', true) / 1;
          //echo 'SUM 10: '.$sum.'<br>';
          //echo 'BASIC 10: '.$basic.'<br>';
          // $frames[] = ($atributes[$property_frametype] ?? '');
        }
        if ($property_frametype == 322) {
          //$sum = get_post_meta(1, 'P4008T-dolar', true) / 1;
          //echo 'SUM 10: '.$sum.'<br>';
          //echo 'BASIC 10: '.$basic.'<br>';
          // $frames[] = ($atributes[$property_frametype] ?? '');
        }
        if ($property_frametype == 319) {
          //$sum = get_post_meta(1, 'P4008W-dolar', true) / 1;
          //echo 'SUM 10: '.$sum.'<br>';
          //echo 'BASIC 10: '.$basic.'<br>';
          // $frames[] = ($atributes[$property_frametype] ?? '');
        }
        if (($property_style == 221) || ($property_style == 227) || ($property_style == 226) || ($property_style == 222) || ($property_style == 228)) {
          $sum = $sum + (floatval(get_post_meta(1, 'Solid-dolar', true)) * $basic) / 100;
          //echo 'SUM 2: '.$sum.'<br>';
          //echo 'BASIC 2: '.$basic.'<br>';
          $frames[] = ($atributes[$property_style] ?? '');
        }
        if ($property_style == 33) {
          $sum = floatval(get_post_meta(1, 'Shaped-dolar', true)) / 1;
          //echo 'SUM 3: '.$sum.'<br>';
          //echo 'BASIC 3: '.$basic.'<br>';
          $frames[] = ($atributes[$property_style] ?? '');
        }
        if ($property_style == 34) {
          $sum = floatval(get_post_meta(1, 'French_Door-dolar', true)) / 1;
          //echo 'SUM 3: '.$sum.'<br>';
          //echo 'BASIC 3: '.$basic.'<br>';
          $frames[] = ($atributes[$property_style] ?? '');
        }
        if ($property_style == 35) {
          $sum = floatval(get_post_meta(1, 'Tracked-dolar', true)) / 1;
          //echo 'SUM 4: '.$sum.'<br>';
          //echo 'BASIC 4: '.$basic.'<br>';
          $frames[] = ($atributes[$property_style] ?? '');
        }
        if (strlen($property_builtout) > 0 && !empty($property_builtout)) {
          $frdepth = ($framesType[$property_frametype] ?? 0);
          $sum_build_frame = $frdepth + intval($property_builtout);
          if ($sum_build_frame <= 100) {
            if (!empty(get_user_meta($user_id, 'Buildout-dolar', true)) || (get_user_meta($user_id, 'Buildout-dolar', true) > 0)) {
              $sum = $sum + (floatval(get_user_meta($user_id, 'Buildout-dolar', true)) * $basic) / 100;
            } else {
              $sum = $sum + (floatval(get_post_meta(1, 'Buildout-dolar', true)) * $basic) / 100;
            }
          } else {
            $sum = $sum + (20 * $basic) / 100;
          }
          $frames[] = 'Buildout';
          //  $frames[] = ($atributes[$property_frametype] ?? '');
        }

        if ($property_frametype == 171) {

          $sum = $sum + (floatval(get_post_meta(1, 'P4028X-dolar', true)) * $basic) / 100;
          if (!empty(get_post_meta(1, 'blackoutblind-dolar', true)) || (get_post_meta(1, 'blackoutblind-dolar', true) > 0)) {
            $sum = $sum + floatval(get_post_meta(1, 'blackoutblind-dolar', true)) * round(floatval($property_total), 2);
          }

          if (!empty($property_tposttype)) {
            if (!empty(get_post_meta(1, 'tposttype_blackout-dolar', true)) || (get_post_meta(1, 'tposttype_blackout-dolar', true) > 0)) {
              $sum = $sum + (floatval(get_post_meta(1, 'tposttype_blackout-dolar', true)) * $basic) / 100;
            }
          }
        }

        if (($property_controltype == 403)) {
          if (!empty(get_user_meta($user_id, 'Concealed_Rod-dolar', true)) || (get_user_meta($user_id, 'Concealed_Rod-dolar', true) > 0)) {
            $result = get_user_meta($user_id, 'Concealed_Rod-dolar', true);
            $sum = $sum + (floatval($result) * $basic) / 100;
          } else {
            $result = get_post_meta(1, 'Concealed_Rod-dolar', true);
            $sum = $sum + floatval($result) * floatval($property_total);
          }
          // echo 'SUM 6: '.$sum.'<br>';
          // echo 'BASIC 6: '.$basic.'<br>';
          $frames[] = 'Concealed_Rod';
        }
        if (($property_hingecolour == 93)) {
          $sum = $sum + (floatval(get_post_meta(1, 'Stainless_Steel-dolar', true)) * $basic) / 100;
          //echo 'SUM 6: '.$sum.'<br>';
          //echo 'BASIC 6: '.$basic.'<br>';
          $frames[] = 'Stainless_Steel';
        }
        $bayangle = array('property_ba1', 'property_ba2', 'property_ba3', 'property_ba4', 'property_ba5', 'property_ba6', 'property_ba7', 'property_ba8', 'property_ba9', 'property_ba10', 'property_ba11', 'property_ba12', 'property_ba13', 'property_ba14', 'property_ba15');
        $bpost_unghi = 0;
        foreach ($bayangle as $property_ba) {
          if (!empty($property_ba)) {
            if (!empty(get_post_meta($product_id, $property_ba, true))) {
              if ($property_ba == 90) {
                // echo '----- Unghi egal cu 135 sau 90: '.$property_ba.' ------';
              } elseif ($property_ba == 135) {
                // echo '----- Unghi egal cu 135 sau 90: '.$property_ba.' ------';
              } else {
                $sum = $sum + (dolarSum('Bay_Angle-dolar', $user_id) * $basic) / 100;
                // echo 'SUM 7: '.$sum.'<br>';
                // echo 'BASIC 7: '.$basic.'<br>';
                // echo '----- Unghi diferit de  90: '.$property_ba.' ADAUGARE 10%------';
                $bpost_unghi++;
                $frames[] = 'Bay_Angle';
                break;
              }
            }
          }
        }
        if ($bpost_unghi == 0) {
          // If Bpost have buidout add 7%
          $b_buildout = array('property_b_buildout1', 'property_b_buildout2', 'property_b_buildout3', 'property_b_buildout4', 'property_b_buildout5', 'property_b_buildout6', 'property_b_buildout7', 'property_b_buildout8', 'property_b_buildout9', 'property_b_buildout10', 'property_b_buildout11', 'property_b_buildout12', 'property_b_buildout13', 'property_b_buildout14', 'property_b_buildout15');
          foreach ($b_buildout as $property_bb) {
            if (!empty(get_post_meta($product_id, $property_bb, true))) {
              if (!empty($property_bb)) {
                $dolar_sum = dolarSum('B_Buildout-dolar', $user_id);
                $sum = $sum + ($dolar_sum * $basic) / 100;
                //echo 'SUM 7: '.$sum.'<br>';
                // echo 'BASIC 7: '.$basic.'<br>';
                $frames[] = 'B_Buildout';
                break;
              }
            }
          }
        }
// If tpost have buidout add 7%
        $t_buildout = array('property_t_buildout1', 'property_t_buildout2', 'property_t_buildout3', 'property_t_buildout4', 'property_t_buildout5', 'property_t_buildout6', 'property_t_buildout7', 'property_t_buildout8', 'property_t_buildout9', 'property_t_buildout10', 'property_t_buildout11', 'property_t_buildout12', 'property_t_buildout13', 'property_t_buildout14', 'property_t_buildout15');
        foreach ($t_buildout as $property_tb) {
          if (!empty(get_post_meta($product_id, $property_tb, true))) {
            if (!empty($property_tb)) {
              $dolar_sum = dolarSum('T_Buildout-dolar', $user_id);

              $sum = $sum + ($dolar_sum * $basic) / 100;
              //echo 'SUM 7: '.$sum.'<br>';
              //echo 'BASIC 7: '.$basic.'<br>';
              $frames[] = 'T_Buildout';
              break;
            }
          }
        }
// If Cpost have buidout add 7%
        $c_buildout = array('property_c_buildout1', 'property_c_buildout2', 'property_c_buildout3', 'property_c_buildout4', 'property_c_buildout5', 'property_c_buildout6', 'property_c_buildout7', 'property_c_buildout8', 'property_c_buildout9', 'property_c_buildout10', 'property_c_buildout11', 'property_c_buildout12', 'property_c_buildout13', 'property_c_buildout14', 'property_c_buildout15');
        foreach ($c_buildout as $property_cb) {
          if (!empty(get_post_meta($product_id, $property_cb, true))) {
            if (!empty($property_cb)) {
              $dolar_sum = dolarSum('C_Buildout-dolar', $user_id);

              $sum = $sum + ($dolar_sum * $basic) / 100;
              //echo 'SUM 7: '.$sum.'<br>';
              //echo 'BASIC 7: '.$basic.'<br>';
              $frames[] = 'C_Buildout';
              break;
            }
          }
        }
        if (($property_shuttercolour == 264) || ($property_shuttercolour == 265) || ($property_shuttercolour == 266) || ($property_shuttercolour == 267) || ($property_shuttercolour == 268) || ($property_shuttercolour == 269) || ($property_shuttercolour == 270) || ($property_shuttercolour == 271) || ($property_shuttercolour == 271) || ($property_shuttercolour == 273)) {
          $dolar_sum = dolarSum('Colors-dolar', $user_id);

          $sum = $sum + ($dolar_sum * $basic) / 100;
          //echo 'SUM 11: '.$sum.'<br>';
          //echo 'BASIC 11: '.$basic.'<br>';
          $frames[] = ($atributes[$property_shuttercolour] ?? '');
        }
        if (!empty($property_ringpull) && $property_ringpull == 'Yes') {
          $dolar_sum = dolarSum('Ringpull-dolar', $user_id);

          $sum = $sum + ($dolar_sum * $property_ringpull_volume);
          //echo 'SUM 8: '.$sum.'<br>';
          //echo 'BASIC 8: '.$basic.'<br>';
          $frames[] = 'Ringpull';
        }
        if (!empty($property_locks) && $property_locks == 'Yes') {
          $dolar_sum = dolarSum('Lock-dolar', $user_id);

          $sum = $sum + ($dolar_sum * $property_locks_volume);
          //echo 'SUM 8: '.$sum.'<br>';
          //echo 'BASIC 8: '.$basic.'<br>';
          $frames[] = 'Lock';
        }
        if (!empty($property_sparelouvres) && $property_sparelouvres == 'Yes') {
          $dolar_sum = dolarSum('Spare_Louvres-dolar', $user_id);

          $sum = $sum + $dolar_sum;
          //echo 'SUM 9: '.$sum.'<br>';
          //echo 'BASIC 9: '.$basic.'<br>';
          $frames[] = 'Spare_Louvres';
        }
//print_r($frames);
//echo "Suma_total DOLARS: ".$sum.'<br><br><br>';

        /*  **********************************************************************
				--------------------------   END - Calcul Suma Dolari --------------------------
				**********************************************************************  */

        if (empty($dolar_price)) {
          $dolar_price = $sum;
        }
        if (!$item_paid) {
          $dolar_price = 0;
        }

        // extra orders from the CSV count in the totals (they used to add 0)
        $total_order = $total_order + floatval($dolar_price) * $item_data['quantity'];
        $order_sum = $total_order;

        $diff_sum = floatval($order_sum) - floatval($total_order_csv);

        $diff_class_sum = 'neutral';
        if ($diff_sum < 0) {
          $diff_class_sum = 'negative';
        } elseif ($diff_sum > 0) {
          $diff_class_sum = 'positive';
        }
        if ($a != $size) {
          $diff_class_sum = 'neutral';
        }

        $diff_amount = (floatval($dolar_price) * $item_quantity) - floatval($csv_orders_array[$order->get_id()][$k] ?? 0);

        $diff_class = '';
        if ($diff_amount < 0) {
          $diff_class = 'negative';
        } elseif ($diff_amount > 0) {
          $diff_class = 'positive';
        } else {
          $diff_class = 'neutral';
        }
// if($a == $size ){  $order_sum = $total_order; }
        $email_body .= '<tr id="' . $order->get_id() . '-5" class="matrix-row-extra ' . matrix_container_group_row_class('extra-' . $order->get_id()) . '">';
        if ($is_repair) {
          $email_body .= '<td>LFR' . $order->get_order_number() . ' - ' . esc_html(get_post_meta($order->get_id(), 'cart_name', true)) . ' <span class="matrix-badge matrix-badge-extra">Not in container</span>' . '</td>';
        } else {
          $email_body .= '<td>LF0' . $order->get_order_number() . ' - ' . esc_html(get_post_meta($order->get_id(), 'cart_name', true)) . ' <span class="matrix-badge matrix-badge-extra">Not in container</span>' . '</td>';
        }

        $email_body .= '<td>' . $a . '</td>
                            <td>';
        if ($is_other_colour || (!empty($term_list[0]) && $term_list[0]->slug == 'pos')) {
          $email_body .= esc_html(get_the_title($product_id));
        } else {
          $email_body .= esc_html($atributes[$property_material] ?? '');
        }
        $email_body .= '</td>
                            <td>' . esc_html($property_width) . '</td>
                            <td>' . esc_html($property_height) . '</td>
                            <td>' . esc_html($property_depth) . '</td>
                            <td>' . $item_quantity . '</td>
                            <td>m2</td>
                            <td>' . round(floatval($property_total), 3) * $item_quantity . '</td>
                            <td>$' . dolarSum(str_replace(' ', '', ($atributes[$property_material] ?? '')) . '-dolar', $user_id) . '</td>';
        $email_body .= '<td>$' . round(floatval($dolar_price), 2) * $item_quantity . '</td>
                          <td class="csv-amount">' . matrix_container_csv_amount($csv_orders_array[$order->get_id()][$k] ?? null) . '</td>
                          <td class="csv-diff ' . $diff_class . ' ' . matrix_container_diff_class($diff_amount, matrix_container_has_csv($csv_orders_array[$order->get_id()][$k] ?? null)) . '">' . matrix_container_diff_money($diff_amount, matrix_container_has_csv($csv_orders_array[$order->get_id()][$k] ?? null)) . '</td>
                          <td>';

        foreach ($frames as $frame) {
          $email_body .= esc_html($frame) . ' - ' . esc_html(get_post_meta(1, $frame . '-dolar', true)) . '<br>';
        }
        $email_body .= '</td>
                            <td>';

        if ($a == $size) {
          $email_body .= matrix_container_money($order_sum);
        }
        $email_body .= '</td>
                          <td class="csv-total">';
        if ($a == $size) {
          $email_body .= (matrix_container_has_csv($csv_orders_array[$order->get_id()] ?? null) ? matrix_container_money($total_order_csv) : '<span class="matrix-no-csv">No CSV</span>');
        }
        $email_body .= '</td>
                      <td class="csv-diff-sum ' . $diff_class_sum . ' ' . matrix_container_diff_class($diff_sum, matrix_container_has_csv($csv_orders_array[$order->get_id()] ?? null)) . '">';
        if ($a == $size) {

          $email_body .= matrix_container_diff_money($diff_sum, matrix_container_has_csv($csv_orders_array[$order->get_id()] ?? null));
        }

        $email_body .= '</td>
                        </tr>';
      }
    }
    // once per order; extra orders from the CSV count too
    $order_csv_once = isset($csv_counted[$order->get_id()]) ? 0 : $total_order_csv;
    $csv_counted[$order->get_id()] = true;
    $payment_order = $payment_order + $total_order;
    $payment_order_csv = $payment_order_csv + $order_csv_once;
    if ($company === 'Lifetime Shutters') {
      $lifetime_orders['total_dolar'] += $total_order;
      $lifetime_orders['csv_total_dolar'] += $order_csv_once;
    } else {
      $customers_orders['total_dolar'] += $total_order;
      $customers_orders['csv_total_dolar'] += $order_csv_once;
    }
    //$payment_order = $payment_order + $total_order;
  }
}

update_post_meta(get_the_id(), 'lifetime_orders_invoice', $lifetime_orders);
update_post_meta(get_the_id(), 'customers_orders_invoice', $customers_orders);

$email_body .= '
    </tbody>
    <tfoot>
    <tr class="matrix-total-row" data-total="' . esc_attr(round($payment_order, 2)) . '" data-csv-total="' . (empty($csv_orders_array) ? '' : esc_attr(round($payment_order_csv, 2))) . '">
        <th scope="row">Full Payment</th>
        <td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td>
        <td>' . matrix_container_money($payment_order) . '</td><td>' . (empty($csv_orders_array) ? '<span class="matrix-no-csv">No CSV</span>' : matrix_container_money($payment_order_csv) . ' <span class="matrix-muted">CSV</span>') . '</td><td></td>
    </tr>
    </tfoot>
</table>';
//  print_r($csv_orders_array);
?>

<div class="matrix-ctable-wrap" tabindex="0" role="region" aria-label="Container orders prices">
  <?php echo $email_body; ?>
</div>

<?php // styles: css/container-admin.css (enqueued on the container edit screen) ?>

<?php



?>
