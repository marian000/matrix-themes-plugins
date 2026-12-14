<?php

/**
 * Calculate the total square meters for each material in an order.
 *
 * @param int $order_id The ID of the order.
 * @return array An associative array of materials and their total square meters.
 */
function order_items_materials_sqm($order_id)
{
	// Define the material mapping by material ID
	$materials = array(
		187 => 'Earth',
		137 => 'Green',
		138 => 'BiowoodPlus',
		6 => 'Biowood',
		139 => 'BasswoodPlus',
		147 => 'Basswood',
		188 => 'Ecowood',
		5 => 'EcowoodPlus',
	);
	$order_material_sqm = array();
	$order = wc_get_order($order_id);
	$items = $order->get_items();

	$attributes_array = get_post_meta(1, 'attributes_array', true);

	foreach ($items as $item_id => $item) {
		$product_id = $item['product_id'];
		$material_id = get_post_meta($product_id, 'property_material', true);
		$property_frametype = get_post_meta($product_id, 'property_frametype', true);
		$material = $materials[$material_id] ?? '';
		$sqm = get_post_meta($product_id, 'property_total', true);
		// do something with the material value
		if (array_key_exists($material, $order_material_sqm)) {

//			if ($material_id == 138 && starts_with($attributes_array[$property_frametype], "P")) {
//				$prev_value = $order_material_sqm['BiowoodP'];
//				$order_material_sqm['BiowoodP'] = $sqm + $prev_value;
//			} else if ($material_id == 138 && !starts_with($attributes_array[$property_frametype], "P")) {
//				$prev_value = $order_material_sqm['BiowoodNonP'];
//				$order_material_sqm['BiowoodNonP'] = $sqm + $prev_value;
//			}

			// Asigură-te că valoarea anterioară este numerică; dacă nu, initializează cu 0
			if (!isset($order_material_sqm[$material]) || !is_numeric($order_material_sqm[$material])) {
				$order_material_sqm[$material] = 0;
			}

// Convertim și adunăm valorile în mod explicit la float
			$prev_value = floatval($order_material_sqm[$material]);
			$order_material_sqm[$material] = floatval($sqm) + $prev_value;
		} else {
			$order_material_sqm[$material] = $sqm;
//			if ($material_id == 138 && starts_with($attributes_array[$property_frametype], "P")) {
//				$order_material_sqm['BiowoodP'] = $sqm;
//			} else if ($material_id == 138 && !starts_with($attributes_array[$property_frametype], "P")) {
//				$order_material_sqm['BiowoodNonP'] = $sqm;
//			}
		}
	}
	return $order_material_sqm;
}


/**
 * Helper function to check if a string starts with a given substring.
 *
 * @param string $string The string to check.
 * @param string $startString The substring to check for.
 * @return bool True if the string starts with the substring, false otherwise.
 */
function starts_with($string, $startString)
{
	return (substr($string, 0, strlen($startString)) === $startString);
}


/**
 * Fetch users based on the selected group.
 *
 * @return array List of user IDs.
 */
function get_user_group()
{
	if (isset($_POST['group_name']) && $_POST['group_name']) {
		if ($_POST['group_name'] === 'all_users') {
			$users = get_users(array('fields' => array('ID')));
			$group = array();
			foreach ($users as $user) {
				$group[] = $user->ID;
			}
		} else {
			$group = get_post_meta(1, $_POST['group_name'], true);
		}
		return $group;
	} else {
//		$groups_created = get_post_meta(1, 'groups_created', true);
//		$group = array();
//		for ($i = 0; $i < count($groups_created); $i++) {
//			$group_single = get_post_meta(1, $groups_created[$i], true);
//			$group = array_merge($group, $group_single);
//		}
		$users = get_users(array('fields' => array('ID')));
		$group = array();
		foreach ($users as $user) {
			$group[] = $user->ID;
		}
		return $group;
	}
}


/**
 * Fetch orders based on user group and selected year.
 *
 * @param array $user_group List of user IDs.
 * @param int $selected_year Selected year for the orders.
 * @return array List of order IDs.
 */
