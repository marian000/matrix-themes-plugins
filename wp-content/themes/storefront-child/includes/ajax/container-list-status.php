<?php

// Nonce from the "Container LF list Status" meta box
if (!check_ajax_referer('container_insert_list_status', 'nonce', false)) {
	wp_send_json_error(array('message' => 'Invalid or expired request. Reload the page and try again.'), 403);
}

$container_id = isset($_POST['containerId']) ? absint($_POST['containerId']) : 0;
if (!$container_id || get_post_type($container_id) !== 'container' || !current_user_can('edit_post', $container_id)) {
	wp_send_json_error(array('message' => 'You are not allowed to change this container.'), 403);
}

//$post_id = 'LF08500, LF08499';

// Given variable
$orders_ref = isset($_POST['list']) ? wp_unslash($_POST['list']) : '';
$new_status = isset($_POST['status']) ? sanitize_key(wp_unslash($_POST['status'])) : '';

if ($new_status === '') {
	wp_send_json_error(array('message' => 'No status selected.'), 400);
}

// Split by commas, spaces (no-break space too), tabs and new lines
$order_refs = preg_split('/[\s,]+/u', (string) $orders_ref, -1, PREG_SPLIT_NO_EMPTY);
if ($order_refs === false) {
	// invalid UTF-8: split without the u flag
	$order_refs = preg_split('/[\s,]+/', (string) $orders_ref, -1, PREG_SPLIT_NO_EMPTY);
}

// order id => reference as typed
$order_ids = array();
// references with no matching order / repair
$not_found = array();

global $wpdb;

foreach ($order_refs as $order_ref) {
	$order_ref = trim($order_ref);

	// A reference is LF / LFR + number (anything after the digits, e.g. "-Name", is ignored);
	// every other word or number (customer names, house numbers, a lone '-') is skipped
	if (preg_match('/^LF(R?)0*(\d+)/i', $order_ref, $ref_match)) {
		$is_repair = ($ref_match[1] !== '');
		$ref_number = $ref_match[2];
	} else {
		continue;
	}

	$order_id = 0;

	// Check if the order reference starts with 'LFR'
	if ($is_repair) {
		// Use get_posts() to search for posts with the specified meta_key and meta_value
		$args = array(
			'post_type' => 'order_repair',
			'posts_per_page' => 1, // we just need one result
			'meta_key' => 'order-id-scv',
			'meta_value' => $ref_number,
		);
		$posts = get_posts($args);
		if (!empty($posts)) {
			$order_id = $posts[0]->ID;
		}
	} else {
		// Get order_id by _order_number meta_key
		$order_id = $wpdb->get_var($wpdb->prepare("SELECT post_id FROM $wpdb->postmeta WHERE meta_key = '_order_number' AND meta_value = %s LIMIT 1", $ref_number));
	}

	// Add order_id to the array
	if (!empty($order_id)) {
		$order_ids[$order_id] = $order_ref;
	} else {
		$not_found[] = $order_ref;
	}
}

$updated = 0;
// found, but not a WooCommerce order (e.g. LFR repairs): status not changed
$not_updated = array();

// Update orders by new status $new_status
foreach ($order_ids as $post_id => $order_ref) {
	// update each order id by new status $new_status
	$order = wc_get_order( $post_id );

	// Check if order with this ID exists
	if( $order ) {
			$order->update_status($new_status);
			$updated++;
	} else {
		$not_updated[] = $order_ref;
	}
}

wp_send_json_success(array(
	'updated' => $updated,
	'not_found' => $not_found,
	'not_updated' => $not_updated,
));