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

$csv_orders_array = array();
$csv_LFs_array = array();
$csv_LFRs_array = array();
$row = 0;
$order_name = '';
$order_id = 0;
$i = 0;
$customer_order = '';
$blackout_index = 0;
$blackout_nr = 0;
$type_repair = false;

if ($is_reset) {
    delete_post_meta($container_id, 'csv_upload_path_invoice');
    // the figures read from the old file go too (as for the packing list), otherwise Container Orders Prices,
    // Containers Info and the containers list keep showing the old invoice
    foreach (array('csv_orders_invoice_array', 'csv_invoice_read', 'csv_LFs_array', 'csv_LFRs_array') as $csv_meta_key) {
        delete_post_meta($container_id, $csv_meta_key);
    }
    wp_send_json_success(array('message' => 'CSV reset.'));
}

// The file path comes from the container meta written at upload, never from the request.
$csv_path = matrix_csv_container_upload_path($container_id, 'csv_upload_path_invoice');
if ($csv_path === '') {
    wp_send_json_error(array('message' => 'The uploaded CSV file was not found. Reset the CSV and upload it again.'), 404);
}

if (($handle = fopen($csv_path, "r")) === FALSE) {
    wp_send_json_error(array('message' => 'The CSV file could not be opened.'), 500);
}

$columns = 0;
// no escape character (RFC 4180, quotes are doubled): with '\\' a name ending in \ or \" (WordPress-slashed
// text such as O\'Neill or 5\" comes through in the factory files) swallowed the next rows into the name
while (($data = fgetcsv($handle, 0, ",", '"', '')) !== FALSE) {
    if ($row == 0) {
        $columns = count($data);
    } else {
        // linie goala: array_pad() o face rand de continuare cu suma 0, exact ca pe PHP 7
        // (scrie cheia '' = 0; daca ar fi sarita, cheia '' ar pastra suma ultimei batten)
        // a comma in the order name without quotes around it splits the name into two cells
        $data = matrix_csv_container_join_name($data, $columns, 10);
        $data = array_pad($data, 12, '');

        // ------------------------------------------
        // suma din coloana amount; goala (randurile "...frame") = 0, ca pe PHP 7
        // ------------------------------------------
        $amount_order = matrix_csv_container_number($data[10]);

        if ($data[10] != 'amount' && $data[2] != 'Total') {
            if ($data[0] != '') {
                $i = 0;
                $order_name = $data[0];
                // ------------------------------------------
                // order number from the name (LF03530-PAUL RYAN-Castlecomer Blinds Factory Lt, LFR24727 Neil*...)
                // ------------------------------------------
                list($customer_order, $type_repair) = matrix_csv_container_parse_name($order_name);

                $order_id = matrix_csv_container_order_id($customer_order);
            }

            // daca order are row fara numar item atunci e batten sau cofigurare
            if ($data[2] == 'Batten') {
                $i++;
                $csv_orders_array[$order_id]['batten-' . $i] = $amount_order;
            }
            if ($data[2] == 'Bo blinds') {
                $blackout_nr++;
                $ammount = floatval($csv_orders_array[$order_id][$blackout_index] ?? 0);
                $csv_orders_array[$order_id][$blackout_index] = $amount_order + $ammount;
            } else {
                $blackout_nr = 0;
                $blackout_index = $data[1];
                $csv_orders_array[$order_id][$data[1]] = $amount_order;
            }

            if ($type_repair) {
                $csv_LFRs_array[$order_id]['total'] = floatval($csv_LFRs_array[$order_id]['total'] ?? 0) + $amount_order;
            } else {
                $csv_LFs_array[$order_id]['total'] = floatval($csv_LFs_array[$order_id]['total'] ?? 0) + $amount_order;
            }
        }
    }
    $row++;
}
fclose($handle);

update_post_meta($container_id, 'csv_orders_invoice_array', $csv_orders_array);
update_post_meta($container_id, 'csv_invoice_read', 'yes');

update_post_meta($container_id, 'csv_LFRs_array', $csv_LFRs_array);
update_post_meta($container_id, 'csv_LFs_array', $csv_LFs_array);

wp_send_json_success(array(
    'message' => sprintf('CSV read: %d orders (%d repairs).', count($csv_LFs_array), count($csv_LFRs_array)),
));
