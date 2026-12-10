<?php
/**
 * Shared helpers for the container CSV endpoints (Deliveries Orders CSV and Deliveries Invoice CSV).
 *
 * Loaded by ajax/csv-container-compare.php and ajax/csv-container-compare-invoice.php after wp-load.php.
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Stops the request unless it comes from a logged-in user who can edit the container,
 * with the nonce printed in the container meta boxes.
 *
 * @return int Container post ID.
 */
function matrix_csv_container_request_guard()
{
	if (!is_user_logged_in()) {
		wp_send_json_error(array('message' => 'You are not logged in.'), 401);
	}

	if (empty($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'matrix_container_csv')) {
		wp_send_json_error(array('message' => 'Invalid or expired request. Reload the page and try again.'), 403);
	}

	$container_id = 0;
	if (!empty($_POST['container_id'])) {
		$container_id = absint($_POST['container_id']);
	} elseif (!empty($_POST['container_id_reset'])) {
		$container_id = absint($_POST['container_id_reset']);
	}

	if (!$container_id || get_post_type($container_id) !== 'container' || !current_user_can('edit_post', $container_id)) {
		wp_send_json_error(array('message' => 'You are not allowed to change this container.'), 403);
	}

	return $container_id;
}

/**
 * Path of the CSV uploaded for the container, only when it is a .csv file inside the uploads folder.
 *
 * @param int    $container_id Container post ID.
 * @param string $meta_key     csv_upload_path or csv_upload_path_invoice.
 * @return string Real path, or '' when missing or not allowed.
 */
function matrix_csv_container_upload_path($container_id, $meta_key)
{
	$stored = (string) get_post_meta($container_id, $meta_key, true);
	if ($stored === '') {
		return '';
	}

	$real = realpath($stored);
	$uploads = wp_upload_dir(null, false);
	$base = realpath($uploads['basedir']);

	if ($real === false || $base === false || strpos($real, $base . DIRECTORY_SEPARATOR) !== 0) {
		return '';
	}
	if (strtolower(pathinfo($real, PATHINFO_EXTENSION)) !== 'csv' || !is_readable($real)) {
		return '';
	}

	return $real;
}

/**
 * Number from a CSV cell: '' and text are 0, a thousands separator is removed ("1,234.50" is 1234.5).
 *
 * @param mixed $value Cell value.
 * @return float
 */
function matrix_csv_container_number($value)
{
	$value = str_replace(array(',', ' '), '', trim((string) $value));
	return is_numeric($value) ? floatval($value) : 0.0;
}

/**
 * WooCommerce order post ID for an order number read from the CSV (LF026016 gives 26016).
 *
 * @param string $customer_order Order number.
 * @return int|string Post ID, or '' when no order has this number (the key the old code produced).
 */
function matrix_csv_container_order_id($customer_order)
{
	global $wpdb;

	$customer_order = trim((string) $customer_order);
	if ($customer_order === '' || !ctype_digit($customer_order)) {
		return '';
	}

	$post_id = $wpdb->get_var($wpdb->prepare(
		"SELECT post_id FROM $wpdb->postmeta WHERE meta_key = '_order_number' AND meta_value = %s LIMIT 1",
		(string) intval($customer_order)
	));

	return $post_id ? (int) $post_id : '';
}
