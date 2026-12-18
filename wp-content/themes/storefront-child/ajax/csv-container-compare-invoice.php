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
if (!function_exists('matrix_container_invoice_parse')) {
    require_once dirname(__DIR__) . '/includes/container-invoice.php';
}

// Read and Reset are sent from the container edit screen: same nonce, edit rights on the container.
$container_id = matrix_csv_container_request_guard();
$is_reset = !empty($_POST['container_id_reset']);

if ($is_reset) {
    delete_post_meta($container_id, 'csv_upload_path_invoice');
    // the figures read from the old file go too (as for the packing list), otherwise Container Orders Prices,
    // Containers Info and the containers list keep showing the old invoice
    foreach (array('csv_orders_invoice_array', 'csv_invoice_lines', 'csv_invoice_read', 'csv_LFs_array', 'csv_LFRs_array') as $csv_meta_key) {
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

// Parser: includes/container-invoice.php. Every amount is kept once: a line with NO under its NO (the sections of an
// Individual Bay and the Bo blinds of an item are summed), battens in order, lines without NO (S/S hinge, Custom
// color, Motor...) as accessories. The old parser wrote all lines without NO under one key, each overwriting the one
// before, so a batten could count twice and other accessories were lost.
$parsed = matrix_container_invoice_parse($handle, 'matrix_csv_container_order_id');
fclose($handle);

$csv_LFs_array = $parsed['lfs'];
$csv_LFRs_array = $parsed['lfrs'];

update_post_meta($container_id, 'csv_invoice_lines', $parsed['invoice']);
update_post_meta($container_id, 'csv_orders_invoice_array', $parsed['legacy']);
update_post_meta($container_id, 'csv_invoice_read', 'yes');

update_post_meta($container_id, 'csv_LFRs_array', $csv_LFRs_array);
update_post_meta($container_id, 'csv_LFs_array', $csv_LFs_array);

wp_send_json_success(array(
    'message' => sprintf('CSV read: %d orders (%d repairs).', count($csv_LFs_array), count($csv_LFRs_array)),
));