function fetch_orders($user_group, $selected_year, $page = 1, $per_page = -1, $batch = false, $selected_month = null)
{
	if ($batch) {
		$per_page = 200;
	}

	if ($selected_month) {
		// Filter by specific month using WooCommerce native date_created range
		$month_padded = str_pad($selected_month, 2, '0', STR_PAD_LEFT);
		$last_day = date('t', mktime(0, 0, 0, $selected_month, 1, $selected_year));
		$date_created = $selected_year . '-' . $month_padded . '-01...' . $selected_year . '-' . $month_padded . '-' . $last_day;
	} else {
		// Full year using WooCommerce native date_created range
		$date_created = $selected_year . '-01-01...' . $selected_year . '-12-31';
	}

	$args = array(
		'customer_id' => $user_group,
		'limit' => $per_page,
		'page' => $page,
		'type' => 'shop_order',
		'status' => array(
			'wc-on-hold', 'wc-completed', 'wc-pending', 'wc-processing',
			'wc-inproduction', 'wc-paid', 'wc-waiting', 'wc-revised', 'wc-inrevision'
		),
		'orderby' => 'date',
		'order' => 'DESC',
		'date_created' => $date_created,
		'return' => 'ids',
	);
	return wc_get_orders($args);
}


/**
 * Fetch custom order data from the database.
 *
 * @param array $order_ids List of order IDs.
 * @return array Associative array of order data.
 */
function fetch_custom_order_data($order_ids)
{
	global $wpdb;
	$tablename = $wpdb->prefix . 'custom_orders';
	$order_data = array();

	if (empty($order_ids)) {
		return $order_data;
	}

	$results = $wpdb->get_results(
		"SELECT idOrder, sqm, usd_price FROM $tablename WHERE idOrder IN (" . implode(',', array_map('intval', $order_ids)) . ")",
		ARRAY_A
	);

	foreach ($results as $line) {
		$order_data[$line['idOrder']] = array(
			'sqm' => (float)$line['sqm'],
			'usd_price' => (float)$line['usd_price'],
		);
	}

	return $order_data;
}


/**
 * Initialize data arrays for a given year.
 *
 * @param int $year Year to initialize data for.
 */
function initialize_yearly_data(&$data_arrays, $year)
{
	$months_sum = array_fill_keys(array('01','02','03','04','05','06','07','08','09','10','11','12'), 0);

	foreach ($data_arrays as &$array) {
		$array[$year] = $months_sum;
	}
}


