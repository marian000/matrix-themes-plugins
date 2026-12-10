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

if ($is_reset) {
    delete_post_meta($container_id, 'csv_upload_path');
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
while (($data = fgetcsv($handle, 1000, ",", '"', '\\')) !== FALSE) {
    if ($row != 0) {
        // linie goala (de obicei ultima linie din fisier): nu are date de citit
        if ($data === array(null)) {
            $row++;
            continue;
        }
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
                // ------------------------------------------
                // get order id from database
                // with php explode function get order number by order reference meta_key (LF03530-PAUL RYAN-Castlecomer Blinds Factory Lt)
                // ------------------------------------------
                $pieces = explode("LF", $order_name);
                $order_ref = isset($pieces[1]) ? $pieces[1] : '';
                $type_repair = false;

                if (substr($order_ref, 0, 1) === 'R') {
                    $pieces = explode("R", $order_ref);
                    $order_ref = $pieces[1];
                    $type_repair = true;
                } elseif (substr($order_ref, 0, 1) === '0') {
                    $order_ref = substr($order_ref, 1);
                    $type_repair = false;
                }

                $pieces = explode("-", $order_ref);
                $customer_order = $pieces[0];

                if (strpos($customer_order, ' ') !== false) {
                    $piecess = explode(" ", $customer_order);
                    $customer_order = $piecess[0];
                }

                $order_id = matrix_csv_container_order_id($customer_order);

                // calculate total cartoons
                $sqm_order = $row_sqm;
                $cartons = $row_frames + $row_panels;
                $panels = $row_panels;
                $frames = $row_frames;
            } else {
                $sqm_order = $sqm_order + $row_sqm;
                // calculate total cartoons
                $cartons = $cartons + $row_frames + $row_panels;
                $panels = $panels + $row_panels;
                $frames = $frames + $row_frames;
            }

            if ($type_repair) {
                $csv_orders_array_repair[$order_id] = number_format($sqm_order, 2);
                $csv_orders_array_cartons_repair[$order_id] = $cartons;
                $csv_orders_array_panels_repair[$order_id] = $panels;
                $csv_orders_array_frames_repair[$order_id] = $frames;
            } else {
                $csv_orders_array[$order_id] = number_format($sqm_order, 2);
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
