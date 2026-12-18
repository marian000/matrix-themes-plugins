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
 * Puts back together an order name that was split by a comma not enclosed in quotes
 * ("LF026072 49 Cedar Ave, EN3*CSAB Limited" written without quotes reads as two cells and moves
 * every number one column to the right). Only the first column holds free text, so the extra cells
 * belong to it, as long as the columns then hold what they should: text in the material column and a
 * number (or nothing) in the number column. Otherwise the extra cells are taken to be empty columns
 * at the end of the row and the row is left as it is.
 *
 * @param array $data        Row from fgetcsv().
 * @param int   $columns     Number of columns in the header row.
 * @param int   $numeric_col A column that holds a number or nothing (sqm, amount).
 * @param int   $text_col    A column that always holds text (material).
 * @return array The row, with the extra cells joined into column 0 when they came from the name.
 */
function matrix_csv_container_join_name($data, $columns, $numeric_col, $text_col = 2)
{
	$extra = count($data) - $columns;
	if ($columns < 1 || $extra < 1 || (string) $data[0] === '') {
		return $data;
	}
	// only empty cells past the header (a trailing comma): padding, not part of the name
	if (trim(implode('', array_slice($data, $columns))) === '') {
		return $data;
	}

	$joined = array_merge(
		array(implode(',', array_slice($data, 0, $extra + 1))),
		array_slice($data, $extra + 1)
	);
	$number = str_replace(array(',', ' '), '', trim((string) ($joined[$numeric_col] ?? '')));
	$text = trim((string) ($joined[$text_col] ?? ''));

	$looks_right = ($number === '' || is_numeric($number)) && $text !== '' && !is_numeric($text);
	return $looks_right ? $joined : $data;
}

/**
 * Order number and type from the first CSV column ("LF026016 28 Walton Rd*Mercia Blinds" gives
 * 026016, "LFR24727 Neil O'Sullivan*Lifetime Shutters" gives 24727 and repair). The digits after
 * LF / LFR are taken whatever follows them (space, *, -, /, comma), so a name with no space after
 * the number is still found.
 *
 * @param string $order_name First column of the row.
 * @return array array(order number digits or '', is repair).
 */
function matrix_csv_container_parse_name($order_name)
{
	if (preg_match('/^\s*LF(R?)\s*(\d+)/', (string) $order_name, $m) || preg_match('/LF(R?)\s*(\d+)/', (string) $order_name, $m)) {
		return array($m[2], $m[1] === 'R');
	}
	return array('', strpos(ltrim((string) $order_name), 'LFR') === 0);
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