function process_order_batch($orders) {
	// Initialize variables
	$total = $sum_total = $sum_total_train = $total_order_shipping = array();
	$total_dolar = $total_gbp = $total_gbp_train = $total_train_calc = $total_truck_calc = $total_materials_sqm = array();
	$months = array('01' => 'Jan.', '02' => 'Feb.', '03' => 'Mar.', '04' => 'Apr.', '05' => 'May', '06' => 'Jun.', '07' => 'Jul.', '08' => 'Aug.', '09' => 'Sep.', '10' => 'Oct.', '11' => 'Nov.', '12' => 'Dec.');
	$months_sum = array_fill_keys(array_keys($months), 0);

	// Data arrays to initialize
	$data_arrays = array(
		&$sum_total, &$sum_total_train, &$total_dolar,
		&$total, &$total_gbp, &$total_gbp_train,
		&$total_train_calc, &$total_truck_calc, &$total_order_shipping
	);

	// Process each order
	foreach ($orders as $order_id) {
		$order = wc_get_order($order_id);
		$order_data = $order->get_data();
		$custom_data = fetch_custom_order_data(array($order_id))[$order_id];
		$user_id_customer = get_post_meta($order_id, '_customer_user', true);

		// Extract year and month
		$order_date = $order_data['date_created']->date('Y-m');
		list($year, $month) = explode('-', $order_date);

		// Initialize arrays for the year if not already initialized
		if (!array_key_exists($year, $sum_total)) {
			initialize_yearly_data($data_arrays, $year);
		}

		// Calculate train price if applicable
		$property_total = $custom_data['sqm'];
		$train_price = 0;
		if ($property_total > 0 && $year >= 2021) {
			$train_price = get_post_meta($order_id, 'order_train', true);
			if (empty($train_price) || $train_price < 10) {
				$train_price = 10 * $property_total;
			}
		}

		// Update arrays with order data
		$sum_total_train[$year][$month] += $train_price;
		$sum_total[$year][$month] += floatval($order->get_total());

		// Update materials
		$items_material = order_items_materials_sqm($order_id);
		foreach ($items_material as $material => $material_sqm) {
			if (!isset($total_materials_sqm[$year][$month][$material])) {
				$total_materials_sqm[$year][$month][$material] = 0;
			}
			$total_materials_sqm[$year][$month][$material] += floatval($material_sqm);
		}

		// Update totals
		$total_dolar[$year][$month] += $custom_data['usd_price'];
		$total_gbp[$year][$month] += $order->get_subtotal() - $train_price;
		$total_gbp_train[$year][$month] += $order->get_subtotal();
		$total[$year][$month] += $property_total;

		// Calculate and update transport costs
		$average_train = (float)get_post_meta($order_id, 'average_train', true) ?: 0;
		$average_truck = (float)get_post_meta($order_id, 'average_truck', true) ?: 0;
		$total_train_calc[$year][$month] += $average_train * $property_total;
		$total_truck_calc[$year][$month] += $average_truck * $property_total;

		// Update shipping totals
		$order_shipping_total = floatval($order_data['shipping_total']) ?: 0;
		$total_order_shipping[$year][$month] += $order_shipping_total;
	}

	// Prepare response data
	$response_data = [];
	$response_data['count'] = count($orders);
	foreach ($sum_total as $year => $sum_ty) {
		foreach ($months as $month_num => $month_name) {
			if (isset($sum_ty[$month_num]) && $sum_ty[$month_num]) {
				$response_data[$month_name] = [
					'year' => $year,
					'month' => $month_name,
					'sqm' => number_format($total[$year][$month_num], 2),
					'dolar' => number_format($total_dolar[$year][$month_num], 2),
					'gbp' => number_format($total_gbp[$year][$month_num], 2),
					'shipping' => number_format($total_order_shipping[$year][$month_num], 2),
					'train' => number_format($sum_total_train[$year][$month_num], 2),
					'prices' => number_format($sum_ty[$month_num], 2),
					'earth' => number_format($total_materials_sqm[$year][$month_num]['Earth'], 2),
					'green' => number_format($total_materials_sqm[$year][$month_num]['Green'], 2),
					'ecowood' => number_format($total_materials_sqm[$year][$month_num]['Ecowood'], 2),
					'ecowoodPlus' => number_format($total_materials_sqm[$year][$month_num]['EcowoodPlus'], 2),
					'biowood' => number_format($total_materials_sqm[$year][$month_num]['Biowood'], 2),
					'biowoodPlus' => number_format($total_materials_sqm[$year][$month_num]['BiowoodPlus'], 2),
					'basswoodPlus' => number_format($total_materials_sqm[$year][$month_num]['BasswoodPlus'], 2),
					'basswood' => number_format($total_materials_sqm[$year][$month_num]['Basswood'], 2)

				];
			}
		}
	}

	wp_send_json_success($response_data);
}



function my_process_order_batch()
{
	$page = isset($_POST['page']) ? intval($_POST['page']) : 1;
	$per_page = isset($_POST['per_page']) ? intval($_POST['per_page']) : 200;

	// Fetch orders for the current batch
	$user_group = get_user_group();
	$selected_year = isset($_POST['an_select']) ? $_POST['an_select'] : date("Y");
	$orders = fetch_orders($user_group, $selected_year, $page, $per_page);

	// Process the orders
	$batch_result = process_order_batch($orders);

	// Store intermediate results in a transient or session
	if (session_id()) {
		if (!isset($_SESSION['batch_results'])) {
			$_SESSION['batch_results'] = array();
		}
		$_SESSION['batch_results'][] = $batch_result;
	} else {
		$existing_results = get_transient('batch_results') ?: array();
		$existing_results[] = $batch_result;
		set_transient('batch_results', $existing_results, 12 * HOUR_IN_SECONDS);
	}

	wp_send_json_success($batch_result);
}


add_action('wp_ajax_process_order_batch', 'my_process_order_batch');

function compile_final_results()
{
	// Retrieve accumulated results from session or transient
	if (session_id()) {
		$batch_results = isset($_SESSION['batch_results']) ? $_SESSION['batch_results'] : array();
		unset($_SESSION['batch_results']); // Clear session data
	} else {
		$batch_results = get_transient('batch_results') ?: array();
		delete_transient('batch_results'); // Clear transient data
	}

	// Compile final results from batch results
	$final_results = array();
	foreach ($batch_results as $batch_result) {
		// Merge batch results into final results
		// Your logic here to compile final results
	}

	wp_send_json_success($final_results);
}


add_action('wp_ajax_compile_final_results', 'compile_final_results');


