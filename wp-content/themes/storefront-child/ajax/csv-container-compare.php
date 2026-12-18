<?php
$path = preg_replace('/wp-content(?!.*wp-content).*/', '', __DIR__);
include($path . 'wp-load.php');

/*
 *
 *  Basic functionality
 * - ger csv orders from china
 * - get orders id from csv and put in an array with structure arrau( ordr_id => sqm_order )
 * - after the CSV read we will make a verification with matrix platform container orders and csv_orders_array to see if SQM is equal or there are differences
 *
*/
require_once __DIR__ . '/csv-container-common.php';

// Read and Reset are sent from the container edit screen: same nonce, edit rights on the container.
$container_id = matrix_csv_container_request_guard();
$is_reset = !empty($_POST['container_id_reset']);

// listele raman null daca CSV-ul nu are randuri de acel tip (meta salvata ca '')
$csv_orders_array = null;
$csv_orders_array_cartons = null;
$csv_orders_array_panels = null;
$csv_orders_array_frames = null;
$csv_orders_array_repair = null;
$csv_orders_array_cartons_repair = null;
$csv_orders_array_panels_repair = null;
$csv_orders_array_frames_repair = null;
$row = 0;
$sqm_order = 0;
$cartons = 0;
$panels = 0;
$frames = 0;
$order_name = '';
$order_id = 0;
$type_repair = false;
// running totals per order (and per LF / LFR), so an order that appears in two separate blocks of the
// file is added up instead of the second block replacing the first
$csv_running = array();
$current_block = null;   // 'O' / 'R' + order ID of the block being read
$skip_block = false;     // first column without "LF" (e.g. a TOTAL line): not an order

if ($is_reset) {
    delete_post_meta($container_id, 'csv_upload_path');
    // the figures read from the old file go too, otherwise Container Orders and the delivery pages keep showing them
    foreach (array('csv_orders_array', 'csv_orders_array_cartons', 'csv_orders_array_panels', 'csv_orders_array_frames',
                   'csv_orders_array_repair', 'csv_orders_array_cartons_repair', 'csv_orders_array_panels_repair', 'csv_orders_array_frames_repair') as $csv_meta_key) {
        delete_post_meta($container_id, $csv_meta_key);
    }
    wp_send_json_success(array('message' => 'CSV reset.'));
}

// The file path comes from the container meta written at upload, never from the request.
$csv_path = matrix_csv_container_upload_path($container_id, 'csv_upload_path');
if ($csv_path === '') {
    wp_send_json_error(array('message' => 'The uploaded CSV file was not found. Reset the CSV and upload it again.'), 404);
}

if (($handle = fopen($csv_path, "r")) === FALSE) {
    wp_send_json_error(array('message' => 'The CSV file could not be opened.'), 500);
}

// ------------------------------------------
// cand idenifica prima coloana cu denumire plina calculeaza sqm_order = sqm_order + data[4]
// ------------------------------------------
$columns = 0;
// no escape character (RFC 4180, quotes are doubled): with '\\' a name ending in \ or \" (WordPress-slashed
// text such as O\'Neill or 5\" comes through in the factory files) swallowed the next rows into the name
while (($data = fgetcsv($handle, 0, ",", '"', '')) !== FALSE) {
    if ($row == 0) {
        $columns = count($data);
    } else {
        // linie goala (de obicei ultima linie din fisier): nu are date de citit
        if ($data === array(null)) {
            $row++;
            continue;
        }
        // a comma in the order name without quotes around it splits the name into two cells
        $data = matrix_csv_container_join_name($data, $columns, 4);
        $data = array_pad($data, 8, '');

        // ------------------------------------------
        // if line have column with sqm number and not text add total sqm
        // ------------------------------------------
        if ($data[4] != 'sqm') {
            $row_sqm = matrix_csv_container_number($data[4]);
            $row_panels = matrix_csv_container_number($data[6]);
            $row_frames = matrix_csv_container_number($data[7]);

            if ($data[0] != '') {
                $order_name = $data[0];
                $skip_block = (strpos($order_name, 'LF') === false);
                if ($skip_block) {
                    $current_block = null;
                    $row++;
                    continue;
                }
                // ------------------------------------------
                // order number from the name (LF03530-PAUL RYAN-Castlecomer Blinds Factory Lt, LFR24727 Neil*...)
                // ------------------------------------------
                list($customer_order, $type_repair) = matrix_csv_container_parse_name($order_name);

                $order_id = matrix_csv_container_order_id($customer_order);

                // calculate total cartoons; an order that appears again after other orders continues its
                // earlier totals, the same name repeated right away (e.g. a subtotal line) restarts them as before
                // an order not found on the site has no ID: its name tells the blocks apart
                $block_key = ($type_repair ? 'R' : 'O') . ($order_id === '' ? '#' . $order_name : $order_id);
                $running = ($block_key !== $current_block) ? ($csv_running[$type_repair ? 'R' : 'O'][$order_id] ?? array(0, 0, 0, 0)) : array(0, 0, 0, 0);
                $current_block = $block_key;
                $sqm_order = $running[0] + $row_sqm;
                $cartons = $running[1] + $row_frames + $row_panels;
                $panels = $running[2] + $row_panels;
                $frames = $running[3] + $row_frames;
            } elseif ($skip_block) {
                $row++;
                continue;
            } else {
                $sqm_order = $sqm_order + $row_sqm;
                // calculate total cartoons
                $cartons = $cartons + $row_frames + $row_panels;
                $panels = $panels + $row_panels;
                $frames = $frames + $row_frames;
            }

            $csv_running[$type_repair ? 'R' : 'O'][$order_id] = array($sqm_order, $cartons, $panels, $frames);

            // no thousands separator: "1,234.50" read back with floatval() is 1
            if ($type_repair) {
                $csv_orders_array_repair[$order_id] = number_format($sqm_order, 2, '.', '');
                $csv_orders_array_cartons_repair[$order_id] = $cartons;
                $csv_orders_array_panels_repair[$order_id] = $panels;
                $csv_orders_array_frames_repair[$order_id] = $frames;
            } else {
                $csv_orders_array[$order_id] = number_format($sqm_order, 2, '.', '');
                $csv_orders_array_cartons[$order_id] = $cartons;
                $csv_orders_array_panels[$order_id] = $panels;
                $csv_orders_array_frames[$order_id] = $frames;
            }
        }
    }
    $row++;
}
fclose($handle);

if ($row > 1) {
    update_post_meta($container_id, 'csv_orders_array', $csv_orders_array);
    update_post_meta($container_id, 'csv_orders_array_cartons', $csv_orders_array_cartons);
    update_post_meta($container_id, 'csv_orders_array_repair', $csv_orders_array_repair);
    update_post_meta($container_id, 'csv_orders_array_cartons_repair', $csv_orders_array_cartons_repair);

    update_post_meta($container_id, 'csv_orders_array_panels', $csv_orders_array_panels);
    update_post_meta($container_id, 'csv_orders_array_frames', $csv_orders_array_frames);
    update_post_meta($container_id, 'csv_orders_array_panels_repair', $csv_orders_array_panels_repair);
    update_post_meta($container_id, 'csv_orders_array_frames_repair', $csv_orders_array_frames_repair);
}
update_post_meta($container_id, 'csv_pack_read', 'yes');

wp_send_json_success(array(
    'message' => sprintf('CSV read: %d orders (%d repairs).', count((array) $csv_orders_array), count((array) $csv_orders_array_repair)),
));