/**
 * Grupul fix al unui user în Groups Portfolio și Groups Portfolio SQM:
 * userul vede doar dealerii din acest grup și nu poate alege altul.
 * '' = fără restricție (alege orice grup, inclusiv All Dealers).
 */
function matrix_portfolio_locked_group($user_id)
{
	$locked = matrix_portfolio_locked_map();
	$user_id = (int) $user_id;
	return isset($locked[$user_id]) ? (string) $locked[$user_id] : '';
}

/**
 * Harta user ID => grup fix, salvată pe post 1 (meta portfolio_locked_groups),
 * ca redenumirea unui grup să o poată actualiza. Fără meta: valoarea inițială.
 */
function matrix_portfolio_locked_map()
{
	if (!metadata_exists('post', 1, 'portfolio_locked_groups')) {
		return array(
			422 => 'sergiu_clients', // Michael McDermott
		);
	}
	$map = get_post_meta(1, 'portfolio_locked_groups', true);
	return is_array($map) ? $map : array();
}

/**
 * ID-urile dealerilor din grupul fix (doar întregi > 0; meta lipsă = listă goală).
 */
function matrix_portfolio_group_ids($group_name)
{
	$ids = get_post_meta(1, $group_name, true);
	return array_values(array_filter(array_map('intval', (array) $ids)));
}

/**
 * AJAX handler: return users belonging to a selected group.
 * Used by the Groups Portfolio SQM user filter dropdown.
 */
add_action('wp_ajax_get_group_users', 'ajax_get_group_users');

function ajax_get_group_users() {
	check_ajax_referer('grup_portfolio_sqm_nonce', 'nonce');

	if ( ! current_user_can('manage_groups_portfolio') ) {
		wp_send_json_error('Insufficient permissions');
	}

	$group_name = isset($_POST['group_name']) ? sanitize_text_field($_POST['group_name']) : '';

	// Userul cu grup fix primește doar dealerii grupului lui, orice ar cere
	$locked_group = matrix_portfolio_locked_group(get_current_user_id());
	if ( $locked_group !== '' ) {
		$group_name = $locked_group;
	}

	if ( empty($group_name) ) {
		wp_send_json_error('Group name required');
	}

	if ( $group_name === 'all_users' ) {
		$users = get_users(array(
			'fields' => array('ID', 'display_name'),
			'orderby' => 'display_name',
			'order' => 'ASC',
		));
	} else {
		$user_ids = get_post_meta(1, $group_name, true);
		if ( empty($user_ids) || ! is_array($user_ids) ) {
			wp_send_json_success(array('users' => array()));
			return;
		}
		$users = get_users(array(
			'include' => $user_ids,
			'fields' => array('ID', 'display_name'),
			'orderby' => 'display_name',
			'order' => 'ASC',
		));
	}

	$users_data = array();
	foreach ( $users as $user ) {
		$company = get_user_meta($user->ID, 'billing_company', true);
		$users_data[] = array(
			'id'           => $user->ID,
			'display_name' => $user->display_name,
			'company'      => $company ? $company : '(No company)',
		);
	}

	wp_send_json_success(array('users' => $users_data));
}

/**
 * Grupuri al căror nume e scris direct în cod: redenumirea lor ar rupe
 * footer.php (SBG_group), Groups Portfolio / SQM și js/th_map.js (andrew_clients, alex_clients).
 */
function matrix_dealer_groups_in_code()
{
	return array(
		'SBG_group'      => 'footer.php',
		'andrew_clients' => 'Groups Portfolio, Groups Portfolio SQM, js/th_map.js',
		'alex_clients'   => 'Groups Portfolio, Groups Portfolio SQM, js/th_map.js',
	);
}

/**
 * Mesajele paginii Dealer Groups, după cod (%1$s = numele vechi, %2$s = numele nou).
 */
function matrix_dealer_group_messages()
{
	return array(
		'renamed'       => 'Group %1$s renamed to %2$s.',
		'unknown_group' => 'The group %1$s does not exist.',
		'group_in_code' => 'The group %1$s is used by name in the code and cannot be renamed here.',
		'invalid_name'  => 'The new name may use only letters, digits, _ and - (2 to 60 characters).',
		'reserved_name' => 'The name %2$s is reserved. Choose another name.',
		'same_name'     => 'The new name is the same as the current one.',
		'name_taken'    => 'The name %2$s is already used by a group or a global setting (names are compared without case). Choose another name.',
		'save_failed'   => 'The dealer list could not be saved under %2$s. Nothing was changed.',
	);
}

/**
 * Redenumește un grup de dealeri: lista de dealeri (post 1 meta cu numele grupului),
 * groups_created, current_selected_group la useri și grupurile fixe din Groups Portfolio.
 *
 * @param string $old_name Numele actual.
 * @param string $new_name Numele nou.
 * @return true|WP_Error Codul erorii e o cheie din matrix_dealer_group_messages().
 */
function matrix_rename_dealer_group($old_name, $new_name)
{
	global $wpdb;

	$groups_created = get_post_meta(1, 'groups_created', true);
	$groups_created = is_array($groups_created) ? $groups_created : array();
	$in_code = array_change_key_case(matrix_dealer_groups_in_code(), CASE_LOWER);

	if (!in_array($old_name, $groups_created, true)) {
		return new WP_Error('unknown_group');
	}
	if (isset($in_code[strtolower($old_name)])) {
		return new WP_Error('group_in_code');
	}
	if (!preg_match('/^[A-Za-z0-9_-]{2,60}$/', $new_name)) {
		return new WP_Error('invalid_name');
	}
	// all_users = "All Dealers" în Groups Portfolio, unknown = eticheta pentru fără grup
	if (in_array(strtolower($new_name), array('all_users', 'unknown', 'groups_created', 'portfolio_locked_groups'), true) || isset($in_code[strtolower($new_name)])) {
		return new WP_Error('reserved_name');
	}
	if ($new_name === $old_name) {
		return new WP_Error('same_name');
	}
	// Post 1 ține și prețurile: MySQL compară meta_key fără majuscule (Earth = earth),
	// deci verificăm în DB și fără majuscule în lista de grupuri
	$taken_in_list = in_array(strtolower($new_name), array_map('strtolower', array_map('strval', $groups_created)), true);
	$taken_in_db = $wpdb->get_var($wpdb->prepare(
		"SELECT 1 FROM {$wpdb->postmeta} WHERE post_id = 1 AND meta_key = %s LIMIT 1",
		$new_name
	));
	if ($taken_in_list || $taken_in_db) {
		return new WP_Error('name_taken');
	}

	// 1. lista de dealeri sub numele nou; dacă nu se salvează, nu schimbăm nimic
	$members = get_post_meta(1, $old_name, true);
	if (!update_post_meta(1, $new_name, is_array($members) ? $members : array())) {
		return new WP_Error('save_failed');
	}

	// 2. lista de grupuri, pe aceeași poziție
	$key = array_search($old_name, $groups_created, true);
	$groups_created[$key] = $new_name;
	update_post_meta(1, 'groups_created', $groups_created);

	// 3. grupul curent al userilor
	$user_ids = get_users(array(
		'meta_key'   => 'current_selected_group',
		'meta_value' => $old_name,
		'fields'     => 'ids',
	));
	foreach ($user_ids as $uid) {
		update_user_meta($uid, 'current_selected_group', $new_name);
	}

	// 4. grupurile fixe din Groups Portfolio
	$map = matrix_portfolio_locked_map();
	if (in_array($old_name, $map, true)) {
		foreach ($map as $uid => $group_name) {
			if ($group_name === $old_name) {
				$map[$uid] = $new_name;
			}
		}
		update_post_meta(1, 'portfolio_locked_groups', $map);
	}

	// 5. numele vechi dispare
	delete_post_meta(1, $old_name);

	if (function_exists('my_custom_log')) {
		my_custom_log('DEALER-GROUP-RENAME', $old_name . ' -> ' . $new_name . ' by user ' . get_current_user_id() . ', users updated: ' . count($user_ids));
	}

	return true;
}

/**
 * Users > Dealer Groups: lista grupurilor și redenumire (doar administratori).
 */
add_action('admin_menu', 'matrix_dealer_groups_menu');
function matrix_dealer_groups_menu()
{
	add_users_page(
		'Dealer Groups',
		'Dealer Groups',
		'manage_options',
		'matrix-dealer-groups',
		'matrix_dealer_groups_page'
	);
}

// mesajul apare o singură dată: WP scoate parametrii din URL după afișare
add_filter('removable_query_args', function ($args) {
	return array_merge($args, array('mx_code', 'mx_old', 'mx_new'));
});

add_action('admin_post_matrix_rename_dealer_group', 'matrix_handle_rename_dealer_group');
function matrix_handle_rename_dealer_group()
{
	if (!current_user_can('manage_options')) {
		wp_die('You are not allowed to rename groups.', 403);
	}
	check_admin_referer('matrix_rename_dealer_group');

	// numele vechi se compară exact cu groups_created (in_array strict), deci nu îl modificăm
	$old_name = isset($_POST['group_old']) ? (string) wp_unslash($_POST['group_old']) : '';
	$new_name = isset($_POST['group_new']) ? trim((string) wp_unslash($_POST['group_new'])) : '';

	$result = matrix_rename_dealer_group($old_name, $new_name);
	$args = array(
		'page'    => 'matrix-dealer-groups',
		'mx_code' => is_wp_error($result) ? $result->get_error_code() : 'renamed',
		'mx_old'  => rawurlencode($old_name),
		'mx_new'  => rawurlencode($new_name),
	);
	wp_safe_redirect(add_query_arg($args, admin_url('users.php')));
	exit;
}

function matrix_dealer_groups_page()
{
	if (!current_user_can('manage_options')) {
		return;
	}
	$groups_created = get_post_meta(1, 'groups_created', true);
	$groups_created = is_array($groups_created) ? $groups_created : array();
	$in_code = matrix_dealer_groups_in_code();
	$locked_map = matrix_portfolio_locked_map();
	?>
	<div class="wrap">
		<h1 class="wp-heading-inline">Dealer Groups</h1>
		<hr class="wp-header-end">

		<?php
		$messages = matrix_dealer_group_messages();
		$code = isset($_GET['mx_code']) ? sanitize_key(wp_unslash($_GET['mx_code'])) : '';
		if (isset($messages[$code])) :
			$msg_old = isset($_GET['mx_old']) ? sanitize_text_field(wp_unslash($_GET['mx_old'])) : '';
			$msg_new = isset($_GET['mx_new']) ? sanitize_text_field(wp_unslash($_GET['mx_new'])) : ''; ?>
			<div class="notice <?php echo $code === 'renamed' ? 'notice-success' : 'notice-error'; ?> is-dismissible"><p><?php echo esc_html(sprintf($messages[$code], $msg_old, $msg_new)); ?></p></div>
		<?php endif; ?>

		<h2>Rename a group</h2>
		<p>The dealers stay in the group; their profiles and the Groups Portfolio users locked to the group move to the new name. A dealer profile that was open in another tab before the rename should be reloaded before saving, or it puts the dealer back under the old name.</p>
		<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
			<input type="hidden" name="action" value="matrix_rename_dealer_group">
			<?php wp_nonce_field('matrix_rename_dealer_group'); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="mx-group-old">Group</label></th>
					<td>
						<select id="mx-group-old" name="group_old" required>
							<option value="">Select a group...</option>
							<?php foreach ($groups_created as $group_name) : ?>
								<option value="<?php echo esc_attr($group_name); ?>" <?php disabled(isset($in_code[$group_name])); ?>>
									<?php echo esc_html($group_name . (isset($in_code[$group_name]) ? ' (used in code)' : '')); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="mx-group-new">New name</label></th>
					<td>
						<input id="mx-group-new" name="group_new" type="text" class="regular-text" required pattern="[A-Za-z0-9_\-]{2,60}" maxlength="60">
						<p class="description">Letters, digits, _ and - only.</p>
					</td>
				</tr>
			</table>
			<?php submit_button('Rename group', 'primary', 'submit', false); ?>
		</form>

		<h2 style="margin-top:2em;">Groups</h2>
		<table class="widefat striped" style="max-width:900px;">
			<thead>
				<tr>
					<th>Group</th>
					<th>Dealers</th>
					<th>Locked in Groups Portfolio for</th>
					<th>Note</th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($groups_created as $group_name) :
					$members = get_post_meta(1, $group_name, true);
					$locked_names = array();
					foreach ($locked_map as $uid => $locked_group) {
						if ($locked_group === $group_name) {
							$u = get_userdata((int) $uid);
							$locked_names[] = $u ? $u->display_name . ' (' . (int) $uid . ')' : (int) $uid;
						}
					} ?>
					<tr>
						<td><strong><?php echo esc_html($group_name); ?></strong></td>
						<td><?php echo is_array($members) ? count($members) : 0; ?></td>
						<td><?php echo esc_html(implode(', ', $locked_names)); ?></td>
						<td><?php echo isset($in_code[$group_name]) ? esc_html('Used in code: ' . $in_code[$group_name]) : ''; ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php
}
